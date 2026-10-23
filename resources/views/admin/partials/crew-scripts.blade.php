{{-- JS de admin.partials.crew-fields: puestos de ayudante según la capacidad del vehículo y avisos por persona. --}}
<script>
    $(function () {
        function capacityOf($form) {
            return Number($form.find('#crewVehicle option:selected').data('capacity')) || 0;
        }

        // «Capacidad: 3 personas (1 conductor + 2 ayudantes)» bajo el vehículo.
        function showCapacity($form) {
            const capacity = capacityOf($form);
            const slots = Math.max(0, capacity - 1);
            $form.find('#crewCapacity').text(capacity
                ? 'Capacidad: ' + capacity + ' ' + (capacity === 1 ? 'persona' : 'personas') + ' (1 conductor + ' + slots + ' ' + (slots === 1 ? 'ayudante' : 'ayudantes') + ')'
                : '');
        }

        // Arma los puestos de ayudante: agrega los que faltan y quita los que sobran (los ya elegidos se conservan).
        window.crewRefresh = function ($form) {
            const slots = Math.max(0, capacityOf($form) - 1);
            const $box = $form.find('#assistantSlots');
            const required = $form.find('#crewInitial').length ? JSON.parse($form.find('#crewInitial').text()).required : false;
            const template = $form.find('#assistantTemplate').html();

            for (let i = $box.children('.crew-slot').length; i < slots; i++) {
                $($.parseHTML(template.replace(/__i__/g, i).trim()))
                    .attr('data-index', i)
                    .find('.slot-number').text(i + 1).end()
                    .find('.slot-label').toggleClass('is-required', required && i === 0).end()
                    .appendTo($box);
            }
            $box.children('.crew-slot').slice(slots).remove();
            showCapacity($form);
        };

        // Llena el conductor y los ayudantes (p. ej. con los del grupo elegido); sin datos los vacía.
        window.crewFill = function ($form, driver, assistants) {
            window.setPicker($form.find('#crewFields > .mb-3 .person-picker'), driver || null);
            window.crewRefresh($form);

            $form.find('#assistantSlots .crew-slot').each(function (i) {
                window.setPicker($(this).find('.person-picker'), (assistants || [])[i] || null);
            });
        };

        // Muestra (o quita) el aviso de debajo de un selector: state = ok | warn | bad.
        window.crewNote = function ($picker, state, text) {
            const $note = $picker.nextAll('.crew-note').first();
            $note.attr('class', 'crew-note' + (state ? ' is-' + state : '')).text(text || '').prop('hidden', !text);
        };

        $(document).on('change', '#crewVehicle', function () {
            window.crewRefresh($(this).closest('form'));
        });
    });
</script>
