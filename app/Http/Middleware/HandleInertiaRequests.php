<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\NavigationRegistry;
use App\Domain\Identity\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

/**
 * Inertia 3 shared request context scoped cleanly to safe merchant UI state.
 * Never leaks secrets, raw tokens, or unrestricted internal permissions.
 */
final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly NavigationRegistry $navigation,
        private readonly TenantContext $context,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'appName' => 'Zolo POS Pro',
            'appVersion' => (string) config('zolo.version', '7.8-laravel13'),
            'csrfToken' => csrf_token(),
            'auth' => fn (): array => [
                'user' => $this->resolveUserSummary($request),
            ],
            'tenant' => fn (): array => str_starts_with($request->path(), 'platform')
                ? $this->neutralTenantSummary()
                : $this->resolveTenantSummary(),
            'navigationSections' => fn (): array => $this->navigation->forUser(
                $request->user() instanceof ZoloUser ? $request->user() : null
            ),
            'flash' => fn (): array => [
                'status' => $request->session()->get('status'),
                'error' => $request->session()->get('error'),
                'issuedQrUrl' => $request->session()->get('issued_qr_url'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveUserSummary(Request $request): ?array
    {
        $user = $request->user();
        if (! $user instanceof ZoloUser) {
            return null;
        }

        return [
            'id' => (int) $user->id,
            'fullName' => (string) $user->full_name,
            'email' => (string) $user->email_address,
            'designation' => (string) ($user->designation ?: $user->role ?: 'Staff'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveTenantSummary(): array
    {
        $companyId = $this->context->companyId();
        if ($companyId === null || $companyId <= 0) {
            return $this->neutralTenantSummary();
        }

        $company = DB::table('tbl_companies')
            ->where('id', $companyId)
            ->first(['business_name', 'short_name', 'currency', 'lifecycle_status']);

        $subscription = DB::table('saas_subscriptions')
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->first(['status', 'grace_ends_at']);

        $status = (string) ($subscription->status ?? 'active');
        $graceDaysLeft = null;
        if ($status === 'grace' && $subscription?->grace_ends_at !== null) {
            $graceDaysLeft = max(0, (int) now()->diffInDays($subscription->grace_ends_at, false));
        }

        $businessName = (string) ($company->business_name ?? 'Zolo POS Pro');
        $shortName = trim((string) ($company->short_name ?? ''));
        if ($shortName === '') {
            $shortName = strtoupper(substr($businessName, 0, 1)) ?: 'Z';
        }

        return [
            'companyId' => $companyId,
            'outletId' => $this->context->outletId(),
            'businessName' => $businessName,
            'shortName' => substr($shortName, 0, 2),
            'currency' => (string) ($company->currency ?? '$'),
            'rtl' => in_array(app()->getLocale(), ['ar', 'he', 'ur', 'fa'], true),
            'subscriptionStatus' => $status,
            'graceDaysLeft' => $graceDaysLeft,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function neutralTenantSummary(): array
    {
        return [
            'companyId' => null,
            'outletId' => null,
            'businessName' => 'Zolo POS Pro',
            'shortName' => 'Z',
            'currency' => '$',
            'rtl' => app()->getLocale() === 'ar',
            'subscriptionStatus' => 'active',
            'graceDaysLeft' => null,
        ];
    }
}
