{{-- Detalle de un grupo de personal: sus datos y el historial de cambios de sus programaciones (panel lateral). --}}
<div class="drawer-fields">
    <div class="detail-head">
        <span class="status {{ $group->status ? 'status-on' : 'status-bad' }}">{{ $group->status ? 'Activo' : 'Inactivo' }}</span>
        <b>{{ $group->name }}</b>
    </div>

    <dl class="detail-grid">
        <div><dt>Zona</dt><dd>{{ $group->zone->name }}</dd></div>
        <div><dt>Turno</dt><dd>{{ $group->schedule->label }}</dd></div>
        <div><dt>Vehículo</dt><dd>{{ $group->vehicle->name }} · {{ $group->vehicle->plate }} <small>(capacidad {{ $group->vehicle->occupant_capacity }})</small></dd></div>
        <div><dt>Días de trabajo</dt><dd>{{ $group->days_full_label }}</dd></div>
        <div class="wide"><dt>Conductor</dt><dd>{{ $group->driver?->full_name ?? '—' }}</dd></div>
        <div class="wide">
            <dt>Ayudantes</dt>
            <dd>
                @forelse ($group->assistants as $assistant)
                    <div>{{ $assistant->full_name }}</div>
                @empty
                    —
                @endforelse
            </dd>
        </div>
    </dl>

    <div class="form-section">Programaciones de este grupo</div>
    <div class="stat-grid">
        <div class="stat"><b>{{ $stats['total'] }}</b><span>En total</span></div>
        <div class="stat stat-planned"><b>{{ $stats['scheduled'] }}</b><span>Programadas</span></div>
        <div class="stat stat-rescheduled"><b>{{ $stats['rescheduled'] }}</b><span>Reprogramadas</span></div>
        <div class="stat stat-done"><b>{{ $stats['finished'] }}</b><span>Finalizadas</span></div>
        <div class="stat"><b>{{ $stats['individual'] }}</b><span>Generadas de forma individual</span></div>
        <div class="stat"><b>{{ $stats['mass'] }}</b><span>Generadas de forma masiva</span></div>
    </div>

    <div class="panel-card panel-blue">
        <div class="pc-head"><i class="bi bi-clock-history"></i> Historial de cambios</div>
        @if ($history->isEmpty())
            <p class="pc-empty"><i class="bi bi-info-circle"></i> Todavía no se cambió el turno, el vehículo ni el personal de ninguna programación de este grupo.</p>
        @else
            @include('admin.partials.change-history', ['rows' => $history, 'withGroup' => true])
            @if ($history->count() >= 100)
                <p class="pc-empty">Se muestran los últimos cambios registrados.</p>
            @endif
        @endif
    </div>
</div>
<div class="drawer-footer">
    <button type="button" class="btn btn-danger" data-bs-dismiss="offcanvas"><i class="bi bi-x-lg me-1"></i>Cerrar</button>
</div>
