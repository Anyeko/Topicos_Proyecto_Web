<div class="mb-3">
    {!! Form::label('name', 'Nombre del turno', ['class' => 'form-label']) !!}
    {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Madrugada', 'required', 'maxlength' => 100]) !!}
</div>
<div class="row g-3 mb-3">
    <div class="col-6">
        {!! Form::label('time_start', 'Hora de inicio', ['class' => 'form-label']) !!}
        {!! Form::time('time_start', isset($schedule) ? $schedule->time_start_short : null, ['class' => 'form-control', 'required']) !!}
    </div>
    <div class="col-6">
        {!! Form::label('time_end', 'Hora de término', ['class' => 'form-label']) !!}
        {!! Form::time('time_end', isset($schedule) ? $schedule->time_end_short : null, ['class' => 'form-control', 'required']) !!}
    </div>
    <div class="col-12"><div class="form-text mt-0">Formato de 24 horas. Si el turno termina después de medianoche, indique la hora del día siguiente. Los turnos no pueden cruzarse entre sí.</div></div>
</div>
@if (isset($schedule) && $schedule->attendances_count)
    <div class="rules-note mb-3">
        <div class="rn-title"><i class="bi bi-info-circle"></i> Este turno ya tiene asistencias</div>
        <p class="mb-0">
            Tiene <b>{{ $schedule->attendances_count }}</b> {{ $schedule->attendances_count === 1 ? 'asistencia registrada' : 'asistencias registradas' }}.
            Si cambia su horario, esas asistencias <b>conservan este turno</b> (quedan como historial); las nuevas usarán el horario nuevo.
        </p>
    </div>
@endif
<div class="mb-1">
    {!! Form::label('description', 'Descripción', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Zonas o servicios que cubre este turno', 'rows' => 3]) !!}
</div>
