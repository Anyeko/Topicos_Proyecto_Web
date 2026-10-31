{{--
    Detalle de una programación del dashboard (panel lateral): la asistencia de su personal y, de quien no asistió, por quién se lo
    puede reemplazar. Variables: $programming, $crew (user, role, present, time), $canReplace, $candidates (por tipo de personal)
    y $reasons (motivos activos). El JS está en admin.dashboard.index.
--}}
@php
    $future = $programming->date->copy()->startOfDay()->gt(now()->startOfDay());
    $absent = $crew->filter(fn ($member) => $member['present'] === false)->values();
    $present = $crew->filter(fn ($member) => $member['present'] === true)->count();
    $state = match (true) {
        $programming->isFinished() => ['state-done', 'Finalizada'],
        $future => ['state-planned', 'Por iniciar'],
        $absent->isEmpty() => ['state-done', 'Completa'],
        default => ['dd-incomplete', 'Incompleta'],
    };
    $initials = fn ($name) => mb_strtoupper(collect(explode(' ', trim($name)))->filter()->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode(''));
@endphp
{!! Form::open(['route' => ['admin.dashboard.replace', $programming], 'method' => 'post', 'autocomplete' => 'off', 'id' => 'replaceForm',
    'data-validate-url' => route('admin.programmings.validate', $programming), 'data-edit-url' => route('admin.programmings.edit', $programming)]) !!}
<div class="drawer-fields">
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

    {{-- Asistencia --}}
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
                    @if ($member['present'] === true)
                        <i class="bi bi-check-circle-fill"></i> {{ $member['time'] ? 'Asistió a las ' . $member['time'] : 'Asistió' }}
                    @elseif ($member['present'] === false)
                        <i class="bi bi-x-circle-fill"></i> Sin asistencia
                    @else
                        <i class="bi bi-hourglass-split"></i> Sin asistencias aún
                    @endif
                </span>
            </li>
        @endforeach
    </ul>

    @if ($programming->isFinished())
        <p class="dd-note"><i class="bi bi-check-circle-fill"></i> El recorrido ya se hizo: la programación está finalizada y no se puede modificar.</p>
    @elseif ($future)
        <p class="dd-note"><i class="bi bi-info-circle-fill"></i> Esta programación es de un día que todavía no llega, así que aún no hay asistencias. Para cambiarla con anticipación use «Cambiar turno, vehículo o personal».</p>
    @elseif ($absent->isEmpty())
        <p class="dd-note is-ok"><i class="bi bi-check-circle-fill"></i> Todo el personal asistió: la zona puede iniciar su recorrido.</p>
    @else
        {{-- Reemplazos: solo de quien no asistió, y solo por personal que sí asistió y está libre --}}
        <div class="form-section">Reemplazar al personal que no asistió</div>
        <p class="dd-help">Solo se puede reemplazar a quien no registra asistencia, y únicamente por personal del mismo tipo que ya asistió hoy, tiene contrato vigente y no sale en otro recorrido.</p>
        <div class="plan-banner" id="replaceBanner" hidden></div>

        @foreach ($absent as $member)
            @php
                $person = $member['user'];
                $options = $candidates[$member['role']] ?? collect();
            @endphp
            <div class="dd-card" data-old-id="{{ $person->id }}" data-name="{{ $person->full_name }}">
                <div class="dd-card-head">
                    <span class="dd-ava is-absent">{{ $initials($person->full_name) }}</span>
                    <div>
                        <b>{{ $person->full_name }}</b>
                        <small>{{ $member['role'] }} · no registra asistencia</small>
                    </div>
                </div>

                @if ($options->isEmpty())
                    <p class="dd-none"><i class="bi bi-exclamation-triangle-fill"></i> No hay {{ mb_strtolower($member['role']) }} disponible que haya asistido hoy. Registre su asistencia en Asistencias o use «Cambiar turno, vehículo o personal».</p>
                @else
                    <label class="form-label">Reemplazar por</label>
                    <select class="form-select dd-new">
                        <option value="">Seleccione al nuevo {{ mb_strtolower($member['role']) }}</option>
                        @foreach ($options as $option)
                            <option value="{{ $option->id }}">{{ $option->full_name }} — DNI {{ $option->dni }}</option>
                        @endforeach
                    </select>
                    <label class="form-label">Motivo predefinido</label>
                    <select class="form-select dd-reason">
                        <option value="">Seleccione un motivo</option>
                        @foreach ($reasons as $reason)
                            <option value="{{ $reason->id }}" data-description="{{ $reason->description ?: $reason->name }}">{{ $reason->name }}</option>
                        @endforeach
                    </select>
                    <label class="form-label">Motivo del cambio</label>
                    <textarea class="form-control dd-text" rows="2" maxlength="500" data-auto="Inasistencia de {{ $person->full_name }}.">Inasistencia de {{ $person->full_name }}.</textarea>
                @endif
            </div>
        @endforeach
    @endif
</div>
<div class="drawer-footer">
    @unless ($programming->isFinished())
        <button type="button" class="btn btn-ghost me-auto" id="btnEditDay"><i class="bi bi-pencil me-1"></i>Cambiar turno, vehículo o personal</button>
    @endunless
    <button type="button" class="btn btn-danger" data-bs-dismiss="offcanvas"><i class="bi bi-x-lg me-1"></i>Cerrar</button>
    @if ($canReplace && $absent->isNotEmpty())
        <button type="submit" class="btn btn-primary" id="btnReplace" disabled><i class="bi bi-person-check me-1"></i>Registrar reemplazos</button>
    @endif
</div>
{!! Form::close() !!}
