<div class="mb-3">
    {!! Form::label('name', 'Nombre', ['class' => 'form-label']) !!}
    @php($locked = isset($usertype) && $usertype->protected)
    {!! Form::text('name', null, array_filter([
        'class' => 'form-control',
        'placeholder' => 'Ej. Supervisor',
        'required' => true,
        'maxlength' => 100,
        'readonly' => $locked,
    ])) !!}
    @if ($locked)
        <div class="form-text"><i class="bi bi-lock-fill"></i> Función predefinida: no se puede renombrar ni eliminar.</div>
    @endif
</div>
<div class="mb-3">
    {!! Form::label('description', 'Descripción', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Agregue una descripción', 'rows' => 3]) !!}
</div>
