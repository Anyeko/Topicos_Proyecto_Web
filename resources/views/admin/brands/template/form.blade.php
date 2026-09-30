<div class="row">
    <div class="col-md-8">
        <div class="mb-3">
            {!! Form::label('name', 'Nombre', ['class' => 'form-label']) !!}
            {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Nombre de la marca', 'required', 'maxlength' => 100]) !!}
        </div>
        <div class="mb-3">
            {!! Form::label('description', 'Descripción', ['class' => 'form-label']) !!}
            {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Agregue una descripción', 'rows' => 3]) !!}
        </div>
    </div>
    <div class="col-md-4">
        <div id="imageButton" class="text-center p-2" style="cursor:pointer">
            <img id="imagePreview" src="{{ isset($brand) ? $brand->logo_url : asset('images/no_logo.svg') }}"
                alt="Vista previa del logo" style="width:100%; height:180px; object-fit:contain">
            <p class="small mb-0">Haga clic para seleccionar un logo</p>
        </div>
        {!! Form::file('logo', ['class' => 'd-none', 'accept' => 'image/*', 'id' => 'imageInput']) !!}
    </div>
</div>
