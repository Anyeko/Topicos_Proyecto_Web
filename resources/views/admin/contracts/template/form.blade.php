<div class="mb-3">
    {!! Form::label('user_id', 'Personal', ['class' => 'form-label']) !!}
    {!! Form::select('user_id', $personnel, null, ['class' => 'form-select js-search', 'placeholder' => 'Seleccione al personal', 'required']) !!}
</div>
<div class="row">
    <div class="col-md-4 mb-3">
        {!! Form::label('type', 'Tipo de contrato', ['class' => 'form-label']) !!}
        {!! Form::select('type', $types, null, ['class' => 'form-select', 'placeholder' => 'Seleccione el tipo', 'required']) !!}
    </div>
    <div class="col-md-4 mb-3">
        {!! Form::label('start_date', 'Fecha de inicio', ['class' => 'form-label']) !!}
        {!! Form::date('start_date', isset($contract) ? $contract->start_date->format('Y-m-d') : null, ['class' => 'form-control', 'required']) !!}
    </div>
    <div class="col-md-4 mb-3">
        {!! Form::label('end_date', 'Fecha de fin', ['class' => 'form-label']) !!}
        {!! Form::date('end_date', isset($contract) ? $contract->end_date?->format('Y-m-d') : null, ['class' => 'form-control']) !!}
    </div>
</div>
<div id="contractHint" class="form-text mb-3"></div>
<div class="mb-3">
    {!! Form::label('notes', 'Observaciones', ['class' => 'form-label']) !!}
    {!! Form::textarea('notes', null, ['class' => 'form-control', 'placeholder' => 'Opcional', 'rows' => 2]) !!}
</div>
