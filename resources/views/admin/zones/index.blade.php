@extends('adminlte::page')

@section('title', 'Zonas | Sistema RSU')

@section('plugins.Datatables', true)
@section('plugins.Leaflet', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Programación',
        'title' => 'Zonas',
        'lead' => 'Áreas de recolección dibujadas en el mapa; se usarán para armar las programaciones.',
        'button' => 'Nueva zona',
        'extra' => '<button type="button" class="btn btn-outline-primary" id="btnZoneMap"><i class="bi bi-map me-1"></i>Ver mapa de zonas</button>',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Distrito</th>
                        <th>Provincia</th>
                        <th>Departamento</th>
                        <th>Descripción</th>
                        <th>Coordenadas</th>
                        <th>Estado</th>
                        <th>Registro</th>
                        <th>Modificación</th>
                        <th width="140"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer', ['size' => 'drawer-xl'])

    @include('admin.zones.partials.explorer')

    {{-- Visor del perímetro de una zona --}}
    <div class="modal fade" id="zoneViewer" tabindex="-1" aria-labelledby="zvTitle" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content zv">
                <div class="zv-head">
                    <div class="zv-icon"><i class="bi bi-geo-alt"></i></div>
                    <div class="zv-heading">
                        <h2 id="zvTitle"></h2>
                        <p id="zvPlace"></p>
                    </div>
                    <span class="zv-state" id="zvState"></span>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="zv-body">
                    <aside class="zv-side">
                        <div class="zv-stats">
                            <div class="zv-stat"><span>Puntos</span><b id="zvPoints"></b></div>
                            <div class="zv-stat"><span>Residuos</span><b id="zvWaste"></b></div>
                            <div class="zv-stat"><span>Área</span><b id="zvArea"></b></div>
                            <div class="zv-stat"><span>Departamento</span><b id="zvDepartment"></b></div>
                        </div>
                        <div class="zv-block">
                            <div class="zv-label">Descripción</div>
                            <p id="zvDescription"></p>
                        </div>
                        <div class="zv-block">
                            <div class="zv-label">Coordenadas del perímetro</div>
                            <table class="zv-table">
                                <thead><tr><th>#</th><th>Latitud</th><th>Longitud</th></tr></thead>
                                <tbody id="zvCoords"></tbody>
                            </table>
                        </div>
                    </aside>
                    <div class="zv-map"><div id="zvMap"></div></div>
                </div>
            </div>
        </div>
    </div>
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.zones',
        'icon' => 'bi-geo-alt',
        'titleNew' => 'Nueva zona',
        'titleEdit' => 'Editar zona',
        'columns' => [
            'name',
            ['data' => 'district.name', 'name' => 'district.name'],
            ['data' => 'province.name', 'name' => 'province.name'],
            ['data' => 'department.name', 'name' => 'department.name'],
            'description',
            ['data' => 'coords_count', 'name' => 'coords_count', 'searchable' => false],
            'status',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[0, 'asc']],
    ])
    <script>
        $(function () {
            const TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
            const ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>';
            const DEFAULT_CENTER = [-6.7585, -79.8400]; // José Leonardo Ortiz
            const COLOR_OWN = '#6d28d9';
            const COLOR_REF = '#c1121f';

            // Textos de Leaflet.draw en español.
            // (Leaflet.draw 1.0.4 usa una variable global sin declarar al mostrar el área mientras se dibuja.)
            window.type = '';
            L.drawLocal.draw.toolbar.actions = { title: 'Cancelar el dibujo', text: 'Cancelar' };
            L.drawLocal.draw.toolbar.finish = { title: 'Terminar el dibujo', text: 'Terminar' };
            L.drawLocal.draw.toolbar.undo = { title: 'Borrar el último punto', text: 'Borrar último punto' };
            L.drawLocal.draw.toolbar.buttons.polygon = 'Dibujar el perímetro de la zona';
            L.drawLocal.draw.handlers.polygon.tooltip = {
                start: 'Haga clic para empezar a dibujar la zona.',
                cont: 'Haga clic para continuar el dibujo.',
                end: 'Haga clic en el primer punto para cerrar la zona.'
            };
            L.drawLocal.draw.handlers.polygon.error = '<strong>Error:</strong> los lados del perímetro no pueden cruzarse.';
            L.drawLocal.edit.toolbar.actions = {
                save: { title: 'Guardar los cambios', text: 'Guardar' },
                cancel: { title: 'Descartar los cambios', text: 'Cancelar' },
                clearAll: { title: 'Borrar el perímetro', text: 'Borrar todo' }
            };
            L.drawLocal.edit.toolbar.buttons = {
                edit: 'Ajustar el perímetro', editDisabled: 'No hay perímetro para ajustar',
                remove: 'Borrar el perímetro', removeDisabled: 'No hay perímetro para borrar'
            };
            L.drawLocal.edit.handlers.edit.tooltip = { text: 'Arrastre los puntos para ajustar el perímetro.', subtext: 'Pulse «Cancelar» para deshacer.' };
            L.drawLocal.edit.handlers.remove.tooltip = { text: 'Haga clic en el perímetro para borrarlo.' };

            const round7 = (n) => Math.round(Number(n) * 1e7) / 1e7;
            const validNumber = (v) => v !== null && v !== '' && !isNaN(Number(v));

            // =====================================================================================================
            // Formulario: mapa para trazar el perímetro + lista de coordenadas
            // =====================================================================================================
            // El formulario llega por AJAX y se muestra en el panel lateral: el mapa solo puede medirse cuando el
            // panel ya está visible, por eso se espera a su evento «shown».
            window.zoneFormReady = function () {
                $('#formDrawer').one('shown.bs.offcanvas', initFormMap);
            };

            function initFormMap() {
                const el = document.getElementById('zoneMap');
                if (!el) {
                    return;
                }

                const references = JSON.parse(el.dataset.refs || '[]');
                // Cada fila es [latitud, longitud]; una fila nueva puede estar vacía (null) hasta que se la complete.
                let rows = JSON.parse(el.dataset.points || '[]');

                const map = L.map(el, { zoomControl: true }).setView(DEFAULT_CENTER, 14);
                L.tileLayer(TILES, { maxZoom: 19, attribution: ATTRIBUTION }).addTo(map);

                // Zonas ya creadas: se muestran como referencia para no dibujar encima.
                const refLayer = L.featureGroup().addTo(map);
                references.forEach(function (zone) {
                    L.polygon(zone.points, { color: COLOR_REF, weight: 2, fillColor: '#ef4444', fillOpacity: 0.16 })
                        .bindTooltip(zone.name, { sticky: true, className: 'zone-tip' })
                        .addTo(refLayer);
                });

                const drawn = L.featureGroup().addTo(map);
                const $points = $('#zonePoints');

                map.addControl(new L.Control.Draw({
                    position: 'topleft',
                    draw: {
                        polygon: { allowIntersection: false, showArea: true, shapeOptions: { color: COLOR_OWN, weight: 3, fillOpacity: 0.2 } },
                        polyline: false, rectangle: false, circle: false, marker: false, circlemarker: false
                    },
                    edit: { featureGroup: drawn, remove: true }
                }));

                // ---- Estado ⇄ pantalla ----------------------------------------------------------------------
                function validPoints() {
                    return rows.filter((r) => r && validNumber(r[0]) && validNumber(r[1])).map((r) => [Number(r[0]), Number(r[1])]);
                }

                function drawPolygon() {
                    drawn.clearLayers();
                    const pts = validPoints();
                    if (pts.length >= 3) {
                        drawn.addLayer(L.polygon(pts, { color: COLOR_OWN, weight: 3, fillOpacity: 0.2 }));
                    } else if (pts.length === 2) {
                        drawn.addLayer(L.polyline(pts, { color: COLOR_OWN, weight: 3, dashArray: '6 6' }));
                    }
                }

                // ---- Área ------------------------------------------------------------------------------------
                // Misma fórmula que el servidor (ZoneGeometry::areaSquareMeters): los grados se pasan a metros en un plano
                // local (según la latitud media) y se aplica la fórmula del área de un polígono.
                const EARTH_RADIUS = 6371008.8;

                function areaKm2Of(pts) {
                    if (pts.length < 3) {
                        return 0;
                    }
                    const lat0 = (pts.reduce((sum, p) => sum + p[0], 0) / pts.length) * Math.PI / 180;
                    const plane = pts.map((p) => [p[1] * Math.PI / 180 * EARTH_RADIUS * Math.cos(lat0), p[0] * Math.PI / 180 * EARTH_RADIUS]);
                    let sum = 0;
                    plane.forEach(function (p, i) {
                        const q = plane[(i + 1) % plane.length];
                        sum += p[0] * q[1] - q[0] * p[1];
                    });

                    return Math.abs(sum) / 2 / 1e6;
                }

                const $area = $('#zoneArea');

                // El mapa ampliado tiene su propio campo de área (barra superior): los dos campos muestran siempre el mismo
                // valor, y se puede ajustar desde cualquiera de los dos.
                const $barArea = $('#zmwAreaInput');

                function showAreaHa() {
                    const km2 = parseFloat($area.val());
                    $('#zoneAreaHa, #zmwAreaHa').text(isNaN(km2) ? '' : 'Equivale a ≈ ' + (km2 * 100).toLocaleString('es-PE', { maximumFractionDigits: 2 }) + ' ha');
                    if (!$barArea.is(':focus')) {
                        $barArea.val($area.val());
                    }
                }

                // Cantidad de coordenadas, en el formulario y en la barra del mapa ampliado.
                function refreshStats(pts) {
                    const n = pts.length;
                    $('#zoneCount, #zmwCount').text(n + (n === 1 ? ' coordenada' : ' coordenadas'));
                }

                // El campo de área se llena con el cálculo. El usuario puede escribir otro valor sin que cambie el dibujo
                // (ningún evento va del campo al mapa); cada vez que cambia el dibujo se recalcula y reemplaza lo escrito.
                function setCalculatedArea(pts) {
                    $area.val(pts.length >= 3 ? areaKm2Of(pts).toFixed(4) : '');
                    showAreaHa();
                }

                $area.on('input', showAreaHa);

                $barArea.on('input', function () {
                    $area.val(this.value);
                    showAreaHa();
                });

                // Enter confirma el valor, pero no envía el formulario con el mapa ampliado abierto.
                $barArea.on('keydown', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        this.blur();
                    }
                });

                function publish() {
                    const pts = validPoints();
                    $points.val(JSON.stringify(pts)).trigger('change');
                    refreshStats(pts);
                    setCalculatedArea(pts);
                }

                function renderRows() {
                    const $list = $('#zoneCoords').empty();

                    rows.forEach(function (row, i) {
                        const $row = $('<div class="coord-row">').attr('data-index', i);
                        $row.append($('<span class="coord-n">').text(i + 1));
                        $row.append($('<input type="text" class="form-control coord-lat" inputmode="decimal" placeholder="Latitud">').val(row[0] ?? ''));
                        $row.append($('<input type="text" class="form-control coord-lng" inputmode="decimal" placeholder="Longitud">').val(row[1] ?? ''));
                        $row.append('<button type="button" class="btn-icon btn-icon-delete coord-del" title="Eliminar esta coordenada"><i class="bi bi-trash3"></i></button>');
                        $list.append($row);
                    });

                    if (!rows.length) {
                        $list.append('<div class="coord-empty">Todavía no hay coordenadas.</div>');
                    }
                }

                // Cambia la lista (dibujo, borrado, fila nueva): se redibuja todo.
                function setRows(next, fit) {
                    rows = next;
                    renderRows();
                    drawPolygon();
                    publish();
                    if (fit && drawn.getLayers().length) {
                        map.fitBounds(drawn.getBounds(), { padding: [30, 30], maxZoom: 17 });
                    }
                }

                // ---- Eventos del mapa -------------------------------------------------------------------------
                map.on(L.Draw.Event.CREATED, function (e) {
                    // Un perímetro por zona: el nuevo reemplaza al anterior.
                    drawChanged = true;
                    setRows(e.layer.getLatLngs()[0].map((ll) => [round7(ll.lat), round7(ll.lng)]), false);
                });

                map.on(L.Draw.Event.EDITED, function () {
                    drawChanged = true;
                    drawn.eachLayer(function (layer) {
                        if (layer.getLatLngs) {
                            rows = layer.getLatLngs()[0].map((ll) => [round7(ll.lat), round7(ll.lng)]);
                        }
                    });
                    renderRows();
                    publish();
                });

                map.on(L.Draw.Event.DELETED, function () {
                    if (!drawn.getLayers().length) {
                        setRows([], false);
                    }
                });

                // ---- Mientras se dibuja o se ajusta: el área se muestra provisional, punto por punto -------------------
                let drawing = false;      // ¿hay una herramienta de dibujo o de ajuste activa?
                let editing = false;      // ¿es la de ajuste (editar los puntos del perímetro)?
                let drawChanged = false;  // ¿terminó cambiando el dibujo? (si se cancela, el campo vuelve a su valor)
                let areaBefore = null;

                map.on('draw:drawstart draw:editstart', function (e) {
                    drawing = true;
                    editing = e.type === 'draw:editstart';
                    drawChanged = false;
                    areaBefore = $area.val();
                });

                map.on('draw:drawstop draw:editstop', function () {
                    drawing = false;
                    editing = false;
                    if (!drawChanged && areaBefore !== null) {
                        $area.val(areaBefore);
                        showAreaHa();
                    }
                    areaBefore = null;
                    refreshStats(validPoints());
                });

                function provisional(latlngs) {
                    const pts = latlngs.map((ll) => [ll.lat, ll.lng]);
                    refreshStats(pts);
                    setCalculatedArea(pts);
                }

                map.on('draw:drawvertex', function (e) {
                    provisional(e.layers.getLayers().map((marker) => marker.getLatLng()));
                });

                map.on('draw:editvertex', function (e) {
                    provisional(e.poly.getLatLngs()[0]);
                });

                // ---- Ampliar el mapa --------------------------------------------------------------------------
                // El mismo mapa (y el mismo dibujo) pasa a ocupar casi toda la pantalla: solo cambia una clase CSS.
                const $mapWrap = $('#zoneMapWrap');

                function setExpanded(on) {
                    $mapWrap.toggleClass('is-expanded', on);
                    map.invalidateSize();
                    setTimeout(() => map.invalidateSize(), 120);
                }

                // Mientras hay un dibujo en curso o se están ajustando los puntos del perímetro no se deja salir del mapa
                // ampliado: primero hay que terminar, guardar o cancelar, porque si no el trabajo se perdería sin que el
                // usuario lo note.
                let warningOpen = false;

                function warnUnfinished() {
                    if (warningOpen) {
                        return;
                    }
                    warningOpen = true;
                    Swal.fire({
                        icon: 'warning',
                        title: editing ? 'Guarde los cambios del perímetro' : 'Termine el dibujo del perímetro',
                        html: editing
                            ? 'Está ajustando los puntos del perímetro. Pulse <b>Guardar</b> en el mapa para conservar los cambios ' +
                                '(o <b>Cancelar</b> para descartarlos) y luego podrá cerrar el mapa.'
                            : 'Hay un dibujo en curso. Cierre el perímetro haciendo clic en el primer punto (o pulse <b>Terminar</b>), ' +
                                'o pulse <b>Cancelar</b> en el mapa para descartarlo, y luego podrá cerrar el mapa.',
                        confirmButtonText: 'Entendido',
                        confirmButtonColor: '#0372ae',
                        customClass: { container: 'swal-over-map' },
                        // El panel lateral de Bootstrap le quita el foco al aviso: sin esto Esc y Enter no lo cierran.
                        keydownListenerCapture: true,
                        didClose: () => { warningOpen = false; }
                    });
                }

                // Esc sirve para cerrar el aviso, no para cancelar el dibujo que el aviso protege (Leaflet.draw lo cancelaría
                // al soltar la tecla): mientras el aviso está abierto se le oculta ese evento.
                if (window.zoneEscGuard) {
                    document.removeEventListener('keyup', window.zoneEscGuard, true);
                }
                window.zoneEscGuard = function (e) {
                    if (warningOpen && e.key === 'Escape') {
                        e.stopImmediatePropagation();
                    }
                };
                document.addEventListener('keyup', window.zoneEscGuard, true);

                $('#zoneExpand').on('click', () => setExpanded(true));
                $('#zoneCollapse').on('click', function () {
                    if (drawing) {
                        warnUnfinished();
                        return;
                    }
                    setExpanded(false);
                });

                // Esc cierra el mapa ampliado. Si hay un dibujo en curso, Esc lo cancela (lo hace Leaflet.draw); si se están
                // ajustando los puntos, avisa de que hay que guardar primero.
                $(document).off('keydown.zoneMap').on('keydown.zoneMap', function (e) {
                    if (e.key !== 'Escape' || !$mapWrap.hasClass('is-expanded') || warningOpen || Swal.isVisible()) {
                        return;
                    }
                    if (editing) {
                        e.preventDefault();
                        warnUnfinished();
                    } else if (!drawing) {
                        e.preventDefault();
                        setExpanded(false);
                    }
                });

                // ---- Eventos de la lista de coordenadas -----------------------------------------------------
                const $coords = $('#zoneCoords');

                $coords.on('input', '.coord-lat, .coord-lng', function () {
                    const i = Number($(this).closest('.coord-row').attr('data-index'));
                    const value = this.value.trim().replace(',', '.');

                    rows[i] = rows[i] || [null, null];
                    rows[i][$(this).hasClass('coord-lat') ? 0 : 1] = value === '' ? null : value;
                    $(this).toggleClass('is-invalid', value !== '' && !validNumber(value));

                    drawPolygon();
                    publish();
                });

                $coords.on('click', '.coord-del', function () {
                    const i = Number($(this).closest('.coord-row').attr('data-index'));
                    setRows(rows.filter((_, index) => index !== i), false);
                });

                $('#zoneAddPoint').on('click', function () {
                    setRows(rows.concat([[null, null]]), false);
                    $coords.find('.coord-lat').last().trigger('focus');
                });

                $('#zoneClear').on('click', function () {
                    setRows([], false);
                    $('#zoneSearchResults').prop('hidden', true).empty();
                });

                // ---- Selectores en cascada: departamento → provincia → distrito --------------------------------
                function fillSelect($select, items, selectedId) {
                    $select.empty();
                    items.forEach((item) => $select.append($('<option>').val(item.id).text(item.name)));
                    if (selectedId) {
                        $select.val(selectedId);
                    }
                }

                $('#zoneDepartment').on('change', function () {
                    $.getJSON(@json(route('admin.ubigeo.provinces')), { department_id: this.value }).done(function (provinces) {
                        fillSelect($('#zoneProvince'), provinces);
                        $('#zoneProvince').trigger('change');
                    });
                });

                $('#zoneProvince').on('change', function () {
                    $.getJSON(@json(route('admin.ubigeo.districts')), { province_id: this.value }).done(function (districts) {
                        fillSelect($('#zoneDistrict'), districts);
                        $('#zoneDistrict').trigger('change');
                    });
                });

                // ---- Búsqueda de direcciones (OpenStreetMap / Nominatim), acotada al distrito elegido ---------------
                let marker = null;

                function place() {
                    return ['#zoneDistrict', '#zoneProvince', '#zoneDepartment']
                        .map((id) => $(id + ' option:selected').text().trim()).filter(Boolean).join(', ');
                }

                function showPlace(lat, lng, label) {
                    if (marker) {
                        map.removeLayer(marker);
                    }
                    marker = L.marker([lat, lng]).addTo(map).bindPopup(esc(label)).openPopup();
                    map.setView([lat, lng], Math.max(map.getZoom(), 17));
                }

                function search(query, onFound) {
                    // Política de uso de Nominatim: una consulta por acción del usuario (no al escribir cada letra).
                    return $.getJSON('https://nominatim.openstreetmap.org/search', {
                        format: 'jsonv2', limit: 5, countrycodes: 'pe', 'accept-language': 'es', q: [query, place(), 'Perú'].filter(Boolean).join(', ')
                    }).done(onFound);
                }

                function runSearch() {
                    const text = $('#zoneSearch').val().trim();
                    const $results = $('#zoneSearchResults').empty().prop('hidden', true);
                    if (text.length < 3) {
                        return;
                    }

                    search(text, function (found) {
                        $results.prop('hidden', false);
                        if (!found.length) {
                            $results.append('<div class="zone-result-empty">Sin resultados dentro del distrito.</div>');
                        }
                        found.forEach(function (item) {
                            $('<button type="button" class="zone-result">').text(item.display_name)
                                .on('click', function () {
                                    $results.prop('hidden', true);
                                    showPlace(Number(item.lat), Number(item.lon), item.display_name);
                                }).appendTo($results);
                        });
                    }).fail(function () {
                        $results.prop('hidden', false).append('<div class="zone-result-empty">No se pudo consultar el buscador. Intente de nuevo.</div>');
                    });
                }

                $('#zoneSearchBtn').on('click', runSearch);
                $('#zoneSearch').on('keydown', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        runSearch();
                    }
                });

                // Al cambiar de distrito, el mapa se centra en él (solo si todavía no hay un perímetro dibujado).
                $('#zoneDistrict').on('change', function () {
                    if (validPoints().length) {
                        return;
                    }
                    search('', function (found) {
                        if (found.length) {
                            map.setView([Number(found[0].lat), Number(found[0].lon)], 14);
                        }
                    });
                });

                // ---- Arranque --------------------------------------------------------------------------------
                renderRows();
                drawPolygon();
                refreshStats(validPoints());
                showAreaHa();
                map.invalidateSize();

                const focus = drawn.getLayers().length ? drawn : (refLayer.getLayers().length ? refLayer : null);
                if (focus) {
                    map.fitBounds(focus.getBounds(), { padding: [24, 24], maxZoom: 16 });
                }
            }

            // =====================================================================================================
            // Visor: perímetro de una zona
            // =====================================================================================================
            const viewerEl = document.getElementById('zoneViewer');
            const viewer = bootstrap.Modal.getOrCreateInstance(viewerEl);
            let viewerMap = null;
            let viewerLayer = null;
            const showUrl = @json(route('admin.zones.show', '__ID__'));

            function esc(text) {
                return $('<div>').text(text ?? '').html();
            }

            function fillViewer(zone) {
                $('#zvTitle').text(zone.name);
                $('#zvPlace').text(zone.district + ' · ' + zone.province);
                $('#zvState').text(zone.status ? 'Activa' : 'Inactiva').toggleClass('is-off', !zone.status);
                $('#zvPoints').text(zone.points.length);
                $('#zvWaste').text(zone.avg_waste === null ? 'N/A' : Number(zone.avg_waste).toLocaleString('es-PE') + ' kg/día');
                $('#zvArea').text(zone.area_km2.toLocaleString('es-PE', { maximumFractionDigits: 4 }) + ' km² (' + zone.area_ha.toLocaleString('es-PE') + ' ha)');
                $('#zvDepartment').text(zone.department);
                $('#zvDescription').text(zone.description || 'Sin descripción.');

                const $body = $('#zvCoords').empty();
                zone.points.forEach(function (p, i) {
                    $body.append($('<tr>').append($('<td>').text(i + 1)).append($('<td>').text(p[0].toFixed(6))).append($('<td>').text(p[1].toFixed(6))));
                });
            }

            function drawViewer(zone) {
                if (!viewerMap) {
                    viewerMap = L.map('zvMap');
                    L.tileLayer(TILES, { maxZoom: 19, attribution: ATTRIBUTION }).addTo(viewerMap);
                    viewerLayer = L.featureGroup().addTo(viewerMap);
                }

                viewerLayer.clearLayers();
                const polygon = L.polygon(zone.points, { color: COLOR_OWN, weight: 3, fillColor: '#8b5cf6', fillOpacity: 0.22 })
                    .bindPopup('<strong>' + esc(zone.name) + '</strong><br>' + zone.points.length + ' puntos')
                    .addTo(viewerLayer);

                viewerMap.invalidateSize();
                viewerMap.fitBounds(polygon.getBounds(), { padding: [30, 30], maxZoom: 17 });
            }

            $(document).on('click', '.btnVerMapa', function () {
                $.getJSON(showUrl.replace('__ID__', $(this).data('id'))).done(function (zone) {
                    fillViewer(zone);
                    // El mapa solo puede medirse con el visor ya abierto.
                    $(viewerEl).off('shown.bs.modal.zone').one('shown.bs.modal.zone', function () { drawViewer(zone); });
                    viewer.show();
                }).fail(function (xhr) {
                    window.crudShowError(xhr, 'No se pudo abrir el visor de la zona.');
                });
            });
        });
    </script>
    @include('admin.zones.partials.explorer-scripts')
@stop
