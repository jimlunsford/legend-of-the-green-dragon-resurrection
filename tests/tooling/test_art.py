"""The game's original art in assets/ (Phase 5 task 5, docs/history/phase-5/PHASE5-TASK5-IMAGES-20261030.md).

The art comes from the command chat with its SHA-256 checksums and is committed byte for byte: every file under
assets/scenes/, assets/portraits/ and assets/icons/ must be one of the files below, unchanged (the creatures',
masters', Green Dragon's and fallbacks' portraits: the ones assets/portraits/SHA256SUMS lists, batch 6). Every SVG under assets/ must stay a
plain drawing (no script, no event attribute, no foreignObject, no href or other external reference), use only the art
palette in docs/UI-DESIGN-SPEC.md, and stay under its folder's size limit (a scene 128 KB, a portrait 40 KB,
everything else 16 KB). assets/LICENSE licenses exactly four folders and the game's
four icon files under CC BY-SA 4.0 (assets/brand/ and the icon files since Phase 6 task 17).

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
ICON_FILES = ('favicon.ico', 'favicon.png', 'favicon.svg', 'apple-touch-icon.png')

# The five race portraits (batch 6, Jim, approved 2026-12-22; maintenance task 45), then batches 5 and 3 (the rest of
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
    # Batch 3, the character panel's icons (Jim, approved 2026-11-05; Phase 5 task 13, docs/history/phase-5/PHASE5-TASK13-ICONS-20261105.md).
    'icons/armor.svg': 'c185a72bb8fb4268a65e700dcc74affdf85c0fbfa562c6805bc1300a5bb4c808',
    'icons/attack.svg': '143c5b73a3d993ef7741f152ac1a67eb410a85e85fee554bfff78f9ceb058c4d',
    'icons/buffs.svg': '20bbc7c6ae06ae8ae6520ac1008880dbcc45ac43fed4059816beb6d8e0d1c1b1',
    'icons/companions.svg': '415177aa071d92f674801a3f035b48981691f0fea74c24b2ae404048d7522c04',
    'icons/defense.svg': '4b63a78b89728b2918dc97f00cc41d28c441472380229395558537b1e7a8f381',
    'icons/experience.svg': '3630c79f29eba85261575ca4dad73f5174ab9638b106cae9d9e746cfe18a60a6',
    'icons/favor.svg': '80f70941091987e73f3f03db092103ea0b6947a616c8dd3be2587038a0dd250a',
    'icons/gems.svg': '7176f2f7a69577bb7c4e63e173950490c3e3301456d33c66f684b735b230944d',
    'icons/gold.svg': '70969655290bf4b09913e31b54de49787531be7587ff2ed7ee482fc6e505298b',
    'icons/hitpoints.svg': 'da8e73153f8905e2be37c9529f2544a920eb72b8c51e0c7b0d84440ab67eec87',
    'icons/mount.svg': '80c954cc51cc27baa3ccef0125852b4c9d677f4908fdac7d097ec7fa6922dd4a',
    'icons/psyche.svg': '1bbe230727083ea5fba32fd9544d1959c950ec1f1282c8fe4ce55bbf4b53a01e',
    'icons/soulpoints.svg': '05311d11d00dac8f7bbed7d2ae21e4018738f33c0f7208b67c2467158ca64d40',
    'icons/spirit.svg': '49a33aa3757f9093e8471bbc2171c4ac2bdbc2c258987ebe384b2d7dd1b55cf3',
    'icons/spirits.svg': 'f149f22778c999abf8c8d21b5c17123599de42cb2cfd7a47d1929f651c49140e',
    'icons/torments.svg': '5c987dd7745f9d34077adb2baaa01bc3f2d36daa72f859f8df27a7084b7e1653',
    'icons/turns.svg': '261ba7b4b15f476a47bb7f28b1f89900ae42328b456b40daa9cf7e4e0c83fc13',
    'icons/weapon.svg': 'c5535706a49bf59fd0be6f29f4d634c9d91ee918fb791adca490676f034eeadc',
}
# Batch 6's foe portraits (Jim, approved 2026-12-22; maintenance task 45): 313 SVGs, too many to list here. Their
# checksums are assets/portraits/SHA256SUMS, itself pinned here with the kit, the list of what each one is;
# tests/tooling/test_portraits.py checks the files against both.
PORTRAIT_KIT = {
    'portraits/SHA256SUMS': '23097b1bc04438c13b6376fc39cf8543e96bc8556ea17ed95cc661bce445a21e',
    'portraits/creature/kit.json': 'a9055f530a98a749c4ffd0fb39b6fda0669270e2f21d6f85bfc7cc6dbff79b7c',
}
SVG_NAMESPACE = 'http://www.w3.org/2000/svg'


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
        self.assertEqual(18, sum(1 for name in CHECKSUMS if name.startswith('icons/')))
        for name, expected in {**CHECKSUMS, **sums}.items():
            self.assertEqual(expected, hashlib.sha256((ASSETS / name).read_bytes()).hexdigest(), name)
        # The README's table is the same list, with the kit and its checksums beside it.
        readme = (ASSETS / 'README.md').read_text()
        self.assertEqual(CHECKSUMS, dict(re.findall(r'^\| `([a-z/]+\.svg)` \| `([0-9a-f]{64})` \|', readme, re.M)))
        self.assertEqual(PORTRAIT_KIT, dict(re.findall(r'^\| `(portraits/(?:SHA256SUMS|creature/kit\.json))` \| `([0-9a-f]{64})` \|', readme, re.M)))

    def test_every_icon_the_code_names_exists(self):
        # Phase 5 task 13: the names in Art::ICONS, and every label the panel and the phone header pass to
        # resurrection_icon_html() as a literal, lowercased, are files in assets/icons/; every file there is named.
        art = (ROOT / 'src' / 'Ui' / 'Art.php').read_text()
        block = re.search(r'public const array ICONS = \[(.*?)\];', art, re.S)
        self.assertIsNotNone(block)
        names = re.findall(r"'([a-z]+)'", block.group(1))
        self.assertEqual(18, len(names))
        self.assertEqual(len(names), len(set(names)))
        files = sorted(p.stem for p in (ASSETS / 'icons').glob('*.svg'))
        self.assertEqual(sorted(names), files)
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text()
        literal = re.findall(r'resurrection_icon_html\("([^"$]+)"\)', pageparts)
        self.assertEqual(['Experience', 'Buffs'], sorted(set(literal), key=literal.index))
        # The labels the panel and the phone header build their rows from: each names an icon.
        labels = re.findall(r'array\("(?:Vital|Personal) Info", "([A-Za-z]+)"', pageparts)
        labels += re.findall(r'array\("(?:Weapon|Armor|Creature)", "([A-Za-z]+)"', pageparts)
        labels += re.findall(r'\$label = "([A-Za-z]+)";', pageparts)
        labels += re.findall(r'array\("(?:health|soul|experience)", "([A-Za-z]+)", translate_inline', pageparts)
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
        # The scope: the folders listed as covered, before "nothing else", are exactly these four (assets/brand/ since
        # Phase 6 task 17, the icon's source), and the files exactly the game's four icon files.
        scope, _, excluded = license_text.partition('nothing else')
        self.assertEqual(['assets/brand/', 'assets/icons/', 'assets/portraits/', 'assets/scenes/'],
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
            for folder in ('scenes/', 'portraits/', 'icons/', 'brand/', *ICON_FILES):
                self.assertIn(folder, text, name)


if __name__ == '__main__':
    unittest.main()
