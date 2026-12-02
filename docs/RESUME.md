# Resume checklist (written 2026-12-02, weekly limit near)

Main branch: `roadmap-security-site` (pushed). Untracked, do NOT commit: `docs/Kimberly Kate Ostil.pdf`, `docs/eskwela-preset-*.json`.

## 1. Pending branches (pushed to origin, NOT merged)
| Branch | What | State when saved |
|---|---|---|
| `worktree-wf_f4631c67-422-1` | Payments: PayPal sandbox + PayMongo gateways, QR PH/bank/e-wallet in wizard, superadmin Instant/Manual/Both | Fix in progress (last commit may be "WIP save"). Must: settle PayPal only when `captures.0.status == COMPLETED` and amount/currency match; real double-capture + LAN/mode tests; mode change superadmin-only (`User::isSuperadmin()`). Review: journal `subagents/workflows/wf_f4631c67-422/journal.jsonl` |
| `worktree-wf_9b033cb9-6e3-1` | Student account on approval: setup link (7 days, single use), account slip with QR, login by student number, parent invite | Fix in progress. Must: no reactivation via link; no link in logs when mail off (check `AccountAccess::canEmail`), mail failure must not roll back approval; revoke sessions on complete; re-check 2-parent limit + module; friendly expired page; normal login finish; throttle POST /welcome; audit slip views. Review: `wf_9b033cb9-6e3/journal.jsonl` |
| `worktree-wf_bd5903be-8e7-1` | Google sign-in, STUDENTS ONLY (user asked) | Build was in progress; may be empty/partial |

Worktrees live in `.claude/worktrees/<name without "worktree-">`. Journals are under `~/.claude/projects/-home-charlesandreigalvan-smartschool/<session>/subagents/workflows/`.

## 2. For each branch
```bash
git log --oneline roadmap-security-site..<branch>   # what's there
git diff roadmap-security-site...<branch> --stat
```
If "WIP save" is last: open the worktree, finish the listed "Must" items, run targeted tests, commit.
Then merge:
```bash
git merge --no-edit <branch>      # conflicts: keep both sides
php artisan migrate --force
php artisan test --filter='<Area>|FoundationTest|FeedbackI18nTest'
./vendor/bin/pint && npm run build
git push origin roadmap-security-site
```

## 3. After all merges
- Full suite: `php artisan test` (last known: 603 tests, 4 stale-test failures fixed since).
- Update progress page: edit data in `docs/progress-report.html`, publish to artifact FpqWsjpxKq6aACFX4EXZ7i.
- Worktree tests: if `vendor/` in a worktree is a symlink, tests run MAIN's code — copy vendor + `composer dump-autoload` first.

## 4. Still to do after that
- User check: dark mode (Vercel-style), chat live delivery in two real browsers (reload both).
- Phase 14 final security hardening (last). PayMongo live test payment (needs keys, very last).
- Portfolio 3D (needs storyboard).

## Update (end of session)
- Student accounts branch `worktree-wf_9b033cb9-6e3-1`: fixes DONE + verified. Merge into main CONFLICTS in WelcomeController.php and welcome/wizard.blade.php (parent-access merged first) and 6 welcome/invite tests failed after merge. Merge was ABORTED. Its migrations (account_invites, users.username, backfill) ALREADY RAN on the live DB — harmless. Next: merge again, keep both welcome changes (parent-access partial + invite-parent partial), fix the 6 tests.
- Google sign-in branch `worktree-wf_bd5903be-8e7-1`: built + reviewed + fixed (c233676). Not merged yet.
- Payments branch: fix workflow result unknown — check its log.
