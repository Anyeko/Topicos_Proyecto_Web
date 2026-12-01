@extends('adminlte::page')

@section('title', 'Comentarios')

{{-- Mapa (Leaflet) de la ubicación que el vecino compartió con su comentario --}}
@section('plugins.Leaflet', true)

@section('css')
    @include('admin.comments.partials.styles')
@stop

@section('content')
    <div class="page-head">
        <div>
            <p class="eyebrow">Monitoreo</p>
            <h1>Comentarios de los vecinos</h1>
            <p class="lead">Lo que los vecinos escriben desde la app, agrupado por zona. Cada comentario muestra qué programación, conductor y vehículo había a esa hora, para darle seguimiento.</p>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body filter-bar">
            <div>
                <label class="form-label" for="filterFrom">Desde</label>
                <input type="date" id="filterFrom" class="form-control" value="{{ $from }}">
            </div>
            <div>
                <label class="form-label" for="filterTo">Hasta</label>
                <input type="date" id="filterTo" class="form-control" value="{{ $to }}">
            </div>
            <div class="filter-grow">
                <label class="form-label" for="filterZone">Zona</label>
                {!! Form::select('filterZone', $zones, null, ['class' => 'form-select', 'id' => 'filterZone', 'placeholder' => 'Todas las zonas']) !!}
            </div>
            <div class="filter-grow">
                <label class="form-label" for="filterStatus">Seguimiento</label>
                {!! Form::select('filterStatus', $statuses, null, ['class' => 'form-select', 'id' => 'filterStatus', 'placeholder' => 'Todos los estados']) !!}
            </div>
            <div class="filter-actions">
                <button type="button" class="btn btn-ghost" id="btnClear"><i class="bi bi-eraser me-1"></i>Limpiar</button>
            </div>
        </div>
    </div>

    <div id="commentGroups">
        @include('admin.comments.partials.groups')
    </div>

    {{-- La ubicación del vecino en el mapa, junto al perímetro de su zona (fuera de #commentGroups: esa parte se vuelve a pedir sola) --}}
    <div class="modal fade" id="cmMapModal" tabindex="-1" aria-labelledby="cmMapTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="cmMapTitle">Ubicación del vecino</h5>
                        <small class="text-muted" id="cmMapSub"></small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div id="cmMap"></div>
                    <p class="cm-map-legend mb-0 mt-2">
                        <span><i class="bi bi-square-fill" style="color:#16a34a"></i> Perímetro de su zona</span>
                        <span><i class="bi bi-circle-fill" style="color:#0372ae"></i> Margen de error del GPS</span>
                        <span><i class="bi bi-geo-alt-fill" style="color:#e11d48"></i> Dónde estaba al escribir</span>
                    </p>
                </div>
                <div class="modal-footer">
                    <a href="#" target="_blank" rel="noopener" class="btn btn-ghost me-auto" id="cmMapExternal"><i class="bi bi-box-arrow-up-right me-1"></i>Abrir en OpenStreetMap</a>
                    <button type="button" class="btn btn-danger" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i>Cerrar</button>
                </div>
            </div>
        </div>
    </div>
@stop

@section('js')
    <script>
        $(function () {
            const defaultFrom = @json(now()->subDays(30)->toDateString());
            const defaultTo = @json(now()->toDateString());
            const $groups = $('#commentGroups');

            const filters = () => ({
                from: $('#filterFrom').val(),
                to: $('#filterTo').val(),
                zone: $('#filterZone').val(),
                status: $('#filterStatus').val(),
                fragment: 1
            });

            // Vuelve a pedir los comentarios: conserva las zonas que se cerraron y no interrumpe un cambio de estado en curso.
            function reload(force) {
                if (!force && (document.hidden || $('.cm-status:focus').length || $('.cm-status:disabled').length)) {
                    return;
                }

                const closed = $groups.find('details:not([open])').map(function () { return String(this.dataset.zone); }).get();

                $.get(window.location.pathname, filters()).done(function (html) {
                    $groups.html(html);
                    $groups.find('details').each(function () { this.open = closed.indexOf(String(this.dataset.zone)) === -1; });
                });
            }

            $('#filterFrom, #filterTo, #filterZone, #filterStatus').on('change', function () { reload(true); });
            $('#btnClear').on('click', function () {
                $('#filterFrom').val(defaultFrom);
                $('#filterTo').val(defaultTo);
                $('#filterZone, #filterStatus').val('');
                reload(true);
            });

            setInterval(reload, 15000);

            // «Ver en el mapa»: el punto que compartió el vecino, su margen de error y el perímetro de su zona.
            const mapModalEl = document.getElementById('cmMapModal');
            const mapModal = bootstrap.Modal.getOrCreateInstance(mapModalEl);
            const pin = L.divIcon({ className: '', html: '<div class="cm-pin"><i class="bi bi-person-fill"></i></div>', iconSize: [34, 34], iconAnchor: [17, 34] });
            let map = null;
            let layer = null;
            let shown = null;

            function drawLocation() {
                if (!shown) { return; }

                if (!map) {
                    map = L.map('cmMap', { zoomControl: true });
                    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
                    layer = L.layerGroup().addTo(map);
                }

                map.invalidateSize();
                layer.clearLayers();

                const point = [shown.lat, shown.lng];
                const bounds = L.latLngBounds([point]);

                // Leaflet no dibuja nada hasta que el mapa tiene una vista: primero se centra en el punto y luego se ajusta a todo.
                map.setView(point, 17, { animate: false });

                if (shown.polygon.length >= 3) {
                    bounds.extend(L.polygon(shown.polygon, { color: '#16a34a', weight: 2, fillColor: '#16a34a', fillOpacity: 0.12 }).addTo(layer).getBounds());
                }
                if (shown.accuracy > 0) {
                    L.circle(point, { radius: shown.accuracy, color: '#0372ae', weight: 1, fillColor: '#0372ae', fillOpacity: 0.18 }).addTo(layer);
                    bounds.extend(L.latLng(point).toBounds(shown.accuracy * 2));
                }

                L.marker(point, { icon: pin, zIndexOffset: 500 }).addTo(layer);
                map.fitBounds(bounds, { padding: [30, 30], maxZoom: 18, animate: false });
            }

            // Leaflet necesita que la ventana ya sea visible para medir el mapa: se dibuja cuando termina de abrirse.
            mapModalEl.addEventListener('shown.bs.modal', drawLocation);

            $(document).on('click', '.cm-map-btn', function () {
                const $button = $(this);
                const $zone = $button.closest('details');

                shown = {
                    lat: parseFloat($button.data('lat')),
                    lng: parseFloat($button.data('lng')),
                    accuracy: parseFloat($button.data('accuracy')) || 0,
                    polygon: $zone.data('polygon') || []
                };

                $('#cmMapTitle').text('Ubicación de ' + $button.data('name'));
                $('#cmMapSub').text(($zone.data('zone-name') ? $zone.data('zone-name') + ' · ' : '') + 'comentario del ' + $button.data('when'));
                $('#cmMapExternal').attr('href', 'https://www.openstreetmap.org/?mlat=' + shown.lat + '&mlon=' + shown.lng + '#map=18/' + shown.lat + '/' + shown.lng);
                mapModal.show();
            });

            // Cambiar el estado de seguimiento de un comentario.
            $(document).on('change', '.cm-status', function () {
                const $select = $(this);
                const $card = $select.closest('.cm-card');
                const previous = $card.attr('class').match(/is-(pending|reviewing|attended)/)[1];

                $select.prop('disabled', true);

                $.post($select.data('url'), { _token: @json(csrf_token()), status: $select.val() })
                    .done(function (response) {
                        $card.removeClass('is-pending is-reviewing is-attended').addClass('is-' + response.status);
                        $card.find('.cm-reviewer').text(response.reviewer ? response.reviewer + ' · ' + response.reviewed_at : '');
                        Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: response.message, showConfirmButton: false, timer: 2500, timerProgressBar: true });
                        $select.prop('disabled', false);
                        reload(true);
                    })
                    .fail(function (xhr) {
                        $select.val(previous).prop('disabled', false);
                        Swal.fire({
                            title: 'No se pudo cambiar el estado', text: xhr.responseJSON?.message ?? 'Intente de nuevo.', icon: 'error',
                            confirmButtonText: 'Entendido', confirmButtonColor: '#0372ae'
                        });
                    });
            });
        });
    </script>
@stop
