{!! Form::open(['route' => 'admin.staffgroups.store', 'autocomplete' => 'off', 'id' => 'staffGroupForm', 'data-check-url' => route('admin.staffgroups.check')]) !!}
<div class="drawer-fields">
    @include('admin.staffgroups.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
