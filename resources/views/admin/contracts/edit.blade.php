{!! Form::model($contract, ['route' => ['admin.contracts.update', $contract], 'method' => 'put', 'autocomplete' => 'off', 'data-live-url' => route('admin.contracts.check', $contract), 'data-live-fields' => 'start_date,end_date', 'data-live-also' => 'type,is_active']) !!}
<div class="drawer-fields">
    @include('admin.contracts.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
