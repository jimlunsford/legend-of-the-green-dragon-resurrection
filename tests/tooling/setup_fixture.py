"""What the tests of the web setup page and of the game that is down share (maintenance task 79; until then all of it was in
test_web_ops_http.py): test_web_ops_http.py, test_setup_page_http.py and test_game_down_http.py.

Each test runs PHP's server on a symlinked copy of the tree (as test_operator_pages.py does), so a test can give the
game a configuration file, a token file or none, without touching the checkout. They need an empty database, so the
class saves the whole disposable test database first and puts it back exactly at the end (tests/support/database_dump.php):
the tests after them find it as the suite's install left it. Fixture upgrade steps go in upgrades/, as the PHPUnit
upgrade tests put them, and are removed after each test.

A fixture-only prepend file lets a test set REMOTE_ADDR and HTTPS through two test headers, so the plain-HTTP refusal
can be tested from a loopback server; nothing in the application reads those headers.
"""
from contextlib import contextmanager
import hashlib
import html
import http.client
import http.cookiejar
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import threading
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request
import zipfile

ROOT = Path(__file__).resolve().parents[2]
ICON_LINKS = ['<link rel="icon" href="favicon.ico" sizes="any">', '<link rel="icon" href="favicon.svg" type="image/svg+xml">',
              '<link rel="apple-touch-icon" href="apple-touch-icon.png">']  # Phase 6 task 17 (R5): in every frame's head
sys.path.insert(0, str(Path(__file__).resolve().parent))
from asset_urls import asset_url  # noqa: E402
from php_runtime import supported_php, PHP_STRICT, php_json, php_output  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402

COPYRIGHT = 'Game Design and Code: Copyright &copy; 2002-2005, Eric Stevens & JT Traub, &copy; 2006-2007, Dragonprime Development Team'
LICENSE = "This work is licensed under a <a rel='license' href='http://creativecommons.org/licenses/by-nc-sa/2.0/' target='_blank'>Creative Commons License</a>."
ATTRIBUTION = ('Resurrection: Copyright (c) 2026 <a href="https://jimlunsford.com" target="_blank" rel="noopener">Jim Lunsford</a>. '
               'A <a href="https://phoenix233.com" target="_blank" rel="noopener">Phoenix 2:33 LLC</a> Project.')
CSP = ("default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; object-src 'none'; "
       "base-uri 'self'; form-action 'self'; frame-ancestors 'self'")
GUARD = '<?php http_response_code(404); exit; ?>'
ERROR = re.compile(r'(?i)fatal error|runtime error|warning:|notice:|deprecated:|uncaught')
INLINE = re.compile(r'<script(?![^>]*\bsrc=)|<style|\sstyle=|\son[a-z]+=|javascript:', re.I)
ADMIN_PASSWORD = 'Synthetic setup admin password 7'
# For tree(changed=...): an install that stops on the way, at the first table it makes, which has a column of a type that no database knows.
STOPS_AT_ACCOUNTS = {'lib/all_tables.php': ("'name'=>'acctid', 'type'=>'int(11) unsigned', 'extra'=>'auto_increment'", "'name'=>'acctid', 'type'=>'fixture_no_such_type'")}
# Fixture-only: the test headers set REMOTE_ADDR and HTTPS before the page runs (see the module docstring).
PREPEND = """<?php
if (isset($_SERVER['HTTP_X_TEST_REMOTE_ADDR'])) $_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_X_TEST_REMOTE_ADDR'];
if (isset($_SERVER['HTTP_X_TEST_HTTPS'])) $_SERVER['HTTPS'] = $_SERVER['HTTP_X_TEST_HTTPS'];
"""


def text(body):
    body = re.sub(r'(?s)<!--.*?-->|<script.*?</script>', '', body)
    return html.unescape(re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', body)))


def token_value(seed):
    """A well-formed token of the test's own choosing: rzsetup- and 32 base32 characters from a seed."""
    alphabet = 'abcdefghijklmnopqrstuvwxyz234567'
    digest = hashlib.sha256(seed.encode()).digest()
    return 'rzsetup-' + ''.join(alphabet[b % 32] for b in digest[:32])


class Client:
    """One browser: its own cookies; requests return (status, headers, body text)."""

    def __init__(self, port, extra=None):
        self.port, self.extra = port, dict(extra or {})
        self.jar = http.cookiejar.CookieJar()
        class NoRedirect(urllib.request.HTTPRedirectHandler):
            def redirect_request(self, *args): return None
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect)
        self.pages = []

    def request(self, path='setup.php', data=None, headers=None, method=None):
        request = urllib.request.Request(f'http://127.0.0.1:{self.port}/{path}', method=method,
                                         data=None if data is None else urllib.parse.urlencode(data).encode(),
                                         headers={**self.extra, **(headers or {})})
        try:
            response = self.opener.open(request, timeout=120)
        except urllib.error.HTTPError as error:
            response = error
        body = response.read().decode('utf-8', errors='replace')
        # The test talks plain HTTP to a page that believes it is behind HTTPS (the test headers), so it marks its
        # session cookie Secure; the jar would never send that cookie back over HTTP, so the test keeps it sendable.
        for cookie in self.jar:
            cookie.secure = False
        self.pages.append((response.status, response.headers, body))
        return response.status, response.headers, body

    def csrf(self, body):
        return re.search(r'name="csrf_token" value="([a-f0-9]{64})"', body).group(1)


class SetupFixture:
    """What a test of the web setup page or of a game that is down needs: the disposable database saved first and put back
    exactly at the end, servers on copies of the tree, the setup file, and the page's steps as one browser takes them. A
    mixin for unittest.TestCase; a script uses it alone (tests/browser/setup_and_down.py)."""

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-setup-tests-')
        cls.work_path = Path(cls.work.name)
        cls.db = {'DB_HOST': host, 'DB_USER': os.environ['RESURRECTION_TEST_DB_USER'],
                  'DB_PASS': os.environ['RESURRECTION_TEST_DB_PASSWORD'], 'DB_NAME': 'resurrection_test'}
        cls.db_config_text = cls.config_text(cls.db)
        cls.db_config = cls.work_path / 'test-db.php'
        cls.db_config.write_text(cls.db_config_text)
        cls.prepend = cls.work_path / 'prepend.php'
        cls.prepend.write_text(PREPEND)
        cls.saved = cls.work_path / 'saved-database.php'
        cls.dump('save')

    @classmethod
    def tearDownClass(cls):
        try:
            cls.dump('restore')
        finally:
            cls.work.cleanup()

    def tearDown(self):
        for step in (ROOT / 'upgrades').glob('*-setup-fixture-*.php'):
            step.unlink()

    # Fixtures -------------------------------------------------------------------------------------------------------

    @staticmethod
    def config_text(values, prefix=''):
        return ("<?php\n$DB_HOST = " + json.dumps(values['DB_HOST']) + ";\n$DB_USER = " + json.dumps(values['DB_USER']) +
                ";\n$DB_PASS = " + json.dumps(values['DB_PASS']) + ";\n$DB_NAME = " + json.dumps(values['DB_NAME']) +
                ";\n$DB_PREFIX = " + json.dumps(prefix) + ";\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")

    @classmethod
    def dump(cls, action):
        result = subprocess.run([cls.php, 'tests/support/database_dump.php', action, str(cls.saved), str(cls.db_config)],
                                cwd=ROOT, capture_output=True, text=True, timeout=300)
        if result.returncode != 0:
            raise AssertionError('Database ' + action + ' failed: ' + result.stderr[-2000:])

    def empty_db(self):
        self.dump('empty')

    def query(self, sql, parameters=()):
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME);"
                " $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);"
                " $rows=db_query($input[0],true,$input[1]); echo json_encode(is_array($rows)?$rows:[],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);")
        result = subprocess.run([self.php, '-r', PHP_STRICT + code], input=json.dumps([sql, list(parameters)]), capture_output=True, text=True,
                                timeout=60, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.db_config)))
        return php_json(result, 'Fixture query')

    def tables(self):
        return sorted(list(row.values())[0] for row in self.query('SHOW TABLES'))

    def search_db(self, needles):
        """Every table and column whose stored text holds one of the needles: {needle: ['table.column', ...]}."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); $needles=json_decode(stream_get_contents(STDIN),true); $found=[];"
                " foreach (db_query('SHOW TABLES') as $t) { $t=(string)array_values($t)[0]; foreach (db_query('SELECT * FROM '.db_identifier($t)) as $row) {"
                " foreach ($row as $column=>$value) { foreach ($needles as $n) { if (is_string($value) && str_contains($value,$n)) $found[$n][]=$t.'.'.$column; } } } }"
                " echo json_encode($found);")
        result = subprocess.run([self.php, '-r', PHP_STRICT + code], input=json.dumps(needles), capture_output=True, text=True, timeout=120,
                                env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.db_config)))
        return php_json(result, 'search_db') or {}

    def install_with_command(self, modules='none'):
        """A completed install through the command, with Admin as the first administrator (SU_MEGAUSER)."""
        self.empty_db()
        result = subprocess.run([self.php, 'scripts/install.php', '--modules=' + modules, str(self.db_config)], cwd=ROOT,
                                capture_output=True, text=True, timeout=300,
                                env=dict({k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'},
                                         RESURRECTION_ADMIN_LOGIN='Admin', RESURRECTION_ADMIN_PASSWORD=ADMIN_PASSWORD))
        self.assertEqual(0, result.returncode, result.stderr)

    def fixture_step(self, number, body, description='Setup fixture step'):
        """An upgrade step in upgrades/ (removed in tearDown); body is the PHP of its apply function."""
        path = ROOT / 'upgrades' / f'{number:04d}-setup-fixture-{number}.php'
        path.write_text("<?php\nreturn ['description' => " + json.dumps(description) + ", 'apply' => static function (): void {\n" + body + "\n}];\n")
        return path.stem

    @contextmanager
    def tree(self, config=None, env=None, workers=None, ini=None, source=None, files=None, changed=None, without=(), nobody=False):
        """A server on a symlinked copy of the tree, or, given a source folder, on a real copy of that folder alone (the
        release package's upload/). files ({path: text}) are written into the copy, changed ({path: (from, to)}) gives it a
        file of the tree with one text in it replaced, without leaves entries of the tree out. With nobody, run as root, the
        server runs as nobody, so a folder's permissions mean what they mean on a host. Yields an object with port, path,
        log (the PHP error log) and sessions (the session folder)."""
        with tempfile.TemporaryDirectory(prefix='resurrection-setup-tree-') as tree:
            tree = Path(tree)
            if source is not None:
                shutil.copytree(source, tree, dirs_exist_ok=True)
            else:
                # A folder with a file of this test's own is a copy, so that nothing is written into the checkout.
                own = {name.split('/')[0] for name in [*(files or {}), *(changed or {})] if '/' in name}
                for entry in ROOT.iterdir():
                    if entry.name in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', *without}:
                        continue
                    if entry.name in own:
                        shutil.copytree(entry, tree / entry.name)
                    else:
                        os.symlink(entry, tree / entry.name)
                for name, (before, after) in (changed or {}).items():
                    source_text = (ROOT / name).read_text()
                    self.assertIn(before, source_text, name)
                    (tree / name).unlink()
                    (tree / name).write_text(source_text.replace(before, after))
                for name, content in (files or {}).items():
                    (tree / name).write_text(content)
            if config is not None:
                (tree / 'dbconnect.php').write_text(config)
            sessions = tree / '.sessions'
            sessions.mkdir()
            log = tree / '.php-errors.log'
            log.touch()
            demote = nobody and os.geteuid() == 0
            if demote:
                tree.chmod(0o755)
                sessions.chmod(0o777)
                log.chmod(0o666)
                self.work_path.chmod(0o755)
            served = type('Served', (), {})()
            served.path, served.log, served.sessions = tree, log, sessions
            with self.server(served, env=env, workers=workers, ini=ini, demote=demote) as port:
                served.port = port
                yield served

    @contextmanager
    def server(self, served, env=None, workers=None, ini=None, demote=False):
        """A PHP server for a tree() copy, on a port the OS chose: the error log, sessions and test prepend file of
        `served`, the given ini settings and environment. Yields its port once it answers; fails with a clear message
        (and the server's output) if it exits or never answers. tree() and a test's second server both use it.
        The opcode cache is off, so that every request reads the settings file as it is: a test rewrites it as a host edits it,
        and the cache, which PHP 8.5 always has, may give a file as it was up to two seconds ago (maintenance task 89b)."""
        arguments = [self.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(served.log), '-d', 'opcache.enable=0',
                     '-d', 'session.save_path=' + str(served.sessions), '-d', 'auto_prepend_file=' + str(self.prepend),
                     *mail_capture.default_args()]
        for key, value in (ini or {}).items():
            arguments += ['-d', f'{key}={value}']
        environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
        environment.update(env or {})
        if workers:
            environment['PHP_CLI_SERVER_WORKERS'] = str(workers)
        handle, output = tempfile.mkstemp(prefix='.server-', suffix='.out', dir=served.path)
        os.close(handle)
        if demote:
            os.chmod(output, 0o666)
            arguments = ['setpriv', '--reuid=65534', '--regid=65534', '--clear-groups', *arguments]
        process, port = start_php_server(arguments, served.path, served.path, environment, output)
        try:
            yield port
        finally:
            process.terminate()
            process.wait(timeout=10)

    def token_file(self, directory, value, upstream=False, lines=None, age=0):
        path = Path(directory) / 'resurrection-setup.php'
        path.write_text(lines if lines is not None else GUARD + '\n' + value + '\n' + ('https-terminated-upstream\n' if upstream else ''))
        if age:
            stamp = time.time() - age
            os.utime(path, (stamp, stamp))
        return path

    def assertScreen(self, status, headers, body, expected=200):
        """A setup screen: the status, the headers, no inline script or style, and the operator frame with the full
        credits once each and none of the game's panels."""
        self.assertEqual(expected, status, text(body)[:1500])
        self.assertEqual(CSP, headers['Content-Security-Policy'])
        self.assertEqual(['no-store'], headers.get_all('Cache-Control'))
        self.assertEqual('noindex', headers['X-Robots-Tag'])
        self.assertEqual('SAMEORIGIN', headers['X-Frame-Options'])
        self.assertNotRegex(body, ERROR)
        self.assertIsNone(INLINE.search(body), INLINE.search(body) and body[INLINE.search(body).start() - 200:][:400])
        for credit in [COPYRIGHT, LICENSE, ATTRIBUTION]:
            self.assertEqual(1, body.count(credit), credit)
        for panel in ['motd.php', 'petition.php', 'mail.php', 'Online Characters', 'Playing Now', 'rz-playing', 'rz-tabbar', 'rz-strip', 'rz-wayout']:
            self.assertNotIn(panel, body, panel)
        self.assertIn('<script src="' + asset_url('assets/ui/behaviors.js') + '" defer></script>', body)
        head = body[:body.index('</head>')]
        for link in ICON_LINKS:
            self.assertEqual(1, head.count(link), link)

    def assertEmpty404(self, answer, label='', setup=True):
        """The S2 guard's empty 404 with no cookie; setup.php's own also carries its fixed headers."""
        status, headers, body = answer
        self.assertEqual(404, status, label + ' ' + body[:500])
        self.assertEqual('', body, label)
        self.assertIsNone(headers['Set-Cookie'], label)
        if setup:
            self.assertEqual(CSP, headers['Content-Security-Policy'], label)
            self.assertEqual('no-store', headers['Cache-Control'], label)
            self.assertEqual('noindex', headers['X-Robots-Tag'], label)

    def start(self, client):
        """GET the preflight, then the token step. Returns the token step's body."""
        status, headers, body = client.request()
        self.assertScreen(status, headers, body)
        status, headers, body = client.request(data={'csrf_token': client.csrf(body), 'step': 'token'})
        self.assertScreen(status, headers, body)
        return body

    def verify(self, client, body, value, expected=200):
        status, headers, body = client.request(data={'csrf_token': client.csrf(body), 'step': 'verify', 'token': value})
        self.assertScreen(status, headers, body, expected)
        return body

    def install_form(self, client, body, login='Admin', password=ADMIN_PASSWORD, database=True, extra=None, drop=()):
        data = {'csrf_token': client.csrf(body), 'step': 'install', 'admin_login': login, 'admin_password': password,
                'admin_password2': password, 'admin_email': '', 'modules': 'none'}
        if database:
            data.update(db_host=self.db['DB_HOST'], db_name=self.db['DB_NAME'], db_user=self.db['DB_USER'],
                        db_pass=self.db['DB_PASS'], db_prefix='')
        data.update(extra or {})
        for name in drop:
            del data[name]
        return client.request(data=data)

    def upgrade_form(self, client, body, value, login='Admin', password=ADMIN_PASSWORD, backup=True):
        data = {'csrf_token': client.csrf(body), 'step': 'upgrade', 'token': value, 'admin_login': login, 'admin_password': password}
        if backup:
            data['backup'] = '1'
        return client.request(data=data)

    def settle(self, login='Admin'):
        """A character with nothing left to begin, on the way to the village: a race, a skill, and today's day, by the game's own clock."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); ob_start(); foreach (['dbwrapper_pdo','datacache','settings','datetime'] as $f) require_once 'lib/'.$f.'.php'; ob_end_clean();"
                " require getenv('CONFIG'); db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); echo gmdate('Y-m-d', gametime());")
        result = subprocess.run([self.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.db_config)))
        today = php_output(result, 'The game day')
        self.query("UPDATE accounts SET race='Human',specialty='MP',dragonpoints='a:0:{}',lastnewday=?,lasthit=NOW(),laston=NOW(),location='Degolburg',alive=1,hitpoints=10,maxhitpoints=10,turns=10,"
                   "bufflist='',companions='',prefs='',restorepage='village.php',allowednavs='a:1:{s:11:\"village.php\";b:1;}',badguy='',specialinc='' WHERE login=?", [today, login])

    def signed_in(self, served, login='Admin', password=ADMIN_PASSWORD):
        """A browser signed in to the game on `served`."""
        game = Client(served.port)
        status, headers, body = game.request('login.php', {'csrf_token': game.csrf(game.request('home.php')[2]), 'name': login, 'password': password})
        self.assertEqual((303, 'village.php'), (status, headers['Location']), text(body)[:500])
        return game

    def ledger(self):
        return [row['step'] for row in self.query('SELECT step FROM upgrade_steps ORDER BY step')]
