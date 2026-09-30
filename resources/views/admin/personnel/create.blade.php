{!! Form::open(['route' => 'admin.personnel.store', 'files' => true, 'autocomplete' => 'off']) !!}
@include('admin.personnel.template.form')
@include('admin.partials.form-buttons', ['label' => 'Registrar', 'icon' => 'bi-floppy-fill'])
{!! Form::close() !!}
