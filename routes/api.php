<?php

declare(strict_types=1);

use App\Http\Controllers\Central\AnnouncementController;
use App\Http\Controllers\Central\CentralAuditController;
use App\Http\Controllers\Central\CentralAuthController;
use App\Http\Controllers\Central\CentralMeController;
use App\Http\Controllers\Central\CentralOverviewController;
use App\Http\Controllers\Central\CentralPermissionController;
use App\Http\Controllers\Central\CentralRoleController;
use App\Http\Controllers\Central\CentralRolePermissionController;
use App\Http\Controllers\Central\CentralUserController;
use App\Http\Controllers\Central\ModuleController;
use App\Http\Controllers\Central\PlanController;
use App\Http\Controllers\Central\PlatformBrandingController;
use App\Http\Controllers\Central\PlatformEmailController;
use App\Http\Controllers\Central\PlatformMaintenanceController;
use App\Http\Controllers\Central\SystemHealthController;
use App\Http\Controllers\Central\TenantController;
use App\Http\Controllers\Central\TenantModuleController;
use App\Http\Controllers\Central\TenantUsageController;
use App\Http\Controllers\Central\TenantUserController;
use App\Http\Controllers\UserSessionController;
use App\Http\Responses\ApiResponse;
use App\Modules\Rbac\Http\Controllers\ForgotPasswordController;
use App\Modules\Rbac\Http\Controllers\ResetPasswordController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ApiResponse::success(['status' => 'ok'], 'OK'))->middleware('api');

// Caddy "on-demand TLS" asks this before getting an HTTPS certificate for a hostname:
// 200 only for a central domain or a registered tenant domain, so random subdomains
// can't make the server request certificates. Caddy calls it inside the Docker network
// (http://app:8000/api/internal/tls-check?domain=...); the proxy never routes it publicly.
Route::get('/internal/tls-check', function (Request $request) {
    $domain = strtolower(trim((string) $request->query('domain', '')));
    $allowed = $domain !== '' && (
        in_array($domain, array_map('strtolower', config('tenancy.central_domains')), true)
        || config('tenancy.domain_model')::query()->where('domain', $domain)->exists()
    );

    return response('', $allowed ? 200 : 404);
});

// Routes are registered once per central domain, so they stay unnamed (no apiResource).
foreach (config('tenancy.central_domains') as $domain) {
    Route::domain($domain)->middleware('api')->group(function () {
        Route::get('/', fn () => ApiResponse::success(null, 'Central application.'));

        Route::post('/login', [CentralAuthController::class, 'login'])
            ->middleware('throttle:login');
        Route::post('/forgot-password', ForgotPasswordController::class)
            ->middleware('throttle:password-reset');
        Route::post('/reset-password', ResetPasswordController::class)
            ->middleware('throttle:password-reset');

        // Public: product name and logo for login pages, titles and favicons on every host.
        Route::get('/branding', [PlatformBrandingController::class, 'show'])
            ->middleware('throttle:tenant-lookup');
        Route::get('/branding/logo', [PlatformBrandingController::class, 'logo'])
            ->middleware('throttle:tenant-lookup');

        // Public: the Next.js proxy resolves the tenant from the host before anyone signs in.
        Route::get('/tenant/get-tenant-by-name/{name}', [TenantController::class, 'lookupByName'])
            ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
            ->middleware('throttle:tenant-lookup');

        Route::middleware(['auth:sanctum', 'ensure.active', 'throttle:60,1'])->group(function () {
            Route::post('/logout', [CentralAuthController::class, 'logout']);
            Route::get('/auth/me', [CentralMeController::class, 'show']);
            Route::put('/auth/me', [CentralMeController::class, 'update']);
            Route::get('/auth/sessions', [UserSessionController::class, 'mine']);
            Route::post('/auth/sessions/revoke-others', [UserSessionController::class, 'revokeOthers']);
            Route::delete('/auth/sessions/{session}', [UserSessionController::class, 'revokeMine'])->whereNumber('session');

            // When adding check.central.permission:<resource>,<action>, add that
            // action to config/central_rbac.php for the same resource.
            Route::get('/overview', CentralOverviewController::class)
                ->middleware('check.central.permission:overview,view');

            // Before tenants/{tenant} so "usage" is not taken as a tenant id.
            Route::get('/tenants/usage', [TenantUsageController::class, 'index'])
                ->middleware('check.central.permission:tenant_usage,view');
            Route::post('/tenants/usage/refresh', [TenantUsageController::class, 'refreshAll'])
                ->middleware(['check.central.permission:tenant_usage,edit', 'throttle:6,1']);
            Route::post('/tenants/{tenant}/usage/refresh', [TenantUsageController::class, 'refresh'])
                ->middleware('check.central.permission:tenant_usage,edit');

            Route::get('/tenants', [TenantController::class, 'index'])
                ->middleware('check.central.permission:tenants,view');
            Route::post('/tenants', [TenantController::class, 'store'])
                ->middleware('check.central.permission:tenants,add');
            Route::get('/tenants/{tenant}', [TenantController::class, 'show'])
                ->middleware('check.central.permission:tenants,view');
            Route::put('/tenants/{tenant}', [TenantController::class, 'update'])
                ->middleware('check.central.permission:tenants,edit');
            Route::patch('/tenants/{tenant}/status', [TenantController::class, 'updateStatus'])
                ->middleware('check.central.permission:tenants,edit');
            Route::delete('/tenants/{tenant}', [TenantController::class, 'destroy'])
                ->middleware('check.central.permission:tenants,delete');
            Route::get('/tenants/{tenant}/modules', [TenantModuleController::class, 'show'])
                ->middleware('check.central.permission:tenant_modules,view');
            Route::put('/tenants/{tenant}/modules', [TenantModuleController::class, 'update'])
                ->middleware('check.central.permission:tenant_modules,edit');
            Route::put('/tenants/{tenant}/subscription', [TenantController::class, 'updateSubscription'])
                ->middleware('check.central.permission:tenants,edit');
            Route::get('/tenants/{tenant}/users', [TenantUserController::class, 'index'])
                ->middleware('check.central.permission:tenant_users,view');
            Route::post('/tenants/{tenant}/users/{user}/password-reset', [TenantUserController::class, 'passwordReset'])
                ->middleware(['check.central.permission:tenant_users,edit', 'throttle:20,1']);
            Route::post('/tenants/{tenant}/users/{user}/make-owner', [TenantUserController::class, 'makeOwner'])
                ->middleware('check.central.permission:tenant_users,edit');
            Route::post('/tenants/{tenant}/users/{user}/sign-out', [TenantUserController::class, 'signOut'])
                ->middleware('check.central.permission:tenant_users,edit');

            Route::get('/modules', [ModuleController::class, 'index'])
                ->middleware('check.central.permission:modules,view');
            Route::put('/modules/{module}', [ModuleController::class, 'update'])
                ->where('module', '[a-z_]+')
                ->middleware('check.central.permission:modules,edit');

            Route::get('/plans', [PlanController::class, 'index'])
                ->middleware('check.central.permission:plans,view');
            Route::post('/plans', [PlanController::class, 'store'])
                ->middleware('check.central.permission:plans,add');
            Route::get('/plans/{plan}', [PlanController::class, 'show'])
                ->middleware('check.central.permission:plans,view');
            Route::put('/plans/{plan}', [PlanController::class, 'update'])
                ->middleware('check.central.permission:plans,edit');
            Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])
                ->middleware('check.central.permission:plans,delete');

            Route::get('/system-health', [SystemHealthController::class, 'show'])
                ->middleware('check.central.permission:system_health,view');
            Route::get('/system-health/alerts', [SystemHealthController::class, 'alerts'])
                ->middleware('check.central.permission:system_health,view');
            Route::put('/system-health/alerts', [SystemHealthController::class, 'updateAlerts'])
                ->middleware('check.central.permission:system_health,edit');
            Route::post('/system-health/alerts/test', [SystemHealthController::class, 'testAlert'])
                ->middleware(['check.central.permission:system_health,edit', 'throttle:5,1,health-alert-test']);
            Route::get('/system-health/failed-jobs', [SystemHealthController::class, 'failedJobs'])
                ->middleware('check.central.permission:system_health,view');
            Route::post('/system-health/failed-jobs/retry-all', [SystemHealthController::class, 'retryAll'])
                ->middleware('check.central.permission:system_health,edit');
            Route::delete('/system-health/failed-jobs', [SystemHealthController::class, 'destroyAll'])
                ->middleware('check.central.permission:system_health,edit');
            Route::post('/system-health/failed-jobs/{job}/retry', [SystemHealthController::class, 'retry'])
                ->whereUuid('job')
                ->middleware('check.central.permission:system_health,edit');
            Route::delete('/system-health/failed-jobs/{job}', [SystemHealthController::class, 'destroy'])
                ->whereUuid('job')
                ->middleware('check.central.permission:system_health,edit');

            Route::get('/users', [CentralUserController::class, 'index'])
                ->middleware('check.central.permission:users,view');
            Route::post('/users', [CentralUserController::class, 'store'])
                ->middleware('check.central.permission:users,add');
            Route::get('/users/{user}', [CentralUserController::class, 'show'])
                ->middleware('check.central.permission:users,view');
            Route::put('/users/{user}', [CentralUserController::class, 'update'])
                ->middleware('check.central.permission:users,edit');
            Route::delete('/users/{user}', [CentralUserController::class, 'destroy'])
                ->middleware('check.central.permission:users,delete');
            Route::get('/users/{user}/sessions', [UserSessionController::class, 'index'])
                ->middleware('check.central.permission:users,view');
            Route::post('/users/{user}/sessions/revoke-all', [UserSessionController::class, 'revokeAll'])
                ->middleware('check.central.permission:users,edit');
            Route::delete('/users/{user}/sessions/{session}', [UserSessionController::class, 'revoke'])
                ->whereNumber('session')
                ->middleware('check.central.permission:users,edit');

            Route::get('/roles', [CentralRoleController::class, 'index'])
                ->middleware('check.central.permission:roles,view');
            Route::post('/roles', [CentralRoleController::class, 'store'])
                ->middleware('check.central.permission:roles,add');
            Route::get('/roles/{role}', [CentralRoleController::class, 'show'])
                ->middleware('check.central.permission:roles,view');
            Route::put('/roles/{role}', [CentralRoleController::class, 'update'])
                ->middleware('check.central.permission:roles,edit');
            Route::delete('/roles/{role}', [CentralRoleController::class, 'destroy'])
                ->middleware('check.central.permission:roles,delete');

            Route::get('/permissions', [CentralPermissionController::class, 'index'])
                ->middleware('check.central.permission:permissions,view');
            Route::get('/permissions/roles', [CentralRolePermissionController::class, 'roles'])
                ->middleware('check.central.permission:permissions,view');
            Route::get('/roles/{role}/permissions', [CentralRolePermissionController::class, 'show'])
                ->middleware('check.central.permission:permissions,view');
            Route::put('/roles/{role}/permissions', [CentralRolePermissionController::class, 'update'])
                ->middleware('check.central.permission:permissions,edit');

            Route::get('/audits', [CentralAuditController::class, 'index'])
                ->middleware('check.central.permission:audits,view');
            Route::get('/audits/export', [CentralAuditController::class, 'export'])
                ->middleware('check.central.permission:audits,export');
            Route::get('/audits/{audit}', [CentralAuditController::class, 'show'])
                ->middleware('check.central.permission:audits,view');

            Route::get('/platform-settings', [PlatformBrandingController::class, 'show'])
                ->middleware('check.central.permission:platform_settings,view');
            Route::put('/platform-settings', [PlatformBrandingController::class, 'update'])
                ->middleware('check.central.permission:platform_settings,edit');
            Route::post('/platform-settings/logo', [PlatformBrandingController::class, 'storeLogo'])
                ->middleware('check.central.permission:platform_settings,edit');
            Route::delete('/platform-settings/logo', [PlatformBrandingController::class, 'destroyLogo'])
                ->middleware('check.central.permission:platform_settings,edit');

            Route::get('/platform-maintenance', [PlatformMaintenanceController::class, 'show'])
                ->middleware('check.central.permission:maintenance,view');
            Route::put('/platform-maintenance', [PlatformMaintenanceController::class, 'update'])
                ->middleware('check.central.permission:maintenance,edit');

            Route::get('/announcements', [AnnouncementController::class, 'index'])
                ->middleware('check.central.permission:announcements,view');
            Route::post('/announcements', [AnnouncementController::class, 'store'])
                ->middleware('check.central.permission:announcements,add');
            Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])
                ->whereNumber('announcement')
                ->middleware('check.central.permission:announcements,view');
            Route::get('/announcements/{announcement}/stats', [AnnouncementController::class, 'stats'])
                ->whereNumber('announcement')
                ->middleware('check.central.permission:announcements,view');
            Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])
                ->whereNumber('announcement')
                ->middleware('check.central.permission:announcements,edit');
            Route::post('/announcements/{announcement}/publish', [AnnouncementController::class, 'publish'])
                ->whereNumber('announcement')
                ->middleware('check.central.permission:announcements,edit');
            Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])
                ->whereNumber('announcement')
                ->middleware('check.central.permission:announcements,delete');

            Route::get('/platform-email', [PlatformEmailController::class, 'show'])
                ->middleware('check.central.permission:platform_email,view');
            Route::put('/platform-email', [PlatformEmailController::class, 'update'])
                ->middleware('check.central.permission:platform_email,edit');
            Route::post('/platform-email/test', [PlatformEmailController::class, 'test'])
                ->middleware(['check.central.permission:platform_email,edit', 'throttle:10,1']);
            Route::get('/platform-email/templates', [PlatformEmailController::class, 'templates'])
                ->middleware('check.central.permission:platform_email,view');
            Route::put('/platform-email/templates/{type}/{locale}', [PlatformEmailController::class, 'updateTemplate'])
                ->middleware('check.central.permission:platform_email,edit');
            Route::delete('/platform-email/templates/{type}/{locale}', [PlatformEmailController::class, 'resetTemplate'])
                ->middleware('check.central.permission:platform_email,edit');
        });
    });
}
