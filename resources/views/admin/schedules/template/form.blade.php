<div class="mb-3">
    {!! Form::label('name', 'Nombre', ['class' => 'form-label']) !!}
    {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Mañana', 'required', 'maxlength' => 100]) !!}
</div>
<div class="row">
    <div class="col-6 mb-3">
        {!! Form::label('time_start', 'Hora de inicio', ['class' => 'form-label']) !!}
        {!! Form::time('time_start', isset($schedule) ? $schedule->time_start_short : null, ['class' => 'form-control', 'required']) !!}
    </div>
    <div class="col-6 mb-3">
        {!! Form::label('time_end', 'Hora de fin', ['class' => 'form-label']) !!}
        {!! Form::time('time_end', isset($schedule) ? $schedule->time_end_short : null, ['class' => 'form-control', 'required']) !!}
    </div>
</div>
<div class="mb-3">
    {!! Form::label('description', 'Descripción', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Agregue una descripción', 'rows' => 3]) !!}
</div>
