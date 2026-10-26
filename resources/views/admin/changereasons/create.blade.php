{!! Form::open(['route' => 'admin.changereasons.store', 'autocomplete' => 'off', 'id' => 'reasonForm', 'data-live-url' => route('admin.changereasons.check'), 'data-live-fields' => 'name']) !!}
<div class="drawer-fields">
    @include('admin.changereasons.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
