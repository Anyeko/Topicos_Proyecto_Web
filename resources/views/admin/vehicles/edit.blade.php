{!! Form::model($vehicle, ['route' => ['admin.vehicles.update', $vehicle], 'method' => 'put', 'autocomplete' => 'off']) !!}
<div class="drawer-fields">
    @include('admin.vehicles.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
