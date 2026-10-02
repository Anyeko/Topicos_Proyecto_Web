<div class="mb-3">
    {!! Form::label('name', 'Nombre del tipo', ['class' => 'form-label']) !!}
    {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Compactadora', 'required', 'maxlength' => 100]) !!}
</div>
<div class="mb-1">
    {!! Form::label('description', 'Para qué se usa', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Describa el servicio que presta este tipo de vehículo', 'rows' => 4]) !!}
</div>
