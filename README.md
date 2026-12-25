# SmartSchool

**SmartSchool** is a school management system for one school.

Laravel 13 + MySQL/MariaDB, Blade + Tailwind + Alpine (mobile-friendly).

## Install on Linux (one command)
```sh
curl -fsSL https://raw.githubusercontent.com/Charles494-prog/SmartSchoolWebsite/main/install.sh | bash
```
It installs what's needed, asks Offline (LAN) or Online, prepares the database and prints the address to open.
The mode chosen here (`SMARTSCHOOL_MODE` in `.env`) is the single source of truth, read through `App\Support\School`.

## Update to a new version
Your records, uploaded files, accounts and settings are kept. SmartSchool closes for about a minute while it updates.
A copy of the database is saved first in `storage/app/private/backups/before-update-<date>` (the newest 5 are kept).
If a step fails, the earlier version and the database are put back.

- **Linux:** run the same command again. Always use this command, not an `install.sh` you saved earlier:
  ```sh
  curl -fsSL https://raw.githubusercontent.com/Charles494-prog/SmartSchoolWebsite/main/install.sh | bash
  ```
- **Windows:** close SmartSchool, run the new `SmartSchool-Setup.exe`, choose the same folder, then open SmartSchool.
  The first opening updates the database. Keep the computer on until the SmartSchool window appears.

**It said "ready" but nothing changed (Linux):** an older `install.sh` was used. Run the command above.

**Power went out during an update:** Linux: run the command above again. Windows: open SmartSchool again. The half-done update is undone first.

**Put a backup back by hand** (this erases everything entered after that backup; ask your SmartSchool contact first):
```sh
cd ~/smartschool
php artisan down
cp database/database.sqlite database/before-restore.sqlite
cp storage/app/private/backups/before-update-<date>.sqlite database/database.sqlite
rm -f storage/app/private/backups/update-state.json
php artisan eschool:update
php artisan up
```
On Windows: close SmartSchool. In `C:\SmartSchool\app\database` rename `database.sqlite` to `before-restore.sqlite`. Copy the
`before-update-<date>.sqlite` file from `C:\SmartSchool\app\storage\app\private\backups` into that folder, rename the copy to `database.sqlite`. If there is an
`update-state.json` file in that `backups` folder, delete it. Then open SmartSchool.

The copy holds the database only. Uploaded files are not changed by an update.

## Start / stop
- Double-click **SmartSchool** on the Desktop, or run `./start-school.sh` (opens http://127.0.0.1:8000).
- `./stop-school.sh` to stop.

## Desktop icon
- **Linux (Offline/LAN install):** `install.sh` adds `~/.local/share/applications/smartschool.desktop` (app menu) and a copy on the Desktop
  (made executable and marked trusted with `gio` when available). It runs `smartschool-open.sh`, which calls `smartschool-start.sh`
  and opens http://127.0.0.1:8000. Icon: `public/images/smartschool-icon.png`, copied to `~/.local/share/icons/smartschool.png`.
  To remove: delete those two `.desktop` files and the icon.
- **Windows:** the installer (`installer/windows/SmartSchool.nsi`) creates Desktop and Start menu shortcuts to `SmartSchool.ps1`
  with `public/favicon.ico`; the uninstaller removes them. `SmartSchool.ps1` re-creates missing shortcuts on launch (WScript.Shell).

## Demo accounts (password `Demo12345`)
admin@school.test (password `Admin12345`), registrar@, cashier@, teacher@, parent@, student@, librarian@, nurse@, guidance@, hr@, guard@ — all `@school.test`.

## Modules
Online admission (documents, approval) · student profiles, guardians, emergency contacts, medical notes · sections, subjects, teachers, timetable (clash check) · DepEd gradebook (WW/PT/QA weights, transmutation, submit/approve lock) · SF9 report card, SF10 permanent record · honor roll & ranking · promotion & transfers · QR ID cards + QR/USB/camera check-in, daily & monthly attendance, absent/late parent alerts · fees, discounts/scholarships, installment plans, payments & official receipts, statements of account, overdue reminders · parent/student portal · announcements, calendar, messaging, notifications · library · assignments & submissions · clinic & guidance (restricted) · employees & payroll (SSS/PhilHealth/Pag-IBIG/tax estimates, payslips) · analytics dashboard · audit log (every change incl. scores) · daily backups (`php artisan school:backup`, scheduled 01:00) · privacy notice & data export (RA 10173).

## Developer
```
php artisan migrate:fresh --seed                      # empty school (admin only)
php artisan migrate:fresh --seed --seeder=DemoSeeder  # sample school
php artisan test
npm run build
```
Email goes to `storage/logs/laravel.log` until you set `MAIL_*` in `.env` (e.g. Gmail SMTP).
