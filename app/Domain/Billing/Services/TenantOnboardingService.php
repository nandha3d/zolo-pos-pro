<?php

namespace App\Domain\Billing\Services;

use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Identity\Services\TenantBackfillService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * State-machine driven SaaS tenant onboarding:
 * pending_verification -> provisioning -> trial/active.
 */
final class TenantOnboardingService
{
    public function __construct(
        private readonly LegacyPasswordAdapter $passwords,
        private readonly TenantBackfillService $backfill,
        private readonly SaasPlanBackfillService $planBackfill,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function registerPendingTenant(array $input, bool $autoVerifyForPlatform = false): array
    {
        $email = strtolower(trim((string) $input['email_address']));

        return DB::transaction(function () use ($input, $email, $autoVerifyForPlatform): array {
            $duplicate = DB::table('tbl_users')
                ->where('email_address', $email)
                ->where('del_status', 'Live')
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw new RuntimeException('Email address is already registered.', 422);
            }

            $planQuery = DB::table('saas_plan_versions as pv')
                ->join('saas_plans as p', 'p.id', '=', 'pv.plan_id')
                ->where('pv.state', 'published')
                ->orderByDesc('pv.version_number');

            $plan = null;
            if (! empty($input['saas_plan_id'])) {
                $plan = (clone $planQuery)->where('p.id', (int) $input['saas_plan_id'])->first(['p.*', 'pv.id as version_id', 'pv.trial_days', 'pv.price_minor', 'pv.currency_code']);
            } elseif (! empty($input['plan_id'])) {
                $plan = (clone $planQuery)->where('p.legacy_pricing_plan_id', (int) $input['plan_id'])->first(['p.*', 'pv.id as version_id', 'pv.trial_days', 'pv.price_minor', 'pv.currency_code']);
            }

            if ($plan === null) {
                $plan = (clone $planQuery)->where('p.code', 'starter')->first(['p.*', 'pv.id as version_id', 'pv.trial_days', 'pv.price_minor', 'pv.currency_code']);
            }

            if ($plan === null) {
                throw new RuntimeException('Selected SaaS plan is unavailable.', 422);
            }

            $now = now();
            $companyPublicId = (string) Str::uuid();
            $businessName = trim((string) $input['business_name']);

            $companyId = (int) DB::table('tbl_companies')->insertGetId([
                'public_id' => $companyPublicId,
                'business_name' => $businessName,
                'short_name' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $businessName) ?: 'ZP', 0, 2)),
                'phone' => (string) $input['phone'],
                'plan_id' => $plan->legacy_pricing_plan_id ?? null,
                'monthly_cost' => round(((int) $plan->price_minor) / 100, 2),
                'currency' => '₹',
                'currency_code' => 'INR',
                'currency_position' => 'Before Amount',
                'zone_name' => 'Asia/Kolkata',
                'timezone' => 'Asia/Kolkata',
                'date_format' => 'd/m/Y',
                'precision' => '2',
                'collect_tax' => 'Yes',
                'tax_title' => 'GST',
                'tax_is_gst' => 'Yes',
                'is_active' => 0,
                'lifecycle_status' => 'pending_verification',
                'del_status' => 'Live',
                'created_date' => $now,
            ]);

            $slug = substr((Str::slug($businessName) ?: 'company').'-'.$companyId, 0, 120);
            DB::table('tbl_companies')->where('id', $companyId)->update(['slug' => $slug]);

            $outletId = (int) DB::table('tbl_outlets')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'outlet_name' => $businessName.' Main',
                'outlet_code' => 'OUT-'.$companyId,
                'phone' => (string) $input['phone'],
                'email' => $email,
                'company_id' => $companyId,
                'active_status' => 'inactive',
                'status' => 'inactive',
                'del_status' => 'Live',
            ]);

            $userId = (int) DB::table('tbl_users')->insertGetId([
                'full_name' => trim((string) $input['full_name']),
                'phone' => (string) $input['phone'],
                'email_address' => $email,
                'password' => $this->passwords->hashPassword((string) $input['password']),
                'password_algo' => 'argon2id',
                'designation' => 'Admin',
                'will_login' => 'No',
                'role' => 'Admin',
                'outlet_id' => $outletId,
                'outlets' => (string) $outletId,
                'company_id' => $companyId,
                'active_status' => 'Inactive',
                'del_status' => 'Live',
            ]);

            $this->backfill->provisionUserMembership(
                $companyId,
                $userId,
                null,
                [$outletId],
                true,
                true,
                'invited',
            );

            $subscriptionId = (int) DB::table('saas_subscriptions')->insertGetId([
                'subscription_uuid' => (string) Str::uuid(),
                'company_id' => $companyId,
                'plan_version_id' => (int) $plan->version_id,
                'status' => 'pending_verification',
                'entitlement_revision' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->planBackfill->reconcileCompanyUsage(DB::connection(), $companyId);

            $rawToken = Str::random(48);
            DB::table('tenant_onboarding_tokens')->insert([
                'company_id' => $companyId,
                'user_id' => $userId,
                'email' => $email,
                'token_hash' => hash('sha256', $rawToken),
                'purpose' => 'email_verification',
                'expires_at' => $now->copy()->addHours(24),
                'created_at' => $now,
            ]);

            DB::table('tenant_lifecycle_events')->insert([
                'company_id' => $companyId,
                'from_state' => 'new',
                'to_state' => 'pending_verification',
                'actor_type' => $autoVerifyForPlatform ? 'platform_user' : 'system',
                'reason' => 'Tenant registration awaiting email verification.',
                'created_at' => $now,
            ]);

            DB::table('zolo_outbox_events')->insert([
                'company_id' => $companyId,
                'aggregate_type' => 'saas_subscription',
                'aggregate_id' => $subscriptionId,
                'event_type' => 'tenant.verification_requested',
                'payload' => json_encode([
                    'company_id' => $companyId,
                    'user_id' => $userId,
                    'subscription_id' => $subscriptionId,
                ], JSON_UNESCAPED_SLASHES),
                'status' => 'pending',
                'available_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($autoVerifyForPlatform) {
                return $this->activateVerifiedToken($rawToken);
            }

            return [
                'company_id' => $companyId,
                'company_public_id' => $companyPublicId,
                'slug' => $slug,
                'outlet_id' => $outletId,
                'user_id' => $userId,
                'status' => 'pending_verification',
                'verification_token' => $rawToken,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyOwnerEmail(string $rawToken): array
    {
        return DB::transaction(fn (): array => $this->activateVerifiedToken($rawToken));
    }

    /**
     * @return array<string, mixed>
     */
    private function activateVerifiedToken(string $rawToken): array
    {
        $tokenHash = hash('sha256', trim($rawToken));
        $tokenRow = DB::table('tenant_onboarding_tokens')
            ->where('token_hash', $tokenHash)
            ->where('purpose', 'email_verification')
            ->lockForUpdate()
            ->first();

        if ($tokenRow === null || $tokenRow->used_at !== null || now()->greaterThan($tokenRow->expires_at)) {
            throw new RuntimeException('Verification token is invalid or expired.', 422);
        }

        $companyId = (int) $tokenRow->company_id;
        $now = now();

        DB::table('tenant_onboarding_tokens')
            ->where('id', $tokenRow->id)
            ->update(['used_at' => $now]);

        $sub = DB::table('saas_subscriptions')
            ->where('company_id', $companyId)
            ->lockForUpdate()
            ->first();

        if ($sub === null) {
            throw new RuntimeException('Subscription record not found.', 404);
        }

        $planVersion = DB::table('saas_plan_versions')->where('id', $sub->plan_version_id)->first();
        $trialDays = (int) ($planVersion->trial_days ?? 14);
        $targetStatus = $trialDays > 0 ? 'trial' : 'active';
        $periodEnd = $trialDays > 0 ? $now->copy()->addDays($trialDays) : $now->copy()->addDays(30);

        DB::table('tbl_companies')
            ->where('id', $companyId)
            ->update([
                'is_active' => 1,
                'lifecycle_status' => $targetStatus,
                'activated_at' => $now,
            ]);

        DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->update([
                'active_status' => 'active',
                'status' => 'active',
            ]);

        DB::table('tbl_users')
            ->where('id', $tokenRow->user_id)
            ->where('company_id', $companyId)
            ->update([
                'active_status' => 'Active',
                'will_login' => 'Yes',
            ]);

        DB::table('tenant_memberships')
            ->where('company_id', $companyId)
            ->where('user_id', $tokenRow->user_id)
            ->update([
                'state' => 'active',
                'updated_at' => $now,
            ]);

        DB::table('saas_subscriptions')
            ->where('id', $sub->id)
            ->update([
                'status' => $targetStatus,
                'entitlement_revision' => ((int) $sub->entitlement_revision) + 1,
                'trial_ends_at' => $trialDays > 0 ? $periodEnd : null,
                'current_period_start' => $now,
                'current_period_end' => $periodEnd,
                'updated_at' => $now,
            ]);

        DB::table('saas_subscription_events')->insert([
            'company_id' => $companyId,
            'subscription_id' => $sub->id,
            'event_type' => 'tenant_verified_and_provisioned',
            'from_status' => (string) $sub->status,
            'to_status' => $targetStatus,
            'created_at' => $now,
        ]);

        DB::table('tenant_lifecycle_events')->insert([
            'company_id' => $companyId,
            'from_state' => 'pending_verification',
            'to_state' => $targetStatus,
            'actor_type' => 'tenant_user',
            'actor_id' => $tokenRow->user_id,
            'reason' => 'Owner email verified and workspace provisioned.',
            'created_at' => $now,
        ]);

        $this->planBackfill->reconcileCompanyUsage(DB::connection(), $companyId);

        $company = DB::table('tbl_companies')->where('id', $companyId)->first();

        return [
            'company_id' => $companyId,
            'company_public_id' => (string) ($company->public_id ?? ''),
            'slug' => (string) ($company->slug ?? ''),
            'user_id' => (int) $tokenRow->user_id,
            'status' => $targetStatus,
            'verified' => true,
        ];
    }
}
