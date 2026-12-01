<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Broadcast;

final class OrbatRealtime
{
    public function enabled(): bool
    {
        return (bool) config('orbat_realtime.enabled')
            && filled(config('orbat_realtime.key'))
            && filled(config('orbat_realtime.secret'))
            && filled(config('orbat_realtime.app_id'))
            && class_exists(\Pusher\Pusher::class);
    }

    public function changed(int $eventId): void
    {
        $this->publish($eventId, 'orbat.changed');
    }

    public function rouletteChanged(int $eventId): void
    {
        $this->publish($eventId, 'roulette.changed');
    }

    private function publish(int $eventId, string $eventName): void
    {
        if (! $this->enabled()) return;

        $socket = (string) request()->header('X-Socket-ID', '');
        $socket = preg_match('/\A[0-9]+\.[0-9]+\z/D', $socket) ? $socket : null;

        // Never notify before commit, and never make an already committed
        // inscription fail because the optional WebSocket server is offline.
        DB::afterCommit(function () use ($eventId, $socket, $eventName): void {
            $broadcast = function () use ($eventId, $socket, $eventName): void {
                try {
                    Broadcast::connection('orbat_reverb')->broadcast(
                        ['sqa.orbat.'.$eventId],
                        $eventName,
                        ['socket' => $socket, 'event_id' => $eventId],
                    );
                } catch (\Throwable $exception) {
                    // Avoid log amplification during an outage.
                    try {
                        if (\Illuminate\Support\Facades\Cache::add('orbat-realtime:failure', 1, 60)) {
                            Log::warning('ORBAT realtime unavailable', ['exception' => $exception::class]);
                        }
                    } catch (\Throwable) {}
                }
            };
            if (app()->runningInConsole() && ! app()->runningUnitTests() && ! request()->attributes->has('audit_correlation_id')) {
                $broadcast();
            } else {
                app()->terminating($broadcast);
            }
        });
    }
}
