{!! Form::open(['route' => 'admin.schedules.store']) !!}
<div class="drawer-fields">
    @include('admin.schedules.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
