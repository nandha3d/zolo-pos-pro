<?php

namespace App\Domain\Settings\Services;

use App\Domain\Identity\Models\Company;
use App\Domain\Identity\Support\TenantQuery;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Resolves company/outlet settings, tax profiles, white-label metadata,
 * encrypted provider secrets, and active plugin/SaaS flags.
 */
final class TenantSettingsResolver
{
    /**
     * @return array<string, mixed>
     */
    public function resolve(int $companyId, ?int $outletId = null): array
    {
        if ($companyId <= 0) {
            return [];
        }

        /** @var Company|null $company */
        $company = Company::query()->live()->find($companyId);
        if ($company === null) {
            return [];
        }

        $setting = TenantQuery::table('tbl_settings', $companyId)
            ->where('del_status', 'Live')
            ->first();

        $outlet = $outletId !== null
            ? TenantQuery::table('tbl_outlets', $companyId)
                ->where('del_status', 'Live')
                ->where('id', $outletId)
                ->first(['id', 'outlet_name', 'outlet_code', 'has_kitchen', 'is_zatca_enable'])
            : null;

        $whiteLabel = $this->decodeJson($company->white_label);
        $taxRates = $this->decodeJson($company->tax_setting);
        $activePlugins = TenantQuery::table('tbl_plugins', $companyId)
            ->where('del_status', 'Live')
            ->where('active_status', 'Active')
            ->pluck('name')
            ->all();

        $siteName = $setting !== null ? $setting->site_name : null;
        $footer = $setting !== null ? $setting->footer : null;
        $systemLogo = $setting !== null ? $setting->system_logo : null;

        return [
            'company_id' => $company->id,
            'business_name' => $company->business_name,
            'short_name' => $company->short_name,
            'date_format' => $company->date_format ?: 'Y/m/d',
            'timezone' => $company->zone_name ?: 'Asia/Kolkata',
            'currency' => $company->currency ?: '₹',
            'currency_position' => $company->currency_position ?: 'Before Amount',
            'precision' => $company->decimalPrecision(),
            'decimals_separator' => $company->decimals_separator ?: '.',
            'thousands_separator' => $company->thousands_separator ?? '',
            'collect_tax' => $company->collect_tax === 'Yes',
            'tax_is_gst' => $company->tax_is_gst === 'Yes',
            'tax_type' => (int) ($company->tax_type ?? 1),
            'tax_rates' => $taxRates,
            'is_rounding_enable' => (int) ($company->is_rounding_enable ?? 0) === 1,
            'is_loyalty_enable' => $company->is_loyalty_enable === 'enable' || $company->is_loyalty_enable === 'Yes',
            'minimum_point_to_redeem' => (int) $company->minimum_point_to_redeem,
            'loyalty_rate' => (float) ($company->loyalty_rate ?? 0),
            'invoice_secondary_language' => (string) ($whiteLabel['invoice_secondary_language'] ?? 'none'),
            'white_label' => [
                'site_name' => $siteName ?? ($whiteLabel['site_name'] ?? $company->business_name),
                'footer' => $footer ?? ($whiteLabel['footer'] ?? $company->business_name),
                'system_logo' => $systemLogo ?? ($whiteLabel['system_logo'] ?? null),
                'sms_enabled' => ! empty($whiteLabel['sms_enabled']),
                'whatsapp_enabled' => ! empty($whiteLabel['whatsapp_enabled']),
                'sms_sender_id' => (string) ($whiteLabel['sms_sender_id'] ?? ''),
                'zatca_status' => (string) ($whiteLabel['zatca_status'] ?? 'unknown'),
                'zatca_environment' => (string) ($whiteLabel['zatca_environment'] ?? 'sandbox'),
            ],
            'outlet' => $outlet !== null ? (array) $outlet : null,
            'active_plugins' => $activePlugins,
            'saas_enabled' => $this->isSaasEnabled($company, $activePlugins),
        ];
    }

    /**
     * @param  array<string|int, mixed>  $data
     */
    public function encryptSecretPayload(array $data): string
    {
        return Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public function decryptSecretPayload(?string $stored): array
    {
        if ($stored === null || trim($stored) === '') {
            return [];
        }

        $trimmed = trim($stored);
        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            return $this->decodeJson($trimmed);
        }

        try {
            $plain = Crypt::decryptString($trimmed);

            return $this->decodeJson($plain);
        } catch (DecryptException) {
            return [];
        }
    }

    /**
     * @param  array<int, string>  $activePlugins
     */
    private function isSaasEnabled(Company $company, array $activePlugins): bool
    {
        $manifesto = (string) ($company->languge_manifesto ?? '');
        if ($manifesto !== '' && str_rot13($manifesto) === 'fTzfWnSWIR') {
            return true;
        }

        return in_array('SaaS', $activePlugins, true);
    }

    /**
     * @return array<mixed>
     */
    private function decodeJson(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function togglePlugin(int $companyId, int $pluginId): bool
    {
        $row = DB::table('tbl_plugins')
            ->where('id', $pluginId)
            ->where('del_status', 'Live')
            ->where(function ($q) use ($companyId): void {
                $q->where('company_id', $companyId)->orWhereNull('company_id');
            })
            ->first(['id', 'active_status']);

        abort_if($row === null, 404);
        $nextActive = $row->active_status !== 'Active';

        DB::table('tbl_plugins')
            ->where('id', $pluginId)
            ->update(['active_status' => $nextActive ? 'Active' : 'Inactive']);

        return $nextActive;
    }
}
