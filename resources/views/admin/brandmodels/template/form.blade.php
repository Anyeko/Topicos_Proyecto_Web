<div class="mb-3">
    {!! Form::label('brand_id', 'Marca', ['class' => 'form-label']) !!}
    {!! Form::select('brand_id', $brands, null, ['class' => 'form-select', 'placeholder' => 'Elija la marca del modelo', 'required']) !!}
</div>
<div class="mb-3">
    {!! Form::label('name', 'Nombre del modelo', ['class' => 'form-label']) !!}
    {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. FM 460', 'required', 'maxlength' => 100]) !!}
</div>
<div class="mb-3">
    {!! Form::label('code', 'Código interno', ['class' => 'form-label']) !!}
    {!! Form::text('code', null, ['class' => 'form-control', 'placeholder' => 'Ej. FM460-VOL', 'required', 'maxlength' => 30]) !!}
    <div class="form-text">No puede repetirse en ningún otro modelo.</div>
</div>
<div class="mb-1">
    {!! Form::label('description', 'Notas', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Características que lo distinguen', 'rows' => 4]) !!}
</div>
