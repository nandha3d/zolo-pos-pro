<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireTenantPermission
{
    public function __construct(private readonly TenantResourcePolicy $policy) {}

    public function handle(Request $request, Closure $next, string $module, string $action): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser
            && $this->policy->accessModule($actor, ctype_digit($module) ? (int) $module : $module, $action), 403);

        return $next($request);
    }
}
