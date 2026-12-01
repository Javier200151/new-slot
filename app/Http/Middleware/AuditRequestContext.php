<?php

namespace App\Http\Middleware;

use App\Support\AuditContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AuditRequestContext
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $context =
            app(AuditContext::class);

        $correlationId =
            $context->start();

        $request->attributes->set(
            'audit_correlation_id',
            $correlationId
        );

        /*
         * También lo añadimos a laravel.log.
         */
        Log::withContext([
            'correlation_id' => $correlationId,
            'ip' => $request->ip(),
            'method' => $request->method(),
            'path' => $request->route()?->uri() ?? '[unresolved]',
        ]);

        $response =
            $next($request);

        /*
         * Muy útil para localizar errores desde
         * las herramientas del navegador.
         */
        $status = $response->getStatusCode();
        $route = $request->route();
        $name = $route?->getName();
        $methods = \App\Support\AuditRequestPolicy::actions($request);
        $denied = in_array($status, [401, 403, 419, 429], true)
            || ($status === 404 && $name === 'pages.show');
        if (! $request->attributes->get('wiki_oidc_audited', false) && ($denied || $methods !== [] || ($status >= 500 && $request->user()))) {
            app(\App\Services\AuditLogger::class)->action(
                $denied ? 'request_denied' : 'request_action',
                [
                    'status' => $status,
                    'result' => $status >= 400 ? 'rejected' : ($status >= 300 ? 'redirected' : 'responded'),
                    'route' => $name,
                    'actions' => $methods,
                ],
                security: $denied,
            );
        }

        $response->headers->set(
            'X-Correlation-ID',
            $correlationId
        );

        return $response;
    }
}