{!! Form::model($attendance, ['route' => ['admin.attendances.update', $attendance], 'method' => 'put', 'autocomplete' => 'off', 'id' => 'attendanceForm', 'data-ignore' => $attendance->id, 'data-live-url' => route('admin.attendances.check', $attendance), 'data-live-fields' => 'date,time']) !!}
<div class="drawer-fields">
    @include('admin.attendances.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
