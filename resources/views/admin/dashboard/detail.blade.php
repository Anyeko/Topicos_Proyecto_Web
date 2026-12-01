{{--
    Detalle de una programación del dashboard (panel lateral): cómo está cada persona de la cuadrilla según su última marcación
    del día y un botón «Cambiar» en cada una, que abre el editor de Programación con esa persona ya elegida.
    Variables: $programming y $crew (user, role, present, state [in|out|none|null], time, since); $future (día que no llega) y
    $notStarted (día futuro, u hoy antes de la hora de inicio del turno: nadie cuenta como falta). El JS está en admin.dashboard.index.
--}}
@php
    $finished = $programming->isFinished();
    // Cambiar al personal, el turno o el vehículo se hace en el editor de Programación: pide el permiso de editarla.
    $canChange = \App\Support\Permissions::allows(auth()->user(), 'admin.programmings.edit');
    $absent = $crew->filter(fn ($member) => $member['present'] === false)->count();
    $waiting = $crew->filter(fn ($member) => $member['present'] === null)->count();
    $state = match (true) {
        $finished => ['state-done', 'Finalizada'],
        $future => ['state-planned', 'Por iniciar'],
        $absent > 0 => ['dd-incomplete', 'Incompleta'],
        $waiting > 0 => ['state-planned', 'Por iniciar'],
        default => ['state-done', 'Completa'],
    };
    $initials = fn ($name) => mb_strtoupper(collect(explode(' ', trim($name)))->filter()->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode(''));
@endphp
<div class="drawer-fields" id="ddRoot" data-edit-url="{{ route('admin.programmings.edit', $programming) }}">
    <div class="detail-head">
        <span class="state-pill {{ $state[0] }}">{{ $state[1] }}</span>
        <b>{{ $programming->zone->name }}</b>
    </div>

    <dl class="detail-grid">
        <div><dt>Fecha</dt><dd>{{ mb_strtolower($programming->date->translatedFormat('l')) }} {{ $programming->date->format('d/m/Y') }}</dd></div>
        <div><dt>Grupo</dt><dd>{{ $programming->staffGroup?->name ?? '—' }}</dd></div>
        <div><dt>Turno</dt><dd>{{ $programming->schedule->label }}</dd></div>
        <div><dt>Vehículo</dt><dd>{{ $programming->vehicle->name }} · {{ $programming->vehicle->plate }}</dd></div>
    </dl>

    {{-- Asistencia: verde mientras la última marcación del día sea una entrada; rojo si no marcó o ya marcó su salida --}}
    <div class="form-section">Asistencia del personal</div>
    <ul class="dd-roster">
        @foreach ($crew as $member)
            @php
                $person = $member['user'];
            @endphp
            <li class="dd-person {{ $member['present'] === true ? 'is-present' : ($member['present'] === false ? 'is-absent' : 'is-unknown') }}">
                <span class="dd-ava">{{ $initials($person->full_name) }}</span>
                <span class="dd-who">
                    <b>{{ $person->full_name }}</b>
                    <small>{{ $member['role'] }} · DNI {{ $person->dni }}</small>
                </span>
                <span class="dd-mark">
                    @if ($member['state'] === 'in')
                        <i class="bi bi-check-circle-fill"></i> Entrada a las {{ $member['since'] }}
                    @elseif ($member['state'] === 'out')
                        <i class="bi bi-box-arrow-right"></i> Salida a las {{ $member['time'] }}
                    @elseif ($member['state'] === 'none')
                        <i class="bi bi-x-circle-fill"></i> Sin asistencia
                    @elseif ($finished)
                        <i class="bi bi-check-circle-fill"></i> Asistió
                    @else
                        <i class="bi bi-hourglass-split"></i> {{ $future ? 'Sin asistencias aún' : 'Su turno aún no empieza' }}
                    @endif
                </span>
                @if (! $finished && $canChange)
                    <button type="button" class="btn btn-ghost btn-sm dd-change" data-staff="{{ $person->id }}" title="Cambiar a {{ $person->full_name }} por otra persona">
                        <i class="bi bi-arrow-left-right me-1"></i>Cambiar
                    </button>
                @endif
            </li>
        @endforeach
    </ul>

    @if ($finished)
        <p class="dd-note"><i class="bi bi-check-circle-fill"></i> El recorrido ya se hizo: la programación está finalizada y no se puede modificar.</p>
    @elseif ($future)
        <p class="dd-note"><i class="bi bi-info-circle-fill"></i> Esta programación es de un día que todavía no llega, así que aún no hay asistencias. Puede cambiar al personal con anticipación con «Cambiar».</p>
    @elseif ($notStarted && $waiting > 0)
        <p class="dd-note"><i class="bi bi-info-circle-fill"></i> El turno empieza a las {{ $programming->schedule->time_start_short }}: hasta esa hora nadie cuenta como falta. La asistencia vale desde las {{ $programming->schedule->attendanceOpensAt($programming->date)->format('H:i') }} ({{ \App\Models\Attendance::EARLY_MINUTES }} min antes): una marcación anterior no cuenta para este turno. Puede cambiar al personal con anticipación con «Cambiar».</p>
    @elseif ($absent === 0)
        <p class="dd-note is-ok"><i class="bi bi-check-circle-fill"></i> Todo el personal está presente: la zona puede iniciar su recorrido.</p>
    @else
        <p class="dd-note"><i class="bi bi-info-circle-fill"></i> Para reemplazar a quien no está, use «Cambiar» en su fila: se abre el editor con esa persona ya elegida y, en la lista del nuevo personal, un círculo verde o rojo dice quién ya marcó asistencia.</p>
    @endif
</div>
<div class="drawer-footer">
    @if (! $finished && $canChange)
        <button type="button" class="btn btn-ghost me-auto" id="btnEditDay"><i class="bi bi-pencil me-1"></i>Cambiar turno, vehículo o personal</button>
    @endif
    <button type="button" class="btn btn-danger" data-bs-dismiss="offcanvas"><i class="bi bi-x-lg me-1"></i>Cerrar</button>
</div>
