# assets

The files the Resurrection UI serves as they are: its original art, its stylesheets and its fonts.

## The art and its license

The art is original SVG drawn by Claude for Phoenix 2:33 LLC and approved by Jim Lunsford; the small pictures in `places/` are
cut from its scenes. It is Copyright (c) 2026
Jim Lunsford and licensed under the Creative Commons Attribution-ShareAlike 4.0 International license
(CC BY-SA 4.0); the full text is in [`LICENSE`](LICENSE).

The license covers exactly six folders and four files:

- `scenes/`
- `places/`: small pictures cut from the scenes (maintenance task 56)
- `portraits/`
- `icons/`
- `events/`: Crazy Audrey's six baskets (maintenance task 64)
- `brand/`: the source of the game's icon, the dragon eye (Phase 6 task 17), and the picture of a shared link, Jim's own
  (maintenance task 88)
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
  LICENSE                     CC BY-SA 4.0 for scenes/, places/, portraits/, icons/, events/, brand/ and the game's icon files
  README.md                   this file
  scenes/<place>.svg          scene banners, 1200x320: 25 of them, batch 5
  places/<scene>.webp         small pictures of the places on the village's map, 368x160: 17 of them, cut from the scenes, batch 8
  places/SHA256SUMS           their SHA-256
  portraits/race/<race>.svg   race portraits, 200x240, batch 6: human, elf, dwarf, troll, unknown
  portraits/creature/<id>.svg            foe portraits, 200x240, batch 6: each seeded creature, by creatureid
  portraits/creature/green-dragon.svg    the Green Dragon
  portraits/creature/fallback/<type>.svg one per creature type, plus unknown
  portraits/creature/kit.json            the list of the foe portraits: each one's name, and a seeded one's level and weapon
  portraits/master/<id>.svg              each seeded training master, by masterid
  portraits/SHA256SUMS                   the SHA-256 of the 313 foe portraits (paths relative to assets/)
  icons/<name>.svg            solid drawings on a 24px grid: the 18 character panel icons and the two marks, batch 7
  events/<name>.svg           Crazy Audrey's baskets, 72x72: calico, tiger, ginger, white, hedgehog and other, batch 9
  events/SHA256SUMS           their SHA-256
  brand/resurrection-eye.svg  the game's icon, the dragon eye, 64x64; scripts/art/build_favicon.py builds favicon.ico,
                              favicon.png, favicon.svg and apple-touch-icon.png from it (Phase 6 task 17)
  brand/social-preview.png    what a shared link to the game shows, the Green Dragon on her hoard, 1280x640
  fonts/<family>/             woff2 faces and OFL.txt (SIL OFL 1.1)
  ui/                         tokens.css, fonts.css, resurrection.css; staff.css, which only a staff page links (maintenance task 74)
```

`src/Ui/Art.php` picks the files: the scene by page (`home.php` and `village.php` show the village, `forest.php` the
forest, and since Phase 5 task 12 each place's own page its place: `inn.php` the inn, `bank.php` the bank, `pvp.php` the
fields, and so on; a bundled module's page the scene of the place it happens in, Seth's song and Violet at the inn for
example, or since maintenance task 44 its own (the gallery, the haberdashery, Multiple Cities' travel page and road,
and The Crier's Board through its `scene` hook); every other player page the fallback; popups, superuser, editor and operator pages none; a module can name its
own scene with the `scene` hook), and the portrait by race (the race lowercased; any other race, or none, gets
`unknown`), and since Phase 5 task 13 the character panel's icons by name (`Art::icon()`: one of the 18 names of
`Art::ICONS` or, since maintenance task 46, a mark of `Art::MARKS`, `mail` or `new`; otherwise nothing), and since Phase 5 task 14 a foe's portrait on its battle card (a seeded creature's by creatureid,
a seeded master's by masterid, the Green Dragon's, a PvP victim's race portrait; any other creature the fallback of
the type a module names with the `creatureportrait` hook, or `unknown`). Since maintenance task 56 `Art::small()` gives the
village's map a place's small picture, by the scene of the page its link leads to, and since maintenance task 64
`Art::event()` gives Crazy Audrey's page one of her baskets by its name, a name of `Art::EVENTS`. `docs/UI-DESIGN-SPEC.md` has the image rules, the icon list and where each is used, the scene list with its mapping rules, and the art palette.

## Batch 1 (Phase 5 task 5)

The first scenes and the race portraits. All of it is redrawn now: the scenes are in batch 5, the portraits in batch 6.

## Batch 2 (Phase 5 task 12)

The location scenes, approved by Jim on 2026-11-01. They use only colors already in the art palette. Maintenance task 44
redrew them, and batch 1's three scenes: all 25 are in batch 5.

## Batch 3 (Phase 5 task 13)

The first character panel icons, line icons approved by Jim on 2026-11-05. Maintenance task 46 redrew all 18: they are
in batch 7, with their checksums.

## Batch 4 (Phase 5 task 14)

The first foe portraits, approved by Jim on 2026-11-05. Maintenance task 45 redrew all 313: they are in batch 6, with
their checksums.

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

## Batch 6 (maintenance task 45)

The portraits, approved by Jim on 2026-12-22: 318 SVGs, 200x240, each drawn on its own in the scenes' woodcut style, in
an arched frame. Five are the races, 288 the seeded creatures (`portraits/creature/<creatureid>.svg`), 14 the seeded
training masters (`portraits/master/<masterid>.svg`), one the Green Dragon (`portraits/creature/green-dragon.svg`) and
10 the fallbacks (`portraits/creature/fallback/<type>.svg`: humanoid, beast, undead, spirit, monster, demon,
construct, plant, dragon and unknown, a pair of eyes in a dark doorway). The unknown race is a hooded traveller. They
use only colors already in the art palette. Each is under 40 KB.

The five races:

| File | SHA-256 |
|---|---|
| `portraits/race/dwarf.svg` | `783da00690a168e898a7b38db2f24a7faba91c094946514badf2fecbee6a5809` |
| `portraits/race/elf.svg` | `24037cc1a7128abfda556b63f4f652c2fb0bb287f70bdc466863d69cea8fa942` |
| `portraits/race/human.svg` | `a1a516f6dd39ad82bef8b888b4c7a63dc700c1d2eab0ff1f53f4432eb6d918ac` |
| `portraits/race/troll.svg` | `5fcdaca7309ea821a8e59d07e1e21e8841078b44d39d630fb71ce63331d65d0a` |
| `portraits/race/unknown.svg` | `c1521444c14f27f61e6a1f587a8694e123ec59cf9bc340a91439719c13ea25e2` |

The other 313 are too many to list here: their checksums are in `portraits/SHA256SUMS` (run
`sha256sum -c portraits/SHA256SUMS` in this folder), and these two files are pinned:

| File | SHA-256 |
|---|---|
| `portraits/SHA256SUMS` | `196fd1f430da937bc4b7f1840629b650541862c1c6322ee2a0d1b8ff47c67ad2` |
| `portraits/creature/kit.json` | `623f3996cb0a922b32be9d7af6011a7fed40b23ecd580938b1494f712ad3cf48` |

### kit.json

`portraits/creature/kit.json` is the list of the foe portraits, keyed as the files are: `creature` (by creatureid, with
the creature's seeded name, level and weapon), `master` (by masterid, with the same), `special` (`green-dragon`, its
name), `fallback` (by type, its name), and `paths`, where each group's files go. It draws nothing. `src/Ui/Art.php`
reads names from it for the portrait a player chooses, and Thornquill's Gallery (`modules/gallery.php`) reads the
names and levels. Maintenance task 89b put the space after the comma in "Vampirus, the Bat God", here and in the title of
`portraits/creature/221.svg`, as task 89 did in the game; the drawing is the same line for line.

To add a portrait or change one:

1. get a new drawing from the command chat, approved by Jim, with its SHA-256;
2. if a fresh install seeds a new creature or master, add its entry to `portraits/creature/kit.json`, keyed by its
   creatureid or masterid, with its seeded name, level and weapon; a drawing's `<title>` is its name;
3. regenerate `portraits/SHA256SUMS`, in `assets/`:
   `find ./portraits/creature ./portraits/master -name '*.svg' | LC_ALL=C sort | xargs sha256sum > portraits/SHA256SUMS`;
4. update the pins above and in `tests/tooling/test_art.py` (a race's in its table and `CHECKSUMS`).

`tests/tooling/test_portraits.py` checks that the kit holds exactly the seeded creatures and masters, that each
drawing's title is its name, that no two portraits are the same drawing, and every foe portrait against
`portraits/SHA256SUMS`.

`tests/tooling/test_art.py` checks every file under `scenes/`, `places/`, `portraits/` and `icons/` against these tables (the foe
portraits through `portraits/SHA256SUMS`).

## Batch 7 (maintenance task 46)

The icons, approved by Jim on 2026-12-22: 20 solid drawings on a 24px grid (`viewBox="0 0 24 24"`), each in its main
color by meaning with shades of it, drawn at 16px. 18 stand beside the character panel's labels (and the phone
header's), each named for its English label, lowercased. Two are marks a page draws by name, with alt text: `mail`, the
link beside a player's name on the warrior list (`list.php`) and on a bio page (`bio.php`) that writes to them, and
`new`, which stood beside a bio newer than the viewer's last look on the staff's bios page (`bios.php`) until maintenance
task 76: the page says "New" there in words, and no page draws the mark. The dragon eye,
`brand/resurrection-eye.svg`, was redrawn in the same batch; its checksum is pinned in `tests/tooling/test_favicon.py`.
They use only colors already in the art palette. Each is under 16 KB.

| File | SHA-256 |
|---|---|
| `icons/armor.svg` | `fa47767435ab870ebee355727631a147732680f7f05b2bd1869418a0e701a2d5` |
| `icons/attack.svg` | `fa8a0dac76f3968c39d6c66ac7580dd9b57e7b230adf7bfb5319099cd625ad99` |
| `icons/buffs.svg` | `8dd5feddc951d047b82d1bdb6faebb8e61c257966f38e9eaf42b8e30ce6ca6b5` |
| `icons/companions.svg` | `657bc2a7511f4f83eb3d5c78367a14242925af762a2fddc3c896ae3ca96a7aab` |
| `icons/defense.svg` | `294ecd0186b4156112a1033da80a5e903014f01c6f904eef095954065921eb42` |
| `icons/experience.svg` | `6d64299e8e0fb5603f159d5f7b39c1c5e2af91728aee7d032c93b487c221ecf6` |
| `icons/favor.svg` | `e667dfc7a11df3a032f1964648a3fa0db8110aef6f32c4f61bf02951cd9971bd` |
| `icons/gems.svg` | `360830e06895e65ad22c0f983911cc92026d356dea9af4a1238ec0a12bd0006d` |
| `icons/gold.svg` | `16e8652fd0d0e1ebf88bcc77d532842ce5b04522f12508fa8ed9deab3d4a0c8f` |
| `icons/hitpoints.svg` | `ccbc626f5a2b162dc3cee4557332d105c244b423f41fd89914963eeee8ddc9a8` |
| `icons/mail.svg` | `51142505671134cfa083d10fdf5061b073e751b476794edbfe3901f1182fde74` |
| `icons/mount.svg` | `72e5fb871a468a09ec5fb16fa2e05bbcb240a92b4d17a527f2949acb4828f6dc` |
| `icons/new.svg` | `1102fb0b7745126e883ade04e6e2cd4800692d8994ed504a812e16849cf3ee3d` |
| `icons/psyche.svg` | `6697569d32f064f8bd5a2d19fabe26206c5ae691a7744c1ccce13f58ee1907f3` |
| `icons/soulpoints.svg` | `b7b59b7f2671f4b7a5a5bc3d21f755775e0499ff156bd83451fbf5735279888c` |
| `icons/spirit.svg` | `fd1cb51af14fba3f1b1fb0910177280b6574dafaadf9ab5b2472783f7c593720` |
| `icons/spirits.svg` | `9112d4dbe2fbecc696eeb9abf2b27add761144d1011d9ba992664cb9cdd67a11` |
| `icons/torments.svg` | `958e361578b0d98f292f2f67d64aff4dd293d866ed4275aa4131391c8042ffe2` |
| `icons/turns.svg` | `0cee35c9964740928d7cc83d9af5c29ec19a0570dfd5a86868728f5c59d38a30` |
| `icons/weapon.svg` | `7517b8e1f7b992debf8aa6a4bdf0bceda9c6699b22ff8aaafd13b9ac8adffc61` |

## Batch 8 (maintenance task 56)

The small pictures of the places, approved by Jim on 2026-12-22: 17 WebP pictures, 368x160, each cut from the scene of the
same name (batch 5) for a tile of the village's map. They are the scenes' art and under the same license. The table says where
each was cut from its scene, which is 1200 by 320: left, top and width; the height is the width times 160 / 368. A scene that is
redrawn needs its small picture cut again. Each is under 20 KB. `sha256sum -c SHA256SUMS`, in `places/`, checks them.

| File | Cut from | Left | Top | Width | SHA-256 |
|---|---|---|---|---|---|
| `places/armor.webp` | `scenes/armor.svg` | 420 | 83 | 470 | `2bb014cedfa10d6450516e17541c1f0979b510721e71af9764a43c7dee3923db` |
| `places/bank.webp` | `scenes/bank.svg` | 400 | 83 | 400 | `78803171f094f17782b20be2f501c0416b03467ad9cab1e04d20a9a6773ed7a6` |
| `places/clan.webp` | `scenes/clan.svg` | 380 | 70 | 440 | `b807322e613dcf6a2d8a8b857b3822df368501617367a31c7bcf49c44005bfb0` |
| `places/fields.webp` | `scenes/fields.svg` | 550 | 114 | 420 | `00700dbc2ff896978c4df2ee21ced5922d896c7d4742ba6549e764240ee0b5b7` |
| `places/gallery.webp` | `scenes/gallery.svg` | 345 | 57 | 430 | `e53737fb11f5339eeef9caad0ab22a9b5a6302b67cb55437443faa277cfb2016` |
| `places/gardens.webp` | `scenes/gardens.svg` | 490 | 78 | 400 | `b55a0f8e525dd9a50516bed557e3fbfd92511e158cf88aa230d848d77c030297` |
| `places/gypsy.webp` | `scenes/gypsy.svg` | 400 | 68 | 400 | `14084c8467d49b410707bbead6c83887f0822e1c27a9a99910daa4dc5e8fa0db` |
| `places/hats.webp` | `scenes/hats.svg` | 250 | 50 | 440 | `c97f985565304164e47a4b30acf45d07eca5e203e86d32b0a34e1ac9920d8ad5` |
| `places/healer.webp` | `scenes/healer.svg` | 300 | 60 | 560 | `95d7320d8f97ae6ff4b04a13a2f56767d3456c1dd78528f875f4bc05d82016dd` |
| `places/inn.webp` | `scenes/inn.svg` | 370 | 80 | 460 | `7c16582dcaaa24acaaf0f119b187686e17d242a82a80201f422e46c1b59c8ad0` |
| `places/lodge.webp` | `scenes/lodge.svg` | 390 | 70 | 460 | `e71cd0b1252d89f8bb3560061d2ca73a840b27f49ec8979fb54d120da9b7a915` |
| `places/mercenarycamp.webp` | `scenes/mercenarycamp.svg` | 270 | 95 | 460 | `13a168aca38bf3b4aa140572a52a45b3a0802464989208e3605952b42c75c95c` |
| `places/rock.webp` | `scenes/rock.svg` | 330 | 59 | 560 | `ccfc4656b3d04d69cd95d4f38147178814197cdcb388371b84748f297ea5f6b1` |
| `places/stables.webp` | `scenes/stables.svg` | 545 | 72 | 430 | `da6927956cb8f236f19554b777eef444b1cbbea9a8601580d6962a2626678827` |
| `places/train.webp` | `scenes/train.svg` | 380 | 100 | 440 | `c7450dac78349b25d03a35c7a9f1ddd62610b66d78eb60f79629325379b17689` |
| `places/travel.webp` | `scenes/travel.svg` | 300 | 60 | 560 | `6de08c4caa39a7d8b15c8027eccd8b22cf6e76459867ff74406010db410f1745` |
| `places/weapons.webp` | `scenes/weapons.svg` | 500 | 78 | 400 | `cffbc9504722bdb7d34d0cca338d171c8db9c86fe002d13e34adb33746e56367` |

| File | SHA-256 |
|---|---|
| `places/SHA256SUMS` | `b3a172fc8728929f7034dd8b24b02c054ca91e5370e12607891c896e3ecca078` |

## Batch 9 (maintenance task 64)

Crazy Audrey's six baskets, approved by Jim on 2026-12-26: 72x72 SVGs, one for each of her four colors, one for the hedgehogs,
and `other`, two eyes under a lid, which stands for all four colors in a game whose host keeps another animal than kittens. They
use only colors already in the art palette. `sha256sum -c SHA256SUMS`, in `events/`, checks them.

| File | SHA-256 |
|---|---|
| `events/calico.svg` | `93a9b92695444e71b63e73f6a0939ce0067ab0a3714bc9e896f74b5723f9632b` |
| `events/ginger.svg` | `d888cd5b0fee33539c013b62aba623f1860a10391f0bbd8e66cd4ffe2eaec151` |
| `events/hedgehog.svg` | `de04315bd6bd52e28d20a6a7cd157f26db27990c279f42fc9b91d632d60c6a24` |
| `events/other.svg` | `70168bdab1eefd030472d3de019b811f0264226b8d9637d507eb717b102c4f7d` |
| `events/tiger.svg` | `3f3a524af47958484a3c0fe8320ece74cbff592086b859ba107a69589d65b7ff` |
| `events/white.svg` | `dfcb6d4f1450ad3d2a89744956e2db1da0ff500f6e2fe5a5a3509dfb09c2d867` |
| `events/SHA256SUMS` | `7d312a3b0c3c6aba50a83fcb57343beab6fbb33429a7780e91453884d071971f` |

## Adding or changing art

Art comes only from the command chat, approved by Jim, as new files with their SHA-256 checksums. A task:

1. verifies every checksum before using a file, and stops if any differs;
2. commits the files byte for byte at their paths (a change to a piece of art is a new file from the command chat,
   never an edit here);
3. adds each file and checksum to the table above and to `tests/tooling/test_art.py`;
4. keeps every color within the art palette in `docs/UI-DESIGN-SPEC.md`, or extends the palette there in the same
   task.

Every SVG here stays a plain drawing: no script, no event attribute, no `foreignObject`, no `href` or other external
reference, a scene under 128 KB, a portrait under 40 KB and every other drawing under 16 KB. The static test enforces it.

## The picture of a shared link (maintenance task 88)

`brand/social-preview.png`, 1280x640, is Jim's own art, approved by him. A page that is on the list of public pages names it for
whoever shows a link to it (`lib/public_pages.php`); no page of the game draws it. It is not an SVG and not drawn in the art
palette. `tests/tooling/test_art.py` checks it against this table.

| File | SHA-256 |
|---|---|
| `brand/social-preview.png` | `d500153e8c6d9cc2777bcfb1303244a5048a9d12d7ba442af174344d0648b95e` |
