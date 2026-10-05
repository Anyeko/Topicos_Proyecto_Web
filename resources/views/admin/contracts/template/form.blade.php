@php
    $type = $contract->type ?? \App\Models\Contract::PERMANENT;
    $temporary = $type === \App\Models\Contract::TEMPORARY;
@endphp

<div class="form-section">Personal</div>
@include('admin.partials.person-picker', ['selected' => isset($contract) ? $contract->user : null, 'locked' => isset($contract)])

<div class="form-section">Contrato</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('type', 'Tipo de contrato', ['class' => 'form-label']) !!}
        {!! Form::select('type', \App\Models\Contract::TYPES, $type, ['class' => 'form-select', 'id' => 'contractType', 'required']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('salary', 'Salario', ['class' => 'form-label']) !!}
        <div class="input-group">
            <span class="input-group-text">S/</span>
            {!! Form::number('salary', null, ['class' => 'form-control', 'placeholder' => '0.00', 'step' => '0.01', 'min' => '0.01', 'max' => '99999.99', 'required']) !!}
        </div>
    </div>
    <div class="col-sm-6">
        {!! Form::label('start_date', 'Fecha de inicio', ['class' => 'form-label']) !!}
        {!! Form::date('start_date', isset($contract) ? $contract->start_date->format('Y-m-d') : null, ['class' => 'form-control', 'required']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('end_date', 'Fecha de fin', ['class' => 'form-label']) !!}
        {!! Form::date('end_date', isset($contract) ? $contract->end_date?->format('Y-m-d') : null, array_filter([
            'class' => 'form-control', 'id' => 'contractEnd', 'disabled' => ! $temporary,
        ])) !!}
        <div class="form-text" id="contractEndHint">
            @if ($temporary)
                Obligatoria: máximo {{ \App\Models\Contract::TEMPORARY_MAX_DAYS }} días.
            @else
                No aplica: el contrato no tiene fecha de fin.
            @endif
        </div>
    </div>
</div>

<div class="form-section">Estado</div>
<input type="hidden" name="is_active" value="0">
<div class="form-check form-switch">
    <input class="form-check-input" type="checkbox" role="switch" name="is_active" id="is_active" value="1"
        @checked(isset($contract) ? $contract->is_active : true)>
    <label class="form-check-label" for="is_active">Contrato activo</label>
</div>
<div class="form-text">Solo el personal con un contrato activo puede ser asignado en la programación.</div>
