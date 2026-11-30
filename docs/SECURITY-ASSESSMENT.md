# Security assessment (report only)

- **Scope:** local development copy of SmartSchool / E-School, commit `f461f6f` plus the working tree.
- **Authorized by:** the owner, on 2026-11-30.
- **Method:** OWASP WSTG-style review. I mapped the architecture, then reviewed each priority area by reading the code: routes, middleware, controllers, models, views and config. I sent no traffic to production, changed no data, and did no denial-of-service testing. I used no real accounts or records.
- **Fixes:** none applied, as you requested. The fixes are scheduled into the roadmap phases.

> Verification level: "Confirmed" means the code path is unambiguous from source (input to sink with no check in between). The next step is to reproduce each one dynamically with the demo accounts (`*@school.test`). The reproduction steps below are written for that.

## Architecture summary

- One Laravel 13 monolith with server-rendered Blade pages, session auth, and CSRF on all `web` routes. There is no API surface yet (`routes/api.php` does not exist).
- Global middleware: `RequestId`, `SecurityHeaders`, which sets a strict nonce CSP, `X-Frame-Options: DENY` and `nosniff`. The `web` group also runs `AccountGuard` and `EnsureOnboarded`. Signed-in routes add `ThrottleWrites`.
- Authorization: `role:` middleware on route groups, plus per-record checks in controllers (`User::canViewStudent`, teacher section ownership, `ParentAccess::allows`).
- Uploads go to the private `local` disk (outside the web root) and are streamed back through controllers that check access.
- Login: an IP+email rate limiter (5/min). In online mode an emailed 6-digit code follows, stored hashed, valid 10 minutes, 5 tries. Sessions are regenerated on login.
- Dev mode (`SMARTSCHOOL_DEV`) can impersonate demo accounts and admins behind a second password, with audit logging.

## What is already done well

- No user input is concatenated into raw SQL. All `*Raw` calls use constant strings, and `LIKE` searches go through bindings.
- Blade `{!! !!}` is used only for constant SVG and help strings. I found no user data printed unescaped in the views.
- Teacher-written announcement HTML is served with a `sandbox` CSP (opaque origin, no cookies). This is a solid isolation design.
- Record-level checks exist on student pages, photos, exports, quiz attempts, chat conversations, payment proofs, and portal payment, shop and service actions.
- Errors returned as JSON contain only a message and a request ID, never a stack trace.
- The sign-in code is stored hashed, with a try limit and a resend cooldown.

## Findings

Severity uses a CVSS-like scale: Critical / High / Medium / Low / Info.

### Confirmed

| ID | Severity | Title |
|---|---|---|
| F-01 | Medium | Any signed-in user can download any user's profile photo (IDOR) |
| F-02 | Medium | Payments use a float type and are voided by editing the row (finance integrity) |
| F-03 | Medium | `.env.example` ships `APP_DEBUG=true` and leaves the secure-cookie flag unset |
| F-04 | Low | Staff-wide student directory search (guard, HR, bookstore can list names, student numbers, LRNs) |
| F-05 | Low | Teacher class attachments have no file-type allowlist |
| F-06 | Low | Sandboxed announcement HTML can open pop-ups and submit forms (phishing surface) |

**F-01: Profile photo IDOR.** `routes/web.php` maps `/profile/photo/{user}` to `ProfileController::photo` (`app/Http/Controllers/ProfileController.php:57`). That method only checks that the file exists. Any authenticated account, including a student or parent, can walk user IDs and download every user's avatar, minors included (RA 10173).
- *Repro:* sign in as `student@school.test` and request `/profile/photo/1`, `/profile/photo/2`, and so on.
- *Fix:* allow the user themselves, staff, and people who share a conversation or class with them. Otherwise return 404. Log access to student photos.

**F-02: Money as float, mutable payments.** `Payment::$casts['amount' => 'float']` is at `app/Models/Payment.php:22`. Voiding runs `$payment->update(['is_void' => true, ...])` at `FinanceController.php:144`, which changes the original record in place.
- *Impact:* totals can drift through rounding. The ledger is not append-only, so anyone with DB or model access can rewrite history.
- *Fix:* store money in integer minor units (or a decimal cast). Add an append-only `ledger_entries` table where a void creates a reversing entry. Block update and delete in the model, and add a DB trigger on MySQL. This is roadmap Phase 7.

**F-03: Insecure defaults.** `.env.example` sets `APP_DEBUG=true`. `config/session.php` reads `SESSION_SECURE_COOKIE` with no default, and `SESSION_ENCRYPT=false`.
- *Impact:* a hosted install copied from the example would show stack traces and send the session cookie over plain HTTP.
- *Fix:* set `APP_DEBUG=false` in the example. In hosted mode, force `secure=true` from `School::mode()`. Have `EnvCheck` refuse to boot with debug on in production.

**F-04: Directory search too broad.** `StudentController::quick` (`:111-119`) limits only teachers. Every other `isStaff()` role gets name, student number and LRN search across all students: guard, HR, bookstore and librarian.
- *Fix:* allow only roles with a student-records permission. Give the gate and bookstore their own narrower lookups.

**F-05: Attachment type not restricted.** `AssignmentController.php:87,135` validate attachments with `file|max:20480` and no MIME allowlist. Inline display is limited to media extensions, other files are downloaded, and the strict CSP and `nosniff` limit the risk. Even so, staff can still distribute executables or HTML files to students.
- *Fix:* add a MIME allowlist plus content sniffing, and send `Content-Disposition: attachment` for everything that isn't media.

**F-06: Sandbox allows pop-ups and forms.** The sandbox CSP in `SecurityHeaders.php:40` includes `allow-popups allow-forms`. A registrar-authored announcement could open a fake login page.
- *Fix:* drop `allow-forms` (`form-action 'none'` already blocks submission, so this is defense in depth). Keep `allow-popups` only behind a setting, or add `allow-popups-to-escape-sandbox` only for vetted embeds.

### Potential issues (need dynamic confirmation)

| ID | Area | Note |
|---|---|---|
| P-01 | Auth | The login rate limiter is keyed by email+IP. Spraying one password across many emails is still allowed per IP. Add a per-IP limiter and progressive lockout with notification. |
| P-02 | Auth | Check that "wrong password", "unknown email" and "inactive account" return the same message and take similar time, so accounts can't be enumerated. |
| P-03 | Session | There's no "log out of all devices" and no absolute session timeout. Idle lifetime is 120 minutes. |
| P-04 | Impersonation | Dev mode can also switch to admin accounts. Confirm it's impossible when `APP_ENV=production`, and that password, email and role changes are blocked while impersonating. |
| P-05 | Business logic | `ShopController::checkout` and `ServiceController::request` compute totals server-side. Confirm that quantity and size inputs are bounded and that stock decrements are atomic (`lockForUpdate`) to prevent overselling. |
| P-06 | Business logic | Section choice: confirm seat reservation is race-safe (concurrent POSTs to `/portal/section-choice`). |
| P-07 | Uploads | Library cover, shop and announcement images use `image` validation only. Re-encode images (the Photo helper exists) to strip metadata and polyglot payloads. |
| P-08 | Data exposure | `/apply/status` is public (30/min). Confirm the lookup needs two factors (reference number plus birthdate or email) and returns no personal data beyond status. |
| P-09 | Logging | `audit_logs` stores old/new values. Confirm that passwords, tokens and sign-in codes are never recorded, because hidden attributes are not applied automatically to audit diffs. |
| P-10 | Integrity | Money columns and status columns lack DB-level `CHECK` constraints. Unique indexes are missing on some natural keys, such as OR numbers per year. Verify in the Phase 2c index audit. |

## Recommended order of fixes

1. F-03 and P-04 (deployment safety)
2. F-01 and F-04 (privacy of minors)
3. F-02 (finance, Phase 7)
4. F-05, F-06 and P-07 (uploads)
5. The remaining potential issues, after they are reproduced dynamically.
