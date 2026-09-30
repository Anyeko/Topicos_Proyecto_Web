<div class="row">
    <div class="col-md-8">
        <div class="row">
            <div class="col-md-4 mb-3">
                {!! Form::label('dni', 'DNI', ['class' => 'form-label']) !!}
                {!! Form::text('dni', null, ['class' => 'form-control', 'placeholder' => '8 dígitos', 'required', 'maxlength' => 8, 'inputmode' => 'numeric', 'pattern' => '[0-9]{8}']) !!}
            </div>
            <div class="col-md-8 mb-3">
                {!! Form::label('name', 'Apellidos y nombres', ['class' => 'form-label']) !!}
                {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Apellidos y nombres', 'required', 'maxlength' => 255]) !!}
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                {!! Form::label('usertype_id', 'Función', ['class' => 'form-label']) !!}
                {!! Form::select('usertype_id', $usertypes, null, ['class' => 'form-select', 'placeholder' => 'Seleccione la función', 'required']) !!}
            </div>
            <div class="col-md-6 mb-3">
                {!! Form::label('license', 'Licencia de conducir', ['class' => 'form-label']) !!}
                {!! Form::text('license', null, ['class' => 'form-control text-uppercase', 'placeholder' => 'Q12345678', 'maxlength' => 9]) !!}
                <div class="form-text">Obligatoria para conductores.</div>
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                {!! Form::label('birthdate', 'Fecha de nacimiento', ['class' => 'form-label']) !!}
                {!! Form::date('birthdate', isset($personnel) ? $personnel->birthdate?->format('Y-m-d') : null, ['class' => 'form-control', 'required']) !!}
            </div>
            <div class="col-md-6 mb-3">
                {!! Form::label('email', 'Correo electrónico', ['class' => 'form-label']) !!}
                {!! Form::email('email', null, ['class' => 'form-control', 'placeholder' => 'correo@ejemplo.com', 'required', 'maxlength' => 255]) !!}
            </div>
        </div>
        <div class="row">
            <div class="col-md-7 mb-3">
                {!! Form::label('address', 'Dirección', ['class' => 'form-label']) !!}
                {!! Form::text('address', null, ['class' => 'form-control', 'placeholder' => 'Dirección', 'maxlength' => 255]) !!}
            </div>
            <div class="col-md-5 mb-3">
                {!! Form::label('password', 'Clave (marcación de asistencia)', ['class' => 'form-label']) !!}
                {!! Form::password('password', array_filter([
                    'class' => 'form-control',
                    'placeholder' => isset($personnel) ? 'Dejar en blanco para no cambiarla' : 'Mínimo 6 caracteres',
                    'required' => ! isset($personnel),
                    'autocomplete' => 'new-password',
                ])) !!}
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div id="imageButton" class="text-center p-2" style="cursor:pointer">
            <img id="imagePreview" src="{{ isset($personnel) ? $personnel->photo_url : asset('images/no_user.svg') }}"
                alt="Vista previa de la foto" style="width:100%; height:220px; object-fit:contain">
            <p class="small mb-0">Haga clic para seleccionar una foto</p>
        </div>
        {!! Form::file('photo', ['class' => 'd-none', 'accept' => 'image/*', 'id' => 'imageInput']) !!}
    </div>
</div>
