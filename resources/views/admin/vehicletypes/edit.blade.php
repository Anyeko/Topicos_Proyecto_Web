{!! Form::model($vehicletype, ['route' => ['admin.vehicletypes.update', $vehicletype], 'method' => 'put']) !!}
@include('admin.vehicletypes.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
