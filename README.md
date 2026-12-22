<div align="center">

# Workforce Management

**Clock-in with photo and GPS, weekly shift scheduling and attendance reports, in one self-hosted PHP app.**

English · [Español](README.es.md)

[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1+-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![SQLite](https://img.shields.io/badge/SQLite-3-003B57?style=for-the-badge&logo=sqlite&logoColor=white)](https://www.sqlite.org/)
![No dependencies](https://img.shields.io/badge/dependencies-none-2EA44F?style=for-the-badge)
![English and Spanish](https://img.shields.io/badge/i18n-EN%20%7C%20ES-0891B2?style=for-the-badge)
[![License: MIT](https://img.shields.io/badge/license-MIT-2EA44F?style=for-the-badge)](LICENSE)

[![CI](https://img.shields.io/github/actions/workflow/status/CrisLottz/workforce-management/ci.yml?branch=main&style=flat-square&label=CI)](https://github.com/CrisLottz/workforce-management/actions/workflows/ci.yml)
[![Last commit](https://img.shields.io/github/last-commit/CrisLottz/workforce-management?style=flat-square)](https://github.com/CrisLottz/workforce-management/commits/main)
[![Open issues](https://img.shields.io/github/issues/CrisLottz/workforce-management?style=flat-square)](https://github.com/CrisLottz/workforce-management/issues)
[![Stars](https://img.shields.io/github/stars/CrisLottz/workforce-management?style=flat-square)](https://github.com/CrisLottz/workforce-management/stargazers)

<img src="docs/images/admin-dashboard.png" alt="Admin dashboard: employee access, today's totals, filters and the daily summary of each employee's hours" width="900">

</div>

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

**Administrator**: creates and removes employee access, audits every punch with its photo and a map link, and exports the filtered records as CSV.

<img src="docs/images/admin-records.png" alt="Detailed records: each punch with its type, date, time, map link and photo" width="100%">

</td>
</tr>
</table>

Every screenshot uses fictitious people and placeholder photos.

## Features

- **Clock in and out with evidence.** A photo is required (JPEG, PNG or WebP, up to 5 MB). The location comes from the browser, and every record stores the timezone it was taken in.
- **Weekly shifts.** One grid per employee and week. Saving a day again updates it instead of adding a second shift.
- **Daily summary.** For each employee: first clock-in, last clock-out and the time worked, with filters by date, employee and record type.
- **CSV export** of the records that match the current filters.
- **English and Spanish.** The language comes from `?lang=`, then the session, then the browser's `Accept-Language`, then English.
- **Nothing to install but PHP.** There is no Composer, npm or build step. One SQLite file is the whole database, and the tables are created on the first request.

## Quick start

```bash
git clone https://github.com/CrisLottz/workforce-management.git
cd workforce-management
php -S localhost:8000
```

Open <http://localhost:8000> and choose a role. These accounts are created on the first request:

| Role | Sign in with | Password |
|---|---|---|
| Administrator | `admin` | `Admin123*` |
| Scheduler | `scheduler@example.com` | `password123` |
| Employee | `john@example.com` or `jane@example.com` | `password123` |

Change them before anyone else can reach the app.

> [!IMPORTANT]
> Set your timezone in `includes/config.php` (`APP_TIMEZONE`, an IANA name like `America/Mexico_City`) **before the first clock-in**. Records keep the timezone they were taken in, so changing it later mixes timezones.

### Running it on a server

- **Requirements:** PHP 8.1 or later with the `pdo_sqlite`, `fileinfo` and `mbstring` extensions, behind Apache or Nginx.
- **Writable folders:** the web server must be able to write to `data/` and `uploads/`; the app creates both.
- **HTTPS:** browsers share the location only over HTTPS (or on `localhost`), so clock-ins over plain HTTP have no coordinates.

> [!WARNING]
> `data/attendance.sqlite` (the whole database) and `uploads/` (the photos) sit inside the web root, and nothing stops the web server from serving them ([#7](https://github.com/CrisLottz/workforce-management/issues/7)). Until that is fixed, deny both folders in your server:
> - **Apache:** a `.htaccess` with `Require all denied` in `data/` and `uploads/`;
> - **Nginx:** `location ~ ^/(data|uploads)/ { deny all; }`.
>
> Admins then won't see the photo thumbnails, which load straight from `uploads/`.

## How it works

| Role | Page | Signs in against | Session key |
|---|---|---|---|
| Employee | `empleado.php` | `employees` | `employee_id` |
| Scheduler | `scheduler/` | `scheduler_users` | `scheduler_email` |
| Administrator | `admin/` | `admin_users` | `admin_user_id` |

Each role has its own session key, so one browser can be signed in as an administrator and as an employee in two tabs at once, and logging out of one leaves the other signed in.

```
index.php        role picker
empleado.php     employee panel
scheduler/       weekly schedules
admin/           dashboard, CSV export
includes/        config, database (schema and seed data), helpers, translations
assets/          stylesheet
data/, uploads/  database and photos, created on first use, not in git
```

**Why plain PHP and SQLite?** The target is cheap shared hosting (cPanel, a basic LAMP server), where a framework, Composer or a database server is often not an option. The trade-off is scale: SQLite suits a small team, not hundreds of employees punching at the same minute or several servers. Moving to MySQL or PostgreSQL means changing the PDO connection in `includes/db.php`.

## Security

What the code does:

- **Passwords:** hashed with `password_hash()` (bcrypt).
- **SQL:** every query that takes user input is a PDO prepared statement.
- **Output:** escaped with `htmlspecialchars` through the `e()` helper.
- **Sessions:** the cookie is `HttpOnly` and `SameSite=Lax`, and `Secure` over HTTPS. PHP refuses session IDs it didn't create, and signing in issues a new one. Signing out ends only that role.
- **Forms:** every form carries a per-session CSRF token, checked on the server before anything changes, and deletes are POST forms, never links.
- **Photo uploads:** checked by their real MIME type (`finfo`, not the browser's claim), limited to 5 MB, and saved under random names.

What it doesn't do yet: protect `data/` and `uploads/` (see above), login rate limiting, password rules and security headers such as a Content Security Policy. Treat it as an app for a trusted network, or harden it before exposing it to the internet.

## CSV export

```
GET /admin/export.php?date=YYYY-MM-DD&employee=<full name>&type=entrada|salida
```

All parameters are optional and match the dashboard's filters. It needs an administrator session. Columns: name, type, date, time, latitude, longitude, accuracy and timezone.

## Tests

```bash
php tests/smoke.php
```

The smoke test copies the app to a temporary folder, so it never reads or changes your own `data/` and `uploads/`. It serves the copy with PHP's built-in server and walks through each role with the seeded accounts. It fails on a broken step or on any PHP warning or notice. GitHub Actions runs it, together with `php -l` on every file, on PHP 8.1 and 8.4 for each pull request.

## License

[MIT](LICENSE)
