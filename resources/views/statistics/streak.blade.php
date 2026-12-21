@php
    $streakMetrics = app(\App\Services\Statistics\CommunityMetrics::class);
    $currentRun = collect($streakMetrics->playerRows('current_streak',['period'=>'all','user'=>$user->id]))->first()['total'] ?? 0;
    $bestRun = collect($streakMetrics->playerRows('best_streak',['period'=>'all','user'=>$user->id]))->first()['total'] ?? 0;
@endphp
<div class="sqa-stats__card sqa-streak-card"><span>Racha actual · semanas con pleno</span><strong>{{ (int)$currentRun }}</strong><small>Récord: {{ (int)$bestRun }} semanas con pleno</small></div>
