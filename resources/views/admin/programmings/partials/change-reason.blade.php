{{-- Motivo de un cambio: uno predefinido (se completa solo la descripción) y/o un texto. Variables: $reasons, $what ("turno", "vehículo", "personal"). --}}
<label class="form-label">Motivo predefinido</label>
<select class="form-select cc-reason">
    <option value="">Seleccione un motivo</option>
    @foreach ($reasons as $reason)
        <option value="{{ $reason->id }}" data-description="{{ $reason->description ?: $reason->name }}">{{ $reason->name }}</option>
    @endforeach
</select>
<label class="form-label">Motivo del cambio <small>(Se completará automáticamente)</small></label>
<textarea class="form-control cc-text" rows="2" maxlength="500" placeholder="Ingrese el motivo del cambio de {{ $what }}"></textarea>
