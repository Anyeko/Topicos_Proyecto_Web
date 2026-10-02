{!! Form::open(['route' => 'admin.personnel.store', 'files' => true, 'autocomplete' => 'off']) !!}
<div class="drawer-fields">
    @include('admin.personnel.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
