@extends('adminlte::page')

@section('title', 'Recorrido #' . $tour->id)

@section('plugins.Leaflet', true)

@section('css')
    @include('admin.tours.partials.styles')
@stop

@php
    use App\Support\Duration;

    $live = ! $tour->isFinished();
    $total = $tour->durationSeconds();
@endphp

@section('content')
    <div class="page-head">
        <div>
            <p class="eyebrow">Monitoreo · Recorridos</p>
            <h1>Recorrido #{{ $tour->id }} · {{ $programming->zone->name }}</h1>
            <p class="lead">
                {{ mb_strtolower($programming->date->translatedFormat('l')) }} {{ $programming->date->format('d/m/Y') }}
                · turno {{ $programming->schedule->name }} · {{ $programming->vehicle->name }} ({{ $programming->vehicle->plate }})
            </p>
        </div>
        <div class="page-actions">
            <span class="tr-badge tr-{{ $tour->state() }}" id="trState">{{ $stateLabel }}</span>
            @if ($live)
                @routecan('admin.tours.live')
                    <a href="{{ route('admin.tours.live') }}" class="btn btn-outline-primary"><i class="bi bi-broadcast me-1"></i>Todos en vivo</a>
                @endroutecan
            @endif
            <a href="{{ $backUrl }}" class="btn btn-ghost"><i class="bi bi-arrow-left me-1"></i>{{ $backLabel }}</a>
        </div>
    </div>

    <div class="tr-layout">
        <div class="card tr-map-card">
            <div class="card-body">
                <div id="trMap" class="tr-map"></div>
                <div class="tr-legend">
                    <span><i class="lg-route"></i>Ruta dentro de la zona</span>
                    <span><i class="lg-out"></i>Ruta fuera de la zona</span>
                    <span><i class="lg-zone"></i>Zona asignada</span>
                    @if ($live)
                        <span class="ms-auto" id="trLiveNote"><i class="bi bi-broadcast"></i> En vivo · se actualiza cada 10 s (<span id="stUpdated">{{ now()->format('H:i:s') }}</span>)</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="tr-side">
            <div class="card">
                <div class="card-body">
                    <h2 class="card-title">Resumen</h2>
                    <div class="tr-stats">
                        <div class="tr-stat"><b>{{ $tour->started_at->format('H:i') }}</b><small>Inicio · {{ $tour->started_at->format('d/m/Y') }}</small></div>
                        <div class="tr-stat">
                            @if ($live)
                                <b id="stElapsed">En curso</b><small>Fin</small>
                            @else
                                <b>{{ $tour->finished_at->format('H:i') }}</b><small>Fin · {{ Duration::human((int) $total) }}</small>
                            @endif
                        </div>
                        <div class="tr-stat"><b id="stDistance">{{ Duration::km($distance) }}</b><small>Distancia</small></div>
                        <div class="tr-stat"><b id="stPoints">{{ $pointsCount }}</b><small>Puntos del GPS</small></div>
                        <div class="tr-stat"><b>{{ Duration::human($tour->movingSeconds()) }}</b><small>En movimiento</small></div>
                        <div class="tr-stat"><b>{{ $tour->pausedSeconds() > 0 ? Duration::human($tour->pausedSeconds()) : '—' }}</b><small>En pausa</small></div>
                        <div class="tr-stat {{ $insidePct !== null && $insidePct < 80 ? 'is-warn' : '' }}">
                            <b id="stInside">{{ $insidePct !== null ? $insidePct . ' %' : '—' }}</b>
                            <small>{{ $polygonDrawn ? 'Dentro de la zona' : 'Zona sin dibujar' }}</small>
                        </div>
                        <div class="tr-stat {{ $tour->incidents->isNotEmpty() ? 'is-warn' : '' }}"><b id="stIncidents">{{ $tour->incidents->count() }}</b><small>Incidencias</small></div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h2 class="card-title">Personal</h2>
                    <ul class="tr-list">
                        @foreach ($crew as $person)
                            <li>
                                <span class="tr-ico"><i class="bi {{ $person->id === $programming->driver_id ? 'bi-person-badge' : 'bi-person' }}"></i></span>
                                <span>{{ $person->full_name }}<small>{{ $person->id === $programming->driver_id ? 'Conductor' : 'Ayudante' }}</small></span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            @if ($tour->isFinished())
                <div class="card">
                    <div class="card-body">
                        <h2 class="card-title">Observación del conductor</h2>
                        <p class="tr-note-box">{{ $tour->observation }}</p>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-body">
                    <h2 class="card-title">Pausas</h2>
                    @forelse ($tour->pauses as $pause)
                        <ul class="tr-list">
                            <li>
                                <span class="tr-ico"><i class="bi bi-pause-fill"></i></span>
                                <span>
                                    {{ $pause->reason_label }}
                                    <small>
                                        {{ $pause->started_at->format('H:i') }} – {{ $pause->ended_at ? $pause->ended_at->format('H:i') : 'sigue en pausa' }}
                                        · {{ Duration::human($pause->seconds()) }}
                                    </small>
                                </span>
                            </li>
                        </ul>
                    @empty
                        <p class="tr-empty">El conductor no hizo pausas.</p>
                    @endforelse
                </div>
            </div>

            {{-- Cómo calificaron el servicio los vecinos de la zona (desde la app del ciudadano). Solo tiene sentido cuando el recorrido terminó. --}}
            <div class="card">
                <div class="card-body">
                    <h2 class="card-title">Calificación de los vecinos</h2>
                    @if ($ratings->isEmpty())
                        <p class="tr-empty">{{ $tour->isFinished() ? 'Ningún vecino calificó este recorrido todavía.' : 'Los vecinos podrán calificarlo cuando termine.' }}</p>
                    @else
                        <div class="tr-rating-head">
                            <b>{{ number_format($ratingAvg, 1) }}</b>
                            <span class="tr-stars" aria-label="{{ $ratingAvg }} de 5 estrellas">
                                @for ($i = 1; $i <= 5; $i++)<i class="bi {{ $ratingAvg >= $i - 0.25 ? 'bi-star-fill' : ($ratingAvg >= $i - 0.75 ? 'bi-star-half' : 'bi-star') }}"></i>@endfor
                            </span>
                            <small>{{ $ratings->count() }} {{ $ratings->count() === 1 ? 'calificación' : 'calificaciones' }}</small>
                        </div>
                        <ul class="tr-list" id="trRatings">
                            @foreach ($ratings->take(20) as $rating)
                                <li>
                                    <span class="tr-ico is-rate"><i class="bi bi-star-fill"></i></span>
                                    <span>
                                        <b>{{ $rating->stars }} / 5</b>
                                        <small>{{ $rating->citizen?->full_name ?? 'Ciudadano' }} · {{ $rating->updated_at->format('d/m/Y H:i') }}</small>
                                        @if ($rating->comment) <span>{{ $rating->comment }}</span> @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($ratings->count() > 20)
                            <p class="tr-empty">Se muestran las 20 más recientes.</p>
                        @endif
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h2 class="card-title">Incidencias</h2>
                    <ul class="tr-list" id="trIncidents">
                        @forelse ($tour->incidents as $incident)
                            <li id="incident-{{ $incident->id }}">
                                <span class="tr-ico is-inc"><i class="bi bi-exclamation-triangle-fill"></i></span>
                                <span>
                                    <b>{{ $incident->type_label }}</b>
                                    <small>{{ $incident->reported_at->format('H:i') }}@if ($incident->hasLocation()) · <a href="#" class="js-focus-incident" data-id="{{ $incident->id }}">Ver dónde ocurrió</a>@endif</small>
                                    @if ($incident->note) <span>{{ $incident->note }}</span> @endif
                                    @if ($incident->hasPhoto())
                                        <a href="{{ route('admin.incidents.photo', $incident) }}" target="_blank" rel="noopener">
                                            <img class="inc-thumb" loading="lazy" alt="Foto de la incidencia" src="{{ route('admin.incidents.photo', $incident) }}">
                                        </a>
                                    @endif
                                </span>
                            </li>
                        @empty
                            <li class="tr-empty-row"><span class="tr-empty">El conductor no reportó incidencias.</span></li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
    </div>
@stop

@section('js')
    <script>
        $(function () {
            const data = @json($payload);
            const esc = (text) => $('<div>').text(text ?? '').html();
            const km = (meters) => (meters / 1000).toFixed(1).replace('.', ',') + ' km';

            const map = L.map('trMap', { zoomControl: true });
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
            map.setView([-6.7714, -79.8409], 14);

            const zoneLayer = data.zone.length >= 3
                ? L.polygon(data.zone, { color: '#16a34a', weight: 2, fillColor: '#16a34a', fillOpacity: 0.12 }).addTo(map)
                : null;
            const routeLayer = L.layerGroup().addTo(map);
            const endsLayer = L.layerGroup().addTo(map);
            const incidentLayer = L.layerGroup().addTo(map);
            const incidentMarkers = {};

            let points = data.points.slice(); // [id, lat, lng, fuera(1/0), hora, segundos]

            const pin = (cls, icon) => L.divIcon({
                className: '', html: '<div class="tr-pin ' + cls + '"><i class="bi ' + icon + '"></i></div>',
                iconSize: [34, 34], iconAnchor: [17, 17],
            });
            const style = (outside) => ({ color: outside ? '#e11d48' : '#0372ae', weight: 5, opacity: 0.9, lineJoin: 'round' });

            // La ruta se dibuja por tramos: en azul lo que está dentro de la zona y en rojo lo que quedó fuera.
            function drawRoute() {
                routeLayer.clearLayers();
                endsLayer.clearLayers();

                if (points.length === 0) { return; }

                let run = [];
                let outside = null;

                points.forEach(function (p) {
                    const flag = p[3] === 1;
                    if (outside === null) { outside = flag; }
                    if (flag !== outside) {
                        if (run.length > 1) { L.polyline(run, style(outside)).addTo(routeLayer); }
                        run = [run[run.length - 1]]; // el nuevo tramo sale del último punto: sin huecos
                        outside = flag;
                    }
                    run.push([p[1], p[2]]);
                });
                if (run.length > 1) { L.polyline(run, style(outside)).addTo(routeLayer); }

                const first = points[0];
                const last = points[points.length - 1];
                L.marker([first[1], first[2]], { icon: pin('pin-start', 'bi-play-fill'), zIndexOffset: 400 }).bindTooltip('Inicio · ' + first[4]).addTo(endsLayer);

                if (data.live) {
                    L.marker([last[1], last[2]], { icon: pin('pin-truck' + (data.state === 'paused' ? ' is-paused' : ''), 'bi-truck'), zIndexOffset: 800 })
                        .bindTooltip('Última posición · ' + last[4]).addTo(endsLayer);
                } else if (points.length > 1) {
                    L.marker([last[1], last[2]], { icon: pin('pin-end', 'bi-flag-fill'), zIndexOffset: 400 }).bindTooltip('Fin · ' + last[4]).addTo(endsLayer);
                }
            }

            function incidentPopup(i) {
                return '<div class="tr-popup"><b>' + esc(i.label) + '</b><br><small>' + esc(i.time) + '</small>'
                    + (i.note ? '<div>' + esc(i.note) + '</div>' : '')
                    + (i.photo ? '<a href="' + i.photo + '" target="_blank" rel="noopener"><img src="' + i.photo + '" alt="Foto de la incidencia"></a>' : '')
                    + '</div>';
            }

            function addIncidentMarker(i) {
                if (i.lat === null || i.lng === null || incidentMarkers[i.id]) { return; }
                incidentMarkers[i.id] = L.marker([i.lat, i.lng], { icon: pin('pin-inc', 'bi-exclamation-triangle-fill'), zIndexOffset: 600 })
                    .bindPopup(incidentPopup(i), { minWidth: 200 }).addTo(incidentLayer);
            }

            data.incidents.forEach(addIncidentMarker);

            // Una incidencia que el conductor reporta con el recorrido abierto: se agrega a la lista y al mapa sin recargar la página.
            function addIncidentRow(i) {
                if (document.getElementById('incident-' + i.id)) { return; }
                $('#trIncidents .tr-empty-row').remove();
                $('#trIncidents').append(
                    '<li id="incident-' + i.id + '" class="is-new"><span class="tr-ico is-inc"><i class="bi bi-exclamation-triangle-fill"></i></span><span>'
                    + '<b>' + esc(i.label) + '</b><small>' + esc(i.time)
                    + (i.lat !== null && i.lng !== null ? ' · <a href="#" class="js-focus-incident" data-id="' + i.id + '">Ver dónde ocurrió</a>' : '') + '</small>'
                    + (i.note ? '<span>' + esc(i.note) + '</span>' : '')
                    + (i.photo ? '<a href="' + i.photo + '" target="_blank" rel="noopener"><img class="inc-thumb" loading="lazy" alt="Foto de la incidencia" src="' + i.photo + '"></a>' : '')
                    + '</span></li>'
                );
                addIncidentMarker(i);
            }

            function focusIncident(id) {
                const marker = incidentMarkers[id];
                if (!marker) { return; }
                map.flyTo(marker.getLatLng(), Math.max(map.getZoom(), 17));
                marker.openPopup();
            }

            function fitAll() {
                const bounds = L.latLngBounds([]);
                points.forEach(function (p) { bounds.extend([p[1], p[2]]); });
                Object.values(incidentMarkers).forEach(function (m) { bounds.extend(m.getLatLng()); });
                if (zoneLayer) { bounds.extend(zoneLayer.getBounds()); }
                if (bounds.isValid()) { map.fitBounds(bounds, { padding: [30, 30], maxZoom: 17 }); }
            }

            drawRoute();
            fitAll();

            $(document).on('click', '.js-focus-incident', function (e) { e.preventDefault(); focusIncident($(this).data('id')); });

            // Si se llegó desde la lista de incidencias (#incident-12): se resalta y se abre en el mapa.
            const match = /^#incident-(\d+)$/.exec(window.location.hash);
            if (match) {
                $('#incident-' + match[1]).addClass('is-target')[0]?.scrollIntoView({ block: 'center' });
                setTimeout(function () { focusIncident(Number(match[1])); }, 400);
            }

            // Recorrido en curso: cada 10 s trae los puntos nuevos y mueve el vehículo.
            if (data.live) {
                const poll = function () {
                    const lastId = points.reduce(function (max, p) { return Math.max(max, p[0]); }, 0);

                    $.getJSON(data.trackUrl, { after: lastId }).done(function (r) {
                        if (r.state === 'finished') {
                            clearInterval(timer);
                            window.location.reload(); // la distancia final, la observación y las pausas se leen de la página
                            return;
                        }
                        if (r.points.length) {
                            points = points.concat(r.points).sort(function (a, b) { return (a[5] - b[5]) || (a[0] - b[0]); });
                            data.state = r.state;
                            drawRoute();
                        } else if (data.state !== r.state) {
                            data.state = r.state;
                            drawRoute();
                        }
                        $('#trState').attr('class', 'tr-badge tr-' + r.state).text(r.state_label + (r.pause_reason ? ' · ' + r.pause_reason : ''));
                        $('#stDistance').text(km(r.distance_m));
                        $('#stPoints').text(r.points_total);
                        $('#stInside').text(r.inside_pct === null ? '—' : r.inside_pct + ' %');
                        $('#stIncidents').text(r.incidents_total).closest('.tr-stat').toggleClass('is-warn', r.incidents_total > 0);
                        (r.incidents || []).forEach(addIncidentRow);
                        $('#stUpdated').text(r.updated_at);
                    });
                };
                const timer = setInterval(poll, 10000);
            }
        });
    </script>
@stop
