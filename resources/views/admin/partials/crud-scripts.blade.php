{{--
    JS común de los listados CRUD (DataTables server-side + panel lateral AJAX + SweetAlert2).

    Variables:
      $routeName  Prefijo de ruta, p. ej. "admin.brands"
      $icon       Ícono (Bootstrap Icons) del panel, p. ej. "bi-palette2"
      $titleNew   Título del panel al agregar
      $titleEdit  Título del panel al editar
      $columns    Columnas DataTables: "nombre" (ordenable y buscable), "~nombre" (calculada: no ordena ni busca)
                  o un arreglo completo de opciones DataTables
      $order      Orden inicial, p. ej. [[1, 'asc']]
--}}
<script>
    $(function () {
        const drawerEl = document.getElementById('formDrawer');
        const drawer = bootstrap.Offcanvas.getOrCreateInstance(drawerEl);
        const editUrl = @json(route($routeName . '.edit', '__ID__'));

        // Las columnas van alineadas a la izquierda; la de acciones, a la derecha.
        function columnClass(data) {
            return data === 'actions' ? 'align-middle actions-cell' : 'align-middle' + (data === 'name' ? ' fw-semibold' : '');
        }

        const columns = @json($columns).map(function (column) {
            if (typeof column !== 'string') {
                return Object.assign({ className: columnClass(column.data) }, column);
            }
            return column.startsWith('~')
                ? { data: column.slice(1), orderable: false, searchable: false, className: columnClass(column.slice(1)) }
                : { data: column, name: column, className: columnClass(column) };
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
                title: 'No se pudo completar la acción',
                text: xhr.responseJSON?.message ?? fallback,
                icon: 'error',
                confirmButtonText: 'Entendido',
                confirmButtonColor: '#0372ae'
            });
        }
        window.crudShowError = showError;

        // Aviso breve en una esquina, sin interrumpir el trabajo.
        function showSuccess(message) {
            Swal.fire({
                toast: true, position: 'top-end', icon: 'success', title: message,
                showConfirmButton: false, timer: 2800, timerProgressBar: true
            });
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

        function openForm(url, title, subtitle) {
            $.get(url)
                .done(function (html) {
                    $(drawerEl).find('.drawer-icon i').attr('class', 'bi ' + @json($icon ?? 'bi-pencil'));
                    $(drawerEl).find('.drawer-title').text(title);
                    $(drawerEl).find('.drawer-sub').text(subtitle);
                    $(drawerEl).find('.drawer-body').html(html);
                    drawer.show();
                })
                .fail(function (xhr) {
                    showError(xhr, 'No se pudo abrir el formulario (' + xhr.status + ').');
                });
        }

        $('#btnNuevo').on('click', function () {
            openForm(@json(route($routeName . '.create')), @json($titleNew), 'Complete los datos y guarde para registrarlo.');
        });

        $(document).on('click', '.btnEditar', function () {
            openForm(editUrl.replace('__ID__', $(this).data('id')), @json($titleEdit), 'Modifique lo necesario y guarde los cambios.');
        });

        $(document).on('submit', '#formDrawer form', function (e) {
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
                drawer.hide();
                table.ajax.reload(null, false);
                showSuccess(response.message);
            }).fail(function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    showFieldErrors($form, xhr.responseJSON.errors);
                } else {
                    showError(xhr, 'Los cambios no se pudieron guardar.');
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
                title: '¿Eliminar este registro?',
                text: 'Se quitará de forma definitiva y no podrá recuperarse.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#e11d48',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Mejor no'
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
                    showError(xhr, 'El registro no se pudo eliminar.');
                });
            });
        });
    });
</script>
