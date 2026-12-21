<div class="sqa-stats-new">
    <section class="sqa-stats-quick" aria-label="Consultas rápidas">
        <h2>Consultas rápidas</h2>
        <div class="sqa-stats-quick-groups">
            <div><h3>Participación</h3>
                <a href="{{ route('statistics.index',['focus'=>'user','group'=>'user','period'=>'year']) }}">Más activos del año</a>
                <a href="{{ route('statistics.index',['focus'=>'role','group'=>'role','period'=>'all']) }}">Roles más jugados</a>
                @foreach(['late_withdrawals','urgent_withdrawals','withdrawal_rate','current_streak','best_streak'] as $metric)
                    <a href="{{ route('statistics.index',['extra_metric'=>$metric,'period'=>$metric==='late_withdrawals'?'year':'all']) }}#sqa-extra-result">{{ \App\Services\Statistics\MetricCatalog::PLAYER[$metric][0] }}</a>
                @endforeach
            </div>
            <div><h3>Operativos y edición</h3>
                <a href="{{ route('statistics.index',['focus'=>'activity_type','metric'=>'events','group'=>'month','period'=>'year']) }}">Eventos por mes</a>
                <a href="{{ route('statistics.index',['focus'=>'editor','metric'=>'missions','group'=>'editor','period'=>'all']) }}">Eventos distintos por editor</a>
                @foreach(['addons','maps','campaign_participants','editor_mean'] as $metric)
                    <a href="{{ route('statistics.index',['extra_metric'=>$metric,'period'=>'year']) }}#sqa-extra-result">{{ \App\Services\Statistics\MetricCatalog::GENERAL[$metric] }}</a>
                @endforeach
            </div>
            <div><h3>GIA y formación</h3>
                @foreach(['courses','courses_month','courses_students','course_mean'] as $metric)
                    <a href="{{ route('statistics.index',['extra_metric'=>$metric,'period'=>'year']) }}#sqa-extra-result">{{ \App\Services\Statistics\MetricCatalog::GENERAL[$metric] }}</a>
                @endforeach
                @foreach(['courses_taught','courses_attended'] as $metric)
                    <a href="{{ route('statistics.index',['extra_metric'=>$metric,'period'=>'year']) }}#sqa-extra-result">{{ \App\Services\Statistics\MetricCatalog::PLAYER[$metric][0] }}</a>
                @endforeach
            </div>
            <div><h3>ODIN</h3>
                @foreach(['hours','unconscious_avg','explosion','fall','friendly_hits','at_accuracy','heli_destroyed','recoveries'] as $metric)
                    <a href="{{ route('statistics.index',['extra_metric'=>$metric,'period'=>'all']) }}#sqa-extra-result">{{ \App\Services\Statistics\MetricCatalog::PLAYER[$metric][0] }}</a>
                @endforeach
            </div>
        </div>
    </section>
    @if(count($badges))
        <section class="sqa-stats-quick">
            <h2>Insignias activas</h2>
            <div class="sqa-badge-catalog">
                @foreach($badges as $badge)
                    <a class="sqa-badge-link" href="{{ route('statistics.index',['badge'=>$badge->id,'period'=>'all']) }}#sqa-extra-result">
                        @include('statistics.badge-icon',['badge'=>$badge])
                        <span><strong>{{ $badge->name }}</strong><small>{{ $badge->holder?->nick ?? 'Sin adjudicar' }}</small></span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    <section id="sqa-extra-result" class="sqa-stats-quick">
        <h2>{{ $selectedBadge?->name ?? 'Estadística avanzada' }}</h2>
        @if($selectedBadge)
            <p>{{ $selectedBadge->description }}</p>
            <p>Poseedor histórico: <strong>{{ $selectedBadge->holder?->nick ?? 'Sin adjudicar' }}</strong>. Los filtros no cambian la adjudicación.</p>
        @endif
        <form class="sqa-extra-filters" method="GET" action="{{ route('statistics.index') }}#sqa-extra-result">
            @if($selectedBadge)
                <input type="hidden" name="badge" value="{{ $selectedBadge->id }}">
            @else
                <label>Métrica<select name="extra_metric" required>
                    <option value="">Selecciona una estadística</option>
                    <optgroup label="Jugadores">
                    @foreach(\App\Services\Statistics\MetricCatalog::PLAYER as $key=>$definition)
                        <option value="{{ $key }}" @selected($extraMetric===$key)>{{ $definition[0] }}</option>
                    @endforeach
                    </optgroup>
                    <optgroup label="Eventos, formación y addons">
                    @foreach(\App\Services\Statistics\MetricCatalog::GENERAL as $key=>$label)
                        <option value="{{ $key }}" @selected($extraMetric===$key)>{{ $label }}</option>
                    @endforeach
                    </optgroup>
                </select></label>
            @endif
            <label>Periodo<select name="period">
                @foreach($periodOptions as $key=>$label)
                    <option value="{{ $key }}" @selected($filters['period']===$key)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Desde<input type="date" name="from" value="{{ $filters['from'] }}"></label>
            <label>Hasta<input type="date" name="to" value="{{ $filters['to'] }}"></label>
            <label>Plataforma<select name="platform"><option value="">Todas</option>@foreach($platforms as $id=>$name)<option value="{{ $id }}" @selected($filters['platform']===(int)$id)>{{ $name }}</option>@endforeach</select></label>
            <label>Actividad<select name="activity_type"><option value="">Todas</option>@foreach($activityTypes as $id=>$name)<option value="{{ $id }}" @selected($filters['activity_type']===(int)$id)>{{ $name }}</option>@endforeach</select></label>
            <label>Mapa<select name="map"><option value="">Todos</option>@foreach($maps as $id=>$name)<option value="{{ $id }}" @selected($filters['map']===$id)>{{ $name }}</option>@endforeach</select></label>
            <label>Campaña<select name="campaign"><option value="">Todas</option>@foreach($campaigns as $id=>$name)<option value="{{ $id }}" @selected($filters['campaign']===$id)>{{ $name }}</option>@endforeach</select></label>
            @unless($selectedBadge)
                <label>Orden<select name="sort"><option value="desc" @selected($filters['sort']==='desc')>Mayor primero</option><option value="asc" @selected($filters['sort']==='asc')>Menor primero</option></select></label>
            @endunless
            <label>Resultados<select name="top">@foreach([5,10,20,50,100] as $n)<option value="{{ $n }}" @selected($filters['top']===$n)>{{ $n }}</option>@endforeach</select></label>
            <button type="submit">Consultar</button>
        </form>
        @if($extraMetric)
            <h3>{{ \App\Services\Statistics\MetricCatalog::PLAYER[$extraMetric][0] ?? \App\Services\Statistics\MetricCatalog::GENERAL[$extraMetric] ?? '' }}</h3>
            @forelse($extraRows as $row)
                <div class="sqa-badge-ranking-row"><span>{{ $loop->iteration }}.</span>
                    @if($row['url'])<a href="{{ $row['url'] }}">{{ $row['label'] }}</a>@else<span>{{ $row['label'] }}</span>@endif
                    <strong>{{ rtrim(rtrim(number_format($row['total'],2,',','.'),'0'),',') }} {{ \App\Services\Statistics\MetricCatalog::PLAYER[$extraMetric][1] ?? '' }}</strong>
                    @if($extraMetric === 'best_streak' && !empty($row['period_from']))
                        <small class="sqa-stats__hint" style="margin-left: .5rem;">{{ \Carbon\CarbonImmutable::parse($row['period_from'])->format('d/m/Y') }} — {{ \Carbon\CarbonImmutable::parse($row['period_to'])->format('d/m/Y') }} @if($row['in_progress']) · En curso @endif</small>
                    @elseif($extraMetric === 'unconscious_avg')
                        <small class="sqa-stats__hint" style="margin-left: .5rem;">{{ $row['events'] }} grabaciones ODIN</small>
                    @endif
                    @if($selectedBadge && ($row['id']??null)===$selectedBadge->holder_id) @include('statistics.badge-icon',['badge'=>$selectedBadge]) @endif
                </div>
            @empty
                @if($extraMetric === 'unconscious_avg')
                    <p class="sqa-stats__empty">Ningún jugador alcanza aún el mínimo de 3 operativos con grabaciones ODIN válidas para calcular este promedio.</p>
                @else
                    <p class="sqa-stats__empty">No hay datos verificables con estos filtros.</p>
                @endif
            @endforelse
            <p class="sqa-stats__hint">Inscripciones según ORBAT, no asistencia certificada. Los cálculos de ODIN por proximidad son aproximados; los datos no registrados no cuentan como cero. Criterios de distancia y tiempo sujetos a validación.</p>
        @endif
    </section>
</div>
