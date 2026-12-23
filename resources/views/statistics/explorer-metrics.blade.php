<div class="sqa-stats-new">
    <section id="sqa-explorer-metrics" class="sqa-stats-quick">
        <h2>Explorador · métricas especializadas</h2>
        <form class="sqa-extra-filters" method="GET" action="{{ route('statistics.index') }}#sqa-explorer-metrics">
            <input type="hidden" name="chart" value="{{ $chart }}">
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
                <label>Orden<select name="sort"><option value="desc" @selected($filters['sort']==='desc')>Mayor primero</option><option value="asc" @selected($filters['sort']==='asc')>Menor primero</option></select></label>
            <div class="sqa-addon-options sqa-addon-options--special" data-addon-options-extra>
                <input type="hidden" name="addons_active_only" value="0">
                <label class="sqa-addon-option"><input type="checkbox" name="addons_active_only" value="1" @checked((bool)($addonOptions['active_only'] ?? true))> Solo addons activos</label>
                <input type="hidden" name="addons_include_unused" value="0">
                <label class="sqa-addon-option"><input type="checkbox" name="addons_include_unused" value="1" @checked((bool)($addonOptions['include_unused'] ?? false))> Incluir addons sin uso</label>
            </div>
            @if(!in_array($extraMetric, ['courses', 'courses_taught'], true))
            <label>Resultados<select name="top">@foreach([5,10,20,50,100] as $n)<option value="{{ $n }}" @selected($filters['top']===$n)>{{ $n }}</option>@endforeach</select></label>
            @endif
            <button type="submit">Consultar</button>
        </form>
        @if($extraMetric)
            <div class="sqa-advanced__results" data-sqa-chart-panel>
                <div class="sqa-advanced__toolbar">
                    <label>Visualización</label>
                    <select data-sqa-chart-select aria-label="Tipo de gráfico de métrica especializada">
                        @foreach(['table'=>'Tabla','horizontal'=>'Barras horizontales','bar'=>'Barras verticales','pie'=>'Pastel','doughnut'=>'Dona','line'=>'Líneas','scatter'=>'Puntos','area'=>'Áreas'] as $kind=>$label)
                            <option value="{{ $kind }}" @selected($chart===$kind)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="button" data-sqa-csv>Exportar CSV</button>
                    <button type="button" data-sqa-png>Descargar PNG</button>
                </div>
                <script type="application/json" data-sqa-chart-dataset>@json($extraRows)</script>
                <div class="sqa-advanced__canvas" data-sqa-canvas-wrap>
                    <canvas data-sqa-chart-canvas width="900" height="470" aria-label="Gráfico de métrica especializada" role="img"></canvas>
                    <p class="sqa-stats__hint" data-sqa-chart-note></p>
                </div>
                <div data-sqa-table>
            @if($extraMetric === 'courses_taught')
                <p class="sqa-stats__hint">Número de eventos en los que cada usuario ha ocupado un slot Instructor. Se cuenta una vez por evento, independientemente de que sea curso, práctica u operación. Se excluyen usuarios sin instrucciones registradas.</p>
            @endif
            @if($extraMetric === 'courses')
                <p class="sqa-stats__hint">Ediciones finalizadas de cada actividad tipo CURSO en el periodo elegido. Se incluyen actividades sin ediciones (0). No se cuentan cursos cancelados ni eventos futuros.</p>
            @endif
            <h3>{{ \App\Services\Statistics\MetricCatalog::PLAYER[$extraMetric][0] ?? \App\Services\Statistics\MetricCatalog::GENERAL[$extraMetric] ?? '' }}</h3>
            @forelse($extraRows as $row)
                <div class="sqa-badge-ranking-row"><span>{{ $loop->iteration }}.</span>
                    @if($row['url'])<a href="{{ $row['url'] }}">{{ $row['label'] }}</a>@else<span>{{ $row['label'] }}</span>@endif
                    <strong>{{ $extraMetric === 'courses' ? number_format($row['total'],0,',','.') : rtrim(rtrim(number_format($row['total'],2,',','.'),'0'),',') }} {{ \App\Services\Statistics\MetricCatalog::PLAYER[$extraMetric][1] ?? '' }}</strong>
                    @if($extraMetric === 'best_streak' && !empty($row['period_from']))
                        <small class="sqa-stats__hint" style="margin-left: .5rem;">{{ \Carbon\CarbonImmutable::parse($row['period_from'])->format('d/m/Y') }} — {{ \Carbon\CarbonImmutable::parse($row['period_to'])->format('d/m/Y') }} @if($row['in_progress']) · En curso @endif</small>
                    @elseif($extraMetric === 'unconscious_avg')
                        <small class="sqa-stats__hint" style="margin-left: .5rem;">{{ $row['events'] }} grabaciones ODIN</small>
                    @endif
                </div>
            @empty
                @if($extraMetric === 'unconscious_avg')
                    <p class="sqa-stats__empty">Ningún jugador alcanza aún el mínimo de 3 operativos con grabaciones ODIN válidas para calcular este promedio.</p>
                @else
                    <p class="sqa-stats__empty">No hay datos verificables con estos filtros.</p>
                @endif
            @endforelse
            <p class="sqa-stats__hint">Inscripciones según ORBAT, no asistencia certificada. Los cálculos de ODIN por proximidad son aproximados; los datos no registrados no cuentan como cero. Criterios de distancia y tiempo sujetos a validación.</p>
                </div>
            </div>
        @endif
    </section>
</div>
