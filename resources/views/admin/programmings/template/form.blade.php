{{--
    Formulario de programación (alta por rango y modificación de un día).
    Variables: $programming (Programming|null), $groups (grupos activos), $schedules, $vehicles.
    El botón «Validar disponibilidad» es obligatorio antes de guardar: el JS está en admin.programmings.index.
--}}
@php
    $editing = isset($programming) && $programming;
    $person = fn ($user) => $user ? ['id' => $user->id, 'name' => $user->full_name, 'dni' => $user->dni] : null;
    $groupsData = $groups->map(fn ($group) => [
        'id' => $group->id,
        'name' => $group->name,
        'zone' => $group->zone->name,
        'schedule_id' => $group->schedule_id,
        'schedule' => $group->schedule->label,
        'vehicle_id' => $group->vehicle_id,
        'plate' => $group->vehicle->plate,
        'days' => $group->days,
        'days_label' => $group->days_label,
        'driver' => $person($group->driver),
        'assistants' => $group->assistants->map($person)->values(),
    ])->values();
    $selectedDays = collect(old('days', []))->map(fn ($day) => (int) $day)->all();
@endphp

<div class="form-section">Período</div>
<div class="row g-3 align-items-end">
    @if ($editing)
        <div class="col-sm-5">
            {!! Form::label('date', 'Fecha', ['class' => 'form-label is-required']) !!}
            {!! Form::date('date', $programming->date->format('Y-m-d'), ['class' => 'form-control']) !!}
        </div>
    @else
        <div class="col-sm-4">
            {!! Form::label('start_date', 'Fecha de inicio', ['class' => 'form-label is-required']) !!}
            {!! Form::date('start_date', null, ['class' => 'form-control']) !!}
        </div>
        <div class="col-sm-4">
            {!! Form::label('end_date', 'Fecha de fin', ['class' => 'form-label is-required']) !!}
            {!! Form::date('end_date', null, ['class' => 'form-control']) !!}
        </div>
    @endif
    <div class="{{ $editing ? 'col-sm-7' : 'col-sm-4' }}">
        <button type="button" class="btn btn-outline-primary w-100" id="btnValidatePlan"><i class="bi bi-check2 me-1"></i>Validar disponibilidad</button>
    </div>
</div>

@if ($editing)
    <div class="plan-origin mt-3">
        <span>Grupo de origen</span>
        <b>{{ $programming->staffGroup?->name ?? 'Sin grupo (el grupo se eliminó)' }}</b>
    </div>
@else
    <div class="mt-3">
        <label class="form-label is-required" for="groupSearch">Grupo de personal</label>
        <div class="group-picker" id="groupPicker">
            <div class="picker-field">
                <i class="bi bi-search picker-icon"></i>
                <input type="text" class="form-control picker-input" id="groupSearch" autocomplete="off" placeholder="Busque por nombre, zona o turno">
                <button type="button" class="picker-clear" id="groupClear" title="Quitar el grupo" hidden><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="picker-results" id="groupResults" hidden></div>
            <input type="hidden" name="staffgroup_id" id="groupId">
        </div>
        @if ($groups->isEmpty())
            <div class="form-text text-warn">No hay grupos de personal activos: cree uno primero en «Grupos de personal».</div>
        @else
            <div class="form-text">Al elegir un grupo se traen su turno, vehículo, días y personal; puede cambiarlos antes de guardar.</div>
        @endif
        <script type="application/json" id="groupsData">@json($groupsData)</script>
    </div>
@endif

{{-- Resultado de «Validar disponibilidad» --}}
<div class="plan-banner" id="planBanner" hidden></div>

<div id="planSummary" @unless ($editing) hidden @endunless>
    <div class="plan-summary">
        <div><span>Grupo</span><b id="sumGroup">{{ $editing ? ($programming->staffGroup?->name ?? '—') : '' }}</b></div>
        <div><span>Zona</span><b id="sumZone">{{ $editing ? $programming->zone->name : '' }}</b></div>
    </div>

    <div class="row g-3 mt-0">
        <div class="col-sm-6">
            {!! Form::label('schedule_id', 'Turno', ['class' => 'form-label is-required']) !!}
            <select name="schedule_id" id="schedule_id" class="form-select">
                <option value="">Seleccione un turno</option>
                @foreach ($schedules as $schedule)
                    <option value="{{ $schedule->id }}" @selected($editing && $programming->schedule_id === $schedule->id)>{{ $schedule->label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-6">
            {!! Form::label('vehicle_id', 'Vehículo', ['class' => 'form-label is-required']) !!}
            <select name="vehicle_id" id="crewVehicle" class="form-select">
                <option value="">Seleccione un vehículo</option>
                @foreach ($vehicles as $vehicle)
                    <option value="{{ $vehicle->id }}" data-capacity="{{ $vehicle->occupant_capacity }}" @selected($editing && $programming->vehicle_id === $vehicle->id)>
                        {{ $vehicle->plate }} - {{ $vehicle->name }} (Capacidad: {{ $vehicle->occupant_capacity }}){{ $vehicle->status === \App\Models\Vehicle::STATUS_AVAILABLE ? '' : ' · ' . mb_strtolower($vehicle->status_label) }}
                    </option>
                @endforeach
            </select>
            <div class="form-text fw-semibold text-info-emphasis" id="crewCapacity"></div>
        </div>
    </div>

    <div class="mt-3">
        @include('admin.partials.crew-fields', [
            'driver' => $editing ? $programming->driver : null,
            'assistants' => $editing ? $programming->assistants : collect(),
            'required' => true,
        ])
    </div>
</div>

@unless ($editing)
    <div class="form-section">Días de trabajo</div>
    <div class="days-box" id="daysBox">
        @foreach (\App\Models\StaffGroup::DAYS as $number => $label)
            <label class="day-check">
                <input type="checkbox" name="days[]" value="{{ $number }}" @checked(in_array($number, $selectedDays, true))>
                <span>{{ $label }}</span>
            </label>
        @endforeach
    </div>
    <div class="form-text">Se programan solo estos días de la semana.</div>

    <label class="form-check holiday-option">
        <input type="checkbox" class="form-check-input" name="include_holidays" value="1" @checked(old('include_holidays'))>
        <span class="form-check-label">Programar también en días feriados</span>
    </label>
    <div class="form-text mt-0">Si no lo marca, los feriados activos que caigan en esos días se omiten.</div>
@endunless

<div class="mt-3">
    {!! Form::label('notes', 'Observaciones', ['class' => 'form-label']) !!}
    {!! Form::textarea('notes', $editing ? $programming->notes : null, ['class' => 'form-control', 'rows' => 3, 'maxlength' => 500, 'placeholder' => 'Observaciones adicionales...']) !!}
</div>

<script>window.programmingFormReady && window.programmingFormReady();</script>
