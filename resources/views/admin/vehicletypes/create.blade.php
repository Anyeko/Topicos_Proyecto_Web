{!! Form::open(['route' => 'admin.vehicletypes.store']) !!}
<div class="drawer-fields">
    @include('admin.vehicletypes.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
