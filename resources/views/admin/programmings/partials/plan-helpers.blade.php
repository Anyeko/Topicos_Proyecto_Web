{{--
    Avisos del resultado de validar una programación o un cambio. Van dentro del $(function () {...}) de la pantalla, que debe
    definir antes `esc` (escapar HTML). Los usan el listado de programaciones y el dashboard.
--}}
const list = (items) => '<ul>' + items.map((item) => '<li>' + esc(item) + '</li>').join('') + '</ul>';

// Notas bajo el resultado: feriados que se omiten y advertencias (p. ej. días que la zona ya tenía programados).
function notesHtml(plan) {
    const skipped = plan.skipped;
    const feriados = skipped.length
        ? '<div class="pb-note"><i class="bi bi-flag-fill"></i> Se omiten ' + skipped.length + (skipped.length === 1 ? ' feriado: ' : ' feriados: ')
            + skipped.map((s) => esc(s.date + ' (' + s.description + ')')).join(', ') + '</div>'
        : '';

    return feriados + plan.warnings.map((w) => '<div class="pb-note"><i class="bi bi-exclamation-triangle-fill"></i> ' + esc(w) + '</div>').join('');
}

function errorsHtml(plan) {
    const suggestions = plan.suggestions.map((s) => (s.indexOf('Reemplazar') === 0 ? 'Sugerencia: ' : '') + s);

    return '<div class="pb-title"><i class="bi bi-exclamation-triangle-fill"></i> Hay errores que corregir</div>' + list(plan.errors)
        + (suggestions.length ? '<div class="pb-title pb-gap"><i class="bi bi-lightbulb-fill"></i> Sugerencias:</div>' + list(suggestions) : '')
        + notesHtml(plan);
}

function setBanner($banner, kind, html) {
    $banner.attr('class', 'plan-banner is-' + kind).html(html).prop('hidden', false);
}
