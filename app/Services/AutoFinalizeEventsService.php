<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventStatus;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Cierra eventos ACTIVO cuando han transcurrido al menos 48 horas desde su inicio.
 *
 * Se usa el guardado Eloquent para conservar auditoría, efectos de finalización
 * y creación del AAR de campaña cuando corresponda.
 */
final class AutoFinalizeEventsService
{
    /** @return array{finalized:int, pending:int, errors:int} */
    public function run(bool $dryRun = false): array
    {
        $activeId = EventStatus::query()->whereRaw('UPPER(TRIM(name)) = ?', ['ACTIVO'])->value('id');
        $finishedId = EventStatus::query()->whereRaw('UPPER(TRIM(name)) = ?', ['FINALIZADO'])->value('id');

        if (! $activeId || ! $finishedId || (int) $activeId === (int) $finishedId) {
            throw new \RuntimeException('No están disponibles los estados ACTIVO y FINALIZADO.');
        }

        $cutoff = now()->subHours(48);
        $due = Event::query()
            ->where('event_status_id', $activeId)
            ->whereNotNull('date')
            ->where('date', '<=', $cutoff);

        if ($dryRun) {
            return ['finalized' => 0, 'pending' => (clone $due)->count(), 'errors' => 0];
        }

        $result = ['finalized' => 0, 'pending' => 0, 'errors' => 0];

        // chunkById no carga todos los eventos históricos en memoria.
        $due->select('id')->chunkById(100, function ($batch) use ($activeId, $finishedId, $cutoff, &$result): void {
            foreach ($batch as $candidate) {
                try {
                    $closed = DB::transaction(function () use ($candidate, $activeId, $finishedId, $cutoff): bool {
                        // Revalidación bajo bloqueo para no pisar un cierre o cancelación manual.
                        $event = Event::query()->whereKey($candidate->id)->lockForUpdate()->first();
                        if (! $event
                            || (int) $event->event_status_id !== (int) $activeId
                            || $event->date === null
                            || $event->date->greaterThan($cutoff)) {
                            return false;
                        }

                        $event->event_status_id = $finishedId;
                        $event->save();

                        return true;
                    });
                    if ($closed) $result['finalized']++;
                } catch (Throwable $exception) {
                    $result['errors']++;
                    report($exception);
                }
            }
        });

        return $result;
    }
}
