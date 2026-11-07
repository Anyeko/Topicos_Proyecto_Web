
<script>
    $(function () {
        const drawerEl = document.getElementById('formDrawer');
        const drawer = bootstrap.Offcanvas.getOrCreateInstance(drawerEl);
        // Los módulos que no se editan (p. ej. la lista de cambios) no tienen ruta «edit».
        const editUrl = @json(\Illuminate\Support\Facades\Route::has($routeName . '.edit') ? route($routeName . '.edit', '__ID__') : null);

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

        // DataTables manda por cada columna ~200 caracteres de parámetros: con 9 o más columnas la dirección pasa de 2048
        // caracteres y IIS la rechaza con 404 (DataTables lo muestra como «Ajax error»). Por eso los datos van en el cuerpo de un
        // POST que Laravel trata como GET (`_method=GET`): llega al mismo `index`, con los mismos permisos, y no hay límite de
        // dirección. Al ser una lectura, Laravel no pide token CSRF.
        const extraData = @isset($ajaxData) {!! $ajaxData !!} @else null @endisset;
        const ajax = {
            url: @json(route($routeName . '.index')),
            type: 'POST',
            data: function (d) {
                if (extraData) {
                    const changed = extraData.call(this, d);
                    if (changed) { d = changed; }
                }
                d._method = 'GET';
                return d;
            }
        };

        const table = $('#DataTable').DataTable(Object.assign({
            processing: true,
            serverSide: true,
            scrollX: true,
            ajax: ajax,
            columns: columns,
            order: @json($order),
            language: { url: 'https://cdn.datatables.net/plug-ins/2.1.8/i18n/es-ES.json' }
        }, @json($tableOptions ?? [])));

        window.crudTable = table;

        // Con scrollX DataTables dibuja la cabecera en una tabla aparte y fija el ancho de sus columnas. Al plegar o
        // desplegar el menú lateral (o cambiar el tamaño de la ventana) cambia el ancho disponible: se reajustan.
        const tableBox = document.getElementById('DataTable').closest('.card-body');
        if (tableBox && 'ResizeObserver' in window) {
            let frame;
            new ResizeObserver(function () {
                cancelAnimationFrame(frame);
                frame = requestAnimationFrame(function () {
                    table.columns.adjust();
                });
            }).observe(tableBox);
        }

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
        window.crudShowFieldErrors = showFieldErrors;

        function clearFieldErrors($form) {
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.invalid-feedback.js-error').remove();
        }

        function showFieldErrors($form, errors) {
            clearFieldErrors($form);
            Object.entries(errors).forEach(function ([field, messages]) {
                const name = field.replace(/\.\d+$/, '');
                // «ayudantes.1» apunta al campo «ayudantes[1]» cuando los campos van indexados.
                const indexed = field.replace(/^([^.]+)\.(\d+)$/, '$1[$2]');
                let $input = $form.find('[name="' + indexed + '"]').first();
                if (!$input.length) {
                    $input = $form.find('[name="' + name + '"], [name="' + name + '[]"]').first();
                }
                $input.addClass('is-invalid');
                // Un campo con data-error-after (selector) muestra el aviso después de ese contenedor, no del campo.
                const anchor = $input.attr('data-error-after');
                const $after = anchor && $input.closest(anchor).length ? $input.closest(anchor) : $input;
                $after.after('<div class="invalid-feedback js-error">' + esc(messages[0]) + '</div>');
            });
            $form.find('.is-invalid').first().trigger('focus');

            // Un aviso que no está en un campo enfocable (p. ej. el perímetro de una zona) se lleva a la vista.
            const firstError = $form.find('.js-error').first()[0];
            if (firstError && firstError.scrollIntoView) {
                firstError.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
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

        window.crudOpenForm = openForm;
        window.crudDrawer = drawer;

        // Los módulos de solo consulta (recorridos, incidencias) no tienen ruta «create» ni botón de alta.
        @if (\Illuminate\Support\Facades\Route::has($routeName . '.create'))
            $('#btnNuevo').on('click', function () {
                openForm(@json(route($routeName . '.create')), @json($titleNew), @json($subtitleNew ?? 'Complete los datos y guarde para registrarlo.'));
            });
        @endif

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

        // ---- Solo números (DNI, teléfono): se descartan las letras mientras se escribe o se pega ----------------
        $(document).on('input', 'input[data-digits]', function () {
            const digits = this.value.replace(/\D/g, '');
            if (digits !== this.value) {
                this.value = digits;
            }
        });

        // ---- Validación en vivo -------------------------------------------------------------------------------
        // Un formulario con data-live-url consulta al servidor mientras se editan sus campos "live" y muestra el aviso
        // de inmediato, sin esperar a "Guardar cambios". Atributos del formulario:
        //   data-live-url     ruta que valida (responde 200 o 422 con los errores)
        //   data-live-fields  campos cuyo error se muestra (y que disparan la consulta al cambiar)
        //   data-live-also    otros campos que disparan la consulta (p. ej. el tipo de contrato)
        let liveTimer;
        let liveRequest = 0;

        function setLiveError($form, name, message) {
            const $input = $form.find('[name="' + name + '"]').first();
            $input.siblings('.invalid-feedback.js-error').remove();
            $input.removeClass('is-invalid');

            if (message) {
                $input.addClass('is-invalid').after('<div class="invalid-feedback js-error">' + esc(message) + '</div>');
            }
        }

        function liveCheck($form) {
            const fields = String($form.attr('data-live-fields')).split(',');
            const watched = fields.concat(String($form.attr('data-live-also') || '').split(',')).filter(Boolean);
            const data = $form.serializeArray().filter(function (item) {
                return item.name === '_token' || watched.indexOf(item.name) !== -1;
            });
            const mine = ++liveRequest;

            $.ajax({ url: $form.attr('data-live-url'), type: 'POST', data: $.param(data) })
                .done(function () {
                    if (mine === liveRequest) {
                        fields.forEach(function (name) { setLiveError($form, name, ''); });
                    }
                })
                .fail(function (xhr) {
                    if (mine === liveRequest && xhr.status === 422 && xhr.responseJSON?.errors) {
                        fields.forEach(function (name) {
                            setLiveError($form, name, xhr.responseJSON.errors[name]?.[0] ?? '');
                        });
                    }
                });
        }

        $(document).on('input change', '#formDrawer form[data-live-url] [name]', function () {
            const $form = $(this).closest('form');
            const watched = String($form.attr('data-live-fields')).split(',')
                .concat(String($form.attr('data-live-also') || '').split(','));

            if (watched.indexOf(this.name) === -1) {
                return;
            }

            clearTimeout(liveTimer);
            liveTimer = setTimeout(function () { liveCheck($form); }, 300);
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
