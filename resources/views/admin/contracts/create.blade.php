{!! Form::open(['route' => 'admin.contracts.store', 'autocomplete' => 'off']) !!}
@include('admin.contracts.template.form')
@include('admin.partials.form-buttons', ['label' => 'Registrar', 'icon' => 'bi-floppy-fill'])
{!! Form::close() !!}
