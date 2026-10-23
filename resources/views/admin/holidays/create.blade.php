{!! Form::open(['route' => 'admin.holidays.store', 'autocomplete' => 'off', 'id' => 'holidayForm', 'data-live-url' => route('admin.holidays.check'), 'data-live-fields' => 'date']) !!}
<div class="drawer-fields">
    @include('admin.holidays.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
