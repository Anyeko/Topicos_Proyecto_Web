{!! Form::open(['route' => 'admin.vehiclecolors.store']) !!}
@include('admin.vehiclecolors.template.form')
@include('admin.partials.form-buttons', ['label' => 'Registrar', 'icon' => 'bi-floppy-fill'])
{!! Form::close() !!}
