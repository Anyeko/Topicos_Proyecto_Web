{{-- Detalle de una programación y su historial de cambios (se muestra en el panel lateral). --}}
@php
    $finished = $programming->isFinished();
@endphp
<div class="drawer-fields">
    <div class="detail-head">
        <span class="state-pill {{ $finished ? 'state-done' : 'state-planned' }}">{{ $programming->status_label }}</span>
        <b>{{ $programming->date->translatedFormat('l d/m/Y') }}</b>
    </div>

    <dl class="detail-grid">
        <div><dt>Grupo</dt><dd>{{ $programming->staffGroup?->name ?? '—' }}</dd></div>
        <div><dt>Zona</dt><dd>{{ $programming->zone->name }}</dd></div>
        <div><dt>Turno</dt><dd>{{ $programming->schedule->label }}</dd></div>
        <div><dt>Vehículo</dt><dd>{{ $programming->vehicle->name }} · {{ $programming->vehicle->plate }}</dd></div>
        <div class="wide"><dt>Conductor</dt><dd>{{ $programming->driver->full_name }} <small>DNI {{ $programming->driver->dni }}</small></dd></div>
        <div class="wide">
            <dt>Ayudantes</dt>
            <dd>
                @forelse ($programming->assistants as $assistant)
                    <div>{{ $assistant->full_name }} <small>DNI {{ $assistant->dni }}</small></div>
                @empty
                    —
                @endforelse
            </dd>
        </div>
        @if ($programming->notes)
            <div class="wide"><dt>Observaciones</dt><dd>{{ $programming->notes }}</dd></div>
        @endif
        @if ($programming->finished_at)
            <div class="wide"><dt>Finalizada el</dt><dd>{{ $programming->finished_at->format('d/m/Y H:i') }}</dd></div>
        @endif
    </dl>

    <div class="form-section">Historial de cambios</div>
    @if ($programming->changes->isEmpty())
        <p class="form-text">Esta programación no tiene movimientos registrados.</p>
    @else
        <ol class="timeline">
            @foreach ($programming->changes as $change)
                <li>
                    <div class="tl-head">
                        <b>{{ $change->action_label }}</b>
                        <small>{{ $change->created_at->format('d/m/Y H:i') }}{{ $change->user ? ' · ' . $change->user->name : '' }}</small>
                    </div>
                    @if ($change->changes)
                        <ul>
                            @foreach ($change->changes as $item)
                                <li>
                                    <span>{{ $item['label'] }}:</span>
                                    @if ($item['from'] !== null)
                                        <s>{{ $item['from'] }}</s> → <b>{{ $item['to'] }}</b>
                                    @else
                                        <b>{{ $item['to'] }}</b>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
<div class="drawer-footer">
    <button type="button" class="btn btn-primary" data-bs-dismiss="offcanvas">Cerrar</button>
</div>
