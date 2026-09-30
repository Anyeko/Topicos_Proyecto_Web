{!! Form::open(['route' => 'admin.vacations.store', 'autocomplete' => 'off']) !!}
@include('admin.vacations.template.form')
@include('admin.partials.form-buttons', ['label' => 'Registrar', 'icon' => 'bi-floppy-fill'])
{!! Form::close() !!}
