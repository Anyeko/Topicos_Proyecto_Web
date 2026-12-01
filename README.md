# WALL-E · Sistema de recolección de residuos sólidos (RSU)

Sistema del área de Responsabilidad Social Universitaria de la Escuela de Ingeniería de Sistemas y Computación de la USAT para la
**Municipalidad Distrital de José Leonardo Ortiz** (Chiclayo). Tiene dos partes que trabajan juntas:

- **Panel web** (este repositorio): la municipalidad administra vehículos, personal, contratos, asistencias, vacaciones, turnos, zonas,
  feriados, programaciones y cambios, y monitorea cada día los recorridos en vivo, las incidencias, las calificaciones y los comentarios de
  los vecinos.
- **API** (`/api/v1`, tokens de Laravel Sanctum): la consume la app Android de conductores, ayudantes y ciudadanos, que vive en el
  repositorio [Topicos_Proyecto_Movil](https://github.com/Anyeko/Topicos_Proyecto_Movil) (ahí está también el contrato de la API en
  `docs/API_CONTRATO.md`).

Tecnologías: Laravel 12 · Jetstream/Fortify · Sanctum · AdminLTE 4 (Bootstrap 5) · Yajra DataTables · Leaflet + OpenStreetMap · MySQL 8 ·
Firebase Cloud Messaging (avisos a los vecinos).

## Contenido del repositorio

```text
app/Http/Controllers/admin/   Pantallas del panel (un controlador por módulo)
app/Http/Controllers/Api/V1/  API de la app Android (conductor, ayudante y ciudadano)
app/Support/                  Reglas de negocio: programación, cambios, permisos, métricas de ruta, avisos push (Push/)
app/Models/                   Modelos Eloquent
database/migrations/          Estructura de la base de datos (todas se pueden repetir sin riesgo)
database/seeders/             Datos iniciales: ubigeo, zonas, perfiles y, en demostración, personal de ejemplo
resources/views/admin/        Vistas Blade del panel
routes/                       web.php (panel), api.php (API móvil)
tests/                        Pruebas automáticas (PHPUnit, SQLite en memoria)
docker/, Dockerfile           Imágenes de la aplicación (PHP-FPM y Nginx)
docker-compose.yml            Demostración en una PC (aplicación + MySQL + phpMyAdmin)
docker-compose.droplet.yml    Despliegue en un servidor propio (sin contraseñas por defecto)
```

Módulos del panel: acceso y perfiles de usuario con permisos por ruta · vehículos (marcas, modelos, tipos, colores, fotos) · personal y
tipos de personal · contratos · asistencias y marcación pública (`/marcacion`) · vacaciones · turnos · zonas con perímetro en mapa ·
feriados · grupos de personal · programación individual y masiva · gestión de cambios y motivos · dashboard de monitoreo del día ·
recorridos en vivo, historial, incidencias con foto y calificaciones · comentarios de los vecinos (con foto y ubicación en un mapa).

## Despliegue

Hay dos caminos: con **Docker** (recomendado: no hace falta instalar PHP ni MySQL) o una **instalación manual**. Las imágenes
`alonsoluque/rsu-app` y `alonsoluque/rsu-web` están publicadas en Docker Hub (versión actual: `1.3`).

### Opción 1 · Docker en una PC (demostración)

Requiere Docker Desktop (o Docker Engine con Compose). En la carpeta del repositorio:

```bash
docker compose up -d
```

La primera vez migra la base de datos y carga los datos iniciales (tarda cerca de un minuto). Después:

| Dirección | Qué es |
|---|---|
| http://localhost:8080 | Panel (ingresar con `admin@rsu.test` / `Admin2026*`) |
| http://localhost:8081 | phpMyAdmin (usuario `rsu`, contraseña `rsu_clave_2026`) |

Para apagarlo sin perder datos: `docker compose stop`. Para borrar todo, incluidos los datos: `docker compose down -v`.

### Opción 2 · Docker en un servidor propio (VPS)

Con `docker-compose.droplet.yml`: la base de datos no se publica, no hay phpMyAdmin y **todas las contraseñas salen del archivo `.env`**
(si falta alguna, Compose avisa y no arranca). Se probó en una droplet de DigitalOcean con Ubuntu y Docker.

1. Crear una carpeta en el servidor y copiar ahí el compose con el nombre `docker-compose.yml`:

   ```bash
   mkdir -p /opt/wall-e/secrets && cd /opt/wall-e
   # copiar docker-compose.droplet.yml de este repositorio como /opt/wall-e/docker-compose.yml
   ```

2. Crear el `.env` con contraseñas aleatorias (se generan en el propio servidor):

   ```bash
   cat > .env <<EOF
   RSU_APP_URL=https://su-dominio.com
   RSU_APP_KEY=base64:$(openssl rand -base64 32)
   RSU_DB_PASSWORD=$(openssl rand -hex 16)
   RSU_DB_ROOT_PASSWORD=$(openssl rand -hex 16)
   RSU_ADMIN_EMAIL=admin@su-dominio.com
   RSU_ADMIN_PASSWORD=$(openssl rand -base64 18 | tr -d '/+=')
   RSU_SEED_DEMO_DATA=false
   EOF
   chmod 600 .env
   ```

   `RSU_SEED_DEMO_DATA=true` carga personal de ejemplo con contraseña conocida (`clave123`): úselo solo en una demostración.
   La contraseña del administrador queda en ese `.env` (`grep ADMIN .env`).

3. Notificaciones push (opcional). Con Firebase, guardar el JSON de la cuenta de servicio como `secrets/fcm.json` (ver «Notificaciones
   push» más abajo) y dejarlo legible solo para el usuario del contenedor de PHP. Sin Firebase, crear el archivo vacío para que Docker
   no lo tome como carpeta; los avisos quedan apagados y todo lo demás funciona:

   ```bash
   chown 82:82 secrets/fcm.json && chmod 400 secrets/fcm.json    # con la clave de Firebase
   touch secrets/fcm.json                                         # sin Firebase (archivo vacío)
   ```

4. Arrancar y comprobar:

   ```bash
   docker compose pull
   docker compose up -d
   docker compose logs --tail 15 app      # debe terminar en «[rsu] Aplicación lista.»
   ```

   El panel queda en `http://IP-DEL-SERVIDOR:8080` (se cambia con `RSU_WEB_PORT` en el `.env`).

5. HTTPS con un dominio. Se publica detrás de un proxy inverso; el contenedor `walle-web` escucha en el puerto 80 de su red. Con
   [Caddy](https://caddyserver.com) basta este bloque (pide y renueva el certificado solo):

   ```text
   su-dominio.com {
       encode zstd gzip
       reverse_proxy walle-web:80
   }
   ```

   Si Caddy corre en otro contenedor, hay que unir `walle-web` a su red: el compose lo hace con la red externa
   `RSU_CADDY_NETWORK` (por defecto `criticahistory_interna`; cámbiela en el `.env` por la de su proxy, o quite el servicio `caddy_net`
   del compose si no usa proxy). Cuando el panel se sirve por HTTPS, `RSU_APP_URL` debe empezar con `https://`.

**Actualizar a una versión nueva** (los datos viven en volúmenes y no se tocan; al arrancar se aplican solas las migraciones nuevas):

```bash
cd /opt/wall-e
grep -q '^RSU_IMAGE_TAG=' .env && sed -i 's/^RSU_IMAGE_TAG=.*/RSU_IMAGE_TAG=1.3/' .env || echo 'RSU_IMAGE_TAG=1.3' >> .env
docker compose pull && docker compose up -d
```

Para construir y publicar las imágenes propias (cambie `alonsoluque` por su usuario de Docker Hub):

```bash
docker build --target app -t alonsoluque/rsu-app:1.3 .
docker build --target web -t alonsoluque/rsu-web:1.3 .
docker push alonsoluque/rsu-app:1.3
docker push alonsoluque/rsu-web:1.3
```

### Opción 3 · Instalación manual (PHP + MySQL)

Requisitos: **PHP 8.4 o superior** con las extensiones `gd`, `pdo_mysql`, `zip`, `mbstring`, `openssl`, `fileinfo` y `curl`;
Composer 2; Node.js 22 (el de las imágenes); MySQL 8 (o MariaDB 10.4+); un servidor web (Apache, Nginx o IIS) apuntando a la carpeta `public/`
(trae `public/web.config` para IIS). Para desarrollo basta `php artisan serve`.

```bash
# 1. Base de datos
mysql -u root -e "CREATE DATABASE rsu_reciclaje CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. Dependencias y entorno
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
#    En .env: APP_URL, DB_DATABASE/DB_USERNAME/DB_PASSWORD, ADMIN_EMAIL y ADMIN_PASSWORD (la cuenta que entra al panel)

# 3. Tablas, datos iniciales y enlace del almacenamiento
php artisan migrate --seed --force
php artisan storage:link

# 4. Estilos de las pantallas de acceso (sin esto el login falla con «Vite manifest not found»)
npm ci && npm run build

# 5. Producción: guardar la configuración y las rutas
php artisan config:cache && php artisan route:cache
```

Con `APP_ENV=local` el seeder también carga personal y vehículos de ejemplo. **Al actualizar** una instalación existente:
`git pull`, `composer install --no-dev`, `php artisan migrate --force` y `php artisan config:cache && php artisan route:cache`.

### Variables de entorno principales

| Variable (`.env`) | Para qué sirve |
|---|---|
| `APP_NAME` | Nombre del sistema que se muestra en el panel y en las páginas (`WALL-E`) |
| `APP_URL` | Dirección pública del sistema (con `https://` si se sirve con HTTPS) |
| `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Conexión a MySQL |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Cuenta de administrador que crea el primer arranque |
| `TRUSTED_PROXIES` | Rangos de red del proxy inverso (por ejemplo `10.0.0.0/8,172.16.0.0/12,192.168.0.0/16`). Déjelo vacío si el servidor recibe a los usuarios directamente |
| `FCM_CREDENTIALS` | Ruta del JSON de la cuenta de servicio de Firebase; vacío = avisos push apagados |
| `FCM_TOPIC_PREFIX` | Prefijo de los temas de Firebase (`local-`/`testing-` fuera de producción, para que una prueba no avise a vecinos reales) |

### Notificaciones push (Firebase)

La app del vecino recibe avisos con Firebase Cloud Messaging; el servidor los envía con la API HTTP v1 (sin librerías de Google, en
`app/Support/Push`): por zona («el camión salió», «recorrido terminado», «cambió el horario») y por cercanía («avísame cuando el camión
se acerque», que se activa solo para el día y guarda la casa del vecino redondeada a unos 100 m). Para activarlas:

1. En la consola de Firebase, crear el proyecto y registrar la app Android `pe.gob.rsu.conductor`. El `google-services.json` que se
   descarga va en la app móvil (ver su README).
2. Configuración del proyecto → Cuentas de servicio → «Generar nueva clave privada». Guardar ese JSON en el servidor, **fuera de
   `public/` y fuera de git**: en Docker, como `secrets/fcm.json`; en instalación manual, por ejemplo `storage/app/firebase/cuenta.json`
   con `FCM_CREDENTIALS=storage/app/firebase/cuenta.json` en el `.env`.
3. Reiniciar (`docker compose up -d`, o `php artisan config:clear`). Para probar un aviso: `php artisan push:test correo@vecino.com`.

El servidor necesita salida HTTPS hacia `oauth2.googleapis.com` y `fcm.googleapis.com`. Sin credenciales todo funciona igual, sin avisos.

## Pruebas

```bash
php artisan test
```

Usan SQLite en memoria, así que no tocan la base de datos real.
