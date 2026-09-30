{!! Form::open(['route' => 'admin.vehicles.store', 'autocomplete' => 'off']) !!}
@include('admin.vehicles.template.form')
@include('admin.partials.form-buttons', ['label' => 'Registrar', 'icon' => 'bi-floppy-fill'])
{!! Form::close() !!}
<p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle"></i> Las imágenes se cargan desde el listado, con el botón de imágenes de cada vehículo.</p>
