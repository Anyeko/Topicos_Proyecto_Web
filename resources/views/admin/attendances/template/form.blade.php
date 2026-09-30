<div class="mb-3">
    {!! Form::label('user_id', 'Personal', ['class' => 'form-label']) !!}
    {!! Form::select('user_id', $personnel, null, ['class' => 'form-select js-search', 'placeholder' => 'Seleccione al personal', 'required']) !!}
</div>
<div class="row">
    <div class="col-md-4 mb-3">
        {!! Form::label('date', 'Fecha', ['class' => 'form-label']) !!}
        {!! Form::date('date', isset($attendance) ? $attendance->date->format('Y-m-d') : now()->toDateString(), ['class' => 'form-control', 'required', 'max' => now()->toDateString()]) !!}
    </div>
    <div class="col-md-4 mb-3">
        {!! Form::label('check_in', 'Hora de entrada', ['class' => 'form-label']) !!}
        {!! Form::time('check_in', isset($attendance) ? $attendance->check_in_short : null, ['class' => 'form-control', 'required']) !!}
    </div>
    <div class="col-md-4 mb-3">
        {!! Form::label('check_out', 'Hora de salida', ['class' => 'form-label']) !!}
        {!! Form::time('check_out', isset($attendance) ? $attendance->check_out_short : null, ['class' => 'form-control']) !!}
    </div>
</div>
<div class="mb-3">
    {!! Form::label('notes', 'Observaciones', ['class' => 'form-label']) !!}
    {!! Form::textarea('notes', null, ['class' => 'form-control', 'placeholder' => 'Opcional (p. ej. motivo del registro manual)', 'rows' => 2]) !!}
</div>
