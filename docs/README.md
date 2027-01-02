# Documents

The documents for Legend of the Green Dragon - Resurrection. There are two kinds:

- **Living documents** are guides and references that describe the game and the project as they are now. A change to
  what they describe updates them in the same commit.
- **Records** are evidence of a task, a phase or a checkpoint, written when the work was done. They are kept as
  written: later facts are added to the end, never rewritten. The dated records are in `docs/history/` (see Records,
  below). When a record moves, every path to it is updated and nothing else in it changes.

The project's overview is the [README](../README.md); the plan and its progress are in [ROADMAP.md](../ROADMAP.md);
every release and test build, with its date and notes, is in [CHANGELOG.md](../CHANGELOG.md).
`tests/tooling/test_doc_links.py` checks that every file in this folder is listed here exactly once and that the links
in the living documents resolve.

## Start here

- [HOST-GUIDE.md](HOST-GUIDE.md): how to run the game on a web server, with a shell or with only a hosting panel.
- [RELEASE-NOTES-1.0.0.md](RELEASE-NOTES-1.0.0.md): the first release, `1.0.0`, released on 2026-11-21: what
  Resurrection is, what changed from 1.1.2 and since rc.5, how to install and upgrade, and the known issues.
- [RELEASE-NOTES-1.1.0.md](RELEASE-NOTES-1.1.0.md): the notes for `1.1.0`, the latest release, released on
  2026-12-05, the release after `1.0.0` (there is no `1.0.1`): what changed since `1.0.0`, how to upgrade from `1.0.0`
  and from the test builds, the known issues and the public hosting status.
- [RELEASE-NOTES-1.2.0-rc.1.md](RELEASE-NOTES-1.2.0-rc.1.md): the notes for `1.2.0-rc.1`, the first test build of
  `1.2.0`, which is what `main` is (its version set, and the build cut, on 2026-12-31): what changed since `1.1.0`, what changed in play,
  how to upgrade from `1.1.0`, the known issues and the public hosting status.
- [RELEASE-NOTES-1.2.0.md](RELEASE-NOTES-1.2.0.md): `1.2.0`, in progress. Its notes are written in its own version
  commit, from the test builds' notes.
- [CHANGES-FROM-1.1.2.md](CHANGES-FROM-1.1.2.md): every deliberate change from LoGD 1.1.2 that a player, administrator
  or host can notice: the old behavior, the new behavior and why.
- [HOW-IT-WAS-BUILT.md](HOW-IT-WAS-BUILT.md): who did what and when, by the Git history; how a task ran; the numbers
  with their sources; what the checks caught and what went wrong.

## Reference

Living documents.

- [ARCHITECTURE.md](ARCHITECTURE.md): a map of the code: the request path, `lib/` and `src/`, the template, modules,
  settings, upgrades, install, mail, daily maintenance, security, tests and CI.
- [MODERN-INSTALLATION.md](MODERN-INSTALLATION.md): play on your own computer with Docker, and how the install and
  upgrade commands behave, for development.
- [SUPPORTED-PLATFORMS.md](SUPPORTED-PLATFORMS.md): the PHP and database versions the project supports and tests.
- [VERSIONING.md](VERSIONING.md): the version number, test builds, releases and upgrades between them.
- [RC-CUT-CHECKLIST.md](RC-CUT-CHECKLIST.md): how a test build or release is cut, with the record of each cut.
- [SECURITY-STATUS.md](SECURITY-STATUS.md): each security control's current state, and the project's public hosting
  gates, each met (the host's own are the host checklist, `HOST-GUIDE.md`, section 14). The status, in the maintainer's
  words: **Public hosting: approved by the maintainer as of 1.1.0.** Every project gate is met
  (docs/SECURITY-STATUS.md). Each host completes the host checklist (docs/HOST-GUIDE.md, section 14) on their own server
  before opening a game to the public. **No independent security review** has been done.
- [MODULE-AUTHOR-GUIDE.md](MODULE-AUTHOR-GUIDE.md): the rules a module follows, for anyone writing or porting one.
- [MODULE-POLICY.md](MODULE-POLICY.md): which modules ship, and what admitting another one takes.
- [UI-DESIGN-SPEC.md](UI-DESIGN-SPEC.md): the interface's design contract: palette, type, layout, components, art and
  accessibility.
- [THIRD-PARTY-LICENSES.md](THIRD-PARTY-LICENSES.md): the fonts and development packages that are not the project's
  own, with their licenses.
- [LICENSING-AND-PROVENANCE.md](LICENSING-AND-PROVENANCE.md): the project's licensing position, with its history.
- [PROJECT-HISTORY.md](PROJECT-HISTORY.md): the project's history as `CLAUDE.md` told it, moved out word for word so
  that `CLAUDE.md` holds the rules: the phases, the releases and test builds, and the numbering of the `1.1.0` tasks.
- [hosting/nginx.conf](hosting/nginx.conf), [hosting/apache.conf](hosting/apache.conf) and
  [hosting/htaccess](hosting/htaccess): sample web server rules for the host guide, section 3. Samples, not active.
- [package/INSTALL.txt](package/INSTALL.txt): the template for `INSTALL.txt` in the release package.
- [provenance/baseline.json](provenance/baseline.json) and
  [provenance/historical-core-manifest.sha256](provenance/historical-core-manifest.sha256): the historical 1.1.2
  source's identity and the hash of each of its 417 files, which `scripts/verify-historical-baseline.py` checks.

### Images

Screenshots of the game for the README, taken from a local install of this tree, and the social preview image for
the repository's page. They show the game's text and interface (`LICENSE.txt`) and Resurrection's art (CC BY-SA 4.0,
`assets/LICENSE`); the social preview is made from that art.

- [images/village.png](images/village.png): the village square with its map, at desktop width.
- [images/forest-fight.png](images/forest-fight.png): a forest encounter.
- [images/battle-screen.png](images/battle-screen.png): the battle screen after a round, with special abilities.
- [images/green-dragon.png](images/green-dragon.png): the fight with the Green Dragon.
- [images/front-page.png](images/front-page.png): the front page, as a visitor sees it.
- [images/staff-home.png](images/staff-home.png): Staff Home, as a full administrator sees it.
- [images/phone.png](images/phone.png): the village and a fight on a phone.
- [images/social-preview.png](images/social-preview.png): the 1280 x 640 social preview.

## Records

Kept as written. Dates are when the work was done.

The dated records are in `docs/history/`, one folder per group below, and each group's heading names its folder
(maintenance task 30, Jim's decision of 2026-12-20). Nothing was deleted. Two dated records stay in this folder because
tests read them here: `ROUTE-INVENTORY-20261022.md` and `RESCAN-TASK3-20261023.md`, both listed under Phase 3. So do the
release notes and every record with no date in its name.

Some records have no date in their name, because they were written to be kept up to date while their work went on.
That work is over, so they are records now, among them `COMPATIBILITY-STATUS.md`, `CHARACTERIZATION-PLAN.md`, `DESCENDANT-RESEARCH.md` and
`ENGINEERING-VALIDATION.md`, and the Phase 3 audit and authority documents. One record still grows:
`SERIALIZED-STATE-AUDIT.md` gets new inventory rows when the code it counts changes (`CLAUDE.md`).

### Foundation (2026-09-13): `docs/history/foundation/`

- [FOUNDATION-CHECKPOINT-20260913.md](history/foundation/FOUNDATION-CHECKPOINT-20260913.md): the foundation checkpoint: the 1.1.2 source
  preserved with its provenance, historical tag and manifests (2026-09-13).
- [CHARACTERIZATION-PLAN.md](CHARACTERIZATION-PLAN.md): the plan for characterizing 1.1.2's behavior in a private lab
  (2026-09-13). The lab was never needed; the plan is a record.
- [DESCENDANT-RESEARCH.md](DESCENDANT-RESEARCH.md): research into later LoGD versions and forks (2026-09-13).
- [MODERNIZATION-PRINCIPLES.md](MODERNIZATION-PRINCIPLES.md): the principles of Phases 1 to 4, with the direction
  changes of 2026-10-30 and 2026-11-05 added at the end (2026-09-13 to 2026-11-05).
- [COMPATIBILITY-STATUS.md](COMPATIBILITY-STATUS.md): the compatibility ledger for modern PHP and databases
  (2026-09-13 to 2026-10-29). Superseded by the phase records and the security status record under Reference.

### Phases 1 and 2: a modern base (2026-09-13): `docs/history/phases-1-2/`

- [MODERN-CORE-CHECKPOINT-20260913.md](history/phases-1-2/MODERN-CORE-CHECKPOINT-20260913.md): Phase 1, the first modern engineering
  base: PHP and database compatibility, PDO, CI and static analysis (2026-09-13).
- [MODERN-CORE-CHECKPOINT-20260913-PHASE2.md](history/phases-1-2/MODERN-CORE-CHECKPOINT-20260913-PHASE2.md): Phase 2, strict fresh
  install, modern credentials, sessions and CSRF, all 24 bundled modules installable (2026-09-13).
- [ENGINEERING-VALIDATION.md](ENGINEERING-VALIDATION.md): the validation tooling and its limits, as of Phases 1 to 3
  (2026-09-13 to 2026-10-15).
- [REQUEST-SEMANTICS.md](REQUEST-SEMANTICS.md): the raw HTTP request contract that replaced 1.1.2's magic quotes and
  global escaping (2026-09-13 to 2026-10-24).

### Phase 3: every trust boundary closed (2026-09-13 to 2026-10-23): `docs/history/phase-3/`

- [MODERN-CORE-CHECKPOINT-20260913-PHASE3.md](history/phase-3/MODERN-CORE-CHECKPOINT-20260913-PHASE3.md): the Phase 3 checkpoint
  (2026-09-13).
- [MODERN-CORE-CHECKPOINT-20260913-PHASE3-CLOSURE.md](history/phase-3/MODERN-CORE-CHECKPOINT-20260913-PHASE3-CLOSURE.md): the Phase 3
  security closure continuation (2026-09-13 onward).
- [CORE-ROUTE-SECURITY.md](CORE-ROUTE-SECURITY.md): core route security, route by route (2026-09-14 to 2026-10-24).
- [SPECIALTY-EXECUTION-REPORT-20260914.md](history/phase-3/SPECIALTY-EXECUTION-REPORT-20260914.md): the specialty execution report
  (2026-09-14).
- [SPECIALTY-COMBAT-ACCOUNTING.md](SPECIALTY-COMBAT-ACCOUNTING.md): specialty combat accounting (2026-09-14).
- [SPECIALTY-AUTHORITY.md](SPECIALTY-AUTHORITY.md): the shipped specialties' authority (2026-09-14).
- [SPECIALTY-ADVERSE-ACCOUNTING-20260915.md](history/phase-3/SPECIALTY-ADVERSE-ACCOUNTING-20260915.md): specialty adverse accounting
  (2026-09-15).
- [DRAGON-AUTHORITY-20260926.md](history/phase-3/DRAGON-AUTHORITY-20260926.md): the Green Dragon fight and the progression after it
  (2026-09-26).
- [DARK-ARTS-COMPANION-20260927.md](history/phase-3/DARK-ARTS-COMPANION-20260927.md): the Dark Arts companion boundary (2026-09-27).
- [GRAVEYARD-COMBAT-AUTHORITY-20260927.md](history/phase-3/GRAVEYARD-COMBAT-AUTHORITY-20260927.md): graveyard torment combat
  (2026-09-27).
- [MYSTICAL-POWERS-20260927.md](history/phase-3/MYSTICAL-POWERS-20260927.md): Mystical Powers (2026-09-27).
- [ORDINARY-FOREST-COMBAT-20260927.md](history/phase-3/ORDINARY-FOREST-COMBAT-20260927.md): ordinary forest combat (2026-09-27).
- [PHASE3-RECOVERY-20260927.md](history/phase-3/PHASE3-RECOVERY-20260927.md): recovery and specialty evidence (2026-09-27).
- [PVP-COMBAT-AUTHORITY-20260927.md](history/phase-3/PVP-COMBAT-AUTHORITY-20260927.md): player-versus-player combat (2026-09-27).
- [TRAINING-MASTER-AUTHORITY-20260927.md](history/phase-3/TRAINING-MASTER-AUTHORITY-20260927.md): training and master combat
  (2026-09-27).
- [DRAGON-POINT-AUTHORITY-20261003.md](history/phase-3/DRAGON-POINT-AUTHORITY-20261003.md): New Day Dragon Point allocation
  (2026-10-03).
- [NEWDAY-DAILY-RESET-AUTHORITY-20261003.md](history/phase-3/NEWDAY-DAILY-RESET-AUTHORITY-20261003.md): the New Day daily reset
  (2026-10-03).
- [NEWDAY-GRAVEYARD-CI-CORRECTION-20261003.md](history/phase-3/NEWDAY-GRAVEYARD-CI-CORRECTION-20261003.md): a New Day graveyard fixture
  correction (2026-10-03).
- [MAIL-AUTHORITY-20261004.md](history/phase-3/MAIL-AUTHORITY-20261004.md): player mail (2026-10-04).
- [RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md](history/phase-3/RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md): Ramius's early
  resurrection (2026-10-04).
- [BANK-AUTHORITY-20261015.md](history/phase-3/BANK-AUTHORITY-20261015.md): the bank (2026-10-15).
- [CLAN-MEMBERSHIP-AUTHORITY-20261015.md](history/phase-3/CLAN-MEMBERSHIP-AUTHORITY-20261015.md): clan membership (2026-10-15).
- [CLAN-TEXT-MODERATION-AUTHORITY-20261015.md](history/phase-3/CLAN-TEXT-MODERATION-AUTHORITY-20261015.md): clan text and moderation
  (2026-10-15).
- [EQUIPMENT-PURCHASE-AUTHORITY-20261015.md](history/phase-3/EQUIPMENT-PURCHASE-AUTHORITY-20261015.md): weapon and armor purchases
  (2026-10-15).
- [INN-ECONOMY-AUTHORITY-20261015.md](history/phase-3/INN-ECONOMY-AUTHORITY-20261015.md): the inn's economy (2026-10-15).
- [PETITION-ADMIN-AUTHORITY-20261015.md](history/phase-3/PETITION-ADMIN-AUTHORITY-20261015.md): petition administration
  (2026-10-15).
- [BUNDLED-MODULE-CERTIFICATION.md](BUNDLED-MODULE-CERTIFICATION.md) and
  [BUNDLED-MODULE-CERTIFICATION.json](BUNDLED-MODULE-CERTIFICATION.json): the certification of the bundled
  modules and its data: 1.1.2's 24, 24 PASS (2026-09-13 to 2026-10-15), since maintenance task 26 Deimos'
  Haberdashery, the first admitted from the archive, 25 PASS (2026-12-19), and since maintenance task 28 Multiple
  Cities, the second, 26 PASS (2026-12-20).
- [BAN-ADMIN-AUTHORITY-20261016.md](history/phase-3/BAN-ADMIN-AUTHORITY-20261016.md): ban administration (2026-10-16).
- [BAN-MESSAGE-AND-ID-COOKIE-20261016.md](history/phase-3/BAN-MESSAGE-AND-ID-COOKIE-20261016.md): the ban message and the player ID
  cookie (2026-10-16).
- [BIO-DONATION-ADMIN-AUTHORITY-20261016.md](history/phase-3/BIO-DONATION-ADMIN-AUTHORITY-20261016.md): bio moderation and donation
  administration (2026-10-16).
- [CI-ROLLOVER-STABILITY-20261016.md](history/phase-3/CI-ROLLOVER-STABILITY-20261016.md): CI stability across the game-day rollover
  (2026-10-16).
- [CONTENT-EDITORS-PART1-AUTHORITY-20261016.md](history/phase-3/CONTENT-EDITORS-PART1-AUTHORITY-20261016.md): content editors, part 1:
  weapons, armor, taunts and titles (2026-10-16).
- [CONTENT-EDITORS-PART2-AUTHORITY-20261016.md](history/phase-3/CONTENT-EDITORS-PART2-AUTHORITY-20261016.md): content editors, part 2:
  creatures and masters (2026-10-16).
- [HAUNT-AUTHORITY-20261016.md](history/phase-3/HAUNT-AUTHORITY-20261016.md): haunting (2026-10-16).
- [RESTORE-PREFS-AUTHORITY-20261016.md](history/phase-3/RESTORE-PREFS-AUTHORITY-20261016.md): soul restoration and new-account
  preferences (2026-10-16).
- [STABLES-AUTHORITY-20261016.md](history/phase-3/STABLES-AUTHORITY-20261016.md): the stables (2026-10-16).
- [USER-EDITOR-AUTHORITY-20261016.md](history/phase-3/USER-EDITOR-AUTHORITY-20261016.md): the user editor, part 1 (2026-10-16).
- [COMPLETION-REPORTING-20261017.md](history/phase-3/COMPLETION-REPORTING-20261017.md): truthful completion reporting (2026-10-17).
- [CONTENT-EDITORS-PART3-AUTHORITY-20261017.md](history/phase-3/CONTENT-EDITORS-PART3-AUTHORITY-20261017.md): content editors, part 3:
  mounts, companions and the bio page (2026-10-17).
- [DELETION-EXPIRATION-AUTHORITY-20261017.md](history/phase-3/DELETION-EXPIRATION-AUTHORITY-20261017.md): account deletion and
  expiration cleanup (2026-10-17).
- [MODULE-MANAGER-AUTHORITY-20261017.md](history/phase-3/MODULE-MANAGER-AUTHORITY-20261017.md): the module manager and the remaining
  preference editors (2026-10-17).
- [SERIALIZED-SCHEMAS-PART1-20261017.md](history/phase-3/SERIALIZED-SCHEMAS-PART1-20261017.md): serialized business schemas, part 1
  (2026-10-17).
- [SERIALIZED-SCHEMAS-PART2-20261018.md](history/phase-3/SERIALIZED-SCHEMAS-PART2-20261018.md): part 2, buffs and mount buffs
  (2026-10-18).
- [SERIALIZED-SCHEMAS-PART3-20261022.md](history/phase-3/SERIALIZED-SCHEMAS-PART3-20261022.md): part 3, suspended buffs and
  companions (2026-10-22).
- [SERIALIZED-SCHEMAS-PART4-20261022.md](history/phase-3/SERIALIZED-SCHEMAS-PART4-20261022.md): part 4, general combat state
  (2026-10-22).
- [SERIALIZED-SCHEMAS-PART5-20261022.md](history/phase-3/SERIALIZED-SCHEMAS-PART5-20261022.md): part 5, news arguments, other state,
  MoTD, payment log and comment moderation (2026-10-22).
- [SERIALIZED-STATE-AUDIT.md](SERIALIZED-STATE-AUDIT.md): the serialized-state audit; its inventory rows are updated
  when that code changes (`CLAUDE.md`) (2026-09-14 onward).
- [EXPRESSION-EVALUATION-AUDIT.md](EXPRESSION-EVALUATION-AUDIT.md): the audit that replaced every `eval()`
  (2026-09-13).
- [RESCAN-TASK2-20261022.md](history/phase-3/RESCAN-TASK2-20261022.md): the final rescan, task 2: admin tools and small leftovers
  (2026-10-22).
- [ROUTE-INVENTORY-20261022.md](ROUTE-INVENTORY-20261022.md): every route, who reaches it and whether it changes
  state (2026-10-22).
- [RESCAN-TASK3-20261023.md](RESCAN-TASK3-20261023.md): the final rescan, task 3: the repair path, the SQL sweep and
  referer tracking (2026-10-23).
- [PHASE3-MERGE-GATE-20261023.md](history/phase-3/PHASE3-MERGE-GATE-20261023.md): the merge gate for PR #1 (2026-10-23).

### Phase 4: release foundation (2026-10-24 to 2026-10-30): `docs/history/phase-4/`

- [UNNECESSARY-FILES-20261024.md](history/phase-4/UNNECESSARY-FILES-20261024.md): the unnecessary files removed, with the license and
  dead-weight work (2026-10-24).
- [PHASE4-TASK1B-FRESH-INSTALL-20261029.md](history/phase-4/PHASE4-TASK1B-FRESH-INSTALL-20261029.md): a fresh install ready to play
  (2026-10-29).
- [PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md](history/phase-4/PHASE4-TASK2-UPGRADE-SYSTEM-20261029.md): the version number and the
  upgrade system (2026-10-29).
- [PHASE4-TASK3-LOCAL-SETUP-20261029.md](history/phase-4/PHASE4-TASK3-LOCAL-SETUP-20261029.md): one-command local play (2026-10-29).
- [PHASE4-OUTPUT-BUFFERING-FIX-20261029.md](history/phase-4/PHASE4-OUTPUT-BUFFERING-FIX-20261029.md): the game no longer depends on
  PHP's output buffering (2026-10-29).

### Phase 5: Resurrection UI (2026-10-30 to 2026-11-05): `docs/history/phase-5/`

- [PHASE5-SUMMARY-20261105.md](history/phase-5/PHASE5-SUMMARY-20261105.md): what Phase 5 changed, task by task (2026-11-05). Start
  here for Phase 5.
- [PHASE5-TASK1-DIRECTION-20261030.md](history/phase-5/PHASE5-TASK1-DIRECTION-20261030.md): the new direction, governance and UI plan
  (2026-10-30).
- [PHASE5-UI-PLAN-20261030.md](history/phase-5/PHASE5-UI-PLAN-20261030.md): the UI plan (2026-10-30).
- [PHASE5-TASK2-TOKENS-20261030.md](history/phase-5/PHASE5-TASK2-TOKENS-20261030.md): design tokens, fonts and color codes
  (2026-10-30).
- [PHASE5-TASK3-TEMPLATE-20261030.md](history/phase-5/PHASE5-TASK3-TEMPLATE-20261030.md): the new template and base layout
  (2026-10-30).
- [PHASE5-TASK4-HEADER-FOOTER-20261030.md](history/phase-5/PHASE5-TASK4-HEADER-FOOTER-20261030.md): header, footer and the
  attribution line (2026-10-30).
- [PHASE5-TASK5-IMAGES-20261030.md](history/phase-5/PHASE5-TASK5-IMAGES-20261030.md): the image pipeline and the first art
  (2026-10-30).
- [PHASE5-TASK6-NAVIGATION-20261030.md](history/phase-5/PHASE5-TASK6-NAVIGATION-20261030.md): navigation (2026-10-30).
- [PHASE5-TASK7-CHARACTER-PANEL-20261030.md](history/phase-5/PHASE5-TASK7-CHARACTER-PANEL-20261030.md): the character panel
  (2026-10-30).
- [PHASE5-TASK8-PHONE-20261031.md](history/phase-5/PHASE5-TASK8-PHONE-20261031.md): the phone layout (2026-10-31).
- [PHASE5-TASK9-FORMS-20261031.md](history/phase-5/PHASE5-TASK9-FORMS-20261031.md): forms, buttons and tables (2026-10-31).
- [PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md](history/phase-5/PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md): the battle screen,
  commentary and shop lists (2026-10-31).
- [PHASE5-TASK11-POPUPS-ADMIN-20261101.md](history/phase-5/PHASE5-TASK11-POPUPS-ADMIN-20261101.md): popups and the admin screens
  (2026-11-01).
- [PHASE5-TASK12-SCENES-20261105.md](history/phase-5/PHASE5-TASK12-SCENES-20261105.md): location scenes (2026-11-05).
- [PHASE5-TASK13-ICONS-20261105.md](history/phase-5/PHASE5-TASK13-ICONS-20261105.md): icons, date-proof tests and shard balance
  (2026-11-05).
- [PHASE5-TASK14-PORTRAITS-20261105.md](history/phase-5/PHASE5-TASK14-PORTRAITS-20261105.md): creature and master portraits
  (2026-11-05).
- [PHASE5-TASK15-REMOVE-SKINS-20261105.md](history/phase-5/PHASE5-TASK15-REMOVE-SKINS-20261105.md): the 1.1.2 skins and skin selection
  removed (2026-11-05).
- [PHASE5-CLOSEOUT-20261105.md](history/phase-5/PHASE5-CLOSEOUT-20261105.md): the close-out: the safe credit frame and the unused
  images (2026-11-05).

### Phase 6: release readiness (2026-11-06 to 2026-11-21): `docs/history/phase-6/`

- [PHASE6-RC-READINESS-20261106.md](history/phase-6/PHASE6-RC-READINESS-20261106.md): task 1, the readiness review and its ranked gap
  list (2026-11-06).
- [PHASE6-TASK2-FIXES-20261106.md](history/phase-6/PHASE6-TASK2-FIXES-20261106.md): task 2, crash fixes, the CI pin and the first
  administrator's flags (2026-11-06).
- [PHASE6-TASK3-HARDENING-20261106.md](history/phase-6/PHASE6-TASK3-HARDENING-20261106.md): task 3, security headers, the Content
  Security Policy, internal files refused and the configuration file's place (2026-11-06).
- [PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md](history/phase-6/PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md): task 4, the design and threat
  model for web install, upgrade and maintenance (2026-11-06).
- [PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md](history/phase-6/PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md): task 5a, the shared
  services, the operator frame and web maintenance (2026-11-06).
- [PHASE6-TASK5B-SETUP-PAGE-20261106.md](history/phase-6/PHASE6-TASK5B-SETUP-PAGE-20261106.md): task 5b, the web setup page,
  `setup.php` (2026-11-06).
- [PHASE6-TASK6-HOST-GUIDE-20261107.md](history/phase-6/PHASE6-TASK6-HOST-GUIDE-20261107.md): task 6, the host guide (2026-11-07).
- [PHASE6-TASK7-RC-MATERIALS-20261107.md](history/phase-6/PHASE6-TASK7-RC-MATERIALS-20261107.md): task 7, the front-door documents,
  the cut materials and the release package script (2026-11-07).
- [LEGAL-REVIEW-PACKET-20261107.md](history/phase-6/LEGAL-REVIEW-PACKET-20261107.md): the legal review packet, not sent by Jim's
  decision of 2026-11-12 (2026-11-07).
- [PHASE6-TASK8-20261112.md](history/phase-6/PHASE6-TASK8-20261112.md): task 8, shard balance, the sign-out timeout's bounds, labels
  and tap targets (2026-11-12).
- [PHASE6-TASK9-20261112.md](history/phase-6/PHASE6-TASK9-20261112.md): task 9, CI shard time, stale form tokens after signing in
  again, the phone layout (2026-11-12).
- [PHASE6-TASK10-20261112.md](history/phase-6/PHASE6-TASK10-20261112.md): task 10, the security status record and the module author
  guide (2026-11-12).
- [PHASE6-TASK11-20261112.md](history/phase-6/PHASE6-TASK11-20261112.md): task 11, the credit stated within the license (2026-11-12).
- [PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md](history/phase-6/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md): task 12, the design
  and threat model for mail, password recovery and email verification (2026-11-12).
- [PHASE6-TASK13A-20261112.md](history/phase-6/PHASE6-TASK13A-20261112.md): task 13a, account mail's foundation (2026-11-12).
- [PHASE6-TASK13B-20261112.md](history/phase-6/PHASE6-TASK13B-20261112.md): task 13b, password recovery (2026-11-12).
- [PHASE6-TASK13C-20261113.md](history/phase-6/PHASE6-TASK13C-20261113.md): task 13c, email verification and the address change
  (2026-11-13).
- [PHASE6-TASK14-RC1-VERSION-20261113.md](history/phase-6/PHASE6-TASK14-RC1-VERSION-20261113.md): task 14, the `1.0.0-rc.1` version
  commit (2026-11-13).
- [PHASE6-TASK15-RC1-CUT-20261113.md](history/phase-6/PHASE6-TASK15-RC1-CUT-20261113.md): task 15, the `v1.0.0-rc.1` tag, the package
  and the pre-release (2026-11-13).
- [RELEASE-NOTES-1.0.0-rc.1.md](RELEASE-NOTES-1.0.0-rc.1.md): the notes for `1.0.0-rc.1` (2026-11-13).
- [PHASE6-TASK16-20261113.md](history/phase-6/PHASE6-TASK16-20261113.md): task 16, rc.1 server-test fixes, part 1 (2026-11-13).
- [PHASE6-TASK17-20261113.md](history/phase-6/PHASE6-TASK17-20261113.md): task 17, rc.1 server-test fixes, part 2, and the dragon-eye
  icon (2026-11-13).
- [PHASE6-TASK18-20261114.md](history/phase-6/PHASE6-TASK18-20261114.md): task 18, sign-in throttling, settings that did nothing,
  versioned asset URLs and phone tap targets (2026-11-14).
- [PHASE6-TASK19-20261115.md](history/phase-6/PHASE6-TASK19-20261115.md): task 19, every tap target at phone width, site-wide
  (2026-11-15).
- [PHASE6-TASK20-20261116.md](history/phase-6/PHASE6-TASK20-20261116.md): task 20, rc.1 server-test fixes, part 3 (2026-11-16).
- [PHASE6-TASK21-RC2-VERSION-20261116.md](history/phase-6/PHASE6-TASK21-RC2-VERSION-20261116.md): task 21, the `1.0.0-rc.2` version
  commit (2026-11-16).
- [RELEASE-NOTES-1.0.0-rc.2.md](RELEASE-NOTES-1.0.0-rc.2.md): the notes for `1.0.0-rc.2` (2026-11-16).
- [PHASE6-TASK22-20261116.md](history/phase-6/PHASE6-TASK22-20261116.md): task 22, the rc.2 cut recorded and the refused-action dead
  end (2026-11-16).
- [PHASE6-TASK23-RC3-VERSION-20261117.md](history/phase-6/PHASE6-TASK23-RC3-VERSION-20261117.md): task 23, the `1.0.0-rc.3` version
  commit (2026-11-17).
- [RELEASE-NOTES-1.0.0-rc.3.md](RELEASE-NOTES-1.0.0-rc.3.md): the notes for `1.0.0-rc.3` (2026-11-17).
- [PHASE6-TASK24-20261117.md](history/phase-6/PHASE6-TASK24-20261117.md): task 24, the forest after the new day's Continue
  (2026-11-17).
- [PHASE6-TASK25-RC4-VERSION-20261117.md](history/phase-6/PHASE6-TASK25-RC4-VERSION-20261117.md): task 25, the `1.0.0-rc.4` version
  commit (2026-11-17).
- [RELEASE-NOTES-1.0.0-rc.4.md](RELEASE-NOTES-1.0.0-rc.4.md): the notes for `1.0.0-rc.4` (2026-11-17).
- [PHASE6-TASK26-20261118.md](history/phase-6/PHASE6-TASK26-20261118.md): task 26, dead ends on the training page and after a special
  ability (2026-11-18).
- [PHASE6-TASK27-20261118.md](history/phase-6/PHASE6-TASK27-20261118.md): task 27, no dead ends, part 1 (2026-11-18).
- [PHASE6-TASK28-20261119.md](history/phase-6/PHASE6-TASK28-20261119.md): task 28, no dead ends, part 2 (2026-11-19).
- [PHASE6-TASK29-RC5-VERSION-20261119.md](history/phase-6/PHASE6-TASK29-RC5-VERSION-20261119.md): task 29, the `1.0.0-rc.5` version
  commit (2026-11-19).
- [RELEASE-NOTES-1.0.0-rc.5.md](RELEASE-NOTES-1.0.0-rc.5.md): the notes for `1.0.0-rc.5` (2026-11-19).
- [PHASE6-TASK30-20261120.md](history/phase-6/PHASE6-TASK30-20261120.md): task 30, the Dragon specialty test split so the CI shards
  can balance (2026-11-20).
- [PHASE6-TASK31-20261120.md](history/phase-6/PHASE6-TASK31-20261120.md): task 31, release polish: this index, the README and the
  living documents brought up to date (2026-11-20).
- [PHASE6-TASK32-20261121.md](history/phase-6/PHASE6-TASK32-20261121.md): task 32, four small fixes before `1.0.0`: the failed-flee
  message, "1 use left", the setup page's PHP check, and the skill rule for abilities recorded (2026-11-21).
- [PHASE6-TASK33-1.0.0-VERSION-20261121.md](history/phase-6/PHASE6-TASK33-1.0.0-VERSION-20261121.md): task 33, the `1.0.0` version
  commit and the release cut workflow's full release, with its acceptance and the `1.0.0` cut (2026-11-21).
- [PHASE6-TASK34-20261121.md](history/phase-6/PHASE6-TASK34-20261121.md): task 34, after the `v1.0.0` tag: the cut recorded, `main` to
  `1.0.1-dev`, and Phase 6 closed (2026-11-21).

### Maintenance after 1.0.0 (from 2026-11-30): `docs/history/maintenance/`

- [MAINT1-20261130.md](history/maintenance/MAINT1-20261130.md): maintenance task 1, anonymous session files: the investigation, and the
  host guide's cleanup for the session folder; task 34's acceptance recorded (2026-11-30).
- [MAINT2-20261130.md](history/maintenance/MAINT2-20261130.md): maintenance task 2, no session file for a visitor who keeps no cookies: the
  session put off until a request needs one, the signed form token for visitors, upgrade step 0004, the release
  upgrade check, the tests and the measurements; maintenance task 1's acceptance recorded (2026-11-30).
- [PUBLIC-HOSTING-GAP-LIST-20261130.md](history/maintenance/PUBLIC-HOSTING-GAP-LIST-20261130.md): maintenance task 3, the read-only list
  of what stood between the project and public hosting (2026-11-30), added unchanged in maintenance task 18; what each
  row became is in `MAINT18-20261204.md`.
- [MAINT4-20261130.md](history/maintenance/MAINT4-20261130.md): maintenance task 4, `main` to `1.1.0-dev` and the game's own limits on
  sign-ups, comments and player mail: the design, upgrade step 0005, the refusals, the tests and what was found but not
  changed; maintenance task 2's acceptance, maintenance task 3 and Jim's decisions of 2026-11-30 recorded (2026-11-30);
  with its acceptance and Jim's answers to its questions, recorded in maintenance task 5 (2026-12-01).
- [MAINT5-20261201.md](history/maintenance/MAINT5-20261201.md): maintenance task 5, data and text fixes: what deleting a character now
  deletes, anonymizes and keeps, table by table; the page-only cleanups run by daily maintenance; the Hunter's Lodge
  text; ban reasons shown as text; the plain login banner and upgrade step 0006; the tests and what was found but not
  changed (2026-12-01); with its acceptance and Jim's decisions of 2026-12-01, recorded in maintenance task 6
  (2026-12-01).
- [MAINT6-20261201.md](history/maintenance/MAINT6-20261201.md): maintenance task 6, SMTP mail: the client and its rules, the configuration
  file's keys, the one send function and the log line; the petition FAQ text and the staff's Contributor Points page;
  the tests and what was found but not changed; maintenance task 5's acceptance recorded (2026-12-01); with its
  acceptance (attempt 2, after the one-time rerun of the failed jobs Jim approved) and Jim's decision on the update
  check, recorded in maintenance task 7 (2026-12-01).
- [MAINT7-20261201.md](history/maintenance/MAINT7-20261201.md): maintenance task 7, the update check: what daily maintenance asks and
  sends, how the answer is checked, the notice in the Grotto and Game Settings, the setting and upgrade step 0007, the
  tests with their local HTTPS server, the refreshed shard times and what was found but not changed; maintenance task
  6's acceptance recorded (2026-12-01); with its acceptance, recorded in maintenance task 9 (2026-12-01).
- [MAINT8A-20261201.md](history/maintenance/MAINT8A-20261201.md): maintenance task 8a, the admin area survey (read-only, no commit): every
  staff page and operation, the ten worst problems, all 129 Game Settings, and three design directions (2026-12-01;
  added unchanged in maintenance task 9).
- [MAINT9-20261201.md](history/maintenance/MAINT9-20261201.md): maintenance task 9, the `1.1.0-rc.1` version commit: the moderation Ban
  link checked at `v1.0.0` and `73283a4`, the version, the notes and the tag message, the release cut workflow against
  stand-ins, the package built twice and the upgrade checks; maintenance task 7's acceptance, maintenance task 8a and
  Jim's decisions of 2026-12-01 recorded (2026-12-01); with its acceptance and the `1.1.0-rc.1` cut, recorded in
  maintenance task 10 (2026-12-02).
- [MAINT10-20261202.md](history/maintenance/MAINT10-20261202.md): maintenance task 10, CI coverage: the release upgrade check's second
  release (the latest full release while the newest tag is a test build), the third Modern core leg (PHP 8.4 with
  MariaDB 10.11) and the documents that name the legs, with the full suite run locally on all three legs; maintenance
  task 9's acceptance, the `1.1.0-rc.1` cut, Jim's server test of it and his decisions of 2026-12-01 recorded
  (2026-12-02); with its acceptance, recorded in maintenance task 11 (2026-12-02).
- [MAINT11-20261202.md](history/maintenance/MAINT11-20261202.md): maintenance task 11, Game Settings regrouped, explained and guarded: the
  full mapping of every setting from its old tab and label to its new group, label and help, the ten groups, the setup
  checklist, the confirmation page for the ten settings that ask first, the village rename's mounts, upgrade step
  `0008-game-settings-cleanup`, the tests and the items found and not changed; maintenance task 10's acceptance recorded
  (2026-12-02); with its acceptance and Jim's decisions of 2026-12-02, recorded in maintenance task 12 (2026-12-02).
- [MAINT12-20261202.md](history/maintenance/MAINT12-20261202.md): maintenance task 12, Game Settings follow-ups: a save stores only what the
  operator changed, the value the game uses shown for a setting with no row, a stored value the form cannot take shown
  and kept, the village's and the inn's names bounded by a stored location, player mail's limits and its age bounded,
  the two translation settings off the form, the refusals of a reversed pair and of an unusable game address, upgrade
  step `0009-instantexp-stored-as-shown`, the tests and the items found and not changed; maintenance task 11's
  acceptance, Jim's server's first daily update check and his decisions of 2026-12-02 recorded (2026-12-02); with its
  acceptance, recorded in maintenance task 13 (2026-12-02).
- [MAINT13-20261202.md](history/maintenance/MAINT13-20261202.md): maintenance task 13, the staff shell and its navigation: the map of every
  staff page and op to its entry and title, the keys, what each page allows, the footer and the template checks, the
  module admin pages, the phone Menu, the tests (each failing at `b2780d0`), the record of the links every staff page
  offered at `b2780d0`, the local runs and the items found and not changed; maintenance task 12's acceptance recorded
  (2026-12-02); with its acceptance and Jim's decisions of 2026-12-02, recorded in maintenance task 14 (2026-12-03).
- [MAINT14-20261203.md](history/maintenance/MAINT14-20261203.md): maintenance task 14, Staff home becomes a dashboard (health tiles, the
  waiting counts, recent changes, each shown only to the staff flags of its page), the Grotto's flavour text and staff
  chat moved to their own Staff chat page, a refused value that keeps the operator's other edits, the mail
  confirmation's sentence, the Settings page's module settings in one closed disclosure, the CI shards rebalanced from
  measured times with the before and after projections, the tests (each failing at `b23201b`), the local runs and the
  items found and not changed; maintenance task 13's acceptance recorded (2026-12-03); with its acceptance and Jim's
  decisions of 2026-12-03, recorded in maintenance task 15 (2026-12-03).
- [MAINT15-20261203.md](history/maintenance/MAINT15-20261203.md): maintenance task 15, the players' staff pages: every list a table with
  a caption, header cells and one Actions column, cards on a phone; Accounts paged with a search through every match;
  the flag editor's table (every flag, what checks it, offered or not, its new label); Bans by sign-in's rule of "in
  force", one filter, Affects and Add a ban's reason; Petitions' statuses in words, set from the row; Moderation's Ban
  link, quick ban, paging and Staff chat; Bios; the tests (each failing at `affade2`), the browser check, the local
  runs and the items found and not changed; maintenance task 14's acceptance recorded (2026-12-03); with its acceptance,
  the shard 4 correction and Jim's decision on local runs, recorded in maintenance task 16 (2026-12-03).
- [MAINT16-20261203.md](history/maintenance/MAINT16-20261203.md): maintenance task 16, the World staff pages: every list a table with a
  caption and one Actions column, every Delete asking first; the creature levels and the dragon kills as filters on the
  page; the pronoun help named by what each code gives; the mount and companion places (the race modules' hooks need
  Cities; a stored place the game lacks shown as available nowhere; every user of the place source recorded); the
  grouped forms and the Yes or No choice; a mount's owners; the Drink Editor and Dag's lists; Nasty words' closed lists
  and Find; task 15's follow-ups; the tests (each failing at `c9c1152`), the browser check, the local runs and the
  items found and not changed; maintenance task 15's acceptance recorded (2026-12-03); with its acceptance, recorded in
  maintenance task 17 (2026-12-03).
- [MAINT17-20261203.md](history/maintenance/MAINT17-20261203.md): maintenance task 17, the Game and Records staff pages: Modules opening on
  the installed modules, Deactivate and Uninstall asking first and what uninstalling removes; the game log's category,
  find and date range and what its queries cost; Stats and Referring sites in readable units; Untranslated texts' empty
  state; the translator's T links switch; the Game Settings follow-ups; the text sweep; the shard timings refreshed,
  with the projections; the tests (each new one failing at `3ae7b2b`), the browser check, the local runs and the items
  found and not changed; maintenance task 16's acceptance recorded (2026-12-03); with its acceptance, recorded in
  maintenance task 18 (2026-12-04).
- [MAINT18-20261204.md](history/maintenance/MAINT18-20261204.md): maintenance task 18, the docs and `1.1.0-rc.2`: the public hosting gates
  as two lists, the project's gates and the host checklist (Jim's decision J1); the gap list's rows D1 to D10 and how
  each closed; the personal data list and the staff guide; HSTS in the sample server rules; the serialized-state
  recount; the code loose ends from task 17; the version commit, the tag message and the stand-in release cut; the
  tests (each new one failing at `09a380e`), the local runs and the items found and not changed; maintenance task 17's
  acceptance recorded (2026-12-04); with its acceptance, the `1.1.0-rc.2` cut, Jim's server test and the SMTP test on a
  real mail service, recorded in maintenance task 19 (2026-12-04).
- [MAINT19-20261204.md](history/maintenance/MAINT19-20261204.md): maintenance task 19, the sender name in mail and `1.1.0-rc.3`: the From
  header in both transports (the raw header of each case), the setting and its refusals, upgrade step
  `0010-mail-from-name`, the version commit, the tag message and the stand-in release cut; the tests (each new one
  failing at `13a8da3`), the local runs and the items found and not changed; maintenance task 18's acceptance recorded
  (2026-12-04).
- [MAINT20-20261204.md](history/maintenance/MAINT20-20261204.md): maintenance task 20, the server questions for one-way staff actions:
  every action with its question, button and Cancel, the actions that ask nothing, clan hall names in moderation, Dag's
  and Referring sites' controls, the language in Untranslated texts, the release notes' size, the tests that left a
  stale page record and the new-day title checked; the tests (each new one failing at `5386b90`), the local runs and
  the items found and not changed; maintenance task 19's acceptance and Jim's decisions recorded (2026-12-04).
- [MAINT21-20261204.md](history/maintenance/MAINT21-20261204.md): maintenance task 21, the account editor: every field with its 1.1.2
  label, new label, help, type and whether it posts, the tabs, what each stored value shows, the player questions and
  the browser question's removal, task 20's leftovers, the shard durations and the serialized-state recount; the tests
  (each new one failing at `cc15216`), the local runs and the items found and not changed; maintenance task 20's
  acceptance recorded (2026-12-04); with its acceptance, recorded in maintenance task 22 (2026-12-04).
- [MAINT22-20261204.md](history/maintenance/MAINT22-20261204.md): maintenance task 22, the in-game About and License pages, the README and
  the new documents (how it was built, the changelog, the architecture), every living document checked against the
  code, six small fixes, the `1.1.0-rc.3` notes, tag message and stand-in release cut; the case study's numbers and
  sources, the catches and mistakes confirmed or dropped; the tests (each new one failing at `8750686`), the local runs
  and the items found and not changed; maintenance task 21's acceptance and Jim's decisions recorded (2026-12-04); with
  its acceptance, recorded in maintenance task 22b (2026-12-04).
- [MAINT22B-20261204.md](history/maintenance/MAINT22B-20261204.md): maintenance task 22b, the "Debug output" staff flag's fix in the
  module hook comment, every page crawled with the flag on and the pages it stopped at `e9faf7c`, the `1.1.0-rc.3`
  notes, checklist and stand-in release cut at this commit; the tests (each new one failing at `e9faf7c`), the local
  runs and the items found and not changed; maintenance task 22's acceptance and Jim's decisions recorded (2026-12-04);
  with its acceptance, recorded in maintenance task 22c (2026-12-05).
- [MAINT22C-20261205.md](history/maintenance/MAINT22C-20261205.md): maintenance task 22c, a developer's "Special event triggers" as forms
  that post with the form token, in all five places with events, the trigger list's third header and the slow-event
  line in the debug output, the `1.1.0-rc.3` notes, checklist and stand-in release cut at this commit; the cause, read
  in `8ceeb3c`, and every trigger pressed with its result; the tests (each new one failing at `9499a4f`), the local
  runs and the items found and not changed; maintenance task 22b's acceptance and Jim's decision recorded (2026-12-05);
  with its acceptance, recorded in maintenance task 22d (2026-12-05).
- [MAINT22D-20261205.md](history/maintenance/MAINT22D-20261205.md): maintenance task 22d, the debug output's color and line codes written
  as markup, every `debug()` call checked and what it shows now, the trigger list's rows beside their buttons and an
  inactive secured event listed as turned off, the `1.1.0-rc.3` notes, checklist and stand-in release cut at this
  commit; the tests (each new one failing at `a7f5775`), the layout check, the local runs and the items found and not
  changed; maintenance task 22c's acceptance and Jim's decision recorded (2026-12-05); with its acceptance, recorded in
  maintenance task 22e (2026-12-05).
- [MAINT22E-20261205.md](history/maintenance/MAINT22E-20261205.md): maintenance task 22e, every turned-off event in a developer's trigger
  list marked and refused, the list's Normalized Chance from the game's draw, `synctable()` comparing each column as the
  server reports it on all three databases, a debug list's markup closed inside each value, the `1.1.0-rc.3` notes,
  checklist and stand-in release cut at this commit; each cause read in 1.1.2's code, the tests (each new one failing at
  `73df037`), the local runs and the items found and not changed; maintenance task 22d's acceptance and Jim's decision
  recorded (2026-12-05); with its CI result, not accepted, recorded in maintenance task 22f (2026-12-05).
- [MAINT22F-20261205.md](history/maintenance/MAINT22F-20261205.md): maintenance task 22f, task 22e's CI failure found in its test's own
  helper (`DRAW`'s stdout as CI's PHP printed it) and every test that reads a PHP subprocess's output checked, the game's
  draw and a developer's trigger list in their own data cache entries, an `enum`'s or a `set`'s values kept in their
  case on all three databases, the `1.1.0-rc.3` notes, checklist and stand-in release cut at this commit; the tests
  (each new one failing at `19f355c`), the local runs with CI's ini values and the items found and not changed; task
  22e's CI result and Jim's rule recorded (2026-12-05); with its acceptance, the `1.1.0-rc.3` cut and Jim's server test
  of it recorded in maintenance task 23 (2026-12-05).
- [MAINT23-1.1.0-VERSION-20261205.md](history/maintenance/MAINT23-1.1.0-VERSION-20261205.md): maintenance task 23, the `1.1.0` version
  commit with the lift of the public hosting restriction: every place the status wording changed, old and new, and
  every record left as written; the live game linked; an unused delete form removed; the shard timings before and
  after; the case study, changelog and notes brought to `1.1.0`; the tag message and the stand-in release cut; the
  tests (each new one failing at `29161f1`), the local runs and the items found and not changed (2026-12-05); with its
  acceptance recorded in maintenance task 23b, and the `1.1.0` cut, made at task 23b's commit, in maintenance task 24
  (2026-12-05).
- [MAINT23B-20261205.md](history/maintenance/MAINT23B-20261205.md): maintenance task 23b, Jim's status wording without Markdown in the
  plain-text places (`1.1.0`'s tag message and the package's `INSTALL.txt`) before the `1.1.0` cut, before and after;
  the tap-target selector that matched nothing removed; the shard table's entries before and after; the tag message,
  the notes and the stand-in release cut at this commit, the one `1.1.0` is cut from; the tests (each changed one
  failing at `075fb1b`), the local runs and the items found and not changed (2026-12-05); with its acceptance recorded
  in maintenance task 24 (2026-12-05).
- [MAINT24-20261205.md](history/maintenance/MAINT24-20261205.md): maintenance task 24, after the `v1.1.0` tag: task 23b's acceptance and
  the `1.1.0` cut recorded, each checked through the API and the zip downloaded back; the changelog's `1.1.0` entry
  dated; `main` to `1.1.1-dev`; each living line that said `1.1.0` waited for its cut, old and new; the release upgrade
  check's lines with `v1.1.0` installed; the tests (each changed one failing at `91b7b3d` with the tag), the local runs
  and the items found and not changed (2026-12-05).
- [MAINT25-20261219.md](history/maintenance/MAINT25-20261219.md) records maintenance task 25, `1.2.0-dev`, robots.txt, the sitemap,
  the public pages listed, the host rules and the checks (2026-12-19).
- [MAINT26-20261219.md](history/maintenance/MAINT26-20261219.md): maintenance task 26, Deimos' Haberdashery, the first module from the
  archive: Jim's decisions (archive modules one at a time, by name; the Cities rule gone; this one on by default), the
  review and its component record, the port and each change from 2.6, the registration and upgrade step `0011`, the
  certification, the tests (each new one failing without the change), the local runs and the items found and not
  changed (2026-12-19).
- [MAINT27-20261220.md](history/maintenance/MAINT27-20261220.md): maintenance task 27, the small fixes and the leaner local checks:
  `CLAUDE.md`'s history moved to `PROJECT-HISTORY.md` and every passage listed, the local checks before a push, the
  flawless win once the master is waiting, the home page's version line, the About and Module Info pages, the design
  spec, the `.htaccess` sample's comment, the shard durations, the README's maintainer section, the tests (each new
  one failing without the change), the local runs and the items found and not changed (2026-12-20).
- [MAINT28-20261220.md](history/maintenance/MAINT28-20261220.md): maintenance task 28, Multiple Cities, the second module from the
  archive: Jim's decisions (admitted on contextual evidence, its license an open question; off by default; a character
  with no home city the game can reach never stuck; the FAQ's two lines; the version comment), the review and its
  component record, the port and each change from 1.0, the core changes and why, the registration and upgrade step
  `0012`, the certification, the tests (each new one failing without the change), the local runs and the items found
  and not changed (2026-12-20).
- [MAINT29-20261220.md](history/maintenance/MAINT29-20261220.md): maintenance task 29, the notes at the top of `LICENSE.txt` and
  `README.txt`, the lone `SourceLinkTest` and the full PHPUnit suite before every push: Jim's decisions, the notes and
  the passages that agree with them, the test, the local runs and the items found and not changed (2026-12-20).
- [MAINT30-20261220.md](history/maintenance/MAINT30-20261220.md): maintenance task 30, the dated records move to
  `docs/history/`: Jim's decisions, the moves by folder, the rewrite of every path to a moved file and its proof, the
  guard's change, the size limit of the 1.1.0 notes and the items found and not changed (2026-12-20).
- [MAINT31-20261220.md](history/maintenance/MAINT31-20261220.md): maintenance task 31, Thornquill's Gallery, the first module
  Phoenix 2:33 LLC built for the game: Jim's decisions (the rolls, the wall, the prices, the storage, the portrait hook,
  `valid_dk_title()`, the two licenses and the AGPL's text), the module and the core changes and why, the registration
  and upgrade step `0013`, the certification, the records, the tests (each new one failing without the change), the
  local runs and the items found and not changed (2026-12-20).
- [MAINT32-20261220.md](history/maintenance/MAINT32-20261220.md): maintenance task 32, the profile page built into
  Thornquill's Gallery 1.1: Jim's decisions and his answer to the first stop (the registry line), the honors, the motto and
  links and their rules, the staff's Profiles page, the upgrade from 1.0, the core and test pins changed, the
  records, the tests (each new one failing without the change), the local runs and the items found and not changed
- [MAINT33-20261220.md](history/maintenance/MAINT33-20261220.md): maintenance task 33, the CI rebalancing: the shard
  durations table refreshed from 30 http job logs of two runs, the runs and jobs, and the shard totals before and after
  (2026-12-20).
- [MAINT34-20261221.md](history/maintenance/MAINT34-20261221.md): maintenance task 34, Jim Lunsford as the copyright
  holder: the attribution line's new words, the art credit, the holder lines, the files changed and the tests
  (2026-12-21).
- [MAINT35-20261221.md](history/maintenance/MAINT35-20261221.md): maintenance task 35, the modern fonts: Inter and
  Manrope for Cinzel, Alegreya and Alegreya Sans, the twelve files and their sources, the tests and the phone tap-target
  result (2026-12-21).
- [MAINT36-20261221.md](history/maintenance/MAINT36-20261221.md): maintenance task 36, the modern chat, part 1: the
  comment row, its kinds and escaping, the portrait hook's `acctid`, the time stamp's default, the composer, the
  three-button pager, the tests moved and added, and the phone tap-target result (2026-12-21).
- [MAINT37-20261221.md](history/maintenance/MAINT37-20261221.md): maintenance task 37, the modern chat, part 2: the
  chat feed, its grant, limit and answer, the three `common.php` branches, the shared row, the script, how each guard
  holds, the tests and the phone tap-target result (2026-12-21).
- [MAINT38-20261221.md](history/maintenance/MAINT38-20261221.md): maintenance task 38, three small fixes before 1.2.0:
  the release page's links pinned to the tag at the cut, `NO_SAVE_USER` defined once, and `travel.php` out of the Dark
  Horse returns and the event base links, with the tests and the run on `1.1.0`'s notes (2026-12-21).
- [MAINT39-20261221.md](history/maintenance/MAINT39-20261221.md): maintenance task 39, The Crier's Board, part 1:
  notices and replies, the module and its table, the upgrade step, the Bonumark Stream pieces rewritten and their source
  files, the chat row's board form, the records, the tests and the phone tap-target result (2026-12-21).
- [MAINT40-20261221.md](history/maintenance/MAINT40-20261221.md): maintenance task 40, The Crier's Board, part 2:
  follows, the Following page, the replies page, the limit counted from what was pinned, how who follows whom stays the
  follower's alone, the two tables and step 0014's cleanup, the tests and the phone tap-target result (2026-12-21).
- [MAINT41-20261221.md](history/maintenance/MAINT41-20261221.md): maintenance task 41, The Crier's Board, part 3:
  report, block and staff removal, what a blocked player and staff can still work out, the `moderatepages` hook, the
  board's audit, the three tables, the tests and the phone tap-target result (2026-12-21).
- [MAINT42-20261222.md](history/maintenance/MAINT42-20261222.md): maintenance task 42, small fixes before the art: the
  clan halls while Multiple Cities is on, the staff pager on a phone, the web tests' game day and two lines in the
  records, with the tests and the phone tap-target result (2026-12-22).
- [MAINT44-20261222.md](history/maintenance/MAINT44-20261222.md): maintenance task 44, the new scenes: the 20 scenes
  redrawn and five new, the module pages that show them, the pictures' versioned addresses and the scenes' size limit
  (2026-12-22).
- [MAINT45-20261222.md](history/maintenance/MAINT45-20261222.md): maintenance task 45, the new portraits: all 318
  redrawn, the parts-kit generator removed, the portraits' size limit and the tests (2026-12-22).
- [MAINT46-20261222.md](history/maintenance/MAINT46-20261222.md): maintenance task 46, the small art and the README's
  pictures: the icons, the two marks, the dragon eye, the two GIFs removed, how each picture was taken and the tests
  (2026-12-22).
- [MAINT47-20261223.md](history/maintenance/MAINT47-20261223.md): maintenance task 47, the frame of every page: the
  order of a page, the way out and how it is picked, the picture's size, the tab bar, the strip, the character panel, the
  footer and the tests (2026-12-23).
- [MAINT48-20261223.md](history/maintenance/MAINT48-20261223.md): maintenance task 48, what just happened, refusals and
  logging out: the panel or the strip, the small page, every sentence of the mail, the Message of the day and the
  petition, the done note and the answer, the asking card, the log out page and the tests (2026-12-23).
- [MAINT48B-20261223.md](history/maintenance/MAINT48B-20261223.md): maintenance task 48b, the petition test's clock: the
  CI failure on pull request #23's merge, its cause in the test, the fix and the proof (2026-12-23).
- [MAINT49-20261223.md](history/maintenance/MAINT49-20261223.md): maintenance task 49, home and the invitation: the two
  pages, the signed-out way out, the choices the brief left open and the tests (2026-12-23).
- [MAINT50-20261223.md](history/maintenance/MAINT50-20261223.md): maintenance task 50, signing up: the form and its
  refusals, the one sign-in, the invitation that counts, the forms that are too old, every sentence with its status, the
  choices the brief left open and the tests (2026-12-23).
- [MAINT50B-20261223.md](history/maintenance/MAINT50B-20261223.md): maintenance task 50b, the pages a mailed link opens:
  every page of `account.php` with its title, status and buttons, the way back, the choices the brief left open and the
  tests (2026-12-23).
- [MAINT51-20261223.md](history/maintenance/MAINT51-20261223.md): maintenance task 51, the first day and every new day: the
  five pages and the small page after them, one press and one page, where every line a day prints stands, the choices the
  brief left open and the tests (2026-12-23).
- [MAINT52-20261223.md](history/maintenance/MAINT52-20261223.md): maintenance task 52, the fight page: its order, the cards,
  the round's lines, the bar, the keys, the form sent twice and the way back to the fight, choosing a foe, the choices the
  brief left open and the tests (2026-12-23).
- [MAINT53-20261224.md](history/maintenance/MAINT53-20261224.md): maintenance task 53, the forest, a win and a loss: the
  searches as buttons and when their tokens are made, each page and who shares it, what the game no longer prints and what
  says it now, the choices the brief left open, a loss that was an error, and the tests (2026-12-24).
- [MAINT54-20261224.md](history/maintenance/MAINT54-20261224.md): maintenance task 54, the healer and the masters: the
  potions as buttons and which of them show, what a master's fight leads to, what the game no longer prints and what says
  it now, 1.1.2's lines that came back, the choices the brief left open, two tests that tested nothing, and the tests
  (2026-12-24).
- [MAINT54B-20261224.md](history/maintenance/MAINT54B-20261224.md): maintenance task 54b, a player's fight goes on to its end:
  what holds a player's fight, what a win and a loss settle against, an opponent who is playing, a loss with instant
  experience on, the page for lost links, the choices the brief left open and the tests (2026-12-24).
- [MAINT84-20261224.md](history/maintenance/MAINT84-20261224.md): maintenance task 84, eight small fixes: the limits on signing
  up and on changing an address asked first, a master's fight, more Dragon Points than kills, the reminder, two names for a
  translation, the taunt, the debug log, every way a sign-up and a change of address can end, and the tests (2026-12-24).
- [MAINT55-20261224.md](history/maintenance/MAINT55-20261224.md): maintenance task 55, the talk: a comment's row, "New since
  you were here" and the time it goes by, the times that move on, the box and the pages, and the talk first in the gardens, the
  Veteran's Club and at the inn's tables; every line that moved or lost its color, the numbers of the first screen, and the tests
  (2026-12-24).
- [MAINT56-20261225.md](history/maintenance/MAINT56-20261225.md): maintenance task 56, the village's map: how the menu's links
  become a map, the proof that they are the same links, every line of the six villages that moved or lost its color, the words of
  each place, the numbers of the first screen, what the tasks after it can use, and the tests (2026-12-25).
- [MAINT57-20261225.md](history/maintenance/MAINT57-20261225.md): maintenance task 57, players and their lists: the row, the four
  pages, the proof about attacks, the kept page and the allowed links, every line that moved, came back or changed, the queries and
  times, the numbers of the first screen, what the tasks after it can use, and the tests (2026-12-25).
- [MAINT58-20261225.md](history/maintenance/MAINT58-20261225.md): maintenance task 58, the shops: the card and the row, the
  four pages, the proof about purchases, the addresses, every line that moved, came back or lost its color, the numbers of the
  first screen, what the tasks after it can use, and the tests (2026-12-25).
- [MAINT59-20261225.md](history/maintenance/MAINT59-20261225.md): maintenance task 59, the bank and Dag: the bank on one page,
  Send Gold, the loan and Dag's table, the proof about the gold, every line that moved or lost its color, the numbers of the
  first screen, the stables' fault of task 58, and the tests (2026-12-25).
- [MAINT60-20261225.md](history/maintenance/MAINT60-20261225.md): maintenance task 60, the inn, its drinks and its rooms: the
  inn's one group, the bar's rows and the line about each drink, the elixirs and a room, the proof about the gold and the gems,
  every line that moved, came back or lost its color, the numbers of the first screen, and the tests (2026-12-25).
- [MAINT61-20261225.md](history/maintenance/MAINT61-20261225.md): maintenance task 61, Cedrik's other business, Violet and
  Seth: the bribe's offers and what they buy, the seven tries and the chats, the proof about their numbers, the addresses,
  every line that moved or lost its color, the numbers of the first screen, and the tests (2026-12-25).
- [MAINT85-20261225.md](history/maintenance/MAINT85-20261225.md): maintenance task 85, color codes read letters: a mark and the
  letter after it, a mark at the end of a text, the word filter, the copy the game keeps of a page, the comparison and the
  tests (2026-12-25).
- [MAINT62-20261225.md](history/maintenance/MAINT62-20261225.md): maintenance task 62, the dead: the Shades, the graveyard,
  torments, the mausoleum, haunting and early resurrection, the proof about their numbers, the addresses, every line that
  moved, came back or lost its color, the numbers of the first screen, and the tests (2026-12-25).
- [MAINT63-20261226.md](history/maintenance/MAINT63-20261226.md): maintenance task 63, the Green Dragon and dragon points:
  the cave, the fight, her fall, her speech and the points, the comparison with the code before, the addresses, every line that
  moved, changed or lost its color, the numbers of the first screen, and the tests (2026-12-26).
- [MAINT64-20261226.md](history/maintenance/MAINT64-20261226.md): maintenance task 64, events in the forest, the outhouses and
  Seth's song: how a search opens an event, what guards it and how it ends, Audrey in the village, the menu's press, the
  comparison with the code before, the addresses, every line that moved, came back or lost its color, the numbers of the first
  screen, and the tests (2026-12-26).
- [MAINT65-20261226.md](history/maintenance/MAINT65-20261226.md): maintenance task 65, the Dark Horse Tavern, the
  old man's three games and the barman: the pages, what guards a wager and a payment, the comparison with the code before, the
  addresses, every line of 1.1.2's four modules and where it is read now, the numbers of the first screen, and the tests
  (2026-12-26).
- [MAINT86-20261226.md](history/maintenance/MAINT86-20261226.md): maintenance task 86, names in the character panel: where
  each of the seven names is shown, what a module reads, the comparison with the code before and the tests (2026-12-26).
- [MAINT66-20261226.md](history/maintenance/MAINT66-20261226.md): maintenance task 66, travel, the gypsy, the lodge and the
  hats: the pages, what guards the gold and a trip, the hats' sizes, the addresses, every line and label that moved or changed,
  the numbers of the first screen, and the tests (2026-12-26).
- [MAINT66B-20261226.md](history/maintenance/MAINT66B-20261226.md): maintenance task 66b, the hat's price and the lodge's
  door: a hat under a raised starting price, the door's menu, "The Whole List" and two corrected words (2026-12-26).
- [MAINT87-20261226.md](history/maintenance/MAINT87-20261226.md): maintenance task 87, the lodge sells for points: The Lodge's
  Book, what guards each purchase and the points, the upgrade, every page that shows a name, the lodge and the inn line by line,
  the numbers of the first screen, and the tests (2026-12-26).
- [MAINT87B-20261227.md](history/maintenance/MAINT87B-20261227.md): maintenance task 87b, colors in a player's name: what a
  name may be, what guards the purchase, what the colors stay through, each search, the pages that show a name plain, the
  numbers of the first screen, and the tests (2026-12-27).
- [MAINT67-20261227.md](history/maintenance/MAINT67-20261227.md): maintenance task 67, Thornquill's Gallery: the five pages,
  what guards each purchase, the addresses, every line and label that moved or changed, the numbers of the first screen,
  where a refused page opens, and the tests (2026-12-27).
- [MAINT68-20261227.md](history/maintenance/MAINT68-20261227.md): maintenance task 68, clans: the pages, who may do what to
  whom, the letters, leaving, the addresses, every line that moved or changed, the numbers of the first screen, and the tests
  (2026-12-27).
- [MAINT69-20261227.md](history/maintenance/MAINT69-20261227.md): maintenance task 69, The Crier's Board: the pages, what
  must not leak, what guards each press, the two things from task 68, the buttons, the addresses, every line that moved or
  changed, the numbers of the first screen, and the tests (2026-12-27).
- [MAINT70-20261227.md](history/maintenance/MAINT70-20261227.md): maintenance task 70, mail, and papers as pages of the game:
  Back to the Game and what it was compared by, the parts that are the player's alone, every link that opened a window, each
  refusal of a letter, what the game stores, every line that moved or changed, the numbers of the first screen, and the tests
  (2026-12-27).
- [MAINT71-20261227.md](history/maintenance/MAINT71-20261227.md): maintenance task 71, the news, the Message of the Day and the
  petition: every line of news before and after, the news' ends, each refusal of a petition and a vote, what is stored, each
  address of a form opened without one, every line that moved or changed, the numbers of the first screen, and the tests
  (2026-12-27).
- [MAINT72-20261227.md](history/maintenance/MAINT72-20261227.md): maintenance task 72, help and About: every sentence of the help
  that changed and what else in it the game no longer does, each setting's name with what the game does with it, the modules'
  credits and addresses, every line that moved or changed, the numbers of the first screen, and the tests (2026-12-27).
- [MAINT73-20261228.md](history/maintenance/MAINT73-20261228.md): maintenance task 73, Preferences: each preference with its name,
  its part and what reads it, each answer of each part, where a typed password was looked for, the one count of letters, every line
  that moved or changed, the numbers of the first screen, and the tests (2026-12-28).
- [MAINT74-20261228.md](history/maintenance/MAINT74-20261228.md): maintenance task 74, Staff Home and the records: the parts of a staff
  page, each link and button the five pages had with what does its work now, each need of the checklist, each address, the pages'
  heights before and after, what a player's page loads, and the tests (2026-12-28).
- [MAINT75-20261228.md](history/maintenance/MAINT75-20261228.md): maintenance task 75, accounts: what the parts gained, where each link and
  button of these pages is now, each field's line, what a save answers in each case, each address that answers differently, the pages'
  heights before and after, and the tests (2026-12-28).
- [MAINT76-20261228.md](history/maintenance/MAINT76-20261228.md): maintenance task 76, moderation: what the parts gained, where each link and
  button of these pages is now, the places each flag is offered, what each press answers in each case, each address that answers
  differently, the pages' heights before and after, what a player's page loads, and the tests (2026-12-28).
- [MAINT77-20261228.md](history/maintenance/MAINT77-20261228.md): maintenance task 77, petitions, bans and contributor points: what the
  parts gained, where each link and button of these pages is now, what each press answers in each case, how an answer goes through the
  mail's own code, upgrade step 0016, each address that is new or answers differently, the pages' heights before and after, and the
  tests (2026-12-28).
- [MAINT78-20261228.md](history/maintenance/MAINT78-20261228.md): maintenance task 78, settings: what the parts gained, where each link
  and button of the page is now, what each press answers in each case, what a session keeps and what each token is bound to, how the 127
  settings are known to be the same, each address that is new or answers differently, the pages' heights and bytes before and after, and the
  tests (2026-12-28).
- [MAINT78B-20261228.md](history/maintenance/MAINT78B-20261228.md): maintenance task 78b, modules, web maintenance and account mail: what
  the parts gained, where each link and button of the old pages is now, what each press answers in each case, how each module's
  operations and settings are known to do what they did, where the maintenance address is at every moment, each address that is new or
  answers differently, the pages' heights and bytes before and after, and the tests (2026-12-28).
- [MAINT79-20261229.md](history/maintenance/MAINT79-20261229.md): maintenance task 79, installing, upgrading and the game that is down:
  what the parts are, each screen of the setup page with its cases, each page of a game that is down before and after, a character that
  can't be opened, an error nobody caught, how the setup page's rules are known to hold, the pages' heights and bytes before and after,
  and the tests (2026-12-29).
- [MAINT80-20261229.md](history/maintenance/MAINT80-20261229.md): maintenance task 80, the editors for creatures, masters, weapons and
  armor: what the parts gained and how the next editors use them, where each link and button of the old pages is now, what each press
  answers in each case, how a save is known to write only what it should and what players meet to be the same, each address that is new or
  answers differently, the pages' heights and bytes before and after, and the tests (2026-12-29).
- [MAINT81-20261229.md](history/maintenance/MAINT81-20261229.md): maintenance task 81, the editors for mounts, companions and drinks: what
  the shared editor gained and how the next editors use it, who reaches a drink's settings for modules, where each link and button of the old
  pages is now, what each press answers in each case, how a save is known to write only what it should and that no gem or gold piece moves
  otherwise, the two bars before and after, what of the old notes is true, the pages' heights and bytes, and the tests (2026-12-29).
- [MAINT82-20261229.md](history/maintenance/MAINT82-20261229.md): maintenance task 82, titles, taunts and rude words: what the pages use of the
  shared editor and what it gained, where each link and button of the old pages is now, what each press answers in each case, how a save is known
  to write only what it should, the word filter's two rules with the lines that were compared, what a stored word it can't read does on each page,
  what a new player is called without a title, the pages' heights and bytes, and the tests (2026-12-29).
- [MAINT82B-20261230.md](history/maintenance/MAINT82B-20261230.md): maintenance task 82b, bounties, messages, polls and translating: what the pages
  use of the shared editor and what it gained, where each link and button of the old pages is now, what each press answers in each case, how a page
  opened over a fight is known to give it back, where a translation is stored from each of the two pages and where it was seen, the marks a
  translation may have, each address that is new or answers differently, the pages' heights and bytes, and the tests (2026-12-30).
- [MAINT83-20261230.md](history/maintenance/MAINT83-20261230.md): maintenance task 83, the last look: the lines a fight prints itself, each
  with where it was seen in the text color, when a player's card is a fallen one, how each of the README's seven pictures was taken, what was
  found and left alone, and the tests (2026-12-30).
- [MAINT88-20261228.md](history/maintenance/MAINT88-20261228.md): maintenance task 88, what search engines get: a crawler's walk
  before and after, the list of the public pages, the head of each kind of page as it is sent, each address that answers
  differently, the hops of signing in and out, and the tests (2026-12-28).
- [MAINT89-20261230.md](history/maintenance/MAINT89-20261230.md): maintenance task 89, what can go wrong: the 27 parts, each with its files and the
  test that holds it, how a clan ends, how long a setting may be, what the upgrade step did to a `1.1.0` database, every test that changed with why,
  what was found and left alone, and the tests (2026-12-30).
- [MAINT89B-20261230.md](history/maintenance/MAINT89B-20261230.md): maintenance task 89b, looks, words, documents and tests: the 29 parts, each with its
  files and what holds it, where the buttons of automatic fighting stand and what each fight offers, who leads a clan after a deletion, the 23 headings,
  what seven tests left to chance, to the hour or to the test before them, what was found and left alone, and the tests (2026-12-30).
- [MAINT90-20261230.md](history/maintenance/MAINT90-20261230.md): maintenance task 90, a stored fight that can't go on: the eight ways a
  player was shut out, what ends at the new day and what stays, the Dragon's level in the staff's Repair, what was found and left alone, and the
  tests (2026-12-30).
- [MAINT91-20261231.md](history/maintenance/MAINT91-20261231.md): maintenance task 91, the last known leftovers: the ten parts, each with its
  files and the test that holds it, where a translator's T's stand and which stay beside their text, how collecting works, every test that changed
  with why, what was found and left alone, CI's failed runs, the three follow-ups, and the tests (2026-12-31).
- [MAINT43-20261231.md](history/maintenance/MAINT43-20261231.md): maintenance task 43, the `1.2.0-rc.1` version commit: each line
  of the tag message and of the notes with what it was checked against, the sentences of the living documents that
  changed, the package and the upgrades from `v1.1.0` with a shell and through `setup.php`, and the tests (2026-12-31); and, under "The
  cut", the tag, the pre-release and CI's runs (added 2027-01-01).
- [MAINT92-20270101.md](history/maintenance/MAINT92-20270101.md): maintenance task 92, one CI leg for a pull request and all three at night
  and before a release: the rule and Jim's decision, what was measured, what was run, and what can only be seen after the merge (2027-01-01).
- [MAINT93-20261231.md](history/maintenance/MAINT93-20261231.md): maintenance task 93, the Dragon's mark on the Dark Horse: why a slayer
  could not leave the tavern, the versions with the fault, the three parts, the tests on the code before and after, and what was found and left
  alone (2026-12-31).
- [MAINT94-20261231.md](history/maintenance/MAINT94-20261231.md): maintenance task 94, what the test of `1.2.0-rc.1` found: the eight
  parts with their files and tests, every test that changed with why, the tests on the code before and after, what was found and left alone,
  the local runs, and the follow-up on tests that hold on any day (2026-12-31).
- [MAINT95-20270101.md](history/maintenance/MAINT95-20270101.md): maintenance task 95, the ground of the one feed: the eight parts, the
  upgrade step, the one rule for who sees what and how fast it is, who may act and who may speak, each action with its refusals, what was chosen,
  how the pages were compared, and the tests (2027-01-01).
- [MAINT96-20270101.md](history/maintenance/MAINT96-20270101.md): maintenance task 96, the same post in every chat: the ten parts with their files and
  tests, how a press works and what tells of it, every test that changed with why, the numbers, what was chosen and what was found and left alone
  (2027-01-01).
- [MAINT97-20270101.md](history/maintenance/MAINT97-20270101.md): maintenance task 97, the feed and its button: the ten parts with their files and
  tests, where a post from the feed goes, what tells of whom a player follows, how the number is counted, every test that changed with why, the
  numbers, what was chosen and what was found and left alone (2027-01-01).
- [MAINT98-20270101.md](history/maintenance/MAINT98-20270101.md): maintenance task 98, a player's page: the eleven parts with their files and
  tests, the two ways into the game, what tells of whom a player follows or blocks, what the upgrade step moves, every test that changed with
  why, the numbers, what was chosen and what was found and left alone (2027-01-01).
- [MAINT99-20270101.md](history/maintenance/MAINT99-20270101.md): maintenance task 99, the staff's side: the eleven parts with their files and
  tests, what one press writes, whose a line is in SQL as in PHP, what tells of who reported and of whom a player follows or blocks, what the upgrade step adds, every test
  that changed with why, the numbers, what was chosen and what was found and left alone (2027-01-01).
- [MAINT100-20270102.md](history/maintenance/MAINT100-20270102.md): maintenance task 100, @Name: the eight parts with their files and tests, which names call
  whom and which don't, how a name is kept and shown, what nobody may learn of it, every test that changed with why, the numbers, what was chosen and what was found and
  left alone (2027-01-02).
- [MAINT101-20270102.md](history/maintenance/MAINT101-20270102.md): maintenance task 101, the old board goes, its data moved: what the step moves and what it leaves out, kind by
  kind, each of the 55 tests of the board with the test that holds its rule today, every other test that changed, how fast it is, the two small faults, what of the board is still
  named and where, what was chosen and what was found and left alone (2027-01-02).
- [RELEASE-NOTES-1.1.0-rc.1.md](RELEASE-NOTES-1.1.0-rc.1.md): the notes for `1.1.0-rc.1`, the first test build of
  `1.1.0` (2026-12-01).
- [RELEASE-NOTES-1.1.0-rc.2.md](RELEASE-NOTES-1.1.0-rc.2.md): the notes for `1.1.0-rc.2`, the second test build of
  `1.1.0` (2026-12-04).
- [RELEASE-NOTES-1.1.0-rc.3.md](RELEASE-NOTES-1.1.0-rc.3.md): the notes for `1.1.0-rc.3`, the third test build of
  `1.1.0` (its version set on 2026-12-04; cut on 2026-12-05).
