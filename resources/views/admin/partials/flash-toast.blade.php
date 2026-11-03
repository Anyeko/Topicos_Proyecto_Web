{{-- Aviso breve tras volver de una página de formulario (perfiles, permisos): el controlador deja «status» en la sesión. --}}
@if (session('status'))
    <script>
        $(function () {
            window.crudShowSuccess(@json(session('status')));
        });
    </script>
@endif
