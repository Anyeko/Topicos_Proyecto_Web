{{-- Galería del vehículo: se carga por AJAX dentro de #imagesDrawer; el JS de la lista arma el escenario y las miniaturas. --}}
<div class="gx" id="galleryApp"
    data-save-url="{{ route('admin.vehicles.images.sync', $vehicle) }}"
    data-images="{{ json_encode($images) }}"
    data-max-files="{{ $maxFiles }}"
    data-max-kb="{{ $maxKb }}">

    <div class="gx-drop"><div><i class="bi bi-cloud-arrow-down"></i>Suelte las fotos para agregarlas</div></div>

    <div class="gx-head">
        <h3 class="gx-name">{{ $vehicle->name }}</h3>
        <div class="gx-meta">
            <span class="code-chip">{{ $vehicle->code }}</span>
            <span class="code-chip">{{ $vehicle->plate }}</span>
            <span class="code-chip">{{ $vehicle->year }}</span>
        </div>
    </div>

    <div class="gx-body">
        <div class="gx-stage" id="gxStage"></div>

        <div class="gx-bar">
            <h3>Todas las fotos</h3>
            <span class="gx-count" id="gxCount"></span>
        </div>
        <div class="gx-grid" id="gxGrid"></div>
        <input type="file" id="gxInput" class="d-none" accept="image/jpeg,image/png,image/gif" multiple>

        <p class="gx-hint">
            JPG, PNG o GIF · hasta {{ rtrim(rtrim(number_format($maxKb / 1024, 1), '0'), '.') }} MB cada una · máximo {{ $maxFiles }} nuevas por guardado.
            Toque la estrella de una foto para usarla como principal.
        </p>
    </div>

    <div class="drawer-footer">
        <span class="gx-summary" id="gxSummary">Sin cambios pendientes</span>
        <button type="button" class="btn btn-ghost" data-bs-dismiss="offcanvas">Descartar</button>
        <button type="button" class="btn btn-primary" id="gxSave" disabled><i class="bi bi-check2-circle me-1"></i>Guardar cambios</button>
    </div>
</div>
