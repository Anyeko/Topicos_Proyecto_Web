{!! Form::open(['route' => 'admin.vehiclecolors.store']) !!}
<div class="drawer-fields">
    @include('admin.vehiclecolors.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
