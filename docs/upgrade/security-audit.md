# Zolo POS Pro — Security Audit & OWASP ASVS Matrix (Phase 7)

## Verification Summary
- **Dependency Audit (`composer audit`):** Executed continuously in CI and before each phase merge; `0` known vulnerability advisories across all 126 runtime + dev packages recorded in [sbom-laravel.json](file:///v:/pers/Freelance/zolo-pos-pro/docs/upgrade/sbom-laravel.json).
- **Automated Verification Suite:** `Tests\Feature\SecurityHardeningTest` (R14) + `Tests\Feature\AuthAndRbacTest` + `Tests\Feature\PaymentsReportsInstallerTest`.

## OWASP ASVS Control Matrix
| Control Area | Implementation | Verified By |
| --- | --- | --- |
| Authentication & Password Storage | Argon2id (`Hash::driver('argon2id')`) with automatic login-time transparent upgrade from legacy MD5/plaintext PIN (`LegacyPasswordAdapter`) | `AuthAndRbacTest::test_legacy_md5_password_and_plaintext_pin_upgrade_to_argon2id_on_login` |
| Brute-Force Protection | `RateLimiter` keyed by IP + identity (`AuthController::login`, `waiterLoginCheck`, `forgotPasswordStepOne`), returning `429` | `AuthAndRbacTest`, `SecurityHardeningTest` |
| Session Security | Session regeneration on web login, full invalidation + Sanctum token revocation on logout, `HttpOnly`/`SameSite=lax` defaults | `AuthAndRbacTest::test_web_session_rotation_and_logout_invalidation`, `SecurityHardeningTest` |
| Access Control & IDOR Prevention | `HasTenantScope` global Eloquent scope + `TenantOutletContextMiddleware` + `RbacService::canAccessCompany/canAccessOutlet/hasPermission` | `AuthAndRbacTest::test_two_company_and_outlet_rbac_isolation_matrix`, `SecurityHardeningTest` |
| CSRF & CORS | `web` middleware stack (`ValidateCsrfToken`) on stateful web mutations; strict explicit origin allowlist in `config/cors.php` | `SecurityHardeningTest` |
| SQL Injection Defense | Parameterized Eloquent / Query Builder bindings across all controllers, `ReportService`, and `InventoryStockService` | `SecurityHardeningTest` |
| XSS & Binary Response Hardening | Blade HTML escaping + `htmlspecialchars` in Dompdf exports + `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, CSP headers (`SecurityHeadersMiddleware`) | `HealthAndSecurityHeadersTest`, `SecurityHardeningTest` |
| CSV/Excel Formula Injection | `ExcelImportService::escapeFormulaCell()` prefixing `'`, `+`, `-`, `=`, `@`, `\t`, `\r` payloads | `InventoryProcurementTest`, `SecurityHardeningTest` |
| File Upload & Archive Safety | `SecureUploadService` (`storage/app/private`, `finfo` MIME check, extension allowlist, polyglot script scan, UUID names, signed URLs) + `SafeArchiveValidator` (traversal, symlink, zip-bomb ratio limits) | `SecurityHardeningTest` |
| SSRF Prevention | `SafeUrlValidator` enforcing HTTPS, blocking loopback/RFC1918/metadata IPs (`169.254.169.254`), and host allowlisting on outbound adapters | `SecurityHardeningTest` |
| Secret Management & Log Redaction | Encrypted JSON provider configs via `APP_KEY` (`TenantSettingsResolver`) + `RedactSensitiveDataProcessor` redacting passwords, PINs, keys, Bearer tokens | `RedactSensitiveDataProcessorTest`, `SecurityHardeningTest` |
| Installer & Updater Hardening | Web `/install` removed; remote `str_rot13` ZIP updater permanently disabled; CLI `zolo:install` one-time lock & `zolo:upgrade` SHA-256 verification | `PaymentsReportsInstallerTest` |
| Error Masking | Production/non-debug 500 JSON exception wrapper omits stack traces/SQL, returning `correlation_id` only (`bootstrap/app.php`) | `SecurityHardeningTest` |
