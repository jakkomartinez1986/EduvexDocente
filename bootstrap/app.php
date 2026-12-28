<?php

use App\Exceptions\Api\PasswordChangeRequiredException;
use App\Exceptions\Api\TokenAbilityMissingException;
use App\Http\Middleware\EnsurePasswordRotated;
use App\Http\Middleware\EnsureRegistrationIsOpen;
use App\Http\Middleware\EnsureTokenAbility;
use App\Http\Middleware\EnsureUserIsActive;
use App\Jobs\CleanupExpiredTokens;
use App\Jobs\QueueHeartbeat;
use App\Jobs\RebuildAttendanceSummaries;
use App\Jobs\SendAutomaticTeacherNotifications;
use App\Support\Api\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function ($schedule): void {
        // Heartbeat de liveness del worker (workers-monitor): se agenda cada
        // minuto y solo progresa si un worker de cola está activo. La última
        // escritura de cache es la señal de "worker vivo" que lee la pantalla.
        $schedule->job(new QueueHeartbeat)->everyMinute();

        // Recalienta los promedios del libro de calificaciones de todas las
        // clases del año activo (job idempotente; cadencia diaria basta porque
        // las escrituras invalidan on-write el gradebook).
        $schedule->command('gradebook:recalculate')->dailyAt('02:00');

        // Materializa los resúmenes de asistencia del año activo al cierre del
        // día (job idempotente sobre la clave natural; queue-strategy.md §7).
        $schedule->job(new RebuildAttendanceSummaries)->dailyAt('23:30');

        // Higiene diaria: elimina los tokens de Sanctum ya expirados.
        $schedule->job(new CleanupExpiredTokens)->daily();

        // Resumen automático para representantes (bajo rendimiento y tareas pendientes),
        // con frecuencia diaria o semanal configurable por docente.
        $schedule->job(new SendAutomaticTeacherNotifications)->dailyAt('07:00');
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'user.active' => EnsureUserIsActive::class,
            'token.ability' => EnsureTokenAbility::class,
            'password.rotated' => EnsurePasswordRotated::class,
            // 'representative' => \App\Http\Middleware\EnsureUserIsRepresentative::class,
        ]);

        $middleware->group('auth', [
            Authenticate::class,
            'user.active',
        ]);

        // Cierra el registro publico cuando ya existe un super administrador.
        // Se aplica al grupo 'web' (el que usa Fortify) y solo intercepta las
        // rutas de registro.
        $middleware->web(append: [
            EnsureRegistrationIsOpen::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->renderable(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: 'Los datos proporcionados no son válidos.',
                    errors: $e->errors(),
                    status: 422,
                );
            }
        });
        $exceptions->renderable(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: 'No autenticado. Token inválido o ausente.',
                    status: 401,
                );
            }
        });

        $exceptions->renderable(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                // Se preservan Retry-After y X-RateLimit-* para que el
                // motor de sync del cliente respete el backoff (§7.7).
                return ApiResponse::error(
                    message: 'Demasiadas solicitudes. Inténtelo nuevamente más tarde.',
                    status: 429,
                )->withHeaders($e->getHeaders());
            }
        });

        $exceptions->renderable(function (PostTooLargeException $e, Request $request) {
            if ($request->is('api/*')) {
                // Lote de sync (o request) que excede post_max_size: el
                // cliente debe trocear más pequeño el outbox (§5).
                return ApiResponse::error(
                    message: 'El cuerpo de la solicitud excede el tamaño permitido. Reduzca el lote.',
                    status: 413,
                    meta: ['code' => 'payload_too_large'],
                );
            }
        });

        $exceptions->renderable(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: $e->getMessage() ?: 'No autorizado.',
                    status: 403,
                );
            }
        });

        $exceptions->renderable(function (PasswordChangeRequiredException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: $e->getMessage(),
                    status: 403,
                    meta: ['code' => 'password_change_required'],
                );
            }
        });

        $exceptions->renderable(function (TokenAbilityMissingException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: $e->getMessage(),
                    status: 403,
                    meta: [
                        'code' => 'insufficient_abilities',
                        'required_abilities' => $e->required,
                    ],
                );
            }
        });

        $exceptions->renderable(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    message: $e->getMessage() ?: 'No se encontró el recurso solicitado.',
                    status: 404,
                );
            }
        });
    })->create();
