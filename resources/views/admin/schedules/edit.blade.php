{!! Form::model($schedule, ['route' => ['admin.schedules.update', $schedule], 'method' => 'put']) !!}
@include('admin.schedules.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
