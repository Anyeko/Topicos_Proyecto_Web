{!! Form::model($reason, ['route' => ['admin.changereasons.update', $reason], 'method' => 'put', 'autocomplete' => 'off', 'id' => 'reasonForm', 'data-live-url' => route('admin.changereasons.check', $reason), 'data-live-fields' => 'name']) !!}
<div class="drawer-fields">
    @include('admin.changereasons.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
