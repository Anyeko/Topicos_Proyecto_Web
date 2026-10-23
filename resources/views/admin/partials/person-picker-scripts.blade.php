{{-- JS del selector de personal (admin.partials.person-picker). Los formularios llegan por AJAX, por eso los eventos son delegados. --}}
<script>
    $(function () {
        let timer;
        let lastRequest = 0;

        function showResults($picker, people) {
            const $box = $picker.find('.picker-results').empty();

            if (!people.length) {
                $box.append($('<div class="picker-empty">').text('Sin coincidencias.'));
            }

            people.forEach(function (person) {
                $('<button type="button" class="picker-item">')
                    .data('person', person)
                    .append($('<img class="avatar-thumb" alt="">').attr('src', person.photo))
                    .append($('<span class="picker-name">').text(person.name))
                    .append($('<small>').text('DNI ' + person.dni + (person.type ? ' · ' + person.type : '')))
                    .appendTo($box);
            });

            $box.prop('hidden', false);
        }

        function choose($picker, person) {
            $picker.find('.picker-input').val(person.name + ' · ' + person.dni);
            $picker.find('.picker-results').prop('hidden', true);
            $picker.find('.picker-clear').prop('hidden', false);
            $picker.find('.picker-value').val(person.id).trigger('change');
        }

        // Para llenar un selector desde el código (p. ej. al traer un grupo): persona {id, name, dni} o null para vaciarlo.
        window.setPicker = function ($picker, person) {
            $picker.find('.picker-input').val(person ? person.name + ' · ' + person.dni : '');
            $picker.find('.picker-results').prop('hidden', true);
            $picker.find('.picker-clear').prop('hidden', !person);
            $picker.find('.picker-value').val(person ? person.id : '').trigger('change');
        };

        $(document).on('input', '.person-picker .picker-input', function () {
            const $picker = $(this).closest('.person-picker');
            const term = this.value.trim();

            // Al escribir de nuevo se descarta la persona elegida antes.
            $picker.find('.picker-value').val('').trigger('change');
            $picker.find('.picker-clear').prop('hidden', term === '');
            clearTimeout(timer);

            if (term.length < 2) {
                $picker.find('.picker-results').prop('hidden', true);
                return;
            }

            timer = setTimeout(function () {
                const mine = ++lastRequest;
                $.getJSON($picker.data('url'), { q: term, type: $picker.data('type') || '' }).done(function (people) {
                    if (mine === lastRequest) {
                        showResults($picker, people);
                    }
                });
            }, 250);
        });

        $(document).on('click', '.person-picker .picker-item', function () {
            choose($(this).closest('.person-picker'), $(this).data('person'));
        });

        // Enter elige el primer resultado (sin enviar el formulario); Escape cierra la lista.
        $(document).on('keydown', '.person-picker .picker-input', function (event) {
            const $picker = $(this).closest('.person-picker');

            if (event.key === 'Enter') {
                event.preventDefault();
                const $first = $picker.find('.picker-item').first();
                if ($first.length) {
                    choose($picker, $first.data('person'));
                }
            } else if (event.key === 'Escape') {
                $picker.find('.picker-results').prop('hidden', true);
            }
        });

        $(document).on('click', '.person-picker .picker-clear', function () {
            const $picker = $(this).closest('.person-picker');
            $picker.find('.picker-input').val('').trigger('focus');
            $picker.find('.picker-value').val('').trigger('change');
            $picker.find('.picker-results').prop('hidden', true);
            $(this).prop('hidden', true);
        });

        $(document).on('click', function (event) {
            if (!$(event.target).closest('.person-picker').length) {
                $('.person-picker .picker-results').prop('hidden', true);
            }
        });
    });
</script>
