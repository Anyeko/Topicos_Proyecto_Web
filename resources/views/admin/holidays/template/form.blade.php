@php($isNew = ! isset($holiday))
<div class="mb-3">
    {!! Form::label('date', 'Fecha del feriado', ['class' => 'form-label']) !!}
    {!! Form::date('date', isset($holiday) ? $holiday->date->format('Y-m-d') : null, ['class' => 'form-control', 'required']) !!}
    <div class="form-text">Día: <b id="holidayWeekday">{{ isset($holiday) ? $holiday->weekday : 'seleccione una fecha' }}</b></div>
</div>
<div class="mb-3">
    {!! Form::label('description', 'Descripción', ['class' => 'form-label']) !!}
    {!! Form::text('description', null, ['class' => 'form-control', 'placeholder' => 'Descripción del día feriado', 'required', 'maxlength' => 150]) !!}
</div>
<div class="mb-3">
    {!! Form::label('status', 'Estado', ['class' => 'form-label']) !!}
    {!! Form::select('status', [1 => 'Activo', 0 => 'Inactivo'], isset($holiday) ? (int) $holiday->status : 1, ['class' => 'form-select', 'required']) !!}
    <div class="form-text">Los feriados inactivos no se considerarán en las validaciones de programación.</div>
</div>

<div class="rules-note rules-note-info">
    <div class="rn-title"><i class="bi bi-info-circle"></i> Información</div>
    <ul>
        <li>Los días feriados afectan la programación de rutas: en esas fechas no se generan recorridos.</li>
        <li>Puede cargar los feriados oficiales del Perú con el botón «Cargar feriados Perú».</li>
        <li>Los feriados inactivos no se consideran en las validaciones.</li>
    </ul>
</div>

<script>window.holidayFormReady && window.holidayFormReady();</script>
