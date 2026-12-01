<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Models\Company;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Settings\Models\PricingPlan;
use App\Domain\Settings\Services\TenantSettingsResolver;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class AuthController extends Controller
{
    public function __construct(
        private readonly LegacyPasswordAdapter $passwords,
        private readonly RbacService $rbac,
        private readonly TenantSettingsResolver $settingsResolver,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email_address' => ['nullable', 'email', 'max:100'],
            'password' => ['nullable', 'string', 'max:255'],
            'login_pin' => ['nullable', 'string', 'min:4', 'max:12'],
            'login_type' => ['nullable', 'integer', 'in:1,2'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $loginType = (int) ($validated['login_type'] ?? (isset($validated['login_pin']) ? 2 : 1));
        $throttleKey = 'zolo-login:'.sha1(($request->ip() ?? '0.0.0.0').'|'.($validated['email_address'] ?? 'pin'));
        $maxAttempts = (int) config('zolo.rate_limits.login_per_minute', 10);

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'message' => 'Too many login attempts. Please try again later.',
                'retry_after' => $seconds,
            ], 429);
        }

        /** @var ZoloUser|null $user */
        $user = null;
        $authenticated = false;

        if ($loginType === 1) {
            $email = (string) ($validated['email_address'] ?? '');
            $plain = (string) ($validated['password'] ?? '');
            if ($email !== '' && $plain !== '') {
                /** @var ZoloUser|null $user */
                $user = ZoloUser::query()
                    ->withoutGlobalScope('tenant_company')
                    ->where('email_address', $email)
                    ->where('del_status', 'Live')
                    ->first();

                if ($user !== null) {
                    $authenticated = $this->passwords->verifyAndUpgradePassword($user, $plain);
                }
            }
        } else {
            $pin = (string) ($validated['login_pin'] ?? '');
            if ($pin !== '') {
                $candidates = ZoloUser::query()
                    ->withoutGlobalScope('tenant_company')
                    ->where('del_status', 'Live')
                    ->where(function ($q) use ($pin): void {
                        $q->whereNotNull('login_pin_hash')
                            ->orWhere('login_pin', $pin);
                    })
                    ->get();

                foreach ($candidates as $candidate) {
                    /** @var ZoloUser $candidate */
                    if ($this->passwords->verifyAndUpgradePin($candidate, $pin)) {
                        $user = $candidate;
                        $authenticated = true;
                        break;
                    }
                }
            }
        }

        if (! $authenticated || $user === null) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        if ($user->active_status !== 'Active' || $user->will_login !== 'Yes') {
            RateLimiter::hit($throttleKey, 60);

            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        if (! $user->isSuperAdmin() && $user->company_id !== null) {
            /** @var Company|null $company */
            $company = Company::query()->live()->find($user->company_id);
            if ($company === null || $company->is_active !== 1 || $company->is_block_all_user === 'Yes') {
                return response()->json(['message' => 'Company account is inactive or suspended.'], 403);
            }
        }

        RateLimiter::clear($throttleKey);

        $user->last_login = now()->format('Y-m-d H:i:s');
        $user->save();

        if ($request->hasSession()) {
            Auth::login($user);
            $request->session()->regenerate();
            $request->session()->put('company_id', $user->company_id);
            $request->session()->put('outlet_id', $user->outlet_id);
        }

        $token = null;
        if (isset($validated['device_name']) || $request->is('api/*')) {
            $token = $user->createToken($validated['device_name'] ?? 'pos-client', ['*'])->plainTextToken;
        }

        if ($user->isSuperAdmin()) {
            $this->rbac->recordAudit($user->id, 'SuperAdmin Login', 'Super Admin signed in.', $user->outlet_id);
        }

        return response()->json([
            'message' => 'Authenticated.',
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'full_name' => $user->full_name,
                'email_address' => $user->email_address,
                'role' => $user->role,
                'designation' => $user->designation,
                'company_id' => $user->company_id,
                'outlet_id' => $user->outlet_id,
                'assigned_outlets' => $user->assignedOutletIds(),
                'language' => $user->language ?? 'english',
            ],
            'settings' => $user->company_id ? $this->settingsResolver->resolve($user->company_id, $user->outlet_id) : [],
        ]);
    }

    public function waiterLoginCheck(Request $request): JsonResponse
    {
        $request->merge(['login_type' => $request->filled('login_pin') ? 2 : 1]);

        return $this->login($request);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user instanceof ZoloUser && $request->bearerToken() !== null) {
            $user->currentAccessToken()->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var ZoloUser $user */
        $user = $request->user();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'full_name' => $user->full_name,
                'email_address' => $user->email_address,
                'role' => $user->role,
                'designation' => $user->designation,
                'company_id' => $user->company_id,
                'outlet_id' => $user->outlet_id,
                'assigned_outlets' => $user->assignedOutletIds(),
            ],
            'settings' => $user->company_id ? $this->settingsResolver->resolve($user->company_id, $user->outlet_id) : [],
        ]);
    }

    public function selectOutlet(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'outlet_id' => ['required', 'integer', 'min:1'],
        ]);

        /** @var ZoloUser $user */
        $user = $request->user();
        $outletId = (int) $validated['outlet_id'];

        if (! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->json(['message' => 'Outlet access denied.'], 403);
        }

        if ($request->hasSession()) {
            $request->session()->put('outlet_id', $outletId);
        }

        return response()->json([
            'message' => 'Outlet selected.',
            'outlet_id' => $outletId,
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'old_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        /** @var ZoloUser $user */
        $user = $request->user();
        if (! $this->passwords->verifyAndUpgradePassword($user, $validated['old_password'])) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $user->password = $this->passwords->hashPassword($validated['new_password']);
        $user->password_algo = 'argon2id';
        $user->password_rehashed_at = now()->toDateTimeString();
        $user->must_reset_password = false;
        $user->save();

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $this->rbac->recordAudit($user->id, 'Password Changed', 'User updated password.', $user->outlet_id);

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function changePin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'old_pin' => ['nullable', 'string', 'min:4', 'max:12'],
            'new_pin' => ['required', 'string', 'min:4', 'max:12'],
        ]);

        /** @var ZoloUser $user */
        $user = $request->user();
        if (($user->login_pin_hash !== null || $user->login_pin !== null) && ! $this->passwords->verifyAndUpgradePin($user, (string) ($validated['old_pin'] ?? ''))) {
            return response()->json(['message' => 'Current PIN is incorrect.'], 422);
        }

        $user->login_pin_hash = $this->passwords->hashPin($validated['new_pin']);
        $user->login_pin = null;
        $user->save();

        return response()->json(['message' => 'Login PIN updated successfully.']);
    }

    public function forgotPasswordStepOne(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email_address' => ['required', 'email'],
        ]);

        $throttleKey = 'zolo-reset:'.sha1(($request->ip() ?? '0.0.0.0').'|'.$validated['email_address']);
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return response()->json(['message' => 'Too many reset requests.'], 429);
        }
        RateLimiter::hit($throttleKey, 300);

        /** @var ZoloUser|null $user */
        $user = ZoloUser::query()
            ->withoutGlobalScope('tenant_company')
            ->where('email_address', $validated['email_address'])
            ->where('del_status', 'Live')
            ->first();

        if ($user !== null) {
            $token = Str::random(40);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email_address],
                ['token' => hash('sha256', $token), 'created_at' => now()]
            );
        }

        return response()->json([
            'message' => 'If an account matches that email, password reset instructions have been issued.',
        ]);
    }

    public function forgotPasswordStepDone(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email_address' => ['required', 'email'],
            'token' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        $record = DB::table('password_reset_tokens')
            ->where('email', $validated['email_address'])
            ->first();

        if ($record === null || ! hash_equals((string) $record->token, hash('sha256', $validated['token']))) {
            return response()->json(['message' => 'Invalid or expired reset token.'], 422);
        }

        if (now()->subMinutes(60)->isAfter((string) $record->created_at)) {
            return response()->json(['message' => 'Invalid or expired reset token.'], 422);
        }

        /** @var ZoloUser|null $user */
        $user = ZoloUser::query()
            ->withoutGlobalScope('tenant_company')
            ->where('email_address', $validated['email_address'])
            ->where('del_status', 'Live')
            ->first();

        if ($user === null) {
            return response()->json(['message' => 'Invalid or expired reset token.'], 422);
        }

        $user->password = $this->passwords->hashPassword($validated['new_password']);
        $user->password_algo = 'argon2id';
        $user->password_rehashed_at = now()->toDateTimeString();
        $user->must_reset_password = false;
        $user->save();

        DB::table('password_reset_tokens')->where('email', $validated['email_address'])->delete();

        return response()->json(['message' => 'Password reset complete.']);
    }

    /**
     * Preserves legacy /singup compatibility route for SaaS tenant registration.
     */
    public function singup(Request $request): JsonResponse
    {
        if ($request->isMethod('GET')) {
            return response()->json([
                'plans' => PricingPlan::query()->live()->get(),
            ]);
        }

        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:50'],
            'full_name' => ['required', 'string', 'max:25'],
            'email_address' => ['required', 'email', 'max:50'],
            'phone' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'plan_id' => ['required', 'integer', 'exists:tbl_pricing_plans,id'],
        ]);

        $exists = ZoloUser::query()
            ->withoutGlobalScope('tenant_company')
            ->where('email_address', $validated['email_address'])
            ->where('del_status', 'Live')
            ->exists();

        if ($exists) {
            return response()->json(['message' => 'Email address is already registered.'], 422);
        }

        /** @var PricingPlan $plan */
        $plan = PricingPlan::query()->live()->findOrFail((int) $validated['plan_id']);

        $result = DB::transaction(function () use ($validated, $plan): array {
            $companyId = (int) DB::table('tbl_companies')->insertGetId([
                'business_name' => $validated['business_name'],
                'short_name' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $validated['business_name']) ?: 'ZP', 0, 2)),
                'phone' => $validated['phone'],
                'plan_id' => $plan->id,
                'monthly_cost' => $plan->monthly_cost,
                'is_active' => 1,
                'del_status' => 'Live',
                'created_date' => now(),
            ]);

            $outletId = (int) DB::table('tbl_outlets')->insertGetId([
                'outlet_name' => $validated['business_name'].' Main',
                'outlet_code' => 'OUT-'.$companyId,
                'phone' => $validated['phone'],
                'email' => $validated['email_address'],
                'company_id' => $companyId,
                'active_status' => 'active',
                'del_status' => 'Live',
            ]);

            $userId = (int) DB::table('tbl_users')->insertGetId([
                'full_name' => $validated['full_name'],
                'phone' => $validated['phone'],
                'email_address' => $validated['email_address'],
                'password' => $this->passwords->hashPassword($validated['password']),
                'password_algo' => 'argon2id',
                'designation' => 'Admin',
                'will_login' => 'Yes',
                'role' => 'Admin',
                'outlet_id' => $outletId,
                'outlets' => (string) $outletId,
                'company_id' => $companyId,
                'active_status' => 'Active',
                'del_status' => 'Live',
            ]);

            return ['company_id' => $companyId, 'outlet_id' => $outletId, 'user_id' => $userId];
        });

        return response()->json(['message' => 'Tenant registered.', 'data' => $result], 201);
    }

    public function accessDenied(): JsonResponse
    {
        return response()->json(['message' => __('zolo.desktop_access_denied')], 403);
    }
}
