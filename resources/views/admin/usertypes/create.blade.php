{!! Form::open(['route' => 'admin.usertypes.store']) !!}
@include('admin.usertypes.template.form')
@include('admin.partials.form-buttons', ['label' => 'Registrar', 'icon' => 'bi-floppy-fill'])
{!! Form::close() !!}
