{{--
    Un puesto de la tarjeta de un grupo en la programación masiva: etiqueta, buscador de personal y el aviso de disponibilidad.
    Variables: $kind («driver» o «assistant»), $label, $name (campo que se envía), $selected (User|null) y $index (posición del ayudante).
    El buscador solo ofrece a quien está libre en las fechas elegidas (ver mass-scripts: window.pickerContext).
--}}
<div class="mc-slot" data-kind="{{ $kind }}">
    <label class="mc-label">{{ $label }}</label>
    @include('admin.partials.person-picker', [
        'selected' => $selected ?? null, 'name' => $name, 'type' => $kind, 'hint' => false, 'browse' => true,
        'placeholder' => $kind === 'driver' ? 'Buscar conductor...' : 'Buscar ayudante...',
    ])
    <div class="slot-note" data-slot="{{ $kind === 'driver' ? 'driver' : 'assistant-' . ($index ?? 0) }}">Seleccione fechas para validar</div>
</div>
