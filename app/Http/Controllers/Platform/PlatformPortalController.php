<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Services\DeviceLicensingService;
use App\Domain\Billing\Services\TenantOnboardingService;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Services\PlatformActionApprovalService;
use App\Domain\Platform\Services\PlatformAuditService;
use App\Domain\Security\Services\SafeUrlValidator;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Isolated Platform Control Plane API (`/platform/api/v1`).
 * Exposes tenant metadata, plans, billing reconciliation, device revocation,
 * integration registrations, support consent sessions, and redacted audits.
 * Never exposes merchant customer PII, POS receipts, or raw credentials.
 */
final class PlatformPortalController extends Controller
{
    public function __construct(
        private readonly PlatformAuditService $audit,
        private readonly PlatformActionApprovalService $approvals,
        private readonly TenantOnboardingService $onboarding,
        private readonly DeviceLicensingService $devices,
        private readonly SafeUrlValidator $safeUrl,
    ) {}

    public function dashboard(): JsonResponse
    {
        $byStatus = DB::table('saas_subscriptions')
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(static fn ($v): int => (int) $v)
            ->all();

        $totalCompanies = (int) DB::table('tbl_companies')->where('del_status', 'Live')->count();
        $totalOutlets = (int) DB::table('tbl_outlets')->where('del_status', 'Live')->count();
        $activeDevices = (int) DB::table('saas_device_registrations')->where('status', 'active')->count();
        $revokedDevices = (int) DB::table('saas_device_registrations')->where('status', 'revoked')->count();
        $pendingApprovals = (int) DB::table('platform_action_requests')
            ->where('state', 'pending')
            ->where('expires_at', '>', now())
            ->count();
        $activeSupportSessions = (int) DB::table('tenant_support_sessions')
            ->whereNotNull('starts_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->count();
        $failedPayments = (int) DB::table('saas_payment_attempts')->where('status', 'failed')->count();
        $webhookFailures = (int) DB::table('webhook_delivery_attempts')->whereIn('status', ['retrying', 'dlq'])->count();
        $queuePending = DB::getSchemaBuilder()->hasTable('jobs') ? (int) DB::table('jobs')->count() : 0;
        $queueFailed = DB::getSchemaBuilder()->hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;

        return response()->json([
            'environment' => config('app.env'),
            'release_version' => config('zolo.version'),
            'tenants_total' => $totalCompanies,
            'subscriptions_by_status' => $byStatus,
            'outlets_total' => $totalOutlets,
            'devices' => ['active' => $activeDevices, 'revoked' => $revokedDevices],
            'pending_approvals' => $pendingApprovals,
            'active_support_sessions' => $activeSupportSessions,
            'failed_saas_payments' => $failedPayments,
            'webhook_failures' => $webhookFailures,
            'queue' => ['pending_jobs' => $queuePending, 'failed_jobs' => $queueFailed],
        ]);
    }

    public function listTenants(Request $request): JsonResponse
    {
        $query = DB::table('tbl_companies as c')
            ->leftJoin('saas_subscriptions as ss', 'ss.company_id', '=', 'c.id')
            ->leftJoin('saas_plan_versions as pv', 'pv.id', '=', 'ss.plan_version_id')
            ->leftJoin('saas_plans as p', 'p.id', '=', 'pv.plan_id')
            ->where('c.del_status', 'Live')
            ->select([
                'c.id',
                'c.public_id',
                'c.slug',
                'c.business_name',
                'c.lifecycle_status',
                'c.is_active',
                'c.created_date',
                'ss.status as subscription_status',
                'ss.current_period_end',
                'p.name as plan_name',
                'p.code as plan_code',
            ])
            ->orderByDesc('c.id');

        if ($status = trim((string) $request->query('status', ''))) {
            $query->where('ss.status', $status);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('c.slug', 'like', "%{$search}%")
                    ->orWhere('c.business_name', 'like', "%{$search}%");
            });
        }

        $tenants = $query->limit(100)->get()->map(function ($row): array {
            $outlets = (int) DB::table('tbl_outlets')->where('company_id', $row->id)->where('del_status', 'Live')->count();
            $devices = (int) DB::table('saas_device_registrations')->where('company_id', $row->id)->where('status', 'active')->count();

            return [
                'id' => (int) $row->id,
                'public_id' => $row->public_id,
                'slug' => $row->slug,
                'business_name' => $row->business_name,
                'lifecycle_status' => $row->lifecycle_status,
                'subscription_status' => $row->subscription_status,
                'plan_name' => $row->plan_name,
                'plan_code' => $row->plan_code,
                'current_period_end' => $row->current_period_end,
                'outlet_count' => $outlets,
                'active_device_count' => $devices,
                'created_at' => $row->created_date,
            ];
        });

        return response()->json(['data' => $tenants]);
    }

    public function showTenant(int $companyId): JsonResponse
    {
        $company = DB::table('tbl_companies')
            ->where('id', $companyId)
            ->first(['id', 'public_id', 'slug', 'business_name', 'lifecycle_status', 'is_active', 'timezone', 'currency_code', 'created_date', 'activated_at']);

        if ($company === null) {
            return response()->json(['message' => 'Tenant not found.'], 404);
        }

        $subscription = DB::table('saas_subscriptions as ss')
            ->join('saas_plan_versions as pv', 'pv.id', '=', 'ss.plan_version_id')
            ->join('saas_plans as p', 'p.id', '=', 'pv.plan_id')
            ->where('ss.company_id', $companyId)
            ->first(['ss.subscription_uuid', 'ss.status', 'ss.current_period_end', 'ss.grace_ends_at', 'ss.restriction_reason', 'p.name as plan_name', 'pv.version_number']);

        $outlets = DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->get(['id', 'public_id', 'outlet_name', 'outlet_code', 'status']);

        $devices = DB::table('saas_device_registrations')
            ->where('company_id', $companyId)
            ->get(['device_uuid', 'outlet_id', 'device_type', 'device_name', 'status', 'last_seen_at']);

        $lifecycle = DB::table('tenant_lifecycle_events')
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $installations = DB::table('integration_installations as ii')
            ->join('integration_apps as ia', 'ia.id', '=', 'ii.app_id')
            ->where('ii.company_id', $companyId)
            ->get(['ia.slug', 'ia.name', 'ii.status', 'ii.outlet_id', 'ii.consented_at']);

        return response()->json([
            'tenant' => $company,
            'subscription' => $subscription,
            'outlets' => $outlets,
            'devices' => $devices,
            'lifecycle_events' => $lifecycle,
            'integrations' => $installations,
        ]);
    }

    public function provisionTenant(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:50'],
            'full_name' => ['required', 'string', 'max:60'],
            'email_address' => ['required', 'email', 'max:191'],
            'phone' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'saas_plan_id' => ['nullable', 'integer'],
        ]);

        try {
            $result = $this->onboarding->registerPendingTenant($validated, false);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $this->audit->record(
            action: 'platform.tenant.provision_requested',
            actorPlatformUserId: $actor->id,
            targetType: 'company',
            targetId: (int) $result['company_id'],
            companyId: (int) $result['company_id'],
            after: ['slug' => $result['slug'], 'status' => $result['status']],
            request: $request,
        );

        return response()->json(['data' => $result], 201);
    }

    public function requestLifecycleChange(Request $request, int $companyId): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:security_suspend,archive,resume'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:120'],
        ]);

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();

        if ($validated['action'] === 'resume') {
            $company = DB::table('tbl_companies')->where('id', $companyId)->first();
            if ($company === null) {
                return response()->json(['message' => 'Tenant not found.'], 404);
            }

            $from = (string) ($company->lifecycle_status ?? 'suspended');
            DB::transaction(function () use ($companyId, $from, $validated, $actor, $request): void {
                $now = now();
                DB::table('tbl_companies')->where('id', $companyId)->update([
                    'lifecycle_status' => 'active',
                    'is_active' => 1,
                ]);
                DB::table('saas_subscriptions')->where('company_id', $companyId)->update([
                    'status' => 'active',
                    'updated_at' => $now,
                ]);
                DB::table('tenant_lifecycle_events')->insert([
                    'company_id' => $companyId,
                    'from_state' => $from,
                    'to_state' => 'active',
                    'actor_type' => 'platform_user',
                    'actor_id' => $actor->id,
                    'reason' => $validated['reason'],
                    'correlation_id' => (string) ($request->attributes->get('correlation_id') ?? Str::uuid()),
                    'created_at' => $now,
                ]);
            });

            $this->audit->record(
                action: 'platform.tenant.resumed',
                actorPlatformUserId: $actor->id,
                targetType: 'company',
                targetId: $companyId,
                companyId: $companyId,
                after: ['reason' => $validated['reason']],
                request: $request,
            );

            return response()->json(['status' => 'active', 'company_id' => $companyId]);
        }

        $actionType = $validated['action'] === 'archive' ? 'tenant.archive' : 'tenant.security_suspend';
        $approvalReq = $this->approvals->createRequest(
            requester: $actor,
            actionType: $actionType,
            targetType: 'company',
            targetId: $companyId,
            payload: ['company_id' => $companyId, 'action' => $validated['action']],
            reason: $validated['reason'],
            idempotencyKey: $validated['idempotency_key'],
            request: $request,
        );

        return response()->json([
            'status' => 'pending_approval',
            'approval_request' => $approvalReq,
        ], 202);
    }

    public function listApprovals(): JsonResponse
    {
        $rows = DB::table('platform_action_requests')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json(['data' => $rows]);
    }

    public function approveRequest(Request $request, string $requestUuid): JsonResponse
    {
        $validated = $request->validate([
            'expected_hash' => ['nullable', 'string', 'size:64'],
        ]);

        /** @var PlatformUser $approver */
        $approver = Auth::guard('platform')->user();

        try {
            $result = $this->approvals->approveAndExecute(
                approver: $approver,
                requestUuid: $requestUuid,
                expectedHash: $validated['expected_hash'] ?? null,
                request: $request,
            );

            return response()->json($result);
        } catch (RuntimeException $e) {
            $code = in_array((int) $e->getCode(), [403, 404, 409, 422], true) ? (int) $e->getCode() : 409;

            return response()->json(['message' => $e->getMessage()], $code);
        }
    }

    public function rejectRequest(Request $request, string $requestUuid): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        /** @var PlatformUser $reviewer */
        $reviewer = Auth::guard('platform')->user();

        try {
            $row = $this->approvals->reject($reviewer, $requestUuid, $validated['reason'], $request);

            return response()->json(['request' => $row]);
        } catch (RuntimeException $e) {
            $code = in_array((int) $e->getCode(), [403, 404, 409], true) ? (int) $e->getCode() : 409;

            return response()->json(['message' => $e->getMessage()], $code);
        }
    }

    public function listPlans(): JsonResponse
    {
        $plans = DB::table('saas_plans')->orderBy('id')->get()->map(function ($plan): array {
            $versions = DB::table('saas_plan_versions')
                ->where('plan_id', $plan->id)
                ->orderByDesc('version_number')
                ->get()
                ->map(function ($ver): array {
                    $entitlements = DB::table('saas_plan_entitlements')
                        ->where('plan_version_id', $ver->id)
                        ->get(['entitlement_key', 'value_type', 'bool_value', 'limit_value']);

                    return [
                        'id' => (int) $ver->id,
                        'version_number' => (int) $ver->version_number,
                        'state' => $ver->state,
                        'currency_code' => $ver->currency_code,
                        'billing_interval' => $ver->billing_interval,
                        'price_minor' => (int) $ver->price_minor,
                        'trial_days' => (int) $ver->trial_days,
                        'published_at' => $ver->published_at,
                        'entitlements' => $entitlements,
                    ];
                });

            return [
                'id' => (int) $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'status' => $plan->status,
                'versions' => $versions,
            ];
        });

        return response()->json(['data' => $plans]);
    }

    public function upsertDraftPlan(Request $request, int $planId): JsonResponse
    {
        $plan = DB::table('saas_plans')->where('id', $planId)->first();
        if ($plan === null) {
            return response()->json(['message' => 'Plan not found.'], 404);
        }

        $validated = $request->validate([
            'price_minor' => ['required', 'integer', 'min:0'],
            'currency_code' => ['required', 'string', 'size:3'],
            'billing_interval' => ['required', 'in:monthly,yearly,trial'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'entitlements' => ['required', 'array', 'min:1'],
        ]);

        $versionId = DB::transaction(function () use ($planId, $validated): int {
            $now = now();
            $draft = DB::table('saas_plan_versions')
                ->where('plan_id', $planId)
                ->where('state', 'draft')
                ->lockForUpdate()
                ->first();

            if ($draft === null) {
                $maxVer = (int) DB::table('saas_plan_versions')->where('plan_id', $planId)->max('version_number');
                $draftId = (int) DB::table('saas_plan_versions')->insertGetId([
                    'plan_id' => $planId,
                    'version_number' => $maxVer + 1,
                    'state' => 'draft',
                    'currency_code' => strtoupper($validated['currency_code']),
                    'billing_interval' => $validated['billing_interval'],
                    'price_minor' => (int) $validated['price_minor'],
                    'trial_days' => (int) $validated['trial_days'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $draftId = (int) $draft->id;
                DB::table('saas_plan_versions')->where('id', $draftId)->update([
                    'currency_code' => strtoupper($validated['currency_code']),
                    'billing_interval' => $validated['billing_interval'],
                    'price_minor' => (int) $validated['price_minor'],
                    'trial_days' => (int) $validated['trial_days'],
                    'updated_at' => $now,
                ]);
                DB::table('saas_plan_entitlements')->where('plan_version_id', $draftId)->delete();
            }

            foreach ($validated['entitlements'] as $key => $spec) {
                if (! is_array($spec)) {
                    continue;
                }
                DB::table('saas_plan_entitlements')->insert([
                    'plan_version_id' => $draftId,
                    'entitlement_key' => (string) $key,
                    'value_type' => (string) ($spec['type'] ?? 'limit'),
                    'bool_value' => $spec['bool'] ?? null,
                    'limit_value' => $spec['limit'] ?? null,
                    'created_at' => $now,
                ]);
            }

            return $draftId;
        });

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $this->audit->record(
            action: 'platform.plan.draft_saved',
            actorPlatformUserId: $actor->id,
            targetType: 'saas_plan_version',
            targetId: $versionId,
            after: ['plan_id' => $planId, 'price_minor' => $validated['price_minor']],
            request: $request,
        );

        return response()->json(['draft_version_id' => $versionId]);
    }

    public function publishPlanVersion(Request $request, int $planId): JsonResponse
    {
        $draft = DB::table('saas_plan_versions')
            ->where('plan_id', $planId)
            ->where('state', 'draft')
            ->first();

        if ($draft === null) {
            return response()->json(['message' => 'No draft version exists to publish.'], 409);
        }

        $now = now();
        DB::table('saas_plan_versions')->where('id', $draft->id)->update([
            'state' => 'published',
            'effective_from' => $now,
            'published_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $this->audit->record(
            action: 'platform.plan.published',
            actorPlatformUserId: $actor->id,
            targetType: 'saas_plan_version',
            targetId: $draft->id,
            after: ['plan_id' => $planId, 'version_number' => $draft->version_number],
            request: $request,
        );

        return response()->json(['published' => true, 'version_id' => $draft->id]);
    }

    public function listBilling(): JsonResponse
    {
        $subscriptions = DB::table('saas_subscriptions as ss')
            ->join('tbl_companies as c', 'c.id', '=', 'ss.company_id')
            ->join('saas_plan_versions as pv', 'pv.id', '=', 'ss.plan_version_id')
            ->join('saas_plans as p', 'p.id', '=', 'pv.plan_id')
            ->orderByDesc('ss.id')
            ->limit(100)
            ->get(['ss.subscription_uuid', 'c.id as company_id', 'c.slug', 'ss.status', 'p.name as plan_name', 'pv.price_minor', 'pv.currency_code', 'ss.current_period_end']);

        $invoices = DB::table('saas_invoices as si')
            ->join('tbl_companies as c', 'c.id', '=', 'si.company_id')
            ->orderByDesc('si.id')
            ->limit(100)
            ->get(['si.invoice_number', 'si.company_id', 'c.slug', 'si.currency_code', 'si.total_minor', 'si.paid_minor', 'si.status', 'si.due_at', 'si.paid_at']);

        return response()->json([
            'subscriptions' => $subscriptions,
            'invoices' => $invoices,
        ]);
    }

    public function requestBillingAdjustment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:tbl_companies,id'],
            'credit_minor' => ['required', 'integer', 'min:0'],
            'extend_days' => ['required', 'integer', 'min:0', 'max:365'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:120'],
        ]);

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $approvalReq = $this->approvals->createRequest(
            requester: $actor,
            actionType: 'billing.credit_adjustment',
            targetType: 'company',
            targetId: (int) $validated['company_id'],
            payload: [
                'credit_minor' => (int) $validated['credit_minor'],
                'extend_days' => (int) $validated['extend_days'],
            ],
            reason: $validated['reason'],
            idempotencyKey: $validated['idempotency_key'],
            request: $request,
        );

        return response()->json(['status' => 'pending_approval', 'approval_request' => $approvalReq], 202);
    }

    public function listDevices(): JsonResponse
    {
        $rows = DB::table('saas_device_registrations as sdr')
            ->join('tbl_companies as c', 'c.id', '=', 'sdr.company_id')
            ->join('tbl_outlets as o', 'o.id', '=', 'sdr.outlet_id')
            ->orderByDesc('sdr.id')
            ->limit(150)
            ->get(['sdr.device_uuid', 'sdr.company_id', 'c.slug as company_slug', 'sdr.outlet_id', 'o.outlet_name', 'sdr.device_type', 'sdr.device_name', 'sdr.status', 'sdr.last_seen_at', 'sdr.revoked_at']);

        return response()->json(['data' => $rows]);
    }

    public function revokeDevice(Request $request, string $deviceUuid): JsonResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        try {
            $this->devices->revokeDevice((int) $validated['company_id'], $deviceUuid, $validated['reason']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $this->audit->record(
            action: 'platform.device.revoked',
            actorPlatformUserId: $actor->id,
            targetType: 'device',
            targetId: $deviceUuid,
            companyId: (int) $validated['company_id'],
            after: ['reason' => $validated['reason']],
            request: $request,
        );

        return response()->json(['revoked' => true, 'device_uuid' => $deviceUuid]);
    }

    public function listIntegrations(): JsonResponse
    {
        $apps = DB::table('integration_apps')->orderByDesc('id')->get([
            'id', 'app_uuid', 'slug', 'name', 'owner_name', 'owner_contact_email', 'environment', 'allowed_scopes_json', 'webhook_url', 'status', 'created_at',
        ]);

        return response()->json([
            'partner_portal_enabled' => (bool) config('zolo.platform.external_partner_portal_enabled', false),
            'apps' => $apps,
        ]);
    }

    public function registerIntegration(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:100', 'alpha_dash'],
            'name' => ['required', 'string', 'max:120'],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_contact_email' => ['required', 'email', 'max:191'],
            'environment' => ['required', 'in:sandbox,production'],
            'allowed_scopes' => ['required', 'array', 'min:1'],
            'webhook_url' => ['nullable', 'url', 'max:500'],
        ]);

        if (! empty($validated['webhook_url'])) {
            try {
                $this->safeUrl->assertSafeOutboundUrl((string) $validated['webhook_url']);
            } catch (RuntimeException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        }

        $now = now();
        $uuid = (string) Str::uuid();
        $appId = (int) DB::table('integration_apps')->insertGetId([
            'app_uuid' => $uuid,
            'slug' => strtolower($validated['slug']),
            'name' => $validated['name'],
            'owner_name' => $validated['owner_name'],
            'owner_contact_email' => strtolower($validated['owner_contact_email']),
            'environment' => $validated['environment'],
            'allowed_scopes_json' => json_encode(array_values($validated['allowed_scopes']), JSON_UNESCAPED_SLASHES),
            'webhook_url' => $validated['webhook_url'] ?? null,
            'status' => $validated['environment'] === 'sandbox' ? 'sandbox_only' : 'disabled',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $this->audit->record(
            action: 'platform.integration.registered',
            actorPlatformUserId: $actor->id,
            targetType: 'integration_app',
            targetId: $uuid,
            after: ['slug' => $validated['slug'], 'environment' => $validated['environment']],
            request: $request,
        );

        return response()->json(['app_id' => $appId, 'app_uuid' => $uuid], 201);
    }

    public function listSupportSessions(): JsonResponse
    {
        $rows = DB::table('tenant_support_sessions as tss')
            ->join('tbl_companies as c', 'c.id', '=', 'tss.company_id')
            ->orderByDesc('tss.id')
            ->limit(100)
            ->get(['tss.*', 'c.slug as company_slug']);

        return response()->json(['data' => $rows]);
    }

    public function requestSupportSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:tbl_companies,id'],
            'outlet_id' => ['nullable', 'integer'],
            'ticket_reference' => ['required', 'string', 'min:3', 'max:120'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'emergency_legal_basis' => ['nullable', 'boolean'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:120'],
        ]);

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $sessionUuid = (string) Str::uuid();
        $now = now();

        DB::table('tenant_support_sessions')->insert([
            'session_uuid' => $sessionUuid,
            'company_id' => (int) $validated['company_id'],
            'outlet_id' => $validated['outlet_id'] ?? null,
            'platform_user_id' => $actor->id,
            'ticket_reference' => $validated['ticket_reference'],
            'scope' => 'read_only_diagnostics',
            'reason' => $validated['reason'],
            'tenant_consent_granted' => false,
            'emergency_legal_basis' => (bool) ($validated['emergency_legal_basis'] ?? false),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $approvalReq = $this->approvals->createRequest(
            requester: $actor,
            actionType: 'support.session_grant',
            targetType: 'tenant_support_session',
            targetId: $sessionUuid,
            payload: [
                'company_id' => (int) $validated['company_id'],
                'outlet_id' => $validated['outlet_id'] ?? null,
                'ticket_reference' => $validated['ticket_reference'],
            ],
            reason: $validated['reason'],
            idempotencyKey: $validated['idempotency_key'],
            request: $request,
        );

        return response()->json([
            'status' => 'pending_consent_and_approval',
            'session_uuid' => $sessionUuid,
            'approval_request' => $approvalReq,
        ], 202);
    }

    public function revokeSupportSession(Request $request, string $sessionUuid): JsonResponse
    {
        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();

        $affected = DB::table('tenant_support_sessions')
            ->where('session_uuid', $sessionUuid)
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => now(),
                'revoked_by_type' => 'platform_user',
                'revoked_by_id' => $actor->id,
                'updated_at' => now(),
            ]);

        if ($affected === 0) {
            return response()->json(['message' => 'Active support session not found.'], 404);
        }

        $this->audit->record(
            action: 'platform.support_session.revoked',
            actorPlatformUserId: $actor->id,
            targetType: 'tenant_support_session',
            targetId: $sessionUuid,
            request: $request,
        );

        return response()->json(['revoked' => true, 'session_uuid' => $sessionUuid]);
    }

    public function supportReadTenantMetadata(Request $request, string $sessionUuid): JsonResponse
    {
        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $session = DB::table('tenant_support_sessions')->where('session_uuid', $sessionUuid)->first();

        if (
            $session === null
            || (int) $session->platform_user_id !== (int) $actor->id
            || $session->revoked_at !== null
            || $session->expires_at === null
            || now()->greaterThan($session->expires_at)
        ) {
            return response()->json(['message' => 'Support session is inactive, expired, or revoked.'], 403);
        }

        $this->audit->record(
            action: 'platform.support_session.metadata_read',
            actorPlatformUserId: $actor->id,
            targetType: 'company',
            targetId: $session->company_id,
            companyId: (int) $session->company_id,
            after: ['session_uuid' => $sessionUuid, 'scope' => $session->scope],
            request: $request,
        );

        return $this->showTenant((int) $session->company_id);
    }

    public function listAuditEvents(Request $request): JsonResponse
    {
        $query = DB::table('platform_audit_events')->orderByDesc('id');

        if ($action = trim((string) $request->query('action', ''))) {
            $query->where('action', 'like', "%{$action}%");
        }
        if ($corr = trim((string) $request->query('correlation_id', ''))) {
            $query->where('correlation_id', $corr);
        }

        return response()->json(['data' => $query->limit(150)->get()]);
    }

    public function exportAuditEvents(): Response
    {
        $rows = DB::table('platform_audit_events')
            ->orderByDesc('id')
            ->limit(500)
            ->get(['event_uuid', 'actor_platform_user_id', 'company_id', 'action', 'target_type', 'target_id', 'correlation_id', 'occurred_at']);

        $lines = ['event_uuid,actor_platform_user_id,company_id,action,target_type,target_id,correlation_id,occurred_at'];
        foreach ($rows as $row) {
            $lines[] = implode(',', [
                $row->event_uuid,
                (string) ($row->actor_platform_user_id ?? ''),
                (string) ($row->company_id ?? ''),
                str_replace(',', '_', (string) $row->action),
                str_replace(',', '_', (string) ($row->target_type ?? '')),
                str_replace(',', '_', (string) ($row->target_id ?? '')),
                (string) ($row->correlation_id ?? ''),
                (string) $row->occurred_at,
            ]);
        }

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="platform-audit-redacted.csv"',
        ]);
    }

    public function systemStatus(): JsonResponse
    {
        $flags = DB::table('platform_feature_flags')->orderBy('flag_key')->get();

        return response()->json([
            'environment' => config('app.env'),
            'version' => config('zolo.version'),
            'php_version' => PHP_VERSION,
            'feature_flags' => $flags,
        ]);
    }

    public function requestFeatureFlagChange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'flag_key' => ['required', 'string', 'max:100'],
            'value_type' => ['required', 'in:boolean,integer,string,json'],
            'value' => ['required'],
            'company_id' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:120'],
        ]);

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $approvalReq = $this->approvals->createRequest(
            requester: $actor,
            actionType: 'feature_flag.global_toggle',
            targetType: 'platform_feature_flag',
            targetId: $validated['flag_key'],
            payload: [
                'value_type' => $validated['value_type'],
                'value' => $validated['value'],
                'company_id' => $validated['company_id'] ?? null,
            ],
            reason: $validated['reason'],
            idempotencyKey: $validated['idempotency_key'],
            request: $request,
        );

        return response()->json(['status' => 'pending_approval', 'approval_request' => $approvalReq], 202);
    }

    public function listAccessUsers(): JsonResponse
    {
        $users = DB::table('platform_users as pu')
            ->leftJoin('platform_role_assignments as pra', function ($join): void {
                $join->on('pra.platform_user_id', '=', 'pu.id')->whereNull('pra.revoked_at');
            })
            ->leftJoin('platform_roles as pr', 'pr.id', '=', 'pra.role_id')
            ->orderBy('pu.id')
            ->get(['pu.id', 'pu.public_id', 'pu.email', 'pu.full_name', 'pu.status', 'pu.mfa_enforced', 'pu.last_login_at', 'pr.slug as role_slug']);

        $invitations = DB::table('platform_invitations as pi')
            ->join('platform_roles as pr', 'pr.id', '=', 'pi.role_id')
            ->orderByDesc('pi.id')
            ->limit(50)
            ->get(['pi.id', 'pi.email', 'pi.full_name', 'pr.slug as role_slug', 'pi.expires_at', 'pi.accepted_at', 'pi.revoked_at']);

        $roles = DB::table('platform_roles')->orderBy('id')->get(['id', 'slug', 'name', 'description']);

        return response()->json([
            'users' => $users,
            'invitations' => $invitations,
            'roles' => $roles,
        ]);
    }

    public function inviteOperator(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'full_name' => ['required', 'string', 'max:120'],
            'role_slug' => ['required', 'string', 'exists:platform_roles,slug'],
        ]);

        $email = strtolower(trim($validated['email']));
        if (DB::table('platform_users')->where('email', $email)->exists()) {
            return response()->json(['message' => 'Operator email already exists.'], 409);
        }

        $roleId = (int) DB::table('platform_roles')->where('slug', $validated['role_slug'])->value('id');
        $rawToken = Str::random(40);
        $now = now();

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();

        $invitationId = (int) DB::table('platform_invitations')->insertGetId([
            'email' => $email,
            'full_name' => $validated['full_name'],
            'role_id' => $roleId,
            'token_hash' => hash('sha256', $rawToken),
            'invited_by_platform_user_id' => $actor->id,
            'expires_at' => $now->copy()->addHours(48),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->audit->record(
            action: 'platform.access.invited',
            actorPlatformUserId: $actor->id,
            targetType: 'platform_invitation',
            targetId: $invitationId,
            after: ['role_slug' => $validated['role_slug']],
            request: $request,
        );

        return response()->json([
            'invitation_id' => $invitationId,
            'invite_token' => $rawToken,
            'expires_at' => $now->copy()->addHours(48)->toIso8601String(),
        ], 201);
    }

    public function requestMfaReset(Request $request, int $platformUserId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:300'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:120'],
        ]);

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $approvalReq = $this->approvals->createRequest(
            requester: $actor,
            actionType: 'platform.mfa_reset',
            targetType: 'platform_user',
            targetId: $platformUserId,
            payload: ['platform_user_id' => $platformUserId],
            reason: $validated['reason'],
            idempotencyKey: $validated['idempotency_key'],
            request: $request,
        );

        return response()->json(['status' => 'pending_approval', 'approval_request' => $approvalReq], 202);
    }

    public function revokeOperatorSessions(Request $request, int $platformUserId): JsonResponse
    {
        $user = DB::table('platform_users')->where('id', $platformUserId)->first();
        if ($user === null) {
            return response()->json(['message' => 'Platform operator not found.'], 404);
        }

        DB::table('platform_users')
            ->where('id', $platformUserId)
            ->update([
                'session_version' => ((int) $user->session_version) + 1,
                'updated_at' => now(),
            ]);

        /** @var PlatformUser $actor */
        $actor = Auth::guard('platform')->user();
        $this->audit->record(
            action: 'platform.access.sessions_revoked',
            actorPlatformUserId: $actor->id,
            targetType: 'platform_user',
            targetId: $platformUserId,
            request: $request,
        );

        return response()->json(['sessions_revoked' => true, 'platform_user_id' => $platformUserId]);
    }
}
