@extends('adminlte::page')

@section('title', 'Recorridos en vivo | Sistema RSU')

@section('plugins.Leaflet', true)

@section('css')
    @include('admin.tours.partials.styles')
@stop

@section('content')
    <div class="page-head">
        <div>
            <p class="eyebrow">Monitoreo</p>
            <h1>Recorridos en vivo</h1>
            <p class="lead">Dónde está cada vehículo que tiene el recorrido en curso. Se actualiza solo cada 10 segundos.</p>
        </div>
        <div class="page-actions">
            <span class="lv-updated" id="lvUpdated"></span>
            <button type="button" class="btn btn-ghost" id="btnFit"><i class="bi bi-arrows-fullscreen me-1"></i>Ajustar vista</button>
            @routecan('admin.tours.index')
                <a href="{{ route('admin.tours.index') }}" class="btn btn-primary"><i class="bi bi-signpost-2 me-1"></i>Ver todos los recorridos</a>
            @endroutecan
        </div>
    </div>

    <div class="lv-layout">
        <div class="card">
            <div class="card-body">
                <div class="lv-list" id="lvList"></div>
            </div>
        </div>
        <div class="card tr-map-card">
            <div class="card-body">
                <div id="lvMap" class="tr-map"></div>
                <div class="tr-legend">
                    <span><i class="lg-route"></i>En ruta</span>
                    <span><i style="border-color:#d97706"></i>En pausa</span>
                    <span><i style="border-color:#64748b"></i>Sin señal</span>
                    <span><i class="lg-out"></i>Fuera de su zona</span>
                    <span><i class="lg-zone"></i>Zona asignada</span>
                </div>
            </div>
        </div>
    </div>
@stop

@section('js')
    <script>
        $(function () {
            const dataUrl = @json($dataUrl);
            const esc = (text) => $('<div>').text(text ?? '').html();

            const map = L.map('lvMap', { zoomControl: true });
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
            map.setView([-6.7714, -79.8409], 13);

            const zonesLayer = L.layerGroup().addTo(map);
            const markersLayer = L.layerGroup().addTo(map);
            const markers = {};
            let items = [];
            let fitted = false;
            let selected = null;

            const icon = (cls) => L.divIcon({
                className: '', html: '<div class="tr-pin pin-truck ' + cls + '"><i class="bi bi-truck"></i></div>', iconSize: [34, 34], iconAnchor: [17, 17],
            });

            function markerClass(item) {
                const p = item.position;
                return [item.state === 'paused' ? 'is-paused' : '', p && p.lost ? 'is-lost' : '', p && p.outside ? 'is-outside' : ''].join(' ');
            }

            function alerts(item) {
                const p = item.position;
                const out = [];
                if (item.state === 'paused') { out.push('<span class="lv-alert is-pause"><i class="bi bi-pause-fill"></i> En pausa · ' + esc(item.pause_reason) + '</span>'); }
                if (!p) { out.push('<span class="lv-alert is-lost"><i class="bi bi-cloud-slash"></i> Todavía sin posición</span>'); }
                else {
                    if (p.lost) { out.push('<span class="lv-alert is-lost"><i class="bi bi-cloud-slash"></i> Sin señal hace ' + Math.round(p.seconds_ago / 60) + ' min</span>'); }
                    if (p.outside) { out.push('<span class="lv-alert is-out"><i class="bi bi-exclamation-octagon-fill"></i> Fuera de su zona</span>'); }
                    if (!p.lost && !p.outside && item.state !== 'paused') { out.push('<span class="lv-alert is-ok"><i class="bi bi-check-circle-fill"></i> En su zona</span>'); }
                }
                if (item.incidents > 0) { out.push('<span class="lv-alert is-pause"><i class="bi bi-exclamation-triangle-fill"></i> ' + item.incidents + (item.incidents === 1 ? ' incidencia' : ' incidencias') + '</span>'); }
                return out.join(' ');
            }

            function popup(item) {
                const p = item.position;
                return '<div class="tr-popup"><b>' + esc(item.zone) + '</b><br>' + esc(item.driver) + '<br><small>' + esc(item.vehicle) + ' · ' + esc(item.plate) + '</small>'
                    + (p ? '<br><small>Última posición: ' + esc(p.at) + (p.speed_kmh !== null ? ' · ' + p.speed_kmh + ' km/h' : '')
                        // Parado en el mismo lugar no llegan puntos nuevos, pero la app sigue enviando: se muestra la última señal.
                        + (p.seen_at !== p.at ? ' · última señal ' + esc(p.seen_at) : '') + '</small>' : '')
                    + '<br><a href="' + item.url + '">Ver el recorrido</a></div>';
            }

            function render() {
                const $list = $('#lvList').empty();

                if (items.length === 0) {
                    $list.append('<div class="lv-empty"><i class="bi bi-moon-stars"></i>No hay recorridos en curso en este momento.</div>');
                }

                items.forEach(function (item) {
                    $list.append(
                        '<div class="lv-card' + (selected === item.id ? ' is-active' : '') + '" data-id="' + item.id + '">'
                        + '<h3><span>' + esc(item.zone) + '</span><span class="tr-badge tr-' + item.state + '">' + esc(item.state_label) + '</span></h3>'
                        + '<p><i class="bi bi-person"></i> ' + esc(item.driver) + ' · <i class="bi bi-truck"></i> ' + esc(item.plate) + '</p>'
                        + '<p>Salió a las ' + esc(item.started_at) + ' · ' + esc(item.elapsed) + ' de recorrido</p>'
                        + '<div>' + alerts(item) + '</div>'
                        + '<p><a href="' + item.url + '">Ver el recorrido</a></p>'
                        + '</div>'
                    );
                });

                zonesLayer.clearLayers();
                markersLayer.clearLayers();

                items.forEach(function (item) {
                    if (item.polygon.length >= 3) {
                        L.polygon(item.polygon, { color: '#16a34a', weight: 2, fillColor: '#16a34a', fillOpacity: 0.08 }).addTo(zonesLayer);
                    }
                    if (item.position) {
                        markers[item.id] = L.marker([item.position.lat, item.position.lng], { icon: icon(markerClass(item)), zIndexOffset: 500 })
                            .bindPopup(popup(item)).addTo(markersLayer);
                    }
                });

                if (!fitted && items.length) { fit(); fitted = true; }
            }

            function fit() {
                const bounds = L.latLngBounds([]);
                items.forEach(function (item) {
                    if (item.position) { bounds.extend([item.position.lat, item.position.lng]); }
                    item.polygon.forEach(function (p) { bounds.extend(p); });
                });
                if (bounds.isValid()) { map.fitBounds(bounds, { padding: [40, 40], maxZoom: 16 }); }
            }

            function load() {
                $.getJSON(dataUrl).done(function (r) {
                    items = r.items;
                    $('#lvUpdated').text('Actualizado a las ' + r.updated_at);
                    render();
                }).fail(function () {
                    $('#lvUpdated').text('No se pudo actualizar; se reintentará.');
                });
            }

            $(document).on('click', '.lv-card', function (e) {
                if ($(e.target).closest('a').length) { return; }
                selected = Number($(this).data('id'));
                const marker = markers[selected];
                $('.lv-card').removeClass('is-active');
                $(this).addClass('is-active');
                if (marker) { map.flyTo(marker.getLatLng(), Math.max(map.getZoom(), 16)); marker.openPopup(); }
            });
            $('#btnFit').on('click', fit);

            load();
            setInterval(load, 10000);
        });
    </script>
@stop
