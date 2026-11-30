# Reliability audit (Phase 10)

Date: Nov 30, 2026. Scope: what keeps SmartSchool running and recoverable on one school server (LAN) or a hosted VPS.

## What runs on a schedule (`routes/console.php`)

| Job | When | What it does |
|---|---|---|
| `eschool:backup` (alias `school:backup`) | daily 1:00 AM | Database dump (mysqldump/mariadb-dump `--single-transaction`; SQLite `VACUUM INTO`, falling back to a file copy) plus every file on the `local` and `public` disks, in one AES-256 encrypted zip in `storage/app/private/backups`. A row in `backups` records status, size, SHA-256 and who started it. Keeps the newest `backup_keep_days` good backups (default 14); failed rows older than 30 days are removed. |
| `eschool:prune` (alias `school:prune`) | daily 2:00 AM | Retention: messages (`message_retention_days`, 365), routine audit rows `created/updated/deleted` (`audit_retention_days`, 730; security events are never pruned), read notifications (`notification_retention_days`, 90), visitor passes expired for `visitor_pass_retention_days` (30). |
| `heartbeat` | every minute | Writes the scheduler heartbeat and dispatches a tiny queued job that writes the queue heartbeat. |
| `close-section-choice` | every minute | Closes expired section-choice windows. |

All defaults live in `Setting::DEFAULTS`.

The archive password is derived from `APP_KEY` (`php artisan eschool:backup --password` prints it). It is never stored. **Losing `.env` means losing access to every backup**, so a copy of `.env` must be kept offline.

## `/health`

- `checks.database` and `checks.storage` (writable) → if either fails, `status: degraded` and HTTP 503.
- `info.backup_age_hours`, `info.scheduler_seconds_ago`, `info.queue_seconds_ago` with `warnings` (`backup_stale` beyond `backup_max_age_hours` (36), `scheduler_stale` beyond 3 min, `queue_stale` beyond 10 min). Warnings keep HTTP 200 so an uptime monitor does not report the site as down for a late backup, but a monitor can alert on a non-empty `warnings` array.
- Throttled 60/min, `Cache-Control: no-store`, no versions, paths or error text.

## Findings

1. **Backups did not include uploads** (photos, documents, payment proofs). Fixed: archives now include the `local` and `public` disks.
2. **Backups were not encrypted** and the list was built from the file system only. Fixed: AES-256 zip, `backups` table with checksum; download is admin-only, throttled, audited (`download` on `Backup`) and logged; delete asks for confirmation.
3. **No way to tell if cron or the queue worker had stopped.** Fixed with heartbeats in `/health`. With `QUEUE_CONNECTION=database`, emails and notifications silently pile up when no worker runs; `queue_stale` now shows it.
4. **SQLite `VACUUM INTO` fails inside an open transaction** (and on some locked files). The command now falls back to a file copy; in-memory databases (tests) get a SQL text dump.
5. **Read notifications and expired visitor passes grew forever.** Now pruned.
6. Backups stay on the same disk as the app. A disk failure loses both. Recommendation (not automated, needs outbound internet → `School::allows('online_backup')`): copy the newest archive off the machine (USB rotation on LAN, object storage when hosted).
7. Restores are manual. Recommendation: practise one restore per term on a spare machine: unzip with the password, load `database.sql` with `mysql DB < database.sql` (or put `database.sqlite` back), copy `uploads/local/*` to `storage/app/private` and `uploads/public/*` to `storage/app/public`.
8. Large uploads folders make the daily zip slow. If the archive grows past a few GB, run with `--no-uploads` daily and a full backup weekly.

## Operator checklist

- Cron: `* * * * * php /path/artisan schedule:run`.
- Queue worker under a supervisor (systemd/Supervisor): `php artisan queue:work --tries=3`.
- Monitor `/health` and alert on HTTP 503 or a non-empty `warnings`.
- Keep `.env` (APP_KEY) and one recent backup off the server.
