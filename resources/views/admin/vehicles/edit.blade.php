{!! Form::model($vehicle, ['route' => ['admin.vehicles.update', $vehicle], 'method' => 'put', 'autocomplete' => 'off']) !!}
@include('admin.vehicles.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
