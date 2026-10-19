{!! Form::open(['route' => 'admin.schedules.store', 'autocomplete' => 'off', 'data-live-url' => route('admin.schedules.check'), 'data-live-fields' => 'time_start,time_end']) !!}
<div class="drawer-fields">
    @include('admin.schedules.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
