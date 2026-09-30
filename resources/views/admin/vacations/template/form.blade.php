@if ($personnel->isEmpty())
    <div class="alert alert-warning">
        No hay personal nombrado o con contrato permanente. Registre primero un contrato de ese tipo en <strong>Contratos</strong>.
    </div>
@endif
<div class="mb-3">
    {!! Form::label('user_id', 'Personal (nombrado o contrato permanente)', ['class' => 'form-label']) !!}
    {!! Form::select('user_id', $personnel, null, ['class' => 'form-select js-search', 'placeholder' => 'Seleccione al personal', 'required']) !!}
</div>
<div class="row">
    <div class="col-md-6 mb-3">
        {!! Form::label('start_date', 'Fecha de inicio', ['class' => 'form-label']) !!}
        {!! Form::date('start_date', isset($vacation) ? $vacation->start_date->format('Y-m-d') : null, ['class' => 'form-control', 'required']) !!}
    </div>
    <div class="col-md-6 mb-3">
        {!! Form::label('end_date', 'Fecha de fin', ['class' => 'form-label']) !!}
        {!! Form::date('end_date', isset($vacation) ? $vacation->end_date->format('Y-m-d') : null, ['class' => 'form-control', 'required']) !!}
    </div>
</div>
<div id="vacationBalance" class="alert alert-info py-2 small d-none" role="status"></div>
<div class="mb-3">
    {!! Form::label('notes', 'Observaciones', ['class' => 'form-label']) !!}
    {!! Form::textarea('notes', null, ['class' => 'form-control', 'placeholder' => 'Opcional (p. ej. postergación solicitada)', 'rows' => 2]) !!}
</div>
