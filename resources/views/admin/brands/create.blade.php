{!! Form::open(['route' => 'admin.brands.store', 'files' => true]) !!}
<div class="drawer-fields">
    @include('admin.brands.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
