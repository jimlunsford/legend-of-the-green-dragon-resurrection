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
OTHER = 'CriersBoardHttpOther'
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

SECRET_NOTE = '<p class="rz-secret-note">A secret was shown here once. It is not kept, so it cannot be shown again.</p>'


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
            for table in ('criersboard', 'criersboard_follows', 'criersboard_pins'):
                cls.query('DELETE FROM ' + table)
            cls.query("DELETE FROM module_userprefs WHERE modulename='criersboard' AND setting='repliesseen'")
            cls.query("UPDATE modules SET active=? WHERE modulename='criersboard'", [cls.active])
            for acctid in cls.made:
                cls.query('DELETE FROM accounts_output WHERE acctid=?', [acctid])
                cls.query('DELETE FROM accounts WHERE acctid=?', [acctid])
        finally:
            cls.server.terminate()
            cls.server.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    def setUp(self):
        for table in ('criersboard', 'criersboard_follows', 'criersboard_pins'):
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
            if not follows:  # A bio's way back from the board is the warrior list; the village from there.
                _, body = self.page(client, self.link(body, r'list\.php'))
                path = self.link(body, r'village\.php')
            _, body = self.page(client, path)
            _, body = self.page(client, self.link(body, r'runmodule\.php\?module=criersboard&amp;c='))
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
        self.assertIn('assets/scenes/village.svg', body)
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
        self.assertEqual(('bio.php?char=' + str(them)), headers.get('Location'), status)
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


if __name__ == '__main__':
    unittest.main()
