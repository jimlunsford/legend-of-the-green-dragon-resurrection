"""The foe and race portraits and their list, kit.json (Phase 5 task 14; redrawn in maintenance task 45).

Batch 6 (Jim, approved 2026-12-22): 318 portraits, each drawn on its own: the five races, one per seeded creature (by
creatureid) and seeded training master (by masterid), the Green Dragon's, and one fallback per creature type plus
unknown. This checks that

- every foe portrait is the file assets/portraits/SHA256SUMS lists, and the kit and SHA256SUMS are the ones supplied
  (tests/tooling/test_art.py pins both, and the races, and checks the files are plain drawings in the art palette,
  under 40 KB);
- the kit holds exactly the creatures and masters a fresh install seeds, read from
  lib/installer/installer_sqlstatements.php, each with its file and only its name, level and weapon;
- each drawing's title is its name, and no two of the 318 portraits are the same drawing;
- the fallbacks are exactly the creature types src/Ui/Art.php knows.

Static: runs wherever the suite runs, with or without a supported PHP (Baseline integrity too).
"""
import collections
import hashlib
import html
import json
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
ASSETS = ROOT / 'assets'
KIT = ASSETS / 'portraits' / 'creature' / 'kit.json'
SUMS = ASSETS / 'portraits' / 'SHA256SUMS'
INSTALLER = ROOT / 'lib' / 'installer' / 'installer_sqlstatements.php'
ART = ROOT / 'src' / 'Ui' / 'Art.php'
# A race portrait's title, by its file.
RACE_TITLES = {'human': 'Human', 'elf': 'Elf', 'dwarf': 'Dwarf', 'troll': 'Troll', 'unknown': 'Unknown traveller'}

# The seeds as the installer's statements write them: "INSERT INTO creatures (fields) VALUES (id, 'name', level,
# 'weapon', ..." (SQL quoting, '' for '), and "INSERT|REPLACE INTO masters VALUES (id,'name',level,'weapon', ..." (PHP
# quoting, \\' for ').
CREATURE_ROW = re.compile(r'''"INSERT INTO " \. db_prefix\("creatures"\) \. " \$creaturefields(?:111)? VALUES \((\d+), '((?:[^']|'')*)', (\d+), '((?:[^']|'')*)',''')
MASTER_ROW = re.compile(r'''"(?:INSERT|REPLACE) INTO " \. db_prefix\("masters"\) \. " VALUES \((\d+),'((?:[^'\\]|\\.)*)',(\d+),'((?:[^'\\]|\\.)*)',''')


def sums():
    """SHA256SUMS as {path under assets/: checksum}."""
    found = {}
    for line in SUMS.read_text().splitlines():
        match = re.fullmatch(r'([0-9a-f]{64})  \./(portraits/[a-z0-9/-]+\.svg)', line)
        if match is None:
            raise AssertionError('Not a SHA256SUMS line: ' + line)
        found[match.group(2)] = match.group(1)
    return found


def seeds():
    """The seeded creatures and masters: {id: (name, level, weapon)} each. Any statement that renames or removes a
    creature or master after it is seeded fails the test instead, so the list is never read wrong."""
    text = INSTALLER.read_text(encoding='utf-8')
    creatures, masters = {}, {}
    for creatureid, name, level, weapon in CREATURE_ROW.findall(text):
        creatures[creatureid] = (name.replace("''", "'"), int(level), weapon.replace("''", "'"))
    for masterid, name, level, weapon in MASTER_ROW.findall(text):
        row = (re.sub(r"\\(.)", r'\1', name), int(level), re.sub(r"\\(.)", r'\1', weapon))
        if masters.get(masterid, row) != row:
            raise AssertionError('Master %s is seeded twice, differently' % masterid)
        masters[masterid] = row
    other = [line for line in text.splitlines() if re.search(r'db_prefix\("(?:creatures|masters)"\)', line)
             and not CREATURE_ROW.search(line) and not MASTER_ROW.search(line)]
    # What else touches the two tables changes no id, name, level or weapon.
    allowed = ['"1|UPDATE " . db_prefix("creatures") . " SET forest=1",',
               '"1|UPDATE " . db_prefix("creatures") . " SET graveyard=1 where location=1",',
               '"ALTER TABLE " . db_prefix("creatures"). " DROP oldcreatureexp;",',
               '''"UPDATE " . db_prefix("masters") . " SET creaturewin='Learn to adapt your style, and you shall prevail.' WHERE creaturename='Sensei Noetha'",''']
    if sorted(line.strip() for line in other) != sorted(allowed):
        raise AssertionError('Another statement touches the creatures or masters: %r' % other)
    return creatures, masters


def same_name(seeded, drawn):
    """The kit's name for a seed: the same, but where the installer's text holds U+FFFD (1.1.2's file has a broken
    byte in "Un�lith", master 5, as the historical tag does) any one character there."""
    pattern = ''.join('.' if c == '�' else re.escape(c) for c in seeded)
    return re.fullmatch(pattern, drawn) is not None


# The one creature whose name has changed since its portrait was drawn, and what the kit and the portrait still say (maintenance
# task 89 put the space after his comma, and changed no art).
RENAMED = {'221': ('Vampirus, the Bat God', 'Vampirus,the Bat God')}


class PortraitKitTests(unittest.TestCase):

    @classmethod
    def setUpClass(cls):
        cls.kit = json.loads(KIT.read_text(encoding='utf-8'))
        cls.sums = sums()

    def path(self, group, key):
        return self.kit['paths'][group].format(key=key)

    def test_every_portrait_matches_sha256sums(self):
        on_disk = sorted(str(p.relative_to(ASSETS)) for folder in ('creature', 'master')
                         for p in (ASSETS / 'portraits' / folder).rglob('*.svg'))
        self.assertEqual(313, len(on_disk))
        self.assertEqual(sorted(self.sums), on_disk)
        for name, expected in self.sums.items():
            self.assertEqual(expected, hashlib.sha256((ASSETS / name).read_bytes()).hexdigest(), name)
        # Besides the SVGs, the portrait folders hold only the kit; SHA256SUMS sits beside them.
        other = sorted(str(p.relative_to(ASSETS)) for p in (ASSETS / 'portraits').rglob('*')
                       if p.is_file() and p.suffix != '.svg')
        self.assertEqual(['portraits/SHA256SUMS', 'portraits/creature/kit.json'], other)

    def test_the_kit_holds_exactly_the_seeded_creatures_and_masters(self):
        creatures, masters = seeds()
        self.assertEqual(288, len(creatures))
        self.assertEqual(14, len(masters))
        self.assertEqual(['about', 'paths', 'creature', 'master', 'fallback', 'special'], list(self.kit))
        self.assertEqual(sorted(creatures, key=int), sorted(self.kit['creature'], key=int))
        for creatureid, (name, level, weapon) in creatures.items():
            entry = self.kit['creature'][creatureid]
            now, drawn = RENAMED.get(creatureid, (name, name))
            self.assertEqual((name, drawn, level, weapon), (now, entry['name'], entry['level'], entry['weapon']), creatureid)
        self.assertEqual(sorted(masters, key=int), sorted(self.kit['master'], key=int))
        for masterid, (name, level, weapon) in masters.items():
            entry = self.kit['master'][masterid]
            self.assertTrue(same_name(name, entry['name']), (masterid, name, entry['name']))
            self.assertEqual((level, weapon), (entry['level'], entry['weapon']), masterid)
        self.assertEqual(['green-dragon'], list(self.kit['special']))
        # Each entry holds what the game reads and no more.
        for group, keys in (('creature', ['level', 'name', 'weapon']), ('master', ['level', 'name', 'weapon']),
                            ('fallback', ['name']), ('special', ['name'])):
            for key, entry in self.kit[group].items():
                self.assertEqual(keys, sorted(entry), group + ' ' + key)
        # Each entry has its file and each file its entry.
        drawn = sorted(self.path(group, key) for group in ('creature', 'master', 'fallback', 'special') for key in self.kit[group])
        self.assertEqual(sorted(self.sums), drawn)

    def test_the_seed_reader_finds_what_it_must(self):
        self.assertTrue(same_name('Un�lith', 'Unélith'))
        self.assertFalse(same_name('Un�lith', 'Unlith'))
        self.assertFalse(same_name('Fie', 'Fie2'))
        row = '''"INSERT INTO " . db_prefix("creatures") . " $creaturefields VALUES (19, 'Someone''s Grandfather', 3, 'Stories that go nowhere', 'x', '', 1)",'''
        self.assertEqual([('19', "Someone''s Grandfather", '3', 'Stories that go nowhere')], CREATURE_ROW.findall(row))
        row = '''"INSERT INTO " . db_prefix("masters") . " VALUES (6,'Adwares',6,'Dwarven Battle Axe','Ach!  Y\\\\' do',NULL,NULL,66,12,12)",'''
        self.assertEqual([('6', 'Adwares', '6', 'Dwarven Battle Axe')], MASTER_ROW.findall(row))

    def test_no_two_portraits_are_the_same_drawing(self):
        races = sorted(str(p.relative_to(ASSETS)) for p in (ASSETS / 'portraits' / 'race').glob('*.svg'))
        by_sum = collections.defaultdict(list)
        for name in sorted(self.sums) + races:
            by_sum[hashlib.sha256((ASSETS / name).read_bytes()).hexdigest()].append(name)
        self.assertEqual(318, sum(len(names) for names in by_sum.values()))
        self.assertEqual([], [names for names in by_sum.values() if len(names) > 1])

    def test_each_drawings_title_is_its_name(self):
        expected = {self.path(group, key): entry['name']
                    for group in ('creature', 'master', 'fallback', 'special') for key, entry in self.kit[group].items()}
        self.assertEqual(313, len(expected))
        expected.update({'portraits/race/%s.svg' % race: title for race, title in RACE_TITLES.items()})
        wrong = []
        for name, title in expected.items():
            found = [html.unescape(t) for t in re.findall(r'<title>([^<]*)</title>', (ASSETS / name).read_text(encoding='utf-8'))]
            if found != [title]:
                wrong.append((name, title, found))
        self.assertEqual([], wrong)

    def test_the_fallbacks_are_the_creature_types_the_code_knows(self):
        art = ART.read_text()
        block = re.search(r'public const array CREATURE_TYPES = \[(.*?)\];', art, re.S)
        self.assertIsNotNone(block)
        types = re.findall(r"'([a-z]+)'", block.group(1))
        self.assertIn('self::UNKNOWN', block.group(1))
        types.append('unknown')
        self.assertEqual(10, len(types))
        self.assertEqual(sorted(types), sorted(self.kit['fallback']))
        self.assertEqual(sorted(types), sorted(p.stem for p in (ASSETS / 'portraits' / 'creature' / 'fallback').glob('*.svg')))
        self.assertIn("public const string GREEN_DRAGON = 'green-dragon';", art)


if __name__ == '__main__':
    unittest.main()
