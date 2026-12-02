<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ports legacy Site_setting hook restrictions when ZOLO_DEMO_MODE=true.
 */
final class DemoModeGuardMiddleware
{
    private const array BLOCKED_SEGMENTS = [
        'setting',
        'changeProfile',
        'changePassword',
        'resetDailySales',
        'exportDailySales',
        'TaxSetting',
        'whiteLabel',
        'update',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('zolo.demo_mode')) {
            return $next($request);
        }

        $path = ltrim($request->path(), '/');
        $isDelete = $request->isMethod('DELETE') || str_contains(strtolower($path), 'delete');
        $isBlockedSegment = false;
        foreach (self::BLOCKED_SEGMENTS as $segment) {
            if (stripos($path, $segment) !== false) {
                $isBlockedSegment = true;
                break;
            }
        }

        if (($isDelete || ($isBlockedSegment && ! $request->isMethodSafe()))) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'This action is disabled in demo mode.'], 403);
            }

            abort(403, 'This action is disabled in demo mode.');
        }

        return $next($request);
    }
}
