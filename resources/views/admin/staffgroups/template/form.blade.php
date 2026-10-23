@php
    $selectedDays = collect(old('days', isset($group) ? $group->days : []))->map(fn ($day) => (int) $day)->all();
@endphp
<div class="form-section">Datos del grupo</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('name', 'Nombre del grupo', ['class' => 'form-label']) !!}
        {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Grupo A', 'required', 'maxlength' => 100]) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('schedule_id', 'Turno', ['class' => 'form-label']) !!}
        <select name="schedule_id" id="schedule_id" class="form-select" required>
            <option value="">Seleccione un turno</option>
            @foreach ($schedules as $schedule)
                <option value="{{ $schedule->id }}" @selected(isset($group) && $group->schedule_id === $schedule->id)>{{ $schedule->label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-sm-6">
        {!! Form::label('zone_id', 'Zona', ['class' => 'form-label']) !!}
        {!! Form::select('zone_id', $zones, null, ['class' => 'form-select', 'placeholder' => 'Seleccione una zona', 'required']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('vehicle_id', 'Vehículo', ['class' => 'form-label']) !!}
        <select name="vehicle_id" id="crewVehicle" class="form-select" required>
            <option value="">Seleccione un vehículo</option>
            @foreach ($vehicles as $vehicle)
                <option value="{{ $vehicle->id }}" data-capacity="{{ $vehicle->occupant_capacity }}" @selected(isset($group) && $group->vehicle_id === $vehicle->id)>
                    {{ $vehicle->plate }} - {{ $vehicle->name }} (Capacidad: {{ $vehicle->occupant_capacity }})
                </option>
            @endforeach
        </select>
        <div class="form-text fw-semibold text-info-emphasis" id="crewCapacity"></div>
    </div>
    <div class="col-sm-6">
        {!! Form::label('status', 'Estado', ['class' => 'form-label']) !!}
        {!! Form::select('status', [1 => 'Activo', 0 => 'Inactivo'], isset($group) ? (int) $group->status : 1, ['class' => 'form-select', 'required']) !!}
    </div>
</div>

<div class="form-section">Días de trabajo</div>
<div class="days-box" id="daysBox">
    @foreach (\App\Models\StaffGroup::DAYS as $number => $label)
        <label class="day-check">
            <input type="checkbox" name="days[]" value="{{ $number }}" data-error-after=".days-box" @checked(in_array($number, $selectedDays, true))>
            <span>{{ $label }}</span>
        </label>
    @endforeach
</div>
<div class="form-text">Seleccione los días de la semana en que trabaja este grupo.</div>

<div class="form-section">Personal</div>
<p class="form-text mt-0 mb-3">Estos datos son para preconfigurar el grupo: no son obligatorios. Al programar se pueden cambiar.</p>
@include('admin.partials.crew-fields', ['driver' => $driver ?? null, 'assistants' => $assistants ?? collect(), 'required' => false])

<div class="rules-note rules-note-info">
    <div class="rn-title"><i class="bi bi-info-circle"></i> Tenga en cuenta</div>
    <ul>
        <li>Una misma zona no puede tener dos grupos activos con el mismo turno y algún día en común (sí con otros días u otro turno).</li>
        <li>El vehículo define cuántos ayudantes caben: capacidad menos el conductor.</li>
        <li>Al programar con el grupo se traen estos datos y se pueden cambiar antes de guardar.</li>
    </ul>
</div>

<script>window.staffGroupFormReady && window.staffGroupFormReady();</script>
