{{--
    Conductor y ayudantes (grupos de personal y programaciones). Los puestos de ayudante se arman con JS según la
    capacidad del vehículo elegido (#crewVehicle): 1 conductor + (capacidad - 1) ayudantes.
    Variables: $driver (User|null), $assistants (Collection), $required (bool) marca conductor y primer ayudante como obligatorios.
    El JS está en admin.partials.crew-scripts.
--}}
@php
    $required = $required ?? false;
    $initial = [
        'required' => $required,
        'driver' => ($driver ?? null) ? ['id' => $driver->id, 'name' => $driver->full_name, 'dni' => $driver->dni] : null,
        'assistants' => collect($assistants ?? [])->map(fn ($user) => ['id' => $user->id, 'name' => $user->full_name, 'dni' => $user->dni])->values(),
    ];
@endphp
<div class="crew" id="crewFields">
    <div class="mb-3">
        <label class="form-label {{ $required ? 'is-required' : '' }}">Conductor</label>
        @include('admin.partials.person-picker', [
            'selected' => $driver ?? null, 'name' => 'driver_id', 'type' => 'driver', 'hint' => false,
            'placeholder' => 'Escriba nombre, apellido o DNI para buscar conductores...',
        ])
        <div class="crew-note" hidden></div>
    </div>

    <div class="row g-3" id="assistantSlots"></div>

    <template id="assistantTemplate">
        <div class="col-sm-6 crew-slot">
            <label class="form-label slot-label">Ayudante <span class="slot-number"></span></label>
            @include('admin.partials.person-picker', [
                'name' => 'assistants[__i__]', 'type' => 'assistant', 'hint' => false, 'placeholder' => 'Buscar ayudante...',
            ])
            <div class="crew-note" hidden></div>
        </div>
    </template>

    <script type="application/json" id="crewInitial">@json($initial)</script>
</div>
