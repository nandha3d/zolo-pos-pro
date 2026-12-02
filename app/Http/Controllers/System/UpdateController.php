<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super-Admin read-only system update & schema version status endpoint.
 * Legacy unauthenticated remote ZIP/SQL download-and-overwrite flows are permanently disabled.
 */
final class UpdateController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isSuperAdmin()) {
            return response()->json(['message' => 'Super Admin authorization required.'], 403);
        }

        $latest = Schema::hasTable('zolo_schema_versions')
            ? DB::table('zolo_schema_versions')->orderByDesc('id')->first()
            : null;

        return response()->json([
            'data' => [
                'app_version' => (string) config('zolo.app_version', '8.0.0-laravel13'),
                'schema_version' => $latest?->version,
                'schema_fingerprint' => $latest?->fingerprint,
                'schema_mode' => $latest?->mode,
                'last_applied_at' => $latest?->applied_at,
                'remote_auto_update_enabled' => false,
                'upgrade_channel' => 'cli_verified_release_only',
            ],
        ]);
    }
}
