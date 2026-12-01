<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves authoritative company and outlet context exclusively from the authenticated user's
 * membership and assigned outlet list, rejecting forged cross-tenant IDs.
 */
final class TenantOutletContextMiddleware
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $requestedCompanyId = $request->header('X-Company-Id') ?? $request->input('company_id');
        $requestedOutletId = $request->header('X-Outlet-Id')
            ?? $request->input('outlet_id')
            ?? ($request->hasSession() ? $request->session()->get('outlet_id') : null);

        $this->tenantContext->resolveForUser(
            $user,
            is_numeric($requestedCompanyId) ? (int) $requestedCompanyId : null,
            is_numeric($requestedOutletId) ? (int) $requestedOutletId : null,
        );

        return $next($request);
    }
}
