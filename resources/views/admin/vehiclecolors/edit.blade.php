{!! Form::model($vehiclecolor, ['route' => ['admin.vehiclecolors.update', $vehiclecolor], 'method' => 'put']) !!}
<div class="drawer-fields">
    @include('admin.vehiclecolors.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
