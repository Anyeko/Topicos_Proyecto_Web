{{--
    Detalle de un cambio (panel lateral): valor anterior y nuevo, tipo, quién lo hizo, cuándo, la programación afectada y el
    motivo. Si vino de un cambio masivo, también el lote. Variables: $change y $revertible (si se guardó con lo necesario para
    revertirlo).
--}}
@php
    $item = $change->item;
    $programming = $change->programming;
    $batch = $change->batch;
    $type = $change->type ?? 'other';
    $finished = $programming?->isFinished();
@endphp
<div class="drawer-fields">
    <div class="cd-hero">
        <div>
            <span class="cd-kicker">Cambio #{{ $change->id }}</span>
            <h3>Cambio de {{ mb_strtolower($change->type_label) }}</h3>
            <small><i class="bi bi-calendar3"></i> {{ $change->created_at->format('d/m/Y H:i') }}</small>
        </div>
        <span class="change-badge change-{{ $type }}"><i class="bi bi-arrow-left-right"></i> {{ $change->type_label }}</span>
    </div>

    <div class="cd-compare">
        <div class="cd-side cd-before"><span>Valor anterior</span><b>{{ $item['from'] ?? '—' }}</b></div>
        <div class="cd-arrow"><i class="bi bi-arrow-right"></i></div>
        <div class="cd-side cd-after"><span>Valor nuevo</span><b>{{ $item['to'] ?? '—' }}</b></div>
    </div>

    <dl class="detail-grid">
        <div>
            <dt>Realizado por</dt>
            <dd>{{ $change->user?->name ?? '—' }}@if ($change->user?->email) <br><small>{{ $change->user->email }}</small>@endif</dd>
        </div>
        <div>
            <dt>Origen</dt>
            <dd>
                <span class="origin-badge origin-{{ $batch ? 'mass' : 'single' }}">{{ $batch ? 'Masivo' : 'Individual' }}</span>
                @if ($batch) <small>· cambio masivo #{{ $batch->id }}</small> @endif
            </dd>
        </div>
        <div class="wide">
            <dt>Programación afectada</dt>
            <dd>
                @if ($programming)
                    #{{ $programming->id }} · {{ mb_strtolower($programming->date->translatedFormat('l')) }} {{ $programming->date->format('d/m/Y') }}
                    · {{ $programming->zone->name }} · turno {{ $programming->schedule->name }}
                    <br><small>Hoy: {{ $programming->status_label }}@if ($programming->staffGroup) · grupo {{ $programming->staffGroup->name }}@endif</small>
                @else
                    —
                @endif
            </dd>
        </div>
        <div class="wide">
            <dt>Motivo</dt>
            <dd>
                @if (! empty($item['reason'])) <b>{{ $item['reason'] }}</b> @endif
                @if (! empty($item['description'])) <div>{{ $item['description'] }}</div> @endif
                @if (empty($item['reason']) && empty($item['description'])) — @endif
            </dd>
        </div>
    </dl>

    @if ($batch)
        <div class="mc-batch">
            <div class="mc-batch-head"><i class="bi bi-layers"></i> Cambio masivo #{{ $batch->id }}</div>
            <dl>
                <div><dt>Se reemplazó</dt><dd>{{ $batch->old_label }} <i class="bi bi-arrow-right"></i> <b>{{ $batch->new_label }}</b></dd></div>
                <div><dt>Período</dt><dd>{{ $batch->date_from->format('d/m/Y') }} – {{ $batch->date_to->format('d/m/Y') }}</dd></div>
                <div><dt>Ámbito</dt><dd>{{ $batch->zones_label }}</dd></div>
                <div><dt>Resultado</dt><dd>{{ $batch->affected }} {{ $batch->affected === 1 ? 'programación modificada' : 'programaciones modificadas' }}@if ($batch->skipped) · {{ $batch->skipped }} omitidas @endif</dd></div>
                <div><dt>Aplicado por</dt><dd>{{ $batch->user?->name ?? '—' }} · {{ $batch->created_at->format('d/m/Y H:i') }}</dd></div>
            </dl>
            <button type="button" class="btn btn-ghost btn-sm" id="btnRevertBatch" data-url="{{ route('admin.changes.batch.destroy', $batch) }}" data-token="{{ csrf_token() }}">
                <i class="bi bi-arrow-counterclockwise me-1"></i>Revertir todo el cambio masivo
            </button>
        </div>
    @endif

    @if ($finished)
        <p class="dd-note"><i class="bi bi-info-circle-fill"></i> La programación ya está finalizada: este cambio ya no se puede eliminar.</p>
    @elseif (! $revertible)
        <p class="dd-note"><i class="bi bi-info-circle-fill"></i> Este cambio se registró antes de que se pudieran revertir, así que no se puede eliminar. Si hace falta, corrija la programación con «Modificar».</p>
    @endif
</div>
<div class="drawer-footer">
    <button type="button" class="btn btn-ghost me-auto" data-bs-dismiss="offcanvas"><i class="bi bi-x-lg me-1"></i>Cerrar</button>
    @if (! $finished && $revertible)
        <form action="{{ route('admin.changes.destroy', $change) }}" method="POST" class="frmRevert d-inline">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger"><i class="bi bi-trash3 me-1"></i>Eliminar cambio</button>
        </form>
    @endif
</div>
