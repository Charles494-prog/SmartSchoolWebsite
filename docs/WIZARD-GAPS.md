# Setup wizard vs. BRIEF Section 1: gap table

Status before this pass (Nov 30, 2026). "Wizard" = `SetupWizardController` steps; "Settings" = admin pages.
After = what this pass added. Shared partials live in `resources/views/setup/partials/`; Settings home for them is `/settings/school-setup/{section}`.

| Brief item | Before: wizard | Before: settings | After this pass |
|---|---|---|---|
| 1.1 School type | Partial: only public/private radio inside the Fees step | `school_type` radio in Settings > Tuition | New wizard step `type`: one division per install (Basic education or Tertiary) + public/private; collapsed "Advanced: more than one division" with public/private per division. Stored as `divisions` + `sector_{division}`, read via `School::divisions()/offers()/sector()/departments()`; older installs inferred from levels holding data. Public prompts (bookstore/finance/payroll) toggle modules. Levels step shows only that division's levels (hidden levels with students noted, never deleted). Legacy `school_type` kept in step. Partial `type` |
| 1.1 Tertiary: no default lunch block | n/a | SessionTemplate CRUD exists; not tied to type | Not changed (session templates owned by timetable work) |
| 1.2 Module toggles | Missing | Done: `/settings/modules` (`School::MODULES`, recommended per type) | New wizard step `modules`; Settings page and wizard share partial `modules` |
| 1.3 Session templates, break blocks, per-level assignment | Missing | Partial: `session-templates` CRUD + `SchoolDay` service | Not done in wizard (link only from review). Remaining |
| 1.4 Transmutation toggle + chart + editable table | Partial (grading-scale table in `subjects`) | Toggle `use_transmutation` only | Not touched: owned by the per-grade-level grading agent |
| 1.5 Activity log on/off, level, retention, sizing guidance | Missing | Done: `/settings/data` | New wizard step `data`; shares partial `data-retention` with Settings |
| 1.5 Async/queued logging | n/a | Unknown | Not changed. Remaining |
| 1.6 Backup retention slider with live disk estimate | Missing | Done: `/settings/data` slider | In wizard via shared partial |
| 1.6 Message retention | Missing | Done (select) | In wizard via shared partial |
| 1.6 Restore / download / verify backups | n/a | Done: `/backups` | Unchanged |
| 1.7 Role hierarchy tree | Missing | Missing | New partial `role-tree` (DepEd / CHED / custom preset titles), wizard step `roles` and Settings page `/settings/access` |
| 1.7 DepEd/CHED presets for departments | Missing | Partial: `departments` CRUD with kinds | Preset buttons create DepEd learning areas or CHED colleges (never delete) |
| 1.7 Drag-and-drop head assignment | Missing | Partial: `head_id` editable in departments CRUD | Drag a staff chip onto a department (plus a select fallback for keyboard / touch) |
| 1.7 Policy toggles (who assigns teachers, stack discounts, heads approve first) | Missing | Partial: heads_approve_first in Settings; discount stacking in Finance settings | Shared partial `policies`; new `teacher_assign_by` setting (stored; enforcement in class assignment is remaining) |
| 1.8 LAN-only student access by IP/subnet | Missing | Missing | New `student_lan_only` + `school_subnets` settings, enforced server-side by `LanOnlyAccess` middleware for students (and parents if chosen), incl. chat |
| 1.8 Google sign-in with allowed domains | Missing | Missing | Config only: on/off, client ID, encrypted secret, allowed domains, gated by `School::allows('google_signin')`. The OAuth sign-in flow is NOT built (remaining) |
| 1.8 Logo upload fix | Done | Done | Unchanged |
| 1.8 Superadmin notification preferences | Missing | Missing | `AdminAlerts` registry (event x channel, instant vs daily digest), minimal defaults, wired into the existing admin notifications (bookstore orders, payment proofs, paid fees), digest command scheduled daily |
| 1.9 School profile fields (ID, region, division, district, permit, head position, signatures) | Partial: name/address/head/phone/email/logo | Same | Shared partial `profile` with the missing fields + signature uploads (private disk) and "forms blocked by missing field" list (`SchoolProfile`) |
| 1.9 Official forms toggle in wizard | Missing | Done as modules `official_forms` / `custom_templates` | Covered by modules step |
| 1.10 Connectivity mode, three choices | Missing (only email step hidden by mode) | Done: Settings > How E-Skwela runs | New first wizard step `connect`; partial `connectivity` reused in Settings |
| 1.10 Test connection (DNS, HTTPS, public URL, inbound, clock drift, captive portal) | Missing | Missing | `ConnectionCheck` service + `POST /settings/connection-test` (JSON), suggests a mode |
| 1.11 Country pack choice | Missing | Done: `country-pack.apply` route | New wizard step `country`, partial `country` |
| 1.11 Identifier registry | Missing | Done: `identifier-types` CRUD | Linked from country step |
| 1.11 ID pattern builder `{YEAR}-{SEQ:5}` | Missing | Partial: free-text field in Settings | Partial `id-pattern` with token buttons, live preview, reset choice; used in wizard and Settings |
| Wizard: autosave, back/next, review | Back/next yes; save on Next only | n/a | Steps save on Next and autosave on field change (Alpine, `stay=1` fetch); new `review` step lists every step with status and edit links |

## Still remaining
- 1.3 session templates in the wizard (grid of levels, bulk apply, per-level break override; tertiary no breaks).
- 1.4 transmutation chart/table (owned by the grading-scale work).
- 1.5 queued/async audit logging.
- 1.7 enforcing `teacher_assign_by` where teachers are assigned to subjects; role tree on the installation website.
- 1.8 Google OAuth flow; LAN-only for Sanctum API tokens (web sessions are enforced).
- Division filtering still to apply in: subjects-step honor/grading group chips and grade-scale picker (other agent's area), session templates, forms catalogue (CHED starters), Settings > Tuition per division (Tuition still uses one `school_type`).
- Optional split of Basic education into Elementary / Secondary divisions.
- `Setting::DEFAULTS['backup_keep_days']` is 14; brief says 1 year (file owned by another agent).
