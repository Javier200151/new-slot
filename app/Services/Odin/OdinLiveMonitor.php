<?php

namespace App\Services\Odin;

use App\Models\Event;
use App\Models\MemberProcedureSetting;
use Illuminate\Support\Str;
use App\Services\MissionControl\MissionControlClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Observes the actual process, without launching or issuing any game command. */
final class OdinLiveMonitor
{
    public function __construct(private MissionControlClient $client) {}

    /** Campaign names must match the verified website campaign; never fall back to the main server. */
    public static function sourceFor(array $live, ?Event $event): ?string
    {
        if (($live['campaign_id'] ?? 0) <= 0) {
            if ($event?->activity?->campaign?->persistent) { return null; }
            return (string) config('odin.monitor_log_source', 'server');
        }
        $campaign = $event?->activity?->campaign;
        if (!$campaign || (int) $campaign->id !== (int) $live['campaign_id']) { return null; }
        $slug = Str::slug((string) $campaign->name, '_');
        return $slug !== '' && strlen($slug) <= 56 ? 'campana_'.$slug : null;
    }

    public function inspect(bool $waitTenMinutes = true): ?array
    {
        if (!OdinManagedServer::enabled()) { return null; }
        $live = OdinManagedServer::current($this->client);
        if (!$live || $live['state'] !== 'en_marcha') { return null; }
        $now = CarbonImmutable::now('UTC');
        $uptime = $now->timestamp - $live['started']->timestamp;
        if ($waitTenMinutes && $uptime < MemberProcedureSetting::current()->odinNoticeMinutes() * 60) { return null; }
        $event = OdinManagedServer::eligibleEvent($live);
        $latest = DB::table('odin_launches')->where('server_id', config('odin.server'))
            ->where('profile', OdinLaunchPolicy::missionControlProfile())
            ->whereIn('state', ['pending','claimed'])->orderByDesc('requested_at')->orderByDesc('id')->first();
        $claim = $latest && OdinManagedServer::ownsClaim($latest, $live) ? $latest : null;
        // An explicitly authorized manual launch (including an override on a historical event) still wins.
        if (!$event && $claim && $claim->operation_id) {
            $candidate = Event::query()->with('activity.platform')->find($claim->operation_id);
            if ($candidate?->activity?->platform?->isArma3() && (int) $candidate->activity_id === (int) $claim->activity_id) { $event = $candidate; }
        }
        $expected = $claim ? (bool) $claim->enabled : ($event ? (bool) $event->activity->odin_enabled : null);
        if (($live['odin_loaded'] ?? null) === false) { $expected = false; }
        $rpt = null;
        $telemetry = null;
        $detail = null;
        try {
            $source = self::sourceFor($live, $event);
            $rpt = $source === null ? null : OdinLiveTelemetry::selectRpt($this->client->logs('operativos'), $live['started'], $source);
            if ($rpt) {
                $chunk = $this->client->logChunk('operativos', $rpt['source'], $rpt['name']);
                if (!($chunk['mas'] ?? false) && !($chunk['reiniciado'] ?? false)) {
                    $telemetry = OdinLiveTelemetry::inspect($chunk['texto'], $live['started'], CarbonImmutable::now('UTC'));
                } else { $detail = 'El fragmento no confirma que se haya alcanzado el final del RPT.'; }
            } else { $detail = 'No se ha identificado de forma inequívoca el RPT principal del proceso actual.'; }
        } catch (Throwable $e) { $detail = 'No se ha podido leer el RPT principal.'; }
        $status = OdinLiveTelemetry::status($telemetry, $expected, $claim && $claim->enabled ? $claim->id : null, $live['players']);
        if (($live['odin_loaded'] ?? null) === false && $telemetry === null) { $status = 'disabled'; }
        $message = match ($status) {
            'recording' => 'ODIN está grabando: se han verificado muestras recientes de jugadores y una política web activa.'
                .(!($telemetry['start_seen'] ?? false) ? ' El START no figura en el fragmento final; la vinculación exacta de la sesión se verificará al importar.' : ''),
            'missing' => 'ODIN debía grabar, hay jugadores y no se han detectado muestras recientes en el RPT. Revisa ODIN y utiliza Recuperar ODIN en caliente si no se ha inicializado.',
            'waiting' => 'ODIN está habilitado, pero no hay jugadores y todavía no se han detectado muestras recientes. Se volverá a comprobar.'
                .($claim ? '' : ' La autorización aún no está confirmada.'),
            'disabled' => $telemetry === null
                ? 'Mission Control indica que ODIN fue excluido expresamente. No se ha podido verificar si existe telemetría inesperada.'
                : 'ODIN está deshabilitado según la política o configuración del lanzamiento; no se han detectado muestras recientes.',
            'unexpected' => 'Hay muestras recientes de ODIN pese a que la política o configuración está deshabilitada. Revisa el addon; no se autorizará una importación indebida.',
            'unauthorized' => 'Hay muestras recientes, pero no consta una autorización válida para esta sesión. Revisa la política antes de dar la grabación por recuperable.',
            default => 'No se ha podido verificar si ODIN está grabando. No debe interpretarse como una confirmación positiva.',
        };
        if ($detail) { $message .= ' '.$detail; }
        if ($expected === null) { $message .= ' El evento o PBO indicado por Mission Control no está verificado.'; }
        return [
            'event_id' => $event?->id, 'platform_id' => $event?->activity?->platform_id,
            'event_name' => $event?->name ?? 'Operativos (evento sin verificar)',
            'started' => $live['started'], 'campaign_id' => $live['campaign_id'], 'odin_loaded' => $live['odin_loaded'], 'uptime' => $uptime, 'players' => $live['players'],
            'key' => 'odin:'.hash('sha256', $live['started_at'].':'.$live['event_id'].':'.$live['pbo']),
            'status' => $status, 'message' => $message, 'expected' => $expected, 'launch_id' => $claim?->id,
            'rpt' => $rpt ? $rpt['source'].'/'.$rpt['name'] : null, 'telemetry' => $telemetry,
        ];
    }
}
