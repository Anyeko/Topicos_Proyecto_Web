{{--
    JS de la programación masiva (admin.programmings.mass). Va dentro del $(function () {...}) del listado y usa sus ayudantes:
    esc, list, notesHtml, errorsHtml, setBanner, plainData y reload.
--}}
// =========================================================================================================
// Programación masiva
// =========================================================================================================
let massShown = false;
let holidayOmit = {};   // fecha → ¿se omite? (por defecto sí; al volver a cargar el rango se conserva lo que el usuario eligió)

const datesSet = () => $('#massForm [name="start_date"]').val() && $('#massForm [name="end_date"]').val();
const idleText = () => (datesSet() ? 'Valide la disponibilidad para ver el estado' : 'Seleccione fechas para validar');

// Una tarjeta quitada o fuera del filtro por turno se desactiva: sus campos no se envían ni se validan.
function setCardActive($card, active) {
    $card.find('input, select').prop('disabled', !active);
}

function refreshCount() {
    const $all = $('#massGrid .mass-card');
    const removed = $all.filter('.is-removed').length;
    const active = $all.not('.is-removed, .is-hidden').length;

    $('#massCount').text($all.length ? '(' + active + ' de ' + $all.length + ')' : '');
    $('#massRestore').prop('hidden', removed === 0);
    $('#massRemoved').text(removed + (removed === 1 ? ' grupo quitado' : ' grupos quitados'));
}

function applyShiftFilter() {
    const schedule = String($('#massShifts .is-active').data('schedule') || '');

    $('#massGrid .mass-card').each(function () {
        const $card = $(this);
        const hidden = schedule !== '' && String($card.data('schedule')) !== schedule;

        $card.toggleClass('is-hidden', hidden);
        setCardActive($card, !hidden && !$card.hasClass('is-removed'));
    });
    refreshCount();
}

// Cualquier cambio deja sin efecto el resultado anterior: hay que volver a validar para poder guardar.
function massDirty() {
    $('#btnSaveMass').prop('disabled', true);
    $('#btnSaveValid').prop('hidden', true);
    $('#massGrid .mass-card').removeClass('is-ok is-bad');
    $('#massGrid select, #massGrid .picker-input').removeClass('is-valid is-invalid');
    $('#massGrid .slot-note').attr('class', 'slot-note').text(idleText());
    $('#massGeneral').prop('hidden', true);

    if (massShown) {
        setBanner($('#massBanner'), 'info', '<div class="pb-title"><i class="bi bi-info-circle-fill"></i> Los datos han cambiado. Valide la disponibilidad nuevamente.</div>');
    }
}

// ---- Feriados del rango: los marcados NO se programan; los que se dejan sin marcar viajan como include_holidays[] ---------
function syncHolidayInputs() {
    const $box = $('#holidayInputs').empty();

    $('#holidayList .hb-check').each(function () {
        const date = $(this).data('date');
        holidayOmit[date] = this.checked;

        if (!this.checked) {
            $box.append($('<input type="hidden" name="include_holidays[]">').val(date));
        }
    });
}

function loadHolidays() {
    const from = $('#massForm [name="start_date"]').val();
    const to = $('#massForm [name="end_date"]').val();
    const $list = $('#holidayList');

    if (!from || !to || from > to) {
        $list.html('<span class="hb-empty">Seleccione un rango de fechas para ver los feriados.</span>');
        syncHolidayInputs();
        return;
    }

    $.getJSON($('#massForm').data('holidays-url'), { from: from, to: to }).done(function (response) {
        $list.empty();

        if (!response.holidays.length) {
            $list.html('<span class="hb-empty">No hay feriados activos en ese rango.</span>');
        }

        response.holidays.forEach(function (holiday) {
            $('<label class="hb-item">')
                .append($('<input type="checkbox" class="hb-check">').data('date', holiday.date).prop('checked', holidayOmit[holiday.date] !== false))
                .append($('<span>').html('<b>' + esc(holiday.label) + '</b> ' + esc(holiday.weekday) + ' — ' + esc(holiday.description)))
                .appendTo($list);
        });

        syncHolidayInputs();
    });
}

// ---- Resultado de la validación ------------------------------------------------------------------------------------
// Bajo cada puesto de personal: si esa persona puede salir en esas fechas o por qué no.
function paintSlot($slot, status) {
    const $note = $slot.find('.slot-note');
    const $input = $slot.find('.picker-input');
    $input.removeClass('is-valid is-invalid');

    if (!$slot.find('.picker-value').val()) {
        $note.attr('class', 'slot-note').text('Sin asignar');
    } else if (status && status.errors.length) {
        $input.addClass('is-invalid');
        $note.attr('class', 'slot-note is-bad').html(status.errors.slice(0, 2).map(esc).join('<br>'));
    } else {
        $input.addClass('is-valid');
        $note.attr('class', 'slot-note is-ok').text('Disponible en esas fechas');
    }
}

// Bajo el selector de vehículo: si ese vehículo sirve para esas fechas (disponible, libre en el turno y con capacidad para el personal).
function paintVehicle($card, vehicle) {
    const $select = $card.find('select.mc-vehicle');
    const $note = $select.next('.slot-note');
    $select.removeClass('is-valid is-invalid');

    if (vehicle && vehicle.errors.length) {
        $select.addClass('is-invalid');
        $note.attr('class', 'slot-note is-bad').html(vehicle.errors.slice(0, 2).map(esc).join('<br>'));
    } else {
        $select.addClass('is-valid');
        $note.attr('class', 'slot-note is-ok').text('Disponible en esas fechas');
    }
}

// Al cambiar de vehículo los puestos de ayudante se ajustan a su capacidad (1 conductor + capacidad - 1 ayudantes). Un puesto ya
// elegido no se quita: si sobran, la validación avisa que el vehículo no admite tantas personas.
function syncAssistantSlots($card) {
    const capacity = Number($card.find('select.mc-vehicle option:selected').data('capacity')) || 0;
    const $box = $card.find('.mc-assistants');
    const filled = $box.find('.mc-slot').filter(function () { return $(this).find('.picker-value').val() !== ''; }).length;
    const target = Math.max(capacity - 1, filled, 0);
    const group = $card.data('id');

    while ($box.find('.mc-slot').length > target) {
        const $last = $box.find('.mc-slot').last();
        if ($last.find('.picker-value').val()) {
            break;
        }
        $last.remove();
    }

    while ($box.find('.mc-slot').length < target) {
        const index = $box.find('.mc-slot').length;
        $box.append($($('#massAssistantTemplate').html().replace(/__g__/g, group).replace(/__n__/g, index + 1).replace(/__i__/g, index)));
    }

    $box.find('.mc-slot').each(function (index) {
        $(this).find('.mc-label').text('Ayudante ' + (index + 1) + ':');
        $(this).find('.slot-note').attr('data-slot', 'assistant-' + index);
    });
}

// El buscador de personal pide solo a quien está libre en las fechas elegidas, según los días de trabajo del grupo; deja fuera a quienes
// ya están en otro puesto de la misma tarjeta y a quienes ya están en otra tarjeta de la misma tanda con el mismo turno y algún día en
// común (esos se pisarían seguro; con otro turno lo decide la validación, que conoce las horas).
window.pickerContext = function ($picker) {
    const $card = $picker.closest('.mass-card');

    if (!$card.length || !datesSet()) {
        return {};
    }

    const own = $picker.find('.picker-value').val();
    const days = $card.data('days') || [];
    const taken = $card.find('.picker-value').map(function () { return $(this).val(); }).get();

    $('#massGrid .mass-card').not($card).not('.is-removed, .is-hidden').each(function () {
        const $other = $(this);
        const shared = ($other.data('days') || []).some(function (day) { return days.indexOf(day) !== -1; });

        if (shared && String($other.data('schedule')) === String($card.data('schedule'))) {
            $other.find('.picker-value').each(function () { taken.push($(this).val()); });
        }
    });

    return {
        from: $('#massForm [name="start_date"]').val(),
        to: $('#massForm [name="end_date"]').val(),
        days: days,
        include_holidays: $('#holidayInputs input').map(function () { return $(this).val(); }).get(),
        exclude: taken.filter(function (id) { return id !== '' && id !== own; }),
    };
};

function renderMass(plan) {
    const $banner = $('#massBanner');
    $('#massGrid .mass-card').removeClass('is-ok is-bad');
    $('#massGeneral').prop('hidden', true);
    $('#btnSaveValid').prop('hidden', true);

    if (!plan.groups.length) {
        setBanner($banner, 'bad', '<div class="pb-title"><i class="bi bi-exclamation-triangle-fill"></i> Hay errores que corregir</div>' + list(plan.errors));
        $('#btnSaveMass').prop('disabled', true);
        return;
    }

    let bad = 0;
    const $general = $('#massGeneralList').empty();

    plan.groups.forEach(function (group) {
        const $card = $('#massGrid .mass-card[data-id="' + group.id + '"]');
        const byId = {};

        [group.crew.driver].concat(group.crew.assistants).forEach(function (member) {
            if (member) {
                byId[member.id] = member;
            }
        });

        $card.addClass(group.ok ? 'is-ok' : 'is-bad');
        $card.find('.mc-slot').each(function () {
            paintSlot($(this), byId[$(this).find('.picker-value').val()]);
        });
        paintVehicle($card, group.crew.vehicle);

        if (!group.ok) {
            bad++;
        }

        // Resultado de validación general: un desplegable por grupo con sus días no cubiertos, errores y advertencias.
        const warnings = group.warnings.slice();
        if (group.skipped.length) {
            warnings.unshift('Se omiten ' + group.skipped.length + (group.skipped.length === 1 ? ' feriado: ' : ' feriados: ')
                + group.skipped.map((s) => s.date + ' (' + s.description + ')').join(', ') + '.');
        }

        let body = '';
        if (group.uncovered.count) {
            body += '<div class="mg-line"><i class="bi bi-calendar-x"></i> <b>Días no cubiertos:</b> ' + group.uncovered.count
                + (group.uncovered.count === 1 ? ' día no cubierto' : ' días no cubiertos') + ' (el grupo solo trabaja: ' + esc(group.uncovered.works) + ')</div>';
        }
        if (group.errors.length) {
            body += '<div class="mg-block mg-err"><b><i class="bi bi-x-circle-fill"></i> Errores:</b>' + list(group.errors)
                + (group.suggestions.length ? '<b><i class="bi bi-lightbulb-fill"></i> Sugerencias:</b>' + list(group.suggestions) : '') + '</div>';
        }
        if (warnings.length) {
            body += '<div class="mg-block mg-warn"><b><i class="bi bi-exclamation-triangle-fill"></i> Advertencias:</b>' + list(warnings) + '</div>';
        }
        if (group.ok) {
            body += '<div class="mg-block mg-ok"><i class="bi bi-check-circle-fill"></i> Se generarán ' + group.count + (group.count === 1 ? ' programación' : ' programaciones') + '.</div>';
        }

        $('<details class="mg-item' + (group.ok ? '' : ' is-bad') + '"' + (group.ok ? '' : ' open') + '>')
            .html('<summary><i class="bi bi-people-fill"></i> <b>' + esc(group.name) + '</b> <small>' + esc(group.zone) + ' · ' + esc(group.schedule) + '</small>'
                + '<span class="mg-badges">' + (group.ok ? '<span class="gb gb-ok">Sin errores</span>' : '<span class="gb gb-bad">Con errores</span>')
                + (warnings.length ? '<span class="gb gb-warn">Con advertencias</span>' : '') + '</span></summary><div class="mg-body">' + (body || '—') + '</div>')
            .appendTo($general);
    });

    const count = plan.groups.length;
    const okCount = count - bad;

    $('#massGeneralTitle').html(bad
        ? '<i class="bi bi-exclamation-triangle-fill"></i> Resultado de validación general'
        : '<i class="bi bi-check-circle-fill"></i> Resultado de validación general').toggleClass('is-bad', bad > 0);
    $('#massGeneral').prop('hidden', false);

    setBanner($banner, plan.ok ? 'ok' : 'bad', plan.ok
        ? '<div class="pb-title"><i class="bi bi-check-circle-fill"></i> Todo está correcto. Puede guardar la programación.</div>'
            + '<div class="pb-sub">Se generarán ' + plan.total + (plan.total === 1 ? ' programación' : ' programaciones') + ' de ' + count + (count === 1 ? ' grupo.' : ' grupos.') + '</div>'
        : '<div class="pb-title"><i class="bi bi-exclamation-triangle-fill"></i> ' + bad + (bad === 1 ? ' grupo tiene errores' : ' grupos tienen errores') + '</div>'
            + '<div class="pb-sub">Corrija el personal de los grupos marcados en rojo o quítelos con la <b>✕</b> de su tarjeta para poder guardar'
            + (okCount ? '; también puede guardar solo los ' + okCount + (okCount === 1 ? ' grupo correcto.' : ' grupos correctos.') : '.') + '</div>');

    $('#btnSaveMass').prop('disabled', !plan.ok);
    $('#btnSaveValid').prop('hidden', plan.ok || okCount === 0)
        .html('<i class="bi bi-check2-square me-1"></i>Guardar solo los grupos correctos (' + okCount + ')');
}

// ---- Guardar ---------------------------------------------------------------------------------------------------------
function saveMass(onlyValid) {
    const $form = $('#massForm');
    const data = new FormData($form[0]);

    if (onlyValid) {
        data.append('only_valid', '1');
    }

    $('#btnSaveMass, #btnSaveValid').prop('disabled', true);

    $.ajax({ url: $form.attr('action'), type: 'POST', data: data, processData: false, contentType: false })
        .done(function (response) {
            window.crudDrawer.hide();
            reload();

            if (response.skipped && response.skipped.length) {
                // Los grupos que no se pudieron programar se muestran al final, con su primer motivo.
                Swal.fire({
                    icon: 'info',
                    title: 'Programación masiva registrada',
                    html: '<p>' + esc(response.message) + '.</p><p class="text-start mb-1"><b>No se programaron:</b></p><ul class="text-start">'
                        + response.skipped.map((group) => '<li><b>' + esc(group.name) + '</b>: ' + esc(group.errors[0] || '') + '</li>').join('') + '</ul>',
                    confirmButtonColor: '#0372ae',
                    confirmButtonText: 'Entendido'
                });
            } else {
                window.crudShowSuccess(response.message);
            }
        })
        .fail(function (xhr) {
            if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.plan) {
                renderMass(xhr.responseJSON.plan);
            } else {
                window.crudShowError(xhr, 'Las programaciones no se pudieron guardar.');
                $('#btnSaveMass').prop('disabled', false);
            }
        });
}

window.massFormReady = function () {
    const $form = $('#massForm');
    massShown = false;
    holidayOmit = {};
    refreshCount();

    $form.off('submit.mass').on('submit.mass', function (e) {
        e.preventDefault();
        e.stopPropagation(); // el guardado genérico del panel no sirve: los avisos van en los recuadros de esta pantalla
        saveMass(false);
    });
    $('#btnSaveValid').off('click.mass').on('click.mass', function () { saveMass(true); });
};

$(document).on('click', '#btnValidateMass', function () {
    const $form = $('#massForm');
    const $button = $(this).prop('disabled', true);

    $.post($form.data('validate-url'), plainData($form))
        .done(function (plan) { massShown = true; renderMass(plan); })
        .fail(function (xhr) { window.crudShowError(xhr, 'No se pudo validar la disponibilidad.'); })
        .always(function () { $button.prop('disabled', false); });
});

$(document).on('click', '#massShifts button', function () {
    $('#massShifts button').removeClass('btn-primary is-active').addClass('btn-outline-primary');
    $(this).removeClass('btn-outline-primary').addClass('btn-primary is-active');
    applyShiftFilter();
    massDirty();
});

// Qué tenía el grupo al quitarlo (vehículo, conductor y ayudantes elegidos), para seguir viéndolo en la tarjeta atenuada.
function removedSummary($card) {
    const vehicle = $card.find('select.mc-vehicle option:selected').text().replace(/\s*\(Capacidad:.*\)$/, '');
    const driver = $card.find('.mc-slot[data-kind="driver"] .picker-input').val();
    const assistants = $card.find('.mc-slot[data-kind="assistant"] .picker-input').map(function () { return $(this).val(); }).get().filter(Boolean);

    return [
        vehicle ? '<div><b>Vehículo:</b> ' + esc(vehicle) + '</div>' : '',
        '<div><b>Conductor:</b> ' + esc(driver || 'Sin asignar') + '</div>',
        '<div><b>Ayudantes:</b> ' + esc(assistants.length ? assistants.join(', ') : 'Sin asignar') + '</div>',
    ].join('');
}

$(document).on('click', '#massGrid .mc-remove', function () {
    const $card = $(this).closest('.mass-card');

    $card.find('.mc-removed-summary').html(removedSummary($card));
    $card.addClass('is-removed');
    setCardActive($card, false);
    refreshCount();
    massDirty();
});

// Restaurar un solo grupo: vuelve con lo que tenía y hay que validar de nuevo.
$(document).on('click', '#massGrid .mc-restore', function () {
    $(this).closest('.mass-card').removeClass('is-removed');
    applyShiftFilter();
    massDirty();
});

$(document).on('change', '#massGrid select.mc-vehicle', function () {
    syncAssistantSlots($(this).closest('.mass-card'));
});

$(document).on('click', '#btnRestore', function () {
    $('#massGrid .mass-card.is-removed').removeClass('is-removed');
    applyShiftFilter();
    massDirty();
});

$(document).on('input change', '#massForm :input', function () {
    if (this.id === 'btnValidateMass' || this.id === 'btnSaveMass' || this.id === 'btnSaveValid') {
        return;
    }
    if ($(this).hasClass('hb-check')) {
        syncHolidayInputs();
    } else if (this.name === 'start_date' || this.name === 'end_date') {
        loadHolidays();
    }
    massDirty();
});
