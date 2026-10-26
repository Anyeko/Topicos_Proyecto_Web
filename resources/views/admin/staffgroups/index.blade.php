@extends('adminlte::page')

@section('title', 'Grupos de personal | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Programación',
        'title' => 'Grupos de personal',
        'lead' => 'Plantillas con turno, zona, vehículo, días y personal para crear programaciones más rápido.',
        'button' => 'Nuevo grupo',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Turno</th>
                        <th>Zona</th>
                        <th>Vehículo</th>
                        <th>Conductor</th>
                        <th>Ayudantes</th>
                        <th>Días</th>
                        <th>Estado</th>
                        <th>Registro</th>
                        <th>Modificación</th>
                        <th width="140"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer', ['size' => 'drawer-lg'])
@stop

@section('js')
    @include('admin.partials.person-picker-scripts')
    @include('admin.partials.crew-scripts')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.staffgroups',
        'icon' => 'bi-people',
        'titleNew' => 'Nuevo grupo de personal',
        'titleEdit' => 'Editar grupo de personal',
        'columns' => [
            'name',
            ['data' => 'schedule', 'name' => 'schedule'],
            ['data' => 'zone', 'name' => 'zone'],
            ['data' => 'vehicle', 'name' => 'vehicle'],
            ['data' => 'driver', 'name' => 'driver'],
            ['data' => 'assistants', 'name' => 'assistants', 'orderable' => false],
            '~days',
            'status',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[0, 'asc']],
    ])
    <script>
        $(function () {
            let liveTimer;
            let liveRequest = 0;
            const showUrl = @json(route('admin.staffgroups.show', '__ID__'));
            const $drawer = $('#formDrawer');

            // ---- Detalle del grupo: sus datos y el historial de cambios de sus programaciones ---------------------------
            $(document).on('click', '.btnDetalle', function () {
                $drawer.addClass('drawer-xl');
                window.crudOpenForm(showUrl.replace('__ID__', $(this).data('id')), 'Detalle del grupo', 'Datos del grupo e historial de cambios de sus programaciones.');
            });

            // El panel ancho es solo para el detalle: el formulario del grupo vuelve a su tamaño.
            $drawer.on('hidden.bs.offcanvas', function () { $drawer.removeClass('drawer-xl'); });

            // ---- Validación en vivo ---------------------------------------------------------------------------------
            // Un solo aviso por campo: los errores del servidor (rojo) o, en cada persona, si hoy está disponible.
            function clearLive($form) {
                $form.find('.live-error').remove();
                $form.find('.is-invalid').removeClass('is-invalid');
                $form.find('.crew-note').each(function () {
                    $(this).prop('hidden', true).text('').attr('class', 'crew-note');
                });
            }

            function personField($form, key) {
                const name = key.replace(/^assistants\.(\d+)$/, 'assistants[$1]');
                return $form.find('[name="' + name + '"]').closest('.person-picker');
            }

            function showLive($form, errors, notes) {
                clearLive($form);

                Object.entries(notes || {}).forEach(function ([key, note]) {
                    window.crewNote(personField($form, key), note.state, note.text);
                });

                Object.entries(errors || {}).forEach(function ([key, messages]) {
                    const $picker = personField($form, key);

                    if ($picker.length) {
                        window.crewNote($picker, 'bad', messages[0]);
                    } else if (key === 'assistants') {
                        $form.find('#assistantSlots').after('<div class="invalid-feedback js-error live-error">' + $('<div>').text(messages[0]).html() + '</div>');
                    } else {
                        const $input = $form.find('[name="' + key + '"], [name="' + key + '[]"]').first();
                        const $after = key === 'days' ? $form.find('.days-box') : $input;
                        $input.addClass('is-invalid');
                        $after.after('<div class="invalid-feedback js-error live-error">' + $('<div>').text(messages[0]).html() + '</div>');
                    }
                });
            }

            function liveCheck($form) {
                const mine = ++liveRequest;

                $.post($form.data('check-url'), $form.serialize()).done(function (response) {
                    if (mine === liveRequest) {
                        showLive($form, response.errors, response.notes);
                    }
                });
            }

            function schedule($form) {
                clearTimeout(liveTimer);
                liveTimer = setTimeout(function () { liveCheck($form); }, 350);
            }

            window.staffGroupFormReady = function () {
                const $form = $('#staffGroupForm');
                const initial = JSON.parse($form.find('#crewInitial').text());

                window.crewFill($form, initial.driver, initial.assistants);
                schedule($form);
            };

            $(document).on('input change', '#staffGroupForm [name]', function () {
                schedule($(this).closest('form'));
            });
        });
    </script>
@stop
