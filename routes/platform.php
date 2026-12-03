<?php

use App\Http\Controllers\Platform\PlatformAuthController;
use App\Http\Controllers\Platform\PlatformPortalController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::prefix('platform')->name('platform.')->group(function (): void {
    // UI Routes (Inertia 3 + React 19 shell; API data loaded over /platform/api/v1)
    Route::get('/login', static fn () => Inertia::render('Platform/Login', [
        'appEnv' => (string) config('app.env'),
    ]))->name('login');
    Route::get('/mfa', static fn () => Inertia::render('Platform/Mfa', [
        'appEnv' => (string) config('app.env'),
    ]))->middleware('platform.auth')->name('mfa');
    Route::get('/', static fn () => Inertia::render('Platform/Index', [
        'appEnv' => (string) config('app.env'),
    ]))->middleware(['platform.auth', 'platform.mfa'])->name('index');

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
                ->middleware('platform.permission:platform.dashboard.view')->name('dashboard');

            Route::get('/tenants', [PlatformPortalController::class, 'listTenants'])
                ->middleware('platform.permission:platform.tenants.view')->name('tenants.index');
            Route::get('/tenants/{companyId}', [PlatformPortalController::class, 'showTenant'])
                ->whereNumber('companyId')
                ->middleware('platform.permission:platform.tenants.view')->name('tenants.show');
            Route::post('/tenants/provision', [PlatformPortalController::class, 'provisionTenant'])
                ->middleware('platform.permission:platform.tenants.provision')->name('tenants.provision');
            Route::post('/tenants/{companyId}/lifecycle', [PlatformPortalController::class, 'requestLifecycleChange'])
                ->whereNumber('companyId')
                ->middleware('platform.permission:platform.tenants.lifecycle')->name('tenants.lifecycle');

            Route::get('/approvals', [PlatformPortalController::class, 'listApprovals'])
                ->middleware('platform.permission:platform.approvals.approve')->name('approvals.index');
            Route::post('/approvals/{requestUuid}/approve', [PlatformPortalController::class, 'approveRequest'])
                ->middleware('platform.permission:platform.approvals.approve')->name('approvals.approve');
            Route::post('/approvals/{requestUuid}/reject', [PlatformPortalController::class, 'rejectRequest'])
                ->middleware('platform.permission:platform.approvals.approve')->name('approvals.reject');

            Route::get('/plans', [PlatformPortalController::class, 'listPlans'])
                ->middleware('platform.permission:platform.plans.view')->name('plans.index');
            Route::put('/plans/{planId}/draft', [PlatformPortalController::class, 'upsertDraftPlan'])
                ->whereNumber('planId')
                ->middleware('platform.permission:platform.plans.manage')->name('plans.draft');
            Route::post('/plans/{planId}/publish', [PlatformPortalController::class, 'publishPlanVersion'])
                ->whereNumber('planId')
                ->middleware('platform.permission:platform.plans.manage')->name('plans.publish');

            Route::get('/billing', [PlatformPortalController::class, 'listBilling'])
                ->middleware('platform.permission:platform.billing.view')->name('billing.index');
            Route::post('/billing/adjustments', [PlatformPortalController::class, 'requestBillingAdjustment'])
                ->middleware('platform.permission:platform.billing.adjust')->name('billing.adjustments');

            Route::get('/devices', [PlatformPortalController::class, 'listDevices'])
                ->middleware('platform.permission:platform.devices.view')->name('devices.index');
            Route::post('/devices/{deviceUuid}/revoke', [PlatformPortalController::class, 'revokeDevice'])
                ->middleware('platform.permission:platform.devices.revoke')->name('devices.revoke');

            Route::get('/integrations', [PlatformPortalController::class, 'listIntegrations'])
                ->middleware('platform.permission:platform.integrations.view')->name('integrations.index');
            Route::post('/integrations', [PlatformPortalController::class, 'registerIntegration'])
                ->middleware('platform.permission:platform.integrations.manage')->name('integrations.store');

            Route::get('/support-sessions', [PlatformPortalController::class, 'listSupportSessions'])
                ->middleware('platform.permission:platform.support.view')->name('support.index');
            Route::post('/support-sessions', [PlatformPortalController::class, 'requestSupportSession'])
                ->middleware('platform.permission:platform.support.request')->name('support.store');
            Route::post('/support-sessions/{sessionUuid}/revoke', [PlatformPortalController::class, 'revokeSupportSession'])
                ->middleware('platform.permission:platform.support.request')->name('support.revoke');
            Route::get('/support-sessions/{sessionUuid}/tenant-metadata', [PlatformPortalController::class, 'supportReadTenantMetadata'])
                ->middleware('platform.permission:platform.support.execute')->name('support.tenant-metadata');

            Route::get('/audit-events', [PlatformPortalController::class, 'listAuditEvents'])
                ->middleware('platform.permission:platform.audit.view')->name('audit.index');
            Route::get('/audit-events/export', [PlatformPortalController::class, 'exportAuditEvents'])
                ->middleware('platform.permission:platform.audit.view')->name('audit.export');

            Route::get('/system/status', [PlatformPortalController::class, 'systemStatus'])
                ->middleware('platform.permission:platform.system.view')->name('system.status');
            Route::post('/system/flags', [PlatformPortalController::class, 'requestFeatureFlagChange'])
                ->middleware('platform.permission:platform.system.flags')->name('system.flags');

            Route::get('/access/users', [PlatformPortalController::class, 'listAccessUsers'])
                ->middleware('platform.permission:platform.access.view')->name('access.users');
            Route::post('/access/invitations', [PlatformPortalController::class, 'inviteOperator'])
                ->middleware('platform.permission:platform.access.manage')->name('access.invite');
            Route::post('/access/users/{platformUserId}/mfa-reset', [PlatformPortalController::class, 'requestMfaReset'])
                ->whereNumber('platformUserId')
                ->middleware('platform.permission:platform.access.manage')->name('access.mfa-reset');
            Route::post('/access/users/{platformUserId}/revoke-sessions', [PlatformPortalController::class, 'revokeOperatorSessions'])
                ->whereNumber('platformUserId')
                ->middleware('platform.permission:platform.access.manage')->name('access.revoke-sessions');
        });
    });
});
