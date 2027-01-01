"""The game that is down, a character that can't be opened, and an error nobody caught (maintenance task 79;
docs/UI-DESIGN-SPEC.md, "The game that is down").

Each state in which the game can't answer, on a page, a paper, the chat feed and a form, for a visitor and for a signed-in
player: 503 with Retry-After and no-store, the words, nothing of the player's or the game's on it, the database and the
session as they were, and the player back where they were once the game is. Each stored part of a character that can't be
read, on a page and at the sign-in: the page, the two ways out, one line in the PHP error log, and the value nowhere. An
error on a page, a paper and a form: a page with a way back and PHP's own line in its error log; and everything that is no
page as it was. The states that need no database are test_operator_pages.py's too, the states' numbers and the commands
test_web_application.py's. The servers are setup_fixture.py's.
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
from asset_urls import asset_url  # noqa: E402
from doc_urls import host_guide_url  # noqa: E402
from php_runtime import php_json  # noqa: E402
from setup_fixture import ADMIN_PASSWORD, ATTRIBUTION, COPYRIGHT, CSP, Client, ERROR, INLINE, LICENSE, SetupFixture, text  # noqa: E402

STYLES = '<link rel="stylesheet" href="' + asset_url('assets/ui/setup.css') + '">'
# What a page of a running game has, and these have not.
GAME = ['motd.php', 'mail.php', 'feed.php', 'Online Characters', 'Playing Now', 'rz-playing', 'rz-tabbar', 'rz-strip', 'rz-control', 'rz-stats', 'rz-nav"', 'Next new day']
DOWN = "The game can't start right now. Come back in a while."
PLAYED = "If people have played here, don't empty the database: their characters are in it. Keep a copy of it as it is, then restore your last backup."
# A game with a table gone: its place among the states, and what its page says to do.
GONE = {'tables missing': 'settings', 'another table missing': 'modules'}
TABLES = (PLAYED + " The PHP error log has a line with the database's own error number. Your host can say what it means, and may be able to repair the table."
          ' If an install stopped partway and nobody has played, the host guide has what to do under "If an install fails".')
SOON = "We're putting in a new version. It takes a few minutes, and this page brings you back by itself."


class GameDownTests(SetupFixture, unittest.TestCase):
    maxDiff = None

    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        try:
            cls().install_with_command('recommended')
        except BaseException:
            super().tearDownClass()
            raise

    def runTest(self):
        """setUpClass() uses the fixture before there is a test."""

    # The database and the session, whole --------------------------------------------------------------------------------

    def rows(self):
        """Every row of every table, by its table: what a page may not have written."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG'); db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); $all=[];"
                " foreach (db_query('SHOW TABLES') as $t) { $t=(string)array_values($t)[0]; $all[$t]=array_map(static fn (array $row): string => hash('sha256', serialize($row)), db_query('SELECT * FROM '.db_identifier($t))); sort($all[$t]); } echo json_encode($all);")
        return php_json(subprocess.run([self.php, '-r', code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.db_config))), 'rows')

    @staticmethod
    def sessions(served):
        return {file.name: file.read_bytes() for file in served.sessions.iterdir()}

    def assertFrame(self, answer, status, heading, open_=None):
        """The frame every one of these pages has: the headers, the credits once each, the styles, and nothing of a running game."""
        found, headers, body = answer
        self.assertEqual(status, found, text(body)[:1200])
        self.assertEqual(heading, html.unescape(re.search(r'<h1 class="rz-title">(.*?)</h1>', body)[1]))
        self.assertEqual(heading, html.unescape(re.search(r'<title>(.*?)</title>', body)[1]))
        self.assertEqual([CSP], headers.get_all('Content-Security-Policy'))
        self.assertEqual(['no-store'], headers.get_all('Cache-Control'))
        self.assertEqual('text/html; charset=UTF-8', headers['Content-Type'])
        self.assertNotRegex(body, ERROR)
        self.assertIsNone(INLINE.search(body))
        for credit in (COPYRIGHT, LICENSE, ATTRIBUTION, STYLES):
            self.assertEqual(1, body.count(credit), credit)
        for part in GAME:
            self.assertNotIn(part, body)
        self.assertNotIn('staff.css', body)
        if open_ is not None:
            self.assertEqual(['open' if open_ else ''], [found.strip() for found in re.findall(r'<details class="rz-fold rz-setup-fold"( open)?><summary><b>I Run This Game</b>', body)])
        return body

    # The game that is down ------------------------------------------------------------------------------------------------

    def states(self, served):
        """Each state: its name, how it is made and unmade, its title, its words, what failed, what to do, and the guide's section."""
        config = served.path / 'dbconnect.php'
        put = lambda content: lambda: config.write_text(content)
        whole = put(self.db_config_text)
        gone = lambda **values: put(self.config_text(dict(self.db, **values)))
        last, first = self.ledger()[-1], self.ledger()[0]
        sql = lambda *queries: lambda: [self.query(*query) for query in queries]
        applied = lambda step: ('INSERT INTO upgrade_steps (step,applied) VALUES (?,NOW())', [step])
        lost = lambda step: ('DELETE FROM upgrade_steps WHERE step=?', [step])
        marker = "UPDATE settings SET value=? WHERE setting='resurrection_install'"
        down = 'The Game Is Down'
        # Every table taken out, and the whole of them put back.
        whole_game = self.work_path / 'installed.php'
        def dumped(*actions):
            def run():
                kept, type(self).saved = self.saved, whole_game
                try:
                    for action in actions:
                        self.dump(action)
                finally:
                    type(self).saved = kept
            return run
        return [
            ('nothing in the database', dumped('save', 'empty'), dumped('restore'), 'Not Installed Yet', "This game isn't set up yet. Come back in a while.", "the database the settings file names is empty, so the game isn't installed.",
             'A new game: open setup.php , or run php scripts/install.php on the server. It installs into that database. If the game ran here before, its tables are gone: restore your last backup into that database.', '5-install'),
            ('no settings file', config.unlink, whole, 'Not Installed Yet', "This game isn't set up yet. Come back in a while.", "there is no settings file, so the game isn't installed.", 'put dbconnect.php back from your backup', '5-install'),
            ('damaged', put("<?php\n$DB_PASS = 'Synthetic-secret-in-the-file' x;"), whole, down, DOWN, "the game can't load its settings file. PHP stopped with an error inside it (line 2): it's damaged, or it was changed by hand.", 'put it back from your backup', '4-the-configuration-file'),
            ('no server', gone(DB_HOST='127.0.0.1:1'), whole, down, DOWN, "the game can't connect to its database server.", 'The database server runs.', '13-troubleshooting'),
            ('refused by the server', gone(DB_PASS='Synthetic-secret-in-the-file'), whole, down, DOWN, "the game can't connect to its database server.", 'the user and the password in the settings file', '13-troubleshooting'),
            ('no database', gone(DB_NAME='not_there'), whole, down, DOWN, "the database server answers, but the game can't open its database there.", "The database's name in the settings file is the one your panel gives.", '13-troubleshooting'),
            ('a name no database can have', gone(DB_NAME='not-a-name'), whole, down, DOWN, "the database server answers, but the game can't open its database there.", "The database's name in the settings file is the one your panel gives.", '13-troubleshooting'),
            ('behind', sql(lost(last)), sql(applied(last)), 'Back Soon', SOON, "nothing did. The game's files are newer than its database, which waits for its upgrade.", 'Open setup.php , or run php scripts/upgrade.php --backup-confirmed on the server.', '9-upgrade'),
            ('ahead', sql(applied('9999-newer')), sql(lost('9999-newer')), down, DOWN, "a newer version of Resurrection has upgraded this database, so this version won't run on it or change it.", "Put the newer version's files back, or restore the backup", '10-backups-and-restore'),
            ('out of order', sql(lost(first)), sql(applied(first)), down, DOWN, "the database's record of its upgrade steps is out of order, so this version won't run on it.", 'Run php scripts/upgrade.php --dry-run on the server: it names the missing step.', '10-backups-and-restore'),
            ('1.1.2', sql((marker, ['']), ("INSERT INTO settings (setting,value) VALUES ('installer_version','1.1.2 Dragonprime Edition')",)), sql((marker, ['complete']), ("DELETE FROM settings WHERE setting='installer_version'",)),
             down, DOWN, "this database holds a Legend of the Green Dragon 1.1.2 game. Resurrection doesn't upgrade or move a 1.1.2 database.", 'The only way is a fresh install into an empty database.', '5-install'),
            ('not finished', sql((marker, [''])), sql((marker, ['complete'])), down, DOWN, "the database isn't a completed installation.",
             PLAYED + ' If an install stopped partway, find out why: the setup page puts a line in the PHP error log. Then empty the database, and install again with setup.php , or with php scripts/install.php on the server.', '53-if-an-install-fails'),
            *[(name, sql((f'RENAME TABLE {table} TO fixture_gone',)), sql((f'RENAME TABLE fixture_gone TO {table}',)), down, DOWN, "the database answers, but the game can't read its own tables there. One is damaged or missing.", TABLES, '13-troubleshooting')
              for name, table in GONE.items()],
        ]

    def test_every_state_on_every_kind_of_page(self):
        self.settle()
        # A setting every page reads, gone, and a player away longer than the time-out: what a page would write if it came that far.
        self.query("DELETE FROM settings WHERE setting IN ('beta','csp_mode')")
        guide = host_guide_url()
        with self.tree(self.db_config_text) as served:
            player = self.signed_in(served)
            status, _, village = player.request('village.php')
            self.assertEqual(200, status)
            self.query("DELETE FROM settings WHERE setting IN ('beta','csp_mode')")
            for name, make, unmake, heading, words, failed, todo, section in self.states(served):
                make()
                try:
                    before, sessions = self.rows(), self.sessions(served)
                    self.assertEqual(1, len(sessions))
                    log = served.log.read_text()
                    for who, client in (('visitor', Client(served.port)), ('player', player)):
                        cookies = [(c.name, c.value) for c in client.jar]
                        for kind, address, data in (('page', 'village.php' if who == 'player' else 'home.php', None), ('paper', 'petition.php', None), ('feed', 'chatfeed.php?section=village&after=1', None),
                                                    ('form', 'login.php', {'name': 'Admin', 'password': 'x'}), ('front', '', None)):
                            with self.subTest(name, who=who, kind=kind):
                                answer = client.request(address, data)
                                body = self.assertFrame(answer, 503, heading, open_=name != 'behind')
                                self.assertEqual('300', answer[1]['Retry-After'])
                                self.assertIsNone(answer[1]['Set-Cookie'])
                                shown = text(body)
                                self.assertIn(words, shown)
                                self.assertIn('What failed: ' + failed, shown)
                                self.assertIn(todo, shown)
                                # No page tells a host to empty a database without saying first what it may hold.
                                if name in GONE or name == 'nothing in the database':
                                    for said in ('Empty the database', 'Then empty', 'install again'):
                                        self.assertNotIn(said, shown)
                                elif name == 'not finished':
                                    self.assertLess(shown.index("don't empty the database"), shown.index('Then empty the database'))
                                self.assertEqual([guide + '#' + section], re.findall(r'<a href="([^"]*HOST-GUIDE[^"]*)"', body))
                                self.assertEqual(name == 'behind', 'Your character is safe. Nothing you did is lost.' in shown)
                                refresh = re.findall(r'<meta http-equiv="refresh" content="([^"]*)">', body)
                                # A player goes back to the page they asked for, or to the one they left; a visitor's page looks again itself.
                                back = {'page': '; url=village.php', 'front': '; url=home.php'}.get(kind, '; url=badnav.php') if who == 'player' else ('; url=index.php' if data else '')
                                self.assertEqual(['30' + back] if name == 'behind' else [], refresh)
                                for secret in ('Synthetic-secret-in-the-file', self.db['DB_PASS'], str(served.path), 'Admin'):
                                    self.assertNotIn(secret, body)
                        self.assertEqual(cookies, [(c.name, c.value) for c in client.jar])
                    self.assertEqual(before, self.rows(), name)
                    self.assertEqual(sessions, self.sessions(served), name)
                    # Only a settings file and a table that can't be read have a line there, one a page: never what the file holds, and for
                    # a table the place of the query that failed and the database's own error number.
                    lines = served.log.read_text()[len(log):].splitlines()
                    self.assertEqual(10 if name == 'damaged' or name in GONE else 0, len(lines), lines[:3])
                    for line in lines if name in GONE else ():
                        self.assertRegex(line, r'\A\[[^\]]+\] Resurrection: the game cannot read its own tables \((?:settings|upgrade)\.php:\d+ SQLSTATE 42S02 driver 1146\)\. Nothing was changed\.\Z')
                    self.assertNotIn('Synthetic-secret-in-the-file', ''.join(lines))
                finally:
                    unmake()
                # The game is back, and the player is where they were: by the page's own address, or by the page they left.
                for address in ('village.php', 'badnav.php'):
                    status, headers, body = player.request(address)
                    if status == 302:
                        self.assertEqual('badnav.php', headers['Location'])
                        status, _, body = player.request('badnav.php')
                    self.assertEqual((200, re.search('<title>.*?</title>', village)[0]), (status, re.search('<title>.*?</title>', body)[0]), name)

    def test_a_database_with_any_table_in_it_is_no_empty_one(self):
        """Maintenance task 89: with no table at all the game isn't installed yet, and setup.php installs there; with one, whosever, the page says what it said."""
        self.settle()
        with self.tree(self.db_config_text) as served:
            _, make, unmake, *_ = self.states(served)[0]
            make()
            try:
                client = Client(served.port)
                self.assertFrame(client.request('home.php'), 503, 'Not Installed Yet', True)
                status, _, page = client.request('setup.php')
                self.assertEqual((200, '<title>Install the Game</title>'), (status, re.search('<title>.*?</title>', page)[0]))
                self.assertEqual('', served.log.read_text())
                for table in ('CREATE TABLE somebody_elses (id INT)', 'CREATE VIEW somebody_elses AS SELECT 1 AS id'):
                    with self.subTest(table):
                        self.query(table)
                        body = self.assertFrame(client.request('home.php'), 503, 'The Game Is Down', True)
                        self.assertIn("What failed: the database answers, but the game can't read its own tables there. One is damaged or missing.", text(body))
                        self.assertIn(TABLES, text(body))
                        self.assertEqual(1, served.log.read_text().count('the game cannot read its own tables'))
                        served.log.write_text('')
                        self.query('DROP ' + ('VIEW' if 'VIEW' in table else 'TABLE') + ' somebody_elses')
            finally:
                unmake()
            self.assertEqual(200, Client(served.port).request('home.php')[0])

    def test_back_soon_goes_back_to_where_the_player_was(self):
        self.settle()
        last = self.ledger()[-1]
        with self.tree(self.db_config_text) as served:
            player = self.signed_in(served)
            _, _, body = player.request('village.php')
            garden = html.unescape(re.search(r'href="(gardens\.php[^"]*)"', body)[1])
            self.query('DELETE FROM upgrade_steps WHERE step=?', [last])
            try:
                # The garden asked for while the game is down; then the garden again, once it is back.
                body = self.assertFrame(player.request(garden), 503, 'Back Soon')
                self.assertEqual(['30; url=' + garden], [html.unescape(found) for found in re.findall(r'http-equiv="refresh" content="([^"]*)"', body)])
                # The form of a page, a paper, a new day and an address nobody may follow lead to the page they left.
                for address, data in ((garden, {'x': '1'}), ('mail.php', None), ('motd.php', None), ('newday.php', None), ('badnav.php', None), ("village.php?x='><script>", None)):
                    with self.subTest(address):
                        body = self.assertFrame(player.request(address.replace("'><", '%27%3E%3C').replace('>', '%3E') if '<' in address else address, data), 503, 'Back Soon')
                        self.assertNotIn('<script>', body)
                        if '<' not in address:
                            self.assertEqual(['30; url=badnav.php'], re.findall(r'http-equiv="refresh" content="([^"]*)"', body))
            finally:
                self.query('INSERT INTO upgrade_steps (step,applied) VALUES (?,NOW())', [last])
            status, _, body = player.request(garden)
            self.assertEqual(200, status)
            self.assertIn('<h1 class="rz-title">The Gardens</h1>', body)

    def test_a_player_away_too_long_is_not_signed_out_by_the_page(self):
        # Until maintenance task 79 the time-out ran first: a page of a game that is down wrote to its database.
        self.settle()
        last = self.ledger()[-1]
        with self.tree(self.db_config_text) as served:
            player = self.signed_in(served)
            player.request('village.php')
            file = next(served.sessions.iterdir())
            long_ago = re.sub(rb'(s:7:"lasthit";i:)\d+', rb'\g<1>1000000000', file.read_bytes())
            self.assertNotEqual(long_ago, file.read_bytes())
            file.write_bytes(long_ago)
            os.utime(file, (1000000000, 1000000000))
            self.query('DELETE FROM upgrade_steps WHERE step=?', [last])
            before = self.rows()
            try:
                self.assertFrame(player.request('village.php'), 503, 'Back Soon')
                self.assertEqual((before, long_ago), (self.rows(), file.read_bytes()))
                # Its file is as young as the page, so that no cleanup takes it while a long upgrade runs.
                self.assertGreater(file.stat().st_mtime, 1500000000)
            finally:
                self.query('INSERT INTO upgrade_steps (step,applied) VALUES (?,NOW())', [last])
            # The game that is back counts the idle minutes, as it always did.
            status, headers, _ = player.request('village.php')
            self.assertEqual((303, 'index.php?op=timeout'), (status, headers['Location']))

    def test_a_table_gone_and_a_server_gone_on_the_way(self):
        # The query after the connection fails for either: the database is asked again which it is. A server that is gone has no
        # line about the tables, which nobody could look at.
        leaves = {'lib/upgrade.php': ('    loadsettings();\n', "    if (is_file(__DIR__ . '/../leaves')) db_query('KILL ' . (int)db_query('SELECT CONNECTION_ID() AS id')[0]['id']);\n    loadsettings();\n")}
        with self.tree(self.db_config_text, changed=leaves) as served:
            client = Client(served.port)
            self.assertEqual(200, client.request('home.php')[0])
            self.query('RENAME TABLE settings TO fixture_gone')
            try:
                body = self.assertFrame(client.request('home.php'), 503, 'The Game Is Down', True)
                self.assertIn("What failed: the database answers, but the game can't read its own tables there.", text(body))
                said = served.log.read_text()
                self.assertEqual(1, said.count('Resurrection: the game cannot read its own tables (settings.php:'))
                (served.path / 'leaves').touch()
                body = self.assertFrame(client.request('home.php'), 503, 'The Game Is Down', True)
                self.assertIn("What failed: the game can't connect to its database server.", text(body))
                self.assertEqual(said, served.log.read_text())
            finally:
                self.query('RENAME TABLE fixture_gone TO settings')

    def test_what_the_settings_file_says_and_where_it_is(self):
        # 1.1.2's own: what dbconnect.php prints shows when the database can't be reached. A file named by LOGD_DBCONNECT is
        # never named on a page, nor is its folder: the PHP error log has them.
        said = "echo '<p>We are <b>moving house</b>.</p>';"
        with self.tree(self.config_text(dict(self.db, DB_HOST='127.0.0.1:1')) + said) as served:
            body = self.assertFrame(Client(served.port).request('home.php'), 503, 'The Game Is Down', True)
            self.assertIn('<div class="rz-setup-said"><p>We are <b>moving house</b>.</p></div><p class="rz-lead">', body)
            (served.path / 'dbconnect.php').write_text(self.db_config_text + said)
            status, _, body = Client(served.port).request('home.php')
            self.assertEqual(200, status)
            self.assertNotIn('moving house', body)
        with tempfile.TemporaryDirectory(prefix='resurrection-private-') as private:
            file = Path(private) / 'synthetic-place.php'
            for content, failed in (("<?php $DB_HOST = ;\n", "can't load its settings file"), (self.config_text(dict(self.db, DB_HOST='127.0.0.1:1')), "can't connect to its database server"), (None, 'there is no settings file')):
                with self.subTest(failed), self.tree(self.db_config_text, env={'LOGD_DBCONNECT': str(file)}) as served:
                    file.unlink(missing_ok=True)
                    if content is not None:
                        file.write_text(content)
                    status, headers, body = Client(served.port).request('home.php')
                    self.assertEqual(503, status)
                    self.assertIn(failed, text(body))
                    self.assertNotIn('synthetic-place', body)
                    self.assertNotIn(private, body)
                    self.assertEqual(1 if 'load' in failed else 0, served.log.read_text().count(str(file)))

    def test_the_page_stands_in_an_older_template_and_with_none(self):
        older = re.sub(r'\{(?:mainclass|mainid|storyid|wayout|pagenav|pagescene|pagemenu|strip|bodyclass|staffmark|phonehead|tabbar)\}', '', (ROOT / 'templates' / 'resurrection.htm').read_text())
        for label, options in (('older', dict(files={'templates/resurrection.htm': older})), ('broken', dict(files={'templates/resurrection.htm': '<!--!header-->nothing<!--!footer-->'})), ('none', dict(without=('templates',)))):
            with self.subTest(label), self.tree(None, **options) as served:
                body = self.assertFrame(Client(served.port).request('home.php'), 503, 'Not Installed Yet', True)
                self.assertEqual(label != 'older', 'rz-safe-frame' in body)
                # With the frame's own part gone too, the same words alone.
        with self.tree(None, changed={'lib/pageparts.php': ('function page_footer($saveuser=true){', 'function page_footer($saveuser=true){ throw new LogicException("frame");')}) as served:
            status, headers, body = Client(served.port).request('home.php')
            self.assertEqual((503, 'text/plain; charset=UTF-8', "Not Installed Yet\n\nThis game isn't set up yet. Come back in a while.\n", '300'), (status, headers['Content-Type'], body, headers['Retry-After']))
            self.assertRegex(served.log.read_text(), r'Resurrection: home\.php failed: LogicException at \S*lib/pageparts\.php:\d+\n\Z')

    def test_the_commands_and_the_web_address_while_it_is_down(self):
        # cron.php and webcron.php have no page: what they answer is what they did.
        run = lambda served: subprocess.run([self.php, '-d', 'error_log=' + str(served.log), 'cron.php'], cwd=served.path, capture_output=True, text=True, timeout=60)
        started = 'Maintenance refused: the game could not start (it is not installed, or its configuration file or database cannot be used). Nothing was run.\n'
        key = 'k' * 43
        for name, value in (('webcron_enabled', '1'), ('webcron_secret_hash', hashlib.sha256(key.encode()).hexdigest())):
            self.query('INSERT INTO settings (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=?', [name, value, value])
        refused = r'\AMaintenance refused or failed at common\.php:\d+ [^\n]*\.\n\Z'
        # The commands change to their own folder, so theirs is a copy.
        with self.tree(self.db_config_text, files={'cron.php': (ROOT / 'cron.php').read_text(), 'common.php': (ROOT / 'common.php').read_text()}, without=('cron.php', 'common.php')) as served:
            expected = {'no settings file': r'\AMaintenance refused: there is no configuration file', 'damaged': re.escape(started), 'no server': re.escape(started), 'refused by the server': re.escape(started)}
            for name, make, unmake, *_ in self.states(served):
                with self.subTest(name):
                    make()
                    try:
                        before = self.rows()
                        result = run(served)
                        self.assertEqual((1, ''), (result.returncode, result.stdout))
                        self.assertRegex(result.stderr, expected.get(name, refused if name not in (*GONE, 'nothing in the database') else r'\AMaintenance refused or failed at dbwrapper_pdo\.php:\d+ [^\n]*\.\n\Z'))
                        self.assertEqual(before, self.rows())
                        status, headers, body = Client(served.port).request('webcron.php', headers={'X-Resurrection-Maintenance-Key': key})
                        # The web address reads the settings alone before it answers, and says OK to its key whatever comes after.
                        runs = name in ('behind', 'ahead', 'out of order', '1.1.2', 'not finished', 'another table missing')
                        self.assertEqual((200, 'OK\n') if runs else (404, ''), (status, body))
                        # A page's line is a page's: each of these two says for itself what stopped it.
                        self.assertNotIn('cannot read its own tables', served.log.read_text())
                    finally:
                        unmake()
                        self.query("DELETE FROM settings WHERE setting IN ('webcron_last_attempt','maintenance_last_run')")

    # A character that can't be opened ----------------------------------------------------------------------------------------

    PARTS = [
        # part, name on the page, column, a value its schema refuses, the status on a page
        ('potion', 'the potion', 'bufflist', 'a:1:{s:9:"transmute";a:1:{s:4:"name";s:22:"Synthetic stored value";}}', 400),
        ('buffs', 'the buffs', 'bufflist', 'a:1:{s:1:"x";a:1:{s:4:"evil";s:22:"Synthetic stored value";}}', 409),
        ('companions', 'the companions', 'companions', 'Synthetic stored value', 409),
        ('dragonpoints', 'the dragon points', 'dragonpoints', 'a:1:{i:0;s:22:"Synthetic stored value";}', 409),
        ('prefs', 'the preferences', 'prefs', 'a:1:{i:5;s:22:"Synthetic stored value";}', 409),
        ('navs', 'the pages allowed', 'allowednavs', 'a:1:{s:22:"Synthetic stored value";i:7;}', 409),
        ('navs', 'the pages allowed', 'restorepage', "village.php?x='Synthetic stored value", 409),
    ]

    def account(self):
        return self.query("SELECT * FROM accounts WHERE login='Admin'")[0]

    def test_a_character_that_cannot_be_opened(self):
        self.settle()
        number = self.account()['acctid']
        with self.tree(self.db_config_text) as served:
            for part, name, column, stored, status in self.PARTS:
                with self.subTest(column, part=part):
                    self.settle()
                    good = self.account()[column]
                    try:
                        # On a page, a paper and a form: the page, the status it had, nothing changed, and the session over.
                        for address, data in (('village.php', None), ('petition.php', None), ('mail.php?op=send', {'to': 'x', 'subject': 'x', 'body': 'Synthetic letter'})):
                            self.query(f'UPDATE accounts SET {column}=? WHERE acctid=?', [good, number])
                            player = self.signed_in(served)
                            self.query(f'UPDATE accounts SET {column}=? WHERE acctid=?', [stored, number])
                            before, log = self.rows(), served.log.read_text()
                            body = self.assertDamaged(player.request(address, data), status, name)
                            self.assertEqual(before, self.rows())
                            self.assertEqual({}, self.sessions(served))
                            self.assertNotIn('PHPSESSID', [c.name for c in player.jar])
                            self.assertLine(served, log, part, number)
                        # Both ways out are a visitor's pages.
                        for link, said in (('petition.php', 'Petition for Help'), ('index.php', 'Already Playing?')):
                            self.assertIn(f'href="{link}"', body)
                            found, _, page = player.request(link)
                            self.assertEqual(200, found)
                            self.assertIn(said, text(page))
                        # The sign-in signs nobody in, and says the same.
                        visitor = Client(served.port)
                        form = {'csrf_token': visitor.csrf(visitor.request('home.php')[2]), 'name': 'Admin', 'password': ADMIN_PASSWORD}
                        before, log = self.rows(), served.log.read_text()
                        body = self.assertDamaged(visitor.request('login.php', form), 409, name)
                        self.assertEqual(before, self.rows())
                        self.assertEqual({}, self.sessions(served))
                        self.assertLine(served, log, part, number)
                        found, _, page = visitor.request('index.php')
                        self.assertEqual(200, found)
                        self.assertIn('Already Playing?', text(page))
                        self.assertEqual({'Synthetic stored value': ['accounts.' + column]}, self.search_db(['Synthetic stored value']))
                    finally:
                        self.query(f'UPDATE accounts SET {column}=? WHERE acctid=?', [good, number])

    def assertDamaged(self, answer, status, name):
        body = self.assertFrame(answer, status, "Your Character Can't Be Opened")
        self.assertIn("Something in your character's record is damaged. Nothing was changed. The damaged part: " + name + '. Tell the Staff Front Page', text(body))
        self.assertNotIn('Synthetic', body)
        self.assertNotIn('Synthetic', str(answer[1]))
        return body

    def assertLine(self, served, log, part, number):
        """One new line in the PHP error log: whose, by the account's number, and which part, never the value."""
        self.assertRegex(served.log.read_text()[len(log):], r'\A\[[^\]]+\] Resurrection: the character of account ' + number + r' cannot be opened: a stored part is damaged \(' + part + r'\)\. Nothing was changed\.\n\Z')

    def test_the_chat_feed_of_a_damaged_character_stays_as_it_was(self):
        # It is no page: the line it had, and the player's session, for the page they have open to say it.
        self.settle()
        with self.tree(self.db_config_text) as served:
            player = self.signed_in(served)
            self.query("UPDATE accounts SET companions='x' WHERE login='Admin'")
            try:
                sessions, log = self.sessions(served), served.log.read_text()
                status, _, body = player.request('chatfeed.php?section=village&after=1')
                self.assertEqual((409, 'Invalid stored companion state. No game action was completed.'), (status, body))
                self.assertEqual((set(sessions), log), (set(self.sessions(served)), served.log.read_text()))
                self.assertDamaged(player.request('village.php'), 409, 'the companions')
            finally:
                self.query("UPDATE accounts SET companions='a:0:{}' WHERE login='Admin'")

    def test_a_hosts_own_words_for_a_damaged_character(self):
        self.settle()
        with self.tree(self.db_config_text) as served:
            player = self.signed_in(served)
            self.query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES ('en','login',?,?,'x','x')", ["Your Character Can't Be Opened", '100% <Stuck>'])
            self.query("UPDATE accounts SET companions='x' WHERE login='Admin'")
            try:
                self.assertFrame(player.request('village.php'), 409, '100% <Stuck>')
            finally:
                self.query("DELETE FROM translations WHERE intext=?", ["Your Character Can't Be Opened"])
                self.query("UPDATE accounts SET companions='a:0:{}' WHERE login='Admin'")

    # An error nobody caught ---------------------------------------------------------------------------------------------------

    WORDS = 'This page stopped. What you did last may not have been saved, so look before you do it again.'
    START = "<?php\ndefine('RESURRECTION_ENTRY', true);\nrequire_once __DIR__ . '/src/autoload.php';\n"

    def broken(self, body, before="define('ALLOW_ANONYMOUS', true);"):
        """A page of the game whose own part is `body`."""
        return self.START + before + "\nrequire_once 'common.php';\n" + body + '\n'

    # What each does before it stops; the error is always on the page's own line 6.
    PAGES = {
        'page.php': "page_header('Synthetic page'); output('Synthetic words'); addnav('Synthetic link', 'home.php');\nthrow new RuntimeException('Synthetic reason');",
        'warning.php': "page_header('Synthetic page');\necho $synthetic_undefined;",
        'paper.php': "paper_header('Synthetic paper'); output('Synthetic words');\nthrow new RuntimeException('Synthetic reason');",
        'popup.php': "popup_header('Synthetic popup'); output('Synthetic words');\nthrow new RuntimeException('Synthetic reason');",
        'form.php': "resurrection_require_post(); db_query('UPDATE accounts SET gold=gold+1 WHERE login=?', true, ['Admin']);\nthrow new RuntimeException('Synthetic reason');",
        'gone.php': "page_header('Synthetic page'); $GLOBALS['dbinfo']['connection']->exec('KILL CONNECTION_ID()');\n",
        'fight.php': "resurrection_made_last(static fn () => throw new LogicException('never'), static fn (): string => ''); resurrection_small_page(); resurrection_tab_title('Synthetic tab'); $GLOBALS['resurrection_battle'] = ['x'];\nthrow new RuntimeException('Synthetic reason');",
    }

    def test_an_error_on_a_page_a_paper_and_a_form(self):
        self.settle()
        pages = {name: self.broken(body, "define('ALLOW_ANONYMOUS', true); define('OVERRIDE_FORCED_NAV', true);") for name, body in self.PAGES.items()}
        # The database goes away in the middle: the next query fails, twice.
        pages['gone.php'] = pages['gone.php'].replace("->exec('KILL CONNECTION_ID()');", "->exec('SET SESSION wait_timeout=1'); sleep(2);") + "db_query('SELECT 1');\n"
        with self.tree(self.db_config_text, files=pages) as served:
            player = self.signed_in(served)
            player.request('village.php')
            for name in self.PAGES:
                for who, client, way in (('visitor', Client(served.port), 'index.php'), ('player', player, 'badnav.php')):
                    if name == 'form.php' and who == 'visitor':
                        continue
                    with self.subTest(name, who=who):
                        data = None
                        if name == 'form.php':
                            data = {'csrf_token': re.search(r'csrf_token[\'"] value=[\'"]([a-f0-9]{64})', client.request('petition.php')[2])[1]}
                        before, log = self.rows(), served.log.read_text()
                        body = self.assertFrame(client.request(name, data), 500, 'Something Went Wrong')
                        self.assertIn(self.WORDS + ' Back to the Game', text(body))
                        self.assertIn(f'<a class="button rz-button-primary rz-button-big" href="{way}">Back to the Game</a>', body)
                        self.assertNotIn('Synthetic', body)
                        after = self.rows()
                        if name == 'form.php':
                            self.assertNotEqual(before.pop('accounts'), after.pop('accounts'))
                        self.assertEqual(before, after)
                        # What PHP writes about an error nobody caught, and nothing else.
                        said = served.log.read_text()[len(log):]
                        self.assertEqual(1, said.count('PHP Fatal error:  Uncaught '), said)
                        self.assertRegex(said, r'\A\[[^\]]+\] PHP Fatal error:  Uncaught \w+: .*\n(?:.*\n)*?Stack trace:\n(?:#.*\n)+  thrown in \S+ on line \d+\n\Z')
                        self.assertNotIn('Resurrection: ', said)
                        # The way back works.
                        self.assertEqual(200, client.request(way)[0])

    def test_the_error_log_has_what_php_writes_without_the_page(self):
        # The same page as it was until maintenance task 79, blank: the same lines, but for the time.
        page = {'page.php': self.broken(self.PAGES['page.php'], "define('ALLOW_ANONYMOUS', true);")}
        logs = []
        for without in (False, True):
            changed = {'lib/errorhandling.php': ("    if (PHP_SAPI === 'cli' || ", '    if (' + ('true' if without else 'false') + ' || ')}
            with self.tree(self.db_config_text, files=page, changed=changed) as served:
                status, _, body = Client(served.port).request('page.php')
                self.assertEqual((500, without), (status, body == ''))
                self.assertEqual(not without, 'Something Went Wrong' in body)
                logs.append(re.sub(r'\A\[[^\]]+\]', '', served.log.read_text()).replace(str(served.path), ''))
        self.assertEqual(logs[1], logs[0])
        self.assertIn('Synthetic reason', logs[0])

    def test_a_page_that_php_stops(self):
        # Out of time and out of memory: nothing PHP can throw, and a blank page until now all the same. And an error after the page
        # named a status line of its own, as PHP does when it stops one: the status is 500 all the same.
        pages = {'slow.php': self.broken("page_header('x'); set_time_limit(1); for (;;) {}"), 'big.php': self.broken("page_header('x'); $all = []; for (;;) $all[] = str_repeat('x', 1000);"),
                 'line.php': self.broken("page_header('x'); header('HTTP/1.1 404 Not Found'); throw new RuntimeException('Synthetic reason');")}
        with self.tree(self.db_config_text, files=pages) as served:
            for name, said in (('slow.php', 'Maximum execution time of 1 second exceeded'), ('big.php', 'Allowed memory size'), ('line.php', 'Synthetic reason')):
                with self.subTest(name):
                    log = served.log.read_text()
                    self.assertIn(self.WORDS, text(self.assertFrame(Client(served.port).request(name), 500, 'Something Went Wrong')))
                    lines = served.log.read_text()[len(log):]
                    self.assertEqual(1, lines.count('PHP Fatal error: '), lines)
                    self.assertIn(said, lines)

    def test_the_words_alone_when_no_page_can_be_drawn(self):
        for function in ('page_header', 'page_footer'):
            source = (ROOT / 'lib' / 'pageparts.php').read_text()
            start = re.search(r'function ' + function + r'\([^)]*\)\{', source)[0]
            with self.subTest(function), self.tree(self.db_config_text, files={'page.php': self.broken("throw new RuntimeException('Synthetic reason');")}, changed={'lib/pageparts.php': (start, start + ' throw new LogicException("Synthetic frame");')}) as served:
                status, headers, body = Client(served.port).request('page.php')
                self.assertEqual((500, 'text/plain; charset=UTF-8', 'Something Went Wrong\n\n' + self.WORDS + '\n'), (status, headers['Content-Type'], body))
                log = served.log.read_text()
                self.assertEqual(1, log.count('PHP Fatal error:  Uncaught RuntimeException: Synthetic reason'))
                # The frame's own failure has the line every caught failure has, with no word of its message.
                self.assertRegex(log, r'Resurrection: page\.php failed: LogicException at \S*lib/pageparts\.php:\d+\n')
                self.assertNotIn('Synthetic frame', log)

    def test_what_is_no_page_keeps_its_answer(self):
        # A page sent in part, a file, a command, the feed and web maintenance: PHP's own end of an error, as before.
        stop = "throw new RuntimeException('Synthetic reason');"
        pages = {'part.php': self.broken("while (ob_get_level()) ob_end_clean(); echo str_repeat('Sent already. ', 4); flush();\n" + stop),
                 'file.php': self.broken("header('Content-Type: application/json'); echo '';\n" + stop)}
        key = 'k' * 43
        for name, value in (('webcron_enabled', '1'), ('webcron_secret_hash', hashlib.sha256(key.encode()).hexdigest())):
            self.query('INSERT INTO settings (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=?', [name, value, value])
        self.query("DELETE FROM settings WHERE setting IN ('webcron_last_attempt','maintenance_day')")
        self.settle()
        with self.tree(self.db_config_text, files=pages, changed={'lib/commentary.php': ('function resurrection_commentary_feed(', 'function resurrection_commentary_feed(...$x) { ' + stop + ' }\nfunction resurrection_commentary_feed_was('),
                                                                 'lib/maintenance.php': ('function resurrection_maintenance_run(', 'function resurrection_maintenance_run(...$x): array { ' + stop + ' }\nfunction resurrection_maintenance_run_was(')}) as served:
            status, _, body = Client(served.port).request('part.php')
            self.assertEqual((200, 'Sent already. ' * 4), (status, body))
            status, headers, body = Client(served.port).request('file.php')
            self.assertEqual((500, 'application/json', ''), (status, headers['Content-Type'], body))
            player = self.signed_in(served)
            status, _, body = player.request('chatfeed.php?section=village&after=1')
            self.assertEqual((500, ''), (status, body))
            self.assertEqual(3, served.log.read_text().count('PHP Fatal error:  Uncaught RuntimeException: Synthetic reason'))
            status, _, body = Client(served.port).request('webcron.php', headers={'X-Resurrection-Maintenance-Key': key})
            self.assertEqual((200, 'OK\n'), (status, body))
            self.assertEqual({'path': 'web', 'result': 'failed'}, {k: v for k, v in json.loads(self.query("SELECT value FROM settings WHERE setting='maintenance_last_run'")[0]['value']).items() if k != 'time'})
        with self.tree(self.db_config_text, files={'cron.php': (ROOT / 'cron.php').read_text()}, without=('cron.php',),
                       changed={'lib/maintenance.php': ('function resurrection_maintenance_run(', 'function resurrection_maintenance_run(...$x): array { ' + stop + ' }\nfunction resurrection_maintenance_run_was(')}) as served:
            result = subprocess.run([self.php, 'cron.php'], cwd=served.path, capture_output=True, text=True, timeout=60)
            self.assertEqual((1, ''), (result.returncode, result.stdout))
            self.assertRegex(result.stderr, r'\AMaintenance refused or failed at maintenance\.php:\d+ \.\n\Z')
            # The setup page loads none of it: its own end is a blank 500, and robots.php and sitemap.php never read a page.
            self.assertNotIn('resurrection_errors_get_a_page', (ROOT / 'setup.php').read_text() + (ROOT / 'robots.php').read_text() + (ROOT / 'sitemap.php').read_text() + (ROOT / 'lib' / 'crawler.php').read_text())

    def test_no_other_page_has_these_styles(self):
        with self.tree(self.db_config_text) as served:
            for page in ('home.php', 'about.php', 'petition.php'):
                self.assertNotIn('setup.css', Client(served.port).request(page)[2])


if __name__ == '__main__':
    unittest.main()
