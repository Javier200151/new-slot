<?php

namespace App\Services\Odin;

use App\Models\Activity;
use App\Services\MissionControl\MissionControlClient;
use App\Services\MissionControl\MissionControlException;
use App\Support\ActivityPbo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Laravel owns the launch ledger. The existing Mission Control payload is never modified. */
final class OdinLaunchPolicy
{
    public static function strict(): bool
    {
        return (bool) config('odin.launch_enabled') && (bool) config('odin.require_web_policy');
    }

    public static function profiles(): array
    {
        $profiles = config('odin.launch_profiles', []);
        if (! is_array($profiles)) { return []; }
        $valid = array_filter($profiles, fn ($collector, $profile) => is_string($profile)
            && is_string($collector) && $profile !== '' && $collector !== ''
            && mb_strlen($profile) <= 160 && mb_strlen($collector) <= 160
            && ! preg_match('/[\x00-\x1f\x7f]/', $profile.$collector), ARRAY_FILTER_USE_BOTH);
        // Never allow two distinct policy identities to share one collector identity.
        return count($valid) === count($profiles) && count(array_unique($valid)) === count($valid) ? $valid : [];
    }

    public static function configured(): bool
    {
        $hash = config('odin.launch_token_hash');
        return config('odin.enabled') && config('odin.launch_enabled')
            && is_string($hash) && preg_match('/\A[a-f0-9]{64}\z/D', $hash)
            && $hash !== config('odin.import_token_hash')
            && is_string(config('odin.server')) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', config('odin.server'))
            && self::profiles() !== [];
    }

    /** The new Launcher uses one physical Arma profile for its operativos server.
     * Logical modes (standard, multiclanes, campaign) are not profileName.
     * The browser never supplies the policy identity.
     */
    public static function missionControlProfile(): ?string
    {
        if (! self::configured()) { return null; }
        $profile = config('odin.launch_mission_control_profile');
        return is_string($profile) && isset(self::profiles()[$profile]) ? $profile : null;
    }

    /** Exact normalization only: basename, .pbo and the known terrain suffix; no fuzzy matching. */
    public static function mission(string $name, string $world): string
    {
        $name = mb_strtolower(basename(str_replace('\\', '/', trim($name))));
        $world = mb_strtolower(trim($world));
        $name = preg_replace('/\.pbo$/iD', '', $name);
        if ($world !== '' && str_ends_with($name, '.'.$world)) { $name = substr($name, 0, -strlen($world)-1); }
        if ($name === '' || mb_strlen($name) > 190) { throw new InvalidArgumentException('Misión ODIN no válida.'); }
        return $name;
    }

    public static function time(string $value): CarbonImmutable
    {
        // .NET sends seven fractional digits; PHP supports six. Only accept UTC ISO 8601.
        if (! preg_match('/\A(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.(\d{1,7}))?Z\z/D', $value, $m)) {
            throw new InvalidArgumentException('observed_at inválido.');
        }
        try { $time = CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $m[1].'.'.str_pad(substr($m[2] ?? '', 0, 6), 6, '0').'Z', 'UTC'); }
        catch (\Throwable) { throw new InvalidArgumentException('observed_at inválido.'); }
        if (! $time || $time->format('Y-m-d\TH:i:s') !== $m[1]) { throw new InvalidArgumentException('observed_at inválido.'); }
        return $time;
    }

    public static function sessionTime(string $id): ?CarbonImmutable
    {
        $start = OdinRptParser::startedAt($id);
        if (!$start) { return null; }
        $parts = explode('-', $id);
        $ms = isset($parts[6]) && preg_match('/\A\d{1,3}\z/D', $parts[6]) ? (int) $parts[6] : 0;
        return CarbonImmutable::parse($start, 'UTC')->addMilliseconds($ms);
    }

    /** Called only after final confirmation and successful preflight, immediately before dispatch. */
    public function request(array $payload, ?bool $override, MissionControlClient $client): ?string
    {
        if (! config('odin.launch_enabled')) {
            if ($override !== null) { throw new MissionControlException('La política ODIN no está habilitada.', 'odin_sin_configurar'); }
            return null;
        }
        if (! self::configured()) { throw new MissionControlException('Configura primero la política de lanzamiento de ODIN.', 'odin_sin_configurar'); }
        $activity = Activity::query()->findOrFail($payload['actividad']['id']);
        $mode = isset($payload['campana']) ? 'campaign' : (($payload['perfil'] ?? null) === 'multiclanes' ? 'multiclanes' : 'standard');
        $profile = self::missionControlProfile();
        if ($profile === null) {
            throw new MissionControlException('Falta configurar el perfil ODIN del servidor de operativos.', 'odin_perfil_no_configurado');
        }
        $profiles = self::profiles();
        $pbo = $payload['pbo']['nombre'] ?? null;
        if ($mode === 'campaign') {
            // Same existing read-only catalogue used by the mission picker. Never repack a mission.
            $matches = array_values(array_filter($client->campaigns(), fn ($c) => is_array($c)
                && (int) ($c['web_id'] ?? 0) === (int) $payload['campana']['id']));
            $pbo = count($matches) === 1 ? ($matches[0]['pbo'] ?? null) : null;
        }
        if (! is_string($pbo) || ! ActivityPbo::validFilename($pbo)
            || ! preg_match('/\.([A-Za-z0-9_-]{1,100})\.pbo\z/iD', $pbo, $match)) {
            throw new MissionControlException('No se puede determinar el PBO y terreno exactos para ODIN.', 'odin_mision_no_identificada');
        }
        $world = strtolower($match[1]);
        $default = (bool) \App\Services\MissionControl\CampaignLaunchConfiguration::source($activity)->odin_enabled;
        $fields = [
            'server_id' => config('odin.server'), 'profile' => $profile, 'collector_profile' => $profiles[$profile],
            'mission' => self::mission($pbo, $world), 'world' => $world,
            'activity_id' => $activity->id, 'operation_id' => $payload['evento']['id'] ?? null,
            'actor_id' => $payload['actor']['id'], 'enabled' => $override ?? $default,
            'activity_default' => $default, 'override' => $override,
        ];
        $id = $this->reserve($fields);
        app(\App\Services\AuditLogger::class)->action('odin_launch_requested', $fields + ['launch_id' => $id]);
        return $id;
    }

    private static function lockScope(string $server): void
    {
        DB::table('odin_launch_scopes')->upsert([['server_id' => $server]], ['server_id'], ['server_id']);
        DB::table('odin_launch_scopes')->where('server_id', $server)->lockForUpdate()->first();
    }

    public function reserve(array $fields): string
    {
        return DB::transaction(function () use ($fields): string {
            self::lockScope($fields['server_id']);
            $now = CarbonImmutable::now('UTC');
            $stamp = $now->format('Y-m-d H:i:s.u');
            // A second unresolved request could match a manually loaded mission. Do not supersede it.
            if (DB::table('odin_launches')->where('server_id', $fields['server_id'])->where('profile', $fields['profile'])
                ->where('state', 'pending')->where('expires_at', '>=', $stamp)->exists()) {
                throw new MissionControlException('Hay un lanzamiento ODIN pendiente para este perfil. Comprueba el servidor antes de repetir.', 'odin_lanzamiento_pendiente');
            }
            $id = (string) Str::uuid();
            DB::table('odin_launches')->insert($fields + [
                'id' => $id, 'state' => 'pending', 'requested_at' => $stamp,
                'expires_at' => $now->addSeconds(max(30, min(3600, (int) config('odin.launch_window_seconds', 3600))))->format('Y-m-d H:i:s.u'),
            ]);
            return $id;
        }, 3);
    }

    public function cancel(string $id): void
    {
        DB::transaction(function () use ($id): void {
            self::lockScope((string) config('odin.server'));
            DB::table('odin_launches')->where('id', $id)->where('state', 'pending')->update(['state' => 'cancelled']);
        }, 3);
    }

    /** A confirmed stop ends the active web launch, but preserves its historical import authorization. */
    public function stop(): void
    {
        if (! self::strict() || ($profile = self::missionControlProfile()) === null) { return; }
        $server = (string) config('odin.server');
        DB::transaction(function () use ($profile, $server): void {
            self::lockScope($server);
            $scope = DB::table('odin_launches')->where('server_id', $server)->where('profile', $profile);
            (clone $scope)->where('state', 'pending')->update(['state' => 'cancelled']);
            (clone $scope)->where('state', 'claimed')->whereNull('ended_at')->update(['ended_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u')]);
        }, 3);
    }

    /** Persist 200, 204 and 409 decisions per instance. Concurrent claims serialize per server. */
    public function resolve(array $input): array
    {
        $id = strtolower($input['instance_id']);
        $world = strtolower(trim($input['world_name']));
        $mission = self::mission($input['mission_name'], $world);
        $observed = self::time($input['observed_at'])->format('Y-m-d H:i:s.u');
        $newDecision = false;
        $blocked = false;
        $automatic = OdinManagedServer::enabled() && $input['server_id'] === config('odin.server')
            && $input['profile'] === self::missionControlProfile();
        $live = null;
        // A normal manual pending request has priority and does not depend on Windows responding twice.
        // Read the signed agent state BEFORE acquiring a database lock, and only for a new instance.
        if ($automatic && !DB::table('odin_launch_instances')->where('id', $id)->exists()
            && !DB::table('odin_launches')->where('server_id', $input['server_id'])->where('profile', $input['profile'])
                ->where('mission', $mission)->where('world', $world)->where('state', 'pending')
                ->where('requested_at', '<=', $observed)->where('expires_at', '>=', $observed)
                ->where('expires_at', '>=', CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u'))->exists()) {
            try {
                $live = OdinManagedServer::current(app(MissionControlClient::class), true);
                $clock = CarbonImmutable::now('UTC');
                $when = self::time($input['observed_at']);
                if ($live && ($live['mission'] !== $mission || $live['world'] !== $world
                    || $when->lessThan($live['started']->subSeconds(5)) || $when->lessThan($clock->subSeconds(90))
                    || $when->greaterThan($clock->addSeconds(5)))) { $live = null; }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('ODIN: no se pudo verificar el lanzamiento con Mission Control.', ['type' => $e::class]);
                $live = null;
            }
        }
        $createdAutomatic = false;
        $result = DB::transaction(function () use ($input, $id, $world, $mission, $observed, $automatic, $live, &$newDecision, &$blocked, &$createdAutomatic): array {
            $newDecision = false;
            $blocked = false;
            $createdAutomatic = false;
            self::lockScope($input['server_id']);
            $existing = DB::table('odin_launch_instances')->where('id', $id)->first();
            if ($existing) {
                if ($existing->server_id !== $input['server_id'] || $existing->profile !== $input['profile']
                    || $existing->mission !== $mission || $existing->world !== $world) { return [409, null]; }
                if (self::strict() && (int) $existing->http_status === 204) { return [409, null]; }
                return [(int) $existing->http_status, $existing->launch_id === null ? null : [
                    'instance_id' => $input['instance_id'], 'launch_id' => $existing->launch_id, 'enabled' => (bool) $existing->enabled,
                ]];
            }
            $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
            $candidates = DB::table('odin_launches')->where('server_id', $input['server_id'])->where('profile', $input['profile'])
                ->where('mission', $mission)->where('world', $world)->where('state', 'pending')
                ->where('requested_at', '<=', $observed)->where('expires_at', '>=', $observed)
                ->where('requested_at', '<=', $now)->where('expires_at', '>=', $now)->lockForUpdate()->get()
                // MySQL's default collation is case/accent insensitive; the contract is exact.
                ->filter(fn ($row) => $row->server_id === $input['server_id'] && $row->profile === $input['profile']
                    && $row->mission === $mission && $row->world === $world)->values();
            $status = $candidates->count() > 1 ? 409 : ($candidates->count() === 1 ? 200 : 204);
            $launch = $status === 200 ? $candidates->first() : null;
            if (self::strict()) {
                // No autonomous recording on the managed server. Reuse a claimed launch
                // only when it is still the newest non-cancelled request for the scope.
                $scope = DB::table('odin_launches')->where('server_id', $input['server_id'])->where('profile', $input['profile']);
                $latest = (clone $scope)->whereIn('state', ['pending', 'claimed'])
                    ->orderByDesc('requested_at')->orderByDesc('id')->lockForUpdate()->first();
                if ($status === 204 && $automatic) {
                    // New managed process: require a fresh exact server identity. Never inherit a stale skip/record decision
                    // from an earlier process running the same PBO, or override a different pending manual request.
                    if ($live && $latest && OdinManagedServer::ownsClaim($latest, $live)) {
                        $status = 200;
                        $launch = $latest;
                    } elseif ($live && !(clone $scope)->where('state', 'pending')->where('expires_at', '>=', $now)->exists()) {
                        $previous = (clone $scope)->where('state', 'claimed')->orderByDesc('claimed_at')->lockForUpdate()->first();
                        $sameOrStoppedProcess = $previous && (
                            (!empty($previous->automatic_started_at) && $previous->automatic_started_at === $live['started_at'])
                            || ($previous->claimed_at !== null && $previous->claimed_at >= $live['started']->subSeconds(2)->format('Y-m-d H:i:s.u'))
                            || ($previous->ended_at !== null && $previous->ended_at >= $live['started_at'])
                        );
                        $event = $sameOrStoppedProcess ? null : OdinManagedServer::eligibleEvent($live);
                        if ($event) {
                            $automaticId = (string) Str::uuid();
                            $default = (bool) \App\Services\MissionControl\CampaignLaunchConfiguration::source($event->activity)->odin_enabled;
                            $enabled = $default && ($live['odin_loaded'] ?? null) !== false;
                            // No human actor: zero is the reserved system sentinel, not a user account.
                            $fields = [
                                'id' => $automaticId, 'server_id' => $input['server_id'], 'profile' => $input['profile'],
                                'collector_profile' => self::profiles()[$input['profile']], 'mission' => $mission, 'world' => $world,
                                'activity_id' => $event->activity_id, 'operation_id' => $event->id, 'actor_id' => 0,
                                'enabled' => $enabled, 'activity_default' => $default, 'override' => $enabled !== $default ? $enabled : null,
                                'state' => 'claimed', 'requested_at' => min($observed, $now),
                                'expires_at' => CarbonImmutable::parse($now,'UTC')->addHour()->format('Y-m-d H:i:s.u'),
                                'claimed_at' => $now, 'instance_id' => $id, 'automatic_started_at' => $live['started_at'],
                            ];
                            (clone $scope)->where('state', 'claimed')->whereNull('ended_at')->update(['ended_at' => $live['started_at']]);
                            DB::table('odin_launches')->insert($fields);
                            $launch = (object) $fields;
                            $status = 200;
                            $createdAutomatic = true;
                        }
                    }
                    if ($status === 204) { $status = 409; $blocked = true; }
                } elseif ($status === 204 && $latest && $latest->state === 'claimed' && $latest->ended_at === null
                    && $latest->mission === $mission && $latest->world === $world
                    && $latest->requested_at <= $observed && $observed <= $now
                    && CarbonImmutable::parse($latest->requested_at,'UTC')->addHours(24)->greaterThanOrEqualTo(CarbonImmutable::parse($now,'UTC'))) {
                    $status = 200;
                    $launch = $latest;
                } elseif ($status === 204) {
                    // The original DLL uses ODIN_LAUNCH_ON_ERROR for HTTP 409.
                    $status = 409;
                    $blocked = true;
                }
                if ($launch && $launch->state === 'pending') {
                    (clone $scope)->where('state', 'claimed')->whereNull('ended_at')->update(['ended_at' => $now]);
                }
            }
            if ($launch && $launch->state === 'pending') {
                DB::table('odin_launches')->where('id', $launch->id)->update([
                    'state' => 'claimed', 'instance_id' => $id, 'claimed_at' => $now,
                ]);
            }
            DB::table('odin_launch_instances')->insert([
                'id' => $id, 'server_id' => $input['server_id'], 'profile' => $input['profile'],
                'mission' => $mission, 'world' => $world, 'http_status' => $status,
                'launch_id' => $launch?->id, 'enabled' => $launch?->enabled, 'observed_at' => $observed, 'created_at' => $now,
            ]);
            $newDecision = true;
            return [$status, $launch ? ['instance_id' => $input['instance_id'], 'launch_id' => $launch->id, 'enabled' => (bool) $launch->enabled] : null];
        }, 3);
        if ($newDecision) {
            [$status, $body] = $result;
            app(\App\Services\AuditLogger::class)->automaticReceipt('odin_launch_resolved', [
                'instance_id' => $id, 'server_id' => $input['server_id'], 'profile' => $input['profile'],
                'mission' => $mission, 'world' => $world, 'launch_id' => $body['launch_id'] ?? null,
                'odin_enabled' => $body['enabled'] ?? null, 'http_status' => $status,
                'automatic_policy_created' => $createdAutomatic,
                'result' => $status === 200 ? ($body['enabled'] ? 'record' : 'skip') : ($status === 204 ? 'autonomo' : ($blocked ? 'bloqueado_sin_politica' : 'ambiguo')),
            ], 'odin-resolver');
        }
        return $result;
    }

    /** Only an authenticated collector receipt with matching scope can use a launch UUID. */
    public function importLaunch(object $import, array $session): ?object
    {
        if (($import->source_profile ?? null) === null) {
            if (self::strict() && ! empty($session['launch_id']) && DB::table('odin_launches')->where('id', $session['launch_id'])->where('enabled', false)->exists()) {
                throw new InvalidArgumentException('La grabación está expresamente desautorizada por la política ODIN.');
            }
            return null;
        }
        if ($session['launch_invalid'] ?? false) { throw new InvalidArgumentException('ODIN START contiene identificadores de lanzamiento incompatibles.'); }
        $id = $session['launch_id'] ?? null;
        if ($id === null) {
            if (self::strict()) { throw new InvalidArgumentException('Grabación automática sin autorización de lanzamiento ODIN.'); }
            return null;
        }
        $launch = DB::table('odin_launches')->where('id', $id)->where('state', 'claimed')->where('enabled', true)->first();
        if (! $launch || $launch->server_id !== $import->server_id || $launch->collector_profile !== $import->source_profile
            || $launch->world !== strtolower((string) $session['world_id'])) {
            throw new InvalidArgumentException('El launch_id no corresponde a una grabación autorizada de este servidor, perfil y terreno.');
        }
        if (self::strict()) {
            $start = self::sessionTime((string) ($session['id'] ?? ''));
            if (!$start || $start->lessThan(CarbonImmutable::parse($launch->requested_at,'UTC')->subSeconds(2))
                || ($launch->ended_at !== null && $start->greaterThan(CarbonImmutable::parse($launch->ended_at,'UTC')->addSeconds(2)))) {
                throw new InvalidArgumentException('La sesión no pertenece al intervalo autorizado de lanzamiento.');
            }
        }
        if ($launch->operation_id !== null && ! DB::table('events')->where('id', $launch->operation_id)
            ->where('activity_id', $launch->activity_id)->whereNull('deleted_at')->exists()) {
            throw new InvalidArgumentException('El operativo de este lanzamiento ya no existe o ha cambiado.');
        }
        return $launch;
    }
}
