# CLAUDE.md

Standing rules for Claude Code sessions in this repository. Read this first. A task prompt overrides this file only where it explicitly says so.

## Project

Legend of the Green Dragon - Resurrection. A modern continuation of LoGD 1.1.2 DragonPrime Edition on supported PHP and databases, in PHP on this codebase so that other people can host it.

The project's history (the phases, the releases and test builds, and the numbering of the `1.1.0` tasks) is in `docs/PROJECT-HISTORY.md`; `ROADMAP.md` and the `docs/history/maintenance/MAINT<N>` records hold the rest.

Current phase: Released (1.1.0, 2026-12-05, the latest release; 1.0.0, 2026-11-21). `main` is `1.2.0-rc.1` since maintenance task 43, for the tasks Jim names. New gameplay comes only from the modules Jim admits by name and from the changes a task prompt names (Jim's decisions of 2026-12-18 and 2026-12-19, maintenance task 26). New art is made only when a task prompt names it (Jim's decision of 2026-12-21, which ended the rule against new art). The public hosting gates are two lists since task 18 (Jim's decision J1): the project's gates in `docs/SECURITY-STATUS.md` and the host checklist in `docs/HOST-GUIDE.md`, section 14; keep no third list. Every project gate is met, and since maintenance task 23 the public hosting status is Jim's wording, word for word wherever it is stated (his decisions of 2026-12-05): **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met (docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server before opening a game to the public. **No independent security review** has been done. In the plain-text places (a tag message, the package's `INSTALL.txt`) it is the same words in the same order with no Markdown (Jim, 2026-12-05, maintenance task 23b). `project.json`'s `public_game_hosting_approved` is true from `1.1.0`, and `commercial_use_approved` stays false, the license being noncommercial (`scripts/validate-project.py` holds both). The independent security review stays undone (J2). The sessions' own rule is unchanged: a session never deploys or hosts (the hard exclusions below), and Jim does all server work. Each task is one Jim names; its number comes from his brief. Work after `1.0.0` is numbered "Maintenance task N", and its evidence doc is `docs/history/maintenance/MAINT<N>-<YYYYMMDD>.md` (Jim, 2026-11-30; the first is `docs/history/maintenance/MAINT1-20261130.md`). A release after `1.0.0` is cut the same way, only on Jim's go: the version commit, CI's acceptance, then Jim runs the release cut workflow. The release itself (tag, GitHub release, hosting, deploy) stays excluded until Jim says go. Work only on what a task prompt names.

The admin area overhaul (Jim's decisions of 2026-12-01; `ROADMAP.md`, "1.1.0"): the survey's direction B, one staff shell with side navigation and no character panel, a home dashboard, and Settings grouped by task with search, with direction C's setup checklist on the Settings page. Keep these rules in that work:

- The staff shell's footer is the game's own footer, made by the same code and passing the same checks: the credits and license block, the View PHP Source link, the attribution line and the safe frame.
- Retiring a dead settings row comes with an upgrade step, so a fresh install and an upgraded one hold the same data.
- The dangerous settings (ten in Jim's decision; nine since maintenance task 12 took `permacollect` off the form) are confirmed on a page from the server, never a browser dialog, that shows each change as old to new and what it will do, with counts where they are cheap.
- Every action that cannot be undone, a staff member's or a player's, asks on a page from the server (`resurrection_staff_question()`), never a browser dialog; an action that can be set back asks nothing (Jim, 2026-12-04; maintenance task 20 for staff actions, task 21 for the player's own and the browser question's removal, task 22 for a clan founder's Step down; `docs/UI-DESIGN-SPEC.md`, "Staff screens: the pattern"). Two that cannot be undone don't ask, by Jim's own decisions: spending a dragon point, and deleting letters picked together.
- The pronoun help is fixed in its text, never in the codes: existing taunts and master lines depend on the codes.
- The settings search works with JavaScript off (the server finds, since maintenance task 78) and within the content security policy.
- Direction C's queue and player case files are a candidate for a later release, not `1.1.0`.

Phase 5, Resurrection UI (2026-10-30 to 2026-11-05; complete, accepted at `4f66f61`), replaced all 1.1.2 skins with one dark fantasy UI and original art: what it changed, task by task, in `docs/history/phase-5/PHASE5-SUMMARY-20261105.md`; tasks and status in `ROADMAP.md`; the design contract any UI change builds to in `docs/UI-DESIGN-SPEC.md`.

Direction (Jim, 2026-10-30; `docs/history/phase-5/PHASE5-TASK1-DIRECTION-20261030.md`):

- Gameplay, balance, text and UI change only when a task prompt says so. Record every change from 1.1.2 in docs: old behavior, new behavior, and why. Check the historical tag for the old behavior first.
- Fix security and runtime defects whenever found, recorded the same way.
- One new UI replaces all skins. When it lands, every 1.1.2 skin in `templates/` and skin selection are removed, in the task that says so.
- The game gets original SVG art (scenes, creature portraits, item and stat icons, race portraits), drawn by Claude for Jim / Phoenix 2:33 LLC.
- A clean-room rewrite under AGPL-3.0-or-later is a possible future, not started. Do not start it.

The release itself (hosting, tags, GitHub releases, an image) stays excluded until Jim says go. Modules from the archive (`jimlunsford/lotgd-modules`) are in scope (Jim, 2026-12-18), each admitted one at a time, only when a task prompt names it, through the review, the component record and the certification (`docs/MODULE-POLICY.md`, `docs/LICENSING-AND-PROVENANCE.md`, `docs/MODULE-AUTHOR-GUIDE.md` section 9); the first is Deimos' Haberdashery (Jim, 2026-12-19, maintenance task 26), the second Multiple Cities, installed off (Jim, 2026-12-19 and 2026-12-20, maintenance task 28). Advertising, mightyblogs, charrestore, TopWebGames, payment modules, remote integrations and developer utilities stay out.

## Licensing

- The core stays CC BY-NC-SA 2.0. The original credits stay, visible on every page (the copyright line and license block the templates must carry). `LICENSE.txt` and `README.txt` each start with a short note saying what the file is (Jim, 2026-12-20, maintenance task 29); below it, the authors' text stays byte-identical to `historical-source-1.1.2`.
- Jim's original art goes in `assets/` under CC BY-SA 4.0, with its own LICENSE file. That file is created in the art task, not before.
- Jim's standalone code, shipped as a separate work, is AGPL-3.0-or-later.
- **Open question for Jim** (S9 was closed without counsel on 2026-11-12; this question is not decided): AGPL code bundled in this repository and run inside the NC core may leave hosts unable to satisfy both licenses. Until Jim decides, label no file AGPL.
- **Answered for Jim's own modules** (Jim's decision for maintenance task 31, 2026-12-20; `docs/LICENSING-AND-PROVENANCE.md`): a module Phoenix 2:33 LLC builds for the game, Jim's own work, is offered under either the GNU AGPL, version 3 or any later version, with an additional permission under its section 7 to convey and run it combined with LoGD 1.1.2 or a work based on it, or CC BY-NC-SA 2.0, as its user chooses. Its header gives the terms, and `LICENSE-AGPL-3.0.txt` holds the AGPL's text. Every module Jim builds for the game carries that header; Resurrection's changes to the core stay under the core's license. They are two: Thornquill's Gallery (`modules/gallery.php`, maintenance task 31) and The Lodge's Book (`modules/lodgebook.php`, maintenance task 87). The first Crier's Board was a third, until maintenance task 101. The open question above stands, as written, for any other AGPL code.
- Fonts and other third-party files keep their own licenses (for example SIL OFL for the UI fonts), recorded in `docs/THIRD-PARTY-LICENSES.md`.
- The Resurrection attribution line, "Resurrection: Copyright (c) 2026 Jim Lunsford. A Phoenix 2:33 LLC Project." (links to https://jimlunsford.com for "Jim Lunsford" and https://phoenix233.com for "Phoenix 2:33 LLC"; the words since Jim's decision of 2026-12-20, maintenance task 34), stays in the template's `footer` and `popupfoot`, on its own line under the 1.1.2 credit line. No task removes, hides, shrinks or weakens it or its links (the project's own rule for its tasks). `NOTICE` ("Resurrection") states the credit as section 4(d) of CC BY-NC-SA 2.0 describes it (S9 closed by Jim's decision, 2026-11-12: no legal counsel).
- `prepare_template()` checks the template on every change of the file: 1.1.2's required tags, its XOR copyright tag enforcement and `common.php`'s `$copyright` / `$license` XOR checks (kept exactly; never weaken or rename them), and the attribution line with both exact links in both `footer` and `popupfoot`. A template that is missing, unreadable or fails any check is replaced by the safe frame in `src/Ui/SafeFrame.php`, which carries the credit line, the license block and the attribution line; the notice goes to superusers and the error log (`docs/history/phase-5/PHASE5-CLOSEOUT-20261105.md`). Keep the safe frame in code, not under `templates/`, and keep it passing those checks.

## Working branch

- Work on `main`.
- PR #1 is merged and closed.
- Keep `modernization/core-modernization` as a historical branch. Do not delete it or push to it.
- Do not create branches or PRs unless a task prompt says to.
- Never reset, rebase, squash, force-push, or rewrite published history.
- One task produces at most one coherent commit, unless the task prompt says otherwise.
- Publish with a normal non-force `git push`.

Before publishing:

1. Verify the working tree is clean except for intended changes.
2. Verify the remote `main` head matches the task's expected starting SHA. If it moved, STOP and report. Do not overwrite.

## Historical integrity

These must never change. Verify them in every task that publishes.

- Tag: `historical-source-1.1.2`
- Annotated tag object: `51cab4fbe58a234651a3177a56289b18bc152b4d`
- Source commit: `bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`
- Source tree: `4013a0ccc5227e87cd7a22de00b7c322d7aa237c`
- 417 historical files, 11 preservation commits

Use the historical tag to check original behavior. Never modify it.

## Hard exclusions

Never, in any task:

- Touch `vps1.phoenix233.com`
- Deploy, release, tag, or publicly host
- Perform penetration testing, network scanning, credential discovery, or investigation of external systems
- Import a module from the archive (`jimlunsford/lotgd-modules`) unless a task prompt names it
- Adopt or rewrite in a framework (React, Vue, Laravel, Symfony) unless a task prompt says so
- Re-enable a disabled surface: LoGDnet, SQL/PHP console, historical payments, source viewer, legacy recovery
- Do not build a 1.1.2 database migration; installs are fresh only.

Do not start a subsystem the task prompt does not name.

## Versioning

- Resurrection has its own numbers, `MAJOR.MINOR.PATCH`. They do not continue 1.1.2's.
- The first release is 1.0.0. Test builds are `1.0.0-rc.N`.
- Every release must upgrade cleanly from the one before.
- A new setting written by the fresh install, or any other change to the installed schema or rows, needs an upgrade
  step in `upgrades/` (the rules in `upgrades/README.md`) in the same commit. A released database must upgrade to
  exactly what a fresh install gives (Phase 6 task 18's fix: its three sign-in limit settings shipped without one, and
  `0002-signin-limits.php` added it).
- When a task changes the installed schema or rows (an upgrade step, or a setting the fresh install writes) or the
  version, run the release upgrade check locally in both its modes before the push, the same way CI does: on an empty
  test database, `python3 scripts/release-upgrade-check.py` and then
  `python3 scripts/release-upgrade-check.py --release-ref HEAD`, with `RESURRECTION_TEST_DB_HOST`,
  `RESURRECTION_TEST_DB_USER`, `RESURRECTION_TEST_DB_PASSWORD` and `RESURRECTION_TEST_DB_NAME` set. Both must pass.
- No 1.1.2 server will be upgraded. All installs are fresh.
- Do not change a version string unless a task prompt says to.

## Configuration file

Which database configuration file the game, `scripts/install.php` and `scripts/upgrade.php` use (Phase 6 task 3, S12; `src/Configuration/ConfigLocation.php`):

1. `LOGD_DBCONNECT` set (not empty): that absolute path, and only it. A `dbconnect.php` in the game's directory is ignored. Missing: the game shows the not-installed page and the installer writes the file there. Unreadable, damaged, or not an absolute path: the S4 operator page (503). A command given another path is refused.
2. `LOGD_DBCONNECT` unset or empty: `dbconnect.php` in the game's directory, as before. A command's path argument works as before.

Keep this order. Never let a docroot file win over `LOGD_DBCONNECT`.

## Install, upgrade and maintenance services

Since Phase 6 task 5a each operation is one service, and the services are the one code path:

- `resurrection_install_run()` (`lib/installer/install_run.php`)
- `resurrection_upgrade_run()` and `resurrection_upgrade()` (`lib/upgrade.php`)
- `resurrection_maintenance_run()` (`lib/maintenance.php`)

The commands (`scripts/install.php`, `scripts/upgrade.php`, `cron.php`) and the web pages (`webcron.php`, `setup.php`) are thin front ends: they parse arguments or the request, read the environment, print and set exit codes or the response, and call the service. Change the behavior in the service, never in one front end. The commands' locks, lock names, JSON and exit codes stay as they are; their existing tests are the proof. The rule that their refusal texts stay word for word was for task 5a's refactor, whose tests proved it changed no behavior. A message may now change on purpose, in the same commit as the tests that pin it (Jim, 2026-11-13; Phase 6 task 17 made the four that named `docs/MODERN-INSTALLATION.md` link the host guide).

## Web setup page

`setup.php` (Phase 6 task 5b; `docs/history/phase-6/PHASE6-TASK5B-SETUP-PAGE-20261106.md`) is the browser front end over the install and upgrade services, for hosts without a shell. Keep these rules:

- It answers only while the game is not installed (no configuration file, or one whose database is empty) or its database is behind. Every other state is the empty 404 with no cookie. The mode is decided again on every request. The one exception is the maintenance choice on the install's last screen, which needs that install's grant.
- It never loads `common.php`. It always sends the enforced CSP, `Cache-Control: no-store` and `X-Robots-Tag: noindex`.
- Every change needs the token file `resurrection-setup.php` and the value it holds typed on the page:
  - The file sits beside the `LOGD_DBCONNECT` file when that is set, else in the game folder, never both.
  - Line 1 is the guard line, line 2 is `rzsetup-` plus 32 base32 characters, and an optional line 3 is exactly `https-terminated-upstream`.
  - It holds at most 128 bytes, is read with a bounded read and is never included.
  - It is refused when it has fewer than 12 distinct characters, is more than 60 minutes old or is more than 5 minutes ahead.
  - The value is compared with `hash_equals()`. The file is used once: it is deleted on success, and its key is recorded in `setup_tokens_used`.
  - Upgrade also needs an `SU_MEGAUSER` login and password and the backup box.
- Plain HTTP is refused unless `REMOTE_ADDR` is the machine itself. `X-Forwarded-Proto` counts only with the file's third line.
- Failures are capped at 10 in 15 minutes per token file: in `faillog` for an upgrade, in the guarded counter file for an install.
- The token, the passwords and the maintenance secret never go in a URL, log, error page, session or saved page. Mark parameters that carry them `#[\SensitiveParameter]`. A page that shows a secret once uses `resurrection_secret_output()` (`lib/pageparts.php`).
- Screens use the operator frame with the full credits. The credits are copied into `lib/setup/credits.php`, and `SetupCreditsTest` keeps them byte-identical to `common.php`'s. Every change is POST plus CSRF, with no inline script or style.

## Account mail

Account mail (S11; Phase 6 task 13a, `docs/history/phase-6/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md`, `lib/account_mail.php`,
`account.php`). Keep these rules:

- Every email goes through `resurrection_send_email()` (`lib/systemmail.php`). Nothing else calls `mail()`;
  `MailMessageTest` fails otherwise. Its headers stay fixed, and no player or request value goes into one.
- A link in a mail comes only from `resurrection_server_url()` (the `serverurl` setting), never from `Host`,
  `SERVER_NAME` or any other request value. Account mail needs an `https` server URL.
- A token is 32 random bytes, base64url. Only its SHA-256 hash is stored. Its shape is checked before any lookup; it is
  bound to its purpose, account, address and `authversion`, expires, opens at most 5 times and is used once.
- Every parameter that carries a token, or a mail body that holds one, is `#[\SensitiveParameter]`.
- `account.php` takes the token out of the request before `common.php` runs and exchanges it for a session grant and
  a 303 to a clean address. A token never goes in a page, a log, a session, a saved page or a referer record. Every
  link that cannot be used gets the one fixed 400 page.
- Limits are keyed on `REMOTE_ADDR` only, never a forwarded header, and count every request whether or not an account
  matched.
- The switch turns on only when every condition holds; turning it off is always allowed. `requirevalidemail` reads as
  on only while account mail is effectively on (`resurrection_locked_settings()`, task 13c); never make it hold
  without account mail, or nobody could sign up and confirm.
- Password recovery (task 13b, `lib/account_recovery.php`): every forgot-password request that passes CSRF gets the
  same page, status, headers and cookies, whatever it matched. Its work (limits, lookup, token, mail) runs after the
  page is complete (`resurrection_account_after_response()`), with the 1.5-second floor where the server cannot finish
  a response early. A recovery mail goes only to an address verified for the account. `account.php` pages show no
  time-dependent footer (`RESURRECTION_QUIET_FOOTER`); keep them free of anything that differs per request.
- Verification and the address change (task 13c, `lib/account_verify.php`, `lib/prefs_email.php`): an address is
  verified only while `emailverified` equals `emailaddress`, so any change leaves it unverified. `saveuser()` never
  writes `emailaddress`, `emailverified` or `emailvalidation`; an address changes only through Preferences' section
  (the current password, the anchored check, `blockdupeemail`; while account mail is on only by a confirmed link to
  the new address) or the user editor. Every confirm page acts only on a POST. While account mail is on, notification
  mail goes only to verified addresses (`resurrection_account_mail_notify_allowed()`).
- Tests and CI never send mail. Every test web server runs with a mail capture (`tests/tooling/mail_capture.py`;
  `start_php_server()` refuses one without); PHPUnit runs with `sendmail_path=/bin/false` (CI's `ini-values`;
  `MailCaptureGuardTest` and `test_mail_capture.py` fail otherwise). A test that needs a message uses a capture.

## The one feed

Jim's decision of 2026-12-31: everything players say in the open becomes one feed (maintenance task 95 is its ground, `lib/posts.php`, `docs/history/maintenance/MAINT95-20270101.md`; task 96 gave every talk the same post, `lib/post_view.php`, `docs/history/maintenance/MAINT96-20270101.md`). A line is a row of `commentary`, a post is a line that answers nothing, a reply is a line that answers a post. What is said at a place shows there and in the feed, and every line can be liked and answered and its author followed, the same everywhere. His rules:

- **Public, and so in the feed:** the village and the races' villages, the inn, the gardens, the Dark Horse's tables, the talk under the Message of the Day and the clans' waiting area. Since maintenance task 97 also eight pages that show no talk, where a post from the feed goes while its author is there, by the names the village's links give them: the forest (`at-forest`), the healer (`at-healer`), the bank (`at-bank`), the weapon shop (`at-weapons`), the armor shop (`at-armor`), the stables (`at-stables`), the training yard (`at-training`) and the mercenary camp (`at-mercenaries`). What is said from them shows in the feed alone, and Moderation lists it. A closed place stays closed: a clan's hall, the Rock, the Hunter's Lodge, the Shades with the gypsy's tent, Staff Chat and a petition's notes. They get the same posts, on their own page alone. A place that isn't on the public list is closed, and no module opens one of the game's closed ones, or takes or renames one of the eight.
- **Anyone can post, from level 1.** 280 characters everywhere. A public post stays until its author takes it down, staff remove it or the character is deleted; a closed place's lines go after 180 days. The dead read the feed and can like, and can't post or answer there; they speak in the Shades and under the Message of the Day.
- **Replies are one level deep**, at most 50 to a post. Follows are one-way, at most 500, and whom somebody follows is theirs alone: in no log, no cache and no answer but their own, and so are blocks and reports. Blocking tells nobody: that is why a block takes the blocker's own follow away and leaves the other's of them where it is, showing nothing, so that no button on any page changes for the other (maintenance task 99; both follows went until then). A report hides nothing by itself. Nobody gets game mail for a reply.
- **It is part of the game**, built on what the first Crier's Board, a module, took from Bonumark Stream, and not a module.
- **Seven tasks, in this order** (Jim, 2027-01-01): the ground (task 95); the same post in every chat; the feed and its button; a player's page; the staff's side; @Name; and the board's module goes, its data moved. All seven are done: each of the fourteen places to talk and each race's village has the same post, box and foot, a line holds 280 letters, `postinglimit` is gone, what is said at a public place stays, and the feed is a page (`feed.php`, `lib/feed.php`, `docs/history/maintenance/MAINT97-20270101.md`) with its button on every page that has Mail's, and a player's page (`bio.php`, `lib/player_page.php`, `docs/history/maintenance/MAINT98-20270101.md`) is their profile: a banner, a motto, a few words, links, how many follow them, everything they said in the open, and a post they pinned, all of it put there on one page, Edit Your Page, and what staff do about all of it is one page, Moderation (`moderate.php`, `lib/moderation_list.php`, `lib/moderation_acts.php`, `docs/history/maintenance/MAINT99-20270101.md`), and "@Rowan" in a line calls Rowan (`lib/post_names.php`, `docs/history/maintenance/MAINT100-20270102.md`), and the module The Crier's Board is gone, with what players said and did there moved into the feed's tables (upgrade step `0024-the-old-board-goes`, `docs/history/maintenance/MAINT101-20270102.md`): `feed.php` is The Crier's Board.

A post is drawn by one function, `resurrection_post_whole()`, in `viewcommentary()` and in the chat feed's answer, and a line is taken by one box, `talkform()`'s: no page has a talk of its own (`tests/tooling/test_no_talk_of_its_own.py`). Every press is a POST with CSRF to the address the place's box posts to, taken in `addcommentary()`, and goes through `lib/posts.php`. Every query that shows a player what players say, or counts it for one, uses the one rule, `resurrection_posts_shown()` on `resurrection_posts_from()`. The staff's lists show every line. Who may act on a line and who may speak at a place are `resurrection_may_act()` and `resurrection_may_speak()`, and nothing else decides it.

The feed is a paper: it opens from any page, outside forced navigation, and changes nothing of the page the player left. Each list of it is the one rule and the public places (`resurrection_feed_open()`). On Following, nothing in an address, the access log or a referrer names a post or a followed player. The number on the button is the player's alone: it is in no kept page and in nothing staff see (`resurrection_mark_shown()`). A line and a reply are asked the same questions, in the same order.

A player's page is a paper too, from everywhere, and no link to it is ever allowed or has `ret`. Two presses on it lead into the game, the clan's name and staff's Edit User, and each is there only while the page the player left allows the village, the clans or Staff Home. What a player put there is a row of `account_pages`, their own words are `accounts.bio`, and the portraits come from a module by hooks: the core knows none of them. Where somebody blocks the reader, their page is that of a player who never said anything, and nothing on it says more. Its counts are what the reader may see. A motto or words that staff stopped show on nobody's page, with nothing in their place.

The staff's side (maintenance task 99) is Moderation's four tabs: Reported, Everything Said, Players' Pages and Record. The first three ask for `SU_EDIT_COMMENTS` and the last for `SU_AUDIT_MODERATION`, each on every request, and a tab somebody may not open isn't there. Everything is taken down with a reason its player reads in a letter from the game, one letter to a player for each press, that names no staff member, and everything staff took down can be put back. Nothing is taken down by one press: each asks why first. What waits for a staff member, in the list and in every number of it, is one rule, `resurrection_reported_from()`, by the place a line was said in, `resurrection_comment_theirs()`. Who reported something is for staff alone: in no letter, no kept page and no answer a player gets; and whom a player follows or blocks is in nothing staff see, a report's copy and the record among them.

A name in a line (maintenance task 100): "@" and a player's name as the game shows it, without the title and the colors, calls that player, where a player typed it at a public place. The name is a link to their page, and the
line stands in their Replies and counts on their Feed button; nobody gets game mail for it. It is asked once, when the line is kept (`resurrection_names_called()`), and written down in `commentary_names` in the same transaction;
what is shown is found by that table and the words together, never by the words alone, and nothing looks through old lines. A name two players show, one that isn't letters and digits alone and a locked player's call nobody, and the
sign-in name never does, in no answer and no refusal. At a closed place a name does nothing at all: no link, no list, no row, no number. A block is asked when somebody reads and not when somebody writes, so neither the link nor the list of players
under the box changes for one. The list is asked for by a POST, so no address names a player, and it shows nothing that the warriors' list doesn't show to everybody. Whom a line calls is in nothing staff see beyond its words.

## Tests

- Never remove, skip, or weaken an existing test to get a pass.
- Prefer fast tests: PHPUnit, static/inventory tests, narrow helper tests.
- Add HTTP tests only when needed. Each one adds to a shard's runtime.
- A new test should fail without the fix and pass with it. Show both.
- Do not claim a result you did not run. Local results are supporting evidence only. Supported acceptance comes from CI.
- Never weaken a correct production guard to make a test pass. When a test hits a real 409 or rejection, check the fixture first. Past failures came from fixtures in invalid states, not from bad guards.
- PHPUnit runs the files in name order on an empty database, and `FreshInstallTest` installs it. A PHPUnit test that
  needs the installed database must sort after `FreshInstallTest` (the account mail tests are `Mail*Test` for that).
- Tests and CI never ask GitHub or any other outside host (maintenance task 7's update check). `FreshInstallTest`
  checks that the fresh install has the check on and turns it off for the rest of the suite; a test that installs a
  fresh game and then runs daily maintenance turns it off first (`test_web_ops_http.py`); a test that runs a check
  names its own local HTTPS server and CA in the configuration file (`UPDATE_CHECK_URL`, `UPDATE_CHECK_CAFILE`), as
  `UpdateCheckTest` and `test_update_check_http.py` do.
- The LoGD game day rolls over every 24/`daysperday` hours: with the default 4 and the installer's midnight epoch, at 00:00, 06:00, 12:00 and 18:00 UTC. `FreshInstallTest`, which every CI job runs first, holds the clock (`game_epoch`, `tests/unit/GameClock.php`) for the rest of the suite and of its shard, so each has almost six hours of the game's day left; the tests that hold it for themselves, `test_web_application.py` among them, still do, and put back what they found. Tests that exercise New Day or rollover move the clock explicitly and restore it. Long-running tests must read the authoritative day from the application, not cache it.
- Keep failed CI runs on record. Never present a superseded run as acceptance.
- No test may skip in CI. A check that needs a tool CI lacks is a local script check, recorded in the evidence doc
  (Phase 6 task 17's CI fix: the favicon redraw is `python3 scripts/art/build_favicon.py --check`, not a test). The
  shard runner fails a shard with any skip, and PHPUnit runs with `failOnSkipped`. Baseline integrity is the one
  exception, by design: it runs every tooling test on the runner's PHP 8.3 with no database, so the tests that need
  PHP 8.4 or the database skip there, and each of them runs, unskipped, in its Modern core shard.
- A test that reads a PHP subprocess's output fails on any PHP message and shows both of its streams (maintenance task
  22f): its code throws on a message, as the game's own error handler does (`PHP_STRICT` in
  `tests/tooling/php_runtime.py`), and it reads the output through `php_output()`, `php_json()` or `php_line()` there,
  or, in PHPUnit, asserts the exit code and an empty stderr with both streams in the message.
- Before a push, run the new and changed tests with the local extras hidden, so a skip shows up locally: each Python
  test by its id from `tests/tooling` as `PLAYWRIGHT_BROWSERS_PATH="$(mktemp -d)" python3 -m unittest -v <id>`, which
  hides Playwright's browsers, with none skipped (a web test that logs in as WebPlayer runs after
  `test_web_application.WebApplicationTests.test_create_login_rotate_render_logout` in the same run, as the shard runner
  orders it), and PHPUnit as usual, which fails on any skip. Where a run of whole shards is called for, each runs as
  `PLAYWRIGHT_BROWSERS_PATH="$(mktemp -d)" python3 scripts/tooling-shards.py --shards 10 --shard N`, which fails on any
  skip (`python3 scripts/tooling-shards.py --shards 10` lists them).

Local verification, proportionate to the change:

- Focused PHPUnit and HTTP regressions for touched areas
- PHP lint
- Both PHPStan gates (`phpstan.neon`, `phpstan-new.neon`)
- Composer validate, install, audit
- Historical verifier and project validator
- Repository hygiene and whitespace

Local runs before a push follow "Local toolchain notes" (Jim's decisions of 2026-12-19 and 2026-12-20): the full PHPUnit suite and the affected Python tests, and the full local suite only where a task's prompt calls for it or for a release's version commit. CI runs the full suite on each leg it runs ("CI", below), and CI is the acceptance.

## CI

Supported matrix (the third leg since maintenance task 10, Jim's decision of 2026-12-01: production runs MariaDB 10.11, and Debian 12 and Ubuntu 24.04 ship it):

- PHP 8.4 / MariaDB 11.4
- PHP 8.5 / MySQL 8.4
- PHP 8.4 / MariaDB 10.11

Workflows: Modern core, Baseline integrity.

Which legs Modern core runs (Jim's decision of 2026-12-31, maintenance task 92; it replaces his decisions of three legs on every pull request, 2026-12-01, and of no sixth shard, 2026-11-20). `scripts/ci-legs.py` is the one place that names the legs and decides; no workflow's own lines do.

| When | What Modern core runs |
|---|---|
| A pull request | PHP 8.5 with MySQL 8.4 |
| A pull request that touches one of the files that need all three | all three legs |
| A push to `main` where `src/Version.php` changed | all three legs |
| Any other push to `main`, its files exactly those of the merged branch's head | none |
| Any other push to `main` | PHP 8.5 with MySQL 8.4 |
| Each night at 3:20 a.m. in Indiana, if `main` has moved since the last green night | all three legs |
| By hand | all three legs |
| Anything it can't work out | all three legs |

The files that need all three are `ALL_THREE_FILES` in `scripts/ci-legs.py`: the version, the upgrade, the install and web setup, the database layer, the files that define or build tables, Composer's two files, and CI itself. A new file that builds tables or writes SQL for one server alone goes on that list in the same commit, with its path in `tests/tooling/test_ci_legs.py`.

Modern core runs one `legs` job, then per leg one `checks` job, ten `http` shard jobs and one `result` job, the same jobs and the same suite on every leg: 13 Modern core jobs for one leg and 37 for three (21, three legs of 7, from maintenance task 10; 14 from Phase 6 task 9; 12 before that). `checks` runs the full PHPUnit suite; an `http` job runs only `FreshInstallTest`, the install its shard needs, then its shard. `scripts/tooling-shards.py` assigns every Python test to exactly one shard, and `tests/tooling/test_tooling_shards.py` fails if a test is dropped or doubled.

Acceptance:

- For a pull request: every job of the legs its files call for, and Baseline integrity.
- For a version commit: all three legs and Baseline integrity, on the merge commit. The release cut workflow checks the commit it is given for all three and Baseline before it writes anything (`scripts/ci-legs.py accepted`).
- A night that is red is a fault to look at, with its log, like any other.

Rules:

- Do not change the 60-minute timeout unless the task prompt says to. Never raise it to fit more tests. Keep every job under 21 minutes where you can: it is a guideline, not part of acceptance (Jim's decision of 2026-11-20). When the slowest nears it, refresh `tests/tooling/shard-durations.json` with `scripts/tooling-shards.py --refresh-durations` from every `http` job log of at least two runs, every leg.
- New tests are assigned automatically. Do not hand-edit shard lists.
- Plain `unittest discover` runs tests in name order, so a web test that needs WebPlayer must not rely on running after `test_create_login_rotate_render_logout` unless the shard runner orders it. Run local serial checks through `scripts/tooling-shards.py`.
- Do not rerun old workflows. Do not dispatch duplicates.
- After publishing, inspect each workflow once. Optionally once more later.
- A new push to a pull request stops that pull request's older run (`cancel-in-progress`), and nothing else is ever stopped: not a night's run by a merge, and not a version commit's run by the next merge. When a run is stopped, the previous candidate is accepted through the first accepted descendant, recorded as such.
- If Modern core is still running, STOP and report CI PENDING. Do not wait for the full suite.
- Acceptance requires every job of the legs due (above) and Baseline at SUCCESS, with actual totals. Never substitute predecessor totals.
- If a job fails, record the failing test, assertion, expected vs actual, and duration from the logs.
- If the log hosts are blocked, say so and ask Jim to paste the failing step's output. Do not guess.

## Roadmap

`ROADMAP.md` is the high-level plan. When a task closes or opens a checklist item, update `ROADMAP.md` in the same commit.

## Serialized state

Inventory (see `docs/SERIALIZED-STATE-AUDIT.md`): 89 sites, 45 files, 41 serialize writers/checks, 47 ScalarState reads, 1 centralized unserialize, recounted at maintenance task 101 (2027-01-02): since task 22e's count, task 56 added one `serialize()` in `lib/village_map.php`, task 79 made two ScalarState reads one, in `lib/stored_record.php`, task 91 added one of each in `src/Game/DragonCombatState.php`, and task 101 one `serialize()` in `upgrades/0024-the-old-board-goes.php`.

Recompute only if serialized-state source changes. Never change counts by assumption.

## Documentation

- Evidence lives in `docs/history/`, in the folder of its phase; a maintenance task's record goes in `docs/history/maintenance/`. The index, `docs/README.md`, lists every document.
- Append new evidence. Do not rewrite historical checkpoint entries. The one exception is a path: when a document moves, every path to it is updated to its new place, records included, and nothing else in a record changes (Jim, 2026-12-20, maintenance task 30; `tests/tooling/doc_moves.py`).
- Update docs only when facts change.
- `docs/SECURITY-STATUS.md` is a living record, one current row per security area, with the public hosting gates as a checklist (Phase 6 task 10, S13). A task that changes a security control updates that control's row, and the checklist if a gate moves, in the same commit. Where the record and the code disagree, the code wins: fix the record and list the fix in the task's evidence doc. Its "History (as recorded)" sections stay as written.
- `docs/MODULE-AUTHOR-GUIDE.md` tells module authors the rules (S10). A task that adds or removes a hook, or changes a helper, class, constant or setting it names, updates it in the same commit; `tests/tooling/test_module_author_guide.py` fails otherwise.
- Any statement of the credit or of what a host must do stays within the licenses (Phase 6 task 11, Jim's decision of 2026-11-12): the credit in the words of section 4(d) of CC BY-NC-SA 2.0 (4(c) is the noncommercial clause), the host's duties quoted from `LICENSE.txt` and the legal code, the template check and the safe frame described as how the software behaves, and no added term, condition or penalty. `tests/tooling/test_credit_wording.py` checks the shipped documents.

## Local toolchain notes

- The ondrej PHP PPA is blocked. Use the GitHub-hosted PHP builds that setup-php uses.
- Composer dist downloads may need GitHub auth. Fall back to source installs.
- Local MariaDB 10.11 works as a disposable test database, and since maintenance task 10 it is a CI leg (the official `mariadb:10.11` image). Supporting evidence only.
- PHPUnit expects an empty database, as in CI. Recreate the disposable DB before a full PHPUnit run.
- Whenever a task adds or changes PHPUnit tests, those tests must pass locally on both supported PHP versions, 8.4 and 8.5, before publishing (install the 8.4 build beside 8.5 and run `php8.4 vendor/bin/phpunit`). Task 10's tests passed on 8.5 and failed on 8.4 in CI: they used `Dom\ParentNode::$children`, which exists only from PHP 8.5.
- Local runs before a push (Jim's decision of 2026-12-19, maintenance task 27; it replaces his decision of 2026-12-03,
  which ran the full suite on PHP 8.4 with MariaDB 10.11 before every push; the full PHPUnit suite added by Jim's decision of 2026-12-20, maintenance task 29, after task 28's first commit passed its affected tests locally and failed SqlSweepTest in CI):
  - Every push: PHP lint, both PHPStan gates, the full PHPUnit suite on PHP 8.4 with MariaDB 10.11 on an empty database
    (about two minutes; its sweeps, such as SqlSweepTest, check every file), and only the affected Python tests: the new
    and changed tests and the tests for the touched areas, with the local extras hidden so a skip shows (Tests).
  - A new test is still shown failing without the change and passing with it (Tests).
  - The release upgrade check, both modes, only when a task changes the installed schema or rows or the version
    (Versioning).
  - The full local suite (all ten shards on PHP 8.4 with MariaDB 10.11, the new and changed tests on the other two
    legs, PHPUnit on PHP 8.4 and 8.5, the release upgrade check and the Baseline-style run) only where a task's prompt
    calls for it, and for a release's version commit.
  - CI runs the full suite on the legs its files call for ("CI", above) and is the acceptance.
  For each leg, put a folder first on `PATH` whose `php` is that version (the tests start `php` from `PATH`; Phase 6
  task 13a's fix: a test that passed on 8.5 failed on 8.4 in CI, where PHP 8.4's `mail()` prints no warning), start a
  fresh database of that leg's server, install it with `vendor/bin/phpunit tests/unit/FreshInstallTest.php`, then run
  the shards or the tests:
  `PATH=<folder whose php is 8.4>:$PATH RESURRECTION_TEST_DB_HOST=<MariaDB 10.11 host:port> RESURRECTION_REQUIRE_PHP=1 python3 scripts/tooling-shards.py --shards 10 --shard N`.
- PHPUnit needs `sendmail_path=/bin/false` locally too, and it can only be set at startup: put it in an ini file in a
  folder named by `PHP_INI_SCAN_DIR` (for example `PHP_INI_SCAN_DIR=":/path/to/ini"`). `-d` does not reach the child
  processes the tests start.
- Every local run uses CI's ini values (maintenance task 22f): the same ini file holds `error_reporting=-1` and
  `display_errors=1` beside `sendmail_path=/bin/false`, the three values of CI's setup-php `ini-values`, for PHPUnit,
  the shards, the release upgrade check and every other local run. Task 22e's new test passed locally, where the
  default `php.ini` hid the message, and failed in CI, where PHP printed a deprecation on the subprocess's stdout before
  its JSON.
- Run the Python tooling tests from `tests/tooling` or through `scripts/tooling-shards.py`. As root, the test servers
  run as `nobody`, so a copy of the tree, and the folder put first on `PATH` for a PHP version, must sit where
  `nobody` can read them (not under a mode-700 folder).
- Move temporary fixture/config leftovers out of the repo before lint and commit.
- Remove each local MySQL container's data volume with the container (`docker rm -f -v`). Leftover volumes filled the session disk and stopped MySQL from starting.

## Report format

End every task with a compact report:

1. Status line in caps (for example: CANDIDATE PUBLISHED, CI PENDING)
2. Starting SHA and whether it matched
3. What was found
4. Files changed, or "none"
5. Tests added or changed
6. Local verification results
7. Published SHA, if any
8. Remote main head
9. CI run IDs and states, if any
10. Historical integrity
11. Phase / public hosting verdicts
12. Exact next task

Then STOP.
