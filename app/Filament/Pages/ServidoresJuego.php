<?php

namespace App\Filament\Pages;

use App\Models\GameServerActionLog;
use App\Models\MemberProcedureSetting;
use App\Models\Platform;
use App\Services\MemberProcedures\TelegramService;
use App\Services\MissionControl\MissionControlTelegramTemplates;
use App\Services\MissionControl\MissionControlClient;
use App\Services\MissionControl\MissionControlDashboard;
use App\Services\MissionControl\MissionControlException;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;
use Livewire\Attributes\Url;
use Filament\Notifications\Notification;

/** Private Filament page: every agent call passes through this authenticated Livewire class. */
class ServidoresJuego extends Page
{
    /** Settings share this authorized Filament URL and do not register a public route. */
    #[Url(as: 'configuraciones')]
    public bool $configuraciones = false;

    public bool $serverNotificationsEnabled = false;
    public string $serverChatId = '';
    public int $serverNoticeMinutes = 120;
    public int $odinNoticeMinutes = 10;
    public ?array $odinCheckResult = null;
    public array $serverPlatformIds = [];
    /** @var array<string,string> */
    public array $messageTemplates = [];
    public string $selectedTemplate = 'files_ready';
    /** @var array<string,string> */
    public array $chatChoices = [];

    public bool $autoLaunchEnabled = false;
    public int $autoLaunchMinutes = 15;
    public bool $autoSettingsLoaded = false;
    public ?string $autoSettingsError = null;
    /** @var list<array<string,mixed>> */
    public array $autoLaunchEvents = [];

    protected static ?string $slug = 'servidores-juego';
    protected static ?string $title = 'Servidores de juego';
    protected static bool $shouldRegisterNavigation = false;
    protected string $view = 'filament.pages.servidores-juego';
    protected Width|string|null $maxContentWidth = Width::Full;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        return (bool) ($user && ($user->hasRole('admin') || $user->can('game-servers.view')));
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->configuraciones) {
            $setting = MemberProcedureSetting::current();
            $this->serverNotificationsEnabled = (bool) $setting->telegram_server_notifications_enabled;
            $this->serverChatId = (string) ($setting->telegram_server_chat_id ?? '');
            $this->serverPlatformIds = $setting->serverTelegramPlatformIds();
            $this->odinNoticeMinutes = $setting->odinNoticeMinutes();
            $this->serverNoticeMinutes = max(30, (int) ($setting->telegram_server_notice_minutes ?: 120));
            $this->messageTemplates = array_replace(
                MissionControlTelegramTemplates::defaults(),
                (array) ($setting->telegram_server_templates ?? []),
            );
        }
        // Automatic launch is loaded lazily on the main dashboard via wire:init.
        // Telegram settings no longer request Windows configuration when opened.
    }

    public function canConfigureServers(): bool
    {
        return $this->allowed('game-servers.stop');
    }

    public function serverPlatformOptions(): array
    {
        return Platform::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function previewSelectedMessage(): string
    {
        $key = array_key_exists($this->selectedTemplate, MissionControlTelegramTemplates::defaults())
            ? $this->selectedTemplate : 'files_ready';
        return MissionControlTelegramTemplates::preview($key, $this->messageTemplates);
    }

    public function restoreSelectedTemplate(): void
    {
        abort_unless($this->canConfigureServers(), 403);
        $defaults = MissionControlTelegramTemplates::defaults();
        if (isset($defaults[$this->selectedTemplate])) {
            $this->messageTemplates[$this->selectedTemplate] = $defaults[$this->selectedTemplate];
        }
    }

    public function saveServerTelegramSettings(): void
    {
        abort_unless($this->canConfigureServers(), 403);
        $this->validate([
            'serverNotificationsEnabled' => ['boolean'],
            'serverChatId' => ['nullable', 'string', 'max:80'],
            'odinNoticeMinutes' => ['required', 'integer', 'min:1', 'max:120'],
            'serverNoticeMinutes' => ['required', 'integer', 'min:30', 'max:1440', 'multiple_of:30'],
            'serverPlatformIds' => ['present', 'array'],
            'serverPlatformIds.*' => ['integer', 'distinct', 'exists:platforms,id'],
            'messageTemplates' => ['required', 'array'],
            'messageTemplates.*' => ['nullable', 'string', 'max:3000'],
        ]);
        $chatId = trim($this->serverChatId);
        $setting = MemberProcedureSetting::current();
        if ($this->serverNotificationsEnabled && $chatId === '') {
            $this->addError('serverChatId', 'Indica el grupo SERVER antes de activar los avisos.');
            return;
        }
        if ($chatId !== '' && (! preg_match('/\A-\d{5,20}\z/D', $chatId)
            || $chatId === trim((string) $setting->telegram_network_chat_id))) {
            $this->addError('serverChatId', 'Introduce el ID numérico del grupo SERVER, distinto al de NETWORK.');
            return;
        }
        $templates = [];
        foreach (MissionControlTelegramTemplates::defaults() as $key => $default) {
            $value = $this->messageTemplates[$key] ?? $default;
            $templates[$key] = is_string($value) && trim($value) !== '' ? trim($value) : $default;
        }
        $setting->fill([
            'telegram_server_notifications_enabled' => $this->serverNotificationsEnabled,
            'telegram_server_chat_id' => $chatId ?: null,
            'telegram_server_notice_minutes' => $this->serverNoticeMinutes,
            'telegram_odin_notice_minutes' => $this->odinNoticeMinutes,
            'telegram_server_templates' => $templates,
            'telegram_server_platform_ids' => array_values(array_map('intval', $this->serverPlatformIds)),
        ])->save();
        $this->messageTemplates = $templates;
        Notification::make()->title('Configuración de Telegram guardada')->success()->send();
    }

    public function discoverServerChats(): void
    {
        abort_unless($this->canConfigureServers(), 403);
        try {
            $this->chatChoices = app(TelegramService::class)->discoverChats();
            Notification::make()->title('Chats detectados')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('No se pudieron detectar los chats de Telegram')->danger()->send();
        }
    }

    public function sendServerTelegramTest(): void
    {
        abort_unless($this->canConfigureServers(), 403);
        try {
            app(\App\Services\MissionControl\MissionControlTelegramMonitor::class)->sendTest();
            Notification::make()->title('Prueba enviada al grupo SERVER')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('No se pudo enviar la prueba. Guarda y activa el grupo primero.')->danger()->send();
        }
    }

    public function checkOdinNow(): void
    {
        abort_unless($this->canConfigureServers(), 403);
        $key = 'odin-manual-check:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 1)) {
            Notification::make()->title('Espera unos segundos antes de repetir la comprobación')->warning()->send();
            return;
        }
        RateLimiter::hit($key, 15);
        try {
            $this->odinCheckResult = app(\App\Services\MissionControl\MissionControlTelegramMonitor::class)->checkOdinNow();
        } catch (Throwable $e) {
            $this->odinCheckResult = ['status'=>'unknown','message'=>'No se pudo completar la comprobación.','sent'=>false];
        }
        $this->dispatch('open-modal', id: 'odin-manual-check');
    }

    public function reloadAutoSettings(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->readAutoSettings();
    }

    private function readAutoSettings(): void
    {
        try {
            $data = app(MissionControlClient::class)->automaticLaunch();
            $this->applyAutoData($data);
            $this->autoSettingsLoaded = true;
            $this->autoSettingsError = null;
        } catch (Throwable $e) {
            $this->autoSettingsLoaded = false;
            $this->autoSettingsError = 'No se pudo consultar el arranque automático en Windows. Los cambios están deshabilitados.';
        }
    }

    private function applyAutoData(array $data): void
    {
        $this->autoLaunchEnabled = (bool) ($data['activo'] ?? false);
        $this->autoLaunchMinutes = (int) ($data['minutos_antes'] ?? 15);
        $this->autoLaunchEvents = array_values(array_filter(
            (array) ($data['eventos'] ?? []), 'is_array',
        ));
    }

    public function saveAutoLaunchSettings(): void
    {
        abort_unless($this->canConfigureServers(), 403);
        $this->validate([
            'autoLaunchEnabled' => ['boolean'],
            'autoLaunchMinutes' => ['integer', 'min:5', 'max:60'],
        ]);
        if (! $this->autoSettingsLoaded) {
            Notification::make()->title('Recarga primero la configuración de Windows')->warning()->send();
            return;
        }
        $lock = Cache::lock('sqa-mc-automatic-launch-config', 120);
        if (! $lock->get()) {
            Notification::make()->title('Otra configuración está en curso')->warning()->send();
            return;
        }
        try {
            $client = app(MissionControlClient::class);
            if (! $client->isConfigured() || ($client->health()['solo_lectura'] ?? true)) {
                throw new MissionControlException('Mission Control no permite cambios.', 'solo_lectura');
            }
            $actor = $this->actor();
            $data = $client->setAutomaticLaunch($this->autoLaunchEnabled, $this->autoLaunchMinutes, $actor);
            $this->applyAutoData($data);
            $this->logAction($actor, 'operativos', 'arranque_automatico',
                ($this->autoLaunchEnabled ? 'activo' : 'desactivado').' / '.$this->autoLaunchMinutes.' min', 'aceptada');
            Notification::make()->title('Arranque automático actualizado en Windows')->success()->send();
        } catch (Throwable $e) {
            $this->readAutoSettings();
            Notification::make()->title('No se pudo confirmar el cambio en Windows. Se ha recuperado la configuración actual.')->danger()->send();
        } finally {
            $lock->release();
        }
    }

    public function setAutomaticEvent(int $eventId, bool $enabled): void
    {
        abort_unless($this->canConfigureServers(), 403);
        if ($eventId < 1 || ! $this->autoSettingsLoaded) {
            return;
        }
        $lock = Cache::lock('sqa-mc-automatic-launch-config', 120);
        if (! $lock->get()) {
            Notification::make()->title('Otra configuración está en curso')->warning()->send();
            return;
        }
        try {
            $client = app(MissionControlClient::class);
            if (! $client->isConfigured() || ($client->health()['solo_lectura'] ?? true)) {
                throw new MissionControlException('Mission Control no permite cambios.', 'solo_lectura');
            }
            $current = $client->automaticLaunch();
            $exists = collect($current['eventos'] ?? [])->contains(fn ($e): bool => is_array($e) && (int) ($e['evento_id'] ?? 0) === $eventId);
            if (! $exists) {
                throw new MissionControlException('El evento ya no aparece en el calendario automático.', 'evento_no_existe');
            }
            $actor = $this->actor();
            $data = $client->setEventAutomaticLaunch($eventId, $enabled, $actor);
            $this->applyAutoData($data);
            $this->logAction($actor, 'operativos', 'arranque_evento', $eventId.' '.($enabled ? 'incluido' : 'excluido'), 'aceptada');
            Notification::make()->title('Configuración del evento actualizada en Windows')->success()->send();
        } catch (Throwable $e) {
            $this->readAutoSettings();
            Notification::make()->title('No se pudo confirmar el cambio. Comprueba el calendario de Windows.')->danger()->send();
        } finally {
            $lock->release();
        }
    }


    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    /** @return array<string,mixed> */
    public function loadPanel(bool $refreshCatalog = false): array
    {
        abort_unless(static::canAccess(), 403);
        $result = app(MissionControlDashboard::class)->snapshot($refreshCatalog);
        $result['canLaunch'] = $this->allowed('game-servers.launch');
        $result['canStop'] = $this->allowed('game-servers.stop');
        $result['canConfigure'] = $this->allowed('game-servers.stop');
        $result['canViewLogs'] = $this->allowed('game-servers.logs');
        $result['actorName'] = $this->actor()['nombre'];
        return $result;
    }

    /** @return array<string,mixed> */
    #[\Livewire\Attributes\Renderless]
    public function loadLogs(string $server): array
    {
        abort_unless(static::canAccess() && $this->allowed('game-servers.logs'), 403);
        if (! $this->allowLogRead()) {
            return ['ok' => false, 'message' => 'Has alcanzado el límite de consultas de logs. Espera un minuto.'];
        }

        try {
            return ['ok' => true, 'data' => app(MissionControlClient::class)->logs($server)];
        } catch (MissionControlException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            Log::warning('Error al consultar catálogo de logs de Mission Control.', [
                'user_id' => auth()->id(), 'exception' => $e::class,
            ]);
            return ['ok' => false, 'message' => 'No se pudieron consultar los logs del servidor.'];
        }
    }

    /** @return array<string,mixed> */
    #[\Livewire\Attributes\Renderless]
    public function readLog(string $server, string $source, string $file, ?int $from = null): array
    {
        abort_unless(static::canAccess() && $this->allowed('game-servers.logs'), 403);
        if (! $this->allowLogRead()) {
            return ['ok' => false, 'message' => 'Has alcanzado el límite de consultas de logs. Espera un minuto.'];
        }

        try {
            $data = app(MissionControlClient::class)->logChunk($server, $source, $file, $from);
            if ($from === null) {
                app(\App\Services\AuditLogger::class)->action('server_log_opened', ['server' => $server, 'source' => $source, 'stored_name' => $file]);
            }
            return ['ok' => true, 'data' => $data];
        } catch (MissionControlException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            Log::warning('Error al leer log de Mission Control.', [
                'user_id' => auth()->id(), 'exception' => $e::class,
            ]);
            return ['ok' => false, 'message' => 'No se pudo leer el archivo seleccionado.'];
        }
    }

    private function allowLogRead(): bool
    {
        $key = 'sqa-mission-control-logs:'.(int) auth()->id();
        if (RateLimiter::tooManyAttempts($key, 60)) {
            return false;
        }
        RateLimiter::hit($key, 60);
        return true;
    }

    /**
     * Actions never trust a browser-supplied state. Mission Control is authoritative.
     * A force retry requires a short-lived token issued only after the agent's 409.
     * @return array<string,mixed>
     */
    public function controlServer(string $server, string $action, string $selection = '', bool $stopAcademies = false, bool $force = false, string $forceToken = '', string $campaignWarningToken = '', ?bool $ocapOverride = null, ?bool $odinOverride = null): array
    {
        abort_unless(static::canAccess(), 403);
        $isLaunch = in_array($action, ['lanzar', 'arrancar'], true);
        abort_unless($this->allowed($isLaunch ? 'game-servers.launch' : 'game-servers.stop'), 403);
        if (! in_array($server, ['operativos', 'academia', 'academia_vietnam', 'academia_ww2'], true)
            || ! in_array($action, ['lanzar', 'arrancar', 'parar', 'reiniciar'], true)
            || ($action === 'lanzar' && $server !== 'operativos')
            || ($action === 'arrancar' && $server === 'operativos')) {
            return ['ok' => false, 'message' => 'Acción o servidor no válido.'];
        }

        $odinProfile = $action === 'lanzar' ? \App\Services\Odin\OdinLaunchPolicy::missionControlProfile() : null;
        app(\App\Services\AuditLogger::class)->action('server_order_requested', [
            'server' => $server, 'action' => $action,
            'selection' => preg_match('/\A(?:event|activity):[1-9][0-9]{0,9}\z/D', $selection) ? $selection : null,
            'force' => $force, 'ocap_override' => $ocapOverride, 'odin_override' => $odinOverride, 'odin_profile' => $odinProfile !== null ? mb_substr($odinProfile, 0, 160) : null, 'stop_academies' => $stopAcademies,
        ]);
        $recentKey = 'sqa-mc-recent-action:'.$server;
        if (Cache::has($recentKey)) {
            return ['ok' => false, 'message' => 'El servidor acaba de recibir una orden. Comprueba el estado antes de enviar otra.'];
        }

        $actor = $this->actor();
        $subject = $server === 'operativos' && $action === 'lanzar' ? mb_substr($selection, 0, 80) : $server;
        $rateKey = 'sqa-mc-action:'.$actor['id'];
        if (RateLimiter::tooManyAttempts($rateKey, 10)) {
            return ['ok' => false, 'message' => 'Demasiadas acciones seguidas. Inténtalo después.'];
        }

        // The token is deliberately tied to the user, action, and the exact launch selection.
        $confirmationKey = 'sqa-mc-force:'.$actor['id'].':'.$server.':'.$action;
        $fingerprint = hash('sha256', json_encode([$selection, $stopAcademies, $ocapOverride, $odinOverride, $odinProfile], JSON_INVALID_UTF8_SUBSTITUTE));
        $campaignWarningKey = 'sqa-mc-campaign-addon-warning:'.$actor['id'].':'.$server;
        if ($force) {
            $authorization = Cache::get($confirmationKey);
            if (! is_array($authorization) || ! is_string($authorization['token'] ?? null)
                || ! hash_equals($authorization['token'], $forceToken)
                || ! hash_equals((string) ($authorization['fingerprint'] ?? ''), $fingerprint)) {
                return ['ok' => false, 'message' => 'La confirmación ha caducado. Vuelve a solicitar la acción.'];
            }
            Cache::forget($confirmationKey);
        } else {
            Cache::forget($confirmationKey);
        }

        // Only one order per server can be sent at once, even from separate admin sessions.
        $lock = Cache::lock('sqa-mc-server-action:'.$server, 180);
        if (! $lock->get()) {
            return ['ok' => false, 'message' => 'Ya hay una orden en curso para este servidor. Comprueba su estado antes de repetir.'];
        }

        RateLimiter::hit($rateKey, 60);
        $auditContext = ['force' => $force, 'stop_academies' => $stopAcademies];
        try {
            $client = app(MissionControlClient::class);
            if (! $client->isConfigured()) {
                throw new MissionControlException((string) $client->configError(), 'sin_configurar');
            }
            $health = $client->health();
            if (($health['solo_lectura'] ?? true) === true) {
                throw new MissionControlException('Mission Control está en modo de solo lectura.', 'solo_lectura');
            }
            $serverInfo = collect($client->servers())->firstWhere('id', $server);
            if (! is_array($serverInfo) || empty($serverInfo['controlable']) || ($serverInfo['estado'] ?? '') === 'externo') {
                throw new MissionControlException('Este servidor no se puede controlar desde el panel.', 'no_controlable');
            }
            $state = (string) ($serverInfo['estado'] ?? '');
            $isOperation = $server === 'operativos';
            $allowed = match ($action) {
                'lanzar' => $isOperation && in_array($state, ['detenido', 'caido'], true),
                'arrancar' => ! $isOperation && ($serverInfo['tipo'] ?? '') === 'academia' && in_array($state, ['detenido', 'caido'], true),
                'parar' => $isOperation ? in_array($state, ['en_marcha', 'arrancando', 'caido'], true) : $state === 'en_marcha',
                'reiniciar' => in_array($state, ['en_marcha', 'caido'], true) && ($isOperation || $state === 'en_marcha'),
                default => false,
            };
            if (! $allowed) {
                throw new MissionControlException('El estado del servidor ha cambiado. Actualiza la página antes de repetir.', 'estado_invalido');
            }

            if ($action === 'lanzar') {
                $payload = app(MissionControlDashboard::class)->launchPayload($selection, $stopAcademies, $actor['id'], $actor['nombre']);
                $ocapDefault = $payload['actividad']['ocap'];
                $ocapEnabled = $ocapOverride ?? $ocapDefault;
                $ocapException = $ocapOverride !== null && $ocapOverride !== $ocapDefault;
                $auditContext += [
                    'activity_id' => $payload['actividad']['id'], 'activity_name' => $payload['actividad']['nombre'],
                    'event_id' => $payload['evento']['id'] ?? null, 'event_name' => $payload['evento']['nombre'] ?? null,
                    'event_date' => $payload['evento']['fecha'] ?? null, 'ocap_requested' => $ocapEnabled,
                    'ocap_original' => $ocapDefault, 'ocap_exception' => $ocapException,
                    'odin_override' => $odinOverride, 'campaign_id' => $payload['campana']['id'] ?? null,
                    'pbo_name' => $payload['pbo']['nombre'] ?? null,
                ];
                // The selected checkbox is the requested launch configuration.
                // Keep both fields consistent for agents reading either representation.
                $payload['actividad']['ocap'] = $ocapEnabled;
                $payload['ocap'] = $ocapEnabled;
                // Explicit, per-launch exception; never persist it on the activity.
                if ($ocapException) {
                    app(\App\Services\AuditLogger::class)->action('server_ocap_override_requested', [
                        'activity_id' => $payload['actividad']['id'], 'original' => $ocapDefault,
                        'requested' => $ocapEnabled, 'force' => $force,
                    ]);
                }
                $checkPayload = $payload;
                unset($checkPayload['actor']);
                if ($force) { $checkPayload['forzar'] = true; }
                $preflight = $client->checkLaunch($checkPayload);
                // Older agents do not echo OCAP in preflight. Do not treat omission
                // as rejection; an explicit contradictory boolean remains an error.
                if (array_key_exists('ocap', $preflight) && is_bool($preflight['ocap']) && $preflight['ocap'] !== $ocapEnabled) {
                    throw new MissionControlException('Mission Control indica un estado de OCAP distinto al solicitado. No se ha arrancado el servidor.', 'ocap_no_confirmado');
                }
                if (! ($preflight['ok'] ?? false)) {
                    $missing = implode(', ', (array) ($preflight['addons']['faltan'] ?? []));
                    throw new MissionControlException('No se puede lanzar: '.($missing !== '' ? 'faltan addons: '.$missing : 'revisa el PBO, la campaña y el estado del servidor.'), 'comprobacion_fallida');
                }
                // 0.7.2: saved ALiVE progress may reference addons that the current
                // activity no longer selects. Explicitly warn before launching.
                $removed = array_values(array_filter((array) ($preflight['campana']['addons_quitados'] ?? []), 'is_string'));
                if ($removed !== [] && isset($payload['campana'])) {
                    $digest = hash('sha256', json_encode([$fingerprint, $removed], JSON_UNESCAPED_UNICODE));
                    $authorized = Cache::get($campaignWarningKey);
                    if (! is_array($authorized) || ! hash_equals((string) ($authorized['token'] ?? ''), $campaignWarningToken)
                        || ! hash_equals((string) ($authorized['digest'] ?? ''), $digest)) {
                        $token = bin2hex(random_bytes(16));
                        Cache::put($campaignWarningKey, ['token' => $token, 'digest' => $digest], now()->addSeconds(60));
                        return [
                            'ok' => false, 'requiresCampaignWarning' => true, 'warningToken' => $token,
                            'removedAddons' => $removed,
                            'message' => 'La partida guardada puede depender de addons que ya no están seleccionados. Comprueba la lista antes de continuar.',
                        ];
                    }
                }
                Cache::forget($campaignWarningKey);
                if ($force) { $payload['forzar'] = true; }
                // Reserve the ODIN policy before dispatch; Arma may consult it before launch returns.
                // No fields are added to the existing Launcher/Controller protocol.
                $odinPolicy = app(\App\Services\Odin\OdinLaunchPolicy::class);
                $odinLaunchId = $odinPolicy->request($payload, $odinOverride, $client);
                $auditContext['odin_launch_id'] = $odinLaunchId;
                $auditContext['odin_requested'] = $odinLaunchId === null ? null : (bool) \Illuminate\Support\Facades\DB::table('odin_launches')->where('id', $odinLaunchId)->value('enabled');
                try {
                    $client->launch($payload);
                } catch (MissionControlException $error) {
                    // A definite HTTP rejection cancels an unclaimed request. A transport failure
                    // may mean the server started; retain the short window and do not retry blindly.
                    if ($odinLaunchId !== null && $error->httpStatus >= 400 && $error->httpStatus < 500 && $error->httpStatus !== 408) {
                        $odinPolicy->cancel($odinLaunchId);
                    }
                    throw $error;
                }
            } elseif ($action === 'arrancar') {
                $client->command($server, 'arrancar', ['actor' => $actor]);
            } else {
                // Do not decide from the number of players seen in a previous poll.
                // The agent returns 409 hay_jugadores if confirmation is needed.
                $client->command($server, $action, ['actor' => $actor, 'forzar' => $force]);
                if ($server === 'operativos' && $action === 'parar') { app(\App\Services\Odin\OdinLaunchPolicy::class)->stop(); }
            }

            Cache::put($recentKey, true, now()->addSeconds(6));
            $this->logAction($actor, $server, $action, $subject, 'aceptada', null, $auditContext);
            if ($action === 'lanzar') {
                app(\App\Services\AuditLogger::class)->action('server_launch_accepted', [
                    'activity_id' => $payload['actividad']['id'], 'ocap_original' => $ocapDefault,
                    'ocap_requested' => $ocapEnabled, 'ocap_exception' => $ocapException, 'force' => $force,
                    'odin_launch_id' => $odinLaunchId, 'server' => $server, 'result' => 'aceptada',
                ] + $auditContext);
            }
            return ['ok' => true, 'message' => match ($action) {
                'lanzar' => 'Lanzando el evento. OCAP solicitado: '.($ocapEnabled ? 'activado' : 'desactivado').'. '.($odinLaunchId ? 'ODIN solicitado: '.($auditContext['odin_requested'] ? 'activado' : 'desactivado').'. Pendiente de confirmación del dedicado. ' : 'ODIN autónomo (política web no habilitada). ').'Consulta el estado del servidor.',
                'arrancar' => 'Arrancando la academia.',
                'parar' => 'Parando el servidor.',
                'reiniciar' => 'Reiniciando el servidor.',
            }];
        } catch (MissionControlException $e) {
            if ($e->errorCode === 'hay_jugadores' && ! $force) {
                $number = $e->detail['jugadores'] ?? null;
                $number = is_numeric($number) ? (int) $number : null;
                $token = bin2hex(random_bytes(16));
                Cache::put($confirmationKey, ['token' => $token, 'fingerprint' => $fingerprint], now()->addSeconds(60));
                $message = $number === null
                    ? 'Hay jugadores conectados. ¿Seguro que quieres continuar? Saldrán del servidor.'
                    : 'Hay '.$number.' '.($number === 1 ? 'jugador conectado' : 'jugadores conectados').'. ¿Seguro que quieres continuar? Saldrán del servidor.';
                return ['ok' => false, 'requiresForce' => true, 'forceToken' => $token, 'players' => $number, 'message' => $message];
            }
            $this->logAction($actor, $server, $action, $subject, 'error', $e->getMessage(), $auditContext + ['error_code' => $e->errorCode]);
            return ['ok' => false, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            report($e);
            $this->logAction($actor, $server, $action, $subject, 'error', 'Error al procesar la acción.', $auditContext);
            return ['ok' => false, 'message' => 'No se pudo confirmar la orden. Comprueba el estado antes de repetirla.'];
        } finally {
            $lock->release();
        }
    }

    /** @return array<string,mixed> */
    public function saveDailyRestart(string $server, bool $enabled, string $time): array
    {
        abort_unless(static::canAccess() && $this->allowed('game-servers.stop'), 403);
        if (! in_array($server, ['academia','academia_vietnam','academia_ww2'], true)
            || ! preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/D', $time)) {
            return ['ok' => false, 'message' => 'Servidor u hora no válidos.'];
        }
        $actor = $this->actor();
        $rateKey = 'sqa-mc-action:'.$actor['id'];
        if (RateLimiter::tooManyAttempts($rateKey, 10)) {
            return ['ok' => false, 'message' => 'Demasiadas acciones seguidas.'];
        }
        $lock = Cache::lock('sqa-mc-server-action:'.$server, 180);
        if (! $lock->get()) {
            return ['ok' => false, 'message' => 'Ya hay una orden en curso para esta academia.'];
        }
        RateLimiter::hit($rateKey, 60);
        try {
            $client = app(MissionControlClient::class);
            if (! $client->isConfigured() || ($client->health()['solo_lectura'] ?? true)) {
                throw new MissionControlException('Mission Control no está disponible para cambios.', 'sin_configurar');
            }
            $client->setDailyRestart($server, $enabled, $time, $actor);
            $this->logAction($actor, $server, 'reinicio_diario', $enabled ? $time : 'desactivado', 'aceptada');
            return ['ok' => true, 'message' => 'Reinicio diario actualizado en Windows.'];
        } catch (MissionControlException $e) {
            $this->logAction($actor, $server, 'reinicio_diario', $time, 'error', $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            report($e);
            return ['ok' => false, 'message' => 'No se pudo confirmar el reinicio diario. Comprueba el ajuste antes de repetir.'];
        } finally {
            $lock->release();
        }
    }

    private function allowed(string $permission): bool
    {
        $user = auth()->user();
        return (bool) ($user && ($user->hasRole('admin') || $user->can($permission)));
    }

    /** @return array{id:int,nombre:string} */
    private function actor(): array
    {
        $user = auth()->user();
        return ['id' => (int) $user->id, 'nombre' => (string) ($user->nick ?: 'Administrador')];
    }

    private function logAction(array $actor, string $server, string $action, string $subject, string $result, ?string $detail = null, array $context = []): void
    {
        app(\App\Services\AuditLogger::class)->action('server_order_result', [
            'server' => $server, 'action' => $action, 'subject' => mb_substr($subject, 0, 255), 'result' => $result,
        ] + $context);
        try {
            GameServerActionLog::query()->create([
                'user_id' => $actor['id'], 'actor' => $actor['nombre'], 'server_id' => $server,
                'action' => $action, 'subject' => mb_substr($subject, 0, 255), 'result' => $result,
                'detail' => $detail === null ? null : mb_substr($detail, 0, 500), 'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            // A logging failure must not make an accepted server order look unexecuted.
            Log::error('Falló la auditoría de Mission Control.', [
                'user_id' => $actor['id'], 'server' => $server, 'action' => $action, 'result' => $result,
                'exception' => $e::class,
            ]);
        }
    }
}
