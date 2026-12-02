<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Services\TenantContext;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces scope-aware idempotency for offline and POS mutation requests.
 * Same key + same payload replays the original committed response; same key + different payload returns 409.
 */
final class IdempotencyMiddleware
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $operationId = $request->header('X-Idempotency-Key') ?? $request->input('client_operation_id');
        if (! is_string($operationId) || trim($operationId) === '') {
            return $next($request);
        }

        if (! Schema::hasTable('zolo_idempotency_keys')) {
            return $next($request);
        }

        $operationId = substr(trim($operationId), 0, 128);
        $companyId = $this->tenantContext->companyId() ?? 0;
        $outletId = $this->tenantContext->outletId() ?? 0;
        $deviceId = substr((string) ($request->header('X-Device-Id') ?? $request->input('device_id', 'web')), 0, 64);
        $action = substr($request->method().':'.$request->path(), 0, 191);
        $payloadHash = hash('sha256', (string) $request->getContent() !== '' ? (string) $request->getContent() : json_encode($request->except(['_token']), JSON_THROW_ON_ERROR));

        $existing = DB::table('zolo_idempotency_keys')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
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

            if ($existing->response_body !== null) {
                return response(
                    (string) $existing->response_body,
                    (int) $existing->status_code,
                    ['Content-Type' => 'application/json', 'X-Idempotent-Replay' => 'true']
                );
            }

            return response()->json([
                'message' => 'Operation is currently in progress.',
                'code' => 'IDEMPOTENCY_IN_PROGRESS',
            ], 409);
        }

        try {
            DB::table('zolo_idempotency_keys')->insert([
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'device_id' => $deviceId,
                'action' => $action,
                'operation_id' => $operationId,
                'payload_hash' => $payloadHash,
                'status_code' => 0,
                'response_body' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            $retry = DB::table('zolo_idempotency_keys')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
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

        /** @var Response $response */
        $response = $next($request);

        if ($response->getStatusCode() >= 500) {
            DB::table('zolo_idempotency_keys')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('device_id', $deviceId)
                ->where('action', $action)
                ->where('operation_id', $operationId)
                ->delete();
        } else {
            DB::table('zolo_idempotency_keys')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('device_id', $deviceId)
                ->where('action', $action)
                ->where('operation_id', $operationId)
                ->update([
                    'status_code' => $response->getStatusCode(),
                    'response_body' => $response->getContent(),
                    'updated_at' => now(),
                ]);
        }

        return $response;
    }
}
