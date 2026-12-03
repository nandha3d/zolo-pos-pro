<?php

namespace App\Console\Commands;

use App\Domain\Identity\Services\NavigationRegistry;
use App\Domain\Reports\ReportRegistry;
use App\Support\Parity\LegacyInventory;
use DOMDocument;
use Illuminate\Console\Command;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\View;
use ReflectionMethod;

final class ZoloParityCheckCommand extends Command
{
    protected $signature = 'zolo:parity:check
        {--inventory : Print the legacy source inventory as JSON}
        {--allow-open : Validate the manifest while feature recovery is in progress}
        {--junit=* : PHPUnit and Playwright JUnit results from this run}';

    protected $description = 'Validate legacy inventory, named route contracts, and executed parity evidence';

    public function handle(NavigationRegistry $navigation): int
    {
        $inventory = LegacyInventory::entries();
        if ($this->option('inventory')) {
            $this->line(json_encode($inventory, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $file = base_path('docs/parity/feature-manifest.csv');
        $handle = is_readable($file) ? fopen($file, 'r') : false;
        if ($handle === false) {
            $this->error('Feature manifest is missing.');

            return self::FAILURE;
        }

        $issues = [];
        $remaining = $inventory;
        $rows = [];
        $named = [];
        foreach (Router::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if ($name !== null) {
                if (isset($named[$name])) {
                    $issues[] = "Duplicate Laravel route name {$name}.";
                }
                $named[$name] = $route;
            }
        }
        $openApi = $this->checkOpenApi($issues);
        foreach ($navigation->allDeclaredRoutes() as $item) {
            $route = $named[$item['route']] ?? null;
            if ($route === null || ! in_array('GET', $route->methods(), true)) {
                $issues[] = "Navigation entry {$item['id']} references a missing GET route.";

                continue;
            }
            foreach ($route->parameterNames() as $parameter) {
                if (! array_key_exists($parameter, $item['params'])) {
                    $issues[] = "Navigation entry {$item['id']} needs route parameter {$parameter}.";
                }
            }
        }
        $passedTests = $this->passedTests((array) $this->option('junit'), $issues);
        $states = array_fill_keys(['IMPLEMENTED_VERIFIED', 'PARTIAL', 'MISSING', 'APPROVED_REPLACEMENT', 'NOT_APPLICABLE_APPROVED'], 0);
        $mappedReports = [];
        $header = fgetcsv($handle, escape: '');

        while (($record = fgetcsv($handle, escape: '')) !== false) {
            if (! is_array($header) || count($record) !== count($header)) {
                $issues[] = 'Malformed feature manifest row.';

                continue;
            }
            $row = array_combine($header, $record);
            $id = $row['id'] ?? '';
            $status = $row['disposition'] ?? '';
            if ($id === '' || isset($rows[$id]) || ! isset($states[$status]) || empty($row['owner'])) {
                $issues[] = "Invalid or duplicate manifest entry {$id}.";

                continue;
            }
            $rows[$id] = true;
            $states[$status]++;
            $legacy = $remaining[$id] ?? null;
            if ($legacy === null || $legacy['target'] !== $row['legacy_target'] || $legacy['source'] !== $row['legacy_source']) {
                $issues[] = "{$id}: legacy inventory mismatch.";
            }
            unset($remaining[$id]);

            $contracts = array_filter(explode('|', $row['routes'] ?? ''));
            foreach ($contracts as $contract) {
                [$method, $name] = array_pad(explode(':', $contract, 2), 2, '');
                $route = $named[$name] ?? null;
                if ($route === null || ! in_array($method, $route->methods(), true)) {
                    $issues[] = "{$id}: missing {$method} route {$name}.";

                    continue;
                }
                $this->checkRoute($route, $method, $row, $openApi, $issues);
            }
            foreach (array_filter(explode('|', $row['views'] ?? '')) as $view) {
                if (str_starts_with($view, 'inertia:')) {
                    $page = substr($view, strlen('inertia:'));
                    $pageFile = resource_path('js/Pages/'.str_replace('\\', '/', $page).'.tsx');
                    $entrypoint = resource_path('js/inertia.tsx');
                    if (! is_file($pageFile) || ! is_file($entrypoint)) {
                        $issues[] = "{$id}: Inertia page {$view} or resources/js/inertia.tsx is missing.";
                    }
                } elseif (str_ends_with($view, '.tsx') || str_ends_with($view, '.ts')) {
                    if (! is_file(base_path($view))) {
                        $issues[] = "{$id}: view script {$view} is missing.";
                    }
                } elseif (! View::exists($view)) {
                    $issues[] = "{$id}: view {$view} is missing.";
                }
            }
            if (str_starts_with($row['parameters'] ?? '', 'reportKey=')) {
                $key = substr($row['parameters'], strlen('reportKey='));
                if (! isset(ReportRegistry::REPORTS[$key])) {
                    $issues[] = "{$id}: report key {$key} is unavailable.";
                }
                $mappedReports[$key] = true;
            }

            if ($status === 'PARTIAL' || $status === 'MISSING') {
                if (empty($row['blocker'])) {
                    $issues[] = "{$id}: open entry requires a blocker.";
                }

                continue;
            }
            if ($status !== 'IMPLEMENTED_VERIFIED' && empty($row['approval'])) {
                $issues[] = "{$id}: owner approval is missing.";
            }
            if ($status !== 'NOT_APPLICABLE_APPROVED') {
                $tests = array_filter(explode('|', $row['test_ids'] ?? ''));
                if ($contracts === [] || $tests === [] || empty($row['permission']) || empty($row['entitlement'])
                    || empty($row['evidence']) || empty($row['platform']) || empty($row['navigation'])) {
                    $issues[] = "{$id}: route, navigation, authorization, platform, or test evidence is incomplete.";
                }
                foreach ($tests as $test) {
                    if (! isset($passedTests[$test])) {
                        $issues[] = "{$id}: missing successful execution of {$test}.";
                    }
                }
            }
        }
        fclose($handle);

        if ($remaining !== []) {
            $issues[] = 'Legacy source entries absent from manifest: '.implode(', ', array_keys($remaining));
        }
        foreach (array_diff_key(ReportRegistry::REPORTS, $mappedReports) as $key => $definition) {
            $issues[] = "Report {$key} has no legacy mapping.";
        }
        $open = $states['PARTIAL'] + $states['MISSING'];
        foreach ($states as $status => $count) {
            $this->line("{$status} {$count}");
        }
        if ($open > 0 && ! $this->option('allow-open')) {
            $issues[] = "{$open} legacy inventory entries remain open.";
        }
        foreach ($issues as $issue) {
            $this->error($issue);
        }

        return $issues === [] ? self::SUCCESS : self::FAILURE;
    }

    private function checkRoute(Route $route, string $method, array $row, array $openApi, array &$issues): void
    {
        $name = $route->getName();
        $action = $route->getActionName();
        if ($action !== 'Closure') {
            [$controller, $handler] = array_pad(explode('@', $action, 2), 2, '__invoke');
            if (! class_exists($controller) || ! method_exists($controller, $handler)
                || ! (new ReflectionMethod($controller, $handler))->isPublic()) {
                $issues[] = "{$name}: handler {$action} is missing.";
            }
        }
        $middleware = $route->gatherMiddleware();
        if (($row['platform'] ?? '') === 'tenant' && ! in_array('tenant.context', $middleware, true)) {
            $issues[] = "{$name}: tenant context middleware is missing.";
        }
        if (($row['platform'] ?? '') === 'tenant' && ! empty($row['entitlement'])
            && ! array_any($middleware, fn ($entry): bool => is_string($entry) && str_starts_with($entry, 'entitled:'))) {
            $issues[] = "{$name}: entitlement middleware is missing.";
        }
        $uri = $route->uri();
        if (str_starts_with($uri, 'api/v1/') && ! isset($openApi[$method.'/'.substr($uri, 7)])) {
            $issues[] = "{$name}: {$method} /{$uri} is missing from OpenAPI.";
        }
    }

    private function checkOpenApi(array &$issues): array
    {
        $yaml = file_get_contents(base_path('docs/upgrade/contracts/openapi.yaml'));
        if ($yaml === false) {
            $issues[] = 'OpenAPI contract is missing.';

            return [];
        }
        // The checked-in contract uses block mappings with a two-space path indent.
        preg_match_all('~^  (/[^:\r\n]+):\h*\R((?:^ {4,}[^\r\n]*\R)*)~m', $yaml, $paths, PREG_SET_ORDER);
        $actual = [];
        foreach (Router::getRoutes()->getRoutes() as $route) {
            foreach ($route->methods() as $method) {
                $actual[$method.'/'.$route->uri()] = true;
            }
        }
        $documented = [];
        foreach ($paths as [, $path, $definition]) {
            preg_match_all('~^    (get|post|put|patch|delete):~m', $definition, $operations);
            foreach ($operations[1] as $operation) {
                $key = strtoupper($operation).$path;
                if (isset($documented[$key]) || ! isset($actual[strtoupper($operation).'/api/v1'.$path])) {
                    $issues[] = "OpenAPI operation {$key} is duplicated or missing from Laravel.";
                }
                $documented[$key] = true;
            }
        }
        if ($documented === []) {
            $issues[] = 'OpenAPI has no recognized operations.';
        }

        return $documented;
    }

    private function passedTests(array $files, array &$issues): array
    {
        $passed = [];
        foreach ($files as $file) {
            $xml = new DOMDocument;
            if (! is_readable($file) || ! $xml->load($file, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                $issues[] = "Cannot read JUnit evidence {$file}.";

                continue;
            }
            foreach ($xml->getElementsByTagName('testcase') as $test) {
                if ($test->getElementsByTagName('skipped')->length > 0 || $test->getElementsByTagName('failure')->length > 0
                    || $test->getElementsByTagName('error')->length > 0) {
                    continue;
                }
                $name = $test->getAttribute('name');
                $passed[$name] = $passed[$test->getAttribute('class').'::'.$name] = true;
            }
        }

        return $passed;
    }
}
