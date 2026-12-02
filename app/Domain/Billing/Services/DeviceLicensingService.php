<?php

namespace App\Domain\Billing\Services;

use App\Domain\Identity\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Manages opaque POS device registrations, quota-checked pairing codes, online revocation,
 * and Ed25519 asymmetrically signed short-TTL offline capability leases.
 */
final class DeviceLicensingService
{
    /**
     * @var array<string, array<int, string>>
     */
    private const CAPABILITIES_BY_TYPE = [
        'cashier' => ['pos.sell', 'pos.hold', 'pos.offline_cash', 'print.receipt'],
        'waiter' => ['pos.order', 'table.manage', 'print.kot'],
        'kds' => ['kitchen.view', 'kitchen.bump'],
        'bar' => ['bar.view', 'bar.bump'],
        'display' => ['display.status'],
        'bridge' => ['print.bridge'],
        'kiosk' => ['kiosk.order', 'print.receipt'],
    ];

    /**
     * Offline actions are strictly limited to local cash/KOT queueing.
     * Refunds, price changes, subscription admin, and device reassignments stay online-only.
     *
     * @var array<int, string>
     */
    private const OFFLINE_ALLOWED_ACTIONS = [
        'cash_sale',
        'local_kot',
        'offline_queue',
        'print_receipt',
    ];

    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly SaasPlanBackfillService $planBackfill,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function createPairingCode(
        int $companyId,
        int $outletId,
        string $deviceType,
        string $deviceName,
        ?int $counterId = null,
    ): array {
        if (! isset(self::CAPABILITIES_BY_TYPE[$deviceType])) {
            throw new RuntimeException('Unsupported POS device type.', 422);
        }

        return $this->entitlements->runWithQuotaSlot($companyId, 'devices', function () use (
            $companyId,
            $outletId,
            $deviceType,
            $deviceName,
            $counterId,
        ): array {
            $outletExists = DB::table('tbl_outlets')
                ->where('id', $outletId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->exists();

            if (! $outletExists) {
                throw new RuntimeException('Target outlet does not belong to tenant.', 404);
            }

            if ($counterId !== null) {
                $counterExists = DB::table('tbl_counters')
                    ->where('id', $counterId)
                    ->where('company_id', $companyId)
                    ->where('outlet_id', $outletId)
                    ->where('del_status', 'Live')
                    ->exists();
                if (! $counterExists) {
                    throw new RuntimeException('Counter does not belong to outlet.', 422);
                }
            }

            $deviceUuid = (string) Str::uuid();
            $pairingCode = strtoupper(Str::random(4).'-'.Str::random(4));
            $now = now();
            $expiresAt = $now->copy()->addMinutes(15);

            DB::table('saas_device_registrations')->insert([
                'device_uuid' => $deviceUuid,
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'counter_id' => $counterId,
                'device_type' => $deviceType,
                'device_name' => trim($deviceName),
                'allowed_capabilities_json' => json_encode(self::CAPABILITIES_BY_TYPE[$deviceType], JSON_UNESCAPED_SLASHES),
                'pairing_code_hash' => hash('sha256', $pairingCode),
                'pairing_expires_at' => $expiresAt,
                'status' => 'pending_pair',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'device_uuid' => $deviceUuid,
                'pairing_code' => $pairingCode,
                'expires_at' => $expiresAt->toIso8601String(),
                'device_type' => $deviceType,
                'capabilities' => self::CAPABILITIES_BY_TYPE[$deviceType],
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function completePairing(string $pairingCode, string $appVersion = '1.0.0'): array
    {
        $codeHash = hash('sha256', strtoupper(trim($pairingCode)));

        return DB::transaction(function () use ($codeHash, $appVersion): array {
            $device = DB::table('saas_device_registrations')
                ->where('pairing_code_hash', $codeHash)
                ->lockForUpdate()
                ->first();

            if ($device === null || $device->status !== 'pending_pair') {
                throw new RuntimeException('Invalid or already consumed pairing code.', 422);
            }

            if ($device->pairing_expires_at === null || now()->greaterThan($device->pairing_expires_at)) {
                throw new RuntimeException('Pairing code has expired.', 422);
            }

            $companyId = (int) $device->company_id;
            $sub = DB::table('saas_subscriptions')->where('company_id', $companyId)->lockForUpdate()->first();
            if ($sub === null) {
                throw new RuntimeException('Tenant subscription not found.', 402);
            }

            $this->entitlements->assertOperationAllowed($companyId, 'admin_write');

            $activeDevices = (int) DB::table('saas_device_registrations')
                ->where('company_id', $companyId)
                ->where('status', 'active')
                ->count();

            $snapshot = $this->entitlements->getTenantSubscriptionSnapshot($companyId);
            $rule = $snapshot['entitlements']['devices'] ?? null;
            if (! is_array($rule) || ($rule['type'] === 'limit' && $activeDevices >= (int) ($rule['limit'] ?? 0))) {
                throw new RuntimeException('Active device quota exceeded for subscription plan.', 402);
            }

            $rawCredential = 'zdev_'.Str::random(48);
            $now = now();

            DB::table('saas_device_registrations')
                ->where('id', $device->id)
                ->update([
                    'pairing_code_hash' => null,
                    'pairing_expires_at' => null,
                    'paired_at' => $now,
                    'credential_hash' => hash('sha256', $rawCredential),
                    'status' => 'active',
                    'last_seen_at' => $now,
                    'app_version' => substr(trim($appVersion), 0, 40),
                    'updated_at' => $now,
                ]);

            $this->planBackfill->reconcileCompanyUsage(DB::connection(), $companyId);

            return [
                'device_uuid' => (string) $device->device_uuid,
                'device_token' => $rawCredential,
                'company_id' => $companyId,
                'outlet_id' => (int) $device->outlet_id,
                'counter_id' => $device->counter_id !== null ? (int) $device->counter_id : null,
                'device_type' => (string) $device->device_type,
                'capabilities' => json_decode((string) $device->allowed_capabilities_json, true) ?? [],
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyDeviceCredential(string $deviceUuid, string $rawToken, TenantContext $context): array
    {
        $device = DB::table('saas_device_registrations')
            ->where('device_uuid', $deviceUuid)
            ->first();

        if ($device === null || $device->status !== 'active' || empty($device->credential_hash)) {
            throw new RuntimeException('Device is unregistered or revoked.', 401);
        }

        if ((int) $device->company_id !== $context->requireCompanyId() || (int) $device->outlet_id !== $context->requireOutletId()) {
            throw new RuntimeException('Device cannot cross tenant or outlet boundaries.', 403);
        }

        if (! hash_equals((string) $device->credential_hash, hash('sha256', $rawToken))) {
            throw new RuntimeException('Invalid device credential.', 401);
        }

        DB::table('saas_device_registrations')
            ->where('id', $device->id)
            ->update(['last_seen_at' => now()]);

        return (array) $device;
    }

    public function revokeDevice(int $companyId, string $deviceUuid, string $reason): void
    {
        DB::transaction(function () use ($companyId, $deviceUuid, $reason): void {
            $device = DB::table('saas_device_registrations')
                ->where('device_uuid', $deviceUuid)
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->first();

            if ($device === null) {
                throw new RuntimeException('Device registration not found.', 404);
            }

            $now = now();
            DB::table('saas_device_registrations')
                ->where('id', $device->id)
                ->update([
                    'status' => 'revoked',
                    'credential_hash' => null,
                    'pairing_code_hash' => null,
                    'revoked_at' => $now,
                    'revoke_reason' => substr($reason, 0, 255),
                    'updated_at' => $now,
                ]);

            DB::table('saas_device_leases')
                ->where('device_id', $device->id)
                ->where('status', 'active')
                ->update(['status' => 'revoked', 'updated_at' => $now]);

            $this->planBackfill->reconcileCompanyUsage(DB::connection(), $companyId);
        });
    }

    /**
     * Issues a short-lived Ed25519-signed offline capability lease bound to tenant/outlet/device/actor.
     *
     * @return array<string, mixed>
     */
    public function issueOfflineLease(
        int $companyId,
        int $outletId,
        int $userId,
        string $deviceUuid,
        ?int $counterId = null,
    ): array {
        $this->entitlements->assertOperationAllowed($companyId, 'new_sale');

        return DB::transaction(function () use ($companyId, $outletId, $userId, $deviceUuid, $counterId): array {
            $device = DB::table('saas_device_registrations')
                ->where('device_uuid', $deviceUuid)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->lockForUpdate()
                ->first();

            if ($device === null || $device->status !== 'active') {
                throw new RuntimeException('Active paired device is required for offline lease.', 403);
            }

            if ($device->device_type !== 'cashier') {
                throw new RuntimeException('Offline cash-sale lease only permitted for cashier devices.', 403);
            }

            $sub = DB::table('saas_subscriptions')->where('company_id', $companyId)->first();
            $revision = (int) ($sub->entitlement_revision ?? 1);

            $now = now();
            $maxHours = max(1, min(24, (int) config('zolo.offline_licensing.max_lease_hours', 24)));
            $expiresAt = $now->copy()->addHours($maxHours);
            $leaseUuid = (string) Str::uuid();
            $nonce = (string) Str::uuid();

            $payload = [
                'iss' => 'zolo-pos-server',
                'aud' => 'zolo-pos-offline-client',
                'lease_uuid' => $leaseUuid,
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'device_uuid' => (string) $device->device_uuid,
                'actor_user_id' => $userId,
                'counter_id' => $counterId ?? $device->counter_id,
                'allowed_actions' => self::OFFLINE_ALLOWED_ACTIONS,
                'entitlement_revision' => $revision,
                'nonce' => $nonce,
                'issued_at' => $now->timestamp,
                'expires_at' => $expiresAt->timestamp,
            ];

            $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '{}';
            $payloadB64 = rtrim(strtr(base64_encode($payloadJson), '+/', '-_'), '=');
            [$secretKey, $publicKey] = $this->resolveSigningKeypair();
            $signature = sodium_crypto_sign_detached($payloadB64, $secretKey);
            $signatureB64 = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

            DB::table('saas_device_leases')
                ->where('device_id', $device->id)
                ->where('status', 'active')
                ->update(['status' => 'superseded', 'updated_at' => $now]);

            DB::table('saas_device_leases')->insert([
                'lease_uuid' => $leaseUuid,
                'device_id' => $device->id,
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'actor_user_id' => $userId,
                'counter_id' => $counterId ?? $device->counter_id,
                'allowed_actions_json' => json_encode(self::OFFLINE_ALLOWED_ACTIONS, JSON_UNESCAPED_SLASHES),
                'entitlement_revision' => $revision,
                'nonce' => $nonce,
                'issued_at' => $now,
                'expires_at' => $expiresAt,
                'last_monotonic_ms' => 0,
                'payload_b64' => $payloadB64,
                'signature_b64' => $signatureB64,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'lease_uuid' => $leaseUuid,
                'payload_b64' => $payloadB64,
                'signature_b64' => $signatureB64,
                'public_key_b64' => base64_encode($publicKey),
                'expires_at' => $expiresAt->toIso8601String(),
                'allowed_actions' => self::OFFLINE_ALLOWED_ACTIONS,
            ];
        });
    }

    /**
     * Verifies Ed25519 signature, device/tenant ownership, expiry, and monotonic clock rollback.
     * Quarantines suspect leases without deleting pending sales.
     *
     * @return array{valid: bool, quarantine: bool, reason: string|null, lease_uuid: string|null}
     */
    public function verifyOfflineLeaseReconnect(
        string $payloadB64,
        string $signatureB64,
        int $companyId,
        int $outletId,
        int $reportedMonotonicMs = 0,
    ): array {
        [, $publicKey] = $this->resolveSigningKeypair();

        $sigBin = base64_decode(strtr($signatureB64, '-_', '+/'), true);
        $payloadRaw = base64_decode(strtr($payloadB64, '-_', '+/'), true);

        if ($sigBin === false || $payloadRaw === false || strlen($sigBin) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return ['valid' => false, 'quarantine' => true, 'reason' => 'malformed_lease_encoding', 'lease_uuid' => null];
        }

        if (! sodium_crypto_sign_verify_detached($sigBin, $payloadB64, $publicKey)) {
            return ['valid' => false, 'quarantine' => true, 'reason' => 'invalid_ed25519_signature', 'lease_uuid' => null];
        }

        /** @var array<string, mixed>|null $claims */
        $claims = json_decode($payloadRaw, true);
        if (! is_array($claims) || empty($claims['lease_uuid'])) {
            return ['valid' => false, 'quarantine' => true, 'reason' => 'invalid_lease_claims', 'lease_uuid' => null];
        }

        $leaseUuid = (string) $claims['lease_uuid'];
        if ((int) ($claims['company_id'] ?? 0) !== $companyId || (int) ($claims['outlet_id'] ?? 0) !== $outletId) {
            return ['valid' => false, 'quarantine' => true, 'reason' => 'cross_tenant_or_outlet_lease', 'lease_uuid' => $leaseUuid];
        }

        $lease = DB::table('saas_device_leases as sdl')
            ->join('saas_device_registrations as sdr', 'sdr.id', '=', 'sdl.device_id')
            ->where('sdl.lease_uuid', $leaseUuid)
            ->where('sdl.company_id', $companyId)
            ->first(['sdl.*', 'sdr.status as device_status']);

        if ($lease === null || $lease->status === 'revoked' || $lease->device_status !== 'active') {
            return ['valid' => false, 'quarantine' => true, 'reason' => 'lease_or_device_revoked', 'lease_uuid' => $leaseUuid];
        }

        if ($reportedMonotonicMs > 0 && $reportedMonotonicMs < (int) $lease->last_monotonic_ms) {
            DB::table('saas_device_leases')
                ->where('id', $lease->id)
                ->update(['status' => 'quarantined', 'quarantine_reason' => 'clock_rollback_detected', 'updated_at' => now()]);

            return ['valid' => false, 'quarantine' => true, 'reason' => 'clock_rollback_detected', 'lease_uuid' => $leaseUuid];
        }

        if (time() > (int) ($claims['expires_at'] ?? 0) || now()->greaterThan($lease->expires_at)) {
            DB::table('saas_device_leases')
                ->where('id', $lease->id)
                ->update(['status' => 'quarantined', 'quarantine_reason' => 'lease_expired_before_reconnect', 'updated_at' => now()]);

            return ['valid' => false, 'quarantine' => true, 'reason' => 'lease_expired', 'lease_uuid' => $leaseUuid];
        }

        if ($reportedMonotonicMs > (int) $lease->last_monotonic_ms) {
            DB::table('saas_device_leases')
                ->where('id', $lease->id)
                ->update(['last_monotonic_ms' => $reportedMonotonicMs, 'updated_at' => now()]);
        }

        return ['valid' => true, 'quarantine' => false, 'reason' => null, 'lease_uuid' => $leaseUuid];
    }

    /**
     * @return array{0: non-empty-string, 1: non-empty-string}
     */
    private function resolveSigningKeypair(): array
    {
        $secretB64 = (string) config('zolo.offline_licensing.signing_secret_b64', '');
        $publicB64 = (string) config('zolo.offline_licensing.public_key_b64', '');

        if ($secretB64 !== '' && $publicB64 !== '') {
            $secret = base64_decode($secretB64, true);
            $public = base64_decode($publicB64, true);
            if ($secret !== false && $secret !== '' && $public !== false && $public !== '') {
                return [$secret, $public];
            }
        }

        $appKey = (string) config('app.key', 'zolo-pos-offline-seed');
        $seed = hash('sha256', 'ed25519-offline-lease|'.$appKey, true);
        $keypair = sodium_crypto_sign_seed_keypair($seed);

        /** @var non-empty-string $secretKey */
        $secretKey = sodium_crypto_sign_secretkey($keypair);
        /** @var non-empty-string $publicKey */
        $publicKey = sodium_crypto_sign_publickey($keypair);

        return [$secretKey, $publicKey];
    }
}
