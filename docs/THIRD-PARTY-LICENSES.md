# Third-party licenses

Every third-party package in `composer.lock`, with the license the lock file records for it, and the fonts the game
ships. The table follows the lock file; it was first written on 2026-10-24 and checked against the lock file again on
2026-11-20 (Phase 6 task 31). This is an engineering record, not legal advice. Dependencies are not changed by it.

## Summary

- **Runtime packages: none.** `composer.json` requires only PHP 8.4 or 8.5 and its bundled extensions (`ctype`,
  `filter`, `json`, `mbstring`, `pdo`, `pdo_mysql`, `session`). The game runs without any Composer package.
- **Bundled fonts: 2 families** (Inter and Manrope since 2026-12-19, maintenance task 35; the UI's first three, Cinzel,
  Alegreya and Alegreya Sans, added 2026-10-30 in Phase 5 task 2, are gone): SIL Open Font License 1.1, self-hosted in
  `assets/fonts/` for the UI. See "Bundled fonts" below.
- **Development packages: 26**, pulled in by `phpunit/phpunit` and `phpstan/phpstan` for tests and static analysis.
  They are installed into `vendor/`, which is not tracked (`.gitignore`), so the repository does not contain or
  distribute them; anyone who runs `composer install` gets them from their own publishers under their own licenses.
- Licenses found: MIT (3 packages) and BSD-3-Clause (23 packages).
- **Incompatible license: none found.** MIT and BSD-3-Clause are permissive. They allow use, copying, modification
  and redistribution, including noncommercial redistribution alongside work under other terms, on condition that the
  copyright notice and license text are kept (BSD-3-Clause also forbids using the authors' names to endorse a
  derived product). Neither requires the rest of the project to use their license, and neither forbids distributing
  them next to work under CC BY-NC-SA 2.0 and the LoGD terms in `LICENSE.txt`. The packages keep their own licenses;
  CC BY-NC-SA 2.0 is not applied to them.

## Runtime (`packages`)

None.

## Development only (`packages-dev`)

| Package | Version | License |
|---|---|---|
| `myclabs/deep-copy` | 1.14.0 | MIT |
| `nikic/php-parser` | v5.8.0 | BSD-3-Clause |
| `phar-io/manifest` | 2.0.4 | BSD-3-Clause |
| `phar-io/version` | 3.2.1 | BSD-3-Clause |
| `phpstan/phpstan` | 2.2.14 | MIT |
| `phpunit/php-code-coverage` | 12.5.7 | BSD-3-Clause |
| `phpunit/php-file-iterator` | 6.0.2 | BSD-3-Clause |
| `phpunit/php-invoker` | 6.0.0 | BSD-3-Clause |
| `phpunit/php-text-template` | 5.0.0 | BSD-3-Clause |
| `phpunit/php-timer` | 8.0.0 | BSD-3-Clause |
| `phpunit/phpunit` | 12.5.35 | BSD-3-Clause |
| `sebastian/cli-parser` | 4.2.1 | BSD-3-Clause |
| `sebastian/comparator` | 7.1.8 | BSD-3-Clause |
| `sebastian/complexity` | 5.0.0 | BSD-3-Clause |
| `sebastian/diff` | 7.0.1 | BSD-3-Clause |
| `sebastian/environment` | 8.1.2 | BSD-3-Clause |
| `sebastian/exporter` | 7.0.3 | BSD-3-Clause |
| `sebastian/global-state` | 8.0.3 | BSD-3-Clause |
| `sebastian/lines-of-code` | 4.0.1 | BSD-3-Clause |
| `sebastian/object-enumerator` | 7.0.0 | BSD-3-Clause |
| `sebastian/object-reflector` | 5.0.0 | BSD-3-Clause |
| `sebastian/recursion-context` | 7.0.1 | BSD-3-Clause |
| `sebastian/type` | 6.0.4 | BSD-3-Clause |
| `sebastian/version` | 6.0.0 | BSD-3-Clause |
| `staabm/side-effects-detector` | 1.0.5 | MIT |
| `theseer/tokenizer` | 2.0.1 | BSD-3-Clause |

## Method

The table is read from `composer.lock` (`packages` and `packages-dev`, each package's `license` field). The installed
copy of each package was also checked locally: see "Installed license files" below.

## Not covered here

- PHP itself and its extensions (PHP License and others) are the operator's platform, not bundled.
- The MySQL or MariaDB server, the web server and CI actions are not bundled either.
- Third-party material inside the inherited 1.1.2 tree (module code by credited authors, images, any embedded script)
  is not a Composer package. Its rights are an open item in `LICENSING-AND-PROVENANCE.md`. The 1.1.2 skins, by their
  credited designers, are no longer shipped (Phase 5 task 15, 2026-11-05); they remain at `historical-source-1.1.2`,
  and `NOTICE` credits them.

## Installed license files

Checked on 2026-10-24 after `composer install` from this lock file: each of the 26 packages ships a `LICENSE` file,
and each file's text matches the lock file's license (the MIT permission grant for the three MIT packages; the
three-clause BSD conditions, including the no-endorsement clause, for the 23 BSD-3-Clause packages). Two notes:

- `phpstan/phpstan` is distributed as a PHAR that bundles PHPStan's own dependencies under their licenses. It is a
  development tool run by CI; nothing from it is shipped with the game.
- `vendor/composer/` (the class loader Composer generates) is Composer's MIT-licensed code. It is generated locally
  and not tracked.

## Bundled fonts

Added 2026-10-30 (Phase 5 task 2) for the new UI (`docs/UI-DESIGN-SPEC.md`). Served by the game itself from
`assets/fonts/`; the game requests no font from a third party. Only the faces the spec uses are bundled, as woff2,
latin and latin-ext subsets. Each family's license text is beside its files as `OFL.txt`, copied unchanged from the
package's `LICENSE`.

| Family | Faces | Source | Version | License | Upstream |
|---|---|---|---|---|---|
| Inter | 400, 500, 700, 400 italic | npm `@fontsource/inter` | 5.3.2 | SIL OFL 1.1 (`OFL-1.1` in its `package.json`; `OFL.txt`) | Copyright 2016 The Inter Project Authors, https://github.com/rsms/inter |
| Manrope | 600, 700 | npm `@fontsource/manrope` | 5.3.2 | SIL OFL 1.1 (`OFL-1.1`; `OFL.txt`) | Copyright 2019 The Manrope Project Authors, https://github.com/googlefonts/manrope |

Inter and Manrope replaced Cinzel, Alegreya and Alegreya Sans (SIL OFL 1.1, `@fontsource` 5.3.0) in maintenance task 35;
those files and their `OFL.txt` are removed.

The OFL allows using, studying, copying, modifying, embedding and redistributing the fonts, alone or bundled with
software, including noncommercially alongside work under other terms, as long as the license and copyright notice go
with them, the fonts are not sold by themselves, and a modified font does not use the Reserved Font Name. The files
here are unmodified. The OFL does not extend to the rest of the project, and the project's licenses do not apply to the
fonts.

Every bundled font file and its SHA-256 (`tests/tooling/test_ui_tokens.py` checks them):

| File | SHA-256 |
|---|---|
| `assets/fonts/inter/inter-latin-400-italic.woff2` | `7ea9d2f1274cebee837f0c6eebb426c18fbb2333a6b6da4d02ec5cf47db7fb8e` |
| `assets/fonts/inter/inter-latin-400-normal.woff2` | `8909904ab6c872eb994093482a88a28eca2cd95912d7b6fecd72103b0dc07edc` |
| `assets/fonts/inter/inter-latin-500-normal.woff2` | `f3779f1efccc4bdcdf9c0a02ab95bf6bd092ed09c48c08cedc725889edd1d19f` |
| `assets/fonts/inter/inter-latin-700-normal.woff2` | `6f56409fd3d64bb85f7d070bce20749db2d66b6d63cec586cc22d1c761be2491` |
| `assets/fonts/inter/inter-latin-ext-400-italic.woff2` | `1edee689a85979c6c2f2b5c4d8b2d99994e57b7ac8e7f50d01cf842950a2f554` |
| `assets/fonts/inter/inter-latin-ext-400-normal.woff2` | `6744a7f509ebc6ab220a6cd4ea77e898adf014f03d88dcda5d45d8a9feefb4e9` |
| `assets/fonts/inter/inter-latin-ext-500-normal.woff2` | `2c6fbc42d315528beb06c1096df45487bf4186c4b78b8111d12c9c951f8acca2` |
| `assets/fonts/inter/inter-latin-ext-700-normal.woff2` | `143f9504f1377012aa3e39c90c4354ef429cb0494b9ac0e1437f1a81e5412236` |
| `assets/fonts/manrope/manrope-latin-600-normal.woff2` | `42f57bf19e3306e11323d76f19811eaf3cd20998220e0004e41bb208e4c048ff` |
| `assets/fonts/manrope/manrope-latin-700-normal.woff2` | `37385e2895792faf23d0554ef420b2cd06dd043cb455bf63462e292bcd2eac54` |
| `assets/fonts/manrope/manrope-latin-ext-600-normal.woff2` | `e36750b0de6ab35dd173b9213b0800eb139d0598cbd1960a64d66bbe4f7a8f79` |
| `assets/fonts/manrope/manrope-latin-ext-700-normal.woff2` | `b9f61444b5892db496dc159ebaf31a3400feef85db96be4aaaab7f63d1f98a52` |

## What the release package's `upload/` holds that is not Resurrection's own

Audited in Phase 6 task 16 (2026-11-13, `docs/history/phase-6/PHASE6-TASK16-20261113.md`), against `NOTICE` and this file. The
package's `upload/` is the host guide's "Upload these" list; this file and `NOTICE` travel beside it, at the package's
top level.

| What | Files | Terms | Where it is recorded |
|---|---|---|---|
| Fonts: Inter, Manrope | `assets/fonts/` (12 `.woff2` files and two `OFL.txt`) | SIL Open Font License 1.1, its text beside each family's files | "Bundled fonts" above; `NOTICE` ("Art") |
| Legend of the Green Dragon 1.1.2's code and text | the pages, `lib/`, `src/`, `templates/`, `modules/` and `scripts/` as changed by Resurrection | CC BY-NC-SA 2.0 and `LICENSE.txt` | `NOTICE`, `LICENSE.txt`, `README.txt` |
| The 24 bundled modules, from 1.1.2 | `modules/`; credited in each module's `"author"`: Eric Stevens; Darrel Morrone (`dag`, updated by Andrew Senger, JT Traub and Eric Stevens); John Collins (`outhouse`); John J. Collins (`drinks`, modified by JT Traub); Chris Vorndran (changes to `cedrikspotions`); Ville Valtokari (`goldmine`); Talisman (`game_fivesix`) | shipped in 1.1.2's distribution under its license | `NOTICE` ("the module authors credited in the source and in each module"); open item below |
| Deimos' Haberdashery, from the module archive (maintenance task 26) | `modules/haberdasher.php`; credited in its `"author"`: Red Yates | admitted under the core's license, CC BY-NC-SA 2.0 and `LICENSE.txt`, on contextual evidence (its `core_module` download value, and 1.1.2's installer recommending it); the file names no license | `LICENSING-AND-PROVENANCE.md` (its component record, with that open question) |
| Multiple Cities, from the module archive (maintenance task 28) | `modules/cities.php`; credited in its `"author"`: Eric Stevens | admitted under the core's license, CC BY-NC-SA 2.0 and `LICENSE.txt`, on contextual evidence (its `core_module` download value, its author one of 1.1.2's, 1.1.2's installer naming it and 1.1.2's race modules written for it); the file names no license | `LICENSING-AND-PROVENANCE.md` (its component record, with that open question) |
| The GNU Affero General Public License, version 3 (maintenance task 31) | `LICENSE-AGPL-3.0.txt`, in the top folder and beside `upload/`: the Free Software Foundation's text, byte for byte (34,523 bytes, SHA-256 `0d96a4ff68ad6d4b6f1f30f713b18d5184912ba8dd389f86aa7710db079abcb0`) | Copyright (C) 2007 Free Software Foundation, Inc.; its own lines: "Everyone is permitted to copy and distribute verbatim copies of this license document, but changing it is not allowed." It is the text of one of the two licenses each of Jim Lunsford's own modules is offered under: Thornquill's Gallery (`modules/gallery.php`), The Crier's Board (`modules/criersboard.php`, since maintenance task 39) and The Lodge's Book (`modules/lodgebook.php`, since maintenance task 87) | `NOTICE`; `LICENSING-AND-PROVENANCE.md` (2026-12-20, Thornquill's Gallery; 2026-12-26, The Lodge's Book) |
| 1.1.2's images | `images/trans.gif` and `images/somerights20.gif` (Creative Commons' "Some rights reserved" button, which the license block on every page shows); each byte for byte the file at `historical-source-1.1.2`. The other two 1.1.2 images that shipped, `images/new.gif` and `images/newscroll.GIF`, left in maintenance task 46, replaced by original art | shipped in 1.1.2's distribution; no asset-level record of their authorship or terms | `LICENSING-AND-PROVENANCE.md` (open item); listed here since task 16 |
| Resurrection's art | `assets/scenes/`, `assets/places/` (17 small `.webp` pictures cut from the scenes, maintenance task 56), `assets/portraits/`, `assets/icons/`, `assets/events/` (Crazy Audrey's six baskets, maintenance task 64) | Copyright (c) 2026 Jim Lunsford, CC BY-SA 4.0 (`assets/LICENSE`) | `NOTICE`, `assets/README.md` |
| Resurrection's interface code | `assets/ui/` (style sheets and scripts written for Resurrection; no third-party library) | the core license | `NOTICE` |

No Composer package, JavaScript library or other third-party file ships in `upload/`, but the AGPL's text (since
maintenance task 31, its row above).

Provenance note (Phase 6 task 17, 2026-11-13). Two things in `upload/` have no record of their own beyond the 1.1.2
distribution, and this project cannot account for them further:

- the authorship of the two images inherited from 1.1.2 (`images/trans.gif` and `images/somerights20.gif`; the other
  two, `images/new.gif` and `images/newscroll.GIF`, left in maintenance task 46, replaced by original art);
- the bundled modules' code by authors other than 1.1.2's own (Eric Stevens and JT Traub): the module authors named
  in the table above.

Both ship as part of the Legend of the Green Dragon 1.1.2 distribution, under that distribution's license (CC BY-NC-SA
2.0 and `LICENSE.txt`), exactly as 1.1.2 shipped them; the module authors' credits stay in each module. Nothing was
removed. They remain the open items of `LICENSING-AND-PROVENANCE.md`.

Since maintenance task 26 (2026-12-19) one module ships that 1.1.2's distribution did not: Deimos' Haberdashery, by Red
Yates, from the module archive (the row above). Its file names no license; its component record in
`LICENSING-AND-PROVENANCE.md` gives the evidence it is admitted on and keeps that as an open item. Since maintenance
task 28 (2026-12-20) a second ships: Multiple Cities, by Eric Stevens, from the module archive, installed off (its row
above). Its file names no license either; its component record keeps that open in the same way.
