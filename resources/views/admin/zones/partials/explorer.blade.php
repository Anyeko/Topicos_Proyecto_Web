{{--
    Explorador de zonas geográficas («Ver mapa de zonas»): todas las zonas registradas en un mapa, con filtros por
    departamento, provincia y distrito, estadísticas y leyenda. Variable: $explorer (ver ZoneController::explorerData).
--}}
<div class="modal fade" id="zoneExplorer" tabindex="-1" aria-labelledby="zxTitle" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen">
        <div class="modal-content zx">
            <div class="zx-head">
                <div class="zv-icon"><i class="bi bi-map"></i></div>
                <h2 id="zxTitle">Explorador de zonas geográficas</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="zx-body">
                <aside class="zx-side">
                    <div class="zv-label"><i class="bi bi-funnel-fill"></i> Filtros de búsqueda</div>

                    <label class="form-label" for="zxDepartment"><i class="bi bi-geo-alt-fill"></i> Departamento</label>
                    <select id="zxDepartment" class="form-select mb-3">
                        @foreach ($explorer['departments'] as $id => $name)
                            <option value="{{ $id }}" @selected($id === $explorer['selected']['department'])>{{ $name }}</option>
                        @endforeach
                    </select>

                    <label class="form-label" for="zxProvince"><i class="bi bi-buildings-fill"></i> Provincia</label>
                    <select id="zxProvince" class="form-select mb-3">
                        <option value="">Todas las provincias</option>
                        @foreach ($explorer['provinces'] as $id => $name)
                            <option value="{{ $id }}" @selected($id === $explorer['selected']['province'])>{{ $name }}</option>
                        @endforeach
                    </select>

                    <label class="form-label" for="zxDistrict"><i class="bi bi-building-fill"></i> Distrito</label>
                    <select id="zxDistrict" class="form-select mb-3">
                        <option value="">Todos los distritos</option>
                        @foreach ($explorer['districts'] as $id => $name)
                            <option value="{{ $id }}" @selected($id === $explorer['selected']['district'])>{{ $name }}</option>
                        @endforeach
                    </select>

                    <div class="zv-label mt-4"><i class="bi bi-bar-chart-fill"></i> Estadísticas</div>
                    <div class="zx-kpi zx-kpi-light"><span>Zonas encontradas</span><b id="zxFound">0</b></div>
                    <div class="zx-kpi zx-kpi-green"><span>Activas</span><b id="zxActive">0</b></div>
                    <div class="zx-kpi zx-kpi-blue"><span>Total puntos</span><b id="zxPoints">0</b></div>

                    <div class="zv-label mt-4"><i class="bi bi-palette-fill"></i> Leyenda del mapa</div>
                    <ul class="zx-legend">
                        <li><i class="sw sw-active"></i> Zonas activas (un color por zona)</li>
                        <li><i class="sw sw-off"></i> Zonas inactivas</li>
                        <li><i class="sw sw-district"></i> Distrito seleccionado</li>
                    </ul>
                </aside>

                <div class="zx-main">
                    <div class="zx-bar">
                        <i class="bi bi-crosshair"></i>
                        <b id="zxPlace"></b>
                        <span class="zx-tools">
                            <button type="button" id="zxZoomIn" title="Acercar"><i class="bi bi-zoom-in"></i></button>
                            <button type="button" id="zxZoomOut" title="Alejar"><i class="bi bi-zoom-out"></i></button>
                            <button type="button" id="zxFit" title="Centrar en las zonas"><i class="bi bi-arrow-repeat"></i></button>
                        </span>
                    </div>
                    <div class="zx-map"><div id="zxMap"></div></div>
                </div>
            </div>

            <div class="zx-foot">
                <span><i class="bi bi-info-circle-fill"></i> <span id="zxFootText"></span></span>
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i>Cerrar</button>
            </div>
        </div>
    </div>
</div>
