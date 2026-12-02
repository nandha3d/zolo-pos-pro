<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Models\PlatformUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces strictly separated `platform` guard authentication and active session version.
 * Rejects tenant guard identities and enforces idle/version invalidation.
 */
final class EnsurePlatformAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('platform')->user();

        if (! $user instanceof PlatformUser || ! $user->isActive()) {
            return $this->unauthenticatedResponse($request);
        }

        if ($request->hasSession()) {
            $sessionVersion = (int) $request->session()->get('platform_session_version', 0);
            if ($sessionVersion !== (int) $user->session_version) {
                Auth::guard('platform')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $this->unauthenticatedResponse($request);
            }
        }

        return $next($request);
    }

    private function unauthenticatedResponse(Request $request): Response
    {
        if ($request->expectsJson() || str_starts_with($request->path(), 'platform/api')) {
            return response()->json(['message' => 'Platform authentication required.'], 401);
        }

        return redirect()->route('platform.login');
    }
}
