<?php

use App\Http\Middleware\AuditRequestContext;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(
    basePath: dirname(__DIR__)
)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )

    // Registrar los comandos de app/Console/Commands además de routes/console.php.
    ->withCommands()

    ->withMiddleware(
        function (
            Middleware $middleware
        ): void {
            $middleware->append(
                AuditRequestContext::class
            );
            // Server-to-server token exchange is not a CSRF browser form.
            $middleware->validateCsrfTokens(except: ['oauth/token']);
        }
    )


    ->withExceptions(
        function (
            Exceptions $exceptions
        ): void {

            // The BBCode preview lives under web routes but returns JSON to the editor.
            // Keep ordinary web error handling unchanged, while preserving JSON errors
            // for unauthenticated requests (401) and invalid drafts (422).
            $exceptions->shouldRenderJsonWhen(
                fn (Request $request): bool =>
                    $request->is('api/*')
                    || $request->is('odin/api/v1/*')
                    || $request->is('area/bbcode/vista-previa')
                    || $request->expectsJson()
            );

            $exceptions->render(function (\Throwable $exception, Request $request) {
                if (! $request->is('odin/api/v1/*')) { return null; }
                $status = match (true) {
                    $exception instanceof \Illuminate\Auth\AuthenticationException => 401,
                    $exception instanceof AuthorizationException => 403,
                    $exception instanceof \Illuminate\Validation\ValidationException => 422,
                    $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                    default => 500,
                };
                $code = match ($status) { 401 => 'unauthenticated', 403 => 'forbidden', 404 => 'not_found', 413 => 'too_large', 422 => 'invalid_fields', 503 => 'unavailable', 429 => 'rate_limited', 419 => 'csrf_expired', default => 'request_failed' };
                $message = match ($status) { 401 => 'Inicia sesión.', 403 => 'No tienes permiso.', 404 => 'Grabación no disponible.', 413 => 'El archivo supera el límite.', 422 => 'Revisa los campos.', 503 => 'ODIN aún no está disponible.', 429 => 'Demasiadas peticiones.', 419 => 'Recarga la página.', default => 'No se pudo completar la petición.' };
                return response()->json(['error' => ['code' => $code, 'message' => $message]], $status)->header('Cache-Control', 'no-store');
            });

            $exceptions->report(
                function (
                    \Throwable $exception
                ): void {
                    try {

                        $status = match (true) {

                            /*
                             * Gate / Policies / abort por autorización.
                             */
                            $exception instanceof AuthorizationException
                                => 403,

                            /*
                             * Excepciones HTTP de Symfony/Laravel.
                             *
                             * Por ejemplo:
                             * 403
                             * 404
                             * 419
                             * 500
                             */
                            $exception instanceof HttpExceptionInterface
                                => $exception->getStatusCode(),

                            /*
                             * Excepción PHP normal no controlada.
                             */
                            default => 500,
                        };

                        if ($status === 403) {

                            app(AuditLogger::class)
                                ->security(
                                    event:
                                        'authorization_denied',

                                    properties: [
                                        'exception' =>
                                            $exception::class,

                                        'status' =>
                                            403,
                                    ],
                                );

                            return;
                        }

                        if ($status >= 500) {

                            app(AuditLogger::class)
                                ->system(
                                    event:
                                        'application_error',

                                    properties: [

                                        'exception' =>
                                            $exception::class,

                                        'status' =>
                                            $status,

                                        /*
                                         * Limitamos el mensaje para evitar
                                         * almacenar cantidades enormes.
                                         */
                                        'message' =>
                                            Str::limit(
                                                $exception
                                                    ->getMessage(),
                                                1000
                                            ),

                                        /*
                                         * Solo nombre de archivo.
                                         *
                                         * No necesitamos guardar toda la
                                         * ruta interna del servidor.
                                         */
                                        'file' =>
                                            basename(
                                                $exception
                                                    ->getFile()
                                            ),

                                        'line' =>
                                            $exception
                                                ->getLine(),
                                    ],
                                );
                        }

                    } catch (
                        \Throwable $auditException
                    ) {

                        Log::error(
                            'No se pudo registrar la excepción en la auditoría.',
                            [
                                'audit_exception' =>
                                    $auditException
                                        ->getMessage(),

                                'original_exception' =>
                                    $exception::class,
                            ],
                        );
                    }
                }
            );
        }
    )

    ->create();