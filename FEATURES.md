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

## One-way doors
- Payments and receipts: test a cash payment on a test student by hand before real use. Status: untested by user.
- Package updates (Laravel 13.46): run the full test suite once (about 104 minutes) before deploying. Status: not run.
- Late-enrollment schedules now start on the enrollment date; the last payment can fall after the school year ends. Needs the owner's decision.
- Blank quiz answers re-score (`php artisan eschool:quiz-rescore`): changes scores students already saw. On the live server: 1) back up the database, 2) run without --apply and read the list, 3) run with --apply, 4) open two listed students' results and check the new score. Status: not run on any real data.
