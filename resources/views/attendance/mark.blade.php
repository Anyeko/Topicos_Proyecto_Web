<x-guest-layout title="Marcación de asistencia | Sistema RSU">
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <h1>Marcación de asistencia</h1>
        <p class="auth-sub">Escriba su DNI y su contraseña para registrar su entrada o su salida.</p>

        <div class="mark-clock">
            <div class="mark-time" id="clock">--:--:--</div>
            <div class="mark-date" id="today"></div>
        </div>

        <form id="markForm" novalidate>
            <div class="auth-field">
                <label class="auth-label" for="dni">DNI</label>
                <input id="dni" type="text" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" autocomplete="off" autofocus placeholder="8 dígitos">
            </div>

            <div class="auth-field">
                <label class="auth-label" for="password">Contraseña</label>
                <input id="password" type="password" autocomplete="off" placeholder="Su contraseña">
            </div>

            <button type="submit" class="auth-submit" id="submit">Registrar marcación</button>
        </form>

        <div id="result" class="mark-result" role="status" aria-live="polite"></div>

        <p class="mark-foot">La fecha y la hora se registran solas. Cada marcación alterna entre entrada y salida.</p>
    </x-authentication-card>

    <script>
        (function () {
            const form = document.getElementById('markForm');
            const result = document.getElementById('result');
            const submit = document.getElementById('submit');
            const dni = document.getElementById('dni');
            const password = document.getElementById('password');
            const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
            let hideTimer;

            // El DNI solo admite números: se descartan las letras mientras se escribe o se pega.
            dni.addEventListener('input', function () {
                dni.value = dni.value.replace(/\D/g, '').slice(0, 8);
            });

            function tick() {
                const now = new Date();
                document.getElementById('clock').textContent = now.toLocaleTimeString('es-PE', { hour12: false });
                const day = now.toLocaleDateString('es-PE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
                document.getElementById('today').textContent = day.charAt(0).toUpperCase() + day.slice(1);
            }
            tick();
            setInterval(tick, 1000);

            function show(kind, title, detail, extra) {
                clearTimeout(hideTimer);
                result.innerHTML = '';

                const box = document.createElement('div');
                box.className = 'mark-box mark-' + kind;

                const strong = document.createElement('strong');
                strong.textContent = title;
                box.append(strong);

                [detail, extra].forEach(function (line) {
                    if (line) {
                        const small = document.createElement('span');
                        small.textContent = line;
                        box.append(small);
                    }
                });

                result.append(box);
                hideTimer = setTimeout(function () { result.innerHTML = ''; }, 8000);
            }

            // La pantalla puede quedar abierta horas: si la sesión venció (419) se pide un token nuevo y se reintenta.
            async function refreshToken() {
                const html = await (await fetch(location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).text();
                const fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('meta[name="csrf-token"]');
                if (fresh) {
                    document.querySelector('meta[name="csrf-token"]').content = fresh.content;
                }
            }

            async function send(retry) {
                const response = await fetch(@json(route('attendance.mark.store')), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ dni: dni.value.trim(), password: password.value })
                });

                if (response.status === 419 && retry) {
                    await refreshToken();
                    return send(false);
                }
                return response;
            }

            form.addEventListener('submit', async function (event) {
                event.preventDefault();

                if (!/^\d{8}$/.test(dni.value.trim()) || !password.value) {
                    show('warn', 'Escriba su DNI (8 dígitos) y su contraseña.');
                    return;
                }

                submit.disabled = true;
                try {
                    const response = await send(true);
                    const data = await response.json().catch(function () { return {}; });

                    if (response.ok) {
                        show('ok', data.message + ' · ' + data.time, data.name + (data.schedule ? ' · Turno ' + data.schedule : ' · Sin turno'), data.warning);
                        form.reset();
                        dni.focus();
                    } else if (response.status === 409) {
                        show('warn', data.message, data.name);
                        form.reset();
                        dni.focus();
                    } else {
                        const message = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'No se pudo registrar la marcación.');
                        show('bad', message);
                        password.value = '';
                        password.focus();
                    }
                } catch (error) {
                    show('bad', 'Sin conexión con el servidor. Intente nuevamente.');
                } finally {
                    submit.disabled = false;
                }
            });
        })();
    </script>
</x-guest-layout>
