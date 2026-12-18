@php
    $profileBadges = app(\App\Services\Statistics\BadgeService::class)->forProfile($user, auth()->user());
@endphp
@if(count($profileBadges))
    <span class="sqa-profile-badges" aria-label="Insignias estadísticas">
        @foreach($profileBadges as $badge)
            <button type="button" class="sqa-profile-badge-button" data-stat-badge-open="sqa-badge-{{ $user->id }}-{{ $badge->id }}" aria-label="{{ $badge->name }}" title="{{ $badge->name }}">
                @include('statistics.badge-icon',['badge'=>$badge])
            </button>
            <dialog class="sqa-stat-badge-dialog" id="sqa-badge-{{ $user->id }}-{{ $badge->id }}" aria-labelledby="sqa-badge-title-{{ $user->id }}-{{ $badge->id }}">
                @include('statistics.badge-icon',['badge'=>$badge])
                <h3 id="sqa-badge-title-{{ $user->id }}-{{ $badge->id }}">{{ $badge->name }}</h3>
                <p>{{ $badge->description }}</p>
                <p>Récord histórico: <strong>{{ number_format($badge->holder_value,2,',','.') }} {{ \App\Services\Statistics\MetricCatalog::PLAYER[$badge->metric][1] ?? '' }}</strong></p>
                @if(\App\Models\StatisticsSetting::current()->canView(auth()->user()) && ($badge->show_public || auth()->user()?->hasRole('admin')))
                    <a href="{{ route('statistics.index',['badge'=>$badge->id,'period'=>'all']) }}#sqa-extra-result">Ver ranking completo</a>
                @endif
                <form method="dialog"><button type="submit">Cerrar</button></form>
            </dialog>
        @endforeach
    </span>
@endif
