{!! Form::open(['route' => 'admin.zones.store', 'autocomplete' => 'off', 'id' => 'zoneForm', 'data-live-url' => route('admin.zones.check'), 'data-live-fields' => 'points']) !!}
<div class="drawer-fields">
    @include('admin.zones.template.form')
</div>
@include('admin.partials.form-buttons')
{!! Form::close() !!}
