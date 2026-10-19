{!! Form::model($schedule, ['route' => ['admin.schedules.update', $schedule], 'method' => 'put', 'autocomplete' => 'off', 'data-live-url' => route('admin.schedules.check', $schedule), 'data-live-fields' => 'time_start,time_end']) !!}
<div class="drawer-fields">
    @include('admin.schedules.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
