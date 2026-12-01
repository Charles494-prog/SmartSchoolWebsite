# Progress

Updated after each phase. Percentages are rough effort estimates.

| # | Phase | Status | Done |
|---|---|---|---|
| 0 | Explore + roadmap | Done | 100% |
| S | Security assessment (report) | Done | 100% |
| 15 | Installation website (separate repo) | Renamed + classroom-warm redesign live; real screenshots at the end | 75% |
| 1 | Rename, nav by office, logo fix, skeletons, error/connection foundation | Done | 100% |
| 2 | Names, identifier registry, country packs, setup wizard + Settings, index audit (2a–2e) | Done | 100% |
| 3 | Principal/Dean/Head roles, approval chain, Sign Mode | Done | 100% |
| 4 | Timetable on schedule templates, attendance rework | Done (per-subject sessions, QR + grace, advisory monitor, offline queue) | 100% |
| 5 | Gate visitor passes + logbook | Done (one-time hashed QR passes, scanner, logbook, printable pass) | 100% |
| 6 | Students hub, promotion, assign sections, ID print fix, scholarships, room reservations | Done | 100% |
| 7 | Finance ledger, immutable payments, discount policy | Done: append-only ledger (centavos, model guard + DB trigger, back-filled), reversals, admin adjustments, discount policy, family plan choice | 100% |
| 8 | Class cards overhaul | Done (sections + drag-drop, prerequisites, open/close windows, access codes, attempt rules, certificates, export/import with approval) | 100% |
| 9 | Dashboards, student home, announcements | Done (role dashboards with SVG charts, student/parent home, announcement expiry + scheduling + notify-on-publish, lightbox) | 100% |
| 10 | Backups, reliability, mobile API + Expo app | Done (encrypted backups + retention, health heartbeats, /api/v1 Sanctum, Expo skeleton not yet run) | 90% |
| 11 | Official forms (DepEd SF, CHED), custom templates | Forms engine, SF templates, source data + review flow built; more forms to map | 50% |
| 12 | Optional modules | Property, Alumni, bulk import, academic calendar, substitution, conferences, discipline, early warning, trash + undo, system health, EN/FIL, onboarding, sandbox done; remaining: clinic/library/bookstore/HR extensions, online payments 13.1/13.2, offline sync | 75% |
| 13 | Smart indexing, size tiers | Done (db_health snapshots, tiers, reversible archiving) | 100% |
| 14 | Final security hardening | | 0% |

**Overall: about 85%.** (Dec 1, 2026: 371/371 tests green; wizard has 20 parts in 5 chapters with preset file export/import.)

## Phase 1 checklist
- [x] Rename to E-School (one config file)
- [x] Logo upload fix
- [x] Security fixes F-01, F-03, F-04, F-05, F-06
- [x] Sidebar grouped by office (Student management, Teaching, Attendance, Gate, Finance, HR, Clinic & library)
- [x] Connection banner (checks the server every 30s)
- [x] Skeleton loading component
- [x] Throttled page says when to retry
- [x] Shared alert component (info/success/warning/error); existing toasts kept
- [x] English/Filipino translation files (lang/en, lang/fil) for the new messages; older screens move over as they are rebuilt
- [x] Double-submit protection on every POST form (one-time key + buttons locked while saving)
- [x] Offline draft queue for attendance: done in Phase 4 (grades follow with Phase 8)

## Phase 4 checklist
- [x] Timetable generator and print sheets read the grade's schedule template (periods and breaks)
- [x] Per-subject attendance sessions inside each class (checklist or QR), configurable grace period (Settings, default 10 min); late only after grace
- [x] QR scans attach to the open session; without a session, lateness counts from the scheduled start plus the school grace
- [x] Advisory monitor: an adviser's students, absences and lates per subject (read-only)
- [x] Offline draft queue (`resources/js/outbox.js`): attendance forms are kept on the device while the server is unreachable and resent when the connection check reports OK; one-time keys prevent double saves; drafts from another day are refused

## Phase 6 checklist
- [x] Students hub (`/students-hub`): counts that need attention (no section, no LRN, scholarships to review) and every student tool
- [x] Promotion stepper: years → dry-run preview per grade (students without a general average flagged) → sectioning → confirm
- [x] Assign sections: drag board gains tap-to-move (touch), search; N+1 on transferee tags removed; student choice unchanged
- [x] ID card print fix: fixed 2×5 grid per A4 page with cut lines, rows never split across pages, cards sorted by name
- [x] Scholarships: programs (CRUD, slots, window, linked discount), portal apply/withdraw, review with slot limit, notices, access logged
- [x] Room reservations: staff request, admin/registrar/principal approve, clashes with approved reservations and timetable classes refused

## Phase 8 checklist (class cards)
- [x] Sections (units/weeks) per class card, hideable; drag-and-drop order with keyboard move buttons (`course_sections`, `assignments.position`)
- [x] Prerequisites per post, optional lowest score, loop check (`item_prerequisites`)
- [x] Open/close windows; locked posts show only title and reason; enforced on submit, quiz start, attachment and page content
- [x] Access codes (stored encrypted), unlock is rate-limited
- [x] Quiz attempt rules: highest / last / first / average, wait time between attempts
- [x] Certificates of completion (PDF with QR), public verify page shows first name + last initial only, teacher can revoke (`certificates`)
- [x] Export card as JSON (no student data) saved to "My exports"; import goes to the department head / principal / dean for approval before it is applied (`card_packages`, `card_imports`)

## Phase 12 checklist (student support)
- [x] Teacher substitution: mark absent → free teachers per class meeting (same subject / department first) → assign, substitute notified, substitute can take that class's attendance that day
- [x] Parent-teacher conferences: teachers open back-to-back times, parents book/cancel for a child the teacher teaches (atomic claim), reminders 24 h before (hourly scheduler), 12-hour times
- [x] Discipline records: incidents + sanctions, guidance/admin/adviser only, narrative encrypted and kept out of the audit log, every view logged; parents/students see only resolved summaries
- [x] Module toggles `substitution`, `conferences`, `discipline`, readable through `School::allows()`

## Group 3 audit (Dec 1)
- Phase 3 (re-run wizard): partial. Wizard is admin-only and reads current settings (prefill), each Settings section save is logged; no "Run setup wizard again" entry in Settings → School setup, wizard part saves not logged per part.
- Phase 5 (presets): partial. Versioned export with checksum, size limit, strict validation, preview and apply exist; missing named server-side presets (list/rename/delete/download) and export scopes (staff, students).
- Phase 6 (schedule/break editor): partial. Session templates with breaks {name,start,end} and per-grade text overrides exist; missing duration-based ordered breaks, Recess/Lunch presets, live timeline, "Used by N levels", Reset/Duplicate.
- Phase 9 (log retention): partial. Level + retention settings and the nightly `eschool:prune` job exist; missing live row estimate, >10k/day warning and disabling retention when logging is off.
- Phase 10 (departments): partial. Department CRUD and head assignment via drag-and-drop chips; missing explanation, combobox heads, multi-head warning, subject auto mapping, "Needs a department".
- Phase 11 (divisions): partial. Multi-division install supported via School::divisions(); wording recommending one install per division and per-division settings scoping incomplete.
- Rate limits: setup draft save is throttled; attendance sheet save, class attendance save, wizard part save/finish/reset and preset cancel had no throttle.

## Group 3 implemented (Dec 1, worktree branch)
- Phase 9: live row estimate, >10k/day warning, retention disabled when logging is off (nightly `eschool:prune` already honors the setting).
- Phase 6: breaks stored as ordered {label, start_time, duration_minutes} (migration 2026_12_01_000100 backfills, old shape still read); schedule editor with New/Duplicate/Delete, Recess 20 / Lunch 60, live timeline + period list, overlap/outside-day validation, "Used by N levels" (all vs copy for one level); per-level inherit/override rows with Reset to schedule; disabled "Apply" explained.
- Phase 10: shared departments editor (wizard Roles part + Manage → Departments at /departments-manage): explanation, preset preview (added vs kept), add/rename/reorder (migration 2026_12_01_000200 sort_order)/remove with move-subjects, head combobox, multi-head warning, subject auto-mapping and "Needs a department".
- Phase 3: Settings → School setup → "Run setup wizard again" (admin only, server-checked, nothing reset); every non-section wizard part save logged (`setup_part_saved`).
- Phase 5: named server-side presets (migration 2026_12_01_000300 saved_presets): save/list/rename/download/load (via preview)/delete, limit 20. Still missing: export scopes (staff, students), passphrase encryption, per-section tick + conflict choices on import.
- Phase 11: wording via i18n, "what each division keeps separate". Still missing: real per-division settings keys (grading/forms are already per level).
- Throttles added: attendance sheet save, class attendance start/save, wizard part save/finish/reset, preset cancel, data settings, schedules, new editor endpoints.
