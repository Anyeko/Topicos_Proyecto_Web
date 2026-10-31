{{--
    JS del cambio masivo (admin.changes.create). Va dentro del $(function () {...}) del listado de cambios y usa sus
    ayudantes: esc, reload y changesListOf.
--}}
let mcData = null;

const MC_TEXT = {
    schedule: { old: 'Turno a reemplazar', new: 'Nuevo turno', pick: 'Seleccione el turno', pickNew: 'Seleccione el nuevo turno' },
    driver: { old: 'Conductor a reemplazar', new: 'Nuevo conductor', pick: 'Seleccione el conductor', pickNew: 'Seleccione el nuevo conductor' },
    assistant: { old: 'Ayudante a reemplazar', new: 'Nuevo ayudante', pick: 'Seleccione el ayudante', pickNew: 'Seleccione el nuevo ayudante' },
    vehicle: { old: 'Vehículo a reemplazar', new: 'Nuevo vehículo', pick: 'Seleccione el vehículo', pickNew: 'Seleccione el nuevo vehículo' }
};

function mcOptions(type) {
    if (type === 'schedule') {
        return mcData.schedules.map((item) => ({ id: item.id, text: item.label }));
    }
    if (type === 'vehicle') {
        return mcData.vehicles.map((item) => ({ id: item.id, text: item.label }));
    }

    return (type === 'driver' ? mcData.drivers : mcData.assistants).map((item) => ({ id: item.id, text: item.name + ' — DNI ' + item.dni }));
}

function mcFill() {
    const type = $('#massChangeForm [name="type"]:checked').val();
    const text = MC_TEXT[type];
    const options = mcOptions(type);
    const fill = function ($select, placeholder) {
        $select.empty().append($('<option>').val('').text(placeholder));
        options.forEach((item) => $select.append($('<option>').val(item.id).text(item.text)));
    };

    $('#mcOldLabel').text(text.old);
    $('#mcNewLabel').text(text.new);
    fill($('#mcOld'), text.pick);
    fill($('#mcNew'), text.pickNew);
}

// Lo que se reemplaza no puede ser también el valor nuevo.
function mcSyncNew() {
    const old = $('#mcOld').val();

    $('#mcNew option').prop('disabled', false);
    if (old) {
        $('#mcNew option[value="' + old + '"]').prop('disabled', true);
        if ($('#mcNew').val() === old) {
            $('#mcNew').val('');
        }
    }
}

function mcFullText() {
    const reason = $('#mcReason option:selected').data('name') || '';
    const detail = $.trim($('#mcDetail').val());

    $('#mcFull').val(reason ? reason + (detail ? ' - ' + detail : '') : detail);
}

function mcZonesHint() {
    const chosen = $('#mcZones input:checked').length;

    $('#mcZonesHint').text(chosen
        ? chosen + (chosen === 1 ? ' zona elegida: el cambio solo se aplica a ella.' : ' zonas elegidas: el cambio solo se aplica a ellas.')
        : 'Sin elegir ninguna, el cambio se aplica a todas las zonas.');
}

function mcShowStep(step) {
    const summary = step === 'summary';

    $('#mcStepForm, #mcFootForm').prop('hidden', summary);
    $('#mcStepSummary, #mcFootSummary').prop('hidden', !summary);
    $('#formDrawer .drawer-body').scrollTop(0);
}

function mcSummary(plan) {
    const s = plan.summary;

    $('#mcSumType').text('Cambio de ' + s.type_label.toLowerCase());
    $('#mcSumRange').html('<span class="mc-dates">Inicio: <b>' + esc(s.date_from) + '</b> · Fin: <b>' + esc(s.date_to) + '</b></span>');
    $('#mcSumZones').text(s.zone_names.length ? s.zone_names.join(', ') : 'Todas las zonas');
    $('#mcSumFrom').text(s.from);
    $('#mcSumTo').text(s.to);
    $('#mcSumReason').text(s.reason + (s.description ? ' - ' + s.description : ''));

    const noun = (n) => n + (n === 1 ? ' programación' : ' programaciones');
    let html = '<div class="mc-count is-ok"><b>' + plan.changeable + '</b><span>' + (plan.changeable === 1 ? 'programación se modificará' : 'programaciones se modificarán') + '</span></div>';

    if (plan.blocked) {
        html += '<div class="mc-count is-bad"><b>' + plan.blocked + '</b><span>' + (plan.blocked === 1 ? 'no se puede modificar' : 'no se pueden modificar') + '</span></div>';
    }
    html = '<div class="mc-counts">' + html + '</div>';

    if (plan.items.length) {
        const more = plan.changeable - plan.items.length;
        html += '<details class="mc-more" open><summary>Programaciones que se modificarán</summary><ul>'
            + plan.items.map((item) => '<li>' + esc(item) + '</li>').join('')
            + (more > 0 ? '<li class="is-more">y ' + noun(more) + ' más</li>' : '') + '</ul></details>';
    }

    if (plan.blocked_items.length) {
        const more = plan.blocked - plan.blocked_items.length;
        html += '<details class="mc-more is-bad"><summary>No se modificarán (no cumplen las reglas de disponibilidad)</summary>'
            + window.changesListOf(plan.blocked_items) + (more > 0 ? '<p class="is-more">y ' + noun(more) + ' más</p>' : '') + '</details>';
    }

    $('#mcResult').html(html);
    $('#mcConfirm').prop('checked', false);
    $('#btnMcConfirm').prop('disabled', true);
}

window.massChangeReady = function () {
    const $form = $('#massChangeForm');

    mcData = JSON.parse($('#mcData').text());
    mcFill();
    mcZonesHint();
    mcShowStep('form');

    // «Revisar cambios»: se calcula el resumen sin guardar. El guardado genérico del panel no sirve aquí, por eso el
    // manejador va en el propio formulario y corta la propagación.
    $form.off('.mc').on('submit.mc', function (e) {
        e.preventDefault();
        e.stopPropagation();

        const $review = $('#btnMcReview').prop('disabled', true);
        $('#mcBanner').prop('hidden', true);

        $.post($form.data('validate-url'), $form.serialize())
            .done(function (plan) {
                if (!plan.ok) {
                    const errors = plan.errors.length ? plan.errors : ['Ninguna de las programaciones del rango se puede modificar con ese cambio.'];

                    setBanner($('#mcBanner'), 'bad', '<div class="pb-title"><i class="bi bi-exclamation-triangle-fill"></i> No se puede aplicar el cambio</div>' + list(errors)
                        + (plan.blocked_items && plan.blocked_items.length ? '<div class="pb-title pb-gap">Motivos:</div>' + window.changesListOf(plan.blocked_items) : ''));
                    return;
                }
                mcSummary(plan);
                mcShowStep('summary');
            })
            .fail(function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                    window.crudShowFieldErrors($form, xhr.responseJSON.errors);
                } else {
                    window.crudShowError(xhr, 'No se pudo revisar el cambio.');
                }
            })
            .always(function () { $review.prop('disabled', false); });
    });
};

$(document).on('change', '#massChangeForm [name="type"]', function () {
    mcFill();
    $('#massChangeForm .is-invalid').removeClass('is-invalid');
    $('#massChangeForm .invalid-feedback.js-error').remove();
});
$(document).on('change', '#mcOld', mcSyncNew);
$(document).on('change', '#mcReason', mcFullText);
$(document).on('input', '#mcDetail', mcFullText);
$(document).on('change', '#mcZones input', mcZonesHint);

$(document).on('input', '#mcZoneSearch', function () {
    const term = $.trim(this.value).toLowerCase();

    $('#mcZones .zchip').each(function () {
        $(this).prop('hidden', term !== '' && $(this).text().toLowerCase().indexOf(term) === -1);
    });
});

$(document).on('click', '#mcZoneClear', function () {
    $('#mcZones input').prop('checked', false);
    mcZonesHint();
});

$(document).on('click', '#btnMcBack', function () { mcShowStep('form'); });
$(document).on('change', '#mcConfirm', function () { $('#btnMcConfirm').prop('disabled', !this.checked); });

// «Confirmar y aplicar»: ya se vio el resumen; el servidor vuelve a evaluar cada programación antes de modificarla.
$(document).on('click', '#btnMcConfirm', function () {
    const $form = $('#massChangeForm');
    const $button = $(this).prop('disabled', true);

    $.post($form.attr('action'), $form.serialize() + '&confirmed=1')
        .done(function (response) {
            window.crudDrawer.hide();
            window.crudTable.ajax.reload(null, false);

            if (response.blocked && response.blocked.length) {
                Swal.fire({
                    title: response.message, icon: 'info', confirmButtonText: 'Entendido', confirmButtonColor: '#0372ae',
                    html: '<p class="swal-sub">No se modificaron:</p>' + window.changesListOf(response.blocked)
                });
            } else {
                window.crudShowSuccess(response.message);
            }
        })
        .fail(function (xhr) {
            mcShowStep('form');
            window.crudShowError(xhr, 'No se pudo aplicar el cambio masivo.');
            $button.prop('disabled', false);
        });
});
