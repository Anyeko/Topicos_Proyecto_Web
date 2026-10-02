# RSU Reciclaje

Aplicación web (y API para la futura app móvil) del proyecto de reciclaje del área de RSU de la Escuela de
Ingeniería de Sistemas y Computación de la USAT, orientada a la gestión de residuos sólidos de la
Municipalidad Distrital de José Leonardo Ortiz.

Stack: Laravel 12 · Jetstream · AdminLTE 4 (Bootstrap 5) · Yajra DataTables · jQuery · SweetAlert2 · MySQL.

## Puesta en marcha

1. Encender **MySQL** en XAMPP y crear la base de datos:

   ```sql
   CREATE DATABASE rsu_reciclaje CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

2. Instalar dependencias y preparar el entorno:

   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

   En `.env` configurar `DB_CONNECTION=mysql` y `DB_DATABASE=rsu_reciclaje`, y definir `ADMIN_EMAIL` y
   `ADMIN_PASSWORD` (cuenta con la que se ingresa al panel).

3. Migrar, sembrar datos iniciales y enlazar el almacenamiento de imágenes:

   ```bash
   php artisan migrate --seed
   php artisan storage:link
   ```

4. Levantar el servidor (`php artisan serve`) e ingresar a `http://localhost:8000/admin`.

En el entorno `local` el seeder también carga datos de ejemplo (personal y vehículos ficticios).

Pruebas: `php artisan test` (usan SQLite en memoria).

## Avance actual (Fase 1)

| Módulo | Contenido |
|---|---|
| Gestión de vehículos | CRUD de marcas (con logo), modelos, tipos, colores (código RGB) y vehículos. Placa `XXXXXX`, `XX-XXXX` o `XXX-XXX` y única; año válido; código único; galería de imágenes con imagen de perfil |
| Gestión de personal | CRUD de personal (DNI de 8 dígitos, licencia obligatoria para conductores, correo, foto, clave de marcación) y de funciones. "Conductor" y "Ayudante" son predefinidas y no se pueden eliminar |
| Programación | CRUD de turnos (nombre, hora de inicio y fin; se admiten turnos que cruzan la medianoche) |

Los CRUD siguen el patrón del proyecto de referencia: listado con DataTables (server-side), formularios en
modal cargados por AJAX y confirmaciones con SweetAlert2. Las rutas `admin/*` requieren sesión iniciada.

Convenciones:

- Los nombres de tablas siguen el diagrama de referencia (`brandmodels`, `vehicletypes`, `vehicleimages`, `usertypes`, ...).
- **Personal = `users` con una función asignada** (`usertype_id`). Un usuario sin función es una cuenta de sistema
  (administrador) y no aparece en el listado de personal.
- Estados de vehículo: `1` disponible, `2` en mantenimiento, `0` inactivo.

## Hoja de ruta

1. **Personal avanzado y zonas**: contratos (nombrado, permanente, eventual de ~2 meses y medio), vacaciones
   (máx. 30 días/año), marcación de asistencia con DNI y clave, ubigeo (departamentos, provincias, distritos),
   zonas con perímetro, sectores y rutas (Leaflet + OpenStreetMap).
2. **Programación**: alta individual y masiva, validaciones (personal contratado, sin vacaciones, sin cruces de
   turno/vehículo/personal), precarga por zona, inicio del recorrido, reemplazo por personal y vehículos retén.
3. **API móvil** (`routes/api.php`, Laravel Sanctum) y **app móvil** con React Native + Expo: perfil de personal
   (asistencia, programación del día, recorrido, GPS, compactadas) y perfil ciudadano (horario y ubicación del
   camión por sector).
4. **Integraciones**: servicio de personal de la municipalidad (consulta por DNI) y biométrico.
