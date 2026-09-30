{!! Form::model($contract, ['route' => ['admin.contracts.update', $contract], 'method' => 'put', 'autocomplete' => 'off']) !!}
@include('admin.contracts.template.form')
@include('admin.partials.form-buttons', ['label' => 'Actualizar', 'icon' => 'bi-pencil-square'])
{!! Form::close() !!}
