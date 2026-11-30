# E-School | E-Skwela: Roadmap (step 0)

Status: **plan only, waiting for approval.** No code changes have been made for this roadmap yet.

## 1. What already exists (findings from the repo)

| Area | Current state | Impact on the plan |
|---|---|---|
| Stack | Laravel 13, PHP 8.5, Blade + Tailwind v4 + Alpine, Vite, dompdf, bacon-qr. No Sanctum, no queue workers in use, PHPUnit tests. | Stay on this stack. Add `laravel/sanctum` for the mobile API, `phpoffice/phpspreadsheet` + `phpoffice/phpword` for forms/templates. No new framework. |
| Mode / flags | `App\Support\School` has `HOSTED`/`LAN` + a `BY_MODE` feature map. | Grows into the **capability registry** (1.10): three modes (`lan`, `lan_outbound`, `online`), features declare `none/outbound/inbound`. Same single entry point. |
| Roles | `Role` constants: admin, registrar, cashier, teacher, librarian, nurse, guidance, hr, guard, student, parent, bookstore. | Add principal, dean, head, auditor. Permissions move from hard-coded `role:` lists to a role→permission table with presets (keep `role:` middleware working during transition). |
| Names | `students`, `applications`, guardians already have `first/middle/last/suffix`. `users.name`, `employees`, some others use a single `name`. | Section 6 migration is smaller than expected: only users/staff/guardian-like tables need splitting + review screen. |
| Identifiers | `lrn` columns hard-coded on `students` and `applications`. | Identifier registry (1.11) with a `person_identifiers` table; LRN becomes PH-pack seed data. Old `lrn` columns are kept and back-filled, removed only in a later, explicit migration. |
| Timetable | `Timetable::PERIODS` and `Timetable::LUNCH = ['11:45','13:00']` constants; `sections/_grid.blade.php` draws "Lunch break". | Replaced by session templates + break blocks (1.3). These are the only hard-coded lunch references found. |
| Grading | `Grading`, `GradeScale`, per-level scale and passing score, custom grade components (uncommitted WIP in the working tree). | **Your uncommitted changes (custom grade components, level picker) must be finished/committed first** so phases don't build on a moving base. |
| Branding | "SmartSchool" appears in 25 files under app/resources/config. | One `config('eschool.name')` + `School::name()` already exists; route all strings through it. |
| Audit | `Auditable` trait writes synchronously to `audit_logs`. | Make it queued + level/retention aware; security events always logged (17). |
| Modules already present | Library, clinic visits, guidance records, bookstore, payroll, online payments (proof upload), awards, chat, quizzes. | Most "optional modules" are extensions + toggles, not greenfield. |

## 2. Conflicts and decisions to flag

1. **Size.** The brief is roughly 12-18 months of work for one developer. I will deliver it in the phases below and stop after each, per CLAUDE.md.
2. **Mobile app: React Native (Expo), not Rust.** Reasons: the app is forms/lists/QR/notifications over a REST API, which is exactly RN's strength; Expo gives iOS+Android+OTA updates from one codebase; your installed skills (expo-*, react-native-*, eas-*) cover it; Rust would only make sense for a native crypto/sync core, which this does not need. Rust stays an option later for the offline sync engine if profiling demands it.
3. **Installation website** lives in its own repo (`SmartSchoolInstallationWeb`, deployed on Vercel). It was renamed to E-School | E-Skwela and redesigned in the "classroom warm" style on 2026-11-30.
4. **Official forms need the real templates** in `docs/reference-forms/` before Phase 11 (list in section 5).
5. **Security assessment** (the OWASP request) is report-only, no fixes, and runs as its own deliverable `docs/SECURITY-ASSESSMENT.md` against the local dev env with demo accounts. I recommend running it **before Phase 1** so findings feed every phase.
6. **Sync (13)** waits for your confirmation of `docs/SYNC.md`.
7. Destructive steps (dropping `lrn`/`name` columns, rewriting IDs) are never done automatically; each will be a separate, confirmed migration.

## 3. Tertiary (college) model: units-based, configured by school heads

- **Hierarchy:** College > Department > Program > Curriculum (version per effectivity year) > Year level > Term.
- **Terms:** semester / trimester / quarter + optional summer/midyear, set per school.
- **Courses (subjects):** code, title, **lecture units, lab units, contact hours**, credited vs non-credited (e.g. NSTP, PE shown but excluded from GWA as configured), prerequisites / co-requisites, equivalencies for shiftees and transferees.
- **Curriculum builder** (program head / dean): drag courses into year/term, total units per term shown live, CMO reference field per program.
- **Load rules:** min/max units per term, overload approval by dean, prerequisite check at enlistment, blocked sections vs irregular enlistment.
- **Grading presets:** 1.00-5.00 (1.00 highest, 3.00 passing, 5.00 failed, INC/DRP/W codes with INC completion deadline), percentage, letter/4.0 GPA. **GWA weighted by units.** Latin honors thresholds configurable (e.g. summa/magna/cum laude cut-offs and "no grade below X").
- **Tuition per unit** (lecture vs lab rates) + misc fees in Billing.
- **Faculty load** in units/hours with limits (HR module).
- Ships as a **CHED preset** (editable); custom schools edit the same tables.

## 4. Phases (maps to Section 20, files/tables touched)

| # | Phase | Main files / tables |
|---|---|---|
| S | Security assessment (report only) | `docs/SECURITY-ASSESSMENT.md` |
| 1 | Rename to E-School, nav by office, logo upload fix, skeletons, base components, error/validation/connection foundation (11.1) | `config/eschool.php`, `Support/Nav.php`, `components/*`, `lang/en,fil`, `HealthController`, exception handler, `resources/js/net.js` |
| 2a | Names + identifier registry + country packs | migrations: `identifier_types`, `person_identifiers`, `id_patterns`, `country_packs`; split `users.name`; review screen; `database/packs/ph.json`, `generic.json` |
| 2b | Wizard + Settings rebuild (mode/capability registry, school type, modules, session templates, transmutation, logs, backups/retention, policies, role tree, notification prefs, school profile) | `SetupWizardController`, `AdminController@settings` share `partials/settings/*`; `session_templates`, `break_blocks`, `grade_level_sessions`, `transmutation_rows`, `notification_prefs`, `school_profile` keys in `settings` |
| 2c | Baseline index audit | migration of composite indexes, N+1 fixes |
| 3 | Principal/Dean/Head/Auditor, permissions table, departments & head assignment, grade approval chain, Sign Mode | `roles`, `permissions`, `role_user`, `departments`, `department_heads`; `GradeApprovalController`, `SignModeController` |
| 4 | Timetable on templates; per-subject attendance, advisory monitor, QR sessions + grace | `Timetable.php`, `attendance_sessions`, `attendance_records.session_id` |
| 5 | Gate: visitor passes + logbook | `visitor_passes` (token hash, used_at, expires_at), `GateController` |
| 6 | Students hub, promotion stepper, assign sections (student-choose, drag board), ID card print fix, scholarships, room reservation | `StudentController`, `AllocationController`, `scholarship_applications`, `room_bookings` |
| 7 | Finance: plan on first login, unified ledger, immutable entries + reversals, discount policy | `ledger_entries` (append-only, DB trigger/model guard), `Billing.php` |
| 8 | Class cards: sections/drag-drop, prerequisites, availability, access codes, quiz attempts, certificates, export/import + approvals | `course_sections`, `item_prerequisites`, `certificates`, `card_packages`, `card_imports` |
| 9 | Dashboards, student home, announcements expiry + lightbox | `DashboardController`, charts (no new heavy lib) |
| 10 | Backups/retention jobs, reliability audit, `/api/v1` + Sanctum, `docs/MOBILE_API.md`, Expo app skeleton in `mobile/` | scheduler, `backups` table, `routes/api.php` |
| 11 | Forms engine in three areas (see `docs/reference-forms/README.md`): **11a teacher clerical automation** (SF1, SF2, SF9, SF5, SF8, SF3, ECR) in the class card; **11b school reports** (SF4, SF6, SF7) in the Forms center; **11c student requests** (SF10, SF9 copy, certificates) through Document requests; then CHED starters and custom templates (12.1) | `form_definitions`, `form_versions`, `generated_forms`, `data_catalog`, `doc_templates` |
| 12 | Optional modules in the order of Section 20 | per module |
| 13 | Smart indexing, size tiers, archiving | `db_health`, scheduled jobs |
| 14 | Final security hardening + `docs/SECURITY.md` | |
| 15 | Installation website | `site/` |

Every phase: migrations on fresh DB + copy of current data, `php artisan test`, `pint --test`, `npm run build`, docs page in `docs/`, report, wait.

## 5. Forms to download into `docs/reference-forms/`

**DepEd (deped.gov.ph and LIS support page), latest versions, XLSX where available:**
- SF1 School Register (ES/JHS and SHS versions)
- SF2 Daily Attendance Report of Learners (ES/JHS and SHS)
- SF3 Books Issued and Returned
- SF4 Monthly Learner's Movement and Attendance
- SF5 Report on Promotion and Level of Proficiency (ES/JHS); SF5A and SF5B for SHS (end-of-semester / learner completion)
- SF6 Summarized Report on Promotion
- SF7 School Personnel Assignment List and Basic Profile
- SF8 Learner's Basic Health and Nutrition Report
- SF9 Report Card (Kinder, ES, JHS, SHS variants)
- SF10 Permanent Record (ES, JHS, SHS variants)
- The DepEd Orders that go with them (DO 8 s.2015 grading, and the current order on school forms) so I can verify header/logo rules.
- Optional: E-Class Record template.

**CHED / tertiary:** there are no universal CHED forms, so colleges use the **custom document templates** feature (12.1) with starter presets: Transcript of Records, Certificate of Registration, Certificate of Grades, Good Moral, Honorable Dismissal. Useful reference files, if your school has them (no single national template for TOR exists; these are the reports colleges actually file, please get your school's or regional office's current copies):
- Enrollment List (per term, submitted to the CHED regional office)
- Promotional Report / Report of Grades (per term)
- Application for Special Order (SO) + List of Candidates for Graduation / Graduates (private HEIs)
- HEMIS / Higher Education Data forms (Form A institutional profile, Form B programs/enrollment/graduates, Form E faculty) as used by your region
- Your school's own Transcript of Records, Certificate of Registration (COR), Certificate of Grades, Good Moral, Honorable Dismissal / Transfer Credential, and Diploma layouts (used as starter templates in the designer)
- The CMOs (policy standards) for the programs you offer, to seed curricula and unit counts.

## 6. Assumptions

- Product name in one place (`config/eschool.php`), "E-School | E-Skwela"; existing installs keep data.
- Existing installs default to Philippines pack, `lan` or `online` mode mapped from current `SMARTSCHOOL_MODE`.
- Money stored as decimal(12,2) today; new ledger uses integer minor units with a back-fill.
- Mobile: React Native + Expo, API-first; native client after the API phase.
- Example values in the brief (times, 75 passing, 10 minutes grace, 1-year retention) become defaults, not constants.
