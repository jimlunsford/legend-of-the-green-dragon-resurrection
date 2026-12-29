#!/usr/bin/env python3
"""Installing, upgrading, the game that is down, a character that can't be opened and an error nobody caught, in a browser
(maintenance task 79; docs/UI-DESIGN-SPEC.md, "Installing and upgrading" and "The game that is down").

- Each screen of the web setup page with its refusals, each page of a game that is down, a damaged record and an error, as
  the game sent it once, looked at in Chromium at ten widths from 320 to 1440 and at 844 x 390: nothing scrolls sideways,
  nothing is cut, no word is broken, every target at 600 and below is 44px or more, text is 4.5:1 or better, every box has
  its label and its help, one gold button at most, and no message in the console, the Content Security Policy's among them.
- The same with the longest path, login, step and value, a word of 200 letters and markup in them; and with scripts off at
  320, 390 and 1280.
- An install and an upgrade as a host makes them, from the first check to the last page, with scripts and without: Copy Both
  Lines copies both, "Install" on the form as it comes is answered by the page, the note shows while a long step runs, a link in the line of a refused form leads to its box, and "Back
  Soon" brings the player back by itself.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's
evidence doc. What the pages say and do is in tests/tooling/test_setup_page_http.py and test_game_down_http.py. It needs Node
with Playwright and its Chromium (NODE_PATH), `php` on PATH, and the installed disposable database those tests need, which it
saves first and puts back.

    python3 tests/browser/setup_and_down.py [--out DIR] [--only pages|walk]

--out keeps a picture of every page it looks at, and the pages' sizes in sizes.json. The pictures show setup values and a web
maintenance address of a game that is gone by then; send none of them anywhere. Exit 0: every check passed; 1: a check
failed.
"""

import argparse
import http.server
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import threading
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'tests' / 'tooling'))
from setup_fixture import CSP, Client, GUARD, STOPS_AT_ACCOUNTS, SetupFixture, token_value  # noqa: E402

LONG = 'W' * 200
MARKUP = '<b>"a" & \'b\'</b><img src=x>'


class Pages(SetupFixture, unittest.TestCase):
    """The fixture, with the pages it is asked for kept by name."""

    def runTest(self):
        """Not a test: main() uses it."""

    kept = {}

    def keep(self, name, answer):
        self.kept[name] = {'status': answer[0], 'body': answer[2]}
        return answer[2]

    def install(self):
        self.empty_db()
        value = token_value('browser')
        with self.tree() as served:
            client = Client(served.port)
            self.keep('checks', client.request())
            body = self.keep('proof', client.request(data={'csrf_token': client.csrf(client.pages[-1][2]), 'step': 'token'}))
            body = self.keep('proof-refused', client.request(data={'csrf_token': client.csrf(body), 'step': 'verify', 'token': value}))
            self.token_file(served.path, value)
            body = self.keep('form', client.request(data={'csrf_token': client.csrf(body), 'step': 'verify', 'token': value}))
            wrong = {'db_host': LONG + ' ' + MARKUP, 'db_name': LONG + '-', 'db_user': '', 'db_prefix': MARKUP + LONG, 'admin_email': LONG + '@', 'admin_password2': 'x'}
            body = self.keep('form-refused', self.install_form(client, body, login=MARKUP + LONG, password='short', extra=wrong))
            body = self.keep('form-unreachable', self.install_form(client, body, extra={'db_host': '127.0.0.1:1'}))
            self.query('CREATE TABLE fixture_not_empty (id int)')
            body = self.keep('form-not-empty', self.install_form(client, body))
            self.empty_db()
            self.keep('old-form', client.request(data={'step': 'verify'}))
            body = self.verify(client, self.start(client), value)
            body = self.keep('done', self.install_form(client, body, login='W' * 25, extra={'modules': 'recommended'}))
            self.keep('address', client.request(data={'csrf_token': client.csrf(body), 'step': 'maintenance', 'maintenance': 'web'}))
        self.empty_db()
        with self.tree(changed=STOPS_AT_ACCOUNTS) as served:
            self.token_file(served.path, value)
            client = Client(served.port)
            body = self.verify(client, self.start(client), value)
            self.keep('failed', self.install_form(client, body))
            self.empty_db()
            (served.path / 'dbconnect.php').unlink()
            self.keep('start-again', self.install_form(client, body))
        with self.tree(self.db_config_text, ini={'max_execution_time': 20, 'disable_functions': 'set_time_limit'}) as served:
            self.token_file(served.path, value)
            client = Client(served.port)
            self.keep('checks-warning', client.request())
            body = self.keep('form-existing', client.request(data={'csrf_token': client.csrf(client.pages[-1][2]), 'step': 'token'}))
            body = self.keep('form-existing', client.request(data={'csrf_token': client.csrf(body), 'step': 'verify', 'token': value}))
            body = self.install_form(client, body, database=False)[2]
            self.keep('schedule', client.request(data={'csrf_token': client.csrf(body), 'step': 'maintenance', 'maintenance': 'cron'}))
        self.empty_db()
        with self.tree(changed={'lib/setup/page.php': ("'8.4.0'", "'99.0.0'")}) as served:
            self.keep('checks-failure', Client(served.port).request())
        with self.tree() as served:
            self.keep('https', Client(served.port, {'X-Test-Remote-Addr': '203.0.113.9'}).request())
            self.token_file(served.path, value)
            client = Client(served.port)
            body = self.start(client)
            for _ in range(10):
                body = client.request(data={'csrf_token': client.csrf(body), 'step': 'verify', 'token': 'x'})[2]
            self.keep('too-many', client.request(data={'csrf_token': client.csrf(body), 'step': 'verify', 'token': 'x'}))
        # The setup file somewhere else than the game's folder, in the longest path; and one PHP can't delete.
        with tempfile.TemporaryDirectory(prefix='resurrection-elsewhere-') as private:
            deep = Path(private) / LONG / LONG
            deep.mkdir(parents=True)
            with self.tree(env={'LOGD_DBCONNECT': str(deep / 'game.php')}) as served:
                client = Client(served.port)
                self.keep('elsewhere', client.request(data={'csrf_token': client.csrf(client.request()[2]), 'step': 'token'}))
            (deep / 'game.php').write_text(self.db_config_text)
            self.token_file(deep, value)
            for folder in (Path(private), deep.parent, deep):
                folder.chmod(0o755)
            with self.tree(env={'LOGD_DBCONNECT': str(deep / 'game.php')}, nobody=True) as served:
                client = Client(served.port)
                body = self.verify(client, self.start(client), value)
                self.keep('done-undeleted', self.install_form(client, body, database=False))

    def upgrade(self):
        self.install_with_command()
        slow = 'usleep(700000);'
        steps = [self.fixture_step(9001, slow, 'Adds the table criersboard_blocks'), self.fixture_step(9002, slow, 'Adds the column accounts.authversion')]
        value = token_value('browser upgrade')
        with self.tree(self.db_config_text, ini={'max_execution_time': 1}) as served:
            self.token_file(served.path, value)
            client = Client(served.port)
            self.keep('upgrade-checks', client.request())
            body = self.keep('upgrade', client.request(data={'csrf_token': client.csrf(client.pages[-1][2]), 'step': 'token'}))
            body = self.keep('upgrade-refused-file', self.upgrade_form(client, body, 'x'))
            body = self.keep('upgrade-refused-backup', self.upgrade_form(client, body, value, backup=False))
            body = self.keep('upgrade-refused-login', self.upgrade_form(client, body, value, login=MARKUP + LONG))
            body = self.keep('upgrading', self.upgrade_form(client, body, value))
            self.keep('upgraded', client.request(data={'csrf_token': client.csrf(body), 'step': 'continue'}))
        # The longest step there is, named with a word of 200 letters and markup; then one that stops.
        for step in steps:
            (ROOT / 'upgrades' / (step + '.php')).unlink()
            self.query('DELETE FROM upgrade_steps WHERE step=?', [step])
        long = ROOT / 'upgrades' / ('9003-setup-fixture-' + 'w' * 45 + '.php')
        long.write_text("<?php\nreturn ['description' => " + json.dumps(LONG + ' ' + MARKUP) + ", 'apply' => static function (): void {}];\n")
        self.fixture_step(9004, "throw new RuntimeException('no');")
        with self.tree(self.db_config_text) as served:
            self.token_file(served.path, token_value('long'))
            client = Client(served.port)
            body = self.keep('upgrade-long', client.request(data={'csrf_token': client.csrf(client.request()[2]), 'step': 'token'}))
            self.keep('upgrade-stopped', self.upgrade_form(client, body, token_value('long')))
        for step in (ROOT / 'upgrades').glob('*-setup-fixture-*.php'):
            step.unlink()

    def down(self):
        self.install_with_command()
        broken = "<?php $DB_PASS='x' 'y';"
        for name, config in (('not-installed-yet', None), ('settings-file', broken), ('no-server', self.config_text(dict(self.db, DB_HOST='127.0.0.1:1')) + "echo '<p>We are <b>moving house</b>. Back on Monday.</p>';"),
                             ('no-database', self.config_text(dict(self.db, DB_NAME='not_there')))):
            with self.tree(config) as served:
                self.keep(name, Client(served.port).request('home.php'))
        with self.tree(self.db_config_text, files={'fails.php': "<?php define('RESURRECTION_ENTRY', true); define('ALLOW_ANONYMOUS', true); require_once 'common.php'; page_header('A page'); throw new RuntimeException('no');"}) as served:
            self.keep('error', Client(served.port).request('fails.php'))
            for part, change in (('companions', "companions='x'"), ('allowednavs', "allowednavs='x'")):
                game = self.signed_in(served)
                self.query('UPDATE accounts SET ' + change)
                self.keep('damaged-' + part, game.request('village.php'))
                self.query("UPDATE accounts SET companions='',allowednavs=''")
            self.query("INSERT INTO upgrade_steps VALUES ('9999-newer',NOW())")
            self.keep('ahead', Client(served.port).request('home.php'))
            self.query("DELETE FROM upgrade_steps WHERE step='9999-newer'")
            for name, make, unmake in (('tables-unreadable', 'RENAME TABLE modules TO fixture_gone', 'RENAME TABLE fixture_gone TO modules'),
                                       ('not-finished', "UPDATE settings SET value='' WHERE setting='resurrection_install'", "UPDATE settings SET value='complete' WHERE setting='resurrection_install'")):
                self.query(make)
                self.keep(name, Client(served.port).request('home.php'))
                self.query(unmake)
            last = self.ledger()[-1]
            self.query('DELETE FROM upgrade_steps WHERE step=?', [last])
            self.keep('back-soon', Client(served.port).request('home.php'))
            self.query('INSERT INTO upgrade_steps VALUES (?,NOW())', [last])


def serve(kept):
    """The kept pages, each at /NAME.page with the header the game sends, beside the tree's own assets."""
    class Handler(http.server.SimpleHTTPRequestHandler):
        def __init__(self, *args):
            super().__init__(*args, directory=str(ROOT))

        def do_GET(self):
            name = self.path.lstrip('/').split('?')[0].removesuffix('.page')
            if name not in kept:
                return super().do_GET()
            body = kept[name]['body'].encode()
            self.send_response(200)
            self.send_header('Content-Type', 'text/html; charset=UTF-8')
            self.send_header('Content-Security-Policy', CSP)
            self.send_header('Content-Length', str(len(body)))
            self.end_headers()
            self.wfile.write(body)

        def log_message(self, *args):
            pass
    server = http.server.ThreadingHTTPServer(('127.0.0.1', 0), Handler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    return server


def look(what, *arguments, env=None):
    result = subprocess.run(['node', str(Path(__file__).resolve().parent / 'setup-and-down.js'), what, *map(str, arguments)], capture_output=True, text=True, timeout=900, env=dict(os.environ, **(env or {})))
    if result.returncode != 0:
        raise RuntimeError(result.stdout[-2000:] + result.stderr[-4000:])
    return json.loads(result.stdout)


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--out', default=None)
    parser.add_argument('--only', choices=['pages', 'walk'], default=None)
    args = parser.parse_args()
    out = Path(args.out or tempfile.mkdtemp(prefix='rz-setup-pictures-'))
    out.mkdir(parents=True, exist_ok=True)
    Pages.setUpClass()
    steps = []
    try:
        pages = Pages()
        if args.only != 'walk':
            for make in (pages.install, pages.upgrade, pages.down):
                make()
            server = serve(pages.kept)
            (out / 'names.json').write_text(json.dumps({name: page['status'] for name, page in pages.kept.items()}))
            steps += look('pages', f'http://127.0.0.1:{server.server_address[1]}/', out)
            server.shutdown()
        if args.only != 'pages':
            steps += pages.walk()
    finally:
        Pages.tearDownClass()
        for step in (ROOT / 'upgrades').glob('*-setup-fixture-*.php'):
            step.unlink()
        if args.out is None:
            shutil.rmtree(out)
    failed = [step for step in steps if not step['ok']]
    for step in failed:
        print(f"  FAIL {step['step']}: {step['found']}")
    print(f'{len(pages.kept)} pages, {len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 20 else 0)


def walk(self):
    """The two walks, each with scripts and without, and "Back Soon"."""
    steps = []
    for scripts in ('on', 'off'):
        self.empty_db()
        with self.tree() as served:
            steps += look('install', f'http://127.0.0.1:{served.port}/', served.path, scripts, env={'RZ_DB': json.dumps(self.db)})
        self.fixture_step(9001, 'usleep(700000);')
        self.fixture_step(9002, 'usleep(700000);')
        with self.tree(self.db_config_text, ini={'max_execution_time': 1}) as served:
            steps += look('upgrade', f'http://127.0.0.1:{served.port}/', served.path, scripts)
        for step in (ROOT / 'upgrades').glob('*-setup-fixture-*.php'):
            step.unlink()
    self.query("DELETE FROM upgrade_steps WHERE step LIKE '%-setup-fixture-%'")
    self.settle('Keeper')
    # Its own copy of the upgrade steps, and of lib/, which looks for them beside it, so that the walk can put the game behind and back.
    with self.tree(self.db_config_text, files={'upgrades/README.md': '', 'lib/.own': ''}) as served:
        steps += look('back', f'http://127.0.0.1:{served.port}/', served.path)
    return steps


Pages.walk = walk

if __name__ == '__main__':
    main()
