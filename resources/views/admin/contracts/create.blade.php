{!! Form::open(['route' => 'admin.contracts.store', 'autocomplete' => 'off', 'data-live-url' => route('admin.contracts.check'), 'data-live-fields' => 'start_date,end_date', 'data-live-also' => 'type,user_id,is_active']) !!}
<div class="drawer-fields">
    @include('admin.contracts.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
