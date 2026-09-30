{!! Form::model($personnel, ['route' => ['admin.personnel.update', $personnel], 'method' => 'put', 'files' => true, 'autocomplete' => 'off']) !!}
@include('admin.personnel.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
