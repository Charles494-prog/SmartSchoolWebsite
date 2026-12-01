# Next session to-do (saved 2026-12-01)

1. Bug sweep: crawl every page per role, browser-check new ConfirmDialog, centered success/error messages, wizard (drafts, step rail, typewriter); review Group 2 code.
2. Installer / Windows startup: the setup wizard already asks the school setup questions, so remove the duplicate setup questions from the installer and Windows startup. KEEP only the "LAN (offline on school Wi-Fi) or Online" choice there. (User, 2026-12-01; confirm exact list of questions to drop before deleting.)
2b. Installer: add a desktop icon / app-menu shortcut that starts SmartSchool and opens the browser. Windows: desktop + Start menu .lnk. Linux: ~/.local/share/applications/smartschool.desktop + ~/Desktop copy (mark trusted on GNOME), using the app logo. User, 2026-12-01.
3. Create Superadmin account screen (first run): UI rework to match the new wizard look (bigger sheet, warm first-person copy, same fonts, EN/Taglish). User, 2026-12-01.
4. Fonts: adopt the install site's fonts in the app: Bitter headings, Atkinson Hyperlegible body, Kalam (handwritten, like the site's "Big apps don't do a teacher's paperwork." tagline) for the wizard typewriter greeting and part intros. Self-host from ~/SmartSchoolInstallationWeb/assets/fonts.
5. Wire setup/wizard.blade.php to lang/*/wizard.php keys (Taglish).
6. Verify Arch VM: reinstall, then http://<vm-ip>:8000 from laptop (start script fix d52b27e).
7. Group 3 (docs/MASTER-TASK-2026-12-02.md). Portfolio LAST.

## Quick audit 2026-12-01 (end of session)
- composer audit: no advisories. npm audit (prod): 0 vulnerabilities.
- Unescaped Blade `{!! !!}` (19): all static help text, icons, or values passed through e() (allocation stepper). No user data found.
- Raw SQL: only one selectRaw with a bound parameter (DbHealthService). OK.
- Full suite 418/418 green after Group 2 merges.
- Still to audit next time: rate limits on new endpoints (setup draft, attendance JSON autosave), access logging for sensitive records, CSP on new dialog/feedback JS in a real browser.

## Session 2026-12-01 (evening) — user request
- Wizard welcome: ONLY the first page ("Kamusta! Mabilis lang 'to, pramis…") shown full screen, short and calm; the dense parts list / 3 info columns / step rail are gone from the welcome. App behind the wizard is blurred (backdrop blur) while in the setup wizard.
- Filipino labels are too deep ("Pamamahala ng mag-aaral", "Talaorasan", "Akyat sa susunod na grade"…). Switch to everyday Taglish; keep English for common terms. Fewer details per screen.
- Then the rest of TODO above + Group 3 of MASTER-TASK. Agents: max 2 (machine limits), commit every sub-step.

## Added 2026-12-01 (late)
- Subjects & grading wizard part: split into tabs (Weights / Periods & honors / Grading scale); honor levels as 5 stage checkboxes with expand; one save for all tabs.
- System health: buttons instead of terminal commands ("Start it" for scheduler + queue worker, "Back up now"); auto-start scheduler/queue with the app on LAN installs; admin-only, logged, throttled.
- Live chat delivery choice in the setup wizard (and Settings): (1) Simple refresh every 2 s (current, nothing to run), (2) Reverb (built-in instant chat server, auto-started), (3) Your own WebSocket service (Pusher-compatible host/key/secret, secret encrypted, Test connection). Show advantages/disadvantages for each; fall back to refresh if the live server is down.

## Audit 2026-12-01 (end of session, 95% limit)
- BUG: resources/views/college/{builder,enrollment,settings,students}.blade.php are missing; CollegeController pages return 500. Check git history (`git log --all -- resources/views/college`) to restore, else rebuild.
- BUG (from guides agent): Nav shows "Sign Mode" and "Grade approvals" to every head account, but the pages 403 unless the head has a department. Fix Nav or controllers.
- Not browser-checked yet: chat live mode (Reverb/Echo, typing, drag, badge), "Show me" spotlight, conference live preview, System health Start buttons.
- Full suite not run since Group 3 merge; run first.
- WIP branches pushed to origin: payments (worktree-agent-aa52d89f533fab1e1), college enrollment (aa56a85c251551938), data migration (aea851842831af7fe), mobile QR (aafcfd10131e22124). Finish, test, merge.
- English-only leftovers: System health "seconds ago", conferences form labels, journey Quiz/Project/Exam labels, session-template labels, roles tree, school-setup heading.
- 404 for unknown routes may render in English for Filipino users (locale middleware not run).

## Decided 2026-12-02 (user)
- Access-log retention (student_view / sensitive_*): Superadmin setting (keep forever or delete after N years), not hard-coded.
- Graduates: Superadmin chooses per school — keep full record / keep minimal (name + date graduated only, rest purged) / delete after N years. Nightly prune job applies it; audit each purge (RA 10173).
- PayMongo test payment: move to the END of the to-do list (no test keys yet).
- Fix: SchoolTest::test_setup_wizard_steps_save_and_can_be_skipped failed after merging college wizard part (check new 'college' wizard step).

## Review findings 2026-12-02
Verified findings in docs/review-findings-2026-12-02.jsonl (journal of review workflow). Top: [high] CollegeEnlistment::blockOfferings lacks program_id filter -> student can enlist in other program block; [med] adviser cannot open college.enrollment page; [med] syncElectives case-sensitive codes; [low] ElectiveGroup N+1.
