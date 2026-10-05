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

## Avance actual (Avances 01 y 02 del curso)

| Módulo | Contenido |
|---|---|
| Acceso y bienvenida | Ingreso a pantalla dividida (foto institucional y formulario), inicio con saludo y accesos a cada módulo; menú lateral claro organizado en secciones |
| Gestión de vehículos | CRUD de colores (selector de color con vista previa), marcas (con logo), modelos (código obligatorio y único), tipos y vehículos. Placa `XXXXXX`, `XX-XXXX` o `XXX-XXX` y única; año válido; código único; capacidades de carga (Tn), combustible (L), compactación (Tn) y personas |
| Fotos de vehículos | Galería en un panel lateral: foto principal en grande, miniaturas, ficha para agregar y arrastre sobre todo el panel (JPEG, PNG, JPG, GIF; máx. 2 MB c/u, hasta 10 por guardado); estrella para elegir la principal y papelera para eliminar; los cambios se aplican al pulsar *Guardar cambios* |
| Tipos de personal | CRUD con nombre y descripción. "Conductor" y "Ayudante" son predefinidos y no se pueden eliminar |
| Personal | CRUD con DNI (8 dígitos), tipo de personal, nombres, apellidos, fecha de nacimiento (mayor de edad), teléfono (opcional), correo, estado (activo/inactivo), contraseña, dirección (mín. 10 caracteres), foto y licencia de conducir (una letra y 8 números; obligatoria para conductores) |
| Contratos | CRUD de contratos Permanente, Nombrado (solo fecha de inicio) o Temporal (inicio y fin, máx. 75 días) con salario y estado. Se **desactivan** en lugar de eliminarse. Reglas: una persona no puede tener dos contratos activos a la vez ni solapados, y entre dos temporales deben pasar al menos 2 meses. Las fechas se validan en orden (primero el inicio; la de fin solo se avisa cuando el inicio ya es válido) y con aviso mientras se editan. Solo el personal con contrato activo podrá asignarse en la programación (`User::contractOn()`) |
| Asistencias | Listado con filtro por fechas (abre en el día de hoy) y por personal; alta, edición y eliminación. El **turno** se elige solo según la hora y el **tipo** (entrada/salida) según el orden de las marcaciones de la persona; al editar o eliminar se recalcula. La ficha de la persona muestra sus registros del día y si tiene contrato vigente |
| Módulo de marcación | Página pública `/marcacion` (botón en Asistencias) donde el personal marca con su DNI y contraseña; fecha, hora, turno y tipo son automáticos. Bloquea tras 5 intentos fallidos por minuto |
| Turnos | CRUD de turnos (nombre, hora de inicio y fin; se admiten turnos que cruzan la medianoche); de ellos sale el turno de cada asistencia |

Los CRUD siguen el patrón del proyecto de referencia (listado con DataTables server-side, formularios cargados por AJAX y
confirmaciones con SweetAlert2), con un diseño propio: formularios en un panel lateral y tablas limpias; el tema está en
`public/css/rsu-theme.css`. Las rutas `admin/*` requieren sesión iniciada.

Convenciones:

- Los nombres de tablas siguen el diagrama de referencia (`brandmodels`, `vehicletypes`, `vehicleimages`, `usertypes`, ...).
- **Personal = `users` con un tipo de personal asignado** (`usertype_id`). Un usuario sin tipo es una cuenta de sistema
  (administrador) y no aparece en el listado de personal. `name` guarda los nombres y `lastname` los apellidos.
- **Acceso al panel**: solo los administradores (cuentas sin tipo de personal). El personal operativo no puede iniciar
  sesión en `/admin` (`EnsureUserIsAdministrator` y `Fortify::authenticateUsing`); su contraseña sirve para `/marcacion`.
- Estados de vehículo: `1` disponible, `2` en mantenimiento, `0` inactivo.
- Asistencia: una entrada abierta (hace ≤ 16 h) hace que la siguiente marcación sea la salida; si no, es una entrada.
  Así se alterna aunque el turno de noche cruce la medianoche. Las ausencias no tienen tipo ni cuentan para la alternancia.
- Para la programación: `User::contractOn($fecha)` (¿tiene contrato activo?) y `User::hasAttendedOn($fecha)`
  (¿asistió ese día?).

Tras actualizar el código, aplicar los cambios de base de datos con `php artisan migrate`. Los datos de ejemplo
(personal con apellidos, teléfono y contratos) se recargan con `php artisan db:seed --class=DemoDataSeeder`.

## Hoja de ruta

1. **Personal avanzado y zonas**: vacaciones (máx. 30 días/año), ubigeo (departamentos, provincias, distritos),
   zonas con perímetro, sectores y rutas (Leaflet + OpenStreetMap).
2. **Programación**: alta individual y masiva, validaciones (personal con contrato activo, sin vacaciones, sin cruces de
   turno/vehículo/personal), precarga por zona, inicio del recorrido solo si el personal asistió, reemplazo por
   alguien del mismo tipo con contrato y asistencia del día, y vehículos retén.
3. **API móvil** (`routes/api.php`, Laravel Sanctum) y **app móvil** con React Native + Expo: perfil de personal
   (asistencia, programación del día, recorrido, GPS, compactadas) y perfil ciudadano (horario y ubicación del
   camión por sector).
4. **Integraciones**: servicio de personal de la municipalidad (consulta por DNI) y biométrico.
