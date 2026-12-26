<p align="center">
  <img src="docs/brand/workforce-management_logo_512.png" alt="El logo de Workforce Management: el calendario de turnos de la semana, a franjas, con el día de hoy en rojo" width="140">
</p>

<h1 align="center">Workforce Management</h1>

<p align="center">
  <b>Marcación con foto y GPS, horarios semanales y reportes de asistencia.</b><br>
  Una sola app PHP autoalojada, con un panel para cada rol:<br>
  empleado, encargado de horarios y administrador.
</p>

<p align="center">
  <a href="https://github.com/CrisLottz/workforce-management/actions/workflows/ci.yml"><img alt="Checks" src="https://img.shields.io/github/actions/workflow/status/CrisLottz/workforce-management/ci.yml?branch=main&label=checks&style=flat-square"></a>
  <a href="LICENSE"><img alt="License: MIT" src="https://img.shields.io/github/license/CrisLottz/workforce-management?label=licencia&style=flat-square&color=8C1D33"></a>
  <a href="https://www.php.net"><img alt="PHP: 8.1+" src="https://img.shields.io/badge/PHP-8.1%2B-8C1D33?style=flat-square"></a>
  <img alt="dependencias: ninguna" src="https://img.shields.io/badge/dependencias-ninguna-8C1D33?style=flat-square">
  <img alt="app en: inglés | español" src="https://img.shields.io/badge/app%20en-ingl%C3%A9s%20%7C%20espa%C3%B1ol-8C1D33?style=flat-square">
</p>

<p align="center">
  <a href="https://www.php.net"><img alt="PHP" src="https://img.shields.io/badge/PHP-2A2E35?style=for-the-badge&logo=php&logoColor=ECE7DC"></a>
  <a href="https://www.sqlite.org"><img alt="SQLite" src="https://img.shields.io/badge/SQLite-2A2E35?style=for-the-badge&logo=sqlite&logoColor=ECE7DC"></a>
  <img alt="JavaScript" src="https://img.shields.io/badge/JavaScript-2A2E35?style=for-the-badge&logo=javascript&logoColor=ECE7DC">
</p>

<p align="center">
  <a href="#inicio-rápido">Inicio rápido</a> ·
  <a href="#funciones">Funciones</a> ·
  <a href="#cómo-funciona">Cómo funciona</a> ·
  <a href="#seguridad">Seguridad</a> ·
  <a href="CHANGELOG.md">Changelog (en inglés)</a>
</p>

<p align="center">
  <a href="README.md">English</a> · <b>Español</b>
</p>

<p align="center">
  <img src="docs/images/admin-dashboard-es.png" alt="Panel de administración: accesos de empleados, totales del día, filtros y el resumen diario de horas de cada empleado" width="900">
</p>

## Tres roles, una app

<table>
<tr>
<td width="34%" valign="top">

**Empleado**: entra desde el celular y marca su entrada o salida con una foto y la ubicación del navegador. Ve su turno de hoy, un aviso si el turno ya empezó y no ha marcado entrada, y sus propias marcaciones del día; las fotos y ubicaciones de sus compañeros son solo para los administradores.

<img src="docs/images/employee-es.png" alt="Panel del empleado en un celular: el reloj, el turno de hoy, el estado actual y el formulario de marcación" width="100%">

</td>
<td valign="top">

**Planificador**: asigna la semana de cada empleado, de domingo a sábado, con hora de entrada y de salida o día libre.

<img src="docs/images/scheduler-es.png" alt="Panel del planificador: la semana de un empleado con sus horarios y días libres" width="100%">

**Administrador**: crea las cuentas de empleados y planificadores, les quita el acceso (el historial de un empleado se conserva, y agregar el mismo correo lo recupera), restablece sus contraseñas, audita cada marcación con su foto y un enlace al mapa, y exporta a CSV los registros filtrados.

<img src="docs/images/admin-records-es.png" alt="Registros detallados: cada marcación con su tipo, fecha, hora, enlace al mapa y foto" width="100%">

</td>
</tr>
</table>

Todas las capturas usan personas ficticias y fotos de relleno.

## Funciones

- **Entrada y salida con evidencia.** La foto es obligatoria (JPEG, PNG o WebP, hasta 5 MB). La ubicación la da el navegador, y cada registro guarda la zona horaria en que se tomó. Solo se ofrece y se acepta la marcación que toca (una salida mientras hay un turno abierto, una entrada si no), así que un doble clic, una recarga o una segunda pestaña no pueden registrarla dos veces.
- **Turnos semanales.** Una cuadrícula por empleado y semana. Un día laboral necesita hora de inicio y de fin; un fin anterior al inicio significa que el turno termina al día siguiente, y ningún turno puede durar más de 16 horas. Un día en blanco no tiene turno. La semana se revisa completa y se guarda completa, o no se guarda, y si se vuelve a guardar un día, se actualiza en vez de agregar un segundo turno.
- **Resumen diario.** Para cada empleado y día: la primera entrada, la última salida y el tiempo trabajado. Cada entrada se empareja con la salida siguiente y los pares se suman, así que los descansos no cuentan. Un turno pertenece al día en que empezó, así que un turno nocturno lo cierra la salida de la mañana siguiente; una salida más de 16 horas después se toma como una marcación olvidada. Se señalan los turnos abiertos y las salidas sin entrada. El *Promedio de horas* es el promedio de esos totales diarios. Los registros se pueden filtrar por fecha, empleado, tipo de registro y si se hicieron fuera de los lugares permitidos.
- **Lugares permitidos (opcional).** Agrega en el panel los lugares donde se puede marcar (coordenadas y un radio) y cada marcación nueva se compara con ellos. Una hecha fuera se guarda y se señala con su distancia al lugar más cercano; con `GEOFENCE_REFUSE` se rechaza. El resultado se guarda con la marcación, así que mover o eliminar un lugar después no cambia los registros anteriores.
- **Exportación CSV** de todos los registros que coinciden con los filtros, escrita fila por fila para que un historial largo no llene la memoria del servidor. En pantalla, los registros se muestran de 50 en 50.
- **Inglés y español.** El idioma sale de `?lang=`, luego de la sesión, luego del `Accept-Language` del navegador y, si no, inglés.
- **Solo hace falta PHP.** No hay Composer, npm ni paso de build. Un archivo SQLite es toda la base de datos. Las tablas se crean en la primera visita, y una base anterior se actualiza sola.

## Inicio rápido

```bash
git clone https://github.com/CrisLottz/workforce-management.git
cd workforce-management
php -S localhost:8000 -t public   # agrega -d upload_max_filesize=5M -d post_max_size=6M para fotos de 5 MB
```

Abre <http://localhost:8000/admin/>. Una instalación nueva no tiene cuentas, así que la primera visita te pide crear el administrador; hazlo justo después de instalar, antes de que otra persona pueda llegar a la app. Desde el panel, agrega a tus empleados y las cuentas de planificador: cada uno recibe una contraseña temporal, que se muestra una vez para que se la entregues, y elige la suya al iniciar sesión por primera vez. Luego abre <http://localhost:8000> y elige un rol.

> [!IMPORTANT]
> Configura tu zona horaria en `includes/config.php` (`APP_TIMEZONE`, un nombre IANA como `America/Mexico_City`) **antes de la primera marcación**. Cada registro conserva la zona horaria en que se tomó, así que cambiarla después mezcla zonas.

### En un servidor

- **Carpeta pública:** apunta el servidor web a `public/`, la única carpeta que debe servir. La base de datos (`data/`), las fotos (`uploads/`) y el código (`includes/`) quedan fuera. Las fotos llegan al navegador por `public/photo.php`, que muestra cada una solo a un administrador o al empleado que la tomó.
  - **Nginx:** `root /ruta/a/workforce-management/public;`
  - **Apache:** `DocumentRoot /ruta/a/workforce-management/public`
  - **Hosting compartido** donde no se puede cambiar la carpeta pública: pon el contenido de `public/` en `public_html/`, e `includes/` junto a `public_html/`, un nivel arriba. Las páginas buscan `includes/` un nivel por encima de ellas.
  - **Si de todos modos se sirve la raíz del proyecto**, los archivos `.htaccess` hacen que Apache rechace todo lo que está fuera de `public/` (necesita `AllowOverride AuthConfig` o `All`), y la app responde bajo `/public/`.
- **Requisitos:** PHP 8.1 o superior con las extensiones `pdo_sqlite`, `fileinfo` y `mbstring`, detrás de Apache o Nginx.
- **Tamaño de las fotos:** las fotos pueden pesar hasta 5 MB, pero PHP acepta por defecto 2 MB por archivo. Pon `upload_max_filesize = 5M` y `post_max_size = 6M` en `php.ini` (con `mod_php` de Apache, o con `php -S`); los servidores con PHP-FPM los leen de `public/.user.ini`, que ya los trae. El panel muestra el límite vigente, el menor entre el de la app y el de PHP, y explica cuando una foto pesa demasiado.
- **Carpetas con escritura:** el servidor web debe poder escribir en `data/` y `uploads/`; la app crea las dos.
- **HTTPS:** los navegadores solo comparten la ubicación por HTTPS (o en `localhost`), así que una marcación por HTTP simple queda sin coordenadas.

> [!NOTE]
> **Si ya la tenías instalada:** cambia la carpeta pública del servidor de la carpeta del proyecto a `public/`; `data/` y `uploads/` se quedan donde están. La base de datos se actualiza sola en la primera visita y conserva todos los registros. Las cuentas que todavía usen una contraseña que publicaba el README anterior (`Admin123*`, `password123`) deben elegir una nueva al iniciar sesión.

## Cómo funciona

| Rol | Página | Inicia sesión contra | Clave de sesión |
|---|---|---|---|
| Empleado | `empleado.php` | `employees` | `employee_id` |
| Planificador | `scheduler/` | `scheduler_users` | `scheduler_id` |
| Administrador | `admin/` | `admin_users` | `admin_user_id` |

Cada rol tiene su propia clave de sesión, así que un mismo navegador puede tener abierta la sesión de administrador y la de empleado en dos pestañas a la vez, y cerrar una deja abierta la otra.

```
public/          la carpeta pública, la única que sirve el servidor web
  index.php      selector de rol
  empleado.php   panel del empleado
  photo.php      la foto de una marcación, para un administrador o el empleado que la tomó
  scheduler/     horarios semanales
  admin/         configuración inicial, panel y cuentas, exportación CSV
  password.php   elegir una contraseña nueva (la carpeta de cada rol tiene la suya)
  assets/        hoja de estilos y script
includes/        configuración, base de datos (esquema y sus migraciones), funciones, traducciones
data/, uploads/  base de datos y fotos, creadas al primer uso, fuera de la carpeta pública y de git
tests/           prueba de humo y pruebas unitarias
```

**¿Por qué PHP simple y SQLite?** El objetivo es un hosting compartido barato (cPanel, un servidor LAMP básico), donde muchas veces no hay framework, Composer ni servidor de base de datos. El costo es la escala: SQLite sirve para un equipo pequeño, no para cientos de empleados marcando en el mismo minuto ni para varios servidores. Pasar a MySQL o PostgreSQL es cambiar la conexión PDO en `includes/db.php`.

## Seguridad

Lo que hace el código:

- **Contraseñas:** con hash de `password_hash()` (bcrypt), de al menos 8 caracteres, y nunca una de las antiguas contraseñas publicadas. No se crea ninguna cuenta de fábrica: la página de configuración crea el primer administrador y luego se cierra. El administrador nunca escribe la contraseña de nadie: las cuentas nuevas y restablecidas reciben una temporal, que se muestra una vez y debe cambiarse al iniciar sesión por primera vez. Los correos se comparan sin distinguir mayúsculas.
- **SQL:** toda consulta que recibe datos del usuario es una sentencia preparada de PDO.
- **Salida:** escapada con `htmlspecialchars` a través de la función `e()`.
- **Inicios de sesión:** tras 5 intentos fallidos para una cuenta, o 20 desde una dirección, en 15 minutos, el formulario rechaza más intentos hasta que el más antiguo sale de esa ventana. Las cuentas que no existen también cuentan, y reciben el mismo mensaje y tardan lo mismo que una contraseña incorrecta, así que nada revela qué cuentas existen. El panel informa de los intentos fallidos de entrar como administrador en las últimas 24 horas. Detrás de un proxy inverso todos los clientes comparten la dirección del proxy, así que sube `MAX_FAILURES_PER_IP` en `includes/functions.php` si ese límite estorba.
- **Sesiones:** la cookie es `HttpOnly` y `SameSite=Lax`, y `Secure` con HTTPS. PHP rechaza los ID de sesión que no creó él, e iniciar sesión emite uno nuevo. Cerrar sesión termina solo ese rol.
- **Formularios:** cada formulario lleva un token CSRF de la sesión, que el servidor revisa antes de cambiar nada, y los borrados son formularios POST, nunca enlaces.
- **Archivos privados:** la base de datos, las fotos y el código están fuera de la carpeta pública, y cada foto se muestra solo a un administrador o al empleado que la tomó.
- **Exportación CSV:** un valor que empieza como fórmula (`=`, `+`, `-`, `@`) lleva un apóstrofo delante, así que un nombre preparado no se ejecuta en Excel ni en LibreOffice. Los números, como las longitudes negativas, se conservan.
- **Fotos:** se revisa su tipo MIME real (`finfo`, no lo que dice el navegador), con límite de 5 MB (o el de PHP si es menor), y se guardan con nombres aleatorios.
- **Ubicación:** latitud, longitud y precisión deben ser números dentro de rango; si no, la marcación se guarda sin ubicación y se señala *Sin ubicación*. Una precisión peor que `POOR_ACCURACY_METERS` (100 m) se señala como *Aproximada*. Pon `REQUIRE_LOCATION` en `true` en `includes/config.php` para rechazar marcaciones sin ubicación.
- **Lugares permitidos:** la distancia la mide el servidor, no el navegador. La precisión de la ubicación cuenta a favor del empleado, pero solo hasta `POOR_ACCURACY_METERS`, así que una ubicación con kilómetros de error no pasa como si estuviera ahí. Con `GEOFENCE_REFUSE` en `true` en `includes/config.php`, se rechaza una marcación fuera de todos los lugares (también las salidas), y también una sin ubicación; si no, bastaría con bloquearla para evitar la revisión.
- **Encabezados:** cada respuesta envía una Content Security Policy que solo ejecuta scripts de `assets/` (ni scripts en línea ni atributos `onclick`) y no permite incrustar la app en marcos (`frame-ancestors 'none'`, más `X-Frame-Options: DENY`), junto con `X-Content-Type-Options: nosniff` y `Referrer-Policy: same-origin`. Se definen en `includes/security.php`. Agrega `Strict-Transport-Security` en tu servidor web cuando el sitio se sirva solo por HTTPS.
- **Errores:** a la página solo llegan los mensajes propios de la app (un campo vacío, una foto rechazada). Cualquier otro error, como una falla de la base de datos o del disco, muestra *Algo salió mal* y se escribe con sus detalles en el log de errores del servidor. Pon `APP_DEBUG` en `true` en `includes/config.php` para ver los detalles en la página mientras desarrollas, nunca en un servidor al que otros puedan llegar.

> [!WARNING]
> **Las fotos y las ubicaciones son evidencia, no prueba.** La ubicación la informa el navegador, y una extensión o las herramientas de desarrollo pueden falsearla; `capture="environment"` solo sugiere la cámara, así que un empleado puede subir una foto vieja. Úsalas para detectar problemas, no como único control.

## Exportación CSV

```
GET /admin/export.php?date=AAAA-MM-DD&employee=<id del empleado>&type=entrada|salida&area=outside
```

Todos los parámetros son opcionales y equivalen a los filtros del panel. `employee` es el id que el filtro de empleado del panel pone en su enlace (`name:<nombre completo>` para marcaciones antiguas que no pertenecen a ninguna cuenta). Requiere sesión de administrador. Columnas: nombre, tipo, fecha, hora, latitud, longitud, precisión, zona horaria, lugar, distancia a él en metros y área. El lugar es donde se hizo la marcación, o el más cercano, y el área es `inside` (dentro), `outside` (fuera) o vacía si no se revisó nada. El tipo es `entrada` o `salida` en todos los idiomas, así que se pueden combinar exportaciones hechas en inglés y en español; los mismos valores sirven en el parámetro `type`.

## Pruebas

```bash
php tests/unit.php    # funciones puras, sin servidor
php tests/smoke.php   # toda la app en una instalación nueva
php tests/upgrade.php # una instalación hecha antes de las migraciones del esquema
php tests/settings.php # includes/config.php con valores distintos a los de fábrica
```

La prueba de humo copia la app a una carpeta temporal, así que nunca lee ni cambia tus propios `data/` y `uploads/`. Sirve la copia con el servidor integrado de PHP y recorre cada rol con las cuentas de ejemplo. Falla si un paso se rompe o si PHP registra cualquier advertencia o aviso. GitHub Actions ejecuta las tres, junto con `php -l` en cada archivo, en PHP 8.1 y 8.4 en cada pull request.

## Más proyectos

<table>
  <tr>
    <td width="33%" valign="top">
      <a href="https://github.com/CrisLottz/nexus-affiliate-gateway"><img src="https://raw.githubusercontent.com/CrisLottz/nexus-affiliate-gateway/main/docs/brand/nexus-affiliate-gateway_social_preview.jpg" alt="Nexus Affiliate Gateway"></a><br>
      <a href="https://github.com/CrisLottz/nexus-affiliate-gateway"><b>Nexus Affiliate Gateway</b></a><br>
      Un enlace para cada promotor y un ranking en vivo de los leads que trae.
    </td>
    <td width="33%" valign="top">
      <a href="https://github.com/CrisLottz/CoreAsset-InventoryManagement-web-client"><img src="https://raw.githubusercontent.com/CrisLottz/CoreAsset-InventoryManagement-web-client/main/docs/brand/coreasset_social_preview.jpg" alt="CoreAsset"></a><br>
      <a href="https://github.com/CrisLottz/CoreAsset-InventoryManagement-web-client"><b>CoreAsset</b></a><br>
      Un inventario de marca blanca: cada activo, dónde está y quién lo tiene.
    </td>
    <td width="33%" valign="top">
      <a href="https://github.com/CrisLottz/app-walkthrough-skill"><img src="https://raw.githubusercontent.com/CrisLottz/app-walkthrough-skill/main/docs/brand/app-walkthrough-skill_social_preview.jpg" alt="App Walkthrough Skill"></a><br>
      <a href="https://github.com/CrisLottz/app-walkthrough-skill"><b>App Walkthrough Skill</b></a><br>
      Tu agente de IA graba un video demo narrado de tu app web.
    </td>
  </tr>
</table>

## Licencia

[MIT](LICENSE)
