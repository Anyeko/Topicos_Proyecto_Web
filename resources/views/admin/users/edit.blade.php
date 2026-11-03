{!! Form::model($user, ['route' => ['admin.users.update', $user], 'method' => 'put', 'files' => true, 'autocomplete' => 'off', 'data-live-url' => route('admin.users.check', $user), 'data-live-fields' => 'birthdate']) !!}
<div class="drawer-fields">
    @include('admin.users.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
