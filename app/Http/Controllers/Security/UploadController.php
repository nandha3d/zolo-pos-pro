<?php

namespace App\Http\Controllers\Security;

use App\Domain\Identity\Services\TenantContext;
use App\Domain\Security\Services\SecureUploadService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class UploadController extends Controller
{
    public function __construct(
        private readonly SecureUploadService $uploads,
        private readonly TenantContext $context,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120'],
        ]);

        $companyId = $this->context->requireCompanyId();
        $result = $this->uploads->storePrivate($companyId, $request->file('file'));

        return response()->json(['data' => [
            'filename' => $result['filename'],
            'mime' => $result['mime'],
            'size' => $result['size'],
            'download_url' => $result['download_url'],
        ]], 201);
    }

    public function download(Request $request, int $companyId, string $filename): BinaryFileResponse
    {
        if (! $this->uploads->isActiveTenant($companyId)) {
            abort(403, 'Tenant inactive.');
        }

        $actor = $request->user();
        if ($actor !== null && (int) data_get($actor, 'company_id') !== $companyId) {
            abort(403, 'Cross-tenant download denied.');
        }

        $path = $this->uploads->resolvePrivatePath($companyId, $filename);

        return response()->file($path, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
