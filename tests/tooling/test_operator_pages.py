"""The pages common.php shows before a game can run: "Not Installed Yet", and "The Game Is Down" for a settings file that
cannot be used and for a database server that cannot be reached. The rest of a game that is down, which needs a database, is
test_game_down_http.py's (maintenance task 79).

Each must render its text and the normal footer, with the copyright line and the license. Until 2026-10-24 both
stopped with a runtime error first: the footer's copyright values were set after them (UNNECESSARY-FILES-20261024.md,
"Installer pages"). No database is needed: the server runs on a copy of the tree made of symlinks, without
dbconnect.php, or with one that points at a closed port.
"""
from contextlib import contextmanager
import html
import os
from pathlib import Path
import re
import socket
import subprocess
import sys
import tempfile
import time
import unittest
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parents[2]
ICON_LINKS = ['<link rel="icon" href="favicon.ico" sizes="any">', '<link rel="icon" href="favicon.svg" type="image/svg+xml">',
              '<link rel="apple-touch-icon" href="apple-touch-icon.png">']  # Phase 6 task 17 (R5): in every frame's head
sys.path.insert(0, str(Path(__file__).resolve().parent))
from asset_urls import asset_url  # noqa: E402
from php_runtime import supported_php  # noqa: E402
from doc_urls import host_guide_url  # noqa: E402
from loopback_server import wait_until_ready  # noqa: E402
import mail_capture  # noqa: E402

COPYRIGHT = 'Game Design and Code: Copyright &copy; 2002-2005, Eric Stevens & JT Traub, &copy; 2006-2007, Dragonprime Development Team'
LICENSE = "This work is licensed under a <a rel='license' href='http://creativecommons.org/licenses/by-nc-sa/2.0/' target='_blank'>Creative Commons License</a>."
NOBODY = 65534
ATTRIBUTION = ('Resurrection: Copyright (c) 2026 <a href="https://jimlunsford.com" target="_blank" rel="noopener">Jim Lunsford</a>. '
               'A <a href="https://phoenix233.com" target="_blank" rel="noopener">Phoenix 2:33 LLC</a> Project.')
CSP = ("default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; object-src 'none'; "
       "base-uri 'self'; form-action 'self'; frame-ancestors 'self'")
ERROR = re.compile(r'(?i)fatal error|runtime error|warning:|notice:|deprecated:|uncaught')
# The footer shows Resurrection's version and credits the base (src/Version.php; 1.1.2 showed "Version: 1.1.2
# Dragonprime Edition").
VERSION = re.search(r"const string CURRENT = '([^']+)';", (ROOT / 'src' / 'Version.php').read_text()).group(1)


def text(body):
    body = re.sub(r'(?s)<!--.*?-->|<script.*?</script>', '', body)
    return html.unescape(re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', body)))


class OperatorPageTests(unittest.TestCase):
    @contextmanager
    def tree(self, config=None, env=None, files=None, replace=None):
        """A fresh server on a symlinked copy of the tree; config is the dbconnect.php to use, env is added to the
        server's environment, files ({name: text}) are written into the copy, replace ({name: directory}) swaps an entry
        for another directory. Yields (port, tree, error_log). Run as root (a local run), the server runs as nobody, so
        a file's permissions mean what they mean on a host (Phase 6 task 3)."""
        # The pages run the application's PHP: a supported PHP, or a skip (a failure in Modern core).
        php = supported_php()
        with tempfile.TemporaryDirectory(prefix='resurrection-operator-') as tree:
            skip = {'dbconnect.php', '.git', *(files or {}), *(replace or {})}
            for entry in ROOT.iterdir():
                if entry.name not in skip:
                    os.symlink(entry, Path(tree) / entry.name)
            for name, target in (replace or {}).items():
                os.symlink(target, Path(tree) / name)
            if config is not None:
                (Path(tree) / 'dbconnect.php').write_text(config)
            for name, text in (files or {}).items():
                (Path(tree) / name).write_text(text)
            with socket.socket() as sock:
                sock.bind(('127.0.0.1', 0))
                port = sock.getsockname()[1]
            sessions = Path(tree) / '.sessions'
            sessions.mkdir()
            error_log = Path(tree) / '.php-errors.log'
            error_log.touch()
            demote = None
            if os.geteuid() == 0:
                os.chmod(tree, 0o755)
                os.chmod(sessions, 0o777)
                os.chmod(error_log, 0o666)
                for name in ['dbconnect.php', *(files or {})]:
                    if (Path(tree) / name).exists():
                        os.chown(Path(tree) / name, NOBODY, NOBODY)
                demote = lambda: (os.setgid(NOBODY), os.setuid(NOBODY))
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            server = subprocess.Popen([php, '-d', 'display_errors=1', '-d', 'log_errors=1', '-d', 'error_log=' + str(error_log),
                                       '-d', 'session.save_path=' + str(sessions), *mail_capture.default_args(), '-S', f'127.0.0.1:{port}', '-t', tree], cwd=tree,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, env=dict(environment, **(env or {})),
                                      preexec_fn=demote)
            try:
                wait_until_ready(server, port)
                yield port, Path(tree), error_log
            finally:
                server.terminate()
                server.wait(timeout=5)

    @staticmethod
    def get(port, path='home.php'):
        """One GET, redirects not followed: (status, headers, body as bytes)."""
        class NoRedirect(urllib.request.HTTPRedirectHandler):
            def redirect_request(self, *args): return None
        try:
            response = urllib.request.build_opener(NoRedirect).open(f'http://127.0.0.1:{port}/{path}', timeout=20)
        except urllib.error.HTTPError as error:
            response = error
        return response.status, response.headers, response.read()

    def serve(self, config=None, **options):
        """GET home.php from a fresh server on a symlinked copy of the tree; config is the dbconnect.php to use."""
        with self.tree(config, **options) as (port, _, _):
            status, _, body = self.get(port)
            return status, body.decode('utf-8', errors='replace')

    def assertRendered(self, status, body, title):
        # Since maintenance task 79 a game that is down says so to a search engine and to a cache, too.
        self.assertEqual(503, status, body[:2000])
        self.assertNotRegex(body, ERROR, body[:2000])
        self.assertIn('<title>' + title, body)
        # The normal footer: the license and the copyright line, each once.
        self.assertEqual(1, body.count(COPYRIGHT), body[-3000:])
        self.assertEqual(1, body.count(LICENSE), body[-3000:])
        self.assertIn(f'Version: Resurrection {VERSION}, based on LoGD 1.1.2 Dragonprime Edition', body)
        # No phone tab bar on an operator page (Phase 5 task 8): the page is not part of the game.
        self.assertNotIn('rz-tabbar', body)
        self.assertNotIn('assets/ui/tabs.js', body)

    def test_not_installed_page_shows_the_cli_instruction_and_footer(self):
        status, body = self.serve()
        self.assertRendered(status, body, 'Not Installed Yet')
        shown = text(body)
        self.assertIn("This game isn't set up yet. Come back in a while.", shown)
        # Phase 6 task 5b: the page names both paths, the command and setup.php.
        self.assertIn("What failed: there is no settings file, so the game isn't installed.", shown)
        self.assertIn('A new game: open setup.php , or run php scripts/install.php on the server.', shown)
        # Phase 6 task 16 (R2): the host guide, linked online at this version's tag (main for a -dev version, Phase 6
        # task 34); the page names no docs/ path.
        self.assertIn('<a href="' + host_guide_url() + '#5-install">The host guide, &quot;Install&quot;</a>', body)
        self.assertNotIn('docs/', shown)
        self.assertNotIn('There is no web installer.', shown)
        self.assertIn("put dbconnect.php back from your backup. An install never changes a game that's there.", shown)
        self.assertNotIn('installer.php', body)

    def test_database_connection_error_page_shows_its_text_and_footer(self):
        config = ("<?php $DB_HOST='127.0.0.1:1'; $DB_USER='nobody'; $DB_PASS='closed-port-only'; $DB_NAME='none';"
                  " $DB_PREFIX=''; $DB_USEDATACACHE=0; $DB_DATACACHEPATH='';\n")
        status, body = self.serve(config)
        self.assertRendered(status, body, 'The Game Is Down')
        self.assertIn("What failed: the game can't connect to its database server.", text(body))
        self.assertNotIn('closed-port-only', body)

    def test_footer_values_come_before_the_first_page(self):
        # Static guard for the order: the values the footer reads are set before the first page common.php can show, a
        # game that is down (lib/game_down.php and lib/config_failure.php since maintenance task 79), and the 1.1.2 tamper check that recomputes $x and $lc for every other page still runs once, before
        # prepare_template(). The copyright and license text themselves are covered by test_license_text.py.
        source = (ROOT / 'common.php').read_text()
        first_page = re.search(r'^\s+resurrection_(?:game_down|config_failure)\(', source, re.M).start()
        self.assertNotIn('page_header(', source)
        for value in ['$cp = $copyright;', '$l = $license;', '$y2 = ', '$z2 = ', '$x = 0;', '$lc = $l;']:
            with self.subTest(value=value):
                self.assertLess(source.index(value), first_page)
        check = source.index("if ($session['user']['superuser']==0){")
        self.assertEqual(1, source.count("if ($session['user']['superuser']==0){"))
        self.assertLess(source.index('resurrection_game_down($resurrection_database_state)'), check)
        self.assertLess(check, source.index('\nprepare_template();'))
        self.assertEqual(1, source.count('$y2 = '))


    # Phase 6 task 3 (S4): a configuration file that is there but cannot be used gets an operator page with status 503,
    # not a blank 500: what failed, what to check, and the full footer credits; never the file's contents or a credential.
    # The reason goes to the PHP error log once, and since maintenance task 79 so does the file's place, which the page no
    # longer names.
    SECRET = 'Synthetic-config-secret-must-never-show'

    def assertConfigPage(self, status, headers, body, error_log, reason, path):
        text_body = body.decode('utf-8', errors='replace')
        self.assertEqual(503, status, text_body[:2000])
        self.assertNotRegex(text_body, ERROR, text_body[:2000])
        self.assertIn('<title>The Game Is Down</title>', text_body)
        shown = text(text_body)
        self.assertIn("The game can't start right now. Come back in a while.", shown)
        self.assertIn('What failed: the game ' + reason, shown)
        self.assertIn('LOGD_DBCONNECT', shown)
        if 'absolute path' not in reason:
            for check in ["The file belongs to the user PHP runs as, or to that user's group.", 'That user can read it, and enter every folder above it.',
                          'It is the file the installer wrote, unchanged.']:
                self.assertIn(check, shown)
            self.assertIn('This page never shows what the file holds.', shown)
        self.assertIn('The reason is in the PHP error log too', shown)
        self.assertIn(host_guide_url() + '#4-the-configuration-file', text_body)
        if path != 'dbconnect.php':
            self.assertNotIn(path, text_body)
        self.assertNotIn('dbconnect.php', text_body)
        # The full footer: the 1.1.2 credit line, the license block and the Resurrection attribution line, once each.
        self.assertEqual(1, text_body.count(COPYRIGHT), text_body[-3000:])
        self.assertEqual(1, text_body.count(LICENSE), text_body[-3000:])
        self.assertEqual(1, text_body.count(ATTRIBUTION), text_body[-3000:])
        for secret in [self.SECRET, 'closed-port-only', '$DB_PASS', 'DB_PASS']:
            self.assertNotIn(secret, text_body)
        self.assertEqual('300', headers['Retry-After'])
        self.assertEqual(CSP, headers['Content-Security-Policy'])
        logged = [line for line in error_log.read_text().splitlines() if line.strip()]
        self.assertEqual(1, len(logged), logged)
        self.assertIn('the database configuration file cannot be used', logged[0])
        self.assertTrue(logged[0].endswith('): ' + path), logged[0])
        self.assertNotIn(self.SECRET, logged[0])

    def config_text(self):
        return ("<?php $DB_HOST='127.0.0.1:1'; $DB_USER='nobody'; $DB_PASS='" + self.SECRET + "'; $DB_NAME='none';"
                " $DB_PREFIX=''; $DB_USEDATACACHE=0; $DB_DATACACHEPATH='';\n")

    def test_an_unreadable_config_file_gets_the_operator_page(self):
        with self.tree(self.config_text()) as (port, tree, error_log):
            (tree / 'dbconnect.php').chmod(0)
            status, headers, body = self.get(port)
            self.assertConfigPage(status, headers, body, error_log, "can't read its settings file. It's there, but PHP can't read it.", 'dbconnect.php')

    def test_a_damaged_config_file_gets_the_operator_page(self):
        # A parse error whose message would quote the file, and a file that throws: neither message is shown or logged.
        broken = {'parse': "<?php $DB_PASS = '" + self.SECRET + "' '" + self.SECRET + "';\n",
                  'throws': "<?php $DB_PASS='" + self.SECRET + "'; echo 'printed " + self.SECRET + "'; throw new RuntimeException('" + self.SECRET + "');\n",
                  'empty': '', 'incomplete': "<?php $DB_HOST='127.0.0.1:1';\n"}
        for name, config in broken.items():
            with self.subTest(name), self.tree(config) as (port, _, error_log):
                status, headers, body = self.get(port)
                self.assertConfigPage(status, headers, body, error_log, "can't load its settings file. PHP stopped with an error inside it", 'dbconnect.php')

    def test_logd_dbconnect_uses_the_same_page(self):
        # Phase 6 task 3 (S12 with S4): through LOGD_DBCONNECT, an unreadable file, a damaged one and a relative path;
        # a missing file is the not-installed page, as for a missing dbconnect.php.
        with tempfile.TemporaryDirectory(prefix='resurrection-private-') as private:
            os.chmod(private, 0o755)
            unreadable = Path(private) / 'unreadable.php'
            unreadable.write_text(self.config_text())
            unreadable.chmod(0)
            damaged = Path(private) / 'damaged.php'
            damaged.write_text("<?php $DB_PASS = '" + self.SECRET + "' x;\n")
            damaged.chmod(0o644)
            cases = [(str(unreadable), "can't read its settings file. It's there, but PHP can't read it."),
                     (str(damaged), "can't load its settings file. PHP stopped with an error inside it (line 1): it's damaged, or it was changed by hand."),
                     ('relative/game.php', "can't find its settings file. LOGD_DBCONNECT is set, but it isn't an absolute path."),
                     ('dbconnect.php', "can't find its settings file. LOGD_DBCONNECT is set, but it isn't an absolute path.")]
            for path, reason in cases:
                # A readable dbconnect.php in the docroot is ignored while LOGD_DBCONNECT is set.
                with self.subTest(path), self.tree(self.config_text(), env={'LOGD_DBCONNECT': path}) as (port, _, error_log):
                    status, headers, body = self.get(port)
                    self.assertConfigPage(status, headers, body, error_log, reason, path)
            with self.tree(env={'LOGD_DBCONNECT': str(Path(private) / 'missing.php')}) as (port, _, _):
                status, headers, body = self.get(port)
                self.assertRendered(status, body.decode(), 'Not Installed Yet')
            # A file under a directory PHP cannot enter, directly or further down, is unreadable, not missing.
            closed = Path(private) / 'closed'
            (closed / 'inner').mkdir(parents=True)
            for path in [closed / 'game.php', closed / 'inner' / 'game.php']:
                path.write_text(self.config_text())
            closed.chmod(0)
            try:
                for path in [closed / 'game.php', closed / 'inner' / 'game.php']:
                    with self.subTest(str(path)), self.tree(env={'LOGD_DBCONNECT': str(path)}) as (port, _, error_log):
                        status, headers, body = self.get(port)
                        self.assertConfigPage(status, headers, body, error_log, "can't read its settings file. It's there, but PHP can't read it.", str(path))
            finally:
                closed.chmod(0o755)

    def test_operator_frame_has_no_game_panels_and_keeps_the_credits(self):
        # Phase 6 task 5a: the not-installed page and the S4 configuration page are drawn in the operator frame. No MoTD,
        # Petition for Help, mail or online list (none of them can work before the game can read its database);
        # the 1.1.2 credit line, the license block and the Resurrection attribution line once each, in the template that
        # prepare_template() checked. The pages name the command path only.
        with self.tree(self.config_text()) as (port, tree, _):
            (tree / 'dbconnect.php').chmod(0)
            pages = {'S4 configuration page': self.get(port)}
        with self.tree() as (port, _, _):
            pages['not installed'] = self.get(port)
        for label, (status, _, raw) in pages.items():
            with self.subTest(label):
                body = raw.decode('utf-8', errors='replace')
                self.assertEqual(503, status, body[:2000])
                for panel in ['motd.php', 'petition.php', 'mail.php', 'feed.php', 'Online Characters', 'Playing Now', 'rz-playing', 'rz-petitioncount', 'rz-control', 'rz-strip', 'rz-wayout', 'rz-main-player']:
                    self.assertNotIn(panel, body, panel)
                for credit in [COPYRIGHT, LICENSE, ATTRIBUTION]:
                    self.assertEqual(1, body.count(credit), body[-3000:])
                self.assertNotIn('rz-safe-frame', body)
                self.assertIn('scripts/install.php' if label == 'not installed' else 'LOGD_DBCONNECT', text(body))
                # Phase 6 task 5b: the not-installed page names setup.php beside the command; the others do not.
                if label == 'not installed':
                    self.assertIn('setup.php', text(body))
                else:
                    self.assertNotIn('setup.php', body)
                self.assertNotIn('webcron', body)

    def test_operator_pages_send_the_security_headers(self):
        # Phase 6 task 3 (S1): the pages that run before the game's settings can be read (not installed, the database
        # error, the safe frame) and the installer's 403 carry all four headers, the policy enforced.
        expected = {'X-Frame-Options': 'SAMEORIGIN', 'X-Content-Type-Options': 'nosniff', 'Referrer-Policy': 'same-origin',
                    'Content-Security-Policy': CSP}
        closed = ("<?php $DB_HOST='127.0.0.1:1'; $DB_USER='nobody'; $DB_PASS='closed-port-only'; $DB_NAME='none';"
                  " $DB_PREFIX=''; $DB_USEDATACACHE=0; $DB_DATACACHEPATH='';\n")
        with tempfile.TemporaryDirectory(prefix='resurrection-templates-') as templates:
            # A templates/ with no template: every page is drawn in the safe frame (src/Ui/SafeFrame.php).
            for label, options, path, status, needle in [
                    ('not installed', {}, 'home.php', 503, 'Not Installed Yet'),
                    ('database error', {'config': closed}, 'home.php', 503, 'The Game Is Down'),
                    ('installer', {}, 'installer.php', 403, 'Web installation is unavailable'),
                    ('safe frame', {'replace': {'templates': templates}}, 'home.php', 503, 'rz-safe-frame')]:
                with self.subTest(label), self.tree(**options) as (port, _, _):
                    code, headers, body = self.get(port, path)
                    self.assertEqual(status, code, body[:1500])
                    self.assertIn(needle, body.decode())
                    if label == 'installer':
                        # Phase 6 task 11: the 403 names the two real ways to install, and no migration (none exists;
                        # installs are fresh only).
                        self.assertIn('php scripts/install.php', body.decode())
                        self.assertIn('setup.php', body.decode().replace('installer.php', ''))
                        self.assertNotIn('migration', body.decode().lower())
                        # Phase 6 task 16 (R2): the host guide online at this version's tag (main for a -dev
                        # version, Phase 6 task 34), not a docs/ path.
                        self.assertIn('(the host guide: ' + host_guide_url() + '#5-install).', body.decode())
                        self.assertNotIn('docs/HOST-GUIDE.md)', body.decode())
                    for name, value in expected.items():
                        self.assertEqual([value], headers.get_all(name), f'{label}: {name}')
                    self.assertIsNone(headers['Content-Security-Policy-Report-Only'])
                    if status == 503:
                        page = body.decode()
                        self.assertIn('<script src="' + asset_url('assets/ui/behaviors.js') + '" defer></script>', page)
                        head = page[:page.index('</head>')]
                        for link in ICON_LINKS:
                            self.assertEqual(1, head.count(link), f'{label}: {link}')
                        self.assertIsNone(re.search(r'<script(?![^>]*\bsrc=)|<style|\sstyle=|\son[a-z]+=', page), label)

    def test_internal_files_answer_a_direct_request_with_an_empty_404(self):
        # Phase 6 task 3 (S2): every file under lib/, modules/ and src/ (and common.php and battle.php) checks
        # RESURRECTION_ENTRY first; requested directly it answers 404 with an empty body, before any bootstrap, database,
        # session or log line. Every entry point still runs (here, without a configuration, each shows the
        # not-installed page or answers as it should).
        listed = subprocess.run(['git', 'ls-files', '-z', '--cached', '--others', '--exclude-standard', '--', '*.php'],
                                cwd=ROOT, capture_output=True, check=True).stdout.decode().split('\0')
        internal = sorted(f for f in listed if f and (f.split('/')[0] in ('lib', 'modules', 'src') or f in ('common.php', 'battle.php')))
        entries = sorted(f for f in listed if f and '/' not in f and f not in ('common.php', 'battle.php', 'dbconnect.php'))
        self.assertGreater(len(internal), 270)
        # Phase 6 task 5a: webcron.php is the 61st; without a configuration it answers its empty 404. Phase 6 task 5b:
        # setup.php is the 62nd; without a configuration it answers with its install checks. Phase 6 task 13a: account.php
        # is the 63rd; without a configuration it shows the not-installed page.
        # Maintenance task 25 adds the two crawler responses, even before installation. Maintenance task 37 adds the
        # chat feed, which shows the not-installed page as every page does.
        # feed.php among them since maintenance task 97.
        self.assertEqual(67, len(entries))
        self.assertTrue({'robots.php', 'sitemap.php'} <= set(entries))
        with self.tree() as (port, tree, error_log):
            wrong = []
            for path in internal:
                status, headers, body = self.get(port, path)
                if status != 404 or body != b'' or headers['Set-Cookie']:
                    wrong.append(f'{path}: {status} {len(body)} bytes')
            self.assertEqual([], wrong)
            self.assertEqual('', error_log.read_text())
            self.assertEqual([], [p.name for p in (tree / '.sessions').iterdir()])
            # index.php is home itself since maintenance task 88, not installed as home is.
            answers = {'installer.php': 403, 'cron.php': 404, 'runmodule.php': 400, 'webcron.php': 404}
            wrong = []
            for path in entries:
                status, headers, body = self.get(port, path)
                if path in ('robots.php', 'sitemap.php'):
                    expected = (200, b'User-agent: *\nAllow: /\n') if path == 'robots.php' else (404, b'')
                    self.assertEqual(expected, (status, body), path)
                    self.assertEqual(CSP, headers['Content-Security-Policy'])
                    self.assertIsNone(headers['Set-Cookie'])
                    continue
                page = body.decode('utf-8', errors='replace')
                expected = answers.get(path, 200 if path == 'setup.php' else 503)
                shows = 'Install the Game' if path == 'setup.php' else 'Not Installed Yet'
                if status != expected or ERROR.search(page) or (expected in (200, 503) and shows not in page):
                    wrong.append(f'{path}: {status} {page[:200]!r}')
            self.assertEqual([], wrong)


if __name__ == '__main__':
    unittest.main()
