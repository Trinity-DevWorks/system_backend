<?php

declare(strict_types=1);

use App\Http\Controllers\Central\CentralAuthController;
use App\Http\Controllers\Central\ModuleController;
use App\Http\Controllers\Central\TenantController;
use App\Http\Controllers\Central\TenantModuleController;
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

foreach (config('tenancy.central_domains') as $domain) {
    Route::domain($domain)->middleware('api')->group(function () {
        Route::get('/', fn () => ApiResponse::success(null, 'Central application.'));

        Route::post('/login', [CentralAuthController::class, 'login'])
            ->middleware('throttle:login');
        Route::post('/logout', [CentralAuthController::class, 'logout'])
            ->middleware(['auth:sanctum', 'ensure.active', 'throttle:60,1']);
        Route::post('/forgot-password', ForgotPasswordController::class)
            ->middleware('throttle:password-reset');
        Route::post('/reset-password', ResetPasswordController::class)
            ->middleware('throttle:password-reset');

        // Public: the Next.js proxy resolves the tenant from the host before anyone signs in.
        Route::get('/tenant/get-tenant-by-name/{name}', [TenantController::class, 'lookupByName'])
            ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
            ->middleware('throttle:tenant-lookup');

        // Platform administration: super admins only.
        Route::middleware(['auth:sanctum', 'ensure.active', 'ensure.super_admin', 'throttle:60,1'])->group(function () {
            Route::get('/tenants', [TenantController::class, 'index']);
            Route::post('/tenants', [TenantController::class, 'store']);

            Route::get('/modules', [ModuleController::class, 'index']);
            Route::get('/tenants/{tenant}/modules', [TenantModuleController::class, 'show']);
            Route::put('/tenants/{tenant}/modules', [TenantModuleController::class, 'update']);
        });
    });
}
