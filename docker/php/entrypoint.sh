#!/bin/sh
# Arranque del contenedor «app»: prepara la base de datos y luego deja corriendo PHP-FPM.
set -e
cd /var/www/html

if [ "$1" = "php-fpm" ]; then
    echo "[rsu] Esperando a la base de datos y aplicando las migraciones..."
    intentos=0
    until php artisan migrate --force --no-interaction > /tmp/migrate.log 2>&1; do
        intentos=$((intentos + 1))
        if [ "$intentos" -ge 40 ]; then
            cat /tmp/migrate.log
            echo "[rsu] No fue posible preparar la base de datos." >&2
            exit 1
        fi
        sleep 3
    done
    cat /tmp/migrate.log

    # Datos iniciales solo la primera vez (cuando todavía no hay usuarios).
    usuarios=$(php artisan tinker --execute='echo \App\Models\User::count();' 2>/dev/null | tr -dc '0-9')
    if [ "${usuarios:-0}" = "0" ]; then
        echo "[rsu] Primera ejecución: cargando catálogos y la cuenta de administrador..."
        php artisan db:seed --force --no-interaction
        if [ "${SEED_DEMO_DATA:-false}" = "true" ]; then
            echo "[rsu] Cargando datos de ejemplo (personal y vehículos ficticios)..."
            php artisan db:seed --class=DemoDataSeeder --force --no-interaction
        fi
    fi

    php artisan optimize --no-interaction || echo "[rsu] Aviso: no se pudo generar la caché de configuración."
    echo "[rsu] Aplicación lista."
fi

exec "$@"
