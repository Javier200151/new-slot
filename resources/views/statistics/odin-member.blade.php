@php
    $odinProfileRows=[];
    if(config('odin.enabled') && \Illuminate\Support\Facades\Schema::hasTable('odin_statistics_players') &&
        \Illuminate\Support\Facades\DB::table('odin_statistics_players')->where('user_id',$user->id)->exists()) {
        $service=app(\App\Services\Statistics\CommunityMetrics::class);
        foreach(['hours','unconscious','unconscious_avg','explosion','fall','friendly_unconscious','recoveries','friendly_hits','friendly_received','at_accuracy','heli_destroyed','deaths','deaths_avg'] as $metric) {
            $row=collect($service->playerRows($metric,['period'=>'all','user'=>$user->id]))->first();
            if($row!==null)$odinProfileRows[$metric]=$row['total'];
        }
    }
@endphp
@if(count($odinProfileRows))
    <details class="sqa-stats__member-explorer">
        <summary>Estadísticas ODIN del jugador</summary>
        <div class="sqa-stats__cards">
            @foreach($odinProfileRows as $metric=>$value)
                <div class="sqa-stats__card"><span>{{ \App\Services\Statistics\MetricCatalog::PLAYER[$metric][0] }}</span><strong>{{ rtrim(rtrim(number_format($value,2,',','.'),'0'),',') }} {{ \App\Services\Statistics\MetricCatalog::PLAYER[$metric][1] }}</strong></div>
            @endforeach
        </div>
        <p class="sqa-stats__hint">Grabaciones verificadas disponibles. No se incluyen datos que no pudieron observarse.</p>
    </details>
@endif
