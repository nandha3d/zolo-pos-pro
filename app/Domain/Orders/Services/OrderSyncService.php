<?php

namespace App\Domain\Orders\Services;

use App\Domain\Orders\Actions\FinalizeSaleAction;
use App\Domain\Orders\Actions\SaveRunningOrderAction;
use Illuminate\Support\Facades\DB;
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
            $existing = DB::table('zolo_idempotency_keys')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('device_id', $deviceId)
                ->where('action', $action)
                ->where('operation_id', $opId)
                ->first();

            if ($existing !== null) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    $results[] = ['operation_id' => $opId, 'status' => 'conflict', 'code' => 409, 'message' => 'Payload mismatch for operation_id.'];

                    continue;
                }

                $results[] = [
                    'operation_id' => $opId,
                    'status' => 'replayed',
                    'code' => (int) $existing->status_code,
                    'result' => json_decode((string) $existing->response_body, true),
                ];

                continue;
            }

            try {
                $payload['client_operation_id'] = $opId;
                $outcome = match ($action) {
                    'finalize_sale' => $this->finalizeSale->execute($companyId, $outletId, $userId, $payload),
                    'save_running_order' => $this->saveRunningOrder->execute($companyId, $outletId, $userId, $payload),
                    default => throw new \InvalidArgumentException("Unsupported offline action: {$action}"),
                };

                DB::table('zolo_idempotency_keys')->insert([
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'device_id' => $deviceId,
                    'action' => $action,
                    'operation_id' => $opId,
                    'payload_hash' => $payloadHash,
                    'status_code' => 200,
                    'response_body' => json_encode($outcome, JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $results[] = ['operation_id' => $opId, 'status' => 'synced', 'code' => 200, 'result' => $outcome];
            } catch (Throwable $e) {
                $results[] = ['operation_id' => $opId, 'status' => 'error', 'code' => 422, 'message' => $e->getMessage()];
            }
        }

        return $results;
    }
}
