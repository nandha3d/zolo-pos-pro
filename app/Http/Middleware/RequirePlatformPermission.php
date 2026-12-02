<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Services\PlatformRbacService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces deny-by-default Platform Control Plane permission checks.
 */
final class RequirePlatformPermission
{
    public function __construct(
        private readonly PlatformRbacService $rbac,
    ) {}

    public function handle(Request $request, Closure $next, string $permissionKey): Response
    {
        $user = Auth::guard('platform')->user();
        if (! $user instanceof PlatformUser) {
            return response()->json(['message' => 'Platform authentication required.'], 401);
        }

        if (! $this->rbac->hasPermission($user, $permissionKey)) {
            return response()->json([
                'message' => 'Forbidden. Missing required platform permission.',
                'permission' => $permissionKey,
            ], 403);
        }

        return $next($request);
    }
}
