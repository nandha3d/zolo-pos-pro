<?php

namespace Tests\Feature;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

final class ArchitectureGuardrailsTest extends TestCase
{
    public function test_app_code_contains_no_forbidden_scope_bypasses_or_superadmin_shortcuts(): void
    {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));
        $setExplicitAllowlist = [
            str_replace('\\', '/', app_path('Domain/Identity/Services/TenantContext.php')),
            str_replace('\\', '/', app_path('Jobs/Middleware/EstablishTenantContextMiddleware.php')),
        ];
        $superAdminCheckAllowlist = [
            str_replace('\\', '/', app_path('Domain/Identity/Services/TenantBackfillService.php')),
        ];

        foreach ($it as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            $content = (string) file_get_contents($file->getPathname());

            $this->assertStringNotContainsString(
                'withoutGlobalScope',
                $content,
                "Forbidden withoutGlobalScope found in {$path}"
            );

            if (! in_array($path, $superAdminCheckAllowlist, true)) {
                $this->assertDoesNotMatchRegularExpression(
                    "/===\\s*'Super Admin'/",
                    $content,
                    "Forbidden Super Admin string check found in {$path}"
                );
            }

            if (str_contains($content, '->setExplicit(') && ! in_array($path, $setExplicitAllowlist, true)) {
                $this->fail("Unallowlisted setExplicit() caller found in {$path}");
            }
        }
    }
}
