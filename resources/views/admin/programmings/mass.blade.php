{{-- Programación masiva: varios grupos a la vez para un mismo rango de fechas (cada grupo usa sus propios días). --}}
{!! Form::open(['route' => 'admin.programmings.mass.store', 'autocomplete' => 'off', 'id' => 'massForm', 'data-validate-url' => route('admin.programmings.mass.validate')]) !!}
<div class="drawer-fields">
    <div class="form-section">Período</div>
    <div class="row g-3 align-items-end">
        <div class="col-sm-4">
            {!! Form::label('start_date', 'Fecha de inicio', ['class' => 'form-label is-required']) !!}
            {!! Form::date('start_date', null, ['class' => 'form-control']) !!}
        </div>
        <div class="col-sm-4">
            {!! Form::label('end_date', 'Fecha de fin', ['class' => 'form-label is-required']) !!}
            {!! Form::date('end_date', null, ['class' => 'form-control']) !!}
        </div>
        <div class="col-sm-4">
            <button type="button" class="btn btn-outline-primary w-100" id="btnValidateMass"><i class="bi bi-check2 me-1"></i>Validar disponibilidad</button>
        </div>
    </div>

    <label class="form-check holiday-option">
        <input type="checkbox" class="form-check-input" name="include_holidays" value="1">
        <span class="form-check-label">Programar también en días feriados</span>
    </label>
    <div class="form-text mt-0">Si no lo marca, los feriados activos se omiten en todos los grupos.</div>

    <div class="plan-banner" id="massBanner" hidden></div>

    <div class="form-section">Grupos de personal</div>

    @if ($groups->isEmpty())
        <div class="rules-note"><div class="rn-title"><i class="bi bi-exclamation-triangle"></i> No hay grupos activos</div>
            <p class="mb-0">Cree primero los grupos de personal que va a programar.</p></div>
    @else
        <label class="form-check mass-all">
            <input type="checkbox" class="form-check-input" id="massAll" checked>
            <span class="form-check-label">Seleccionar todos ({{ $groups->count() }})</span>
        </label>

        <div class="mass-groups">
            @foreach ($groups as $group)
                <label class="mass-group" data-id="{{ $group->id }}">
                    <input type="checkbox" class="form-check-input" name="groups[]" value="{{ $group->id }}" checked>
                    <div class="mass-body">
                        <div class="mass-title">
                            <b>{{ $group->name }}</b>
                            <span class="pill pill-shift">{{ $group->schedule->name }}</span>
                            <span class="mass-days">{{ $group->days_label }}</span>
                        </div>
                        <small>
                            {{ $group->zone->name }} · {{ $group->vehicle->plate }}
                            · {{ $group->driver?->full_name ?? 'Sin conductor' }}
                            · {{ $group->assistants->isEmpty() ? 'Sin ayudantes' : $group->assistants->map->full_name->implode(', ') }}
                        </small>
                        <div class="mass-result" hidden></div>
                    </div>
                </label>
            @endforeach
        </div>
    @endif

    <div class="rules-note rules-note-info">
        <div class="rn-title"><i class="bi bi-info-circle"></i> Tenga en cuenta</div>
        <ul>
            <li>Cada grupo se programa con su turno, vehículo, días y personal tal como están guardados en el grupo.</li>
            <li>Si un grupo tiene errores, corríjalo en «Grupos de personal» o quítelo de la selección para poder guardar.</li>
            <li>Si una zona ya tiene programación en ese turno en alguno de los días, esos días se omiten (no se duplican).</li>
            <li>Los feriados activos se omiten, salvo que marque «Programar también en días feriados».</li>
        </ul>
    </div>
</div>
<div class="drawer-footer">
    <button type="button" class="btn btn-ghost" data-bs-dismiss="offcanvas">Cancelar</button>
    <button type="submit" class="btn btn-primary" id="btnSaveMass" disabled><i class="bi bi-check2-circle me-1"></i>Guardar</button>
</div>
{!! Form::close() !!}
<script>window.massFormReady && window.massFormReady();</script>
