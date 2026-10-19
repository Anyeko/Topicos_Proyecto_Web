{!! Form::model($zone, ['route' => ['admin.zones.update', $zone], 'method' => 'put', 'autocomplete' => 'off', 'id' => 'zoneForm', 'data-live-url' => route('admin.zones.check', $zone), 'data-live-fields' => 'points']) !!}
<div class="drawer-fields">
    @include('admin.zones.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
