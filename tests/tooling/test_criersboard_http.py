"""The Crier's Board over HTTP (maintenance task 39; modules/criersboard.php, docs/history/maintenance/MAINT39-20261221.md).

What the PHP CLI cannot show (ModuleCriersBoardTest holds the rest): the board on the game's own pages, reached by its
link in the village's Info section, in the game's frame with the village's scene; a notice and a reply pinned and
deleted by POSTs with the form token and a one-use action token, a replayed POST refused with 409 and nothing changed;
the limit's refusal, 429 with Retry-After, Barnaby's line, the reason in plain words and the text the player typed kept
read-only; a player below the level reading the board and told from which level; the bio page's foot and the player's
page; and Barnaby's leaving line. No page carries an inline style or script.

Since maintenance task 40 (docs/history/maintenance/MAINT40-20261221.md): a second player followed from their bio page and
unfollowed from the Following page, each a POST whose replay is 409; the pages the changes come back to; the new-replies
line; and the page the game keeps of the follower, and the follower's allowed links, which the account editor shows to
staff, naming nobody they follow.

Since maintenance task 41 (docs/history/maintenance/MAINT41-20261221.md): a report asked and sent, with the page it was
made from kept nowhere; Block, Unblock and Blocked players, and what the blocked player gets, word for word a locked
account's; the staff's page and its audit, with every flag and every refusal; the count in the staff navigation; and the
bio's way back.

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
import test_staff_shell_http as shell  # noqa: E402
from test_account_mail_http import Client  # noqa: E402

PASSWORD = 'Synthetic crier password'
LOGIN = 'CriersBoardHttpPlayer'
OTHER = 'CriersBoardHttpOther'
CSRF = re.compile(r'name=[\'"]csrf_token[\'"] value=[\'"]([a-f0-9]{64})')
BOARD = 'runmodule.php?module=criersboard'
# The board's own link on a page (its Read the board again, a refusal's Return to the board), as the page offers it.
BOARD_AGAIN = r'runmodule\.php\?module=criersboard&amp;c='
ENTERING = ("A tall oak board stands at the edge of the square, shingled against the rain and bristling with notes: pinned, nailed, "
            "and in one case stabbed there with a fork. Beside it, Barnaby Wick, the town crier, clears a throat that has been "
            "cleared ten thousand times. \"Hear ye,\" he says, mostly out of habit. \"Pin it short, pin it true, and I'll cry it "
            "to anyone who cares to listen.\"")
CREDIT = "This board is built from Bonumark Stream, software for running your own microblog."


TABLES = ('criersboard', 'criersboard_follows', 'criersboard_pins', 'criersboard_blocks', 'criersboard_reports', 'criersboard_audit')
STAFF = BOARD + '&op=staff'
AUDIT = BOARD + '&op=staffaudit'
FLAGS = {'comments': 16, 'users': 64, 'audit': 131072}


def text(body):
    """The page's words, tags out, entities read, spaces collapsed (none before a comma or a full stop a tag ended at)."""
    return re.sub(r' ([,.])', r'\1', re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', body))))

SECRET_NOTE = '<p class="rz-secret-note">A secret was shown here once. It is not kept, so it cannot be shown again.</p>'


def scene_address(name):
    """A scene's address as the game prints it (maintenance task 44): its path and the version of the file's bytes."""
    data = (ROOT / 'assets' / 'scenes' / (name + '.svg')).read_bytes()
    return f'assets/scenes/{name}.svg?v={hashlib.sha256(data).hexdigest()[:12]}'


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
        cls.made = []
        cls.active = cls.query("SELECT active FROM modules WHERE modulename='criersboard'")[0]['active']
        if cls.query('SELECT noticeid FROM criersboard'):
            raise RuntimeError('Fixture invalid: the board holds notices.')

    @classmethod
    def tearDownClass(cls):
        try:
            for table in TABLES:
                cls.query('DELETE FROM ' + table)
            cls.query("DELETE FROM module_userprefs WHERE modulename='criersboard' AND setting='repliesseen'")
            cls.query("UPDATE modules SET active=? WHERE modulename='criersboard'", [cls.active])
            for acctid in cls.made:
                cls.query('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid])
                cls.query('DELETE FROM accounts_output WHERE acctid=?', [acctid])
                cls.query('DELETE FROM accounts WHERE acctid=?', [acctid])
        finally:
            cls.server.terminate()
            cls.server.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    def setUp(self):
        for table in TABLES:
            self.query('DELETE FROM ' + table)
        self.error_log.write_text('')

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

    def signed_in(self, login=LOGIN):
        """A level 5 player seen now (no new day waits), in the capital, signed in in a new browser: the client."""
        village = self.query("SELECT value FROM settings WHERE setting='villagename'")[0]['value']
        values = {'login': login, 'name': 'Farmboy ' + login, 'password': self.hash, 'emailaddress': '', 'emailverified': '', 'superuser': 0,
                  'locked': 0, 'emailvalidation': '', 'lastip': '192.0.2.39', 'uniqueid': hashlib.md5(login.encode()).hexdigest(),
                  'regdate': '2026-12-21 00:00:00', 'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:1:{s:11:"village.php";b:1;}',
                  'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': '', 'race': 'Human',
                  'specialty': 'TS', 'turns': 10, 'level': 5, 'location': village}
        self.query('DELETE FROM accounts WHERE login=?', [login])
        self.query('INSERT INTO accounts (' + ','.join('`' + k + '`' for k in values) + ',laston,lasthit,lastmotd) VALUES ('
                   + ','.join('?' * len(values)) + ',NOW(),NOW(),NOW())', list(values.values()))
        type(self).acctid = int(self.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        self.made.append(self.acctid)
        self.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [self.acctid])
        client = Client(self.port)
        _, _, home = client.request('home.php')
        status, headers, _ = client.request('login.php', {'csrf_token': CSRF.search(home).group(1), 'name': login, 'password': PASSWORD})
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
        # The village: the board's link among the quiet links, right after the news (maintenance task 56; the Info section
        # until then).
        _, body = self.page(client, 'village.php')
        board = self.link(body, r'runmodule\.php\?module=criersboard&amp;c=')
        quiet = re.search(r'<ul class="rz-also">(.*?)</ul>', body, re.S).group(1)
        self.assertEqual(['news.php', 'runmodule.php'], re.findall(r'<a href="([a-z]+\.php)', quiet)[:2])
        self.assertEqual(1, body.count('module=criersboard&amp;c='))
        self.assertIn('module=criersboard&amp;c=', quiet)
        # Its key is V, which no other link on the village page has (the Inn has I; the key map holds each key
        # upper-cased, as keys.js reads it).
        keys = json.loads(html.unescape(re.search(r"data-rz-keys='([^']*)'", body).group(1)))
        self.assertEqual([['V', 'go']], [entry[:2] for entry in keys if entry[0] == 'V'])
        self.assertIn('module=criersboard', [entry[2] for entry in keys if entry[0] == 'V'][0])
        self.assertEqual(len(keys), len({entry[0] for entry in keys}), 'every key on the village page is one link\'s')
        # The board: the entering line, the box, Recent quiet, the credit, the board's scene, in the game's frame.
        _, body = self.page(client, board)
        words = text(body)
        self.assertIn(ENTERING, words)
        self.assertIn('Pin a notice (280 characters)', words)
        self.assertIn("\"Quiet day,\" Barnaby says, and sounds a little disappointed.", words)
        self.assertIn('You have not pinned a notice.', words)
        self.assertIn(CREDIT, words)
        self.assertIn("<a href='https://bonumark.org/' rel='noopener'>Bonumark Stream</a>", body)
        self.assertIn(scene_address('board'), body)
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
        # The refusal's one link, its way out, is the wide button under the notice, by its whole name (maintenance task 48;
        # until then it stood beside the title), and nowhere else: not beside the title, and no menu.
        self.assertRegex(body, r'<div class="rz-next"><a href="' + BOARD_AGAIN + r'[^"]*"[^>]* class="button rz-button-primary">Return to the board</a></div>')
        self.assertEqual(1, len(re.findall(r'href="' + BOARD_AGAIN, body)))
        self.assertNotRegex(body, r'class="rz-wayout"|<nav class="rz-nav"')
        # The game's own line in front keeps its color code: the message is the caller's, whole.
        self.assertIn("<span class='colLtRed'>Your notice was not pinned", body)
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
        # Deleting frees no place (maintenance task 40): the limit counts what was pinned, not what is left.
        action, fields = self.form(body, 'post')
        status, headers, refused = client.request(action, dict(fields, text='Pinned, deleted and pinned again'))
        self.assertEqual(429, status, text(refused)[-800:])
        self.assertIn(int(headers['Retry-After']), range(1, 601))
        self.assertEqual(rows, self.rows())
        # The bio page: the player's notices at its foot, and the way to all of them, the player's page.
        _, body = self.page(client, self.link(refused, BOARD_AGAIN))
        bio = self.link(body, r'bio\.php\?char=' + str(self.acctid))
        _, body = self.page(client, bio)
        words = text(body)
        self.assertIn("Notices on the Crier's Board", words)
        self.assertIn('Notice 2', words)
        self.assertIn('Following 0, Followers 0', words)
        self.assertNotRegex(body, r'>(?:Follow|Unfollow)</button>', 'none on your own')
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

    def follows(self):
        return [(int(r['follower']), int(r['followed'])) for r in self.query('SELECT follower,followed FROM criersboard_follows ORDER BY follower,followed')]

    def kept(self, acctid):
        """What the account editor can show of a player's page: the page the game kept, and the allowed links."""
        page = self.query('SELECT output FROM accounts_output WHERE acctid=?', [acctid])[0]['output']
        return page, self.query('SELECT allowednavs FROM accounts WHERE acctid=?', [acctid])[0]['allowednavs']

    def keys(self, body):
        keys = json.loads(html.unescape(re.search(r"data-rz-keys='([^']*)'", body).group(1)))
        self.assertEqual(len(keys), len({entry[0] for entry in keys}), 'every key on the page is one link\'s')
        return {entry[0]: entry[2] for entry in keys}

    def test_a_locked_players_bio_keeps_the_same_page_followed_or_not(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        self.query("INSERT INTO criersboard (author,parent,notice,postdate) VALUES (?,0,'Soon gone',NOW())", [them])
        feet = []
        for follows in (True, False):
            self.query('DELETE FROM criersboard_follows')
            if follows:
                self.query('INSERT INTO criersboard_follows (follower,followed,followdate) VALUES (?,?,NOW())', [me, them])
            # Their name's link, taken from the board while they are not locked; then they are.
            self.query('UPDATE accounts SET locked=0 WHERE acctid=?', [them])
            path = 'village.php'
            if not follows:  # A bio's way back from the board is the board (maintenance task 41; the warrior list before).
                _, body = self.page(client, self.link(body, BOARD_AGAIN))
            else:
                _, body = self.page(client, path)
                _, body = self.page(client, self.link(body, BOARD_AGAIN))
            self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [them])
            _, body = self.page(client, self.link(body, r'bio\.php\?char=' + str(them) + '&'))
            self.assertIn('Following 0, Followers ' + ('1' if follows else '0'), text(body))
            self.assertEqual(follows, '>Unfollow</button>' in body)
            self.assertNotIn('>Follow</button>', body)
            kept, _ = self.kept(me)
            self.assertEqual(1, kept.count(SECRET_NOTE), 'the note, once')
            self.assertNotIn('<!--rz-secret-->', kept)
            # The board's foot: from its heading to the end of the note.
            foot = kept[kept.index('Notices on the Crier'):kept.index(SECRET_NOTE) + len(SECRET_NOTE)]
            feet.append(re.sub(r'Followers \d+', 'Followers N', foot))
        self.assertEqual(feet[0], feet[1])

    def test_follows_the_following_page_and_new_replies(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        other, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        name = 'Farmboy ' + OTHER
        self.query("INSERT INTO criersboard (author,parent,notice,postdate) VALUES (?,0,'Heard by those who listen',NOW())", [them])
        notice = int(self.query('SELECT noticeid FROM criersboard')[0]['noticeid'])
        # The board's navigation: Following and Replies to your notices, each with a key of its own.
        _, body = self.page(client, 'village.php')
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        keys = self.keys(body)
        self.assertIn('op=following', keys['F'])
        self.assertIn('op=replies', keys['P'])
        self.assertNotIn('New replies to your notices', text(body))
        # Following no one: Barnaby's line.
        _, body = self.page(client, self.link(body, r'op=following'))
        self.assertIn('"Nobody you\'re listening for yet," Barnaby says. "Find a name you like on the board and follow it. I\'ll do the shouting."', text(body))
        self.keys(body)
        # From the other player's bio page: Follow, which ends on their notices page and says so.
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        _, body = self.page(client, self.link(body, r'bio\.php\?char=' + str(them)))
        self.assertIn('Following 0, Followers 0', text(body))
        action, fields = self.form(body, 'follow', ('id', str(them)))
        _, body = self.page(client, action, data=fields)
        words = text(body)
        self.assertIn(f'You now follow {name}.', words)
        self.assertIn(f'Notices pinned by {name}', words)
        self.assertEqual([(me, them)], self.follows())
        page, links = self.kept(me)
        self.assertNotIn('You now follow', page)
        self.assertNotRegex(page, r'>(?:Follow|Unfollow)</button>')
        for where in (page, links.replace('op=follow"', '').replace('op=unfollow"', '')):
            self.assertNotRegex(where, r'(?i)op(?:=|%3D)(?:un)?follow\b', 'nor the address it was opened with')
        self.assertIn('op=follow"', links)
        self.assertIn('op=unfollow"', links)
        unfollow = self.form(body, 'unfollow', ('id', str(them)))
        # The same POST again: refused, 409, nothing changed.
        status, _, again = client.request(action, fields)
        self.assertEqual(409, status)
        self.assertIn('That action has expired. Nothing was changed.', text(again))
        self.assertEqual([(me, them)], self.follows())
        # Refused in plain words, nothing changed: yourself, one not there, and an id that is no whole number.
        for sent, expected, said in ((str(me), 409, 'You cannot follow yourself. Nothing was changed.'),
                                     (str(them + 100000), 404, 'There is no such player on the board. Nothing was changed.'),
                                     ('1 OR 1=1', 400, 'That request cannot be read. Nothing was changed.')):
            _, body = self.page(client, self.link(body, r'(?:village\.php|module=criersboard&amp;c=)'))
            if 'criersboard-notice' not in body:
                _, body = self.page(client, self.link(body, BOARD_AGAIN))
            _, body = self.page(client, self.link(body, r'bio\.php\?char=' + str(them)))
            action, fields = self.form(body, 'unfollow', ('id', str(them)))
            status, _, body = client.request(action, dict(fields, id=sent))
            self.assertEqual(expected, status, text(body)[-800:])
            self.assertIn(said, text(body))
            self.assertEqual([(me, them)], self.follows())
        # The Following page: the notice, a Reply box, Players you follow. What the game keeps of it names nobody.
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        _, body = self.page(client, self.link(body, r'op=following'))
        words = text(body)
        self.assertIn('Heard by those who listen', words)
        self.assertIn('Players you follow', words)
        self.assertIn(scene_address('board'), body)
        self.keys(body)
        page, links = self.kept(me)
        for told in (OTHER, 'Heard by those who listen', 'Unfollow', 'rz-secret-->'):
            self.assertNotIn(told, page)
        self.assertNotIn('bio.php', links)
        self.assertNotIn('id=', links)
        # A reply made there comes back there; a foreign value in the field is ignored, and the board shows.
        action, fields = self.form(body, 'reply', ('notice', str(notice)))
        self.assertEqual('following', fields['from'])
        _, body = self.page(client, action, data=dict(fields, text='Heard you.'))
        words = text(body)
        self.assertIn('Barnaby pins your note beneath the other, at a respectful angle.', words)
        self.assertIn('Players you follow', words)
        self.assertIn('Heard you.', words)
        action, fields = self.form(body, 'reply', ('notice', str(notice)))
        status, headers, body = client.request(action, dict(fields, text='Heard you twice.', **{'from': 'https://evil.example/following'}))
        self.assertEqual((200, None), (status, headers.get('Location')))
        self.assertNotIn('evil.example', body)
        self.assertIn('Recent', text(body))
        self.assertNotIn('Players you follow', text(body))
        # A delete made on the Following page comes back to it as well.
        _, body = self.page(client, self.link(body, r'op=following'))
        action, fields = self.form(body, 'delete')
        self.assertEqual('following', fields['from'])
        _, body = self.page(client, action, data=fields)
        self.assertIn('Players you follow', text(body))
        self.assertEqual(2, len(self.rows()))
        # A name there leads to the bio page, by an address that names nobody.
        there = self.link(body, r'op=bio')
        self.assertRegex(there, r'\Arunmodule\.php\?module=criersboard&op=bio&to=b[0-9a-f]{16}\Z')
        status, headers, _ = client.request(there)
        # Maintenance task 41: with the board's front page as its way back, as a name on the board has.
        self.assertEqual('bio.php?char=' + str(them) + '&ret=runmodule.php%3Fmodule%3Dcriersboard', headers.get('Location'), status)
        _, bio = self.page(client, headers['Location'])
        self.assertIn('Following 0, Followers 1', text(bio))
        # The other player: told of the replies until the page is opened, and never of the follow.
        _, body = self.page(other, 'village.php')
        self.assertNotIn(LOGIN, text(body))
        _, body = self.page(other, self.link(body, BOARD_AGAIN))
        self.assertIn('New replies to your notices', text(body))
        _, body = self.page(other, self.link(body, r'op=replies'))
        words = text(body)
        self.assertIn('Heard by those who listen', words)
        self.assertIn('Heard you', words)
        self.keys(body)
        action, fields = self.form(body, 'reply', ('notice', str(notice)))
        self.assertEqual('replies', fields['from'])
        _, body = self.page(other, action, data=dict(fields, text='Good.'))
        self.assertRegex(body, r"<h3 class='rz-bios-heading'>Replies to your notices</h3>")
        _, body = self.page(other, self.link(body, BOARD_AGAIN))
        self.assertNotIn('New replies to your notices', text(body))
        _, body = self.page(other, self.link(body, r'op=following'))
        self.assertIn("Nobody you're listening for yet", text(body))
        self.assertNotIn(LOGIN, text(body))
        self.assertEqual([], self.query('SELECT messageid FROM mail WHERE msgto IN (?,?)', [me, them]), 'no game mail')
        # Unfollow from Players you follow: back on the Following page, and it says so.
        _, body = self.page(client, self.link(bio, r'op=notices&amp;id=' + str(them)))
        _, body = self.page(client, self.link(body, r'village\.php'))
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        _, body = self.page(client, self.link(body, r'op=following'))
        action, fields = self.form(body, 'unfollow', ('id', str(them)))
        self.assertEqual('following', fields['from'])
        _, body = self.page(client, action, data=fields)
        words = text(body)
        self.assertIn(f'You no longer follow {name}.', words)
        self.assertIn("Nobody you're listening for yet", words)
        self.assertEqual([], self.follows())
        self.assertNotIn(OTHER, self.kept(me)[0])

    # Maintenance task 41: report, block and staff removal -------------------------------------------------------------

    def stored(self, table):
        return [tuple(row.values()) for row in self.query('SELECT * FROM ' + table + ' ORDER BY 1,2')]

    def everything(self):
        return {table: self.stored(table) for table in TABLES}

    def notice(self, author, words, parent=0):
        self.query('INSERT INTO criersboard (author,parent,notice,postdate) VALUES (?,?,?,NOW())', [author, parent, words])
        return int(self.query('SELECT MAX(noticeid) AS n FROM criersboard')[0]['n'])

    def flags(self, acctid, *names):
        self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [sum(FLAGS[name] for name in names), acctid])

    def opened(self, client, acctid, path, data=None):
        """The request with its address allowed past the navigation check, as an old page's link would be: what answers is
        the page's own rule. (status, headers, body)."""
        self.query('UPDATE accounts SET allowednavs=?, laston=NOW() WHERE acctid=?', ['a:1:{s:%d:"%s";b:1;}' % (len(path), path), acctid])
        return client.request(path, data)

    def tokens(self, client, acctid, path, op, field=None):
        """The fields of a form of a page opened with opened()."""
        status, _, body = self.opened(client, acctid, path)
        self.assertEqual(200, status, text(body)[-800:])
        return self.form(body, op, field)[1]

    @staticmethod
    def same(kept):
        """A kept page or its allowed links without what changes at every request: the page counter, the tokens and times."""
        kept = re.sub(r's:\d+:"', 's:N:"', re.sub(r'c=\d+-\d+', 'c=N', kept))
        kept = re.sub(r'(name=[\'"](?:csrf_token|action_token)[\'"] value=[\'"])[^\'"]*', r'\1T', kept)
        return re.sub(r'Page gen: .*?</', '</', re.sub(r'\d+:\d\d(?::\d\d)?|\d+h ?\d+m(?: ?\d+s)?|\b\d+[sm]\b', 'TIME', kept), flags=re.S)

    def test_report_asks_first_and_keeps_nothing_of_where_it_was_made(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        self.query('UPDATE accounts SET level=1 WHERE acctid=?', [me])
        notice = self.notice(them, 'Rude <script>alert(1)</script> & "loud"')
        reply = self.notice(them, 'A rude reply', notice)
        mine = self.notice(me, 'My own notice')
        self.query('INSERT INTO criersboard_follows (follower,followed,followdate) VALUES (?,?,NOW())', [me, them])
        before = self.everything()
        # Report on the Following page: a POST that changes nothing and opens the page that asks.
        _, body = self.page(client, 'village.php')
        _, board = self.page(client, self.link(body, BOARD_AGAIN))
        _, following = self.page(client, self.link(board, r'op=following'))
        action, fields = self.form(following, 'report', ('id', str(notice)))
        self.assertEqual({'csrf_token', 'id'}, set(fields), 'the button carries no page it came from')
        _, asked = self.page(client, action, data=fields)
        words = text(asked)
        self.assertIn('Report this notice?', words)
        self.assertIn('Rude <script>alert(1)</script> & "loud"', words)
        self.assertNotIn('<script>alert', asked)
        self.assertEqual(before, self.everything())
        self.assertEqual({'csrf_token', 'action_token', 'id', 'send'}, set(self.form(asked, 'report')[1]))
        self.assertIn("name='reason' maxlength='100'", asked)
        self.assertRegex(asked, r"<a class='button' href='runmodule\.php\?module=criersboard'>Cancel</a>")
        # What the game keeps of it, and the allowed links, are the same as for one made on the board: they tell staff
        # neither whom the player follows nor where they were, and no link names a row.
        from_following = [self.same(part) for part in self.kept(me)]
        _, board = self.page(client, self.link(asked, BOARD_AGAIN))
        _, asked_there = self.page(client, action, data=self.form(board, 'report', ('id', str(notice)))[1])
        self.assertEqual(from_following, [self.same(part) for part in self.kept(me)])
        for told in (OTHER, 'Rude', 'Send the report'):
            self.assertNotIn(told, self.kept(me)[0])
        self.assertIn(SECRET_NOTE, self.kept(me)[0])
        self.assertNotIn('id=', self.kept(me)[1])
        # Cancel: the board, nothing changed.
        _, body = self.page(client, BOARD)
        self.assertIn('Recent', text(body))
        self.assertEqual(before, self.everything())
        # Sent, with a reason: on the board, said so, one report, and the row says Reported in place of the button.
        sent = dict(self.form(asked, 'report')[1], reason='  It <b>is</b> rude & `4loud ')
        sent['action_token'] = self.form(asked_there, 'report')[1]['action_token']
        _, body = self.page(client, action, data=sent)
        self.assertIn('Reported. Staff will look at it.', text(body))
        self.assertIn('Recent', text(body))
        self.assertEqual([(str(notice), str(me), 'It <b>is</b> rude & `4loud', '0')], [tuple(map(str, row[:3] + row[4:])) for row in self.stored('criersboard_reports')])
        self.assertEqual(before['criersboard'], self.stored('criersboard'), 'a report alone hides nothing')
        self.assertEqual(1, body.count(">Reported</span>"))
        self.assertEqual(1, body.count(">Report</button>"), 'the reply can still be')
        self.assertEqual([], self.query('SELECT messageid FROM mail WHERE msgto IN (?,?)', [me, them]), 'no game mail')
        # Refused, each changing nothing: replayed; without the form token; by its address alone; and the rules.
        after = self.everything()
        status, _, body = client.request(action, sent)
        self.assertEqual(409, status, text(body)[-500:])
        self.assertIn('That action has expired. Nothing was changed.', text(body))
        status, _, body = self.opened(client, me, action, {'id': str(reply)})
        self.assertEqual(403, status)
        status, _, body = self.opened(client, me, action)
        self.assertEqual(403, status, text(body)[-500:])
        csrf = {'csrf_token': sent['csrf_token']}
        gone = 'That was not reported: it is not on the board. Nothing was changed.'
        for wanted, expected, said in ((mine, 409, 'You cannot report your own notice or reply. Nothing was changed.'),
                                       (notice, 409, 'You already reported that. Nothing was changed.'), (reply + 9000, 404, gone),
                                       ('1 OR 1=1', 400, 'That request cannot be read. Nothing was changed.')):
            status, _, body = self.opened(client, me, action, dict(csrf, id=str(wanted)))
            self.assertEqual((expected, True), (status, said in text(body)), text(body)[-500:])
            token = self.asked_token(client, me, reply)
            status, _, body = self.opened(client, me, action, dict(token, id=str(wanted)))
            self.assertEqual((expected, True), (status, said in text(body)), text(body)[-500:])
        for reason, why in (('雪' * 101, 'the reason is longer than 100 characters'), ("one\ntwo", 'the reason cannot hold line breaks or control characters')):
            status, _, body = self.opened(client, me, action, dict(self.asked_token(client, me, reply), reason=reason))
            self.assertEqual(400, status)
            self.assertIn(f'Your report was not sent: {why}. Nothing was changed.', text(body))
            self.assertIn('Your reason, not sent:', text(body))
            self.assertRegex(body, r'<textarea id="rz-kept-0" readonly rows="4" cols="60">\n' + reason + '</textarea>')
        status, _, body = self.opened(client, me, action, dict(self.asked_token(client, me, reply), reason=b'bad \xff'))
        self.assertEqual(400, status)
        self.assertEqual(after, self.everything())
        # Removed since the page was opened: 404. And a 21st open report: 409.
        token = self.asked_token(client, me, reply)
        self.query('UPDATE criersboard SET removed=99 WHERE noticeid=?', [reply])
        status, _, body = self.opened(client, me, action, token)
        self.assertEqual((404, True), (status, gone in text(body)))
        self.query('UPDATE criersboard SET removed=0')
        token = self.asked_token(client, me, reply)
        self.query('INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES ' + ','.join(f"({9000 + n},{me},'',NOW(),0)" for n in range(19)))
        status, _, body = self.opened(client, me, action, token)
        self.assertEqual((409, True), (status, 'You already have 20 reports waiting for staff, the most you can. Staff read those first. Nothing was changed.' in text(body)))
        self.assertEqual(20, len(self.stored('criersboard_reports')))

    def asked_token(self, client, acctid, item):
        """The fields of the page that asks, for `item`."""
        _, headers, body = self.opened(client, acctid, BOARD)
        status, _, body = self.opened(client, acctid, BOARD + '&op=report', {'csrf_token': CSRF.search(body).group(1), 'id': str(item)})
        self.assertEqual(200, status, text(body)[-500:])
        return self.form(body, 'report', ('send', '1'))[1]

    def test_block_unblock_and_what_the_game_keeps_of_them(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        name = 'Farmboy ' + OTHER
        self.notice(them, 'Loud words')
        self.query('INSERT INTO criersboard_follows (follower,followed,followdate) VALUES (?,?,NOW()),(?,?,NOW())', [me, them, them, me])
        # Blocked players, linked on the board with a key of its own; with none, it says so.
        _, body = self.page(client, 'village.php')
        _, board = self.page(client, self.link(body, BOARD_AGAIN))
        self.assertIn('op=blocked', self.keys(board)['B'])
        self.assertNotIn('>Block</button>', board, 'on the bio foot and the notices page only')
        _, body = self.page(client, self.link(board, r'op=blocked'))
        self.assertIn('You have not blocked anyone.', text(body))
        nobody = [self.same(part) for part in self.kept(me)]
        # From the bio's foot: Block, beside Unfollow. It ends on Blocked players and says so; the follows went both ways.
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        _, body = self.page(client, self.link(body, r'bio\.php\?char=' + str(them)))
        action, fields = self.form(body, 'block', ('id', str(them)))
        _, body = self.page(client, action, data=fields)
        words = text(body)
        self.assertIn(f"You blocked {name}. Neither of you sees the other's notices or replies.", words)
        self.assertIn('Blocked players', words)
        self.assertEqual([(me, them)], [tuple(map(int, row[:2])) for row in self.stored('criersboard_blocks')])
        self.assertEqual([], self.follows())
        self.assertNotIn('bio.php?char=' + str(them), body, 'the names are plain text')
        self.assertEqual([], self.query('SELECT messageid FROM mail WHERE msgto IN (?,?)', [me, them]), 'the other player is not told')
        # What is kept after it: no name, no button and not the address; the same page and links as with nobody blocked.
        page, links = self.kept(me)
        for told in (OTHER, 'You blocked', 'Unblock', 'Neither of you'):
            self.assertNotIn(told, page)
        self.assertNotIn('id=', links)
        for op in ('follow', 'unfollow', 'block', 'unblock'):
            self.assertIn(f'op={op}"', links)
        # The same POST again: 409. Refused in plain words: yourself, one not there, a locked one, no whole number.
        status, _, again = client.request(action, fields)
        self.assertEqual((409, True), (status, 'That action has expired. Nothing was changed.' in text(again)))
        everything = self.everything()
        bio = f'bio.php?char={me}'
        absent = 'There is no such player on the board. Nothing was changed.'
        third = self.signed_in('CriersBoardHttpThird')[0] and self.acctid
        for op, sent, expected, said in (('block', me, 409, 'You cannot block yourself. Nothing was changed.'), ('block', third + 9000, 404, absent), ('block', third, 404, absent),
                                         ('unblock', third + 9000, 404, absent), ('unblock', '2x', 400, 'That request cannot be read. Nothing was changed.')):
            self.query('UPDATE accounts SET locked=0 WHERE acctid=?', [third])
            if op == 'block':
                token = self.tokens(client, me, f'bio.php?char={third}', op, ('id', str(third)))
            else:
                token = self.tokens(client, me, BOARD + '&op=blocked', op, ('id', str(them)))
            self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [third])
            status, _, body = self.opened(client, me, BOARD + '&op=' + op, dict(token, id=str(sent)))
            self.assertEqual((expected, True), (status, said in text(body)), (op, sent, text(body)[-500:]))
        self.assertEqual(everything, self.everything())
        for op in ('block', 'unblock', 'follow'):
            status, _, _ = self.opened(client, me, BOARD + '&op=' + op, {'id': str(third)})
            self.assertEqual(403, status, 'without the form token')
        self.assertEqual(everything, self.everything())
        # The blocker's own pages: nothing of theirs on the board; their bio has Unblock alone of the board's buttons, among the
        # page's own since maintenance task 57 (at its foot until then), and its foot the counts.
        status, _, body = self.opened(client, me, BOARD)
        self.assertNotIn('Loud words', body)
        status, _, body = self.opened(client, me, f'bio.php?char={them}')
        foot = body[body.index('Notices on the Crier'):]
        self.assertEqual([], re.findall(r'<button', foot))
        self.assertIn('Following 0, Followers 0', text(foot))
        self.assertEqual(['Unblock'], re.findall(r'<button type=\'submit\'[^>]*>([^<]*)</button>', body[body.index("<div class='rz-person-acts'>"):body.index("<dl class='rz-facts'>")]))
        self.assertNotIn('Loud words', foot)
        status, _, body = self.opened(client, me, BOARD + f'&op=notices&id={them}')
        self.assertEqual((404, True), (status, 'There is no such player on the board.' in text(body)))
        # Unblock, on Blocked players: it says so, and what is kept is the same as at the start.
        status, _, body = self.opened(client, me, BOARD)
        _, body = self.page(client, self.link(body, r'op=blocked'))
        self.assertIn(name, text(body))
        self.assertEqual(nobody, [self.same(part) for part in self.kept(me)], 'opened with one blocked')
        action, fields = self.form(body, 'unblock', ('id', str(them)))
        _, body = self.page(client, action, data=fields)
        self.assertIn(f'You unblocked {name}.', text(body))
        self.assertIn('You have not blocked anyone.', text(body))
        self.assertEqual([], self.stored('criersboard_blocks'))
        self.assertEqual([], self.follows(), 'no follow comes back')
        self.assertNotIn(OTHER, self.kept(me)[0])
        self.assertNotIn('id=', self.kept(me)[1])
        # A bio opened from a name on the board: its way back is the board's front page, exactly.
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        self.assertIn('Loud words', body)
        _, body = self.page(client, self.link(body, r'bio\.php\?char=' + str(them)))
        self.assertIn('href="' + BOARD.replace('&', '&amp;'), body)
        self.assertNotIn('list.php', body[body.index('id="rz-nav"'):] if 'id="rz-nav"' in body else body)

    def test_a_blocked_player_gets_word_for_word_what_a_locked_account_gives(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        notice = self.notice(them, 'Not for you')
        self.notice(them, 'Nor this', self.notice(me, 'My notice'))
        answers = {}
        for how in ('blocked', 'locked'):
            self.query('DELETE FROM criersboard_blocks')
            self.query('UPDATE accounts SET locked=0 WHERE acctid=?', [them])
            # The forms of pages opened before: a Reply, a Follow and a Report.
            reply = self.tokens(client, me, BOARD, 'reply', ('notice', str(notice)))
            follow = self.tokens(client, me, f'bio.php?char={them}', 'follow', ('id', str(them)))
            report = self.asked_token(client, me, notice)
            if how == 'blocked':
                self.query('INSERT INTO criersboard_blocks (blocker,blocked,blockdate) VALUES (?,?,NOW())', [them, me])
            else:
                self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [them])
            before = self.everything()
            got = {}
            for what, path, data in (('the board', BOARD, None), ('the bio', f'bio.php?char={them}', None), ('the notices page', BOARD + f'&op=notices&id={them}', None),
                                     ('Replies', BOARD + '&op=replies', None), ('a reply', BOARD + '&op=reply', dict(reply, text='Hello')),
                                     ('a follow', BOARD + '&op=follow', follow), ('a report', BOARD + '&op=report', report)):
                status, _, body = self.opened(client, me, path, data)
                self.assertNotRegex(text(body).replace('Blocked players', ''), r'(?i)\bblock', what)
                self.assertNotIn('Not for you', body, what)
                self.assertNotIn('Nor this', body, what)
                kept, links = self.kept(me)
                got[what] = (status, self.same(body), self.same(kept), self.same(links))
            self.assertEqual(before, self.everything(), how)
            answers[how] = got
        self.assertEqual({'the board': 200, 'the bio': 200, 'the notices page': 404, 'Replies': 200, 'a reply': 404, 'a follow': 404, 'a report': 404},
                         {what: got[0] for what, got in answers['blocked'].items()})
        for what in answers['locked']:
            for part, name in enumerate(('status', 'page', 'kept page', 'allowed links')):
                self.assertEqual(answers['locked'][what][part], answers['blocked'][what][part], f'{what}: {name}')
        foot = answers['blocked']['the bio'][1]
        foot = foot[foot.index('Notices on the Crier'):]
        self.assertIn('Following 0, Followers 0', foot)
        self.assertNotIn("<button type='submit'", foot[:foot.index('</main>')] if '</main>' in foot else foot.split('<footer')[0])

    def moderation(self, body):
        """The staff navigation's entries for moderation, and the one the page marks."""
        nav = shell.staff_nav(body)
        return [entry[2] for entry in nav if entry[2].startswith('Moderation')], [entry[2] for entry in nav if entry[5]]

    def test_the_staff_page_its_count_and_its_audit(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        player, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        rude = 'Rude <script>alert(1)</script> "q" & `4red `z'
        notice = self.notice(them, rude)
        reply = self.notice(me, 'A reply on it', notice)
        before = self.everything()
        # Every staff address, by GET and by POST, needs its flag, whatever the other flags: 403, nothing changed.
        others = {STAFF: ('users', 'audit'), AUDIT: ('users', 'comments')}
        for path, flags in others.items():
            for held in ((), flags):
                self.flags(me, *held)
                for data in (None, {'act': 'remove', 'id': str(notice), 'reason': 'x'}, {'act': 'keep', 'id': str(notice)}, {'act': 'restore', 'id': '1'}):
                    status, _, body = self.opened(client, me, path, data)
                    self.assertEqual((403, 'This action is not authorized.'), (status, body), (path, held, data))
        self.assertEqual(before, self.everything())
        # With the flag: the way in from moderation's page, in the staff shell, with Moderation marked and the count 0.
        self.flags(me, 'comments')
        status, _, body = self.opened(client, me, 'moderate.php')
        self.assertEqual((['Moderation, 0 reported'], ['Moderation, 0 reported']), self.moderation(body))
        self.assertNotIn("Crier's Board audit", text(body), 'the audit is for its own flag')
        _, body = self.page(client, self.link(body, r'module=criersboard&amp;op=staff(?!audit)'))
        self.assertIn('rz-page rz-staff', body)
        self.assertEqual((['Moderation, 0 reported'], ['Moderation, 0 reported']), self.moderation(body))
        self.assertIn('Nothing on the board has an open report.', text(body))
        self.assertIn('Rude <script>alert(1)</script> "q" & red ', text(body))
        self.assertNotIn('<script>alert', body)
        self.assertNotRegex(body, r'\buser\.php')
        # Two reports of one line count once; each reporter with their reason, escaped.
        self.query("INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (?,?,?,NOW(),0),(?,?,'',NOW(),0)", [notice, me, 'It is <b>rude</b> & "loud"', notice, them + 9000])
        self.flags(me, 'comments', 'users', 'audit')
        status, _, body = self.opened(client, me, 'superuser.php')
        self.assertEqual((['Moderation, 1 reported', 'Moderation audit'], ['Staff home']), self.moderation(body))
        self.assertIn("Reported on The Crier's Board", text(body))
        _, body = self.page(client, self.link(body, r'module=criersboard&amp;op=staff(?!audit)'))
        words = text(body)
        self.assertIn('It is <b>rude</b> & "loud"', words)
        self.assertNotIn('<b>rude', body)
        self.assertIn('a deleted character: no reason given', words)
        self.assertRegex(body, r"<a href='user\.php\?op=edit&amp;userid=" + str(them) + r"'>Farmboy " + OTHER + '</a>')
        # Remove without a reason, with one too long, and with a control character: 400, the typed reason kept.
        everything = self.everything()

        def act(what, item, reason=None, path=STAFF, expected=200, page=None):
            if page is None:
                status, _, page = self.opened(client, me, path)
                self.assertEqual(200, status)
            fields = next(dict(re.findall(r'<input type=["\']hidden["\'] name=["\']([a-z_]+)["\'] value=["\']([^"\']*)["\']', inner))
                          for inner in re.findall(r"<form method='POST' action='" + re.escape(html.escape(path)) + r"'>(.*?)</form>", page, re.S) if f"name='act' value='{what}'" in inner)
            fields.update({'id': str(item)}, **({} if reason is None else {'reason': reason}))
            status, _, body = client.request(path, fields)
            self.assertEqual(expected, status, text(body)[-600:])
            return fields, body

        for reason, why in ((None, 'write the reason first'), ('  ', 'write the reason first'), ('`4`$', 'write the reason first'), ('雪' * 256, 'the reason is longer than 255 characters'),
                            ("a\tb", 'the reason cannot hold line breaks or control characters')):
            _, body = act('remove', notice, reason, expected=400)
            self.assertIn(f'That was not removed: {why}. Nothing was changed.', text(body))
            self.assertIn('Return to the reports', text(body))
        self.assertIn('Your reason, not used:', text(body))
        for sent in ('0', '-1', '1 OR 1=1', ''):
            _, body = act('remove', sent, 'x', expected=400)
        _, body = act('remove', reply + 9000, 'x', expected=409)
        self.assertIn('That was not removed: it is no longer on the board. Nothing was changed.', text(body))
        _, body = act('keep', reply, page=self.opened(client, me, STAFF)[2], expected=409)
        self.assertIn('That has no open report. Nothing was changed.', text(body))
        self.assertEqual(everything, self.everything())
        # Keep: the count goes down, the line stays, a replay is 409.
        fields, body = act('keep', notice)
        self.assertIn('Kept. Its reports are closed.', text(body))
        self.assertEqual('Moderation, 0 reported', self.moderation(body)[0][0])
        self.assertEqual([str(me), str(me)], [str(row[4]) for row in self.stored('criersboard_reports')])
        self.assertEqual(everything['criersboard'], self.stored('criersboard'))
        status, _, body = client.request(STAFF, fields)
        self.assertEqual((409, True), (status, 'That action has expired. Nothing was changed.' in text(body)))
        status, _, body = self.opened(client, me, STAFF, {'act': 'remove', 'id': str(notice), 'reason': 'x'})
        self.assertEqual(403, status, 'without the form token')
        # Reported again by the author of nothing here, then removed: 1, then 0; the audit row; a debug log line; no mail.
        self.query("INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (?,?,'More',NOW(),0)", [notice, them + 9001])
        status, _, body = self.opened(client, me, STAFF)
        self.assertEqual('Moderation, 1 reported', self.moderation(body)[0][0])
        fields, body = act('remove', notice, ' Too <i>rude</i> & "loud" `4 ')
        self.assertIn('Removed. Its author is told that staff removed it, and nobody else sees it.', text(body))
        self.assertEqual('Moderation, 0 reported', self.moderation(body)[0][0])
        self.assertNotIn('A reply on it', text(body), 'its replies went with it')
        self.assertEqual(409, self.opened(client, me, STAFF, fields)[0], 'replayed')
        self.assertEqual([(notice, them, 0, rude, 1, me, 'Too <i>rude</i> & "loud" `4', 0)],
                         [(int(r['item']), int(r['author']), int(r['parent']), r['notice'], int(r['reports']), int(r['moderator']), r['reason'], int(r['restoredby']))
                          for r in self.query('SELECT * FROM criersboard_audit')])
        self.assertEqual(["Farmboy " + LOGIN + "`0 kept a reported notice on the Crier's Board", "Farmboy " + LOGIN + "`0 removed a notice on the Crier's Board"],
                         [r['message'] for r in self.query('SELECT message FROM debuglog WHERE actor=? AND target=? ORDER BY id', [me, them])])
        self.assertEqual([], self.query('SELECT messageid FROM mail WHERE msgto IN (?,?)', [me, them]))
        # Its author: the line in Your notices, with Delete and no more. Everyone else, the staff member too: nothing.
        _, body = self.page(player, 'village.php')
        _, body = self.page(player, self.link(body, BOARD_AGAIN))
        self.assertEqual(1, text(body).count('This notice was removed by staff.'))
        self.assertGreater(body.index('This notice was removed by staff.'), body.index('Your notices</h3>'))
        for hidden in ('Rude ', 'A reply on it', 'Too ', 'loud', LOGIN):
            self.assertNotIn(hidden, text(body))
        status, _, body = self.opened(client, me, BOARD)
        self.assertNotIn('removed by staff', body)
        self.assertNotIn('Rude ', body)
        # The audit, from moderation's page, beside Audit Moderation: Moderation audit is marked, every value escaped.
        status, _, body = self.opened(client, me, 'moderate.php')
        self.assertIn("The Crier's Board audit", text(body))
        _, body = self.page(client, self.link(body, r'module=criersboard&amp;op=staffaudit'))
        self.assertEqual((['Moderation, 0 reported', 'Moderation audit'], ['Moderation audit']), self.moderation(body))
        self.assertIn('Too <i>rude</i> & "loud" `4', text(body))
        for raw in ('<i>rude', '<script>alert'):
            self.assertNotIn(raw, body)
        auditid = int(self.query('SELECT auditid FROM criersboard_audit')[0]['auditid'])
        # Restore needs its flag on the POST too, and only the audit's page restores.
        held = self.everything()
        self.flags(me, 'comments', 'users')
        page = self.opened(client, me, BOARD)[2]
        fields = {'csrf_token': CSRF.search(page).group(1), 'act': 'restore', 'id': str(auditid)}
        self.assertEqual(403, self.opened(client, me, AUDIT, fields)[0])
        status, _, body = self.opened(client, me, STAFF, fields)
        self.assertEqual((400, True), (status, 'That request cannot be read. Nothing was changed.' in text(body)))
        self.flags(me, 'comments', 'users', 'audit')
        self.assertEqual(held, self.everything())
        fields, body = act('restore', auditid, path=AUDIT)
        self.assertIn('Restored. It is back in its place.', text(body))
        self.assertRegex(text(body), 'Restored by Farmboy ' + LOGIN + r', \d{4}-')
        self.assertEqual('Moderation, 0 reported', self.moderation(body)[0][0], 'its closed reports stay closed')
        self.assertEqual(409, self.opened(client, me, AUDIT, fields)[0], 'replayed')
        self.assertEqual(before['criersboard'], self.stored('criersboard'))
        # Removed again, then deleted by its author: the row is gone, Restore is not offered and is refused.
        act('remove', notice, 'Again')
        _, body = self.opened(player, them, BOARD)[1:]
        action, fields = self.form(body, 'delete', ('id', str(notice)))
        self.page(player, action, data=fields)
        self.assertEqual([], self.rows())
        status, _, page = self.opened(client, me, AUDIT)
        self.assertIn('The line is gone', text(page))
        self.assertNotIn('>Restore</button>', page)
        # A Restore from a page opened before: the token of one that can be restored, with the gone one's id.
        self.notice(them, 'Another')
        other = int(self.query('SELECT MAX(noticeid) AS n FROM criersboard')[0]['n'])
        act('remove', other, 'Too')
        gone = int(self.query('SELECT MAX(auditid) AS n FROM criersboard_audit WHERE item=?', [notice])[0]['n'])
        everything = self.everything()
        _, body = act('restore', gone, path=AUDIT, expected=409)
        self.assertIn('That was not restored: it is gone, because its author deleted it or the character was deleted. Nothing was changed.', text(body))
        self.assertIn('Return to the audit', text(body))
        self.assertEqual(everything, self.everything())
        # The page numbers: one that cannot be read is refused.
        for path in (STAFF + '&page=x', STAFF + '&reported=0', AUDIT + '&page=-1'):
            self.assertEqual(400, self.opened(client, me, path)[0], path)
        # Off: no count, no way in, and the page itself is closed as every module's is; the data stays.
        self.query("UPDATE modules SET active=0 WHERE modulename='criersboard'")
        status, _, body = self.opened(client, me, 'moderate.php')
        self.assertEqual((['Moderation', 'Moderation audit'], ['Moderation']), self.moderation(body))
        self.assertNotIn('criersboard', body)
        status, _, body = self.opened(client, me, 'superuser.php')
        self.assertNotIn('Reported on', text(body))
        status, _, body = self.opened(client, me, STAFF)
        self.assertNotIn('rz-admin-table', body)
        self.assertEqual(everything, self.everything())


if __name__ == '__main__':
    unittest.main()
