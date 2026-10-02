{{-- Pantalla de acceso dividida: panel institucional a la izquierda y formulario a la derecha. --}}
@php($photo = file_exists(public_path('images/edificio-municipal.jpg')) ? asset('images/edificio-municipal.jpg') : null)
<div class="auth-shell">
    <aside class="auth-aside" @if ($photo) style="--auth-image: url('{{ $photo }}')" @endif>
        <div class="auth-chip">{{ $logo }}</div>
        <h2>Un distrito limpio se coordina cada día.</h2>
    </aside>

    <main class="auth-main">
        <div class="auth-card">
            {{ $slot }}
        </div>
    </main>
</div>
