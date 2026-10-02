<div class="d-flex align-items-center gap-3 p-3 mb-3 border rounded-4 bg-light" id="imageButton" role="button" style="cursor:pointer">
    <img id="imagePreview" src="{{ isset($brand) ? $brand->logo_url : asset('images/no_logo.svg') }}" alt="Logo de la marca"
        style="width:84px; height:84px; object-fit:contain; background:#fff; border:1px solid #e2e8f0; border-radius:50%; padding:6px">
    <div>
        <div class="fw-bold">Logo de la marca</div>
        <div class="small text-muted mb-1">Toque aquí para elegir una imagen (JPG o PNG, hasta 2 MB).</div>
        <span class="pill"><i class="bi bi-upload me-1"></i>Elegir archivo</span>
    </div>
</div>
{!! Form::file('logo', ['class' => 'd-none', 'accept' => 'image/*', 'id' => 'imageInput']) !!}

<div class="mb-3">
    {!! Form::label('name', 'Nombre de la marca', ['class' => 'form-label']) !!}
    {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Volvo', 'required', 'maxlength' => 100]) !!}
</div>
<div class="mb-1">
    {!! Form::label('description', 'Reseña', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'País de origen, especialidad u otro dato útil', 'rows' => 4]) !!}
</div>
