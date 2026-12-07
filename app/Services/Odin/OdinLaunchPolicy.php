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

    /** Exact allowed policy profiles for the launch mode, with operator-facing labels. */
    public static function profileOptions(string $mode): array
    {
        if (! self::configured() || ! in_array($mode, ['standard', 'multiclanes', 'campaign'], true)) { return []; }
        $profiles = self::profiles();
        if ($mode === 'standard') {
            $options = config('odin.launch_profiles_standard', []);
            if (! is_array($options)) { return []; }
            if ($options !== []) {
                foreach ($options as $profile => $label) {
                    if (! is_string($profile) || ! isset($profiles[$profile]) || ! is_string($label)
                        || trim($label) === '' || mb_strlen($label) > 80 || preg_match('/[\x00-\x1f\x7f]/', $label)) {
                        return [];
                    }
                }
                return $options;
            }
        }
        $profile = config('odin.launch_profile_'.$mode);
        return is_string($profile) && isset($profiles[$profile]) ? [$profile => $profile] : [];
    }

    public static function readyFor(string $mode): bool
    {
        return self::profileOptions($mode) !== [];
    }

    /** No inference from date, name, or an undocumented Launcher field. */
    private static function selectProfile(string $mode, ?string $selected): string
    {
        $options = self::profileOptions($mode);
        if ($options === []) {
            throw new MissionControlException('Falta el perfil real de ODIN para este tipo de lanzamiento.', 'odin_perfil_no_configurado');
        }
        if ($selected === null || $selected === '') {
            if (count($options) === 1) { return array_key_first($options); }
            throw new MissionControlException('Selecciona el perfil real de ODIN que utilizará este lanzamiento.', 'odin_perfil_requerido');
        }
        if (! isset($options[$selected])) {
            throw new MissionControlException('El perfil ODIN seleccionado no está autorizado para este tipo de lanzamiento.', 'odin_perfil_invalido');
        }
        return $selected;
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

    /** Called only after final confirmation and successful preflight, immediately before dispatch. */
    public function request(array $payload, ?bool $override, MissionControlClient $client, ?string $selectedProfile = null): ?string
    {
        if (! config('odin.launch_enabled')) {
            if ($override !== null || ($selectedProfile !== null && $selectedProfile !== '')) { throw new MissionControlException('La política ODIN no está habilitada.', 'odin_sin_configurar'); }
            return null;
        }
        if (! self::configured()) { throw new MissionControlException('Configura primero la política de lanzamiento de ODIN.', 'odin_sin_configurar'); }
        $activity = Activity::query()->findOrFail($payload['actividad']['id']);
        $mode = isset($payload['campana']) ? 'campaign' : (($payload['perfil'] ?? null) === 'multiclanes' ? 'multiclanes' : 'standard');
        $profile = self::selectProfile($mode, $selectedProfile);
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
        $default = (bool) $activity->odin_enabled;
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
                'expires_at' => $now->addSeconds(max(30, min(300, (int) config('odin.launch_window_seconds', 120))))->format('Y-m-d H:i:s.u'),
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

    /** Persist 200, 204 and 409 decisions per instance. Concurrent claims serialize per server. */
    public function resolve(array $input): array
    {
        $id = strtolower($input['instance_id']);
        $world = strtolower(trim($input['world_name']));
        $mission = self::mission($input['mission_name'], $world);
        $observed = self::time($input['observed_at'])->format('Y-m-d H:i:s.u');
        return DB::transaction(function () use ($input, $id, $world, $mission, $observed): array {
            self::lockScope($input['server_id']);
            $existing = DB::table('odin_launch_instances')->where('id', $id)->first();
            if ($existing) {
                if ($existing->server_id !== $input['server_id'] || $existing->profile !== $input['profile']
                    || $existing->mission !== $mission || $existing->world !== $world) { return [409, null]; }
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
            if ($launch) {
                DB::table('odin_launches')->where('id', $launch->id)->update([
                    'state' => 'claimed', 'instance_id' => $id, 'claimed_at' => $now,
                ]);
            }
            DB::table('odin_launch_instances')->insert([
                'id' => $id, 'server_id' => $input['server_id'], 'profile' => $input['profile'],
                'mission' => $mission, 'world' => $world, 'http_status' => $status,
                'launch_id' => $launch?->id, 'enabled' => $launch?->enabled, 'observed_at' => $observed, 'created_at' => $now,
            ]);
            return [$status, $launch ? ['instance_id' => $input['instance_id'], 'launch_id' => $launch->id, 'enabled' => (bool) $launch->enabled] : null];
        }, 3);
    }

    /** Only an authenticated collector receipt with matching scope can use a launch UUID. */
    public function importLaunch(object $import, array $session): ?object
    {
        if (($import->source_profile ?? null) === null) { return null; }
        if ($session['launch_invalid'] ?? false) { throw new InvalidArgumentException('ODIN START contiene identificadores de lanzamiento incompatibles.'); }
        $id = $session['launch_id'] ?? null;
        if ($id === null) { return null; }
        $launch = DB::table('odin_launches')->where('id', $id)->where('state', 'claimed')->where('enabled', true)->first();
        if (! $launch || $launch->server_id !== $import->server_id || $launch->collector_profile !== $import->source_profile
            || $launch->world !== strtolower((string) $session['world_id'])) {
            throw new InvalidArgumentException('El launch_id no corresponde a una grabación autorizada de este servidor, perfil y terreno.');
        }
        if ($launch->operation_id !== null && ! DB::table('events')->where('id', $launch->operation_id)
            ->where('activity_id', $launch->activity_id)->whereNull('deleted_at')->exists()) {
            throw new InvalidArgumentException('El operativo de este lanzamiento ya no existe o ha cambiado.');
        }
        return $launch;
    }
}
