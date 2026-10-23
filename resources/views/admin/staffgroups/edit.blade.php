{!! Form::model($group, ['route' => ['admin.staffgroups.update', $group], 'method' => 'put', 'autocomplete' => 'off', 'id' => 'staffGroupForm', 'data-check-url' => route('admin.staffgroups.check', $group)]) !!}
<div class="drawer-fields">
    @include('admin.staffgroups.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
