{!! Form::open(['route' => 'admin.brandmodels.store']) !!}
@include('admin.brandmodels.template.form')
@include('admin.partials.form-buttons', ['label' => 'Registrar', 'icon' => 'bi-floppy-fill'])
{!! Form::close() !!}
