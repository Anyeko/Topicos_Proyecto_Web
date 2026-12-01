<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $attributes->get('title', 'Ingreso') }} | {{ config('app.name') }}</title>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <!-- Styles -->
        <link rel="stylesheet" href="{{ asset('css/rsu-theme.css') }}?v={{ filemtime(public_path('css/rsu-theme.css')) }}">
        @livewireStyles

        <!-- Botón para ver u ocultar la contraseña en los campos de contraseña -->
        <script src="{{ asset('js/password-toggle.js') }}?v={{ filemtime(public_path('js/password-toggle.js')) }}" defer></script>
    </head>
    <body style="margin:0; background:#fff">
        {{ $slot }}

        @livewireScripts
    </body>
</html>
