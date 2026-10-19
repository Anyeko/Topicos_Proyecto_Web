<div class="form-section">Personal</div>
@include('admin.partials.person-picker', ['selected' => isset($vacation) ? $vacation->user : null, 'locked' => isset($vacation)])

{{-- Contrato y días disponibles de la persona elegida: lo completa el JS del listado (admin.vacations.preview). --}}
<div class="vac-info" id="vacInfo" hidden>
    <div class="vi-top">
        <img id="viPhoto" class="avatar-thumb" alt="">
        <div class="vi-who">
            <strong id="viName"></strong>
            <small id="viRole"></small>
        </div>
        <span class="vi-contract" id="viContract"></span>
    </div>
    <div class="vi-meter-head">
        <span>Días de <b id="viYear"></b></span>
        <span><b id="viAvailable"></b> disponibles de <b id="viYearly"></b></span>
    </div>
    <div class="vi-meter"><span id="viTaken"></span></div>
    <div class="vi-requests">
        <div class="vi-title">Solicitudes pendientes y aprobadas del año</div>
        <ul id="viList"></ul>
    </div>
</div>

<div class="form-section">Vacaciones</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('days', 'Días solicitados', ['class' => 'form-label']) !!}
        {!! Form::number('days', null, ['class' => 'form-control', 'placeholder' => 'Ej. 15', 'min' => 1, 'max' => \App\Models\Vacation::YEARLY_DAYS, 'step' => 1, 'inputmode' => 'numeric', 'data-digits' => 'true', 'required']) !!}
        <div class="form-text">Días corridos; máximo {{ \App\Models\Vacation::YEARLY_DAYS }} por año.</div>
    </div>
    <div class="col-sm-6">
        {!! Form::label('start_date', 'Fecha de inicio', ['class' => 'form-label']) !!}
        {!! Form::date('start_date', isset($vacation) ? $vacation->start_date->format('Y-m-d') : null, ['class' => 'form-control', 'required']) !!}
    </div>
    <div class="col-sm-6 offset-sm-6">
        <label class="form-label" for="vacationEnd">Fecha de fin</label>
        <input type="date" class="form-control" id="vacationEnd" tabindex="-1" disabled
            value="{{ isset($vacation) ? $vacation->end_date->format('Y-m-d') : '' }}">
        <div class="form-text">Se calcula sola: inicio + días solicitados.</div>
    </div>
    <div class="col-12">
        {!! Form::label('notes', 'Notas', ['class' => 'form-label']) !!}
        {!! Form::textarea('notes', null, ['class' => 'form-control', 'rows' => 3, 'maxlength' => 500, 'placeholder' => 'Observaciones de la solicitud (opcional)']) !!}
    </div>
</div>

<div class="rules-note">
    <div class="rn-title"><i class="bi bi-info-circle"></i> Tenga en cuenta</div>
    <ul>
        <li>Solo el personal <b>nombrado</b> o con contrato <b>permanente</b> puede solicitar vacaciones.</li>
        <li>No se pueden solicitar vacaciones en fechas que coincidan con otras solicitudes aprobadas o pendientes.</li>
        <li>La solicitud queda <b>pendiente</b>; mientras lo esté se puede editar o eliminar.</li>
    </ul>
</div>

<script>window.vacationFormReady && window.vacationFormReady();</script>
