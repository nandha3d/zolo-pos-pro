<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Services\QrTokenService;
use App\Domain\Identity\Services\TenantContext;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces mandatory actor-bound, lease-recovered idempotency on financial, device,
 * inventory, and offline mutation endpoints. Never bypasses on missing keys or missing schema.
 */
final class IdempotencyMiddleware
{
    private const int LEASE_SECONDS = 60;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly QrTokenService $qrTokens,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $rawKey = $request->header('X-Idempotency-Key') ?? $request->input('client_operation_id');
        if (! is_string($rawKey) || strlen(trim($rawKey)) < 8) {
            return response()->json([
                'message' => 'High-entropy X-Idempotency-Key or client_operation_id (min 8 chars) is required.',
                'code' => 'IDEMPOTENCY_KEY_REQUIRED',
            ], 422);
        }

        if (! Schema::hasTable('zolo_idempotency_keys')) {
            return response()->json([
                'message' => 'Idempotency store unavailable.',
                'code' => 'IDEMPOTENCY_STORE_UNAVAILABLE',
            ], 503);
        }

        [$companyId, $outletId, $principalKey] = $this->resolveScope($request);
        if ($companyId <= 0 || $outletId <= 0 || $principalKey === '') {
            return response()->json(['message' => 'Authorized tenant and principal scope required.'], 403);
        }

        $operationId = substr(trim($rawKey), 0, 128);
        $deviceId = substr((string) ($request->header('X-Device-Id') ?? $request->input('device_id', 'web')), 0, 64);
        $action = substr($request->method().':'.$request->path(), 0, 191);
        $payloadHash = $this->canonicalPayloadHash($request);

        $existing = DB::table('zolo_idempotency_keys')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('principal_key', $principalKey)
            ->where('device_id', $deviceId)
            ->where('action', $action)
            ->where('operation_id', $operationId)
            ->first();

        if ($existing !== null) {
            if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                return response()->json([
                    'message' => 'Idempotency key conflict: payload differs from original operation.',
                    'code' => 'IDEMPOTENCY_CONFLICT',
                ], 409);
            }

            if ($existing->response_body !== null && (int) $existing->status_code > 0 && (int) $existing->status_code < 500) {
                return response(
                    (string) $existing->response_body,
                    (int) $existing->status_code,
                    ['Content-Type' => 'application/json', 'X-Idempotent-Replay' => 'true']
                );
            }

            $leaseValid = $existing->locked_until !== null && now()->isBefore((string) $existing->locked_until);
            if ($leaseValid) {
                return response()->json([
                    'message' => 'Operation is currently in progress.',
                    'code' => 'IDEMPOTENCY_IN_PROGRESS',
                ], 409);
            }

            // Lease expired after crash; re-acquire lease atomically before retrying execution
            DB::table('zolo_idempotency_keys')
                ->where('id', $existing->id)
                ->update([
                    'locked_until' => now()->addSeconds(self::LEASE_SECONDS),
                    'updated_at' => now(),
                ]);
        } else {
            try {
                DB::table('zolo_idempotency_keys')->insert([
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'principal_key' => $principalKey,
                    'device_id' => $deviceId,
                    'action' => $action,
                    'operation_id' => $operationId,
                    'payload_hash' => $payloadHash,
                    'locked_until' => now()->addSeconds(self::LEASE_SECONDS),
                    'status_code' => 0,
                    'response_body' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (QueryException) {
                $retry = DB::table('zolo_idempotency_keys')
                    ->where('company_id', $companyId)
                    ->where('outlet_id', $outletId)
                    ->where('principal_key', $principalKey)
                    ->where('device_id', $deviceId)
                    ->where('action', $action)
                    ->where('operation_id', $operationId)
                    ->first();

                if ($retry !== null && hash_equals((string) $retry->payload_hash, $payloadHash) && $retry->response_body !== null) {
                    return response(
                        (string) $retry->response_body,
                        (int) $retry->status_code,
                        ['Content-Type' => 'application/json', 'X-Idempotent-Replay' => 'true']
                    );
                }

                return response()->json(['message' => 'Concurrent operation conflict.'], 409);
            }
        }

        /** @var Response $response */
        $response = $next($request);

        if ($response->getStatusCode() >= 500) {
            DB::table('zolo_idempotency_keys')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('principal_key', $principalKey)
                ->where('device_id', $deviceId)
                ->where('action', $action)
                ->where('operation_id', $operationId)
                ->update([
                    'status_code' => $response->getStatusCode(),
                    'locked_until' => now()->subSecond(),
                    'updated_at' => now(),
                ]);
        } else {
            DB::table('zolo_idempotency_keys')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('principal_key', $principalKey)
                ->where('device_id', $deviceId)
                ->where('action', $action)
                ->where('operation_id', $operationId)
                ->update([
                    'status_code' => $response->getStatusCode(),
                    'response_body' => $response->getContent(),
                    'locked_until' => null,
                    'updated_at' => now(),
                ]);
        }

        return $response;
    }

    /**
     * @return array{0: int, 1: int, 2: string}
     */
    private function resolveScope(Request $request): array
    {
        $user = $request->user();
        if ($user !== null) {
            $companyId = $this->tenantContext->companyId() ?? 0;
            $outletId = $this->tenantContext->outletId() ?? 0;

            return [$companyId, $outletId, 'user:'.$user->getAuthIdentifier()];
        }

        $qrToken = $request->route('token');
        if (is_string($qrToken) && $qrToken !== '') {
            $resolved = $this->qrTokens->resolve($qrToken, 'self_order');
            if ($resolved !== null) {
                return [
                    (int) data_get($resolved, 'company_id', 0),
                    (int) data_get($resolved, 'outlet_id', 0),
                    'qr:'.substr(hash('sha256', $qrToken), 0, 16),
                ];
            }
        }

        return [0, 0, ''];
    }

    private function canonicalPayloadHash(Request $request): string
    {
        $raw = (string) $request->getContent();
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $sorted = $this->ksortRecursive($decoded);

                return hash('sha256', json_encode($sorted, JSON_THROW_ON_ERROR));
            }

            return hash('sha256', $raw);
        }

        $sorted = $this->ksortRecursive($request->except(['_token']));

        return hash('sha256', json_encode($sorted, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function ksortRecursive(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->ksortRecursive($value);
            }
        }

        return $data;
    }
}
