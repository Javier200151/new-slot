<?php

namespace App\Providers;

use App\Listeners\AuditPermissionRelationChange;
use App\Listeners\FilterInternalNotification;
use Illuminate\Notifications\Events\NotificationSending;
use App\Models\Activity as NewSlotActivity;
use App\Models\CampaignAar;
use App\Models\CommunityRaffle;
use App\Policies\CommunityRafflePolicy;
use App\Models\Operation;
use App\Models\GameMap;
use App\Models\Role;
use App\Models\RecruitmentPeriod;
use App\Models\RecruitmentReentryReview;
use App\Models\RecruitmentReinforcementArea;
use App\Models\User;
use App\Observers\UserRecruitmentObserver;
use App\Policies\ActivityPolicy;
use App\Policies\CampaignAarPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\OperationPolicy;
use App\Policies\MapPolicy;
use App\Policies\RolePolicy;
use App\Policies\RecruitmentPeriodPolicy;
use App\Policies\RecruitmentReentryReviewPolicy;
use App\Policies\RecruitmentReinforcementAreaPolicy;
use App\Services\AuditLogger;
use App\Support\AuditContext;
use Filament\Forms\Components\RichEditor;
use Filament\Tables\Columns\Column;
use App\Support\OrbatEditorProfiler;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Spatie\Activitylog\Contracts\Activity as ActivityContract;
use Spatie\Activitylog\Models\Activity as SpatieActivity;
use Spatie\Activitylog\Facades\Activity as ActivityFacade;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(\App\Services\Odin\OdinRecordingLinks::class);

        /*
         * El límite debe ser el mismo en web, Artisan y workers. El valor
         * también está reflejado en public/.user.ini para PHP-FPM/CGI, pero
         * lo aplicamos aquí para no depender de la configuración interna del
         * contenedor. Si el host prohíbe ini_set(), PHP conserva su límite.
         */
        $memoryLimit = trim((string) config('newslot.php_memory_limit', '256M'));
        $targetBytes = OrbatEditorProfiler::iniBytes($memoryLimit);
        $currentLimit = (string) ini_get('memory_limit');
        $currentBytes = OrbatEditorProfiler::iniBytes($currentLimit);

        // Solo elevamos el límite: si el contenedor ya ofrece más memoria (o
        // memoria ilimitada) no lo reducimos desde la aplicación.
        if (
            $memoryLimit !== ''
            && $targetBytes !== null
            && $targetBytes > 0
            && $currentBytes !== -1
            && ($currentBytes === null || $currentBytes < $targetBytes)
        ) {
            @ini_set('memory_limit', $memoryLimit);
        }

        /*
         * Un contexto diferente por petición/job.
         */
        $this->app->scoped(
            AuditContext::class,
            fn (): AuditContext =>
                new AuditContext(),
        );
    }

    public function boot(): void
    {
        // Tables keep their current default visibility, but users can hide or
        // show any rendered column. Individual Filament tables remain independent.
        Column::configureUsing(fn (Column $column): Column => $column->toggleable());

        RichEditor::configureUsing(
            fn (
                RichEditor $editor
            ): RichEditor =>
                $editor->enableToolbarButtons([
                    'textColor',
                ]),
        );

        Gate::policy(
            Role::class,
            RolePolicy::class
        );

        Gate::policy(CommunityRaffle::class, CommunityRafflePolicy::class);

        Gate::policy(\App\Models\StatisticsSetting::class, \App\Policies\StatisticsSettingPolicy::class);

        Gate::policy(
            CampaignAar::class,
            CampaignAarPolicy::class
        );

        Gate::policy(
            RecruitmentPeriod::class,
            RecruitmentPeriodPolicy::class
        );

        Gate::policy(
            RecruitmentReentryReview::class,
            RecruitmentReentryReviewPolicy::class
        );

        Gate::policy(
            RecruitmentReinforcementArea::class,
            RecruitmentReinforcementAreaPolicy::class
        );

        /*
         * Policies que Laravel no puede descubrir por convención:
         *
         * - GameMap usa MapPolicy por compatibilidad con el modelo histórico Map.
         * - NewSlotActivity es el nuevo modelo canónico del dominio.
         * - Operation permanece temporalmente como alias compatible.
         * - SpatieActivity es exclusivamente el registro de auditoría.
         */
        Gate::policy(
            GameMap::class,
            MapPolicy::class
        );

        Gate::policy(
            NewSlotActivity::class,
            ActivityPolicy::class
        );

        Gate::policy(
            Operation::class,
            OperationPolicy::class
        );

        Gate::policy(
            SpatieActivity::class,
            AuditLogPolicy::class
        );

        /*
         * La transición RECLUTA <-> otros estados debe ejecutarse desde una
         * única capa independientemente de si el cambio viene de Filament,
         * importaciones u otra ruta Eloquent.
         */
        User::observe(UserRecruitmentObserver::class);

        // Filtro central de notificaciones: cubre servicios, comandos y controladores.
        Event::listen(NotificationSending::class, [FilterInternalNotification::class, 'handle']);

        \Filament\Forms\Components\FileUpload::configureUsing(function (\Filament\Forms\Components\FileUpload $component): void {
            $component->saveUploadedFileUsing(static function (\Filament\Forms\Components\BaseFileUpload $component, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file): ?string {
                $path = $component->saveUploadedFile($file);
                if (is_string($path) && $path !== '' && $component->getDisk()->exists($path)) {
                    $record = $component->getRecord();
                    app(\App\Services\FileAuditService::class)->uploaded(
                        $file->getClientOriginalName(), $component->getDiskName(), $path,
                        $record instanceof Model && $record->exists ? $record : null,
                        $component->getName(),
                    );
                }
                return $path;
            });
        });

        $this->registerActivityEnrichment();

        Event::listen(\Illuminate\Auth\Events\PasswordReset::class, function ($event): void {
            app(AuditLogger::class)->security('password_reset', $event->user);
        });

        $this->registerAuthenticationAudit();

        $this->registerPermissionAudit();
    }

    /*
    |--------------------------------------------------------------------------
    | Metadatos comunes para TODOS los logs
    |--------------------------------------------------------------------------
    */

    private function registerActivityEnrichment(): void
    {
        ActivityFacade::beforeLogging(
            function (
                ActivityContract $activity
            ): void {
                $context =
                    app(AuditContext::class);

                $activity->correlation_id =
                    $context->id();

                $properties =
                    $activity
                        ->properties
                        ?->toArray()
                    ?? [];

                $systemProcess = $context->systemProcess();
                $consoleCommand = app()->runningInConsole()
                    ? (string) ($_SERVER['argv'][1] ?? '')
                    : '';
                $scheduledCommands = [
                    'clips:import-twitch',
                    'clips:import-youtube',
                    'clips:notify-year-phase',
                    'discord:refresh-invite',
                    'sqa:backfill-bulletin',
                ];
                $automaticCommand = in_array($consoleCommand, $scheduledCommands, true);

                /*
                 |--------------------------------------------------------------------------
                 | Artisan / consola
                 |--------------------------------------------------------------------------
                 */

                if (app()->runningInConsole() && ! request()->attributes->has('audit_correlation_id')) {
                    $activity->source =
                        ($systemProcess !== null || $automaticCommand)
                            ? 'system'
                            : 'console';

                    $activity->request_method =
                        null;

                    $activity->route_name =
                        null;

                    $activity->url =
                        null;

                    $activity->ip_address =
                        null;

                    $activity->user_agent =
                        null;

                    /*
                     * Solo guardamos el nombre del comando.
                     *
                     * NO los argumentos, porque podría haber
                     * --password=xxxxx.
                     */
                    $properties['request'] = [
                        'source' => 'console',

                        'command' =>
                            $_SERVER['argv'][1]
                            ?? null,
                    ];
                }

                /*
                 |--------------------------------------------------------------------------
                 | Petición HTTP
                 |--------------------------------------------------------------------------
                 */

                else {
                    $request = request();

                    $route =
                        $request->route();

                    $routeUri =
                        is_object($route)
                        && method_exists(
                            $route,
                            'uri'
                        )
                            ? $route->uri()
                            : $request->path();

                    $activity->source =
                        $request->is('api/*')
                            ? 'api'
                            : 'web';

                    $activity->request_method =
                        $request->method();

                    $activity->route_name =
                        $route?->getName();

                    /*
                     * NO guardamos query strings.
                     *
                     * Evitamos que tokens u otros datos
                     * sensibles aparezcan en auditoría.
                     */
                    $activity->url =
                        Str::limit(
                            '/'
                            . ltrim(
                                (string) $routeUri,
                                '/'
                            ),
                            255,
                            ''
                        );

                    $activity->ip_address =
                        $request->ip();

                    $activity->user_agent =
                        Str::limit(
                            (string)
                                $request->userAgent(),
                            2000,
                            ''
                        );

                    $properties['request'] = [
                        'method' =>
                            $request->method(),

                        'route_name' =>
                            $route?->getName(),

                        'route_uri' =>
                            $routeUri,
                    ];
                }

                /*
                 |--------------------------------------------------------------------------
                 | Copia histórica del usuario
                 |--------------------------------------------------------------------------
                 */

                // Generaciones automáticas ejecutadas durante una petición web:
                // no apropiarse del actor humano que disparó el cambio principal.
                if ($systemProcess !== null) {
                    $activity->causer_type = null;
                    $activity->causer_id = null;
                    $activity->unsetRelation('causer');
                    $activity->source = 'system';
                    $properties['automation'] = [
                        'process' => $systemProcess,
                        // El autor del anuncio sigue siendo Sistema; la sesión
                        // que desencadenó el proceso queda trazable por separado.
                        'initiated_by_user_id' => auth()->id(),
                    ];
                } elseif ($automaticCommand) {
                    $properties['automation'] = ['process' => $consoleCommand];
                }

                $actor = $systemProcess === null ? $activity->causer : null;

                if ($actor instanceof Model) {
                    $activity->actor_nick =
                        $this->auditLabel(
                            $actor
                        );

                    $properties[
                        'actor_snapshot'
                    ] = [
                        'type' =>
                            $actor::class,

                        'id' =>
                            $actor->getKey(),

                        'label' =>
                            $this->auditLabel(
                                $actor
                            ),
                    ];
                }

                /*
                 |--------------------------------------------------------------------------
                 | Copia histórica del objeto afectado
                 |--------------------------------------------------------------------------
                 */

                if (! $actor instanceof Model) {
                    $anonymousLabel = ($systemProcess !== null || (app()->runningInConsole() && ! request()->attributes->has('audit_correlation_id')))
                        ? 'Sistema'
                        : 'Invitado';
                    $actorType = $anonymousLabel === 'Sistema' ? 'system' : 'guest';
                    if (in_array($activity->event, ['wiki_oidc_exchange_rejected', 'wiki_oidc_userinfo_rejected'], true)
                        && ($properties['client_verified'] ?? false) === true) {
                        $anonymousLabel = 'Wiki · BookStack';
                        $actorType = 'service';
                    }
                    $activity->actor_nick = $anonymousLabel;
                    $properties['actor_snapshot'] = [
                        'type' => $actorType,
                        'id' => null,
                        'label' => $anonymousLabel,
                    ];
                }

                $subject =
                    $activity->subject;

                if ($subject instanceof Model) {
                    $activity->subject_table =
                        $subject->getTable();

                    $activity->subject_label =
                        $this->auditLabel(
                            $subject
                        );

                    $properties[
                        'subject_snapshot'
                    ] = [
                        'type' =>
                            $subject::class,

                        'table' =>
                            $subject->getTable(),

                        'key_name' =>
                            $subject->getKeyName(),

                        'id' =>
                            $subject->getKey(),

                        'label' =>
                            $this->auditLabel(
                                $subject
                            ),
                    ];
                }

                $activity->properties = collect(\App\Support\AuditRedactor::clean($properties));
                $activity->attribute_changes = collect(\App\Support\AuditRedactor::clean(
                    $activity->attribute_changes?->toArray() ?? []
                ));
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Seguridad / autenticación
    |--------------------------------------------------------------------------
    */

    private function registerAuthenticationAudit(): void
    {
        Event::listen(
            Login::class,
            function (Login $event): void {
                app(AuditLogger::class)
                    ->security(
                        event:
                            'login_succeeded',

                        subject:
                            $event->user,

                        properties: [
                            'guard' =>
                                $event->guard,

                            'remember' =>
                                $event->remember,
                        ],

                        causer:
                            $event->user,
                    );
            }
        );

        Event::listen(
            Failed::class,
            function (Failed $event): void {
                app(AuditLogger::class)
                    ->security(
                        event:
                            'login_failed',

                        subject:
                            $event->user,

                        properties: [
                            'guard' =>
                                $event->guard,

                            /*
                             * Nunca guardamos password.
                             */
                            'identifier' =>
                                $event->credentials[
                                    'email'
                                ]
                                ?? $event
                                    ->credentials[
                                        'nick'
                                    ]
                                ?? null,
                        ],

                        causer:
                            $event->user,
                    );
            }
        );

        Event::listen(
            Lockout::class,
            function (
                Lockout $event
            ): void {
                app(AuditLogger::class)
                    ->security(
                        event:
                            'login_locked_out',

                        properties: [
                            'identifier' =>
                                $event
                                    ->request
                                    ->input('email')
                                ?? $event
                                    ->request
                                    ->input('nick'),
                        ],
                    );
            }
        );

        Event::listen(
            Logout::class,
            function (
                Logout $event
            ): void {
                app(AuditLogger::class)
                    ->security(
                        event: 'logout',

                        subject:
                            $event->user,

                        properties: [
                            'guard' =>
                                $event->guard,
                        ],

                        causer:
                            $event->user,
                    );
            }
        );

        Event::listen(
            Registered::class,
            function (
                Registered $event
            ): void {
                app(AuditLogger::class)
                    ->security(
                        event:
                            'account_registered',

                        subject:
                            $event->user,

                        causer:
                            $event->user,
                    );
            }
        );

        Event::listen(
            Verified::class,
            function (
                Verified $event
            ): void {
                app(AuditLogger::class)
                    ->security(
                        event:
                            'email_verified',

                        subject:
                            $event->user,

                        causer:
                            $event->user,
                    );
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Roles y permisos
    |--------------------------------------------------------------------------
    */

    private function registerPermissionAudit(): void
    {
        foreach (
            [
                RoleAttachedEvent::class,
                RoleDetachedEvent::class,
                PermissionAttachedEvent::class,
                PermissionDetachedEvent::class,
            ]
            as $eventClass
        ) {
            Event::listen(
                $eventClass,
                [
                    AuditPermissionRelationChange::class,
                    'handle',
                ],
            );
        }
    }

    private function auditLabel(
        Model $model
    ): string {
        foreach (
            [
                'nick',
                'reserved_for_nick',
                'name',
                'title',
                'slug',
                'email',
            ]
            as $attribute
        ) {
            $value =
                $model->getAttribute(
                    $attribute
                );

            if (filled($value)) {
                return (string) $value;
            }
        }

        return '#'
            . (string) $model->getKey();
    }
}
