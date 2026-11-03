{{--
    JS de «Modificar programación» (admin.programmings.edit). Va dentro del $(function () {...}) del listado y usa sus
    ayudantes: esc, list, errorsHtml, setBanner y reload.
--}}
// =========================================================================================================
// Modificar programación: cambios de turno, vehículo o personal, cada uno con su motivo
// =========================================================================================================
let changes = [];          // los cambios agregados a la lista «Cambios registrados»
let modifyData = null;
const draftRequest = { schedule: 0, vehicle: 0, staff: 0 };

const OK_TEXT = { schedule: 'Turno disponible para el cambio', vehicle: 'Vehículo disponible para el cambio', staff: 'Personal disponible para el cambio' };

// Lo que se envía al servidor de cada cambio (el valor anterior lo conoce él: no se confía en la pantalla).
function changesPayload(items) {
    return items.map((change) => ({
        type: change.kind, old_id: change.old_id || '', new_id: change.new_id,
        reason_id: change.reason_id || '', description: change.description || ''
    }));
}

// Dos cambios son del mismo objetivo si cambian lo mismo: el turno, el vehículo o a la misma persona.
function sameTarget(a, b) {
    return a.kind === b.kind && (a.kind !== 'staff' || String(a.old_id) === String(b.old_id));
}

function csrf() {
    return $('#modifyForm [name="_token"]').val();
}

function renderChanges() {
    const $body = $('#changesTable tbody').empty();

    changes.forEach(function (change, index) {
        $('<tr>')
            .append($('<td>').html('<span class="change-badge change-' + change.badge + '"><i class="bi bi-arrow-left-right"></i> ' + esc(change.typeLabel) + '</span>'))
            .append($('<td>').text(change.from))
            .append($('<td>').html('<b>' + esc(change.to) + '</b>'))
            .append($('<td>').text(change.reason || '—'))
            .append($('<td>').text(change.description || '—'))
            .append($('<td>').html('<button type="button" class="btn-icon btn-icon-delete cc-remove" data-index="' + index + '" title="Quitar este cambio"><i class="bi bi-trash3"></i></button>'))
            .appendTo($body);
    });

    $('#changesTable').prop('hidden', !changes.length);
    $('#changesEmpty').prop('hidden', changes.length > 0);
    $('#btnSaveChanges').prop('disabled', !changes.length);
}

// Lo que el usuario eligió en una tarjeta, todavía sin agregar a la lista.
function draftOf($card) {
    const kind = $card.data('kind');
    const draft = { kind: kind, new_id: $card.find('.cc-new').val() };

    if (kind === 'schedule') {
        draft.typeLabel = 'Turno';
        draft.badge = 'schedule';
        draft.from = modifyData.schedule;
        draft.to = $card.find('.cc-new option:selected').text();
    } else if (kind === 'vehicle') {
        draft.typeLabel = 'Vehículo';
        draft.badge = 'vehicle';
        draft.from = modifyData.vehicle;
        draft.to = $card.find('.cc-new option:selected').data('label') || $card.find('.cc-new option:selected').text();
    } else {
        const member = modifyData.crew.find((person) => String(person.id) === String($('#oldStaff').val()));

        draft.old_id = member ? member.id : '';
        draft.typeLabel = member && member.role === 'driver' ? 'Conductor' : 'Ayudante';
        draft.badge = member && member.role === 'driver' ? 'driver' : 'assistant';
        draft.from = member ? member.name : '';
        draft.to = $card.find('.cc-new option:selected').data('name') || '';
    }

    return draft;
}

function cardStatus($card, kind, html) {
    const $status = $card.find('.cc-status');

    if (!kind) {
        $status.prop('hidden', true).empty();
        return;
    }
    $status.attr('class', 'cc-status is-' + kind).html(html).prop('hidden', false);
}

// Aviso amarillo (no es un error: no impide agregar el cambio). Solo la tarjeta de personal lo usa.
function cardWarning($card, html) {
    const $warning = $card.find('.cc-warning');

    if (!html) {
        $warning.prop('hidden', true).empty();
        return;
    }
    $warning.html(html).prop('hidden', false);
}

// Lo que se avisa si la persona elegida no está presente ese día (el servidor ya trae el texto según el caso).
function presenceWarning($card) {
    const $selected = $card.find('.cc-new option:selected');
    const presence = $selected.data('presence');

    return presence && presence.warning
        ? '<i class="bi bi-exclamation-triangle-fill"></i><span><b>' + esc($selected.data('name')) + '</b> ' + esc(presence.warning) + '.</span>'
        : '';
}

function resetCard($card) {
    cardWarning($card, '');
    $card.find('.cc-new, .cc-reason').val('');
    $card.find('.cc-text').val('').removeData('auto').removeClass('is-invalid');
    $card.find('.cc-add').prop('disabled', true);
    cardStatus($card, null);

    if ($card.data('kind') === 'staff') {
        $('#oldStaff').val('');
        $('#newStaff').prop('disabled', true).html('<option value="">Seleccione primero a quién reemplaza</option>');
    }
}

// Revisa con el servidor si el cambio que se está armando es posible (junto con los que ya están en la lista).
function checkDraft($card) {
    const draft = draftOf($card);
    const kind = draft.kind;
    const $add = $card.find('.cc-add').prop('disabled', true);

    cardWarning($card, kind === 'staff' && draft.new_id ? presenceWarning($card) : '');

    if (!draft.new_id || (kind === 'staff' && !draft.old_id)) {
        cardStatus($card, null);
        return;
    }

    const items = changes.filter((change) => !sameTarget(change, draft)).concat([draft]);
    const mine = ++draftRequest[kind];

    $.post($('#modifyForm').data('validate-url'), { _token: csrf(), changes: changesPayload(items) })
        .done(function (plan) {
            if (mine !== draftRequest[kind]) {
                return;
            }

            if (plan.ok) {
                cardStatus($card, 'ok', '<i class="bi bi-check-circle-fill"></i> ' + OK_TEXT[kind]);
            } else {
                const suggestion = (plan.suggestions || []).filter((text) => text.indexOf('Reemplazar') === 0)[0];

                cardStatus($card, 'bad', '<i class="bi bi-x-circle-fill"></i> ' + plan.errors.slice(0, 3).map(esc).join('<br>')
                    + (suggestion ? '<br><b>Sugerencia:</b> ' + esc(suggestion) : ''));
            }
            $add.prop('disabled', !plan.ok);
        })
        .fail(function (xhr) { window.crudShowError(xhr, 'No se pudo revisar el cambio.'); });
}

window.modifyFormReady = function () {
    const $form = $('#modifyForm');

    modifyData = JSON.parse($form.find('#modifyData').text());
    changes = [];
    renderChanges();

    // Llegó con «Cambiar» de una persona: ya está elegida en «Personal actual», solo falta decir quién la reemplaza.
    if (modifyData.preselect) {
        const $card = $form.find('.change-card[data-kind="staff"]').addClass('is-picked');

        $('#oldStaff').val(String(modifyData.preselect)).trigger('change');
        $card[0].scrollIntoView({ block: 'nearest' });
        setTimeout(function () { $('#newStaff').trigger('focus'); }, 150);
    }

    $form.off('submit.modify').on('submit.modify', function (e) {
        e.preventDefault();
        e.stopPropagation(); // el guardado genérico del panel no sirve: los avisos van en el recuadro de arriba

        const $submit = $('#btnSaveChanges').prop('disabled', true);

        $.post($form.attr('action'), { _token: csrf(), _method: 'PUT', changes: changesPayload(changes) })
            .done(function (response) {
                window.crudDrawer.hide();
                reload();
                window.crudShowSuccess(response.message);
            })
            .fail(function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.plan) {
                    setBanner($('#modifyBanner'), 'bad', errorsHtml(xhr.responseJSON.plan));
                } else {
                    window.crudShowError(xhr, 'No se pudo reprogramar el día.');
                }
                $submit.prop('disabled', false);
            });
    });
};

// El personal que reemplaza a alguien es del mismo tipo (conductor o ayudante) y no está ya en esta programación.
$(document).on('change', '#modifyForm #oldStaff', function () {
    const $card = $(this).closest('.change-card');
    const member = modifyData.crew.find((person) => String(person.id) === String(this.value));
    const $new = $('#newStaff');

    cardStatus($card, null);
    cardWarning($card, '');
    $card.find('.cc-add').prop('disabled', true);

    if (!member) {
        $new.prop('disabled', true).html('<option value="">Seleccione primero a quién reemplaza</option>');
        return;
    }

    const inCrew = modifyData.crew.map((person) => person.id);
    $new.empty().append('<option value="">Seleccione al nuevo ' + (member.role === 'driver' ? 'conductor' : 'ayudante') + '</option>');

    (member.role === 'driver' ? modifyData.drivers : modifyData.assistants)
        .filter((person) => inCrew.indexOf(person.id) === -1)
        .forEach(function (person) {
            const presence = person.presence;

            // «🟢 Ana Ruiz — DNI 123 · presente»: el círculo dice si ya marcó asistencia ese día.
            $('<option>').val(person.id).data('name', person.name).data('presence', presence)
                .text((presence ? presence.dot + ' ' : '') + person.name + ' — DNI ' + person.dni + (presence ? ' · ' + presence.label : ''))
                .appendTo($new);
        });

    $new.prop('disabled', false);
});

$(document).on('change', '#modifyForm .cc-new', function () {
    checkDraft($(this).closest('.change-card'));
});

// Al elegir un motivo predefinido la descripción se completa sola (si el usuario no escribió otra cosa).
$(document).on('change', '#modifyForm .cc-reason', function () {
    const $text = $(this).closest('.cc-body').find('.cc-text');
    const auto = $(this).find('option:selected').data('description') || '';

    if (!$text.val() || $text.val() === $text.data('auto')) {
        $text.val(auto);
    }
    $text.data('auto', auto).removeClass('is-invalid');
});

$(document).on('input', '#modifyForm .cc-text', function () {
    $(this).removeClass('is-invalid');
});

$(document).on('click', '#modifyForm .cc-add', function () {
    const $card = $(this).closest('.change-card');
    const draft = draftOf($card);
    const $text = $card.find('.cc-text');
    const reasonId = $card.find('.cc-reason').val();
    const description = $.trim($text.val());

    // Cada cambio lleva su motivo: uno de la lista y/o un texto.
    if (!reasonId && !description) {
        $text.addClass('is-invalid').trigger('focus');
        cardStatus($card, 'bad', '<i class="bi bi-x-circle-fill"></i> Indique el motivo del cambio: elija uno predefinido o escríbalo.');
        return;
    }

    draft.reason_id = reasonId;
    draft.reason = reasonId ? $card.find('.cc-reason option:selected').text() : '';
    draft.description = description;

    // Un cambio nuevo del mismo objetivo reemplaza al anterior (el valor anterior sigue siendo el original).
    changes = changes.filter((change) => !sameTarget(change, draft));
    changes.push(draft);

    $('#modifyBanner').prop('hidden', true);
    renderChanges();
    resetCard($card);
});

$(document).on('click', '#modifyForm .cc-remove', function () {
    changes.splice(Number($(this).data('index')), 1);
    renderChanges();
});
