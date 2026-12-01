{{--
    Programación masiva: todos los grupos activos para un mismo rango de fechas, en una sola ejecución.
    Variables: $groups (con turno, zona, vehículo y personal), $schedules y $vehicles (los vehículos disponibles).
    De cada grupo se puede cambiar el vehículo, el conductor y los ayudantes (los días y el turno son los del grupo). El personal se busca
    por nombre o DNI y solo se ofrece a quien está libre en esas fechas. El JS está en admin.programmings.index. Una tarjeta quitada o
    fuera del filtro por turno se desactiva y no se envía.
--}}
{!! Form::open(['route' => 'admin.programmings.mass.store', 'autocomplete' => 'off', 'id' => 'massForm',
    'data-validate-url' => route('admin.programmings.mass.validate'), 'data-holidays-url' => route('admin.programmings.mass.holidays')]) !!}
<div class="drawer-fields">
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
            <button type="button" class="btn btn-outline-primary w-100" id="btnValidateMass"><i class="bi bi-check-circle me-1"></i>Validar disponibilidad</button>
        </div>
    </div>

    <div class="form-section">Filtrar por turno</div>
    <div class="shift-filter" id="massShifts">
        <button type="button" class="btn btn-primary is-active" data-schedule="">Todos los turnos</button>
        @foreach ($schedules as $schedule)
            <button type="button" class="btn btn-outline-primary" data-schedule="{{ $schedule->id }}">{{ $schedule->name }}</button>
        @endforeach
    </div>

    <div class="form-section"><i class="bi bi-calendar-x me-1"></i>Días feriados en el rango seleccionado</div>
    <div class="holiday-box">
        <div class="hb-head"><b>Feriados encontrados:</b> <small>Seleccione los que NO desea programar</small></div>
        <div class="hb-list" id="holidayList"><span class="hb-empty">Seleccione un rango de fechas para ver los feriados.</span></div>
        <div class="hb-note"><i class="bi bi-info-circle-fill"></i> Los feriados seleccionados <b>NO</b> serán programados, incluso si el grupo trabaja ese día.</div>
        {{-- Los feriados que se dejan sin marcar son los que sí se programan: viajan como include_holidays[]. --}}
        <div id="holidayInputs"></div>
    </div>

    <div class="plan-banner" id="massBanner" hidden></div>

    <div class="form-section">Grupos de trabajo <span class="mass-count" id="massCount"></span></div>

    @if ($groups->isEmpty())
        <div class="rules-note"><div class="rn-title"><i class="bi bi-exclamation-triangle"></i> No hay grupos activos</div>
            <p class="mb-0">Cree primero los grupos de personal que va a programar.</p></div>
    @else
        <div class="mass-restore" id="massRestore" hidden>
            <span id="massRemoved"></span>
            <button type="button" class="btn btn-ghost btn-sm" id="btnRestore"><i class="bi bi-arrow-counterclockwise me-1"></i>Restaurar todos</button>
        </div>

        <div class="mass-grid" id="massGrid">
            @foreach ($groups as $group)
                @php
                    $slots = max($group->vehicle->occupant_capacity - 1, $group->assistants->count());
                    // El vehículo del grupo aparece aunque ya no esté disponible: así se ve qué se cambia y el aviso dice por qué no sirve.
                    $vehicleList = $vehicles->contains('id', $group->vehicle_id) ? $vehicles : $vehicles->concat([$group->vehicle]);
                @endphp
                <div class="mass-card" data-id="{{ $group->id }}" data-schedule="{{ $group->schedule_id }}" data-days="{{ json_encode(array_values($group->days)) }}">
                    <input type="hidden" name="groups[]" value="{{ $group->id }}">
                    <div class="mc-head">
                        <b>{{ $group->name }}</b>
                        <button type="button" class="mc-remove" title="Quitar este grupo de la programación"><i class="bi bi-x-lg"></i></button>
                    </div>
                    <div class="mc-line"><span>Zona:</span> {{ $group->zone->name }}</div>
                    <div class="mc-line"><span>Turno:</span> <span class="pill pill-shift">{{ $group->schedule->name }}</span></div>
                    <div class="mc-line"><span>Días:</span> {{ $group->days_full_label }}</div>

                    {{-- Solo se ve con el grupo quitado: qué tenía (lo arma el JS al quitarlo) y cómo volver a incluirlo. --}}
                    <div class="mc-removed">
                        <div class="mc-removed-tag"><i class="bi bi-slash-circle"></i> No se programará en esta tanda</div>
                        <div class="mc-removed-summary"></div>
                        <button type="button" class="btn btn-outline-primary btn-sm mc-restore"><i class="bi bi-arrow-counterclockwise me-1"></i>Restaurar este grupo</button>
                    </div>

                    <div class="mc-body">
                    <label class="mc-label">Vehículo:</label>
                    <select name="crew[{{ $group->id }}][vehicle_id]" class="form-select form-select-sm mc-vehicle">
                        @foreach ($vehicleList as $vehicle)
                            <option value="{{ $vehicle->id }}" data-capacity="{{ $vehicle->occupant_capacity }}" @selected($vehicle->id === $group->vehicle_id)>{{ $vehicle->plate }} · {{ $vehicle->name }} (Capacidad: {{ $vehicle->occupant_capacity }})</option>
                        @endforeach
                    </select>
                    <div class="slot-note" data-slot="vehicle">Seleccione fechas para validar</div>

                    @include('admin.programmings.partials.mass-slot', [
                        'kind' => 'driver', 'label' => 'Conductor:', 'name' => "crew[{$group->id}][driver_id]", 'selected' => $group->driver,
                    ])

                    <div class="mc-assistants">
                        @for ($i = 0; $i < $slots; $i++)
                            @include('admin.programmings.partials.mass-slot', [
                                'kind' => 'assistant', 'label' => 'Ayudante ' . ($i + 1) . ':', 'name' => "crew[{$group->id}][assistants][]",
                                'selected' => $group->assistants->get($i), 'index' => $i,
                            ])
                        @endfor
                    </div>
                    </div>
                </div>
            @endforeach
        </div>

        <template id="massAssistantTemplate">
            @include('admin.programmings.partials.mass-slot', [
                'kind' => 'assistant', 'label' => 'Ayudante __n__:', 'name' => 'crew[__g__][assistants][]', 'index' => '__i__',
            ])
        </template>
    @endif

    <div class="mass-general" id="massGeneral" hidden>
        <h3 class="mg-title" id="massGeneralTitle"></h3>
        <div id="massGeneralList"></div>
    </div>

    <div class="rules-note rules-note-info">
        <div class="rn-title"><i class="bi bi-info-circle"></i> Tenga en cuenta</div>
        <ul>
            <li>Cada grupo se programa con su turno y días; aquí se puede cambiar el vehículo, el conductor y los ayudantes solo para esta programación (el grupo no cambia).</li>
            <li>Al elegir el personal, el buscador muestra solo a quien está libre en las fechas elegidas (con contrato vigente, sin vacaciones ni otra programación). Al cambiar de vehículo los puestos de ayudante se ajustan a su capacidad.</li>
            <li>«Validar disponibilidad» revisa todos los grupos: contratos, vacaciones, personas ya programadas y vehículos ocupados. Con errores no se puede guardar: corrija el vehículo o el personal, o quite el grupo con la <i class="bi bi-x-lg"></i> de su tarjeta.</li>
            <li>Si una zona ya tiene programación en ese turno en alguno de los días, esos días se omiten (no se duplican).</li>
        </ul>
    </div>
</div>
<div class="drawer-footer">
    <button type="button" class="btn btn-danger" data-bs-dismiss="offcanvas"><i class="bi bi-x-lg me-1"></i>Cancelar</button>
    <button type="button" class="btn btn-outline-primary" id="btnSaveValid" hidden><i class="bi bi-check2-square me-1"></i>Guardar solo los grupos correctos</button>
    <button type="submit" class="btn btn-primary" id="btnSaveMass" disabled><i class="bi bi-calendar-plus me-1"></i>Guardar</button>
</div>
{!! Form::close() !!}
<script>window.massFormReady && window.massFormReady();</script>
