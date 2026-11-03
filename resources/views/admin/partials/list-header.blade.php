{{--
    Cabecera de cada listado.
    Variables: $eyebrow (sección), $title, $lead (descripción), $button (texto del botón de alta);
    opcional $extra: HTML de botones secundarios que se muestran antes del botón de alta.
    El botón de alta solo aparece si el usuario puede abrir la ruta «create» del listado (permiso «Crear»).
--}}
<div class="page-head">
    <div>
        <p class="eyebrow">{{ $eyebrow }}</p>
        <h1>{{ $title }}</h1>
        <p class="lead">{{ $lead }}</p>
    </div>
    <div class="page-actions">
        {!! $extra ?? '' !!}
        @routecan(str_replace('.index', '.create', request()->route()->getName()))
            <button type="button" class="btn btn-primary" id="btnNuevo"><i class="bi bi-plus-lg me-1"></i>{{ $button }}</button>
        @endroutecan
    </div>
</div>
