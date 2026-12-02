<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Services\DeviceLicensingService;
use App\Domain\Billing\Services\EntitlementService;
use App\Domain\Billing\Services\TenantOnboardingService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Merchant SaaS onboarding verification, subscription visibility/billing,
 * support-session consent, and POS device/offline lease management.
 */
final class SubscriptionController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly RbacService $rbac,
        private readonly EntitlementService $entitlements,
        private readonly TenantOnboardingService $onboarding,
        private readonly DeviceLicensingService $devices,
    ) {}

    public function verifyEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:16', 'max:255'],
        ]);

        try {
            $result = $this->onboarding->verifyOwnerEmail($validated['token']);

            return response()->json(['data' => $result]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function subscriptionSummary(): JsonResponse
    {
        $companyId = $this->context->requireCompanyId();
        $snapshot = $this->entitlements->getTenantSubscriptionSnapshot($companyId);
        $invoices = DB::table('saas_invoices')
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $availablePlans = DB::table('saas_plans as p')
            ->join('saas_plan_versions as pv', 'pv.plan_id', '=', 'p.id')
            ->where('p.status', 'active')
            ->where('pv.state', 'published')
            ->orderBy('pv.price_minor')
            ->get(['p.id', 'p.code', 'p.name', 'pv.id as plan_version_id', 'pv.version_number', 'pv.currency_code', 'pv.billing_interval', 'pv.price_minor', 'pv.trial_days']);

        return response()->json([
            'subscription' => $snapshot,
            'invoices' => $invoices,
            'available_plans' => $availablePlans,
        ]);
    }

    public function requestRenewalInvoice(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $companyId = $this->context->requireCompanyId();
        if (! $this->rbac->hasPermission($actor, 'Subscriptions', 'manage')) {
            return response()->json(['message' => 'Missing subscriptions.manage permission.'], 403);
        }

        $invoice = $this->entitlements->createRenewalInvoice($companyId);

        return response()->json(['invoice' => $invoice], 201);
    }

    public function listDevices(): JsonResponse
    {
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $rows = DB::table('saas_device_registrations')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->orderByDesc('id')
            ->get(['device_uuid', 'device_type', 'device_name', 'counter_id', 'allowed_capabilities_json', 'status', 'paired_at', 'last_seen_at', 'app_version', 'revoked_at']);

        return response()->json(['data' => $rows]);
    }

    public function createPairingCode(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        if (! $this->rbac->hasPermission($actor, 'Devices', 'manage')) {
            return response()->json(['message' => 'Missing devices.manage permission.'], 403);
        }

        $validated = $request->validate([
            'device_type' => ['required', 'in:cashier,waiter,kds,bar,display,bridge,kiosk'],
            'device_name' => ['required', 'string', 'max:120'],
            'counter_id' => ['nullable', 'integer'],
        ]);

        try {
            $paired = $this->devices->createPairingCode(
                $companyId,
                $outletId,
                $validated['device_type'],
                $validated['device_name'],
                isset($validated['counter_id']) ? (int) $validated['counter_id'] : null,
            );

            return response()->json(['data' => $paired], 201);
        } catch (RuntimeException $e) {
            $code = in_array((int) $e->getCode(), [402, 403, 404, 422], true) ? (int) $e->getCode() : 422;

            return response()->json(['message' => $e->getMessage()], $code);
        }
    }

    public function completePairing(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pairing_code' => ['required', 'string', 'min:4', 'max:32'],
            'app_version' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            $result = $this->devices->completePairing(
                $validated['pairing_code'],
                (string) ($validated['app_version'] ?? '1.0.0'),
            );

            return response()->json(['data' => $result]);
        } catch (RuntimeException $e) {
            $code = in_array((int) $e->getCode(), [402, 403, 422], true) ? (int) $e->getCode() : 422;

            return response()->json(['message' => $e->getMessage()], $code);
        }
    }

    public function revokeDevice(Request $request, string $deviceUuid): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $companyId = $this->context->requireCompanyId();
        if (! $this->rbac->hasPermission($actor, 'Devices', 'manage')) {
            return response()->json(['message' => 'Missing devices.manage permission.'], 403);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->devices->revokeDevice($companyId, $deviceUuid, (string) ($validated['reason'] ?? 'Revoked by tenant administrator.'));

            return response()->json(['revoked' => true, 'device_uuid' => $deviceUuid]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }
    }

    public function issueOfflineLease(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'device_uuid' => ['required', 'uuid'],
            'counter_id' => ['nullable', 'integer'],
        ]);

        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        try {
            $lease = $this->devices->issueOfflineLease(
                $companyId,
                $outletId,
                $actor->id,
                $validated['device_uuid'],
                isset($validated['counter_id']) ? (int) $validated['counter_id'] : null,
            );

            return response()->json(['lease' => $lease], 201);
        } catch (RuntimeException $e) {
            $code = in_array((int) $e->getCode(), [402, 403, 404], true) ? (int) $e->getCode() : 403;

            return response()->json(['message' => $e->getMessage()], $code);
        }
    }

    public function verifyOfflineReconnect(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'payload_b64' => ['required', 'string'],
            'signature_b64' => ['required', 'string'],
            'monotonic_ms' => ['nullable', 'integer', 'min:0'],
        ]);

        $result = $this->devices->verifyOfflineLeaseReconnect(
            $validated['payload_b64'],
            $validated['signature_b64'],
            $this->context->requireCompanyId(),
            $this->context->requireOutletId(),
            (int) ($validated['monotonic_ms'] ?? 0),
        );

        return response()->json($result, $result['valid'] ? 200 : 422);
    }

    public function grantSupportConsent(Request $request, string $sessionUuid): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $companyId = $this->context->requireCompanyId();

        if (! $this->rbac->hasPermission($actor, 'Subscriptions', 'manage')) {
            return response()->json(['message' => 'Only authorized tenant administrators can grant support consent.'], 403);
        }

        $affected = DB::table('tenant_support_sessions')
            ->where('session_uuid', $sessionUuid)
            ->where('company_id', $companyId)
            ->whereNull('revoked_at')
            ->update([
                'tenant_consent_granted' => true,
                'consent_granted_by_user_id' => $actor->id,
                'consent_granted_at' => now(),
                'updated_at' => now(),
            ]);

        if ($affected === 0) {
            return response()->json(['message' => 'Support session request not found.'], 404);
        }

        return response()->json(['consent_granted' => true, 'session_uuid' => $sessionUuid]);
    }

    public function revokeSupportConsent(Request $request, string $sessionUuid): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $companyId = $this->context->requireCompanyId();

        if (! $this->rbac->hasPermission($actor, 'Subscriptions', 'manage')) {
            return response()->json(['message' => 'Missing subscriptions.manage permission.'], 403);
        }

        $affected = DB::table('tenant_support_sessions')
            ->where('session_uuid', $sessionUuid)
            ->where('company_id', $companyId)
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => now(),
                'revoked_by_type' => 'tenant_user',
                'revoked_by_id' => $actor->id,
                'updated_at' => now(),
            ]);

        if ($affected === 0) {
            return response()->json(['message' => 'Support session not found.'], 404);
        }

        return response()->json(['revoked' => true, 'session_uuid' => $sessionUuid]);
    }

    public function signPrintJob(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'printer_id' => ['required', 'integer'],
            'sale_no' => ['nullable', 'string', 'max:64'],
            'job_type' => ['required', 'in:receipt,kot,bot,reprint'],
            'reprint_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        if ($validated['job_type'] === 'reprint') {
            if (empty($validated['reprint_reason'])) {
                return response()->json(['message' => 'Reprint reason is required.'], 422);
            }
            if (! $this->rbac->hasPermission($actor, 'POS', 'reprint')) {
                return response()->json(['message' => 'Missing pos.reprint permission.'], 403);
            }
        }

        $jobId = (string) Str::uuid();
        $nonce = (string) Str::uuid();
        $expiresAt = now()->addMinutes(2)->timestamp;
        $secret = (string) (config('zolo.print_bridge_hmac_secret') ?: hash('sha256', (string) config('app.key').'|print-bridge'));

        $envelope = [
            'job_id' => $jobId,
            'company_id' => $companyId,
            'outlet_id' => $outletId,
            'printer_id' => (int) $validated['printer_id'],
            'job_type' => $validated['job_type'],
            'sale_no' => $validated['sale_no'] ?? null,
            'nonce' => $nonce,
            'exp' => $expiresAt,
        ];
        ksort($envelope);
        $canonical = json_encode($envelope, JSON_UNESCAPED_SLASHES) ?: '{}';
        $signature = hash_hmac('sha256', $canonical, $secret);

        return response()->json([
            'envelope' => $envelope,
            'signature' => $signature,
        ]);
    }
}
