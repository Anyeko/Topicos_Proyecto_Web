{{-- Detalle de una programación: el personal asignado, el historial de cambios y los movimientos (panel lateral). --}}
@php
    $finished = $programming->isFinished();
    $stateClass = $finished ? 'state-done' : ($programming->isRescheduled() ? 'state-rescheduled' : 'state-planned');
@endphp
<div class="drawer-fields">
    <div class="detail-head">
        <span class="state-pill {{ $stateClass }}">{{ $programming->status_label }}</span>
        <b>{{ $programming->date->translatedFormat('l d/m/Y') }}</b>
    </div>

    <dl class="detail-grid">
        <div><dt>Grupo</dt><dd>{{ $programming->staffGroup?->name ?? '—' }}</dd></div>
        <div><dt>Zona</dt><dd>{{ $programming->zone->name }}</dd></div>
        <div><dt>Turno</dt><dd>{{ $programming->schedule->label }}</dd></div>
        <div><dt>Vehículo</dt><dd>{{ $programming->vehicle->name }} · {{ $programming->vehicle->plate }}</dd></div>
        @if ($programming->notes)
            <div class="wide"><dt>Observaciones</dt><dd>{{ $programming->notes }}</dd></div>
        @endif
        @if ($programming->finished_at)
            <div class="wide"><dt>Finalizada el</dt><dd>{{ $programming->finished_at->format('d/m/Y H:i') }}</dd></div>
        @endif
    </dl>

    <div class="panel-card panel-green">
        <div class="pc-head"><i class="bi bi-people-fill"></i> Personal asignado</div>
        <table class="crew-table">
            <thead><tr><th>Rol</th><th>Nombre</th></tr></thead>
            <tbody>
                <tr>
                    <td><span class="role-badge role-driver"><i class="bi bi-person-badge"></i> Conductor</span></td>
                    <td><span class="avatar avatar-driver"><i class="bi bi-person-fill"></i></span><b>{{ $programming->driver->full_name }}</b> <small>DNI {{ $programming->driver->dni }}</small></td>
                </tr>
                @foreach ($programming->assistants as $assistant)
                    <tr>
                        <td><span class="role-badge role-assistant"><i class="bi bi-people-fill"></i> Ayudante</span></td>
                        <td><span class="avatar avatar-assistant"><i class="bi bi-person-fill"></i></span><b>{{ $assistant->full_name }}</b> <small>DNI {{ $assistant->dni }}</small></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="panel-card panel-blue">
        <div class="pc-head"><i class="bi bi-clock-history"></i> Historial de cambios</div>
        @if ($modifications->isEmpty())
            <p class="pc-empty"><i class="bi bi-info-circle"></i> Esta programación no se ha reprogramado: conserva su turno, vehículo y personal originales.</p>
        @else
            @include('admin.partials.change-history', ['rows' => $modifications])
        @endif
    </div>

    <div class="form-section">Registro de la programación</div>
    <ol class="timeline">
        @foreach ($events as $event)
            <li>
                <div class="tl-head">
                    <b>{{ $event->action_label }}{{ $event->action === 'creada' ? ' (' . mb_strtolower($event->origin_label) . ')' : '' }}</b>
                    <small>{{ $event->created_at->format('d/m/Y H:i') }}{{ $event->user ? ' · ' . $event->user->name : '' }}</small>
                </div>
                @if ($event->changes)
                    <ul>
                        @foreach ($event->changes as $item)
                            <li><span>{{ $item['label'] }}:</span> <b>{{ $item['to'] }}</b></li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ol>
</div>
<div class="drawer-footer">
    <button type="button" class="btn btn-danger" data-bs-dismiss="offcanvas"><i class="bi bi-x-lg me-1"></i>Cerrar</button>
</div>
