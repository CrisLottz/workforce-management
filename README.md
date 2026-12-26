<p align="center">
  <img src="docs/brand/workforce-management_logo_512.png" alt="The Workforce Management logo: a striped calendar of the week's shifts, with today in red" width="140">
</p>

<h1 align="center">Workforce Management</h1>

<p align="center">
  <b>Clock-in with photo and GPS, weekly shifts and attendance reports.</b><br>
  One self-hosted PHP app with a panel for each role:<br>
  employee, scheduler and administrator.
</p>

<p align="center">
  <a href="https://github.com/CrisLottz/workforce-management/actions/workflows/ci.yml"><img alt="Checks" src="https://img.shields.io/github/actions/workflow/status/CrisLottz/workforce-management/ci.yml?branch=main&label=checks&style=flat-square"></a>
  <a href="LICENSE"><img alt="License: MIT" src="https://img.shields.io/github/license/CrisLottz/workforce-management?label=license&style=flat-square&color=8C1D33"></a>
  <a href="https://www.php.net"><img alt="PHP: 8.1+" src="https://img.shields.io/badge/PHP-8.1%2B-8C1D33?style=flat-square"></a>
  <img alt="dependencies: none" src="https://img.shields.io/badge/dependencies-none-8C1D33?style=flat-square">
  <img alt="app in: English | Spanish" src="https://img.shields.io/badge/app%20in-English%20%7C%20Spanish-8C1D33?style=flat-square">
</p>

<p align="center">
  <a href="https://www.php.net"><img alt="PHP" src="https://img.shields.io/badge/PHP-2A2E35?style=for-the-badge&logo=php&logoColor=ECE7DC"></a>
  <a href="https://www.sqlite.org"><img alt="SQLite" src="https://img.shields.io/badge/SQLite-2A2E35?style=for-the-badge&logo=sqlite&logoColor=ECE7DC"></a>
  <img alt="JavaScript" src="https://img.shields.io/badge/JavaScript-2A2E35?style=for-the-badge&logo=javascript&logoColor=ECE7DC">
</p>

<p align="center">
  <a href="#quick-start">Quick start</a> ·
  <a href="#features">Features</a> ·
  <a href="#how-it-works">How it works</a> ·
  <a href="#security">Security</a> ·
  <a href="CHANGELOG.md">Changelog</a>
</p>

<p align="center">
  <b>English</b> · <a href="README.es.md">Español</a>
</p>

<p align="center">
  <img src="docs/images/admin-dashboard.png" alt="Admin dashboard: employee access, today's totals, filters and the daily summary of each employee's hours" width="900">
</p>

## Three roles, one app

<table>
<tr>
<td width="34%" valign="top">

**Employee**: signs in from the phone and clocks in or out with a photo and the browser's location. They see their shift for today, a warning if the shift started and they haven't clocked in, and their own punches of the day; coworkers' photos and locations are only for administrators.

<img src="docs/images/employee.png" alt="Employee panel on a phone: the clock, today's shift, current status and the clock-in form" width="100%">

</td>
<td valign="top">

**Scheduler**: assigns each employee's week, Sunday to Saturday, with start and end times or a day off.

<img src="docs/images/scheduler.png" alt="Scheduler panel: one employee's week with shift times and days off" width="100%">

**Administrator**: creates employee and scheduler accounts, removes their access (an employee's history stays, and adding the same email again brings it back), resets their passwords, audits every punch with its photo and a map link, and exports the filtered records as CSV.

<img src="docs/images/admin-records.png" alt="Detailed records: each punch with its type, date, time, map link and photo" width="100%">

</td>
</tr>
</table>

Every screenshot uses fictitious people and placeholder photos.

## Features

- **Clock in and out with evidence.** A photo is required (JPEG, PNG or WebP, up to 5 MB). The location comes from the browser, and every record stores the timezone it was taken in. Only the punch that comes next is offered and accepted (a clock-out while a shift is open, a clock-in otherwise), so a double click, a refresh or a second tab can't record a punch twice.
- **Weekly shifts.** One grid per employee and week. A working day needs a start and an end; an end before the start means the shift ends the next day, and no shift may last over 16 hours. A day left blank has no shift. The week is checked whole and saved whole, or not at all, and saving a day again updates it instead of adding a second shift.
- **Daily summary.** For each employee and day: the first clock-in, the last clock-out and the time worked. Each clock-in is paired with the next clock-out and the pairs are added, so breaks aren't counted. A shift belongs to the day it started, so a night shift is closed by the next morning's clock-out; a clock-out more than 16 hours later is taken as a missed punch. An open shift and a clock-out without a clock-in are flagged. *Average hours* is the average of those daily totals. The records can be filtered by date, employee, record type and whether they were made outside the allowed places.
- **Allowed places (optional).** Add the places where people may punch (coordinates and a radius) on the dashboard, and each new punch is compared with them. One made outside is saved and flagged with its distance from the nearest place; set `GEOFENCE_REFUSE` to refuse it instead. The result is stored with the punch, so moving or deleting a place later doesn't change earlier records.
- **CSV export** of every record that matches the current filters, written row by row so a long history doesn't fill the server's memory. On screen, the records are shown 50 per page.
- **English and Spanish.** The language comes from `?lang=`, then the session, then the browser's `Accept-Language`, then English.
- **Nothing to install but PHP.** There is no Composer, npm or build step. One SQLite file is the whole database. The tables are created on the first request, and an older database updates itself.

## Quick start

```bash
git clone https://github.com/CrisLottz/workforce-management.git
cd workforce-management
php -S localhost:8000 -t public   # add -d upload_max_filesize=5M -d post_max_size=6M for 5 MB photos
```

Open <http://localhost:8000/admin/>. A fresh install has no accounts, so the first visit asks you to create the administrator; do it right after installing, before anyone else can reach the app. From the dashboard, add your employees and scheduler accounts: each one gets a temporary password, shown once for you to hand over, and chooses their own at the first sign-in. Then open <http://localhost:8000> and choose a role.

> [!IMPORTANT]
> Set your timezone in `includes/config.php` (`APP_TIMEZONE`, an IANA name like `America/Mexico_City`) **before the first clock-in**. Records keep the timezone they were taken in, so changing it later mixes timezones.

### Running it on a server

- **Document root:** point the web server at `public/`, the only folder it should serve. The database (`data/`), the photos (`uploads/`) and the code (`includes/`) stay outside it. Photos reach the browser through `public/photo.php`, which shows each one only to an administrator or to the employee who took it.
  - **Nginx:** `root /path/to/workforce-management/public;`
  - **Apache:** `DocumentRoot /path/to/workforce-management/public`
  - **Shared hosting** where the document root can't change: put the contents of `public/` in `public_html/`, and `includes/` next to `public_html/`, one level up. The pages find `includes/` one level above themselves.
  - **If the project root is served anyway**, the `.htaccess` files make Apache refuse everything outside `public/` (it needs `AllowOverride AuthConfig` or `All`), and the app answers under `/public/`.
- **Requirements:** PHP 8.1 or later with the `pdo_sqlite`, `fileinfo` and `mbstring` extensions, behind Apache or Nginx.
- **Photo size:** photos can be up to 5 MB, but PHP's defaults allow 2 MB per file. Set `upload_max_filesize = 5M` and `post_max_size = 6M` in `php.ini` (Apache's `mod_php`, or `php -S`); hosts that run PHP-FPM read them from `public/.user.ini`, which ships with them. The panel shows the limit in effect, the smaller of the app's and PHP's, and explains a photo that is too large.
- **Writable folders:** the web server must be able to write to `data/` and `uploads/`; the app creates both.
- **HTTPS:** browsers share the location only over HTTPS (or on `localhost`), so clock-ins over plain HTTP have no coordinates.

> [!NOTE]
> **Upgrading an older install:** move your document root from the project folder to `public/`; `data/` and `uploads/` stay where they are. The database updates itself on the first request, keeping every record. Accounts still on a password the old README published (`Admin123*`, `password123`) must choose a new one at their next sign-in.

## How it works

| Role | Page | Signs in against | Session key |
|---|---|---|---|
| Employee | `empleado.php` | `employees` | `employee_id` |
| Scheduler | `scheduler/` | `scheduler_users` | `scheduler_id` |
| Administrator | `admin/` | `admin_users` | `admin_user_id` |

Each role has its own session key, so one browser can be signed in as an administrator and as an employee in two tabs at once, and logging out of one leaves the other signed in.

```
public/          the web root, the only folder the web server serves
  index.php      role picker
  empleado.php   employee panel
  photo.php      a punch photo, for an administrator or the employee who took it
  scheduler/     weekly schedules
  admin/         first-run setup, dashboard and accounts, CSV export
  password.php   choose a new password (each role's folder has its own)
  assets/        stylesheet and script
includes/        config, database (schema and its migrations), helpers, translations
data/, uploads/  database and photos, created on first use, outside the web root, not in git
tests/           smoke test and unit checks
```

**Why plain PHP and SQLite?** The target is cheap shared hosting (cPanel, a basic LAMP server), where a framework, Composer or a database server is often not an option. The trade-off is scale: SQLite suits a small team, not hundreds of employees punching at the same minute or several servers. Moving to MySQL or PostgreSQL means changing the PDO connection in `includes/db.php`.

## Security

What the code does:

- **Passwords:** hashed with `password_hash()` (bcrypt), at least 8 characters, and never one of the old published defaults. No account is seeded: the setup page creates the first administrator and then closes. The administrator never types anyone's password: new and reset accounts get a temporary one, shown once, that must be replaced at the first sign-in. Emails are compared without regard to case.
- **SQL:** every query that takes user input is a PDO prepared statement.
- **Output:** escaped with `htmlspecialchars` through the `e()` helper.
- **Sign-ins:** after 5 failed tries for one account, or 20 from one address, within 15 minutes, the form refuses further tries until the oldest leaves that window. Unknown accounts count too, and they get the same message and take as long as a wrong password, so neither reveals which accounts exist. The dashboard reports failed administrator sign-ins of the last 24 hours. Behind a reverse proxy every client shares the proxy's address, so raise `MAX_FAILURES_PER_IP` in `includes/functions.php` if that limit gets in the way.
- **Sessions:** the cookie is `HttpOnly` and `SameSite=Lax`, and `Secure` over HTTPS. PHP refuses session IDs it didn't create, and signing in issues a new one. Signing out ends only that role.
- **Forms:** every form carries a per-session CSRF token, checked on the server before anything changes, and deletes are POST forms, never links.
- **Private files:** the database, the photos and the code sit outside the web root, and each photo is shown only to an administrator or to the employee who took it.
- **CSV export:** a value that starts like a formula (`=`, `+`, `-`, `@`) gets a leading apostrophe, so a crafted name can't run in Excel or LibreOffice. Numbers such as negative longitudes are kept.
- **Photo uploads:** checked by their real MIME type (`finfo`, not the browser's claim), limited to 5 MB (or PHP's lower limit), and saved under random names.
- **Location:** latitude, longitude and accuracy must be numbers in range, or the punch is saved without a location and flagged *No location*; an accuracy worse than `POOR_ACCURACY_METERS` (100 m) is flagged *Approximate*. Set `REQUIRE_LOCATION` to `true` in `includes/config.php` to refuse punches without a location.
- **Allowed places:** the server measures the distance, not the browser. The location's accuracy counts in the employee's favour, but only up to `POOR_ACCURACY_METERS`, so a location that is kilometers off doesn't pass as being there. With `GEOFENCE_REFUSE` set to `true` in `includes/config.php`, a punch outside every place is refused (clock-outs too), and so is one without a location, or blocking it would skip the check.
- **Headers:** every response sends a Content Security Policy that runs scripts only from `assets/` (no inline scripts or `onclick` attributes) and allows no framing (`frame-ancestors 'none'`, plus `X-Frame-Options: DENY`), with `X-Content-Type-Options: nosniff` and `Referrer-Policy: same-origin`. They are set in `includes/security.php`. Add `Strict-Transport-Security` in your web server once the site is only served over HTTPS.
- **Errors:** only the app's own messages (a missing field, a refused photo) reach the page. Any other error, such as a database or disk failure, shows *Something went wrong* and is written to the server's error log with its details. Set `APP_DEBUG` to `true` in `includes/config.php` to see the details on the page while developing, never on a server others can reach.

> [!WARNING]
> **Photos and locations are evidence, not proof.** The browser reports the location, and extensions or developer tools can fake it; `capture="environment"` only suggests the camera, so an employee can upload an old picture. Use them to spot problems, not as the only check.

## CSV export

```
GET /admin/export.php?date=YYYY-MM-DD&employee=<employee id>&type=entrada|salida&area=outside
```

All parameters are optional and match the dashboard's filters. `employee` is the id the dashboard's employee filter puts in its link (`name:<full name>` for older punches that belong to no account). It needs an administrator session. Columns: name, type, date, time, latitude, longitude, accuracy, timezone, place, distance to it in meters and area. The place is the one the punch was in, or the nearest one, and the area is `inside`, `outside` or empty when nothing was checked. The type is `entrada` (clock-in) or `salida` (clock-out) in every language, so exports made in English and in Spanish can be combined; the same values work in the `type` parameter.

## Tests

```bash
php tests/unit.php    # pure helpers, no server
php tests/smoke.php   # the whole app on a fresh install
php tests/upgrade.php # an install made before the schema migrations
php tests/settings.php # includes/config.php changed from its defaults
```

The smoke test copies the app to a temporary folder, so it never reads or changes your own `data/` and `uploads/`. It serves the copy with PHP's built-in server and walks through each role with the seeded accounts. It fails on a broken step or on any PHP warning or notice. GitHub Actions runs all four, together with `php -l` on every file, on PHP 8.1 and 8.4 for each pull request.

## More projects

<table>
  <tr>
    <td width="33%" valign="top">
      <a href="https://github.com/CrisLottz/nexus-affiliate-gateway"><img src="https://raw.githubusercontent.com/CrisLottz/nexus-affiliate-gateway/main/docs/brand/nexus-affiliate-gateway_social_preview.jpg" alt="Nexus Affiliate Gateway"></a><br>
      <a href="https://github.com/CrisLottz/nexus-affiliate-gateway"><b>Nexus Affiliate Gateway</b></a><br>
      A personal link for every promoter, and a live ranking of the leads they bring.
    </td>
    <td width="33%" valign="top">
      <a href="https://github.com/CrisLottz/CoreAsset-InventoryManagement-web-client"><img src="https://raw.githubusercontent.com/CrisLottz/CoreAsset-InventoryManagement-web-client/main/docs/brand/coreasset_social_preview.jpg" alt="CoreAsset"></a><br>
      <a href="https://github.com/CrisLottz/CoreAsset-InventoryManagement-web-client"><b>CoreAsset</b></a><br>
      A white-label inventory: every asset, where it is and who has it.
    </td>
    <td width="33%" valign="top">
      <a href="https://github.com/CrisLottz/app-walkthrough-skill"><img src="https://raw.githubusercontent.com/CrisLottz/app-walkthrough-skill/main/docs/brand/app-walkthrough-skill_social_preview.jpg" alt="App Walkthrough Skill"></a><br>
      <a href="https://github.com/CrisLottz/app-walkthrough-skill"><b>App Walkthrough Skill</b></a><br>
      Your AI agent records a narrated demo video of your web app.
    </td>
  </tr>
</table>

## License

[MIT](LICENSE)
