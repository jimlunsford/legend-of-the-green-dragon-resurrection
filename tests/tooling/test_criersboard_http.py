"""The Crier's Board over HTTP (maintenance task 39; modules/criersboard.php, docs/history/maintenance/MAINT39-20261221.md).

What the PHP CLI cannot show (ModuleCriersBoardTest holds the rest): the board on the game's own pages, reached by its
link in the village's Info section, in the game's frame with the village's scene; a notice and a reply pinned and
deleted by POSTs with the form token and a one-use action token, a replayed POST refused with 409 and nothing changed;
the limit's refusal, 429 with Retry-After, Barnaby's line, the reason in plain words and the text the player typed kept
read-only; a player below the level reading the board and told from which level; the bio page's foot and the player's
page; and Barnaby's leaving line. No page carries an inline style or script.

The server runs on a symlinked copy of the tree with its own configuration file, on the installed test database the
shard's install left, with mail going to a capture (mail_capture.py). The class turns the board on and puts it back off,
and removes the account and the board's rows it made.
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
from php_runtime import supported_php, PHP_STRICT, php_json, php_output  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import Client  # noqa: E402

PASSWORD = 'Synthetic crier password'
LOGIN = 'CriersBoardHttpPlayer'
CSRF = re.compile(r'name=[\'"]csrf_token[\'"] value=[\'"]([a-f0-9]{64})')
BOARD = 'runmodule.php?module=criersboard'
# The board's own link on a page (its Read the board again, a refusal's Return to the board), as the page offers it.
BOARD_AGAIN = r'runmodule\.php\?module=criersboard&amp;c='
ENTERING = ("A tall oak board stands at the edge of the square, shingled against the rain and bristling with notes: pinned, nailed, "
            "and in one case stabbed there with a fork. Beside it, Barnaby Wick, the town crier, clears a throat that has been "
            "cleared ten thousand times. \"Hear ye,\" he says, mostly out of habit. \"Pin it short, pin it true, and I'll cry it "
            "to anyone who cares to listen.\"")
NAV_HEADINGS = re.compile(r'<h2 class="rz-navhead">([^<]+)</h2>')
CREDIT = "This board is built from Bonumark Stream, software for running your own microblog."


def text(body):
    """The page's words, tags out, entities read, spaces collapsed (none before a comma or a full stop a tag ended at)."""
    return re.sub(r' ([,.])', r'\1', re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', body))))


class CriersBoardHttpTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-criersboard-')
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
        arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                     '-d', 'session.save_path=' + str(cls.sessions), *cls.mail.args()]
        environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
        cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
        cls.acctid = None
        cls.active = cls.query("SELECT active FROM modules WHERE modulename='criersboard'")[0]['active']
        if cls.query('SELECT noticeid FROM criersboard'):
            raise RuntimeError('Fixture invalid: the board holds notices.')

    @classmethod
    def tearDownClass(cls):
        try:
            cls.query('DELETE FROM criersboard')
            cls.query("UPDATE modules SET active=? WHERE modulename='criersboard'", [cls.active])
            if cls.acctid is not None:
                cls.query('DELETE FROM accounts_output WHERE acctid=?', [cls.acctid])
                cls.query('DELETE FROM accounts WHERE acctid=?', [cls.acctid])
        finally:
            cls.server.terminate()
            cls.server.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    def tearDown(self):
        self.assertEqual('', self.error_log.read_text(), 'PHP logged an error')

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60)
        return php_output(result, 'php_eval')

    @classmethod
    def query(cls, sql, parameters=()):
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME);"
                " $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);"
                " $rows=db_query($input[0],true,$input[1]); echo json_encode(is_array($rows)?$rows:[],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);")
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], input=json.dumps([sql, list(parameters)]), capture_output=True, text=True,
                                timeout=60, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
        return php_json(result, 'Fixture query')

    def signed_in(self):
        """A level 5 player seen now (no new day waits), in the capital, signed in in a new browser: the client."""
        village = self.query("SELECT value FROM settings WHERE setting='villagename'")[0]['value']
        values = {'login': LOGIN, 'name': 'Farmboy ' + LOGIN, 'password': self.hash, 'emailaddress': '', 'emailverified': '', 'superuser': 0,
                  'locked': 0, 'emailvalidation': '', 'lastip': '192.0.2.39', 'uniqueid': hashlib.md5(LOGIN.encode()).hexdigest(),
                  'regdate': '2026-12-21 00:00:00', 'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:1:{s:11:"village.php";b:1;}',
                  'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': '', 'race': 'Human',
                  'specialty': 'TS', 'turns': 10, 'level': 5, 'location': village}
        self.query('DELETE FROM accounts WHERE login=?', [LOGIN])
        self.query('INSERT INTO accounts (' + ','.join('`' + k + '`' for k in values) + ',laston,lasthit,lastmotd) VALUES ('
                   + ','.join('?' * len(values)) + ',NOW(),NOW(),NOW())', list(values.values()))
        type(self).acctid = int(self.query('SELECT acctid FROM accounts WHERE login=?', [LOGIN])[0]['acctid'])
        self.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [self.acctid])
        client = Client(self.port)
        _, _, home = client.request('home.php')
        status, headers, _ = client.request('login.php', {'csrf_token': CSRF.search(home).group(1), 'name': LOGIN, 'password': PASSWORD})
        self.assertEqual((303, 'village.php'), (status, headers.get('Location')))
        return client, village

    def page(self, client, path, expected=200, data=None):
        status, headers, body = client.request(path, data)
        self.assertEqual(expected, status, (path, headers.get('Location'), text(body)[-1500:]))
        self.assertNotRegex(body, r'(?i)<[^>]+\sstyle=|<script(?![^>]*\bsrc=)', 'no inline style or script')
        return headers, body

    @staticmethod
    def link(body, pattern):
        """The first link on the page whose address matches pattern, as the browser sends it."""
        found = re.search(r'href=["\']([^"\']*' + pattern + r'[^"\']*)["\']', body)
        if found is None:
            raise AssertionError('No link ' + pattern)
        return html.unescape(found.group(1))

    @staticmethod
    def form(body, op, field=None):
        """The fields of the first form posting to op (with the hidden field given, if any), with its action."""
        for action, inner in re.findall(r"<form action='([^']+)' method='POST'[^>]*>(.*?)</form>", body, re.S):
            action = html.unescape(action)
            if action != BOARD + '&op=' + op:
                continue
            fields = dict(re.findall(r'<input type=["\']hidden["\'] name=["\']([a-z_]+)["\'] value=["\']([^"\']*)["\']', inner))
            if field is None or fields.get(field[0]) == field[1]:
                return action, {k: html.unescape(v) for k, v in fields.items()}
        raise AssertionError('No form ' + op + ' ' + repr(field))

    def rows(self):
        return [(int(r['author']), int(r['parent']), r['notice']) for r in self.query('SELECT author,parent,notice FROM criersboard ORDER BY noticeid')]

    def test_the_board_its_posts_its_refusals_and_the_bio(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        client, village = self.signed_in()
        # The village: the board's link in the Info section.
        _, body = self.page(client, 'village.php')
        board = self.link(body, r'runmodule\.php\?module=criersboard&amp;c=')
        self.assertIn('Info', NAV_HEADINGS.findall(body[:body.index('module=criersboard&amp;c=')])[-1:])
        # Its key is V, which no other link on the village page has (the Inn has I; the key map holds each key
        # upper-cased, as keys.js reads it).
        keys = json.loads(html.unescape(re.search(r"data-rz-keys='([^']*)'", body).group(1)))
        self.assertEqual([['V', 'go']], [entry[:2] for entry in keys if entry[0] == 'V'])
        self.assertIn('module=criersboard', [entry[2] for entry in keys if entry[0] == 'V'][0])
        self.assertEqual(len(keys), len({entry[0] for entry in keys}), 'every key on the village page is one link\'s')
        # The board: the entering line, the box, Recent quiet, the credit, the village's scene, in the game's frame.
        _, body = self.page(client, board)
        words = text(body)
        self.assertIn(ENTERING, words)
        self.assertIn('Pin a notice (280 characters)', words)
        self.assertIn("\"Quiet day,\" Barnaby says, and sounds a little disappointed.", words)
        self.assertIn('You have not pinned a notice.', words)
        self.assertIn(CREDIT, words)
        self.assertIn("<a href='https://bonumark.org/' rel='noopener'>Bonumark Stream</a>", body)
        self.assertIn('assets/scenes/village.svg', body)
        self.assertIn("maxlength='280'", body)
        # A notice pinned: Barnaby's line, the notice on the board, escaped.
        action, fields = self.form(body, 'post')
        posted = dict(fields, text='Lost: one goat. <b>Answers</b> to "Gerald" & `2bleats')
        _, body = self.page(client, action, data=posted)
        words = text(body)
        self.assertIn('Barnaby reads your notice twice, nods, and hammers it to the board with more force than it needs.', words)
        self.assertIn('Lost: one goat. <b>Answers</b> to "Gerald" & bleats', words)
        self.assertNotIn('<b>Answers', body)
        rows = [(self.acctid, 0, 'Lost: one goat. <b>Answers</b> to "Gerald" & `2bleats')]
        self.assertEqual(rows, self.rows())
        notice = int(self.query('SELECT noticeid FROM criersboard')[0]['noticeid'])
        # The same POST again: refused, 409, nothing changed. (The refusal keeps the last page's links allowed.)
        status, _, again = client.request(action, posted)
        self.assertEqual(409, status, text(again)[-800:])
        self.assertIn('That action has expired. Nothing was changed.', text(again))
        self.assertEqual(rows, self.rows())
        # A reply, on the notice: Barnaby's line, under the notice.
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        action, fields = self.form(body, 'reply', ('notice', str(notice)))
        _, body = self.page(client, action, data=dict(fields, text='Seen him by the well.'))
        self.assertIn('Barnaby pins your note beneath the other, at a respectful angle.', text(body))
        rows.append((self.acctid, notice, 'Seen him by the well.'))
        self.assertEqual(rows, self.rows())
        # Three more make five in ten minutes; the sixth: 429, Retry-After, the reason, Barnaby's line, the text kept.
        for n in range(3):
            action, fields = self.form(body, 'post')
            _, body = self.page(client, action, data=dict(fields, text=f'Notice {n}'))
            rows.append((self.acctid, 0, f'Notice {n}'))
        self.assertEqual(rows, self.rows())
        action, fields = self.form(body, 'post')
        status, headers, body = client.request(action, dict(fields, text='One too many <i>notes</i>'))
        self.assertEqual(429, status, text(body)[-800:])
        self.assertIn(int(headers['Retry-After']), range(1, 601))
        words = text(body)
        self.assertIn("\"Breathe, friend,\" Barnaby says. \"Even I don't cry that fast.\"", words)
        self.assertIn('Your notice was not pinned: you can pin 5 notices and replies in 10 minutes. Try again in', words)
        self.assertIn('Nothing was changed.', words)
        self.assertIn('Your notice, not pinned:', words)
        self.assertRegex(body, r'<textarea id="rz-kept-0" readonly rows="4" cols="60">\nOne too many &lt;i&gt;notes&lt;/i&gt;</textarea>')
        self.assertIn('Return to the board', words)
        self.assertEqual(rows, self.rows())
        # Deleting the notice: Barnaby's line; its reply goes with it.
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        action, fields = self.form(body, 'delete', ('id', str(notice)))
        _, body = self.page(client, action, data=fields)
        self.assertIn('Barnaby pulls your notice down and pockets the nail.', text(body))
        rows = [row for row in rows if row[2].startswith('Notice ')]
        self.assertEqual(rows, self.rows())
        # Replayed: refused, 409, nothing changed.
        status, _, again = client.request(action, fields)
        self.assertEqual(409, status)
        self.assertEqual(rows, self.rows())
        # The bio page: the player's notices at its foot, and the way to all of them, the player's page.
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        bio = self.link(body, r'bio\.php\?char=' + str(self.acctid))
        _, body = self.page(client, bio)
        words = text(body)
        self.assertIn("Notices on the Crier's Board", words)
        self.assertIn('Notice 2', words)
        self.assertIn(f"All of Farmboy {LOGIN}'s notices (3)", words)
        _, body = self.page(client, self.link(body, r'module=criersboard&amp;op=notices&amp;id=' + str(self.acctid)))
        words = text(body)
        self.assertIn(f'Notices pinned by Farmboy {LOGIN}', words)
        self.assertIn('Notice 0', words)
        self.assertIn(CREDIT, words)
        # Below the level: the board reads, and says from which level; no box. (The way back: the village, then the board.)
        self.query('UPDATE accounts SET level=4 WHERE acctid=?', [self.acctid])
        _, body = self.page(client, self.link(body, r'village\.php'))
        _, body = self.page(client, self.link(body, r'runmodule\.php\?module=criersboard&amp;c='))
        self.assertIn('You can pin a notice from level 5, or with a dragon kill.', text(body))
        self.assertNotIn("name='text'", body)
        self.assertIn('Notice 2', text(body))
        # Leaving: Barnaby's leaving line, and the way back to the village.
        _, body = self.page(client, self.link(body, r'module=criersboard&amp;op=leave'))
        self.assertIn('Behind you, Barnaby starts reading the board aloud to a pigeon.', text(body))
        self.assertIn('village.php', body)
        self.assertIn(village, text(body))


if __name__ == '__main__':
    unittest.main()
