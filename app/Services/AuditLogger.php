<?php

namespace App\Services;

use App\Support\AuditContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Spatie\Activitylog\Contracts\Activity as ActivityContract;

class AuditLogger
{
    /** A request/operation receipt, not a claim that its business transaction succeeded. */
    public function action(string $event, array $properties = [], ?Model $subject = null, bool $security = false): void
    {
        try {
            $logger = activity($security ? 'security' : 'audit')->event($event)
                ->withProperties(\App\Support\AuditRedactor::clean($properties));
            if ($subject !== null) {
                $logger->performedOn($subject);
            }
            if (Auth::user() instanceof Model) {
                $logger->causedBy(Auth::user());
            } else {
                $logger->causedByAnonymous();
            }
            $logger->log($event);
        } catch (\Throwable $exception) {
            Log::error('No se pudo guardar un registro de auditoría.', ['event' => $event, 'exception' => $exception::class]);
        }
    }

    public function change(
        Model $subject,
        string $event,
        array $old = [],
        array $new = [],
        array $properties = [],
    ): void {
        $logger = activity('audit')
            ->event($event)
            ->performedOn($subject)
            ->withProperties(\App\Support\AuditRedactor::clean($properties));

        $causer = Auth::user();

        if ($causer instanceof Model) {
            $logger->causedBy($causer);
        } else {
            $logger->causedByAnonymous();
        }

        $logger
            ->tap(
                function (
                    ActivityContract $activity
                ) use ($old, $new): void {
                    $changes = [];

                    if ($new !== []) {
                        $changes['attributes'] = $new;
                    }

                    if ($old !== []) {
                        $changes['old'] = $old;
                    }

                    $activity->attribute_changes =
                        collect($changes);
                }
            )
            ->log($event);
    }

    public function security(
        string $event,
        ?Model $subject = null,
        array $properties = [],
        ?Model $causer = null,
    ): void {
        $logger = activity('security')
            ->event($event)
            ->withProperties(\App\Support\AuditRedactor::clean($properties));

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        $actor =
            $causer
            ?? (
                Auth::user() instanceof Model
                    ? Auth::user()
                    : null
            );

        if ($actor !== null) {
            $logger->causedBy($actor);
        } else {
            $logger->causedByAnonymous();
        }

        $logger->log($event);

        /*
         * Además de BD, los eventos de seguridad
         * importantes se escriben en fichero.
         */
        Log::channel('security')
            ->warning(
                $event,
                [
                    'correlation_id' =>
                        app(AuditContext::class)->id(),

                    ...\App\Support\AuditRedactor::clean($properties),
                ]
            );
    }

    /** Registro positivo de una tarea automática, sin simular un usuario real. */
    public function automatic(
        string $event,
        array $properties = [],
        ?Model $subject = null,
        string $process = 'automatic',
    ): void {
        app(AuditContext::class)->asSystem($process, function () use ($event, $properties, $subject): void {
            $logger = activity('system')
                ->event($event)
                ->causedByAnonymous()
                ->withProperties(\App\Support\AuditRedactor::clean($properties));

            if ($subject !== null) {
                $logger->performedOn($subject);
            }

            $logger->log($event);
        });

        Log::info('Automatización: ' . $event, [
            'correlation_id' => app(AuditContext::class)->id(),
            'process' => $process,
            ...\App\Support\AuditRedactor::clean($properties),
        ]);
    }

    /** Best-effort audit for service receipts; never turn a completed operation into a retry. */
    public function automaticReceipt(string $event, array $properties = [], string $process = 'automatic'): void
    {
        try {
            $this->automatic($event, $properties, null, $process);
        } catch (\Throwable $exception) {
            Log::error('No se pudo guardar un registro de auditoría automático.', ['event' => $event, 'exception' => $exception::class]);
        }
    }

    public function system(
        string $event,
        array $properties = [],
        ?Model $subject = null,
    ): void {
        app(AuditContext::class)->asSystem('system-event', function () use ($event, $properties, $subject): void {
            $logger = activity('system')
                ->event($event)
                ->withProperties(\App\Support\AuditRedactor::clean($properties))
                ->causedByAnonymous();

            if ($subject !== null) {
                $logger->performedOn($subject);
            }

            $logger->log($event);
        });

        // Los errores reales siguen registrándose como errores en el fichero.
        Log::error($event, [
            'correlation_id' => app(AuditContext::class)->id(),
            ...\App\Support\AuditRedactor::clean($properties),
        ]);
    }

}