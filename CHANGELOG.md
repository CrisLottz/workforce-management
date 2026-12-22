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

## Before this changelog (03/2026 – 06/2026)

- **Employees:**
  - sign in and clock in or out with a photo and the browser's location;
  - admins add and remove their access.
- **Scheduler role** (#1): a weekly grid of shifts and days off per employee.
- **Role picker** (#2): one landing page for employee, scheduler and administrator.
- **Generic and bilingual** (#3): no references to a particular company or timezone, and a full English and Spanish interface.
