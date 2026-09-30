{!! Form::model($brand, ['route' => ['admin.brands.update', $brand], 'method' => 'put', 'files' => true]) !!}
@include('admin.brands.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
