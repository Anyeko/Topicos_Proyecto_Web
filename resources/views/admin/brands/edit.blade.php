{!! Form::model($brand, ['route' => ['admin.brands.update', $brand], 'method' => 'put', 'files' => true]) !!}
<div class="drawer-fields">
    @include('admin.brands.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
