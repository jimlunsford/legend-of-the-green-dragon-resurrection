# assets

The files the Resurrection UI serves as they are: its original art, its stylesheets and its fonts.

## The art and its license

The art is original SVG drawn by Claude for Phoenix 2:33 LLC and approved by Jim Lunsford. It is Copyright (c) 2026
Jim Lunsford and licensed under the Creative Commons Attribution-ShareAlike 4.0 International license
(CC BY-SA 4.0); the full text is in [`LICENSE`](LICENSE).

The license covers exactly four folders and four files:

- `scenes/`
- `portraits/`
- `icons/`
- `brand/`: the source of the game's icon, the dragon eye (Phase 6 task 17)
- the icon built from it, in the game's top folder: `favicon.ico`, `favicon.png`, `favicon.svg` and
  `apple-touch-icon.png` (`scripts/art/build_favicon.py`)

It does not cover `fonts/` (each font family keeps the SIL Open Font License 1.1 in its own `OFL.txt`, see
`docs/THIRD-PARTY-LICENSES.md`) or `ui/` (the stylesheets are code, under the core license: CC BY-NC-SA 2.0 and
`LICENSE.txt`, see `NOTICE`), or any other file in the repository.

Credit to use wherever the art is shown or shared outside the game:

> Art: Copyright (c) 2026 Jim Lunsford, CC BY-SA 4.0

## Layout

```
assets/
  LICENSE                     CC BY-SA 4.0 for scenes/, portraits/, icons/, brand/ and the game's icon files
  README.md                   this file
  scenes/<place>.svg          scene banners, 1200x320: 25 of them, batch 5
  portraits/race/<race>.svg   race portraits, 200x240: human, elf, dwarf, troll, unknown
  portraits/creature/<id>.svg            foe portraits, 200x240, batch 4: each seeded creature, by creatureid
  portraits/creature/green-dragon.svg    the Green Dragon
  portraits/creature/fallback/<type>.svg one per creature type, plus unknown
  portraits/creature/kit.json            the parts kit: one recipe per portrait, the source of batch 4
  portraits/master/<id>.svg              each seeded training master, by masterid
  portraits/SHA256SUMS                   the SHA-256 of batch 4's 313 SVGs (paths relative to assets/)
  icons/<name>.svg            line icons on a 24px grid: the 18 character panel icons of batch 3
  brand/resurrection-eye.svg  the game's icon, the dragon eye, 64x64; scripts/art/build_favicon.py builds favicon.ico,
                              favicon.png, favicon.svg and apple-touch-icon.png from it (Phase 6 task 17)
  fonts/<family>/             woff2 faces and OFL.txt (SIL OFL 1.1)
  ui/                         tokens.css, fonts.css, resurrection.css
```

`src/Ui/Art.php` picks the files: the scene by page (`home.php` and `village.php` show the village, `forest.php` the
forest, and since Phase 5 task 12 each place's own page its place: `inn.php` the inn, `bank.php` the bank, `pvp.php` the
fields, and so on; a bundled module's page the scene of the place it happens in, Seth's song and Violet at the inn for
example, or since maintenance task 44 its own (the gallery, the haberdashery, Multiple Cities' travel page and road,
and The Crier's Board through its `scene` hook); every other player page the fallback; popups, superuser, editor and operator pages none; a module can name its
own scene with the `scene` hook), and the portrait by race (the race lowercased; any other race, or none, gets
`unknown`), and since Phase 5 task 13 the character panel's icons by name (`Art::icon()`: one of the 18 names below,
otherwise nothing), and since Phase 5 task 14 a foe's portrait on its battle card (a seeded creature's by creatureid,
a seeded master's by masterid, the Green Dragon's, a PvP victim's race portrait; any other creature the fallback of
the type a module names with the `creatureportrait` hook, or `unknown`). `docs/UI-DESIGN-SPEC.md` has the image rules, the icon list and where each is used, the scene list with its mapping rules, and the art palette.

## Batch 1 (Phase 5 task 5)

| File | SHA-256 |
|---|---|
| `portraits/race/dwarf.svg` | `93373dcde21447afd1780e1bb999e6c88d729bf24535f205f354e63a759568d3` |
| `portraits/race/elf.svg` | `c19dcaaf65be923458b48bc12329bef80ba12f26d013237f22e584c4ddeb8927` |
| `portraits/race/human.svg` | `d619bfc4791001d00cf844e28ae493043a589b8912f1dd5f5c41bf67c6337740` |
| `portraits/race/troll.svg` | `873766832593ceab7c59f5c4fa62f798c3136f5241f57577a7ad91245000591e` |
| `portraits/race/unknown.svg` | `6814704b837cc59c26b20fd80a3e30e81077ee93202b68b15661142d6416a7b8` |

## Batch 2 (Phase 5 task 12)

The location scenes, approved by Jim on 2026-11-01. They use only colors already in the art palette. Maintenance task 44
redrew them, and batch 1's three scenes: all 25 are in batch 5.


## Batch 3 (Phase 5 task 13)

The character panel's icons, approved by Jim on 2026-11-05: line icons on a 24px grid (`viewBox="0 0 24 24"`), 1.8
stroke, round caps and joins, each one color by meaning and drawn at 16px beside its label. Each file is named for the
English label it stands beside, lowercased. They use only colors already in the art palette.

| File | SHA-256 |
|---|---|
| `icons/armor.svg` | `c185a72bb8fb4268a65e700dcc74affdf85c0fbfa562c6805bc1300a5bb4c808` |
| `icons/attack.svg` | `143c5b73a3d993ef7741f152ac1a67eb410a85e85fee554bfff78f9ceb058c4d` |
| `icons/buffs.svg` | `20bbc7c6ae06ae8ae6520ac1008880dbcc45ac43fed4059816beb6d8e0d1c1b1` |
| `icons/companions.svg` | `415177aa071d92f674801a3f035b48981691f0fea74c24b2ae404048d7522c04` |
| `icons/defense.svg` | `4b63a78b89728b2918dc97f00cc41d28c441472380229395558537b1e7a8f381` |
| `icons/experience.svg` | `3630c79f29eba85261575ca4dad73f5174ab9638b106cae9d9e746cfe18a60a6` |
| `icons/favor.svg` | `80f70941091987e73f3f03db092103ea0b6947a616c8dd3be2587038a0dd250a` |
| `icons/gems.svg` | `7176f2f7a69577bb7c4e63e173950490c3e3301456d33c66f684b735b230944d` |
| `icons/gold.svg` | `70969655290bf4b09913e31b54de49787531be7587ff2ed7ee482fc6e505298b` |
| `icons/hitpoints.svg` | `da8e73153f8905e2be37c9529f2544a920eb72b8c51e0c7b0d84440ab67eec87` |
| `icons/mount.svg` | `80c954cc51cc27baa3ccef0125852b4c9d677f4908fdac7d097ec7fa6922dd4a` |
| `icons/psyche.svg` | `1bbe230727083ea5fba32fd9544d1959c950ec1f1282c8fe4ce55bbf4b53a01e` |
| `icons/soulpoints.svg` | `05311d11d00dac8f7bbed7d2ae21e4018738f33c0f7208b67c2467158ca64d40` |
| `icons/spirit.svg` | `49a33aa3757f9093e8471bbc2171c4ac2bdbc2c258987ebe384b2d7dd1b55cf3` |
| `icons/spirits.svg` | `f149f22778c999abf8c8d21b5c17123599de42cb2cfd7a47d1929f651c49140e` |
| `icons/torments.svg` | `5c987dd7745f9d34077adb2baaa01bc3f2d36daa72f859f8df27a7084b7e1653` |
| `icons/turns.svg` | `261ba7b4b15f476a47bb7f28b1f89900ae42328b456b40daa9cf7e4e0c83fc13` |
| `icons/weapon.svg` | `c5535706a49bf59fd0be6f29f4d634c9d91ee918fb791adca490676f034eeadc` |

## Batch 4 (Phase 5 task 14)

The foe portraits, approved by Jim on 2026-11-05: 313 SVGs, 200x240 like the race portraits, in an arched frame
tinted by creature type. 288 are the seeded creatures (`portraits/creature/<creatureid>.svg`), 14 the seeded training
masters (`portraits/master/<masterid>.svg`), one the Green Dragon (`portraits/creature/green-dragon.svg`) and 10 the
fallbacks (`portraits/creature/fallback/<type>.svg`: humanoid, beast, undead, spirit, monster, demon, construct,
plant, dragon and unknown). They use only colors already in the art palette.

Too many to list here, their checksums are in `portraits/SHA256SUMS` (run `sha256sum -c portraits/SHA256SUMS` in
this folder), and these two files are pinned:

| File | SHA-256 |
|---|---|
| `portraits/SHA256SUMS` | `1662a4cfa1d7b8ef5218fe4cd991908a1138fedd448f850028b25a27ce714687` |
| `portraits/creature/kit.json` | `51a8987f5225894cbbd1134e80daf1b0d2b071d46ce2be2ecd4582dcad4f13f3` |

### The parts kit and the generator

The portraits are not drawn one by one: each is layered from parts by `scripts/art/build_creature_portraits.py` (code,
under the core license like the other scripts), from its recipe in `portraits/creature/kit.json`. The kit has five
groups, keyed as the files are: `creature` (by creatureid, with the creature's seeded name, level and weapon),
`master` (by masterid, with the same), `special` (`green-dragon`), `fallback` (by type), and `paths`, where each
group's files go. A recipe names a `type` (the body, the frame's tint and the eyes' height) and, each optional, the
parts: `headgear` (crown, hood, hat, helmet, flame, leaves, halo), `ears` (bat, rabbit, cat, pointed, round), `horns`
(horns, unicorn, antlers), `wings`, `eyes` (dots, glow, slits, cyclops, sockets, many, square) with `eye_color`,
`mouth` (tusks, fangs, beard, darkbeard, grin), `hair` (short, long, bun, spiky) with `hair_color`, `collar` (a
color), `held` (sword, staff, bow, club, dagger, scythe, axe, book, mug) and `tint` (a color in place of the type's).
The `name` is the SVG's title. The generator only draws: the same kit gives the same bytes.

To add a creature's portrait (a creature a fresh install seeds, which the kit must then hold), or to change one:

1. add or change its recipe in `portraits/creature/kit.json`, keyed by its creatureid, with its seeded name, level and
   weapon; no two recipes at the same level may be the same;
2. rebuild into an empty folder and copy the result here:
   `python3 -I scripts/art/build_creature_portraits.py assets/portraits/creature/kit.json /tmp/portraits`;
3. regenerate `portraits/SHA256SUMS`, in `assets/`:
   `find ./portraits/creature ./portraits/master -name '*.svg' | LC_ALL=C sort | xargs sha256sum > portraits/SHA256SUMS`,
   and update the two pins above and in `tests/tooling/test_art.py`;
4. as with all art, the new drawing is Jim's to approve first.

`tests/tooling/test_portraits.py` rebuilds the kit into a temporary folder and checks the result is the committed
files byte for byte, that the kit holds exactly the seeded creatures and masters, and every file against
`portraits/SHA256SUMS`.

`tests/tooling/test_art.py` checks every file under `scenes/`, `portraits/` and `icons/` against these tables (batch 4
through `portraits/SHA256SUMS`).

## Batch 5 (maintenance task 44)

The scenes, approved by Jim on 2026-12-22: the 20 scenes of batches 1 and 2 redrawn under their old names, and five
new ones (`travel`, `road`, `gallery`, `board` and `hats`). Woodcut style in layered dark shapes, cut in fine lines and
lit by the moon or the nearest window. They use only colors already in the art palette. Each is under 128 KB.

| File | SHA-256 |
|---|---|
| `scenes/armor.svg` | `8791f7cf30d43e9535b15c12a285d8f104349750cfe5034688adf76e6c9b59de` |
| `scenes/bank.svg` | `57d1dec26f5e8eb1574a6beb5203289b5d04732a1e42514b86784ae8aad07aaa` |
| `scenes/board.svg` | `5018de6cf732b1aef5d7e67b2feeab0adbcc985bb570c3639828a9b259645b3e` |
| `scenes/clan.svg` | `40aba546d3b4ed1ed97b3c8a0a4dd66356b597141d9015121c5da2dd2a3e187b` |
| `scenes/dragon.svg` | `2ab9a33ae29b5d4f273e94aad71d7586b191798cfdbfb625ca27bafe385bd3e7` |
| `scenes/fallback.svg` | `f2bf4658a2a7e7b0f6a800efa86709646018f4d1cd4769ceda65b457045e928b` |
| `scenes/fields.svg` | `ac3c24c24214cbdb2eb0d896090517bc2348fea173d2747a4e27bf5f15ae346a` |
| `scenes/forest.svg` | `ec19d21e08dd1a5670d6614ec18e1409c312867e356ff4a7e1aaf8d709a096b0` |
| `scenes/gallery.svg` | `e007e2e83d79bdaf8d1ae032e80c9d5c9bc230f01d78102994159f16f244fd54` |
| `scenes/gardens.svg` | `cb743355d4e78ce76039501ac62f448388fee42e7610001a6037edfb3828dc91` |
| `scenes/graveyard.svg` | `16056c16886a43e68ab6e4dc8ad4b190c8d251409fb49898c81de5ba5fbc167c` |
| `scenes/gypsy.svg` | `caead95bf1dc3016cd233fbd37b75df2a2c1204556430cc5392434d17f217e07` |
| `scenes/hats.svg` | `eb00db478ea94f7b9008c67f2d5fc24fde2cd40bbd19e7df950ab4a7d479ce3a` |
| `scenes/healer.svg` | `4583a6bf26dd42352147083c520a88c38a3b3764738d942c33f1442be4eb8581` |
| `scenes/inn.svg` | `66b84efa783b4b578b77a1d6cd4f3f169f03b63448e93d51725aa917cc18187f` |
| `scenes/lodge.svg` | `d5247b3d5bd06a427178c03666ef26fba40d87007b88938bc1c0dc5f08b511b4` |
| `scenes/mercenarycamp.svg` | `9a4e5565d579661d1d51e98de862e34d1620007a52c1dd100e21efb738dabec1` |
| `scenes/road.svg` | `235555318cfe84dedec715c7e619b96c35785b20311e6c3e7a866e1ae3a1e62c` |
| `scenes/rock.svg` | `08290fcd0fe709273e6d1e9f7163383b5c09ca77c4fa6173a8002bf47fd0e14e` |
| `scenes/shades.svg` | `35c41a297c8b29e41b33d0efdc7f63b79cbd27ed9eb58cb8248f99c5668c44c7` |
| `scenes/stables.svg` | `bf30c874889981c37c09bd2d9a6ce288c8e6146301d319abcc264b93b4ad2a39` |
| `scenes/train.svg` | `8604bb134a8f80f66b1d9610441a0553d99c7a2c74f01b134dec7310beb901db` |
| `scenes/travel.svg` | `a257122d4612d9ea1b4c8e55208bd27ed81b0fa49b78e7a68ab4284fe958560e` |
| `scenes/village.svg` | `f6cf81ec84771ac0f6bffdd421254575643da0a26d38f17b711ba7e14392ad3d` |
| `scenes/weapons.svg` | `dc933c796206a980832059ad13b3a4e280f17309d0f99b56ee1ba9fceb5df41c` |

## Adding or changing art

Art comes only from the command chat, approved by Jim, as new files with their SHA-256 checksums. A task:

1. verifies every checksum before using a file, and stops if any differs;
2. commits the files byte for byte at their paths (a change to a piece of art is a new file from the command chat,
   never an edit here);
3. adds each file and checksum to the table above and to `tests/tooling/test_art.py`;
4. keeps every color within the art palette in `docs/UI-DESIGN-SPEC.md`, or extends the palette there in the same
   task.

Every SVG here stays a plain drawing: no script, no event attribute, no `foreignObject`, no `href` or other external
reference, a scene under 128 KB and every other drawing under 16 KB. The static test enforces it.
