{{--
    Cambio masivo: el mismo cambio (turno, conductor, ayudante o vehículo) en todas las programaciones pendientes de un rango de
    fechas y, si se eligen, de ciertas zonas. Dos pasos en el mismo panel: los datos y el resumen que se confirma.
    Variables: $zones, $schedules, $vehicles, $drivers, $assistants y $reasons (motivos activos). El JS está en
    admin.changes.partials.mass-scripts.
--}}
@php
    $data = [
        'schedules' => $schedules->map(fn ($schedule) => ['id' => $schedule->id, 'label' => $schedule->label])->values(),
        'vehicles' => $vehicles->map(fn ($vehicle) => ['id' => $vehicle->id, 'label' => "{$vehicle->name} - {$vehicle->plate}"])->values(),
        'drivers' => $drivers->map(fn ($person) => ['id' => $person->id, 'name' => $person->full_name, 'dni' => $person->dni])->values(),
        'assistants' => $assistants->map(fn ($person) => ['id' => $person->id, 'name' => $person->full_name, 'dni' => $person->dni])->values(),
    ];
@endphp
{!! Form::open(['route' => 'admin.changes.store', 'method' => 'post', 'autocomplete' => 'off', 'id' => 'massChangeForm',
    'data-validate-url' => route('admin.changes.validate')]) !!}

{{-- Paso 1: qué se cambia --}}
<div class="drawer-fields" id="mcStepForm">
    <div class="form-section">Período y alcance</div>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label is-required" for="mcFrom">Fecha de inicio</label>
            <input type="date" id="mcFrom" name="date_from" class="form-control" value="{{ now()->toDateString() }}">
        </div>
        <div class="col-md-6">
            <label class="form-label is-required" for="mcTo">Fecha de fin</label>
            <input type="date" id="mcTo" name="date_to" class="form-control" value="{{ now()->addDays(14)->toDateString() }}">
        </div>
    </div>

    <label class="form-label mt-3">Zonas <small class="text-muted">(opcional)</small></label>
    <div class="zone-picker">
        <div class="zp-bar">
            <input type="search" id="mcZoneSearch" class="form-control" placeholder="Buscar zona" aria-label="Buscar zona">
            <button type="button" class="btn btn-ghost btn-sm" id="mcZoneClear">Quitar selección</button>
        </div>
        <div class="zp-list" id="mcZones" data-error-after=".zone-picker">
            @forelse ($zones as $zone)
                <label class="zchip"><input type="checkbox" name="zones[]" value="{{ $zone->id }}"><span>{{ $zone->name }}</span></label>
            @empty
                <span class="zp-empty">No hay zonas registradas.</span>
            @endforelse
        </div>
        <small class="zp-hint" id="mcZonesHint">Sin elegir ninguna, el cambio se aplica a todas las zonas.</small>
    </div>

    <div class="form-section">Qué se cambia</div>
    <div class="seg-radio" id="mcTypes">
        <label><input type="radio" name="type" value="schedule" checked><span><i class="bi bi-clock"></i> Turno</span></label>
        <label><input type="radio" name="type" value="driver"><span><i class="bi bi-person-badge"></i> Conductor</span></label>
        <label><input type="radio" name="type" value="assistant"><span><i class="bi bi-people"></i> Ayudante</span></label>
        <label><input type="radio" name="type" value="vehicle"><span><i class="bi bi-truck"></i> Vehículo</span></label>
    </div>
    <p class="mc-help">Se cambia en todas las programaciones pendientes del rango que tengan lo que se reemplaza. Las finalizadas no se modifican.</p>

    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label is-required" for="mcOld" id="mcOldLabel">Turno a reemplazar</label>
            <select id="mcOld" name="old_id" class="form-select"></select>
        </div>
        <div class="col-md-6">
            <label class="form-label is-required" for="mcNew" id="mcNewLabel">Nuevo turno</label>
            <select id="mcNew" name="new_id" class="form-select"></select>
        </div>
    </div>

    <div class="form-section">Motivo</div>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label is-required" for="mcReason">Motivo predefinido</label>
            <select id="mcReason" name="reason_id" class="form-select">
                <option value="">Seleccione un motivo</option>
                @foreach ($reasons as $reason)
                    <option value="{{ $reason->id }}" data-name="{{ $reason->name }}">{{ $reason->name }}</option>
                @endforeach
            </select>
            <div class="form-text">Los motivos se administran en «Gestión de cambios → Motivos».</div>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="mcDetail">Detalle del motivo <small class="text-muted">(opcional)</small></label>
            <input type="text" id="mcDetail" name="description" class="form-control" maxlength="500" placeholder="Ej.: Obras en la municipalidad">
            <div class="form-text">Complementa al motivo predefinido.</div>
        </div>
    </div>
    <label class="form-label mt-3" for="mcFull">Descripción completa del cambio</label>
    <textarea id="mcFull" class="form-control" rows="2" readonly placeholder="Se completa con el motivo y su detalle"></textarea>

    <div class="plan-banner" id="mcBanner" hidden></div>
    <script type="application/json" id="mcData">@json($data)</script>
</div>

{{-- Paso 2: resumen de la operación, que se confirma --}}
<div class="drawer-fields" id="mcStepSummary" hidden>
    <div class="mc-sum-head">
        <b>Resumen de la operación</b>
        <span>Revise con cuidado los detalles antes de aplicar el cambio.</span>
    </div>

    <div class="mc-sum-grid">
        <div class="mc-sum-card">
            <h4><i class="bi bi-sliders"></i> Configuración general</h4>
            <dl>
                <div><dt>Tipo de cambio</dt><dd id="mcSumType">—</dd></div>
                <div><dt>Período</dt><dd id="mcSumRange">—</dd></div>
                <div><dt>Ámbito de aplicación</dt><dd id="mcSumZones">—</dd></div>
            </dl>
        </div>
        <div class="mc-sum-card">
            <h4><i class="bi bi-arrow-left-right"></i> Qué se cambia</h4>
            <div class="mc-swap">
                <div class="is-from"><span>Se reemplaza</span><b id="mcSumFrom">—</b></div>
                <i class="bi bi-arrow-down"></i>
                <div class="is-to"><span>Nuevo</span><b id="mcSumTo">—</b></div>
            </div>
            <p class="mc-sum-reason"><i class="bi bi-chat-quote"></i> <span id="mcSumReason">—</span></p>
        </div>
    </div>

    <div class="mc-result" id="mcResult"></div>

    <div class="mc-warning">
        <b><i class="bi bi-exclamation-triangle-fill"></i> Advertencia del sistema</b>
        <span>Esta operación modificará varias programaciones ya registradas y requiere su confirmación expresa. Después podrá deshacerla eliminando el cambio desde la lista, siempre que esas programaciones no tengan cambios posteriores ni estén finalizadas.</span>
        <label class="mc-confirm"><input type="checkbox" id="mcConfirm"> Confirmo que deseo aplicar este cambio a las programaciones indicadas.</label>
    </div>
</div>

<div class="drawer-footer" id="mcFootForm">
    <button type="button" class="btn btn-danger" data-bs-dismiss="offcanvas"><i class="bi bi-x-lg me-1"></i>Cancelar</button>
    <button type="submit" class="btn btn-primary" id="btnMcReview"><i class="bi bi-search me-1"></i>Revisar cambios</button>
</div>
<div class="drawer-footer" id="mcFootSummary" hidden>
    <button type="button" class="btn btn-ghost me-auto" id="btnMcBack"><i class="bi bi-arrow-left me-1"></i>Volver</button>
    <button type="button" class="btn btn-danger" data-bs-dismiss="offcanvas"><i class="bi bi-x-lg me-1"></i>Cancelar</button>
    <button type="button" class="btn btn-primary" id="btnMcConfirm" disabled><i class="bi bi-check2-circle me-1"></i>Confirmar y aplicar</button>
</div>
{!! Form::close() !!}
<script>window.massChangeReady && window.massChangeReady();</script>
