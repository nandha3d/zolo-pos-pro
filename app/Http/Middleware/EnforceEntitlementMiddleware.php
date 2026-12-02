<?php

namespace App\Http\Middleware;

use App\Domain\Billing\Services\EntitlementService;
use App\Domain\Identity\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces SaaS subscription lifecycle access rules and feature entitlements on tenant routes.
 */
final class EnforceEntitlementMiddleware
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly EntitlementService $entitlements,
    ) {}

    public function handle(Request $request, Closure $next, string $mode = 'read', ?string $feature = null): Response
    {
        if ($this->context->companyId() === null) {
            return response()->json(['message' => 'Tenant context required for entitlement check.'], 403);
        }

        try {
            $companyId = $this->context->requireCompanyId();
            if ($feature !== null && $feature !== '') {
                $this->entitlements->assertFeatureEnabled($companyId, $feature, $mode);
            } else {
                $this->entitlements->assertOperationAllowed($companyId, $mode);
            }
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();
            $status = in_array($code, [402, 403, 404], true) ? $code : 403;

            return response()->json(['message' => $e->getMessage()], $status);
        }

        return $next($request);
    }
}
