{!! Form::open(['route' => 'admin.usertypes.store']) !!}
<div class="drawer-fields">
    @include('admin.usertypes.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
