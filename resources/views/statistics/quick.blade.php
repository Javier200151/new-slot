<div class="sqa-stats-new">
    <section class="sqa-stats-quick" aria-label="Consultas rápidas">
        <h2>Consultas rápidas</h2>
        <div class="sqa-stats-quick-groups">
            <div><h3>Consultas cruzadas</h3>
                <a href="{{ route('statistics.index',['analysis'=>'companions','period'=>'all']) }}#sqa-advanced-workbench">Compañeros habituales de escuadra</a>
                <a href="{{ route('statistics.index',['analysis'=>'weekdays','period'=>'year']) }}#sqa-advanced-workbench">Días de mayor actividad</a>
                <a href="{{ route('statistics.index',['analysis'=>'activities','period'=>'year']) }}#sqa-advanced-workbench">Actividades más repetidas</a>
                <a href="{{ route('statistics.index',['analysis'=>'metopas','period'=>'year']) }}#sqa-advanced-workbench">Metopas concedidas este año</a>
                <a href="{{ route('statistics.index',['analysis'=>'courses_frequency','domain'=>'courses','period'=>'year']) }}#sqa-advanced-workbench">Cursos del año (incluye 0) en el explorador</a>
                <a href="{{ route('statistics.index',['analysis'=>'odin_player','domain'=>'odin','period'=>'year']) }}#sqa-advanced-workbench">Métricas ODIN personalizadas</a>
            </div>
            <div><h3>Participación</h3>
                <a href="{{ route('statistics.index',['focus'=>'user','group'=>'user','period'=>'year']) }}#sqa-stats-explorer">Más activos del año</a>
                <a href="{{ route('statistics.index',['focus'=>'role','group'=>'role','period'=>'all']) }}#sqa-stats-explorer">Roles más jugados</a>
                @foreach(['late_withdrawals','urgent_withdrawals','withdrawal_rate','current_streak','best_streak'] as $metric)
                    <a href="{{ route('statistics.index',['extra_metric'=>$metric,'period'=>$metric==='late_withdrawals'?'year':'all']) }}#sqa-explorer-metrics">{{ \App\Services\Statistics\MetricCatalog::PLAYER[$metric][0] }}</a>
                @endforeach
            </div>
            <div><h3>Operativos y edición</h3>
                <a href="{{ route('statistics.index',['focus'=>'activity_type','metric'=>'events','group'=>'month','period'=>'year']) }}#sqa-stats-explorer">Eventos por mes</a>
                <a href="{{ route('statistics.index',['focus'=>'editor','metric'=>'missions','group'=>'editor','period'=>'all']) }}#sqa-stats-explorer">Eventos distintos por editor</a>
                @foreach(['addons','maps','campaign_participants','editor_mean'] as $metric)
                    <a href="{{ route('statistics.index',['extra_metric'=>$metric,'period'=>'year']) }}#sqa-explorer-metrics">{{ \App\Services\Statistics\MetricCatalog::GENERAL[$metric] }}</a>
                @endforeach
            </div>
            <div><h3>GIA y formación</h3>
                <a class="sqa-stats-quick--featured" href="{{ route('statistics.index',['extra_metric'=>'courses','period'=>'year']) }}#sqa-explorer-metrics">Todos los cursos impartidos este año (incluye 0)</a>
                @foreach(['courses_month','courses_students','course_mean'] as $metric)
                    <a href="{{ route('statistics.index',['extra_metric'=>$metric,'period'=>'year']) }}#sqa-explorer-metrics">{{ \App\Services\Statistics\MetricCatalog::GENERAL[$metric] }}</a>
                @endforeach
                {{-- El histórico de instrucciones utiliza las asignaciones reales al slot Instructor.
                     No incluye jugadores con cero, conforme a CommunityMetrics::playerRows(). --}}
                <a class="sqa-stats-quick--featured" href="{{ route('statistics.index',['extra_metric'=>'courses_taught','period'=>'all','sort'=>'desc','top'=>100]) }}#sqa-explorer-metrics">Instrucciones impartidas por usuario (histórico, sin ceros)</a>
                <a href="{{ route('statistics.index',['extra_metric'=>'courses_attended','period'=>'year']) }}#sqa-explorer-metrics">{{ \App\Services\Statistics\MetricCatalog::PLAYER['courses_attended'][0] }}</a>
            </div>
            <div><h3>ODIN</h3>
                @foreach(['hours','unconscious_avg','explosion','fall','friendly_hits','at_accuracy','heli_destroyed','recoveries'] as $metric)
                    <a href="{{ route('statistics.index',['extra_metric'=>$metric,'period'=>'all']) }}#sqa-explorer-metrics">{{ \App\Services\Statistics\MetricCatalog::PLAYER[$metric][0] }}</a>
                @endforeach
            </div>
        </div>
    </section>
</div>
