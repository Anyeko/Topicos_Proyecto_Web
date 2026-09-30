{!! Form::model($vacation, ['route' => ['admin.vacations.update', $vacation], 'method' => 'put', 'autocomplete' => 'off', 'data-id' => $vacation->id]) !!}
@include('admin.vacations.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
