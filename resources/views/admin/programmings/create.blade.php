{!! Form::open(['route' => 'admin.programmings.store', 'autocomplete' => 'off', 'id' => 'programmingForm', 'data-validate-url' => route('admin.programmings.validate')]) !!}
<div class="drawer-fields">
    @include('admin.programmings.template.form')
</div>
@include('admin.programmings.template.buttons')
{!! Form::close() !!}
