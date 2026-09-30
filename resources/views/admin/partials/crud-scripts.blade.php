{{--
    JS común de los listados CRUD (DataTables server-side + modal AJAX + SweetAlert2).

    Variables:
      $routeName  Prefijo de ruta, p. ej. "admin.brands"
      $titleNew   Título del modal al crear
      $titleEdit  Título del modal al editar
      $columns    Columnas DataTables: "nombre" (ordenable y buscable), "~nombre" (calculada: no ordena ni busca)
                  o un arreglo completo de opciones DataTables
      $order      Orden inicial, p. ej. [[1, 'asc']]
--}}
<script>
    $(function () {
        const modalEl = document.getElementById('formModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const editUrl = @json(route($routeName . '.edit', '__ID__'));

        const columns = @json($columns).map(function (column) {
            if (typeof column !== 'string') {
                return column;
            }
            return column.startsWith('~')
                ? { data: column.slice(1), orderable: false, searchable: false }
                : { data: column, name: column };
        });

        const table = $('#DataTable').DataTable({
            processing: true,
            serverSide: true,
            scrollX: true,
            ajax: @json(route($routeName . '.index')),
            columns: columns,
            order: @json($order),
            language: { url: 'https://cdn.datatables.net/plug-ins/2.1.8/i18n/es-ES.json' }
        });

        window.crudTable = table;

        function esc(text) {
            return $('<div>').text(text ?? '').html();
        }

        function showError(xhr, fallback) {
            Swal.fire({
                title: 'Ocurrió un error',
                text: xhr.responseJSON?.message ?? fallback,
                icon: 'error'
            });
        }
        window.crudShowError = showError;

        function showSuccess(message) {
            Swal.fire({ title: 'Proceso exitoso', text: message, icon: 'success', timer: 2500, timerProgressBar: true });
        }
        window.crudShowSuccess = showSuccess;

        function clearFieldErrors($form) {
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.invalid-feedback.js-error').remove();
        }

        function showFieldErrors($form, errors) {
            clearFieldErrors($form);
            Object.entries(errors).forEach(function ([field, messages]) {
                const name = field.replace(/\.\d+$/, '');
                const $input = $form.find('[name="' + name + '"], [name="' + name + '[]"]').first();
                $input.addClass('is-invalid');
                $input.after('<div class="invalid-feedback js-error">' + esc(messages[0]) + '</div>');
            });
            $form.find('.is-invalid').first().trigger('focus');
        }

        function openForm(url, title) {
            $.get(url)
                .done(function (html) {
                    $(modalEl).find('.modal-title').text(title);
                    $(modalEl).find('.modal-body').html(html);
                    modal.show();
                })
                .fail(function (xhr) {
                    showError(xhr, 'No se pudo cargar el formulario (' + xhr.status + ')');
                });
        }

        $('#btnNuevo').on('click', function () {
            openForm(@json(route($routeName . '.create')), @json($titleNew));
        });

        $(document).on('click', '.btnEditar', function () {
            openForm(editUrl.replace('__ID__', $(this).data('id')), @json($titleEdit));
        });

        $(document).on('submit', '#formModal form', function (e) {
            e.preventDefault();
            const $form = $(this);
            const $submit = $form.find('[type="submit"]').prop('disabled', true);
            clearFieldErrors($form);

            $.ajax({
                url: $form.attr('action'),
                type: 'POST',
                data: new FormData(this),
                processData: false,
                contentType: false
            }).done(function (response) {
                modal.hide();
                table.ajax.reload(null, false);
                showSuccess(response.message);
            }).fail(function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    showFieldErrors($form, xhr.responseJSON.errors);
                } else {
                    showError(xhr, 'No se pudo guardar los cambios');
                }
            }).always(function () {
                $submit.prop('disabled', false);
            });
        });

        // Vista previa de imagen (logo, foto).
        $(document).on('click', '#imageButton', function () {
            $('#imageInput').trigger('click');
        });

        $(document).on('change', '#imageInput', function (event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    $('#imagePreview').attr('src', e.target.result).show();
                };
                reader.readAsDataURL(file);
            }
        });

        $(document).on('submit', '.frmEliminar', function (e) {
            e.preventDefault();
            const $form = $(this);

            Swal.fire({
                title: '¿Está seguro de eliminar?',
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
                $.ajax({
                    url: $form.attr('action'),
                    type: 'POST', // _method=DELETE viaja en el formulario
                    data: $form.serialize()
                }).done(function (response) {
                    table.ajax.reload(null, false);
                    showSuccess(response.message);
                }).fail(function (xhr) {
                    showError(xhr, 'No se pudo eliminar el registro');
                });
            });
        });
    });
</script>
