{!! Form::open(['route' => ['admin.programmings.update', $programming], 'method' => 'put', 'autocomplete' => 'off', 'id' => 'programmingForm', 'data-validate-url' => route('admin.programmings.validate', $programming)]) !!}
<div class="drawer-fields">
    @include('admin.programmings.template.form')
</div>
@include('admin.programmings.template.buttons')
{!! Form::close() !!}
