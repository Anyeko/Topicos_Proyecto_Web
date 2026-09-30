{!! Form::model($vehiclecolor, ['route' => ['admin.vehiclecolors.update', $vehiclecolor], 'method' => 'put']) !!}
@include('admin.vehiclecolors.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
