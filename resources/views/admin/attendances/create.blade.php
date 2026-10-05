{!! Form::open(['route' => 'admin.attendances.store', 'autocomplete' => 'off', 'id' => 'attendanceForm', 'data-live-url' => route('admin.attendances.check'), 'data-live-fields' => 'date,time', 'data-live-also' => 'user_id']) !!}
<div class="drawer-fields">
    @include('admin.attendances.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
