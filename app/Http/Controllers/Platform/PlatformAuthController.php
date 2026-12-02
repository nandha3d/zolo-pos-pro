<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Services\PlatformAuditService;
use App\Domain\Platform\Services\PlatformRbacService;
use App\Domain\Platform\Services\PlatformTotpService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Authentication, mandatory MFA, and operator invitation acceptance
 * strictly scoped to the `platform` guard.
 */
final class PlatformAuthController extends Controller
{
    public function __construct(
        private readonly LegacyPasswordAdapter $passwords,
        private readonly PlatformTotpService $totp,
        private readonly PlatformRbacService $rbac,
        private readonly PlatformAuditService $audit,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = strtolower(trim((string) $validated['email']));
        /** @var PlatformUser|null $user */
        $user = PlatformUser::query()->where('email', $email)->first();

        if ($user !== null && $user->locked_until !== null && $user->locked_until->isFuture()) {
            return response()->json(['message' => 'Account temporarily locked due to failed attempts.'], 429);
        }

        if ($user === null || ! $user->isActive() || ! Hash::driver('argon2id')->check($validated['password'], $user->password)) {
            if ($user !== null) {
                $attempts = $user->failed_attempts + 1;
                $user->failed_attempts = $attempts;
                if ($attempts >= 5) {
                    $user->locked_until = now()->addMinutes(15);
                }
                $user->save();
            }

            $this->audit->record(
                action: 'platform.auth.login_failed',
                actorPlatformUserId: $user?->id,
                targetType: 'platform_user',
                targetId: $user?->id,
                after: ['reason' => 'invalid_credentials_or_inactive'],
                request: $request,
            );

            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        $user->failed_attempts = 0;
        $user->locked_until = null;
        $user->last_login_at = now();
        $user->last_login_ip = $request->ip();
        $user->save();

        Auth::guard('platform')->login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('platform_session_version', $user->session_version);
            $request->session()->put('platform_mfa_verified', false);
            $request->session()->put('platform_mfa_user_id', $user->id);
        }

        $this->audit->record(
            action: 'platform.auth.password_verified',
            actorPlatformUserId: $user->id,
            targetType: 'platform_user',
            targetId: $user->id,
            request: $request,
        );

        return response()->json([
            'authenticated' => true,
            'mfa_required' => $user->mfa_enforced,
            'roles' => $this->rbac->getRoleSlugs($user),
        ]);
    }

    public function verifyMfa(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        /** @var PlatformUser|null $user */
        $user = Auth::guard('platform')->user();
        if (! $user instanceof PlatformUser || ! $user->isActive()) {
            return response()->json(['message' => 'Platform authentication required.'], 401);
        }

        if (! $this->totp->verifyUserFactorOrRecoveryCode($user->id, $validated['code'])) {
            $this->audit->record(
                action: 'platform.auth.mfa_failed',
                actorPlatformUserId: $user->id,
                targetType: 'platform_user',
                targetId: $user->id,
                request: $request,
            );

            return response()->json(['message' => 'Invalid MFA or recovery code.'], 422);
        }

        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('platform_session_version', $user->session_version);
            $request->session()->put('platform_mfa_verified', true);
            $request->session()->put('platform_mfa_user_id', $user->id);
        }

        $this->audit->record(
            action: 'platform.auth.mfa_verified',
            actorPlatformUserId: $user->id,
            targetType: 'platform_user',
            targetId: $user->id,
            request: $request,
        );

        return response()->json([
            'mfa_verified' => true,
            'user' => $this->serializeOperator($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var PlatformUser|null $user */
        $user = Auth::guard('platform')->user();
        if ($user instanceof PlatformUser) {
            $this->audit->record(
                action: 'platform.auth.logout',
                actorPlatformUserId: $user->id,
                targetType: 'platform_user',
                targetId: $user->id,
                request: $request,
            );
        }

        Auth::guard('platform')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['logged_out' => true]);
    }

    public function me(): JsonResponse
    {
        /** @var PlatformUser $user */
        $user = Auth::guard('platform')->user();

        return response()->json([
            'user' => $this->serializeOperator($user),
            'environment' => config('app.env'),
        ]);
    }

    public function acceptInvitation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:16', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
        ]);

        $tokenHash = hash('sha256', $validated['token']);
        $invitation = DB::table('platform_invitations')
            ->where('token_hash', $tokenHash)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->first();

        if ($invitation === null || now()->greaterThan($invitation->expires_at)) {
            return response()->json(['message' => 'Invitation token is invalid or expired.'], 422);
        }

        if (DB::table('platform_users')->where('email', $invitation->email)->exists()) {
            return response()->json(['message' => 'Operator account already exists.'], 409);
        }

        $result = DB::transaction(function () use ($invitation, $validated): array {
            $now = now();
            $userId = (int) DB::table('platform_users')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'email' => $invitation->email,
                'full_name' => $invitation->full_name,
                'password' => $this->passwords->hashPassword($validated['password']),
                'status' => 'active',
                'mfa_enforced' => true,
                'failed_attempts' => 0,
                'session_version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('platform_role_assignments')->insert([
                'platform_user_id' => $userId,
                'role_id' => (int) $invitation->role_id,
                'assigned_by_platform_user_id' => $invitation->invited_by_platform_user_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('platform_invitations')
                ->where('id', $invitation->id)
                ->update(['accepted_at' => $now, 'updated_at' => $now]);

            $mfa = $this->totp->provisionTotpAndRecoveryCodes($userId, (string) $invitation->email);

            return ['user_id' => $userId, 'mfa' => $mfa];
        });

        $this->audit->record(
            action: 'platform.invitation.accepted',
            actorPlatformUserId: $result['user_id'],
            targetType: 'platform_invitation',
            targetId: $invitation->id,
            request: $request,
        );

        return response()->json([
            'activated' => true,
            'platform_user_id' => $result['user_id'],
            'totp_secret' => $result['mfa']['secret'],
            'provisioning_uri' => $result['mfa']['provisioning_uri'],
            'recovery_codes' => $result['mfa']['recovery_codes'],
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeOperator(PlatformUser $user): array
    {
        return [
            'id' => $user->id,
            'public_id' => $user->public_id,
            'email' => $user->email,
            'full_name' => $user->full_name,
            'status' => $user->status,
            'mfa_enforced' => $user->mfa_enforced,
            'roles' => $this->rbac->getRoleSlugs($user),
            'permissions' => $this->rbac->getPermissions($user),
        ];
    }
}
