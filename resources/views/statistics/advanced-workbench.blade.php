<section id="sqa-advanced-workbench" class="sqa-advanced" aria-label="Análisis cruzado de estadísticas">
    <div class="sqa-advanced__heading">
        <span class="sqa-stats__kicker">CONSULTAS COMBINABLES · EXPLORADOR</span>
        <h2>Cruzar jugadores, actividades y periodos</h2>
        <p>Selecciona qué analizar y añade filtros. Las insignias y sus rankings no se ven afectados.</p>
    </div>
    <form method="GET" action="{{ route('statistics.index') }}#sqa-advanced-workbench" class="sqa-advanced__form" id="sqa-advanced-form">
        <input type="hidden" name="chart" value="{{ $chart }}">
        <div class="sqa-advanced__field sqa-advanced__wide">
            <span class="sqa-stats__step">PASO 1 · TEMA Y CONSULTA</span>
            <label for="adv-domain">Primero, selecciona una categoría</label>
            <select id="adv-domain" name="domain">
                <option value="players">Jugadores y escuadras</option>
                <option value="events">Operativos y actividades</option>
                <option value="courses">Cursos y formación</option>
                <option value="maps">Mapas</option>
                <option value="addons">Addons</option>
                <option value="metopas">Metopas</option>
                <option value="odin">ODIN</option>
            </select>
            <label for="adv-user">Jugador principal (si corresponde)</label>
            <select id="adv-user" name="user"><option value="">Cualquiera</option>
                @foreach($members as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['user']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
            <label for="adv-analysis">Después, elige qué quieres descubrir</label>
            <select id="adv-analysis" name="analysis">
                @php($domainMap = ['participants'=>'players','weekdays'=>'players','companions'=>'players','shared_squads'=>'players','event_list'=>'players,events','event_players'=>'players,events','activities'=>'players,events,courses,addons','maps_players'=>'players,maps','metopas'=>'players,metopas','courses_frequency'=>'players,courses','maps_frequency'=>'players,maps','addons_frequency'=>'addons','odin_player'=>'players,odin'])
                @foreach($analyses as $key => $label)
                    <option value="{{ $key }}" data-domains="{{ $domainMap[$key] ?? 'players' }}" @selected($advancedFilters['analysis']===$key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="sqa-advanced__subheading sqa-advanced__wide"><span class="sqa-stats__step">PASO 2 · FILTROS COMBINABLES</span></div>
        <div class="sqa-advanced__field" data-advanced-compare>
            <label for="adv-other">Segundo jugador / compañero</label>
            <select id="adv-other" name="other_user"><option value="">Cualquiera</option>
                @foreach($members as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['other_user']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-activity">Actividad o curso concreto</label>
            <select id="adv-activity" name="activity"><option value="">Cualquiera</option>
                @foreach($activities as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['activity']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-odin-metric">Métrica ODIN</label>
            <select id="adv-odin-metric" name="odin_metric">
                @foreach($odinMetrics as $id=>$name)
                    <option value="{{ $id }}" @selected($advancedFilters['odin_metric']===$id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-squad">Escuadra</label>
            <select id="adv-squad" name="squad"><option value="">Todas</option>
                @foreach($squadChoices as $name)<option value="{{ $name }}" @selected($advancedFilters['squad']===$name)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-metopa">Metopa concreta</label>
            <select id="adv-metopa" name="metopa"><option value="">Todas</option>
                @foreach($metopaChoices as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['metopa']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-event">Operativo / evento específico</label>
            <select id="adv-event" name="event"><option value="">Todos</option>
                @foreach($eventsChoices as $ev)
                    <option value="{{ $ev->id }}" @selected($advancedFilters['event']===(int)$ev->id)>{{ substr((string)$ev->date,0,10) }} · {{ $ev->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-weekday">Día de la semana</label>
            <select id="adv-weekday" name="weekday"><option value="">Todos</option>
                @foreach([1=>'Lunes',2=>'Martes',3=>'Miércoles',4=>'Jueves',5=>'Viernes',6=>'Sábado',7=>'Domingo'] as $day=>$name)
                    <option value="{{ $day }}" @selected($advancedFilters['weekday']===$day)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-role">Rol / tipo de slot</label>
            <select id="adv-role" name="role"><option value="">Todos</option>
                @foreach($roles as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['role']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-type">Tipo de actividad</label>
            <select id="adv-type" name="activity_type"><option value="">Todos</option>
                @foreach($activityTypes as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['activity_type']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-map">Mapa</label>
            <select id="adv-map" name="map"><option value="">Todos</option>
                @foreach($maps as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['map']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-addon">Addon utilizado</label>
            <select id="adv-addon" name="addon"><option value="">Todos</option>
                @foreach($addons as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['addon']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field sqa-addon-options" data-addon-options-advanced>
            <span class="sqa-addon-options__title">Opciones de addons</span>
            <input type="hidden" name="addons_active_only" value="0">
            <label class="sqa-addon-option" for="adv-addons-active"><input id="adv-addons-active" type="checkbox" name="addons_active_only" value="1" @checked($advancedFilters['addons_active_only'])> Solo addons activos</label>
            <input type="hidden" name="addons_include_unused" value="0">
            <label class="sqa-addon-option" for="adv-addons-unused"><input id="adv-addons-unused" type="checkbox" name="addons_include_unused" value="1" @checked($advancedFilters['addons_include_unused'])> Incluir addons sin uso</label>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-campaign">Campaña</label>
            <select id="adv-campaign" name="campaign"><option value="">Todas</option>
                @foreach($campaigns as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['campaign']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-platform">Plataforma</label>
            <select id="adv-platform" name="platform"><option value="">Todas</option>
                @foreach($platforms as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['platform']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-editor">Editor</label>
            <select id="adv-editor" name="editor"><option value="">Todos</option>
                @foreach($members as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['editor']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__subheading sqa-advanced__wide"><span class="sqa-stats__step">PASO 3 · PERIODO</span></div>
        <div class="sqa-advanced__field">
            <label for="adv-period">Intervalo</label>
            <select id="adv-period" name="period">
                @foreach($periodOptions as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['period']===$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-from">Desde (periodo personalizado)</label>
            <input id="adv-from" name="from" type="date" value="{{ $advancedFilters['from'] }}">
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-to">Hasta (periodo personalizado)</label>
            <input id="adv-to" name="to" type="date" value="{{ $advancedFilters['to'] }}">
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-compare-period">Comparar con otro periodo (opcional)</label>
            <select id="adv-compare-period" name="compare_period"><option value="">Sin comparación</option>
                @foreach($periodOptions as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['compare_period']===$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-status">Estado del jugador</label>
            <select id="adv-status" name="status"><option value="">Todos</option>
                @foreach($statuses as $id=>$name)<option value="{{ $id }}" @selected($advancedFilters['status']===(int)$id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-top">Máximo de resultados</label>
            <select id="adv-top" name="top">
                @foreach([5,10,20,50,100] as $n)<option value="{{ $n }}" @selected($advancedFilters['top']===$n)>Top {{ $n }}</option>@endforeach
            </select>
        </div>
        <div class="sqa-advanced__field">
            <label for="adv-sort">Orden</label>
            <select id="adv-sort" name="sort">
                <option value="desc" @selected($advancedFilters['sort']==='desc')>Mayor primero</option>
                <option value="asc" @selected($advancedFilters['sort']==='asc')>Menor primero</option>
            </select>
        </div>
        <div class="sqa-advanced__actions sqa-advanced__wide">
            <button type="submit">Generar consulta</button>
            <a href="{{ route('statistics.index') }}#sqa-advanced-workbench">Restablecer</a>
        </div>
    </form>
    <div class="sqa-advanced__results" id="sqa-chart-panel" data-sqa-chart-panel>
        <div class="sqa-advanced__results-head">
            <div><span class="sqa-stats__step">PASO 4 · RESULTADOS Y GRÁFICOS</span>
                <h3>{{ $analyses[$advancedFilters['analysis']] }}</h3>
                <p>{{ $advancedNote }}</p>
            </div>
            <span class="sqa-stats__pill">{{ count($advancedRows) }} resultados</span>
        </div>
        <div class="sqa-advanced__toolbar">
            <label for="adv-chart">Visualización</label>
            <select id="adv-chart" data-sqa-chart-select aria-label="Tipo de gráfico">
                @foreach(['table'=>'Tabla','horizontal'=>'Barras horizontales','bar'=>'Barras verticales','pie'=>'Pastel','doughnut'=>'Dona','line'=>'Líneas','scatter'=>'Puntos','area'=>'Áreas'] as $kind=>$label)
                    <option value="{{ $kind }}" @selected($chart===$kind)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="button" data-sqa-csv>Exportar CSV</button>
            <button type="button" data-sqa-png>Descargar PNG</button>
        </div>
        <script type="application/json" id="sqa-chart-dataset" data-sqa-chart-dataset>@json($advancedRows)</script>
        <div class="sqa-advanced__canvas" data-sqa-canvas-wrap>
            <canvas id="sqa-chart-canvas" data-sqa-chart-canvas width="900" height="470" aria-label="Gráfico de resultados" role="img"></canvas>
            <p class="sqa-stats__hint" data-sqa-chart-note>Selecciona tabla para consultar todos los valores. Los gráficos circulares muestran hasta 16 categorías; puedes exportar todos los resultados en CSV.</p>
        </div>
        <div class="sqa-advanced__table" data-sqa-table>
            <table><thead><tr><th>Concepto</th><th>{{ $periodOptions[$advancedFilters['period']] }}</th>@if($advancedFilters['compare_period'] && $advancedFilters['compare_period'] !== $advancedFilters['period'])<th>{{ $periodOptions[$advancedFilters['compare_period']] }}</th>@endif</tr></thead><tbody>
                @forelse($advancedRows as $r)
                    <tr><td>@if($r['url'])<a href="{{ $r['url'] }}">{{ $r['label'] }}</a>@else{{ $r['label'] }}@endif</td><td>{{ number_format($r['total'], $advancedFilters['analysis']==='odin_player'?2:0, ',', '.') }}</td>@if(array_key_exists('compare_total',$r))<td>{{ number_format($r['compare_total'], $advancedFilters['analysis']==='odin_player'?2:0, ',', '.') }}</td>@endif</tr>
                @empty
                    <tr><td colspan="3">No hay datos verificables con estos filtros.</td></tr>
                @endforelse
            </tbody></table>
        </div>
    </div>
</section>
