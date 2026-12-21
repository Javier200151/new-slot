{{-- Restricted to the administrative badge editor. The public site never receives GLOBAL evidence. --}}
<div class="sqa-badge-audit">
    <style>
        .sqa-badge-audit { --sqa-audit-line: rgba(148,163,184,.22); --sqa-audit-muted: #9ca9bb; --sqa-audit-surface: rgba(148,163,184,.065); --sqa-audit-accent: #e5a13f; color: inherit; max-width: 100%; }
        .sqa-badge-audit * { box-sizing: border-box; }
        .sqa-badge-audit .audit-toolbar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 14px; padding: 4px 0 16px; }
        .sqa-badge-audit .audit-field { flex: 1 1 270px; max-width: 430px; }
        .sqa-badge-audit .audit-field label { display: block; font-size: .82rem; font-weight: 650; margin-bottom: 7px; }
        .sqa-badge-audit .audit-field select { display: block; width: 100%; padding: 10px 12px; border: 1px solid var(--sqa-audit-line); background: var(--sqa-audit-surface); border-radius: 9px; color: inherit; font: inherit; }
        .sqa-badge-audit .audit-field select { color-scheme: light; }
        .sqa-badge-audit .audit-field option { color: #14191f; background-color: #ffffff; }
        .dark .sqa-badge-audit .audit-field select { color-scheme: dark; }
        .dark .sqa-badge-audit .audit-field option { color: #f3f4f6; background-color: #202124; }
        .sqa-badge-audit .audit-hint { max-width: 380px; font-size: .77rem; color: var(--sqa-audit-muted); margin: 0 0 3px; line-height: 1.5; }
        .sqa-badge-audit .audit-summary { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 10px; margin-bottom: 18px; }
        .sqa-badge-audit .audit-kpi { border: 1px solid var(--sqa-audit-line); background: var(--sqa-audit-surface); border-radius: 12px; padding: 13px 15px; min-width: 0; }
        .sqa-badge-audit .audit-kpi-label { display: block; font-size: .74rem; color: var(--sqa-audit-muted); margin-bottom: 6px; }
        .sqa-badge-audit .audit-kpi-number { display: block; font-size: 1.25rem; line-height: 1.25; font-weight: 750; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
        .sqa-badge-audit .audit-kpi-player { font-size: 1rem; }
        .sqa-badge-audit .audit-note { padding: 11px 14px; border: 1px solid var(--sqa-audit-line); border-radius: 10px; margin-bottom: 14px; font-size: .84rem; line-height: 1.5; }
        .sqa-badge-audit .audit-heading { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px; }
        .sqa-badge-audit .audit-heading h3 { margin: 0; font-size: .95rem; font-weight: 700; }
        .sqa-badge-audit .audit-counter { font-size: .75rem; color: var(--sqa-audit-muted); }
        .sqa-badge-audit .audit-records { display: grid; gap: 8px; }
        .sqa-badge-audit details.audit-record { border: 1px solid var(--sqa-audit-line); border-radius: 11px; overflow: hidden; }
        .sqa-badge-audit details.audit-record[open] { border-color: rgba(229,161,63,.48); }
        .sqa-badge-audit summary.audit-row { list-style: none; cursor: pointer; display: grid; grid-template-columns: minmax(0,1fr) auto 22px; align-items: center; gap: 16px; padding: 13px 15px; }
        .sqa-badge-audit summary.audit-row::-webkit-details-marker { display:none; }
        .sqa-badge-audit summary.audit-row:hover { background: var(--sqa-audit-surface); }
        .sqa-badge-audit .audit-activity { display: block; font-weight: 650; font-size: .87rem; line-height: 1.35; overflow-wrap: anywhere; }
        .sqa-badge-audit .audit-row-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 7px; font-size: .74rem; color: var(--sqa-audit-muted); margin-top: 6px; }
        .sqa-badge-audit .audit-origin { display: inline-flex; align-items: center; border: 1px solid var(--sqa-audit-line); border-radius: 6px; padding: 2px 6px; letter-spacing: .01em; }
        .sqa-badge-audit .audit-score { color: var(--sqa-audit-accent); font-weight: 760; font-size: 1rem; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .sqa-badge-audit .audit-chevron { font-size: 1rem; opacity: .7; transition: transform .18s ease; }
        .sqa-badge-audit details[open] .audit-chevron { transform: rotate(180deg); }
        .sqa-badge-audit .audit-expanded { border-top: 1px solid var(--sqa-audit-line); padding: 14px 15px 16px; background: var(--sqa-audit-surface); }
        .sqa-badge-audit .audit-reason { font-size: .84rem; line-height: 1.55; margin: 0 0 12px; }
        .sqa-badge-audit .audit-meta { display: flex; flex-wrap: wrap; gap: 8px 18px; font-size: .73rem; color: var(--sqa-audit-muted); margin-bottom: 12px; }
        .sqa-badge-audit .audit-meta code { font-size: .72rem; word-break: break-all; }
        .sqa-badge-audit .audit-proof-title { font-size: .77rem; font-weight: 700; margin: 4px 0 8px; }
        .sqa-badge-audit .audit-proof-list { display: grid; gap: 7px; padding: 0; margin: 0; list-style: none; }
        .sqa-badge-audit .audit-proof { display: grid; grid-template-columns: minmax(72px,auto) minmax(0,1fr) auto; align-items: start; gap: 12px; border: 1px solid var(--sqa-audit-line); border-radius: 8px; padding: 10px 12px; font-size: .78rem; line-height: 1.45; }
        .sqa-badge-audit .audit-time { font-variant-numeric: tabular-nums; font-weight: 700; white-space: nowrap; color: var(--sqa-audit-accent); }
        .sqa-badge-audit .audit-proof-value { font-weight: 700; white-space: nowrap; }
        .sqa-badge-audit .audit-no-proof { font-size: .77rem; color: var(--sqa-audit-muted); margin: 0; line-height: 1.5; }
        .sqa-badge-audit .audit-empty { padding: 22px 14px; border: 1px dashed var(--sqa-audit-line); border-radius: 11px; font-size: .82rem; color: var(--sqa-audit-muted); text-align: center; }
        @media (max-width: 640px) {
            .sqa-badge-audit .audit-summary { grid-template-columns: repeat(2,minmax(0,1fr)); }
            .sqa-badge-audit .audit-kpi:first-child { grid-column: 1/-1; }
            .sqa-badge-audit summary.audit-row { gap: 9px; padding: 11px; }
            .sqa-badge-audit .audit-expanded { padding: 12px; }
            .sqa-badge-audit .audit-proof { grid-template-columns: 1fr; gap: 5px; }
        }
        @media (prefers-reduced-motion: reduce) { .sqa-badge-audit .audit-chevron { transition: none; } }
    </style>

    <div class="audit-toolbar">
        <div class="audit-field">
            <label for="badge-audit-user">Jugador para revisar</label>
            @php($auditUsers = $this->auditUsers())
            <select id="badge-audit-user" wire:model.live.number="auditUserId" @disabled(empty($auditUsers))>
                <option value="">{{ empty($auditUsers) ? 'No hay jugadores con datos' : 'Selecciona un jugador' }}</option>
                @foreach($auditUsers as $userId => $nick)
                    <option value="{{ $userId }}">{{ $nick }}</option>
                @endforeach
            </select>
        </div>
        <p class="audit-hint">La auditoría usa las reglas y filtros guardados de esta insignia. Guarda los cambios antes de revisarlos.</p>
    </div>

    @if($this->auditUserId)
        @php($audit = $this->auditReport())
        @if($audit)
            <div class="audit-summary">
                <div class="audit-kpi">
                    <span class="audit-kpi-label">Jugador seleccionado</span>
                    <strong class="audit-kpi-number audit-kpi-player">{{ $audit['label'] }}</strong>
                </div>
                <div class="audit-kpi">
                    <span class="audit-kpi-label">Valor del ranking</span>
                    <strong class="audit-kpi-number">{{ number_format($audit['total'], 2, ',', '.') }}</strong>
                </div>
                <div class="audit-kpi">
                    <span class="audit-kpi-label">Registros / operativos</span>
                    <strong class="audit-kpi-number">{{ $audit['events'] }}</strong>
                </div>
            </div>

            @if($audit['message'])
                <p class="audit-note">{{ $audit['message'] }}</p>
            @endif

            <div class="audit-heading">
                <h3>Actividades que contribuyen</h3>
                <span class="audit-counter">{{ count($audit['entries']) }} mostradas</span>
            </div>
            <div class="audit-records">
                @forelse($audit['entries'] as $entry)
                    <details wire:key="audit-{{ $loop->index }}-{{ $entry['event_id'] }}" class="audit-record">
                        <summary class="audit-row">
                            <span>
                                <span class="audit-activity">{{ $entry['activity'] }}</span>
                                <span class="audit-row-meta">
                                    <time>{{ \Carbon\CarbonImmutable::parse($entry['date'])->format('d/m/Y H:i') }}</time>
                                    <span class="audit-origin">{{ $entry['source'] }}</span>
                                </span>
                            </span>
                            <span class="audit-score">{{ ((float) $entry['value']) > 0 ? '+' : '' }}{{ number_format((float) $entry['value'], 2, ',', '.') }}</span>
                            <span class="audit-chevron" aria-hidden="true">⌄</span>
                        </summary>
                        <div class="audit-expanded">
                            <p class="audit-reason">{{ $entry['reason'] }}</p>
                            <div class="audit-meta">
                                <span>Actividad #{{ $entry['event_id'] }}</span>
                                @if($entry['revision_id'])
                                    <span>Revisión ODIN: <code>{{ $entry['revision_id'] }}</code></span>
                                @endif
                            </div>
                            @if(count($entry['proof']))
                                <h4 class="audit-proof-title">Evidencias registradas</h4>
                                <ol class="audit-proof-list">
                                    @foreach($entry['proof'] as $proof)
                                        <li class="audit-proof">
                                            <span class="audit-time">
                                                @if(isset($proof['t']) && is_numeric($proof['t']))
                                                    {{ sprintf('%02d:%02d', intdiv((int) $proof['t'], 60), (int) $proof['t'] % 60) }}
                                                @else
                                                    Histórico
                                                @endif
                                            </span>
                                            <span>
                                                {{ $proof['detail'] ?? 'Evento registrado' }}
                                                @if(isset($proof['related_user']))
                                                    · {{ $proof['related_nick'] ?? 'Jugador no disponible' }}
                                                @endif
                                            </span>
                                            @if(isset($proof['value']))
                                                <span class="audit-proof-value">{{ $proof['value'] }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ol>
                            @else
                                <p class="audit-no-proof">No hay evidencias individuales por minuto para esta actividad. Si es ODIN, puedes recalcularla desde «Grabaciones» para regenerar el detalle disponible.</p>
                            @endif
                        </div>
                    </details>
                @empty
                    <div class="audit-empty">No hay actividades que aporten puntos con los filtros y criterios guardados.</div>
                @endforelse
            </div>
        @endif
    @endif
</div>
