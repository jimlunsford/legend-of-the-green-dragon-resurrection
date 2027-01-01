"""The editors for creatures, masters, weapons and armor over HTTP, as a staff member uses them (maintenance task 80;
docs/UI-DESIGN-SPEC.md, "The editors' pages" and the sections after it).

- The lists, their finds and what a level or a set without anything says.
- One of them: its page, and a save that writes the boxes that hold something else than what is stored, and nothing more: every creature,
  master, weapon and piece of armor the game ships is opened and saved as it is, and its row is the same in every column.
- Every refusal: what was typed is kept, or the small page with the way back; a thing that somebody else changed meanwhile.
- The way a creature fights: who may set it, and that no creature with a way of its own gets to the graveyard.
- What the forest, the graveyard, the yard and the two shops show of what was saved.
- Which staff may open and press what, on the pages and past them.

The fixtures are test_modules_and_mail_http.py's: its server on a symlinked copy of the tree, its staff members and its pinned clock. The four
tables are compared with what they were when a test ends, and put back. A module of this file's stands for a host's: it names a portrait's type
and declares settings for creatures.
"""
import html
import json
import os
import re
import tempfile
import threading
import unittest
import urllib.parse
from concurrent.futures import ThreadPoolExecutor
from html.parser import HTMLParser
from pathlib import Path

import test_modules_and_mail_http as staff
import test_staff_shell_http as shell
from loopback_server import start_php_server
from test_account_mail_http import text
from test_anonymous_sessions_http import Forms

ROOT = staff.ROOT
STAFF, OTHER = staff.STAFF, staff.OTHER
KEEPER, SMITH, SCRIPTS, ARMS, HERO = 'WorldKeeper', 'WorldSmith', 'WorldScripts', 'WorldArms', 'WorldHero'
TABLES = {'creatures': 'creatureid', 'masters': 'creatureid', 'weapons': 'weaponid', 'armor': 'armorid'}
SCRIPT = {'creatures': 'creatures.php', 'masters': 'masters.php', 'weapons': 'weaponeditor.php', 'armor': 'armoreditor.php'}
NAMES = {'creatures': 'creaturename', 'masters': 'creaturename', 'weapons': 'weaponname', 'armor': 'armorname'}
WAYS = {'creatures': 'Back to Creatures', 'masters': 'Back to Masters', 'weapons': 'Back to Weapons', 'armor': 'Back to Armor'}
NUMBERS = ['creaturehealth', 'creatureattack', 'creaturedefense', 'creatureexp', 'creaturegold']
# What lib/creatures.php gives a level (1.1.2's): read by hand from its formulas, so that a change of the file would be seen here.
LEVELS = {1: [10, 1, 1, 14, 36], 2: [21, 3, 3, 24, 97], 5: [53, 9, 7, 55, 199], 9: [94, 17, 13, 101, 336], 14: [145, 27, 20, 172, 499], 17: [178, 33, 24, 0, 0]}
PRICES = [48, 225, 585, 990, 1575, 2250, 2790, 3420, 4230, 5040, 5850, 6840, 8010, 9000, 10350]
BANDIT, LONELINESS, SPIDER, NOBODY = 320, 134, 234, 135
STEALS = "Once in a fight it may take a fifth of the player's gold, when that's more than 200. In the forest only."
HELD = 'A creature that fights this way can\'t live in the graveyard. Choose "The forest" or "Nowhere", or the usual way under "How it fights".'
HELD_FIGHTS = 'In the graveyard a creature can only fight the usual way. Choose that, or "The forest" or "Nowhere" under "Lives in".'
HELD_ALONE = 'A creature that fights the way this one does can\'t live in the graveyard. Choose "The forest" or "Nowhere".'
LOOK, NOTHING = 'Nothing was saved. Look at:', 'Nothing was changed.'
MEANWHILE = "Somebody else changed this since you opened it. Nothing was saved. What's stored now stands beside each box that differs. Save again to put yours in its place:"
SAME = "Somebody else changed this since you opened it. Nothing was saved. What you typed is what's stored now."
EXPIRED, TAKEN, BUTTONS = staff.EXPIRED, staff.TAKEN, staff.BUTTONS
GONE, ADDRESS, WRONG = "That isn't here any more. Nothing was changed.", "That isn't an address this page has. Nothing was changed.", 'Something went wrong. Nothing was changed. The PHP error log says why.'
LONG = 'W' * 120
MARKUP = '<b onclick="x">`$Red`0 & "blue"</b>'
FIXTURE = 'resurrectionworldfixture'
CODE = """<?php
function NAME_getmoduleinfo(){return ['name'=>'`$World`0 <i>Fixture</i>','version'=>'1','author'=>'Tests','category'=>'Tests','prefs-creatures'=>['World Fixture,title','taste'=>'How it tastes,string,40|salty']];}
function NAME_dohook($hook,$args){
	if ($hook==='everyhit' && ($dice=(int)getsetting('fixture_dice', 0))>0) mt_srand($dice);
	// The player's double has no number.
	if ($hook==='creatureportrait' && isset($args['creature']['creatureid'])) { savesetting('fixture_portrait', $args['fight'] . ' ' . $args['creature']['creatureid']); $args['type'] = 'undead'; }
	return $args;
}
"""
ROW = re.compile(r"<li class='rz-srow rz-srow-in'>(.*?)</li>(?=<li class='rz-srow|</ul>)", re.S)
FIELD = re.compile(r"<div class='rz-sfield(?P<marks>[^']*)'><div class='rz-sfield-name'><label for='(?P<id>[^']*)'>(?P<label>[^<]*)</label>(?:<span class='rz-form-help' id='[^']*-help'>(?P<help>[^<]*)</span>)?"
                   r"(?:<span class='rz-form-help rz-swhy' id='[^']*-why'>(?P<why>[^<]*)</span>)?</div><div class='rz-sfield-set'>(?P<control>.*?)(?:<p class='rz-set-refused' id='[^']*-wrong'>(?P<wrong>[^<]*)</p>)?</div></div>", re.S)
KINDS = re.compile(r"<fieldset class='rz-kinds(?P<bad> rz-badfield)?'(?: aria-describedby='(?P<told>[^']*)')?><legend>(?P<legend>[^<]*)</legend>(?:<p class='rz-form-help rz-swhy' id='fights-why'>(?P<why>[^<]*)</p>)?(?P<cards>.*?)"
                   r"(?:<p class='rz-set-refused' id='fights-wrong'>(?P<wrong>[^<]*)</p>)?</fieldset>", re.S)
REFUSED = re.compile(r"<p class='rz-form-refused rz-srefused' role='alert'>(.*?)</p>", re.S)
WHO = re.compile(r"<div class='rz-from rz-swho'><img class=\"rz-sfoe\" src=\"([^\"?]*)[^\"]*\" alt=\"\" width=\"\d+\" height=\"\d+\"><p><b>([^<]*)</b><span>([^<]*)</span></p></div>")
CHOICE = re.compile(r'<select name="level" id="rz-find-level">(.*?)</select>', re.S)
LINE = re.compile(r"<p class='rz-snote rz-snote-links'>(.*?)</p>", re.S)


class Inline(HTMLParser):
    """Every script, style and event attribute that stands in the page itself: read as a browser reads it, so that a name that spells one is text."""

    def __init__(self, body):
        super().__init__()
        self.found = []
        self.feed(body)

    def handle_starttag(self, tag, attrs):
        given = dict(attrs)
        self.found += [(tag, name) for name, value in attrs if name == 'style' or name.startswith('on') or (value or '').strip().lower().startswith('javascript:')]
        if tag == 'style' or (tag == 'script' and 'src' not in given):
            self.found.append((tag, ''))


def u(value):
    return html.unescape(value or '')


def main(body):
    return staff.CONTENT.search(body)[1]


def title(body):
    return u(staff.TITLE.search(body)[1])


def way(body):
    """The way out beside the title: (address, words)."""
    found = staff.WAY.search(body)
    return u(found[1]), u(found[2])


def done(body):
    """The one line on what was done; None for a page without one."""
    found = [u(line) for line in staff.DONE.findall(body)]
    assert len(found) < 2, found
    return found[0] if found else None


def listed(body):
    """A list's rows: name, the line, the address, the picture's file, "Edit"'s address, and "More"'s [(words, address)]."""
    found = []
    for inner in ROW.findall(main(body)):
        words = re.search(r"<a class='rz-srow-text' href=\"([^\"]*)\"><b>([^<]*)</b><small>([^<]*)</small></a>", inner)
        picture = re.search(r'\A<img src="([^"?]*)[^"]*" alt="" width="\d+" height="\d+" loading="lazy">', inner)
        edit = re.search(r"<div class='rz-srow-acts'><a class=\"button\" href=\"([^\"]*)\" aria-label=\"Edit: ([^\"]*)\">Edit</a>", inner)
        more = re.search(r"<details class='rz-smore'><summary class='button' aria-label=\"More: ([^\"]*)\">More</summary><div>(.*)</div></details></div>\Z", inner, re.S)
        assert {u(words[2])} == {u(edit[2]), u(more[1])}, inner
        found.append({'name': u(words[2]), 'line': u(words[3]), 'at': u(words[1]), 'picture': u(picture[1]) if picture else '', 'edit': u(edit[1]),
                      'more': [(label, u(address)) for address, label in re.findall(r'<(?:a class="button"|form method="POST") (?:href|action)="([^"]*)"[^>]*>(?:.*?<button [^>]*>)??([A-Z][a-z]+)</', more[2], re.S)]})
    assert len(found) == main(body).count("<li class='rz-srow"), 'a row the pattern does not read'
    return found


def boxes(body):
    """The form's boxes by their id: label, help, why and wrong. Each is tied to its label, its help and what is said of it."""
    found = {}
    for field in FIELD.finditer(main(body)):
        name = field['id']
        tag = re.search(r"<(?:input|select|textarea)[^>]* id='" + name + "'[^>]*>", field['control'])[0]
        said = [name + part for part, there in (('-help', field['help']), ('-why', field['why']), ('-wrong', field['wrong'])) if there]
        assert (re.search(r"aria-describedby='([^']*)'", tag) or ['', ''])[1] == ' '.join(said), tag
        assert ("aria-invalid='true'" in tag) == bool(field['wrong']) == (' rz-badfield' in field['marks']), tag
        assert (' rz-schanged' in field['marks']) == bool(field['why']), name
        found[name] = {'label': u(field['label']), 'help': u(field['help']), 'why': u(field['why']), 'wrong': u(field['wrong']), 'tag': tag}
    assert len(found) == main(body).count("<div class='rz-sfield-name'>"), 'a line the pattern does not read'
    kinds = KINDS.search(main(body))
    if kinds:
        assert (kinds['told'] or '') == ' '.join(part for part, there in (('fights-why', kinds['why']), ('fights-wrong', kinds['wrong'])) if there)
        assert bool(kinds['bad']) == bool(kinds['wrong'])
        found['creature-fights'] = {'label': u(kinds['legend']), 'help': '', 'why': u(kinds['why']), 'wrong': u(kinds['wrong']),
                                    'cards': [(value, u(words), u(line)) for value, words, line in re.findall(r"value='([a-z]+)'(?: checked)?><span><b>([^<]*)</b><small>([^<]*)</small>", kinds['cards'])]}
    return found


def options(body, control):
    """A choice's options in a form: [(value, words, chosen)]."""
    inner = re.search(r"<select [^>]*id='" + control + r"'[^>]*>(.*?)</select>", body, re.S)[1]
    return [(u(value), u(words), bool(chosen)) for value, chosen, words in re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', inner)]


def refusal(body):
    """The line over a refused form: (its words, [(box, the id it leads to)])."""
    found = REFUSED.search(main(body))
    return ' '.join(text(re.sub(r'<a .*', '', found[1], flags=re.S)).split()), [(u(name), u(to)) for to, name in re.findall(r'<a href="#([^"]*)"><span>([^<]*)</span>', found[1])]


class WorldEditorsHttpTests(staff.StaffPages, unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.extra = None
        super().setUpClass()
        try:
            flags = cls.flags
            for login, held in ((KEEPER, flags['SU_EDIT_CREATURES']), (SCRIPTS, flags['SU_EDIT_CREATURES'] | flags['SU_RAW_SQL']), (SMITH, flags['SU_EDIT_EQUIPMENT']), (ARMS, flags['SU_EDIT_EQUIPMENT']), (HERO, 0)):
                cls.accounts[login] = cls.make_account(login, held, race='Human', specialty='MP', location='Degolburg')
            extra = ROOT / 'modules' / (FIXTURE + '.php')
            with extra.open('x') as out:
                out.write(CODE.replace('NAME', FIXTURE))
            cls.extra = extra
            cls.query("INSERT INTO modules (modulename,formalname,moduleauthor,category,description,filename,installdate,installedby,filemoddate,infokeys,active,version)"
                      " VALUES (?,'`$World`0 <i>Fixture</i>','Tests','Tests','',?,NOW(),'Tests',NOW(),'|name|',0,'1')", [FIXTURE, FIXTURE + '.php'])
            for hook in ('creatureportrait', 'everyhit'):
                cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,50,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
            cls.shipped = {table: cls.table(table) for table in TABLES}
            cls.lock = threading.Lock()
        except BaseException:
            cls.tearDownClass()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.extra is not None and cls.extra.exists():
                cls.extra.unlink()
            if cls.db is not None and cls.db.poll() is None:
                for table in ('module_hooks', 'module_objprefs', 'modules'):
                    cls.query(f'DELETE FROM {table} WHERE modulename=?', [FIXTURE])
                cls.query("DELETE FROM settings WHERE setting IN ('fixture_portrait','fixture_dice')")
        finally:
            super().cleanup()

    @classmethod
    def table(cls, table):
        """A table's rows by their ID, every column."""
        return {int(row[TABLES[table]]): row for row in cls.query(f'SELECT * FROM {table} ORDER BY {TABLES[table]}')}

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.expected_errors = 0

    def tearDown(self):
        try:
            for table, was in self.shipped.items():
                now = self.table(table)
                if now == was:
                    continue
                for ident in [i for i, row in now.items() if was.get(i) != row]:
                    self.query(f'DELETE FROM {table} WHERE {TABLES[table]}=?', [ident])
                for ident in [i for i, row in was.items() if now.get(i) != row]:
                    row = was[ident]
                    self.query(f"INSERT INTO {table} ({','.join(row)}) VALUES ({','.join('?' * len(row))})", list(row.values()))
            # The fixture says it has settings for creatures only while a test is about them (maintenance task 94): since then they are boxes
            # of every creature's page.
            self.query("UPDATE modules SET active=0,infokeys='|name|' WHERE modulename=?", [FIXTURE])
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.startswith('[')]
            self.assertEqual(self.expected_errors, len(lines), lines[:5])

    # The way through ------------------------------------------------------------------------------------------------

    def at(self, browser, address, status=200):
        """An address typed in the address bar: the page, whole and without a script or a style of its own."""
        with self.lock:
            self.allow(address, browser.login)
        hops = self.follow(browser, address)
        self.assertEqual(status, hops[-1][1], address + ' ' + text(hops[-1][3])[:400])
        self.whole(hops[-1][3])
        return hops[-1][3]

    def whole(self, body):
        """No inline script or style, the credits and the attribution line, and every address the page prints allowed after it."""
        self.assertEqual([], Inline(body).found)
        for words in ('Eric Stevens', 'JT Traub', 'Creative Commons License', 'Resurrection: Copyright (c) 2026', 'https://jimlunsford.com', 'https://phoenix233.com'):
            self.assertIn(words, body)

    def edit(self, table, ident, browser):
        """A thing's page by its own address."""
        row = self.shipped[table].get(ident) or self.table(table)[ident]
        address = {'creatures': f'creatures.php?op=edit&creatureid={ident}', 'masters': f'masters.php?op=edit&id={ident}'}.get(table) or f"{SCRIPT[table]}?op=edit&id={ident}&level={row['level']}"
        return self.at(browser, address)

    def sent(self, body, part='op=save'):
        """What a browser sends with the form at the address `part`, or the one that has it: (address, fields). It drops the new line a text box begins with."""
        forms = Forms()
        forms.feed(body)
        [(action, fields)] = [(action, fields) for action, fields in forms.forms if action == part] or [(action, fields) for action, fields in forms.forms if part in action]
        areas = set(re.findall(r"<textarea name='([^']*)'", body))
        return action, {name: value.removeprefix('\n') if name in areas else value for name, value in fields}

    def save(self, browser, body, drop=(), **typed):
        """The form with these boxes changed, sent: every hop."""
        address, fields = self.sent(body)
        # Of cards none of which is chosen a browser sends nothing.
        self.assertLessEqual(set(typed) - set(fields), {'fights'} if "name='fights'" in body else set())
        fields.update(typed)
        for name in drop:
            del fields[name]
        return self.follow(browser, address, fields)

    def saved(self, hops, said, lands):
        """A save that was done: a 303 to the list, with its one line on it, and none when it is read again."""
        self.assertEqual([303, 200], [hop[1] for hop in hops], text(hops[-1][3])[:600])
        self.assertEqual((lands, said), (hops[-1][0], done(hops[-1][3])))
        self.whole(hops[-1][3])
        return hops[-1][3]

    def small(self, hops, status, said, table, at=None, plain=False):
        """A refusal on the small page, with one way on: back to the list."""
        path, got, headers, body = hops[-1]
        self.assertEqual((status, 1), (got, len(hops)), text(body)[:500])
        self.assertEqual('no-store', headers['Cache-Control'])
        heading, message, address, label = staff.SMALL.search(body).groups()
        self.assertEqual(('Not Now', said, WAYS[table]), (u(heading), ' '.join(text(message).split()), ' '.join(text(re.sub(r'<svg.*?</svg>', '', label, flags=re.S)).split()).split('  ')[0]))
        self.assertEqual(at if at is not None else SCRIPT[table], re.sub(r'[?&]c=[0-9-]+\Z', '', u(address)))
        self.whole(body)
        return body

    def refused(self, hops, wrong, names):
        """A refused save: 400, the page again, the line at the top with a link to each box, and why beside each."""
        self.assertEqual([400], [hop[1] for hop in hops], text(hops[-1][3])[:600])
        body = hops[-1][3]
        self.assertEqual('no-store', hops[-1][2]['Cache-Control'])
        there = boxes(body)
        self.assertEqual(wrong, {name: box['wrong'] for name, box in there.items() if box['wrong']})
        ids = {name: 'creature-fights-usual' if name == 'creature-fights' else name for name in wrong}
        self.assertEqual((LOOK, [(there[name]['label'], ids[name]) for name in wrong]), refusal(body))
        for name in ids.values():
            self.assertRegex(body, rf"id='{name}'")
        self.assertIsNone(done(body))
        self.assertEqual(names, title(body))
        self.whole(body)
        return body

    def only(self, table, ident, **columns):
        """Of the whole table nothing is another than it was shipped but these columns of this row."""
        now = self.table(table)
        expected = dict(self.shipped[table])
        expected[ident] = {**expected[ident], **{name: value for name, value in columns.items()}}
        self.assertEqual({i: r for i, r in expected.items() if now.get(i) != r}, {i: r for i, r in now.items() if expected.get(i) != r})

    def added(self, table):
        """The one row the table has gained."""
        now = self.table(table)
        [ident] = [i for i in now if i not in self.shipped[table]]
        self.assertEqual(self.shipped[table], {i: r for i, r in now.items() if i != ident})
        return now[ident]

    # The four tables as they are shipped ----------------------------------------------------------------------------

    def test_every_shipped_thing_opens_and_an_unchanged_save_writes_nothing(self):
        """Each creature, master, weapon and piece of armor: its page, titled by its name, every box with what is stored, and "Save" with nothing
        changed: a 303, no entry in a log, and afterwards the four tables the same in every row and column."""
        work = [(table, ident) for table in TABLES for ident in self.shipped[table]]
        self.assertEqual(288 + 14 + 195 + 195, len(work))
        staffs = [STAFF, OTHER]
        browsers = {login: self.sign_in(login) for login in staffs}
        wrong = []

        def through(login):
            for table, ident in work[staffs.index(login)::len(staffs)]:
                row = self.shipped[table][ident]
                body = self.edit(table, ident, browsers[login])
                name, level = str(row[NAMES[table]]), row.get('level', row.get('creaturelevel'))
                address, fields = self.sent(body)
                shows = {'creatures': lambda: {'creatureid': ident, 'creaturename': name, 'creatureweapon': row['creatureweapon'], 'creaturelevel': level, 'creaturelose': row['creaturelose'], 'creaturewin': row['creaturewin'] or '',
                                               'lives': {(1, 0): 'forest', (1, 1): 'both'}[int(row['forest']), int(row['graveyard'])], 'fights': 'steals' if ident == BANDIT else 'usual'},
                         'masters': lambda: {'name': name, 'level': level, 'weapon': row['creatureweapon'], 'lose': row['creaturelose'], 'win': row['creaturewin']}}.get(
                             table, lambda: {TABLES[table]: ident, NAMES[table]: name, 'level': level, 'damage' if table == 'weapons' else 'defense': row.get('damage', row.get('defense'))})()
                sent = {key: value for key, value in fields.items() if key not in ('csrf_token', 'action_token')}
                status, headers, _ = browsers[login].request(address, fields)
                if (title(body), sent, status) != (name, {key: str(value) for key, value in shows.items()}, 303):
                    wrong.append((table, ident, title(body), sent, status))
        with ThreadPoolExecutor(len(staffs)) as pool:
            list(pool.map(through, staffs))
        self.assertEqual([], wrong)
        for table in TABLES:
            self.assertEqual(self.shipped[table], self.table(table))
        self.assertEqual(NOTHING, done(self.at(browsers[STAFF], 'masters.php')))

    def test_a_creatures_box_writes_its_own_columns_and_no_number(self):
        """One box changed at a time for Loneliness, who has numbers of his own, the bandit, one of level 5, whose gold is one short of what
        lib/creatures.php gives, one of the graveyard and the one of level 18: that box's column, and no other."""
        browser = self.sign_in()
        grave = next(i for i, row in self.shipped['creatures'].items() if int(row['graveyard']) == 1)
        places = {'forest': (1, 0), 'graveyard': (0, 1), 'both': (1, 1), 'nowhere': (0, 0)}
        for ident in (LONELINESS, BANDIT, 32, grave, NOBODY):
            row = self.shipped['creatures'][ident]
            level, name = row['creaturelevel'], row['creaturename']
            for box, value in (('creaturename', "Zoë's `$Red`0 <i>Thing</i>"), ('creatureweapon', ''), ('creatureweapon', LONG[:50]), ('creaturelose', 'é' * 120), ('creaturewin', 'You "lose" 100%.')):
                with self.subTest(creature=ident, box=box):
                    self.saved(self.save(browser, self.edit('creatures', ident, browser), **{box: value}), f"Saved: {chr(90) + 'oë' + chr(39) + 's Red <i>Thing</i>' if box == 'creaturename' else name}.", f'creatures.php?level={level}')
                    self.only('creatures', ident, **{box: value})
                    self.query(f'UPDATE creatures SET {box}=? WHERE creatureid=?', [row[box], ident])
            for lives, (forest, graveyard) in places.items():
                if (forest, graveyard) == (int(row['forest']), int(row['graveyard'])) or (ident == BANDIT and graveyard):
                    continue
                with self.subTest(creature=ident, lives=lives):
                    self.saved(self.save(browser, self.edit('creatures', ident, browser), lives=lives), f'Saved: {name}.', f'creatures.php?level={level}')
                    self.only('creatures', ident, forest=type(row['forest'])(forest), graveyard=type(row['forest'])(graveyard))
                    self.query('UPDATE creatures SET forest=?,graveyard=? WHERE creatureid=?', [row['forest'], row['graveyard'], ident])
        self.saved(self.save(browser, self.edit('creatures', LONELINESS, browser), fights='steals'), 'Saved: Loneliness.', 'creatures.php?level=17')
        self.only('creatures', LONELINESS, creatureaiscript='bundled:gypsy-bandit')
        self.saved(self.save(browser, self.edit('creatures', LONELINESS, browser), fights='usual'), 'Saved: Loneliness.', 'creatures.php?level=17')
        self.only('creatures', LONELINESS, creatureaiscript='')
        self.query('UPDATE creatures SET creatureaiscript=NULL WHERE creatureid=?', [LONELINESS])
        # Two boxes at once are two columns, and the old script stays as it is stored while the way of fighting does.
        self.saved(self.save(browser, self.edit('creatures', BANDIT, browser), creaturename='Bandit', creatureweapon='Hands'), 'Saved: Bandit.', 'creatures.php?level=14')
        self.only('creatures', BANDIT, creaturename='Bandit', creatureweapon='Hands')

    def test_a_creatures_numbers_go_with_its_level_alone(self):
        """A new level sets the five numbers, as lib/creatures.php gives them; 18 sets none, and what is moved from it gets its new level's."""
        browser = self.sign_in()
        numbers = {name: self.shipped['creatures'][SPIDER][name] for name in NUMBERS}
        kind = type(numbers['creaturegold'])
        for level in (17, 18, 5, 18, 2, 14, 9, 1):
            with self.subTest(level=level):
                if level != 18:
                    numbers = dict(zip(NUMBERS, map(kind, LEVELS[level])))
                body = self.saved(self.save(browser, self.edit('creatures', SPIDER, browser), creaturelevel=str(level)), 'Saved: Big Hairy Spider.', f'creatures.php?level={level}')
                self.assertIn('Big Hairy Spider', [row['name'] for row in listed(body)])
                self.only('creatures', SPIDER, creaturelevel=kind(level), **numbers)
        # Until this task a word changed in Loneliness, who has 1 hit point, gave him 178.
        body = self.edit('creatures', LONELINESS, browser)
        self.assertEqual(('assets/portraits/creature/134.svg', 'Level 17', '1 hit point, 0 attack, 0 defense, 0 experience, 36 gold. Its own numbers. Level 17 has 178, 33 and 24.'), tuple(map(u, WHO.search(main(body)).groups())))
        for ident, line in ((SPIDER, '10 hit points, 1 attack, 1 defense, 14 experience, 36 gold. Set by its level.'), (32, '53 hit points, 9 attack, 7 defense, 55 experience, 198 gold. Its own numbers. Level 5 has 199 gold.'),
                            (NOBODY, '1 hit point, 0 attack, 25 defense, 0 experience, 0 gold. Its own numbers. Level 18 sets none.')):
            self.assertEqual(line, u(WHO.search(main(self.edit('creatures', ident, browser)))[3]))
        for change, line in (('creatureexp=9', 'Level 5 has 55 experience.'), ('creatureexp=9,creaturegold=9', 'Level 5 has 55 experience and 199 gold.'), ('creaturehealth=NULL', 'Level 5 has 53, 9 and 7.')):
            self.query(f'UPDATE creatures SET creatureexp=55,creaturegold=199,{change} WHERE creatureid=33')
            self.assertTrue(u(WHO.search(main(self.edit('creatures', 33, browser)))[3]).endswith('Its own numbers. ' + line), change)

    def test_a_masters_numbers_go_with_the_level_alone(self):
        """A master who moves gets the numbers a new one of that level gets (until this task he kept his, as in 1.1.2); one whose level stays keeps
        his own, whatever they are, and so does one of a level players never train at."""
        browser = self.sign_in()
        kind = type(self.shipped['masters'][1]['creatureattack'])
        for level in (10, 14, 1):
            with self.subTest(level=level):
                self.saved(self.save(browser, self.edit('masters', 1, browser), level=str(level)), 'Saved: Mireraband.', 'masters.php')
                self.only('masters', 1, creaturelevel=kind(level), creaturehealth=kind({1: 12}.get(level, level * 11)), creatureattack=kind(level * 2), creaturedefense=kind(level * 2))
        self.query('UPDATE masters SET creaturehealth=7,creatureattack=99,creaturedefense=0 WHERE creatureid=5')
        own = {'creaturehealth': kind(7), 'creatureattack': kind(99), 'creaturedefense': kind(0)}
        self.assertEqual(('Level 5', '7 hit points, 99 attack, 0 defense'), tuple(map(u, WHO.search(main(self.edit('masters', 5, browser))).groups()[1:])))
        for box, column, value in (('name', 'creaturename', 'Unélith the Wise'), ('weapon', 'creatureweapon', 'A <b>Thought</b>'), ('lose', 'creaturelose', 'Two lines.\nAnd %w.'), ('win', 'creaturewin', '100%')):
            with self.subTest(box=box):
                self.saved(self.save(browser, self.edit('masters', 5, browser), **{box: value.replace('\n', '\r\n')}), f"Saved: {value if box == 'name' else 'Unélith'}.", 'masters.php')
                self.only('masters', 5, **own, **{column: value})
                # Saved again as a browser sends it back, nothing is another.
                self.saved(self.save(browser, self.edit('masters', 5, browser)), NOTHING, 'masters.php')
                self.query(f'UPDATE masters SET {column}=? WHERE creatureid=5', [self.shipped['masters'][5][column]])
        # A line break that 1.1.2's form stored as a browser sent it is no change.
        self.query('UPDATE masters SET creaturelose=? WHERE creatureid=5', ['Two lines.\r\nAnd one.'])
        self.saved(self.save(browser, self.edit('masters', 5, browser)), NOTHING, 'masters.php')
        self.only('masters', 5, **own, creaturelose='Two lines.\r\nAnd one.')
        self.query('UPDATE masters SET creaturelevel=40 WHERE creatureid=14')
        body = self.edit('masters', 14, browser)
        self.assertEqual([('40', '40', True)] + [(str(n), str(n), False) for n in range(1, 15)], options(body, 'master-level'))
        self.saved(self.save(browser, body, weapon='Life Touch'), 'Saved: Yoresh.', 'masters.php')
        self.assertEqual((40, 154, 28, 28, 'Life Touch'), tuple(int(self.table('masters')[14][c]) if c != 'creatureweapon' else self.table('masters')[14][c] for c in ('creaturelevel', 'creaturehealth', 'creatureattack', 'creaturedefense', 'creatureweapon')))

    def test_a_price_goes_with_the_number_and_a_hosts_own_stays(self):
        """Weapons and armor alike: the name alone, the number with its price, and a price or a number of a host's own that stays until another is chosen."""
        browser = self.sign_in()
        for table, stat in (('weapons', 'damage'), ('armor', 'defense')):
            script, name, box = SCRIPT[table], NAMES[table], ('weapon-' if table == 'weapons' else 'armor-') + stat
            ident, row = next((i, r) for i, r in self.shipped[table].items() if int(r['level']) == 3 and int(r[stat]) == 5)
            kind = type(row['value'])
            with self.subTest(table=table):
                body = self.edit(table, ident, browser)
                self.assertEqual([(str(n), f'{n}, {price:,} gold', n == 5) for n, price in enumerate(PRICES, 1)], options(body, box))
                self.saved(self.save(browser, body, **{name: 'Excalibur'}), 'Saved: Excalibur.', f'{script}?level=3')
                self.only(table, ident, **{name: 'Excalibur'})
                for number in (15, 1, 5):
                    self.saved(self.save(browser, self.edit(table, ident, browser), **{stat: str(number)}), 'Saved: Excalibur.', f'{script}?level=3')
                    self.only(table, ident, **{name: 'Excalibur', stat: kind(number), 'value': kind(PRICES[number - 1])})
                self.query(f'UPDATE {table} SET value=2000,{stat}=20 WHERE {TABLES[table]}=?', [ident])
                body = self.edit(table, ident, browser)
                self.assertEqual(('20', '20, 2,000 gold', True), options(body, box)[-1])
                self.assertEqual(16, len(options(body, box)))
                self.assertEqual([f'20 {stat}, 2,000 gold'], [r['line'] for r in listed(self.at(browser, f'{script}?level=3')) if r['name'] == 'Excalibur'])
                self.saved(self.save(browser, self.edit(table, ident, browser), level='4'), 'Saved: Excalibur.', f'{script}?level=4')
                self.only(table, ident, **{name: 'Excalibur', stat: kind(20), 'value': kind(2000), 'level': kind(4)})
                self.query(f'UPDATE {table} SET {stat}=5 WHERE {TABLES[table]}=?', [ident])
                self.assertEqual(('5', '5, 2,000 gold', True), options(self.edit(table, ident, browser), box)[4])
                self.saved(self.save(browser, self.edit(table, ident, browser), **{stat: '6'}), 'Saved: Excalibur.', f'{script}?level=4')
                self.only(table, ident, **{name: 'Excalibur', stat: kind(6), 'value': kind(2250), 'level': kind(4)})

    # Adding, copying and sets ---------------------------------------------------------------------------------------

    def test_a_new_thing_of_each_kind(self):
        """"Add One" beside each list's title; a new thing's page; what is stored when it is saved, and nothing before: the numbers and the price of
        its level or number, and who made a creature."""
        browser = self.sign_in()
        for table, address, heading, fields, row, lands in (
                ('creatures', 'creatures.php?op=add&level=5', 'A New Creature', {'creaturename': 'Marsh Wisp', 'creatureweapon': 'Cold Light', 'creaturewin': 'You sink.', 'lives': 'both'},
                 {'creaturename': 'Marsh Wisp', 'creatureweapon': 'Cold Light', 'creaturelose': '', 'creaturewin': 'You sink.', 'creaturelevel': '5', **dict(zip(NUMBERS, map(str, LEVELS[5]))), 'forest': '1', 'graveyard': '1',
                  'creatureaiscript': None, 'createdby': STAFF}, 'creatures.php?level=5'),
                ('masters', 'masters.php?op=edit&id=0', 'A New Master', {'name': 'Quill', 'level': '7', 'weapon': 'Ink', 'lose': 'Well done, %w.'},
                 {'creaturename': 'Quill', 'creatureweapon': 'Ink', 'creaturelose': 'Well done, %w.', 'creaturewin': '', 'creaturelevel': '7', 'creaturehealth': '77', 'creatureattack': '14', 'creaturedefense': '14',
                  'creaturegold': None, 'creatureexp': None}, 'masters.php'),
                ('weapons', 'weaponeditor.php?op=add&level=3', 'A New Weapon', {'weaponname': 'Ladle', 'damage': '4'}, {'weaponname': 'Ladle', 'damage': '4', 'value': '990', 'level': '3'}, 'weaponeditor.php?level=3'),
                ('armor', 'armoreditor.php?op=add&level=3', 'A New Piece of Armor', {'armorname': 'Apron', 'defense': '1'}, {'armorname': 'Apron', 'defense': '1', 'value': '48', 'level': '3'}, 'armoreditor.php?level=3')):
            with self.subTest(table=table):
                body = self.at(browser, lands)
                self.assertIn(f'<a class="button rz-button-primary rz-titleact" href="{html.escape(address)}">Add One</a>', body)
                self.assertNotIn('This page', text(main(body)))
                self.assertNotIn('<nav class="rz-pagenav', body)
                body = self.at(browser, address)
                self.assertEqual((heading, (lands, title(self.at(browser, lands)))), (title(self.at(browser, address)), way(body)))
                self.assertEqual([], WHO.findall(body))
                self.assertEqual(self.shipped[table], self.table(table))
                name = fields[next(iter(fields))]
                self.saved(self.save(browser, self.at(browser, address), **fields), f'Added: {name}.', lands)
                made = self.added(table)
                self.assertEqual({**row, TABLES[table]: made[TABLES[table]]}, made)
        # The level and the set a new one starts at: the list's, when there can be one there.
        for address, level in (('creatures.php?op=add', '1'), ('creatures.php?op=add&level=17', '17'), ('creatures.php?op=add&level=all', '1'), ('creatures.php?op=add&level=99', '1'), ('creatures.php?op=edit&creatureid=', '1')):
            self.assertEqual(level, self.sent(self.at(browser, address))[1]['creaturelevel'], address)
        # A new creature of level 18 has no numbers, as in 1.1.2; one that steals stores the game's own word for it.
        self.query('DELETE FROM creatures WHERE creaturename=?', ['Marsh Wisp'])
        self.saved(self.save(browser, self.at(browser, 'creatures.php?op=add&level=all'), creaturename='Ghost', creaturelevel='18', fights='steals'), 'Added: Ghost.', 'creatures.php?level=18')
        made = self.added('creatures')
        self.assertEqual([None] * 5 + ['bundled:gypsy-bandit', '1', '0'], [made[name] for name in (*NUMBERS, 'creatureaiscript', 'forest', 'graveyard')])
        self.assertEqual('It has no numbers. Level 18 sets none.', u(WHO.search(main(self.at(browser, f"creatures.php?op=edit&creatureid={made['creatureid']}")))[3]))

    def test_a_new_weapon_starts_at_the_lowest_number_its_set_lacks(self):
        """In a set of fifteen, one without two of them, an empty one."""
        browser = self.sign_in()
        for table, stat in (('weapons', 'damage'), ('armor', 'defense')):
            script = SCRIPT[table]
            self.query(f'DELETE FROM {table} WHERE level=2 AND {stat} IN (4,9)')
            for level, starts in ((2, '4'), (3, '1'), (13, '1')):
                fields = self.sent(self.at(browser, f'{script}?op=add&level={level}'))[1]
                self.assertEqual((starts, str(level)), (fields[stat], fields['level']))

    def test_a_copy(self):
        """"Copy" under "More": a new creature's page with everything filled in from the other, and nothing stored until it is saved, with its own numbers of
        its level and its maker; a way of fighting this staff member can't set isn't copied, and a line says so."""
        browser = self.sign_in()
        row = next(row for row in listed(self.at(browser, 'creatures.php?level=17')) if row['name'] == 'Loneliness')
        address = dict(row['more'])['Copy']
        self.assertEqual(f'creatures.php?op=add&from={LONELINESS}&level=17', address)
        body = self.at(browser, address)
        self.assertEqual(('A New Creature', ('creatures.php?level=17', 'Creatures')), (title(body), way(body)))
        there = self.shipped['creatures'][LONELINESS]
        self.assertEqual({'creatureid': '0', 'creaturename': 'Loneliness', 'creatureweapon': 'Silence', 'creaturelevel': '17', 'lives': 'forest', 'creaturelose': there['creaturelose'], 'creaturewin': there['creaturewin'], 'fights': 'usual'},
                         {k: v for k, v in self.sent(body)[1].items() if k not in ('csrf_token', 'action_token')})
        self.assertEqual(self.shipped['creatures'], self.table('creatures'))
        self.refused(self.save(browser, body, creaturename='', creatureweapon='W' * 51), {'creature-name': 'Give it a name.', 'creature-weapon': 'Too long. It holds 50 letters, and this has 51.'}, 'A New Creature')
        self.saved(self.save(browser, self.at(browser, address), creaturename='Solitude'), 'Added: Solitude.', 'creatures.php?level=17')
        made = self.added('creatures')
        self.assertEqual(['Solitude', STAFF, *map(str, LEVELS[17])], [made[name] for name in ('creaturename', 'createdby', *NUMBERS)])
        note = "Gypsy Bandit steals gold. That isn't copied: how a creature fights is for other staff to set. The copy fights the usual way."
        for login, copied in ((SCRIPTS, True), (KEEPER, False)):
            with self.subTest(staff=login):
                self.query('DELETE FROM creatures WHERE createdby IN (?,?,?)', [STAFF, SCRIPTS, KEEPER])
                browser = self.sign_in(login)
                address = f'creatures.php?op=add&from={BANDIT}&level=14'
                body = self.at(browser, address)
                self.assertEqual(copied, note not in text(body))
                self.assertEqual('steals' if copied else None, self.sent(body)[1].get('fights'))
                if not copied:
                    # The line stays on the page of a refused save.
                    self.assertIn(note, text(self.refused(self.save(browser, body, creaturename=' '), {'creature-name': 'Give it a name.'}, 'A New Creature')))
                    body = self.at(browser, address)
                self.saved(self.save(browser, body, lives='forest'), 'Added: Gypsy Bandit.', 'creatures.php?level=14')
                self.assertEqual(('bundled:gypsy-bandit' if copied else None, login), tuple(self.added('creatures')[name] for name in ('creatureaiscript', 'createdby')))
        self.small(self.open(browser, 'creatures.php?op=add&from=99999&level=14'), 404, GONE, 'creatures', 'creatures.php?level=14')

    def test_a_set_moved_to_a_new_one_and_an_emptied_one(self):
        """The set is a choice: those there are, the next and the one the address names. The first of a new set says that it is all its players are sold,
        and a set without anything says who is sold what."""
        browser = self.sign_in()
        for table, stat, unit in (('weapons', 'damage', 'Weapons'), ('armor', 'defense', 'Armor')):
            script, kind = SCRIPT[table], 'weapon' if table == 'weapons' else 'armor'
            ident = next(i for i, r in self.shipped[table].items() if int(r['level']) == 5 and int(r[stat]) == 3)
            name = self.shipped[table][ident][NAMES[table]]
            shows = [('0', 'No dragon kills', False), ('1', '1 dragon kill', False)] + [(str(n), f'{n} dragon kills', n == 5) for n in range(2, 13)]
            with self.subTest(table=table):
                body = self.at(browser, f'{script}?op=edit&id={ident}&level=5')
                self.assertEqual(shows + [('13', '13 dragon kills (none)', False)], options(body, f'{kind}-level'))
                self.assertEqual(shows + [('13', '13 dragon kills (none)', False), ('40', '40 dragon kills (none)', False)], options(self.at(browser, f'{script}?op=edit&id={ident}&level=40'), f'{kind}-level'))
                self.assertEqual("The shop sells a player one set, the one for the most dragon kills they have reached. So the first of a new set is all that players with that many are sold.", boxes(body)[f'{kind}-level']['help'])
                # To a set that has some, to a new one far off, to one before it, whose players end where the next begins.
                for level, only in (('7', ''), ('40', " It's the only one players with 40 dragon kills or more are sold."), ('20', " It's the only one players with 20 dragon kills or more are sold."),
                                    ('13', " It's the only one players with 13 dragon kills or more are sold.")):
                    self.saved(self.save(browser, self.at(browser, f'{script}?op=edit&id={ident}&level={level}'), level=level), f'Saved: {name}.{only}', f'{script}?level={level}')
                    self.only(table, ident, level=level)
                self.query(f'UPDATE {table} SET level=15 WHERE {TABLES[table]}=?', [ident])
                for level, only in (('13', 'players with 13 to 14 dragon kills'), ('14', 'players with 14 dragon kills')):
                    self.saved(self.save(browser, self.at(browser, f'{script}?op=add&level={level}'), **{NAMES[table]: 'First'}), f"Added: First. It's the only one {only} are sold.", f'{script}?level={level}')
                    self.query(f'DELETE FROM {table} WHERE {NAMES[table]}=?', ['First'])
                # What a set without anything says, by what stands around it.
                for wipe, level, said in (('level=5', 5, 'Players with 5 dragon kills are sold what those with 4 dragon kills are'), ('level IN (5,6)', 5, 'Players with 5 to 6 dragon kills are sold what those with 4 dragon kills are'),
                                          ('level=1', 1, 'Players with 1 dragon kill are sold what those with no dragon kills are'), ('level=2', 2, 'Players with 2 dragon kills are sold nothing'), ('level>0', 1, 'Players with 1 dragon kill or more are sold nothing'),
                                          ('level>=0', 0, 'All players are sold nothing')):
                    if wipe == 'level=2':
                        self.query(f'DELETE FROM {table} WHERE level<2')
                    self.query(f'DELETE FROM {table} WHERE {wipe}')
                    body = self.at(browser, f'{script}?level={level}')
                    self.assertEqual([], listed(body))
                    self.assertIn(f'There is nothing here yet. {said}', text(main(body)))
                    self.assertIn((str(level), f"{['No dragon kills', '1 dragon kill'][level] if level < 2 else f'{level} dragon kills'} (none)", True), [(u(v), u(w), bool(c)) for v, c, w in re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', CHOICE.search(body)[1])])

    # Refusals that keep what was typed ------------------------------------------------------------------------------

    def test_every_refusal_beside_its_box_one_and_all_at_once(self):
        """Each value that can't be saved, alone and together, on a stored thing's page and a new one's: 400, the page with everything typed, a line at
        the top with a link to each and why beside each; nothing is written, and the same form saves once it is right."""
        browser = self.sign_in()
        long = 'Too long. It holds {} letters, and this has {}.'
        choose = 'Choose from what stands here.'
        percent = 'Write a % twice, %%, when it is no part of a code: this speech has a code in it.'
        cases = {
            'creatures': ('creature', 'creatures.php?op=add&level=1', SPIDER, [
                ({'creaturename': ''}, {'creature-name': 'Give it a name.'}), ({'creaturename': ' `$ `0\u200b\u00a0'}, {'creature-name': 'Give it a name.'}), ({'creaturename': 'é' * 51}, {'creature-name': long.format(50, 51)}),
                ({'creatureweapon': 'W' * 63}, {'creature-weapon': long.format(50, 63)}), ({'creaturelevel': '19'}, {'creature-level': 'Choose a level from 1 to 18.'}), ({'creaturelevel': 'x"><i>'}, {'creature-level': 'Choose a level from 1 to 18.'}),
                ({'lives': 'heaven'}, {'creature-lives': choose}), ({'creaturelose': LONG + '!'}, {'creature-lose': long.format(120, 121)}), ({'creaturewin': 'W' * 1300}, {'creature-win': long.format(120, '1,300')}),
                ({'fights': 'dirty'}, {'creature-fights': choose}),
                ({'creaturename': '', 'creatureweapon': 'W' * 51, 'creaturelevel': '', 'lives': '', 'creaturelose': LONG + 'é', 'creaturewin': LONG + 'é', 'fights': ''},
                 {'creature-name': 'Give it a name.', 'creature-weapon': long.format(50, 51), 'creature-level': 'Choose a level from 1 to 18.', 'creature-lives': choose, 'creature-lose': long.format(120, 121), 'creature-win': long.format(120, 121),
                  'creature-fights': choose})]),
            'masters': ('master', 'masters.php?op=edit&id=0', 1, [
                ({'name': '`$`0'}, {'master-name': 'Give the master a name.'}), ({'level': '15'}, {'master-level': 'Choose a level from 1 to 14.'}), ({'level': '-1'}, {'master-level': 'Choose a level from 1 to 14.'}),
                ({'weapon': 'W' * 51}, {'master-weapon': long.format(50, 51)}), ({'lose': '%w, 50% of it'}, {'master-lose': percent}), ({'win': '100% of %x'}, {'master-win': percent}),
                ({'name': '', 'level': '0', 'weapon': 'W' * 51, 'lose': '%w 5%', 'win': LONG + '\r\nW'},
                 {'master-name': 'Give the master a name.', 'master-level': 'Choose a level from 1 to 14.', 'master-weapon': long.format(50, 51), 'master-lose': percent, 'master-win': long.format(120, 122)})]),
        }
        for table, stat, kind in (('weapons', 'damage', 'weapon'), ('armor', 'defense', 'armor')):
            name = NAMES[table]
            cases[table] = (kind, f'{SCRIPT[table]}?op=add&level=0', 1, [
                ({name: ''}, {f'{kind}-name': 'Give it a name.'}), ({name: 'W' * 51}, {f'{kind}-name': long.format(50, 51)}), ({stat: '16'}, {f'{kind}-{stat}': 'Choose a number from 1 to 15.'}), ({stat: '0'}, {f'{kind}-{stat}': 'Choose a number from 1 to 15.'}),
                ({'level': '-3'}, {f'{kind}-level': choose}), ({'level': '99999999999'}, {f'{kind}-level': choose}),
                ({name: ' ', stat: '5.5', 'level': 'all'}, {f'{kind}-name': 'Give it a name.', f'{kind}-{stat}': 'Choose a number from 1 to 15.', f'{kind}-level': choose})])
        for table, (kind, new, ident, refusals) in cases.items():
            for heading, open_it in ((title(self.at(browser, new)), lambda: self.at(browser, new)), (self.shipped[table][ident][NAMES[table]], lambda: self.edit(table, ident, browser))):
                body = open_it()
                good = {key: value for key, value in self.sent(body)[1].items()}
                good.update({'creatures': {'creaturename': 'Typed'}, 'masters': {'name': 'Typed'}}.get(table, {NAMES[table]: 'Typed'}))
                token = good['action_token']
                for typed, wrong in refusals:
                    with self.subTest(table=table, page=heading, typed=list(typed)):
                        body = self.refused(self.save(browser, body, **{**good, **typed}), wrong, heading)
                        # Everything typed is there, and the form's token is the same one.
                        expected = {**good, **typed}
                        if 'win' in typed:
                            expected['win'] = typed['win'].replace('\r\n', '\n')
                        if typed.get('fights') is not None:
                            del expected['fights']
                        self.assertEqual(expected, self.sent(body)[1])
                        self.assertEqual(token, self.sent(body)[1]['action_token'])
                        self.assertIn(' novalidate>', body)
                        self.assertNotRegex(main(body), r' (?:maxlength|required|pattern)\b')
                        self.assertEqual(self.shipped[table], self.table(table))
                hops = self.save(browser, body, **good)
                self.assertEqual((303, 200), (hops[0][1], hops[1][1]))
                self.assertIn(done(hops[-1][3]).split(' It')[0], ('Added: Typed.', 'Saved: Typed.'))
                for ident_, row in self.table(table).items():
                    if row != self.shipped[table].get(ident_):
                        self.query(f'DELETE FROM {table} WHERE {TABLES[table]}=?', [ident_])
                        if ident_ in self.shipped[table]:
                            was = self.shipped[table][ident_]
                            self.query(f"INSERT INTO {table} ({','.join(was)}) VALUES ({','.join('?' * len(was))})", list(was.values()))
        # A value that isn't text at all, and one that can't be read.
        address, fields = self.sent(self.edit('creatures', SPIDER, browser))
        status, _, body = browser.request(address, {**fields, 'creatureweapon': b'\xff\xfe bad'})
        self.assertEqual((400, "That couldn't be read. Type it again."), (status, boxes(body)['creature-weapon']['wrong']))
        status, _, body = browser.request(address, {**fields, 'creatureweapon': 'a\0b'})
        self.assertEqual((400, 'ab'), (status, self.sent(body)[1]['creatureweapon']))
        self.assertEqual(self.shipped['creatures'], self.table('creatures'))

    def test_a_stored_thing_without_a_name(self):
        """A row stored without a name says "No name" in its list and over its page, and a save of it needs one."""
        browser = self.sign_in()
        for table, kind in (('creatures', 'creature'), ('masters', 'master'), ('weapons', 'weapon'), ('armor', 'armor')):
            for stored in (None, '', '`$ `0'):
                with self.subTest(table=table, stored=stored):
                    self.query(f'UPDATE {table} SET {NAMES[table]}=? WHERE {TABLES[table]}=1', [stored])
                    self.assertEqual('No name', next(row for row in listed(self.at(browser, SCRIPT[table])) if re.search(r'(?:id|creatureid)=1(?:&|\Z)', row['at']))['name'])
                    body = self.edit(table, 1, browser)
                    self.assertEqual('No name', title(body))
                    self.refused(self.save(browser, body), {f'{kind}-name': 'Give the master a name.' if kind == 'master' else 'Give it a name.'}, 'No name')

    # Somebody else's change -----------------------------------------------------------------------------------------

    def test_a_thing_changed_meanwhile_keeps_what_was_typed(self):
        """The row was changed since the page was opened: 409, the page with everything typed and a fresh token, a line on top, and beside each box that
        differs what is stored now; "Save" again puts it in its place. In the same box, in another, in all of them, and changed once more in between."""
        browser = self.sign_in()
        cases = {'creatures': (SPIDER, {'creatureweapon': 'Fangs'}, [
                     ("creatureweapon='Silk'", {'creature-weapon': 'Silk'}), ("creaturelose='Bye'", {'creature-weapon': 'Sticky stringy webs', 'creature-lose': 'Bye'}), ("creatureweapon='Fangs'", {}),
                     ("creaturename='A `$Red`0 <i>one</i>',creatureweapon='',creaturelevel=9,forest=0,graveyard=0,creaturelose='x',creaturewin='y',creatureaiscript='bundled:gypsy-bandit'",
                      {'creature-name': 'A `$Red`0 <i>one</i>', 'creature-weapon': 'nothing', 'creature-level': '9', 'creature-lives': 'Nowhere', 'creature-lose': 'x', 'creature-win': 'y', 'creature-fights': 'It steals gold'})]),
                 'masters': (1, {'weapon': 'Fangs'}, [("creatureweapon='Silk'", {'master-weapon': 'Silk'}), ("creaturelevel=3", {'master-level': '3', 'master-weapon': 'Small Dagger'}), ("creatureweapon='Fangs'", {}),
                                                      ("creaturename='Other',creaturelevel=2,creatureweapon='W',creaturelose='L\\r\\nM',creaturewin=''", {'master-name': 'Other', 'master-level': '2', 'master-weapon': 'W', 'master-lose': 'L\r\nM', 'master-win': 'nothing'})]),
                 'weapons': (1, {'weaponname': 'Fangs'}, [("weaponname='Silk'", {'weapon-name': 'Silk'}), ('value=7', {'weapon-name': 'Rake'}), ("weaponname='Other',damage=3,value=9,level=2", {'weapon-name': 'Other', 'weapon-damage': '3, 9 gold', 'weapon-level': '2 dragon kills'})]),
                 'armor': (1, {'defense': '6'}, [("defense=7,value=2790", {'armor-defense': '7, 2,790 gold'}), ("armorname='Other'", {'armor-name': 'Other', 'armor-defense': None})])}
        for table, (ident, typed, changes) in cases.items():
            for change, beside in changes:
                with self.subTest(table=table, change=change[:40]):
                    body = self.edit(table, ident, browser)
                    mine = {**self.sent(body)[1], **typed}
                    self.query(f'UPDATE {table} SET {change} WHERE {TABLES[table]}=?', [ident])
                    there = self.table(table)
                    hops = self.save(browser, body, **typed)
                    self.assertEqual([409], [hop[1] for hop in hops], text(hops[-1][3])[:500])
                    self.assertEqual('no-store', hops[-1][2]['Cache-Control'])
                    again = hops[-1][3]
                    self.whole(again)
                    self.assertEqual(there, self.table(table))
                    now = boxes(again)
                    said = {name: box['why'].removeprefix('Stored now: ') for name, box in now.items() if box['why']}
                    self.assertEqual(set(beside), set(said))
                    self.assertEqual({}, {name: (words, said[name]) for name, words in beside.items() if words is not None and words != said[name]})
                    self.assertEqual({}, {name: box['wrong'] for name, box in now.items() if box['wrong']})
                    self.assertEqual((MEANWHILE, [(now[name]['label'], 'creature-fights-usual' if name == 'creature-fights' else name) for name in now if name in beside]) if beside else (SAME, []), refusal(again))
                    if 'creature-fights' in beside:
                        self.assertRegex(again, r"<details class='rz-fold rz-sline' open><summary><b>How it fights</b>")
                    # Everything typed, with a token of its own; the old one is no good any more.
                    fields = self.sent(again)[1]
                    self.assertEqual({**mine, 'action_token': fields['action_token']}, fields)
                    self.assertNotEqual(mine['action_token'], fields['action_token'])
                    # Once more in between: again, by what it holds by then.
                    self.query(f'UPDATE {table} SET {NAMES[table]}=? WHERE {TABLES[table]}=?', ['Once more', ident])
                    hops = self.save(browser, again)
                    self.assertEqual([409], [hop[1] for hop in hops])
                    self.assertEqual('Stored now: Once more', boxes(hops[-1][3])[{'creatures': 'creature', 'masters': 'master', 'weapons': 'weapon', 'armor': 'armor'}[table] + '-name']['why'])
                    self.assertEqual(title(hops[-1][3]), 'Once more')
                    hops = self.save(browser, hops[-1][3])
                    self.assertEqual([303, 200], [hop[1] for hop in hops], text(hops[-1][3])[:500])
                    # What was typed is stored now, in every box.
                    self.assertEqual({k: v for k, v in mine.items() if k not in ('csrf_token', 'action_token')}, {k: v for k, v in self.sent(self.edit(table, ident, browser))[1].items() if k not in ('csrf_token', 'action_token')})
                    was = self.shipped[table][ident]
                    self.query(f"UPDATE {table} SET {','.join(f'{c}=?' for c in was)} WHERE {TABLES[table]}=?", [*was.values(), ident])

    def test_a_refused_value_does_not_hide_a_change_made_meanwhile(self):
        """A value that can't be saved, on a row that somebody else changed: first why, then, once it is right, what is stored now."""
        browser = self.sign_in()
        body = self.edit('creatures', SPIDER, browser)
        self.query("UPDATE creatures SET creaturelose='Theirs' WHERE creatureid=?", [SPIDER])
        body = self.refused(self.save(browser, body, creaturename=''), {'creature-name': 'Give it a name.'}, 'Big Hairy Spider')
        hops = self.save(browser, body, creaturename='Mine')
        self.assertEqual([409], [hop[1] for hop in hops])
        self.assertEqual({'creature-name': 'Stored now: Big Hairy Spider', 'creature-lose': 'Stored now: Theirs'}, {name: box['why'] for name, box in boxes(hops[-1][3]).items() if box['why']})
        self.assertEqual('Theirs', self.table('creatures')[SPIDER]['creaturelose'])

    # The small page -------------------------------------------------------------------------------------------------

    def test_a_form_that_is_used_missing_or_somebody_elses(self):
        """Twice, twice at once, without a token, with another's, after a sign-out: the small page with the way back to the list, and one write."""
        browser = self.sign_in()
        for table, ident, new in (('creatures', SPIDER, 'creatures.php?op=add&level=1'), ('masters', 1, 'masters.php?op=edit&id=0'), ('weapons', 1, 'weaponeditor.php?op=add&level=0'), ('armor', 1, 'armoreditor.php?op=add&level=0')):
            box = {'masters': 'name'}.get(table, NAMES[table])
            back = {'creatures': 'creatures.php?level=1', 'masters': 'masters.php'}.get(table, SCRIPT[table] + '?level=0')
            with self.subTest(table=table):
                for open_it in (lambda: self.edit(table, ident, browser), lambda: self.at(browser, new)):
                    address, fields = self.sent(open_it())
                    fields[box] = 'Twice'
                    self.assertEqual(303, browser.request(address, fields)[0])
                    before = self.table(table)
                    self.small(self.follow(browser, address, fields), 409, EXPIRED, table, back)
                    self.assertEqual(before, self.table(table))
                    # At once: one is done, the other is refused.
                    address, fields = self.sent(open_it())
                    fields[box] = 'At once'
                    count = len(before)
                    with ThreadPoolExecutor(2) as pool:
                        answers = sorted(pool.map(lambda _: browser.request(address, fields)[0], range(2)))
                    self.assertIn(answers, ([303, 409], [302, 303]))
                    self.assertLessEqual(len(self.table(table)) - count, 1)
                    for change in ({'action_token': 'f' * 64}, {'action_token': ''}, None):
                        address, fields = self.sent(open_it())
                        if change is None:
                            del fields['action_token']
                        before = self.table(table)
                        self.small(self.follow(browser, address, {**fields, **(change or {}), box: 'Forged'}), 409, EXPIRED, table, back)
                        self.assertEqual(before, self.table(table))
                # Another staff member's form, sent in one's own session: its form token is not this session's.
                other = self.sign_in(OTHER)
                address, theirs = self.sent(self.edit(table, ident, other))
                _, mine = self.sent(self.edit(table, ident, browser))
                self.small(self.follow(browser, address, {**theirs, 'csrf_token': mine['csrf_token'], box: 'Theirs'}), 409, EXPIRED, table, back)
                address, fields = self.sent(self.edit(table, ident, browser))
                self.assertEqual(403, self.follow(browser, address, {**fields, 'csrf_token': '0' * 64, box: 'Forged'})[-1][1])
                address, fields = self.sent(self.edit(table, ident, browser))
                new_session = self.sign_in()
                with self.lock:
                    self.allow(address)
                self.assertEqual(403, self.follow(new_session, address, {**fields, box: 'After'})[-1][1])
                self.assertNotIn(self.follow(browser, address, {**fields, box: 'After'})[-1][0], (address,))
                self.assertEqual([], [row for row in self.table(table).values() if row[NAMES[table]] in ('Forged', 'Theirs', 'After')])
                browser = new_session

    def test_what_is_gone_what_is_not_there_and_a_failure(self):
        """404 for a row that is gone, 400 for an address and a field there is not, 405 for a GET where a form is needed, 500 with one entry in the log
        and nothing written: the small page with the way back to the list, and the log silent but for the failure."""
        browser = self.sign_in()
        for table, ident in (('creatures', SPIDER), ('masters', 1), ('weapons', 1), ('armor', 1)):
            script, key = SCRIPT[table], 'creatureid' if table == 'creatures' else 'id'
            list_ = {'creatures': 'creatures.php?level=1', 'masters': 'masters.php'}.get(table, script + '?level=0')
            more = '' if table == 'masters' else '&level=1' if table == 'creatures' else '&level=0'
            box = {'masters': 'name'}.get(table, NAMES[table])
            with self.subTest(table=table):
                self.small(self.open(browser, f'{script}?op=edit&{key}=99999{more}'), 404, GONE, table, list_)
                for address in (f'{script}?op=nonsense', f'{script}?op[]=edit', f'{script}?op=edit&{key}=-1', f'{script}?op=edit&{key}=1x', f'{script}?op=del', f'{script}?op=edit&{key}=4294967296'):
                    self.small(self.open(browser, address), 400, ADDRESS, table, {'weapons': script + '?level=0', 'armor': script + '?level=0', 'creatures': 'creatures.php?level=1'}.get(table) if 'op[' not in address else None or list_)
                if table != 'masters':
                    for address in (f'{script}?level=-1', f'{script}?level=x', f'{script}?level=2147483648'):
                        hops = self.open(browser, address)
                        self.assertEqual((400, ADDRESS), (hops[-1][1], ' '.join(text(staff.SMALL.search(hops[-1][3])[2]).split())), address)
                for address in (f'{script}?op=save&{key}={ident}{more}', f'{script}?op=del&{key}={ident}{more}'):
                    self.small(self.open(browser, address), 405, BUTTONS, table, list_)
                # A field the form doesn't have, whatever it is called, and one of its own that is missing.
                for name, value in (('creaturehealth', '9999'), ('creaturegold', '9'), ('value', '1'), ('createdby', 'Me'), ('creatureaiscript', 'echo 1;'), ('forest', '1'), ('showFormTabIndex', '1'), ('5', 'x')):
                    address, fields = self.sent(self.edit(table, ident, browser))
                    self.small(self.follow(browser, address, {**fields, name: value, box: 'Forged'}), 400, TAKEN, table, list_)
                address, fields = self.sent(self.edit(table, ident, browser))
                del fields[box]
                self.small(self.follow(browser, address, fields), 400, TAKEN, table, list_)
                address, fields = self.sent(self.edit(table, ident, browser))
                fields[box + '[]'] = fields.pop(box)
                self.small(self.follow(browser, address, fields), 400, TAKEN, table, list_)
                if table != 'masters':
                    address, fields = self.sent(self.edit(table, ident, browser))
                    self.small(self.follow(browser, address, {**fields, TABLES[table]: 'x'}), 400, TAKEN, table, list_)
                self.assertEqual(self.shipped[table], self.table(table))
                # The database refuses what is written.
                self.query(f"ALTER TABLE {table} ADD CONSTRAINT world_fixture CHECK ({NAMES[table]}<>'Refused')")
                try:
                    for open_it in (lambda: self.edit(table, ident, browser), lambda: self.at(browser, {'creatures': 'creatures.php?op=add&level=1', 'masters': 'masters.php?op=edit&id=0'}.get(table, script + '?op=add&level=0'))):
                        address, fields = self.sent(open_it())
                        self.small(self.follow(browser, address, {**fields, box: 'Refused'}), 500, WRONG, table, list_)
                        self.expected_errors += 1
                        self.assertEqual(self.shipped[table], self.table(table))
                finally:
                    self.query(f'ALTER TABLE {table} DROP CONSTRAINT world_fixture')
                # Gone while its page was open, and gone between the look and the write is the same answer.
                body = self.edit(table, ident, browser)
                question = self.press_delete(browser, table, ident)
                self.query(f'DELETE FROM {table} WHERE {TABLES[table]}=?', [ident])
                with self.lock:
                    self.allow(self.sent(body)[0])
                self.small(self.save(browser, body, **{box: 'Gone'}), 404, GONE, table, list_)
                address, fields = self.sent(question, 'op=del')
                with self.lock:
                    self.allow(address)
                self.small(self.follow(browser, address, fields), 404, GONE, table, list_)

    # Deleting -------------------------------------------------------------------------------------------------------

    def press_delete(self, browser, table, ident, address=None):
        """"Delete" under a row's "More": the question."""
        row = self.shipped[table].get(ident) or self.table(table)[ident]
        body = self.at(browser, address or {'creatures': f"creatures.php?level={row.get('creaturelevel')}", 'masters': 'masters.php'}.get(table, f"{SCRIPT[table]}?level={row.get('level')}"))
        key = 'creatureid' if table == 'creatures' else 'id'
        action, fields = self.sent(body, next(to for listed_ in listed(body) for label, to in listed_['more'] if label == 'Delete' and re.search(rf'[?&]{key}={ident}(?:&|\Z)', to)))
        hops = self.follow(browser, action, fields)
        self.assertEqual([200], [hop[1] for hop in hops], text(hops[-1][3])[:500])
        self.whole(hops[-1][3])
        return hops[-1][3]

    def test_a_delete_asks_and_ends_in_the_list_as_it_was(self):
        """The shared question, titled by the name, with its lines and Cancel; then a 303 to the list as it was, with one line; a second press finds nothing."""
        browser = self.sign_in()
        gone = 'It is deleted for good: the shop no longer sells it. Players who own it keep it.'
        for table, ident, heading, asked, thing, lines, button, list_ in (
                ('creatures', SPIDER, 'Creatures', 'Delete Big Hairy Spider?', 'Level 1, Sticky stringy webs',
                 ['It is deleted for good, with its weapon and its messages. Players stop meeting it in the forest; a fight with it already under way ends as usual.', 'To have it in the game again, add it anew.'], 'Delete the creature', 'creatures.php?level=1'),
                ('creatures', LONELINESS, 'Creatures', 'Delete Loneliness?', 'Level 17, Silence',
                 ['It is deleted for good, with its weapon and its messages. Players stop meeting it in the forest; a fight with it already under way ends as usual.', 'To have it in the game again, add it anew.'], 'Delete the creature', 'creatures.php?level=all&q=silence'),
                ('masters', 5, 'Masters', 'Delete Unélith?', 'Level 5, Thought Control', ['It is deleted for good, with its weapon and its lines.', 'This is the only master of level 5. Until there is another, its players challenge the nearest one below.'], 'Delete the master', 'masters.php'),
                ('masters', 1, 'Masters', 'Delete Mireraband?', 'Level 1, Small Dagger',
                 ['It is deleted for good, with its weapon and its lines.', "This is the only master of level 1. Until there is another, its players have nobody to challenge, so they can't go on."], 'Delete the master', 'masters.php'),
                ('weapons', 5, 'Weapons', 'Delete Gardening Hoe?', '5 damage, 1,575 gold. For players with no dragon kills.', [gone, 'To sell it again, add it anew.'], 'Delete the weapon', 'weaponeditor.php?level=0'),
                ('armor', 5, 'Armor', None, None, [gone, 'To sell it again, add it anew.'], 'Delete the piece of armor', 'armoreditor.php?level=0')):
            with self.subTest(table=table, thing=ident):
                before = self.table(table)
                body = self.press_delete(browser, table, ident, list_)
                asked = asked or f"Delete {before[ident][NAMES[table]]}?"
                thing = thing or '5 defense, 1,575 gold. For players with no dragon kills.'
                self.assertEqual((heading, (list_, heading)), (title(body), way(body)))
                question = staff.QUESTION.search(body)[1]
                self.assertEqual([asked, thing, *lines], [' '.join(text(part).split()) for part in re.findall(r'<(?:h2|p)\b[^>]*>(.*?)</(?:h2|p)>', question, re.S)])
                self.assertEqual((button, list_), (text(re.search(r'<button [^>]*>(.*?)</button>', question)[1]), u(re.search(r'<a class=\'button\' href="([^"]*)">Cancel</a>', question)[1])))
                self.assertEqual(before, self.table(table))
                action, fields = self.sent(body, 'op=del')
                hops = self.follow(browser, action, fields)
                after = self.saved(hops, f'Deleted: {asked[7:-1]}.', list_)
                self.assertEqual({i: r for i, r in before.items() if i != ident}, self.table(table))
                with self.lock:
                    self.allow(action)
                self.small(self.follow(browser, action, fields), 404, GONE, table, list_)
        # A wrong answer, an old form, a row that changed since, and one that changed under the question.
        body = self.press_delete(browser, 'weapons', 6)
        action, fields = self.sent(body, 'op=del')
        hops = self.follow(browser, action, {**fields, 'confirmed': 'yes'})
        self.assertEqual((400, 'That answer is not one the question offered. Nothing was changed.'), (hops[-1][1], ' '.join(text(staff.SMALL.search(hops[-1][3])[2]).split())))
        body = self.press_delete(browser, 'weapons', 6)
        self.query("UPDATE weapons SET value=1 WHERE weaponid=6")
        action, fields = self.sent(body, 'op=del')
        self.small(self.follow(browser, action, fields), 409, EXPIRED, 'weapons', 'weaponeditor.php?level=0')
        self.assertIn(6, self.table('weapons'))

    def test_the_last_of_a_set_says_what_its_players_are_sold_then(self):
        browser = self.sign_in()
        for table in ('weapons', 'armor'):
            ident = max(i for i, row in self.shipped[table].items() if int(row['level']) == 12)
            self.query(f'DELETE FROM {table} WHERE level=12 AND {TABLES[table]}<>?', [ident])
            self.assertIn('It is the only one players with 12 dragon kills or more are sold. Without it they are sold what those with 11 dragon kills are.', text(self.press_delete(browser, table, ident)))
            ident = min(i for i, row in self.shipped[table].items() if int(row['level']) == 0)
            self.query(f'DELETE FROM {table} WHERE level=0 AND {TABLES[table]}<>?', [ident])
            body = self.press_delete(browser, table, ident)
            self.assertIn('It is the only one players with no dragon kills are sold. Without it they are sold nothing.', text(body))
            action, fields = self.sent(body, 'op=del')
            body = self.follow(browser, action, fields)[-1][3]
            self.assertIn('There is nothing here yet. Players with no dragon kills are sold nothing until there is.', text(body))

    # How a creature fights ------------------------------------------------------------------------------------------

    def test_no_creature_with_a_way_of_its_own_gets_to_the_graveyard(self):
        """The bandit by each way there: his place changed, a graveyard creature's way of fighting changed, both, by staff without the box, and by a copy. The
        old script stays as it is stored until the choice is changed, and a dead player's search meets no creature that has one."""
        script = self.shipped['creatures'][BANDIT]['creatureaiscript']
        self.assertGreater(len(script), 100)
        grave = next(i for i, row in self.shipped['creatures'].items() if int(row['graveyard']) == 1)
        browser = self.sign_in()
        body = self.edit('creatures', BANDIT, browser)
        self.assertEqual([('usual', 'The usual way', 'With its weapon, and nothing more.'), ('steals', 'It steals gold', STEALS)], boxes(body)['creature-fights']['cards'])
        self.assertRegex(body, r"<details class='rz-fold rz-sline'><summary><b>How it fights</b> <span>It steals gold</span></summary>")
        both = {'creature-lives': HELD, 'creature-fights': HELD_FIGHTS}
        for lives in ('graveyard', 'both'):
            refused = self.refused(self.save(browser, self.edit('creatures', BANDIT, browser), lives=lives), both, 'Gypsy Bandit')
            self.assertRegex(refused, r"<details class='rz-fold rz-sline' open><summary><b>How it fights</b>")
            self.refused(self.save(browser, self.at(browser, f'creatures.php?op=add&from={BANDIT}&level=14'), lives=lives), both, 'A New Creature')
            self.refused(self.save(browser, self.edit('creatures', SPIDER, browser), lives=lives, fights='steals'), both, 'Big Hairy Spider')
        self.refused(self.save(browser, self.edit('creatures', grave, browser), fights='steals'), both, self.shipped['creatures'][grave]['creaturename'])
        self.refused(self.save(browser, self.at(browser, 'creatures.php?op=add&level=1'), creaturename='New', lives='graveyard', fights='steals'), both, 'A New Creature')
        for login, alone in ((KEEPER, True), (SCRIPTS, False)):
            with self.subTest(staff=login):
                browser = self.sign_in(login)
                body = self.edit('creatures', BANDIT, browser)
                self.assertEqual(alone, 'creature-fights' not in boxes(body))
                self.assertEqual(alone, f'It steals gold: {STEALS[0].lower() + STEALS[1:]}' in text(body))
                self.refused(self.save(browser, body, lives='both'), {'creature-lives': HELD_ALONE} if alone else both, 'Gypsy Bandit')
                if alone:
                    # The box is not theirs, however it is sent.
                    for name, value in (('fights', 'usual'), ('fights', 'steals'), ('creatureaiscript', '')):
                        address, fields = self.sent(self.edit('creatures', BANDIT, browser))
                        self.small(self.follow(browser, address, {**fields, name: value}), 400, TAKEN, 'creatures', 'creatures.php?level=14')
                self.assertEqual(self.shipped['creatures'], self.table('creatures'))
                # Whatever else is changed, the script is the one that was stored.
                self.saved(self.save(browser, self.edit('creatures', BANDIT, browser), lives='nowhere', creaturelevel='13'), 'Saved: Gypsy Bandit.', 'creatures.php?level=13')
                self.assertEqual(script, self.table('creatures')[BANDIT]['creatureaiscript'])
                was = self.shipped['creatures'][BANDIT]
                self.query(f"UPDATE creatures SET {','.join(f'{c}=?' for c in was)} WHERE creatureid=?", [*was.values(), BANDIT])
        # Nothing sent for it leaves it as it is.
        browser = self.sign_in()
        self.saved(self.save(browser, self.edit('creatures', BANDIT, browser), drop=('fights',), creatureweapon='Hands'), 'Saved: Gypsy Bandit.', 'creatures.php?level=14')
        self.only('creatures', BANDIT, creatureweapon='Hands')
        # The way to the graveyard is the usual way of fighting.
        browser = self.sign_in()
        self.saved(self.save(browser, self.edit('creatures', BANDIT, browser), lives='graveyard', fights='usual'), 'Saved: Gypsy Bandit.', 'creatures.php?level=14')
        self.only('creatures', BANDIT, creatureweapon='Hands', creatureaiscript='', forest='0', graveyard='1')
        # A script this game doesn't know, which only a host's own hand can have stored: said, kept, and changed by a choice alone.
        self.query("UPDATE creatures SET creatureaiscript='$x = 1;' WHERE creatureid=?", [SPIDER])
        body = self.edit('creatures', SPIDER, browser)
        self.assertEqual(('own', 'A script of its own', "This game doesn't know it, and no fight with the creature can begin. It's kept until you choose another way."), boxes(body)['creature-fights']['cards'][2])
        self.saved(self.save(browser, body, creatureweapon='Fangs'), 'Saved: Big Hairy Spider.', 'creatures.php?level=1')
        self.assertEqual('$x = 1;', self.table('creatures')[SPIDER]['creatureaiscript'])
        self.refused(self.save(browser, self.edit('creatures', SPIDER, browser), lives='graveyard'), both, 'Big Hairy Spider')
        self.assertIn("It has a fight script of its own, which this game doesn't know. No fight with it can begin.", text(self.edit('creatures', SPIDER, self.sign_in(KEEPER))))
        self.assertIn("Big Hairy Spider fights by a script of its own, which this game doesn't know. That isn't copied: the copy fights the usual way.", text(self.at(self.sign_in(), f'creatures.php?op=add&from={SPIDER}&level=1')))

    # What players meet ----------------------------------------------------------------------------------------------

    def hero(self, **fields):
        """A player with nothing begun, in the village: their browser."""
        values = {'level': 5, 'experience': 0, 'hitpoints': 5000, 'maxhitpoints': 10 * fields.get('level', 5), 'attack': 5, 'defense': 5, 'gold': 0, 'turns': 20, 'gravefights': 10, 'soulpoints': 90, 'deathpower': 0, 'alive': 1, 'dragonkills': 0, 'dragonpoints': 'a:0:{}',
                  'badguy': '', 'bufflist': 'a:0:{}', 'seenmaster': 0, 'age': 1, 'specialinc': '', 'weapon': 'Fists', 'weapondmg': 0, 'weaponvalue': 0, 'armor': 'T-Shirt', 'armordef': 0, 'armorvalue': 0, 'race': 'Human', 'specialty': 'MP', **fields}
        self.query(f"UPDATE accounts SET {','.join(f'{name}=?' for name in values)} WHERE acctid=?", [*values.values(), self.accounts[HERO]])
        return self.sign_in(HERO)

    def searched(self, browser, address, status=200):
        """A search of the forest, the plain one, or of the graveyard: the page it answers with."""
        found, body = self.search(browser, address)
        self.assertEqual(status, found, text(body)[:600])
        return body

    def search(self, browser, address):
        forms = Forms()
        forms.feed(self.at(browser, address))
        action, fields = next((action, fields) for action, fields in forms.forms if 'op=search' in action and dict(fields).get('type', '') == '')
        return self.follow(browser, action, fields)[-1][1::2]

    def met(self, status=200):
        """A search of the forest at level 5 that meets a creature. One in seven looks a level above or below instead, and finds the player's double where
        no creature is: that one is searched again."""
        for _ in range(40):
            found, body = self.search(self.hero(level=5), 'forest.php')
            if found != 200 or 'An evil doppleganger of' not in body:
                self.assertEqual(status, found, text(body)[:600])
                return body
        self.fail('The forest had nobody in 40 searches.')

    def met_whole(self):
        """met(), and the creature has not been struck yet: in one search of two it surprises the player and strikes first, and may be struck back at once.
        The dice are the fixture's (maintenance task 89b; until then a creature struck back failed the test now and then): the first of its throws that
        finds a creature and has no surprise, the same one every run, and held for every search after it."""
        for dice in range(1, 41):
            self.setting('fixture_dice', dice)
            found, body = self.search(self.hero(level=5), 'forest.php')
            self.assertEqual(200, found, text(body)[:600])
            if 'An evil doppleganger of' not in body and ' surprises you ' not in text(body):
                return body
        self.fail('No throw in 40 found a creature that did not strike first.')

    def test_the_forest_and_the_graveyard_meet_a_creature_as_it_was_saved(self):
        """A creature moved, renamed and armed anew is met with its new level's numbers; one that lives nowhere is met in neither place; and the dead meet one
        of the graveyard's with the numbers of their own level."""
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [FIXTURE])
        browser = self.sign_in()
        self.saved(self.save(browser, self.edit('creatures', SPIDER, browser), creaturename='Mended Spider', creatureweapon='Darning Needle', creaturelevel='5', lives='both'), 'Saved: Mended Spider.', 'creatures.php?level=5')
        self.query('UPDATE creatures SET forest=0,graveyard=0 WHERE creatureid<>?', [SPIDER])
        chances = {name: self.query('SELECT value FROM settings WHERE setting=?', [name]) for name in ('forestchance', 'gravechance')}
        for name in chances:
            self.setting(name, 0)
        try:
            words = ' '.join(text(main(self.met_whole())).split())
            self.assertRegex(words, r'Mended Spider Level 5 · Darning Needle HP 53 / 53\b')
            stored = self.query('SELECT badguy FROM accounts WHERE acctid=?', [self.accounts[HERO]])[0]['badguy']
            for column, value in zip(NUMBERS, LEVELS[5]):
                # The forest gives a little more or less experience than the row.
                if column != 'creatureexp':
                    self.assertRegex(stored, rf's:{len(column)}:"{column}";(?:i:|s:\d+:"|d:){value}[;"]')
            dead = self.searched(self.hero(level=9, alive=0, hitpoints=0), 'graveyard.php')
            self.assertIn('Mended Spider Level 9 · Darning Needle', ' '.join(text(main(dead)).split()))
            self.assertNotIn('Graveyard combat unavailable', dead)
            browser = self.sign_in()
            self.saved(self.save(browser, self.edit('creatures', SPIDER, browser), lives='nowhere'), 'Saved: Mended Spider.', 'creatures.php?level=5')
            fought = self.searched(self.hero(level=5), 'forest.php')
            self.assertNotIn('Mended Spider', fought)
            # What the page says of a script this game doesn't know: no fight begins.
            self.query("UPDATE creatures SET creatureaiscript='$x = 1;',forest=1 WHERE creatureid=?", [SPIDER])
            self.met(409)
            self.assertEqual('', self.query('SELECT badguy FROM accounts WHERE acctid=?', [self.accounts[HERO]])[0]['badguy'])
        finally:
            for name, rows in chances.items():
                self.setting(name, rows[0]['value'] if rows else None)
            self.setting('fixture_dice', None)

    def test_the_yard_has_a_master_as_he_was_saved(self):
        """A master who moved to level 10 is met by a player of level 10 with that level's numbers; a level without one trains with the nearest below, as the
        page's warning says, and a level with none below has nobody."""
        browser = self.sign_in()
        self.query('DELETE FROM masters WHERE creaturelevel=10')
        warned = [(u(so), u(then)) for _, so, then in staff.WARNING.findall(self.at(browser, 'masters.php'))]
        self.assertEqual([('There is no master for level 10.', 'Players there challenge the nearest one below.')], warned)
        yard = self.at(self.hero(level=10), 'train.php')
        self.assertIn('Dwiredan, Your Master Level 9, Twin Swords', ' '.join(text(main(yard)).split()))
        browser = self.sign_in()
        self.saved(self.save(browser, self.edit('masters', 1, browser), level='10', name='Mireraband the Great'), 'Saved: Mireraband the Great.', 'masters.php')
        warned = [(u(so), u(then)) for _, so, then in staff.WARNING.findall(self.at(browser, 'masters.php'))]
        self.assertEqual([('There is no master for level 1.', "Players there have nobody to challenge, so they can't go on.")], warned)
        fought = self.challenge(self.hero(level=10, experience=10 ** 6))
        self.assertRegex(' '.join(text(main(fought)).split()), r'Mireraband the Great Level 10 · Small Dagger HP \d+ / 110\b')
        self.assertEqual(409, self.follow_to(self.hero(level=1), 'train.php'))
        self.query('DELETE FROM masters WHERE creaturelevel IN (2,3,9)')
        warned = [(u(so), u(then)) for _, so, then in staff.WARNING.findall(self.at(self.sign_in(), 'masters.php'))]
        self.assertEqual([('There is no master for levels 1, 2 and 3.', "Players there have nobody to challenge, so they can't go on."), ('There is no master for level 9.', 'Players there challenge the nearest one below.')], warned)
        # The question before a delete, by the same rule; one of two masters of a level has nothing to say of it.
        self.query('UPDATE masters SET creaturelevel=5 WHERE creatureid=6')
        browser = self.sign_in()
        for ident, said in ((4, "This is the only master of level 4. Until there is another, its players have nobody to challenge, so they can't go on."), (5, None), (14, 'This is the only master of level 14. Until there is another, its players challenge the nearest one below.')):
            question = ' '.join(text(staff.QUESTION.search(self.press_delete(browser, 'masters', ident, 'masters.php'))[1]).split())
            self.assertEqual(said is not None, 'This is the only master' in question)
            self.assertIn(said or 'It is deleted for good, with its weapon and its lines.', question)
        self.query('DELETE FROM masters')
        body = self.at(browser, 'masters.php')
        self.assertEqual([], listed(body))
        self.assertIn('There is no master for levels 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13 and 14.', text(body))

    def challenge(self, browser):
        action, fields = self.sent(self.at(browser, 'train.php'), 'train.php?op=challenge')
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:500])
        return hops[-1][3]

    def follow_to(self, browser, address):
        with self.lock:
            self.allow(address, browser.login)
        return self.follow(browser, address)[-1][1]

    def test_the_two_shops_sell_what_was_saved(self):
        """A new set's one thing is all that players with that many dragon kills are sold; an emptied set's players are sold the one below; and what a player
        owns stays theirs."""
        for table, stat, shop, own in (('weapons', 'damage', 'weapons.php', 'weapon'), ('armor', 'defense', 'armor.php', 'armor')):
            with self.subTest(table=table):
                browser = self.sign_in()
                script, name = SCRIPT[table], NAMES[table]
                at = lambda kills, **more: text(self.at(self.hero(dragonkills=kills, dragonpoints='a:%d:{%s}' % (kills, ''.join(f'i:{n};s:2:"ff";' for n in range(kills))), gold=100000, **more), shop))
                twelve = [row[name] for row in self.shipped[table].values() if int(row['level']) == 12]
                for thing in twelve:
                    self.assertIn(thing, at(20)) if thing == twelve[0] else None
                browser = self.sign_in()
                self.saved(self.save(browser, self.at(browser, f'{script}?op=add&level=13'), **{name: 'Newest Thing', stat: '7'}), "Added: Newest Thing. It's the only one players with 13 dragon kills or more are sold.", f'{script}?level=13')
                sold = at(20)
                self.assertIn('Newest Thing', sold)
                self.assertIn('2,790', sold)
                self.assertEqual([], [thing for thing in twelve if thing in sold])
                self.assertNotIn('Newest Thing', at(12))
                # One of the first set renamed and set to another number.
                ident = next(i for i, row in self.shipped[table].items() if int(row['level']) == 0 and int(row[stat]) == 2)
                browser = self.sign_in()
                self.saved(self.save(browser, self.edit(table, ident, browser), **{name: 'Better Thing', stat: '14'}), 'Saved: Better Thing.', f'{script}?level=0')
                sold = at(0, **{own: self.shipped[table][ident][name], own + ('dmg' if own == 'weapon' else 'def'): 2, own + 'value': 225})
                self.assertRegex(sold, r'Better Thing (?:Damage|Defense) 14 \+12 Buy 8,831 gold')
                self.assertIn(self.shipped[table][ident][name], self.query(f'SELECT {own} AS o FROM accounts WHERE acctid=?', [self.accounts[HERO]])[0]['o'])
                self.query(f'DELETE FROM {table} WHERE level=1')
                self.assertIn('Better Thing', at(1))

    # Finding them ---------------------------------------------------------------------------------------------------

    def find(self, browser, q, level='1'):
        """What is typed in the find and pressed: a 303 to the address of what it finds, and that page."""
        body = self.at(browser, 'creatures.php')
        action, fields = self.sent(body, 'creatures.php?op=search')
        hops = self.follow(browser, action, {**fields, 'q': q, 'level': level})
        self.assertEqual([303, 200], [hop[1] for hop in hops], text(hops[-1][3])[:500])
        self.whole(hops[-1][3])
        return hops[-1][0], hops[-1][3]

    def fits(self, q):
        """What fits, by hand: the text in the name, the weapon, the last words or the author, whatever its case."""
        return sorted((int(row['creaturelevel']), int(i)) for i, row in self.table('creatures').items() if any(q.lower() in str(row[column] or '').lower() for column in ('creaturename', 'creatureweapon', 'creaturelose', 'createdby')))

    def idents(self, body):
        return [int(re.search(r'creatureid=(\d+)', row['at'])[1]) for row in listed(body)]

    def said(self, body):
        """The line over the list: (its words, its link)."""
        found = LINE.search(main(body))
        link = re.search(r'<a href="([^"]*)">([^<]*)</a>', found[1]) if found else None
        return (' '.join(text(re.sub(r'<a .*</a>', '', found[1])).split()) if found else '', (u(link[2]), u(link[1])) if link else None)

    def test_every_level_and_every_creature(self):
        """The choice has every level with how many it has; a level's page has them all, by name, with the portrait of each; and all of them are six pages of
        fifty at most, in one order, each creature once."""
        browser = self.sign_in()
        counts = {}
        for row in self.shipped['creatures'].values():
            counts[int(row['creaturelevel'])] = counts.get(int(row['creaturelevel']), 0) + 1
        body = self.at(browser, 'creatures.php')
        self.assertEqual([('all', 'Every level, with 288', False)] + [(str(level), f'{level}, with {count}', level == 1) for level, count in sorted(counts.items())],
                         [(u(v), u(w), bool(c)) for v, c, w in re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', CHOICE.search(body)[1])])
        self.assertEqual(['Name, weapon or author', 'Level'], [u(label) for label in re.findall(r'<label for="rz-find-[a-z]+">([^<]*)</label>', body)])
        self.assertEqual(('Creatures', '', None), (title(body), *self.said(body)))
        for level in sorted(counts):
            found = listed(self.at(browser, f'creatures.php?level={level}'))
            expected = {int(i): row for i, row in self.shipped['creatures'].items() if int(row['creaturelevel']) == level}
            self.assertEqual(sorted(expected), sorted(int(row['at'].split('=')[-1]) for row in found))
            self.assertEqual(sorted((row['name'] for row in found), key=str.lower), [row['name'] for row in found])
            for row in found:
                ident = int(row['at'].split('=')[-1])
                stored = expected[ident]
                self.assertEqual({'name': stored['creaturename'], 'line': f"Level {level}, {stored['creatureweapon']}" + (f". By {stored['createdby']}" if stored['createdby'] else ''), 'at': f'creatures.php?op=edit&creatureid={ident}',
                                  'edit': f'creatures.php?op=edit&creatureid={ident}', 'picture': f'assets/portraits/creature/{ident}.svg',
                                  'more': [('Copy', f'creatures.php?op=add&from={ident}&level={level}'), ('Delete', f'creatures.php?op=del&creatureid={ident}&level={level}')]}, row)
        seen = []
        for page in range(1, 7):
            address = 'creatures.php?level=all' + (f'&page={page}' if page > 1 else '')
            body = self.at(browser, address)
            seen += self.idents(body)
            first, last = 50 * page - 49, min(50 * page, 288)
            self.assertEqual((f'288 creatures. These are {first} to {last}.', None), self.said(body))
            self.assertIn(f"aria-current='page'>{page}</a>", re.search(r"<nav class='rz-pager rz-admin-pager' aria-label=\"Pages of creatures\">.*?</nav>", body, re.S)[0])
            self.assertEqual(address, way(self.at(browser, listed(body)[0]['edit']))[0])
        self.assertEqual((288, 288), (len(seen), len(set(seen))))
        # A page past the last is the last; a level that has none says so, and stands in the choice.
        self.assertEqual(seen[250:], self.idents(self.at(browser, 'creatures.php?level=all&page=99')))
        body = self.at(browser, 'creatures.php?level=40')
        self.assertEqual(('No creature is at level 40.', None), self.said(body))
        self.assertIn('<option value="40" selected>40, with none</option>', body)

    def test_what_is_typed_is_found_where_it_was_and_stands_for_itself(self):
        """The name, the weapon, the last words and the author, on the level that is chosen, with how many more fit on others; % and _ for themselves, quotes,
        accents, markup and color codes; the second page; and nothing at all."""
        browser = self.sign_in()
        for row in (['Zoë\'s "100%" <b>Imp</b>', 'a_b`$c|d', '`$Red`0 end', 1, 'Fix_ture'], ['Plain Imp', 'axb', 'Nothing \\ more', 2, 'Fixture']):
            self.query('INSERT INTO creatures (creaturename,creatureweapon,creaturelose,creaturelevel,createdby,forest) VALUES (?,?,?,?,?,1)', row)
        for q in ('spider', 'Hank', 'webs', 'dragon', '%', '_', 'a_b', '100%', '"', "'", 'zoë', '<b>', '`$', '|', '\\', 'é', 'zzz', 'What is the sound'):
            fits = self.fits(q) if q != 'zoë' else [(1, i) for i, r in self.table('creatures').items() if (r['creaturename'] or '').startswith('Zoë')]
            for level in ('1', '6', 'all'):
                with self.subTest(q=q, level=level):
                    here = [ident for of, ident in fits if level == 'all' or str(of) == level]
                    address, body = self.find(browser, q, level)
                    if q == 'é':
                        # The database finds an e with or without its accent, as it did.
                        continue
                    self.assertEqual('creatures.php?level=' + level + '&q=' + urllib.parse.quote(q, safe='~'), address)
                    self.assertEqual(sorted(here)[:50] if len(here) <= 50 else 50, sorted(self.idents(body)) if len(here) <= 50 else len(self.idents(body)))
                    others, n = len(fits) - len(here), len(here)
                    if level == 'all':
                        line = f'No creature matches "{q}".' if n == 0 else f'1 creature matches "{q}".' if n == 1 else f'{n} creatures match "{q}".'
                    else:
                        line = f'No creature at level {level} matches "{q}".' if n == 0 else f'1 creature at level {level} matches "{q}".' if n == 1 else f'{n} creatures at level {level} match "{q}".'
                        if others:
                            line += (' 1 does at another level.' if others == 1 else f' {others} do at other levels.') if n == 0 else (' 1 more does at another level.' if others == 1 else f' {others} more do at other levels.')
                    if n > 50:
                        line += ' These are 1 to 50.'
                    self.assertEqual((line, ('Show them all', 'creatures.php?level=all&q=' + urllib.parse.quote(q, safe='~')) if others and level != 'all' else None), self.said(body))
                    self.assertIn(f'value="{html.escape(q, quote=True).replace("&#x27;", "&#039;")}"', body)
                    self.assertIn(f'<option value="{level}" selected>', body)
        # The way back from a thing found, its delete and its cancel are the find as it was; "Clear" is the level.
        address, body = self.find(browser, 'Hank', '1')
        first = listed(body)[0]
        self.assertTrue(first['edit'].endswith('&level=1&q=Hank'), first['edit'])
        self.assertIn('href="creatures.php?level=1">Clear</a>', body)
        self.assertEqual((address, 'Creatures'), way(self.at(browser, first['edit'])))
        self.assertEqual((address, 'Creatures'), way(self.press_delete(browser, 'creatures', self.idents(body)[0], address)))
        # More than one page of what fits.
        fits = self.fits('a')
        self.assertGreater(len(fits), 100)
        self.find(browser, 'a', 'all')
        second = self.at(browser, 'creatures.php?level=all&q=a&page=2')
        self.assertEqual((50, f'{len(fits)} creatures match "a". These are 51 to 100.'), (len(self.idents(second)), self.said(second)[0]))
        # Longer than anything stored: nothing fits, and the address stays short.
        address, body = self.find(browser, 'W' * 5000, 'all')
        self.assertLess(len(address), 200)
        self.assertEqual([], listed(body))

    def test_the_old_addresses_still_answer(self):
        """1.1.2's and task 16's: the posted find that names no level is every level; a level, a set, a page of a form, and a creature's page without its list."""
        browser = self.sign_in()
        self.at(browser, 'creatures.php')
        hops = self.follow(browser, 'creatures.php?op=search', {'q': 'Loneliness'})
        self.assertEqual(([303, 200], [LONELINESS, NOBODY]), ([hop[1] for hop in hops], sorted(self.idents(hops[-1][3]))))
        for address, heading, chosen in (('creatures.php?op=search', 'Creatures', '1'), ('creatures.php?level=0', 'Creatures', '1'), ('creatures.php?level=7', 'Creatures', '7'), ('creatures.php?q=silence', 'Creatures', 'all'),
                                         ('weaponeditor.php', 'Weapons', '0'), ('weaponeditor.php?level=4', 'Weapons', '4'), ('armoreditor.php?level=12', 'Armor', '12'), ('armoreditor.php?level=2147483647', 'Armor', '2147483647')):
            body = self.at(browser, address)
            self.assertEqual((heading, True), (title(body), f'<option value="{chosen}" selected>' in body), address)
        for address, heading, out in ((f'creatures.php?op=edit&creatureid={LONELINESS}', 'Loneliness', ('creatures.php?level=17', 'Creatures')), (f'creatures.php?op=edit&creatureid={LONELINESS}&level=3', 'Loneliness', ('creatures.php?level=3', 'Creatures')),
                                      ('masters.php?op=edit&id=5', 'Unélith', ('masters.php', 'Masters')), ('masters.php?op=edit', 'A New Master', ('masters.php', 'Masters')), ('weaponeditor.php?op=edit&id=5&level=0', 'Gardening Hoe', ('weaponeditor.php?level=0', 'Weapons')),
                                      ('weaponeditor.php?op=add', 'A New Weapon', ('weaponeditor.php?level=0', 'Weapons'))):
            body = self.at(browser, address)
            self.assertEqual((heading, out), (title(body), way(body)), address)
        # The choice of a set is posted, and leads to its address.
        self.at(browser, 'weaponeditor.php')
        hops = self.follow(browser, 'weaponeditor.php', {'level': '13'})
        self.assertEqual([('weaponeditor.php', 303), ('weaponeditor.php?level=13', 200)], [hop[:2] for hop in hops])
        # A form of before this task is refused whole: it has boxes this one hasn't.
        address, fields = self.sent(self.edit('creatures', SPIDER, browser))
        self.small(self.follow(browser, address, {k: v for k, v in fields.items() if k not in ('lives', 'fights')} | {'forest': '1', 'graveyard': '1', 'creatureaiscript': ''}), 400, TAKEN, 'creatures', 'creatures.php?level=1')

    # The pages around them ------------------------------------------------------------------------------------------

    def test_the_lists_of_masters_weapons_and_armor(self):
        browser = self.sign_in()
        body = self.at(browser, 'masters.php')
        self.assertEqual([{'name': row['creaturename'], 'line': f"Level {row['creaturelevel']}, {row['creatureweapon']}", 'at': f'masters.php?op=edit&id={i}', 'edit': f'masters.php?op=edit&id={i}', 'picture': f'assets/portraits/master/{i}.svg',
                           'more': [('Delete', f'masters.php?op=del&id={i}')]} for i, row in self.shipped['masters'].items()], listed(body))
        self.assertIn('You can change the names, weapons and messages of all of the Training Masters. It is suggested, that you do not toy around with this, unless you know what you are doing.', text(main(body)))
        self.assertEqual([], staff.WARNING.findall(body))
        for table, stat in (('weapons', 'damage'), ('armor', 'defense')):
            script = SCRIPT[table]
            for level in (0, 1, 12):
                body = self.at(browser, f'{script}?level={level}')
                self.assertEqual([{'name': row[NAMES[table]], 'line': f"{row[stat]} {stat}, {int(row['value']):,} gold", 'at': f'{script}?op=edit&id={i}&level={level}', 'edit': f'{script}?op=edit&id={i}&level={level}', 'picture': '',
                                   'more': [('Delete', f'{script}?op=del&id={i}&level={level}')]} for i, row in sorted(self.shipped[table].items(), key=lambda pair: int(pair[1][stat])) if int(row['level']) == level], listed(body))
                self.assertEqual([('0', 'No dragon kills (15)', level == 0), ('1', '1 dragon kill (15)', level == 1)] + [(str(n), f'{n} dragon kills (15)', n == level) for n in range(2, 13)] + [('13', '13 dragon kills (none)', False)],
                                 [(u(v), u(w), bool(c)) for v, c, w in re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', CHOICE.search(body)[1])])

    def test_names_with_color_codes_and_markup_are_text(self):
        """The longest name, weapon and words, markup and color codes: shown as text without the codes in the lists, titles, questions and lines, and whole in
        the boxes."""
        browser = self.sign_in()
        plain = '<b onclick="x">Red & "blue"</b>'
        self.query('UPDATE creatures SET creaturename=?,creatureweapon=?,creaturelose=?,createdby=? WHERE creatureid=?', [MARKUP, MARKUP, LONG, '`#Au`&thor', SPIDER])
        self.query('UPDATE masters SET creaturename=?,creatureweapon=? WHERE creatureid=1', [MARKUP, MARKUP])
        for table, ident in (('weapons', 1), ('armor', 1)):
            self.query(f'UPDATE {table} SET {NAMES[table]}=? WHERE {TABLES[table]}=1', [MARKUP])
        for table, ident, list_ in (('creatures', SPIDER, 'creatures.php'), ('masters', 1, 'masters.php'), ('weapons', 1, 'weaponeditor.php'), ('armor', 1, 'armoreditor.php')):
            with self.subTest(table=table):
                row = next(row for row in listed(self.at(browser, list_)) if row['name'] == plain)
                if table == 'creatures':
                    self.assertEqual(f'Level 1, {plain}. By Author', row['line'])
                body = self.edit(table, ident, browser)
                self.assertEqual(plain, title(body))
                self.assertIn(MARKUP, self.sent(body)[1].values())
                self.saved(self.save(browser, body), NOTHING, list_ + {'creatures': '?level=1', 'masters': ''}.get(table, '?level=0'))
                question = self.press_delete(browser, table, ident)
                self.assertIn(f'Delete {plain}?', u(re.search(r"<h2 id='rz-staff-question-title'>(.*?)</h2>", question)[1]))
                action, fields = self.sent(question, 'op=del')
                self.assertEqual(f'Deleted: {plain}.', done(self.follow(browser, action, fields)[-1][3]))

    def test_the_words_that_stand_for_others(self):
        """A line that opens on a master's page, with every code and what it gives, as Taunts has them."""
        browser = self.sign_in()
        body = self.at(browser, 'masters.php?op=edit&id=0')
        [fold] = [fold for fold in staff.FOLD.findall(main(body))]
        self.assertEqual(('', 'Words That Stand for Others', '%w is the player, %x their weapon'), tuple(map(u, fold[:3])))
        codes = re.search(r"<div class='rz-codes'>.*?</div>", fold[3], re.S)[0]
        taunts = re.search(r"<div class='rz-codes'>.*?</div>", self.at(browser, 'taunt.php?op=edit'), re.S)[0]
        self.assertEqual([u(code) for code in re.findall(r'<code>([^<]*)</code>', taunts)], [u(code) for code in re.findall(r'<code>([^<]*)</code>', codes)])
        self.assertEqual(taunts.replace('monster', 'master').replace('are supported (case', 'are supported in both speeches (case'), codes)

    def test_a_hosts_module_names_a_portraits_type(self):
        """A creature and a master without a portrait of their own have the one of the type a module names, else the unknown one, as in the fight."""
        self.query("INSERT INTO creatures (creatureid,creaturename,creatureweapon,creaturelevel,forest,graveyard) VALUES (900,'Host Thing','Claws',1,1,0),(901,'Grave Thing','Claws',1,0,1)")
        self.query("INSERT INTO masters (creatureid,creaturename,creatureweapon,creaturelevel,creaturehealth,creatureattack,creaturedefense) VALUES (90,'Host Master','Chalk',1,12,2,2)")
        browser = self.sign_in()
        picture = lambda address, name: next(row['picture'] for row in listed(self.at(browser, address)) if row['name'] == name)
        self.assertEqual(('assets/portraits/creature/fallback/unknown.svg', 'assets/portraits/creature/fallback/unknown.svg'), (picture('creatures.php', 'Host Thing'), picture('masters.php', 'Host Master')))
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [FIXTURE])
        for address, name, asked in (('creatures.php', 'Host Thing', None), ('creatures.php', 'Grave Thing', None), ('masters.php', 'Host Master', 'train 90'), ('creatures.php?op=edit&creatureid=900', None, 'forest 900'), ('creatures.php?op=edit&creatureid=901', None, 'graveyard 901')):
            shown = picture(address, name) if name else u(WHO.search(self.at(browser, address))[1])
            self.assertEqual('assets/portraits/creature/fallback/undead.svg', shown)
            if asked:
                self.assertEqual(asked, self.query("SELECT value FROM settings WHERE setting='fixture_portrait'")[0]['value'])

    # A module's settings for a creature -----------------------------------------------------------------------------

    def fold(self, body):
        """The fixture's line on a creature's page: (open, what it holds, what is in it); None without one."""
        found = re.search(r"<details class='rz-fold rz-sline' id=\"module-" + FIXTURE + r"\"( open)?><summary><b>([^<]*)</b>(?: <span>([^<]*)</span>)?</summary><div class='rz-sline-in'>(.*?)</div></details>", body, re.S)
        if not found:
            return None
        self.assertEqual('World <i>Fixture</i>', u(found[2]))
        return bool(found[1]), u(found[3]), found[4]

    def declare(self, on=True):
        """The fixture as a module with settings for creatures, on or off."""
        self.query("UPDATE modules SET active=?,infokeys='|name|prefs-creatures|' WHERE modulename=?", [int(on), FIXTURE])

    def tastes(self):
        return {int(row['objid']): row['value'] for row in self.query("SELECT objid,value FROM module_objprefs WHERE modulename=? AND objtype='creatures' AND setting='taste'", [FIXTURE])}

    def test_a_modules_settings_for_a_creature_stand_on_its_page(self):
        """Maintenance task 94: they had a page of their own, the old form, with two refusals in plain text. They are a line of the creature's page,
        saved with it in one press, as a mount's are: a value nobody changed is not written, a refusal keeps what was typed beside its box, and what
        somebody else changed meanwhile is told."""
        self.addCleanup(self.query, 'DELETE FROM module_objprefs WHERE modulename=?', [FIXTURE])
        browser = self.sign_in()
        box = f'{FIXTURE}-taste'
        page = f'creatures.php?op=edit&creatureid={SPIDER}'
        self.declare(False)
        # Off, only staff who manage modules may change it, as on a mount's page.
        closed = self.fold(self.at(self.sign_in(KEEPER), page))
        self.assertEqual((False, 'Turned off'), closed[:2])
        self.assertIn("only staff who manage modules", u(closed[2]))
        self.assertIn("What you set here counts once it's on.", u(self.fold(self.at(browser, page))[2]))
        self.declare()
        body = self.at(browser, page)
        self.assertNotIn('subop=module', body)
        self.assertEqual((False, 'How it tastes: salty'), self.fold(body)[:2])
        self.assertEqual(('salty', 'How it tastes'), (self.sent(body)[1][box], boxes(body)[box]['label']))
        # Unchanged, nothing is written; changed, the module's setting alone, and the creature's row stays as it is.
        self.saved(self.save(browser, body), NOTHING, 'creatures.php?level=1')
        self.assertEqual({}, self.tastes())
        self.saved(self.save(browser, self.at(browser, page), **{box: 'sweet'}), 'Saved: Big Hairy Spider.', 'creatures.php?level=1')
        self.assertEqual({SPIDER: 'sweet'}, self.tastes())
        self.assertEqual(self.shipped['creatures'], self.table('creatures'))
        self.assertEqual([f'Changed {FIXTURE} preferences for creatures {SPIDER}'],
                         [row['message'] for row in self.query("SELECT message FROM gamelog WHERE category='settings' AND message LIKE ?", [f'%{FIXTURE}%'])])
        # Refused beside its box, with everything typed, and nothing written.
        body = self.at(browser, page)
        hops = self.save(browser, body, creaturename='Typed', **{box: 'x' * 41})
        body = self.refused(hops, {box: 'Too long. It holds 40 bytes, and this has 41.'}, 'Big Hairy Spider')
        self.assertEqual(('Typed', 'x' * 41), (self.sent(body)[1]['creaturename'], self.sent(body)[1][box]))
        self.assertTrue(self.fold(body)[0], 'the refused box stands in an open line')
        self.assertEqual(({SPIDER: 'sweet'}, self.shipped['creatures']), (self.tastes(), self.table('creatures')))
        # Changed by somebody else since the page was opened: nothing is saved.
        body = self.at(browser, page)
        self.query("UPDATE module_objprefs SET value='bitter' WHERE modulename=? AND objid=?", [FIXTURE, SPIDER])
        hops = self.save(browser, body, **{box: 'sour'})
        self.assertEqual([409], [hop[1] for hop in hops])
        self.assertEqual(MEANWHILE, refusal(hops[-1][3])[0])
        self.assertEqual({SPIDER: 'bitter'}, self.tastes())
        # A new creature's page has it too, and what is typed there is stored for the creature that is added.
        body = self.at(browser, 'creatures.php?op=add&level=1')
        self.assertEqual('salty', self.sent(body)[1][box])
        self.save(browser, body, creaturename='Tasty Thing', **{box: 'spicy'})
        added = [ident for ident, row in self.table('creatures').items() if row['creaturename'] == 'Tasty Thing']
        self.assertEqual({SPIDER: 'bitter', added[0]: 'spicy'}, self.tastes())

    def test_deleting_a_creature_takes_its_modules_settings_with_it(self):
        """Maintenance task 94: they stayed stored. They go in the delete's own transaction, as a mount's do, and their cached values with
        them; another creature's stay, and another kind's with the same number."""
        self.addCleanup(self.query, 'DELETE FROM module_objprefs WHERE modulename=?', [FIXTURE])
        self.declare()
        for kind, ident in (('creatures', SPIDER), ('creatures', LONELINESS), ('mounts', SPIDER)):
            self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES (?,?,'taste',?,'sweet')", [FIXTURE, kind, ident])
        stored = lambda: sorted((row['objtype'], int(row['objid'])) for row in self.query('SELECT objtype,objid FROM module_objprefs WHERE modulename=?', [FIXTURE]))
        # The data cache on, with a value of each creature cached. A second server on a tree of its own, whose configuration file is written once: the
        # class's server may go on with its compiled copy of a rewritten one for two seconds.
        work = tempfile.TemporaryDirectory(prefix='resurrection-cached-')
        self.addCleanup(work.cleanup)
        cache = tempfile.TemporaryDirectory(prefix='resurrection-cache-')
        self.addCleanup(cache.cleanup)
        os.chmod(cache.name, 0o777)
        config, tree = Path(work.name) / 'dbconnect.php', Path(work.name) / 'tree'
        now = (self.config.read_text().replace('$DB_USEDATACACHE = 0;', '$DB_USEDATACACHE = 1;')
               .replace("$DB_DATACACHEPATH = '';", '$DB_DATACACHEPATH = ' + json.dumps(cache.name) + ';'))
        self.assertIn('$DB_USEDATACACHE = 1;', now)
        config.write_text(now)
        tree.mkdir()
        for entry in self.tree.iterdir():
            if entry.name != 'dbconnect.php':
                os.symlink(entry, tree / entry.name)
        os.symlink(config, tree / 'dbconnect.php')
        os.chmod(work.name, 0o755)
        os.chmod(tree, 0o755)
        arguments = [self.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(self.error_log), '-d', 'error_reporting=-1',
                     '-d', 'session.save_path=' + str(self.sessions), '-d', 'session.gc_probability=0', *self.mail.args()]
        environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
        server, self.port = start_php_server(arguments, tree, tree, environment, Path(work.name) / 'server.out')
        self.addCleanup(server.wait, 10)
        self.addCleanup(server.terminate)
        kept, gone = (Path(cache.name) / f'datacache_objpref-creatures-{ident}-taste-{FIXTURE}' for ident in (LONELINESS, SPIDER))
        for entry in (kept, gone):
            entry.write_text('s:5:"sweet";')
        browser = self.sign_in()
        body = self.press_delete(browser, 'creatures', SPIDER, 'creatures.php?level=1')
        self.assertEqual([('creatures', LONELINESS), ('creatures', SPIDER), ('mounts', SPIDER)], stored(), 'the question deletes nothing')
        self.assertTrue(gone.exists())
        action, fields = self.sent(body, 'op=del')
        self.saved(self.follow(browser, action, fields), 'Deleted: Big Hairy Spider.', 'creatures.php?level=1')
        self.assertNotIn(SPIDER, self.table('creatures'))
        self.assertEqual([('creatures', LONELINESS), ('mounts', SPIDER)], stored())
        self.assertEqual((False, True), (gone.exists(), kept.exists()))

    def test_the_old_address_of_a_creatures_settings_leads_to_their_line(self):
        """As a mount's (maintenance task 81): a GET leads to the creature's page, open at the module's line; a form sent there is refused with
        the way back, and writes nothing. What is no address of it is the editor's own refusal, in the frame."""
        self.declare()
        browser = self.sign_in()
        there = f'creatures.php?op=edit&creatureid={SPIDER}&open={FIXTURE}#module-{FIXTURE}'
        for op in ('edit', 'save'):
            old = f'creatures.php?op={op}&subop=module&creatureid={SPIDER}&module={FIXTURE}'
            with self.subTest(op=op):
                hops = self.open(browser, old)
                self.assertEqual([(old, 303), (there, 200)], [hop[:2] for hop in hops])
                self.assertTrue(self.fold(hops[-1][3])[0])
                fields = self.sent(hops[-1][3])[1]
                with self.lock:
                    self.allow(old)
                self.small(self.follow(browser, old, {'csrf_token': fields['csrf_token'], 'action_token': 'f' * 64, 'taste': 'forged'}), 409, EXPIRED, 'creatures', 'creatures.php?level=1')
                with self.lock:
                    self.allow(old)
                self.assertEqual(403, browser.request(old, {'taste': 'forged'})[0])
                self.assertEqual({}, self.tastes())
        for address in (f'creatures.php?op=edit&subop=module&module={FIXTURE}', f'creatures.php?op=del&subop=module&creatureid={SPIDER}&module={FIXTURE}',
                        f'creatures.php?op=edit&subop=other&creatureid={SPIDER}', f'creatures.php?op=edit&subop=module&creatureid={SPIDER}&module={FIXTURE}&objtype=mounts'):
            with self.subTest(address=address):
                self.small(self.open(browser, address), 400, ADDRESS, 'creatures', 'creatures.php?level=1')

    def test_who_may_open_and_press_what(self):
        """Each flag alone: the pages it opens and the presses it may make are the ones it had; everything else is the staff gate's answer, a page or a press."""
        pages = {'creatures': ['creatures.php', f'creatures.php?op=edit&creatureid={SPIDER}', 'creatures.php?op=add&level=1'], 'masters': ['masters.php', 'masters.php?op=edit&id=1', 'masters.php?op=edit&id=0'],
                 'weapons': ['weaponeditor.php', 'weaponeditor.php?op=edit&id=1&level=0', 'weaponeditor.php?op=add&level=0'], 'armor': ['armoreditor.php', 'armoreditor.php?op=edit&id=1&level=0', 'armoreditor.php?op=add&level=0']}
        presses = ['creatures.php?op=save&level=1', f'creatures.php?op=del&creatureid={SPIDER}&level=1', 'creatures.php?op=search', 'masters.php?op=save&id=1', 'masters.php?op=del&id=1', 'weaponeditor.php?op=save&level=0', 'weaponeditor.php?op=del&id=1&level=0',
                   'armoreditor.php?op=save&level=0', 'armoreditor.php?op=del&id=1&level=0', 'weaponeditor.php', 'armoreditor.php']
        for flag, opens in (('SU_EDIT_CREATURES', ('creatures', 'masters')), ('SU_EDIT_EQUIPMENT', ('weapons', 'armor')), ('SU_RAW_SQL', ()), ('SU_MEGAUSER', ()), ('SU_EDIT_USERS', ()), ('SU_EDIT_MOUNTS', ()), ('SU_EDIT_CONFIG', ()), ('SU_MANAGE_MODULES', ()), (None, ())):
            self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [self.flags[flag] if flag else 0, self.accounts[ARMS]])
            browser = self.sign_in(ARMS)
            with self.subTest(flag=flag):
                for table, addresses in pages.items():
                    for address in addresses:
                        self.assertEqual(200 if table in opens else 403, self.follow_to(browser, address), address)
                for address in presses:
                    mine = {'creatures': 'creatures', 'masters': 'masters', 'weaponeditor': 'weapons', 'armoreditor': 'armor'}[address.split('.')[0]] in opens
                    with self.lock:
                        self.allow(address, ARMS)
                    status, _, body = browser.request(address, {'creaturename': 'Forged', 'name': 'Forged', 'weaponname': 'Forged', 'level': '1', 'confirmed': '1'})
                    if mine:
                        # Theirs to press: what stops it is the form it lacks (a find and a choice are none).
                        self.assertIn(status, (303, 400, 403), address)
                        self.assertNotIn('This action is not authorized.', body)
                    else:
                        self.assertEqual((403, 'This action is not authorized.'), (status, body), address)
        for table in TABLES:
            self.assertEqual(self.shipped[table], self.table(table))

    def test_an_older_template_and_the_safe_frame_have_whole_pages(self):
        """With a host's own copy of an older template, and with one that is refused: the first press, the way out, every box, a refused save and a done one."""
        for frame in (lambda: self.older_template('wayout|staff|pagenav', 5), self.safe_frame):
            with frame():
                browser = self.sign_in()
                for list_, address, box in (('creatures.php', f'creatures.php?op=edit&creatureid={SPIDER}', 'creaturename'), ('masters.php', 'masters.php?op=edit&id=1', 'name'), ('weaponeditor.php', 'weaponeditor.php?op=edit&id=1&level=0', 'weaponname')):
                    body = self.at(browser, list_)
                    self.assertIn('>Add One</a>', body)
                    self.assertGreater(len(listed(body)), 5)
                    body = self.at(browser, address)
                    self.assertRegex(body, r'href="' + re.escape(list_) + r'(?:\?level=\d)?"')
                    self.assertIn(box, self.sent(body)[1])
                    hops = self.save(browser, body, **{box: ''})
                    self.assertEqual(400, hops[-1][1])
                    self.assertEqual(1, len(refusal(hops[-1][3])[1]))
                    self.assertEqual([303, 200], [hop[1] for hop in self.save(browser, self.at(browser, address))])


if __name__ == '__main__':
    unittest.main()
