<?php

namespace App\Console\Commands;

use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Platform\Services\PlatformAuditService;
use App\Domain\Platform\Services\PlatformRbacService;
use App\Domain\Platform\Services\PlatformTotpService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One-time CLI command to bootstrap the initial isolated Platform Owner operator.
 * Disabled after initial setup unless invoked with explicit break-glass authorization.
 */
final class PlatformBootstrapOwnerCommand extends Command
{
    protected $signature = 'platform:bootstrap-owner
        {--email= : Operator email address}
        {--name=Platform Owner : Operator full name}
        {--password= : Initial password (min 12 chars); prompted if omitted}
        {--break-glass : Authorize creation of an additional owner after initial setup}
        {--reason= : Mandatory audit reason when using --break-glass}';

    protected $description = 'Create the initial isolated Platform Control Plane owner with Argon2id + TOTP MFA.';

    public function __construct(
        private readonly LegacyPasswordAdapter $passwords,
        private readonly PlatformTotpService $totp,
        private readonly PlatformRbacService $rbac,
        private readonly PlatformAuditService $audit,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! Schema::hasTable('platform_users') || ! Schema::hasTable('platform_roles')) {
            $this->error('Platform control-plane tables do not exist. Run migrations first.');

            return self::FAILURE;
        }

        $existingOwnerCount = DB::table('platform_role_assignments as pra')
            ->join('platform_roles as pr', 'pr.id', '=', 'pra.role_id')
            ->join('platform_users as pu', 'pu.id', '=', 'pra.platform_user_id')
            ->where('pr.slug', 'platform_owner')
            ->where('pu.status', 'active')
            ->whereNull('pra.revoked_at')
            ->count();

        $breakGlass = (bool) $this->option('break-glass');
        $reason = trim((string) ($this->option('reason') ?? ''));

        if ($existingOwnerCount > 0 && (! $breakGlass || strlen($reason) < 10)) {
            $this->error('Initial platform owner already exists. Re-running requires --break-glass and --reason (>= 10 chars).');

            return self::FAILURE;
        }

        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Platform owner email'))));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Valid email is required.');

            return self::FAILURE;
        }

        if (DB::table('platform_users')->where('email', $email)->exists()) {
            $this->error("Platform operator {$email} already exists.");

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: 'Platform Owner'));
        $password = (string) ($this->option('password') ?: $this->secret('Platform owner password (min 12 chars)'));

        if (strlen($password) < 12) {
            $this->error('Password must be at least 12 characters.');

            return self::FAILURE;
        }

        $userId = DB::transaction(function () use ($email, $name, $password): int {
            $now = now();
            $id = (int) DB::table('platform_users')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'email' => $email,
                'full_name' => $name,
                'password' => $this->passwords->hashPassword($password),
                'status' => 'active',
                'mfa_enforced' => true,
                'failed_attempts' => 0,
                'session_version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->rbac->assignRoleBySlug($id, 'platform_owner');

            return $id;
        });

        $mfa = $this->totp->provisionTotpAndRecoveryCodes($userId, $email);

        $this->audit->record(
            action: $breakGlass ? 'platform.owner.break_glass_bootstrapped' : 'platform.owner.bootstrapped',
            actorPlatformUserId: $userId,
            targetType: 'platform_user',
            targetId: $userId,
            after: [
                'break_glass' => $breakGlass,
                'reason' => $reason !== '' ? $reason : 'initial_bootstrap',
            ],
        );

        $this->info("Bootstrapped platform_owner #{$userId}.");
        $this->line('TOTP Secret (store securely, shown once): '.$mfa['secret']);
        $this->line('Recovery Codes (single-use, store offline): '.implode(', ', $mfa['recovery_codes']));

        return self::SUCCESS;
    }
}
