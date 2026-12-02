<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Two-person approval workflow for sensitive platform control-plane mutations.
 */
final class PlatformActionApprovalService
{
    public function __construct(
        private readonly PlatformAuditService $audit,
        private readonly PlatformTotpService $totp,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createRequest(
        PlatformUser $requester,
        string $actionType,
        string $targetType,
        string|int $targetId,
        array $payload,
        string $reason,
        string $idempotencyKey,
        int $ttlMinutes = 60,
        ?Request $request = null,
    ): array {
        $existing = DB::table('platform_action_requests')
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return (array) $existing;
        }

        $canonicalPayload = $this->canonicalJson($payload);
        $requestHash = $this->computeRequestHash($actionType, $targetType, (string) $targetId, $canonicalPayload, $reason);
        $uuid = (string) Str::uuid();
        $now = now();

        $id = (int) DB::table('platform_action_requests')->insertGetId([
            'request_uuid' => $uuid,
            'requester_id' => $requester->id,
            'approver_id' => null,
            'action_type' => $actionType,
            'target_type' => $targetType,
            'target_id' => (string) $targetId,
            'payload_json' => $canonicalPayload,
            'request_hash' => $requestHash,
            'reason' => $reason,
            'idempotency_key' => $idempotencyKey,
            'state' => 'pending',
            'expires_at' => $now->copy()->addMinutes(max(5, min($ttlMinutes, 1440))),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->audit->record(
            action: 'platform.approval.requested',
            actorPlatformUserId: $requester->id,
            targetType: 'platform_action_request',
            targetId: $uuid,
            after: [
                'action_type' => $actionType,
                'target_type' => $targetType,
                'target_id' => (string) $targetId,
                'reason' => $reason,
                'request_hash' => $requestHash,
            ],
            request: $request,
        );

        return (array) DB::table('platform_action_requests')->where('id', $id)->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function approveAndExecute(
        PlatformUser $approver,
        string $requestUuid,
        ?string $expectedHash = null,
        ?Request $request = null,
    ): array {
        return DB::transaction(function () use ($approver, $requestUuid, $expectedHash, $request): array {
            $row = DB::table('platform_action_requests')
                ->where('request_uuid', $requestUuid)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                throw new RuntimeException('Approval request not found.', 404);
            }

            if ((int) $row->requester_id === (int) $approver->id) {
                throw new RuntimeException('Requester cannot approve their own action request.', 403);
            }

            if ($row->state === 'executed') {
                return ['already_executed' => true, 'request' => (array) $row];
            }

            if ($row->state !== 'pending') {
                throw new RuntimeException("Action request is in non-approvable state: {$row->state}.", 409);
            }

            if (now()->greaterThan($row->expires_at)) {
                DB::table('platform_action_requests')
                    ->where('id', $row->id)
                    ->update(['state' => 'expired', 'updated_at' => now()]);

                throw new RuntimeException('Approval request has expired.', 409);
            }

            $recomputedHash = $this->computeRequestHash(
                (string) $row->action_type,
                (string) $row->target_type,
                (string) $row->target_id,
                (string) $row->payload_json,
                (string) $row->reason,
            );

            if (! hash_equals((string) $row->request_hash, $recomputedHash)) {
                throw new RuntimeException('Approval request integrity hash mismatch.', 409);
            }

            if ($expectedHash !== null && ! hash_equals((string) $row->request_hash, $expectedHash)) {
                throw new RuntimeException('Expected request hash does not match immutable request.', 409);
            }

            $correlationId = $request?->attributes->get('correlation_id');
            if (! is_string($correlationId) || $correlationId === '') {
                $correlationId = (string) Str::uuid();
            }

            /** @var array<string, mixed> $payload */
            $payload = json_decode((string) $row->payload_json, true) ?? [];

            $summary = $this->executeApprovedAction(
                (string) $row->action_type,
                (string) $row->target_type,
                (string) $row->target_id,
                $payload,
                (string) $row->reason,
                (int) $approver->id,
                (int) $row->id,
                $correlationId,
            );

            $now = now();
            DB::table('platform_action_requests')
                ->where('id', $row->id)
                ->update([
                    'approver_id' => $approver->id,
                    'state' => 'executed',
                    'approved_at' => $now,
                    'executed_at' => $now,
                    'result_correlation_id' => $correlationId,
                    'result_summary' => json_encode($summary, JSON_UNESCAPED_SLASHES),
                    'updated_at' => $now,
                ]);

            $this->audit->record(
                action: 'platform.approval.executed',
                actorPlatformUserId: $approver->id,
                targetType: (string) $row->target_type,
                targetId: (string) $row->target_id,
                after: [
                    'request_uuid' => $requestUuid,
                    'action_type' => $row->action_type,
                    'requester_id' => $row->requester_id,
                    'approver_id' => $approver->id,
                    'summary' => $summary,
                ],
                request: $request,
            );

            return [
                'already_executed' => false,
                'request' => (array) DB::table('platform_action_requests')->where('id', $row->id)->first(),
                'result' => $summary,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function reject(PlatformUser $reviewer, string $requestUuid, string $reason, ?Request $request = null): array
    {
        return DB::transaction(function () use ($reviewer, $requestUuid, $reason, $request): array {
            $row = DB::table('platform_action_requests')
                ->where('request_uuid', $requestUuid)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                throw new RuntimeException('Approval request not found.', 404);
            }
            if ((int) $row->requester_id === (int) $reviewer->id) {
                throw new RuntimeException('Requester cannot reject as independent reviewer.', 403);
            }
            if ($row->state !== 'pending') {
                throw new RuntimeException("Action request is already {$row->state}.", 409);
            }

            DB::table('platform_action_requests')
                ->where('id', $row->id)
                ->update([
                    'approver_id' => $reviewer->id,
                    'state' => 'rejected',
                    'result_summary' => json_encode(['rejected_reason' => $reason], JSON_UNESCAPED_SLASHES),
                    'updated_at' => now(),
                ]);

            $this->audit->record(
                action: 'platform.approval.rejected',
                actorPlatformUserId: $reviewer->id,
                targetType: 'platform_action_request',
                targetId: $requestUuid,
                after: ['reason' => $reason],
                request: $request,
            );

            return (array) DB::table('platform_action_requests')->where('id', $row->id)->first();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function executeApprovedAction(
        string $actionType,
        string $targetType,
        string $targetId,
        array $payload,
        string $reason,
        int $approverId,
        int $requestId,
        string $correlationId,
    ): array {
        $now = now();

        return match ($actionType) {
            'tenant.archive' => $this->transitionCompanyLifecycle((int) $targetId, 'archived', $reason, $approverId, $correlationId),
            'tenant.security_suspend' => $this->transitionCompanyLifecycle((int) $targetId, 'suspended', $reason, $approverId, $correlationId),
            'support.session_grant' => $this->activateSupportSession($targetId, $approverId, $requestId),
            'billing.credit_adjustment' => $this->applyBillingCreditAdjustment((int) $targetId, $payload, $reason, $approverId, $correlationId),
            'platform.mfa_reset' => $this->resetPlatformUserMfa((int) $targetId),
            'feature_flag.global_toggle' => $this->applyFeatureFlag((string) $targetId, $payload, $approverId),
            default => [
                'status' => 'recorded',
                'action_type' => $actionType,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'executed_at' => $now->toIso8601String(),
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function transitionCompanyLifecycle(
        int $companyId,
        string $toState,
        string $reason,
        int $actorId,
        string $correlationId,
    ): array {
        $company = DB::table('tbl_companies')->where('id', $companyId)->lockForUpdate()->first();
        if ($company === null) {
            throw new RuntimeException('Target tenant company not found.', 404);
        }

        $fromState = (string) ($company->lifecycle_status ?? 'active');
        DB::table('tbl_companies')
            ->where('id', $companyId)
            ->update([
                'lifecycle_status' => $toState,
                'is_active' => in_array($toState, ['suspended', 'archived'], true) ? 0 : 1,
            ]);

        if (DB::getSchemaBuilder()->hasTable('saas_subscriptions')) {
            DB::table('saas_subscriptions')
                ->where('company_id', $companyId)
                ->update(['status' => $toState, 'updated_at' => now()]);
        }

        DB::table('tenant_lifecycle_events')->insert([
            'company_id' => $companyId,
            'from_state' => $fromState,
            'to_state' => $toState,
            'actor_type' => 'platform_user',
            'actor_id' => $actorId,
            'reason' => $reason,
            'correlation_id' => $correlationId,
            'created_at' => now(),
        ]);

        return ['company_id' => $companyId, 'from_state' => $fromState, 'to_state' => $toState];
    }

    /**
     * @return array<string, mixed>
     */
    private function activateSupportSession(string $sessionUuid, int $approverId, int $requestId): array
    {
        $session = DB::table('tenant_support_sessions')
            ->where('session_uuid', $sessionUuid)
            ->lockForUpdate()
            ->first();

        if ($session === null) {
            throw new RuntimeException('Support session not found.', 404);
        }

        if (! (bool) $session->tenant_consent_granted && ! (bool) $session->emergency_legal_basis) {
            throw new RuntimeException('Support session requires tenant consent or emergency legal basis before activation.', 409);
        }

        $starts = now();
        $expires = $starts->copy()->addMinutes(30);

        DB::table('tenant_support_sessions')
            ->where('id', $session->id)
            ->update([
                'approved_by_platform_user_id' => $approverId,
                'action_request_id' => $requestId,
                'starts_at' => $starts,
                'expires_at' => $expires,
                'updated_at' => $starts,
            ]);

        return [
            'session_uuid' => $sessionUuid,
            'starts_at' => $starts->toIso8601String(),
            'expires_at' => $expires->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyBillingCreditAdjustment(
        int $companyId,
        array $payload,
        string $reason,
        int $approverId,
        string $correlationId,
    ): array {
        $extendDays = (int) ($payload['extend_days'] ?? 0);
        if ($extendDays > 0 && DB::getSchemaBuilder()->hasTable('saas_subscriptions')) {
            $sub = DB::table('saas_subscriptions')->where('company_id', $companyId)->lockForUpdate()->first();
            if ($sub !== null) {
                $base = $sub->current_period_end ? Carbon::parse((string) $sub->current_period_end) : now();
                $newEnd = $base->greaterThan(now()) ? $base->addDays($extendDays) : now()->addDays($extendDays);
                DB::table('saas_subscriptions')
                    ->where('id', $sub->id)
                    ->update([
                        'current_period_end' => $newEnd,
                        'status' => 'active',
                        'entitlement_revision' => ((int) $sub->entitlement_revision) + 1,
                        'updated_at' => now(),
                    ]);
            }
        }

        if (DB::getSchemaBuilder()->hasTable('saas_subscription_events')) {
            DB::table('saas_subscription_events')->insert([
                'company_id' => $companyId,
                'event_type' => 'manual_adjustment_applied',
                'payload_json' => json_encode([
                    'reason' => $reason,
                    'approver_id' => $approverId,
                    'credit_minor' => (int) ($payload['credit_minor'] ?? 0),
                    'extend_days' => $extendDays,
                    'correlation_id' => $correlationId,
                ], JSON_UNESCAPED_SLASHES),
                'created_at' => now(),
            ]);
        }

        return [
            'company_id' => $companyId,
            'credit_minor' => (int) ($payload['credit_minor'] ?? 0),
            'extend_days' => $extendDays,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resetPlatformUserMfa(int $platformUserId): array
    {
        $user = DB::table('platform_users')->where('id', $platformUserId)->first();
        if ($user === null) {
            throw new RuntimeException('Platform user not found.', 404);
        }

        DB::table('platform_mfa_factors')
            ->where('platform_user_id', $platformUserId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        $provisioned = $this->totp->provisionTotpAndRecoveryCodes($platformUserId, (string) $user->email);

        DB::table('platform_users')
            ->where('id', $platformUserId)
            ->update([
                'session_version' => ((int) $user->session_version) + 1,
                'updated_at' => now(),
            ]);

        return [
            'platform_user_id' => $platformUserId,
            'mfa_reset' => true,
            'recovery_codes_generated' => count($provisioned['recovery_codes']),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyFeatureFlag(string $flagKey, array $payload, int $approverId): array
    {
        $companyId = isset($payload['company_id']) ? (int) $payload['company_id'] : null;
        $scopeType = $companyId !== null ? 'tenant' : 'global';
        $scopeTarget = $companyId !== null ? 'tenant:'.$companyId : 'global';
        $valueType = (string) ($payload['value_type'] ?? 'boolean');
        $valuePayload = is_string($payload['value'] ?? null)
            ? (string) $payload['value']
            : (json_encode($payload['value'] ?? false, JSON_UNESCAPED_SLASHES) ?: 'false');

        $existing = DB::table('platform_feature_flags')
            ->where('flag_key', $flagKey)
            ->where('scope_target_key', $scopeTarget)
            ->first();

        if ($existing === null) {
            DB::table('platform_feature_flags')->insert([
                'flag_key' => $flagKey,
                'scope_type' => $scopeType,
                'company_id' => $companyId,
                'scope_target_key' => $scopeTarget,
                'value_type' => $valueType,
                'value_payload' => $valuePayload,
                'version' => 1,
                'updated_by_platform_user_id' => $approverId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('platform_feature_flags')
                ->where('id', $existing->id)
                ->update([
                    'value_type' => $valueType,
                    'value_payload' => $valuePayload,
                    'version' => ((int) $existing->version) + 1,
                    'updated_by_platform_user_id' => $approverId,
                    'updated_at' => now(),
                ]);
        }

        return ['flag_key' => $flagKey, 'scope' => $scopeTarget];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function canonicalJson(array $data): string
    {
        ksort($data);

        return json_encode($data, JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    private function computeRequestHash(
        string $actionType,
        string $targetType,
        string $targetId,
        string $canonicalPayload,
        string $reason,
    ): string {
        return hash('sha256', implode('|', [
            $actionType,
            $targetType,
            $targetId,
            $canonicalPayload,
            $reason,
        ]));
    }
}
