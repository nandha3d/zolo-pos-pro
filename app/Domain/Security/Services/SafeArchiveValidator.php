<?php

namespace App\Domain\Security\Services;

use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Inspects ZIP archives cleanly without extracting untrusted entries,
 * blocking directory traversal, absolute paths, symlinks, and zip-bomb ratios.
 */
final class SafeArchiveValidator
{
    public const int MAX_ENTRIES = 500;

    public const int MAX_UNCOMPRESSED_BYTES = 52_428_800; // 50 MB

    public const int MAX_COMPRESSION_RATIO = 100;

    /**
     * @return array{entry_count: int, total_uncompressed_bytes: int}
     */
    public function validateZip(string $zipPath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw ValidationException::withMessages(['archive' => ['Invalid or corrupted ZIP archive.']]);
        }

        try {
            $count = $zip->numFiles;
            if ($count <= 0 || $count > self::MAX_ENTRIES) {
                throw ValidationException::withMessages(['archive' => ["Archive entry count ({$count}) outside safe limits."]]);
            }

            $totalUncompressed = 0;
            for ($i = 0; $i < $count; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $stat = $zip->statIndex($i);

                if (
                    str_contains($name, "\0")
                    || str_starts_with($name, '/')
                    || str_starts_with($name, '\\')
                    || preg_match('/^[a-zA-Z]:/', $name) === 1
                    || preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $name) === 1
                ) {
                    throw ValidationException::withMessages(['archive' => ["Unsafe path traversal entry detected in archive: {$name}."]]);
                }

                $opsys = 0;
                $externalAttr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $externalAttr)) {
                    $unixMode = ($externalAttr >> 16) & 0170000;
                    if ($unixMode === 0120000) {
                        throw ValidationException::withMessages(['archive' => ["Symbolic link entry blocked in archive: {$name}."]]);
                    }
                }

                if (is_array($stat)) {
                    $uncomp = (int) $stat['size'];
                    $comp = (int) $stat['comp_size'];
                    $totalUncompressed += $uncomp;

                    if ($totalUncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                        throw ValidationException::withMessages(['archive' => ['Archive uncompressed size exceeds 50 MB safety limit.']]);
                    }

                    if ($comp > 0 && ($uncomp / $comp) > self::MAX_COMPRESSION_RATIO) {
                        throw ValidationException::withMessages(['archive' => ["Zip-bomb compression ratio detected on entry: {$name}."]]);
                    }
                }
            }

            return [
                'entry_count' => $count,
                'total_uncompressed_bytes' => $totalUncompressed,
            ];
        } finally {
            $zip->close();
        }
    }
}
