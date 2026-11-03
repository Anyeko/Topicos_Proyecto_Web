{!! Form::open(['route' => 'admin.users.store', 'files' => true, 'autocomplete' => 'off', 'data-live-url' => route('admin.users.check'), 'data-live-fields' => 'birthdate']) !!}
<div class="drawer-fields">
    @include('admin.users.template.form', ['self' => false])
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
