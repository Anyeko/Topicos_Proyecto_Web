{{-- Panel lateral donde se cargan por AJAX los formularios de alta y edición. Variable opcional: $size ("", "drawer-lg"). --}}
<div class="offcanvas offcanvas-end drawer {{ $size ?? '' }}" tabindex="-1" id="formDrawer" aria-labelledby="formDrawerLabel"
    data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="drawer-header">
        <div class="drawer-icon"><i class="bi bi-pencil"></i></div>
        <div class="drawer-heading">
            <h2 class="drawer-title" id="formDrawerLabel"></h2>
            <p class="drawer-sub"></p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
    </div>
    <div class="drawer-body"></div>
</div>
