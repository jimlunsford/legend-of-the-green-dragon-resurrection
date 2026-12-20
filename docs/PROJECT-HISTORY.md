# Project history

The project's history as `CLAUDE.md` told it, moved here word for word in maintenance task 27 (2026-12-20) so that
`CLAUDE.md` holds the rules. Every rule stays in `CLAUDE.md`; this file holds the story behind them. `ROADMAP.md` is the
plan and its progress, and each task's record is its `docs/history/maintenance/MAINT<N>` file.

## Phases 3 and 4

Phase 3 is complete, merged into `main` at `0d078dff49e790339e0ab0aefdf5b35478bf6419` (PR #1, normal merge commit,
2026-10-23). Phase 4, Release foundation, is complete: its last item, the output buffering fix, was accepted at
`8b33edfc8b9cf2f04661d5023011e704a21b485f` (Modern core 40958421349, all 12 jobs; Baseline integrity 40958422672).

## The releases and test builds

After `1.0.0`, bug fixes only (Jim, 2026-11-13) until Jim reopened the project for `1.1.0` on 2026-11-30. Phase 6,
Release readiness (2026-11-06 to 2026-11-21; Jim chose it on 2026-11-05), is complete: five test builds (`v1.0.0-rc.1`
to `v1.0.0-rc.5`, pre-releases), then `1.0.0`, which Jim cut on 2026-11-21 with the release cut workflow as a full
GitHub release marked Latest (tag `v1.0.0` on `5e97a55`; record in `docs/history/phase-6/PHASE6-TASK33-1.0.0-VERSION-20261121.md` and
`docs/history/phase-6/PHASE6-TASK34-20261121.md`). `main` was `1.1.0-dev` (maintenance task 4) until maintenance task 9 set
`1.1.0-rc.1`, the first test build of `1.1.0`, before the admin area overhaul (Jim's decision of 2026-12-01). CI
accepted it at `380b0de`, and on Jim's "start it" (2026-12-01) the release cut workflow made the tag `v1.1.0-rc.1` and
its pre-release (run 46782206307, 2026-12-02T00:50Z; `/releases/latest` stays `v1.0.0`); Jim's server test of it passed
on 2026-12-01, on PHP 8.4 with MariaDB 10.11.14 (record in `docs/history/maintenance/MAINT9-20261201.md`, "Acceptance and the 1.1.0-rc.1
cut", and `docs/history/maintenance/MAINT10-20261202.md`). `main` stayed `1.1.0-rc.1` until maintenance task 18 set `1.1.0-rc.2`
(2026-12-04), the second test build; CI accepted it at `13a8da3`, Jim cut it on 2026-12-04 (release cut run 47306870539,
tag `v1.1.0-rc.2`, a pre-release) and his server test of it passed (record in `docs/history/maintenance/MAINT18-20261204.md`, "Acceptance
and the 1.1.0-rc.2 cut"). Maintenance task 19 set `1.1.0-rc.3` (2026-12-04), the third test build; CI accepted it at
`5386b90`, but it is not cut there: it is cut once, at maintenance task 22f's commit, on Jim's "start it" after CI
accepts that commit (Jim, 2026-12-04 and 2026-12-05; first planned at task 22's commit, `e9faf7c`, which CI accepted,
then moved to 22b so that the Debug output staff flag's fix is in it, to 22c, after CI accepted 22b's `9499a4f`, so that
the Developer flag's event triggers work in it, to 22d, after CI accepted 22c's `a7f5775`, so that the three items 22c
found and did not change are fixed in it: known items are fixed now, not deferred, to 22e, after CI accepted 22d's
`73df037`, so that the four items 22d found and did not change are fixed in it, and to 22f, after CI failed 22e's
`19f355c` on its new test's own helper, so that the failure and the two items 22e found and did not change are fixed in
it: known bugs are fixed before `1.1.0`). CI accepted that commit, `29161f1`, and on Jim's "start it" (2026-12-05) the
release cut workflow made the tag `v1.1.0-rc.3` and its pre-release (run 47540290037; `/releases/latest` stays
`v1.0.0`); Jim's server test of it passed the same day, upgraded from `1.1.0-rc.2` (record in
`docs/history/maintenance/MAINT22F-20261205.md`, "Acceptance and the 1.1.0-rc.3 cut"). Maintenance task 23 set `1.1.0` (2026-12-05), the
release after the three test builds, with the lift of the public hosting restriction (Jim's decisions of 2026-12-05;
`docs/history/maintenance/MAINT23-1.1.0-VERSION-20261205.md`); CI accepted it at `075fb1b`, but it is not cut there: it is cut, as a full
GitHub release marked Latest, at maintenance task 23b's commit, on Jim's "start it" after CI accepts that commit (Jim,
2026-12-05: the tag message and the package's `INSTALL.txt` are plain text, so they carry the status in the same words
with no Markdown, fixed before the cut because a tag message is permanent; `docs/history/maintenance/MAINT23B-20261205.md`,
`docs/VERSIONING.md`, `docs/RC-CUT-CHECKLIST.md`). CI accepted that commit, `91b7b3d`, and on Jim's "start it"
(2026-12-05) the release cut workflow made the tag `v1.1.0` and its full release, marked Latest (run 47575140154;
`/releases/latest` is `v1.1.0`; record in `docs/history/maintenance/MAINT23-1.1.0-VERSION-20261205.md`, "Acceptance and the 1.1.0 cut", and
`docs/history/maintenance/MAINT24-20261205.md`). Maintenance task 24, the first commit after the tag, set `1.1.1-dev`
(`docs/VERSIONING.md`).

## Before `1.1.0`

Before `1.1.0` (Jim, 2026-12-01): SMTP is tested against a real mail service, and the update check's daily result is
seen on a server; the update check's was seen on Jim's server on 2026-12-02, and SMTP passed on a real mail service on
2026-12-04 (on `1.1.0-rc.2`). It found no sender name in `From`; maintenance task 19 added it (Jim's decision of
2026-12-04), and Jim's retest of one test mail's From header on `1.1.0-rc.3` passed on 2026-12-05. There is no `1.0.1`:
the fixes made since `1.0.0` (maintenance task 2 onward) ship in `1.1.0`, which adds only the tasks Jim names (his plan
of 2026-11-30 in `ROADMAP.md`, "1.1.0": the limits on sign-ups, commentary and player mail, the fixes of his decisions
J4 to J7, SMTP mail, an "update available" notice for administrators with no self-updater, and an admin area overhaul).
No new gameplay or art.

## The numbering of the `1.1.0` tasks

Numbering from 8 on (Jim, 2026-12-01): 8a is the read-only admin area survey (`docs/history/maintenance/MAINT8A-20261201.md`), 9 is the
`1.1.0-rc.1` version commit, 10 is CI coverage (the upgrade from the latest full release and the MariaDB 10.11 leg), 11
is Game Settings, 12 its follow-ups (Jim, 2026-12-02), 13 is the staff shell and navigation, 14 the dashboard, and from
15 the rest of `1.1.0` is merged by staff section (Jim, 2026-12-03): 15 Players (accounts, bans, petitions and
moderation), 16 World, 17 Game and Records, 18 Docs and `1.1.0-rc.2` (the docs task, J1, among them), 19 the sender name
in mail and `1.1.0-rc.3` (Jim, 2026-12-04), 20 the server questions for one-way staff actions, 21 the account editor, 22
the in-game About and License pages, the documents and the rc.3 notes, 22b the Debug output staff flag's fix and the
rc.3 inputs again, 22c the Developer flag's event triggers and the rc.3 inputs again, 22d the debug output's color
codes, the trigger table's layout, inactive secured events in the trigger list and the rc.3 inputs again (Jim,
2026-12-05), 22e every turned-off event in the trigger list, the normalized chance, `synctable()`'s needless changes,
`debug()`'s arrays and the rc.3 inputs again (Jim, 2026-12-05), 22f task 22e's CI failure, the data cache's shared event
entry, `enum` and `set` values' case and the rc.3 inputs again (Jim, 2026-12-05), then the rc.3 cut and Jim's server
test (2026-12-05), and 23 the `1.1.0` version commit, with the lift of the public hosting restriction (Jim, 2026-12-04
and 2026-12-05), and 23b the status wording without Markdown in the plain-text places, the unused tap-target selector,
the shard table's entries and the `1.1.0` inputs again (Jim, 2026-12-05), then the `1.1.0` cut (2026-12-05), and 24 the
first commit after the `v1.1.0` tag: the cut recorded and `main` to `1.1.1-dev` (Jim, 2026-12-05).

## The admin area overhaul's build order

Build order: Game Settings; the shell and navigation; the dashboard; accounts and bans; petitions and moderation; the
content editors' lists and row actions; modules, game log, stats and referrers; admin docs. Since 2026-12-03 the steps
after the dashboard are merged by staff section, as above.

## Earlier serialized state counts

94 / 48 / 39 / 54 / 1 at `5bdba80`; 91 / 44 / 38 / 52 / 1 at `c00f2d1`; 94 / 45 / 38 / 55 / 1 from `54e22e6`, recounted
at the merge gate.

It was 85 / 44 / 38 / 46 / 1, recounted at maintenance task 21 (2026-12-04), which added one ScalarState read in
`lib/account_stored_values.php` (the account editor's stored values); 84 / 43 / 38 / 45 / 1, recounted at maintenance
task 18 (2026-12-04) at `09a380e`; 83 / 43 / 38 / 44 / 1 after `src/Security/PaymentInfo.php` was removed with
`paylog.php` (2026-10-24; 84 / 44 / 38 / 45 / 1 after `lib/mail.php` was removed), until Phase 6 task 26 (`8ab8888`)
added one ScalarState read in `lib/newday_daily.php`.
