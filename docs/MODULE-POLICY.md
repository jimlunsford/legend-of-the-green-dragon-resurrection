# Module admission policy

Which modules ship with Resurrection, and what admitting another one takes. How to write or port a module to the rules every page follows now (hooks, presentation, the Content Security Policy, the entry guard, POST and CSRF, secrets, SQL, versions and upgrades) is in [`MODULE-AUTHOR-GUIDE.md`](MODULE-AUTHOR-GUIDE.md).

## What ships

The 24 modules bundled with LoGD 1.1.2; the modules admitted from the module archive by name: since maintenance
task 26 (2026-12-19), Deimos' Haberdashery 2.6 (`haberdasher`), and since maintenance task 28 (2026-12-20), Multiple
Cities 1.0 (`cities`); and the modules Phoenix 2:33 LLC builds for the game: since maintenance task 31 (2026-12-20),
Thornquill's Gallery (`gallery`, 1.2 since maintenance task 98), since maintenance task 39 (2026-12-21), The
Crier's Board 1.0 (`criersboard`), and since maintenance task 87 (2026-12-26), The Lodge's Book 1.0 (`lodgebook`). 29 in
all, and no others.

- All 29 are certified: install, activate, deactivate, reactivate, reinstall, settings and preferences round trips,
  their hooks, events and gameplay changes, and all 29 active together ([`BUNDLED-MODULE-CERTIFICATION.md`](BUNDLED-MODULE-CERTIFICATION.md),
  29 PASS: the 24 in Phase 3, `haberdasher` in maintenance task 26, `cities` in maintenance task 28, `gallery` in
  maintenance task 31, `criersboard` in maintenance task 39, `lodgebook` in maintenance task 87).
- A fresh install activates the 24 that 1.1.2's installer recommended, `haberdasher` among them (1.1.2's
  `$recommended_modules` lists it), and `gallery` and `lodgebook`, which are on by default (Jim's decisions for maintenance
  tasks 31 and 87).
  `game_fivesix` and `cities`, the two bundled modules from 1.1.2 or the archive not on that list, and `criersboard`
  (Jim's decision for maintenance task 39: a host turns it on in Modules) are installed and inactive;
  `--modules=none` installs all 29 inactive
  ([`PHASE4-TASK1B-FRESH-INSTALL-20261029.md`](history/phase-4/PHASE4-TASK1B-FRESH-INSTALL-20261029.md)). A game upgraded from an
  earlier release gets `haberdasher` installed and active by the upgrade step `0011-haberdasher`, and `cities` installed
  and inactive by `0012-cities`, `gallery` installed and active by `0013-gallery`, `criersboard` installed and
  inactive, with its tables, by `0014-criersboard`, and `lodgebook` installed and active by `0015-lodgebook`, which also
  gives each account 25 points for each dragon it has slain, each with the fresh install's own functions, so the two end the same
  ([`MAINT26-20261219.md`](history/maintenance/MAINT26-20261219.md), [`MAINT28-20261220.md`](history/maintenance/MAINT28-20261220.md),
  [`MAINT31-20261220.md`](history/maintenance/MAINT31-20261220.md), [`MAINT39-20261221.md`](history/maintenance/MAINT39-20261221.md), [`MAINT40-20261221.md`](history/maintenance/MAINT40-20261221.md), [`MAINT41-20261221.md`](history/maintenance/MAINT41-20261221.md), [`MAINT87-20261226.md`](history/maintenance/MAINT87-20261226.md)).
- Only bundled modules install: the Modules page installs a module only if it is in `resurrection_bundled_modules()`, and any other installed module may only be deactivated. Every operation of the Modules page is a POST with CSRF and a one-use intent, and dependencies and activation are enforced ([`MODULE-MANAGER-AUTHORITY-20261017.md`](history/phase-3/MODULE-MANAGER-AUTHORITY-20261017.md)).
- Module code is trusted PHP: it runs with the game's full rights over the database and the server. The certification covers these 29 only.

## Admission from the module archive

Jim's decisions, recorded here as he made them:

- **2026-12-18.** Modules from the archive `jimlunsford/lotgd-modules` (`PROVENANCE.md`, "Module archive") are in
  scope. Each is admitted one at a time, only when a task prompt names it, and only through the review, the component
  record ([`LICENSING-AND-PROVENANCE.md`](LICENSING-AND-PROVENANCE.md)) and the certification below, as a specific
  version marked APPROVED FOR RESURRECTION.
- **2026-12-18.** The rule against the Cities module goes.
- **2026-12-18.** Some kinds stay out: advertising, mightyblogs, charrestore, TopWebGames, payment modules, remote
  integrations and developer utilities. Nor is a module admitted that would re-enable a disabled surface (LoGDnet, the
  SQL and PHP console, historical payments, the source viewer, legacy recovery).
- **2026-12-19.** The first module admitted is Deimos' Haberdashery, in maintenance task 26, and it is on by default:
  a fresh install activates it, and an upgraded game gets it installed and active too, so the two end the same. It is
  admitted under CC BY-NC-SA 2.0 on contextual evidence; its file names no license, the open question in its
  component record.
- **2026-12-19.** Multiple Cities comes in as its own task, admitted as Deimos' Haberdashery was: the review, the
  component record, the port and the certification. It is maintenance task 28.
- **2026-12-20.** It is admitted under CC BY-NC-SA 2.0 on contextual evidence: its `"download"=>"core_module"`, its
  author Eric Stevens, one of 1.1.2's, 1.1.2's installer naming it, and the four race modules written for it. Its file
  names no license, the open question in its component record.
- **2026-12-20.** It is bundled and installed, off by default, as `game_fivesix` is: 1.1.2's installer left it off the
  recommended list ("I don't think this is good for most people"). A fresh install installs it inactive, and an
  upgraded game gets it installed and inactive. A host turns it on in Modules.

| Module | Version | Admitted | On by default | Records |
|---|---|---|---|---|
| `haberdasher` (Deimos' Haberdashery, by Red Yates) | 2.6 | Maintenance task 26, 2026-12-19 | Yes | [`MAINT26-20261219.md`](history/maintenance/MAINT26-20261219.md), its component record in [`LICENSING-AND-PROVENANCE.md`](LICENSING-AND-PROVENANCE.md), [`BUNDLED-MODULE-CERTIFICATION.md`](BUNDLED-MODULE-CERTIFICATION.md), [`CHANGES-FROM-1.1.2.md`](CHANGES-FROM-1.1.2.md) |
| `cities` (Multiple Cities, by Eric Stevens) | 1.0 | Maintenance task 28, 2026-12-20 | No: installed, inactive | [`MAINT28-20261220.md`](history/maintenance/MAINT28-20261220.md), its component record in [`LICENSING-AND-PROVENANCE.md`](LICENSING-AND-PROVENANCE.md), [`BUNDLED-MODULE-CERTIFICATION.md`](BUNDLED-MODULE-CERTIFICATION.md), [`CHANGES-FROM-1.1.2.md`](CHANGES-FROM-1.1.2.md) |

## Jim Lunsford's own modules

Modules Phoenix 2:33 LLC builds for the game, Jim Lunsford's own work. Each comes in by the task that builds it, through
the same review, component record and certification as an archive module, with no archive copy to compare it with. Each
file's header gives its license.

| Module | Version | Added | On by default | Records |
|---|---|---|---|---|
| `gallery` (Thornquill's Gallery, by Jim Lunsford) | 1.2 | Maintenance task 31, 2026-12-20 (1.0); maintenance task 32, 2026-12-20 (1.1); maintenance task 98, 2027-01-01 (1.2) | Yes | [`MAINT31-20261220.md`](history/maintenance/MAINT31-20261220.md), [`MAINT32-20261220.md`](history/maintenance/MAINT32-20261220.md), [`MAINT98-20270101.md`](history/maintenance/MAINT98-20270101.md), its component record in [`LICENSING-AND-PROVENANCE.md`](LICENSING-AND-PROVENANCE.md), [`BUNDLED-MODULE-CERTIFICATION.md`](BUNDLED-MODULE-CERTIFICATION.md), [`CHANGES-FROM-1.1.2.md`](CHANGES-FROM-1.1.2.md) |
| `criersboard` (The Crier's Board, by Jim Lunsford, built from Bonumark Stream) | 1.0 | Maintenance task 39, 2026-12-21, with follows since task 40 and reports, blocks and staff removal since task 41 | No: installed, inactive | [`MAINT39-20261221.md`](history/maintenance/MAINT39-20261221.md), [`MAINT40-20261221.md`](history/maintenance/MAINT40-20261221.md), [`MAINT41-20261221.md`](history/maintenance/MAINT41-20261221.md), its component record in [`LICENSING-AND-PROVENANCE.md`](LICENSING-AND-PROVENANCE.md), [`BUNDLED-MODULE-CERTIFICATION.md`](BUNDLED-MODULE-CERTIFICATION.md), [`CHANGES-FROM-1.1.2.md`](CHANGES-FROM-1.1.2.md) |
| `lodgebook` (The Lodge's Book, by Jim Lunsford) | 1.0 | Maintenance task 87, 2026-12-26 | Yes | [`MAINT87-20261226.md`](history/maintenance/MAINT87-20261226.md), its component record in [`LICENSING-AND-PROVENANCE.md`](LICENSING-AND-PROVENANCE.md), [`BUNDLED-MODULE-CERTIFICATION.md`](BUNDLED-MODULE-CERTIFICATION.md), [`CHANGES-FROM-1.1.2.md`](CHANGES-FROM-1.1.2.md) |

A host may change their own copy under the license (`LICENSE.txt`). A module added to a copy that way has had none of the review below; whoever adds it takes that on.

## What admitting a module takes

File presence in the historical archive is not Resurrection support: the archive preserves historical material, and
Resurrection curates an implementation. A task prompt names the module and its version. Review the module for
provenance, licensing, author attribution, dependencies, runtime compatibility, database behavior, security, gameplay
behavior and fit with the release, with every support file and asset, never the entrypoint alone. If anything points
against the license it is admitted on (another license, a restriction, a rights claim, an asset or text whose rights are
unclear), or it depends on another archive module, stop and report before porting. Then write its component record
([`LICENSING-AND-PROVENANCE.md`](LICENSING-AND-PROVENANCE.md)), port it to the author guide's rules, certify it as the
others were, register it, give an upgraded game what a fresh install gives it, and meet the rest of the author guide
([`MODULE-AUTHOR-GUIDE.md`](MODULE-AUTHOR-GUIDE.md), section 9). Record every behavior it adds or changes in
[`CHANGES-FROM-1.1.2.md`](CHANGES-FROM-1.1.2.md).

## History (as recorded)

Until maintenance task 28 (2026-12-20), Jim's decision of 2026-12-18 above went on "Cities is not imported: no task has
named it.", and "What ships" counted 25 modules, 25 PASS, with `game_fivesix` the one bundled module installed inactive.

Until maintenance task 26 (2026-12-19), "What ships" said "The 24 modules bundled with LoGD 1.1.2, and no others", the
section "What admitting a module would take" began "For the record, and for anyone reviewing a module for their own
copy.", and this policy had a section "No other module is admitted", which read:

> Resurrection was finished at 1.0.0, and after it took bug fixes only (Jim's decision of 2026-11-13); `1.1.0`, for which Jim reopened it on 2026-11-30, adds only the tasks he names, and no module among them. So the 24 are final: no module is added to a release. Archive-only modules and the Cities module are never imported, and nothing comes from the separate module archive (`PROVENANCE.md`, "Module archive") to raise the module count: no advertising, mightyblogs, charrestore, TopWebGames or payment modules, remote integrations or developer utilities.
>
> A host may change their own copy under the license (`LICENSE.txt`). A module added to a copy that way has had none of the review below; whoever adds it takes that on.

The policy as it stood before Phase 3 certified the 24 and before the finish line, kept as written below. Its lab (APPROVED FOR CHARACTERIZATION) was never run: the project read 1.1.2's behavior from the source at the historical tag ([`CHARACTERIZATION-PLAN.md`](CHARACTERIZATION-PLAN.md) is the plan, kept as a record).

How to write or port a module to the rules every page follows now (hooks, presentation, the Content Security Policy, the entry guard, POST and CSRF, secrets, SQL, versions and upgrades) is in [`MODULE-AUTHOR-GUIDE.md`](MODULE-AUTHOR-GUIDE.md). This policy decides which modules ship.

File presence in the historical archive is not Resurrection support. The archive preserves historical material; Resurrection curates an implementation.

Review every proposed module for provenance, licensing, author attribution, dependencies, runtime compatibility, database behavior, security, gameplay behavior and fit with release goals. Include support files and assets. Never clear a module based on its entrypoint alone.

### Status vocabulary

Use a set of explicit review states because a module may need more than one kind of work:

- HISTORICAL: preserved reference, no support claim.
- UNDER REVIEW: evaluation in progress.
- APPROVED FOR CHARACTERIZATION: permitted only in the isolated synthetic lab.
- COMPATIBILITY WORK REQUIRED: runtime/API/schema changes needed.
- SECURITY WORK REQUIRED: unsafe boundaries unresolved.
- RIGHTS REVIEW REQUIRED: license/provenance questions unresolved.
- DEFERRED: outside the current milestone.
- APPROVED FOR RESURRECTION: a specific version has completed rights, behavior, compatibility and security gates.
- RETIRED / OBSOLETE INTEGRATION: retained historically but not part of current product scope.

Lab approval does not imply public-hosting or release approval. Record tested core/module versions, required assets/tables, result evidence and remaining work. Activation requires separate deliberate selection.

### Foundation scope

Only the 24 entrypoints and 13 supporting module files already in the exact core are present. The initial representative candidates are listed in `tests/characterization/module-set.json`. Most remain historical-only; lab observations must identify which were actually installed/activated/exercised.

Do not import advertising, mightyblogs, charrestore, TopWebGames, payment modules, remote integrations or developer utilities from the separate archive just to increase module coverage.

### Confirmed mismatch

Archived `icecaravan` requires `icetown >= 1.3`, but archived `icetown` reports `1.0`. Do not change its version string to satisfy the dependency checker. Investigate original revision, required API and behavior. Neither module is admitted in this foundation.

### Modern engineering phase

The same 24 bundled entrypoints remain. Phase 3 certified all 24: install, activate, deactivate, reactivate, reinstall, settings and preferences round trips, their hooks, events and gameplay changes, and all 24 active together (`BUNDLED-MODULE-CERTIFICATION.md`, 24 PASS). Every module manager operation is a POST with CSRF and a one-use intent, only bundled modules install, and dependencies and activation are enforced (`MODULE-MANAGER-AUTHORITY-20261017.md`). A fresh install activates the 23 recommended modules by default (`PHASE4-TASK1B-FRESH-INSTALL-20261029.md`). Module code is still trusted PHP: the certification covers these 24 only, and any other module needs its own admission review under this policy. The archived module set remains outside the project; none is imported.
