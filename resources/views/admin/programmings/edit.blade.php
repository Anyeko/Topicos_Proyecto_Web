{{--
    Modificar programación (un día): se pueden cambiar el turno, el vehículo o el personal. Cada cambio lleva su motivo (uno
    predefinido y/o un texto) y se agrega a la lista «Cambios registrados»; al registrar, la programación pasa a «reprogramada».
    Variables: $programming, $schedules, $vehicles, $reasons (motivos activos), $drivers y $assistantsList (personal activo),
    $presence (cómo está cada persona ese día) y $preselect (la persona que ya viene elegida, si se llegó con «Cambiar»).
    El JS está en admin.programmings.partials.modify-scripts.
--}}
@php
    $crew = $programming->crew()->map(fn ($person) => [
        'id' => $person->id,
        'name' => $person->full_name,
        'role' => $person->id === $programming->driver_id ? 'driver' : 'assistant',
        'presence' => $presence[$person->id] ?? null,
    ])->values();
    // «🟢 Conductor — Ana Ruiz · presente»: el círculo dice si la persona está presente ese día (rojo: no marcó o ya salió).
    $crewLabel = fn (array $member, int $index) => trim(($member['presence']['dot'] ?? '') . ' ' . ($member['role'] === 'driver' ? 'Conductor' : 'Ayudante') . ' — ' . $member['name']
        . (isset($member['presence']['label']) ? ' · ' . $member['presence']['label'] : ''));
    $data = [
        'crew' => $crew,
        'drivers' => $drivers->map(fn ($person) => ['id' => $person->id, 'name' => $person->full_name, 'dni' => $person->dni, 'presence' => $presence[$person->id] ?? null])->values(),
        'assistants' => $assistantsList->map(fn ($person) => ['id' => $person->id, 'name' => $person->full_name, 'dni' => $person->dni, 'presence' => $presence[$person->id] ?? null])->values(),
        'schedule' => $programming->schedule->label,
        'vehicle' => "{$programming->vehicle->name} ({$programming->vehicle->plate})",
        'preselect' => $preselect ?? null,
    ];
@endphp
{!! Form::open(['route' => ['admin.programmings.update', $programming], 'method' => 'put', 'autocomplete' => 'off', 'id' => 'modifyForm',
    'data-validate-url' => route('admin.programmings.validate', $programming)]) !!}
<div class="drawer-fields">
    <div class="plan-summary plan-summary-3">
        <div><span>Programación del</span><b>{{ mb_strtolower($programming->date->translatedFormat('l')) }} {{ $programming->date->format('d/m/Y') }}</b></div>
        <div><span>Zona</span><b>{{ $programming->zone->name }}</b></div>
        <div><span>Grupo</span><b>{{ $programming->staffGroup?->name ?? '—' }}</b></div>
    </div>

    <div class="plan-banner" id="modifyBanner" hidden></div>

    <div class="change-cards">
        {{-- Cambio de turno --}}
        <div class="change-card cc-blue" data-kind="schedule">
            <div class="cc-head"><i class="bi bi-clock-fill"></i> Cambio de turno</div>
            <div class="cc-body">
                <label class="form-label">Turno actual</label>
                <input type="text" class="form-control" value="{{ $programming->schedule->label }}" readonly>
                <label class="form-label" for="newSchedule">Nuevo turno</label>
                <select id="newSchedule" class="form-select cc-new">
                    <option value="">Seleccione un nuevo turno</option>
                    @foreach ($schedules->where('id', '!=', $programming->schedule_id) as $schedule)
                        <option value="{{ $schedule->id }}">{{ $schedule->label }}</option>
                    @endforeach
                </select>
                @include('admin.programmings.partials.change-reason', ['reasons' => $reasons, 'what' => 'turno'])
                <button type="button" class="btn btn-primary btn-sm cc-add" disabled><i class="bi bi-plus-lg me-1"></i>Agregar cambio</button>
                <div class="cc-status" hidden></div>
            </div>
        </div>

        {{-- Cambio de vehículo --}}
        <div class="change-card cc-amber" data-kind="vehicle">
            <div class="cc-head"><i class="bi bi-truck"></i> Cambio de vehículo</div>
            <div class="cc-body">
                <label class="form-label">Vehículo actual</label>
                <input type="text" class="form-control" value="{{ $programming->vehicle->name }} - {{ $programming->vehicle->plate }}" readonly>
                <label class="form-label" for="newVehicle">Nuevo vehículo</label>
                <select id="newVehicle" class="form-select cc-new">
                    <option value="">Seleccione un nuevo vehículo</option>
                    @foreach ($vehicles->where('id', '!=', $programming->vehicle_id) as $vehicle)
                        <option value="{{ $vehicle->id }}" data-label="{{ $vehicle->name }} ({{ $vehicle->plate }})">{{ $vehicle->name }} - {{ $vehicle->plate }} (Capacidad: {{ $vehicle->occupant_capacity }}){{ $vehicle->status === \App\Models\Vehicle::STATUS_AVAILABLE ? '' : ' · ' . mb_strtolower($vehicle->status_label) }}</option>
                    @endforeach
                </select>
                @include('admin.programmings.partials.change-reason', ['reasons' => $reasons, 'what' => 'vehículo'])
                <button type="button" class="btn btn-primary btn-sm cc-add" disabled><i class="bi bi-plus-lg me-1"></i>Agregar cambio</button>
                <div class="cc-status" hidden></div>
            </div>
        </div>

        {{-- Cambio de personal --}}
        <div class="change-card cc-green" data-kind="staff">
            <div class="cc-head"><i class="bi bi-people-fill"></i> Cambio de personal</div>
            <div class="cc-body">
                <label class="form-label" for="oldStaff">Personal actual</label>
                <select id="oldStaff" class="form-select">
                    <option value="">Seleccione un personal</option>
                    @foreach ($crew as $index => $member)
                        <option value="{{ $member['id'] }}">{{ $crewLabel($member, $index) }}</option>
                    @endforeach
                </select>
                <label class="form-label" for="newStaff">Nuevo personal</label>
                <select id="newStaff" class="form-select cc-new" disabled>
                    <option value="">Seleccione primero a quién reemplaza</option>
                </select>
                @include('admin.programmings.partials.change-reason', ['reasons' => $reasons, 'what' => 'personal'])
                <button type="button" class="btn btn-primary btn-sm cc-add" disabled><i class="bi bi-plus-lg me-1"></i>Agregar cambio</button>
                <div class="cc-status" hidden></div>
                {{-- Aviso (no es un error): la persona elegida aún no marcó asistencia ese día --}}
                <div class="cc-warning" hidden></div>
            </div>
        </div>
    </div>

    <div class="panel-card panel-blue">
        <div class="pc-head"><i class="bi bi-list-ul"></i> Cambios registrados</div>
        <div class="change-wrap">
            <table class="change-table" id="changesTable">
                <thead>
                    <tr><th>Tipo de cambio</th><th>Valor anterior</th><th>Valor nuevo</th><th>Motivo</th><th>Descripción</th><th></th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
        <p class="pc-empty" id="changesEmpty"><i class="bi bi-info-circle-fill"></i> No hay cambios registrados. Agregue cambios usando las tarjetas de arriba.</p>
    </div>

    <script type="application/json" id="modifyData">@json($data)</script>
</div>
<div class="drawer-footer">
    <button type="button" class="btn btn-danger" data-bs-dismiss="offcanvas"><i class="bi bi-x-lg me-1"></i>Cancelar</button>
    <button type="submit" class="btn btn-primary" id="btnSaveChanges" disabled><i class="bi bi-check2-circle me-1"></i>Registrar cambios</button>
</div>
{!! Form::close() !!}
<script>window.modifyFormReady && window.modifyFormReady();</script>
