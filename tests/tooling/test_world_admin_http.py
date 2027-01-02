"""World over HTTP: the content editors, and the Players follow-ups (Maintenance task 16; docs/history/maintenance/MAINT16-20261203.md).

Direction B's sixth step (docs/history/maintenance/MAINT8A-20261201.md, sections 3 and 5): every World list is a staff list (lib/admin_table.php)
with header cells, a caption and one Actions column of named buttons, each page titled as its navigation entry; the
creature levels and the weapon and armor editors' dragon kills are one filter on the page, at the addresses they always
had (Creatures, Masters, Weapons and Armor are the staff's rows and their filter a choice since maintenance task 80, test_world_editors_http.py; Mounts,
Companions and Drinks are rows since task 81, test_mounts_companions_drinks_http.py); the Masters and Taunts help names each code by what lib/substitute.php gives; the mount and companion editors offer
only places this game has, show a stored place it lacks as available nowhere, ask yes or no as a choice, and the mount
list names each mount's owners; Drinks says which is a hard drink and asks before a delete; Rude Words keeps its
lists closed with their counts and finds a word without script (test_words_editors_http.py has it and the rows of Titles and Taunts since task 82). Then task 15's follow-ups (4a to 4j): a quick ban with
its reason emptied is refused, a section's moderation page shows 25, plain names for three buttons and two headings, a
module's comment section by its place's name, and the Message of the day window's plain title and named buttons.

These tests take the staff member's path: they sign in through the home page's form, press the village's Staff home link
and the page's own links, submit the page's own forms, and follow every redirect by its Location header. Each fails at
c9c1152.

They borrow test_staff_home_http.py's fixture and path helpers (taken from its class by name, so that none of its tests
runs twice), as test_players_admin_http.py does: the server runs on a symlinked copy of the tree with its own
configuration file, on the installed test database the shard's install left, with mail going to a capture. The synthetic
rows carry the class's marker, or belong to the class's accounts, and are removed; the modules a test turns on are put
back as they were.

The pages at 1440 and 390 wide are checked in a browser locally (the evidence doc); CI runs no browser.
"""
import hashlib
import html
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_game_settings_http import BrowserForms  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MEGA, PLAYER = 'WorldMega', 'WorldPlayer'
MARKER = 'w16-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
# The modules these tests turn on, each put back as it was: the two module editors, the Dark Horse tavern (a module that
# names its comment section) and the two race modules that answer the editors' place hooks (stablelocs, camplocs).
MODULES = ('dag', 'drinks', 'darkhorse', 'racehuman', 'racedwarf')
# Every World page and module editor, by the entry it is under: (entry, the links pressed from Staff home).
WORLD = [('Creatures', ['creatures.php']), ('Masters', ['masters.php']), ('Weapons', ['weaponeditor.php']), ('Armor', ['armoreditor.php']),
         ('Mounts', ['mounts.php']), ('Companions', ['companions.php']), ('Titles', ['titleedit.php']), ('Taunts', ['taunt.php']),
         ('Rude Words', ['badword.php']),
         # "Dag's Bounty Lists", and a list by its address, until maintenance task 82b.
         ('Bounties', ['runmodule.php?module=dag&manage=true']),
         # "Drink Editor" until maintenance task 81.
         ('Drinks', ['runmodule.php?module=drinks&act=editor'])]
# The codes lib/substitute.php replaces, each with what the help must say it gives (maintenance task 16; 1.1.2 called %s
# the subjective pronoun and %o the objective one, the other way round).
CODES = {'%w': "the player's name (also written {goodguy})", '%x': "the player's weapon (also written {weapon})",
         '%a': "the player's armor (also written {armor})",
         '%s': 'him or her: the player as the object of a sentence (the objective pronoun)',
         '%o': 'he or she: the player as the subject of a sentence (the subjective pronoun)',
         '%p': 'his or her: what belongs to the player (the possessive pronoun)'}
CODE = re.compile(r'<dt><code>([^<]*)</code></dt><dd>([^<]*)</dd>')
NOWHERE = '{} is not a place in this game'
# The one line that says what a press did (lib/done_note.php).
DONE = re.compile(r'<p class="rz-donenote" role="status">([^<]*)</p>')
QUICK_BAN_REFUSED = 'Nothing was taken down and nobody was banned. Look at:'

tables, one_table, content, cell_text = players.tables, players.one_table, players.content, players.cell_text


class WorldAdminHttpTests(unittest.TestCase):
    # The staff home tests' helpers, borrowed by name: no module-level name holds their class, so its tests are not
    # collected here.
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    local, follow = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow
    sign_in, server_time, count = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.server_time, home.StaffHomeHttpTests.count
    press = players.PlayersAdminHttpTests.press
    submit = players.PlayersAdminHttpTests.submit

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-world-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db = None
        cls.modules = {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = f = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            single = 0
            for value in f.values():
                if value & (value - 1) == 0:
                    single |= value
            # Every staff flag but the translator's, whose T links would stand beside every label.
            every = single & ~(f['SU_DOESNT_GIVE_GROTTO'] | f['SU_ANYONE_CAN_SET'] | f['SU_IS_TRANSLATOR'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: int(row['active']) for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?,?,?,?,?)', list(MODULES))}
            # The Cities module is bundled and installed off (maintenance task 28, Jim's decision of 2026-12-20): while it
            # is off, the race villages are no place here.
            if [int(row['active']) for row in cls.query("SELECT active FROM modules WHERE modulename='cities'")] != [0]:
                raise AssertionError('the Cities module is not installed inactive')
            cls.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', ['dag', 'drinks'])
            cls.accounts = {}
            for login, flags in ((MEGA, every), (PLAYER, 0)):
                cls.accounts[login] = cls.make_account(login, flags)
            arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None:
                cls.remove_rows()
                for acctid in getattr(cls, 'accounts', {}).values():
                    cls.remove_account(acctid)
                for name, active in cls.modules.items():
                    cls.query('UPDATE modules SET active=? WHERE modulename=?', [active, name])
        finally:
            if cls.db is not None:
                cls.db.stdin.close()
                cls.db.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    @classmethod
    def tearDownClass(cls):
        try:
            cls.server.terminate()
            cls.server.wait(timeout=10)
        finally:
            cls.cleanup()

    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']

    @classmethod
    def remove_rows(cls):
        """Removes every synthetic row the class made that is not one of its accounts: they all carry MARKER."""
        like = '%' + MARKER + '%'
        cls.query('DELETE FROM commentary WHERE comment LIKE ?', [like])
        cls.query('DELETE FROM moderatedcomments WHERE comment LIKE ?', [like])
        cls.query('DELETE FROM bans WHERE banreason LIKE ?', [like])
        cls.query('DELETE FROM mounts WHERE mountname LIKE ?', [like])
        cls.query('DELETE FROM companions WHERE name LIKE ?', [like])
        cls.query('DELETE FROM drinks WHERE name LIKE ?', [like])
        cls.query('DELETE FROM nastywords WHERE words LIKE ?', [like])
        cls.query('UPDATE accounts SET hashorse=0 WHERE acctid IN (?,?)', [cls.accounts.get(MEGA, 0), cls.accounts.get(PLAYER, 0)])
        for row in cls.query('SELECT acctid FROM accounts WHERE login LIKE ?', [MARKER + '%']):
            cls.remove_account(int(row['acctid']))

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        try:
            self.remove_rows()
            for name in MODULES[2:]:
                self.query('UPDATE modules SET active=? WHERE modulename=?', [self.modules.get(name, 0), name])
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # Fixtures and paths ---------------------------------------------------------------------------------------------

    def turn_on(self, *names):
        """Turns modules on for this test (tearDown puts them back)."""
        self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(names)) + ')', list(names))

    def staff_page(self, chain, login=MEGA):
        """Signs a staff member in, presses Staff home, then each link of `chain` in turn: (browser, page)."""
        browser, village = self.sign_in(login)
        path, status, page = self.press(browser, village, 'superuser.php')
        self.assertEqual(200, status)
        for address in chain:
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status, f'{address}: ' + text(page)[:300])
        return browser, page

    def again(self, browser, page, chain):
        """Staff home by the shell's entry on `page`, then each link of `chain`: the last page."""
        path, status, page = self.press(browser, page, 'superuser.php')
        for address in chain:
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status, address)
        return page

    def synthetic_accounts(self, count, uniqueid=None):
        """`count` players, logins MARKER-000 up: their acctids in login order."""
        for n in range(count):
            login = f'{MARKER}-{n:03d}'
            self.query("INSERT INTO accounts (login,name,password,superuser,emailaddress,lastip,uniqueid,regdate,restorepage,badguy,companions,"
                       "allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig,laston,lasthit,lastmotd) VALUES "
                       "(?,?,?,0,?,'198.18.16.9',?,'2026-12-01 00:00:00','village.php','','a:0:{}','a:0:{}','','a:0:{}','a:0:{}','a:0:{}','',NOW(),NOW(),NOW())",
                       [login, 'Farmboy ' + login, self.hash, login + '@example.org', hashlib.md5(login.encode()).hexdigest() if uniqueid is None else uniqueid])
        return [int(row['acctid']) for row in self.query('SELECT acctid FROM accounts WHERE login LIKE ? ORDER BY login', [MARKER + '-%'])]

    def mount(self, name, location='all', active=1):
        """A mount copied from the first one, named `name` (MARKER in it), stored at `location`: its id."""
        self.query("INSERT INTO mounts (mountname,mountdesc,mountcategory,mountbuff,mountcostgems,mountcostgold,mountactive,mountforestfights,"
                   "newday,recharge,partrecharge,mountfeedcost,mountlocation,mountdkcost) SELECT ?,'A synthetic mount.',?,mountbuff,1,100,?,"
                   "mountforestfights,newday,recharge,partrecharge,10,?,0 FROM mounts ORDER BY mountid LIMIT 1",
                   [name, 'World ' + MARKER, active, location])
        return int(self.query('SELECT mountid FROM mounts WHERE mountname=?', [name])[0]['mountid'])

    def companion(self, name, location):
        """A companion copied from the first one, named `name` (MARKER in it), stored at `location`: its id."""
        self.query("INSERT INTO companions (name,category,description,attack,attackperlevel,defense,defenseperlevel,maxhitpoints,maxhitpointsperlevel,"
                   "abilities,cannotdie,cannotbehealed,companionlocation,companionactive,companioncostdks,companioncostgems,companioncostgold,jointext,"
                   "dyingtext,allowinshades,allowinpvp,allowintrain) SELECT ?,?,description,attack,attackperlevel,defense,defenseperlevel,maxhitpoints,"
                   "maxhitpointsperlevel,abilities,cannotdie,cannotbehealed,?,1,0,1,100,jointext,dyingtext,allowinshades,allowinpvp,allowintrain "
                   "FROM companions ORDER BY companionid LIMIT 1", [name, 'World ' + MARKER, location])
        return int(self.query('SELECT companionid FROM companions WHERE name=?', [name])[0]['companionid'])

    def row(self, table, column, ident):
        return self.query(f'SELECT * FROM {table} WHERE {column}=?', [ident])

    def form(self, body, match):
        """The fields of the one form whose action `match` accepts, as a browser sends them (without the line break that begins a text box, which a save
        of nothing changed must not add): (action, {name: value})."""
        forms = BrowserForms()
        forms.feed(body)
        found = [(target, fields) for target, fields in forms.forms if match(target)]
        self.assertEqual(1, len(found), [target for target, _ in forms.forms])
        return found[0][0], dict(found[0][1])

    @staticmethod
    def select(page, name):
        """A select's options: [(value, label, selected)]."""
        found = re.search(r"<select name='" + re.escape(name) + r"'[^>]*>(.*?)</select>", page, re.S)
        assert found, name
        return [(html.unescape(m[1]), html.unescape(m[3]), bool(m[2])) for m in
                re.finditer(r"<option value=['\"]([^'\"]*)['\"]( selected)?>([^<]*)</option>", found.group(1))]

    # The staff's rows and the forms of Mounts, Companions and Drinks since maintenance task 81 (a table with an Actions column, and forms in tables, until then).

    @staticmethod
    def listed(page):
        """The rows of a staff list whose name has the marker: [(name, the line under it, what "More" holds)]."""
        return [(html.unescape(name), text(line), more) for name, line, more in re.findall(
            r"<li class='rz-srow rz-srow-in'><a class='rz-srow-text' href=\"[^\"]*\"><b>([^<]*)</b><small>(.*?)</small></a>.*?<details class='rz-smore'>(.*?)</details></div></li>", page, re.S) if MARKER in name]

    def saved(self, browser, page, address, said, **changes):
        """A thing's page saved: a 303 to its list, whose one line is `said`. Returns the list."""
        hops = self.follow(browser, address, {**dict(self.form(page, lambda action: action == address)[1]), **changes})
        self.assertEqual([303, 200], [hop[1] for hop in hops], text(hops[-1][3])[:300])
        self.assertEqual(address.split('?')[0], hops[-1][0])
        self.assertEqual([said], [html.unescape(line) for line in DONE.findall(hops[-1][3])])
        return hops[-1][3]

    def comment(self, words, section='village', author=None, when=0):
        self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)',
                   [section, author or self.accounts[PLAYER], words, self.server_time(when)])
        return int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])

    # TESTS 1: every World page --------------------------------------------------------------------------------------

    def test_every_world_page_is_a_staff_list_titled_as_its_entry(self):
        """TESTS 1: a crawl of every World page and module editor, each reached by its link: every table that is not a
        form's layout is a staff list with a caption and header cells (th scope="col"), no row action is bracketed text,
        each list's actions are in one Actions column, and the page's title is the name of the entry it is under."""
        self.mount(f'Crawled {MARKER}')
        browser, page = self.staff_page([])
        visited = []
        for entry, chain in WORLD:
            page = self.again(browser, page, chain)
            with self.subTest(page=chain[-1]):
                self.assertEqual(entry, shell.title(page))
                self.assertEqual([entry], [e[2] for e in shell.staff_nav(page) if e[5]])
                part = content(page)
                lists = 0
                for t in re.finditer(r'<table(?P<attrs>[^>]*)>(?P<inner>.*?)</table>', part, re.S):
                    if re.search(r"class='rz-(?:showform|form-section|stack)'", t['attrs']):
                        continue
                    self.assertIn("class='rz-admin-table", t['attrs'], t.group(0)[:200])
                    self.assertRegex(t['inner'], r"\A<caption>[^<]+</caption><thead><tr class='trhead'>(?:<th scope='col'>.*?</th>)+</tr></thead>")
                    lists += 1
                # Creatures, Masters, Weapons and Armor are the staff's rows since maintenance task 80, and Mounts, Companions and Drinks since task 81,
                # and Titles and Taunts since task 82, each the way in to its page, its other presses named buttons under "More"; Rude Words holds its two
                # word lists, not a table (TESTS 8).
                rows = part.count("<li class='rz-srow rz-srow-in'>")
                self.assertEqual(entry in ('Creatures', 'Masters', 'Weapons', 'Armor', 'Mounts', 'Companions', 'Drinks', 'Titles', 'Taunts'), rows > 0)
                self.assertEqual(rows, len(re.findall(r"<div class='rz-srow-acts'><a class=\"button\" href=\"[^\"]*\" aria-label=\"Edit: [^\"]*\">Edit</a><details class='rz-smore'>", part)))
                # Bounties has the staff's rows too since maintenance task 82b, none of them the way in to a page; with no bounty open it says so.
                self.assertGreaterEqual(lists, 0 if entry in ('Rude Words', 'Bounties') or rows else 1)
                self.assertEqual(entry == 'Bounties', 'No bounty is open.' in part or 'op=closebounty' in part)
                for found in tables(page):
                    heads = [label for label, _ in found['heads']]
                    if 'Actions' in heads:
                        self.assertEqual('Actions', heads[-1], found['caption'])
                    # Every button and form is in the Actions column; a link elsewhere only names something (a mount's
                    # owners), never acts.
                    for row in found['rows']:
                        for label, inner in row.items():
                            if label != 'Actions':
                                self.assertNotRegex(inner, r'<(?:button|form)\b', label)
                                self.assertNotRegex(inner, r'>(?:Edit|Del|Delete|Activate|Deactivate|Give|Take)</a>', label)
                words = text(part)
                for bracket in re.findall(r'\[[^\]]{0,40}\]', words):
                    self.assertFalse(re.search(r'\b(Edit|Del|Delete|Activate|Deactivate|Give|Take|Close|Owners?)\b', bracket), bracket)
                self.assertNotRegex(part, r'>\s*\[\s*<(?:a|input|button|form)\b')
                visited.append(chain[-1])
        self.assertEqual(len(WORLD), len(visited))

    # TESTS 2: the filters -------------------------------------------------------------------------------------------

    def chips(self, page):
        return [(html.unescape(href), html.unescape(name)) for href, name in shell.CHIP.findall(page)]

    def choice(self, page):
        """The levels or the sets of a list's find: [(value, words, chosen)]."""
        inner = re.search(r'<select name="level" id="rz-find-level">(.*?)</select>', page, re.S)[1]
        return [(html.unescape(value), html.unescape(words), bool(chosen)) for value, chosen, words in re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', inner)]

    def choose(self, browser, page, find, level, address):
        """A level or a set chosen and pressed: a 303 to its address, and the list there."""
        hops = self.follow(browser, find, {**dict(self.form(page, lambda action: action == find)[1]), 'level': level})
        self.assertEqual([(find, 303), (address, 200)], [hop[:2] for hop in hops])
        return hops[-1][3]

    def test_the_creature_level_filter_counts_and_filters_and_keeps_its_addresses(self):
        """TESTS 2: Creatures has one level filter on the page, a choice in its find since maintenance task 80 (chips until then), each level with its
        count, at 1.1.2's address (creatures.php?level=N); the chosen level is marked, and pressing "Find" lists exactly that level's creatures.
        The page has no links of its own."""
        counts = {int(r['level']): int(r['n']) for r in self.query('SELECT creaturelevel AS level, COUNT(*) AS n FROM creatures GROUP BY creaturelevel')}
        browser, page = self.staff_page(['creatures.php'])
        self.assertEqual([('all', f'Every level, with {sum(counts.values())}', False)] + [(str(level), f'{level}, with {n}', level == 1) for level, n in sorted(counts.items())], self.choice(page))
        self.assertEqual([], self.chips(page))
        self.assertFalse(shell.page_links(page))
        for level in (1, 5, max(counts)):
            page = self.choose(browser, page, 'creatures.php?op=search', str(level), f'creatures.php?level={level}')
            self.assertEqual([str(level)], [value for value, _, chosen in self.choice(page) if chosen])
            expected = sorted(int(r['creatureid']) for r in self.query('SELECT creatureid FROM creatures WHERE creaturelevel=?', [level]))
            found = re.findall(r"<a class='rz-srow-text' href=\"creatures\.php\?op=edit&amp;creatureid=([0-9]+)\"><b>[^<]*</b><small>Level ([0-9]+)[,.]", page)
            self.assertEqual(expected, sorted(int(ident) for ident, _ in found))
            self.assertEqual({str(level)}, {of for _, of in found})

    def test_the_weapon_and_armor_filters_by_dragon_kills_keep_their_addresses(self):
        """TESTS 2: the weapon and armor editors each have one dragon kill filter on the page in place of 1.1.2's "Weapons
        for N DKs" and "Armor for N DKs" links, a choice since maintenance task 80 (chips until then), each set at the old address (?level=N) with
        its count, from none to one past the highest; pressing "Show" lists exactly that set's rows."""
        for script, table, unit in (('weaponeditor.php', 'weapons', 'Weapons'), ('armoreditor.php', 'armor', 'Armor')):
            with self.subTest(editor=script):
                counts = {int(r['level']): int(r['n']) for r in self.query(f'SELECT level, COUNT(*) AS n FROM {table} GROUP BY level')}
                words = lambda n: 'No dragon kills' if n == 0 else '1 dragon kill' if n == 1 else f'{n} dragon kills'
                browser, page = self.staff_page([script])
                self.assertEqual([(str(level), f"{words(level)} ({counts.get(level, 'none')})", level == 0) for level in range(max(counts) + 2)], self.choice(page))
                self.assertEqual([], self.chips(page))
                self.assertFalse(shell.page_links(page))
                for level in (0, 3, max(counts) + 1):
                    page = self.choose(browser, page, script, str(level), f'{script}?level={level}')
                    self.assertEqual([str(level)], [value for value, _, chosen in self.choice(page) if chosen])
                    stat, name = ('damage', 'weaponname') if table == 'weapons' else ('defense', 'armorname')
                    stored = [(r[name], f"{r[stat]} {stat}, {int(r['value']):,} gold") for r in self.query(f"SELECT {name},{stat},value FROM {table} WHERE level=?", [level])]
                    self.assertEqual(sorted(stored), sorted((html.unescape(n), html.unescape(line)) for n, line in re.findall(r"<a class='rz-srow-text' href=\"[^\"]*\"><b>([^<]*)</b><small>([^<]*)</small></a>", page)))
                    if not stored:
                        self.assertIn(f'There is nothing here yet. Players with {level} dragon kills or more are sold what those with {level - 1} dragon kills are, until there is.', text(content(page)))

    # TESTS 3: the substitution help ---------------------------------------------------------------------------------

    def test_the_pronoun_help_names_each_code_by_what_substitute_gives(self):
        """TESTS 3: the Masters and Taunts forms name every code lib/substitute.php replaces by what it gives, and the
        substitution itself is checked: for a male and a female player %s gives him or her (the objective pronoun), %o he or
        she (the subjective), %p his or her (1.1.2's help called %s subjective and %o objective)."""
        given = {}
        for sex in (0, 1):
            given[sex] = self.php_eval(
                "require getenv('ROOT') . '/lib/substitute.php'; $session = ['user' => ['sex' => " + str(sex) + ", 'weapon' => 'Sword', 'armor' => 'Mail',"
                " 'name' => 'Hero']]; $badguy = ['creatureweapon' => 'Club', 'creaturename' => 'Ogre']; echo substitute('%s|%o|%p|%x|%a|%W|%X|{weapon}|{armor}');")
        self.assertEqual('him|he|his|Sword|Mail|Ogre|Club|Sword|Mail', given[0])
        self.assertEqual('her|she|her|Sword|Mail|Ogre|Club|Sword|Mail', given[1])
        for script, chain, other, intro in (('masters.php', ['masters.php', 'masters.php?op=edit&id=0'], 'master',
                                             'The following codes are supported in both speeches (case matters):'),
                                            ('taunt.php', ['taunt.php', 'taunt.php?op=edit'], 'monster', 'The following codes are supported (case matters):')):
            with self.subTest(page=script):
                browser, page = self.staff_page(chain)
                help_ = re.search(r"<div class='rz-codes'><p>([^<]*)</p><dl>(.*?)</dl></div>", page, re.S)
                self.assertIsNotNone(help_)
                self.assertEqual(intro, html.unescape(help_.group(1)))
                codes = {html.unescape(code): html.unescape(meaning) for code, meaning in CODE.findall(help_.group(2))}
                self.assertEqual(dict(CODES, **{'%W': f"the {other}'s name (also written {{badguy}})", '%X': f"the {other}'s weapon (also written {{creatureweapon}})"}), codes)
                for sex in (0, 1):
                    objective, subjective, possessive = given[sex].split('|')[:3]
                    self.assertIn(objective, codes['%s'].split(':')[0].split(' or '))
                    self.assertIn(subjective, codes['%o'].split(':')[0].split(' or '))
                    self.assertIn(possessive, codes['%p'].split(':')[0].split(' or '))
                self.assertNotIn('Subjective pronoun', text(page))
                self.assertNotIn('Objective pronoun', text(page))

    # TESTS 4: places ------------------------------------------------------------------------------------------------

    def test_no_editor_offers_a_place_the_game_lacks_and_a_stored_one_shows_as_available_nowhere(self):
        """TESTS 4: with the race modules on (they answer the place hooks) and no Cities module, the mount and companion
        forms offer only the village and Everywhere (c9c1152 offered Romar and Qexelcrag, which no player can reach); a mount
        stored at Romar and a companion stored at Qexelcrag show as available nowhere with the place named, in the form and
        in the list; viewing them stores nothing, and an unchanged save keeps the place. A save of another box keeps it too (maintenance task 81:
        an unchanged one writes nothing at all)."""
        self.turn_on('racehuman', 'racedwarf')
        village = self.query("SELECT value FROM settings WHERE setting='villagename'")
        village = village[0]['value'] if village else 'Degolburg'
        offered = [('all', 'Everywhere'), (village, f'The Village of {village}')]
        offered.sort()
        mid = self.mount(f'Stored at Romar {MARKER}', 'Romar')
        cid = self.companion(f'Stored at Qexelcrag {MARKER}', 'Qexelcrag')
        before = (self.row('mounts', 'mountid', mid), self.row('companions', 'companionid', cid))
        for script, add, field, ident, place, name in (('mounts.php', 'mounts.php?op=add', 'mountlocation', mid, 'Romar', 'mountname'),
                                                       ('companions.php', 'companions.php?op=add', 'companionlocation', cid, 'Qexelcrag', 'name')):
            with self.subTest(editor=script):
                browser, page = self.staff_page([script])
                # A new one is offered only the village and Everywhere.
                path, status, form = self.press(browser, page, add)
                self.assertEqual(offered, sorted((v, label) for v, label, _ in self.select(form, field)))
                # The list names the stored place under the row's name.
                page = self.again(browser, form, [script])
                rows = self.listed(page)
                self.assertEqual(1, len(rows))
                self.assertIn('Available nowhere: ' + NOWHERE.format(place), rows[0][1])
                form = self.again(browser, form, [script, f'{script}?op=edit&id={ident}'])
                options = self.select(form, field)
                self.assertEqual((place, 'Available nowhere: ' + NOWHERE.format(place), True), options[0])
                self.assertEqual(offered, sorted((v, label) for v, label, _ in options[1:]))
                self.assertIn(f'Stored as {place}, which no player can reach here: choose a place this game has. Saving keeps it until you do.', text(form))
                self.assertNotIn('The Village of Romar', form)
                self.assertNotIn('The Village of Qexelcrag', form)
        self.assertEqual(before, (self.row('mounts', 'mountid', mid), self.row('companions', 'companionid', cid)))
        # A save that leaves Availability as it is keeps the stored place.
        for script, ident, column, table, idcolumn, place, name, other in (
                ('mounts.php', mid, 'mountlocation', 'mounts', 'mountid', 'Romar', f'Stored at Romar {MARKER}', 'mountdesc'),
                ('companions.php', cid, 'companionlocation', 'companions', 'companionid', 'Qexelcrag', f'Stored at Qexelcrag {MARKER}', 'description')):
            browser, page = self.staff_page([script, f'{script}?op=edit&id={ident}'])
            before = self.row(table, idcolumn, ident)[0]
            page = self.saved(browser, page, f'{script}?op=save&id={ident}', 'Nothing was changed.')
            self.assertEqual(before, self.row(table, idcolumn, ident)[0])
            page = self.again(browser, page, [script, f'{script}?op=edit&id={ident}'])
            self.saved(browser, page, f'{script}?op=save&id={ident}', f'Saved: {name}.', **{other: 'Other words.'})
            self.assertEqual({**before, other: 'Other words.'}, self.row(table, idcolumn, ident)[0])
            self.assertEqual(place, before[column])

    # TESTS 5: yes or no ---------------------------------------------------------------------------------------------

    def test_yes_or_no_fields_are_choices_and_an_unchanged_save_stores_the_same(self):
        """TESTS 5: the mount form asks "The player can't be hurt" ("Player is invulnerable" until maintenance task 81) as a Yes or No choice
        (c9c1152 asked for a typed 1 or 0), Yes posting 1 and No what the buff stores for no; whether the buff stores 1, 0 or nothing, the form
        chooses the stored answer and an unchanged save stores exactly what was stored. The companion form's yes-or-no fields are such choices
        too (checkboxes that posted 1 until task 81), and an unchanged save stores the companion as it was."""
        name = f'Yes or no {MARKER}'
        mid = self.mount(name)
        edit, save = ['mounts.php', f'mounts.php?op=edit&id={mid}'], f'mounts.php?op=save&id={mid}'
        first = self.row('mounts', 'mountid', mid)[0]['mountbuff']
        browser, page = self.staff_page(['mounts.php'])
        # Each answer stored as 1.1.2's form and those since stored it, then shown, and saved with nothing changed.
        for answer, chosen in (('1', ('1', 'Yes')), ('0', ('0', 'No')), ('', ('', 'No')), (None, ('', 'No'))):
            with self.subTest(stored=answer):
                buff = self.php_eval('$b = unserialize(' + json.dumps(first) + '); ' + ('unset($b["invulnerable"]);' if answer is None else '$b["invulnerable"] = ' + json.dumps(answer) + ';') + ' echo serialize($b);')
                self.query('UPDATE mounts SET mountbuff=? WHERE mountid=?', [buff, mid])
                page = self.again(browser, page, edit)
                row = self.row('mounts', 'mountid', mid)
                options = self.select(page, 'buff_invulnerable')
                self.assertEqual([chosen], [(v, label) for v, label, selected in options if selected])
                self.assertEqual(['Yes', 'No'], [label for _, label, _ in options])
                self.assertEqual('1', options[0][0])
                named = re.search(r"<label for='mount-mountbuff-invulnerable'>(.*?)</label>", page, re.S)
                self.assertIsNotNone(named)
                self.assertEqual("The player can't be hurt", text(named.group(1)).strip())
                self.assertNotIn('1 = yes', text(page))
                page = self.saved(browser, page, save, 'Nothing was changed.')
                self.assertEqual(row, self.row('mounts', 'mountid', mid))
        # Each answer given through the form itself.
        for answer in ('1', ''):
            page = self.saved(browser, self.again(browser, page, edit), save, f'Saved: {name}.', buff_invulnerable=answer)
            self.assertEqual(answer, self.php_eval('$b = unserialize(' + json.dumps(self.row('mounts', 'mountid', mid)[0]['mountbuff']) + '); echo $b["invulnerable"] ?? "";'))
        name = f'Yes or no too {MARKER}'
        cid = self.companion(name, 'all')
        edit, save = ['companions.php', f'companions.php?op=edit&id={cid}'], f'companions.php?op=save&id={cid}'
        row = self.row('companions', 'companionid', cid)
        page = self.again(browser, page, edit)
        for field in ('cannotdie', 'cannotbehealed', 'allowinshades', 'allowinpvp', 'allowintrain'):
            options = self.select(page, field)
            self.assertEqual([('0', 'No'), ('1', 'Yes')], [(v, label) for v, label, _ in options], field)
            self.assertEqual([str(int(row[0][field]))], [v for v, _, selected in options if selected], field)
            self.assertRegex(page, rf"<label for='companion-{field}'>[^<]+</label><span class='rz-form-help' id='companion-{field}-help'>[^<]+</span>")
        page = self.saved(browser, page, save, 'Nothing was changed.')
        self.assertEqual(row, self.row('companions', 'companionid', cid))
        for field in ('cannotdie', 'cannotbehealed', 'allowinshades', 'allowinpvp', 'allowintrain'):
            now = self.row('companions', 'companionid', cid)[0]
            other = '0' if int(now[field]) else '1'
            page = self.saved(browser, self.again(browser, page, edit), save, f'Saved: {name}.', **{field: other})
            self.assertEqual({**now, field: other}, {**self.row('companions', 'companionid', cid)[0], field: str(self.row('companions', 'companionid', cid)[0][field])}, field)

    # TESTS 6: owners and delete -------------------------------------------------------------------------------------

    def test_the_mount_list_names_its_owners_and_says_how_to_delete_one(self):
        """TESTS 6: a mount's "More" names its first five owners by login, each a link to its account, then "and N more" (c9c1152: a count linked
        to the xml address; an Owners column until maintenance task 81); the xml address still answers with every owner; a mount that is for sale
        has no Delete, and the quiet line under the list says to stop selling it first ("Deactivate first to delete" on each row until task 81);
        once it isn't, its Delete asks first and deletes it by POST with its token, and a GET of the address deletes nothing. Maintenance task 20:
        it asks on a page from the server, naming what each owner gets back (5386b90 asked in the browser)."""
        name = f'Owned {MARKER}'
        mid = self.mount(name)
        owners = self.synthetic_accounts(7)
        self.query('UPDATE accounts SET hashorse=? WHERE acctid IN (' + ','.join('?' * len(owners)) + ')', [mid, *owners])
        browser, page = self.staff_page(['mounts.php'])
        rows = self.listed(page)
        self.assertEqual(1, len(rows))
        self.assertIn('7 owners.', rows[0][1])
        more = rows[0][2]
        named = [(re.search(r'userid=([0-9]+)', attributes)[1], text(words).strip()) for attributes, words in re.findall(r"<li><a ([^>]*)>(.*?)</a></li>", more, re.S)]
        self.assertEqual([(str(a), f'Farmboy {MARKER}-{n:03d}') for n, a in enumerate(owners[:5])], named)
        self.assertIn('and 2 more', text(more))
        self.assertNotIn('mounts.php?op=xml', more)
        self.assertIn('To delete one, stop selling it first. Anyone who owns it then gets the whole price back.', text(content(page)))
        self.assertNotRegex(more, r'op=del&')
        # The first owner's link opens its account.
        path, status, account = self.press(browser, page, f'user.php?op=edit&userid={owners[0]}')
        self.assertEqual((200, 'user.php'), (status, path.split('?')[0]))
        self.assertIn(f'{MARKER}-000', account)
        page = self.again(browser, account, ['mounts.php'])
        status, headers, xml = browser.request(f'mounts.php?op=xml&id={mid}')
        self.assertEqual(200, status)
        self.assertEqual(7, xml.count('<name name='))
        page = self.again(browser, page, ['mounts.php'])
        hops = self.follow(browser, f'mounts.php?op=deactivate&id={mid}', dict(self.form(page, lambda a: a == f'mounts.php?op=deactivate&id={mid}')[1]))
        self.assertEqual([303, 200], [hop[1] for hop in hops])
        page = hops[-1][3]
        self.assertEqual([f"{name} isn't for sale any more."], [html.unescape(line) for line in DONE.findall(page)])
        self.assertEqual(0, int(self.row('mounts', 'mountid', mid)[0]['mountactive']))
        more = self.listed(page)[0][2]
        delete = re.search(r'<form method="POST" action="mounts\.php\?op=del&amp;id=' + str(mid) + r'">((?:(?!</form>).)*)<button type="submit" class="[^"]*" aria-label="Delete: [^"]*">Delete</button></form>', more, re.S)
        self.assertIsNotNone(delete, more)
        self.assertIn('name="action_token"', delete.group(1))
        self.assertNotIn('data-rz-confirm', more)
        # A GET of the delete address deletes nothing.
        status, headers, body = browser.request(f'mounts.php?op=del&id={mid}')
        self.assertEqual(1, len(self.row('mounts', 'mountid', mid)))
        self.assertNotEqual(200, status)
        browser, page = self.staff_page(['mounts.php'])
        path, status, page = self.submit(browser, page, lambda a: a == f'mounts.php?op=del&id={mid}')
        self.assertEqual(200, status)
        self.assertIn('Each of its 7 owners loses it and gets its full price back: 1 gem and 100 gold to the bank.', text(page))
        self.assertEqual(1, len(self.row('mounts', 'mountid', mid)))
        path, status, page = self.submit(browser, page, lambda a: a == f'mounts.php?op=del&id={mid}')
        self.assertEqual((200, 'mounts.php'), (status, path))
        self.assertEqual([f'Deleted: {name}.'], [html.unescape(line) for line in DONE.findall(page)])
        self.assertEqual([], self.row('mounts', 'mountid', mid))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM accounts WHERE hashorse=?', [mid]))

    # TESTS 7: Drinks --------------------------------------------------------------------------------------------------

    def test_drinks_says_which_is_a_hard_drink_and_asks_before_a_delete(self):
        """TESTS 7: Drinks (the Drink Editor until maintenance task 81) says "Hard drink" on the row of each that is one, and asks for it by that
        name in its form ("Hard alcohol" in a column and in the form until then; c9c1152: "Hard Alchohol?"); every Delete asks first and is a POST
        with its token, as it was. Maintenance task 20: it asks on a page from the server (test_staff_questions_http.py), not in the browser."""
        list_ = 'runmodule.php?module=drinks&act=editor'
        browser, page = self.staff_page([list_])
        stored = self.query('SELECT drinkid,harddrink FROM drinks ORDER BY drinkid')
        rows = re.findall(r"<li class='rz-srow rz-srow-in'><a class='rz-srow-text' href=\"[^\"]*drinkid=([0-9]+)[^\"]*\"><b>[^<]*</b><small>(.*?)</small></a>.*?<details class='rz-smore'>(.*?)</details></div></li>", page, re.S)
        self.assertEqual([(str(r['drinkid']), int(r['harddrink']) == 1) for r in stored], [(ident, 'Hard drink.' in text(line)) for ident, line, _ in rows])
        self.assertIn(True, [int(r['harddrink']) == 1 for r in stored])
        self.assertNotIn('Alchohol', page)
        for ident, _, more in rows:
            delete = re.search(r'<form method="POST" action="runmodule\.php\?module=drinks&amp;act=editor&amp;op=del&amp;drinkid=' + ident + r'">((?:(?!</form>).)*)'
                               r'<button type="submit" class="[^"]*" aria-label="Delete: [^"]*">Delete</button></form>', more, re.S)
            self.assertIsNotNone(delete, more)
            self.assertRegex(delete.group(1), r"name=[\"']csrf_token[\"']")
            self.assertRegex(delete.group(1), r"name=[\"']action_token[\"']")
            self.assertNotIn('data-rz-confirm', more)
        path, status, form = self.press(browser, page, f'{list_}&op=edit&drinkid={stored[0]["drinkid"]}')
        self.assertEqual(200, status)
        self.assertRegex(form, r"<label for='drink-harddrink'>Hard drink</label>")
        self.assertNotIn('Alchohol', form)

    # TESTS 8: Rude Words --------------------------------------------------------------------------------------------

    def test_rude_words_keeps_its_lists_closed_and_finds_a_word_without_script(self):
        """TESTS 8: Rude Words (titled as its entry; Nasty words until maintenance task 82) shows each list closed, a disclosure that names its count and opens
        without script; its note names the setting by its Settings label and links to it; Find, a plain form, opens the
        lists with only the words that hold what was typed (c9c1152 printed every word on the page)."""
        held = self.query("SELECT words FROM nastywords WHERE type='good'")
        self.query("DELETE FROM nastywords WHERE type='good'")
        try:
            self.query("INSERT INTO nastywords (words,type) VALUES (?, 'good')", [f'{MARKER}alpha {MARKER}beta'])
            nasty = self.query("SELECT words FROM nastywords WHERE type='nasty'")
            # A word stored twice counts once.
            total = len({w for w in (nasty[0]['words'] if nasty else '').split(' ') if w.strip() != ''})
            browser, page = self.staff_page(['badword.php'])
            self.assertEqual('Rude Words', shell.title(page))
            self.assertEqual([('Filtered', f'{total} words'), ('Always Allowed', '2 words')], re.findall(r"<div class='rz-shead'><h2>([^<]*)</h2><span>([^<]*)</span></div>", page))
            words = re.compile(r"<details class='rz-fold rz-sline'( open)?><summary><b>(See [^<]*)</b> <span>([^<]*)</span></summary><div class='rz-sline-in'>(.*?)</div></details>", re.S)
            self.assertEqual([('', f'See All {total}', 'Hidden, so nobody reads them by accident'), ('', 'See All 2', 'Hidden, so nobody reads them by accident')], [found[:3] for found in words.findall(page)])
            self.assertNotIn('<script', content(page))
            setting = re.search(r"<p class='rz-snote rz-snote-links'>(.*?)</p>", page, re.S)
            self.assertIsNotNone(setting)
            self.assertEqual('The filter is on, for talk, bios, player mail and new names. Settings', re.sub(r'\s+', ' ', text(setting.group(1))).strip())
            self.assertIn('href="configuration.php?group=chat&amp;set=soap#rz-row-soap"', setting.group(1))
            path, status, found = self.submit(browser, page, lambda a: a == 'badword.php?op=find', {'find': f'{MARKER}al'})
            self.assertEqual(200, status)
            shown = words.findall(found)
            self.assertEqual([(' open', f'See All {total}'), (' open', 'See All 2')], [f[:2] for f in shown])
            self.assertEqual(f'1 has "{MARKER}al" in it', html.unescape(shown[1][2]))
            self.assertIn(f'{MARKER}alpha', text(shown[1][3]))
            self.assertNotIn(f'{MARKER}beta', text(shown[1][3]))
            self.assertEqual(f'0 have "{MARKER}al" in them', html.unescape(shown[0][2]))
            self.assertIn('No word in this list has that in it.', text(shown[0][3]))
            # The note's link opens the setting's group at its line.
            path, status, settings = self.press(browser, found, 'configuration.php?group=chat&set=soap#rz-row-soap')
            self.assertEqual((200, 'configuration.php'), (status, path.split('?')[0]))
            self.assertIn("id='rz-row-soap'", settings)
        finally:
            self.query("DELETE FROM nastywords WHERE type='good'")
            for row in held:
                self.query("INSERT INTO nastywords (words,type) VALUES (?, 'good')", [row['words']])

    # TESTS 9: Players follow-ups (4a to 4j) -------------------------------------------------------------------------

    def test_a_quick_ban_with_its_reason_emptied_is_refused(self):
        """TESTS 9 (4a): Take Down and Ban (Delete and Ban until maintenance task 99) with its reason emptied takes nothing down and bans nobody (c9c1152 saved a ban with no
        reason): the page says so plainly, with a 400, and keeps the tick (one box in place of two since maintenance task 76). Take Down alone asks for a reason too since task 99."""
        cid = self.comment(f'Rude {MARKER}')
        uniqueid = self.query('SELECT uniqueid FROM accounts WHERE acctid=?', [self.accounts[PLAYER]])[0]['uniqueid']
        bans = self.count('SELECT COUNT(*) AS n FROM bans')
        browser, page = self.staff_page(['moderate.php', 'moderate.php?op=said'])
        for press in ([('delnban', '1')], []):
            path, status, page = self.submit(browser, page, lambda a: a.startswith('moderate.php?op=commentdelete'), {'why': ' '},
                                             extra=[(f'comment[{cid}]', '1'), *press])
            self.assertEqual(400, status)
            self.assertIn(QUICK_BAN_REFUSED, text(page))
            self.assertIn('Look at: <a href="#rz-why"><span>Why</span>.</a>', page)
            self.assertRegex(page, rf"<input type='checkbox' name='comment\[{cid}\]'[^>]* checked>")
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM commentary WHERE commentid=?', [cid]))
        self.assertEqual(bans, self.count('SELECT COUNT(*) AS n FROM bans'))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM bans WHERE uniqueid=?', [uniqueid]))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM moderatedcomments WHERE comment LIKE ?', ['%' + MARKER + '%']))

    def test_moderation_pages_and_names(self):
        """TESTS 9 (4b, 4c, 4d, 4i): a section's own moderation page shows 25 comments a page (c9c1152: 100) with an Older
        link (1.1.2's Previous; maintenance task 36) to the rest; the button is "Take Down" and the record's "Put It Back", one for each row ("Delete checked
        comments" and "Restore" until maintenance task 76, "Delete" and one "Put Back" until task 99); a module's comment section is named by the place its module gives it ("Dark
        Horse Tavern"), on every place's list and in the record, not by its key ("darkhorse")."""
        self.turn_on('darkhorse')
        tavern = self.query("SELECT value FROM module_settings WHERE modulename='darkhorse' AND setting='tavernname'")
        tavern = tavern[0]['value'] if tavern else 'Dark Horse Tavern'
        for n in range(30):
            self.comment(f'Paged {n:02d} {MARKER}', when=-120 + n)
        self.comment(f'Etched {MARKER}', section='darkhorse')
        snapshot = self.php_eval("echo serialize(['commentid' => 1, 'section' => 'darkhorse', 'author' => 0, 'comment' => " + json.dumps(f'Deleted {MARKER}')
                                 + ", 'postdate' => '2026-12-01 00:00:00']);")
        self.query('INSERT INTO moderatedcomments (moderator,moddate,comment) VALUES (?,NOW(),?)', [self.accounts[MEGA], snapshot])
        browser, page = self.staff_page(['moderate.php', 'moderate.php?op=said'])
        item = r"<li class='rz-comment rz-mrow'>(.*?)</li>"
        line = [i for i in re.findall(item, content(page), re.S) if f'Etched {MARKER}' in i]
        self.assertEqual(1, len(line))
        self.assertEqual([tavern], [html.unescape(place) for place in re.findall(r"<span class='rz-comment-section'>([^<]*)</span>", line[0])])
        self.assertNotIn('darkhorse', text(content(page)))
        self.assertRegex(page, r"<button type='submit' class='[^']*' data-rz-ticked=\"Take Down %s\"[^>]*>Take Down</button>")
        self.assertNotIn('Delete checked', page)
        path, status, page = self.submit(browser, page, lambda a: a == 'moderate.php?op=said', {'area': 'village'})
        self.assertEqual(('moderate.php?op=said&area=village', 200), (path, status))
        items = re.findall(item, content(page), re.S)
        self.assertEqual(25, len(items))
        self.assertEqual([f'{n:02d}' for n in range(5, 30)], re.findall(r'Paged ([0-9]{2}) ' + MARKER, text(content(page))))
        older = re.search(r'<a class=\'button\' href="([^"]*)">Older</a>', page)
        self.assertIsNotNone(older)
        page = self.again(browser, page, ['moderate.php', 'moderate.php?op=audit'])
        self.assertRegex(page, r'<button type="submit" class="button" data-rz-once aria-label="Put It Back: The game">Put It Back</button>')
        self.assertNotIn('Unmoderate', page)
        rows = [i for i in re.findall(r"<li><(?:span|img)(.*?)</li>", content(page), re.S) if f'Deleted {MARKER}' in i]
        self.assertEqual(1, len(rows))
        self.assertEqual([tavern], [html.unescape(place) for place in re.findall(r"<span class='rz-comment-section'>([^<]*)</span>", rows[0])])
        self.assertIn('Taken down by ', text(rows[0]))
        self.assertNotIn('darkhorse', text(rows[0]))

    def test_plain_names_on_staff_home_the_account_page_and_add_a_ban(self):
        """TESTS 9 (4e, 4f, 4g, 4h): Staff Home's petitions line says "1 being worked on." (the status's name; "1 in progress." until
        maintenance task 77, "Marked In progress." until task 74); an account's
        page names its third press for what it does, "Let them in without confirming" ("Allow sign-in without confirmation" until
        maintenance task 75; its field kept; its question, a browser dialog at 5386b90, is on a page from the server since maintenance
        task 20);
        Add a Ban for an account with no browser ID says there is none on record instead of listing every such account (c9c1152's "same
        browser ID ()" list), and its addresses are named by what they are (maintenance task 77; "Accounts with a similar IP address"
        until then, c9c1152: "Similar IP's")."""
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (0,NOW(),1,?,'','192.0.2.16',?)", [f'[description] {MARKER}', MARKER[:32]])
        try:
            browser, staff = self.staff_page([])
            progress = self.count('SELECT COUNT(*) AS n FROM petitions WHERE status=1')
        finally:
            self.query('DELETE FROM petitions WHERE id=?', [MARKER[:32]])
        self.assertIn(f'{progress} being worked on.', text(staff))
        self.assertNotIn('In-Progress', staff)
        none, other = self.synthetic_accounts(2, uniqueid='')
        path, status, page = self.press(browser, staff, 'user.php')
        path, status, page = self.submit(browser, page, lambda a: a.startswith('user.php?op=search'), {'q': f'{MARKER}-000'})
        path, status, page = self.press(browser, page, f'user.php?op=edit&userid={none}')
        self.assertEqual(200, status)
        self.assertIn('<b>Let them in without confirming</b><small>Their email stays unconfirmed.</small>', page)
        self.assertIn('<button type="submit" class="button" name="clearvalidation" value="1" aria-label="Allow: Let them in without confirming">Allow</button>', page)
        self.assertNotIn('Mark Email As Valid', page)
        path, status, page = self.press(browser, page, f'user.php?op=setupban&userid={none}')
        self.assertEqual(200, status)
        words = text(content(page))
        self.assertIn('There is no browser on record for them, so nobody else can have the same one.', words)
        self.assertNotIn('The Same Browser', words)
        self.assertNotIn(f'{MARKER}-001', words.split('The Address ')[0])
        self.assertIn('The Address ', words)
        self.assertNotIn("Similar IP's", words)

    def test_the_message_of_the_day_has_a_plain_title_and_named_buttons(self):
        """TESTS 9 (4j): the Message of the day window is titled as its entry (c9c1152: "LoGD Message of the Day (MoTD)"), and
        its two links are named buttons at the same addresses (c9c1152: " [ Add MoTD | Add Poll ]")."""
        browser, staff = self.staff_page([])
        motd = [e for e in shell.staff_nav(staff) if e[3] == 'motd.php']
        self.assertEqual('Message of the Day', motd[0][2])
        path, status, page = self.press(browser, staff, 'motd.php')
        self.assertEqual(200, status)
        # In title case since maintenance task 71, and its entry since task 89b.
        self.assertEqual('Message of the Day', shell.title(page))
        self.assertIn('<title>Message of the Day</title>', page)
        self.assertIn("<div class='rz-motd-admin rz-motd-add'><a href='motd.php?op=add' class='button'>Add a message</a>"
                      "<a href='motd.php?op=addpoll' class='button'>Add a poll</a></div>", page)
        self.assertNotIn('LoGD Message of the Day', page)
        self.assertNotRegex(page, r'\[\s*<a href=\'motd\.php\?op=add')
        for address in ('motd.php?op=add', 'motd.php?op=addpoll'):
            status, headers, body = browser.request(address)
            self.assertEqual(200, status, address)


if __name__ == '__main__':
    unittest.main()
