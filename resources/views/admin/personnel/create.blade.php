{!! Form::open(['route' => 'admin.personnel.store', 'files' => true, 'autocomplete' => 'off', 'data-live-url' => route('admin.personnel.check'), 'data-live-fields' => 'birthdate']) !!}
<div class="drawer-fields">
    @include('admin.personnel.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
