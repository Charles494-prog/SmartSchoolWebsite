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

## One-way doors
- Updating a real school: 1) make a backup in Settings and copy it to a USB drive, 2) update one test computer first, 3) compare the number of students, one student's balance and one report card before and after. On Windows also do this once on a real PC with the released version installed. Status: not done by the user.
- Payments and receipts: test a cash payment on a test student by hand before real use, once for school fees and once for a bookstore order of a student with no fees (pay part, then the rest, then print the receipt). A receipt can only be voided, not deleted. Status: untested by user.
- Package updates (Laravel 13.46): run the full test suite once (about 104 minutes) before deploying. Status: not run.
- Late-enrollment schedules now start on the enrollment date; the last payment can fall after the school year ends. Needs the owner's decision.
- Blank quiz answers re-score (`php artisan eschool:quiz-rescore`): changes scores students already saw. On the live server: 1) back up the database, 2) run without --apply and read the list, 3) run with --apply, 4) open two listed students' results and check the new score. Status: not run on any real data.
