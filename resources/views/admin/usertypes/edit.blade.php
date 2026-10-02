{!! Form::model($usertype, ['route' => ['admin.usertypes.update', $usertype], 'method' => 'put']) !!}
<div class="drawer-fields">
    @include('admin.usertypes.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
