{!! Form::model($attendance, ['route' => ['admin.attendances.update', $attendance], 'method' => 'put', 'autocomplete' => 'off']) !!}
@include('admin.attendances.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
