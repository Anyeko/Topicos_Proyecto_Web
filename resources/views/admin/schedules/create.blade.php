{!! Form::open(['route' => 'admin.schedules.store']) !!}
@include('admin.schedules.template.form')
@include('admin.partials.form-buttons', ['label' => 'Registrar', 'icon' => 'bi-floppy-fill'])
{!! Form::close() !!}
