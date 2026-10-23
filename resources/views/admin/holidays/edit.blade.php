{!! Form::model($holiday, ['route' => ['admin.holidays.update', $holiday], 'method' => 'put', 'autocomplete' => 'off', 'id' => 'holidayForm', 'data-live-url' => route('admin.holidays.check', $holiday), 'data-live-fields' => 'date']) !!}
<div class="drawer-fields">
    @include('admin.holidays.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
