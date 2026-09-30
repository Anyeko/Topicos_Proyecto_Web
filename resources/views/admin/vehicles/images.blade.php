{{-- Galería del vehículo: se carga por AJAX dentro de #imagesModal. --}}
<p class="text-muted mb-3">
    <strong>{{ $vehicle->code }}</strong> · {{ $vehicle->plate }} · {{ $vehicle->name }}
</p>

<form id="frmUploadImages" action="{{ route('admin.vehicles.images.store', $vehicle) }}" method="POST"
    enctype="multipart/form-data" class="row g-2 align-items-end mb-4">
    @csrf
    <div class="col">
        <label for="images" class="form-label">Agregar imágenes (máx. 10 por carga, 4 MB c/u)</label>
        <input type="file" name="images[]" id="images" class="form-control" accept="image/*" multiple required>
    </div>
    <div class="col-auto">
        <button type="submit" class="btn btn-success"><i class="bi bi-upload"></i> Subir</button>
    </div>
</form>

@if ($images->isEmpty())
    <div class="alert alert-light border text-center mb-0">Este vehículo aún no tiene imágenes.</div>
@else
    <div class="row g-3">
        @foreach ($images as $image)
            <div class="col-6 col-md-4 col-lg-3">
                <div class="card h-100 {{ $image->profile ? 'border-primary border-2' : '' }}">
                    <img src="{{ $image->url }}" alt="Imagen del vehículo" class="card-img-top" style="height:150px; object-fit:cover">
                    <div class="card-body p-2 d-flex justify-content-between align-items-center">
                        @if ($image->profile)
                            <span class="badge text-bg-primary"><i class="bi bi-star-fill"></i> Perfil</span>
                        @else
                            <button type="button" class="btn btn-sm btn-outline-primary btnPerfil"
                                data-url="{{ route('admin.vehicles.images.profile', [$vehicle, $image]) }}">
                                <i class="bi bi-star"></i> Perfil
                            </button>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-danger btnEliminarImagen"
                            data-url="{{ route('admin.vehicles.images.destroy', [$vehicle, $image]) }}" title="Eliminar imagen">
                            <i class="bi bi-trash3-fill"></i>
                        </button>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
