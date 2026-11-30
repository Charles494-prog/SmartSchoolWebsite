

<pasted_content id="652c">
# E-School: Master Build Prompt for Claude Code

## 0. Context and working rules

You are working on an existing school management system (currently branded "SmartSchool", running locally at `127.0.0.1:8000`, deployed for FEU Roosevelt). It has a staff portal with these areas: Applications, Students, Classes & sections, Document requests, Enter LRNs, QR ID cards, Move up a grade (promotion), Assign sections (5-step wizard), Transfers, Grades, Class cards (classroom-style Stream / Classwork / People / Grades), Grade approvals, Honor roll, Timetable, Subjects, Daily attendance, QR scanner, Attendance report, Transactions and Online payments (finance), Announcements, Calendar, and a "View as Teacher" impersonation mode.

**Before writing any code:**
1. Explore the repo. Identify the framework, ORM, migration system, auth/role system, frontend stack, PDF generator, queue/scheduler, and test setup. Follow existing conventions. Do not introduce a new framework.
2. Write a short plan (`docs/ROADMAP.md`) mapping each section below to the files/tables you will touch. Flag anything that conflicts with the current architecture.
3. Work phase by phase (Section 20 gives the order). After each phase: run migrations on a fresh DB and on a copy of the existing data, run tests, and commit with a clear message. Never break existing data; every schema change needs a reversible migration with sensible defaults so existing installs keep working.
4. Everything configurable in the setup wizard must also be editable later in Settings (same UI components, no wizard-only logic).
5. Every module that is toggled off must disappear from navigation, search, dashboards, and routes (return 404, not a broken page).
6. Where I give examples (times, grade numbers, names), treat them as examples. Build the configurable mechanism, not the hard-coded values.

**UI standards for everything below:** modern, clean, consistent with the current visual style (indigo primary, rounded cards). Skeleton loading on every list/table/dashboard. Every entity gets its own dedicated, deep-linkable page (no modal-only workflows for primary entities). Large content (class cards, announcements, media) can be opened in a zoomed/fullscreen view. Mobile-responsive. Accessible (keyboard, contrast, labels).

---

## 1. Setup wizard (Superadmin first-run) and Settings

Rebuild the wizard as a multi-step flow with progress, back/next, autosave of each step, and a final review screen. Everything below is a step or sub-step.

### 1.1 School type
- Ask: **Basic education (private)**, **Public school**, or **Tertiary (college/university)**. Remove the old "offer up to college" option; this replaces it.
- **Tertiary:** the timetable does **not** assume a fixed 12:00-1:00 lunch break. Tertiary schedules are custom with many vacant gaps, so breaks are simply unscheduled gaps between classes. No default lunch block is created. Hierarchy uses College, Department, and Program (see 1.7).
- **Public school:** show extra prompts: "Does your school have a Bookstore?", "Keep the payments/finance features?", "Use auto payroll?". Each answer toggles the module on/off. (Private schools can still toggle these in the module step below.)

### 1.2 Module toggles
Tickable list (all optional, grouped, one-line description each): Bookstore and inventory, Payments/Finance, Auto payroll and HR, **Clinic**, **Library**, Gate/Visitor management, Room reservation, Certificates, Scholarships, Discipline and guidance, Parent-teacher conferences, Early-warning digest, Official school forms (Section 12), Custom document templates (Section 12.1), Online payments (Section 13.1). Off = module hidden everywhere (nav, search, dashboards, routes). Recommend sensible defaults based on school type.

### 1.3 Class schedule model (split sessions)
- Admin defines **session templates**, e.g. "Morning", "Afternoon", "Whole day". Each has: start of day, end of day (dismissal), period length, and one or more **break blocks** (name, start, end). Breaks are fully configurable, not a fixed 12-1.
- Admin assigns each **grade level** to a session template with an easy UI (a grid of grade levels with a dropdown/segmented control, plus "apply to selected" bulk action). Example: Grades 1, 3, 5, 7 = Morning (in at 7:00, break 10:00-11:00, dismissal 12:00 or 1:00); Grades 2, 4, 6 = Afternoon. Support a single whole-day schedule for schools that don't split.
- Allow per-grade overrides of break time without cloning the whole template.
- The Timetable module reads from this config: break blocks are rendered and cannot be scheduled over, dismissal ends the grid. Remove the hard-coded 12:00-1:00 everywhere (grep for it).
- For tertiary type: skip break blocks, allow arbitrary custom time slots per program/section.

### 1.4 Grading
- Toggle **Transmutation table** on/off. When on, show a visual explanation (small chart/table: raw grade/initial grade to transmuted grade) and an **editable table** of values with presets (e.g., DepEd default) and reset-to-default. Validate monotonic, gap-free ranges.
- Grade weight defaults (Written work / Performance tasks / Exams) stay configurable per subject group.

### 1.5 Activity logs
- Toggle on/off with guidance text: logs are good for audits but add DB writes and storage. Show a recommendation helper (e.g., "up to ~10,000 log rows/day: a modest CPU like Core i5 with SSD is fine; above that, use a dedicated DB server"). Verify and tune these numbers sensibly rather than treating mine as exact.
- Add retention setting and log levels (only critical actions vs. everything). Make logging async/queued so it never slows requests.

### 1.6 Data retention and backups
- Daily automatic SQL backup (scheduled job). Retention default **1 year**, auto-deleting older backups.
- A **slider** in the wizard and Settings: fewer backups (less disk, fewer recovery points) to more backups (more disk, better recovery). Show estimated disk use and number of restore points live as the slider moves.
- Same retention control for **messages** (default auto-delete after 1 year, configurable).
- Include a "Restore from backup" and "Download backup" UI for superadmin, and verify backups (checksum / test restore command).

### 1.7 Roles, hierarchy, and policy
- Show a **flowchart/tree** of roles in the wizard and on the installation website: Superadmin (top) > Principal / Dean > Heads (head teachers / department heads) > Teachers > Other school staff (registrar, finance, HR, guard, clinic, librarian, etc.) > Students and Parents.
- Hierarchy structure is configurable by school level. Research what DepEd (K-12: principal, head teachers/master teachers per department) and CHED (college: dean, department chair/program head) use, and ship those as presets that the admin can edit.
- **Dynamic head assignment:** drag-and-drop UI to assign heads (e.g., "Ms. Dela Cruz = Head of Information Technology"). Heads are per department/subject area/program, assignable and re-assignable any time.
- Policy toggles: who may assign teachers to subjects (Heads, Principal/Dean only, or Superadmin only); whether multiple discounts may be stacked; whether heads must approve grades before the principal/dean is notified (default on).

### 1.8 Other wizard items
- **LAN-only student access (see also 1.10):** option to let students keep accounts that only work from the school network (restrict by IP/subnet, configurable). Same applies to messages.
- Optional **Google sign-in** (OAuth) with admin-configurable allowed domains; keep email/password working.
- **Logo upload bug:** fix the failing logo upload (validate type/size, correct storage disk, public path, clear error messages, preview before save).
- **Superadmin notification preferences:** currently every action notifies the superadmin. Add a notification settings page (per event type, per channel, digest vs. instant) with sensible defaults and migrate existing behavior to a minimal default set.
- Payment-plan setup is NOT done here by the admin (see Section 7), but the **policy** (stackable discounts, etc.) is.

### 1.9 School profile and official-forms setup
This step gathers the identity data that official forms and documents need, so it is entered once and reused everywhere (forms, ID cards, certificates, report headers).
- **School profile fields:** School ID (DepEd 6-digit ID; for tertiary, the CHED institution code), School name, Region, Division, District, full address, contact number and email, school head (name and position), school type (public/private/other, plus private school permit or recognition number), levels offered (Kindergarten, Elementary, Junior High, Senior High with tracks/strands, tertiary programs), curriculum/grading scheme, school year start, official school logo, and **signature images** for the school head, registrar and advisers (stored securely, used only on generated forms). Treat this list as a starting point: after reading the downloaded templates in `docs/reference-forms/`, add every header field the templates require.
- Validate formats (e.g., 6-digit School ID) and show which forms are blocked because a required profile field is missing, with a link to fix it.
- **Official forms toggle:** ask "Does your school need to generate official forms?" (see Section 12). If yes, pick which forms to enable and, for each, auto-generate or on-demand only. Also ask "Allow staff to create custom document templates?" (Section 12.1). Everything is editable later in Settings. Schools that do not need this see none of it.

### 1.10 Connectivity and deployment mode

One early wizard question decides which internet-dependent features are available, so staff are not asked about things that cannot work. Keep it to one screen with three big choices and plain wording ("Wi-Fi" only means a local network; what matters is whether the server can reach the internet and whether the internet can reach the server).

1. **LAN only (no internet):** everything works inside the school network. Internet-dependent features are hidden or marked "needs internet", not broken.
2. **LAN with internet access (outbound only):** the server can call out (APIs, email, SMS, Google sign-in, update checks, online backup, sending webhooks) but is not reachable from outside.
3. **Online / publicly reachable:** hosted online or exposed through a domain, so providers can call the system (inbound webhooks) and parents/students can use it from home and the mobile app.

- **Automatic check:** a "Test connection" button verifies outbound internet (DNS plus an HTTPS request), whether a public address/domain is configured, and whether an inbound test request actually reaches the server. Pre-select the detected mode and let the superadmin override it. Re-run the check later from Settings and on the System health page, and warn if the real situation no longer matches the chosen mode.
- **Capability gating:** every feature declares its network requirement (`none`, `outbound`, `inbound`) in one registry, and the app enables, hides, or explains features from that registry plus the chosen mode. Do not scatter `if (online)` checks through the code. Examples: needs `outbound`: Google sign-in, email/SMS, outbound webhooks, online backup copy, update checks, gateway API calls. Needs `inbound`: provider webhooks, parent/student access from home, mobile app, online sync target. Needs `none`: attendance, grades, timetable, gate passes, forms, local backups.
- **Once the superadmin confirms internet access, they are not asked about each internet feature again**: all `outbound` features simply become available, and they are only prompted for the specific credentials each one needs (e.g., SMS provider key).
- **LAN schools that still want inbound webhooks or API access.** Offer, in order of recommendation, and explain each in plain language, without ever opening ports or changing the router/firewall automatically:
  1. **Polling/reconciliation (no inbound needed):** the server periodically asks the payment provider's API for new payments and reconciles them into the ledger. This needs only outbound access and works for most LAN schools. Show the "last checked" time and a manual "Check now" button.
  2. **Secure tunnel/reverse proxy:** guide the IT person through exposing only the webhook endpoint (for example via a tunnel service or a reverse proxy), with a checklist and an inbound test. Only the webhook path is exposed, never the whole app.
  3. **Online relay/hybrid:** if the school also runs the online copy, the online side receives webhooks and syncs them down to the LAN server (ties into the offline-first sync design).
  Clearly warn about the security implications of exposing anything to the internet, and keep the webhook rules in Section 13.1 as the baseline.
- **API access for external systems** (separate from webhooks): optional, off by default, with scoped, revocable API tokens managed in the website, IP allowlist, rate limits, and audit logging; available in LAN mode for other systems on the same network.
- Changing the mode later never deletes data or settings; features that become unavailable are paused and resumed with their configuration intact.

### 1.11 Country and regional setup (Philippines or custom)

The wizard asks early: **"Is your school based in the Philippines (use DepEd/CHED conventions), or somewhere else / custom?"** This single choice loads a **country pack** (same mechanism as Section 13.2: data presets that are fully editable afterwards, never hard-coded behavior). Existing installs default to the Philippines pack so nothing changes for them.

- **Philippines pack (DepEd/CHED):** LRN (12-digit Learner Reference Number) as the national learner ID, DepEd School ID format, grade levels Kindergarten to Grade 12, quarter-based grading with the optional transmutation table (1.4), DepEd and CHED hierarchy presets (1.7), the official forms of Section 12, PH address hierarchy (region, province, city/municipality, barangay), PH phone format, peso currency and the payment presets of 13.2.
- **Custom / other country:** the admin configures the same things by hand (or starts from a generic pack): level names and structure (e.g., Year 7 to Year 13, Primary 1 to Secondary 6, Kindergarten optional), term structure (semesters, trimesters, quarters), grading scale (percentage, letter grades, GPA, pass/fail, or custom bands, with the transmutation table off), address and phone formats, date/number formats, currency, language, and hierarchy titles (head teacher, headmaster, principal, dean, etc.).

**Configurable identifiers (replaces any hard-coded LRN or ID logic):**
- Build an **identifier registry**: an admin-defined list of identifiers a person can have. Each identifier has a label (e.g., "LRN", "National Student ID", "Passport No."), applies to students, staff, or guardians, whether it is required, when it is needed (at application, enrollment, or before forms), validation rule (length, digits only, regex pattern, optional checksum type from a small fixed list), uniqueness scope (system-wide or per school year), and whether it may be shown on ID cards, forms, and the data catalog. The Philippines pack seeds LRN with its 12-digit rule; other countries define their own or have none.
- **School-assigned IDs (student number, employee number):** an admin-defined **pattern builder** for auto-generated IDs, such as `{YEAR}-{SEQ:5}` (the current "2026-00041" style), with tokens for enrollment year, level, campus, and a zero-padded sequence; choose sequence resets (never, per year, per level), reserve/skip numbers, and guarantee uniqueness and no reuse even after deletion or transfer. Changing the pattern affects only new IDs; existing IDs are never rewritten without an explicit, logged bulk action. Staff can also assign IDs manually where the school wants to.
- Rename "Enter LRNs" to a generic **"Enter learner IDs"** workflow driven by the registry (bulk entry/import, validation, duplicate detection, missing-ID report), and show only identifiers that are enabled. QR ID cards encode an opaque token (Section 17), and show whichever identifiers the school chooses to print.
- All forms, the importer, the data catalog (12.1), search, the Applications form, transfer records, and ID cards read identifiers from the registry; no code may refer to "LRN" directly except the Philippines pack's seed data and the DepEd form field mappings.

**What this controls elsewhere:**
- **Official forms (Section 12):** the DepEd SF forms are only offered when the Philippines pack is selected (or if the admin imports them manually). Other countries use the custom document template designer (12.1) and the document types they define, so a school anywhere can produce its own report cards and transcripts.
- **Grading, honor roll, promotion rules** (e.g., the 75 passing mark, honors thresholds), school-year/term structure, and attendance rules come from the pack and are all editable.
- **Names (Section 6):** structured fields and name formats are universal; the pack only supplies defaults (e.g., whether a middle name is typical, name order).
- Switching packs later never deletes data. Show what would change and require confirmation; identifiers and levels already in use keep working.
- Tests: Philippines pack end to end; a custom pack with different level names, a different ID pattern, a different grading scale, no national ID, and no DepEd forms, verifying that the UI contains no stray DepEd/Philippines wording outside the PH pack.

---

## 2. New roles and approval chain

- Add **Principal** and **Dean** accounts (and Head roles) so they never need the superadmin login. Role permissions are editable but ship with sensible defaults.
- Also add optional role templates, created only when the matching module is on: **Registrar**, **Finance/Cashier**, **HR**, **Guard**, **Clinic nurse**, **Librarian**, **Guidance counselor**, and a read-only **Auditor** (views and exports reports and logs for COA/accreditation, cannot change anything).
- **Grade approval chain:** teacher submits, then Head approves, then Principal/Dean is notified and gives final approval. Rejections return to the teacher with a comment. Full audit trail.
- **Sign Mode** (Principal / Heads / Dean): a distraction-free fullscreen view with all chrome removed that aggregates everything awaiting their permission (grade approvals, class card import/export requests, document requests, leave, etc.) in one simplified queue. Big approve/reject actions, keyboard shortcuts, bulk approve, and a progress counter. Entry via a prominent button on their dashboard.
- Heads can assign teachers to subjects (if policy allows, see 1.7).

---

## 3. Attendance (rework)

- **Per-subject attendance** replaces the idea of advisory-class attendance. Teachers take attendance per class session/subject.
- **Advisory attendance** becomes a **monitoring view** for the adviser: their advisory students' attendance across all subjects (heatmap or table by student/subject/date, absence/late patterns, flagged students). Read-only; no taking attendance there.
- **Remove "Scan QR in my class"** from the sidebar. Instead, inside **Class cards**, put **Take attendance** with two modes: manual check, or **QR session** (teacher starts a session; students scan/are scanned).
- **Grace period:** when starting a session the teacher (or admin default) sets a grace window (e.g., 10 minutes) so a teacher who starts at exactly the class start time doesn't make students "late". Lateness is measured from session start + grace. Configurable default in settings, overridable per session.
- Keep the monthly attendance report (currently renders an empty table when there is no data; add a proper empty state and fix it to show students and P/L/A/E counts). Add per-subject and per-student drill-downs and print.

---

## 4. Gate: One-Time Visitor Pass (Guard account)

Add a **Guard** role with a dedicated simple UI (large buttons, works on a tablet).

**Flow:**
1. An outsider arrives; the guard asks for their government ID and holds it.
2. Guard taps **Make One-Time Visitor Pass**.
3. Guard enters: visitor name (as on ID), purpose, person/office to visit, and must tick a required checkbox: *"I have seen the ID and the face matches the person."*
4. System generates a pass with a unique single-use QR code. Guard can **print** it or send the **soft copy** (image/PDF link, e.g., via QR/share link/email/SMS) to the visitor.
5. Guard taps/scans the pass QR to register **IN**. Time is recorded.
6. When the visitor leaves and the guard returns the ID, guard scans/taps **OUT**. Time is recorded and the QR is **invalidated permanently** (strictly one time; reuse shows a clear "already used" screen).
7. Passes also expire automatically after a configurable window (e.g., end of day) if never used.

**Visitor Logbook:** a table of all visits (name, purpose, host, time in, time out, guard, status). Filters: by day, date range, time range, purpose, status (inside now / completed / expired), plus search and CSV/PDF export, so guards can answer admin requests quickly. Records are immutable (no delete). Show a live "currently inside" count.

---

## 5. Class cards (LMS) overhaul

Currently the class card has Stream / Classwork / People / Grades tabs and a "Create" button. Extend it into a Moodle-style course system.

- **Fullscreenable** and every item (card, assignment, quiz, material, announcement) has its own dedicated URL/page.
- **Structure:** teacher-defined, drag-and-drop hierarchy with up to two levels, e.g. `Term 1 > Quarter 1 > Activity 1, Activity 2`; `Term 2 > ...`. Reorder by dragging (swap Act 1 and Act 2, move an activity to another quarter or term). Persist order, handle keyboard-accessible reordering.
- **Fully customizable course** by teachers and admins (card creators): custom sections, labels, colors, ordering, visibility.
- **Prerequisites / completion gating:** teacher can require that item X is completed (or passed with min score) before item Y unlocks.
- **Availability:** open date/time and close date/time per assignment/quiz (with optional late-submission policy).
- **Access code lock:** teacher can require a code before students can open a quiz/assignment.
- **Quiz settings:** number of allowed attempts, time limit, and **grading method for multiple attempts** (highest, latest, first, average optional). Record all attempts; the chosen method determines the gradebook score.
- **Certificates (Moodle-style):** teachers/admins design a certificate template with merge fields (student name, course, date, grade, signatory). Define unlock conditions (e.g., all activities complete, minimum grade, minimum attendance). Auto-generate PDFs with a verification code/QR and a public verification page. Gradebook integration.
- **Export/Import of class cards** as portable presets (structure, settings, materials; no student data):
  - Teachers can export their customized cards for reuse.
  - **Importing requires approval** by Admin and Principal/Dean (and optionally the Head) to confirm it fits the syllabus/lesson plan. Show a diff/preview in the approval view (this feeds Sign Mode).
  - Design the format and approval workflow so that a future **marketplace** of cards from vendors/IT companies is possible (signed packages, version, publisher metadata). Do not build the store itself now, only the extensible package format and the import pipeline.

---

## 6. Registrar / Student management

- **Structured names (everywhere a person has a name):** store **first name, middle name, last name, and suffix** (Jr., Sr., III) as separate fields for students, applicants, parents/guardians, and staff; never a single "full name" column. Add a "no middle name" flag (so blank is intentional), keep middle initial derived, and for mothers/guardians optionally store maiden name. Official forms differ in name format (e.g., "LAST, FIRST MIDDLE", "First M. Last", all caps), so define named **name formats** in one place and let each form/template pick one. Handle Filipino naming correctly: compound surnames ("dela Cruz", "de los Santos"), multiple given names ("Maria Cristina"), and suffixes. Sorting and search use last name then first name. **Migration:** split existing full-name data automatically, but send ambiguous cases to a review screen (never guess silently), keep the original value for rollback, and update the importer, applications form, ID cards, class lists, ledgers, and all forms to use the new fields.
- **Merge Online Applications, Transfers, and Students into one tabbed area** ("Students" hub) with tabs for All students, Applications, Transfers (and keep the status filters/counts). Keep old URLs redirecting.
- **Promotion ("Move up a grade"):** keep logic (>= 75 promoted, else retained, last grade graduated), but redesign the UI as a clear stepper with a **dry-run preview** (counts per grade: promoted / retained / graduating) and an explanation of each step before running.
- **Assign sections:** redesign the 5-step flow (Grade & year > Sections > Method > Preview > Confirm). Group by year level, add short in-line explanations per step and per method, and clear empty states (e.g., "0 students to place").
  - **"Students choose" method:** build the missing UI. Students/parents see available sections with seats left, adviser, schedule, boys/girls balance; they pick within a 7-day window (configurable); unpicked students are auto-placed afterward. Modern, mobile-friendly, with live seat counts and race-condition-safe reservation.
  - **"Later, by hand" method:** build a drag-and-drop board (unassigned list on one side, section columns with capacity bars on the other).
- **Parent/guardian contact number** is required on student records. Show it on the clinic/emergency view and **print it on the QR ID card**.
- **QR ID printing bug:** when printing an entire section (10 cards per A4), the left-side cards on the 2nd and 3rd pages are misaligned/bugged. Reproduce and fix the layout (fixed card dimensions, page-break rules, margins), and add a print preview.
- **Scholarship applications:** students/parents can apply for a scholarship online (type, supporting docs). The finance/registrar/principal review it; approval attaches the scholarship to the student's account.
- **Room reservation** for activities: calendar-based booking of rooms/venues with conflict detection, approval flow, and visibility on the Calendar.

---

## 7. Finance and Student Account Portal

Current state: Transactions lists accounts; opening a student shows only a "Set up this student's fees" form (payment plan + discounts), with a warning when fees for the grade haven't been set.

- **Payment plan ownership:** the student/parent chooses the payment plan during **their own first-login setup**. If a plan has not been set when the admin/finance first opens that student's account, prompt the admin to set it (fallback). After the plan exists, show the full account screen.
- **Unified student account screen** (opens when you click the student's name): one place showing:
  - Tuition schedule and balance (e.g., Php 100,000 in 10 monthly installments, each with status/due date).
  - Bookstore orders, registrar/document request fees, clinic/library fines, and any other charges.
  - Discounts/scholarships applied.
  - A single **ledger** with every charge and payment, and a **Pay / Record payment** action that can settle selected items.
- **Policy:** the admin setting that decides whether multiple discounts may be stacked (see 1.7). Enforce it in the UI and server-side.
- **Immutable transactions:** finance and registrar transaction records cannot be deleted or edited; corrections are made with reversing/adjustment entries. Enforce at the DB/model level and show full history.
- Skeleton loading on transaction lists. Redo the "set up fees" form UI to be cleaner and guide the admin when no grade fees exist (link straight to fee setup).
- Auto payroll (HR) only when enabled.

---

## 8. Dashboards and home screens

- **Students/Parents/other limited accounts:** task-focused home. For students: **Classes Today**, **Right now** (current class, live), **Next class**, due soon, announcements.
- **Admin, Principal/Dean, Teachers, Registrar, Finance:** custom role-based dashboards with interactive graphs and analytics (enrollment, attendance trends, grade distribution, approvals backlog, collections vs. receivables, class productivity, etc.). Replace noisy panels with clean charts. Charts support tooltips, filters, and date range.
- **Announcements:**
  - Superadmin can set an **expiry** (date/time when it disappears) or keep it pinned.
  - Clicking an announcement opens a **zoomed/lightbox view** (Facebook-style) with its own URL.
  - Same zoom/fullscreen behavior for class cards.

---

## 9. Navigation (group by office)

Reorganize the sidebar into office-based groups (respecting role permissions and module toggles):
- **Student Management (Registrar)** with sub-sections: *Staff* (management of student records and configurations) and *Student* (request forms).
- **Finance**
- **Gate** (QR code, visitor passes, logbook)
- **HR**
- **Teaching** and **Attendance** groups as appropriate
- Clinic and Library only if enabled

---

## 10. Platform, data safety, and infrastructure

- **Media and DB reliability:** audit file uploads and storage (local and online/cloud disks), DB queries, indexes, N+1 queries, transactions around multi-step writes, and orphaned-file cleanup. Make it solid in both **local (LAN/offline)** and **online** deployments. Add tests for upload, storage, and critical queries.
- **Mobile app (parents and students):** expose a versioned REST API (token auth, same database/business rules as the web system) so a mobile app works against both local and online deployments. For now, deliver the API and a short spec (`docs/MOBILE_API.md`); a mobile client can be a later phase.
- **Naming:** the product is **E-School** with the Filipino name **E-Skwela** (e.g., "E-School | E-Skwela"). Rename "SmartSchool" everywhere (UI strings, titles, emails, PDFs, installer, docs). Keep the name in one config/constant so it can change in one place. Note this assumption in `docs/ROADMAP.md`.

---

## 11. Cross-cutting requirements

- Structured names (first, middle, last, suffix) are the only way names are stored (see Section 6); use name formats, never string-splitting at display time.
- Role/permission checks server-side on every new route; never rely on hidden UI.
- All destructive or approval actions are logged (respecting the activity-log toggle).
- Seed data and factories for new features so I can demo each one locally.
- Tests: feature tests for the approval chain, visitor pass single-use invalidation, attendance grace period, quiz attempt grading methods, immutable transactions, retention/backups, and schedule/break configuration.
- Document each phase in `docs/` with a short "how to use / how to configure" section.

### 11.1 Validation, connection checks, and error handling

Schools have unreliable networks and non-technical staff. The system must fail calmly, tell people exactly what happened and what to do, and never lose their work or double-charge anyone.

**Connection checks (extends wizard step 1.10):**
- Do not rely on the browser's online flag alone. The app sends a lightweight heartbeat to its own health endpoint and distinguishes three states: **connected**, **server unreachable** (the school server is down or the person's device is off the LAN), and **no internet** (server fine, outside world unreachable; only matters for features that need it). Show this as a small, unobtrusive status indicator in the header, with a short banner only when something is wrong and it affects what the person is doing.
- The server's "Test connection" and ongoing health checks validate: DNS resolution, outbound HTTPS, TLS certificate validity and expiry, **system clock drift** (wrong clocks break webhook timestamps, 2FA codes, and sessions), proxy settings, and **captive portals** (a Wi-Fi login page returning HTML instead of the expected response). Each failure gives a specific, plain-language cause and a suggested fix, not a generic "network error".
- Integration health (payment gateway, email/SMS, Google sign-in) is checked periodically and shown on the System health page with last success time.

**Resilience:**
- Every request has a timeout. Retries use exponential backoff with jitter and apply only to safe/idempotent operations. All mutating requests that matter (payments, grades, attendance submit, enrollment, approvals) carry an **idempotency key** so retries and double clicks never duplicate anything. Disable the submit button while saving.
- **Never lose work:** forms autosave drafts locally (per user, encrypted or cleared on logout, no sensitive finance data) and warn before leaving with unsaved changes. If the connection drops while a teacher takes attendance or enters grades, keep the entries in a local queue, show "Saved on this device, will send when connected" clearly, and sync automatically on reconnect with conflict handling. Finance actions are never queued silently: they require a confirmed server response and show an explicit pending/failed state.
- Session expiry shows a re-login dialog that preserves the page and the person's input, not a redirect that discards it. Uploads show progress, can be retried or resumed, and fail with a clear reason (too large, wrong type, connection lost).
- Long operations (promotion run, bulk import, report/form generation, backups) run as background jobs with a progress view, can be left and returned to, and report partial failures per record rather than failing all-or-nothing silently.
- External services (gateway, email/SMS) failing must not break core workflows: queue and retry, show status, alert the right role after repeated failures.

**Validation:**
- The server is the source of truth for every rule; the client mirrors the rules for fast feedback. Validate types, lengths, formats (identifiers from the registry in 1.11 such as LRN or School ID, phone numbers, dates), required fields, uniqueness, and business rules (capacity, school-year overlaps, grade ranges), and return **field-level** errors.
- Inline errors appear next to the field on blur/submit, are announced to screen readers, move focus to the first error on submit, and say how to fix it ("Enter a 12-digit LRN") rather than what is wrong in code terms. Validate early but never nag before the person has typed.

**Error handling:**
- One consistent error format from the API (machine code, human message, field errors, request ID) used by the web UI, mobile API, and webhooks. Never expose stack traces, SQL, file paths, or secrets. Every error gets a **request/reference ID** shown to the user ("Reference: 7F3A-92C1") and written to the server log with full detail, so support can find it.
- Proper pages and states: 403 (no permission, with who to ask), 404, expired session/page, **429 throttled with when they can retry**, 500, 503/maintenance, and a friendly offline page. Use a global error boundary so one failed widget shows a small "Couldn't load this, Retry" state instead of blanking the page.
- Choose the right surface: inline for field problems, toast for brief success/low-risk notices, a banner for page-level or connection problems, and a dialog only when a decision is needed. Destructive actions ask for confirmation and say what will happen.
- Every list, dashboard, and detail view defines four states: loading (skeleton), empty (helpful, one action), error (cause plus Retry), and populated. No view may show a raw error or an endless spinner.

**Messaging and UI quality:**
- Write messages in plain, calm, specific language in the voice of a school office: say what happened, whether their data is safe, and the next step. No blame, no jargon, no exclamation marks, no "Oops". Keep a short message style guide in `docs/` and put all strings in translation files (English and Filipino).
- Build error, warning, success, and info states once in the shared component library (icon, color, text never color-only, consistent spacing and placement), meeting WCAG AA, and use them everywhere.

**Testing:** automated tests (unit plus browser tests) that simulate offline, slow and flaky connections, server timeouts and 500s, expired sessions, duplicate submissions, clock drift, captive-portal responses, failed uploads, and gateway outages, and assert that no data is lost, nothing is duplicated, and the correct message and state are shown.

---

## 12. Official school forms (auto-fill and generation)

The superadmin decides whether the school uses this at all (wizard step 1.9). When enabled, the system fills official forms automatically from data it already holds (enrollment, attendance, grades, health, books, personnel, school profile).

**Reference templates:** I will place the official templates (downloaded from the DepEd website and the LIS support page) in `docs/reference-forms/`. Read them first. Reproduce each form's layout and fields exactly; do not redesign or "improve" official forms or alter row/column structure. Where a template restricts the header (for example, SF10 carries only the DepEd official logo and seal, not the school's name or logo), follow the template and the DepEd order it came with. Verify these rules against the files rather than assuming.

**Basic education (DepEd) forms, by level (Kindergarten, ES, JHS, SHS variants as the templates define):**
- SF1 School Register, SF2 Daily Attendance Report of Learners (fed by attendance), SF3 Books Issued and Returned (fed by Library if on), SF4 Monthly Learner's Movement and Attendance, SF5 Report on Promotion and Level of Proficiency (fed by the promotion run), SF6 Summarized Report on Promotion, SF7 School Personnel Assignment List and Basic Profile (fed by HR if on), SF8 Learner's Basic Health and Nutrition Report (fed by Clinic if on), SF9 Learner's Progress Report Card, SF10 Learner's Permanent Academic Record (formerly Form 137). Optionally, E-Class Record exports.
- Support the semestral structure for Senior High.

**Other countries:** the DepEd forms below are part of the Philippines pack (1.11). Schools elsewhere use the custom document templates in 12.1.

**Tertiary:** I could not confirm a single national CHED template, so provide a configurable **document template designer** (merge fields, header/footer, signatories, seals) with starters for Transcript of Records, Certificate of Registration/Enrollment, Certificate of Grades, and Good Moral certificate. The school edits these; nothing is hard-coded.

**How generation works:**
- A **forms engine**: each form is a definition (template file + field mapping to data sources + validation rules), not hand-coded per form, so templates can be updated when DepEd revises them without a rewrite. Version each template and record which version produced each output.
- Output: fill the official XLSX template and export PDF. Store generated files with who generated them, when, and from what data snapshot. Regeneration creates a new version; never overwrite history.
- **Completeness check before generating:** list missing or invalid required data (e.g., a missing required identifier such as LRN, birthdate, parent contact, unsubmitted grades) with direct links to fix. Allow generation with warnings only if the superadmin permits it.
- **Per-form superadmin config:** off, on-demand only, or scheduled auto-generation (e.g., SF2 monthly, SF1/SF5 at start/end of year, SF9 each grading period, SF10 at year end, graduation or on transfer request). Configurable approvers and signatories (e.g., adviser, then principal) using the signature images from the school profile; lock a form after it is signed or submitted, unlock only with a logged reason.
- **Where it appears:** contextually ("Generate SF9" on a student or class page, "Generate SF2" in the attendance report) plus a Forms center for registrars and principals showing status (not generated / draft / signed / submitted) per form per section.
- Role-restricted and audit-logged. Students and parents can request or download only what the school allows (e.g., SF9 after release, SF10 through Document requests). Never include data beyond what a form defines.

### 12.1 Custom document templates (staff-made forms)

Beyond the official forms, registrars and staff can make their own forms from Word or Excel files without code. This is a **superadmin toggle** in the wizard (1.9) and Settings ("Allow custom document templates"), plus a permission per role; off means the feature is hidden.

**Flow:**
1. Staff upload a `.docx` or `.xlsx` that contains placeholders typed as text, e.g. `[Principal Name]`, `[Student Last Name]`, `[School Year]`. (Reject macro-enabled files such as `.docm`/`.xlsm`.)
2. The system scans the file (body, tables, headers/footers, text boxes; for Excel, all sheets) and lists every detected placeholder. It must handle placeholders that Word splits across several text runs.
3. For each placeholder, staff configure what it means by picking from the **data catalog** (below), plus optional formatting: name format, upper/lower/title case, date format, currency/number format, and a fallback value if the data is empty. Mark each as required or optional.
4. Unmapped placeholders produce a visible warning; they are never silently output as blank or left as raw text without notice.
5. Preview with a chosen sample student/section/school record, then save the template (versioned) and optionally route it for approval before others can use it.
6. Generate: for one student, a whole section (one file per student or a combined file), or school-level documents. Output as `.docx`/`.xlsx` and PDF. Every generation is audit-logged (who, template version, which records).

**Data catalog:** a central registry of every data field in the system, auto-built from a maintained field registry (not hand-listed per feature), each with a label, type, source, example value, and a **sensitivity level**. Groups include School profile (School name, School ID, Division, address, logo, signatures), People by role (**current Principal/Dean/Head/Registrar names** resolved from role assignments, so a change of principal updates every template), Student (structured name fields, LRN, birthdate, grade, section, adviser, school year, guardian and contact), Academics (grades, general average, honors), Attendance summaries, Finance summaries (only for roles allowed to see finance), and Dates (today, school year start/end). Let staff search and insert from the catalog, and allow admin-defined **custom fields** and constants (e.g., "Registrar's Office Hours"). Fields from sensitive modules (clinic, discipline/guidance) are excluded by default and need explicit superadmin enablement.

**Safety:** a template can only pull fields the generating user is allowed to see (checked at generation time, not just at setup). Sanitize uploads: strip or reject macros, external links, embedded objects, and scripts; size and type limits; store outside the web root; **Formulas in Excel templates are allowed**: formulas that staff write into the template itself (e.g., `SUM`, `AVERAGE`, `IF`, computing a general average from inserted grades) are preserved and calculate normally. What stays blocked is formulas arriving through *data*: any inserted value (a student name, address, remark, imported field) that begins with `=`, `+`, `-`, or `@` is written as plain text (for example, prefixed with an apostrophe or stored as a string cell), so a value like `=HYPERLINK(...)` can never run. For template-authored formulas, reject functions and features that reach outside the file or run code: external workbook links, `WEBSERVICE`, `IMPORTDATA`/`IMPORTXML`-style functions, DDE, `HYPERLINK` pointing to external URLs, and anything macro-related. Show a clear message listing any rejected formula so staff can fix it. Optional repeating rows (e.g., a table row per subject or per student) can come in a later iteration; design the mapping model so it can be added.

---

## 13. Additional optional modules

Each module is **off by default**, enabled in the wizard (1.2) or Settings, and invisible when off. Keep each minimal: build the core workflow well rather than every conceivable option. Parent/guardian notifications already exist in the system; reuse them (do not rebuild) for the alerts below.

- **Bulk import/export wizard (always available):** import students, staff, grades, fees, and sections from Excel/CSV with column mapping, validation, a dry-run preview of errors and duplicates, and rollback. Provide downloadable templates. New schools use this first, so make it excellent.
- **Academic calendar:** school years, quarters/terms, holidays, suspensions, no-class days, exam weeks. It drives the timetable, attendance (no false absences), due dates, and room reservations. Emergency suspensions automatically mark the day.
- **Teacher absence and substitution:** a teacher reports absence, a head assigns a substitute, the timetable and student home show the change, and the substitute can take attendance for that session only.
- **Clinic:** visit log, vitals, allergies and conditions (visible only to clinic and authorized roles), sick-bay pass linked to attendance, emergency contact (the parent contact number from Section 6) one tap away, feeds SF8.
- **Library:** catalog, borrow/return via QR, overdue tracking, fines posting to the student ledger (Section 7), feeds SF3.
- **Parent-teacher conferences:** teachers publish slots, parents book, reminders use the existing notifications. No open chat; structured messages only, with message retention from 1.6.
- **Discipline and guidance:** incident records, counselor notes, sanctions, with strict visibility (counselor, principal/dean, adviser as configured), full audit trail, no exposure to parents/students unless the school allows it.
- **Early-warning digest:** a short weekly summary to advisers and heads of students at risk (falling grades, repeated absences/tardiness, unpaid balances). Rule-based with admin-set thresholds; always show the reasons, never an opaque score. A digest plus one filtered list, no dashboard clutter.
- **Bookstore and inventory:** items, stock, low-stock alerts, uniform sizes, orders and pickups that post to the student ledger.
- **HR basics:** leave requests and approvals, teacher load limits, DTR/time clock (or import from a clock export), payroll inputs, optional auto payroll with a review-and-approve step before finalizing. Scope payroll conservatively; deductions and contributions must be configurable, not hard-coded.
- **Online payments:** enrollment/reservation fees and installments through the configurable payment methods and provider adapters in 13.2, webhook verification, reconciliation into the ledger, refunds as reversing entries (finance stays immutable). Configuration and security rules are in 13.1.
- **Trash and undo:** non-financial records are soft-deleted with a configurable restore window. Finance stays strictly immutable.
- **Language and accessibility:** English and Filipino UI (translation files, no hard-coded strings), large-text mode, keyboard and screen-reader support.
- **System health page (superadmin):** backup status and last success, disk space with early warning, last sync, failed jobs and queue backlog, database tier and health (Section 16), certificate/license expiry. Red/amber/green with plain-language next steps.
- **Offline-first sync (LAN with an online copy):** the local system works without internet and syncs when connected. Define conflict rules per entity (finance append-only and merged by ID, attendance by session, other records last-writer with audit), a sync status indicator, and a conflict review screen. This is a separate, carefully scoped phase: write `docs/SYNC.md` first and get my confirmation before implementing.
- **Guided onboarding:** short contextual tips on first use per role, tied to the existing "How it works" link; dismissible, never blocking.
- **Demo/sandbox mode:** a resettable sample school for staff training, clearly bannered and isolated from real data, notifications, and payments.

### 13.1 Payment gateway and webhook configuration (admin UI only)

Finance/admin configure payment integrations **entirely in the website**: no code edits, no config files. Treat this as high-risk because it handles money.

**Configuration screen (Settings, Payments):**
- Choose a provider from the configurable list in 13.2 (GCash, Maya, PayMongo and similar are only starter presets; any provider or bank can be added). Enter the provider's API keys and **webhook signing secret** in fields. Show the system's own **inbound webhook URL** (unique per provider/environment) with a copy button and short plain-language steps for pasting it into the provider's dashboard.
- Optional **outbound webhooks**: the admin enters a destination URL (and gets a generated signing secret) to notify another system of events such as payment received or refunded.
- Sandbox/test vs live mode, clearly bannered. A **"Send test event"** button and a **delivery log** (time, event, status, response code, redacted payload, retries) so non-technical staff can verify it works.

**Security requirements:**
- Only roles with a specific `payments.configure` permission (default: Superadmin, optionally Finance head) can view or change it. Changing keys, secrets, or destination URLs requires **re-authentication (and 2FA if enabled)** and is written to the immutable audit log (who, what changed, before/after with secrets redacted). Optional "second approver" for changing a live destination or secret.
- Secrets are **encrypted at rest**, write-only in the UI (shown masked, can be replaced or rotated, never displayed again or included in logs, backups exports, errors, or API responses). Support rotating a secret with a short overlap period.
- **Inbound webhooks:** require HTTPS in production; verify the provider's signature with a constant-time comparison on the raw request body; enforce a timestamp tolerance and reject replays by storing processed event IDs (idempotent handling, so a retried event never double-posts). Never trust amounts or statuses in the payload alone: confirm against the pending charge in the ledger (and optionally by calling the provider's API) before posting a payment. Unknown events are acknowledged and logged, not processed. Rate limit the endpoint and keep it free of session/CSRF requirements but otherwise minimal and isolated.
- **Outbound webhooks:** HTTPS only; sign each request (HMAC with timestamp); strict timeouts; limited retries with backoff and a dead-letter view; **SSRF protection** (resolve and block private, loopback, link-local, and metadata IP ranges, re-check after redirects and DNS changes, disable or tightly limit redirects); cap payload size; never send secrets or unnecessary personal data.
- Payments post to the ledger as new immutable entries; failed, duplicate, or mismatched payments go to a **reconciliation queue** for finance to review, with alerts for repeated signature failures or amount mismatches.
- Connectivity: use the deployment mode from wizard step 1.10. In LAN-only or outbound-only modes, inbound webhooks are unavailable by default; offer polling/reconciliation, the tunnel guide, or the online relay described in 1.10, plus manual payment recording as the last fallback. Never open ports or change network settings automatically.
- Tests: signature validation (valid, invalid, replayed, expired), idempotency, amount mismatch, SSRF blocklist, permission/re-auth checks, and secret redaction in logs.

### 13.2 Configurable payment methods, banks, and currency (no hard-coded country)

Nothing about payments may be hard-coded to the Philippines. GCash, Maya, and Philippine banks are only **starter presets**; a school in any country must be able to set up its own methods entirely from the website.

- **Payment methods registry:** the admin creates, edits, orders, enables, and disables payment methods. Each has a name, logo (optional), type (online gateway, bank transfer/deposit, e-wallet, QR payment, cash, check, over-the-counter, other), instructions shown to the payer, fees/surcharge rules (fixed or percent, who pays), minimum/maximum amount, and which roles/portals can use it (cashier only, parents online, both).
- **Bank accounts for manual transfers/deposits:** admin adds any number of receiving accounts (bank name, account name, number, branch, SWIFT/IBAN or local routing fields as needed, QR image) and which fees or grade levels they apply to. The payer submits a **reference number and proof of payment** (image/PDF upload under the file safety rules), finance verifies and posts it, and the ledger records the verifier. No bank list is built in; schools type their own banks, and the system ships with country presets that can be imported and edited.
- **Country packs (presets, not code; the same mechanism as wizard step 1.11):** a pack seeds default currency, locale, date/number format, phone format, address fields, tax/VAT label, sample banks and wallets, and recommended methods. Ship a Philippines pack (GCash, Maya, major banks, InstaPay/PESONet and QR Ph as manual or QR methods) and a generic pack, and make adding more a data task, not a code change. Packs are editable after import.
- **Currency and money handling:** school-level default currency (code, symbol, decimal places, rounding rule, thousands/decimal separators); store money as integer minor units or decimals, never floats; support one currency per school first, and design tables so multi-currency can be added later without a rewrite. Receipts, ledgers, forms, and reports all read currency settings from one place.
- **Provider adapter framework:** online gateways plug in through a documented adapter interface (create payment/checkout, verify webhook, query status, refund) so a developer can add a new provider without touching core code. Adapters declare their required settings, so the admin UI renders the right fields automatically.
- **No-code "Custom webhook provider" for simple cases:** for providers that send a signed webhook, the admin can define a custom provider in the UI using a **declarative, constrained configuration only** (no scripts, no code execution): signature scheme from a fixed list (e.g., HMAC-SHA256 or SHA512, header name, encoding, timestamp header and tolerance), where to find reference, amount, currency, and status in the payload (JSON field paths), and a mapping of the provider's status values to Pending, Paid, Failed, and Refunded. Include a payload tester where staff paste a sample webhook and see exactly how it would be read, plus the Section 13.1 security rules (verification, replay protection, amount check against the ledger, audit log, re-authentication). Be explicit in the UI that providers with redirect checkouts, OAuth, or unusual flows require an adapter.
- **Reconciliation** is method-agnostic: every method, online or manual, ends in the same immutable ledger entry with method, reference, amount, currency, verifier, and timestamp, and shows in the same reports and the student account screen (Section 7).
- **Connectivity:** methods and providers declare their network needs for the capability registry (1.10), so LAN-only schools see only methods that work for them (manual and bank-transfer methods always work).
- Tests: adding a provider/bank/currency entirely through the UI; custom webhook mapping with valid, invalid, and mismatched amounts; fee calculation; currency formatting and rounding; and that no payment code path references a specific country or provider outside its adapter or preset data.

---

## 14. Two deliverables: the Installation Website and the E-School system

These are separate products. Treat them as two projects with a shared brand.

### A. Installation website (public, marketing + download)
- Pages: Home (what it is, in one screen), Features (grouped, not a wall of text), Install (per-platform steps, requirements, **PowerShell `irm ... | iex` one-liner** with a copy button, checksum/verify option, and a plain explanation of what the script does; use a clearly marked placeholder URL), Roles (the hierarchy flowchart/tree: Superadmin > Principal/Dean > Heads > Teachers > Other staff > Students and Parents), Docs, Contact/Support.
- Static or very light stack, fast, no heavy JS. Works offline-friendly docs where possible.
- Follows the design principles in Section 18. No stock-template look.

### B. The E-School | E-Skwela system
Everything in Sections 1 to 13 and 16 to 18.

---

## 15. Out of scope for now

- Building a paid card marketplace storefront.
- A native mobile client (API only).
- Proctored/anti-cheat online exams (basic timing and attempt limits are enough).
- Social features (feeds, reactions, open chat rooms).

---

## 16. Data layer: smart indexing and adaptive scaling

Goal: fast lookups on a tiny school's laptop and on a 20,000-student campus, **without the admin tuning anything**. The system observes its own data size and query behavior and adapts.

- **Baseline (always):** audit every table and add correct indexes by design: foreign keys, composite indexes matching real filter+sort patterns (e.g., `school_year_id + section_id`, `student_id + date`, status columns used in tabs/filters), unique constraints where business rules demand them, and covering indexes for hot list views. Fix N+1 queries; paginate everything; select only needed columns.
- **Smart indexing service** (a scheduled, off-hours job plus an admin "Database health" page):
  1. Collect table row counts and growth, and slow-query data (use the DB's native stats such as slow query log / `pg_stat_statements` / performance_schema, or an app-level query timer if unavailable).
  2. Recommend and, if the admin enables "auto-optimize", create **missing indexes** for repeatedly slow query shapes, and flag **unused or duplicate indexes** (never auto-drop; only recommend, with one-click apply).
  3. Run `ANALYZE`/`OPTIMIZE`-style maintenance on a schedule, only when load is low.
  4. Every action is logged, reversible, and shows estimated benefit. Never lock large tables during school hours (use online/concurrent index creation where the DB supports it).
- **Size tiers (adaptive behavior):** define tiers by measured data volume (for example Small, Medium, Large; derive thresholds from benchmarks you run, don't guess). The system re-evaluates periodically and adjusts how much structure it uses:
  - *Small:* minimal indexes, no extra caches, simple queries (less overhead, less disk).
  - *Medium:* composite indexes on hot paths, query/result caching for dashboards, summary tables for reports.
  - *Large:* pre-aggregated summary tables refreshed incrementally (attendance, grades, finance), partitioning or archiving of high-volume tables (activity logs, attendance, notifications, visitor logs), read-optimized report queries, and background-computed dashboards.
  - The admin sees the current tier and why, can override it, and the system never changes tier silently in the middle of the school day.
- **Archiving:** old school years are moved to cheaper/archive storage or archive tables with an "Archive viewer", keeping active tables small. Archives remain searchable and restorable.
- Dashboards and reports read from cached/summary data with a visible "as of" time and a refresh button, never from heavy live aggregates.
- Provide a benchmark/seed command that generates realistic data at 3 sizes so you can verify each tier with real numbers, and include the results in the docs. Add regression tests/thresholds for key queries.

---

## 17. Security

- **Authentication:** strong password hashing (argon2id/bcrypt with current cost), password policy that favors length, breached-password check where feasible, secure session cookies (`HttpOnly`, `Secure`, `SameSite`), session rotation on login/privilege change, idle and absolute timeouts, "log out of all devices", optional **2FA (TOTP)** with recovery codes (strongly recommended for Superadmin, Principal/Dean, Finance). Google sign-in via OAuth with state/PKCE and admin-controlled allowed domains. Impersonation ("View as Teacher") must be audit-logged, clearly bannered, time-limited, and impossible to use to change passwords or escalate.
- **Authorization:** deny by default, role/permission checks in policies on the server for every route and API endpoint, object-level checks (a teacher only sees their own classes, a parent only their children). Tests for horizontal and vertical privilege escalation.
- **Throttling / abuse protection:** rate limits per IP and per account on login, password reset, QR scans, visitor pass creation, public application form, search, exports, and API tokens. Progressive lockout/backoff on failed logins with notifications, CAPTCHA or proof-of-work only on the public form if abused. Return generic error messages (no account enumeration).
- **Backend hardening:** CSRF protection, strict input validation and output encoding (XSS), parameterized queries only, safe file upload handling (allowlist types, size limits, content sniffing, random filenames, store outside web root, never execute uploads), secure headers (CSP, HSTS, X-Frame-Options, Referrer-Policy), CORS locked down, secrets only in env, no debug output in production, dependency audit in CI.
- **Payments and integrations:** all gateway/webhook handling follows Section 13.1 (encrypted write-only secrets, signature verification, replay protection, SSRF protection, re-authentication, audit trail).
- **QR and passes:** QR codes carry opaque random tokens (no personal data), are single-purpose, revocable, and verified server-side. Visitor pass tokens are single-use and expire.
- **Data protection:** encrypt sensitive fields at rest where appropriate (contact numbers, IDs, finance notes), encrypt backups, mask data in logs, restrict who can export. Follow the Philippine Data Privacy Act principles (minimization, purpose, retention, access logs for student records).
- **LAN-only mode** is enforced server-side (not just by hiding links).
- **Audit trail:** security-relevant events (logins, failed logins, permission changes, approvals, exports, backup restores) are always logged, independent of the optional general activity-log toggle.
- Add a short `docs/SECURITY.md` with the threat model, what is protected, and how to report issues, plus tests for the items above.

---

## 18. Design principles: professional, calm, "less is more"

The system has a lot of features. The user must never feel that. **Progressive disclosure is the main rule.**

- **Show only what the current role and task needs.** Each role's home shows 3 to 5 things that matter today. Everything else is one click away, not on screen. Modules that are off or irrelevant to a role are absent, not greyed out.
- **One primary action per screen**, visually dominant; secondary actions are quiet; rare/advanced actions live under "More" or an advanced section.
- **Navigation:** short, office-grouped sidebar, collapsed by default except the active group; a command palette (the existing Ctrl+K search) is the fast path to everything. Max about 7 top-level items per role.
- **Forms:** ask only what's necessary, one step at a time, sensible defaults, inline help text instead of walls of explanation, "Advanced settings" collapsed. The setup wizard shows plain-language recommendations ("Recommended for most schools") so users can just click Next.
- **Empty states** are helpful and short (what this is, one button to start). Skeleton loaders everywhere; no spinners that block the page.
- **Visual style (no "AI slop"):** restrained, professional, consistent. One accent color, neutral greys, a clear type scale with one font family, generous whitespace, 8px spacing grid, subtle borders over heavy shadows, consistent icon set, real content and realistic data in every screen. **Avoid:** gradient-heavy hero sections, glassmorphism, emoji as icons, generic "stock SaaS template" layouts, meaningless decorative illustrations, buzzword copy, and overuse of cards and badges. Copy is plain, specific, and in the voice of a school office, not a startup.
- **Data display:** prefer clean tables with good defaults and filters over cluttered dashboards; charts only when they answer a question (trend, comparison), with clear labels and no chart junk.
- **Consistency:** reuse a small set of components (button, input, table, tabs, stepper, drawer, dialog, toast) and document them in a simple style guide page. Same patterns for create/edit/review everywhere.
- **Accessibility and performance:** WCAG AA contrast, full keyboard use, focus states, reduced-motion support, fast first paint, works on low-end school hardware and mobile.
- **Errors, offline, and loading states are part of the design** (Section 11.1): they use the same calm, professional components as the rest of the UI.
- **Check every phase** against this list before committing: for each new screen, ask "what can I remove?" and "would a first-time registrar understand this in 5 seconds?" Include before/after screenshots or notes in the phase summary.

---

## 19. Open questions (decide sensibly, note your assumption, keep going)

If something is ambiguous, pick the most conventional option, record it in `docs/ROADMAP.md` under "Assumptions", and continue. Only stop to ask me if a decision would be destructive or impossible to reverse.

---
## 20. Suggested build order

1. Rename to E-School, nav regrouping, logo upload fix, skeleton loading, base UI components, and the shared error/validation/connection-status foundation from Section 11.1 (build it first so every later feature uses it).
2. Structured name fields and migration (Section 6) and the country pack plus identifier registry (1.11) first, since forms, IDs, grading, and imports depend on them, then setup wizard + Settings (deployment mode and capability registry from 1.10 early, so later features register their network needs; school type, module toggles, schedule/shift templates, transmutation, logs, backups/retention, policies, role tree, notification prefs).
3. Roles (Principal/Dean/Head/Guard), hierarchy drag-and-drop, grade approval chain, Sign Mode.
4. Timetable reading the new schedule config; attendance rework (per-subject, advisory monitoring, QR sessions with grace period).
5. Gate: visitor pass and logbook.
6. Registrar hub merge, promotion UI, assign sections (student-choose and by-hand UIs), parent contact, ID card print fix, scholarship applications.
7. Finance: payment plan flow, unified student account/ledger, immutable transactions, discount policy.
8. Class cards overhaul: structure/drag-drop, prerequisites, availability, codes, quiz attempts, certificates, export/import with approvals.
9. Dashboards, student home, announcements (expiry + lightbox), room reservation.
10. Backups/retention jobs, reliability audit, mobile API.
11. Official forms engine (Section 12) after the reference templates are in `docs/reference-forms/`: build the engine and SF1, SF2, SF9, SF10 first, then the rest, then custom document templates (12.1).
12. Optional modules (Section 13), one at a time in this order: bulk import wizard and academic calendar first (earlier if possible), then substitution, clinic, library, bookstore, HR, online payments with the webhook admin UI and configurable methods/banks/currency (13.1, 13.2), conferences, discipline, early-warning digest, trash/undo, language, health page, onboarding, sandbox. Offline sync last, only after I confirm `docs/SYNC.md`.
13. Data layer (Section 16): baseline index audit early (do this during step 2, before features pile up), smart indexing service and size tiers after features stabilize.
