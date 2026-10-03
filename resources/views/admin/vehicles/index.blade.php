@extends('adminlte::page')

@section('title', 'Vehículos | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Flota',
        'title' => 'Vehículos',
        'lead' => 'Unidades registradas para el servicio de recolección.',
        'button' => 'Agregar vehículo',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th></th>
                        <th>Nombre</th>
                        <th>Código</th>
                        <th>Placa</th>
                        <th>Año</th>
                        <th>Carga (Tn)</th>
                        <th>Marca</th>
                        <th>Modelo</th>
                        <th>Tipo</th>
                        <th>Color</th>
                        <th>Estado</th>
                        <th>Registro</th>
                        <th>Modificación</th>
                        <th width="120"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer', ['size' => 'drawer-lg'])

    {{-- Galería de fotos del vehículo --}}
    <div class="offcanvas offcanvas-end drawer drawer-xl" tabindex="-1" id="imagesDrawer" aria-labelledby="imagesDrawerLabel"
        data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="drawer-header">
            <div class="drawer-icon"><i class="bi bi-images"></i></div>
            <div class="drawer-heading">
                <h2 class="drawer-title" id="imagesDrawerLabel">Fotos del vehículo</h2>
                <p class="drawer-sub">Agregue, ordene y elija la foto principal. Nada cambia hasta que guarde.</p>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
        </div>
        <div class="drawer-body"></div>
    </div>
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.vehicles',
        'icon' => 'bi-truck',
        'titleNew' => 'Agregar vehículo',
        'titleEdit' => 'Editar vehículo',
        'columns' => [
            '~image',
            'name',
            'code',
            'plate',
            'year',
            'load_capacity',
            'brand.name',
            'model.name',
            'type.name',
            ['data' => 'color_badge', 'name' => 'color_badge', 'searchable' => false],
            ['data' => 'status_badge', 'name' => 'status_badge'],
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[1, 'asc']],
    ])

    <script>
        $(function () {
            $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': @json(csrf_token()) } });

            // --- Select dependiente: modelos de la marca elegida -----------------------------
            const modelsUrl = @json(route('admin.brands.models', '__ID__'));

            $(document).on('change', '#brand_id', function () {
                const $model = $('#model_id');
                const brandId = $(this).val();

                $model.empty().append('<option value="">Elija un modelo</option>').prop('disabled', true);
                if (!brandId) {
                    return;
                }

                $.get(modelsUrl.replace('__ID__', brandId))
                    .done(function (models) {
                        models.forEach(function (model) {
                            $model.append($('<option>').val(model.id).text(model.name));
                        });
                        $model.prop('disabled', false);
                    })
                    .fail(function (xhr) {
                        window.crudShowError(xhr, 'No se pudieron cargar los modelos de la marca.');
                    });
            });

            // --- Galería de fotos ------------------------------------------------------------
            const galleryEl = document.getElementById('imagesDrawer');
            const gallery = bootstrap.Offcanvas.getOrCreateInstance(galleryEl);
            const galleryUrl = @json(route('admin.vehicles.images.index', '__ID__'));
            const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/gif'];

            // Cambios pendientes: se aplican juntos al guardar.
            let state = null;

            function formatSize(bytes) {
                return bytes < 1048576 ? Math.max(1, Math.round(bytes / 1024)) + ' KB' : (bytes / 1048576).toFixed(1) + ' MB';
            }

            function keyOf(item) {
                return item.id ? 'existing:' + item.id : 'new:' + item.key;
            }

            // Fotos que quedarán al guardar, en orden: primero las existentes y luego las nuevas.
            function remaining() {
                return state.existing.filter(function (i) { return !state.removed.has(i.id); })
                    .map(function (i) { return { key: 'existing:' + i.id, url: i.url, name: '' }; })
                    .concat(state.pending.map(function (p) { return { key: 'new:' + p.key, url: p.url, name: p.file.name }; }));
            }

            // Foto principal efectiva: la elegida si sigue disponible; si no, la primera que quede.
            function effectiveProfile() {
                const keys = remaining().map(function (i) { return i.key; });
                return keys.includes(state.profile) ? state.profile : (keys[0] || null);
            }

            function isDirty() {
                return state.pending.length > 0 || state.removed.size > 0 || effectiveProfile() !== state.initialProfile;
            }

            function render() {
                const items = remaining();
                const profile = effectiveProfile();
                const viewing = items.find(function (i) { return i.key === state.viewing; }) || items.find(function (i) { return i.key === profile; });

                // Escenario con la foto elegida.
                const $stage = $('#gxStage').empty();
                if (viewing) {
                    $stage.append($('<img>').attr({ src: viewing.url, alt: 'Foto del vehículo' }));
                    if (viewing.key === profile) {
                        $stage.append('<span class="gx-badge"><i class="bi bi-star-fill"></i> Foto principal</span>');
                    }
                } else {
                    $stage.append('<div class="gx-empty"><i class="bi bi-camera"></i>Aún no hay fotos para mostrar</div>');
                }

                // Miniaturas (incluye las marcadas para quitar).
                const $grid = $('#gxGrid').empty();
                const all = state.existing.map(function (i) { return { id: i.id, key: 'existing:' + i.id, url: i.url, fresh: false }; })
                    .concat(state.pending.map(function (p) { return { id: null, pendingKey: p.key, key: 'new:' + p.key, url: p.url, fresh: true }; }));

                all.forEach(function (item) {
                    const removed = !item.fresh && state.removed.has(item.id);
                    const $tile = $('<div class="gx-tile">').attr('data-key', item.key)
                        .toggleClass('is-viewing', viewing && viewing.key === item.key)
                        .toggleClass('is-removed', removed);
                    $tile.append($('<img>').attr({ src: item.url, alt: '' }));

                    if (!removed) {
                        $tile.append($('<button type="button" class="gx-btn gx-star" title="Usar como foto principal">')
                            .toggleClass('is-on', item.key === profile).attr('data-star', item.key)
                            .html('<i class="bi ' + (item.key === profile ? 'bi-star-fill' : 'bi-star') + '"></i>'));
                    }
                    $tile.append($('<button type="button" class="gx-btn gx-del">')
                        .attr({ 'data-del': item.key, title: removed ? 'Conservar esta foto' : (item.fresh ? 'Quitar de la lista' : 'Eliminar foto') })
                        .html('<i class="bi ' + (removed ? 'bi-arrow-counterclockwise' : 'bi-trash3') + '"></i>'));
                    if (item.fresh) {
                        $tile.append('<span class="gx-fresh">Nueva</span>');
                    }
                    if (removed) {
                        $tile.append('<div class="gx-gone">Se eliminará</div>');
                    }
                    $grid.append($tile);
                });

                if (state.pending.length < state.maxFiles) {
                    $grid.append('<div class="gx-add" id="gxAdd" role="button" tabindex="0"><i class="bi bi-plus-lg"></i>Agregar</div>');
                }

                const total = items.length;
                $('#gxCount').text(total + (total === 1 ? ' foto' : ' fotos'));

                const parts = [];
                if (state.pending.length) { parts.push(state.pending.length + (state.pending.length === 1 ? ' nueva' : ' nuevas')); }
                if (state.removed.size) { parts.push(state.removed.size + ' por eliminar'); }
                if (!state.pending.length && !state.removed.size && effectiveProfile() !== state.initialProfile) { parts.push('foto principal distinta'); }
                $('#gxSummary').text(parts.length ? parts.join(' · ') : 'Sin cambios pendientes');
                $('#gxSave').prop('disabled', !isDirty());
            }

            function addFiles(fileList) {
                const rejected = [];

                Array.from(fileList).forEach(function (file) {
                    if (!ALLOWED_TYPES.includes(file.type)) {
                        rejected.push(file.name + ' · formato no admitido (use JPG, PNG o GIF)');
                    } else if (file.size > state.maxBytes) {
                        rejected.push(file.name + ' · pesa ' + formatSize(file.size) + ' y el límite es ' + formatSize(state.maxBytes));
                    } else if (state.pending.length >= state.maxFiles) {
                        rejected.push(file.name + ' · ya hay ' + state.maxFiles + ' fotos nuevas por guardar');
                    } else {
                        state.pending.push({ key: state.nextKey++, file: file, url: URL.createObjectURL(file) });
                    }
                });

                if (state.pending.length && !state.viewing) {
                    state.viewing = 'new:' + state.pending[state.pending.length - 1].key;
                }
                render();

                if (rejected.length) {
                    Swal.fire({
                        title: 'Algunas fotos no se agregaron',
                        html: $('<ul class="text-start small mb-0">').append(rejected.map(function (t) { return $('<li>').text(t); })).prop('outerHTML'),
                        icon: 'warning',
                        confirmButtonText: 'Entendido',
                        confirmButtonColor: '#0372ae'
                    });
                }
            }

            function initGallery() {
                const $root = $('#galleryApp');
                const existing = $root.data('images');
                const current = existing.find(function (i) { return i.profile; });
                const profile = current ? 'existing:' + current.id : (existing[0] ? 'existing:' + existing[0].id : null);

                state = {
                    saveUrl: $root.data('save-url'),
                    maxFiles: Number($root.data('max-files')),
                    maxBytes: Number($root.data('max-kb')) * 1024,
                    existing: existing,
                    removed: new Set(),
                    pending: [],
                    nextKey: 1,
                    profile: profile,
                    initialProfile: profile,
                    viewing: profile
                };
                render();
            }

            $(document).on('click', '.btnImagenes', function () {
                $(galleryEl).find('.drawer-body').html('<p class="text-center text-muted m-5">Abriendo galería…</p>');
                gallery.show();
                $.get(galleryUrl.replace('__ID__', $(this).data('id')))
                    .done(function (html) {
                        $(galleryEl).find('.drawer-body').html(html);
                        initGallery();
                    })
                    .fail(function (xhr) {
                        gallery.hide();
                        window.crudShowError(xhr, 'No se pudo abrir la galería.');
                    });
            });

            // Se liberan las vistas previas al cerrar el panel.
            galleryEl.addEventListener('hidden.bs.offcanvas', function () {
                if (state) {
                    state.pending.forEach(function (p) { URL.revokeObjectURL(p.url); });
                }
                state = null;
            });

            $(document).on('click', '#gxAdd', function () { $('#gxInput').trigger('click'); });
            $(document).on('keydown', '#gxAdd', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $('#gxInput').trigger('click'); } });
            $(document).on('change', '#gxInput', function () { addFiles(this.files); this.value = ''; });

            // Arrastrar archivos sobre cualquier parte del panel.
            let dragDepth = 0;
            $(document).on('dragenter', '#galleryApp', function (e) { e.preventDefault(); dragDepth++; $('#galleryApp').addClass('is-dragging'); });
            $(document).on('dragover', '#galleryApp', function (e) { e.preventDefault(); });
            $(document).on('dragleave', '#galleryApp', function () { dragDepth = Math.max(0, dragDepth - 1); if (!dragDepth) { $('#galleryApp').removeClass('is-dragging'); } });
            $(document).on('drop', '#galleryApp', function (e) {
                e.preventDefault();
                dragDepth = 0;
                $('#galleryApp').removeClass('is-dragging');
                addFiles(e.originalEvent.dataTransfer.files);
            });

            // Ver una foto en el escenario.
            $(document).on('click', '#gxGrid .gx-tile', function (e) {
                if ($(e.target).closest('.gx-btn').length) { return; }
                state.viewing = $(this).attr('data-key');
                render();
            });

            // Elegir la foto principal.
            $(document).on('click', '#gxGrid [data-star]', function () {
                state.profile = $(this).attr('data-star');
                state.viewing = state.profile;
                render();
            });

            // Quitar una foto nueva, o marcar/desmarcar una existente para eliminarla.
            $(document).on('click', '#gxGrid [data-del]', function () {
                const key = $(this).attr('data-del');
                const id = Number(key.split(':')[1]);

                if (key.startsWith('new:')) {
                    const item = state.pending.find(function (p) { return p.key === id; });
                    URL.revokeObjectURL(item.url);
                    state.pending = state.pending.filter(function (p) { return p.key !== id; });
                } else if (state.removed.has(id)) {
                    state.removed.delete(id);
                } else {
                    state.removed.add(id);
                }
                render();
            });

            $(document).on('click', '#gxSave', function () {
                const $button = $(this).prop('disabled', true);
                const data = new FormData();
                const profile = effectiveProfile();
                const order = state.pending.map(function (p) { return p.key; });

                state.pending.forEach(function (p) { data.append('images[]', p.file); });
                state.removed.forEach(function (id) { data.append('delete[]', id); });
                if (profile) {
                    // Las fotos nuevas se identifican por su posición dentro de images[].
                    data.append('profile', profile.startsWith('new:') ? 'new:' + order.indexOf(Number(profile.slice(4))) : profile);
                }

                $.ajax({ url: state.saveUrl, type: 'POST', data: data, processData: false, contentType: false })
                    .done(function (response) {
                        gallery.hide();
                        window.crudTable.ajax.reload(null, false);
                        window.crudShowSuccess(response.message);
                    })
                    .fail(function (xhr) {
                        const errors = xhr.responseJSON?.errors;
                        window.crudShowError({
                            responseJSON: { message: errors ? Object.values(errors).flat().join(' ') : xhr.responseJSON?.message }
                        }, 'No se pudieron guardar las fotos.');
                        $button.prop('disabled', false);
                    });
            });
        });
    </script>
@stop
