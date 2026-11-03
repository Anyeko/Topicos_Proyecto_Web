{{-- Comportamiento de la matriz de permisos (admin.partials.permission-matrix). --}}
<script>
    $(function () {
        const $pm = $('#pm');
        if (!$pm.length) {
            return;
        }

        const hasBase = Number($pm.data('base')) === 1;
        const $cells = $pm.find('input[name="permissions[]"]');
        let adminMode = Number($pm.data('admin')) === 1; // perfil de administrador: todo marcado y sin poder cambiarse
        let initialProfile = $('#profileSelect').val();
        const initial = snapshot();

        function snapshot() {
            return $cells.filter(':checked').map(function () { return this.value; }).get().sort().join('|');
        }

        // Una casilla se puede cambiar si el servidor no la bloqueó (solo lectura, o quien edita no puede concederla).
        function movable($set) {
            return $set.filter(function () { return !this.hasAttribute('data-locked'); });
        }

        function inModule($set, module) {
            return $set.filter(function () { return $(this).closest('.pm-module').data('module') === module; });
        }

        function scopeCells(agg) {
            switch (agg.dataset.scope) {
                case 'row': return $cells.filter('[data-resource="' + agg.dataset.resource + '"]');
                case 'col': return inModule($cells.filter('[data-action="' + agg.dataset.action + '"]'), agg.dataset.module);
                default: return inModule($cells, agg.dataset.module);
            }
        }

        // «Ver» es requisito del resto: marcar crear, editar... marca también «Ver»; quitar «Ver» quita todo lo demás.
        function fixResource(resource, justChecked) {
            const $r = movable($cells.filter('[data-resource="' + resource + '"]'));
            const $view = $r.filter('[data-action="view"]');

            if (!$view.length) {
                return;
            }
            if (justChecked && $r.not($view).filter(':checked').length) {
                $view.prop('checked', true);
            } else if (!justChecked && !$view.prop('checked')) {
                $r.not($view).prop('checked', false);
            }
        }

        function refresh() {
            $pm.find('.pm-agg').each(function () {
                const $set = movable(scopeCells(this)).filter(function () { return !adminMode; });
                const checked = $set.filter(':checked').length;

                this.disabled = $set.length === 0;
                this.checked = $set.length > 0 && checked === $set.length;
                this.indeterminate = checked > 0 && checked < $set.length;
            });

            $('#pmCount').text($cells.filter(':checked').length);

            $pm.find('.pm-module').each(function () {
                const key = this.dataset.module;
                const $in = $(this).find('input[name="permissions[]"]');
                const on = $in.filter(':checked').length;

                $('[data-module-count="' + key + '"]').text(on);
                $('[data-module-total="' + key + '"]').text($in.length);
                $('[data-count-for="' + key + '"]')
                    .text(on + '/' + $in.length)
                    .toggleClass('is-full', on > 0 && on === $in.length)
                    .toggleClass('is-some', on > 0 && on < $in.length);
            });

            if (hasBase) {
                let added = 0;
                let removed = 0;

                $cells.each(function () {
                    const base = this.dataset.default === '1';
                    added += this.checked && !base ? 1 : 0;
                    removed += !this.checked && base ? 1 : 0;
                });

                const parts = [];
                if (added) { parts.push('+' + added + (added === 1 ? ' añadido' : ' añadidos')); }
                if (removed) { parts.push('−' + removed + (removed === 1 ? ' quitado' : ' quitados')); }
                $('#pmDiff').text(adminMode || !parts.length ? 'Igual que el perfil' : parts.join(' · ') + ' respecto al perfil');
            }

            const dirty = snapshot() !== initial || $('#profileSelect').val() !== initialProfile
                || $('.pm-watch').toArray().some(function (el) { return el.value !== el.defaultValue; });
            $('#pmDirty').text(dirty ? 'Cambios sin guardar' : 'Sin cambios').toggleClass('is-dirty', dirty);
        }

        $cells.on('change', function () {
            fixResource(this.dataset.resource, this.checked);
            refresh();
        });

        $pm.on('change', '.pm-agg', function () {
            const on = this.checked;
            const $set = movable(scopeCells(this));

            $set.prop('checked', on);
            $set.map(function () { return this.dataset.resource; }).get()
                .filter(function (value, index, all) { return all.indexOf(value) === index; })
                .forEach(function (resource) { fixResource(resource, on); });
            refresh();
        });

        $('.pm-tools').on('click', '[data-pm]', function () {
            const $all = movable($cells);

            switch (this.dataset.pm) {
                case 'all': $all.prop('checked', true); break;
                case 'none': $all.prop('checked', false); break;
                case 'view': $all.prop('checked', false).filter('[data-action="view"]').prop('checked', true); break;
                case 'reset': $all.each(function () { this.checked = this.dataset.default === '1'; }); break;
            }
            refresh();
        });

        // ---- Perfil base (pantalla de permisos de un usuario) ------------------------------------------------
        // Elegir otro perfil cambia lo que se hereda: la matriz pasa a mostrar los permisos de ese perfil.
        const profiles = window.pmProfiles || {};

        function setAdminMode(on) {
            adminMode = on;
            $pm.toggleClass('is-admin', on);
            $('.pm-tools .btn').prop('disabled', on);
            $('#adminBanner').prop('hidden', !on);
            $cells.each(function () {
                this.disabled = on || this.hasAttribute('data-locked');
            });
        }

        $('#profileSelect').on('change', function () {
            const profile = profiles[this.value] || { admin: false, keys: [] };
            const keys = new Set(profile.keys);

            $cells.each(function () {
                this.dataset.default = keys.has(this.value) ? '1' : '0';
                this.checked = keys.has(this.value);
            });
            setAdminMode(!!profile.admin);
            refresh();
        });

        $('.pm-watch').on('input', refresh);

        // ---- Filtro y navegación -----------------------------------------------------------------------------
        $('#pmSearch').on('input', function () {
            const term = this.value.trim().toLowerCase();
            let visible = 0;

            $pm.find('.pm-row').each(function () {
                const show = !term || this.dataset.search.indexOf(term) !== -1;
                this.hidden = !show;
                visible += show ? 1 : 0;
            });
            $pm.find('.pm-module').each(function () {
                this.hidden = $(this).find('.pm-row:not([hidden])').length === 0;
            });
            $('#pmEmpty').prop('hidden', visible > 0);
        });

        $pm.find('.pm-nav').on('click', '.pm-nav-item', function (event) {
            event.preventDefault();
            document.getElementById('pm-' + this.dataset.module).scrollIntoView({ behavior: 'smooth', block: 'start' });
        });

        if ('IntersectionObserver' in window) {
            const spy = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        $pm.find('.pm-nav-item').removeClass('is-active')
                            .filter('[data-module="' + entry.target.dataset.module + '"]').addClass('is-active');
                    }
                });
            }, { rootMargin: '-15% 0px -70% 0px' });

            $pm.find('.pm-module').each(function () { spy.observe(this); });
        }

        // ---- Guardar ------------------------------------------------------------------------------------------
        function esc(text) {
            return $('<div>').text(text ?? '').html();
        }

        $('#permForm').on('submit', function (event) {
            event.preventDefault();
            const $form = $(this);
            const $submit = $form.find('[type="submit"]').prop('disabled', true);

            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.js-error').remove();

            $.ajax({ url: $form.attr('action'), type: 'POST', data: new FormData(this), processData: false, contentType: false })
                .done(function (response) {
                    window.location.href = response.redirect;
                })
                .fail(function (xhr) {
                    const errors = xhr.status === 422 ? xhr.responseJSON?.errors : null;
                    let shown = false;

                    Object.entries(errors || {}).forEach(function ([field, messages]) {
                        const $input = $form.find('[name="' + field + '"]').first();

                        if ($input.length) {
                            $input.addClass('is-invalid').after('<div class="invalid-feedback js-error">' + esc(messages[0]) + '</div>');
                            $input.trigger('focus');
                            shown = true;
                        }
                    });

                    if (!shown) {
                        Swal.fire({
                            title: 'No se pudo guardar',
                            text: (errors ? Object.values(errors)[0][0] : xhr.responseJSON?.message) ?? 'Intente nuevamente.',
                            icon: 'error', confirmButtonText: 'Entendido', confirmButtonColor: '#0372ae'
                        });
                    }
                    $submit.prop('disabled', false);
                });
        });

        setAdminMode(adminMode);
        refresh();
    });
</script>
