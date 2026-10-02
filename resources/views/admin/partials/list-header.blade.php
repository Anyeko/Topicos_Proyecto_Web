{{-- Cabecera de cada listado. Variables: $eyebrow (sección), $title, $lead (descripción), $button (texto del botón de alta) --}}
<div class="page-head">
    <div>
        <p class="eyebrow">{{ $eyebrow }}</p>
        <h1>{{ $title }}</h1>
        <p class="lead">{{ $lead }}</p>
    </div>
    <button type="button" class="btn btn-primary" id="btnNuevo"><i class="bi bi-plus-lg me-1"></i>{{ $button }}</button>
</div>
