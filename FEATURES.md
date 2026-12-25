# E-Skwela features

Ticked only with evidence. Evidence for 2026-12-15: `.verify/report.html` (kept out of git).

## Fixed and checked 2026-12-15
- [x] Fee statements and receipts: only admin, cashier, the student, and parents with "Pay school fees" ([report](.verify/report.html))
- [x] Teachers see scores only of students they teach ([report](.verify/report.html))
- [x] Sign-in blocks one computer after 30 failed tries across accounts ([report](.verify/report.html))
- [x] Class posts and attachments only for that class and school heads ([report](.verify/report.html))
- [x] Only admin and registrar add award types ([report](.verify/report.html))
- [x] Demo data refuses to load on a real install ([report](.verify/report.html))
- [x] System health warns when email is not really sent ([report](.verify/report.html))
- [x] Phone-width list pages no longer scroll sideways ([report](.verify/report.html))
- [x] Setup wizard school-year step accepts its own default dates ([report](.verify/report.html))
- [x] A newly enrolled student is not overdue on day one ([report](.verify/report.html))
- [x] Cashier lists: "With balance", "Settled" and "Fees not set" agree ([report](.verify/report.html))
- [x] Parent portal: current year not under "Previous school years" ([report](.verify/report.html))
- [x] Gradebook marks scores that were not saved ([report](.verify/report.html))
- [x] Form errors return to the right page after chat activity ([report](.verify/report.html))
- [x] Whole application row opens the application ([report](.verify/report.html))
- [x] Public application form errors in plain English and Filipino ([report](.verify/report.html))

## Phone Home Screen, checked 2026-12-22
- [x] Add E-Skwela to the phone Home Screen (school name + icon, opens full screen): `app/Http/Controllers/PwaController.php`, `resources/views/components/layouts/_favicon.blade.php` ([evidence](.verify/2026-12-22-pwa/), [report](.verify/report.html))
- [x] "You're offline" / "Walang koneksiyon" page with Try again when the school server can't be reached: `public/sw.js`, `resources/views/pwa/offline.blade.php` ([evidence](.verify/2026-12-22-pwa/))
- [x] Signed-in pages are never kept on the phone for offline viewing: `public/sw.js` ([evidence](.verify/2026-12-22-pwa/desktop-light-4-loggedin-offline.png))

## Bookstore payment for students without fees, checked 2026-12-23
- [x] Cashier can take full or part payment for a bookstore order when the student has no school fees: `resources/views/finance/show.blade.php` ([evidence](.verify/2026-12-22-bookstore/), [report](.verify/report.html))
- [x] "Nothing to collect", "fees are not set up yet" and "Fully paid" each show only when true: `resources/views/finance/show.blade.php` ([evidence](.verify/2026-12-22-bookstore/))
- [x] Finance refuses any payment above the balance and says it was not recorded, also from an old open tab: `app/Http/Controllers/FinanceController.php` ([evidence](.verify/2026-12-22-bookstore/stale-tab-second-payment.png))

## Safe updates, built 2026-12-24 (Linux checked by a separate agent 2026-12-25; Windows waiting for the GitHub Windows run)
- [x] Update a Linux school with one command and keep every record: `install.sh` Evidence: [report](.verify/report.md), [normal update](.verify/2026-12-25-round6-grade/pC1-normal.log), [payment kept](.verify/2026-12-25-round6-grade/pA3-x11p.log)
- [ ] Update a Windows school with the new Setup.exe and keep every record: `installer/windows/SmartSchool.nsi`, `installer/windows/SmartSchool.ps1`. Needs a real Windows PC.
- [x] Database copy before every update, put back by itself if the update fails or the power goes out: `app/Console/Commands/UpdateSchool.php`, `app/Services/DatabaseSnapshot.php` Evidence: [failed update](.verify/2026-12-25-round6-grade/pD1-fault.log), [power cut](.verify/2026-12-25-round6-grade/pB3-cut-offline.log). Checked with SQLite, not with MySQL.
- [x] Renamed or deleted grade levels and subjects stay that way after an update: `database/seeders/DatabaseSeeder.php` Evidence: [before and after](.verify/2026-12-25-round6-grade/pU-lists.log)

## Payments that can never double, built 2026-12-25 (passed a separate check, 2026-12-25)
- [x] Sending the same money form twice (double click, slow internet, refresh) saves once and shows the same answer: `app/Http/Middleware/Idempotency.php` ([after, SQLite](.verify/2026-12-25-payment-safety/final/after-sqlite.txt), [after, MariaDB](.verify/2026-12-25-payment-safety/final/after-maria.txt)) Evidence: [separate check](.verify/2026-12-25-payment-safety/regrade/report.md)
- [x] A money form with no key, or an already used form with changed details, is refused with a clear message in English and Filipino: `lang/en/ui.php`, `lang/fil/ui.php` Evidence: [separate check](.verify/2026-12-25-payment-safety/regrade/report.md)
- [x] Orders, payment proofs, online checkouts, payroll and document requests can only move to the next allowed step: `app/Models/Concerns/HasSteps.php` Evidence: [separate check](.verify/2026-12-25-payment-safety/regrade/report.md)
- [x] The last item is sold once, and a refused basket takes nothing from stock: `app/Http/Controllers/ShopController.php` Evidence: [separate check](.verify/2026-12-25-payment-safety/regrade/report.md)
- [x] Two cashiers at the same moment never take more than the balance, and one proof gives one receipt: `app/Support/RowLock.php` Evidence: [separate check](.verify/2026-12-25-payment-safety/regrade/report.md)
- [x] Opening the same online payment twice within 30 minutes reuses the same payment page: `app/Services/Payments/OpenCheckout.php` Evidence: [separate check](.verify/2026-12-25-payment-safety/regrade/report.md)
- [x] Many people saving at once no longer see "database is locked": `config/database.php` ([before, SQLite](.verify/2026-12-25-payment-safety/final/before-sqlite.txt), [before, MariaDB](.verify/2026-12-25-payment-safety/final/before-maria.txt)) Evidence: [separate check](.verify/2026-12-25-payment-safety/regrade/report.md)
- [x] Two people editing the same payslip at once never save a wrong net pay: `app/Http/Controllers/PayrollController.php` Evidence: [separate check](.verify/2026-12-25-payment-safety/regrade/report.md)

## E-Skwela on phones and LAN / Online mode, built 2026-12-25 (waiting for a separate tester)
- [ ] "E-Skwela on phones" in the menu under Home: one QR code for everyone, three steps, Print, Show full screen, Save as picture: `resources/views/admin/mobile-invites.blade.php`, `app/Support/PhoneAddress.php` ([evidence](.verify/2026-12-25-phone-setup/))
- [ ] "Put E-Skwela on phones" card on the admin Home, can be hidden: `resources/views/dashboard/index.blade.php` ([evidence](.verify/2026-12-25-phone-setup/))
- [ ] Page phones open after the scan (Android, iPhone, computer): `/app`, `resources/views/public/phone-app.blade.php` ([evidence](.verify/2026-12-25-phone-setup/))
- [ ] Printed notice (poster and cut-out slips, English and Filipino): `resources/views/pdf/phone-notice.blade.php` ([evidence](.verify/2026-12-25-phone-setup/notice-online.pdf))
- [ ] Warning and one-tap fix when the phone address works only on this computer: `resources/views/admin/_phone-setup.blade.php` ([evidence](.verify/2026-12-25-phone-setup/))
- [ ] LAN hides what needs Online mode, and Online brings it back with nothing lost: `app/Support/School.php`, `app/Support/Nav.php`, `app/Http/Middleware/RequireModule.php` ([evidence](.verify/2026-12-25-phone-setup/))
- [x] `/app` in LAN says E-Skwela is for use at school: `resources/views/public/phone-app-school-only.blade.php` ([evidence](.verify/2026-12-25-phone-setup/)) Evidence: [release grade](.verify/report.md)
- [ ] A web address the phone app refuses (http:// on the internet, localhost, a folder) is refused when saving, and never gets a QR code: `app/Support/PhoneAddress.php` ([evidence](.verify/2026-12-25-phone-fixes/))
- [x] Language picked on `/app` stays on the login page, also after logout and after the session ends: `app/Http/Middleware/SetLocale.php` ([evidence](.verify/2026-12-26-phone-final/)) Evidence: [release grade](.verify/report.md)
- [ ] "Change school" on the login page and in the account menu inside the Android app: `app/Support/PhoneApp.php` ([evidence](.verify/2026-12-25-phone-fixes/))
- [x] Android app says "Phones work only in Online mode" when the school switches to LAN: `app/Http/Middleware/PhoneAppNeedsOnline.php` ([evidence](.verify/2026-12-25-phone-fixes/)) Evidence: [release grade](.verify/report.md)
- [x] That page shows the language choice only when it works (not to a logged-in person inside the app): `resources/views/public/phone-app-school-only.blade.php` ([evidence](.verify/2026-12-26-phone-final/)) Evidence: [release grade](.verify/report.md)
- [x] In LAN the menu search says "Review admission forms", without "online": `app/Support/Nav.php` ([evidence](.verify/2026-12-26-phone-final/)) Evidence: [release grade](.verify/report.md)
- [x] A saved phone address that is not an address is called not correct: `app/Support/PhoneAddress.php` ([evidence](.verify/2026-12-26-phone-final/)) Evidence: [release grade](.verify/report.md)
- [x] Payments page says "You can also pay in cash" only next to an online way to pay, else "You can pay in cash": `resources/views/portal/account.blade.php` ([evidence](.verify/2026-12-26-phone-final/)) Evidence: [release grade](.verify/report.md)
- [x] Teacher advisory classes on Home open Attendance, and "Present today" on the cashier Home is a number without a link (no more 403): `resources/views/dashboard/index.blade.php` ([evidence](.verify/2026-12-26-phone-final/)) Evidence: [release grade](.verify/report.md)
- [ ] Developer mode is a closed section at the bottom of School settings: `resources/views/admin/_developer.blade.php` ([evidence](.verify/2026-12-25-phone-setup/))

## One-way doors
- Payment safety database change (`database/migrations/2026_12_25_100000_payment_safety.php`): adds one table and one column, changes no existing record. By hand: 1) back up, 2) update a test computer, 3) record a cash payment and press Save twice quickly: one receipt, 4) approve an order and a payment proof, 5) compare one student's balance before and after.
- Cancel all old invite codes and Disconnect all phones (E-Skwela on phones): cannot be undone. On a test copy: 1) press the button and read the question, 2) choose Cancel and check nothing changed, 3) confirm and check that person can still log in with their normal account.
- Printed QR notices keep the address they were printed with: before printing many, scan one with a real phone. Print again if the school's address changes.
- Updating a real school: 1) make a backup in Settings and copy it to a USB drive, 2) update one test computer first, 3) compare the number of students, one student's balance and one report card before and after. On Windows also do this once on a real PC with the released version installed. Status: not done by the user.
- Payments and receipts: test a cash payment on a test student by hand before real use, once for school fees and once for a bookstore order of a student with no fees (pay part, then the rest, then print the receipt). A receipt can only be voided, not deleted. Status: untested by user.
- Package updates (Laravel 13.46): run the full test suite once (about 104 minutes) before deploying. Status: not run.
- Late-enrollment schedules now start on the enrollment date; the last payment can fall after the school year ends. Needs the owner's decision.
- Blank quiz answers re-score (`php artisan eschool:quiz-rescore`): changes scores students already saw. On the live server: 1) back up the database, 2) run without --apply and read the list, 3) run with --apply, 4) open two listed students' results and check the new score. Status: not run on any real data.
