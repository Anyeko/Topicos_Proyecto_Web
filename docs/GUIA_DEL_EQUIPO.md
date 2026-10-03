# Sistema RSU · Guía rápida del equipo

Sistema web para gestionar el servicio de recolección de residuos sólidos de la Municipalidad Distrital de José Leonardo Ortiz (proyecto del curso, Avance 01).

---

## 1. ¿Qué hace hoy el sistema?

| Módulo | Para qué sirve |
|---|---|
| **Acceso** | Ingreso con correo y contraseña. Se puede mantener la sesión activa. |
| **Inicio** | Saludo, foto del palacio municipal y accesos directos a cada módulo. |
| **Colores** | Lista de colores de la flota. Se elige con una paleta y se guarda su código. |
| **Marcas** | Fabricantes de los vehículos, con su logo (opcional). |
| **Modelos** | Modelos de cada marca, con un código que no se puede repetir. |
| **Tipos de vehículo** | Clasificación: compactadora, volquete, camioneta, etc. |
| **Vehículos** | Datos de cada unidad (placa, año, capacidades, estado) y sus **fotos**. |
| **Personal** | Conductores y ayudantes: DNI, licencia, correo, foto y clave. |
| **Funciones** | Roles del personal. *Conductor* y *Ayudante* vienen de fábrica y no se pueden borrar. |
| **Turnos** | Horarios de trabajo (mañana, tarde, noche). |

En todos los módulos se puede **agregar, editar, eliminar, buscar y ordenar**.

### Reglas que el sistema ya controla
- La **placa** no se repite y debe tener el formato `XXXXXX`, `XX-XXXX` o `XXX-XXX`.
- El **año** del vehículo debe ser válido y el **código** del vehículo no se repite.
- El **código del modelo** es obligatorio y único.
- El **DNI** tiene 8 dígitos y no se repite; la **licencia** es obligatoria para conductores.
- No se puede eliminar algo que está en uso (por ejemplo, una marca que ya tiene modelos).
- Las fotos aceptan JPG, PNG o GIF, hasta 2 MB cada una.

---

## 2. Cómo se usa (en 3 ideas)

1. **Cada módulo tiene una lista** con buscador. Arriba a la derecha está el botón *Agregar…*.
2. **Los formularios se abren en un panel lateral** (a la derecha). Se llena, se pulsa *Guardar cambios* y la lista se actualiza sola.
3. **Las fotos de un vehículo** se manejan desde el botón de imágenes de su fila: se arrastran o se eligen, se marca la **foto principal con la estrella** y recién al pulsar *Guardar cambios* se aplican.

---

## 3. ¿Con qué está hecho?

| Herramienta | Para qué |
|---|---|
| **Laravel 12** (PHP) | Es el "cerebro": reglas, base de datos y pantallas. |
| **MySQL** (XAMPP) | Donde se guardan los datos. |
| **AdminLTE + Bootstrap** | La estructura del panel (menú, barra superior, tablas). |
| **DataTables** | Tablas con búsqueda, orden y paginación. |
| **SweetAlert2** | Los avisos y las confirmaciones. |
| **Jetstream** | Inicio de sesión y perfil. |

Los colores y el estilo propio están en `public/css/rsu-theme.css`.

---

## 4. ¿Dónde está cada cosa?

```
app/Http/Controllers/admin/   → la lógica de cada módulo (Vehículos, Marcas, etc.)
app/Models/                   → las tablas (Vehículo, Marca, Modelo…)
database/migrations/          → la estructura de las tablas
database/seeders/             → los datos de ejemplo
resources/views/admin/        → las pantallas (una carpeta por módulo)
public/css/rsu-theme.css      → el diseño
public/images/                → logo, escudo y foto del palacio municipal
tests/                        → pruebas automáticas
```

### ¿Dónde se guardan las imágenes?
- Las fotos que se suben desde el sistema quedan en `storage/app/public/` y su ruta se anota en la base de datos:
  - `vehicle_images/` → fotos de vehículos
  - `brand_logo/` → logos de marcas
  - `profile-photos/` → fotos del personal
- Esas carpetas se crean solas la primera vez que se sube una imagen.
- **Estas fotos no se suben a GitHub**: cada integrante tendrá las suyas.
- El logo, el escudo y la foto del palacio sí están en el repositorio (`public/images/`).

---

## 5. Iniciar el proyecto desde cero

### Antes de empezar, instalen
- **XAMPP** con PHP 8.2 o superior y MySQL.
- **Composer** (administrador de paquetes de PHP): https://getcomposer.org
- **Node.js** 20.19 o superior: https://nodejs.org
- **Git**: https://git-scm.com

### Paso a paso
Abran una terminal (CMD, PowerShell o Git Bash) y sigan en orden:

**1. Descargar el proyecto**
```bash
git clone https://github.com/Anyeko/Topicos_Proyecto_Web.git
cd Topicos_Proyecto_Web
```

**2. Instalar lo que necesita el proyecto**
```bash
composer install
npm install
```

**3. Crear su archivo de configuración**
```bash
copy .env.example .env
php artisan key:generate
```
*(En Git Bash el primer comando es `cp .env.example .env`.)*

Abran el archivo `.env` y en la línea `ADMIN_PASSWORD=` escriban la clave que quieran para entrar al sistema (por ejemplo `ADMIN_PASSWORD=MiClave2026`). El correo de acceso es `admin@rsu.test`.

**4. Encender MySQL y crear la base de datos**
- En el panel de XAMPP, pulsen **Start** en *MySQL*.
- Abran http://localhost/phpmyadmin, creen una base de datos llamada **`rsu_reciclaje`** y como cotejamiento elijan `utf8mb4_unicode_ci`.

**5. Crear las tablas y cargar datos de ejemplo**
```bash
php artisan migrate --seed
php artisan storage:link
npm run build
```

**6. Abrir el sistema**
```bash
php artisan serve
```
Entren a **http://localhost:8000/admin** con `admin@rsu.test` y la clave que pusieron en el paso 3.

### Los días siguientes (ya instalado)
1. Encender **MySQL** en XAMPP.
2. En la carpeta del proyecto: `php artisan serve`.
3. Abrir http://localhost:8000/admin.

---

## 6. Problemas frecuentes

| Qué ven | Qué hacer |
|---|---|
| Error *Vite manifest not found* en el login | Falta compilar los estilos: `npm install` y luego `npm run build`. |
| Error de conexión a la base de datos | MySQL está apagado: pulsen **Start** en XAMPP. Revisen también el nombre `rsu_reciclaje` en `.env`. |
| *419 Page expired* al iniciar sesión | Recarguen la página de login con `Ctrl + F5` y entren de nuevo. |
| Las imágenes no se ven | Ejecuten `php artisan storage:link`. |
| El puerto 8000 está ocupado | Usen otro: `php artisan serve --port=8001`. |
| Falta una tabla o columna después de actualizar | Ejecuten `php artisan migrate`. |
| Quieren volver a empezar con datos limpios | `php artisan migrate:fresh --seed` (**borra todos los datos** de su base local). |

---

## 7. Trabajar en equipo con Git

```bash
git pull                              # 1. traer lo último antes de empezar
# ... hacen sus cambios ...
git add .                             # 2. preparar los cambios
git commit -m "Qué se hizo"           # 3. guardarlos con un mensaje claro
git push                              # 4. subirlos al repositorio
```

Después de un `git pull`, si hubo cambios de otros compañeros, ejecuten también: `composer install`, `php artisan migrate` y `npm run build`.

> El archivo `.env` es personal y **no se sube** a GitHub. No compartan su clave por el grupo.

---

## 8. Qué falta por hacer

- **Zonas y rutas** (mapa con perímetros) y **programación** de recolección.
- **Contratos, vacaciones y asistencia del personal.** Hay una versión ya hecha guardada en el historial de Git (commit `08dbfef`) por si se quiere retomar.
- **Aplicación móvil** (React Native con Expo) que consuma la API del sistema.
