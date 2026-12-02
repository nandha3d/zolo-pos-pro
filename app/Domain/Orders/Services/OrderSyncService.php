<?php

namespace App\Domain\Orders\Services;

use App\Domain\Orders\Actions\FinalizeSaleAction;
use App\Domain\Orders\Actions\SaveRunningOrderAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Handles legacy POS multi-terminal sync endpoints and durable idempotent offline operation replay.
 */
final class OrderSyncService
{
    public function __construct(
        private readonly SaveRunningOrderAction $saveRunningOrder,
        private readonly FinalizeSaleAction $finalizeSale,
    ) {}

    /**
     * @return array<int, object>
     */
    public function pullRunningOrders(int $companyId, int $outletId): array
    {
        return DB::table('tbl_kitchen_sales')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->where('order_status', '!=', 3)
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function markOrderPulled(int $companyId, int $outletId, int $kitchenSaleId): void
    {
        DB::table('tbl_kitchen_sales')
            ->where('id', $kitchenSaleId)
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->update(['pull_update' => 1]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $operations
     * @return array<int, array<string, mixed>>
     */
    public function replayOfflineBatch(int $companyId, int $outletId, int $userId, string $deviceId, array $operations): array
    {
        $results = [];

        foreach ($operations as $op) {
            $opId = (string) ($op['operation_id'] ?? '');
            $action = (string) ($op['action'] ?? '');
            $payload = (array) ($op['payload'] ?? []);
            if ($opId === '' || $action === '') {
                $results[] = ['operation_id' => $opId, 'status' => 'rejected', 'code' => 422, 'message' => 'Missing operation_id or action.'];

                continue;
            }

            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            try {
                $results[] = DB::transaction(function () use ($companyId, $outletId, $userId, $deviceId, $opId, $action, $payload, $payloadHash): array {
                    abort_unless(DB::table('tbl_outlets')->where('id', $outletId)->where('company_id', $companyId)
                        ->where('del_status', 'Live')->lockForUpdate()->first(['id']) !== null, 403);
                    $principal = 'user:'.$userId;
                    $keys = DB::table('zolo_idempotency_keys')
                        ->where('company_id', $companyId)->where('outlet_id', $outletId)
                        ->where('device_id', $deviceId)->where('action', $action)->where('operation_id', $opId);
                    $existing = (clone $keys)->where('principal_key', $principal)->first();
                    if ($existing !== null && hash_equals((string) $existing->payload_hash, $payloadHash)) {
                        return ['operation_id' => $opId, 'status' => 'replayed', 'code' => (int) $existing->status_code,
                            'result' => json_decode((string) $existing->response_body, true, flags: JSON_THROW_ON_ERROR)];
                    }
                    if ($existing !== null || (clone $keys)->where('principal_key', 'anon')->exists()) {
                        return ['operation_id' => $opId, 'status' => 'conflict', 'code' => 409, 'message' => 'Operation needs reconciliation.'];
                    }

                    $payload['client_operation_id'] = $opId;
                    $outcome = match ($action) {
                        'finalize_sale' => $this->finalizeSale->execute($companyId, $outletId, $userId, $payload),
                        'save_running_order' => $this->saveRunningOrder->execute($companyId, $outletId, $userId, $payload),
                        default => throw new \InvalidArgumentException('Unsupported offline action.'),
                    };

                    DB::table('zolo_idempotency_keys')->insert([
                        'company_id' => $companyId, 'outlet_id' => $outletId, 'principal_key' => $principal,
                        'device_id' => $deviceId, 'action' => $action, 'operation_id' => $opId,
                        'payload_hash' => $payloadHash, 'status_code' => 200,
                        'response_body' => json_encode($outcome, JSON_THROW_ON_ERROR),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);

                    return ['operation_id' => $opId, 'status' => 'synced', 'code' => 200, 'result' => $outcome];
                }, 3);
            } catch (ValidationException|\InvalidArgumentException) {
                $results[] = ['operation_id' => $opId, 'status' => 'error', 'code' => 422, 'message' => 'Offline operation failed validation.'];
            } catch (Throwable $exception) {
                report($exception);
                $results[] = ['operation_id' => $opId, 'status' => 'error', 'code' => 500, 'message' => 'Offline operation could not be committed.'];
            }
        }

        return $results;
    }
}
