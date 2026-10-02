{!! Form::model($brandmodel, ['route' => ['admin.brandmodels.update', $brandmodel], 'method' => 'put']) !!}
<div class="drawer-fields">
    @include('admin.brandmodels.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
