{!! Form::model($personnel, ['route' => ['admin.personnel.update', $personnel], 'method' => 'put', 'files' => true, 'autocomplete' => 'off']) !!}
<div class="drawer-fields">
    @include('admin.personnel.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
