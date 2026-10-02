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
    <div class="col-12"><div class="form-text mt-0">Si el turno termina después de medianoche, indique la hora del día siguiente.</div></div>
</div>
<div class="mb-1">
    {!! Form::label('description', 'Detalle', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Zonas o servicios que cubre este turno', 'rows' => 3]) !!}
</div>
