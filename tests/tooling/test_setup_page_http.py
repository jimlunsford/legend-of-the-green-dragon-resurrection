"""What the web setup page's screens say and look like (maintenance task 79; docs/UI-DESIGN-SPEC.md, "Installing and
upgrading"): the four steps, the checks, the setup file, the form and its refusals all at once, the maintenance choice, an
upgrade from 1.1.0's own tables in one part and in several, and that an install and an upgrade do to the database what the
commands do. What the page may do and must refuse is test_web_ops_http.py's (Phase 6 task 5b); the servers, the setup file
and the steps are setup_fixture.py's.
"""
import hashlib
import html
import json
import os
from pathlib import Path
import re
import socket
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from asset_urls import asset_url  # noqa: E402
from doc_urls import host_guide_url  # noqa: E402
from setup_fixture import ADMIN_PASSWORD, Client, GUARD, STOPS_AT_ACCOUNTS, SetupFixture, text, token_value  # noqa: E402

STYLES = '<link rel="stylesheet" href="' + asset_url('assets/ui/setup.css') + '">'


def title(body):
    return html.unescape(re.search(r'<h1 class="rz-title">(.*?)</h1>', body)[1])


def steps(body):
    """The row of steps: each step's name, with '*' before the one the page is on and '+' before a passed one."""
    row = re.search(r'<ol class="rz-setup-steps">(.*?)</ol>', body)[1]
    marks = {' aria-current="step"': '*', ' class="rz-setup-passed"': '+', '': ''}
    return [marks[a] + html.unescape(re.sub(r'<span class="rz-sr"> \(done\)</span>', '', name)) for a, name in re.findall(r'<li([^>]*)>(.*?)</li>', row)]


def refused(body):
    """The line at the top of a refused screen, or None."""
    found = re.search(r'<div class="rz-refused" role="alert">(.*?)</div>', body)
    return found and re.sub(r'\s+([.,])', r'\1', text(found[1]).strip())


def why(body):
    """Each refused box: its name => what it says beside it. Each is marked for a screen reader and tied to its reason."""
    said = {}
    for box in re.findall(r'<input [^>]*aria-invalid="true"[^>]*>', body):
        name, id_ = re.search(r'name="([^"]+)"', box)[1], re.search(r'\bid="([^"]+)"', box)[1]
        assert id_ + '-why' in re.search(r'aria-describedby="([^"]+)"', box)[1].split(' '), box
        said[name] = html.unescape(re.search(r'<p class="rz-why" id="' + id_ + r'-why">(.*?)</p>', body)[1])
    return said


def value(body, name):
    return html.unescape(re.search(r'<input [^>]*name="' + name + r'" value="([^"]*)"', body)[1])


def folds(body):
    """The lines that open: each name => whether it is open."""
    return {html.unescape(name): bool(is_open) for is_open, name in re.findall(r'<details class="rz-fold rz-setup-fold"( open)?><summary><b>(.*?)</b>', body)}


class SetupScreenTests(SetupFixture, unittest.TestCase):
    maxDiff = None

    INSTALL = ['Checks', "Prove It's Yours", 'Fill In', 'Done']
    UPGRADE = ['Checks', "Prove It's Yours", 'Upgrade', 'Done']

    def assertAt(self, body, names, at, heading):
        self.assertEqual([('*' if n == at else '+' if n < at else '') + name for n, name in enumerate(names)], steps(body))
        self.assertEqual(heading, title(body))
        self.assertEqual(1, body.count(STYLES))
        self.assertNotIn('staff.css', body)
        # Nobody is signed in here: none of the game's header, the feed's button and its tab among it (maintenance task 97).
        for absent in ('feed.php', 'rz-control', 'rz-tabbar'):
            self.assertNotIn(absent, body)

    def screen(self, answer, names, at, heading, status=200):
        self.assertScreen(*answer, status)
        self.assertAt(answer[2], names, at, heading)
        return answer[2]

    def nowhere(self, served, secrets, pages=()):
        """No secret in a session file, the PHP error log, the database or these pages."""
        for secret in secrets:
            self.assertNotIn(secret, served.log.read_text())
            for file in served.sessions.iterdir():
                self.assertNotIn(secret, file.read_text(errors='replace'), file.name)
            for headers, body in pages:
                self.assertNotIn(secret, str(headers) + body)
        self.assertEqual({}, self.search_db(list(secrets)))

    # The checks ------------------------------------------------------------------------------------------------------

    def rows(self, body):
        return [tuple(html.unescape(part) for part in row) for row in re.findall(r'<li><div><b>(.*?)</b><small>(.*?)</small></div><span class="rz-setup-state-\w+">(.*?)</span></li>', body)]

    def test_the_checks_good_a_warning_and_a_failure(self):
        self.empty_db()
        php = subprocess.run([self.php, '-r', 'echo PHP_VERSION;'], capture_output=True, text=True, check=True).stdout
        here = 'Off, but this request comes from this machine.'
        with self.tree(ini={'max_execution_time': 30}) as served:
            body = self.screen(Client(served.port).request(), self.INSTALL, 0, 'Install the Game')
            good = [('PHP version', php + '. It needs 8.4 or 8.5.', 'Good'), ('PHP extensions', 'All seven are there.', 'Good'), ('Memory', '64M. It needs 32M.', 'Good'),
                    ('Time for one page', '30 seconds, and it can ask for more.', 'Good'), ('The folder for its settings', 'It can write there.', 'Good'), ('HTTPS', here, 'Good')]
            self.assertEqual(good, self.rows(body))
            self.assertIn('<p class="rz-lead">All good. Nothing is changed yet.</p>', body)
            self.assertIn('>Continue</button>', body)
            self.assertNotIn(str(served.path), body)
            body = Client(served.port, {'X-Test-Remote-Addr': '203.0.113.9', 'X-Test-Https': 'on'}).request()[2]
            self.assertEqual(('HTTPS', 'On.', 'Good'), self.rows(body)[-1])
            self.token_file(served.path, token_value('checks'), upstream=True)
            body = Client(served.port, {'X-Test-Remote-Addr': '203.0.113.9', 'X-Forwarded-Proto': 'https'}).request()[2]
            self.assertEqual(('HTTPS', 'On, by the third line of the setup file.', 'Good'), self.rows(body)[-1])
        # The two that are one row now: the worse one says so.
        for ini, said, state in [({'max_execution_time': 0}, 'No limit.', 'Good'), ({'max_execution_time': 29}, '29 seconds, and it can ask for more.', 'Look at this'),
                                 ({'max_execution_time': 60, 'disable_functions': 'set_time_limit'}, "60 seconds, and it can't ask for more.", 'Look at this'),
                                 ({'max_execution_time': 0, 'disable_functions': 'set_time_limit'}, "No limit, and it can't ask for more.", 'Look at this')]:
            with self.subTest(ini), self.tree(ini=ini) as served:
                body = self.screen(Client(served.port).request(), self.INSTALL, 0, 'Install the Game')
                self.assertEqual(('Time for one page', said, state), self.rows(body)[3])
                top = 'All good. Nothing is changed yet.' if state == 'Good' else 'You can go on, but look at Time for one page first. Nothing is changed yet.'
                self.assertIn('<p class="rz-lead">' + top + '</p>', body)
                self.assertIn('>Continue</button>', body)
        # A PHP that is too old, as the page sees one: no way on, by its button or by hand.
        with self.tree(changed={'lib/setup/page.php': ("'8.4.0'", "'99.0.0'")}) as served:
            client = Client(served.port)
            body = self.screen(client.request(), self.INSTALL, 0, 'Install the Game')
            self.assertEqual([('PHP version', php + '. It needs 8.4 or 8.5.', 'Fix this'), *good[1:3]], self.rows(body)[:3])
            self.assertEqual("Fix what's marked in your hosting panel, then load this page again.", refused(body))
            self.assertNotIn('All good', body)
            self.assertNotIn('<form', body)

    def test_a_folder_php_cannot_write_in_is_named(self):
        self.empty_db()
        with self.tree(nobody=True) as served:
            served.path.chmod(0o555)
            try:
                body = self.screen(Client(served.port).request(), self.INSTALL, 0, 'Install the Game')
            finally:
                served.path.chmod(0o755)
            self.assertEqual(('The folder for its settings', f"PHP can't write in {served.path}. Let PHP's user write there for the install, or make the settings file by hand, then load this page again.", 'Look at this'), self.rows(body)[4])
            self.assertIn('look at The folder for its settings first', text(body))

    # The setup file --------------------------------------------------------------------------------------------------

    def test_proving_it_is_yours(self):
        self.empty_db()
        good = token_value('proof')
        with self.tree() as served:
            client = Client(served.port)
            body = self.screen(client.request(data={'csrf_token': client.csrf(client.request()[2]), 'step': 'token'}), self.INSTALL, 1, 'Install the Game')
            self.assertEqual(["In your hosting panel's file manager, open the game's folder.", 'Make a file named resurrection-setup.php.', 'Paste these two lines in it, and save.'],
                             [re.sub(r' (?=\.)', '', text(line).strip()) for line in re.findall(r'<li>(.*?)</li>', re.search(r'<ol class="rz-setup-howto">(.*?)</ol>', body)[1])])
            lines = html.unescape(re.search(r'<textarea id="rz-setup-file"[^>]* readonly [^>]*>(.*?)</textarea>', body, re.S)[1]).split('\n')
            self.assertEqual(GUARD, lines[0])
            self.assertRegex(lines[1], r'\Arzsetup-[a-z2-7]{32}\Z')
            self.assertEqual(2, len(lines))
            self.assertIn('<button type="button" class="button rz-setup-copy" data-rz-copy="rz-setup-file" data-rz-copied="Copied" hidden>Copy Both Lines</button>', body)
            self.assertIn('<label for="rz-setup-token">Now paste the second line here</label>', body)
            self.assertEqual({'If It Says No': False}, folds(body))
            self.assertIsNone(refused(body))
            # The rest of the help, and no folder, which is the game's own.
            for said in ['The first line makes the file show nothing', 'You can use a value of your own: rzsetup- , then 32 letters', '(0600)', 'Some FTP clients keep your computer\'s file time', 'add a third line, exactly https-terminated-upstream .']:
                self.assertIn(said, text(body))
            self.assertNotIn(str(served.path), body)
            # Another value each time, and none is kept.
            again = self.start(Client(served.port))
            self.assertNotIn(lines[1], again)
            self.nowhere(served, [lines[1]])
            # Refused: at the top and beside the box, "If It Says No" open, and what was typed is not there.
            body = self.screen(client.request(data={'csrf_token': client.csrf(body), 'step': 'verify', 'token': good}), self.INSTALL, 1, 'Install the Game', 403)
            said = "There is no resurrection-setup.php in the game's folder yet. Make it as the three steps say, then try again."
            self.assertEqual((said, {'token': said}, {'If It Says No': True}, ''), (refused(body), why(body), folds(body), value(body, 'token')))
            self.assertNotIn(good, body)
            self.token_file(served.path, good)
            body = self.screen(client.request(data={'csrf_token': client.csrf(body), 'step': 'verify', 'token': good}), self.INSTALL, 2, 'Install the Game')
            self.assertNotIn(good, body)
            self.nowhere(served, [good])

    def test_the_folder_and_the_file_are_named_where_the_host_needs_them(self):
        # LOGD_DBCONNECT: the setup file goes beside that file, so the page says where. A file PHP can't read is named whole.
        self.empty_db()
        with tempfile.TemporaryDirectory(prefix='resurrection-private-') as private:
            private = Path(private) / '<b>"place"'
            private.mkdir()
            for folder in (private.parent, private):
                folder.chmod(0o755)
            with self.tree(env={'LOGD_DBCONNECT': str(private / 'game.php')}, nobody=True) as served:
                client = Client(served.port)
                body = self.start(client)
                self.assertIn('open this folder: <code>' + html.escape(str(private)) + '</code>', body)
                self.assertNotIn(str(served.path), body)
                body = self.verify(client, body, token_value('x'), 403)
                self.assertEqual(f'There is no resurrection-setup.php in {private} yet. Make it as the three steps say, then try again.', html.unescape(html.unescape(refused(body))))
                self.token_file(private, token_value('x')).chmod(0)
                body = self.verify(client, body, token_value('x'), 403)
                self.assertIn(html.escape(f"PHP can't read {private}/resurrection-setup.php. Make it a plain file that PHP's user can read (0600 for that user), then try again.", quote=True).replace('&#x27;', '&#039;'), body)

    def test_the_page_without_https(self):
        self.empty_db()
        far = {'X-Test-Remote-Addr': '203.0.113.9'}
        with self.tree() as served:
            body = self.screen(Client(served.port, far).request(), self.INSTALL, 0, 'Install the Game', 403)
            self.assertEqual('This page needs HTTPS. Its forms carry passwords.', refused(body))
            self.assertIn('Open this page again with <code>https://</code> in front.', body)
            self.assertEqual({'HTTPS Is Already On, in Front of This Site': False}, folds(body))
            lines = html.unescape(re.search(r'<textarea id="rz-setup-file"[^>]*>(.*?)</textarea>', body, re.S)[1]).split('\n')
            self.assertEqual([GUARD, 'https-terminated-upstream'], [lines[0], lines[2]])
            self.assertIn('>Copy All Three Lines</button>', body)
            self.assertNotIn('<form', body)
        self.install_with_command()
        self.fixture_step(9001, '')
        with self.tree(self.db_config_text) as served:
            self.screen(Client(served.port, far).request(), self.UPGRADE, 0, 'Upgrade the Game', 403)

    # The form --------------------------------------------------------------------------------------------------------

    def form(self, served, seed='form'):
        """A browser at the form, past the setup file."""
        good = token_value(seed)
        self.token_file(served.path, good)
        client = Client(served.port)
        return client, self.verify(client, self.start(client), good)

    def test_the_form_as_drawn(self):
        self.empty_db()
        with self.tree() as served:
            _, body = self.form(served)
            self.assertAt(body, self.INSTALL, 2, 'Install the Game')
            self.assertEqual(['Your Database', 'You, the First Administrator'], [html.unescape(h) for h in re.findall(r'<h2>(.*?)</h2>', body)])
            self.assertIn('<span>Made in your hosting panel, and empty</span>', body)
            labels = [('db_host', 'Server'), ('db_name', 'Name'), ('db_user', 'User'), ('db_pass', 'Password'), ('db_prefix', "A prefix for the game's tables"), ('admin_login', 'Login'),
                      ('admin_password', 'Password'), ('admin_password2', 'The same again'), ('admin_email', 'Email')]
            self.assertEqual([('rz-setup-' + name.replace('_', '-'), label) for name, label in labels], [(i, html.unescape(l)) for i, l in re.findall(r'<label for="([^"]+)">(.*?)</label>', body)])
            self.assertEqual({'The database is shared': False}, folds(body))
            self.assertIn('Letters, digits and underscores. 20 at most. Leave it empty unless something else uses this database.', body)
            self.assertIn('<input type="checkbox" id="rz-setup-modules" name="modules" value="recommended" checked>', body)
            self.assertEqual('localhost', value(body, 'db_host'))
            self.assertNotIn(str(served.path), body)
            self.assertIn('It takes up to a minute.', body)

    def test_the_install_form_is_sent_with_empty_boxes_and_the_others_are_not(self):
        # A browser that checks a form stops at its first empty box, says so in its own words, and sends nothing. The install's
        # form is the page's to check, all at once; the upgrade's button waits for its box, which only the browser can do.
        opening = lambda body: re.findall(r'<form class="rz-paperform"[^>]*>', body)
        plain = '<form class="rz-paperform" action="setup.php" method="POST" autocomplete="off"'
        self.empty_db()
        for config in (None, self.db_config_text):
            with self.subTest('install', config=config is not None), self.tree(config) as served:
                client = Client(served.port)
                self.assertEqual([plain + '>'], opening(client.request()[2]))
                self.assertEqual([plain + '>'], opening(self.start(client)))
                client, body = self.form(served)
                self.assertEqual([plain + ' novalidate data-rz-busy="rz-setup-busy">'], opening(body))
                # As it comes, but for the server's name, which is there: what the page can't do without, each named.
                boxes = [] if config else ['Name', 'User']
                body = self.screen(self.install_form(client, body, login='', password='', database=config is None, extra=None if config else {'db_host': 'localhost', 'db_name': '', 'db_user': '', 'db_pass': ''}),
                                   self.INSTALL, 2, 'Install the Game', 400)
                self.assertEqual('Nothing was installed. Look at: ' + ', '.join([*boxes, 'Login', 'Password']) + '.', refused(body))
                self.assertEqual([plain + ' novalidate data-rz-busy="rz-setup-busy">'], opening(body))
                self.assertEqual([], self.tables())
        self.install_with_command()
        self.fixture_step(9001, '')
        with self.tree(self.db_config_text) as served:
            body = self.start(Client(served.port))
            self.assertEqual([plain + ' data-rz-busy="rz-setup-busy">'], opening(body))
            self.assertRegex(body, r'<input type="checkbox" id="rz-setup-backup" name="backup" value="1" required>')

    def test_everything_wrong_is_said_at_once_and_nothing_is_opened(self):
        self.empty_db()
        with socket.socket() as listener, self.tree() as served:
            # A database server that only counts who comes.
            listener.bind(('127.0.0.1', 0))
            listener.listen(8)
            listener.settimeout(0.2)
            server = f'127.0.0.1:{listener.getsockname()[1]}'
            client, body = self.form(served)
            markup = '<b>"it\'s" & so</b>'
            answer = self.install_form(client, body, login='1 ' + markup, password='too short', extra={
                'db_host': server, 'db_name': 'my-game', 'db_user': '', 'db_pass': 'Synthetic database password 4', 'db_prefix': 'a b', 'admin_password2': 'other', 'admin_email': 'me@'})
            body = self.screen(answer, self.INSTALL, 2, 'Install the Game', 400)
            self.assertEqual({'db_name': 'The game can only use a name of letters, digits and underscores.', 'db_user': "This can't be empty.", 'db_prefix': 'Use letters, digits and underscores, 20 at most.',
                              'admin_login': 'Use 3 to 25 letters and digits, starting with a letter.', 'admin_password': 'Too short. Use at least 12 characters. A short sentence works.',
                              'admin_password2': "This isn't the same as the one above.", 'admin_email': "That doesn't look like an email address."}, why(body))
            self.assertEqual('Nothing was installed. Look at: Name, User, Prefix, Login, Password, The same again, Email.', refused(body))
            # Each name leads to its box, the comma and the period inside the link.
            self.assertEqual([('rz-setup-db-name', 'Name', ','), ('rz-setup-db-user', 'User', ','), ('rz-setup-db-prefix', 'Prefix', ','), ('rz-setup-admin-login', 'Login', ','), ('rz-setup-admin-password', 'Password', ','),
                              ('rz-setup-admin-password2', 'The same again', ','), ('rz-setup-admin-email', 'Email', '.')], re.findall(r'<a href="#([^"]+)"><span>(.*?)</span>([,.])</a>', body))
            # What was typed is there, but for the passwords, and the box of the shared database is open.
            self.assertEqual([server, 'my-game', '', '', 'a b', '1 ' + markup, '', '', 'me@'],
                             [value(body, n) for n in ('db_host', 'db_name', 'db_user', 'db_pass', 'db_prefix', 'admin_login', 'admin_password', 'admin_password2', 'admin_email')])
            self.assertEqual({'The database is shared': True}, folds(body))
            self.assertNotIn(markup, body)
            for secret in ('Synthetic database password 4', 'too short'):
                self.assertNotIn(secret, body)
            # One wrong, each alone; and every other wrong shape of the server's name.
            for extra, said in [({'db_host': ''}, {'db_host': "This can't be empty."}), ({'db_host': 'http://db/'}, {'db_host': 'Use a host name or an address, with a colon and the port after it if your panel gives one.'}),
                                ({'db_host': server.split(':')[0] + ':0'}, {'db_host': 'Use a host name or an address, with a colon and the port after it if your panel gives one.'}),
                                ({'db_name': ''}, {'db_name': "This can't be empty."}), ({'db_prefix': 'p' * 21}, {'db_prefix': 'Use letters, digits and underscores, 20 at most.'}), ({'admin_password2': 'x'}, {'admin_password2': "This isn't the same as the one above."})]:
                with self.subTest(extra):
                    body = self.screen(self.install_form(client, body, extra={'db_host': server, **extra}), self.INSTALL, 2, 'Install the Game', 400)
                    self.assertEqual(said, why(body))
            body = self.screen(self.install_form(client, body, password='é' * 37, extra={'db_host': server}), self.INSTALL, 2, 'Install the Game', 400)
            self.assertEqual({'admin_password': 'Too long. Use a shorter one.'}, why(body))
            with self.assertRaises(TimeoutError):
                listener.accept()
            self.assertEqual([], self.tables())
            self.assertFalse((served.path / 'dbconnect.php').exists())
            self.nowhere(served, ['Synthetic database password 4', ADMIN_PASSWORD])

    def test_what_only_the_database_can_say(self):
        self.empty_db()
        with self.tree() as served:
            client, body = self.form(served)
            body = self.screen(self.install_form(client, body, extra={'db_pass': 'Synthetic wrong password 5'}), self.INSTALL, 2, 'Install the Game', 400)
            self.assertEqual(['db_host', 'db_user', 'db_pass'], list(why(body)))
            self.assertEqual('Installation refused. Database connection failed. Nothing was changed. Look at: Server, User, Database password.', refused(body))
            self.assertNotIn('Synthetic wrong password 5', body)
            body = self.screen(self.install_form(client, body, extra={'db_name': 'not_there'}), self.INSTALL, 2, 'Install the Game', 400)
            self.assertEqual({'db_name': "The server answers, but it doesn't have this database, or this user may not open it."}, why(body))
            self.query('CREATE TABLE fixture_not_empty (id int)')
            body = self.screen(self.install_form(client, body), self.INSTALL, 2, 'Install the Game', 409)
            self.assertEqual({'db_name': 'This has to be an empty database.'}, why(body))
            self.assertEqual('Installation refused. The database is not empty. A fresh install needs an empty database. Nothing was changed. Look at: Name.', refused(body))
            self.assertEqual(['fixture_not_empty'], self.tables())
            self.assertFalse((served.path / 'dbconnect.php').exists())
            self.nowhere(served, ['Synthetic wrong password 5', ADMIN_PASSWORD, self.db['DB_PASS']])
        self.empty_db()

    def test_the_box_for_the_modules(self):
        # Ticked: the usual ones. Not ticked, a form without it, and any other value: none, as "None" was.
        usual = int(subprocess.run([self.php, '-r', "define('RESURRECTION_ENTRY', true); require 'lib/installer/bundled_modules.php'; echo count(resurrection_recommended_modules());"], cwd=ROOT, capture_output=True, text=True, check=True).stdout)
        for modules, count in (('recommended', usual), (None, 0), ('everything', 0)):
            with self.subTest(modules):
                self.empty_db()
                with self.tree() as served:
                    client, body = self.form(served)
                    data = {'admin_password2': 'x'} | ({} if modules is None else {'modules': modules})
                    # Refused first: the box is as it was sent.
                    body = self.install_form(client, body, extra=data, drop=('modules',) if modules is None else ())[2]
                    self.assertEqual(modules == 'recommended', 'name="modules" value="recommended" checked' in body)
                    data.pop('admin_password2')
                    body = self.screen(self.install_form(client, body, extra=data, drop=('modules',) if modules is None else ()), self.INSTALL, 3, 'The Game Is Installed')
                    self.assertEqual(count, int(self.query('SELECT COUNT(*) AS n FROM modules WHERE active=1')[0]['n']))
                    self.assertIn(f"Turned on {count or 'none'} of {len(self.query('SELECT modulename FROM modules'))} modules.", text(body))

    # Done ------------------------------------------------------------------------------------------------------------

    def test_done_and_the_schedule(self):
        self.empty_db()
        with self.tree() as served:
            client, body = self.form(served)
            body = self.screen(self.install_form(client, body, login='Keeper'), self.INSTALL, 3, 'The Game Is Installed')
            self.assertIn('<p class="rz-lead">Your game is ready. One thing left to pick.</p>', body)
            self.assertEqual([('cron', ' checked', 'A schedule on my server', "Best. In your hosting panel, run php cron.php in the game's folder, every 15 minutes"), ('web', '', 'A web address', 'For a panel that can only fetch an address. You see it once, on the next page')],
                             [(v, c, n, html.unescape(re.sub('<[^>]+>', '', l))) for v, c, n, l in re.findall(r'name="maintenance" value="(\w+)"( checked)?><span><b>(.*?)</b><small>(.*?)</small>', body)])
            self.assertIn('>Save the Choice</button><a class="rz-quietlink" href="index.php">Log in as Keeper</a>', body)
            self.assertIn(f"What It Did Made {len(self.tables())} tables. Turned on none of 28 modules. Wrote its settings file, readable only by the server. Deleted the setup file, which can't be used again.", text(body))
            self.assertNotIn(str(served.path), body)
            chosen = self.screen(client.request(data={'csrf_token': client.csrf(body), 'step': 'maintenance', 'maintenance': 'cron'}), self.INSTALL, 3, 'Daily Maintenance')
            self.assertIn("In your hosting panel, run php cron.php in the game's folder, every 15 minutes, with the panel's PHP. Web Maintenance, in the staff's menu, says how the last run went.", text(chosen))
            self.assertEmpty404(client.request(data={'csrf_token': client.csrf(body), 'step': 'maintenance', 'maintenance': 'cron'}))

    def test_the_address_is_shown_once(self):
        self.empty_db()
        with self.tree() as served:
            client, body = self.form(served)
            body = self.install_form(client, body)[2]
            again = {'csrf_token': client.csrf(body), 'step': 'maintenance', 'maintenance': 'web'}
            shown = self.screen(client.request(data=again), self.INSTALL, 3, 'Daily Maintenance')
            key = re.search(r'id="rz-webcron-key" value="([A-Za-z0-9_-]{43})"', shown)[1]
            # The staff's page of the same address (test_modules_and_mail_http.py), in its words and its parts.
            self.assertIn('<section class="rz-ask rz-once" aria-labelledby="rz-once-title"><h2 id="rz-once-title">Copy This Now</h2>', shown)
            self.assertIn('You see it <b>once</b>. The game keeps only a fingerprint of it. If you lose it, make a new one.', shown)
            self.assertIn(f'value="http://127.0.0.1:{served.port}/webcron.php?key={key}" readonly', shown)
            self.assertIn('<summary><b>Your Scheduler Can Send a Header</b> <span>Safer: the key stays out of address logs</span></summary>', shown)
            self.assertEqual(2, shown.count('data-rz-copied="Copied" hidden>Copy It</button>'))
            self.assertIn("Web Maintenance, in the staff's menu, says how the last run went.", text(shown))
            self.assertEqual(hashlib.sha256(key.encode()).hexdigest(), self.query("SELECT value FROM settings WHERE setting='webcron_secret_hash'")[0]['value'])
            # Read again: the empty 404, and no other address is made.
            self.assertEmpty404(client.request(data=again))
            self.assertEqual(hashlib.sha256(key.encode()).hexdigest(), self.query("SELECT value FROM settings WHERE setting='webcron_secret_hash'")[0]['value'])
            self.nowhere(served, [key])

    def test_a_setup_file_that_could_not_be_deleted_is_a_warning_that_names_it(self):
        self.empty_db()
        good = token_value('undeleted')
        with tempfile.TemporaryDirectory(prefix='resurrection-private-') as private:
            private = Path(private)
            (private / 'game.php').write_text(self.db_config_text)
            file = self.token_file(private, good)
            private.chmod(0o555)
            try:
                with self.tree(env={'LOGD_DBCONNECT': str(private / 'game.php')}, nobody=True) as served:
                    client = Client(served.port)
                    body = self.verify(client, self.start(client), good)
                    self.assertIn('The settings file is there already, and the database it names is empty.', text(body))
                    self.assertNotIn(str(private), body)
                    body = self.screen(self.install_form(client, body, database=False), self.INSTALL, 3, 'The Game Is Installed')
                    self.assertIn(f'<p class="rz-setup-notice rz-setup-warning" role="alert">PHP couldn&#039;t delete the setup file, {file}. Delete it now.', body)
                    self.assertLess(body.index('rz-setup-warning'), body.index('Your game is ready.'))
                    self.assertIn("Used the settings file that was there. Couldn't delete the setup file.", text(body))
                    self.assertTrue(file.exists())
            finally:
                private.chmod(0o755)

    # Upgrading -------------------------------------------------------------------------------------------------------

    def snapshot(self):
        """Every table, its columns and its rows, but for what differs between any two installs or runs: when, the random
        secret, and the game's address, which an install takes from the request and the command has none of."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG'); db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); $all=[];"
                " foreach (db_query('SHOW TABLES') as $t) { $t=(string)array_values($t)[0]; $all[$t]=[db_query('SHOW CREATE TABLE '.db_identifier($t))[0]['Create Table'], db_query('SELECT * FROM '.db_identifier($t))]; } echo json_encode($all, JSON_INVALID_UTF8_SUBSTITUTE);")
        result = subprocess.run([self.php, '-r', code], capture_output=True, text=True, timeout=120, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.db_config)))
        tables = json.loads(result.stdout)
        found = {}
        for name, (made, rows) in tables.items():
            # A setting's place in its table is its name's, but the counter in SHOW CREATE TABLE is the number of inserts.
            for row in rows:
                own = row.get('setting') in ('anon_form_secret', 'game_epoch', 'lastdboptimize', 'serverurl')
                for column, stored in row.items():
                    if isinstance(stored, str) and (re.fullmatch(r'\d{4}-\d\d-\d\d \d\d:\d\d:\d\d( \+0000)?', stored) or column == 'password' or own and column == 'value'):
                        row[column] = '(its own)'
            found[name] = (re.sub(r' AUTO_INCREMENT=\d+', '', made), sorted(json.dumps(row, sort_keys=True) for row in rows if row.get('setting') != 'setup_tokens_used'))
        return found

    def assertSameDatabase(self, wanted):
        found = self.snapshot()
        self.assertEqual(sorted(wanted), sorted(found))
        for table, (made, rows) in wanted.items():
            self.assertEqual(made, found[table][0], table)
            self.assertEqual(([], []), ([row for row in rows if row not in found[table][1]], [row for row in found[table][1] if row not in rows]), table)
            self.assertEqual(len(rows), len(found[table][1]), table)

    def test_an_install_does_to_the_database_what_the_command_does(self):
        for modules in ('none', 'recommended'):
            with self.subTest(modules):
                self.install_with_command(modules)
                command = self.snapshot()
                self.empty_db()
                with self.tree() as served:
                    client, body = self.form(served)
                    self.assertEqual(200, self.install_form(client, body, extra={'modules': modules})[0])
                self.assertSameDatabase(command)

    def install_110(self):
        """The 1.1.0 release's own install, from its tag, with a player beside the administrator."""
        self.empty_db()
        with tempfile.TemporaryDirectory(prefix='resurrection-1.1.0-') as folder:
            archive = subprocess.run(['git', 'archive', 'v1.1.0'], cwd=ROOT, capture_output=True, check=True).stdout
            subprocess.run(['tar', '-x', '-C', folder], input=archive, check=True)
            result = subprocess.run([self.php, 'scripts/install.php', '--modules=recommended', str(self.db_config)], cwd=folder, capture_output=True, text=True, timeout=300,
                                    env=dict({k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}, RESURRECTION_ADMIN_LOGIN='Admin', RESURRECTION_ADMIN_PASSWORD=ADMIN_PASSWORD))
        self.assertEqual(0, result.returncode, result.stderr)

    def command(self, *arguments):
        result = subprocess.run([self.php, 'scripts/upgrade.php', *arguments, str(self.db_config)], cwd=ROOT, capture_output=True, text=True, timeout=300, env={k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'})
        self.assertEqual(0, result.returncode, result.stderr)
        return result.stdout.splitlines()

    def test_an_upgrade_from_1_1_0_in_one_part_and_in_several(self):
        self.install_110()
        before = self.query("SELECT value FROM settings WHERE setting='resurrection_install'")
        self.assertEqual([{'value': 'complete'}], before)
        dry = self.command('--dry-run')
        things = [line for line in dry if line.startswith('- step ') or line.startswith('- module ')]
        self.assertGreaterEqual(len(things), 5, dry)
        done = [line for line in self.command('--backup-confirmed') if line.startswith('- applied') or line.startswith('- upgraded')]
        self.assertEqual(len(things), len(done))
        command = self.snapshot()
        good = token_value('from 1.1.0')
        lines = lambda body: html.unescape(re.search(r'<pre class="rz-setup-paste">(.*?)</pre>', body, re.S)[1]).split('\n')
        for parts in ('one', 'several'):
            with self.subTest(parts):
                self.install_110()
                # With no budget at all each part does one thing, as on the slowest host.
                changed = {} if parts == 'one' else {'lib/setup/run.php': ('RESURRECTION_SETUP_BUDGET = 20.0', 'RESURRECTION_SETUP_BUDGET = 0.0')}
                with self.tree(self.db_config_text, changed=changed) as served:
                    self.token_file(served.path, good)
                    client = Client(served.port)
                    self.assertEqual(('The settings file', "It's there.", 'Good'), self.rows(self.screen(client.request(), self.UPGRADE, 0, 'Upgrade the Game'))[4])
                    body = self.screen(client.request(data={'csrf_token': client.csrf(client.pages[-1][2]), 'step': 'token'}), self.UPGRADE, 1, 'Upgrade the Game')
                    # What changes, in the command's own words; then the backup, the setup file and the form, in that order.
                    self.assertIn(f'<p class="rz-lead">The new version changes {len(things)} things in your database.</p>', body)
                    self.assertEqual([line for line in dry if line not in ('Pending:', 'Dry run: nothing was changed.')], lines(body))
                    order = [body.index(part) for part in ('The new version changes', 'Back It Up First', 'rz-setup-howto', 'Now paste the second line here', 'Administrator login', 'Administrator password', 'I took a backup just now', '>Upgrade</button>', 'If It Says No')]
                    self.assertEqual(sorted(order), order)
                    self.assertEqual({'If It Says No': False}, folds(body))
                    answer = self.upgrade_form(client, body, good)
                    for n in range(1, len(things)) if parts == 'several' else ():
                        body = self.screen(answer, self.UPGRADE, 2, 'Upgrading')
                        self.assertIn(f'<b>{n} of {len(things)}</b> done. Keep this page open.', body)
                        self.assertIn(f'<progress class="rz-setup-bar" max="{len(things)}" value="{n}" aria-labelledby="rz-setup-far"></progress>', body)
                        self.assertEqual([done[n - 1]], lines(body))
                        self.assertIn('It runs in parts, so no page takes longer than your host allows.', body)
                        # The page read again stands where it stood, and does nothing.
                        again = self.screen(client.request(), self.UPGRADE, 2, 'Upgrading')
                        self.assertIn(f'<b>{n} of {len(things)}</b> done.', again)
                        self.assertNotIn('<pre', again)
                        self.nowhere(served, [good, ADMIN_PASSWORD, self.db['DB_PASS']], [(client.pages[-1][1], body)])
                        answer = client.request(data={'csrf_token': client.csrf(again), 'step': 'continue'})
                    body = self.screen(answer, self.UPGRADE, 3, 'The Upgrade Is Done')
                    self.assertIn(f'Your game is up to date. {len(things)} of {len(things)} done. Back to the Game', text(body))
                    self.assertEqual(done if parts == 'one' else [done[-1]], lines(body))
                    self.assertIn('The setup file was deleted. Check that daily maintenance still runs.', text(body))
                    self.assertFalse((served.path / 'resurrection-setup.php').exists())
                    self.assertEmpty404(client.request())
                    self.nowhere(served, [good, ADMIN_PASSWORD, self.db['DB_PASS']], [(headers, page) for _, headers, page in client.pages])
                self.assertSameDatabase(command)

    def test_an_upgrade_refused_beside_its_boxes(self):
        self.install_with_command()
        self.fixture_step(9001, '')
        good = token_value('refused upgrade')
        with self.tree(self.db_config_text) as served:
            self.token_file(served.path, good)
            client = Client(served.port)
            body = self.start(client)
            self.assertIn('The new version changes 1 thing in your database.', text(body))
            login = '<b>Admin</b>'
            credentials = "The administrator login or password is wrong, or the account doesn't have the top administrator flag. Nothing was changed."
            # The order of the checks: the file, the box, the administrator, each before the next.
            for options, status, said, is_open in [(dict(value='x', backup=False, login=login), 403, {'token': "This isn't the second line of the file."}, True),
                                                   (dict(backup=False, login=login), 400, {'backup': 'Take a fresh backup of the database first, then tick the box. Nothing was changed.'}, False),
                                                   (dict(login=login), 403, {'admin_login': credentials, 'admin_password': "Type it again. This page doesn't keep it."}, False)]:
                with self.subTest(said):
                    body = self.screen(self.upgrade_form(client, body, options.pop('value', good), **options), self.UPGRADE, 1, 'Upgrade the Game', status)
                    self.assertEqual((said, next(iter(said.values())), {'If It Says No': is_open}), (why(body), refused(body), folds(body)))
                    self.assertEqual((login, '', ''), (value(body, 'admin_login'), value(body, 'admin_password'), value(body, 'token')))
                    self.assertNotIn(login, body)
                    self.assertNotRegex(body, r'name="backup" value="1" checked')
                    self.nowhere(served, [good, ADMIN_PASSWORD])
            self.assertNotIn('9001-setup-fixture-9001', self.ledger())

    def test_an_upgrade_that_stops_or_is_refused_on_the_way(self):
        self.install_with_command()
        first = self.fixture_step(9001, "db_query('CREATE TABLE fixture_setup_first (id int)');")
        self.fixture_step(9002, "throw new RuntimeException('Synthetic words nobody may read');")
        good = token_value('stopped upgrade')
        with self.tree(self.db_config_text) as served:
            self.token_file(served.path, good)
            client = Client(served.port)
            body = self.screen(self.upgrade_form(client, self.start(client), good), self.UPGRADE, 2, 'Upgrade Stopped', 500)
            self.assertIn('Upgrade stopped: step 9002-setup-fixture-9002 failed', refused(body))
            self.assertIn('restore the backup taken before this upgrade.', refused(body))
            self.assertIn(f'<pre class="rz-setup-paste">- applied and recorded step {first}</pre><p class="rz-hint rz-setup-after">1 of 2 done before it.</p>', body)
            self.assertIn('href="setup.php">Start Again</a>', body)
            self.assertNotIn('Synthetic words nobody may read', body + served.log.read_text())
        # Somebody else's upgrade holds the lock between two parts: refused, with what was done before it.
        self.query('DROP TABLE fixture_setup_first')
        self.query('DELETE FROM upgrade_steps WHERE step=?', [first])
        self.fixture_step(9002, '')
        with self.tree(self.db_config_text, changed={'lib/setup/run.php': ('RESURRECTION_SETUP_BUDGET = 20.0', 'RESURRECTION_SETUP_BUDGET = 0.0')}) as served:
            self.token_file(served.path, good)
            client = Client(served.port)
            body = self.screen(self.upgrade_form(client, self.start(client), good), self.UPGRADE, 2, 'Upgrading')
            code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); ob_start(); foreach (['dbwrapper_pdo','constants','datacache','settings','modules','upgrade','installer/fresh_install','maintenance'] as $f) require_once 'lib/'.$f.'.php'; ob_end_clean();"
                    " require getenv('CONFIG'); db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); echo resurrection_upgrade_lock() ? 'held' : 'no', \"\\n\"; fgets(STDIN);")
            holder = subprocess.Popen([self.php, '-r', code], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.db_config)))
            try:
                self.assertEqual('held\n', holder.stdout.readline())
                body = self.screen(client.request(data={'csrf_token': client.csrf(body), 'step': 'continue'}), self.UPGRADE, 2, 'Upgrade Refused', 409)
                self.assertIn('Upgrade refused. Another upgrade, an install or maintenance (cron.php) is running on this database.', refused(body))
                self.assertIn('1 of 2 done before it.', body)
            finally:
                holder.communicate('\n', timeout=20)
            # And on from there.
            body = client.request()[2]
            self.screen(client.request(data={'csrf_token': client.csrf(body), 'step': 'continue'}), self.UPGRADE, 3, 'The Upgrade Is Done')

    # The other screens and the frame -----------------------------------------------------------------------------------

    def test_the_screens_with_a_way_back_to_the_start(self):
        self.empty_db()
        with self.tree() as served:
            client = Client(served.port)
            body = self.screen(client.request(data={'step': 'verify'}), self.INSTALL, 0, 'Invalid Form Submission', 403)
            self.assertIn('Nothing was changed.', refused(body))
            body = self.screen(self.install_form(client, client.request()[2]), self.INSTALL, 0, 'Start Again', 403)
            self.assertEqual('The setup session ended: 30 minutes passed, or the setup file changed or is gone. Nothing was changed.', refused(body))
            self.assertIn('href="setup.php">Start Again</a>', body)
        # An install that fails on the way: which step, that nothing is cleared, and what to do.
        with self.tree(changed=STOPS_AT_ACCOUNTS) as served:
            client, body = self.form(served, 'stops')
            body = self.screen(self.install_form(client, body), self.INSTALL, 2, 'Installation Failed', 500)
            self.assertEqual('Installation refused or failed (schema:accounts). Existing data is never automatically cleared.', refused(body))
            self.assertIn('A settings file this page wrote is kept', text(body))
            self.assertIn('Resurrection: web install failed (schema:accounts) at ', served.log.read_text())

    def test_the_page_in_an_older_template_and_in_the_safe_frame(self):
        # A host's own copy of an older template, without the tags made since; 1.1.0's own, whose attribution line is not
        # today's, so that the safe frame stands in; and no template at all: whole pages, with the steps and the styles.
        self.empty_db()
        older = re.sub(r'\{(?:mainclass|mainid|storyid|wayout|pagenav|pagescene|pagemenu|strip|bodyclass|staffmark|phonehead|tabbar)\}', '', (ROOT / 'templates' / 'resurrection.htm').read_text())
        released = subprocess.run(['git', 'show', 'v1.1.0:templates/resurrection.htm'], cwd=ROOT, capture_output=True, text=True, check=True).stdout
        for label, options in (('older', dict(files={'templates/resurrection.htm': older})), ('released', dict(files={'templates/resurrection.htm': released})), ('none', dict(without=('templates',)))):
            with self.subTest(label), self.tree(**options) as served:
                client, body = self.form(served)
                self.assertAt(body, self.INSTALL, 2, 'Install the Game')
                self.assertEqual(label != 'older', 'rz-safe-frame' in body)
                self.assertLess(body.index('assets/ui/resurrection.css'), body.index('assets/ui/setup.css'))
                self.assertLess(body.index('assets/ui/setup.css'), body.index('</head>'))


if __name__ == '__main__':
    unittest.main()
