@extends('adminlte::page')

@section('title', 'Vehículos | RSU Reciclaje')

@section('plugins.Datatables', true)

@section('content_header')
    <h1>Vehículos</h1>
@stop

@section('content')
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title m-0">Listado de vehículos</h4>
            <button type="button" class="btn btn-success" id="btnNuevo">
                <i class="bi bi-cloud-plus"></i> Nuevo Vehículo
            </button>
        </div>
        <div class="card-body">
            <table id="DataTable" class="table table-striped table-hover w-100">
                <thead>
                    <tr>
                        <th>Imagen</th>
                        <th>Código</th>
                        <th>Placa</th>
                        <th>Nombre</th>
                        <th>Marca</th>
                        <th>Modelo</th>
                        <th>Tipo</th>
                        <th>Color</th>
                        <th>Año</th>
                        <th>Estado</th>
                        <th width="20">Imág.</th>
                        <th width="20">Edit</th>
                        <th width="20">Elim</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-modal')

    {{-- Galería de imágenes del vehículo --}}
    <div class="modal fade" id="imagesModal" data-bs-backdrop="static" tabindex="-1" aria-labelledby="imagesModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="imagesModalLabel">Imágenes del vehículo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body"></div>
            </div>
        </div>
    </div>
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.vehicles',
        'titleNew' => 'Nuevo Vehículo',
        'titleEdit' => 'Editar Vehículo',
        'columns' => [
            '~image', 'code', 'plate', 'name', 'brand.name', 'model.name', 'type.name',
            ['data' => 'color_badge', 'name' => 'color_badge', 'searchable' => false],
            'year',
            ['data' => 'status_badge', 'name' => 'status_badge'],
            '~gallery', '~edit', '~delete',
        ],
        'order' => [[1, 'asc']],
    ])

    <script>
        $(function () {
            $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': @json(csrf_token()) } });

            // --- Select dependiente: modelos de la marca elegida ---------------------------
            const modelsUrl = @json(route('admin.brands.models', '__ID__'));

            $(document).on('change', '#brand_id', function () {
                const $model = $('#model_id');
                const brandId = $(this).val();

                $model.empty().append('<option value="">Seleccione el modelo</option>');
                if (!brandId) {
                    return;
                }

                $model.prop('disabled', true);
                $.get(modelsUrl.replace('__ID__', brandId))
                    .done(function (models) {
                        models.forEach(function (model) {
                            $model.append($('<option>').val(model.id).text(model.name));
                        });
                    })
                    .fail(function (xhr) {
                        window.crudShowError(xhr, 'No se pudieron cargar los modelos');
                    })
                    .always(function () {
                        $model.prop('disabled', false);
                    });
            });

            // --- Galería de imágenes -------------------------------------------------------
            const imagesEl = document.getElementById('imagesModal');
            const imagesModal = bootstrap.Modal.getOrCreateInstance(imagesEl);
            const galleryUrl = @json(route('admin.vehicles.images.index', '__ID__'));
            let currentVehicle = null;

            function loadGallery() {
                $.get(galleryUrl.replace('__ID__', currentVehicle))
                    .done(function (html) {
                        $(imagesEl).find('.modal-body').html(html);
                    })
                    .fail(function (xhr) {
                        window.crudShowError(xhr, 'No se pudo cargar la galería');
                    });
            }

            $(document).on('click', '.btnImagenes', function () {
                currentVehicle = $(this).data('id');
                $(imagesEl).find('.modal-body').html('<p class="text-center text-muted m-4">Cargando...</p>');
                imagesModal.show();
                loadGallery();
            });

            // Al cerrar la galería se refresca el listado (miniatura y contador).
            imagesEl.addEventListener('hidden.bs.modal', function () {
                window.crudTable.ajax.reload(null, false);
            });

            $(document).on('submit', '#frmUploadImages', function (e) {
                e.preventDefault();
                const $form = $(this);
                const $submit = $form.find('[type="submit"]').prop('disabled', true);

                $.ajax({
                    url: $form.attr('action'),
                    type: 'POST',
                    data: new FormData(this),
                    processData: false,
                    contentType: false
                }).done(function (response) {
                    window.crudShowSuccess(response.message);
                    loadGallery();
                }).fail(function (xhr) {
                    const errors = xhr.responseJSON?.errors;
                    window.crudShowError({ responseJSON: { message: errors ? Object.values(errors).flat().join(' ') : xhr.responseJSON?.message } },
                        'No se pudieron cargar las imágenes');
                }).always(function () {
                    $submit.prop('disabled', false);
                });
            });

            $(document).on('click', '.btnPerfil', function () {
                $.ajax({ url: $(this).data('url'), type: 'POST', data: { _method: 'PUT' } })
                    .done(loadGallery)
                    .fail(function (xhr) {
                        window.crudShowError(xhr, 'No se pudo establecer la imagen de perfil');
                    });
            });

            $(document).on('click', '.btnEliminarImagen', function () {
                const url = $(this).data('url');

                Swal.fire({
                    title: '¿Eliminar la imagen?',
                    text: 'Esta acción no se puede revertir.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Sí, eliminar',
                    cancelButtonText: 'Cancelar'
                }).then(function (result) {
                    if (!result.isConfirmed) {
                        return;
                    }
                    $.ajax({ url: url, type: 'POST', data: { _method: 'DELETE' } })
                        .done(loadGallery)
                        .fail(function (xhr) {
                            window.crudShowError(xhr, 'No se pudo eliminar la imagen');
                        });
                });
            });
        });
    </script>
@stop
