# Licensing and provenance working position

This is an engineering rights ledger and working interpretation, not a legal ruling. "Where it stands" summarizes it;
the sections after it give the reasoning, and the dated sections record each change as it was made.

## Where it stands

As of maintenance task 39 (2026-12-21):

- **The core.** LoGD 1.1.2's code and text are under Creative Commons Attribution-NonCommercial-ShareAlike 2.0 and the
  terms in `LICENSE.txt`, whose authors' text is kept as they wrote it under a short note. Resurrection's
  modifications and additions are Copyright (c) 2026 Jim Lunsford, under the same terms. The project is
  noncommercial.
- **Credits.** The original authors' copyright notices and credits stay as they are. `NOTICE` states the Resurrection
  credit as section 4(d) of the license describes it, and adds no term of its own (S9, closed by Jim's decision of
  2026-11-12: below).
- **Art.** The original art in `assets/scenes/`, `assets/places/` (small pictures cut from the scenes), `assets/portraits/`,
  `assets/icons/`, `assets/events/` and `assets/brand/`, and the game's four icon files, is Copyright (c) 2026 Jim Lunsford under CC BY-SA 4.0 (`assets/LICENSE`).
- **Fonts.** Inter and Manrope, under the SIL Open Font License 1.1 (`THIRD-PARTY-LICENSES.md`).
- **Development packages.** PHPUnit, PHPStan and their dependencies keep their own licenses (MIT or BSD-3-Clause).
  Composer installs them; they are not in the repository or the release package.
- **The feed and every place to talk**, built from Jim's own Bonumark Stream, are part of the core and under its license
  (2027-01-01 and 2027-01-02, below).
- **Jim Lunsford's own modules.** Thornquill's Gallery (`modules/gallery.php`, maintenance task 31) and The Lodge's Book
  (`modules/lodgebook.php`, maintenance task 87), Jim Lunsford's own work, are each Copyright (c) 2026 Jim Lunsford and offered under either license, as its user chooses:
  the GNU Affero General Public License, version 3 or any later version, with an additional permission under its
  section 7 to convey and run it combined with LoGD 1.1.2 or a work based on it; or CC BY-NC-SA 2.0, the core's.
  Each header gives the terms; `LICENSE-AGPL-3.0.txt` holds the AGPL's text (Jim's decision for maintenance task 31;
  2026-12-20 and 2026-12-26, below).
- **No other file is labeled AGPL.** For AGPL code other than Jim's own modules, bundled in this repository and run
  inside the noncommercial core, the open question stands: hosts may be unable to satisfy both licenses. A clean-room
  rewrite under AGPL-3.0-or-later is a possible future, not started.
- **Modules from the archive.** The module archive has no blanket license grant. Its modules are admitted one at a
  time, each only when a task prompt names it, with a component record (Jim's decision of 2026-12-18). Two are:
  Deimos' Haberdashery 2.6 (`modules/haberdasher.php`, maintenance task 26) and Multiple Cities 1.0
  (`modules/cities.php`, maintenance task 28), each admitted under the core's terms on contextual evidence; neither
  file names a license, the open question in each record (2026-12-19 and 2026-12-20, below).
- **Still open.** The inherited core images still in `images/` (two, both in use) have no asset-level ledger;
  third-party material inside the 1.1.2 tree has not been reviewed file by file; neither Deimos' Haberdashery's file
  nor Multiple Cities' names a license.

## Inherited core

The historical `LICENSE.txt` is preserved, under a short note at its top (Jim, 2026-12-20, maintenance task 29), and the authors' text below the note is byte for byte the tag's. It identifies **Creative Commons Attribution-NonCommercial-ShareAlike 2.0**, links to that legal text, and supplies additional LoGD-specific source/public-performance expectations and exceptions.

The project is **noncommercial**. Section 4(c) of the license says: "You may not exercise any of the rights granted to
You in Section 3 above in any manner that is primarily intended for or directed toward commercial advantage or private
monetary compensation." `NOTICE` quotes the whole clause. Do not claim commercial use is permitted. Retain attribution, copyright notices and ShareAlike obligations. Modifications are contemplated by the inherited terms, but that does not permit blanket relicensing to MIT, GPL or AGPL. Later LoGD code cannot be imported into the old GPL line as a relicensing shortcut.

The CC legal code and LoGD's explanatory/additional text are distinct evidence. Do not describe generic CC BY-NC-SA as an AGPL-style source license. `LICENSE.txt` says, in its own words, that "if you put this game on a web server and allow people 'outside of a
normal circle of family and its social acquaintances' to play there, then you are publically performing this work and
MUST either a) make any and ALL changes which you make to the game available on request (note this doesn't have to be
available via the online source display link, but they must be able to ask you for the code AND receive it in toto),
b) make arrangements privately with the authors wherein they grant you a special license, or c) remove the code
entirely from the machine." This page does not interpret it; read `LICENSE.txt` and the legal code in full. The game
offers its source through the `sourceurl` link (2026-10-24, below); the source viewer stays disabled.

Sources: [preserved LICENSE](../LICENSE.txt), [CC deed](https://creativecommons.org/licenses/by-nc-sa/2.0/), [official legal-code source](https://github.com/creativecommons/cc-legal-tools-data/blob/main/legacy/legalcode/by-nc-sa_2.0.html).

## Authorship

Eric Stevens and JT Traub are original game authors; DragonPrime developers and individual contributors retain their credits. Jim Lunsford is preservation owner and Resurrection modernization maintainer. GitHub visibility, repository ownership and the act of uploading files do not transfer authorship or supply unrestricted relicensing rights. No official endorsement is claimed.

## Modules and assets

The archive has no clean blanket license grant established for all 187 modules. `core_module` metadata and author credits are provenance clues, not sufficient independent rights clearance. Exact copies already in the core retain that distribution context but are not permission to erase individual attribution.

Admission requires a component record: path/hash, source commit, credited author, explicit/contextual license evidence, dependencies, asset/content rights, modifications and unresolved questions. Status must not imply rights cleared merely because code executes.

Known unresolved archive questions include avatar artwork use scope, riddle content provenance and contradictory funddrive distribution wording. No such extra module/content is imported here. Since 2026-12-18 an archive module is admitted only when a task prompt names it, with its component record in this file (Jim's decision; `MODULE-POLICY.md`); the first, Deimos' Haberdashery, and the second, Multiple Cities, carry no asset and no content beyond their own text
(2026-12-19 and 2026-12-20, below). Unresolved components may be omitted from Resurrection releases while remaining preserved in the original archive.

The inherited core asset collection also needs an asset-level ledger before a release. A public foundation repository is not a public-hosting approval or proof that all future release rights have been resolved. Keep source notices intact and seek rights-holder or qualified advice where uncertainty affects distribution/commercial plans.

## 2026-10-24: honoring the 1.1.2 license

Maintenance named by Jim (`UNNECESSARY-FILES-20261024.md`, "License and dead weight"). An engineering record, not a
legal ruling. What it did:

- **Source on request.** The game's "View PHP Source" link, 1.1.2's way of offering the source, pointed at the
  disabled `source.php`. It now opens the `sourceurl` setting, by default the public repository
  (https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection), with 1.1.2's text and position. The
  setting's description tells an operator who changes the game to point it at their own complete modified source.
  This supports, and does not replace, `LICENSE.txt`'s requirement that the complete modified source be given on
  request (`LICENSE.txt` itself says it need not come through the online link). Only http and https URLs are
  accepted; the URL is escaped. The source viewer is not re-enabled.
- **NOTICE.** A root `NOTICE` names Legend of the Green Dragon 1.1.2 DragonPrime Edition by Eric Stevens and JT
  Traub, with the DragonPrime Development Team and the credited module authors; CC BY-NC-SA 2.0 plus `LICENSE.txt`;
  Resurrection's modifications under the same terms; noncommercial and not endorsed; third-party libraries under
  their own licenses. `README.md` links it.
- **Third-party licenses.** `docs/THIRD-PARTY-LICENSES.md`: no runtime Composer package; 26 development packages
  (MIT or BSD-3-Clause), not tracked in the repository. No incompatible license found.
- **Required text protected.** `tests/tooling/test_license_text.py` fails if `LICENSE.txt` or `README.txt` differs
  from the tag by a byte, or if the about page's files lose or alter an original copyright line or a sentence of
  the original about and license text. Added text is allowed, as the about page itself allows.
- **Kept unchanged:** `LICENSE.txt`, `README.txt`, every copyright notice (including `common.php`'s footer
  copyright and each file's `@copyright` docblock) and the about-page text. Removed as dead weight, with Jim's
  approval: Eric Stevens's PayPal-link request comments in `lib/pageparts.php` (a request the comments themselves say
  the license does not require) and `CHANGELOG.txt` (history only, no copyright or license notice). Both stay at
  `historical-source-1.1.2`.

What stays open, before any release or hosting:

- **Archive modules.** The 187-entry module archive has no blanket license grant; each module needs the component
  record above before admission. None is imported.
- **Images, skins and templates.** The inherited core images and the 18 skins (`templates/`) have no asset-level
  ledger. Their authorship and terms are not established beyond the core's distribution context. (2026-11-05: the
  skins part is closed: Phase 5 task 15 removed the skins, see below. The inherited core images in `images/` stay
  open.)
- **Third-party material inside the 1.1.2 tree** that is not a Composer package (module code by credited authors,
  any embedded script or artwork) has not been reviewed file by file.
- **Text removed with the disabled surfaces.** 1.1.2's `source.php` and `logdnet.php` pages carried text about the
  license and copyright ("Removing valid copyright information ...", "Altering our copyright statement ..."). Those
  pages were replaced by stubs before this task and are now removed; the text stays at the tag. Whether it should
  appear somewhere in the running game is open; the about page's license text is kept in full.
- **Whether the source link and repository satisfy the "on request" terms** for a given operator is the operator's
  responsibility; the default URL fits only an unmodified copy of this repository.
- Rights-holder or qualified advice where any of this affects distribution or hosting plans.

## 2026-10-30: Resurrection's original art

Phase 5 task 5 (`PHASE5-TASK5-IMAGES-20261030.md`). An engineering record, not a legal ruling.

- **Original art.** Scene banners and race portraits in `assets/scenes/` and `assets/portraits/` (and since maintenance task 56
  small pictures cut from the scenes in `assets/places/`), original SVG drawn by
  Claude for Phoenix 2:33 LLC and approved by Jim, committed byte for byte from the command chat with their SHA-256
  checksums. Copyright (c) 2026 Phoenix 2:33 LLC, licensed under CC BY-SA 4.0 in `assets/LICENSE`, which names its
  scope exactly: `assets/scenes/`, `assets/portraits/` and `assets/icons/` then, and today `assets/places/`, `assets/events/` and
  `assets/brand/` too, with the game's four icon files. It does not cover `assets/fonts/` (SIL OFL
  1.1, `THIRD-PARTY-LICENSES.md`) or `assets/ui/` (code, under the core license). `NOTICE` and `assets/README.md`
  state the same, with the credit "Art by Phoenix 2:33 LLC, CC BY-SA 4.0".
- The art is a separate work shown by the game, not an adaptation of the 1.1.2 images: none of the inherited core
  images or skins is used or traced. The inherited images and skins keep the open item above until task 15 removes
  the skins.

## 2026-11-05: the 1.1.2 skins removed

Phase 5 task 15 (`PHASE5-TASK15-REMOVE-SKINS-20261105.md`). An engineering record, not a legal ruling.

- **The skins rights item is closed.** The 18 skins (each `.htm`, its stylesheet and its image folder: 124 files) are
  removed from `templates/`, and skin selection with them. Resurrection ships one template, `templates/resurrection.htm`,
  its own work under the core license. No 1.1.2 skin, stylesheet or skin image is shipped, so their unestablished
  authorship and terms no longer bear on what the repository distributes.
- The skins remain byte for byte, with their designers' credits, at `historical-source-1.1.2`; the tag is unchanged.
  `NOTICE` names each skin's credited designer and says where they remain.
- Still open: the inherited core images in `images/` (the task lists the ones nothing references any more; none is
  deleted), and the other items above.

## 2026-11-12: the credit within the license (Phase 6 task 11)

`PHASE6-TASK11-20261112.md`. An engineering record, not a legal ruling.

- **S9 closed by decision.** Jim decided on 2026-11-12 not to seek legal counsel: the project meets the licenses as
  written, and every statement of the credit stays within what the licenses allow. `LEGAL-REVIEW-PACKET-20261107.md`
  was not sent and is kept as a record.
- **The credit is section 4(d)'s.** Section 4(d) of CC BY-NC-SA 2.0 is the credit clause (4(c) is the noncommercial
  clause). For a Derivative Work it asks for "a credit identifying the use of the Work in the Derivative Work", the URI
  the Licensor specifies "to the extent reasonably practicable", and that "at a minimum such credit will appear where
  any other comparable authorship credit appears and in a manner at least as prominent as such other comparable
  authorship credit." Sections 4(a) and 4(b) say that you "may not offer or impose any terms" that "alter or restrict the
  terms of this License". `NOTICE`, `README.md`, `HOST-GUIDE.md` and the release notes now state the Resurrection credit
  in 4(d)'s terms and add no term, condition or penalty of their own. The template check and the built-in frame are
  described as how the software behaves, not as a license term.
- **Host duties are quoted.** Where a shipped document states what a host must do, it quotes `LICENSE.txt` or the legal
  code; this page's "Inherited core" section quotes `LICENSE.txt` in place of the earlier reading of it.
- **Kept unchanged:** `LICENSE.txt`, `README.txt`, the rendered credit and attribution lines, their links and where they
  appear, the template check, the XOR checks and the safe frame. `tests/tooling/test_credit_wording.py` keeps the
  shipped documents free of wording that adds a term.

## 2026-12-19: the first module from the archive (maintenance task 26)

`MAINT26-20261219.md`. An engineering record, not a legal ruling.

- **Jim's decisions.** On 2026-12-18 modules from the archive came into scope, each admitted one at a time, only when a
  task prompt names it, through the review, a component record here and the certification (`MODULE-POLICY.md`,
  `MODULE-AUTHOR-GUIDE.md`, section 9); some kinds stay out (`MODULE-POLICY.md`). On 2026-12-19 he named the first,
  Deimos' Haberdashery, and admitted it under CC BY-NC-SA 2.0 on contextual evidence: its `"download"=>"core_module"`
  and 1.1.2's installer recommending it. Its file names no license; that is recorded as the open question below, and
  anything pointing the other way was to stop the port. The review found nothing pointing the other way.

### Component record: Deimos' Haberdashery (`haberdasher`) 2.6

| Field | Record |
|---|---|
| Status | APPROVED FOR RESURRECTION, version 2.6 (maintenance task 26, 2026-12-19) |
| Source | `jimlunsford/lotgd-modules` at `ef92e2df4e27ff29eb596b2b27ce3c9ab2c15187`, the archive's one commit (2019-09-23); `modules/haberdasher.php`, blob `0c76ba89982938256cec8d218ff279826d90e6c4`, sha256 `596c28b48243cdd6b0dff4d00e12e549105da8958b1bba36444886f3430bd194`, 390 lines |
| Files | That one file. No support folder, no image, no data file; nothing else in the archive names it |
| Credited author | Red Yates ("aka Deimos"), in the header comment and in `"author"=>"`$Red Yates"`. The header's version history credits fixes to Kendaer and help from Saucy. All kept as written |
| Version and date | 2.6 (3/14/2005), the header's and `"version"=>"2.6"`; first written 8/10/2004 |
| License, explicit | None: the file names no license, copyright notice or terms of its own |
| License, contextual | `"download"=>"core_module"` in its module info, the value 1.1.2's own bundled modules carry; and 1.1.2's installer lists it in `$recommended_modules` (`installer.php` at `historical-source-1.1.2`, line 64), the modules the 1.1.2 distribution recommended activating. On that evidence it is admitted under the core's terms, CC BY-NC-SA 2.0 and `LICENSE.txt` (Jim's decision of 2026-12-19) |
| Evidence the other way | None found. No other license, restriction or rights claim; a search of the file for license, copyright, GPL, Creative Commons, rights, permission and distribution finds only Deimos' own line about "bragging rights" |
| Dependencies | `lib/http.php` and `lib/villagenav.php`, both core. No other module, no `requires` in its info, no table of its own |
| Assets and content | None beyond its text: Deimos' lines, the hat types and the list's headings, the author's, kept as written |
| Modifications | The port to the module author guide's rules, every change in `CHANGES-FROM-1.1.2.md` (maintenance task 26) |
| Open question | The file names no license. It is admitted on the contextual evidence above. If the author or another rights holder states other terms, the admission is reviewed again |

## 2026-12-20: the second module from the archive (maintenance task 28)

`MAINT28-20261220.md`. An engineering record, not a legal ruling.

- **Jim's decisions.** On 2026-12-19 he named Multiple Cities as its own task, admitted as Deimos' Haberdashery was:
  the review, a component record here, the port and the certification. On 2026-12-20 he admitted it under CC BY-NC-SA
  2.0 on contextual evidence: its `"download"=>"core_module"`; its author, Eric Stevens, one of 1.1.2's authors; 1.1.2's
  installer naming it; the four race modules written for it; and its file naming no license. The license stays the
  open question below, and anything pointing the other way was to stop the port. The review found nothing pointing the
  other way.

### Component record: Multiple Cities (`cities`) 1.0

| Field | Record |
|---|---|
| Status | APPROVED FOR RESURRECTION, version 1.0 (maintenance task 28, 2026-12-20) |
| Source | `jimlunsford/lotgd-modules` at `ef92e2df4e27ff29eb596b2b27ce3c9ab2c15187`, the archive's one commit (2019-09-23); `modules/cities.php`, blob `49543e14792875ad8c88ddd5ad7518a7afa87dc8`, sha256 `61cb3afe1d7035c19bc49da109b2c8c25d80bed601dd7ae1dfa9c50e1f2ff4d9`, 497 lines |
| Files | That one file. No support folder, no image, no data file. Other archive modules name it (they work with it); it names none but the two below |
| Credited author | Eric Stevens, in `"author"=>"Eric Stevens"`, kept as written. He is one of the authors 1.1.2's copyright line names (`common.php`'s `$copyright`) and the credited author of 1.1.2's four race modules |
| Version and date | 1.0, `"version"=>"1.0"`. The file has no date |
| License, explicit | None: the file names no license, copyright notice or terms of its own |
| License, contextual | `"download"=>"core_module"` in its module info, the value 1.1.2's own bundled modules carry; its author is one of 1.1.2's; 1.1.2's installer names it (`installer.php` at `historical-source-1.1.2`, line 41: `//	"cities", //I don't think this is good for most people.`, commented out of `$recommended_modules`); and 1.1.2's four race modules (`racedwarf`, `raceelf`, `racehuman`, `racetroll`, by Eric Stevens) are written for it, each answering its hooks behind `is_module_active("cities")`. On that evidence it is admitted under the core's terms, CC BY-NC-SA 2.0 and `LICENSE.txt` (Jim's decision of 2026-12-20) |
| Evidence the other way | None found. No other license, restriction or rights claim; a search of the file for license, copyright, GPL, Creative Commons, rights, permission and distribution finds nothing |
| Dependencies | Core only: `lib/forcednavigation.php`, `lib/events.php`, `lib/villagenav.php`, `lib/forestoutcomes.php`, `lib/fightnav.php` and `battle.php`. Two other modules are named, each only behind `is_module_active()`: `calendar` (a line of the capital's text) and `newbieisland` (an FAQ answer). Neither is imported, and the checks are kept. No `requires` in its info, no table of its own |
| Assets and content | None beyond its text: the travel page, the road, the capital's names and the FAQ, the author's, kept as written but for three FAQ lines (Modifications) |
| Modifications | The port to the module author guide's rules, every change in `CHANGES-FROM-1.1.2.md` (maintenance task 28). Two FAQ lines that sent players to surfaces this game does not have are removed, and what followed is re-lettered and renumbered (Jim's decision of 2026-12-20). The line that named the menu's Travel link names the village's map (Jim's decision of 2026-12-22, maintenance task 72) |
| Open question | The file names no license. It is admitted on the contextual evidence above. If the author or another rights holder states other terms, the admission is reviewed again |

## 2026-12-20: Resurrection's own module (maintenance task 31)

`MAINT31-20261220.md`. An engineering record, not a legal ruling.

- **Jim's decisions.** Thornquill's Gallery is Jim Lunsford's own work for Phoenix 2:33 LLC, the first module built for
  the game, bundled and on by default. It is offered under two licenses, as its user chooses, in the words of its
  header: the GNU Affero General Public License, version 3 or (at your option) any later version, with an additional
  permission under AGPL section 7; or Creative Commons Attribution-NonCommercial-ShareAlike 2.0, the license of LoGD
  1.1.2. The additional permission lets anyone who combines the module with LoGD 1.1.2 or a work based on it, such as
  Resurrection, containing parts under CC BY-NC-SA 2.0, convey the result and run it so that users interact with it
  over a network. Jim's decision of 2026-12-20: every module Jim builds for the game carries this header, and
  Resurrection's changes to the core stay under the core's license.
- **Why.** The project's open question (`CLAUDE.md`, Licensing) is whether AGPL code bundled here and run inside the
  noncommercial core leaves a host unable to satisfy both licenses: the AGPL alone does not allow a further
  restriction such as the noncommercial term. For a work the licensor owns outright the question can be answered by
  the licensor: the CC BY-NC-SA 2.0 option lets a host run the module as part of the game on the game's own terms, and
  the section 7 permission lets the AGPL option sit beside them, while its code stays usable apart from the game under
  a free software license. The answer covers Phoenix 2:33 LLC's own modules only; for any other AGPL code the open
  question stands as written.
- **The AGPL's text.** `LICENSE-AGPL-3.0.txt`, in the top folder and beside `upload/` in the release package, is the
  Free Software Foundation's text byte for byte (34,523 bytes, SHA-256
  `0d96a4ff68ad6d4b6f1f30f713b18d5184912ba8dd389f86aa7710db079abcb0`), copied from the LICENSE file of Jim's own
  repository `jimlunsford/proof`. The FSF allows verbatim copies (`THIRD-PARTY-LICENSES.md`).

### Component record: Thornquill's Gallery (`gallery`) 1.2

| Field | Record |
|---|---|
| Status | APPROVED FOR RESURRECTION, version 1.0 (maintenance task 31, 2026-12-20); version 1.1, the profile page (maintenance task 32, 2026-12-20); version 1.2, without it (maintenance task 98, 2027-01-01) |
| Source | Written for Resurrection in maintenance task 31: `modules/gallery.php`, the one file; no archive copy |
| Files | That one file, and its upgrade step `upgrades/0013-gallery.php`. No support folder, no image, no data file, no table of its own |
| Credited author | Jim Lunsford, for Phoenix 2:33 LLC, in `"author"=>"Jim Lunsford"` and the file's header |
| Version and date | 1.2, `"version"=>"1.2"`, 2027-01-01 (1.0 and 1.1 on 2026-12-20, maintenance tasks 31 and 32) |
| License, explicit | The header: AGPL-3.0-or-later with the section 7 additional permission, or CC BY-NC-SA 2.0, as the user chooses; Copyright (c) 2026 Jim Lunsford |
| License, contextual | Not needed: the file states its terms |
| Evidence the other way | None: the code and text are Jim's own, written for this task |
| Dependencies | Core only: `lib/player_mutation.php`, `lib/names.php` (`change_player_title()`, `resurrection_name_fits()`), since maintenance task 67 `lib/shop_view.php` (the shops' rows, buttons and answers) and `lib/village_map.php` (the parting line), `src/Ui/Art.php` and the portrait kit `assets/portraits/creature/kit.json` (Copyright (c) 2026 Jim Lunsford, CC BY-SA 4.0, read for names and levels; no new art); the `titles` table. No other module, no `requires` in its info |
| Assets and content | Odile Thornquill's lines, Jim's own, as his brief gave them; the portraits it shows are the game's existing art (`assets/LICENSE`) |
| Modifications | 1.1 (maintenance task 32): the profile page, written in the same file by Jim's brief, with the same header and terms; no other file of its own. Maintenance task 67 (2026-12-27): its pages redrawn in the same file, with the same header and terms and no line of Odile Thornquill's gone. 1.2 (maintenance task 98, 2027-01-01): the profile page and its staff page leave the file, and two hooks give Edit Your Page the portraits a player owns, with the same header and terms. What the core has of a player's page since then (`lib/player_page.php`: the rules of a motto and a link, and the staff's Mottos and Links) is Resurrection's change to the core, under the core's license, CC BY-NC-SA 2.0, which Jim's own work is offered under too |
| Open question | None for this file |

## 2026-12-21: Jim Lunsford as the copyright holder (maintenance task 34)

`MAINT34-20261221.md`. An engineering record, not a legal ruling.

- **Before.** The notices named Phoenix 2:33 LLC as the holder of Resurrection's modifications and additions, of the
  art and of Thornquill's Gallery, and the gallery's header had the LLC grant the AGPL section 7 permission. The
  attribution line read "A Phoenix 2:33 LLC Project by Jim Lunsford", and the art credit "Art by Phoenix 2:33 LLC, CC
  BY-SA 4.0".
- **Jim's decision of 2026-12-20.** Jim Lunsford holds the copyright in Resurrection's modifications and additions, its
  art and his own modules. The work is his and was never transferred to Phoenix 2:33 LLC, so a notice naming the LLC as
  holder was wrong. The LLC is named in the credit line only.
- **Now.** The copyright line is "Copyright (c) 2026 Jim Lunsford" (the year stays 2026). The attribution line, the
  credit section 4(d) of CC BY-NC-SA 2.0 describes, is
  "Resurrection: Copyright (c) 2026 Jim Lunsford. A Phoenix 2:33 LLC Project.", with "Jim Lunsford" linking to
  https://jimlunsford.com and "Phoenix 2:33 LLC" to https://phoenix233.com. The art credit is "Art: Copyright (c) 2026
  Jim Lunsford, CC BY-SA 4.0". The gallery's header reads "Copyright (c) 2026 Jim Lunsford." and "A Phoenix 2:33 LLC
  Project.", and Jim Lunsford grants the section 7 permission. The module's code, its version (1.1) and the registry
  are as they were. "Jim Lunsford's own modules" is the label of the earlier "Phoenix 2:33 LLC's own modules".
- **What stays.** The original authors' notices and credits, the license texts, `LICENSE.txt`, `README.txt`,
  `LICENSE-AGPL-3.0.txt`, and every earlier dated section above, as written. Sentences that say Phoenix 2:33 LLC built,
  modernized or runs something are credits and stay.

## 2026-12-21: The Crier's Board, built from Bonumark Stream (maintenance task 39)

`MAINT39-20261221.md`. An engineering record, not a legal ruling.

- **Jim's decisions** (2026-12-19 and 2026-12-21). The Crier's Board is Jim Lunsford's own work, the second module built
  for the game, bundled and installed off by default. Its header is Thornquill's Gallery's, word for word, with the
  module's name: the GNU Affero General Public License, version 3 or (at your option) any later version, with the
  additional permission under AGPL section 7, or CC BY-NC-SA 2.0, as its user chooses; Copyright (c) 2026 Jim Lunsford.
- **Built from Bonumark Stream.** Bonumark Stream is Jim Lunsford's own microblog software, Copyright (C) 2026 Jim
  Lunsford, under AGPL-3.0-or-later (its `NOTICE` and `LICENSE`), read at version 0.8.11, commit `3e97e35`. As its
  copyright holder, Jim offers the pieces rewritten from it under the module's header. The pieces were read and
  rewritten for this game's tables, helpers and pages; no file of Bonumark Stream is copied, nothing is shared at run
  time, and nothing else of it ships. Each rewritten piece in `modules/criersboard.php` names its source file:

  | Piece in the module | Read from, at `3e97e35` |
  |---|---|
  | The table: a row per notice and reply, its author, its parent, its text and its date | `_bonumark_stream/migrations/0001_initial_schema.php` (the `comments` table), as `_bonumark_stream/app/comments.php` uses it |
  | The limit: so many in so many seconds per account, every one saved counted, the moderator not limited | `_bonumark_stream/app/comments.php`: `bms_comment_rate_limits()`, `bms_comment_throttle_reserve()` |
  | The text: trimmed, an empty one refused, a long one refused, counted in characters | `_bonumark_stream/app/comments.php`: `bms_create_comment()`; `_bonumark_stream/app/functions-text.php`: `bms_text_length()` |
  | A post and a reply: the account allowed, the post there, the limit checked, the row saved; a reply only on a notice | `_bonumark_stream/app/comments.php`: `bms_create_comment()`, `bms_find_published_post_for_comment()`; `_bonumark_stream/app/interactions.php`: `bms_stream_post_record_by_slug()` |
  | Deleting: by its id, refused when nothing matched, a notice with its replies | `_bonumark_stream/app/comments.php`: `bms_delete_comment_permanently()`; `_bonumark_stream/app/database-posts.php`: `bms_delete_post_metadata_by_id()` |
  | Paging: the total, the page, the pages, a page past the last shows the last, newest first | `_bonumark_stream/app/stream-order.php`: `bms_stream_query_paged()`; `_bonumark_stream/app/functions-stream.php`: `bms_sort_stream_posts()`, `bms_stream_posts_per_page()` |
  | Replies: a notice's, oldest first | `_bonumark_stream/app/comments.php`: `bms_list_comments_for_slug()` |
  | Escaping | Read in `_bonumark_stream/app/functions-security.php`; nothing taken: every row goes through the game's own chat row, `resurrection_comment_row()`, which escapes as the chat does |

- **Credit.** The board's foot says "This board is built from Bonumark Stream, software for running your own
  microblog." with a link to https://bonumark.org/, in Jim's words; the module's info and header name it too.

### Component record: The Crier's Board (`criersboard`) 1.0

| Field | Record |
|---|---|
| Status | APPROVED FOR RESURRECTION, version 1.0 (maintenance task 39, 2026-12-21), in three parts: tasks 39, 40 and 41, all in the same version; its players' pages redrawn in maintenance task 69, the same version |
| Source | Written for Resurrection in maintenance tasks 39 to 41 and 69: `modules/criersboard.php`, the one file, built from Bonumark Stream 0.8.11 (`3e97e35`, above); no archive copy |
| Files | That one file, and its upgrade step `upgrades/0014-criersboard.php`. Its own six tables: `criersboard`, `criersboard_follows` and `criersboard_pins` (task 40), `criersboard_blocks`, `criersboard_reports` and `criersboard_audit` (task 41); no support folder, no image, no data file |
| Credited author | Jim Lunsford, in `"author"=>"Jim Lunsford"` and the file's header |
| Version and date | 1.0, `"version"=>"1.0"`, 2026-12-21 |
| License, explicit | The header: AGPL-3.0-or-later with the section 7 additional permission, or CC BY-NC-SA 2.0, as the user chooses; Copyright (c) 2026 Jim Lunsford |
| License, contextual | Not needed: the file states its terms. Its Bonumark Stream pieces are Jim's own work, offered by him under the same header |
| Evidence the other way | None: the code and text are Jim's own |
| Dependencies | Core only: `lib/commentary.php` (`resurrection_comment_row()`, its board form), `lib/abuse_limits.php`, `lib/sanitize.php`, `lib/censor.php`, `lib/tabledescriptor.php`, `lib/player_mutation.php`, `lib/villagenav.php`, and since maintenance task 69 `lib/what_happened.php`, `lib/player_row.php`, `lib/village_map.php` and `lib/admin_table.php` (the question before Take Down); the board's own scene, `assets/scenes/board.svg` (maintenance task 44). No other module, no `requires` in its info |
| Assets and content | Barnaby Wick's lines, Jim's own, as his brief gave them, and the pages' words of maintenance task 69, from its brief; no new art |
| Modifications | None: the first version |
| Open question | None for this file |

## 2026-12-22: the scenes, redrawn and five new (maintenance task 44)

`MAINT44-20261222.md`. An engineering record, not a legal ruling.

- **What.** 25 scenes in `assets/scenes/`: the 20 of batches 1 and 2 redrawn under their old names, and five new ones,
  `travel.svg`, `road.svg`, `gallery.svg`, `board.svg` and `hats.svg`.
- **Source.** Original SVG drawn by Claude for Phoenix 2:33 LLC and approved by Jim Lunsford on 2026-12-22.
- **Files.** Committed byte for byte as supplied, with their SHA-256 checksums in `assets/README.md` (batch 5) and
  `tests/tooling/test_art.py`, which fails when a file and its checksum differ.
- **License.** Copyright (c) 2026 Jim Lunsford, CC BY-SA 4.0, under `assets/LICENSE`, as the rest of `assets/scenes/`.

## 2026-12-22: the portraits, redrawn (maintenance task 45)

`MAINT45-20261222.md`. An engineering record, not a legal ruling.

- **What.** 318 portraits in `assets/portraits/`: the five races, the 288 seeded creatures, the 14 seeded masters, the
  Green Dragon and the 10 fallbacks, each redrawn on its own under its old name.
- **Source.** Original SVG drawn by Claude for Phoenix 2:33 LLC and approved by Jim Lunsford on 2026-12-22.
- **Files.** Committed byte for byte as supplied, with their SHA-256 checksums in `assets/README.md` (batch 6) and
  `assets/portraits/SHA256SUMS`, pinned in `tests/tooling/test_art.py`; `tests/tooling/test_art.py` and
  `test_portraits.py` fail when a file and its checksum differ.
- **License.** Copyright (c) 2026 Jim Lunsford, CC BY-SA 4.0, under `assets/LICENSE`, as the rest of
  `assets/portraits/`.
- **Removed.** The old parts-kit generator, `scripts/art/build_creature_portraits.py`, and the recipes in `kit.json`,
  which drew batch 4.

## 2026-12-22: the small art (maintenance task 46)

`MAINT46-20261222.md`. An engineering record, not a legal ruling.

- **What.** 20 icons in `assets/icons/` (the 18 of batch 3 redrawn, and the new `mail.svg` and `new.svg`), the dragon
  eye `assets/brand/resurrection-eye.svg` and the social preview `docs/images/social-preview.png`.
- **Source.** Original work drawn by Claude for Phoenix 2:33 LLC and approved by Jim Lunsford on 2026-12-22.
- **Files.** Committed byte for byte as supplied, with the icons' SHA-256 checksums in `assets/README.md` (batch 7) and
  `tests/tooling/test_art.py`, and the eye's in `tests/tooling/test_favicon.py`.
- **License.** Copyright (c) 2026 Jim Lunsford, CC BY-SA 4.0, under `assets/LICENSE` for `assets/icons/`,
  `assets/brand/` and the icon files, as before.
- **Built from the eye.** `favicon.ico`, `favicon.png`, `favicon.svg` and `apple-touch-icon.png`, by
  `scripts/art/build_favicon.py`.
- **Removed.** `images/new.gif` and `images/newscroll.GIF`, which closes the question of their authorship here. They
  remain at `historical-source-1.1.2`.

## 2026-12-26: The Lodge's Book (maintenance task 87)

`MAINT87-20261226.md`. An engineering record, not a legal ruling.

- **What.** The Lodge's Book is Jim Lunsford's own work, the third module built for the game, bundled and on by default
  (his decision of 2026-12-25): what points buy at the Hunter's Lodge, and points for a slain dragon.
- **License.** Thornquill's Gallery's header, word for word but for the module's name: the GNU AGPL, version 3 or any later
  version, with the additional permission under its section 7, or CC BY-NC-SA 2.0, as its user chooses.
- **What it takes from elsewhere.** Nothing: written for this game against its own helpers. J. C. Petersen, his tome, the
  lodge's hunting dog and the inn are 1.1.2's, named here by its settings and its pages.

### Component record: The Lodge's Book (`lodgebook`) 1.0

| Field | Record |
|---|---|
| Status | APPROVED FOR RESURRECTION, version 1.0 (maintenance task 87, 2026-12-26) |
| Source | Written for Resurrection in maintenance task 87: `modules/lodgebook.php`, the one file; no archive copy |
| Files | That one file, and its upgrade step `upgrades/0015-lodgebook.php`. No table of its own, no support folder, no image, no data file |
| Credited author | Jim Lunsford, in `"author"=>"Jim Lunsford"` and the file's header |
| Version and date | 1.0, `"version"=>"1.0"`, 2026-12-26; maintenance task 87b (2026-12-27, `MAINT87B-20261227.md`) added colors in a name before any release, so the version stays 1.0 |
| License, explicit | The header: AGPL-3.0-or-later with the section 7 additional permission, or CC BY-NC-SA 2.0, as the user chooses; Copyright (c) 2026 Jim Lunsford |
| License, contextual | Not needed: the file states its terms |
| Evidence the other way | None: the code and text are Jim's own |
| Dependencies | Core only: `lib/lodge_view.php`, `lib/shop_view.php`, `lib/inn_view.php`, `lib/battle_view.php`, `lib/mountname.php`, `lib/player_mutation.php`, `lib/censor.php`, `lib/typed_editor.php`, `lib/admin_authority.php`, `lib/admin_table.php`, `lib/villagenav.php`, and since maintenance task 87b `lib/names.php`. No other module, no `requires` in its info |
| Assets and content | The lodge's scene, `assets/scenes/lodge.svg`, and what J. C. Petersen says of a purchase, Jim's own, as his brief gave it; no new art. The fourteen color marks it offers are the barman's (1.1.2's, `RESURRECTION_INN_COLORS`) |
| Modifications | None: the first version |
| Open question | None for this file |

## 2026-12-28: the picture of a shared link (maintenance task 88)

`MAINT88-20261228.md`. An engineering record, not a legal ruling.

- **What.** `assets/brand/social-preview.png`, 1280 x 640, which a shared link to the game shows. `docs/images/social-preview.png`
  is GitHub's and stays as it is.
- **Source.** Jim Lunsford's own art, supplied and approved by him for this task.
- **Files.** Committed byte for byte as supplied, with its SHA-256 checksum in `assets/README.md` and `tests/tooling/test_art.py`.
- **License.** Copyright (c) 2026 Jim Lunsford, CC BY-SA 4.0, under `assets/LICENSE`, as the rest of `assets/brand/`.

## 2027-01-01: the one feed, from The Crier's Board (maintenance task 95)

`MAINT95-20270101.md`. An engineering record, not a legal ruling.

- **What.** `lib/posts.php`, the one rule for what a player sees of the talk and the actions on a line: answer, like, take down, report,
  follow and block; and five tables, of which `commentary_reports`, `account_follows` and `account_blocks` have the shape of the board's.
- **Source.** Made for the core from `modules/criersboard.php`, Jim Lunsford's own work: `criersboard_pin()` for an answer,
  `criersboard_delete()`, `criersboard_follow()`, `criersboard_block()`, `criersboard_report()`, `criersboard_counts()`,
  `criersboard_delete_author()`, `criersboard_sweep()` and the rule `CRIERSBOARD_SHOWN`. Two of them came from Bonumark Stream 0.8.11 (`3e97e35`),
  Jim's own too ("2026-12-21: The Crier's Board", above), and the file names in Bonumark Stream stand in their comments.
- **License.** Jim's decision of 2026-12-31: the one feed is part of the game and not a module. What came from the board is offered here by
  its copyright holder under the core's license, CC BY-NC-SA 2.0. No AGPL code is added to the core, and the open question of
  `CLAUDE.md`, "Licensing", stands as it is.
- **The module.** `modules/criersboard.php` keeps its header, its tables and its choice of license. Nothing of it changed.

## 2027-01-02: The Crier's Board's module is gone (maintenance task 101)

`MAINT101-20270102.md`. An engineering record, not a legal ruling.

- **What.** `modules/criersboard.php` is no longer in the game: the feed (`feed.php`) is The Crier's Board. No release had the module; the test build `1.2.0-rc.1` does.
- **What the core made from it** stays under the core's license, CC BY-NC-SA 2.0, as Jim's decision of 2026-12-31 has it ("2027-01-01: the one feed", above). The comments that
  name Bonumark Stream's files stay with the code.
- **The module itself** is in the tag `v1.2.0-rc.1` under its own terms, those of its header, which nothing here changes: the GNU Affero General Public License, version 3 or any later
  version, with the additional permission under its section 7, or CC BY-NC-SA 2.0, as its user chooses. Its component record stands above, under 2026-12-21.
- **The upgrade step** that moves its data, `upgrades/0024-the-old-board-goes.php`, was written for the core and takes no code from the module.
- **The credit.** The feed's foot says that it is built from Bonumark Stream, as the board's did. `NOTICE` and `README.md` say so of the feed and every talk.
