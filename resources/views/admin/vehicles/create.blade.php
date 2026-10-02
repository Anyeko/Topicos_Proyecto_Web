{!! Form::open(['route' => 'admin.vehicles.store', 'autocomplete' => 'off']) !!}
<div class="drawer-fields">
    @include('admin.vehicles.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
