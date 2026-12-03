<?php

namespace App\Domain\Billing\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Seeds versioned SaaS plans from legacy `tbl_pricing_plans` (without duplicating price truth)
 * and backfills baseline subscriptions + usage counters for existing companies.
 */
final class SaasPlanBackfillService
{
    /**
     * @var array<string, array{name: string, interval: string, price_minor: int, trial_days: int, entitlements: array<string, array{type: string, bool?: bool, limit?: int|null}>}>
     */
    private const BASELINE_PLANS = [
        'starter' => [
            'name' => 'Starter Plan',
            'interval' => 'monthly',
            'price_minor' => 2900,
            'trial_days' => 14,
            'entitlements' => [
                'outlets' => ['type' => 'limit', 'limit' => 2],
                'users' => ['type' => 'limit', 'limit' => 15],
                'registers' => ['type' => 'limit', 'limit' => 4],
                'devices' => ['type' => 'limit', 'limit' => 4],
                'kds' => ['type' => 'boolean', 'bool' => true],
                'export_reporting' => ['type' => 'boolean', 'bool' => true],
                'online_ordering' => ['type' => 'boolean', 'bool' => true],
                'api_access' => ['type' => 'boolean', 'bool' => false],
                'integrations' => ['type' => 'boolean', 'bool' => false],
                'storage_mb' => ['type' => 'limit', 'limit' => 2048],
            ],
        ],
        'growth' => [
            'name' => 'Growth Plan',
            'interval' => 'monthly',
            'price_minor' => 7900,
            'trial_days' => 14,
            'entitlements' => [
                'outlets' => ['type' => 'limit', 'limit' => 10],
                'users' => ['type' => 'limit', 'limit' => 100],
                'registers' => ['type' => 'limit', 'limit' => 25],
                'devices' => ['type' => 'limit', 'limit' => 25],
                'kds' => ['type' => 'boolean', 'bool' => true],
                'export_reporting' => ['type' => 'boolean', 'bool' => true],
                'online_ordering' => ['type' => 'boolean', 'bool' => true],
                'api_access' => ['type' => 'boolean', 'bool' => true],
                'integrations' => ['type' => 'boolean', 'bool' => true],
                'storage_mb' => ['type' => 'limit', 'limit' => 10240],
            ],
        ],
        'enterprise' => [
            'name' => 'Enterprise Plan',
            'interval' => 'monthly',
            'price_minor' => 19900,
            'trial_days' => 14,
            'entitlements' => [
                'outlets' => ['type' => 'unlimited', 'limit' => null],
                'users' => ['type' => 'unlimited', 'limit' => null],
                'registers' => ['type' => 'unlimited', 'limit' => null],
                'devices' => ['type' => 'unlimited', 'limit' => null],
                'kds' => ['type' => 'boolean', 'bool' => true],
                'export_reporting' => ['type' => 'boolean', 'bool' => true],
                'online_ordering' => ['type' => 'boolean', 'bool' => true],
                'api_access' => ['type' => 'boolean', 'bool' => true],
                'integrations' => ['type' => 'boolean', 'bool' => true],
                'storage_mb' => ['type' => 'unlimited', 'limit' => null],
            ],
        ],
    ];

    public function syncPlansAndSubscriptions(?string $connection = null): void
    {
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('saas_plans') || ! $schema->hasTable('saas_subscriptions')) {
            return;
        }

        $conn = DB::connection($connection);
        $this->seedPlansFromLegacyOrDefaults($conn, $connection);
        $this->backfillCompanySubscriptions($conn);
    }

    public function reconcileCompanyUsage(ConnectionInterface $conn, int $companyId): void
    {
        $outlets = (int) $conn->table('tbl_outlets')->where('company_id', $companyId)->where('del_status', 'Live')->count();
        $users = (int) $conn->table('tenant_memberships')->where('company_id', $companyId)->whereIn('state', ['active', 'invited'])->count();
        $registers = (int) $conn->table('tbl_counters')->where('company_id', $companyId)->where('del_status', 'Live')->count();
        $devices = (int) $conn->table('saas_device_registrations')->where('company_id', $companyId)->where('status', 'active')->count();

        $metrics = [
            'outlets' => $outlets,
            'users' => $users,
            'registers' => $registers,
            'devices' => $devices,
        ];

        $now = now();
        foreach ($metrics as $key => $count) {
            $existing = $conn->table('saas_usage_counters')
                ->where('company_id', $companyId)
                ->where('metric_key', $key)
                ->first();

            if ($existing === null) {
                $conn->table('saas_usage_counters')->insert([
                    'company_id' => $companyId,
                    'metric_key' => $key,
                    'current_count' => $count,
                    'reconciled_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $conn->table('saas_usage_counters')
                    ->where('id', $existing->id)
                    ->update([
                        'current_count' => $count,
                        'reconciled_at' => $now,
                        'updated_at' => $now,
                    ]);
            }
        }
    }

    private function seedPlansFromLegacyOrDefaults(ConnectionInterface $conn, ?string $connection): void
    {
        $now = now();

        if (Schema::connection($connection)->hasTable('tbl_pricing_plans')) {
            $legacyPlans = $conn->table('tbl_pricing_plans')
                ->where('del_status', 'Live')
                ->orderBy('id')
                ->get();

            foreach ($legacyPlans as $legacy) {
                $code = substr(Str::slug((string) ($legacy->plan_name ?? 'plan-'.$legacy->id), '_'), 0, 50).'_'.$legacy->id;
                $planId = $conn->table('saas_plans')->where('legacy_pricing_plan_id', (int) $legacy->id)->value('id');
                if ($planId === null) {
                    $planId = (int) $conn->table('saas_plans')->insertGetId([
                        'code' => $code,
                        'name' => (string) ($legacy->plan_name ?? 'Legacy Plan '.$legacy->id),
                        'legacy_pricing_plan_id' => (int) $legacy->id,
                        'description' => (string) ($legacy->description ?? ''),
                        'status' => 'active',
                        'is_public' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    $planId = (int) $planId;
                }

                $versionId = $conn->table('saas_plan_versions')
                    ->where('plan_id', $planId)
                    ->where('version_number', 1)
                    ->value('id');

                if ($versionId === null) {
                    $priceMinor = (int) round(((float) ($legacy->monthly_cost ?? 0)) * 100);
                    $versionId = (int) $conn->table('saas_plan_versions')->insertGetId([
                        'plan_id' => $planId,
                        'version_number' => 1,
                        'state' => 'published',
                        'currency_code' => (string) config('zolo.saas_billing.default_currency', 'INR'),
                        'billing_interval' => 'monthly',
                        'price_minor' => max(0, $priceMinor),
                        'trial_days' => max(0, (int) ($legacy->trail_days ?? 14)),
                        'effective_from' => $now,
                        'published_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $outletsLimit = max(1, (int) ($legacy->number_of_maximum_outlets ?? 5));
                    $usersLimit = max(1, (int) ($legacy->number_of_maximum_users ?? 25));

                    $legacyEntitlements = [
                        'outlets' => ['type' => 'limit', 'limit' => $outletsLimit],
                        'users' => ['type' => 'limit', 'limit' => $usersLimit],
                        'registers' => ['type' => 'limit', 'limit' => max(2, $outletsLimit * 2)],
                        'devices' => ['type' => 'limit', 'limit' => max(2, $outletsLimit * 3)],
                        'kds' => ['type' => 'boolean', 'bool' => true],
                        'export_reporting' => ['type' => 'boolean', 'bool' => true],
                        'online_ordering' => ['type' => 'boolean', 'bool' => true],
                        'api_access' => ['type' => 'boolean', 'bool' => true],
                        'integrations' => ['type' => 'boolean', 'bool' => true],
                        'storage_mb' => ['type' => 'limit', 'limit' => 5120],
                    ];

                    foreach ($legacyEntitlements as $key => $spec) {
                        $conn->table('saas_plan_entitlements')->insertOrIgnore([
                            'plan_version_id' => $versionId,
                            'entitlement_key' => $key,
                            'value_type' => $spec['type'],
                            'bool_value' => $spec['bool'] ?? null,
                            'limit_value' => $spec['limit'] ?? null,
                            'created_at' => $now,
                        ]);
                    }
                }
            }
        }

        foreach (self::BASELINE_PLANS as $code => $planSpec) {
            $planId = $conn->table('saas_plans')->where('code', $code)->value('id');
            if ($planId === null) {
                $planId = (int) $conn->table('saas_plans')->insertGetId([
                    'code' => $code,
                    'name' => $planSpec['name'],
                    'legacy_pricing_plan_id' => null,
                    'description' => $planSpec['name'].' baseline tier',
                    'status' => 'active',
                    'is_public' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $planId = (int) $planId;
            }

            $versionId = $conn->table('saas_plan_versions')
                ->where('plan_id', $planId)
                ->where('version_number', 1)
                ->value('id');

            if ($versionId === null) {
                $versionId = (int) $conn->table('saas_plan_versions')->insertGetId([
                    'plan_id' => $planId,
                    'version_number' => 1,
                    'state' => 'published',
                    'currency_code' => (string) config('zolo.saas_billing.default_currency', 'USD'),
                    'billing_interval' => $planSpec['interval'],
                    'price_minor' => $planSpec['price_minor'],
                    'trial_days' => $planSpec['trial_days'],
                    'effective_from' => $now,
                    'published_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach ($planSpec['entitlements'] as $key => $spec) {
                    $conn->table('saas_plan_entitlements')->insertOrIgnore([
                        'plan_version_id' => $versionId,
                        'entitlement_key' => $key,
                        'value_type' => $spec['type'],
                        'bool_value' => $spec['bool'] ?? null,
                        'limit_value' => $spec['limit'] ?? null,
                        'created_at' => $now,
                    ]);
                }
            }
        }
    }

    private function backfillCompanySubscriptions(ConnectionInterface $conn): void
    {
        $defaultVersionId = $conn->table('saas_plan_versions as pv')
            ->join('saas_plans as p', 'p.id', '=', 'pv.plan_id')
            ->where('pv.state', 'published')
            ->where('p.code', 'growth')
            ->value('pv.id');

        if ($defaultVersionId === null) {
            $defaultVersionId = $conn->table('saas_plan_versions')
                ->where('state', 'published')
                ->orderBy('id')
                ->value('id');
        }

        if ($defaultVersionId === null) {
            return;
        }

        $now = now();
        $companies = $conn->table('tbl_companies')->orderBy('id')->get();
        foreach ($companies as $company) {
            $companyId = (int) $company->id;
            $exists = $conn->table('saas_subscriptions')->where('company_id', $companyId)->exists();
            if (! $exists) {
                $planVersionId = (int) $defaultVersionId;
                if (! empty($company->plan_id)) {
                    $matched = $conn->table('saas_plan_versions as pv')
                        ->join('saas_plans as p', 'p.id', '=', 'pv.plan_id')
                        ->where('p.legacy_pricing_plan_id', (int) $company->plan_id)
                        ->where('pv.state', 'published')
                        ->value('pv.id');
                    if ($matched !== null) {
                        $planVersionId = (int) $matched;
                    }
                }

                $lifecycle = (string) ($company->lifecycle_status ?? 'active');
                $status = in_array($lifecycle, ['pending_verification', 'provisioning', 'trial', 'active', 'past_due', 'grace', 'restricted', 'suspended', 'archived'], true)
                    ? $lifecycle
                    : 'active';

                $subId = (int) $conn->table('saas_subscriptions')->insertGetId([
                    'subscription_uuid' => (string) Str::uuid(),
                    'company_id' => $companyId,
                    'plan_version_id' => $planVersionId,
                    'status' => $status,
                    'entitlement_revision' => 1,
                    'current_period_start' => $now,
                    'current_period_end' => $now->copy()->addDays(30),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $conn->table('saas_subscription_events')->insert([
                    'company_id' => $companyId,
                    'subscription_id' => $subId,
                    'event_type' => 'baseline_subscription_backfilled',
                    'from_status' => null,
                    'to_status' => $status,
                    'payload_json' => json_encode(['legacy_plan_id' => $company->plan_id], JSON_UNESCAPED_SLASHES),
                    'created_at' => $now,
                ]);
            }

            $this->reconcileCompanyUsage($conn, $companyId);
        }
    }
}
