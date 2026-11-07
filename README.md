# RSU Reciclaje

Aplicación web (y API para la futura app móvil) del proyecto de reciclaje del área de RSU de la Escuela de
Ingeniería de Sistemas y Computación de la USAT, orientada a la gestión de residuos sólidos de la
Municipalidad Distrital de José Leonardo Ortiz.

Stack: Laravel 12 · Jetstream · AdminLTE 4 (Bootstrap 5) · Yajra DataTables · jQuery · SweetAlert2 · Leaflet + OpenStreetMap · MySQL.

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

### API para la aplicación móvil del conductor

La API versionada está disponible bajo `/api/v1` y usa tokens Bearer de Sanctum. Sus endpoints principales son:

```text
POST /api/v1/auth/login
GET  /api/v1/driver/programming
GET  /api/v1/driver/programming/today
GET  /api/v1/programming/{programming}/attendance
POST /api/v1/programming/{programming}/route/start
POST /api/v1/routes/{route}/points
POST /api/v1/routes/{route}/finish
GET  /api/v1/routes
GET  /api/v1/routes/{route}
```

La conexión no se configura con una URL dentro del backend: la app móvil consume la URL pública de este mismo Laravel. En Flutter se define con `--dart-define=API_BASE_URL=...`; ver el README de `Aplicacion_movil`. Para el servidor, `APP_URL` del `.env` debe contener el dominio público de Laravel y la base de datos debe estar configurada en ese mismo `.env`.

Después de desplegar los cambios, ejecutar:

```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
```

En el entorno `local` el seeder también carga datos de ejemplo (personal y vehículos ficticios).

### Logos e imágenes institucionales

Se leen de `public/images/` si existen; si no, se usa un logo de respaldo (`logo-placeholder.svg`) y un ícono:

| Archivo | Uso |
|---|---|
| `logo-municipalidad.png` | Login y menú lateral (idealmente PNG con fondo transparente, ≥ 600 px de ancho) |
| `escudo-municipalidad.png` | Menú lateral colapsado (solo el escudo) |
| `edificio-municipal.jpg` | Foto de la pantalla de bienvenida |

Pruebas: `php artisan test` (usan SQLite en memoria).

## Avance actual (Avances 01 a 07 del curso)

| Módulo | Contenido |
|---|---|
| Acceso y bienvenida | Ingreso a pantalla dividida (foto institucional y formulario), inicio con saludo y accesos a cada módulo; menú lateral claro organizado en secciones |
| Gestión de vehículos | CRUD de colores (selector de color con vista previa), marcas (con logo), modelos (código obligatorio y único), tipos y vehículos. Placa `XXXXXX`, `XX-XXXX` o `XXX-XXX` y única; año válido; código único; capacidades de carga (Tn), combustible (L), compactación (Tn) y personas |
| Fotos de vehículos | Galería en un panel lateral: foto principal en grande, miniaturas, ficha para agregar y arrastre sobre todo el panel (JPEG, PNG, JPG, GIF; máx. 2 MB c/u, hasta 10 por guardado); estrella para elegir la principal y papelera para eliminar; los cambios se aplican al pulsar *Guardar cambios* |
| Tipos de personal | CRUD con nombre y descripción. "Conductor" y "Ayudante" son predefinidos y no se pueden eliminar |
| Personal | CRUD con DNI (8 dígitos), tipo de personal, nombres, apellidos, fecha de nacimiento (mayor de edad), teléfono (opcional), correo, estado (activo/inactivo), contraseña, dirección (mín. 10 caracteres), foto y licencia de conducir (una letra y 8 números; obligatoria para conductores) |
| Contratos | CRUD de contratos Permanente, Nombrado (solo fecha de inicio) o Temporal (inicio y fin, máx. 75 días) con salario y estado. Se **desactivan** en lugar de eliminarse. Reglas: una persona no puede tener dos contratos activos a la vez ni solapados, y entre dos temporales deben pasar al menos 2 meses (por eso no se puede volver a contratar a la misma persona antes). **Las reglas se validan siempre, aunque el contrato se registre o se edite como inactivo** (se comparan con los demás contratos activos de la persona; los inactivos son historial y no cuentan). Las fechas se validan en orden (primero el inicio; la de fin solo se avisa cuando el inicio ya es válido) y con aviso mientras se editan. Solo el personal con contrato activo podrá asignarse en la programación (`User::contractOn()`) |
| Asistencias | Listado con filtro por fechas (abre en el día de hoy) y por personal; alta, edición y eliminación. El **turno** se elige solo según la hora y el **tipo** (entrada/salida) según el orden de las marcaciones de la persona; al editar o eliminar se recalcula. La ficha de la persona muestra sus registros del día y su contrato. **Solo se registra asistencia (presente o ausente) al personal con un contrato vigente y en curso en la fecha de la marcación** (activo, ya iniciado y no terminado); si no, se rechaza con el aviso bajo la fecha, también al editar y en la validación en vivo |
| Módulo de marcación | Página pública `/marcacion` (botón en Asistencias) donde el personal marca con su DNI y contraseña; fecha, hora, turno y tipo son automáticos (si ningún turno cubre la hora, se registra igual y se avisa). **Quien no tiene un contrato vigente y en curso no puede marcar** (403: «No tiene un contrato vigente: no puede marcar asistencia»). Bloquea tras 5 intentos fallidos por minuto |
| Vacaciones | Solicitudes con personal, días solicitados, fecha de inicio, fecha de fin (se calcula sola: inicio + días − 1) y notas; nacen **pendientes**. Se **aprueban** (descuentan sus días del año; 30 por persona y año), **rechazan** (no descuentan), editan o eliminan; solo las pendientes admiten cambios. Solo el personal con contrato nombrado o permanente puede solicitar; no se cruzan con otras solicitudes pendientes o aprobadas y deben terminar dentro del mismo año. El formulario muestra el contrato y los días disponibles de la persona. Las aprobadas sacan a la persona de la programación (`User::isOnVacationOn()`, `User::isAvailableOn()`) |
| Turnos | CRUD de turnos (nombre, hora de inicio, hora de término y descripción; se admiten turnos que cruzan la medianoche); de ellos sale el turno de cada asistencia. **Dos turnos no pueden cruzarse** (terminar y empezar a la misma hora sí se permite), con aviso mientras se escriben las horas. Al editar un turno que ya tiene asistencias se avisa de que esas asistencias conservan el turno con el que se registraron |
| Zonas | CRUD de zonas con ubigeo (departamento → provincia → distrito, por defecto Lambayeque / Chiclayo / José Leonardo Ortiz), descripción, residuos promedio (kg/día) y estado. El **perímetro** se traza en un mapa (Leaflet + Leaflet.draw sobre OpenStreetMap), que se puede **ampliar** a casi pantalla completa para dibujar con comodidad: al dibujar el polígono se llenan las coordenadas (debajo del mapa), donde también se pueden escribir, corregir o eliminar. El **área** (km²) se calcula sola mientras se dibuja, punto por punto, y se muestra en un campo (arriba del mapa, con su equivalencia en hectáreas) que el usuario puede ajustar **sin cambiar el dibujo**; si vuelve a modificar el dibujo, se recalcula (la fórmula está en `ZoneGeometry` y se repite en JavaScript). El mapa muestra en rojo las zonas ya creadas de referencia y **no deja colocar un punto dentro de ellas**: al dibujar o arrastrar un punto que cae en otra zona, se **ajusta al borde más cercano** (se dibuja «hasta el borde»), **no acepta un punto cuyo lado pase por encima de otra zona** y **no deja cerrar un perímetro que rodee o cubra una zona** (se explica con un aviso rojo); tiene buscador de direcciones acotado al distrito y avisa en vivo si el perímetro queda encima de otra zona (más del 5 % de la más pequeña), se cruza consigo mismo o cae fuera del Perú. El listado tiene un visor del perímetro con puntos, residuos, el área guardada y las coordenadas, y el botón **Ver mapa de zonas** abre el *explorador de zonas geográficas*: todas las zonas en un mismo mapa (un color por zona, las inactivas en gris), con filtros de departamento, provincia y distrito, estadísticas (zonas encontradas, activas y total de puntos), leyenda, el límite del distrito (OpenStreetMap) y, al tocar una zona, su nombre, estado, puntos y descripción |
| Feriados | Listado con resumen (total, activos, próximos en 30 días y año actual), filtros por fechas y estado, y alta, edición y eliminación (fecha única, descripción y estado). El estado se puede **activar o desactivar desde el botón de la fila**, sin abrir la edición. **Cargar feriados Perú** consulta el servicio gratuito **Nager.Date** (sin llave) y agrega los feriados nacionales del año en curso; si no hay conexión o el servicio falla, usa la lista de 16 feriados incluida en el sistema (los de Semana Santa se calculan) y el aviso lo dice; los ya registrados no se tocan. Los feriados **activos** afectan la programación: por defecto ese día no se generan recorridos (se avisa cuáles se omiten) salvo que, al programar, se marque **«Programar también en días feriados»**; los **inactivos** no se consideran en ninguna validación |
| Grupos de personal | Plantillas para programar más rápido: nombre, turno, zona, vehículo, días de la semana y, de forma **opcional**, conductor y ayudantes (según la capacidad del vehículo: 1 conductor + capacidad − 1 ayudantes). Al elegir cada persona se avisa si está disponible. **Una misma zona no puede tener dos grupos activos con el mismo turno y algún día en común** (sí con otros días u otro turno); que una persona esté también en otro grupo del mismo turno y días solo se avisa. El botón **Detalle** de cada fila muestra el grupo, cuántas programaciones generó (de forma individual y masiva, y cuántas están programadas, reprogramadas o finalizadas) y el **historial de cambios** de sus programaciones |
| Programación | Una fila por día programado (zona, turno, vehículo, conductor y ayudantes). **Nueva programación**: rango de fechas + grupo; al elegir el grupo se traen su turno, vehículo, días y personal, y se puede **cambiar todo** (también el turno y el vehículo) antes de generar. **Validar disponibilidad** es obligatorio para guardar: avisa de personal sin contrato vigente o con vacaciones aprobadas, personas ya programadas ese día, vehículo ocupado en el mismo turno, capacidad del vehículo y tipo de personal, y sugiere reemplazos («Reemplazar a X con Y»); guardar vuelve a validar. Si la zona **ya tiene programación en ese turno** en alguno de los días, esos días **se omiten** con una advertencia (no se duplican y se completan solo los que faltan). **Programación masiva**: una sola ejecución para todos los grupos activos en un rango de fechas. Se puede **filtrar por turno**, se listan los **feriados del rango** (marcados por defecto: no se programan; se desmarcan los que sí se quiere programar) y cada grupo es una tarjeta donde solo se cambia el **personal** (conductor y ayudantes; los días, el turno y el vehículo son los del grupo). «Validar disponibilidad» revisa todos los grupos: marca bajo cada persona si está disponible o por qué no, y muestra un **resultado de validación general** por grupo (días no cubiertos, errores, advertencias). Con errores no se guarda: se corrige el personal o se **quita** el grupo con la ✕ de su tarjeta; también se puede **guardar solo los grupos correctos** y se informa cuáles quedaron fuera. **Modificar** reprograma **un día**: se cambia el turno, el vehículo o el personal (conductor o un ayudante), cada cambio **con su motivo** (uno de los «Motivos de cambio» y/o un texto), se agregan a la lista «Cambios registrados» y al registrarlos la programación pasa a **Reprogramado**; se valida igual que una programación nueva. El **detalle** muestra el personal asignado y el **historial de cambios** (tipo, valor anterior, valor nuevo y motivo). Cada programación también se puede **eliminar** y **finalizar** (solo desde su fecha y con la asistencia del día de todo el personal). El listado **abre en el día de hoy** (lo programado para el día), se filtra por fechas, zona y turno y se exporta a Excel, PDF o impresión |
| Dashboard | **Monitoreo de un día** (hoy por defecto; se cambia con las flechas, la fecha o «Hoy», y se filtra por turno y por estado). Una programación está **completa** cuando todo su personal (conductor y ayudantes) está **presente** y la zona puede iniciar su recorrido; una persona está presente mientras su **última marcación del día sea una entrada** (si marca su salida deja de estarlo y vuelve a salir en rojo hasta que marque otra entrada; las ausencias no cuentan); si falta alguien está **incompleta**; las finalizadas cuentan como completas y en un día futuro todavía no hay asistencias («por iniciar»). Arriba, un anillo con el porcentaje de completas, una frase del estado del día, una barra segmentada y los totales (programaciones, completas, incompletas y personal faltante); debajo, el tablero **agrupado por turno** (con «En curso», «Empieza a las HH:MM» o «Terminó» si es hoy), con lo incompleto primero y la cuadrilla de cada zona como chips con su asistencia. Se actualiza solo cada minuto. **Ver detalle** muestra a cada persona con su estado (entrada a las HH:MM en verde; salida a las HH:MM o sin asistencia en rojo) y un botón **«Cambiar»** en cada una, que abre el **editor de Programación con esa persona ya elegida** en «Personal actual» (no hay que buscarla) y el selector del nuevo personal enfocado. En las listas del editor, cada persona lleva un **círculo** 🟢 (presente), 🔴 (no marcó o ya marcó su salida) o ⚪ (el día todavía no llega) y una etiqueta («presente», «sin asistencia», «salió a las 13:00»); si se elige a alguien que no está presente aparece una **advertencia amarilla** («aún no ha marcado asistencia hoy», «ya marcó su salida hoy a las 13:00») que **no impide** agregar el cambio. Las demás reglas (contrato vigente, sin vacaciones, que no salga en otro recorrido) siguen siendo errores. El cambio queda en el historial como cualquier cambio individual. «Cambiar turno, vehículo o personal» abre el editor de Programación como acceso directo. |
| Cambios (Gestión de cambios → Cambios) | **Lista de los cambios** hechos a las programaciones (uno por fila: tipo, fecha del cambio, programación afectada, valor anterior y nuevo, quién lo hizo e individual o masivo), con filtros por fecha de inicio, fecha de fin (del día en que se hizo el cambio) y tipo (turno, vehículo, conductor o ayudante), y búsqueda por número, persona o zona. **Nuevo cambio masivo**: el mismo cambio de turno, conductor, ayudante o vehículo en todas las programaciones **pendientes** de un rango de fechas y, si se eligen, de ciertas zonas (sin elegir, todas); se indica lo que se reemplaza y por qué se cambia, y el motivo predefinido es obligatorio. Antes de aplicar se muestra el **resumen de la operación** (configuración, valores, motivo, cuántas programaciones se modifican y cuáles no cumplen las reglas de disponibilidad, que se omiten) y hay que **confirmarlo** expresamente; cada programación se valida con el mismo `ProgrammingPlanner` y las finalizadas no se tocan (máximo 1000 por operación). **Detalle** de un cambio: valores previos y nuevos, tipo, quién lo hizo, cuándo, la programación afectada, el motivo y, si es masivo, su lote. **Eliminar** un cambio **lo revierte**: la programación vuelve al valor anterior (y a «programado» si era su último cambio) y en su historial queda «Cambio revertido»; solo se puede si la programación todavía tiene el valor que puso ese cambio (si se cambió otra vez, primero se revierte lo más reciente), no está finalizada y el valor anterior sigue siendo válido. Un cambio masivo también se puede **revertir de una vez** desde su detalle |
| Motivos de cambio (Gestión de cambios → Motivos) | CRUD de las razones predefinidas que se ofrecen al reprogramar (nombre único, descripción y estado). No están fijas en el código: el usuario las crea y edita; al elegir una, su descripción se propone como texto del cambio. El historial guarda el nombre del motivo tal como era, así que editar o eliminar un motivo no altera los cambios ya registrados. `ChangeReasonSeeder` carga seis motivos iniciales (solo los que faltan) |
| Usuarios (Gestión de usuarios → Usuarios) | CRUD de las **cuentas que entran al panel** (el modelo `User` sin tipo de personal; el personal operativo tiene su propio módulo). Listado con foto, nombre y correo, DNI, teléfono, **tipo de usuario** (perfil), un medidor de cuántos permisos tiene (o «Acceso total»), estado y fecha de actualización, con contadores arriba (usuarios, activos, administradores, sin perfil). Formulario: nombres, apellidos, DNI (8 dígitos, único), fecha de nacimiento (mayor de edad), dirección, correo (es el usuario de ingreso, único y en minúsculas), teléfono (opcional), contraseña (mín. 8; al editar, vacía = se conserva), estado y foto; **no lleva licencia** (el profesor la descartó porque son usuarios de la plataforma web) y el *tipo de usuario* sale de los perfiles. Una cuenta **inactiva** no puede iniciar sesión ni seguir con la sesión abierta. Protecciones: nadie se elimina a sí mismo ni cambia su propio perfil, estado o permisos; **no se puede eliminar, desactivar ni quitar el perfil al único administrador activo**; solo un administrador toca la cuenta de otro administrador o crea administradores. **La primera cuenta que se registra (`/register`) es la del administrador; las siguientes nacen sin perfil ni permisos** hasta que un administrador se los asigne |
| Perfiles y permisos (Gestión de usuarios → Perfiles y la llave de cada usuario) | Cada cuenta tiene un **perfil** (el «tipo de usuario»): un conjunto de permisos por defecto. Vienen **Administrador** (acceso total, bloqueado: no se edita ni se elimina), **Gestión vehicular**, **Control de personal**, **Programación y cambios** y **Solo consulta** (los tres últimos se pueden editar o eliminar). Un perfil con usuarios no se elimina. Los permisos se marcan en una **matriz** (no en tarjetas sueltas): una tabla por módulo con una fila por recurso y columnas Ver / Crear / Editar / Eliminar más las acciones propias (gestionar imágenes, ver el mapa de zonas, aprobar o rechazar vacaciones, finalizar recorridos, gestionar permisos), con casillas para marcar **una fila, una columna, un módulo entero o todo** («Marcar todo», «Solo lectura», «Quitar todo»), buscador de recursos, contador por módulo y barra fija para guardar. Marcar crear, editar o eliminar marca también *Ver* (sin el listado no se llega a esas pantallas). **Lo del perfil se hereda en vivo y a cada usuario se le puede personalizar**: en su pantalla de permisos se ve qué viene del perfil (azul), qué se le **añadió** (verde) y qué se le **quitó** (rojo punteado) y «Volver al perfil» deshace los ajustes; si luego se edita el perfil, el usuario lo hereda salvo lo que se le ajustó a propósito (al cambiar a un usuario de perfil, sus ajustes se descartan). El administrador aparece con todo marcado y bloqueado. **Quien no es administrador solo concede permisos que él mismo tiene** (los demás aparecen bloqueados y se conservan como estaban) y solo asigna perfiles que no excedan los suyos |

Los CRUD siguen el patrón del proyecto de referencia (listado con DataTables server-side, formularios cargados por AJAX y
confirmaciones con SweetAlert2), con un diseño propio: formularios en un panel lateral y tablas limpias; el tema está en
`public/css/rsu-theme.css`. Las rutas `admin/*` requieren sesión iniciada.

Convenciones:

- Los nombres de tablas siguen el diagrama de referencia (`brandmodels`, `vehicletypes`, `vehicleimages`, `usertypes`, ...).
- **Personal = `users` con un tipo de personal asignado** (`usertype_id`). Un usuario sin tipo es una cuenta de sistema
  (administrador) y no aparece en el listado de personal. `name` guarda los nombres y `lastname` los apellidos.
- **Acceso al panel**: solo las cuentas de sistema activas (sin tipo de personal). El personal operativo y las cuentas inactivas no pueden iniciar
  sesión en `/admin` (`EnsureUserIsAdministrator` y `Fortify::authenticateUsing`); la contraseña del personal sirve para `/marcacion`.
- **Permisos (Avance 07)**: el catálogo está en `App\Support\Permissions` (módulos → recursos → acciones; la clave de un permiso es `recurso.acción`,
  p. ej. `colors.view`, `vehicles.manage-images`, `users.manage`, con los mismos nombres que la guía del profesor) y **cada permiso está vinculado a
  las rutas que abre**: el middleware `permission` (`EnsureUserHasPermission`) mira el nombre de la ruta y rechaza con 403 (JSON o una página de
  «Acceso restringido») a quien no tiene ninguno de los permisos que la abren; una ruta del panel que el catálogo no conozca se rechaza (la prueba
  `PermissionCatalogTest` falla si se agrega una ruta `admin.*` sin permiso). Las rutas de apoyo de un formulario (validación en vivo, buscador de
  personal) se abren con el permiso de quien las usa. Cada permiso es también una habilidad del `Gate` (`@can('colors.view')`), con la que se filtra
  el menú lateral (clave `can` en `config/adminlte.php`), las tarjetas de la portada y los botones de los listados (`@routecan('admin.brands.create')`).
  Un administrador (`profiles.is_admin`) lo puede todo. Tablas: `profiles`, `profile_permissions` (permisos de cada perfil) y `user_permissions`
  (ajustes de un usuario sobre su perfil: `granted` = añadido o quitado); `users.profile_id` enlaza la cuenta con su perfil. Esta pantalla
  deja fuera lo que el proyecto aún no tiene: *Ubigeo* (solo se consulta desde Zonas) y *Mantenimientos* de la guía.
- Estados de vehículo: `1` disponible, `2` en mantenimiento, `0` inactivo.
- **Ubigeo y zonas**: `departments`, `provinces` y `districts` (códigos del INEI) y `zones` + `zonecoords` (vértices en orden).
  `UbigeoSeeder` carga los 25 departamentos y, completos, las provincias y distritos de Lambayeque; para otro departamento se
  agregan sus provincias y distritos en ese seeder. `ZoneSeeder` crea cinco zonas de referencia (Norte, Oeste, Centro, Este y
  Sur) dentro del límite oficial de José Leonardo Ortiz; son sectores **aproximados** del casco urbano, no el sectorizado
  oficial de la municipalidad, y se pueden editar o reemplazar desde el módulo de zonas.
- Zonas: `zones.area_km2` guarda el área que ve el usuario (puede haberla ajustado); `Zone::calculatedAreaKm2()` la calcula de las
  coordenadas y se usa como respaldo si llega vacía. La migración `add_area_to_zones_table` rellena las zonas que ya existían.
- Programación (`ProgrammingPlanner`): es el mismo cálculo para la programación individual, la masiva y la modificación de un día (devuelve también los problemas de cada persona para marcarlos bajo cada selector de la masiva, y los feriados se eligen uno a uno con `include_holidays[]`). Una
  persona solo puede salir en una programación por día (sea cual sea el turno); un vehículo, en una por turno; una zona, en una por
  turno y día (al programar un rango los días repetidos se omiten; al modificar un día es un error). Los días del rango salen de
  los días de la semana elegidos menos los feriados activos (salvo «Programar también en días feriados»). Las tablas son `holidays`, `changereasons`, `staffgroups` +
  `staffgroupassistants`, y `programmings` + `programmingassistants` + `programmingchanges` (historial: cada movimiento es creada, modificada, finalizada o revertida y guarda su origen individual o masivo; **cada cambio de turno, vehículo o personal es un registro propio** con su tipo, valor anterior y nuevo —con sus ids, para poder revertirlo— y motivo, y si vino de un cambio masivo apunta a su lote en `changebatches`). El estado de una programación es programado, reprogramado (tras un cambio) o finalizado. Los grupos son solo la
  plantilla: si se elimina uno, sus programaciones se conservan. La lista de feriados sale de `HolidaySource` (servicio Nager.Date, configurable en `config/services.php` con `HOLIDAYS_API_URL` y `HOLIDAYS_API_TIMEOUT`) y, si no responde, de `PeruHolidays` (lista del sistema).
- Cambios (`ProgrammingChanger`): arma cómo quedaría una programación con un cambio, la valida con `ProgrammingPlanner` (las mismas reglas que programar), la guarda registrando cada cambio y también revierte uno. Lo usan la modificación de un día (también la que se abre desde «Cambiar» en el dashboard), el cambio masivo y la eliminación de un cambio. El dashboard sale de `DashboardController` (presencia = `Attendance::presenceOn()`, la última marcación del día) y la gestión de cambios de `ChangeController`.
- Listado de programaciones: se arma en el navegador (DataTables recibe todas las filas del rango de fechas elegido) para que
  Excel, PDF e Imprimir saquen todo lo filtrado; la extensión Buttons está fijada en la 3.2.0 (`config/adminlte.php`) porque la
  4.x exige DataTables 3.
- Vacaciones: el año de una solicitud es el de su fecha de inicio; los días disponibles son 30 menos los aprobados de ese año.
- Asistencia: una entrada abierta (hace ≤ 16 h) hace que la siguiente marcación sea la salida; si no, es una entrada.
  Así se alterna aunque el turno de noche cruce la medianoche. Las ausencias no tienen tipo ni cuentan para la alternancia.
- Para la programación: `User::contractOn($fecha)` (¿tiene contrato activo?) y `User::hasAttendedOn($fecha)`
  (¿asistió ese día?).

Tras actualizar el código, aplicar los cambios de base de datos con `php artisan migrate` (la del Avance 07 crea los perfiles y deja como
**administradoras** a las cuentas de sistema que ya existían, para que nadie pierda su acceso; se puede repetir sin riesgo), y cargar el ubigeo y las zonas de
referencia con `php artisan db:seed --class=UbigeoSeeder` y `php artisan db:seed --class=ZoneSeeder`; los motivos de cambio iniciales
con `php artisan db:seed --class=ChangeReasonSeeder`. Los datos de ejemplo
(personal, contratos y solicitudes de vacaciones) se recargan con `php artisan db:seed --class=DemoDataSeeder`.

El mapa usa Leaflet y Leaflet.draw desde un CDN y los mosaicos de OpenStreetMap, así que necesita conexión a internet.

## Hoja de ruta

1. **Zonas y rutas**: rutas por zona con punto de partida y fin.
2. **Programación**: que el recorrido solo se inicie si el personal asistió (el dashboard ya dice qué zonas pueden iniciar y permite reemplazar
   al que faltó), y vehículos retén.
3. **API móvil** (`routes/api.php`, Laravel Sanctum) y **app móvil** con React Native + Expo: perfil de personal
   (asistencia, programación del día, recorrido, GPS, compactadas) y perfil ciudadano (horario y ubicación del
   camión por sector).
4. **Integraciones**: servicio de personal de la municipalidad (consulta por DNI) y biométrico.
