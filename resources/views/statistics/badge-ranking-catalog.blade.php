<section id="sqa-badges" class="sqa-stats-medals" aria-label="Insignias y rankings">
    <div class="sqa-stats-medals__head">
        <div><span class="sqa-stats__kicker">RECONOCIMIENTOS</span><h2>Insignias y rankings</h2>
            <p>Las insignias son reconocimientos independientes del explorador. Cada medalla conserva sus criterios guardados.</p></div>
    </div>
    <div class="sqa-badge-catalog">
        @foreach($badges as $badge)
            <a class="sqa-badge-link @if($selectedBadge?->id === $badge->id) is-selected @endif"
               href="{{ route('statistics.index', ['badge' => $badge->id]) }}#sqa-badge-ranking"
               aria-current="{{ $selectedBadge?->id === $badge->id ? 'true' : 'false' }}">
                @include('statistics.badge-icon', ['badge' => $badge])
                <span><strong>{{ $badge->name }}</strong><small>{{ $badge->holder?->nick ?? 'Sin adjudicar' }}</small></span>
            </a>
        @endforeach
    </div>
    @if($selectedBadge)
        <div id="sqa-badge-ranking" class="sqa-stats-medals__ranking">
            <h3>{{ $selectedBadge->name }} · Top 10</h3>
            <p>{{ $selectedBadge->description }}</p>
            <p class="sqa-stats__hint">Poseedor histórico: {{ $selectedBadge->holder?->nick ?? 'Sin adjudicar' }}. La posición se calcula con los filtros y requisitos propios de esta insignia.</p>
            @forelse($badgeRows as $row)
                @php($isMe = auth()->id() !== null && (int)($row['id'] ?? 0) === (int)auth()->id())
                <div class="sqa-badge-ranking-row @if($isMe) is-me @endif">
                    <span class="sqa-badge-ranking-row__rank">{{ $loop->iteration }}.</span>
                    @if(!empty($row['url']))<a href="{{ $row['url'] }}">{{ $row['label'] }}</a>@else<span>{{ $row['label'] }}</span>@endif
                    @if($isMe)<small>(Tú)</small>@endif
                    <strong>{{ number_format($row['total'],2,',','.') }} {{ \App\Services\Statistics\MetricCatalog::PLAYER[$selectedBadge->metric][1] ?? '' }}</strong>
                </div>
            @empty
                <p class="sqa-stats__empty">Todavía no hay jugadores clasificados.</p>
            @endforelse
            @if($personalBadgeRow)
                <div class="sqa-stats-medals__separator" aria-hidden="true">···</div>
                <div class="sqa-badge-ranking-row is-me">
                    <span class="sqa-badge-ranking-row__rank">{{ $personalBadgeRow['rank'] ? $personalBadgeRow['rank'].'.' : '—' }}</span>
                    <span>{{ auth()->user()?->nick ?? 'Tú' }} <small>(Tú)</small></span>
                    <strong>{{ $personalBadgeRow['rank'] ? number_format($personalBadgeRow['total'],2,',','.') . ' ' . (\App\Services\Statistics\MetricCatalog::PLAYER[$selectedBadge->metric][1] ?? '') : 'Sin clasificar' }}</strong>
                </div>
            @endif
        </div>
    @endif
</section>
