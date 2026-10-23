{{-- JS del explorador de zonas (admin.zones.partials.explorer). El mapa se arma al abrir el modal, que es cuando puede medirse. --}}
<script>
    $(function () {
        const TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
        const ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>';
        const PALETTE = ['#16a34a', '#dc2626', '#7c3aed', '#f59e0b', '#2563eb', '#db2777', '#0d9488', '#ea580c', '#4f46e5', '#65a30d'];
        const COLOR_OFF = '#94a3b8';
        const COLOR_DISTRICT = '#0b2a4a';
        const DEFAULT_CENTER = [-6.7585, -79.8400]; // José Leonardo Ortiz

        const urls = {
            zones: @json(route('admin.zones.map')),
            provinces: @json(route('admin.ubigeo.provinces')),
            districts: @json(route('admin.ubigeo.districts'))
        };

        const el = document.getElementById('zoneExplorer');
        const modal = bootstrap.Modal.getOrCreateInstance(el);
        const $department = $('#zxDepartment');
        const $province = $('#zxProvince');
        const $district = $('#zxDistrict');
        let map = null;
        let zonesLayer = null;
        let districtLayer = null;
        let request = 0;

        const esc = (text) => $('<div>').text(text ?? '').html();
        const plural = (n, one, many) => n + ' ' + (n === 1 ? one : many);

        function fill($select, items, allLabel) {
            $select.empty();
            if (allLabel) {
                $select.append($('<option>').val('').text(allLabel));
            }
            items.forEach((item) => $select.append($('<option>').val(item.id).text(item.name)));
        }

        function popup(zone) {
            return '<div class="zx-pop"><div class="zx-pop-title"><i class="bi bi-geo-alt-fill"></i> ' + esc(zone.name) + '</div>'
                + '<span class="zx-badge ' + (zone.status ? 'is-on' : 'is-off') + '">' + (zone.status ? 'ACTIVA' : 'INACTIVA') + '</span> '
                + '<span class="zx-badge is-points">' + plural(zone.points.length, 'PUNTO', 'PUNTOS') + '</span>'
                + (zone.description ? '<p>' + esc(zone.description) + '</p>' : '') + '</div>';
        }

        // Límite del distrito elegido (OpenStreetMap, vía Nominatim). Si no se puede consultar, el mapa se ve igual.
        function drawDistrict(mine) {
            districtLayer.clearLayers();
            if (!$district.val()) {
                return;
            }

            const query = [$district, $province, $department].map(($s) => $s.find('option:selected').text().trim()).concat('Perú').join(', ');

            // Se piden varios resultados: a veces el primero es solo un punto (p. ej. el centro de la ciudad de Chiclayo)
            // y el polígono del distrito viene después; se prefiere el límite administrativo.
            $.getJSON('https://nominatim.openstreetmap.org/search', { format: 'jsonv2', limit: 5, polygon_geojson: 1, countrycodes: 'pe', 'accept-language': 'es', q: query })
                .done(function (found) {
                    const polygons = found.filter((item) => item.geojson && /Polygon/.test(item.geojson.type));
                    const best = polygons.find((item) => item.category === 'boundary') || polygons[0];

                    if (mine === request && best) {
                        L.geoJSON(best.geojson, { style: { color: COLOR_DISTRICT, weight: 3, fill: false } }).addTo(districtLayer);

                        // Sin zonas en este distrito el mapa se centra en su perímetro.
                        if (!zonesLayer.getLayers().length) {
                            fit();
                        }
                    }
                });
        }

        function fit() {
            const layer = zonesLayer.getLayers().length ? zonesLayer : (districtLayer.getLayers().length ? districtLayer : null);
            if (layer) {
                map.fitBounds(layer.getBounds(), { padding: [30, 30], maxZoom: 17 });
            }
        }

        function load() {
            const mine = ++request;

            $.getJSON(urls.zones, { department_id: $department.val(), province_id: $province.val(), district_id: $district.val() })
                .done(function (data) {
                    if (mine !== request) {
                        return;
                    }

                    zonesLayer.clearLayers();
                    let color = 0;

                    data.zones.forEach(function (zone) {
                        if (zone.points.length < 3) {
                            return;
                        }
                        const tone = zone.status ? PALETTE[color++ % PALETTE.length] : COLOR_OFF;
                        L.polygon(zone.points, { color: tone, weight: 3, fillColor: tone, fillOpacity: 0.18, dashArray: zone.status ? null : '6 6' })
                            .bindPopup(popup(zone))
                            .bindTooltip(zone.name, { sticky: true, className: 'zone-tip' })
                            .addTo(zonesLayer);
                    });

                    $('#zxPlace').text(data.place || 'Todo el Perú');
                    $('#zxFound').text(data.zones.length);
                    $('#zxActive').text(data.zones.filter((z) => z.status).length);
                    $('#zxPoints').text(data.zones.reduce((sum, z) => sum + z.points.length, 0));
                    $('#zxFootText').text(plural(data.zones.length, 'zona encontrada', 'zonas encontradas') + ' en esta ubicación');

                    fit();
                    drawDistrict(mine);
                });
        }

        $('#btnZoneMap').on('click', function () {
            modal.show();
        });

        $(el).on('shown.bs.modal', function () {
            if (!map) {
                map = L.map('zxMap').setView(DEFAULT_CENTER, 14);
                L.tileLayer(TILES, { maxZoom: 19, attribution: ATTRIBUTION }).addTo(map);
                districtLayer = L.featureGroup().addTo(map);
                zonesLayer = L.featureGroup().addTo(map);
            }
            map.invalidateSize();
            load();
        });

        // Los selectores se encadenan: al cambiar el departamento se recargan las provincias, y así hasta el distrito.
        $department.on('change', function () {
            $.getJSON(urls.provinces, { department_id: this.value }).done(function (items) {
                fill($province, items, 'Todas las provincias');
                fill($district, [], 'Todos los distritos');
                load();
            });
        });

        $province.on('change', function () {
            if (!this.value) {
                fill($district, [], 'Todos los distritos');
                load();
                return;
            }
            $.getJSON(urls.districts, { province_id: this.value }).done(function (items) {
                fill($district, items, 'Todos los distritos');
                load();
            });
        });

        $district.on('change', load);

        $('#zxZoomIn').on('click', () => map && map.zoomIn());
        $('#zxZoomOut').on('click', () => map && map.zoomOut());
        $('#zxFit').on('click', () => map && fit());
    });
</script>
