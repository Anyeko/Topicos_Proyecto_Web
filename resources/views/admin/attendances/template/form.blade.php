<div class="form-section">Personal</div>
@include('admin.partials.person-picker', ['selected' => isset($attendance) ? $attendance->user : null, 'locked' => isset($attendance)])

{{-- Ficha de la persona elegida: la completa el JS del listado con los datos de admin.attendances.preview. --}}
<div class="person-card" id="personCard" hidden>
    <div class="pc-head">
        <img id="pcPhoto" class="avatar-thumb" alt="">
        <div>
            <strong id="pcName"></strong>
            <small id="pcRole"></small>
        </div>
    </div>
    <dl class="pc-grid">
        <div><dt>DNI</dt><dd id="pcDni"></dd></div>
        <div><dt>Teléfono</dt><dd id="pcPhone"></dd></div>
        <div class="pc-wide"><dt>Correo</dt><dd id="pcEmail"></dd></div>
        <div class="pc-wide"><dt>Contrato en la fecha</dt><dd id="pcContract"></dd></div>
    </dl>
    <div class="pc-marks">
        <div class="pc-title">Registros del día</div>
        <ul id="pcMarks"></ul>
    </div>
    <div class="pc-hint" id="pcHint"></div>
</div>

<div class="form-section">Registro</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('date', 'Fecha', ['class' => 'form-label']) !!}
        {!! Form::date('date', isset($attendance) ? $attendance->marked_at->format('Y-m-d') : now()->format('Y-m-d'), ['class' => 'form-control', 'max' => now()->format('Y-m-d'), 'required']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('time', 'Hora', ['class' => 'form-label']) !!}
        {!! Form::time('time', isset($attendance) ? $attendance->marked_at->format('H:i') : now()->format('H:i'), ['class' => 'form-control', 'required']) !!}
    </div>
    <div class="col-sm-6">
        <label class="form-label" for="autoSchedule">Turno</label>
        <input type="text" class="form-control" id="autoSchedule" value="—" disabled>
        <div class="form-text">Se asigna solo según la hora.</div>
    </div>
    <div class="col-sm-6">
        <label class="form-label" for="autoType">Tipo</label>
        <input type="text" class="form-control" id="autoType" value="—" disabled>
        <div class="form-text">Entrada o salida, según el orden de las marcaciones.</div>
    </div>
    <div class="col-sm-6">
        {!! Form::label('status', 'Estado', ['class' => 'form-label']) !!}
        {!! Form::select('status', ['presente' => 'Presente', 'ausente' => 'Ausente'], isset($attendance) ? $attendance->status : 'presente', ['class' => 'form-select', 'required']) !!}
    </div>
    <div class="col-12">
        {!! Form::label('notes', 'Notas', ['class' => 'form-label']) !!}
        {!! Form::textarea('notes', null, ['class' => 'form-control', 'rows' => 3, 'maxlength' => 500, 'placeholder' => 'Observaciones del registro (opcional)']) !!}
    </div>
</div>

<script>window.attendanceFormReady && window.attendanceFormReady();</script>
