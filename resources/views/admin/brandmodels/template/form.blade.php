<div class="mb-3">
    {!! Form::label('brand_id', 'Marca', ['class' => 'form-label']) !!}
    {!! Form::select('brand_id', $brands, null, ['class' => 'form-select', 'placeholder' => 'Seleccione la marca', 'required']) !!}
</div>
<div class="row">
    <div class="col-md-8 mb-3">
        {!! Form::label('name', 'Nombre', ['class' => 'form-label']) !!}
        {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Nombre del modelo', 'required', 'maxlength' => 100]) !!}
    </div>
    <div class="col-md-4 mb-3">
        {!! Form::label('code', 'Código', ['class' => 'form-label']) !!}
        {!! Form::text('code', null, ['class' => 'form-control', 'placeholder' => 'Opcional', 'maxlength' => 30]) !!}
    </div>
</div>
<div class="mb-3">
    {!! Form::label('description', 'Descripción', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Agregue una descripción', 'rows' => 3]) !!}
</div>
