{!! Form::open(['route' => 'admin.attendances.store', 'autocomplete' => 'off']) !!}
@include('admin.attendances.template.form')
@include('admin.partials.form-buttons', ['label' => 'Registrar', 'icon' => 'bi-floppy-fill'])
{!! Form::close() !!}
