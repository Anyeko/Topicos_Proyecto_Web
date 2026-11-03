{{--
    Campos del usuario del sistema. Variables: $profiles (perfiles que se pueden asignar), $self (es la cuenta de
    quien edita: no puede cambiarse el perfil ni el estado) y, al editar, $user.
--}}
<div class="d-flex align-items-center gap-3 p-3 mb-2 border rounded-4 bg-light" id="imageButton" role="button" style="cursor:pointer">
    <img id="imagePreview" src="{{ isset($user) ? $user->photo_url : asset('images/no_user.svg') }}" alt="Foto"
        style="width:76px; height:76px; object-fit:cover; border-radius:50%">
    <div>
        <div class="fw-bold">Foto de perfil</div>
        <div class="small text-muted mb-1">Toque aquí para elegir una imagen (JPG o PNG, hasta 2 MB).</div>
        <span class="pill"><i class="bi bi-camera me-1"></i>Elegir foto</span>
    </div>
</div>
{!! Form::file('photo', ['class' => 'd-none', 'accept' => 'image/*', 'id' => 'imageInput']) !!}

<div class="form-section">Datos personales</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('name', 'Nombres', ['class' => 'form-label']) !!}
        {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Carlos', 'required', 'maxlength' => 255]) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('lastname', 'Apellidos', ['class' => 'form-label']) !!}
        {!! Form::text('lastname', null, ['class' => 'form-control', 'placeholder' => 'Ej. Díaz Vidarte', 'required', 'maxlength' => 255]) !!}
    </div>
    <div class="col-sm-5">
        {!! Form::label('dni', 'DNI', ['class' => 'form-label']) !!}
        {!! Form::text('dni', null, ['class' => 'form-control', 'placeholder' => '12345678', 'required', 'maxlength' => 8, 'inputmode' => 'numeric', 'pattern' => '[0-9]{8}', 'data-digits' => 'true']) !!}
    </div>
    <div class="col-sm-7">
        {!! Form::label('birthdate', 'Fecha de nacimiento', ['class' => 'form-label']) !!}
        {!! Form::date('birthdate', isset($user) ? $user->birthdate?->format('Y-m-d') : null, ['class' => 'form-control', 'required']) !!}
        <div class="form-text">Debe ser mayor de edad.</div>
    </div>
    <div class="col-12">
        {!! Form::label('address', 'Dirección', ['class' => 'form-label']) !!}
        {!! Form::text('address', null, ['class' => 'form-control', 'placeholder' => 'Calle, número y distrito', 'required', 'minlength' => 10, 'maxlength' => 255]) !!}
    </div>
</div>

<div class="form-section">Contacto y acceso</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('email', 'Correo electrónico', ['class' => 'form-label']) !!}
        {!! Form::email('email', null, ['class' => 'form-control', 'placeholder' => 'nombre@correo.com', 'required', 'maxlength' => 255]) !!}
        <div class="form-text">Es el usuario con el que inicia sesión.</div>
    </div>
    <div class="col-sm-6">
        {!! Form::label('phone', 'Teléfono', ['class' => 'form-label']) !!}
        {!! Form::text('phone', null, ['class' => 'form-control', 'placeholder' => '987654321 (opcional)', 'maxlength' => 9, 'inputmode' => 'numeric', 'data-digits' => 'true']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('password', 'Contraseña', ['class' => 'form-label']) !!}
        {!! Form::password('password', array_filter([
            'class' => 'form-control',
            'placeholder' => isset($user) ? 'Déjela vacía para conservarla' : 'Mínimo 8 caracteres',
            'required' => ! isset($user),
            'autocomplete' => 'new-password',
        ])) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('status', 'Estado', ['class' => 'form-label']) !!}
        {!! Form::select('status', [1 => 'Activo', 0 => 'Inactivo'], isset($user) ? (int) $user->status : 1, array_filter(['class' => 'form-select', 'required', 'disabled' => $self])) !!}
        @if ($self)
            <div class="form-text">No puede cambiar el estado de su propia cuenta.</div>
        @else
            <div class="form-text">Una cuenta inactiva no puede iniciar sesión.</div>
        @endif
    </div>
</div>

<div class="form-section">Tipo de usuario</div>
<div class="row g-3">
    <div class="col-12">
        {!! Form::label('profile_id', 'Tipo de usuario (perfil)', ['class' => 'form-label']) !!}
        <select name="profile_id" id="profile_id" class="form-select" required @disabled($self)>
            <option value="">Seleccione un tipo de usuario</option>
            @foreach ($profiles as $profile)
                <option value="{{ $profile->id }}" data-info="{{ $profile->is_admin ? 'Acceso total a todos los módulos.' : count($profile->permissionKeys()) . ' permisos. ' . $profile->description }}"
                    @selected((int) old('profile_id', $user->profile_id ?? null) === $profile->id)>{{ $profile->name }}</option>
            @endforeach
        </select>
        <div class="form-text" id="profileInfo">
            @if ($self)
                No puede cambiar su propio perfil.
            @else
                Define los permisos por defecto. Se pueden ajustar después con el botón de la llave.
            @endif
        </div>
        @isset($user)
            @unless ($self)
                <div class="rules-note rules-note-info mt-2">
                    <i class="bi bi-info-circle me-1"></i>Al cambiar el perfil se descartan los ajustes de permisos que se le hicieron a este usuario.
                </div>
            @endunless
        @endisset
    </div>
</div>

<script>
    $(document).off('change.profileInfo').on('change.profileInfo', '#profile_id', function () {
        const info = $(this).find('option:selected').data('info');
        if (info) {
            $('#profileInfo').text(info);
        }
    });
</script>
