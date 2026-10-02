{!! Form::model($vehicletype, ['route' => ['admin.vehicletypes.update', $vehicletype], 'method' => 'put']) !!}
<div class="drawer-fields">
    @include('admin.vehicletypes.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
