"""Game and Records over HTTP (Maintenance task 17; docs/history/maintenance/MAINT17-20261203.md).

Direction B's seventh step (docs/history/maintenance/MAINT8A-20261201.md, sections 3 and 5): Modules opens on the installed modules, its
categories and the modules not installed a filter on the page, its counts in the singular where they are one, its row
actions named buttons, Deactivate and Uninstall asking first (Uninstall naming what is lost), and a module's Settings page
linking back to Modules; the Game log's categories, a find and a date range work together, paged, with the old addresses;
Stats shows readable times and sizes, one entry for its totals and a sign-in table with header cells and a caption;
Referring sites shows readable ages and explains Rebuild Sites, which asks first; Texts to Translate says plainly that
nothing waits; the translator's T links show only once turned on, for that session; a translator's Staff home names what
the flag opens. Then the text sweep: the drink editor's "Drunkenness", the Message of the day's forms' link back, the title
editor's reset in plain words that asks first, and the mount form without its stray "Mount Editor:" line.

These tests take the staff member's path: they sign in through the home page's form, press the village's Staff home link
and the page's own links, submit the page's own forms (a GET form as a browser sends it, every field in its query), and
follow every redirect by its Location header. Each fails at 3ae7b2b.

They borrow test_staff_home_http.py's fixture and path helpers (taken from its class by name, so that none of its tests
runs twice), as test_world_admin_http.py does: the server runs on a symlinked copy of the tree with its own configuration
file, on the installed test database the shard's install left, with mail going to a capture. The synthetic rows carry the
class's marker, or belong to the class's accounts, and are removed; the modules a test changes are put back as they were.

Maintenance task 18 (docs/history/maintenance/MAINT18-20261204.md) added the tests under "Maintenance task 18" below, each failing at 09a380e:
the list's bulk Deactivate and Uninstall ask first on a page from the server, naming every chosen module (and what
Uninstall loses), with nothing changed until the question is answered; an https:// referer from another site is recorded
and grouped under its site, Rebuild Sites reads both schemes, and a same-site referer is still not recorded; Stats' views
named in plain words; the Game log's ages in the words Referring sites uses; and the drinks module's "Drunkenness" in the
user editor.

Since maintenance task 78b Modules is made of the staff's parts (docs/UI-DESIGN-SPEC.md, "Modules"): what these tests held of it they hold of the
rows, "Show", the asking card and the line that says what a press did; test_modules_and_mail_http.py has the rest.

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
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Forms  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_modules_and_mail_http as modules  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MEGA, TRANSLATOR = 'RecordsMega', 'RecordsTranslator'
MARKER = 'r17-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
# The modules these tests change, each put back as it was: the two whose questions they read (Dag's bounties, with its
# own uninstall step; the drinks, deactivated and activated again) and the one whose editor they open.
MODULES = ('dag', 'drinks')
# Every Game and Records page this task made over, by the entry it is under: (entry, account, the links pressed from Staff
# home). Settings is test_game_settings_http.py's, Web Maintenance and Account Mail test_modules_and_mail_http.py's.
PAGES = [('Modules', MEGA, ['modules.php']), ('Modules', MEGA, ['modules.php', 'modules.php?cat=Inn']),
         ('Modules', MEGA, ['modules.php', 'modules.php?show=uninstalled']), ('Game Log', MEGA, ['gamelog.php']),
         ('Numbers', MEGA, ['stats.php']), ('Numbers', MEGA, ['stats.php', 'stats.php?op=graph']), ('Referring Sites', MEGA, ['referers.php']),
         # "Untranslated texts" until maintenance task 82b, when the list of a part was a page of its own.
         ('Texts to Translate', TRANSLATOR, ['untranslated.php']), ('Texts to Translate', TRANSLATOR, ['untranslated.php', 'untranslated.php?op=list'])]
# Those made of the staff's parts since maintenance tasks 74 (test_staff_records_http.py) and 78b, with no table.
PARTS = ('Modules', 'Game Log', 'Numbers', 'Referring Sites', 'Texts to Translate')
LIST = re.compile(r"\A<caption>[^<]+</caption><thead><tr class='trhead'>(?:<th scope='col'>.*?</th>)+</tr></thead>", re.S)
GAMELOG_DAYS = ('2025-03-01', '2025-03-02', '2025-03-03')

tables, one_table, content, cell_text = players.tables, players.one_table, players.content, players.cell_text


class RecordsAdminHttpTests(unittest.TestCase):
    # The staff home tests' helpers, borrowed by name: no module-level name holds their class, so its tests are not
    # collected here.
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, server_time, count = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.server_time, home.StaffHomeHttpTests.count
    submit = players.PlayersAdminHttpTests.submit

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-records-')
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
            # Every staff flag but the translator's, whose T links would stand beside every label; the translator alone.
            every = single & ~(f['SU_DOESNT_GIVE_GROTTO'] | f['SU_ANYONE_CAN_SET'] | f['SU_IS_TRANSLATOR'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.modules = {row['modulename']: int(row['active']) for row in cls.query(
                'SELECT modulename,active FROM modules WHERE modulename IN (?,?)', list(MODULES))}
            if sorted(cls.modules) != sorted(MODULES):
                raise AssertionError('the installed test database lacks ' + ', '.join(sorted(set(MODULES) - set(cls.modules))))
            cls.accounts = {}
            for login, flags in ((MEGA, every), (TRANSLATOR, f['SU_IS_TRANSLATOR'])):
                cls.accounts[login] = cls.make_account(login, flags)
            # The translator translates into English, the language the game ships in.
            cls.query('UPDATE accounts SET prefs=? WHERE acctid=?', ['a:1:{s:8:"language";s:2:"en";}', cls.accounts[TRANSLATOR]])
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
        cls.query('DELETE FROM gamelog WHERE message LIKE ? OR category LIKE ?', [like, like])
        cls.query('DELETE FROM referers WHERE uri LIKE ?', [like])
        cls.query('DELETE FROM modules WHERE modulename LIKE ?', ['records%'])
        cls.query('DELETE FROM untranslated WHERE intext LIKE ?', [like])
        cls.query('DELETE FROM translations WHERE outtext LIKE ?', [like])
        cls.query('DELETE FROM module_userprefs WHERE modulename=? AND setting=?', ['dag', MARKER[:20]])

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        try:
            self.remove_rows()
            for name, active in self.modules.items():
                self.query('UPDATE modules SET active=? WHERE modulename=?', [active, name])
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # Paths -----------------------------------------------------------------------------------------------------------

    def staff_page(self, chain, login=MEGA):
        """Signs a staff member in, presses Staff home, then each link of `chain` in turn: (browser, page)."""
        browser, village = self.sign_in(login)
        path, status, page = self.press(browser, village, 'superuser.php')
        self.assertEqual(200, status)
        for address in chain:
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status, f'{address}: ' + text(page)[:300])
        return browser, page

    def press(self, browser, page, address):
        """Presses the page's link to `address`, or, for a list of Modules, chooses it in "Show"."""
        if address.startswith('modules.php?') and 'op=' not in address and '<select name="list"' in page:
            self.assertIn(address, [option[0] for option in modules.options(page)])
            action, fields = self.form(page, lambda target: target == 'modules.php')
            hops = self.follow(browser, action, {**fields, 'list': address})
            self.assertEqual([303, 200], [hop[1] for hop in hops])
            return hops[-1][0], hops[-1][1], hops[-1][3]
        return players.PlayersAdminHttpTests.press(self, browser, page, address)

    def again(self, browser, page, chain):
        """Staff home by the shell's entry on `page`, then each link of `chain`: the last page."""
        path, status, page = self.press(browser, page, 'superuser.php')
        for address in chain:
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status, address)
        return page

    def get_form(self, browser, page, match, changes=None):
        """Submits the page's one GET form whose action `match` accepts as a browser does, every field in the query:
        the final hop's (path, status, body)."""
        action, fields = self.form(page, match)
        fields.update(changes or {})
        # A GET form's fields replace its action's query, as a browser sends them.
        hops = self.follow(browser, action.split('?')[0] + '?' + urllib.parse.urlencode(list(fields.items())))
        return hops[-1][0], hops[-1][1], hops[-1][3]

    # TESTS 8: every Game and Records page ----------------------------------------------------------------------------

    def test_every_game_and_records_page_is_a_staff_list_titled_as_its_entry(self):
        """TESTS 8: a crawl of every Game and Records page this task made over, each reached by its links: every table
        that is not a form's layout is a staff list with a caption and header cells (th scope="col"), no row action is
        bracketed text, buttons and forms sit only in the Actions column (the last), and the page's title is the name of
        the entry it is under, marked in the navigation."""
        self.query("INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,0)", [f'Crawled {MARKER}', 'records', self.server_time()])
        self.query("INSERT INTO referers (uri,count,last,site,dest,ip) VALUES (?,1,?,?,'home.php','192.0.2.17')",
                   [f'http://{MARKER}.example/crawl', self.server_time(-600), f'{MARKER}.example'])
        self.query("INSERT INTO untranslated (intext,language,namespace) VALUES (?,?,?)", [f'Crawled text {MARKER}', 'en', 'records'])
        visited = []
        for entry, login, chain in PAGES:
            browser, page = self.staff_page(chain[:-1], login)
            if chain[-1] == 'untranslated.php?op=list':
                # A part's list is the page's own form since maintenance task 82b (a page of its own, reached by a link, until then).
                path, status, page = self.get_form(browser, page, lambda target: target == 'untranslated.php', {'ns': 'records'})
                self.assertEqual('untranslated.php?ns=records&op=list', path)
                self.assertIn(f'<b>Crawled text {MARKER}</b></a></li>', page)
            else:
                path, status, page = self.press(browser, page, chain[-1])
            self.assertEqual(200, status)
            with self.subTest(page=chain[-1]):
                self.assertEqual(entry, shell.title(page))
                self.assertEqual([entry], [e[2] for e in shell.staff_nav(page) if e[5]])
                part = content(page)
                lists = 0
                for t in re.finditer(r'<table(?P<attrs>[^>]*)>(?P<inner>.*?)</table>', part, re.S):
                    self.assertIn("class='rz-admin-table", t['attrs'], t.group(0)[:200])
                    self.assertRegex(t['inner'], LIST)
                    lists += 1
                self.assertEqual(0 if entry in PARTS else 1, min(lists, 1), chain[-1])
                self.assertEqual(entry in PARTS, "class='rz-shead'" in part or "class='rz-slog'" in part or 'Every module is installed.' in part, chain[-1])
                for found in tables(page):
                    heads = [label for label, _ in found['heads']]
                    if 'Actions' in heads:
                        self.assertEqual('Actions', heads[-1], found['caption'])
                    for row in found['rows']:
                        for label, inner in row.items():
                            if label != 'Actions':
                                self.assertNotRegex(inner, r'<(?:button|form)\b', label)
                                self.assertNotRegex(inner, r'>(?:Edit|Del|Delete|Activate|Deactivate|Install|Uninstall|Reinstall|Settings|Translate)</a>', label)
                for bracket in re.findall(r'\[[^\]]{0,40}\]', text(part)):
                    self.assertFalse(re.search(r'\b(Edit|Del|Delete|Activate|Deactivate|Install|Uninstall|Reinstall|Settings|Translate|Return)\b', bracket), bracket)
                self.assertNotRegex(part, r'>\s*\[\s*<(?:a|input|button|form)\b')
                visited.append(chain[-1])
        self.assertEqual(len(PAGES), len(visited))

    # TESTS 2: Modules ----------------------------------------------------------------------------------------------

    def test_modules_opens_on_the_installed_modules_under_their_kinds(self):
        """TESTS 2: Modules opens on every installed module, on and off, under its kind; "Show" has that choice first, with their number, and is on
        it, each kind with its own, and the modules not installed last. Each choice is the list it says."""
        self.query("INSERT INTO modules (modulename,formalname,description,moduleauthor,active,filename,installdate,installedby,filemoddate,category,infokeys,version,download)"
                   " VALUES ('records17fixture',?,'','Records',0,'records17fixture.php',NOW(),'Records',NOW(),?,'||','1.0','')",
                   [f'Records {MARKER}', f'Records {MARKER}'])
        # A fresh install's modules are all inactive: one is turned on (put back by tearDown).
        self.query('UPDATE modules SET active=1 WHERE modulename=?', ['drinks'])
        installed = self.count('SELECT COUNT(*) AS n FROM modules')
        active = self.count('SELECT COUNT(*) AS n FROM modules WHERE active=1')
        browser, page = self.staff_page(['modules.php'])
        options = modules.options(page)
        self.assertEqual(('modules.php', f'All {installed}, by kind', True, ''), options[0])
        self.assertIn((f'modules.php?cat={urllib.parse.quote("Records " + MARKER)}', f'Records {MARKER} (1)', False, 'One Kind'), options)
        self.assertRegex(options[-1][1], r'\ANot installed \([0-9]+\)\Z')
        self.assertEqual(('modules.php?show=uninstalled', False), (options[-1][0], options[-1][2]))
        found = modules.rows(content(page))
        self.assertEqual(installed, len(found))
        self.assertEqual({('On', True), ('Off', False)}, {row['state'] for row in found})
        self.assertEqual(active, sum(row['state'][1] for row in found))
        kinds = [row['category'] for row in self.query('SELECT DISTINCT category FROM modules ORDER BY category')]
        self.assertEqual(kinds, [html.unescape(kind) for kind in re.findall(r"<div class='rz-shead'><h2>([^<]*)</h2>", content(page))])
        self.assertIn(f'Records {MARKER}', kinds)
        # The 1.1.2 lists' navigation links are gone: the kinds and the modules not installed are the choice.
        self.assertFalse([n for n in shell.page_links(page) if n['address'].startswith('modules.php')])
        path, status, page = self.press(browser, page, f'modules.php?cat={urllib.parse.quote("Records " + MARKER)}')
        self.assertEqual([f'Records {MARKER} 1.0'], [row['name'] for row in modules.rows(content(page))])
        path, status, page = self.press(browser, page, 'modules.php?show=uninstalled')
        self.assertEqual(200, status)
        self.assertEqual(('modules.php?show=uninstalled', options[-1][1], True, ''), modules.options(page)[-1])

    def test_turn_off_and_uninstall_ask_first_and_uninstall_says_what_is_lost(self):
        """TESTS 2: what can be done with an installed module is named buttons under its row's "More". Turn Off opens a
        question and changes nothing until its button is pressed; Uninstall opens a question that names, with counts,
        what uninstalling deletes (the settings, every player's preferences, its preferences on other things, its hooks)
        and what the module's own uninstall step does (Dag's: the bounty table), says it cannot be undone and offers
        turning it off instead; its Cancel goes back to the module's kind and nothing was deleted."""
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', list(MODULES))
        self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('dag',?,?,'1')", [MARKER[:20], self.accounts[MEGA]])
        browser, page = self.staff_page(['modules.php', 'modules.php?cat=Inn'])
        rows = {row['more'][-1][1].split('module=')[1].split('&')[0]: row for row in modules.rows(content(page))}
        self.assertEqual((['Settings'], ['Turn Off', 'Reinstall', 'Uninstall']), ([act[0] for act in rows['drinks']['acts']], [act[0] for act in rows['drinks']['more']]))
        self.assertIn(['Reinstall', 'modules.php?op=reinstall&module=drinks&cat=Inn', 'form', 'Reinstall: Exotic Drinks'], rows['drinks']['more'])
        # Turn Off asks first.
        path, status, question = self.press(browser, page, 'modules.php?op=deactivate&module=drinks&cat=Inn')
        self.assertEqual(200, status)
        self.assertIn('<h2 id=\'rz-staff-question-title\'>Turn Off Exotic Drinks?</h2>', question)
        self.assertIn('Players stop seeing it at once', text(question))
        self.assertEqual(1, self.count("SELECT active AS n FROM modules WHERE modulename='drinks'"))
        path, status, done = self.submit(browser, question, lambda target: target == 'modules.php?op=deactivate&module=drinks&cat=Inn')
        self.assertEqual((200, 'modules.php?cat=Inn'), (status, path))
        self.assertIn("Exotic Drinks is off. Its settings and every player's preferences for it are kept.", text(done))
        self.assertEqual(0, self.count("SELECT active AS n FROM modules WHERE modulename='drinks'"))
        # Uninstall asks first, and says exactly what is lost.
        counts = {name: self.count(sql, ['dag']) for name, sql in (
            ('settings', 'SELECT COUNT(*) AS n FROM module_settings WHERE modulename=?'),
            ('prefs', 'SELECT COUNT(*) AS n FROM module_userprefs WHERE modulename=?'),
            ('players', 'SELECT COUNT(DISTINCT userid) AS n FROM module_userprefs WHERE modulename=?'),
            ('objprefs', 'SELECT COUNT(*) AS n FROM module_objprefs WHERE modulename=?'),
            ('hooks', 'SELECT (SELECT COUNT(*) FROM module_hooks WHERE modulename=?) + (SELECT COUNT(*) FROM module_event_hooks WHERE modulename=\'dag\') AS n'))}
        bounties = self.count('SELECT COUNT(*) AS n FROM bounty')
        page = self.again(browser, done, ['modules.php', 'modules.php?cat=Inn'])
        path, status, question = self.press(browser, page, 'modules.php?op=uninstall&module=dag&cat=Inn')
        self.assertEqual(200, status)
        words = text(question)
        plural = lambda n, one, many: f'{n:,} {one if n == 1 else many}'  # noqa: E731
        for line in ('Uninstall Dag Durnick Bounties?', 'Dag Durnick Bounties (dag)', 'Uninstalling deletes, for good:',
                     f"Its settings: {plural(counts['settings'], 'stored value', 'stored values')}.",
                     f"Every player's preferences for it: {plural(counts['prefs'], 'value', 'values')} for {plural(counts['players'], 'account', 'accounts')}.",
                     f"Its preferences on mounts, creatures and other things: {plural(counts['objprefs'], 'value', 'values')}.",
                     f"Its {plural(counts['hooks'], 'hook', 'hooks')} and its entry in this list.",
                     f'Its own uninstall step deletes the bounty table: every bounty, open or closed ({bounties:,} now).',
                     'This cannot be undone: installing it again starts it with its default settings. To take it out of the game for a while and keep all of this, turn it off instead.'):
            self.assertIn(line, words)
        self.assertGreaterEqual(counts['prefs'], 1)
        self.assertIn('<button type=\'submit\' class=\'button rz-button-danger\' data-rz-once>Uninstall</button>', question)
        before = (counts, bounties, self.count("SELECT COUNT(*) AS n FROM modules WHERE modulename='dag'"))
        path, status, back = self.press(browser, question, 'modules.php?cat=Inn')
        self.assertEqual(200, status)
        self.assertIn(('modules.php?cat=Inn', 'Inn (' + str(self.count("SELECT COUNT(*) AS n FROM modules WHERE category='Inn'")) + ')', True, 'One Kind'), modules.options(back))
        self.assertEqual(before[2], 1)
        self.assertEqual(before[1], self.count('SELECT COUNT(*) AS n FROM bounty'))
        self.assertEqual(counts['settings'], self.count("SELECT COUNT(*) AS n FROM module_settings WHERE modulename='dag'"))

    def test_a_modules_settings_open_its_settings_page_whose_way_out_is_modules(self):
        """TESTS 2: a module's Settings, pressed in its row, opens its settings page, titled by the module's name, under Modules, whose way out
        is the list it was opened from."""
        browser, page = self.staff_page(['modules.php', 'modules.php?cat=Inn'])
        path, status, settings = self.press(browser, page, 'configuration.php?op=modulesettings&module=dag&cat=Inn')
        self.assertEqual(200, status)
        self.assertEqual('Dag Durnick Bounties', shell.title(settings))
        self.assertEqual(['Modules'], [e[2] for e in shell.staff_nav(settings) if e[5]])
        self.assertRegex(settings, r'<a class="rz-wayout" href="modules\.php\?cat=Inn')
        path, status, back = self.press(browser, settings, 'modules.php?cat=Inn')
        self.assertEqual((200, 'Modules'), (status, shell.title(back)))
        self.assertIn(('modules.php?cat=Inn', True), [(address, chosen) for address, _, chosen, _ in modules.options(back)])

    # TESTS 3: the Game log ------------------------------------------------------------------------------------------

    def gamelog_rows(self):
        """180 entries in one category over three days (every other one holding the find), five in another, one by the
        game, one by an account deleted since, one holding markup: {i: (date, message)}."""
        category = f'records-{MARKER}'
        made, values, parameters = {}, [], []
        for i in range(180):
            day = GAMELOG_DAYS[i % 3]
            when = f'{day} {10 + i // 60:02d}:{i % 60:02d}:00'
            message = f'Entry {i:03d} {MARKER}' + (f' needle-{MARKER}' if i % 2 == 0 else '')
            who = 0 if i == 3 else 2147480000 if i == 6 else self.accounts[MEGA]
            values.append('(?,?,0,?,?)')
            parameters += [message, category, when, who]
            made[i] = (when, message)
        for i in range(5):
            values.append('(?,?,0,?,?)')
            parameters += [f'Other {i} {MARKER}' if i else f'<b>Bold</b> & `4red`0 {MARKER}', f'other-{MARKER}', '2025-03-04 12:00:00', 0]
        self.query('INSERT INTO gamelog (message,category,filed,date,who) VALUES ' + ','.join(values), parameters)
        return made

    def entries(self, page):
        """The listed entries holding MARKER, as home.log_lines() reads them."""
        return [line for line in home.log_lines(home.content(page)) if MARKER in line['words']]

    def note(self, page):
        """The line that says how many match and which are shown."""
        return home.notes(home.content(page))[0]

    def test_the_game_log_filters_by_category_find_and_dates_alone_and_together_paged(self):
        """TESTS 3: the Game Log's find is one GET form: a box, a choice of every category with its count, and two dates; each
        works alone and together with the others, paged by 50 with all of them kept; the old addresses (cat=, start=) still work."""
        made = self.gamelog_rows()
        category = f'records-{MARKER}'
        address = f'gamelog.php?cat={urllib.parse.quote(category)}'
        log = lambda target: target == 'gamelog.php'
        browser, page = self.staff_page(['gamelog.php'])
        self.assertIn((category, f'{category} (180)', False), home.options(page, 'cat'))
        self.assertEqual(('', True), home.options(page, 'cat')[0][::2])
        self.assertRegex(home.options(page, 'cat')[0][1], r'\AEverything \([0-9,]+\)\Z')
        self.assertNotIn('>Clear</a>', page)
        # The category alone, paged.
        path, status, page = self.get_form(browser, page, log, {'cat': category})
        self.assertEqual(200, status)
        self.assertEqual([category], [value for value, _, chosen in home.options(page, 'cat') if chosen])
        self.assertEqual('180 entries match; showing 1 to 50 (page 1 of 4).', self.note(page))
        listed = self.entries(page)
        self.assertEqual([made[i][1] for i in sorted(made, key=lambda i: (made[i][0], i), reverse=True)][:50], [e['words'] for e in listed])
        path, status, page2 = self.press(browser, page, address + '&start=50')
        self.assertEqual('180 entries match; showing 51 to 100 (page 2 of 4).', self.note(page2))
        # The find alone (the category cleared), then the dates alone.
        path, status, page = self.press(browser, page2, 'gamelog.php')
        path, status, found = self.get_form(browser, page, log, {'q': f'needle-{MARKER}'})
        self.assertEqual(200, status)
        self.assertEqual('90 entries match; showing 1 to 50 (page 1 of 2).', self.note(found))
        self.assertTrue(all('needle-' + MARKER in e['words'] for e in self.entries(found)))
        self.assertIn((category, f'{category} (90)', False), home.options(found, 'cat'))
        self.assertNotIn('sfind-more" open', found)
        path, status, dated = self.get_form(browser, found, log, {'q': '', 'from': '2025-03-02', 'to': '2025-03-02'})
        self.assertIn('<details class="rz-fold rz-sfind-more" open>', dated)
        self.assertEqual({'Sunday, March 2, 2025'}, {e['day'] for e in self.entries(dated)})
        self.assertEqual(50, len(self.entries(dated)))
        # All three together, paged, each kept on the next page.
        path, status, together = self.get_form(browser, dated, log, {'cat': category, 'q': f'needle-{MARKER}', 'from': '2025-03-02', 'to': '2025-03-01'})
        expected = [i for i in made if i % 2 == 0 and i % 3 in (0, 1)]
        self.assertEqual(f'{len(expected)} entries match; showing 1 to 50 (page 1 of 2).', self.note(together))
        path, status, last = self.press(browser, together, f'{address}&q={urllib.parse.quote("needle-" + MARKER)}&from=2025-03-01&to=2025-03-02&start=50')
        self.assertEqual(f'{len(expected)} entries match; showing 51 to {len(expected)} (page 2 of 2).', self.note(last))
        shown = [e['words'] for e in self.entries(together) + self.entries(last)]
        self.assertEqual(sorted(made[i][1] for i in expected), sorted(shown))
        self.assertEqual({'2025-03-01', '2025-03-02'}, {re.search(r'name="' + name + r'"[^>]*value="([^"]*)"', last)[1] for name in ('from', 'to')})
        # Clear takes all of it away.
        self.assertIn('<a class="button" href="gamelog.php">Clear</a>', last)
        path, status, cleared = self.press(browser, last, 'gamelog.php')
        self.assertEqual([''], [value for value, _, chosen in home.options(cleared, 'cat') if chosen])
        # 1.1.2's addresses, typed or bookmarked: the category, the first entry shown, the Refresh link's start=0.
        for old, line in ((address, '180 entries match; showing 1 to 50 (page 1 of 4).'), (address + '&start=150', '180 entries match; showing 151 to 180 (page 4 of 4).'),
                          ('gamelog.php?start=0', None)):
            status, _, body = browser.request(old)
            self.assertEqual(200, status, old)
            if line:
                self.assertEqual(line, self.note(body))
        # Values the page does not take are refused.
        for bad in ('gamelog.php?from=2025-02-30', 'gamelog.php?start=-1', 'gamelog.php?q=' + 'x' * 101, 'gamelog.php?to=yesterday'):
            self.assertEqual(400, browser.request(bad)[0], bad)

    def test_the_game_log_names_every_actor_and_shows_markup_as_text(self):
        """TESTS 3: an entry no account wrote says "The game" and one by an account deleted since says so with its
        number, never 1.1.2's "( )"; an entry holding markup shows it as text, its colour codes taken out (maintenance task 74)."""
        self.gamelog_rows()
        browser, page = self.staff_page(['gamelog.php'])
        category = 'gamelog.php?cat=' + urllib.parse.quote(f'records-{MARKER}')
        page = self.follow(browser, category + '&start=150')[-1][3]
        by = {e['words'].split(' ')[1]: e['who'] for e in self.entries(page)}
        self.assertEqual(f'The game · records-{MARKER}', by['003'])
        self.assertEqual(f'Account 2147480000 (deleted) · records-{MARKER}', by['006'])
        self.assertEqual(f'Farmboy {MEGA} · records-{MARKER}', by['000'])
        self.assertNotIn('( )', text(content(page)))
        page = self.follow(browser, f'gamelog.php?cat={urllib.parse.quote("other-" + MARKER)}')[-1][3]
        self.assertNotIn('<b>Bold</b>', page)
        self.assertIn(f"&lt;b&gt;Bold&lt;/b&gt; &amp; red {MARKER}</p>", page)
        self.assertNotIn('( )', text(content(page)))

    # TESTS 4: Numbers ---------------------------------------------------------------------------------------------

    def test_stats_reads_in_units_with_one_page_for_its_totals_and_every_day_a_link_away(self):
        """TESTS 4: Numbers' totals read in units (a time in seconds or minutes, a size in KB or MB), not 1.1.2's
        "0d0h0m0.06s" and bytes; stats.php?op=stats still opens the same page; every day is a link away, its running total ending
        at the number of accounts."""
        browser, page = self.staff_page([])
        # The totals as they stand before Numbers is opened: each request adds its own time and size when it ends.
        row = self.query('SELECT COUNT(*) AS a, SUM(gentimecount) AS c, SUM(gentime) AS t, SUM(gensize) AS s FROM accounts')[0]
        path, status, page = self.press(browser, page, 'stats.php')
        self.assertEqual(200, status)
        self.assertEqual([], shell.page_links(page))
        expected = json.loads(self.php_eval("require getenv('ROOT') . '/lib/dhms.php'; $c=" + str(int(row['c'])) + "; $t=" + str(float(row['t'])) + "; $s=" + str(float(row['s']))
                                            + "; echo json_encode([resurrection_readable_duration($t), resurrection_readable_size($s), resurrection_readable_duration($t/$c), resurrection_readable_size($s/$c)]);"))
        tiles = dict(re.findall(r'<div><dt>([^<]*)</dt><dd>([^<]*)</dd></div>', page))
        self.assertEqual({'Accounts': f"{int(row['a']):,}", 'Pages shown': f"{int(row['c']):,}", 'To make a page': expected[2], 'Size of a page': expected[3]}, tiles)
        self.assertEqual(f'In all, {expected[0]} to make them, and {expected[1]}.', home.notes(home.content(page))[0])
        for value in expected[::2]:
            self.assertRegex(value, r'\A[0-9.,]+ (?:ms|seconds?|minutes?|hours?|days?)(?: [0-9,]+ (?:seconds?|minutes?|hours?))?\Z')
            self.assertNotRegex(value, r'[0-9]d[0-9]+h')
        for value in expected[1::2]:
            self.assertRegex(value, r'\A[0-9.,]+ (?:bytes?|KB|MB|GB|TB)\Z')
        # 1.1.2's address for the totals, from a link a module or a saved page may still carry: the navigation filter
        # opened for it, as the project's other tests of a typed address do, it opens the same page.
        address = 'stats.php?op=stats'
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:' + str(len(address)) + ':"' + address + '";b:1;}', self.accounts[MEGA]])
        status, _, old = browser.request(address)
        self.assertEqual(200, status)
        self.assertEqual(list(home.parts(page)), list(home.parts(old)))
        path, status, graph = self.press(browser, old, 'stats.php?op=graph')
        self.assertEqual((200, 'Numbers', [('stats.php', 'Numbers')]), (status, shell.title(graph), shell.WAYOUT.findall(graph)))
        totals = re.findall(r'<small>([0-9,]+)</small></li>', graph)
        self.assertEqual(self.count('SELECT COUNT(*) AS n FROM accounts'), int(totals[-1].replace(',', '')))
        self.assertNotIn('Date accounts last logged on', text(graph))

    # TESTS 5: Referring Sites ---------------------------------------------------------------------------------------

    def test_referring_sites_reads_ages_and_sorting_again_explains_itself_and_asks_first(self):
        """TESTS 5: Referring Sites shows each site's age in words ("3 hours 2 minutes ago"), and so does the page of its
        addresses; Sort the Addresses Again, which rewrites every row's site, says what it does, opens a question that changes
        nothing, and its button does it."""
        uri = f'http://{MARKER}.example/forum'
        self.query("INSERT INTO referers (uri,count,last,site,dest,ip) VALUES (?,4,?,?,'home.php','192.0.2.17')", [uri, self.server_time(-(3 * 3600 + 150)), f'stale-{MARKER}'])
        browser, page = self.staff_page(['referers.php'])
        self.assertIn("Works out each one's site from scratch. No count changes.", text(page))
        row = [row for row in home.rows(home.content(page)) if MARKER in row['name']]
        see = f'referers.php?site=stale-{MARKER}'
        self.assertEqual([{'name': f'stale-{MARKER}', 'href': None, 'lines': ['1 address. The last visit was 3 hours 2 minutes ago.'], 'number': 4, 'quiet': False, 'said': '4 visits',
                           'act': ('See', see, f'See: stale-{MARKER}')}], row)
        path, status, site = self.press(browser, page, see)
        self.assertEqual([{'name': uri, 'href': uri, 'lines': ['Led to home.php', 'The last visit was 3 hours 2 minutes ago, from 192.0.2.17.'], 'number': 4, 'quiet': False, 'said': '4 visits', 'act': None}],
                         home.rows(home.content(site)))
        path, status, page = self.press(browser, site, 'referers.php')
        path, status, question = self.press(browser, page, 'referers.php?op=rebuild')
        self.assertEqual(200, status)
        stored = self.count('SELECT COUNT(*) AS n FROM referers')
        self.assertIn('Sort the Addresses Again?' if stored != 1 else 'Sort the Address Again?', text(question))
        self.assertIn(f"{stored:,} stored address{'' if stored == 1 else 'es'}", text(question))
        self.assertIn('the part after http:// or https:// up to the first slash', text(question))
        self.assertIn('No count, address, destination or date changes.', text(question))
        self.assertEqual([('referers.php', 'Referring Sites')], shell.WAYOUT.findall(question))
        self.assertEqual(f'stale-{MARKER}', self.query('SELECT site FROM referers WHERE uri=?', [uri])[0]['site'])
        path, status, done = self.submit(browser, question, lambda target: target == 'referers.php?op=rebuild')
        self.assertEqual(200, status)
        self.assertEqual(f'{MARKER}.example', self.query('SELECT site FROM referers WHERE uri=?', [uri])[0]['site'])

    # TESTS 6: the translator ----------------------------------------------------------------------------------------

    def test_t_links_show_only_once_turned_on_for_that_session(self):
        """TESTS 6: a translator's pages show no T link until the switch on Staff home (a POST with its token) turns them
        on; then Staff home and Texts to Translate show them, the page a T opens still saves, and the
        switch on Texts to Translate turns them off. A new sign-in starts with them off. A translator's Staff home has
        what the flag opens and the switch, a row each since maintenance task 82b, in place of "Nothing here"."""
        browser, village = self.sign_in(TRANSLATOR)
        self.assertNotIn('translatortool.php', village)
        path, status, staffhome = self.press(browser, village, 'superuser.php')
        self.assertNotIn('translatortool.php', staffhome)
        self.assertNotIn('Nothing here for your staff flags', text(staffhome))
        for words in ('Translation', 'Texts to Translate', "Nothing waits. The game runs in English, the language it's written in.", 'Put a T beside every text',
                      'It opens that text here. It stays until you turn it off or log out.', 'Turn On'):
            self.assertIn(words, text(staffhome))
        off, turned = 'aria-label="Turn On: Put a T beside every text">Turn On</button>', 'aria-label="Turn Off: Put a T beside every text">Turn Off</button>'
        self.assertIn(off, staffhome)
        self.assertIn('<a class="button" href="untranslated.php" aria-label="Open: Texts to Translate">Open</a>', content(staffhome))
        # The switch is a POST with its token; a GET or a forged token changes nothing.
        action, fields = self.form(staffhome, lambda target: target == 'superuser.php?op=tlinks')
        self.assertEqual(['action_token', 'csrf_token', 'links'], sorted(fields))
        self.assertEqual('on', fields['links'])
        self.assertEqual(403, browser.request(action, {**fields, 'csrf_token': '0' * 64})[0])
        hops = self.follow(browser, action, fields)
        self.assertEqual(['superuser.php?op=tlinks', 'superuser.php'], [hop[0] for hop in hops])
        on = hops[-1][3]
        self.assertIn(turned, on)
        self.assertNotIn(off, on)
        self.assertIn("<span class='rz-state'>On</span>", on)
        # In the same tab since maintenance task 82b, over the page it stands on, as every paper is.
        self.assertRegex(on, r"<a href='translatortool\.php\?u=[^']+' class='t(?:hot)?'>T</a>")
        self.assertNotRegex(on, r"<a href='translatortool\.php[^>]*(?:target|data-rz-popup)")
        path, status, untranslated = self.press(browser, on, 'untranslated.php')
        self.assertIn('translatortool.php?u=', untranslated)
        # The tool a T link opens works as before: it saves a translation.
        tool = html.unescape(re.search(r"<a href='(translatortool\.php\?u=[^']+)'", untranslated).group(1))
        hops = self.follow(browser, tool)
        self.assertEqual(200, hops[-1][1])
        action, fields = self.form(hops[-1][3], lambda target: target == 'translatortool.php?op=save')
        hops = self.follow(browser, action, {**fields, 'trans': f'Translated {MARKER}'})
        self.assertEqual([303, 200], [hop[1] for hop in hops])
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM translations WHERE outtext=?', [f'Translated {MARKER}']))
        self.query('DELETE FROM translations WHERE outtext LIKE ?', ['%' + MARKER + '%'])
        # The switch on Texts to Translate turns them off.
        path, status, untranslated = self.press(browser, on, 'untranslated.php')
        action, fields = self.form(untranslated, lambda target: target == 'untranslated.php?op=tlinks')
        self.assertEqual('off', fields['links'])
        hops = self.follow(browser, action, fields)
        self.assertEqual(['untranslated.php?op=tlinks', 'untranslated.php'], [hop[0] for hop in hops])
        self.assertNotIn('translatortool.php', hops[-1][3])
        self.assertIn(off, hops[-1][3])
        # Turned on again, they last only for that session: a new sign-in starts with them off.
        action, fields = self.form(hops[-1][3], lambda target: target == 'untranslated.php?op=tlinks')
        self.assertEqual('on', fields['links'])
        self.assertIn('translatortool.php?u=', self.follow(browser, action, fields)[-1][3])
        other, village = self.sign_in(TRANSLATOR)
        self.assertNotIn('translatortool.php', village)
        path, status, fresh = self.press(other, village, 'superuser.php')
        self.assertNotIn('translatortool.php', fresh)
        self.assertIn(off, fresh)

    def test_untranslated_texts_says_plainly_that_nothing_waits(self):
        """TESTS 6 (Texts to Translate): with nothing waiting in the translator's language, the page says so and
        that the game runs in the language it is written in, and counts what waits in other languages; 1.1.2 said "Congratulations!!!" or
        "Please change your language"."""
        waiting = self.count("SELECT COUNT(*) AS n FROM untranslated WHERE language='en'")
        self.assertEqual(0, waiting, 'the installed test database has texts waiting in English')
        self.query("INSERT INTO untranslated (intext,language,namespace) VALUES (?,?,?)", [f'Elsewhere {MARKER}', 'fr', 'records'])
        elsewhere = self.count('SELECT COUNT(*) AS n FROM untranslated')
        browser, page = self.staff_page(['untranslated.php'], TRANSLATOR)
        words = text(content(page))
        # Maintenance task 82b: one line in place of two (the account chose English, en).
        self.assertIn("Nothing waits. The game runs in English, the language it's written in.", words)
        self.assertNotIn('"Start"', words)
        self.assertIn(f'{elsewhere:,} text waits in another language.' if elsewhere == 1 else f'{elsewhere:,} texts wait in other languages.', words)
        self.assertNotIn('Congratulations', words)

    # TESTS 7: the text sweep ----------------------------------------------------------------------------------------

    def test_the_text_sweep(self):
        """TESTS 7: Drinks says how drunk each makes in its row and its form, in plain words since maintenance task 81 ("Drunkenness" until then, and never the misspelled word); the Message of the day's two forms
        have a named way back beside the title (at their end until maintenance task 82b), not "[ Return ]"; the title editor's reset is in plain words and asks first (its Cancel
        goes back); the mount form has no stray "Mount Editor:" line."""
        self.query("UPDATE modules SET active=1 WHERE modulename='drinks'")
        browser, page = self.staff_page(['runmodule.php?module=drinks&act=editor&admin=true'])
        self.assertIn('33 of 100 drunk', text(page))
        self.assertNotIn('Drunkeness', page)
        path, status, form = self.press(browser, page, 'runmodule.php?module=drinks&act=editor&op=add&admin=true')
        self.assertRegex(form, r"<label for='drink-drunkeness'>How drunk it makes you</label>")
        self.assertNotIn('Drunkeness', form)
        # The Message of the day's two add forms.
        path, status, motd = self.press(browser, form, 'motd.php')
        for add in ('motd.php?op=add', 'motd.php?op=addpoll'):
            path, status, body = self.press(browser, motd, add)
            self.assertEqual(200, status)
            self.assertNotIn('[ Return ]', text(body))
            self.assertEqual([('motd.php', 'Messages')], shell.WAYOUT.findall(body))
            path, status, motd = self.press(browser, body, 'motd.php')
            self.assertEqual(200, status)
        # The title editor's reset.
        page = self.again(browser, page, ['titleedit.php'])
        # Maintenance task 82: a row of its own, where a link with a key of its own was.
        self.assertEqual([], shell.page_links(page))
        self.assertIn('<a class="button" href="titleedit.php?op=reset" aria-label="Give: Give every player their title again">Give</a>', page)
        self.assertNotIn('Reset Users Titles', page)
        titles = self.query('SELECT acctid,title,name FROM accounts ORDER BY acctid')
        path, status, question = self.press(browser, page, 'titleedit.php?op=reset')
        self.assertIn("<h2 id='rz-staff-question-title'>Give every player the title of their dragon kills?</h2>", question)
        self.assertRegex(question, r"<button type='submit' class='button rz-button-danger'>Give players the titles of their dragon kills</button>")
        self.assertEqual(titles, self.query('SELECT acctid,title,name FROM accounts ORDER BY acctid'))
        path, status, back = self.press(browser, question, 'titleedit.php')
        self.assertEqual((200, 'Titles'), (status, shell.title(back)))
        # The mount form.
        page = self.again(browser, back, ['mounts.php', 'mounts.php?op=add'])
        self.assertNotIn('Mount Editor:', text(content(page)))

    # Maintenance task 18 -------------------------------------------------------------------------------------------

    def bulk(self, browser, page, cat, names, button):
        """Ticks `names`' boxes in the line that opens under a kind's list and presses the button named `button`, as a browser sends them: the final
        hop's (path, status, body). The boxes and the button are checked to be the page's own, with no browser dialog on the button."""
        mass = f'modules.php?op=mass&cat={urllib.parse.quote(cat)}'
        op = {'Turn Off': 'deactivate', 'Uninstall': 'uninstall'}[button]
        for name in names:
            self.assertIn(f"<label><input type='checkbox' name='module[]' value=\"{name}\"><span>", page)
        self.assertRegex(page, f'<button type="submit" class="button(?: rz-button-danger)?" name="{op}" value="1">{button}</button>')
        action, fields = self.form(page, lambda target: target == mass)
        self.assertEqual(['action_token', 'csrf_token'], sorted(fields))
        hops = self.follow(browser, action, [*fields.items(), *[('module[]', name) for name in names], (op, '1')])
        return hops[-1][0], hops[-1][1], hops[-1][3]

    def answer(self, question, cat):
        """The question's form for several modules, as a browser sends it when its button is pressed: (action, [(name, value)])."""
        mass = f'modules.php?op=mass&cat={urllib.parse.quote(cat)}'
        forms = Forms()
        forms.feed(question)
        found = [fields for target, fields in forms.forms if target == mass]
        self.assertEqual(1, len(found), [target for target, _ in forms.forms])
        return mass, found[0]

    def module_rows(self, name):
        """Everything the game holds for one module, as uninstalling it would delete it."""
        return {table: self.query(f'SELECT * FROM {table} WHERE modulename=?', [name]) for table in
                ('modules', 'module_settings', 'module_userprefs', 'module_objprefs', 'module_hooks', 'module_event_hooks')}

    def test_bulk_turn_off_and_uninstall_ask_first_naming_every_chosen_module(self):
        """TESTS 1: with two modules ticked in a category's list, Turn Off under the list answers with a question from
        the server (no browser dialog, so it asks with scripts off too) naming both, and nothing changes until its button
        is pressed; then both are off, and the answer cannot be sent twice. Uninstall under the list asks the same
        way and says, for each module, what is lost (its settings, every player's preferences, its preferences on other
        things and its hooks, with counts, and its own uninstall step: Dag's bounty table, the drinks table); an answer
        for other modules than the question named is refused; Cancel goes back to the category with nothing deleted."""
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', list(MODULES))
        browser, page = self.staff_page(['modules.php', 'modules.php?cat=Inn'])
        # Turn Off asks first.
        path, status, question = self.bulk(browser, page, 'Inn', ['dag', 'drinks'], 'Turn Off')
        self.assertEqual(200, status)
        self.assertEqual('Modules', shell.title(question))
        words = text(question)
        self.assertIn("<h2 id='rz-staff-question-title'>Turn Off These 2 Modules?</h2>", question)
        for line in ('Dag Durnick Bounties (dag)', 'Exotic Drinks (drinks)', 'Players stop seeing them at once: their pages, their events and their links are gone until they are turned on again.',
                     "Their settings and every player's preferences for them are kept."):
            self.assertIn(line, words)
        self.assertNotIn('Performing', words)
        self.assertEqual(2, self.count('SELECT COUNT(*) AS n FROM modules WHERE active=1 AND modulename IN (?,?)', list(MODULES)))
        self.assertIn('<a class=\'button\' href="modules.php?cat=Inn">Cancel</a>', question)
        action, fields = self.answer(question, 'Inn')
        self.assertEqual(['action_token', 'confirmed', 'csrf_token', 'deactivate', 'module[]', 'module[]'], sorted(name for name, _ in fields))
        self.assertEqual(['dag', 'drinks'], sorted(value for name, value in fields if name == 'module[]'))
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1])
        done = hops[-1][3]
        self.assertIn("2 modules are off. Their settings and every player's preferences for them are kept.", text(done))
        self.assertNotIn('Performing', text(done))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM modules WHERE active=1 AND modulename IN (?,?)', list(MODULES)))
        self.assertEqual(409, browser.request(action, fields)[0])
        # Uninstall asks first, naming what each module loses.
        counts = {name: (self.count('SELECT COUNT(*) AS n FROM module_settings WHERE modulename=?', [name]),
                         self.count('SELECT COUNT(*) AS n FROM module_userprefs WHERE modulename=?', [name])) for name in MODULES}
        bounties, drinks = self.count('SELECT COUNT(*) AS n FROM bounty'), self.count('SELECT COUNT(*) AS n FROM drinks')
        page = self.again(browser, done, ['modules.php', 'modules.php?cat=Inn'])
        path, status, question = self.bulk(browser, page, 'Inn', ['dag', 'drinks'], 'Uninstall')
        self.assertEqual(200, status)
        words = text(question)
        self.assertIn("<h2 id='rz-staff-question-title'>Uninstall These 2 Modules?</h2>", question)
        plural = lambda n, one, many: f'{n:,} {one if n == 1 else many}'  # noqa: E731
        for line in ('Uninstalling deletes, for good, for each of them:', 'Dag Durnick Bounties (dag)',
                     f'Its own uninstall step deletes the bounty table: every bounty, open or closed ({bounties:,} now).',
                     f"Its own uninstall step deletes the drinks table: every drink in Drinks ({drinks:,} now), and every drink's preferences.",
                     'This cannot be undone: installing them again starts each with its default settings. To take them out of the game for a while and keep all of this, turn them off instead.'):
            self.assertIn(line, words)
        for name, (settings, prefs) in counts.items():
            self.assertIn(f"Its settings: {plural(settings, 'stored value', 'stored values')}.", words, name)
        self.assertEqual(2, len(re.findall(r'<p class="rz-ask-name"><strong>', question)))
        self.assertNotIn('Performing', words)
        before = {name: self.module_rows(name) for name in MODULES}
        # An answer for other modules than the question named is stale: nothing changes.
        action, fields = self.answer(question, 'Inn')
        self.assertIn(('uninstall', '1'), fields)
        forged = [(name, value) for name, value in fields if (name, value) != ('module[]', 'drinks')]
        self.assertEqual(409, browser.request(action, forged)[0])
        self.assertEqual(before, {name: self.module_rows(name) for name in MODULES})
        self.assertEqual((bounties, drinks), (self.count('SELECT COUNT(*) AS n FROM bounty'), self.count('SELECT COUNT(*) AS n FROM drinks')))

    def test_a_bulk_uninstall_acts_only_once_its_question_is_answered(self):
        """TESTS 1: a module ticked in its category's list and Uninstall pressed: the question shows and the module and
        its rows stay; a module that changed since the question was shown makes its answer stale (409); the answer to a
        fresh question uninstalls it, deleting its entry, hooks, settings and preferences."""
        cat, name = 'Forest Specials', 'crazyaudrey'
        saved = self.module_rows(name)
        self.assertTrue(saved['modules'], 'the installed test database lacks crazyaudrey')
        try:
            browser, page = self.staff_page(['modules.php', f'modules.php?cat={urllib.parse.quote(cat)}'])
            path, status, question = self.bulk(browser, page, cat, [name], 'Uninstall')
            self.assertEqual(200, status)
            self.assertIn("<h2 id='rz-staff-question-title'>Uninstall Crazy Audrey&#039;s Petting Zoo?</h2>", question)
            self.assertIn('Its own uninstall step changes nothing else.', text(question))
            self.assertEqual(saved, self.module_rows(name))
            action, fields = self.answer(question, cat)
            self.query('UPDATE modules SET active=1-active WHERE modulename=?', [name])
            self.assertEqual(409, browser.request(action, fields)[0])
            self.query('UPDATE modules SET active=1-active WHERE modulename=?', [name])
            self.assertEqual(saved, self.module_rows(name))
            # Cancel, back to the category, and the question again.
            path, status, page = self.press(browser, question, f'modules.php?cat={urllib.parse.quote(cat)}')
            self.assertEqual(200, status)
            path, status, question = self.bulk(browser, page, cat, [name], 'Uninstall')
            action, fields = self.answer(question, cat)
            hops = self.follow(browser, action, fields)
            self.assertEqual(200, hops[-1][1])
            self.assertIn("Crazy Audrey's Petting Zoo is uninstalled.", text(hops[-1][3]))
            self.assertEqual({table: [] for table in saved}, self.module_rows(name))
        finally:
            for table, rows in saved.items():
                self.query(f'DELETE FROM {table} WHERE modulename=?', [name])
                for row in rows:
                    self.query(f'INSERT INTO {table} (' + ','.join(f'`{c}`' for c in row) + ') VALUES (' + ','.join('?' for _ in row) + ')', list(row.values()))

    def arrive(self, referer):
        """A visitor's first request, home.php, arriving from `referer` (no cookies): its status."""
        request = urllib.request.Request(f'http://127.0.0.1:{self.port}/home.php', headers={'Referer': referer})
        try:
            with urllib.request.urlopen(request, timeout=60) as response:
                return response.status
        except urllib.error.HTTPError as error:
            return error.code

    def test_an_https_referer_is_recorded_grouped_by_its_site_and_rebuilt(self):
        """TESTS 2: a visit from another site's https:// page (as browsers send it today, the origin only) is recorded
        and grouped under its site, as an http:// one is; Rebuild Sites works out the site of both schemes again; a visit
        from the game's own pages, over either scheme, is still not recorded."""
        new, old = f'https://{MARKER}.example/', f'http://{MARKER}-old.example/thread/1'
        for referer in (new, new, old, f'https://127.0.0.1:{self.port}/village.php?{MARKER}', f'http://127.0.0.1:{self.port}/news.php?{MARKER}',
                        f'ftp://{MARKER}-ftp.example/'):
            self.assertEqual(200, self.arrive(referer), referer)
        rows = {row['uri']: row for row in self.query('SELECT uri,site,count FROM referers WHERE uri LIKE ?', ['%' + MARKER + '%'])}
        self.assertEqual({new: (f'{MARKER}.example', 2), old: (f'{MARKER}-old.example', 1)}, {uri: (row['site'], int(row['count'])) for uri, row in rows.items()})
        browser, page = self.staff_page(['referers.php'])
        listed = {row['name']: (row['number'], row['lines'][0].split('.')[0]) for row in home.rows(home.content(page)) if MARKER in row['name']}
        self.assertEqual({f'{MARKER}.example': (2, '1 address'), f'{MARKER}-old.example': (1, '1 address')}, listed)
        path, status, site = self.press(browser, page, f'referers.php?site={MARKER}.example')
        self.assertEqual([(new, new)], [(row['name'], row['href']) for row in home.rows(home.content(site))])
        path, status, page = self.press(browser, site, 'referers.php')
        # Rebuild Sites reads both schemes.
        self.query('UPDATE referers SET site=? WHERE uri LIKE ?', [f'stale-{MARKER}', '%' + MARKER + '%'])
        path, status, question = self.press(browser, page, 'referers.php?op=rebuild')
        path, status, done = self.submit(browser, question, lambda target: target == 'referers.php?op=rebuild')
        self.assertEqual(200, status)
        self.assertEqual({new: f'{MARKER}.example', old: f'{MARKER}-old.example'},
                         {row['uri']: row['site'] for row in self.query('SELECT uri,site FROM referers WHERE uri LIKE ?', ['%' + MARKER + '%'])})

    def test_game_log_ages_and_the_drinks_label_read_in_plain_words(self):
        """TESTS 3: the Game Log's ages read as Referring Sites' do ("2 days 7 hours ago"), not 1.1.2's "(2d7h)", for whoever asks
        the time (maintenance task 74); the drinks module's preference in the user editor is "Drunkenness"."""
        browser, page = self.staff_page(['stats.php'])
        self.assertEqual(['', 'Last Here, by Day', 'Who Brings Players'], list(home.parts(page)))
        # The game log's ages.
        category = f'ages-{MARKER}'
        for message, ago in ((f'Older {MARKER}', 2 * 86400 + 7 * 3600 + 120), (f'Newer {MARKER}', 3 * 3600 + 5 * 60 + 30)):
            self.query('INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,0)', [message, category, self.server_time(-ago)])
        page = self.again(browser, page, ['gamelog.php'])
        page = self.follow(browser, 'gamelog.php?cat=' + urllib.parse.quote(category))[-1][3]
        times = {line['words']: line['ago'] for line in home.log_lines(home.content(page))}
        self.assertRegex(times[f'Older {MARKER}'], r'\A[0-9-]{10} [0-9]{2}:[0-9]{2}:[0-9]{2}, 2 days 7 hours ago\Z')
        self.assertRegex(times[f'Newer {MARKER}'], r'\A[0-9-]{10} [0-9]{2}:[0-9]{2}:[0-9]{2}, 3 hours 5 minutes ago\Z')
        # The drinks module's preference, in the user editor of an account (Accounts, a search, its Edit, the module). The
        # account is one not signed in now, so its page carries no "Warning: This user is probably logged in" line.
        self.query("UPDATE modules SET active=1 WHERE modulename='drinks'")
        acctid = self.accounts[TRANSLATOR]
        self.query('UPDATE accounts SET loggedin=0 WHERE acctid=?', [acctid])
        page = self.again(browser, page, ['user.php'])
        path, status, page = self.submit(browser, page, lambda action: action.startswith('user.php?op=search'), {'q': TRANSLATOR})
        path, status, page = self.press(browser, page, f'user.php?op=edit&userid={acctid}')
        path, status, prefs = self.press(browser, page, f'user.php?op=edit&subop=module&userid={acctid}&module=drinks')
        self.assertEqual(200, status)
        self.assertIn('Drunkenness', text(prefs))
        self.assertNotIn('Drunkeness', text(prefs))


if __name__ == '__main__':
    unittest.main()
