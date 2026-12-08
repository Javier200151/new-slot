@php
    $odinLinks = app(\App\Services\Odin\OdinRecordingLinks::class);
    $odinRow = $odinLinks->allowed() && $activity
        ? (isset($odinEvent) ? $odinLinks->forEvent($odinEvent)->first() : $odinLinks->forActivity((int) $activity->id)->first())
        : null;
@endphp
@if($odinRow)
    <a href="{{ \App\Services\Odin\OdinRecordingLinks::url($odinRow) }}" class="{{ $odinLinkClass ?? 'event-detail__ocap-link' }}" title="Ver grabación ODIN" aria-label="Ver grabación ODIN de {{ $activity->name }}">ODIN ↗</a>
@elseif($odinLinks->showsTag($activity))
    <a href="{{ route('odin.index') }}" @class([$odinLinkClass ?? 'event-detail__ocap-link', 'odin-tag--empty', 'is-enabled' => $activity->odin_enabled]) title="Abrir ODIN (sin grabación disponible)" aria-label="Abrir ODIN, sin grabación disponible para {{ $activity->name }}">ODIN</a>
@endif
