<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Models\Company;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Settings\Models\Plugin;
use App\Domain\Settings\Services\TenantSettingsResolver;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SettingsController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly TenantSettingsResolver $resolver,
        private readonly RbacService $rbac,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 31, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $companyId = (int) $this->tenantContext->companyId();

        return response()->json([
            'data' => $this->resolver->resolve($companyId, $this->tenantContext->outletId()),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 31, 'update')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'business_name' => ['sometimes', 'string', 'max:50'],
            'currency' => ['sometimes', 'string', 'max:50'],
            'precision' => ['sometimes', 'integer', 'min:0', 'max:4'],
            'zone_name' => ['sometimes', 'timezone'],
            'date_format' => ['sometimes', 'string', 'max:50'],
            'invoice_footer' => ['nullable', 'string', 'max:500'],
            'smtp_details' => ['sometimes', 'array'],
            'sms_details' => ['sometimes', 'array'],
            'payment_settings' => ['sometimes', 'array'],
        ]);

        /** @var Company $company */
        $company = Company::query()->live()->findOrFail((int) $this->tenantContext->companyId());

        foreach (['smtp_details', 'sms_details', 'payment_settings'] as $secretField) {
            if (isset($validated[$secretField])) {
                $company->{$secretField} = $this->resolver->encryptSecretPayload($validated[$secretField]);
                unset($validated[$secretField]);
            }
        }

        $company->fill($validated);
        $company->save();

        $this->rbac->recordAudit($actor->id, 'Settings Updated', 'Updated company settings.', $this->tenantContext->outletId());

        return response()->json([
            'data' => $this->resolver->resolve($company->id, $this->tenantContext->outletId()),
        ]);
    }

    public function updateTax(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 52, 'update_tax')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'collect_tax' => ['required', 'in:Yes,No'],
            'tax_is_gst' => ['required', 'in:Yes,No'],
            'tax_type' => ['required', 'integer', 'in:1,2'],
            'tax_setting' => ['required', 'array'],
        ]);

        /** @var Company $company */
        $company = Company::query()->live()->findOrFail((int) $this->tenantContext->companyId());
        $company->collect_tax = $validated['collect_tax'];
        $company->tax_is_gst = $validated['tax_is_gst'];
        $company->tax_type = $validated['tax_type'];
        $company->tax_setting = json_encode($validated['tax_setting'], JSON_THROW_ON_ERROR);
        $company->save();

        return response()->json(['message' => 'Tax settings updated.']);
    }

    public function updateWhiteLabel(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 49, 'update')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'site_name' => ['required', 'string', 'max:200'],
            'footer' => ['nullable', 'string', 'max:300'],
        ]);

        /** @var Company $company */
        $company = Company::query()->live()->findOrFail((int) $this->tenantContext->companyId());
        $current = json_decode((string) ($company->white_label ?? '{}'), true) ?: [];
        $company->white_label = json_encode(array_merge($current, $validated), JSON_THROW_ON_ERROR);
        $company->save();

        return response()->json(['message' => 'White-label updated.']);
    }

    public function plugins(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 316, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $plugins = Plugin::query()
            ->forCompany((int) $this->tenantContext->companyId())
            ->live()
            ->get();

        return response()->json(['data' => $plugins]);
    }
}
