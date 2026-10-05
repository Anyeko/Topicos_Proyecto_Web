@php($locked = isset($usertype) && $usertype->protected)
<div class="mb-3">
    {!! Form::label('name', 'Nombre', ['class' => 'form-label']) !!}
    {!! Form::text('name', null, array_filter([
        'class' => 'form-control',
        'placeholder' => 'Ej. Supervisor de ruta',
        'required' => true,
        'maxlength' => 100,
        'readonly' => $locked,
    ])) !!}
    @if ($locked)
        <div class="form-text"><i class="bi bi-lock me-1"></i>Tipo del sistema: se puede describir mejor, pero no renombrar ni eliminar.</div>
    @endif
</div>
<div class="mb-1">
    {!! Form::label('description', 'Responsabilidades', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Qué tareas cumple este tipo de personal', 'rows' => 4]) !!}
</div>
