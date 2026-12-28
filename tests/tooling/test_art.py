"""The game's original art in assets/ (Phase 5 task 5, docs/history/phase-5/PHASE5-TASK5-IMAGES-20261030.md).

The art comes from the command chat with its SHA-256 checksums and is committed byte for byte: every file under
assets/scenes/, assets/places/, assets/portraits/, assets/icons/ and assets/events/ must be one of the files below, unchanged (the creatures',
masters', Green Dragon's and fallbacks' portraits: the ones assets/portraits/SHA256SUMS lists, batch 6). Every SVG under assets/ must stay a
plain drawing (no script, no event attribute, no foreignObject, no href or other external reference), use only the art
palette in docs/UI-DESIGN-SPEC.md, and stay under its folder's size limit (a scene 128 KB, a portrait 40 KB,
everything else 16 KB). The small pictures in assets/places/ are WebP, cut from the scenes (maintenance task 56), each of its
size and under its limit. assets/LICENSE licenses exactly six folders and the game's
four icon files under CC BY-SA 4.0 (assets/brand/ and the icon files since Phase 6 task 17, assets/places/ since maintenance
task 56, assets/events/ since maintenance task 64).

Static: runs wherever the suite runs, with or without a supported PHP (Baseline integrity too).
"""
import hashlib
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
ASSETS = ROOT / 'assets'
SPEC = ROOT / 'docs' / 'UI-DESIGN-SPEC.md'
SIZE_LIMIT = 16 * 1024
# A scene is finely drawn (maintenance task 44): its limit is larger.
SCENE_SIZE_LIMIT = 128 * 1024
# So is a portrait (maintenance task 45).
PORTRAIT_SIZE_LIMIT = 40 * 1024
# The picture of a shared link (Jim's own, approved 2026-12-28; maintenance task 88).
SOCIAL_PREVIEW = 'd500153e8c6d9cc2777bcfb1303244a5048a9d12d7ba442af174344d0648b95e'
ICON_FILES = ('favicon.ico', 'favicon.png', 'favicon.svg', 'apple-touch-icon.png')

# The five race portraits (batch 6, Jim, approved 2026-12-22; maintenance task 45), then batches 5 and 7 (the rest of
# batch 6 in PORTRAIT_KIT, below). A change to the art is a new file from the command chat, added here with its checksum.
CHECKSUMS = {
    'portraits/race/dwarf.svg': '783da00690a168e898a7b38db2f24a7faba91c094946514badf2fecbee6a5809',
    'portraits/race/elf.svg': '24037cc1a7128abfda556b63f4f652c2fb0bb287f70bdc466863d69cea8fa942',
    'portraits/race/human.svg': 'a1a516f6dd39ad82bef8b888b4c7a63dc700c1d2eab0ff1f53f4432eb6d918ac',
    'portraits/race/troll.svg': '5fcdaca7309ea821a8e59d07e1e21e8841078b44d39d630fb71ce63331d65d0a',
    'portraits/race/unknown.svg': 'c1521444c14f27f61e6a1f587a8694e123ec59cf9bc340a91439719c13ea25e2',
    # Batch 5, the scenes redrawn and five new ones (Jim, approved 2026-12-22; maintenance task 44). Batches 1 and 2's
    # scenes are these now.
    'scenes/armor.svg': '8791f7cf30d43e9535b15c12a285d8f104349750cfe5034688adf76e6c9b59de',
    'scenes/bank.svg': '57d1dec26f5e8eb1574a6beb5203289b5d04732a1e42514b86784ae8aad07aaa',
    'scenes/board.svg': '5018de6cf732b1aef5d7e67b2feeab0adbcc985bb570c3639828a9b259645b3e',
    'scenes/clan.svg': '40aba546d3b4ed1ed97b3c8a0a4dd66356b597141d9015121c5da2dd2a3e187b',
    'scenes/dragon.svg': '2ab9a33ae29b5d4f273e94aad71d7586b191798cfdbfb625ca27bafe385bd3e7',
    'scenes/fallback.svg': 'f2bf4658a2a7e7b0f6a800efa86709646018f4d1cd4769ceda65b457045e928b',
    'scenes/fields.svg': 'ac3c24c24214cbdb2eb0d896090517bc2348fea173d2747a4e27bf5f15ae346a',
    'scenes/forest.svg': 'ec19d21e08dd1a5670d6614ec18e1409c312867e356ff4a7e1aaf8d709a096b0',
    'scenes/gallery.svg': 'e007e2e83d79bdaf8d1ae032e80c9d5c9bc230f01d78102994159f16f244fd54',
    'scenes/gardens.svg': 'cb743355d4e78ce76039501ac62f448388fee42e7610001a6037edfb3828dc91',
    'scenes/graveyard.svg': '16056c16886a43e68ab6e4dc8ad4b190c8d251409fb49898c81de5ba5fbc167c',
    'scenes/gypsy.svg': 'caead95bf1dc3016cd233fbd37b75df2a2c1204556430cc5392434d17f217e07',
    'scenes/hats.svg': 'eb00db478ea94f7b9008c67f2d5fc24fde2cd40bbd19e7df950ab4a7d479ce3a',
    'scenes/healer.svg': '4583a6bf26dd42352147083c520a88c38a3b3764738d942c33f1442be4eb8581',
    'scenes/inn.svg': '66b84efa783b4b578b77a1d6cd4f3f169f03b63448e93d51725aa917cc18187f',
    'scenes/lodge.svg': 'd5247b3d5bd06a427178c03666ef26fba40d87007b88938bc1c0dc5f08b511b4',
    'scenes/mercenarycamp.svg': '9a4e5565d579661d1d51e98de862e34d1620007a52c1dd100e21efb738dabec1',
    'scenes/road.svg': '235555318cfe84dedec715c7e619b96c35785b20311e6c3e7a866e1ae3a1e62c',
    'scenes/rock.svg': '08290fcd0fe709273e6d1e9f7163383b5c09ca77c4fa6173a8002bf47fd0e14e',
    'scenes/shades.svg': '35c41a297c8b29e41b33d0efdc7f63b79cbd27ed9eb58cb8248f99c5668c44c7',
    'scenes/stables.svg': 'bf30c874889981c37c09bd2d9a6ce288c8e6146301d319abcc264b93b4ad2a39',
    'scenes/train.svg': '8604bb134a8f80f66b1d9610441a0553d99c7a2c74f01b134dec7310beb901db',
    'scenes/travel.svg': 'a257122d4612d9ea1b4c8e55208bd27ed81b0fa49b78e7a68ab4284fe958560e',
    'scenes/village.svg': 'f6cf81ec84771ac0f6bffdd421254575643da0a26d38f17b711ba7e14392ad3d',
    'scenes/weapons.svg': 'dc933c796206a980832059ad13b3a4e280f17309d0f99b56ee1ba9fceb5df41c',
    # Batch 7, the character panel's icons redrawn and the two marks, mail and new (Jim, approved 2026-12-22;
    # maintenance task 46). Batch 3's icons are these now.
    'icons/armor.svg': 'fa47767435ab870ebee355727631a147732680f7f05b2bd1869418a0e701a2d5',
    'icons/attack.svg': 'fa8a0dac76f3968c39d6c66ac7580dd9b57e7b230adf7bfb5319099cd625ad99',
    'icons/buffs.svg': '8dd5feddc951d047b82d1bdb6faebb8e61c257966f38e9eaf42b8e30ce6ca6b5',
    'icons/companions.svg': '657bc2a7511f4f83eb3d5c78367a14242925af762a2fddc3c896ae3ca96a7aab',
    'icons/defense.svg': '294ecd0186b4156112a1033da80a5e903014f01c6f904eef095954065921eb42',
    'icons/experience.svg': '6d64299e8e0fb5603f159d5f7b39c1c5e2af91728aee7d032c93b487c221ecf6',
    'icons/favor.svg': 'e667dfc7a11df3a032f1964648a3fa0db8110aef6f32c4f61bf02951cd9971bd',
    'icons/gems.svg': '360830e06895e65ad22c0f983911cc92026d356dea9af4a1238ec0a12bd0006d',
    'icons/gold.svg': '16e8652fd0d0e1ebf88bcc77d532842ce5b04522f12508fa8ed9deab3d4a0c8f',
    'icons/hitpoints.svg': 'ccbc626f5a2b162dc3cee4557332d105c244b423f41fd89914963eeee8ddc9a8',
    'icons/mail.svg': '51142505671134cfa083d10fdf5061b073e751b476794edbfe3901f1182fde74',
    'icons/mount.svg': '72e5fb871a468a09ec5fb16fa2e05bbcb240a92b4d17a527f2949acb4828f6dc',
    'icons/new.svg': '1102fb0b7745126e883ade04e6e2cd4800692d8994ed504a812e16849cf3ee3d',
    'icons/psyche.svg': '6697569d32f064f8bd5a2d19fabe26206c5ae691a7744c1ccce13f58ee1907f3',
    'icons/soulpoints.svg': 'b7b59b7f2671f4b7a5a5bc3d21f755775e0499ff156bd83451fbf5735279888c',
    'icons/spirit.svg': 'fd1cb51af14fba3f1b1fb0910177280b6574dafaadf9ab5b2472783f7c593720',
    'icons/spirits.svg': '9112d4dbe2fbecc696eeb9abf2b27add761144d1011d9ba992664cb9cdd67a11',
    'icons/torments.svg': '958e361578b0d98f292f2f67d64aff4dd293d866ed4275aa4131391c8042ffe2',
    'icons/turns.svg': '0cee35c9964740928d7cc83d9af5c29ec19a0570dfd5a86868728f5c59d38a30',
    'icons/weapon.svg': '7517b8e1f7b992debf8aa6a4bdf0bceda9c6699b22ff8aaafd13b9ac8adffc61',
}
# Batch 6's foe portraits (Jim, approved 2026-12-22; maintenance task 45): 313 SVGs, too many to list here. Their
# checksums are assets/portraits/SHA256SUMS, itself pinned here with the kit, the list of what each one is;
# tests/tooling/test_portraits.py checks the files against both.
PORTRAIT_KIT = {
    'portraits/SHA256SUMS': '23097b1bc04438c13b6376fc39cf8543e96bc8556ea17ed95cc661bce445a21e',
    'portraits/creature/kit.json': 'a9055f530a98a749c4ffd0fb39b6fda0669270e2f21d6f85bfc7cc6dbff79b7c',
}
# Batch 8, the small pictures of the places (Jim, approved 2026-12-22; maintenance task 56), each cut from the scene of its name.
PLACES = {
    'places/armor.webp': '2bb014cedfa10d6450516e17541c1f0979b510721e71af9764a43c7dee3923db',
    'places/bank.webp': '78803171f094f17782b20be2f501c0416b03467ad9cab1e04d20a9a6773ed7a6',
    'places/clan.webp': 'b807322e613dcf6a2d8a8b857b3822df368501617367a31c7bcf49c44005bfb0',
    'places/fields.webp': '00700dbc2ff896978c4df2ee21ced5922d896c7d4742ba6549e764240ee0b5b7',
    'places/gallery.webp': 'e53737fb11f5339eeef9caad0ab22a9b5a6302b67cb55437443faa277cfb2016',
    'places/gardens.webp': 'b55a0f8e525dd9a50516bed557e3fbfd92511e158cf88aa230d848d77c030297',
    'places/gypsy.webp': '14084c8467d49b410707bbead6c83887f0822e1c27a9a99910daa4dc5e8fa0db',
    'places/hats.webp': 'c97f985565304164e47a4b30acf45d07eca5e203e86d32b0a34e1ac9920d8ad5',
    'places/healer.webp': '95d7320d8f97ae6ff4b04a13a2f56767d3456c1dd78528f875f4bc05d82016dd',
    'places/inn.webp': '7c16582dcaaa24acaaf0f119b187686e17d242a82a80201f422e46c1b59c8ad0',
    'places/lodge.webp': 'e71cd0b1252d89f8bb3560061d2ca73a840b27f49ec8979fb54d120da9b7a915',
    'places/mercenarycamp.webp': '13a168aca38bf3b4aa140572a52a45b3a0802464989208e3605952b42c75c95c',
    'places/rock.webp': 'ccfc4656b3d04d69cd95d4f38147178814197cdcb388371b84748f297ea5f6b1',
    'places/stables.webp': 'da6927956cb8f236f19554b777eef444b1cbbea9a8601580d6962a2626678827',
    'places/train.webp': 'c7450dac78349b25d03a35c7a9f1ddd62610b66d78eb60f79629325379b17689',
    'places/travel.webp': '6de08c4caa39a7d8b15c8027eccd8b22cf6e76459867ff74406010db410f1745',
    'places/weapons.webp': 'cffbc9504722bdb7d34d0cca338d171c8db9c86fe002d13e34adb33746e56367',
}
PLACE_SUMS = 'b3a172fc8728929f7034dd8b24b02c054ca91e5370e12607891c896e3ecca078'
PLACE_SIZE_LIMIT = 20 * 1024
# Batch 9, Crazy Audrey's baskets (Jim, approved 2026-12-26; maintenance task 64).
EVENTS = {
    'events/calico.svg': '93a9b92695444e71b63e73f6a0939ce0067ab0a3714bc9e896f74b5723f9632b',
    'events/ginger.svg': 'd888cd5b0fee33539c013b62aba623f1860a10391f0bbd8e66cd4ffe2eaec151',
    'events/hedgehog.svg': 'de04315bd6bd52e28d20a6a7cd157f26db27990c279f42fc9b91d632d60c6a24',
    'events/other.svg': '70168bdab1eefd030472d3de019b811f0264226b8d9637d507eb717b102c4f7d',
    'events/tiger.svg': '3f3a524af47958484a3c0fe8320ece74cbff592086b859ba107a69589d65b7ff',
    'events/white.svg': 'dfcb6d4f1450ad3d2a89744956e2db1da0ff500f6e2fe5a5a3509dfb09c2d867',
}
EVENT_SUMS = '7d312a3b0c3c6aba50a83fcb57343beab6fbb33429a7780e91453884d071971f'
SVG_NAMESPACE = 'http://www.w3.org/2000/svg'


def webp_size(data):
    """A lossy WebP picture's width and height, from its first frame's header."""
    if data[:4] != b'RIFF' or data[8:16] != b'WEBPVP8 ' or data[23:26] != b'\x9d\x01\x2a':
        raise AssertionError('not a plain lossy WebP picture')
    if int.from_bytes(data[4:8], 'little') + 8 != len(data):
        raise AssertionError('something follows the picture')
    return tuple(int.from_bytes(data[n:n + 2], 'little') & 0x3FFF for n in (26, 28))


def portrait_sums():
    """assets/portraits/SHA256SUMS as {path under assets/: checksum}."""
    sums = {}
    for line in (ASSETS / 'portraits' / 'SHA256SUMS').read_text().splitlines():
        found = re.fullmatch(r'([0-9a-f]{64})  \./(portraits/[a-z0-9/-]+\.svg)', line)
        if found is None:
            raise AssertionError('Not a SHA256SUMS line: ' + line)
        sums[found.group(2)] = found.group(1)
    return sums
# Attributes that carry a color; their values must be a palette color or none.
COLOR_ATTRIBUTE = re.compile(r'''(?<![\w-])(fill|stroke|stop-color|flood-color|lighting-color|color)\s*=\s*(["'])(.*?)\2''', re.I | re.S)
COLOR_PROPERTY = re.compile(r'''(?<![\w-])(fill|stroke|stop-color|flood-color|lighting-color|color)\s*:\s*([^;"'>]+)''', re.I)


def art_palette(spec):
    """The art palette table of the spec: the colors, uppercase."""
    section = re.search(r'^### Art palette.*?(?=^#{2,3} )', spec, re.M | re.S)
    if section is None:
        raise AssertionError('The spec has no "Art palette" section')
    return [c.upper() for c in re.findall(r'^\| `(#[0-9A-Fa-f]{6})` \|', section.group(0), re.M)]


def svg_problems(name, text):
    """Everything in an SVG that is not a plain drawing: [(file, problem)]."""
    found = []
    checks = [
        (r'<\s*script\b', 'a script element'),
        (r'<\s*foreignObject\b', 'a foreignObject element'),
        (r'''\son[a-z]+\s*=''', 'an event attribute'),
        (r'''\b(?:xlink:)?href\s*=''', 'an href'),
        (r'<\s*(?:image|use|style|iframe|object|embed|a|feImage)\b', 'an element that can load or link'),
        (r'<!(?:DOCTYPE|ENTITY)', 'a DOCTYPE or entity'),
        (r'<\?xml-stylesheet', 'a stylesheet instruction'),
        (r'@import', 'an @import'),
        (r'javascript:', 'a javascript: URL'),
        (r'''url\(\s*['"]?(?!#)''', 'a url() that is not a local fragment'),
    ]
    for pattern, problem in checks:
        if re.search(pattern, text, re.I):
            found.append((name, problem))
    # The one URL allowed is the SVG namespace itself.
    rest = text.replace(f'xmlns="{SVG_NAMESPACE}"', '')
    if re.search(r'(?i)[a-z][a-z0-9+.-]*://|//[a-z0-9]', rest):
        found.append((name, 'an external reference'))
    if 'xmlns:' in rest:
        found.append((name, 'another namespace'))
    return found


def colors(text):
    """Every color value an SVG uses: [(attribute, value)]."""
    used = [(attr.lower(), value.strip()) for attr, _, value in COLOR_ATTRIBUTE.findall(text)]
    used += [(prop.lower(), value.strip()) for prop, value in COLOR_PROPERTY.findall(text)]
    return used


class ArtTests(unittest.TestCase):

    def setUp(self):
        self.svgs = sorted(p for p in ASSETS.rglob('*') if p.is_file() and p.suffix.lower() == '.svg')

    def test_every_file_is_the_one_supplied(self):
        on_disk = sorted(str(p.relative_to(ASSETS)) for folder in ('scenes', 'portraits', 'icons')
                         for p in (ASSETS / folder).rglob('*') if p.is_file())
        # The foe portraits are listed in assets/portraits/SHA256SUMS, which is pinned with the kit (PORTRAIT_KIT).
        for name, expected in PORTRAIT_KIT.items():
            self.assertEqual(expected, hashlib.sha256((ASSETS / name).read_bytes()).hexdigest(), name)
        sums = portrait_sums()
        self.assertEqual(313, len(sums))
        self.assertEqual([], sorted(set(sums) & set(CHECKSUMS)))
        self.assertEqual(sorted({**CHECKSUMS, **sums, **PORTRAIT_KIT}), on_disk,
                         'Every file under assets/scenes, assets/portraits and assets/icons is listed')
        self.assertEqual(20, sum(1 for name in CHECKSUMS if name.startswith('icons/')))
        for name, expected in {**CHECKSUMS, **sums}.items():
            self.assertEqual(expected, hashlib.sha256((ASSETS / name).read_bytes()).hexdigest(), name)
        # The README's table is the same list, with the kit and its checksums beside it.
        readme = (ASSETS / 'README.md').read_text()
        self.assertEqual({**CHECKSUMS, **EVENTS}, dict(re.findall(r'^\| `([a-z/]+\.svg)` \| `([0-9a-f]{64})` \|', readme, re.M)))
        self.assertEqual(PORTRAIT_KIT, dict(re.findall(r'^\| `(portraits/(?:SHA256SUMS|creature/kit\.json))` \| `([0-9a-f]{64})` \|', readme, re.M)))

    def test_the_small_pictures_of_the_places(self):
        """Maintenance task 56: seventeen, the ones supplied, 368 by 160, each cut from a scene that is there, inside it; the
        README has each one's sum and its cut; and each is a place on the village's map."""
        folder = ASSETS / 'places'
        self.assertEqual(17, len(PLACES))
        self.assertEqual(sorted([*PLACES, 'places/SHA256SUMS']), sorted(str(p.relative_to(ASSETS)) for p in folder.rglob('*') if p.is_file()))
        self.assertEqual(PLACE_SUMS, hashlib.sha256((folder / 'SHA256SUMS').read_bytes()).hexdigest())
        self.assertEqual({name.removeprefix('places/'): found for name, found in PLACES.items()},
                         dict(reversed(line.split('  ')) for line in (folder / 'SHA256SUMS').read_text().splitlines()))
        for name, expected in PLACES.items():
            data = (ASSETS / name).read_bytes()
            self.assertEqual(expected, hashlib.sha256(data).hexdigest(), name)
            self.assertEqual((368, 160), webp_size(data), name)
            self.assertLess(len(data), PLACE_SIZE_LIMIT, name)
            self.assertIn('scenes/' + Path(name).stem + '.svg', CHECKSUMS)
        readme = (ASSETS / 'README.md').read_text()
        rows = re.findall(r'^\| `(places/[a-z]+\.webp)` \| `(scenes/[a-z]+\.svg)` \| (\d+) \| (\d+) \| (\d+) \| `([0-9a-f]{64})` \|$', readme, re.M)
        self.assertEqual(PLACES, {name: found for name, _, _, _, _, found in rows})
        for name, scene, left, top, width, _ in rows:
            self.assertEqual(Path(name).stem, Path(scene).stem)
            self.assertLessEqual(int(left) + int(width), 1200, name)
            self.assertLessEqual(int(top) + int(width) * 160 / 368, 320, name)
        self.assertIn(f'| `places/SHA256SUMS` | `{PLACE_SUMS}` |', readme)
        art = (ROOT / 'src' / 'Ui' / 'Art.php').read_text()
        self.assertIn('public const array SMALL_SIZE = [368, 160];', art)
        block = re.search(r'const RESURRECTION_MAP_PLACES = \[(.*?)\];', (ROOT / 'lib' / 'village_map.php').read_text(), re.S).group(1)
        pages = dict(re.findall(r"'([a-z]+\.php)' => '([a-z]+)'", art)) | {'runmodule.php?module=' + module: scene for module, scene in re.findall(r"'([a-z]+)' => '([a-z]+)'", art)}
        leads = [re.sub(r'&op=.*|\?return=.*', '', link) for link in re.findall(r"^\t'([^']+)' =>", block, re.M)]
        self.assertEqual(sorted(Path(name).stem for name in PLACES), sorted(pages[link] for link in leads))

    def test_audreys_baskets(self):
        """Maintenance task 64: six, the ones supplied, 72 by 72, with their sums, each a name of Art::EVENTS."""
        folder = ASSETS / 'events'
        self.assertEqual(sorted([*EVENTS, 'events/SHA256SUMS']), sorted(str(p.relative_to(ASSETS)) for p in folder.rglob('*') if p.is_file()))
        self.assertEqual(EVENT_SUMS, hashlib.sha256((folder / 'SHA256SUMS').read_bytes()).hexdigest())
        self.assertEqual({name.removeprefix('events/'): found for name, found in EVENTS.items()},
                         dict(reversed(line.split('  ')) for line in (folder / 'SHA256SUMS').read_text().splitlines()))
        for name, expected in EVENTS.items():
            data = (ASSETS / name).read_bytes()
            self.assertEqual(expected, hashlib.sha256(data).hexdigest(), name)
            self.assertTrue(data.startswith(b'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 72 72" width="72" height="72">'), name)
        self.assertIn(f'| `events/SHA256SUMS` | `{EVENT_SUMS}` |', (ASSETS / 'README.md').read_text())
        art = (ROOT / 'src' / 'Ui' / 'Art.php').read_text()
        names = re.findall(r"'([a-z]+)'", re.search(r'public const array EVENTS = \[(.*?)\];', art).group(1))
        self.assertEqual(sorted(Path(name).stem for name in EVENTS), sorted(names))
        self.assertIn('public const int EVENT_SIZE = 72;', art)

    def test_the_picture_of_a_shared_link(self):
        """Maintenance task 88: Jim's own, the one supplied, 1280 by 640, with its sum; brand/ holds it and the icon's source."""
        self.assertEqual(['resurrection-eye.svg', 'social-preview.png'], sorted(p.name for p in (ASSETS / 'brand').iterdir()))
        data = (ASSETS / 'brand' / 'social-preview.png').read_bytes()
        self.assertEqual(SOCIAL_PREVIEW, hashlib.sha256(data).hexdigest())
        self.assertEqual((b'\x89PNG\r\n\x1a\n', 1280, 640), (data[:8], int.from_bytes(data[16:20]), int.from_bytes(data[20:24])))
        self.assertIn(f'| `brand/social-preview.png` | `{SOCIAL_PREVIEW}` |', (ASSETS / 'README.md').read_text())
        pages = (ROOT / 'lib' / 'public_pages.php').read_text()
        self.assertIn("['file' => 'assets/brand/social-preview.png', 'width' => 1280, 'height' => 640,", pages)

    def test_every_icon_the_code_names_exists(self):
        # Phase 5 task 13: the names in Art::ICONS, and every label the panel and the phone header pass to
        # resurrection_icon_html() as a literal, lowercased, are files in assets/icons/; every file there is named, in
        # ICONS or in MARKS (maintenance task 46: the marks a page draws by name), never in both.
        art = (ROOT / 'src' / 'Ui' / 'Art.php').read_text()
        block = re.search(r'public const array ICONS = \[(.*?)\];', art, re.S)
        self.assertIsNotNone(block)
        names = re.findall(r"'([a-z]+)'", block.group(1))
        self.assertEqual(18, len(names))
        self.assertEqual(len(names), len(set(names)))
        block = re.search(r'public const array MARKS = \[(.*?)\];', art, re.S)
        self.assertIsNotNone(block)
        marks = re.findall(r"'([a-z]+)'", block.group(1))
        self.assertEqual(['mail', 'new'], marks)
        self.assertEqual([], sorted(set(names) & set(marks)))
        files = sorted(p.stem for p in (ASSETS / 'icons').glob('*.svg'))
        self.assertEqual(sorted(names + marks), files)
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text()
        literal = re.findall(r'resurrection_icon_html\("([^"$]+)"\)', pageparts)
        # The panel's two, and the bars and counts of the phone header and the strip (maintenance task 47).
        self.assertEqual(['Experience', 'Buffs', 'Hitpoints', 'Soulpoints', 'Turns', 'Torments', 'Gold', 'Favor', 'Gems'],
                         sorted(set(literal), key=literal.index))
        # The labels the panel and the phone header build their rows from: each names an icon.
        labels = re.findall(r'array\("(?:Vital|Personal) Info", "([A-Za-z]+)"', pageparts)
        labels += re.findall(r'array\("(?:Weapon|Armor|Creature)", "([A-Za-z]+)"', pageparts)
        labels += re.findall(r'\$label = "([A-Za-z]+)";', pageparts)
        labels += re.findall(r'\$bar\("(?:health|soul|experience)", resurrection_icon_html\("([A-Za-z]+)"\), "', pageparts)
        self.assertEqual(sorted(set(names) - {'buffs', 'companions'}), sorted({label.lower() for label in labels}))
        for label in literal + labels + ['Companions']:
            self.assertIn(label.lower(), names, label)
            self.assertTrue((ASSETS / 'icons' / f'{label.lower()}.svg').is_file(), label)
        # The template draws an icon only through its part, decorative, at the label size.
        template = (ROOT / 'templates' / 'resurrection.htm').read_text()
        self.assertIn('<!--!labelicon--><img class="rz-labelicon" src="{src}" alt="" aria-hidden="true" width="{width}" height="{height}">\n', template)
        self.assertNotIn('assets/icons/', template)

    def test_every_svg_is_a_plain_drawing(self):
        # Every SVG under assets/, the 318 portraits included.
        self.assertGreaterEqual(len(self.svgs), len(CHECKSUMS) + 313)
        self.assertTrue(set(portrait_sums()) <= {str(p.relative_to(ASSETS)) for p in self.svgs})
        found = []
        for path in self.svgs:
            text = path.read_text(encoding='utf-8')
            name = str(path.relative_to(ROOT))
            found += svg_problems(name, text)
            self.assertTrue(text.lstrip().startswith(f'<svg xmlns="{SVG_NAMESPACE}"'), name)
            self.assertRegex(text, r'<title>[^<]+</title>', name)
            if path.is_relative_to(ASSETS / 'scenes'):
                limit = SCENE_SIZE_LIMIT
            elif path.is_relative_to(ASSETS / 'portraits'):
                limit = PORTRAIT_SIZE_LIMIT
            else:
                limit = SIZE_LIMIT
            self.assertLess(path.stat().st_size, limit, name)
        self.assertEqual([], found)

    def test_every_color_is_in_the_art_palette(self):
        palette = art_palette(SPEC.read_text())
        self.assertGreaterEqual(len(palette), 10)
        self.assertEqual(len(palette), len(set(palette)), 'The art palette lists a color twice')
        outside = []
        used = set()
        for path in self.svgs:
            for attribute, value in colors(path.read_text(encoding='utf-8')):
                if value.lower() == 'none':
                    continue
                if not re.fullmatch(r'#[0-9A-Fa-f]{6}', value) or value.upper() not in palette:
                    outside.append((str(path.relative_to(ROOT)), attribute, value))
                else:
                    used.add(value.upper())
        self.assertEqual([], outside)
        # The palette is the colors the art uses: none listed that no file uses.
        self.assertEqual(sorted(palette), sorted(used))

    def test_the_checks_find_what_they_must(self):
        bad = {
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>': 'a script element',
            '<svg xmlns="http://www.w3.org/2000/svg" onload="x()"></svg>': 'an event attribute',
            '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject/></svg>': 'a foreignObject element',
            '<svg xmlns="http://www.w3.org/2000/svg"><a href="#x"/></svg>': 'an href',
            '<svg xmlns="http://www.w3.org/2000/svg"><image xlink:href="x.png"/></svg>': 'an href',
            '<svg xmlns="http://www.w3.org/2000/svg"><rect fill="url(https://x.test/p.svg#g)"/></svg>': 'a url() that is not a local fragment',
            '<svg xmlns="http://www.w3.org/2000/svg"><style>@import "x.css";</style></svg>': 'an @import',
            '<svg xmlns="http://www.w3.org/2000/svg"><desc>see https://x.test</desc></svg>': 'an external reference',
        }
        for text, problem in bad.items():
            self.assertIn(('t.svg', problem), svg_problems('t.svg', text), text)
        self.assertEqual([], svg_problems('t.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect fill="url(#g)"/></svg>'))
        self.assertEqual([('fill', 'red'), ('stroke', '#ABCDEF'), ('stop-color', 'blue'), ('fill', 'rgb(1,2,3)')],
                         colors('<rect fill="red" stroke="#ABCDEF" stop-color="blue" style="fill: rgb(1,2,3)"/>'))

    def test_the_license_names_exactly_its_folders_and_icon_files(self):
        license_text = (ASSETS / 'LICENSE').read_text(encoding='utf-8')
        self.assertIn('Copyright (c) 2026 Jim Lunsford', license_text)
        self.assertIn('Creative Commons Attribution-ShareAlike 4.0 International', license_text)
        self.assertIn('Art: Copyright (c) 2026 Jim Lunsford, CC BY-SA 4.0', license_text)
        # The scope: the folders listed as covered, before "nothing else", are exactly these six (assets/brand/ since
        # Phase 6 task 17, the icon's source; assets/places/ since maintenance task 56; assets/events/ since maintenance
        # task 64), and the files exactly the game's four icon files.
        scope, _, excluded = license_text.partition('nothing else')
        self.assertEqual(['assets/brand/', 'assets/events/', 'assets/icons/', 'assets/places/', 'assets/portraits/', 'assets/scenes/'],
                         sorted(set(re.findall(r'assets/[a-z]+/', scope))))
        self.assertEqual(sorted(ICON_FILES), sorted(set(re.findall(r'(?<![/\w.-])((?:favicon|apple-touch-icon)\.[a-z]+)\b', scope))))
        for name in ICON_FILES:
            self.assertTrue((ROOT / name).is_file(), name)
        self.assertEqual(['assets/fonts/', 'assets/ui/'], sorted(set(re.findall(r'^\s+(assets/[a-z]+/)', excluded, re.M))))
        # The license's own text follows, from section 1 to the end.
        self.assertIn('Section 1 – Definitions.', license_text)
        self.assertIn('Section 8 – Interpretation.', license_text)
        for name in ('NOTICE', 'assets/README.md'):
            text = re.sub(r'\s+', ' ', (ROOT / name).read_text())
            self.assertIn('Art: Copyright (c) 2026 Jim Lunsford, CC BY-SA 4.0', text, name)
            for folder in ('scenes/', 'places/', 'portraits/', 'icons/', 'events/', 'brand/', *ICON_FILES):
                self.assertIn(folder, text, name)


if __name__ == '__main__':
    unittest.main()
