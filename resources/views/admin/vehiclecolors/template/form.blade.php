<div class="row">
    <div class="col-md-8 mb-3">
        {!! Form::label('name', 'Nombre', ['class' => 'form-label']) !!}
        {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Blanco', 'required', 'maxlength' => 100]) !!}
    </div>
    <div class="col-md-4 mb-3">
        {!! Form::label('code', 'Color (RGB)', ['class' => 'form-label']) !!}
        {!! Form::color('code', $vehiclecolor->code ?? '#0D6EFD', ['class' => 'form-control form-control-color w-100', 'required']) !!}
    </div>
</div>
<div class="mb-3">
    {!! Form::label('description', 'Descripción', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Agregue una descripción', 'rows' => 3]) !!}
</div>
