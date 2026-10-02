<x-guest-layout>
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <h1>Ingreso al sistema</h1>
        <p class="auth-sub">Use su correo y su contraseña para continuar con su trabajo.</p>

        @if ($errors->any())
            <div class="auth-errors" role="alert">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @session('status')
            <div class="auth-errors" style="background:#e8f2fa; color:#025a8a" role="status">{{ $value }}</div>
        @endsession

        <form method="POST" action="{{ route('login') }}">
            @csrf

            <div class="auth-field">
                <label class="auth-label" for="email">{{ __('Email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="nombre@correo.com">
            </div>

            <div class="auth-field">
                <label class="auth-label" for="password">{{ __('Password') }}</label>
                <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="Su contraseña">
            </div>

            <div class="auth-row">
                <label for="remember_me" class="auth-check">
                    <input id="remember_me" type="checkbox" name="remember">
                    <span>{{ __('Remember me') }}</span>
                </label>

                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
                @endif
            </div>

            <button type="submit" class="auth-submit">{{ __('Log in') }}</button>
        </form>
    </x-authentication-card>
</x-guest-layout>
