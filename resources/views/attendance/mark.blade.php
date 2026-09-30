<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Marcación de asistencia | RSU Reciclaje</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .mark-card { width: 100%; max-width: 420px; }
        #clock { font-variant-numeric: tabular-nums; letter-spacing: .05em; }
        #result { min-height: 5.5rem; }
    </style>
    <script>
        // Sigue el tema claro/oscuro del sistema.
        document.documentElement.setAttribute('data-bs-theme',
            window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    </script>
</head>
<body class="bg-body-tertiary">
    <main class="mark-card p-3">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <div class="text-center mb-4">
                    <div class="fw-semibold text-body-secondary">RSU Reciclaje</div>
                    <div id="clock" class="display-4 fw-bold">--:--:--</div>
                    <div id="today" class="text-body-secondary"></div>
                </div>

                <form id="markForm" novalidate>
                    <div class="mb-3">
                        <label for="dni" class="form-label">DNI</label>
                        <input type="text" id="dni" name="dni" class="form-control form-control-lg text-center"
                            inputmode="numeric" maxlength="8" pattern="[0-9]{8}" autocomplete="off" autofocus required>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Clave</label>
                        <input type="password" id="password" name="password" class="form-control form-control-lg text-center"
                            autocomplete="off" required>
                    </div>
                    <button type="submit" id="submit" class="btn btn-success btn-lg w-100">
                        <i class="bi bi-fingerprint"></i> Marcar asistencia
                    </button>
                </form>

                <div id="result" class="mt-3" role="status" aria-live="polite"></div>
            </div>
        </div>
        <p class="text-center text-body-secondary small mt-3 mb-0">La primera marcación del turno registra la entrada y la siguiente la salida.</p>
    </main>

    <script>
        const form = document.getElementById('markForm');
        const result = document.getElementById('result');
        const submit = document.getElementById('submit');
        const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
        let hideTimer;

        function tick() {
            const now = new Date();
            document.getElementById('clock').textContent = now.toLocaleTimeString('es-PE', { hour12: false });
            const day = now.toLocaleDateString('es-PE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
            document.getElementById('today').textContent = day.charAt(0).toUpperCase() + day.slice(1);
        }
        tick();
        setInterval(tick, 1000);

        function show(kind, title, detail) {
            clearTimeout(hideTimer);
            const icons = { success: 'bi-check-circle-fill', danger: 'bi-x-circle-fill', warning: 'bi-exclamation-triangle-fill' };
            result.innerHTML = '';
            const box = document.createElement('div');
            box.className = 'alert alert-' + kind + ' mb-0 text-center';
            const icon = document.createElement('i');
            icon.className = 'bi ' + icons[kind] + ' fs-4 d-block';
            const strong = document.createElement('strong');
            strong.textContent = title;
            box.append(icon, strong);
            if (detail) {
                const small = document.createElement('div');
                small.textContent = detail;
                box.append(small);
            }
            result.append(box);
            hideTimer = setTimeout(() => { result.innerHTML = ''; }, 7000);
        }

        // El kiosco puede quedar abierto horas: si la sesión venció, se pide un token nuevo y se reintenta.
        async function refreshToken() {
            const html = await (await fetch(location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).text();
            const token = new DOMParser().parseFromString(html, 'text/html').querySelector('meta[name="csrf-token"]');
            if (token) {
                document.querySelector('meta[name="csrf-token"]').content = token.content;
            }
        }

        async function send(retry = true) {
            const response = await fetch(@json(route('attendance.mark.store')), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ dni: form.dni.value.trim(), password: form.password.value })
            });

            if (response.status === 419 && retry) {
                await refreshToken();
                return send(false);
            }
            return response;
        }

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (!/^\d{8}$/.test(form.dni.value.trim()) || !form.password.value) {
                show('warning', 'Ingrese su DNI (8 dígitos) y su clave.');
                return;
            }

            submit.disabled = true;
            try {
                const response = await send();
                const data = await response.json().catch(() => ({}));

                if (response.ok) {
                    show('success', data.message + ' · ' + data.time, data.name);
                    form.reset();
                    form.dni.focus();
                } else if (response.status === 409) {
                    show('warning', data.message, data.name);
                    form.reset();
                    form.dni.focus();
                } else {
                    const message = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'No se pudo registrar la asistencia.');
                    show('danger', message);
                    form.password.value = '';
                    form.password.focus();
                }
            } catch (error) {
                show('danger', 'Sin conexión con el servidor. Intente nuevamente.');
            } finally {
                submit.disabled = false;
            }
        });
    </script>
</body>
</html>
