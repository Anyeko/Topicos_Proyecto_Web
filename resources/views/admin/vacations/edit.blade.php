{!! Form::model($vacation, ['route' => ['admin.vacations.update', $vacation], 'method' => 'put', 'autocomplete' => 'off', 'id' => 'vacationForm', 'data-ignore' => $vacation->id, 'data-live-url' => route('admin.vacations.check', $vacation), 'data-live-fields' => 'user_id,start_date,days']) !!}
<div class="drawer-fields">
    @include('admin.vacations.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
