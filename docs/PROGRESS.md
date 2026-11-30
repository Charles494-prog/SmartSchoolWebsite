# Progress

Updated after each phase. Percentages are rough effort estimates.

| # | Phase | Status | Done |
|---|---|---|---|
| 0 | Explore + roadmap | Done | 100% |
| S | Security assessment (report) | Done | 100% |
| 15 | Installation website (separate repo) | Renamed + classroom-warm redesign live; real screenshots at the end | 75% |
| 1 | Rename, nav by office, logo fix, skeletons, error/connection foundation | Done | 100% |
| 2 | Names, identifier registry, country packs, setup wizard + Settings, index audit | **In progress** (structured names done) | 20% |
| 3 | Principal/Dean/Head roles, approval chain, Sign Mode | | 0% |
| 4 | Timetable on schedule templates, attendance rework | | 0% |
| 5 | Gate visitor passes + logbook | | 0% |
| 6 | Students hub, promotion, assign sections, ID print fix, scholarships | | 0% |
| 7 | Finance ledger, immutable payments, discount policy | Done: append-only ledger (centavos, model guard + DB trigger, back-filled), reversals, admin adjustments, discount policy, family plan choice | 100% |
| 8 | Class cards overhaul | | 0% |
| 9 | Dashboards, student home, announcements | | 0% |
| 10 | Backups, reliability, mobile API + Expo app | | 0% |
| 11 | Official forms (DepEd SF, CHED), custom templates | Waiting for templates in `docs/reference-forms/` | 0% |
| 12 | Optional modules | | 0% |
| 13 | Smart indexing, size tiers | | 0% |
| 14 | Final security hardening | | 0% |

**Overall: about 7%.**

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
- [ ] Offline draft queue for attendance/grades: moved to Phase 4 with the attendance rework
