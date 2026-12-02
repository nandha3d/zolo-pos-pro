<?php

namespace App\Console\Commands;

use App\Domain\Identity\Services\NavigationRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

/**
 * Verifies that every route declared by the central NavigationRegistry and every
 * non-missing entry in docs/parity/feature-manifest.csv resolves cleanly.
 */
final class ZoloParityCheckCommand extends Command
{
    protected $signature = 'zolo:parity:check';

    protected $description = 'Verify central navigation registry and parity manifest routes exist and are well-formed.';

    public function handle(NavigationRegistry $registry): int
    {
        $failures = [];
        $allRoutes = Route::getRoutes();

        foreach ($registry->allDeclaredRoutes() as $item) {
            $name = $item['route'];
            $route = $allRoutes->getByName($name);
            if ($route === null) {
                $failures[] = "NavigationRegistry entry [{$item['id']}] references missing route '{$name}'.";
            }
        }

        $manifestPath = base_path('docs/parity/feature-manifest.csv');
        if (! is_file($manifestPath)) {
            $this->error('Missing docs/parity/feature-manifest.csv.');

            return self::FAILURE;
        }

        $rows = array_map('str_getcsv', file($manifestPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
        if (count($rows) < 2) {
            $this->error('docs/parity/feature-manifest.csv contains no data rows.');

            return self::FAILURE;
        }

        $headers = array_shift($rows);
        foreach ($rows as $index => $row) {
            if (count($row) !== count($headers)) {
                $failures[] = 'Malformed CSV row at line '.($index + 2);

                continue;
            }
            $record = array_combine($headers, $row);
            $disposition = (string) ($record['disposition'] ?? '');
            $routeName = trim((string) ($record['modern_route'] ?? ''));

            if (in_array($disposition, ['IMPLEMENTED_VERIFIED', 'PARTIAL'], true) && $routeName !== '' && $routeName !== '-') {
                if ($allRoutes->getByName($routeName) === null) {
                    $failures[] = "Manifest [{$record['feature_id']}] ({$disposition}) references missing route '{$routeName}'.";
                }
            }
        }

        if ($failures !== []) {
            foreach ($failures as $failure) {
                $this->error($failure);
            }

            return self::FAILURE;
        }

        $this->info('Zolo Parity Check: PASS (all navigation & manifest routes verified).');

        return self::SUCCESS;
    }
}
