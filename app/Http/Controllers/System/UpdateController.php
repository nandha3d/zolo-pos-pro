<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tenant-surface system update status is permanently restricted to the separate Platform Control Plane.
 */
final class UpdateController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Platform operator authentication required on /platform/api/v1.',
        ], 403);
    }
}
