<?php

namespace App\Domain\Billing\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Authoritative SaaS entitlement, lifecycle access-matrix, and atomic quota service.
 * Fails closed on missing subscription or unknown entitlement keys.
 */
final class EntitlementService
{
    public function __construct(
        private readonly SaasPlanBackfillService $planBackfill,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getTenantSubscriptionSnapshot(int $companyId): array
    {
        $sub = DB::table('saas_subscriptions as ss')
            ->join('saas_plan_versions as pv', 'pv.id', '=', 'ss.plan_version_id')
            ->join('saas_plans as p', 'p.id', '=', 'pv.plan_id')
            ->where('ss.company_id', $companyId)
            ->first([
                'ss.*',
                'p.code as plan_code',
                'p.name as plan_name',
                'pv.version_number',
                'pv.currency_code',
                'pv.billing_interval',
                'pv.price_minor',
            ]);

        if ($sub === null) {
            return [
                'status' => 'pending_verification',
                'entitlement_revision' => 0,
                'entitlements' => [],
                'usage' => [],
            ];
        }

        $cacheKey = "zolo:entitlements:{$companyId}:rev:{$sub->entitlement_revision}";

        $entitlements = Cache::remember($cacheKey, 60, function () use ($companyId, $sub): array {
            $map = [];
            $rows = DB::table('saas_plan_entitlements')
                ->where('plan_version_id', $sub->plan_version_id)
                ->get();

            foreach ($rows as $row) {
                $map[(string) $row->entitlement_key] = [
                    'type' => (string) $row->value_type,
                    'bool' => $row->bool_value !== null ? (bool) $row->bool_value : null,
                    'limit' => $row->limit_value !== null ? (int) $row->limit_value : null,
                    'source' => 'plan',
                ];
            }

            $overrides = DB::table('saas_entitlement_overrides')
                ->where('company_id', $companyId)
                ->whereNull('revoked_at')
                ->where(function ($q): void {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->get();

            foreach ($overrides as $ov) {
                $map[(string) $ov->entitlement_key] = [
                    'type' => (string) $ov->value_type,
                    'bool' => $ov->bool_value !== null ? (bool) $ov->bool_value : null,
                    'limit' => $ov->limit_value !== null ? (int) $ov->limit_value : null,
                    'source' => 'override',
                ];
            }

            return $map;
        });

        $usage = DB::table('saas_usage_counters')
            ->where('company_id', $companyId)
            ->pluck('current_count', 'metric_key')
            ->map(static fn ($count): int => (int) $count)
            ->all();

        return [
            'subscription_uuid' => (string) $sub->subscription_uuid,
            'company_id' => $companyId,
            'status' => (string) $sub->status,
            'entitlement_revision' => (int) $sub->entitlement_revision,
            'plan_code' => (string) $sub->plan_code,
            'plan_name' => (string) $sub->plan_name,
            'plan_version' => (int) $sub->version_number,
            'currency_code' => (string) $sub->currency_code,
            'billing_interval' => (string) $sub->billing_interval,
            'price_minor' => (int) $sub->price_minor,
            'trial_ends_at' => $sub->trial_ends_at,
            'current_period_end' => $sub->current_period_end,
            'grace_ends_at' => $sub->grace_ends_at,
            'restricted_at' => $sub->restricted_at,
            'restriction_reason' => $sub->restriction_reason,
            'entitlements' => $entitlements,
            'usage' => $usage,
        ];
    }

    /**
     * Evaluates SaaS subscription access rules per operation mode.
     * Mode: new_sale | in_flight_fulfillment | read | export_reporting | admin_write
     */
    public function assertOperationAllowed(int $companyId, string $mode = 'read'): void
    {
        $company = DB::table('tbl_companies')->where('id', $companyId)->first(['id', 'lifecycle_status']);
        $sub = DB::table('saas_subscriptions')->where('company_id', $companyId)->first();

        if ($company === null || $sub === null) {
            throw new RuntimeException('Active subscription required.', 402);
        }

        $effectiveStatus = $this->resolveEffectiveStatus((string) ($company->lifecycle_status ?? 'active'), (string) $sub->status, $sub->grace_ends_at);

        if (in_array($effectiveStatus, ['suspended', 'archived'], true)) {
            if ($mode === 'export_reporting' && $effectiveStatus === 'archived') {
                return;
            }
            throw new RuntimeException("Tenant access is locked ({$effectiveStatus}).", 403);
        }

        if (in_array($effectiveStatus, ['pending_verification', 'provisioning'], true)) {
            throw new RuntimeException('Tenant onboarding verification has not completed.', 403);
        }

        if ($effectiveStatus === 'restricted') {
            if (in_array($mode, ['in_flight_fulfillment', 'read', 'export_reporting'], true)) {
                return;
            }

            throw new RuntimeException('Subscription is billing-restricted; new operations are blocked while viewing, export, and in-flight close remain allowed.', 402);
        }

        if (in_array($effectiveStatus, ['past_due', 'grace'], true) && $sub->grace_ends_at !== null && now()->greaterThan($sub->grace_ends_at)) {
            DB::table('saas_subscriptions')
                ->where('id', $sub->id)
                ->update([
                    'status' => 'restricted',
                    'restricted_at' => now(),
                    'restriction_reason' => 'Grace period expired.',
                    'entitlement_revision' => ((int) $sub->entitlement_revision) + 1,
                    'updated_at' => now(),
                ]);

            if (! in_array($mode, ['in_flight_fulfillment', 'read', 'export_reporting'], true)) {
                throw new RuntimeException('Subscription grace period expired.', 402);
            }
        }
    }

    public function hasFeature(int $companyId, string $entitlementKey): bool
    {
        $snapshot = $this->getTenantSubscriptionSnapshot($companyId);
        $entry = $snapshot['entitlements'][$entitlementKey] ?? null;

        if (! is_array($entry)) {
            return false; // Unknown entitlement fails closed
        }

        return match ($entry['type']) {
            'boolean' => (bool) ($entry['bool'] ?? false),
            'unlimited' => true,
            'limit' => ((int) ($entry['limit'] ?? 0)) > 0,
            default => false,
        };
    }

    public function assertFeatureEnabled(int $companyId, string $entitlementKey, string $mode = 'read'): void
    {
        $this->assertOperationAllowed($companyId, $mode);

        if (! $this->hasFeature($companyId, $entitlementKey)) {
            throw new RuntimeException("Plan entitlement '{$entitlementKey}' is not enabled for this tenant.", 403);
        }
    }

    /**
     * Runs resource creation atomically under subscription + usage counter lock
     * so concurrent requests cannot race past plan limits.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runWithQuotaSlot(int $companyId, string $metricKey, callable $callback): mixed
    {
        return DB::transaction(function () use ($companyId, $metricKey, $callback) {
            $sub = DB::table('saas_subscriptions')
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->first();

            if ($sub === null) {
                throw new RuntimeException('Tenant subscription not found.', 402);
            }

            $this->assertOperationAllowed($companyId, 'admin_write');

            $counter = DB::table('saas_usage_counters')
                ->where('company_id', $companyId)
                ->where('metric_key', $metricKey)
                ->lockForUpdate()
                ->first();

            if ($counter === null) {
                $this->planBackfill->reconcileCompanyUsage(DB::connection(), $companyId);
                $counter = DB::table('saas_usage_counters')
                    ->where('company_id', $companyId)
                    ->where('metric_key', $metricKey)
                    ->lockForUpdate()
                    ->first();
            }

            $snapshot = $this->getTenantSubscriptionSnapshot($companyId);
            $rule = $snapshot['entitlements'][$metricKey] ?? null;

            if (! is_array($rule)) {
                throw new RuntimeException("Unknown entitlement quota '{$metricKey}' denied.", 403);
            }

            $current = (int) ($counter->current_count ?? 0);
            if ($rule['type'] === 'boolean' && ! (bool) ($rule['bool'] ?? false)) {
                throw new RuntimeException("Entitlement '{$metricKey}' is disabled.", 403);
            }
            if ($rule['type'] === 'limit') {
                $limit = (int) ($rule['limit'] ?? 0);
                if ($current >= $limit) {
                    throw new RuntimeException("Plan limit reached for '{$metricKey}' ({$current}/{$limit}).", 402);
                }
            }

            $result = $callback();

            $this->planBackfill->reconcileCompanyUsage(DB::connection(), $companyId);

            return $result;
        });
    }

    public function invalidateCache(int $companyId, int $revision): void
    {
        Cache::forget("zolo:entitlements:{$companyId}:rev:{$revision}");
    }

    /**
     * Create a billing invoice for a published plan change or renewal.
     *
     * @return array<string, mixed>
     */
    public function createRenewalInvoice(int $companyId): array
    {
        return DB::transaction(function () use ($companyId): array {
            $sub = DB::table('saas_subscriptions')->where('company_id', $companyId)->lockForUpdate()->first();
            if ($sub === null) {
                throw new RuntimeException('Subscription not found.', 404);
            }
            $pv = DB::table('saas_plan_versions')->where('id', $sub->plan_version_id)->first();
            if ($pv === null) {
                throw new RuntimeException('Plan version not found.', 404);
            }

            $subtotal = (int) $pv->price_minor;
            $invoiceNumber = 'SAAS-'.$companyId.'-'.now()->format('YmdHis').'-'.strtoupper(Str::random(4));
            $now = now();

            $invoiceId = (int) DB::table('saas_invoices')->insertGetId([
                'invoice_number' => $invoiceNumber,
                'company_id' => $companyId,
                'subscription_id' => $sub->id,
                'plan_version_id' => $pv->id,
                'currency_code' => $pv->currency_code,
                'subtotal_minor' => $subtotal,
                'tax_minor' => 0,
                'total_minor' => $subtotal,
                'paid_minor' => 0,
                'status' => $subtotal === 0 ? 'paid' : 'open',
                'due_at' => $now->copy()->addDays(7),
                'paid_at' => $subtotal === 0 ? $now : null,
                'tax_rule_note' => 'Platform subscription billing pending regional tax policy verification.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('saas_invoice_lines')->insert([
                'invoice_id' => $invoiceId,
                'description' => "Subscription plan v{$pv->version_number} ({$pv->billing_interval})",
                'quantity' => 1,
                'unit_amount_minor' => $subtotal,
                'amount_minor' => $subtotal,
                'created_at' => $now,
            ]);

            return (array) DB::table('saas_invoices')->where('id', $invoiceId)->first();
        });
    }

    private function resolveEffectiveStatus(string $companyStatus, string $subStatus, mixed $graceEndsAt): string
    {
        if (in_array($companyStatus, ['suspended', 'archived'], true)) {
            return $companyStatus;
        }
        if ($subStatus === 'grace' && $graceEndsAt !== null && now()->greaterThan($graceEndsAt)) {
            return 'restricted';
        }

        return $subStatus;
    }
}
