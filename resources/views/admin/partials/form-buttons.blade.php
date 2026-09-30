{{-- Botones del formulario en el modal. Variables: $label, $icon --}}
<div class="d-flex gap-2 mt-3">
    <button type="submit" class="btn btn-success"><i class="bi {{ $icon }}"></i> {{ $label }}</button>
    <button type="button" class="btn btn-danger" data-bs-dismiss="modal"><i class="bi bi-x-circle"></i> Cancelar</button>
</div>
