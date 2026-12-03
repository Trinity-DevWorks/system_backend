<?php

use App\Http\Middleware\CheckLookupAccess;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureModule;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ResolveActiveBranch;
use App\Http\Responses\ApiResponse;
use App\Support\Database\QueryExceptionMapper;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        // Nightly retention purge for tenant audit logs (see audits:prune in routes/console.php).
        $schedule->command('audits:prune')->dailyAt('02:30')->withoutOverlapping();
        // Remove expired read inbox rows while preserving unread notifications.
        $schedule->command('notifications:prune')->dailyAt('02:45')->withoutOverlapping();
        // Daily low-stock / purchasing-alert digest emails + in-app notifications (Phase 1).
        $schedule->command('notifications:low-stock-digest')->dailyAt('07:00')->withoutOverlapping();
        $schedule->command('notifications:lot-expiry-digest')->dailyAt('07:15')->withoutOverlapping();
        $schedule->command('fixed-assets:depreciate')->monthlyOn(1, '03:00')->withoutOverlapping();
        $schedule->command('accounting:run-periodic')->dailyAt((string) config('accounting.recurring.run_hour', '01:00'))->withoutOverlapping()->onOneServer();
        $schedule->command('prices:apply-scheduled')->dailyAt('00:20')->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind Caddy (production): trust its X-Forwarded-* headers so Laravel sees the
        // visitor's real IP (per-user login throttling), https, and the /backend prefix.
        // Which proxy addresses are trusted comes from config/trustedproxy.php (TRUSTED_PROXIES);
        // empty = none, so local development is unchanged.
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX,
        );

        $middleware->append(HandleCors::class);
        // Omit statefulApi(): it applies session + CSRF to /api for SANCTUM_STATEFUL_DOMAINS.
        // This app uses Bearer tokens from createToken(), not cookie session auth — enable
        // statefulApi() only if you add the SPA flow: GET /sanctum/csrf-cookie then POST with X-XSRF-TOKEN.
        $middleware->alias([
            'check.permission' => CheckPermission::class,
            'check.lookup' => CheckLookupAccess::class,
            'ensure.module' => EnsureModule::class,
            'ensure.active' => EnsureUserIsActive::class,
            'ensure.super_admin' => EnsureSuperAdmin::class,
            'resolve.branch' => ResolveActiveBranch::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $wantsEnvelope = static fn (Request $request): bool => $request->expectsJson();

        $exceptions->render(function (PostTooLargeException $e, Request $request) use ($wantsEnvelope) {
            if ($wantsEnvelope($request)) {
                return ApiResponse::error(
                    'The uploaded file exceeds the maximum allowed size (15 MB).',
                    413,
                    null,
                    [],
                    null,
                    null,
                    'ATTACHMENT_FILE_TOO_LARGE'
                );
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($wantsEnvelope) {
            if ($wantsEnvelope($request)) {
                return ApiResponse::validationFailed($e->errors(), $e->getMessage(), 'VALIDATION_ERROR');
            }

        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($wantsEnvelope) {
            if ($wantsEnvelope($request)) {
                return ApiResponse::error('Unauthenticated.', 401, null, [], null, null, 'UNAUTHORIZED');
            }

        });

        $exceptions->render(function (AuthorizationException $e, Request $request) use ($wantsEnvelope) {
            if ($wantsEnvelope($request)) {
                return ApiResponse::forbidden($e->getMessage() ?: 'Forbidden.', 'FORBIDDEN');
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($wantsEnvelope) {
            if ($wantsEnvelope($request)) {
                $code = $e->getHeaders()['X-Error-Code'] ?? $e->getHeaders()['x-error-code'] ?? 'NOT_FOUND';

                return ApiResponse::notFound(
                    $e->getMessage() !== '' ? $e->getMessage() : 'Resource not found.',
                    is_string($code) && $code !== '' ? $code : 'NOT_FOUND'
                );
            }

        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) use ($wantsEnvelope) {
            if ($wantsEnvelope($request)) {
                return ApiResponse::notFound('Resource not found.', 'NOT_FOUND');
            }

        });

        $exceptions->render(function (QueryException $e, Request $request) use ($wantsEnvelope) {
            if ($wantsEnvelope($request)) {
                return QueryExceptionMapper::tryInvalidValueResponse($e)
                    ?? QueryExceptionMapper::tryForeignKeyViolationResponse($e);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($wantsEnvelope) {
            if ($wantsEnvelope($request)) {
                $code = $e->getHeaders()['X-Error-Code'] ?? $e->getHeaders()['x-error-code'] ?? null;
                // Optional JSON values for the translated message (e.g. which serial numbers).
                $params = $e->getHeaders()['X-Error-Params'] ?? null;
                $params = is_string($params) ? json_decode($params, true) : null;

                return ApiResponse::error(
                    $e->getMessage() !== '' ? $e->getMessage() : 'Request failed.',
                    $e->getStatusCode(),
                    is_array($params) ? ['params' => $params] : null,
                    [],
                    null,
                    null,
                    is_string($code) ? $code : null
                );
            }
        });
    })->create();
