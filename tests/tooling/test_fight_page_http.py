"""The fight page (maintenance task 52; docs/UI-DESIGN-SPEC.md, "The fight page"): the forest's, the road's, a master's, a
torment, a player's and the Green Dragon's, played over HTTP as a player plays them.

- The page's order, the cards with what the request changed, this round's lines, and the keys of the buttons.
- A form sent twice gets the same answer: the page its first press gave, with a 409, and nothing done or saved.
- A refusal while a fight is stored leads back to that fight, whichever route refuses.
- A target turns you to a foe and does nothing else.
- The lines a fight prints itself are in the text color, a name in its own; and a player who falls has a fallen foe's card
  (maintenance task 83).
- The first press of every kind of round works when a module changes the player as the page ends; what a buff does without words
  is done and not said; and a group's own line says its number (maintenance task 89).

As test_new_day_http.py: the fixtures of test_account_recovery_http.py, on a symlinked copy of the tree, with the game's
clock pinned to a day that has just begun, and put back. The dice are fixed: a module seeds them from a setting when a
request begins. What a round did is read from the account before and after it, never from the page alone.
"""
import html
import json
import os
import re
import subprocess
import tempfile
import unittest
from contextlib import contextmanager
from html.parser import HTMLParser
from pathlib import Path

import test_account_pages_http as pages
import test_account_recovery_http as recovery
from loopback_server import start_php_server
from php_runtime import PHP_STRICT, php_line
from test_account_mail_http import text

ROOT, PASSWORD = recovery.ROOT, recovery.PASSWORD
MODULES = ['cities', 'racedwarf', 'raceelf', 'racehuman', 'racetroll', 'specialtydarkarts', 'specialtymysticpower', 'specialtythiefskills', 'gallery']
FIXTURE = 'resurrectionfightfixture'
SETTINGS = {'forestchance': 0, 'gravechance': 0, 'multichance': 0, 'autofight': 0, 'autofightfull': 0, 'pvp': 1, 'pvpimmunity': 5, 'maxattacks': 4, 'instantexp': 0,
            'enablecompanions': 1, 'fixture_fight_seed': 1, 'fixture_fight_line': 0, 'fixture_fight_nav': 0, 'fixture_fight_gives': ''}
ROAD = 'runmodule.php?module=cities&op='
# What an older copy of the template has of its own (older_template()).
OLDER = "<!--A host's own copy of an older template-->"
CREDITS = ('Eric Stevens', 'creativecommons.org', 'https://jimlunsford.com', 'https://phoenix233.com')
MINUS = '\u2212'
ETTIN, STEAM = 304, 62
# Each kind of fight: the type its route stores, its page's title, and where its stored fight is shown.
KINDS = {'forest': ('forest', 'The Forest', 'forest.php?op=fight'), 'road': ('travel', "You've been waylaid!", ROAD + 'fight'),
         'master': ('train', "Bluspring's Warrior Training", 'train.php?op=fight'), 'torment': ('graveyard', 'The Graveyard', 'graveyard.php?op=fight'),
         'player': ('pvp', 'PvP Combat!', 'pvp.php'), 'dragon': ('dragon', 'The Green Dragon!', 'dragon.php')}
FIGHT = {'forest': 'forest.php?op=fight', 'road': ROAD + 'fight', 'master': 'train.php?op=fight', 'torment': 'graveyard.php?op=fight',
         'player': 'pvp.php?op=fight', 'dragon': 'dragon.php?op=fight'}
RUN = {'forest': 'forest.php?op=run', 'road': ROAD + 'run', 'torment': 'graveyard.php?op=run'}
SPECIAL = {'forest': 'forest.php?op=specialty', 'road': ROAD + 'specialty', 'dragon': 'dragon.php?op=specialty'}
# How each says it is won or lost: the forest, the road and a torment with the answer, over the round's lines, and what to do
# next under it (maintenance tasks 53 and 62; test_forest_page_http.py and test_dead_pages_http.py have what they say), the
# others with the block under the lines.
WON = {kind: '<section class="rz-answer" role="status">' if kind in ('forest', 'road', 'master', 'torment', 'dragon') else 'rz-battle-result-victory' for kind in KINDS}
LOST = {kind: '<section class="rz-answer rz-answer-lost" role="status">' if kind in ('forest', 'road', 'master', 'torment', 'dragon') else 'rz-battle-result-defeat' for kind in KINDS}


def said(body):
    """A page's main part as a reader sees it."""
    return re.sub(r'\s+([.,;:?!)])', r'\1', text(body[body.index('<h1'):body.index('</main>')])).strip()


def plain(markup):
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', '', markup))).strip()


def cards(body):
    """Each fighter's card, in the page's order."""
    found = []
    for kind, state, card in re.findall(r'<section class="rz-fighter rz-fighter-(player|companion|foe)([^"]*)">(.*?)</section>', body, re.S):
        first = lambda pattern: next(iter(re.findall(pattern, card, re.S)), None)  # noqa: E731
        found.append({'kind': kind, 'state': state.split(), 'name': plain(first(r'<h2 class="rz-fighter-name">(.*?)</h2>')), 'sub': plain(first(r'<p class="rz-fighter-sub">(.*?)</p>') or ''),
                      'label': plain(first(r'rz-fighterbar-label">(.*?)</span>')), 'hp': plain(first(r'rz-fighterbar-value">(.*?)</b>')),
                      'change': first(r'<span class="rz-fighter-change rz-fighter-(lost|gained)">'), 'number': html.unescape(first(r'rz-fighter-change[^>]*>([^<]*)<') or ''),
                      'fill': first(r'rz-fighterbar-fill rz-fill-(\d+)'), 'was': first(r'rz-fighterbar-was rz-fill-(\d+)'), 'mark': first(r'rz-fighter-mark">([^<]*)<'),
                      'pick': first(r'<form[^>]*class="rz-fighter-pick">(.*?)</form>'), 'src': (first(r'<img class="rz-fighter-portrait" src="([^"?]+)') or ''),
                      'alt': html.unescape(first(r'<img class="rz-fighter-portrait"[^>]* alt="([^"]*)"') or '')})
    return found


def lines(body):
    """This round's lines as the page prints them, as HTML."""
    log = re.search(r'<section class="rz-battle-log".*?</section>', body, re.S)
    return [] if log is None else [line.strip() for line in re.findall(r'<div class="rz-battle-line">(.*?)</div>\n(?=<div class="rz-battle-line">|</div>|</li>)', log.group(0), re.S)]


class Words(HTMLParser):
    """A page's words, each run of them with the elements it stands in: (the words, [(the element's number, its name, its classes)])."""
    VOID = {'br', 'img', 'input', 'hr', 'meta', 'link', 'wbr', 'source'}

    def __init__(self, page):
        super().__init__(convert_charrefs=True)
        self.inside, self.found, self.number = [], [], 0
        self.feed(page)
        self.close()

    def handle_starttag(self, tag, attrs):
        if tag not in self.VOID:
            self.number += 1
            self.inside.append((self.number, tag, (dict(attrs).get('class') or '').split()))

    def handle_endtag(self, tag):
        while any(name == tag for _, name, _ in self.inside) and self.inside.pop()[1] != tag:
            pass

    def handle_data(self, data):
        self.found.append((data, list(self.inside)))


def runs(page, says):
    """How the page prints its one line that says these words: that line's runs of words, each (the words, the color of its own that it
    has, a color code's class, or None for the text's, whether it is bold). A line is the innermost block round its words; a color
    from outside the block is the line's all the same."""
    blocks = {}
    for data, inside in Words(page).found:
        block = next((number for number, name, _ in reversed(inside) if name in ('div', 'p', 'li', 'section', 'main', 'body')), 0)
        color = next((name for _, _, names in reversed(inside) for name in names if re.fullmatch('col[A-Za-z]+|navhi', name)), None)
        blocks.setdefault(block, []).append([re.sub(r'\s+', ' ', data), color, any(name in ('b', 'strong') for _, name, _ in inside)])
    lines = []
    for block in blocks.values():
        line = []
        for data, color, bold in block:
            if line and (line[-1][1:] == [color, bold] or data == ' '):
                line[-1][0] = re.sub(r'\s+', ' ', line[-1][0] + data)
            elif data != ' ':
                line.append([data, color, bold])
        if says in ''.join(run[0] for run in line):
            line[0][0] = line[0][0].lstrip()
            line[-1][0] = line[-1][0].rstrip()
            lines.append([tuple(run) for run in line])
    if len(lines) != 1:
        raise AssertionError(f'{len(lines)} lines say {says!r}: {lines}')
    return lines[0]


def shown(value):
    return max(0, round(float(value)))


class FightPageHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting'):
        locals()[_name] = recovery.AccountRecoveryHttpTests.__dict__[_name]
    del _name
    put_clock = pages.AccountPagesHttpTests.__dict__['put_clock']

    @classmethod
    def setUpClass(cls):
        cls.worker = None
        pages.AccountPagesHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.kept_settings = cls.query('SELECT setting,value FROM settings')
        cls.kept_modules = cls.query('SELECT modulename,active FROM modules')
        cls.kept_module_settings = cls.query('SELECT modulename,setting,value FROM module_settings')
        cls.fixture = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.fixture.open('x') as file:
            file.write("<?php\nfunction " + FIXTURE + "_getmoduleinfo(){return ['name'=>'Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}\n"
                       "function " + FIXTURE + "_dohook($hook,$args){\n if ($hook==='everyhit') mt_srand((int)getsetting('fixture_fight_seed',1));\n"
                       " if ($hook==='battle' && (int)getsetting('fixture_fight_line',0)===1) output(\"`5The fixture`0 `^glows`0 for 3 points of damage!`n\");\n"
                       " if ($hook==='battle' && (int)getsetting('fixture_fight_line',0)===2) output(\"`5The fixture hums.`n\");\n"
                       " if ($hook==='footer-forest' && getsetting('fixture_fight_nav',0)) addnav('F?Fixture Place','village.php');\n"
                       " if ($hook==='everyfooter') " + FIXTURE + "_gives((string)getsetting('fixture_fight_gives',''));\n return $args;\n}\n"
                       "function " + FIXTURE + "_gives($what){\n global $session;\n if ($what==='' || empty($session['user']['acctid'])) return;\n"
                       " if ($what==='buff') apply_buff('fixture',['name'=>'`5Fixture`0','rounds'=>-1,'atkmod'=>1.01+(int)$session['user']['gold']/1000,'schema'=>'module-fixture']);\n"
                       " else $session['user'][$what]+=7;\n}\n")
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in ('everyhit', 'battle', 'footer-forest', 'everyfooter'):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,0,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        cls.today = cls.game('echo gmdate("Y-m-d",gametime());')
        cls.creatures = {int(row['creatureid']): row for row in cls.query('SELECT * FROM creatures WHERE creatureid IN (?,?)', [ETTIN, STEAM])}

    @classmethod
    def tearDownClass(cls):
        try:
            cls.fixture.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            try:
                pages.AccountPagesHttpTests.__dict__['tearDownClass'].__func__(cls)
            finally:
                cls.worker.stdin.close()
                cls.worker.wait(timeout=10)
                cls.worker.stdout.close()
                cls.worker.stderr.close()

    def setUp(self):
        self.query('UPDATE modules SET active=(modulename IN (' + ','.join('?' * (len(MODULES) + 1)) + '))', [*MODULES, FIXTURE])
        for name, value in SETTINGS.items():
            self.setting(name, value)
        self.query("DELETE FROM module_settings WHERE modulename='cities'")
        for name, value in (('safechance', 100), ('dangerchance', 100), ('travelspecialchance', 0), ('allowance', 3), ('coward', 1)):
            self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('cities',?,?)", [name, str(value)])

    def tearDown(self):
        ids = ','.join(str(i) for i in self.made) or '0'
        for table, column in [('module_userprefs', 'userid'), ('news', 'accountid'), ('debuglog', 'actor'), ('mail', 'msgto'), ('accounts_output', 'acctid'), ('accounts', 'acctid')]:
            self.query(f'DELETE FROM {table} WHERE {column} IN ({ids})')
        self.made.clear()
        was = {row['setting']: row['value'] for row in self.kept_settings}
        for row in self.query('SELECT setting,value FROM settings'):
            if row['setting'] not in was:
                self.query('DELETE FROM settings WHERE setting=?', [row['setting']])
            elif was[row['setting']] != row['value']:
                self.setting(row['setting'], was[row['setting']])
        self.query('DELETE FROM module_settings')
        for row in self.kept_module_settings:
            self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', list(row.values()))
        active = [row['modulename'] for row in self.kept_modules if int(row['active'])]
        self.query('UPDATE modules SET active=(modulename IN (' + ','.join('?' * (len(active) + 1)) + '))', [*active, FIXTURE])
        log = self.error_log.read_text()
        self.error_log.write_text('')
        self.assertEqual('', log)

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def ask(cls, what, *parameters):
        """One lasting PHP process answers every query and reads and writes PHP's stored values: this file asks thousands."""
        if cls.worker is None:
            code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG'); db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME);"
                    " while (($line = fgets(STDIN)) !== false) { [$what, $given] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);"
                    " if ($what === 'serialize') $answer = serialize($given[0]); elseif ($what === 'unserialize') $answer = unserialize($given[0], ['allowed_classes' => false]);"
                    " else { $rows = db_query($what, true, $given); $answer = is_array($rows) ? $rows : []; }"
                    " echo json_encode($answer, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION), \"\\n\"; }")
            cls.worker = subprocess.Popen([cls.php, '-r', PHP_STRICT + code], stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True,
                                          env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
        cls.worker.stdin.write(json.dumps([what, list(parameters)]) + '\n')
        cls.worker.stdin.flush()
        return json.loads(php_line(cls.worker, what))

    @classmethod
    def query(cls, sql, parameters=()):
        return cls.ask(sql, *parameters)

    @classmethod
    def game(cls, code):
        """PHP over the game's settings and clock, in the served tree."""
        return cls.php_eval("define('RESURRECTION_ENTRY',true);chdir(" + json.dumps(str(cls.tree)) + ");require 'dbconnect.php';require 'lib/dbwrapper_pdo.php';"
                            "require 'lib/datacache.php';require 'lib/settings.php';require 'lib/datetime.php';db_connect($DB_HOST,$DB_USER,$DB_PASS);db_select_db($DB_NAME);" + code)

    def serialized(self, value):
        """A value as PHP stores it: JSON's objects are PHP's arrays."""
        return self.ask('serialize', value)

    def read(self, stored):
        return self.ask('unserialize', stored) if stored else {}

    def put(self, acctid, **fields):
        self.query('UPDATE accounts SET ' + ','.join(f'`{k}`=?' for k in fields) + ' WHERE acctid=?', [*fields.values(), acctid])

    def player(self, login, prefs=(), **fields):
        """A signed-in player who can fight anywhere, hard to kill and slow to kill, unless `fields` say otherwise."""
        values = dict(race='Human', specialty='MP', age=20, level=8, hitpoints=500, maxhitpoints=500, attack=16, defense=16, gold=100, turns=10, experience=4980, weapon='Broadsword',
                      armor='Chain Mail', location='Degolburg', lastnewday=self.today, soulpoints=90, gravefights=10, deathpower=50, playerfights=10, alive=1)
        acctid = self.account(login)
        self.put(acctid, **{**values, **fields})
        for module, name, value in [('specialtymysticpower', 'skill', 9), ('specialtymysticpower', 'uses', 9), *prefs]:
            self.query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', [module, name, acctid, str(value)])
        client, status, _ = self.sign_in(login, PASSWORD)
        self.assertEqual(303, status)
        client.acctid = acctid
        # A new account's first page fills in what its forms are bound to.
        self.allow(acctid, 'news.php')
        self.assertEqual(200, client.request('news.php')[0])
        return client

    def foe(self, creature, health, most, **more):
        row = {key: (int(value) if str(value).isdigit() else value) for key, value in self.creatures[creature].items()}
        row.update({'creatureaiscript': '', 'creaturehealth': health, 'creaturemaxhealth': most, 'playerstarthp': 500, 'diddamage': 0, 'dead': health <= 0, 'istarget': False}, **more)
        return {key: value for key, value in row.items() if value is not None}

    def stored_fight(self, client, kind, *foes, **fields):
        """A fight the forest or the road stored: these foes, the first the target unless one says so."""
        foes = list(foes)
        if not any(foe['istarget'] for foe in foes):
            foes[0]['istarget'] = True
        self.put(client.acctid, badguy=self.serialized({'enemies': foes, 'options': {'type': KINDS[kind][0], 'maxattacks': 4, 'didsurprise': 1, 'encounter': '0123456789abcdef' * 2}}), **fields)
        if kind == 'road':
            self.journey(client)

    def journey(self, client):
        for name, value in (('paidcost', 1), ('destination', 'Qexelcrag')):
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('cities',?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)", [name, client.acctid, str(value)])

    def change_foe(self, client, **values):
        """The stored foe with these values, as a fight that has gone on so far would have them."""
        state = self.read(self.row(client)['badguy'])
        if 'creaturename' in state:
            state.update(values)
        else:
            state['enemies'][0].update(values)
        self.put(client.acctid, badguy=self.serialized(state))

    def row(self, client):
        return self.query('SELECT * FROM accounts WHERE acctid=?', [client.acctid])[0]

    def foes(self, client):
        return self.read(self.row(client)['badguy']).get('enemies', [])

    def everything(self, client):
        """All of the player that a page could change, the kept page and where they may go included."""
        return {'account': self.row(client), 'kept': self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid]),
                'prefs': self.query('SELECT modulename,setting,value FROM module_userprefs WHERE userid=? ORDER BY modulename,setting', [client.acctid]),
                'settings': self.query("SELECT setting,value FROM settings WHERE setting NOT LIKE 'fixture%' ORDER BY setting"),
                'modules': self.query('SELECT modulename,setting,value FROM module_settings ORDER BY modulename,setting'),
                'news': self.query('SELECT * FROM news ORDER BY newsid'), 'mail': self.query('SELECT * FROM mail ORDER BY messageid'),
                'log': self.query('SELECT * FROM debuglog ORDER BY id')}

    def seed(self, number):
        self.setting('fixture_fight_seed', number)

    # Pages ----------------------------------------------------------------------------------------------------------

    def page(self, answer, status=200, title=None):
        """A whole page: its status, its title once, the credits, no PHP message and no missing part."""
        found, headers, body = answer
        self.assertEqual(status, found, text(body)[:1500])
        self.assertIn('</html>', body)
        for credit in CREDITS:
            self.assertIn(credit, body)
        if getattr(self, 'older', False):
            self.assertIn(OLDER, body, 'not of the older template')
        self.assertNotRegex(body, r'(?i)fatal error|warning:|deprecated:|notice:|template part was not found|piece was not found')
        self.assertNotRegex(body, r'<[^>]+ (?:style|on[a-z]+)=')
        if title is not None:
            self.assertEqual([title], [html.unescape(name) for name in re.findall(r'<h1[^>]*>([^<]*)</h1>', body)], said(body)[:600])
        return body

    @contextmanager
    def older_template(self, parts, least, change=lambda template: template):
        """The game with a host's own copy of the template, which lacks the parts whose names begin so, more than `least` of them, and has what `change` makes of the rest:
        every player signed in here meets it, and page() asks each page for its mark. It has a server and a tree of its own
        (maintenance task 54): PHP keeps for two minutes where a path leads, so a server that has served a page went on reading
        the folder it knew when a test put another in its place."""
        template = (ROOT / 'templates/resurrection.htm').read_text()
        older = change(re.sub(r'(?m)^<!--!(?:' + parts + r')[a-z]*-->.*\n', '', template))
        self.assertLess(older.count('<!--!'), template.count('<!--!') - least)
        older = older.replace('</html>', OLDER + '</html>')
        with tempfile.TemporaryDirectory(prefix='resurrection-older-template-') as work:
            tree = Path(work) / 'tree'
            tree.mkdir()
            for entry in self.tree.iterdir():
                if entry.name != 'templates':
                    (tree / entry.name).symlink_to(entry.readlink())
            (tree / 'templates').mkdir()
            (tree / 'templates' / 'resurrection.htm').write_text(older)
            arguments = [self.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(self.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(self.sessions), *self.mail.args()]
            server, port = start_php_server(arguments, tree, tree, {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}, Path(work) / 'server.out')
            kept, self.port, self.older = self.port, port, True
            try:
                yield
            finally:
                self.port, self.older = kept, False
                server.terminate()
                server.wait(timeout=10)

    def show(self, client, address, title=None):
        self.allow(client.acctid, address)
        return self.page(client.request(address), 200, title)

    def form(self, body, address, **values):
        """The fields of the page's form that posts to `address`, with these values, else with no field but the tokens."""
        for action, part in re.findall(r'<form method="POST" action="([^"]+)"[^>]*>(.*?)</form>', body, re.S):
            fields = {name: html.unescape(found) for name, found in re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', part)}
            if html.unescape(action).startswith(address) and {k: v for k, v in fields.items() if k not in ('csrf_token', 'action_token')} == values:
                return html.unescape(action), fields
        self.fail(f'no form for {address} {values}: ' + said(body)[:900])

    def actions(self, body):
        return [html.unescape(action) for action in re.findall(r'<form method="POST" action="([^"]+)"', body)]

    def press(self, client, body, address, **values):
        """A good press: (the request, the page)."""
        request = self.form(body, address, **values)
        return request, self.page(client.request(*request))

    def begin(self, kind, login, **fields):
        """The page that begins a fight of this kind, by its own form: (client, the request, the page)."""
        if kind == 'forest':
            client = self.player(login, **fields)
            body = self.show(client, 'forest.php?op=search')
            return (client, *self.press(client, body, 'forest.php?op=search', type=''))
        if kind == 'road':
            client = self.player(login, **fields)
            address = ROAD + 'travel&city=Qexelcrag'
            for seed in range(1, 40):
                self.seed(seed)
                body = self.show(client, address)
                request = self.form(body, address)
                status, _, answer = client.request(*request)
                if status == 200:
                    return client, request, self.page((200, None, answer))
                # Arrived unharmed: back to the capital, and the dice again.
                self.assertEqual(302, status)
                self.query("DELETE FROM module_userprefs WHERE modulename='cities' AND userid=?", [client.acctid])
                self.put(client.acctid, location='Degolburg', turns=10)
            self.fail('never waylaid')
        if kind == 'master':
            client = self.player(login, **{'experience': 99999, **fields})
            body = self.show(client, 'train.php')
            return (client, *self.press(client, body, 'train.php?op=challenge'))
        if kind == 'torment':
            client = self.player(login, **{'alive': 0, 'hitpoints': 0, 'soulpoints': 90, **fields})
            body = self.show(client, 'graveyard.php')
            return (client, *self.press(client, body, 'graveyard.php?op=search'))
        if kind == 'player':
            victim = self.account(login + 'Foe')
            self.put(victim, race='Elf', level=8, hitpoints=400, maxhitpoints=400, attack=16, defense=16, weapon='Rusty Halberd', age=20, experience=9000, gold=70, alive=1,
                     location='Degolburg', loggedin=0, pvpflag='2000-01-01 00:00:00', lastnewday=self.today)
            client = self.player(login, **fields)
            address = f'pvp.php?act=attack&name={victim}'
            body = self.show(client, address)
            return (client, *self.press(client, body, address))
        client = self.player(login, **{'level': 15, 'hitpoints': 5000, 'maxhitpoints': 5000, 'attack': 40, 'defense': 40, **fields})
        body = self.show(client, 'dragon.php')
        return (client, *self.press(client, body, 'dragon.php?op=begin'))

    def until(self, prepare, press, ended):
        """The first seed whose press ends as asked: what `press` gave."""
        for seed in range(1, 60):
            self.seed(seed)
            answer = press(prepare())
            if ended(answer[-1]):
                return answer
        self.fail('no seed gives it')

    # The page's order and its cards -------------------------------------------------------------------------------------

    def order(self, body):
        """The parts of the battle screen, in the page's order."""
        screen = body[body.index('<div class="rz-battle">'):body.index('</main>')]
        names = {'rz-fighters': 'cards', 'rz-fightbar': 'bar', 'rz-battle-log': 'lines', 'rz-battle-result': 'result', 'rz-battle-after': 'result', 'rz-answer': 'result',
                 'rz-next-ways': 'next', 'rz-newmaster': 'master', 'rz-placebar': 'places', 'rz-battle-group-special': 'special', 'rz-battle-group-auto': 'auto', 'rz-battle-group-other': 'other'}
        found = [names[name] for name in re.findall(r'class="(?:rz-battle-group |rz-next |rz-fightbar (?=rz-placebar))?(rz-fighters|rz-fightbar|rz-placebar|rz-battle-log|rz-battle-result|rz-battle-after|'
                                                    r'rz-answer|rz-next-ways|rz-newmaster|rz-battle-group-[a-z]+)[" ]', screen)]
        self.assertEqual(len(set(found)), len(found), found)
        return found

    def test_the_order_of_every_fights_page(self):
        for name in ('autofight', 'autofightfull'):
            self.setting(name, 1)
        for kind, (_, title, _) in KINDS.items():
            with self.subTest(kind=kind):
                client, _, body = self.begin(kind, 'Order' + kind)
                groups = ['special'] if kind in SPECIAL else []
                self.page((200, None, body), 200, title)
                # Automatic fighting right under Fight and Run (maintenance task 89b; under the lines until then).
                self.assertEqual(['cards', 'bar', 'auto', 'lines', *groups], self.order(body))
                request, body = self.press(client, body, FIGHT[kind])
                self.assertEqual(['cards', 'bar', 'auto', 'lines', *groups], self.order(body))
                # The picture is a strip, but for the Green Dragon's.
                self.assertEqual(kind != 'dragon', ' rz-main-fight' in re.search(r'<main class="([^"]*)"', body).group(1))
                # Fight first, the one gold button, then Run where the fight has one.
                bar = re.search(r'<div class="rz-fightbar">(.*?)</div>', body, re.S).group(1)
                self.assertEqual([FIGHT[kind]] + ([RUN[kind]] if kind in RUN else []), [re.sub('&inn=1', '', action) for action in self.actions(bar)])
                self.assertEqual(1, body.count('rz-button-primary'))
                # A page that only shows the stored fight has the cards and the buttons, and no line and no number of a round.
                body = self.show(client, KINDS[kind][2], title)
                self.assertEqual(['cards', 'bar', *([] if kind == 'player' else ['auto']), *groups], self.order(body))
                self.assertEqual(['player', 'foe'], [card['kind'] for card in cards(body)])
                self.assertEqual([None, None], [card['change'] for card in cards(body)])

    def test_a_superusers_actions_come_last(self):
        client, _, body = self.begin('dragon', 'OrderStaff', superuser=0x100000)  # SU_DEVELOPER, checked below
        if 'godmode' not in body:
            self.put(client.acctid, superuser=int(self.game("require 'lib/constants.php';echo SU_DEVELOPER;")))
            body = self.show(client, 'dragon.php')
        self.assertEqual(['cards', 'bar', 'special', 'other'], [part for part in self.order(body) if part != 'lines'])

    def test_what_the_page_said_before_the_fight_opens_the_lines(self):
        client = self.player('OpensLines')
        def prepare():
            self.stored_fight(client, 'forest', self.foe(ETTIN, 300, 300), hitpoints=500)
            return self.show(client, 'forest.php?op=fight')
        _, body = self.until(prepare, lambda page: self.press(client, page, RUN['forest']), lambda page: 'You failed to flee your opponent!' in page)
        self.assertEqual(['cards', 'bar', 'lines', 'special'], self.order(body))
        self.assertEqual('You failed to flee your opponent!', plain(lines(body)[0]))
        self.assertIn('You are too busy trying to run away like a cowardly dog', plain(lines(body)[1]))
        self.assertEqual(1, body.count('You failed to flee your opponent!'))
        self.assertNotIn('You failed to flee', body[:body.index('<div class="rz-battle">')])
        # The master's: pride, before the round, on the page of a run.
        client, _, body = self.begin('master', 'OpensMaster')
        action, fields = self.form(body, FIGHT['master'])
        self.assertNotIn('train.php?op=run', self.actions(body))

    def assertCard(self, card, before, after, most):
        """What a request changed: the difference of the whole hit points the card shows, its color, and the bar's two pieces."""
        change = shown(after) - shown(before)
        label = f'{before} -> {after} of {most}: {card}'
        self.assertEqual(None if change == 0 else 'lost' if change < 0 else 'gained', card['change'], label)
        self.assertEqual('' if change == 0 else (MINUS if change < 0 else '+') + str(abs(change)), card['number'], label)
        self.assertTrue(card['hp'].startswith(f'{shown(after)} / {shown(most)}'), label)
        def step(value):
            percent = max(0, min(100, shown(value) / most * 100))
            return str(1 if 0 < percent < 1 else 99 if 99 < percent < 100 else int(percent + 0.5))
        self.assertEqual(step(after), card['fill'], label)
        self.assertEqual(step(before) if change < 0 else None, card['was'], label)

    def test_the_cards_say_what_the_request_changed(self):
        """Every kind of fight, one round and five, and each side losing, gaining and unhurt."""
        for name in ('autofight', 'autofightfull'):
            self.setting(name, 1)
        seen = set()
        for kind in KINDS:
            client, _, body = self.begin(kind, 'Change' + kind)
            soul = kind == 'torment'
            column, most = ('soulpoints', 90) if soul else ('hitpoints', int(self.row(client)['maxhitpoints']))
            for seed in range(1, 5):
                self.seed(seed)
                if kind == 'torment':
                    self.put(client.acctid, soulpoints=88)
                    body = self.show(client, KINDS[kind][2])
                before, foe = int(self.row(client)[column]), self.foes(client)[0]
                field = {'player': None, 'dragon': 'auto'}.get(kind, 'rounds')
                if seed % 2 == 0 and field is not None:
                    _, body = self.press(client, body, FIGHT[kind], **{field: 'five'})
                    if self.row(client)['badguy'] == '':
                        break
                    self.assertGreater(body.count('<li class="rz-battle-round">'), 1)
                else:
                    _, body = self.press(client, body, FIGHT[kind])
                    if self.row(client)['badguy'] == '':
                        break
                after = self.foes(client)[0]
                yours, theirs = cards(body)
                self.assertEqual(['Soul'] * 2 if soul else ['HP'] * 2, [yours['label'], theirs['label']])
                foemost = float(foe.get('creaturemaxhealth') or foe.get('trainingmaxhp') or foe.get('pvpmaxhp') or 90)
                self.assertCard(yours, before, self.row(client)[column], most)
                self.assertCard(theirs, foe['creaturehealth'], after['creaturehealth'], foemost)
                seen |= {('you', yours['change']), ('foe', theirs['change'])}
        # A gain on each side: the healing of Regeneration, and an ally whose blow heals.
        client = self.player('ChangeGain', hitpoints=50, attack=1, defense=300)
        heals = {'gift': {'name': 'Gift', 'rounds': 5, 'minioncount': 1, 'minbadguydamage': -40, 'maxbadguydamage': -40, 'effectmsg': '', 'effectnodmgmsg': '', 'effectfailmsg': 'The gift heals {badguy}.',
                          'regen': 60, 'schema': 'battle'}}
        self.stored_fight(client, 'forest', self.foe(ETTIN, 100, 300, creatureattack=1, creaturedefense=1), bufflist=self.serialized(heals))
        body = self.show(client, 'forest.php?op=fight')
        _, body = self.press(client, body, FIGHT['forest'])
        yours, theirs = cards(body)
        self.assertCard(yours, 50, self.row(client)['hitpoints'], 500)
        self.assertCard(theirs, 100, self.foes(client)[0]['creaturehealth'], 300)
        self.assertEqual(['gained', 'gained'], [yours['change'], theirs['change']], said(body))
        self.assertIsNone(yours['was'])
        self.assertLessEqual({('you', 'lost'), ('you', None), ('foe', 'lost'), ('foe', None)}, seen)

    def test_the_cards_of_several_foes_and_companions(self):
        client = self.player('ManyCards', name='Yeoman Rowan')
        def companion(name, hitpoints, most, **more):
            return {'name': name, 'hitpoints': hitpoints, 'maxhitpoints': most, 'attack': 1, 'defense': 1, 'abilities': {'fight': True, 'heal': 0, 'magic': 0, 'defend': False}, 'dyingtext': '', **more}
        party = {'Brave': companion('`^Brave', 20000, 20000), 'Weak': companion('Weak', 1, 60), 'Asleep': companion('Asleep', 60, 60, suspended=True),
                 'Stubborn': companion('Stubborn', 1, 60, cannotdie=True)}
        for seed in range(1, 40):
            self.seed(seed)
            self.stored_fight(client, 'forest', self.foe(STEAM, 90000, 90000, creatureattack=200, creaturedefense=300), self.foe(STEAM, 90000, 90000), self.foe(ETTIN, 0, 84),
                              companions=self.serialized(party), hitpoints=5000, maxhitpoints=5000, defense=300)
            _, body = self.press(client, self.show(client, 'forest.php?op=fight'), FIGHT['forest'])
            left = self.read(self.row(client)['companions'])
            if 'Weak' not in left and left['Stubborn']['hitpoints'] == 0 and left['Brave']['hitpoints'] < 20000:
                break
        else:
            self.fail('no seed hurts them all')
        found = cards(body)
        # Your side first: you, then those who take part; the one asleep has no card, nor the one who died.
        self.assertEqual([('player', 'Yeoman Rowan'), ('companion', 'Brave'), ('companion', 'Stubborn'), ('foe', 'Steam Elemental'), ('foe', 'Steam Elemental'), ('foe', 'Ettin Warrior')],
                         [(card['kind'], card['name']) for card in found])
        self.assertIn('catches his last breath', said(body))
        self.assertEqual(2, body.count('<div class="rz-fighters-side">'))
        sides = body.split('<div class="rz-fighters-side">')
        self.assertEqual((3, 3), (len(cards(sides[1])), len(cards(sides[2]))))
        self.assertCard(found[1], 20000, left['Brave']['hitpoints'], 20000)
        self.assertEqual(('0 / 60 · DEAD', 'lost', MINUS + '1', ['rz-fighter-down']), (found[2]['hp'], found[2]['change'], found[2]['number'], found[2]['state']))
        self.assertEqual(['assets/icons/companions.svg'] * 2, [card['src'] for card in found[1:3]])
        self.assertEqual(('', 'HP', ''), (found[1]['sub'], found[1]['label'], found[1]['alt']))
        # The first of the two with one name is yours, the second has the button, the fallen one neither.
        self.assertEqual(['Your target', None, None], [card['mark'] for card in found[3:]])
        self.assertEqual([False, True, False], [card['pick'] is not None for card in found[3:]])
        self.assertEqual(('0 / 84 · DEAD', None), (found[5]['hp'], found[5]['change']))
        self.assertEqual(['rz-fighter-target'], found[3]['state'])
        # With one foe left standing there is nothing to choose, and nothing says so.
        self.stored_fight(client, 'forest', self.foe(STEAM, 90, 400), self.foe(ETTIN, 0, 84), companions='a:0:{}')
        body = self.show(client, 'forest.php?op=fight')
        self.assertEqual([(None, None)] * 2, [(card['mark'], card['pick']) for card in cards(body) if card['kind'] == 'foe'])
        self.assertNotIn('op=newtarget', body)

    def test_a_foe_with_no_maximum_and_one_that_hides_its_own(self):
        client = self.player('OddFoes')
        unknown = self.foe(ETTIN, 300, 300)
        del unknown['creaturemaxhealth']
        self.stored_fight(client, 'forest', unknown, self.foe(STEAM, 300, 300, hidehitpoints=1))
        body = self.show(client, 'forest.php?op=fight')
        for change in (False, True):
            first, second = cards(body)[1:]
            health = shown(self.foes(client)[0]['creaturehealth'])
            self.assertEqual((str(health), None, None), (first['hp'], first['fill'], first['was']))
            self.assertEqual(change, first['change'] is not None)
            self.assertEqual(('???', None, None, None), (second['hp'], second['fill'], second['was'], second['change']))
            if not change:
                _, body = self.until(lambda: body, lambda page: self.press(client, page, FIGHT['forest']), lambda page: cards(page)[1]['change'] is not None)

    def test_the_players_card_has_the_portrait_the_panel_shows(self):
        client = self.player('OwnPortrait', name='Yeoman Rowan')
        self.stored_fight(client, 'forest', self.foe(ETTIN, 300, 300))
        body = self.show(client, 'forest.php?op=fight')
        card = cards(body)[0]
        self.assertEqual(('assets/portraits/race/human.svg', 'Human', 'Level 8 · Broadsword'), (card['src'], card['alt'], card['sub']))
        self.assertIn('class="rz-statportrait" src="assets/portraits/race/human.svg', body)
        # One bought at Thornquill's Gallery, and shown.
        for name, value in (('o:c:62', '1'), ('shown', 'c:62')):
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery',?,?,?)", [name, client.acctid, value])
        card = cards(self.show(client, 'forest.php?op=fight'))[0]
        self.assertEqual(('assets/portraits/creature/62.svg', 'Steam Elemental'), (card['src'], card['alt']))

    def losing(self, kind, login):
        """A fight of this kind the player is about to lose: (client, the losing request, its page)."""
        client, _, _ = self.begin(kind, login)
        weak = {'soulpoints': 1} if kind == 'torment' else {'hitpoints': 1, 'defense': 0}
        def prepare():
            self.put(client.acctid, badguy=kept, **weak)
            if kind == 'road':
                self.journey(client)
            return self.show(client, KINDS[kind][2])
        kept = self.row(client)['badguy']
        request, body = self.until(prepare, lambda page: self.press(client, page, FIGHT[kind]), lambda page: LOST[kind] in page or self.row(client)['badguy'] == '' and self.fail('won'))
        return client, request, body

    def winning(self, kind, login, **fields):
        """A fight of this kind the player is about to win: (client, the killing request, its page)."""
        client, _, _ = self.begin(kind, login, **fields)
        self.change_foe(client, creaturehealth=1)
        kept = self.row(client)['badguy']
        def prepare():
            self.put(client.acctid, badguy=kept)
            return self.show(client, KINDS[kind][2])
        request, body = self.until(prepare, lambda page: self.press(client, page, FIGHT[kind]), lambda page: WON[kind] in page)
        return client, request, body

    def test_after_a_loss_both_sides_still_show_what_they_fought_with(self):
        for kind in KINDS:
            with self.subTest(kind=kind):
                client, _, body = self.losing(kind, 'Loses' + kind)
                yours, theirs = cards(body)
                most = 90 if kind == 'torment' else 5000 if kind == 'dragon' else 500
                self.assertEqual(('Soul' if kind == 'torment' else 'HP',) * 2, (yours['label'], theirs['label']))
                # A fall has a fallen foe's card (maintenance task 83): the number, the state's class, and the bar empty but for the
                # piece this round took. A master's lesson is no fall: the player stands up whole.
                fell = {'master': '', 'torment': ' · DEFEATED'}.get(kind, ' · DEAD')
                self.assertEqual((f'0 / {most}{fell}', ['rz-fighter-whole'] if kind == 'master' else ['rz-fighter-down']), (yours['hp'], yours['state']))
                self.assertCard(yours, 1, 0, most)
                self.assertEqual(('lost', MINUS + '1', '0', '1'), (yours['change'], yours['number'], yours['fill'], yours['was']))
                self.assertEqual('assets/portraits/race/human.svg', yours['src'])
                self.assertEqual([], theirs['state'])
                self.assertNotIn('DEFEATED', theirs['hp'])
                self.assertNotIn('DEAD', theirs['hp'])
                self.assertEqual(['cards', 'result', 'next', 'lines'] if kind in ('forest', 'road', 'master', 'torment', 'dragon') else ['cards', 'lines', 'result'], self.order(body))
                self.assertEqual({'torment': 0, 'master': 1}.get(kind, 0), int(self.row(client)['alive']))
                # The graveyard's page, where nothing is hit with it, says no weapon.
                self.assertEqual('Level 8' if kind == 'torment' else 'Level 15 · Broadsword' if kind == 'dragon' else 'Level 8 · Broadsword', yours['sub'])

    # How each says who won, on its page and in the news; the fight's page has a card for each foe.
    SLAIN = {'forest': 'You Have Been Slain by {}', 'road': 'You Have Been Slain by {}', 'master': 'You Have Been Defeated by {}!', 'torment': 'You Have Been Defeated by {}',
             'player': 'You have been slain by {}!!!', 'dragon': 'You have been slain by {}!!!'}

    def assertSlain(self, client, kind, body, before, foes, slayer):
        """A loss is told and saved: the foe that stood, a card for every foe in the fight's order, the news, and the account."""
        self.page((200, None, body), 200, KINDS[kind][1])
        self.assertIn(self.SLAIN[kind].format(slayer), said(body))
        self.assertEqual([(name, health <= 0) for name, health in foes], [(card['name'], 'rz-fighter-down' in card['state']) for card in cards(body) if card['kind'] == 'foe'])
        after = self.row(client)
        self.assertEqual('', after['badguy'])
        if kind == 'master':
            self.assertEqual((before['maxhitpoints'], before['gold'], before['experience'], '1'), tuple(after[name] for name in ('hitpoints', 'gold', 'experience', 'alive')))
        elif kind == 'torment':
            self.assertEqual(('0', '0', '0', before['deathpower']), tuple(after[name] for name in ('gravefights', 'soulpoints', 'alive', 'deathpower')))
        else:
            self.assertEqual(('0', '0', '0'), tuple(after[name] for name in ('alive', 'hitpoints', 'gold')))
        news = self.query('SELECT newstext,arguments FROM news WHERE accountid=? ORDER BY newsid DESC LIMIT 1', [client.acctid])[0]
        self.assertIn(slayer, news['newstext'].replace('`@', '') + ' '.join(str(word) for word in self.read(news['arguments'])))

    def test_a_loss_names_the_foe_that_stood_and_shows_every_foe(self):
        """With "Give each foe's experience as it falls" on, and off: battle.php's loop over the foes stops at the first one standing,
        and the ones it has not reached are in the fight all the same (maintenance task 54b)."""
        names = ('First Foe', 'Second Foe', 'Third Foe')
        for instant in (0, 1):
            self.setting('instantexp', instant)
            for kind in ('forest', 'road'):
                client = self.player(f'Slain{instant}{kind}')
                for health in ((90,), (90, 90, 90), (0, 90, 90), (90, 0, 90), (90, 90, 0), (0, 0, 90), (0, 90, 0), (90, 0, 0)):
                    with self.subTest(instant=instant, kind=kind, foes=health):
                        first = next(place for place, stands in enumerate(health) if stands)
                        foes = [self.foe(ETTIN, stands, 90, creaturename=name, creatureattack=5000, creaturewin=name + ' laughs.', istarget=place == first)
                                for place, (name, stands) in enumerate(zip(names, health))]
                        self.stored_fight(client, kind, *foes, hitpoints=1, defense=0, attack=1, alive=1, gold=1457, experience=7000)
                        page = self.show(client, KINDS[kind][2])
                        before = self.row(client)
                        _, body = self.press(client, page, FIGHT[kind])
                        self.assertSlain(client, kind, body, before, list(zip(names, health)), names[first])
                        # Each says its own last words, the fallen too, in their order.
                        self.assertEqual([name + ' laughs.' for name in names[:len(health)]], re.findall(r'\w+ Foe laughs\.', said(body)))
                        # A foe that has fallen is paid for as the loop reaches it, with the setting on; then the loss takes a tenth.
                        paid = [int(part) for part in re.findall(r'You receive (\d+) experience!', said(body))]
                        self.assertEqual(instant * first, len(paid))
                        self.assertEqual(int((7000 + sum(paid)) * 0.9 + 0.5), int(self.row(client)['experience']))
            for kind in ('master', 'torment', 'player', 'dragon'):
                with self.subTest(instant=instant, kind=kind):
                    client, _, _ = self.begin(kind, f'Slain{instant}{kind}')
                    kept = self.row(client)['badguy']
                    def prepare():
                        self.put(client.acctid, badguy=kept, **({'soulpoints': 1} if kind == 'torment' else {'hitpoints': 1, 'defense': 0}))
                        return self.show(client, KINDS[kind][2])
                    def press(page):
                        before = self.row(client)
                        return before, *self.press(client, page, FIGHT[kind])
                    before, _, body = self.until(prepare, press, lambda page: LOST[kind] in page)
                    foe = self.read(before['badguy'])
                    foe = foe['enemies'][0] if 'enemies' in foe else foe
                    name = plain(re.sub(r'`.', '', foe['creaturename']))
                    self.assertSlain(client, kind, body, before, [(name, 1)], name)

    def test_the_page_the_news_and_the_taunt_name_the_foe_that_struck_the_last_blow(self):
        """A loss to three foes who all stand, each of them the one that kills in turn (maintenance task 84): the page's heading, the
        news and the taunt under its line are his, by name and by weapon."""
        names, weapons = ('First Foe', 'Second Foe', 'Third Foe'), ('a rusty rake', 'a bent spoon', 'a wet sock')
        taunts = self.query('SELECT tauntid,taunt FROM taunts')
        self.query('UPDATE taunts SET taunt=?', ['`5"`6You stood no chance against %X`5," laughs %W`5 at %w`5.'])
        try:
            for instant, kind, killer in ((instant, kind, killer) for instant in (0, 1) for kind in ('forest', 'road') for killer in range(3)):
                with self.subTest(instant=instant, kind=kind, killer=names[killer]):
                    self.setting('instantexp', instant)
                    login = f'Taunted{instant}{kind}{killer}'
                    client = self.player(login)
                    foes = [self.foe(ETTIN, 90, 90, creaturename=name, creatureweapon=weapon, creatureattack=10 ** 6 if place == killer else 1, istarget=place == killer)
                            for place, (name, weapon) in enumerate(zip(names, weapons))]
                    self.stored_fight(client, kind, *foes, hitpoints=400, attack=1, gold=10, experience=7000)
                    page = self.show(client, KINDS[kind][2])
                    before = self.row(client)
                    _, body = self.press(client, page, FIGHT[kind])
                    self.assertSlain(client, kind, body, before, [(name, 90) for name in names], names[killer])
                    self.assertEqual(f'Level 8 · {weapons[killer]}', cards(body)[1 + killer]['sub'])
                    news, = self.query('SELECT newstext,arguments FROM news WHERE accountid=?', [client.acctid])
                    where = 'in the forest' if kind == 'forest' else 'travelling to Qexelcrag'
                    self.assertEqual(("`%%s`5 has been slain %s by %s.`n%s", ['Farmboy ' + login, where, names[killer], [True, 'taunts', '`5"`6You stood no chance against %s`5," laughs %s`5 at %s`5.',
                                      weapons[killer], names[killer], f'`^Farmboy {login}`^']]), (news['newstext'], list(self.read(news['arguments']))))
                    # What was said stands under the line without its colors since maintenance task 71: no mark is apart from its word.
                    self.assertIn(f'Farmboy {login} has been slain {where} by {names[killer]}. "You stood no chance against {weapons[killer]}," laughs {names[killer]} at Farmboy {login}.',
                                  said(self.show(client, 'news.php')))
        finally:
            for row in taunts:
                self.query('UPDATE taunts SET taunt=? WHERE tauntid=?', [row['taunt'], row['tauntid']])

    def test_after_a_win_the_cards_are_the_fights(self):
        for kind in KINDS:
            with self.subTest(kind=kind):
                client, _, body = self.winning(kind, 'Wins' + kind)
                yours, theirs = cards(body)
                self.assertEqual('DEFEATED' if kind == 'torment' else 'DEAD', theirs['hp'].split(' · ')[1])
                self.assertEqual(('lost', MINUS + '1', '0', ['rz-fighter-down']), (theirs['change'], theirs['number'], theirs['fill'], theirs['state']))
                # The one who won has not fallen.
                self.assertEqual(['rz-fighter-whole'] if kind == 'master' else [], yours['state'])
                self.assertNotRegex(yours['hp'], 'DEAD|DEFEATED')
                # The level the player fought at: a master's lesson comes after.
                self.assertTrue(yours['sub'].startswith('Level 15' if kind == 'dragon' else 'Level 8'), yours)
                self.assertEqual(9 if kind == 'master' else 15 if kind == 'dragon' else 8, int(self.row(client)['level']))
                self.assertEqual({'forest': ['cards', 'result', 'next', 'places', 'lines'], 'torment': ['cards', 'result', 'next', 'places', 'lines'],
                                  'road': ['cards', 'result', 'next', 'lines'], 'master': ['cards', 'result', 'next', 'master', 'lines'], 'dragon': ['cards', 'result', 'next', 'lines']}
                                 .get(kind, ['cards', 'lines', 'result']), self.order(body))

    # This round's lines ------------------------------------------------------------------------------------------------

    PLAYER_LINES = {'You hit Ettin Warrior for N damage!': 'you', 'You try to hit Ettin Warrior but are RIPOSTED for N damage!': 'foe', 'You try to hit Ettin Warrior but MISS!': None,
                    'Ettin Warrior hits you for N damage!': 'foe', 'Ettin Warrior tries to hit you but you RIPOSTE for N damage!': 'you', 'Ettin Warrior tries to hit you but MISSES!': None}
    COMPANION_LINES = {'Brave hits Ettin Warrior for N damage!': 'you', 'Brave tries to hit Ettin Warrior but Ettin Warrior RIPOSTES for N damage!': 'foe', 'Brave tries to hit Ettin Warrior but MISSES!': None,
                       'Ettin Warrior hits Brave for N damage!': 'foe', 'Ettin Warrior tries to hit Brave but Brave RIPOSTES for N damage!': 'you', 'Ettin Warrior tries to hit Brave but MISSES!': None}

    def hits(self, body):
        """The round's own lines: {the line with N for its number: (whose the number is, the number)}."""
        found = {}
        for line in lines(body):
            number = re.findall(r'<b class="rz-hit-(you|foe)">(\d+)</b>', line)
            words = plain(re.sub(r'<b class="rz-hit-(?:you|foe)">\d+</b>', 'N', line))
            if words in self.PLAYER_LINES or words in self.COMPANION_LINES:
                # Text color: no color code's class, and nothing bold but the number.
                self.assertNotRegex(line, r"class='col")
                self.assertEqual(len(number), line.count('<b'), line)
                found[words] = number[0][0] if number else None
        return found

    def test_the_lines_of_a_round(self):
        self.setting('autofight', 1)
        client = self.player('Lines')
        seen = {}
        for ability in ({'fight': True}, {'defend': True}, {'heal': 1}):
            party = {'Brave': {'name': 'Brave', 'hitpoints': 90000, 'maxhitpoints': 90000, 'attack': 16, 'defense': 16, 'dyingtext': '',
                               'abilities': {'fight': False, 'heal': 0, 'magic': 0, 'defend': False, **ability}}}
            for seed in range(1, 7):
                self.seed(seed)
                self.stored_fight(client, 'forest', self.foe(ETTIN, 90000, 90000, creatureattack=16, creaturedefense=16), companions=self.serialized(party), hitpoints=90000, maxhitpoints=90000)
                _, body = self.press(client, self.show(client, 'forest.php?op=fight'), FIGHT['forest'], rounds='ten')
                self.assertNotIn('points of damage', body)
                self.assertNotIn('You have encountered', body)
                seen.update(self.hits(body))
        self.assertEqual({**self.PLAYER_LINES, **self.COMPANION_LINES}, seen)

    def test_the_two_files_say_damage_the_short_way(self):
        wanted = {'battle.php': 6, 'lib/extended-battle.php': 15}
        for path, count in wanted.items():
            source = (ROOT / path).read_text()
            self.assertNotIn('points of damage', source, path)
            calls = re.findall(r'resurrection_battle_line\("([^"]+)",array\((.*?)\)(?:,(.*),(true|false))?\);', source)
            self.assertEqual(count, len(calls), path)
            self.assertEqual(count, source.count('resurrection_battle_line('), path)
            for line, names, number, yours in calls:
                self.assertTrue(line.endswith('!`n'), line)
                self.assertNotRegex(line, r'`[^n]')
                self.assertEqual(line.count('%s'), len(names.split(',')) + (number != ''), line)
                self.assertEqual(' for %s damage!' in line, number != '', line)

    def test_a_modules_line_and_a_name_keep_their_own_words_and_colors(self):
        self.setting('fixture_fight_line', 1)
        client = self.player('OwnWords')
        self.stored_fight(client, 'forest', self.foe(ETTIN, 300, 300, creaturename='`@Green <b>Thing'))
        _, body = self.until(lambda: self.show(client, 'forest.php?op=fight'), lambda page: self.press(client, page, FIGHT['forest']), lambda page: '">You hit' in page.replace('\n', ''))
        own = next(line for line in lines(body) if 'fixture' in line)
        self.assertEqual("<span class='colDkMagenta'>The fixture</span> <span class='colLtYellow'>glows</span> for 3 points of damage!", own)
        hit = next(line for line in lines(body) if line.startswith('You hit'))
        self.assertRegex(hit, r"\AYou hit <span class='colLtGreen'>Green &lt;b&gt;Thing</span> for <b class=\"rz-hit-you\">\d+</b> damage!\Z")
        self.assertEqual('Green <b>Thing', cards(body)[1]['name'])

    # The lines a fight prints itself (maintenance task 83) ---------------------------------------------------------------

    def meets(self, client, says, kind='forest'):
        """A search, or an attack on a player, whose page says these words: its page."""
        def prepare():
            self.put(client.acctid, badguy='', hitpoints=500, alive=1, turns=10, playerfights=10)
            if kind == 'player':
                self.query("UPDATE accounts SET alive=1,hitpoints=400,location='Degolburg',loggedin=0,pvpflag='2000-01-01 00:00:00' WHERE acctid=?", [self.victim])
            return self.show(client, 'forest.php?op=search' if kind == 'forest' else f'pvp.php?act=attack&name={self.victim}')
        def press(page):
            if kind == 'forest':
                return self.press(client, page, 'forest.php?op=search', type='')
            return self.press(client, page, f'pvp.php?act=attack&name={self.victim}')
        return self.until(prepare, press, lambda page: says in said(page))[1]

    def test_who_strikes_first_and_whom_you_meet_are_in_the_text_color(self):
        """battle.php's lines at a fight's beginning, in each fight: a color a module's line left open ends before them, and a name has
        its own colors, which end with it."""
        self.setting('fixture_fight_line', 2)
        for kind in KINDS:
            with self.subTest(kind=kind):
                _, _, body = self.begin(kind, 'Text' + kind)
                foe = cards(body)[-1]
                name, weapon = foe['name'], foe['sub'].split(' · ')[1]
                line = runs(body, 'You have encountered')
                self.assertEqual(f'You have encountered {name} which lunges at you with {weapon}!', ''.join(run[0] for run in line))
                self.assertEqual({(name, 'colLtGreen')} if kind == 'dragon' else set(), {run[:2] for run in line if run[1]})
                self.assertEqual({False}, {bold for _, _, bold in line})
                self.assertEqual([('The fixture hums.', 'colDkMagenta', False)], runs(body, 'The fixture hums.'))
        client = self.player('TextFirst')
        line = 'Your skill allows you to get the first attack!'
        self.assertEqual([(line, None, True)], runs(self.meets(client, line), line))
        body = self.meets(client, 'surprises you and gets the first round of attack!')
        line = cards(body)[1]['name'] + ' surprises you and gets the first round of attack!'
        self.assertEqual([(line, None, True)], runs(body, line))
        # The page that begins a player's fight, against one whose name has colors, the last of them left open.
        self.victim = self.account('TextVictim')
        self.put(self.victim, name='`4Page `@Ma`^ren', race='Elf', level=8, hitpoints=400, maxhitpoints=400, attack=16, defense=16, weapon='`#Rusty Halberd', age=20, experience=9000, gold=70)
        body = self.meets(client, "'s skill allows them to get the first round of attack!", 'player')
        maren = [('Page ', 'colDkRed'), ('Ma', 'colLtGreen'), ('ren', 'colLtYellow')]
        self.assertEqual([(*run, True) for run in [*maren, ("'s skill allows them to get the first round of attack!", None)]], runs(body, 'skill allows them'))
        self.assertEqual([(*run, False) for run in [('You have encountered ', None), *maren, (' which lunges at you with ', None), ('Rusty Halberd', 'colLtCyan'), ('!', None)]],
                         runs(body, 'You have encountered'))
        for name, value in (('multifightdk', 0), ('multichance', 100), ('multibasemin', 3), ('multibasemax', 3), ('allowpackofmonsters', 0)):
            self.setting(name, value)
        line = 'YOUR ENEMIES surprise you and get the first round of attack!'
        self.assertEqual([(line, None, True)], runs(self.meets(client, line), line))

    def test_a_flight_that_fails_and_experience_paid_at_once_are_in_the_text_color(self):
        """The two lines of a run that fails, and what "Give each foe's experience as it falls" pays in the round: a foe's name keeps the
        color it left open to itself."""
        client = self.player('TextRun')
        def prepare():
            self.stored_fight(client, 'forest', self.foe(ETTIN, 300, 300, creaturename='Gr`@een <b>Thing'), hitpoints=500)
            return self.show(client, 'forest.php?op=fight')
        _, body = self.until(prepare, lambda page: self.press(client, page, RUN['forest']), lambda page: 'You failed to flee your opponent!' in page)
        self.assertEqual([('You failed to flee your opponent!', None, True)], runs(body, 'You failed to flee your opponent!'))
        self.assertEqual([('You are too busy trying to run away like a cowardly dog to try to fight Gr', None, False), ('een <b>Thing', 'colLtGreen', False), ('.', None, False)],
                         runs(body, 'You are too busy trying'))
        self.setting('instantexp', 1)
        self.stored_fight(client, 'forest', self.foe(ETTIN, 0, 90, creatureexp=60), self.foe(STEAM, 90000, 90000, istarget=True), hitpoints=500)
        _, body = self.press(client, self.show(client, 'forest.php?op=fight'), FIGHT['forest'])
        self.assertEqual([('You receive 30 experience!', None, False)], runs(body, 'You receive 30 experience!'))

    def test_a_foe_is_met_once(self):
        """The line that names a foe and its weapon is on the page that begins the fight, once a foe, and on no other."""
        for kind in KINDS:
            with self.subTest(kind=kind):
                client, _, body = self.begin(kind, 'Meets' + kind)
                foe = cards(body)[-1]
                self.assertEqual(1, body.count('You have encountered'))
                self.assertIn(f"You have encountered {foe['name']} which lunges at you with {foe['sub'].split(' · ')[1]}!", said(body))
                _, body = self.press(client, body, FIGHT[kind])
                self.assertNotIn('You have encountered', body)
        for name, value in (('multifightdk', 0), ('multichance', 100), ('multibasemin', 3), ('multibasemax', 3), ('allowpackofmonsters', 0)):
            self.setting(name, value)
        client, _, body = self.begin('forest', 'MeetsThree')
        self.assertEqual(3, body.count('You have encountered'))
        for foe in cards(body)[1:]:
            self.assertIn(f"You have encountered {foe['name']} which lunges at you", said(body))
        _, body = self.press(client, body, FIGHT['forest'])
        self.assertNotIn('You have encountered', body)

    # A form sent twice -------------------------------------------------------------------------------------------------

    def assertSameAnswer(self, client, request, first):
        """The form sent again: a 409 with the page its first press gave, byte for byte, and nothing done, counted or saved."""
        before = self.everything(client)
        for _ in range(2):
            status, headers, body = client.request(*request)
            self.assertEqual(409, status, said(body)[:800])
            self.assertEqual(['no-store'], headers.get_all('Cache-Control'))
            self.assertEqual(first, body)
        after = self.everything(client)
        for part in before:
            self.assertEqual(before[part], after[part], part)

    def assertSmall(self, answer, label, address, status=409):
        """The small page, with this one button and no other way: its address."""
        found, _, body = answer
        self.page(answer, status, 'Not Now' if status == 409 else None)
        self.assertIn('<div class="rz-small">', body)
        self.assertNotIn('id="rz-nav"', body)
        ways = re.findall(r'<a [^>]*href="([^"]+)"[^>]*class="button rz-button-primary">([^<]*)</a>', body)
        self.assertEqual([label], [html.unescape(name) for _, name in ways], said(body)[:800])
        self.assertRegex(html.unescape(ways[0][0]), r'\A' + re.escape(address) + r'[?&]c=[0-9-]+\Z')
        return html.unescape(ways[0][0])

    def test_every_fights_forms_sent_twice(self):
        for kind in KINDS:
            with self.subTest(kind=kind):
                client, request, body = self.begin(kind, 'Twice' + kind)
                self.assertSameAnswer(client, request, body)
                # The page's forms still work: from the second answer, a round, and that round's form again.
                _, _, again = client.request(*request)
                request, body = self.press(client, again, FIGHT[kind])
                self.assertIn('<li class="rz-battle-round">', body)
                self.assertSameAnswer(client, request, body)
                if kind in SPECIAL:
                    uses = lambda: self.query("SELECT value FROM module_userprefs WHERE modulename='specialtymysticpower' AND setting='uses' AND userid=?", [client.acctid])[0]['value']  # noqa: E731
                    request, body = self.press(client, body, SPECIAL[kind], level='1')
                    self.assertEqual('8', uses())
                    self.assertSameAnswer(client, request, body)
                    self.assertEqual('8', uses())
                if kind in RUN:
                    # A run that fails is a round; one that works leaves the fight. Each is answered once.
                    for wanted in ('Fight', 'fled'):
                        kept = self.row(client)
                        def prepare():
                            self.put(client.acctid, badguy=kept['badguy'], hitpoints=kept['hitpoints'], soulpoints=kept['soulpoints'])
                            if kind == 'road':
                                self.journey(client)
                            return self.show(client, KINDS[kind][2])
                        request, body = self.until(prepare, lambda page: self.press(client, page, RUN[kind]), lambda page: ('class="rz-fightbar">' in page) == (wanted == 'Fight'))
                        self.assertSameAnswer(client, request, body)
                self.query('DELETE FROM debuglog WHERE actor=?', [client.acctid])

    def test_the_killing_blow_and_the_losing_round_sent_twice(self):
        for kind in KINDS:
            with self.subTest(kind=kind, ends='win'):
                client, request, body = self.winning(kind, 'KillsTwice' + kind)
                self.assertSameAnswer(client, request, body)
                if kind == 'dragon':
                    # The epilogue's own form: one Dragon kill, whatever is pressed.
                    self.allow(client.acctid, 'dragon.php?op=prologue1')
                    request, body = self.press(client, self.page(client.request('dragon.php?op=prologue1')), 'dragon.php?op=prologue1')
                    self.assertEqual(1, int(self.row(client)['dragonkills']))
                    self.assertSameAnswer(client, request, body)
                    self.assertEqual(1, int(self.row(client)['dragonkills']))
            with self.subTest(kind=kind, ends='loss'):
                client, request, body = self.losing(kind, 'DiesTwice' + kind)
                self.assertSameAnswer(client, request, body)

    def test_the_address_of_the_last_press_shows_its_page_too(self):
        """A page keeps the form's address for the form; opened as a link, it shows the page, as the game does with any address
        a page does not allow, and does nothing. An address a page allows of its own is its route's."""
        def opened(client, request, body):
            self.assertIn(request[0], self.read(self.row(client)['allowednavs']))
            before = self.everything(client)
            status, _, answer = client.request(request[0])
            self.assertEqual((200, body), (status, answer))
            self.assertEqual(before, self.everything(client))
        for kind in KINDS:
            with self.subTest(kind=kind):
                opened(*self.begin(kind, 'Opens' + kind))
        client, request, body = self.winning('forest', 'OpensAWin')
        opened(client, request, body)
        self.allow(client.acctid, request[0])
        self.assertIn('Return to the forest', said(client.request(request[0])[2]))

    def test_any_other_old_form_gets_the_way_back_to_the_fight(self):
        for kind in KINDS:
            with self.subTest(kind=kind):
                client, _, first = self.begin(kind, 'Older' + kind)
                old, second = self.press(client, first, FIGHT[kind])
                newer, third = self.press(client, second, FIGHT[kind])
                # Another tab's page, two presses behind.
                way = self.assertSmall(client.request(*old), 'Return to the fight', KINDS[kind][2])
                self.assertEqual(KINDS[kind][2], self.row(client)['restorepage'])
                body = self.page(client.request(way), 200, KINDS[kind][1])
                self.assertEqual('bar', self.order(body)[1])
                # The last press's own form, once the page it gave is no longer the one kept.
                self.assertSmall(client.request(*newer), 'Return to the fight', KINDS[kind][2])
                # A form of the last page with a changed token.
                body = self.show(client, KINDS[kind][2])
                action, fields = self.form(body, FIGHT[kind])
                self.assertSmall(client.request(action, {**fields, 'action_token': 'f' * 64}), 'Return to the fight', KINDS[kind][2])

    def test_a_form_from_before_signing_in_again(self):
        client, request, body = self.begin('forest', 'SignsInAgain')
        request, body = self.press(client, body, FIGHT['forest'])
        other, status, _ = self.sign_in('SignsInAgain', PASSWORD)
        self.assertEqual(303, status)
        other.acctid = client.acctid
        self.page(other.request('badnav.php'), 200, 'The Forest')
        before = self.row(client)
        way = self.assertSmall(other.request(*request), 'Return to the game', 'badnav.php', 403)
        self.assertEqual(before['badguy'], self.row(client)['badguy'])
        self.assertEqual(['cards', 'bar', 'lines', 'special'], self.order(self.page(other.request(way), 200, 'The Forest')))

    def test_a_kept_page_that_begins_a_new_day_is_not_shown_after_the_rollover(self):
        client, request, body = self.begin('master', 'DayTurns')
        self.assertIn('<!--CheckNewDay()-->', body)
        self.assertSameAnswer(client, request, body)
        self.put(client.acctid, lastnewday='2000-01-01')
        status, _, answer = client.request(*request)
        self.assertEqual(409, status)
        self.assertNotIn('class="rz-battle"', answer)
        self.assertIn('Begin the new day', said(answer))

    def test_the_session_never_keeps_the_token(self):
        client, request, body = self.begin('forest', 'KeepsNoToken')
        session = next(self.sessions.joinpath('sess_' + cookie.value).read_text() for cookie in client.jar if self.sessions.joinpath('sess_' + cookie.value).exists())
        self.assertNotIn(request[1]['action_token'], session)
        self.assertIn('fight_form', session)
        self.assertNotIn(request[1]['action_token'], self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid])[0]['output'])

    # The way back ------------------------------------------------------------------------------------------------------

    def test_a_refusal_during_a_fight_has_no_other_way(self):
        """Pages of other places refuse a form or a request while each kind of fight is stored: the one way is the fight."""
        elsewhere = {'bank.php?op=depositfinish': {'amount': '5'}, 'forest.php?op=search': {'type': ''}, 'train.php?op=challenge': {}, 'dragon.php?op=begin': {}, 'pvp.php?op=fight': {},
                     'graveyard.php?op=search': {}, ROAD + 'fight': {}, 'gypsy.php?op=pay': {'amount': '5'}}
        for kind in KINDS:
            client, _, body = self.begin(kind, 'Refused' + kind)
            token = self.form(body, FIGHT[kind])[1]['csrf_token']
            for address, fields in elsewhere.items():
                with self.subTest(kind=kind, address=address):
                    self.allow(client.acctid, address)
                    status, headers, answer = client.request(address, {'csrf_token': token, 'action_token': 'e' * 64, **fields})
                    if status in (302, 303) or (address.startswith(('bank', 'gypsy')) and kind == 'torment' and status == 200):
                        continue  # a page that sends the dead away
                    self.assertIn(status, (400, 409), said(answer)[:300])
                    self.page((status, None, answer), status)
                    links = [re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(link)) for link in re.findall(r'<a [^>]*href="([^"#]+)"[^>]*class="button rz-button-primary">', answer)]
                    self.assertEqual([KINDS[kind][2]], links, (kind, address, said(answer)[:300]))
                    self.assertNotIn('id="rz-nav"', answer)
                    self.assertEqual(KINDS[kind][2], self.row(client)['restorepage'])
            # A GET of a place whose own fight it is not.
            for address in {'forest': ('pvp.php', ROAD + 'travel'), 'road': ('pvp.php',), 'dragon': ('pvp.php', ROAD + 'fight')}.get(kind, ()):
                with self.subTest(kind=kind, shows=address):
                    self.allow(client.acctid, address)
                    status, _, answer = client.request(address)
                    self.assertEqual(409, status, said(answer)[:300])
                    self.assertIn('Return to the fight', said(answer))
                    self.assertNotIn('Return to Degolburg', said(answer))

    def test_with_no_fight_its_route_can_continue_the_way_is_the_village(self):
        client = self.player('NoFight')
        body = self.show(client, 'forest.php?op=search')
        action, fields = self.form(body, 'forest.php?op=search', type='')
        self.assertSmall(client.request(action, {**fields, 'action_token': 'e' * 64}), 'Return to Degolburg', 'village.php')
        # A stored fight no route reads: not a way anyone could follow.
        self.stored_fight(client, 'forest', self.foe(ETTIN, 90, 90, cannotbetarget=1))
        self.allow(client.acctid, action)
        self.assertIn('Return to Degolburg', said(client.request(action, fields)[2]))

    def test_a_players_fight_is_the_way_back_whatever_the_opponent_does(self):
        """An opponent who is no longer as they were attacked: the fight goes on (maintenance task 54b; test_player_fight_http.py), so
        every refusal leads back to it, pvp.php's own too."""
        client, request, body = self.begin('player', 'Changes')
        old, body = self.press(client, body, FIGHT['player'])
        who = int(re.search(r'name=(\d+)', request[0]).group(1))
        self.put(who, gold=71)
        _, body = self.press(client, body, FIGHT['player'])
        self.assertSmall(client.request(*old), 'Return to the fight', 'pvp.php')
        # A round pvp.php itself refuses: the player's own account says they are dead, as another player's win leaves it.
        body = self.show(client, 'pvp.php')
        self.put(client.acctid, alive=0)
        before = self.row(client)
        answer = client.request(*self.form(body, FIGHT['player']))
        self.assertIn('PvP action no longer available. Nothing was changed.', said(answer[2]))
        way = self.assertSmall((*answer[:2], answer[2].replace('PvP Combat!', 'Not Now')), 'Return to the fight', 'pvp.php')
        self.assertEqual((before['badguy'], before['hitpoints'], '71'), (self.row(client)['badguy'], self.row(client)['hitpoints'], self.query('SELECT gold FROM accounts WHERE acctid=?', [who])[0]['gold']))
        # The way is the fight, and its first press works.
        self.press(client, self.page(client.request(way), 200, 'PvP Combat!'), FIGHT['player'])
        self.assertNotEqual((before['badguy'], before['hitpoints']), (self.row(client)['badguy'], self.row(client)['hitpoints']))

    def lose_links(self, client, lost):
        """What brings a player to the page for lost links: no link is allowed, the kept page is empty, or what the staff's Fix Broken
        Navs leaves, neither of them."""
        if lost == 'the links':
            self.put(client.acctid, allowednavs='a:0:{}')
        elif lost == 'the page':
            self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [client.acctid])
        else:
            self.put(client.acctid, allowednavs='', restorepage='', specialinc='')
            self.query('DELETE FROM accounts_output WHERE acctid=?', [client.acctid])

    def test_the_page_for_lost_links_leads_back_to_the_fight(self):
        """badnav.php, while a fight is stored that its route can continue: its one way on is that fight, and it says so, in a host's own
        words where it has some for this page."""
        for kind in KINDS:
            client, _, _ = self.begin(kind, 'Lost' + kind)
            for lost in ('the links', 'the page', 'both'):
                with self.subTest(kind=kind, lost=lost):
                    self.show(client, KINDS[kind][2])
                    self.lose_links(client, lost)
                    before = self.row(client)
                    answer = client.request('badnav.php')
                    way = self.assertSmall(answer, 'Return to the fight', KINDS[kind][2], 200)
                    self.assertEqual(['Your Navs Are Corrupted'], re.findall(r'<h1[^>]*>([^<]*)</h1>', answer[2]))
                    self.assertIn('Your navs are corrupted, please return to the fight.', said(answer[2]))
                    # It shows, and does nothing; and its link opens for this player.
                    after = self.row(client)
                    for name in ('laston', 'allowednavs', 'gentime', 'gentimecount', 'gensize'):
                        before.pop(name), after.pop(name)
                    self.assertEqual(before, after)
                    self.assertEqual('bar', self.order(self.page(client.request(way), 200, KINDS[kind][1]))[1])
            with self.subTest(kind=kind, translated=True):
                self.lose_links(client, 'the page')
                for says, own in (('Your navs are corrupted, please return to the fight.', 'The host says it so.'), ('Return to the fight', 'The host names it so')):
                    self.query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES ('en','badnav',?,?,'LostLinks','1')", [says, own])
                try:
                    answer = client.request('badnav.php')
                finally:
                    self.query("DELETE FROM translations WHERE author='LostLinks'")
                self.assertSmall(answer, 'The host names it so', KINDS[kind][2], 200)
                self.assertIn('The host says it so.', said(answer[2]))

    def test_the_page_for_lost_links_with_no_fight_to_go_on_with(self):
        """Alive and dead, and with a fight stored that its route cannot continue: the page it was."""
        cases = ((dict(alive=1), 'Return to Degolburg', 'village.php', 'Degolburg'), (dict(alive=0, hitpoints=0), 'Return to Shades', 'shades.php', 'the Shades'),
                 (dict(cannotbetarget=1), 'Return to Degolburg', 'village.php', 'Degolburg'))
        for number, (fields, label, address, says) in enumerate(cases):
            client = self.player(f'LostNone{number}')
            if 'cannotbetarget' in fields:
                self.stored_fight(client, 'forest', self.foe(ETTIN, 90, 90, **fields))
            else:
                self.put(client.acctid, **fields)
            for lost in ('the links', 'the page', 'both'):
                with self.subTest(fields=fields, lost=lost):
                    self.show(client, 'news.php')
                    self.lose_links(client, lost)
                    answer = client.request('badnav.php')
                    way = self.assertSmall(answer, label, address, 200)
                    self.assertIn(f'Your navs are corrupted, please return to {says}.', said(answer[2]))
                    self.page(client.request(way), 200)

    # Choosing a foe ------------------------------------------------------------------------------------------------------

    def three(self, client, **fields):
        self.stored_fight(client, 'forest', self.foe(STEAM, 300, 300, creatureattack=1), self.foe(STEAM, 300, 300, creatureattack=1), self.foe(ETTIN, 0, 84), self.foe(ETTIN, 300, 300, creatureattack=1), **fields)
        return self.show(client, 'forest.php?op=fight')

    def test_a_target_turns_you_and_does_nothing_else(self):
        client = self.player('Turns', name='Yeoman Rowan')
        body = self.three(client)
        self.assertEqual(['Your target', None, None, None], [card['mark'] for card in cards(body)[1:]])
        self.assertEqual([None, '1', None, '3'], [re.search(r'name="target" value="(\d+)"', card['pick']).group(1) if card['pick'] else None for card in cards(body)[1:]])
        self.assertIn('aria-label="Target Ettin Warrior">Target</button>', cards(body)[4]['pick'])
        before = self.everything(client)
        request, body = self.press(client, body, 'forest.php?op=newtarget', target='3')
        after = self.everything(client)
        # The account copied before and after: one flag moved, and of the rest only what making a page writes.
        was, now = self.read(before['account'].pop('badguy')), self.read(after['account'].pop('badguy'))
        self.assertEqual([False, False, False, True], [bool(foe['istarget']) for foe in now['enemies']])
        for foe in was['enemies'] + now['enemies']:
            foe.pop('istarget')
        self.assertEqual(was, now)
        for name in ('laston', 'allowednavs', 'restorepage', 'gentime', 'gentimecount', 'gensize'):
            before['account'].pop(name), after['account'].pop(name)
        before.pop('kept'), after.pop('kept')
        self.assertEqual(before, after)
        # The page is the fight's, with the cards and the buttons and no round.
        self.assertEqual(['cards', 'bar', 'special'], self.order(body))
        self.assertEqual([None, None, None, 'Your target'], [card['mark'] for card in cards(body)[1:]])
        self.assertEqual([None] * 5, [card['change'] for card in cards(body)])
        self.assertSameAnswer(client, request, body)
        # The next round hits the new target.
        _, body = self.until(lambda: self.show(client, 'forest.php?op=fight'), lambda page: self.press(client, page, FIGHT['forest']), lambda page: 'You hit ' in said(page))
        self.assertIn('You hit Ettin Warrior for', said(body))
        self.assertNotIn('You hit Steam Elemental', said(body))
        self.assertLess(self.foes(client)[3]['creaturehealth'], 300)
        # A GET of the address shows the fight.
        self.assertEqual(['cards', 'bar', 'special'], self.order(self.show(client, 'forest.php?op=newtarget')))

    def test_a_target_that_is_not_one_is_refused(self):
        client = self.player('TurnsNowhere')
        def fields(body):
            action, found = self.form(body, 'forest.php?op=newtarget', target='1')
            found.pop('target')
            return action, found
        cases = {'a dead foe': ({'target': '2'}, 409), 'a place that is not there': ({'target': '4'}, 409), 'a word': ({'target': 'first'}, 400), 'below the first': ({'target': '-1'}, 400), 'no field': ({}, 400),
                 'nothing in it': ({'target': ''}, 400), 'two fields': ({'target': '1', 'rounds': ''}, 400), 'a list': ({'target[]': '1'}, 400), 'another field': ({'targets': '1'}, 400)}
        for label, (sent, status) in cases.items():
            with self.subTest(label):
                action, found = fields(self.three(client))
                before = self.row(client)
                answer = client.request(action, {**found, **sent})
                self.page(answer, status)
                self.assertIn('Nothing was changed.' if status == 409 else 'Invalid Forest action.', said(answer[2]))
                self.assertIn('Return to the fight', said(answer[2]))
                after = self.row(client)
                for name in ('laston', 'allowednavs', 'restorepage', 'gentime', 'gentimecount', 'gensize'):
                    before.pop(name), after.pop(name)
                self.assertEqual(before, after)
        # Sent with a round, a run or an ability, it is refused, as it was.
        for address, values in ((FIGHT['forest'], {}), (RUN['forest'], {}), (SPECIAL['forest'], {'level': '1'})):
            with self.subTest(address):
                body = self.three(client)
                action, found = self.form(body, address, **values)
                self.page(client.request(action, {**found, 'target': '1'}), 400)
                self.assertEqual([300, 300, 0, 300], [foe['creaturehealth'] for foe in self.foes(client)])
        # A foe that may not be a target has no button.
        self.assertEqual([1, 3], [int(place) for place in re.findall(r'name="target" value="(\d+)"', self.three(client))])

    def test_two_tabs_that_choose(self):
        client = self.player('TwoTabs')
        first = second = self.three(client)
        self.press(client, first, 'forest.php?op=newtarget', target='1')
        # The second tab's form is the same form, used: it gets the page the first one gave.
        status, _, body = client.request(*self.form(second, 'forest.php?op=newtarget', target='3'))
        self.assertEqual((409, [None, 'Your target', None, None]), (status, [card['mark'] for card in cards(body)[1:]]))
        self.assertEqual([False, True, False, False], [bool(foe['istarget']) for foe in self.foes(client)])
        # After a round it is an old form like any other.
        self.press(client, body, FIGHT['forest'])
        self.assertSmall(client.request(*self.form(second, 'forest.php?op=newtarget', target='3')), 'Return to the fight', KINDS['forest'][2])
        self.assertEqual([False, True, False, False], [bool(foe['istarget']) for foe in self.foes(client)])

    # The buttons and their keys ---------------------------------------------------------------------------------------------

    def keys(self, body):
        found = re.search(r"data-rz-keys='([^']*)'", body)
        return [] if found is None else json.loads(html.unescape(found.group(1)))

    def test_the_abilities_and_the_keys(self):
        names = {'MP': ('specialtymysticpower', ['Regeneration', 'Earth Fist', 'Siphon Life', 'Lightning Aura']), 'TS': ('specialtythiefskills', ['Insult', 'Poison Blade', 'Hidden Attack', 'Backstab']),
                 'DA': ('specialtydarkarts', ['Skeleton Crew', 'Voodoo', 'Curse Spirit', 'Wither Soul'])}
        for specialty, (module, abilities) in names.items():
            client = self.player('Skilled' + specialty, [] if specialty == 'MP' else [(module, 'skill', 9), (module, 'uses', 9)], specialty=specialty)
            for uses, count in ((9, 4), (4, 3), (1, 1), (0, 0)):
                self.query('UPDATE module_userprefs SET value=? WHERE modulename=? AND setting=? AND userid=?', [str(uses), module, 'uses', client.acctid])
                self.stored_fight(client, 'forest', self.foe(ETTIN, 300, 300))
                body = self.show(client, 'forest.php?op=fight')
                group = re.search(r'<section class="rz-battle-group rz-battle-group-special".*?</section>', body, re.S)
                self.assertEqual(count > 0, group is not None)
                pressed = re.findall(r'<button class="button" data-rz-key="(\d)" aria-keyshortcuts="(\d)"><span class="rz-key" aria-hidden="true">(\d)</span>'
                                     r'<span class="rz-two"><b>([^<]*)</b> <small>([^<]*)</small></span></button>', group.group(0) if group else '')
                self.assertEqual([(str(n + 1),) * 3 + (abilities[n], ['1 use', '2 uses', '3 uses', '5 uses'][n]) for n in range(count)], pressed)
                if group:
                    self.assertIn('<span class="rz-battle-note">' + ('1 use left' if uses == 1 else f'{uses} uses left') + '</span>', group.group(0))
                # Fight and Run first in the page's data, then the abilities, each a press of the page's own button.
                self.assertEqual([['F', 'press'], ['R', 'press'], *([str(n + 1), 'press'] for n in range(count))], sorted(self.keys(body), key=lambda key: (key[0].isdigit(), key[0])))
        # The effect keeps the name it is stored with.
        client = self.player('Poisons', [('specialtythiefskills', 'skill', 9), ('specialtythiefskills', 'uses', 9)], specialty='TS')
        self.stored_fight(client, 'forest', self.foe(ETTIN, 300, 300))
        _, body = self.press(client, self.show(client, 'forest.php?op=fight'), SPECIAL['forest'], level='2')
        self.assertIn('`^Poison Attack', self.row(client)['bufflist'])

    def automatic(self, body):
        """Automatic fighting on a page: each button's words, its key, and the rounds its form sends; and nothing where there is none."""
        group = re.search(r'(?s)<section class="rz-battle-group rz-battle-group-auto" aria-labelledby="rz-battle-auto"><h2 class="rz-battle-grouphead"><span id="rz-battle-auto">Automatic Fighting</span></h2>'
                          r'<div class="rz-battle-buttons">(.*?)</div></section>', body)
        if group is None:
            self.assertNotIn('Automatic Fighting', body)
            return []
        found = re.findall(r'(?s)<form method="POST" action="([^"]+)">(.*?)<button class="button" data-rz-key="(\w)" aria-keyshortcuts="(\w)"><span class="rz-key" aria-hidden="true">(\w)</span>([^<]*)</button></form>', group[1])
        self.assertEqual(group[1].count('<form'), len(found))
        shown = []
        for action, fields, *keys, words in found:
            self.assertEqual(1, len(set(keys)))
            sent = re.findall(r'name="(?:rounds|auto)" value="(\w+)"', fields) or re.findall(r'(?:&amp;|&)auto=(\w+)', action)
            shown.append((words, keys[0], *sent))
        return shown

    # The settings' four choices: automatic fighting off, and on with "Never", "Always" and "Only when the player cannot run".
    CHOICES = ((0, 1), (1, 0), (1, 1), (1, 2))

    def test_what_automatic_fighting_offers_and_takes(self):
        """Maintenance task 89b: each fight with each of the settings' four choices, against one foe and, where a fight can have more, three. To the end is offered and taken with "Always", and with "Only
        when the player cannot run" in the fights nobody runs from; the dead can flee, and until then the graveyard offered it with that too. In the forest and on the road the button says how far it goes."""
        few = [('For 5 Rounds', '5', 'five'), ('For 10 Rounds', '0', 'ten')]
        refused = {'dragon': 409}
        for kind in KINDS:
            client, _, _ = self.begin(kind, 'Auto' + kind)
            for several in ((False, True) if kind in ('forest', 'road') else (False,)):
                for on, full in self.CHOICES:
                    with self.subTest(kind=kind, several=several, on=on, full=full):
                        self.setting('autofight', on)
                        self.setting('autofightfull', full)
                        end = [] if not on or not (full == 1 or full == 2 and kind not in RUN) else [('Until current enemy dies' if several else 'Until End', 'U', 'full')]
                        offers = (few if on else []) + end

                        def fresh():
                            if kind in ('forest', 'road'):
                                # The third is dead: one who stands is one foe, whoever else lies there.
                                foes = [self.foe(ETTIN, 30, 84, creatureattack=1), self.foe(STEAM, 300 if several else 0, 300, creatureattack=1), self.foe(ETTIN, 0, 84)]
                                self.stored_fight(client, kind, *(foes if several else [foes[0], foes[2]]), hitpoints=500)
                            body = self.show(client, KINDS[kind][2])
                            return self.press(client, body, FIGHT[kind])[1] if kind == 'player' else body
                        body = fresh()
                        self.assertEqual(offers, self.automatic(body))
                        # What a fight takes is what it offers: anything else is refused and changes nothing.
                        for rounds in {'five', 'ten', 'full'} - {offer[2] for offer in offers}:
                            address, fields = self.form(body, FIGHT[kind])
                            if kind == 'player':
                                address += '&auto=' + rounds
                                self.allow(client.acctid, address)
                            else:
                                fields['auto' if kind == 'dragon' else 'rounds'] = rounds
                            before = self.row(client)['badguy']
                            self.assertEqual(refused.get(kind, 400), client.request(address, fields)[0], rounds)
                            self.assertEqual(before, self.row(client)['badguy'])
                            body = self.show(client, KINDS[kind][2])

    def test_automatic_rounds_do_what_they_did(self):
        """5 and 10 rounds are as many items of the lines, and to the end is the current foe's end: the fight's, with one foe who stands."""
        self.setting('autofight', 1)
        self.setting('autofightfull', 1)
        for kind in ('forest', 'road'):
            client = self.player('Rounds' + kind)
            for rounds, count in (('five', 5), ('ten', 10)):
                with self.subTest(kind=kind, rounds=rounds):
                    self.stored_fight(client, kind, self.foe(STEAM, 9000, 9000, creatureattack=1), hitpoints=500)
                    _, body = self.press(client, self.show(client, KINDS[kind][2]), FIGHT[kind], rounds=rounds)
                    self.assertEqual(count, body.count('<li class="rz-battle-round">'))
            for others, ends in ((0, True), (1, False)):
                with self.subTest(kind=kind, others=others):
                    self.stored_fight(client, kind, self.foe(ETTIN, 9, 84, creatureattack=1), *[self.foe(STEAM, 9000, 9000, creatureattack=1)] * others, self.foe(ETTIN, 0, 84), hitpoints=500)
                    _, body = self.press(client, self.show(client, KINDS[kind][2]), FIGHT[kind], rounds='full')
                    self.assertEqual(ends, self.row(client)['badguy'] == '')
                    if not ends:
                        self.assertEqual([True, False, True], [foe['creaturehealth'] <= 0 for foe in self.foes(client)])
                        # One stands now: the words go to the end.
                        self.assertEqual(('Until End', 'U', 'full'), self.automatic(body)[-1])

    def test_the_keys_of_automatic_fighting_beside_the_others(self):
        """5, 0 and U, each a press of the page's own button, beside F and R and the abilities' 1 to 4, which are as they were; a key a link has stays the link's."""
        self.setting('autofight', 1)
        self.setting('autofightfull', 1)
        client = self.player('AutoKeys')
        self.stored_fight(client, 'forest', self.foe(ETTIN, 300, 300))
        body = self.show(client, 'forest.php?op=fight')
        self.assertEqual([[key, 'press'] for key in ('0', '1', '2', '3', '4', '5', 'F', 'R', 'U')], sorted(self.keys(body)))
        special = re.search(r'(?s)<section class="rz-battle-group rz-battle-group-special".*?</section>', body)[0]
        self.assertEqual(['1', '2', '3', '4'], re.findall(r' data-rz-key="(\w)"', special))
        self.assertLess(body.index('rz-battle-group-auto'), body.index('rz-battle-group-special'))

    def test_a_key_a_link_has_stays_the_links(self):
        self.setting('fixture_fight_nav', 1)
        client = self.player('LinkFirst')
        self.stored_fight(client, 'forest', self.foe(ETTIN, 300, 300))
        body = self.show(client, 'forest.php?op=fight')
        keys = self.keys(body)
        self.assertEqual([['F', 'go']], [key[:2] for key in keys if key[0] == 'F'])
        self.assertIn(['R', 'press'], keys)
        self.assertRegex(body, r'<button class="button rz-button-primary">Fight</button>')
        self.assertRegex(body, r'<button class="button" data-rz-key="R" aria-keyshortcuts="R"><span class="rz-key" aria-hidden="true">R</span>Run</button>')

    def test_every_form_of_a_fight_goes_once(self):
        """What behaviors.js reads (tests/browser/fight_page.py presses them): every form of the battle screen, and the mark on
        the forms that begin a fight."""
        self.setting('autofight', 1)
        for kind in KINDS:
            client, _, body = self.begin(kind, 'Once' + kind)
            screen = body[body.index('<div class="rz-battle">'):body.index('</main>')]
            self.assertEqual(body.count('<form'), screen.count('<form'))
            self.assertGreater(screen.count('<form'), 2 if kind != 'player' else 1)
        client = self.player('OnceBegins')
        # A master's challenge has its key too (maintenance task 54): test_training_page_http.py holds it, and a truant's.
        for address, mark in (('train.php', r' data-rz-key="M" aria-keyshortcuts="M" data-rz-once><span class="rz-key" aria-hidden="true">M</span>Challenge Now Anyway'),
                              # A village's row since maintenance task 66: "Set Out", its key and where it leads.
                              (ROAD + 'travel&city=Qexelcrag', ' accesskey="[A-Za-z]" aria-keyshortcuts="[A-Za-z]" data-rz-key="[A-Z]" data-rz-nav data-rz-once><span class="rz-key" aria-hidden="true">[A-Za-z]</span>Set Out<span class="rz-sr"> to Qexelcrag, a free trip</span>')):
            self.assertRegex(self.show(client, address), r'<button (?:type="submit" )?class="[^"]+"' + mark + '</button>')
        # The forest's searches, each with its key (maintenance task 53): test_forest_page_http.py holds each to the mark.
        body = self.show(client, 'forest.php')
        self.assertEqual((3, 3), (body.count('action="forest.php?op=search"'), len(re.findall(r'<button class="[^"]+" data-rz-key="[LST]" aria-keyshortcuts="[LST]" data-rz-once>', body))))

    # What a buff does without words ---------------------------------------------------------------------------------------

    QUIET = {'heals': {'regen': 9}, 'strikes': {'regen': -4}, 'sends': {'minioncount': 2, 'minbadguydamage': 3, 'maxbadguydamage': 3}, 'helps': {'minioncount': 1, 'minbadguydamage': -2, 'maxbadguydamage': -2},
             'misses': {'minioncount': 1, 'minbadguydamage': 0, 'maxbadguydamage': 0}, 'takes': {'minioncount': 1, 'mingoodguydamage': 5, 'maxgoodguydamage': 5}, 'drinks': {'lifetap': 1}, 'turns': {'damageshield': 1},
             'warms': {'aura': 1, 'regen': 6}}

    def test_a_buff_without_words_does_what_it_does_and_says_nothing(self):
        """Maintenance task 89: one that heals, strikes, gives back or turns damage, with none of its texts, in every kind of fight. Until then the page of a
        master's and a player's fight refused such a player, and the others put a message of PHP's in the error log."""
        friend = {'friend': {'name': 'Friend', 'hitpoints': 10, 'maxhitpoints': 40, 'attack': 1, 'defense': 1, 'abilities': {'fight': 0}, 'cannotdie': 0, 'used': 0, 'allowinshades': 1, 'allowinpvp': 1, 'allowintrain': 1}}
        for kind in KINDS:
            with self.subTest(kind=kind):
                client, _, _ = self.begin(kind, 'Quiet' + kind)
                stored, found = self.row(client), {}
                for says in ('', 'It does {damage}, says the fixture.'):
                    buffs = {name: {'name': name, 'rounds': 5, 'schema': 'module-fixture', 'allowinpvp': 1, 'allowintrain': 1, **effect, **({} if says == '' else dict.fromkeys(('effectmsg', 'effectnodmgmsg', 'effectfailmsg', 'auramsg'), says))}
                             for name, effect in self.QUIET.items()}
                    self.put(client.acctid, badguy=stored['badguy'], bufflist=self.serialized(buffs), companions=self.serialized(friend), **({'soulpoints': 60} if kind == 'torment' else {'hitpoints': 450}))
                    self.seed(4)
                    _, body = self.press(client, self.show(client, KINDS[kind][2]), FIGHT[kind])
                    self.assertIn('<li class="rz-battle-round">', body)
                    now = self.row(client)
                    found[says] = ({key: now[key] for key in ('hitpoints', 'soulpoints', 'gold', 'experience', 'companions')}, [int(foe['creaturehealth']) for foe in self.foes(client)], [plain(line) for line in lines(body)])
                quiet, loud = found.values()
                self.assertEqual(quiet[:2], loud[:2], 'with words and without them the round is the same')
                # The Shades set a living player's buffs aside.
                self.assertTrue(sum('says the fixture' in line for line in loud[2]) > 5 or kind == 'torment', loud[2])
                self.assertEqual([line for line in loud[2] if 'says the fixture' not in line], quiet[2])
                self.assertNotIn('', quiet[2])

    def test_a_buffs_text_that_is_none_is_refused_as_it_was(self):
        for kind in ('master', 'player'):
            for number, (name, text_) in enumerate((name, text_) for name in ('effectmsg', 'effectnodmgmsg') for text_ in (['It does {damage}.'], 7)):
                with self.subTest(kind=kind, name=name, text=text_):
                    client, _, _ = self.begin(kind, f'NoText{kind}{number}')
                    self.put(client.acctid, bufflist=self.serialized({'odd': {'name': 'Odd', 'rounds': 5, 'schema': 'module-fixture', 'allowinpvp': 1, 'allowintrain': 1, 'regen': 1, 'effectmsg': '', 'effectnodmgmsg': '', name: text_}}))
                    self.allow(client.acctid, KINDS[kind][2])
                    status, _, body = client.request(KINDS[kind][2])
                    self.assertNotIn('class="rz-battle"', body)
                    self.assertEqual(409, status)
                    # The game reads no such buff at all, before any fight does.
                    self.assertIn('a stored part is damaged (buffs)', self.error_log.read_text())
                    self.error_log.write_text('')

    # A module that changes the player as the page ends -------------------------------------------------------------------

    def first_press(self, client, address, **values):
        """The page whose form is pressed for the first time is drawn with the module on, and so is the one the press gives."""
        given = self.query("SELECT value FROM settings WHERE setting='fixture_fight_gives'")[0]['value']
        before = self.row(client)
        _, body = self.press(client, self.show(client, *address), *values.pop('to'), **values)
        self.assertNotIn('That action has expired', said(body))
        if given == 'gold':
            # Both pages gave: neither press stopped the module or the save.
            self.assertGreaterEqual(int(self.row(client)['gold']), int(before['gold']) + 14)
        return body

    def test_every_first_press_works_when_a_module_changes_the_player_as_the_page_ends(self):
        """Every kind of round in the forest, on the road, with a master and with a player, and the attack that begins the last. Until
        maintenance task 89 each of these was refused the first time."""
        self.setting('autofight', 1)
        self.setting('autofightfull', 1)
        rounds = [{}, {'rounds': 'five'}, {'rounds': 'ten'}, {'rounds': 'full'}]
        gives = lambda what: self.setting('fixture_fight_gives', what)  # noqa: E731
        fought = lambda body: self.assertIn('<li class="rz-battle-round">', body)  # noqa: E731
        for kind in ('forest', 'road'):
            for what, values in [*[('gold', values) for values in rounds], ('maxhitpoints', {}), ('attack', {'rounds': 'five'}), ('buff', {})]:
                with self.subTest(kind=kind, gives=what, **values):
                    client = self.player(f'Late{kind}{what}{values.get("rounds", "")}')
                    self.stored_fight(client, kind, self.foe(ETTIN, 60, 84))
                    gives(what)
                    fought(self.first_press(client, (KINDS[kind][2], KINDS[kind][1]), to=(FIGHT[kind],), **values))
                    gives('')
            with self.subTest(kind=kind, run=True):
                client = self.player(f'LateRun{kind}')
                gives('gold')
                def prepare():
                    self.stored_fight(client, kind, self.foe(ETTIN, 84, 84), hitpoints=500)
                    return self.row(client)
                _, body = self.until(prepare, lambda _: (None, self.first_press(client, (KINDS[kind][2], KINDS[kind][1]), to=(RUN[kind],))), lambda page: 'class="rz-fightbar">' not in page)
                self.assertEqual('', self.row(client)['badguy'])
                gives('')
        # A foe on its card.
        for what in ('gold', 'defense', 'buff'):
            with self.subTest(target=what):
                client = self.player('LateTarget' + what)
                self.three(client)
                gives(what)
                body = self.first_press(client, ('forest.php?op=fight', 'The Forest'), to=('forest.php?op=newtarget',), target='3')
                self.assertEqual([None, None, None, 'Your target'], [card['mark'] for card in cards(body)[1:]])
                gives('')
        # A master: the fight is begun with the module off, and each page after that with it on.
        for what, values in [*[('gold', values) for values in rounds], ('defense', {}), ('buff', {'rounds': 'ten'})]:
            with self.subTest(kind='master', gives=what, **values):
                client, _, _ = self.begin('master', f'LateMaster{what}{values.get("rounds", "")}')
                gives(what)
                fought(self.first_press(client, (KINDS['master'][2], KINDS['master'][1]), to=(FIGHT['master'],), **values))
                gives('')
        for what, auto in [*[('gold', auto) for auto in ('', '&auto=five', '&auto=ten', '&auto=full')], ('attack', ''), ('buff', '&auto=five')]:
            with self.subTest(kind='player', gives=what, auto=auto):
                client, _, _ = self.begin('player', f'LatePvp{what}{auto[6:]}')
                gives(what)
                # The page with the automatic rounds is the one a round gives.
                fought(self.first_press(client, (KINDS['player'][2], KINDS['player'][1]), to=(FIGHT['player'],)))
                if auto and self.row(client)['badguy']:
                    body = self.page(client.request(*self.form(self.show(client, KINDS['player'][2]), FIGHT['player'])))
                    if self.row(client)['badguy']:
                        _, body = self.press(client, body, FIGHT['player'] + auto)
                    fought(body)
                gives('')

    def test_the_attack_that_starts_a_players_fight_works_the_first_time_too(self):
        """From the page with the one button, from the fields' list and from the inn's, with someone else on each list."""
        inn = self.query("SELECT value FROM settings WHERE setting='innname'")[0]['value']
        bribe = 'inn.php?op=bartender&act=bribe&type=gem&amt=3'
        for number, address in enumerate(('pvp.php?act=attack&name={}', 'pvp.php', 'inn.php?op=bartender&act=listupstairs')):
            upstairs = '&inn=1' if number == 2 else ''
            for what in ('gold', 'attack', 'buff'):
                with self.subTest(address=address, gives=what):
                    client = self.player(f'LateAttack{number}{what}', gems=60)
                    foes = [self.account(f'LateFoe{number}{what}{n}') for n in range(2)]
                    for foe in foes:
                        self.put(foe, race='Elf', level=8, hitpoints=400, maxhitpoints=400, attack=16, defense=16, weapon='Rusty Halberd', age=20, experience=9000, gold=70, alive=1,
                                 location=inn if upstairs else 'Degolburg', boughtroomtoday=1 if upstairs else 0, loggedin=0, pvpflag='2000-01-01 00:00:00', lastnewday=self.today)
                    if upstairs:
                        self.until(lambda: self.show(client, bribe), lambda page: self.press(client, page, bribe), lambda page: 'What can I do for you, kid?' in said(page))
                    self.setting('fixture_fight_gives', what)
                    body = self.show(client, address.format(foes[1]))
                    _, body = self.press(client, body, f'pvp.php?act=attack{upstairs}&name={foes[1]}')
                    self.assertIn('<div class="rz-battle">', body)
                    self.assertEqual([foes[1]], [int(foe['acctid']) for foe in self.foes(client)])
                    self.setting('fixture_fight_gives', '')
                    self.put(client.acctid, badguy='')

    def test_an_older_template_still_gives_whole_fights(self):
        """A host's own copy of the template from before these pages: each part it lacks is the safe frame's."""
        with self.older_template('fight(?!erportrait)|day|choice|next|place|master|challenge|newmaster', 44):
            for kind in KINDS:
                client, request, body = self.begin(kind, 'OldFrame' + kind)
                self.assertEqual(['player', 'foe'], [card['kind'] for card in cards(body)])
                request, body = self.press(client, body, FIGHT[kind])
                self.assertEqual(['cards', 'bar', 'lines'], self.order(body)[:3])
                self.assertSameAnswer(client, request, body)
            client = self.player('OldFrameTurns')
            _, body = self.press(client, self.three(client), 'forest.php?op=newtarget', target='1')
            self.assertEqual('Your target', cards(body)[2]['mark'])


if __name__ == '__main__':
    unittest.main()
