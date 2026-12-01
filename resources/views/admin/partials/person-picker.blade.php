{{--
    Selector de personal con búsqueda por DNI, nombres o apellidos (mínimo 2 letras).
    Variables: $selected (User|null) persona ya elegida; $locked (bool) la persona no se puede cambiar (edición);
    opcionales: $name (campo que se envía, «user_id» por defecto), $type («driver» o «assistant»: solo busca ese
    tipo de personal), $placeholder, $hint (false oculta la ayuda de debajo) y $browse (true: al hacer clic ya lista a las personas, sin
    escribir; con window.pickerContext el listado se limita a quien está libre en unas fechas).
    El JS está en admin.partials.person-picker-scripts.
--}}
@php($locked = $locked ?? false)
@php($name = $name ?? 'user_id')
<div class="person-picker" data-url="{{ route('admin.personnel.search') }}" @isset($type) data-type="{{ $type }}" @endisset @if ($browse ?? false) data-browse="1" @endif>
    <div class="picker-field">
        <i class="bi bi-search picker-icon"></i>
        <input type="text" class="form-control picker-input" autocomplete="off" placeholder="{{ $placeholder ?? 'Escriba el DNI, nombre o apellido' }}"
            value="{{ isset($selected) ? $selected->full_name . ' · ' . $selected->dni : '' }}" @disabled($locked)>
        <button type="button" class="picker-clear" title="Quitar selección" @if (! isset($selected) || $locked) hidden @endif>
            <i class="bi bi-x-lg"></i>
        </button>
    </div>
    <div class="picker-results" hidden></div>
    <input type="hidden" name="{{ $name }}" class="picker-value" value="{{ $selected->id ?? '' }}">
</div>
@if (! $locked && ($hint ?? true))
    <div class="form-text">Escriba al menos 2 letras para buscar.</div>
@endif
