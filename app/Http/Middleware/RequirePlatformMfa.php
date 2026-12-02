<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Services\PlatformRbacService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces mandatory verified MFA on active Platform Control Plane sessions.
 */
final class RequirePlatformMfa
{
    public function __construct(
        private readonly PlatformRbacService $rbac,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('platform')->user();
        if (! $user instanceof PlatformUser) {
            return response()->json(['message' => 'Platform authentication required.'], 401);
        }

        if ($user->mfa_enforced) {
            $mfaVerified = $request->hasSession()
                && (bool) $request->session()->get('platform_mfa_verified', false)
                && (int) $request->session()->get('platform_mfa_user_id', 0) === (int) $user->id;

            if (! $mfaVerified) {
                if ($request->expectsJson() || str_starts_with($request->path(), 'platform/api')) {
                    return response()->json(['message' => 'Platform MFA verification required.', 'mfa_required' => true], 403);
                }

                return redirect()->route('platform.mfa');
            }
        }

        $roles = $this->rbac->getRoleSlugs($user);
        if ($roles === []) {
            return response()->json(['message' => 'Platform operator has no active role assignment.'], 403);
        }

        return $next($request);
    }
}
