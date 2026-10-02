{!! Form::model($schedule, ['route' => ['admin.schedules.update', $schedule], 'method' => 'put']) !!}
<div class="drawer-fields">
    @include('admin.schedules.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
