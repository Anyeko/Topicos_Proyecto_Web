<div class="mb-3">
    {!! Form::label('name', 'Nombre del motivo', ['class' => 'form-label']) !!}
    {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Imprevistos', 'required', 'maxlength' => 100]) !!}
</div>
<div class="mb-3">
    {!! Form::label('description', 'Descripción', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'rows' => 3, 'maxlength' => 255, 'placeholder' => 'Cuándo se usa este motivo (opcional)']) !!}
    <div class="form-text">Al elegir el motivo al reprogramar, este texto se propone como descripción del cambio y se puede ajustar.</div>
</div>
<div class="mb-3">
    {!! Form::label('status', 'Estado', ['class' => 'form-label']) !!}
    {!! Form::select('status', [1 => 'Activo', 0 => 'Inactivo'], isset($reason) ? (int) $reason->status : 1, ['class' => 'form-select', 'required']) !!}
    <div class="form-text">Los motivos inactivos ya no se ofrecen al reprogramar; los cambios anteriores conservan su motivo.</div>
</div>

<div class="rules-note rules-note-info">
    <div class="rn-title"><i class="bi bi-info-circle"></i> Información</div>
    <ul>
        <li>Cada cambio de turno, vehículo o personal de una programación lleva un motivo: uno de esta lista y/o un texto propio.</li>
        <li>Puede crear todos los motivos que necesite: no están fijos en el sistema.</li>
    </ul>
</div>
