# RSU Reciclaje

Aplicación web (y API para la futura app móvil) del proyecto de reciclaje del área de RSU de la Escuela de
Ingeniería de Sistemas y Computación de la USAT, orientada a la gestión de residuos sólidos de la
Municipalidad Distrital de José Leonardo Ortiz.

Stack: Laravel 12 · Jetstream · AdminLTE 4 (Bootstrap 5) · Yajra DataTables · jQuery · SweetAlert2 · MySQL.

> **¿Eres parte del equipo?** Empieza por la [Guía rápida del equipo](docs/GUIA_DEL_EQUIPO.md): qué hace el sistema, cómo
> está organizado y cómo instalarlo paso a paso desde cero.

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

4. Compilar los estilos de las pantallas de acceso (Jetstream); sin este paso el login falla con "Vite manifest not found":

   ```bash
   npm install
   npm run build
   ```

5. Levantar el servidor (`php artisan serve`) e ingresar a `http://localhost:8000/admin`.

En el entorno `local` el seeder también carga datos de ejemplo (personal y vehículos ficticios).

### Logos e imágenes institucionales

Se leen de `public/images/` si existen; si no, se usa un logo de respaldo (`logo-placeholder.svg`) y un ícono:

| Archivo | Uso |
|---|---|
| `logo-municipalidad.png` | Login y menú lateral (idealmente PNG con fondo transparente, ≥ 600 px de ancho) |
| `escudo-municipalidad.png` | Menú lateral colapsado (solo el escudo) |
| `edificio-municipal.jpg` | Foto de la pantalla de bienvenida |

Pruebas: `php artisan test` (usan SQLite en memoria).

## Avance actual (Fase 1 · Avance 01 del curso)

| Módulo | Contenido |
|---|---|
| Acceso y bienvenida | Ingreso a pantalla dividida (foto institucional y formulario), inicio con saludo, resumen de la flota y accesos a cada módulo; menú lateral claro organizado en secciones |
| Gestión de vehículos | CRUD de colores (selector de color con vista previa), marcas (con logo), modelos (código obligatorio y único), tipos y vehículos. Placa `XXXXXX`, `XX-XXXX` o `XXX-XXX` y única; año válido; código único; capacidades de carga (Tn), combustible (L), compactación (Tn) y personas |
| Fotos de vehículos | Galería en un panel lateral: foto principal en grande, miniaturas, ficha para agregar y arrastre sobre todo el panel (JPEG, PNG, JPG, GIF; máx. 2 MB c/u, hasta 10 por guardado); estrella para elegir la principal y papelera para eliminar; los cambios se aplican al pulsar *Guardar cambios* |
| Gestión de personal | CRUD de personal (DNI de 8 dígitos, licencia obligatoria para conductores, correo, foto, clave de marcación) y de funciones. "Conductor" y "Ayudante" son predefinidas y no se pueden eliminar |
| Programación | CRUD de turnos (nombre, hora de inicio y fin; se admiten turnos que cruzan la medianoche) |

Los CRUD siguen el patrón del proyecto de referencia (listado con DataTables server-side, formularios cargados por AJAX y
confirmaciones con SweetAlert2), con un diseño propio: formularios en un panel lateral y tablas limpias; el tema está en
`public/css/rsu-theme.css`. Las rutas `admin/*` requieren sesión iniciada.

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
