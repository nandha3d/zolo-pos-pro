<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves authoritative company and outlet context exclusively from the authenticated user's
 * normalized membership and outlet assignments, rejecting forged or conflicting identifiers.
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

        $headerCompany = $request->header('X-Company-Id');
        $inputCompany = $request->input('company_id');
        $requestedCompanyId = $this->resolveNonConflictingPositiveInt($headerCompany, $inputCompany, 'company');

        $headerOutlet = $request->header('X-Outlet-Id');
        $inputOutlet = $request->input('outlet_id');
        $sessionOutlet = $request->hasSession() ? $request->session()->get('outlet_id') : null;
        $requestedOutletId = $this->resolveNonConflictingPositiveInt($headerOutlet, $inputOutlet, 'outlet')
            ?? $this->parsePositiveInt($sessionOutlet, 'outlet');

        $correlationId = $request->attributes->get('correlation_id');

        $this->tenantContext->resolveForUser(
            $user,
            $requestedCompanyId,
            $requestedOutletId,
            $request->is('api/*') ? 'api' : 'session',
            is_string($correlationId) ? $correlationId : null,
        );

        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }

    private function resolveNonConflictingPositiveInt(mixed $headerVal, mixed $inputVal, string $label): ?int
    {
        $h = $this->parsePositiveInt($headerVal, $label);
        $i = $this->parsePositiveInt($inputVal, $label);

        if ($h !== null && $i !== null && $h !== $i) {
            abort(403, "Conflicting {$label} scope identifiers.");
        }

        return $h ?? $i;
    }

    private function parsePositiveInt(mixed $value, string $label): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            if ($value <= 0) {
                abort(422, "Invalid {$label} identifier.");
            }

            return $value;
        }

        if (is_string($value) && preg_match('/^[1-9][0-9]*$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        abort(422, "Malformed {$label} identifier.");
    }
}
