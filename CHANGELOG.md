# Changelog

What changed in Workforce Management, newest first. The commits hold the detail.

Versions are `MAJOR.MINOR.PATCH`, tagged `vX.Y.Z` on `main`. The first version will be cut from **Unreleased** once these changes are tested together.

## Unreleased

- **Fresh installs work for every role** (PR #8, issue #4): the database now creates the `schedules` and `scheduler_users` tables, which the employee panel and the scheduler needed. Saving a day again updates its shift instead of adding a second one, and a default scheduler account is seeded.
- **README with screenshots** (PR #9, issue #5):
  - screenshots of each role, made with fictitious data;
  - a Spanish version in `README.es.md`;
  - statements that now match the code;
  - a warning about the web-exposed `data/` and `uploads/` folders (#7).
- **`LICENSE` file** (PR #9): the MIT license the badge already named.
- **CI** (issue #26): every pull request and push to `main` lints each PHP file and runs `tests/smoke.php` on PHP 8.1 and 8.4. The smoke test copies the app to a temporary folder, signs in as each role, clocks in, saves a shift and exports the CSV, and fails on any PHP warning or notice. It found the scheduler starting the session twice, which is fixed.
- **Deleting asks first in every language** (issue #12): in English, the apostrophe in *employee's* broke the confirmation's JavaScript, so *Delete* removed the employee without asking. The question now travels in an escaped `data-confirm` attribute, read by `assets/app.js`.
- **CSRF protection, and deletes only by POST** (issue #11): every form carries a per-session token, and `includes/functions.php` refuses any POST without it, so no form can forget it. Deleting an employee or a punch is a confirmed POST form that keeps the dashboard's filters, so a link, an `<img>` on another site or a prefetcher can no longer delete anything. A request larger than PHP's `post_max_size` gets its own message instead of the token error.
- **Safer sessions** (issue #18):
  - the session cookie is `HttpOnly` and `SameSite=Lax`, and `Secure` over HTTPS;
  - PHP's strict mode refuses session IDs it didn't create;
  - every sign-in gets a new session ID;
  - logging out of one role leaves the others signed in, as the README promised;
  - the session starts in one place, `config.php`.
- **Deleted accounts lose their open sessions** (issue #13): a session now keeps only the account's id, and every request loads the account from the database. An employee deleted while signed in is signed out at their next request and can't clock in any more; admin and scheduler sessions work the same way. Names shown in the panels come from the database too.
- **Employees see only their own punches** (issue #14): the employee panel listed every punch of the day, with each coworker's photo and a map link to where they were. It now shows *My Records Today*, the signed-in employee's own punches; everyone's records stay in the admin dashboard.
- **The web server serves only `public/`** (issue #7):
  - the pages and assets moved into `public/`; the database (`data/`), the photos (`uploads/`) and the code (`includes/`) stay outside it, so none of them can be downloaded;
  - photos reach the browser through `public/photo.php`, which shows each one only to an administrator or to the employee who took it;
  - `.htaccess` files make Apache refuse everything outside `public/` if the project root is served anyway;
  - the CSV export neutralises values that start like a formula, and `tests/unit.php` checks that;
  - **Upgrading:** point the document root at `public/`. `data/` and `uploads/` stay where they are, and the database doesn't change.
- **No default passwords, and accounts managed from the app** (issue #10):
  - a fresh install seeds no account: the first visit to the admin panel creates the administrator, and that setup page closes once one exists;
  - the administrator adds employees and scheduler accounts and resets their passwords, but never types anyone's password: each new or reset account gets a temporary one, shown once, that must be replaced at the first sign-in;
  - every role has a *Change password* page; passwords need 8 characters and can't be one of the old published defaults;
  - accounts still on `Admin123*` or `password123` from older versions must choose a new password at their next sign-in;
  - emails are stored in lower case and compared without regard to case.
- **Schema migrations:** `includes/db.php` applies numbered schema changes once each, tracked in SQLite's `user_version`, so old and new databases end up the same. `tests/upgrade.php` checks an install made before them keeps its data.
- **Password guessing is slowed down** (issue #21): after 5 failed sign-ins for one account, or 20 from one address, within 15 minutes, the three login forms and the password page refuse further tries until the oldest leaves the window. Unknown accounts count too and answer like a wrong password. Failures are kept for 30 days in a new `login_failures` table (migration 2), and the dashboard reports failed administrator sign-ins of the last 24 hours.
- **Punches and shifts belong to an employee, not to a name** (issue #20): records and schedules reference `employees.id` (migration 3 links the existing ones by name, and leaves unlinked a name that no account or two accounts have). Two employees with the same name no longer share records, shifts, photos or the summary; pickers add the email to tell them apart. Removing an employee's access now deactivates them: their history stays under their name, their shifts from today on are dropped, and adding the same email again reactivates them with their history. The dashboard filter and the CSV export take an employee id.
- **The daily summary adds up the day** (issue #15): one row per employee and day, pairing each clock-in with the next clock-out and adding the pairs, so a lunch break no longer hides the morning. A night shift belongs to the day it started and is closed by the next morning's clock-out (a gap over 16 hours is a missed punch). Open shifts and clock-outs without a clock-in are flagged, *Average hours* averages the daily totals, and daylight-saving nights count their real length.
- **Punches come in order, once** (issue #16): the employee panel offers only the punch that comes next, and the server accepts only that one, under a write lock, so clocking in twice, clocking out without a shift, a double click or a second tab can't add a wrong or duplicate punch. A clock-in older than 16 hours counts as a missed clock-out. After a punch the page redirects (a refresh repeats nothing), the button is disabled once the form is sent, and the status shows a night shift that started yesterday as still working.
- **Shifts are checked before they are saved** (issue #19): a working day needs a valid start and end, an end before the start is an overnight shift (up to 16 hours), and a day left blank has no shift instead of a shift with no times, which the employee saw as "5:00 PM - 5:00 PM" (migration 4 removes the ones already saved). The days must belong to the week shown and the employee must have access; one bad day refuses the whole week, which is saved in one transaction and followed by a redirect. An invalid `week_date` falls back to this week instead of 1970.
- **A photo that is too large says so** (issue #29): PHP's upload error is checked first and mapped to a clear message (too large, with the limit; cut off; missing; a server problem, which is also logged), instead of always "You must upload a valid photo". The panel shows the limit in effect, the smaller of the app's 5 MB and PHP's, and the browser refuses a larger file before sending it. `public/.user.ini` raises PHP's limits on PHP-FPM hosts, and the README gives the settings for the rest.
- **Location is checked and flagged** (issue #17): latitude, longitude and accuracy must be numbers in range, or the punch is saved without a location; the records show *No location*, the accuracy (± N m) and *Approximate* past `POOR_ACCURACY_METERS`. A new `REQUIRE_LOCATION` setting (off by default) refuses punches without a location, and the button waits for it. The panel's script moved to `assets/employee.js`, and the README says photos and locations are evidence, not proof. A geofence is proposed in #42.
- **Security headers** (issue #22): every response sends a Content Security Policy (scripts only from `assets/`, no framing, forms only to the app), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff` and `Referrer-Policy: same-origin`, from `includes/security.php`. The scheduler's inline script and `onchange` handlers moved to `assets/scheduler.js` and a `data-autosubmit` handler in `app.js`, so no page runs inline script.
- **The dashboard pages its records** (issue #23): *Detailed records* shows 50 per page, with the filters kept in the page links and after a delete; thumbnails load lazily; *Total filtered* is counted by SQL; and the CSV export streams rows instead of loading them all into memory.
- **Errors don't leak details** (issue #24): only the app's own messages, now a `UserFacingException`, are shown as they are. Any other error, such as a database or disk failure, shows a generic *Something went wrong* (with a 500 status when it stops the page) and its details go to the server's error log. A new `APP_DEBUG` setting (off by default) shows them on the page for development, and `display_errors` follows it.
- **A wider week grid in the scheduler** (issue #25): the seven day cards share one row on a desktop with the full 12-hour time visible, and wrap to fewer columns on narrower screens. The header badge is translated, and the scheduler's, portal's and employee panel's page styles moved into `assets/style.css`.
- **Labels read in the page's language** (issue #6): record types show as *Clock In* / *Clock Out* (*Entrada* / *Salida*) instead of `ENTRADA` / `SALIDA`, and counts agree in number ("1 record", "2 records"). Spanish strings that were left half in English (*DÍA OFF*, *Panel Scheduler*, *Acceso Scheduler*, *Login Administrador*) are translated, and the save button no longer shows 💾 twice. The CSV keeps `entrada` / `salida`.
- **Badges stay on one line** (issue #50): the two-word type labels (*Clock In*, *Clock Out*) no longer wrap inside the employee's table on a phone.
- **Allowed places** (issue #42): the administrator can add the places where people may punch, each with its coordinates and a radius, and every new punch is compared with them. A punch outside is saved and flagged with its distance from the nearest place, and the dashboard and the export can show only those. `GEOFENCE_REFUSE` in `includes/config.php` refuses them instead. The export has three new columns at the end: place, distance and area. Schema migration 5.
- **The daily summary pairs punches of the same second** (issue #53): it took the clock-out first and showed an open shift plus a clock-out without a clock-in.
- **README header**: the project's own logo, its badges and links to the main sections, in both languages.
- **New style for the logo and the social preview card** (PR #61): a Swiss poster in black, white and red.

## Before this changelog (03/2026 – 06/2026)

- **Employees:**
  - sign in and clock in or out with a photo and the browser's location;
  - admins add and remove their access.
- **Scheduler role** (#1): a weekly grid of shifts and days off per employee.
- **Role picker** (#2): one landing page for employee, scheduler and administrator.
- **Generic and bilingual** (#3): no references to a particular company or timezone, and a full English and Spanish interface.
