<div class="d-flex align-items-center gap-3 p-3 mb-2 border rounded-4 bg-light" id="imageButton" role="button" style="cursor:pointer">
    <img id="imagePreview" src="{{ isset($personnel) ? $personnel->photo_url : asset('images/no_user.svg') }}" alt="Foto"
        style="width:76px; height:76px; object-fit:cover; border-radius:50%">
    <div>
        <div class="fw-bold">Foto del trabajador</div>
        <div class="small text-muted mb-1">Toque aquí para elegir una imagen (JPG o PNG, hasta 2 MB).</div>
        <span class="pill"><i class="bi bi-camera me-1"></i>Elegir foto</span>
    </div>
</div>
{!! Form::file('photo', ['class' => 'd-none', 'accept' => 'image/*', 'id' => 'imageInput']) !!}

<div class="form-section">Datos personales</div>
<div class="row g-3">
    <div class="col-sm-4">
        {!! Form::label('dni', 'DNI', ['class' => 'form-label']) !!}
        {!! Form::text('dni', null, ['class' => 'form-control', 'placeholder' => '12345678', 'required', 'maxlength' => 8, 'inputmode' => 'numeric', 'pattern' => '[0-9]{8}', 'data-digits' => 'true']) !!}
    </div>
    <div class="col-sm-4">
        {!! Form::label('name', 'Nombres', ['class' => 'form-label']) !!}
        {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Alejandro', 'required', 'maxlength' => 255]) !!}
    </div>
    <div class="col-sm-4">
        {!! Form::label('lastname', 'Apellidos', ['class' => 'form-label']) !!}
        {!! Form::text('lastname', null, ['class' => 'form-control', 'placeholder' => 'Ej. Pérez Marrufo', 'required', 'maxlength' => 255]) !!}
    </div>
    <div class="col-sm-5">
        {!! Form::label('birthdate', 'Fecha de nacimiento', ['class' => 'form-label']) !!}
        {!! Form::date('birthdate', isset($personnel) ? $personnel->birthdate?->format('Y-m-d') : null, ['class' => 'form-control', 'required']) !!}
        <div class="form-text">Debe ser mayor de edad.</div>
    </div>
    <div class="col-sm-7">
        {!! Form::label('address', 'Dirección', ['class' => 'form-label']) !!}
        {!! Form::text('address', null, ['class' => 'form-control', 'placeholder' => 'Calle, número y distrito', 'required', 'minlength' => 10, 'maxlength' => 255]) !!}
    </div>
</div>

<div class="form-section">Tipo de personal</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('usertype_id', 'Tipo de personal', ['class' => 'form-label']) !!}
        {!! Form::select('usertype_id', $usertypes, null, ['class' => 'form-select', 'placeholder' => 'Seleccione un tipo', 'required']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('license', 'Licencia de conducir', ['class' => 'form-label']) !!}
        {!! Form::text('license', null, ['class' => 'form-control text-uppercase', 'placeholder' => 'Q12345678', 'maxlength' => 9]) !!}
        <div class="form-text">Obligatoria solo para conductores.</div>
    </div>
</div>

<div class="form-section">Contacto y acceso</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('email', 'Correo electrónico', ['class' => 'form-label']) !!}
        {!! Form::email('email', null, ['class' => 'form-control', 'placeholder' => 'nombre@correo.com', 'required', 'maxlength' => 255]) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('phone', 'Teléfono', ['class' => 'form-label']) !!}
        {!! Form::text('phone', null, ['class' => 'form-control', 'placeholder' => '987654321 (opcional)', 'maxlength' => 9, 'inputmode' => 'numeric', 'data-digits' => 'true']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('password', 'Contraseña', ['class' => 'form-label']) !!}
        {!! Form::password('password', array_filter([
            'class' => 'form-control',
            'placeholder' => isset($personnel) ? 'Déjela vacía para conservarla' : 'Mínimo 6 caracteres',
            'required' => ! isset($personnel),
            'autocomplete' => 'new-password',
        ])) !!}
        <div class="form-text">Con ella marca su asistencia.</div>
    </div>
    <div class="col-sm-6">
        {!! Form::label('status', 'Estado', ['class' => 'form-label']) !!}
        {!! Form::select('status', [1 => 'Activo', 0 => 'Inactivo'], isset($personnel) ? (int) $personnel->status : 1, ['class' => 'form-select', 'required']) !!}
    </div>
</div>
