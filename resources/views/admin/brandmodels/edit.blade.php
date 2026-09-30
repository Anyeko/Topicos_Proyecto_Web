{!! Form::model($brandmodel, ['route' => ['admin.brandmodels.update', $brandmodel], 'method' => 'put']) !!}
@include('admin.brandmodels.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
