{!! Form::open(['route' => 'admin.vacations.store', 'autocomplete' => 'off', 'id' => 'vacationForm', 'data-live-url' => route('admin.vacations.check'), 'data-live-fields' => 'user_id,start_date,days']) !!}
<div class="drawer-fields">
    @include('admin.vacations.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
