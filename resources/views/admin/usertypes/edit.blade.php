{!! Form::model($usertype, ['route' => ['admin.usertypes.update', $usertype], 'method' => 'put']) !!}
@include('admin.usertypes.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
