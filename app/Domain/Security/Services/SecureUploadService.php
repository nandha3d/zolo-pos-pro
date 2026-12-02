<?php

namespace App\Domain\Security\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Validates and stores user uploads strictly inside private non-public tenant storage
 * using finfo MIME verification, extension allowlisting, polyglot/script scanning,
 * randomized filenames, and temporary signed download URLs.
 */
final class SecureUploadService
{
    public const int MAX_BYTES = 5_242_880; // 5 MB

    /**
     * @var array<string, array<int, string>>
     */
    private const array ALLOWED_MIME_MAP = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'csv' => ['text/plain', 'text/csv', 'application/csv'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ];

    /**
     * @return array{company_id: int, filename: string, mime: string, size: int, path: string, download_url: string}
     */
    public function storePrivate(int $companyId, UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            throw ValidationException::withMessages(['file' => ['Uploaded file is missing or unreadable.']]);
        }

        $size = (int) ($file->getSize() ?: 0);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => ['Uploaded file exceeds maximum allowed size (5 MB).']]);
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if (! array_key_exists($ext, self::ALLOWED_MIME_MAP)) {
            throw ValidationException::withMessages(['file' => ["Disallowed file extension: .{$ext}."]]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) ($finfo->file($realPath) ?: '');
        if (! in_array($detectedMime, self::ALLOWED_MIME_MAP[$ext], true)) {
            throw ValidationException::withMessages(['file' => ["MIME mismatch for .{$ext}: detected {$detectedMime}."]]);
        }

        $rawContent = (string) file_get_contents($realPath);
        if (preg_match('/<\?php|<\?=|<script\b/i', $rawContent) === 1) {
            throw ValidationException::withMessages(['file' => ['Embedded PHP or script payload detected in uploaded file.']]);
        }

        $safeFilename = Str::uuid()->toString().'.'.$ext;
        $dir = $this->tenantDirectory($companyId);
        if (! is_dir($dir) && ! mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Failed to initialize private upload directory.');
        }

        $destination = $dir.DIRECTORY_SEPARATOR.$safeFilename;
        if (! copy($realPath, $destination)) {
            throw new \RuntimeException('Failed to persist uploaded file.');
        }

        $signedUrl = URL::temporarySignedRoute(
            'api.uploads.download',
            now()->addMinutes(15),
            ['companyId' => $companyId, 'filename' => $safeFilename]
        );

        return [
            'company_id' => $companyId,
            'filename' => $safeFilename,
            'mime' => $detectedMime,
            'size' => $size,
            'path' => $destination,
            'download_url' => $signedUrl,
        ];
    }

    public function resolvePrivatePath(int $companyId, string $filename): string
    {
        if (preg_match('/^[a-zA-Z0-9._-]+$/', $filename) !== 1 || str_contains($filename, '..')) {
            throw new NotFoundHttpException('Invalid filename.');
        }

        $full = $this->tenantDirectory($companyId).DIRECTORY_SEPARATOR.basename($filename);
        if (! is_file($full)) {
            throw new NotFoundHttpException('Uploaded file not found.');
        }

        return $full;
    }

    public function isActiveTenant(int $companyId): bool
    {
        return DB::table('tbl_companies')
            ->where('id', $companyId)
            ->where('del_status', 'Live')
            ->where('is_active', 1)
            ->exists();
    }

    private function tenantDirectory(int $companyId): string
    {
        $publicId = (string) (DB::table('tbl_companies')
            ->where('id', $companyId)
            ->value('public_id') ?? '');

        $segment = $publicId !== '' && preg_match('/^[a-zA-Z0-9-]+$/', $publicId) === 1
            ? $publicId
            : 'tenant_'.$companyId;

        return storage_path('app/private/tenants/'.$segment.'/uploads');
    }
}
