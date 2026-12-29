<?php

namespace App\Services\MissionControl;

use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Event;
use App\Models\GameServerActionLog;
use App\Support\ActivityPbo;
use App\Support\ActivityAddons;
use App\Support\PublicActivityPbo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Builds the server-side mission picker and prepares whitelisted launch payloads. */
final class MissionControlDashboard
{
    public function __construct(private MissionControlClient $client) {}

    /** @return array<string,mixed> */
    public function snapshot(bool $refreshCatalog = false): array
    {
        $result = [
            'connected' => false,
            'enabled' => $this->client->enabled(),
            'readOnly' => true,
            'error' => $this->client->configError(),
            'servers' => [],
            'activities' => [],
            'log' => $this->recentLog(),
            'checkedAt' => null,
            'catalogError' => null,
        ];
        if ($result['error']) {
            return $result;
        }
        try {
            $health = $this->client->health();
            $servers = $this->client->servers();
            $result['connected'] = true;
            $result['checkedAt'] = now('Europe/Madrid')->format('H:i:s');
            $result['readOnly'] = (bool) ($health['solo_lectura'] ?? true);
            $result['mode'] = (string) ($health['modo'] ?? 'desconocido');
            $result['version'] = (string) ($health['version'] ?? '');
            // Return only known server IDs, never user-controlled endpoints.
            foreach ($servers as $row) {
                if (! is_array($row) || ! in_array($row['id'] ?? null, ['operativos','academia','academia_vietnam','academia_ww2'], true)) {
                    continue;
                }
                $result['servers'][] = $row;
            }
            try {
                // Keep MC's mission inventory; only website-owned ordinary PBOs use direct launch.
                $panel = $this->client->panelMissions($refreshCatalog);
                $result['activities'] = self::directLaunchEntries(self::panelEntries((array) ($panel['misiones'] ?? [])), (array) ($panel['misiones'] ?? []));
                $result['catalogError'] = is_string($panel['error_web'] ?? null) ? $panel['error_web'] : null;
                $result['catalogReadAt'] = $panel['leido_web'] ?? null;
            } catch (\Throwable $e) {
                // Do not turn a working server connection into "offline" because one catalog endpoint failed.
                $result['catalogError'] = 'No se ha podido actualizar el listado de eventos. Conserva el último listado válido.';
                report($e);
            }
        } catch (MissionControlException $e) {
            $result['error'] = $e->getMessage();
            $result['connected'] = false;
            $result['readOnly'] = true;
            $result['servers'] = [];
            $result['activities'] = [];
        }

        return $result;
    }

    /**
     * Enrich only ordinary PBOs positively present in MC's inventory. MC's
     * stale public-calendar warnings must not prevent a direct signed launch.
     * Campaigns retain the agent's dedicated saved-profile launch mechanism.
     * @param list<array<string,mixed>> $entries
     * @param list<array<string,mixed>> $missions
     * @return list<array<string,mixed>>
     */
    public static function directLaunchEntries(array $entries, array $missions): array
    {
        // A PBO in MC's *physical* inventory is evidence of Windows presence;
        // its public-calendar association is not a launch authorization source.
        $files = [];
        foreach ($missions as $row) {
            $name = is_array($row) ? MissionControlOdinSource::folderFilename($row) : null;
            if ($name !== null && ! empty($row['archivo']['pbo_existe'])) {
                $files[strtolower($name)] = $name;
            }
        }
        if ($files === []) { return $entries; }

        // The user explicitly selects an activity ID. Multiple activities may
        // legitimately use one PBO with different addons, so do not guess an owner.
        $byPbo = [];
        foreach (Activity::query()->with(['activityType','platform','campaign','pboExport'])
            ->whereNotNull('pbo_path')->orderByDesc('id')->get() as $activity) {
            if ($activity->campaign?->persistent) { continue; }
            $catalogue = MissionControlLaunchCatalog::entry($activity);
            if ($catalogue === null) { continue; }
            $pboName = (string) $catalogue['pbo'];
            if (! isset($files[strtolower($pboName)])) { continue; }
            $byPbo[strtolower($pboName)][] = [$activity, $catalogue];
        }

        $out = [];
        foreach ($entries as $entry) {
            $id = (string) ($entry['id'] ?? '');
            $pbo = str_starts_with($id, 'archivo:') ? strtolower(substr($id, 8)) : '';
            if ($pbo === '' || ! isset($byPbo[$pbo])) {
                $out[] = $entry;
                continue;
            }
            foreach ($byPbo[$pbo] as [$activity, $catalogue]) {
                $addonIds = ActivityAddons::activeIds($activity);
                $addonNames = ActivityAddons::names($activity);
                $ready = $addonIds !== [] && count($addonIds) === count($addonNames)
                    && ActivityAddons::missingIds($activity) === [];
                $event = $catalogue['evento_proximo'];
                $direct = $entry;
                $direct['id'] = 'activity:'.$activity->id;
                $direct['name'] = (string) $activity->name;
                $direct['activityId'] = $activity->id;
                $direct['activityName'] = (string) $activity->name;
                $direct['activityLink'] = url('/admin/activities/'.$activity->id.'/edit');
                $direct['linkedEventId'] = $event['id'] ?? null;
                $direct['linkedEventName'] = $event['nombre'] ?? null;
                $direct['date'] = $event['fecha'] ?? null;
                $direct['event'] = $event ? 'Próximo evento · '.($event['nombre'] ?? '').' ('.($event['estado'] ?? '').')' : 'Sin evento asociado';
                $direct['group'] = $event ? (Carbon::parse($event['fecha'], 'Europe/Madrid')->isToday() ? 'today' : 'upcoming') : 'folder';
                $direct['addonNames'] = $addonNames;
                $direct['addons'] = count($addonNames);
                $direct['addonsFromActivity'] = true;
                $direct['directLaunch'] = true;
                $direct['missingAddons'] = [];
                $direct['odin'] = (bool) $activity->odin_enabled;
                $direct['odinDefault'] = (bool) $activity->odin_enabled;
                $direct['odinConfigured'] = (bool) $activity->odin_enabled;
                $direct['pboReady'] = true;
                $direct['launchable'] = $ready;
                $direct['reason'] = $ready ? null : 'La actividad no tiene una selección válida de addons. Revisa Filament.';
                $direct['sync'] = $ready ? 'ok' : 'partial';
                $direct['mode'] = 'Actividad';
                $direct['profile'] = 'estandar';
                $out[] = $direct;
            }
        }
        return $out;
    }

    /**
     * UI-only adapter for the existing Alpine component. Values are never used as
     * launch authorization: POST /panel/lanzar validates the ID and checks again.
     * @return list<array<string,mixed>>
     */
    public static function panelEntries(array $missions): array
    {
        $out = [];
        $now = now('Europe/Madrid');
        foreach ($missions as $row) {
            if (! is_array($row) || ! is_string($row['id'] ?? null)
                || ! preg_match('~\A(?:evento:[1-9][0-9]{0,9}|archivo:[A-Za-z0-9_@.+ -]{1,180}\.pbo|campana:[a-z0-9_-]{1,100})\z~iD', $row['id'])) { continue; }
            $campaign = is_array($row['campana'] ?? null) ? $row['campana'] : null;
            $campaignWeb = is_array($row['campana_web'] ?? null) ? $row['campana_web'] : null;
            $file = is_array($row['archivo'] ?? null) ? $row['archivo'] : null;
            $isCampaign = $campaign !== null || $campaignWeb !== null || str_starts_with($row['id'], 'campana:');
            $reason = is_string($row['aviso'] ?? null) && trim($row['aviso']) !== '' ? $row['aviso'] : null;
            $event = str_starts_with($row['id'], 'evento:');
            $date = isset($row['fecha']) && is_string($row['fecha']) ? Carbon::parse($row['fecha'], 'Europe/Madrid') : null;
            $group = $event ? ($date?->isToday() ? 'today' : ($date && $date->lessThan($now->copy()->startOfDay()) ? 'past' : 'upcoming'))
                : ($campaign ? 'campaign' : 'folder');
            $addons = $campaign ? (array) ($campaign['addons'] ?? []) : (array) ($file['addons'] ?? []);
            $missing = $campaign ? (array) ($campaign['faltan'] ?? []) : (array) ($file['faltan'] ?? []);
            $pbo = $campaign['pbo'] ?? $file['pbo'] ?? $row['pbo_web'] ?? null;
            $ready = $campaign ? ! empty($campaign['pbo_existe']) : ($file ? ! empty($file['pbo_existe']) : false);
            $progress = is_array($campaign['progreso'] ?? null) ? $campaign['progreso'] : null;
            $save = $campaign ? ('Campaña: '.($campaign['nombre'] ?? $row['nombre'])
                .(! empty($campaign['nueva']) && $progress === null ? ' · primera partida: empieza de cero'
                    : ($progress !== null ? ' · progreso guardado '.($progress['fecha'] ?? '') : ' · Falta su progreso')))
                : ($campaignWeb ? 'Campaña: '.($campaignWeb['nombre'] ?? '').' · No está en Mission Control' : null);
            // A folder PBO can belong to a real website activity even when MC
            // lists it without its activity reference. This only supplies the
            // website's ODIN policy, never changes MC's launch authority.
            $odinOwner = MissionControlOdinSource::resolve($row);
            $odinDefault = $odinOwner ? (bool) $odinOwner->odin_enabled : (bool) ($row['odin_defecto'] ?? false);
            $odinConfigured = $odinOwner ? (bool) $odinOwner->odin_enabled : ($row['odin'] ?? null);
            $activityLinked = $odinOwner !== null && in_array($group, ['folder', 'campaign'], true);
            $linkedEvent = $activityLinked ? MissionControlLaunchCatalog::nextEvent($odinOwner) : null;
            $activityAddons = $activityLinked ? ActivityAddons::names($odinOwner) : [];
            $addonsFromActivity = $activityLinked && $addons === [] && $activityAddons !== [];
            if ($addonsFromActivity) { $addons = $activityAddons; }
            // Keep the actual event/ODIN owner and the agent's mission ID.
            // Resolve configuration separately from the latest campaign chapter.
            $configuration = CampaignLaunchConfiguration::forMission($row, $odinOwner);
            $configurationMismatch = false;
            if ($configuration) {
                $configuredNames = ActivityAddons::names($configuration);
                $configurationMismatch = ! CampaignLaunchConfiguration::sameAddons($configuredNames, (array) ($campaign['addons'] ?? []));
                $addons = $configuredNames;
                $linkedEvent = CampaignLaunchConfiguration::nextEvent($configuration);
                $odinDefault = $odinConfigured = (bool) $configuration->odin_enabled;
                if ($configurationMismatch) {
                    // The signed preflight validates the current names on click.
                    // Do not display stale missing/installed results as real facts.
                    $missing = [];
                    $addonsFromActivity = true;
                }
                if (! CampaignLaunchConfiguration::readyProfile($row)) {
                    $reason = $reason ?? 'Campaña sin PBO o progreso disponible en Mission Control.';
                } elseif ($configuredNames === [] || ActivityAddons::missingIds($configuration) !== []) {
                    $reason = 'La última actividad de la campaña no tiene una selección válida de addons.';
                } elseif (CampaignLaunchConfiguration::obsoleteAddonWarning($row, $configuredNames)) {
                    // The old addon warning is superseded by a fresh signed preflight,
                    // not by trusting the browser. The campaign profile stays mandatory.
                    $reason = null;
                }
            }
            $out[] = [
                'id' => $row['id'], 'name' => $activityLinked && $group === 'folder' ? (string) $odinOwner->name : (string) ($row['nombre'] ?? $row['id']), 'date' => $row['fecha'] ?? null,
                'activityName' => $configuration ? (string) $configuration->name : ($activityLinked ? (string) $odinOwner->name : null),
                'configurationSource' => $configuration ? $configuration->campaign->name.' · '.$configuration->name : null,
                'configurationMismatch' => $configurationMismatch,
                'activityLink' => $configuration ? url('/admin/activities/'.$configuration->id.'/edit') : ($activityLinked ? url('/admin/activities/'.$odinOwner->id.'/edit') : null),
                'linkedEventId' => $linkedEvent?->id,
                'linkedEventName' => $linkedEvent?->name,
                'linkedEventStatus' => $linkedEvent?->eventStatus?->name,
                'addonsFromActivity' => $addonsFromActivity,
                'whenLabel' => $date?->format('d/m H:i') ?? '', 'type' => $row['tipo'] ?? null,
                'group' => $group, 'pbo' => $pbo, 'pboReady' => $ready,
                'addonNames' => array_values(array_filter($addons,'is_string')),
                'missingAddons' => array_values(array_filter($missing,'is_string')),
                'serverMods' => array_values((array) ($campaign['server_mods'] ?? [])),
                'addons' => count($addons), 'fileLabel' => $pbo,
                'mode' => $isCampaign ? 'Campaña' : (string) ($row['perfil'] ?? 'estandar'),
                'profile' => (string) ($row['perfil'] ?? 'estandar'), 'multiclan' => $row['multiclan'] ?? false,
                'event' => $date?->format('d/m H:i') ?? '', 'webLink' => $row['url'] ?? null,
                'saveInfo' => $save, 'reason' => $reason, 'launchable' => $reason === null,
                'sync' => $reason !== null ? ($ready ? 'partial' : 'missing') : 'ok',
                'odin' => $odinDefault, 'odinDefault' => $odinDefault,
                'odinConfigured' => $odinConfigured,
                'odinPolicyEnabled' => (bool) config('odin.launch_enabled'),
                'odinPolicyReady' => ! config('odin.launch_enabled') || \App\Services\Odin\OdinLaunchPolicy::missionControlProfile() !== null,
                'odinPolicyProfile' => \App\Services\Odin\OdinLaunchPolicy::missionControlProfile(),
                'campaignNew' => ! empty($campaign['nueva']), 'campaignProgress' => $progress,
                'removedAddons' => array_values((array) ($campaign['addons_quitados'] ?? [])),
                'campaignMissing' => $campaignWeb !== null && $campaign === null,
                'pboDate' => $campaign['pbo_fecha'] ?? $file['modificado'] ?? null,
                'fileSize' => $file['tamano'] ?? null,
                'activityId' => $odinOwner?->id ?? ($row['actividad']['id'] ?? null),
            ];
        }
        // MC already supplies the order. The frontend only assigns visual groups.
        return $out;
    }

    /** @return list<array<string,mixed>> */
    private function recentLog(): array
    {
        return GameServerActionLog::query()->orderByDesc('id')->limit(20)->get()
            ->map(static fn (GameServerActionLog $row): array => [
                'at' => $row->created_at?->copy()->setTimezone('Europe/Madrid')->format('d/m H:i') ?? '',
                'text' => self::readableLogEntry($row),
            ])->all();
    }

    private static function readableLogEntry(GameServerActionLog $row): string
    {
        $server = match ($row->server_id) {
            'operativos' => 'Operativos',
            'academia' => 'Arma 3 Academia',
            'academia_vietnam' => 'Academia Vietnam',
            'academia_ww2' => 'Academia WW2',
            default => 'un servidor',
        };
        $action = match ($row->action) {
            'lanzar' => 'solicitó lanzar un evento en '.$server,
            'arrancar' => 'solicitó arrancar '.$server,
            'parar' => 'solicitó parar '.$server,
            'reiniciar' => 'solicitó reiniciar '.$server,
            'reinicio_diario' => $row->subject === 'desactivado'
                ? 'desactivó el reinicio diario de '.$server
                : 'programó el reinicio diario de '.$server.' a las '.($row->subject ?: '—'),
            default => 'realizó una acción en '.$server,
        };
        $status = $row->result === 'error' ? ' · No se pudo completar' : '';

        return ($row->actor ?: 'Sistema').' '.$action.$status;
    }

    /** @return list<array<string,mixed>> */
    private function picker(array $missions, array $campaigns, array $installedMods): array
    {
        $today = now()->startOfDay();
        $relations = ['activity.activityType', 'activity.map', 'activity.campaign', 'activity.pboExport', 'eventStatus'];
        $upcoming = Event::query()->with($relations)
            ->where('date', '>=', $today)->whereHas('eventStatus', fn ($q) => $q->whereIn('name', ['ACTIVO', 'BORRADOR']))
            ->orderBy('date')->limit(80)->get();
        $previous = Event::query()->with($relations)
            ->where('date', '<', now())->whereHas('eventStatus', fn ($q) => $q->whereIn('name', ['ACTIVO','FINALIZADO']))
            ->orderByDesc('date')->limit(200)->get()
            ->reject(fn (Event $event): bool => $upcoming->contains('id', $event->id))
            ->filter(fn (Event $event): bool => $event->activity !== null)
            ->take(3);

        $missionNames = collect($missions)->filter(fn ($m) => is_array($m) && is_string($m['nombre'] ?? null))
            ->keyBy(fn ($m) => mb_strtolower($m['nombre']))->all();
        $campaignMap = collect($campaigns)->filter(fn ($c) => is_array($c) && isset($c['web_id']))
            ->keyBy(fn ($c) => (int) $c['web_id'])->all();
        $mods = array_fill_keys(array_map('mb_strtolower', array_filter($installedMods, 'is_string')), true);
        $output = [];
        $linkedMissionNames = [];
        $coveredCampaigns = [];

        foreach ($upcoming->concat($previous) as $event) {
            $activity = $event->activity;
            if (! $activity) { continue; }
            $group = $previous->contains('id', $event->id) ? 'past'
                : ($event->date?->isToday() ? 'today' : 'upcoming');
            $item = $this->activityOption($activity, $event, $group, $missionNames, $campaignMap, $mods);
            if ($item) {
                $output[] = $item;
                if ($item['pbo']) { $linkedMissionNames[mb_strtolower($item['pbo'])] = true; }
                if ($activity->campaign?->persistent) { $coveredCampaigns[(int) $activity->campaign_id] = true; }
            }
        }

        // Show stand-alone activity PBOs already present on Windows, even without calendar events.
        $loose = Activity::query()->with(['activityType','map','campaign','pboExport'])
            ->whereNotNull('pbo_path')->orderByDesc('id')->limit(150)->get();
        foreach ($loose as $activity) {
            $name = basename((string) $activity->pbo_path);
            if (isset($linkedMissionNames[mb_strtolower($name)]) || ! isset($missionNames[mb_strtolower($name)])) {
                continue;
            }
            $item = $this->activityOption($activity, null, 'folder', $missionNames, $campaignMap, $mods);
            if ($item) {
                $output[] = $item;
                $linkedMissionNames[mb_strtolower($name)] = true;
            }
        }
        // List the remaining files as read-only. We have no authoritative addons for an unlinked file.
        foreach ($missions as $mission) {
            $filename = $mission['nombre'] ?? null;
            if (! is_string($filename) || ! ActivityPbo::validFilename($filename) || isset($linkedMissionNames[mb_strtolower($filename)])) {
                continue;
            }
            $output[] = [
                'id' => 'file:'.hash('sha256', $filename), 'group' => 'folder', 'name' => $filename,
                'whenLabel' => '', 'event' => 'Archivo de Windows sin actividad asociada',
                'fileLabel' => $filename, 'pbo' => $filename,
                'map' => '—', 'slots' => '—', 'profile' => '—', 'addons' => 0,
                'sync' => 'partial', 'pboReady' => true,
                'launchable' => false, 'reason' => 'Asocia este PBO a una actividad con addons para poder lanzarlo.',
                'mode' => 'Archivo de Windows', 'webLink' => null, 'serverMods' => [],
                'addonNames' => [], 'missingAddons' => [],
            ];
        }
        // Existing campaigns without a selected nearby event: use the campaign profile in Windows.
        foreach ($campaignMap as $id => $remote) {
            if (isset($coveredCampaigns[$id])) { continue; }
            $local = Campaign::query()->find($id);
            if (! $local?->persistent) { continue; }
            $activity = Activity::query()->with(['activityType','map','campaign','pboExport'])
                ->where('campaign_id', $id)->orderByDesc('id')->first();
            if (! $activity) { continue; }
            $item = $this->activityOption($activity, null, 'campaign', $missionNames, $campaignMap, $mods);
            if ($item) { $output[] = $item; }
        }

        return $output;
    }

    private function isOperation(?Activity $activity): bool
    {
        if (! $activity) { return false; }
        $name = Str::upper(Str::ascii(trim((string) ($activity->activityType?->name ?? ''))));
        return in_array($name, ['OPERACION','OPERACIONES','OPERATIVO','OPERATIVOS'], true);
    }

    /** @return array<string,mixed>|null */
    private function activityOption(Activity $activity, ?Event $event, string $group, array $missionNames, array $campaignMap, array $installedMods): ?array
    {
        $public = PublicActivityPbo::forActivity($activity);
        $filename = $public['pbo_nombre'];
        $isCampaign = (bool) $activity->campaign?->persistent;
        $campaign = $isCampaign ? ($campaignMap[(int) $activity->campaign_id] ?? null) : null;
        // Laravel is authoritative for whether a campaign is persistent.
        // An unregistered persistent campaign must never fall back to the standard profile.
        $hasPbo = $filename && isset($missionNames[mb_strtolower($filename)]);
        $pboReady = $hasPbo && $public['pbo_sincronizado_windows'];
        // Registered persistent campaigns preserve their special saved-progress launch.
        // Their PBO indicator also recognizes a verified activity PBO in Windows.
        $campaignPboReady = (bool) ($campaign['pbo_existe'] ?? false) || (bool) $pboReady;
        $addonIds = ActivityAddons::activeIds($activity);
        $addonNames = ActivityAddons::names($activity);
        $deletedIds = ActivityAddons::missingIds($activity);
        $missing = array_values(array_filter($addonNames, fn ($name) => ! isset($installedMods[mb_strtolower($name)])));
        $campaignReady = $campaign && ! empty($campaign['pbo_existe']) && ! empty($campaign['progreso']);
        $addonsReady = $addonIds !== [] && $deletedIds === [] && $missing === [];
        $reason = $isCampaign
            ? (! is_array($campaign) ? 'Campaña persistente no registrada en Mission Control; configura su perfil guardado.'
                : (! $campaignReady ? 'Campaña sin PBO o progreso guardado en Mission Control.'
                    : (! $addonsReady ? 'Revisa los addons de esta actividad: falta una selección válida o hay addons sin instalar.' : null)))
            : (! $pboReady ? 'El PBO todavía no está confirmado en Windows.'
                : (! $addonsReady ? 'Revisa los addons de esta actividad: falta una selección válida o hay addons sin instalar.' : null));
        $dateLabel = $event?->date?->copy()->locale('es')->translatedFormat('D d/m H:i') ?? '';
        $odinProfile = \App\Services\Odin\OdinLaunchPolicy::missionControlProfile();

        return [
            'id' => $event ? 'event:'.$event->id : 'activity:'.$activity->id,
            'group' => $group,
            'name' => $activity->name,
            'whenLabel' => $dateLabel,
            'event' => $event ? 'Evento · '.$dateLabel : 'Sin evento asociado',
            'eventId' => $event?->id,
            'fileLabel' => $filename ?: ((string) $activity->pbo ?: 'Sin PBO'),
            'pbo' => $isCampaign ? ($campaign['pbo'] ?? $filename) : $filename,
            'map' => $activity->map?->name ?: 'Sin mapa',
            'slots' => count(collect($event?->orbat['groups'] ?? $activity->orbat['groups'] ?? [])->flatMap(fn ($g) => $g['slots'] ?? [])),
            'profile' => ($isCampaign ? 'Campaña' : ($event?->multiclans ? 'Multiclán' : 'Estándar')).' · 3 HC',
            'addons' => count($addonNames),
            'addonNames' => $addonNames,
            'ocap' => (bool) $activity->ocap,
            'odin' => (bool) $activity->odin_enabled,
            'odinPolicyEnabled' => (bool) config('odin.launch_enabled'),
            'odinPolicyReady' => $odinProfile !== null,
            'odinPolicyProfile' => $odinProfile,
            'missingAddons' => $missing,
            'serverMods' => array_values(array_filter($campaign['server_mods'] ?? [], 'is_string')),
            'mode' => $isCampaign ? 'Campaña' : 'Actividad',
            'sync' => $isCampaign ? ($campaignReady && $addonsReady ? 'ok' : 'missing') : ($pboReady && $addonsReady ? 'ok' : ($pboReady ? 'partial' : 'missing')),
            'pboReady' => $isCampaign ? $campaignPboReady : (bool) $pboReady,
            'launchable' => $addonsReady && ($isCampaign ? (bool) $campaignReady : (bool) $pboReady),
            'reason' => $reason,
            'webLink' => $event ? route('events.show', ['event' => $event->id]) : null,
            'saveInfo' => $isCampaign ? $this->campaignProgressLabel($activity->campaign?->name ?? ($campaign['nombre'] ?? null), $campaign['progreso'] ?? null) : null,
        ];
    }

    /**
     * Human-readable campaign progress metadata from Mission Control (ISO 8601 + KB).
     * Dates are displayed in the same timezone as Squad ALPHA, not as raw API values.
     * @param mixed $progress
     */
    private function campaignProgressLabel(?string $name, mixed $progress): ?string
    {
        if (! is_array($progress) || ! is_string($progress['fecha'] ?? null) || trim($progress['fecha']) === '') {
            return null;
        }

        try {
            $savedAt = Carbon::parse($progress['fecha'])->setTimezone('Europe/Madrid');
        } catch (\Throwable) {
            return null;
        }

        $today = Carbon::now('Europe/Madrid');
        if ($savedAt->isSameDay($today)) {
            $dateLabel = 'hoy '.$savedAt->format('H:i');
        } elseif ($savedAt->isSameDay($today->copy()->subDay())) {
            $dateLabel = 'ayer '.$savedAt->format('H:i');
        } else {
            $dateLabel = $savedAt->locale('es')->translatedFormat(
                $savedAt->year === $today->year ? 'D d/m H:i' : 'd/m/Y H:i'
            );
        }

        $title = trim((string) ($name ?: 'Sin nombre'));
        $label = 'Campaña: '.$title.' · progreso guardado '.$dateLabel;
        $sizeKb = $progress['tamano_kb'] ?? null;
        if (is_numeric($sizeKb) && (float) $sizeKb > 0) {
            $label .= ' ('.number_format((float) $sizeKb / 1024, 1, ',', '.').' MB)';
        }

        return $label;
    }

    /**
     * Compute a fresh payload from the database on every click. Browser selection is just an identifier.
     * @return array<string,mixed>
     */
    public function launchPayload(string $selection, bool $stopAcademies, int $actorId, string $actorName): array
    {
        if (! preg_match('/\A(?:event|activity):[1-9][0-9]{0,9}\z/D', $selection)) {
            throw new MissionControlException('Selecciona un evento o una actividad de la web.', 'seleccion_invalida');
        }
        [$kind, $number] = explode(':', $selection, 2);
        $event = $kind === 'event' ? Event::query()->with(['activity.activityType','activity.campaign','eventStatus'])->findOrFail((int) $number) : null;
        $activity = $event?->activity ?: Activity::query()->with(['activityType','campaign','pboExport'])->findOrFail((int) $number);
        if ($event && ! in_array($event->eventStatus?->name, ['ACTIVO', 'BORRADOR', 'FINALIZADO'], true)) {
            throw new MissionControlException('El evento no está publicado.', 'estado_invalido');
        }
        $payload = [
            'actividad' => ['id' => (int) $activity->id, 'nombre' => $activity->name, 'ocap' => (bool) $activity->ocap],
            'parar_academias' => $stopAcademies,
            'actor' => ['id' => $actorId, 'nombre' => $actorName],
        ];
        if (! $event) { $event = MissionControlLaunchCatalog::nextEvent($activity); }
        if ($event) {
            $payload['evento'] = ['id' => (int) $event->id, 'nombre' => $event->name, 'fecha' => $event->date?->toIso8601String()];
        }
        // A persistent campaign's latest chapter owns its launch configuration.
        $configuration = CampaignLaunchConfiguration::source($activity);
        $addonIds = ActivityAddons::activeIds($configuration);
        if ($addonIds === []) {
            throw new MissionControlException('Selecciona los addons de la actividad desde Filament.', 'faltan_addons');
        }
        $addonNames = $configuration === $activity ? ActivityAddons::names($activity) : ActivityAddons::names($configuration);
        if (count($addonNames) !== count($addonIds) || ActivityAddons::missingIds($configuration) !== []) {
            throw new MissionControlException('Alguno de los addons configurados ya no existe.', 'faltan_addons');
        }
        $payload['addons'] = $addonNames;
        if ($activity->campaign?->persistent) {
            // Fail closed: persistent campaigns must use their dedicated saved profile.
            // Missing registration cannot silently change the launch to standard operations.
            $campaign = collect($this->client->campaigns())->first(
                fn ($row): bool => is_array($row) && isset($row['web_id'])
                    && (int) $row['web_id'] === (int) $activity->campaign_id
            );
            if (! is_array($campaign)) {
                throw new MissionControlException(
                    'Campaña persistente no registrada en Mission Control; configura su perfil guardado.',
                    'campana_no_registrada'
                );
            }
            if (empty($campaign['pbo_existe']) || empty($campaign['progreso'])) {
                throw new MissionControlException(
                    'La campaña persistente no tiene PBO o progreso disponible en Mission Control.',
                    'campana_no_preparada'
                );
            }
            $payload['campana'] = [
                'id' => (int) $activity->campaign_id,
                'nombre' => (string) $activity->campaign?->name,
            ];
            return $payload;
        }
        $pbo = PublicActivityPbo::forActivity($activity);
        if (! $pbo['pbo_subido'] || ! $pbo['pbo_sincronizado_windows'] || ! $pbo['pbo_nombre']) {
            throw new MissionControlException('El PBO todavía no está sincronizado con Windows.', 'pbo_no_sincronizado');
        }
        $payload['pbo'] = ['nombre' => $pbo['pbo_nombre']];
        if ((int) $activity->pbo_size_bytes > 0) { $payload['pbo']['tamano'] = (int) $activity->pbo_size_bytes; }
        if (filled($activity->pboExport?->pbo_sha256)) { $payload['pbo']['sha256'] = $activity->pboExport->pbo_sha256; }
        if ($event?->multiclans) { $payload['perfil'] = 'multiclanes'; }

        return $payload;
    }
}
