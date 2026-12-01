@extends('adminlte::page')

@section('title', 'Dashboard')

@section('content')
    <div class="page-head">
        <div>
            <p class="eyebrow">Monitoreo</p>
            <h1>Dashboard</h1>
            <p class="lead">Qué zonas pueden iniciar su recorrido. Una programación está completa cuando todo su personal registró asistencia ese día; mientras su turno no empieza, nadie cuenta como falta.</p>
        </div>
        <div class="page-actions">
            <span class="db-updated" id="dbUpdated"></span>
            <button type="button" class="btn btn-ghost" id="btnRefresh"><i class="bi bi-arrow-repeat me-1"></i>Actualizar</button>
            @routecan('admin.programmings.index')
                <a href="{{ route('admin.programmings.index') }}" class="btn btn-primary"><i class="bi bi-calendar-check me-1"></i>Ir a Programación</a>
            @endroutecan
        </div>
    </div>

    {{-- Día, turno y estado: lo que se quiere ver --}}
    <div class="card db-controls">
        <div class="card-body">
            <div class="db-field">
                <span class="db-label">Día</span>
                <div class="db-day">
                    <button type="button" class="btn-step" id="dayPrev" title="Día anterior"><i class="bi bi-chevron-left"></i></button>
                    <input type="date" id="dbDate" class="form-control" value="{{ now()->toDateString() }}">
                    <button type="button" class="btn-step" id="dayNext" title="Día siguiente"><i class="bi bi-chevron-right"></i></button>
                    <button type="button" class="btn btn-ghost btn-sm" id="dayToday">Hoy</button>
                </div>
            </div>
            <div class="db-field">
                <span class="db-label">Turno</span>
                <div class="seg" id="segSchedule">
                    <button type="button" class="is-on" data-value="">Todos</button>
                    @foreach ($schedules as $schedule)
                        <button type="button" data-value="{{ $schedule->id }}">{{ $schedule->name }}</button>
                    @endforeach
                </div>
            </div>
            <div class="db-field">
                <span class="db-label">Mostrar</span>
                <div class="seg" id="segState">
                    <button type="button" class="is-on" data-value="all">Todas</button>
                    <button type="button" data-value="incomplete">Incompletas</button>
                    <button type="button" data-value="complete">Completas</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Cómo va el día --}}
    <div class="card db-summary">
        <div class="card-body">
            <div class="db-ring" id="dbRing" aria-hidden="true">
                <svg viewBox="0 0 120 120" width="116" height="116">
                    <circle class="track" cx="60" cy="60" r="50" fill="none" stroke-width="12"></circle>
                    <circle class="bar" id="dbRingBar" cx="60" cy="60" r="50" fill="none" stroke-width="12" stroke-dasharray="0 314.16"></circle>
                </svg>
                <div class="db-ring-num"><b id="dbRingNum">—</b><small id="dbRingCap">completas</small></div>
            </div>
            <div class="db-summary-main">
                <p class="db-day-label" id="dbDayLabel">&nbsp;</p>
                <h2 class="db-headline" id="dbHeadline">Cargando…</h2>
                <div class="db-meter" id="dbMeter"><i class="m-complete"></i><i class="m-incomplete"></i><i class="m-pending"></i></div>
                <div class="db-facts" id="dbFacts"></div>
            </div>
        </div>
    </div>

    <div id="dbBoard" aria-live="polite"></div>

    @include('admin.partials.crud-drawer', ['size' => 'drawer-xl'])
@stop

@section('js')
    <script>
        $(function () {
            const dataUrl = @json(route('admin.dashboard.data'));
            const showUrl = @json(route('admin.dashboard.show', '__ID__'));
            const today = @json(now()->toDateString());
            const REFRESH_MS = 60000;

            const esc = (text) => $('<div>').text(text ?? '').html();
            const drawerEl = document.getElementById('formDrawer');
            const drawer = bootstrap.Offcanvas.getOrCreateInstance(drawerEl);

            const view = { date: today, schedule: '', state: 'all', data: null, request: 0 };

            // ---- Ayudantes que usan también las pantallas de modificar (plan-helpers y modify-scripts) -------------------
            window.crudDrawer = drawer;
            window.crudShowError = function (xhr, fallback) {
                Swal.fire({
                    title: 'No se pudo completar la acción', text: xhr.responseJSON?.message ?? fallback, icon: 'error',
                    confirmButtonText: 'Entendido', confirmButtonColor: '#0372ae'
                });
            };
            window.crudShowSuccess = function (message) {
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: message, showConfirmButton: false, timer: 2800, timerProgressBar: true });
            };
            window.crudOpenForm = function (url, title, subtitle) {
                $.get(url)
                    .done(function (html) {
                        $(drawerEl).find('.drawer-icon i').attr('class', 'bi bi-speedometer2');
                        $(drawerEl).find('.drawer-title').text(title);
                        $(drawerEl).find('.drawer-sub').text(subtitle);
                        $(drawerEl).find('.drawer-body').html(html);
                        drawer.show();
                    })
                    .fail(function (xhr) { window.crudShowError(xhr, 'No se pudo abrir el detalle (' + xhr.status + ').'); });
            };

            // ---- Tablero -------------------------------------------------------------------------------------------------
            const WEIGHT = { incomplete: 0, pending: 1, complete: 2, finished: 3 };
            const STATE_LABEL = { complete: 'Completa', incomplete: 'Incompleta', pending: 'Por iniciar', finished: 'Finalizada' };
            const initials = (name) => String(name).trim().split(/\s+/).slice(0, 2).map((word) => word.charAt(0)).join('').toUpperCase();
            const plural = (n, one, many) => n + ' ' + (n === 1 ? one : many);

            function load() {
                const mine = ++view.request;

                $.get(dataUrl, { date: view.date, schedule: view.schedule })
                    .done(function (data) {
                        if (mine !== view.request) {
                            return;
                        }
                        view.data = data;
                        render();
                        $('#dbUpdated').text('Actualizado ' + new Date().toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit', second: '2-digit' }));
                    })
                    .fail(function (xhr) { window.crudShowError(xhr, 'No se pudo cargar el tablero del día.'); });
            }

            function renderSummary(data) {
                const t = data.totals;
                // Las que aún no empiezan (un día futuro, u hoy antes de la hora de su turno) no se evalúan: ni completas ni faltas.
                const started = t.programmings - t.pending;
                const waiting = data.is_future || !started;
                const percent = started ? Math.round(t.complete * 100 / started) : 0;
                const circumference = 2 * Math.PI * 50;

                $('#dbDayLabel').text((data.is_today ? 'Hoy · ' : '') + data.label);
                $('#dbRingBar').attr('stroke-dasharray', (circumference * percent / 100) + ' ' + circumference);
                $('#dbRingNum').text(!t.programmings || waiting ? '—' : percent + '%');
                $('#dbRingCap').text(waiting ? 'por iniciar' : 'completas');

                let headline;
                if (!t.programmings) {
                    headline = 'No hay programaciones este día';
                } else if (waiting) {
                    headline = plural(t.pending, 'programación por iniciar', 'programaciones por iniciar');
                } else if (!t.incomplete) {
                    headline = t.pending ? 'Todas las zonas con turno iniciado pueden empezar su recorrido'
                        : (t.programmings === 1 ? 'La zona puede iniciar su recorrido' : 'Todas las zonas pueden iniciar su recorrido');
                } else {
                    headline = 'Falta personal en ' + t.incomplete + ' de '
                        + (t.pending ? plural(started, 'programación iniciada', 'programaciones iniciadas') : plural(started, 'programación', 'programaciones'));
                }
                $('#dbHeadline').text(headline);

                const share = (n) => (t.programmings ? (n * 100 / t.programmings) : 0) + '%';
                $('#dbMeter .m-complete').css('width', share(t.complete));
                $('#dbMeter .m-incomplete').css('width', share(t.incomplete));
                $('#dbMeter .m-pending').css('width', share(t.pending));

                const facts = [['f-total', t.programmings, 'Programaciones']];
                if (data.is_future) {
                    facts.push(['f-pending', t.pending, 'Sin asistencias todavía']);
                } else {
                    facts.push(['f-complete', t.complete, 'Completas'], ['f-incomplete', t.incomplete, 'Incompletas']);
                    if (t.pending) {
                        facts.push(['f-pending', t.pending, 'Por iniciar']);
                    }
                    facts.push(['f-missing', t.missing, 'Personal faltante']);
                }
                $('#dbFacts').html(facts.map((fact) => '<span class="db-fact ' + fact[0] + '"><b>' + fact[1] + '</b>' + fact[2] + '</span>').join(''));
            }

            function personChip(person) {
                const status = person.present === true ? 'is-present' : (person.present === false ? 'is-absent' : 'is-unknown');
                const icon = person.present === true ? 'bi-check-circle-fill' : (person.present === false ? 'bi-x-circle-fill' : 'bi-hourglass-split');
                // Verde mientras su última marcación sea una entrada; rojo si no marcó o ya marcó su salida.
                const mark = person.mark;
                const title = person.present === true
                    ? (mark && mark.time ? 'Presente: su última marcación fue una entrada a las ' + mark.time : 'Presente')
                    : (person.present === false
                        ? (mark && mark.state === 'out' ? 'Marcó su salida a las ' + mark.time : 'No registra asistencia')
                        : (view.data && view.data.is_future ? 'Aún sin asistencias' : 'Su turno aún no empieza'));

                return '<li class="db-person ' + status + '" title="' + title + '">'
                    + '<span class="db-ava">' + esc(initials(person.name)) + '</span>'
                    + '<span class="db-pname">' + esc(person.name) + '<small>' + (person.role === 'driver' ? 'Conductor' : 'Ayudante') + '</small></span>'
                    + '<i class="bi ' + icon + '"></i></li>';
            }

            function rowHtml(item) {
                const percent = item.total ? Math.round(item.present * 100 / item.total) : 0;
                // Una «por iniciar» solo muestra cuántos ya llegaron (si alguien se adelantó); si nadie, solo el tamaño de la cuadrilla.
                const arrived = item.state === 'pending' && item.present > 0;
                const known = item.state !== 'pending' || arrived;

                return '<article class="db-row is-' + item.state + '">'
                    + '<div class="db-main"><h3 class="db-zone">' + esc(item.zone) + '</h3>'
                    + '<p class="db-meta">' + (item.group ? '<span><i class="bi bi-people"></i> ' + esc(item.group) + '</span>' : '')
                    + '<span><i class="bi bi-truck"></i> ' + esc(item.vehicle.plate) + '</span></p></div>'
                    + '<ul class="db-crew">' + item.crew.map(personChip).join('') + '</ul>'
                    + '<div class="db-gauge">' + (known
                        ? '<b>' + item.present + '<small>/' + item.total + '</small></b><span>' + (arrived ? 'ya llegaron' : 'presentes') + '</span><div class="db-bar"><i style="width:' + percent + '%"></i></div>'
                        : '<b>' + item.total + '</b><span>en la cuadrilla</span>')
                    + '</div>'
                    + '<div class="db-actions"><span class="db-state s-' + item.state + '">' + STATE_LABEL[item.state] + '</span>'
                    + '<button type="button" class="btn btn-sm ' + (item.state === 'incomplete' ? 'btn-primary' : 'btn-ghost') + ' db-open" data-id="' + item.id + '">'
                    + '<i class="bi bi-eye me-1"></i>Ver detalle</button></div>'
                    + '</article>';
            }

            function renderBoard(data) {
                const wanted = (item) => view.state === 'all'
                    || (view.state === 'incomplete' ? item.state === 'incomplete' : ['complete', 'finished'].indexOf(item.state) !== -1);
                const items = data.items.filter(wanted);

                if (!items.length) {
                    const empty = !data.items.length
                        ? ['bi-calendar-x', 'No hay programaciones para este día', 'Cuando el día tenga programaciones, aparecerán aquí agrupadas por turno.']
                        : ['bi-funnel', 'Ninguna programación coincide con el filtro', 'Cambie «Mostrar» o el turno para ver las demás.'];

                    $('#dbBoard').html('<div class="db-empty"><i class="bi ' + empty[0] + '"></i><b>' + empty[1] + '</b><span>' + empty[2] + '</span></div>');
                    return;
                }

                // Por turno, en el orden del día; dentro de cada uno, primero lo que hay que atender.
                const order = [];
                const byShift = {};
                items.forEach(function (item) {
                    if (!byShift[item.schedule.id]) {
                        byShift[item.schedule.id] = { schedule: item.schedule, items: [] };
                        order.push(item.schedule.id);
                    }
                    byShift[item.schedule.id].items.push(item);
                });

                $('#dbBoard').html(order.map(function (id) {
                    const shift = byShift[id];
                    const rows = shift.items.slice().sort((a, b) => WEIGHT[a.state] - WEIGHT[b.state]);
                    const attention = rows.filter((item) => item.state === 'incomplete').length;
                    const timing = shift.schedule.timing;

                    return '<section class="db-shift"><header class="db-shift-head">'
                        + '<span class="db-shift-name">' + esc(shift.schedule.name) + '</span>'
                        + '<span class="db-shift-time">' + shift.schedule.start + ' – ' + shift.schedule.end + '</span>'
                        + (timing ? '<span class="db-timing is-' + timing.key + '">' + esc(timing.text) + '</span>' : '')
                        + '<span class="db-shift-count">' + plural(rows.length, 'programación', 'programaciones')
                        + (attention ? ' · <b>' + attention + ' por atender</b>' : '') + '</span></header>'
                        + rows.map(rowHtml).join('') + '</section>';
                }).join(''));
            }

            function render() {
                renderSummary(view.data);
                renderBoard(view.data);
            }

            // ---- Controles -----------------------------------------------------------------------------------------------
            const shift = (days) => {
                const d = new Date(view.date + 'T12:00:00');
                d.setDate(d.getDate() + days);
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            };

            function setDate(date) {
                if (!date) {
                    return;
                }
                view.date = date;
                $('#dbDate').val(date);
                load();
            }

            $('#dbDate').on('change', function () { setDate(this.value); });
            $('#dayPrev').on('click', function () { setDate(shift(-1)); });
            $('#dayNext').on('click', function () { setDate(shift(1)); });
            $('#dayToday').on('click', function () { setDate(today); });
            $('#btnRefresh').on('click', load);

            $('#segSchedule').on('click', 'button', function () {
                $('#segSchedule button').removeClass('is-on');
                $(this).addClass('is-on');
                view.schedule = String($(this).data('value'));
                load();
            });

            $('#segState').on('click', 'button', function () {
                $('#segState button').removeClass('is-on');
                $(this).addClass('is-on');
                view.state = String($(this).data('value'));
                if (view.data) {
                    renderBoard(view.data);
                }
            });

            // El día de hoy se actualiza solo (llegan las asistencias): se pausa mientras hay un panel abierto.
            setInterval(function () {
                if (view.date === today && !drawerEl.classList.contains('show') && !document.hidden) {
                    load();
                }
            }, REFRESH_MS);

            // ---- Detalle y cambio de personal -------------------------------------------------------------------------
            const reload = load; // lo usa el editor de turno, vehículo y personal

            $(document).on('click', '.db-open', function () {
                window.crudOpenForm(showUrl.replace('__ID__', $(this).data('id')), 'Detalle de la programación', 'Asistencia del personal y cambios.');
            });

            // El mismo editor de la pantalla de Programación, como acceso directo para cambiar el turno, el vehículo o el personal.
            $(document).on('click', '#btnEditDay', function () {
                window.crudOpenForm($('#ddRoot').data('edit-url'), 'Modificar programación', 'Cambie el turno, el vehículo o el personal de este día.');
            });

            // «Cambiar» en una persona: el mismo editor, con esa persona ya elegida en «Personal actual» (no hay que buscarla).
            $(document).on('click', '.dd-change', function () {
                window.crudOpenForm($('#ddRoot').data('edit-url') + '?staff=' + $(this).data('staff'), 'Cambiar personal',
                    'La persona ya está elegida: seleccione quién la reemplaza.');
            });

            // ---- Marcar asistencia desde el detalle (atajo de Asistencias) ----------------------------------------------
            const markUrl = @json(route('admin.dashboard.mark', '__ID__'));

            // Registra la marcación de ahora (de una persona, o la entrada de todos los que faltan) y refresca el panel y el tablero.
            function sendMark(data) {
                const id = $('#ddRoot').data('id');

                $('#ddRoot .dd-do, #ddRoot #btnMarkAll').prop('disabled', true);

                $.post(markUrl.replace('__ID__', id), Object.assign({ _token: @json(csrf_token()) }, data))
                    .done(function (res) {
                        window.crudShowSuccess(res.message);

                        if (res.warnings && res.warnings.length) {
                            Swal.fire({ title: 'Quedó pendiente', text: res.warnings.join('. ') + '.', icon: 'warning', confirmButtonText: 'Entendido', confirmButtonColor: '#0372ae' });
                        }

                        window.crudOpenForm(showUrl.replace('__ID__', id), 'Detalle de la programación', 'Asistencia del personal y cambios.');
                        load();
                    })
                    .fail(function (xhr) {
                        $('#ddRoot .dd-do, #ddRoot #btnMarkAll').prop('disabled', false);
                        window.crudShowError(xhr, 'No se pudo registrar la asistencia (' + xhr.status + ').');
                    });
            }

            // La entrada se registra con un clic; la salida pide confirmar (es la que se marca sin querer).
            $(document).on('click', '.dd-do', function () {
                const $button = $(this);
                const data = { user_id: $button.data('user') };

                if ($button.data('type') !== 'salida') {
                    sendMark(data);
                    return;
                }

                Swal.fire({
                    title: '¿Registrar la salida?', text: $button.data('name') + ' dejará de figurar como presente.', icon: 'question',
                    showCancelButton: true, confirmButtonText: 'Sí, registrar salida', cancelButtonText: 'Cancelar', confirmButtonColor: '#0372ae'
                }).then(function (result) {
                    if (result.isConfirmed) {
                        sendMark(data);
                    }
                });
            });

            $(document).on('click', '#btnMarkAll', function () {
                sendMark({});
            });

            // ---- Editor de turno, vehículo y personal (compartido con Programación) ------------------------------------
            @include('admin.programmings.partials.plan-helpers')
            @include('admin.programmings.partials.modify-scripts')

            $(drawerEl).on('hidden.bs.offcanvas', function () { $(drawerEl).find('.drawer-body').empty(); });

            load();
        });
    </script>
@stop
