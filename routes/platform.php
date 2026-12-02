<?php

use App\Http\Controllers\Platform\PlatformAuthController;
use App\Http\Controllers\Platform\PlatformPortalController;
use Illuminate\Support\Facades\Route;

Route::prefix('platform')->name('platform.')->group(function (): void {
    // UI Routes (F05 Blade shell; API data loaded over /platform/api/v1)
    Route::get('/login', static fn () => view('platform.login'))->name('login');
    Route::get('/mfa', static fn () => view('platform.mfa'))->middleware('platform.auth')->name('mfa');
    Route::get('/', static fn () => view('platform.index'))->middleware(['platform.auth', 'platform.mfa'])->name('index');

    Route::prefix('api/v1')->name('api.')->group(function (): void {
        Route::middleware('throttle:platform-auth')->group(function (): void {
            Route::post('/auth/login', [PlatformAuthController::class, 'login'])->name('auth.login');
            Route::post('/auth/invitations/accept', [PlatformAuthController::class, 'acceptInvitation'])->name('auth.accept-invite');
        });

        Route::middleware(['platform.auth'])->group(function (): void {
            Route::post('/auth/mfa/verify', [PlatformAuthController::class, 'verifyMfa'])
                ->middleware('throttle:platform-auth')
                ->name('auth.mfa.verify');
            Route::post('/auth/logout', [PlatformAuthController::class, 'logout'])->name('auth.logout');
        });

        Route::middleware(['platform.auth', 'platform.mfa', 'throttle:120,1'])->group(function (): void {
            Route::get('/auth/me', [PlatformAuthController::class, 'me'])->name('auth.me');

            Route::get('/dashboard', [PlatformPortalController::class, 'dashboard'])
                ->middleware('platform.permission:platform.dashboard.view');

            Route::get('/tenants', [PlatformPortalController::class, 'listTenants'])
                ->middleware('platform.permission:platform.tenants.view');
            Route::get('/tenants/{companyId}', [PlatformPortalController::class, 'showTenant'])
                ->whereNumber('companyId')
                ->middleware('platform.permission:platform.tenants.view');
            Route::post('/tenants/provision', [PlatformPortalController::class, 'provisionTenant'])
                ->middleware('platform.permission:platform.tenants.provision');
            Route::post('/tenants/{companyId}/lifecycle', [PlatformPortalController::class, 'requestLifecycleChange'])
                ->whereNumber('companyId')
                ->middleware('platform.permission:platform.tenants.lifecycle');

            Route::get('/approvals', [PlatformPortalController::class, 'listApprovals'])
                ->middleware('platform.permission:platform.approvals.approve');
            Route::post('/approvals/{requestUuid}/approve', [PlatformPortalController::class, 'approveRequest'])
                ->middleware('platform.permission:platform.approvals.approve');
            Route::post('/approvals/{requestUuid}/reject', [PlatformPortalController::class, 'rejectRequest'])
                ->middleware('platform.permission:platform.approvals.approve');

            Route::get('/plans', [PlatformPortalController::class, 'listPlans'])
                ->middleware('platform.permission:platform.plans.view');
            Route::put('/plans/{planId}/draft', [PlatformPortalController::class, 'upsertDraftPlan'])
                ->whereNumber('planId')
                ->middleware('platform.permission:platform.plans.manage');
            Route::post('/plans/{planId}/publish', [PlatformPortalController::class, 'publishPlanVersion'])
                ->whereNumber('planId')
                ->middleware('platform.permission:platform.plans.manage');

            Route::get('/billing', [PlatformPortalController::class, 'listBilling'])
                ->middleware('platform.permission:platform.billing.view');
            Route::post('/billing/adjustments', [PlatformPortalController::class, 'requestBillingAdjustment'])
                ->middleware('platform.permission:platform.billing.adjust');

            Route::get('/devices', [PlatformPortalController::class, 'listDevices'])
                ->middleware('platform.permission:platform.devices.view');
            Route::post('/devices/{deviceUuid}/revoke', [PlatformPortalController::class, 'revokeDevice'])
                ->middleware('platform.permission:platform.devices.revoke');

            Route::get('/integrations', [PlatformPortalController::class, 'listIntegrations'])
                ->middleware('platform.permission:platform.integrations.view');
            Route::post('/integrations', [PlatformPortalController::class, 'registerIntegration'])
                ->middleware('platform.permission:platform.integrations.manage');

            Route::get('/support-sessions', [PlatformPortalController::class, 'listSupportSessions'])
                ->middleware('platform.permission:platform.support.view');
            Route::post('/support-sessions', [PlatformPortalController::class, 'requestSupportSession'])
                ->middleware('platform.permission:platform.support.request');
            Route::post('/support-sessions/{sessionUuid}/revoke', [PlatformPortalController::class, 'revokeSupportSession'])
                ->middleware('platform.permission:platform.support.request');
            Route::get('/support-sessions/{sessionUuid}/tenant-metadata', [PlatformPortalController::class, 'supportReadTenantMetadata'])
                ->middleware('platform.permission:platform.support.execute');

            Route::get('/audit-events', [PlatformPortalController::class, 'listAuditEvents'])
                ->middleware('platform.permission:platform.audit.view');
            Route::get('/audit-events/export', [PlatformPortalController::class, 'exportAuditEvents'])
                ->middleware('platform.permission:platform.audit.view');

            Route::get('/system/status', [PlatformPortalController::class, 'systemStatus'])
                ->middleware('platform.permission:platform.system.view');
            Route::post('/system/flags', [PlatformPortalController::class, 'requestFeatureFlagChange'])
                ->middleware('platform.permission:platform.system.flags');

            Route::get('/access/users', [PlatformPortalController::class, 'listAccessUsers'])
                ->middleware('platform.permission:platform.access.view');
            Route::post('/access/invitations', [PlatformPortalController::class, 'inviteOperator'])
                ->middleware('platform.permission:platform.access.manage');
            Route::post('/access/users/{platformUserId}/mfa-reset', [PlatformPortalController::class, 'requestMfaReset'])
                ->whereNumber('platformUserId')
                ->middleware('platform.permission:platform.access.manage');
            Route::post('/access/users/{platformUserId}/revoke-sessions', [PlatformPortalController::class, 'revokeOperatorSessions'])
                ->whereNumber('platformUserId')
                ->middleware('platform.permission:platform.access.manage');
        });
    });
});
