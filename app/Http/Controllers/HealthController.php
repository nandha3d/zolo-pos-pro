<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

final class HealthController extends Controller
{
    public function live(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'service' => 'zolo-pos-pro',
        ]);
    }

    public function ready(): JsonResponse
    {
        try {
            DB::select('SELECT 1');

            return response()->json([
                'status' => 'ready',
                'database' => 'connected',
            ]);
        } catch (Throwable) {
            return response()->json([
                'status' => 'degraded',
                'database' => 'unavailable',
            ], 503);
        }
    }
}
