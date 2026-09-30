{!! Form::open(['route' => 'admin.vehicletypes.store']) !!}
@include('admin.vehicletypes.template.form')
@include('admin.partials.form-buttons', ['label' => 'Registrar', 'icon' => 'bi-floppy-fill'])
{!! Form::close() !!}
