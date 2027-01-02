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

Since maintenance task 69 (docs/history/maintenance/MAINT69-20261227.md): the board as redrawn, its four tabs with none, one and
26 notices, a reply on each tab's second page, a follow's private line, the count of new replies, every refusal with what
was typed still in its box, Take Down's question, reporting, one player's notices, and the board on a host's older template and
the safe frame. For each page and each press, the kept page and the allowed links of a player who follows or blocks somebody
are those of one who does not, less tokens, counters and times. The clock is pinned as test_event_pages_http.py's is.

Since maintenance task 41 (docs/history/maintenance/MAINT41-20261221.md): a report asked and sent, with the page it was
made from kept nowhere; Block, Unblock and Blocked players, and what the blocked player gets, word for word a locked
account's; the staff's page and its audit, with every flag and every refusal; the count in the staff navigation; and the
bio's way back.

The server runs on a symlinked copy of the tree with its own configuration file, on the installed test database the
shard's install left, with mail going to a capture (mail_capture.py). The class turns the board on and puts it back off,
and removes the account and the board's rows it made.
"""
from contextlib import contextmanager
import hashlib
import html
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import threading
import time
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php, PHP_STRICT, php_json, php_output  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402
import test_account_pages_http as pages  # noqa: E402
import test_clan_pages_http as clans  # noqa: E402
import test_fight_page_http as fights  # noqa: E402
import test_village_page_http as village  # noqa: E402
from test_account_mail_http import Client  # noqa: E402

PASSWORD = 'Synthetic crier password'
LOGIN = 'CriersBoardHttpPlayer'
OTHER = 'CriersBoardHttpOther'
CSRF = re.compile(r'name=[\'"]csrf_token[\'"] value=[\'"]([a-f0-9]{64})')
BOARD = 'runmodule.php?module=criersboard'
# The board's own link on a page (the village's, a tab, a refusal's Return to the board, a way out), as the page offers it.
BOARD_AGAIN = r'runmodule\.php\?module=criersboard(?:&amp;c=[0-9-]+)?(?=["\'])'
ENTERING = ("A tall oak board stands at the edge of the square, shingled against the rain and bristling with notes: pinned, nailed, "
            "and in one case stabbed there with a fork. Beside it, Barnaby Wick, the town crier, clears a throat that has been "
            "cleared ten thousand times. \"Hear ye,\" he says, mostly out of habit. \"Pin it short, pin it true, and I'll cry it "
            "to anyone who cares to listen.\"")
CREDIT = "This board is built from Bonumark Stream, software for running your own microblog."
HEAR = ('"Hear ye," he says, mostly out of habit. "Pin it short, pin it true, and I\'ll cry it to anyone who cares to listen."')
QUIET = '"Quiet day," Barnaby says, and sounds a little disappointed.'
NOBODY = '"Nobody you\'re listening for yet," Barnaby says. "Find a name you like on the board and follow it. I\'ll do the shouting."'
UNANSWERED = 'Nobody has replied to your notices yet.'
UNPINNED = 'You have not pinned a notice.'
PINNED = 'Barnaby reads your notice twice, nods, and hammers it to the board with more force than it needs.'
REPLIED = 'Barnaby pins your note beneath the other, at a respectful angle.'
TAKEN = 'Barnaby pulls your notice down and pockets the nail.'
LEFT = 'Behind you, Barnaby starts reading the board aloud to a pigeon.'
BREATHE = '"Breathe, friend," Barnaby says. "Even I don\'t cry that fast."'
EXPIRED = 'That action has expired. Nothing was changed.'
FULL = 'This notice has no room for more replies.'
ANSWER = 'rz-board-answer'
TABS = ('everyone', 'following', 'replies', 'yours')
OPS = {'everyone': '', 'following': '&op=following', 'replies': '&op=replies', 'yours': '&op=yours'}
PERSONAL = ('follows', 'blocks', 'reports', 'audit', 'pins')
THIRD = 'CriersBoardHttpThird'


def tab(name, page=1):
    return BOARD + OPS[name] + ('' if page == 1 else '&page=%d' % page)


def main_of(body):
    return clans.main_of(body)


def wayout(body):
    return clans.wayout(body)


def title(body):
    return html.unescape(re.findall(r'<h1[^>]*>([^<]*)</h1>', body)[0])


def menu(body):
    return clans.menu(body)


def done(body):
    return clans.done(body)


def tabs(body):
    """The four tabs: (words, the address, whether it is the open one)."""
    nav = main_of(body).one('nav', 'rz-boardtabs')
    return [] if nav is None else [(a.one('span').text(), a.attrs.get('href'), a.attrs.get('aria-current') == 'page') for a in nav.find('a')]


def badge(body):
    """The count in the Replies tab's circle, or None."""
    nav = main_of(body).one('nav', 'rz-boardtabs')
    found = None if nav is None else nav.one('span', 'rz-badge')
    return None if found is None else int(found.text())


def button_names(node):
    """The buttons of a notice's row or of a reply's first line, each (words, name to a screen reader)."""
    found = []
    for child in node.children:
        if isinstance(child, str):
            continue
        if child.tag == 'details':
            summary = child.one('summary')
            found.append((summary.text(), summary.attrs.get('aria-label')))
        elif child.tag == 'form':
            button = child.one('button')
            found.append((button.text(), button.attrs.get('aria-label')))
        elif 'rz-action-note' in child.classes:
            found.append((child.text(), None))
    return found


def notices(body):
    """Each notice on the page: its author's name, words, buttons, replies (name, words, buttons) and whether it is one's own."""
    found = []
    for li in main_of(body).find('li', 'rz-notice'):
        inner = li.one('div', 'rz-comment-body')
        head = [c for c in inner.children if not isinstance(c, str) and 'rz-comment-head' in c.classes]
        name = head[0].one(None, 'rz-comment-name') if head else None
        words = [c for c in inner.children if not isinstance(c, str) and 'rz-comment-text' in c.classes]
        acts = inner.one('div', 'rz-notice-acts')
        replies = []
        for reply in inner.find('li', 'rz-reply'):
            first = reply.one('div', 'rz-reply-head')
            who = first.one(None, 'rz-comment-name')
            text_ = reply.one('div', 'rz-reply-text')
            replies.append((None if who is None else who.text(), None if text_ is None else text_.text(), button_names(first)))
        found.append({'name': None if name is None else name.text(), 'words': words[0].text() if words else None,
                      'buttons': [] if acts is None else button_names(acts), 'replies': replies, 'own': 'rz-comment-own' in li.classes,
                      'node': li})
    return found


def words_of(body):
    return [n['words'] for n in notices(body)]


def pager(body):
    nav = main_of(body).find('nav', 'rz-pager')
    return [(a.text(), a.attrs.get('href')) for n in nav for a in n.find('a')]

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
        cls.settings_kept = cls.query("SELECT value FROM settings WHERE setting='villagename'")
        # A game day that has just begun, as test_event_pages_http.py pins one, so that no page sends a player to a new day.
        cls.clock = {row['setting']: row['value'] for row in cls.query(
            "SELECT setting,value FROM settings WHERE setting IN ('game_epoch','gameoffsetseconds')")}
        cls.put_clock({'game_epoch': time.strftime('%Y-%m-%d %H:%M:%S +0000', time.gmtime(time.time() - 60 - 30 * 86400)), 'gameoffsetseconds': '0'})
        cls.older = False
        if cls.query('SELECT noticeid FROM criersboard'):
            raise RuntimeError('Fixture invalid: the board holds notices.')

    @classmethod
    def tearDownClass(cls):
        try:
            for table in TABLES:
                cls.query('DELETE FROM ' + table)
            cls.query("DELETE FROM module_userprefs WHERE modulename='criersboard' AND setting='repliesseen'")
            cls.query("UPDATE modules SET active=? WHERE modulename='criersboard'", [cls.active])
            cls.put_clock(cls.clock)
            for acctid in cls.made:
                cls.query('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid])
                cls.query('DELETE FROM accounts_output WHERE acctid=?', [acctid])
                cls.query('DELETE FROM accounts WHERE acctid=?', [acctid])
        finally:
            cls.server.terminate()
            cls.server.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    put_clock = pages.AccountPagesHttpTests.__dict__['put_clock']
    older_template = fights.FightPageHttpTests.__dict__['older_template']

    def setUp(self):
        for table in TABLES:
            self.query('DELETE FROM ' + table)
        self.query("DELETE FROM module_userprefs WHERE modulename='criersboard' AND setting='repliesseen'")
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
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
            action = html.unescape(action).split('#')[0]
            if action != BOARD + '&op=' + op:
                continue
            fields = dict(re.findall(r'<input type=["\']hidden["\'] name=["\']([a-z_]+)["\'] value=["\']([^"\']*)["\']', inner))
            if field is None or fields.get(field[0]) == field[1]:
                return action, {k: html.unescape(v) for k, v in fields.items()}
        raise AssertionError('No form ' + op + ' ' + repr(field))

    def rows(self):
        return [(int(r['author']), int(r['parent']), r['notice']) for r in self.query('SELECT author,parent,notice FROM criersboard ORDER BY noticeid')]

    # Rows, pages and presses ----------------------------------------------------------------------------------------

    def notice(self, author, words, parent=0, ago=3 * 3600 + 1800, noticeid=None, removed=0):
        """A row as the board stores one, `ago` seconds old."""
        columns, values = ['author', 'parent', 'notice', 'removed'], [author, parent, words, removed]
        if noticeid is not None:
            columns.append('noticeid')
            values.append(noticeid)
        self.query('INSERT INTO criersboard (' + ','.join(columns) + ',postdate) VALUES (' + ','.join('?' * len(columns)) + ',DATE_SUB(NOW(), INTERVAL ? SECOND))', [*values, ago])
        return noticeid if noticeid is not None else int(self.query('SELECT MAX(noticeid) AS n FROM criersboard')[0]['n'])

    def follow(self, me, *others):
        for other in others:
            self.query('INSERT INTO criersboard_follows (follower,followed,followdate) VALUES (?,?,NOW())', [me, other])

    def block(self, me, other):
        self.query('INSERT INTO criersboard_blocks (blocker,blocked,blockdate) VALUES (?,?,NOW())', [me, other])

    def clear(self):
        for table in TABLES:
            self.query('DELETE FROM ' + table)
        self.query("DELETE FROM module_userprefs WHERE modulename='criersboard' AND setting='repliesseen'")

    def follows(self):
        return [(int(r['follower']), int(r['followed'])) for r in self.query('SELECT follower,followed FROM criersboard_follows ORDER BY follower,followed')]

    def see(self, client, acctid, path, expected=200):
        """A page reached as by its link: the address allowed first (the navigation check is not what is shown here)."""
        status, headers, body = self.opened(client, acctid, path)
        self.assertEqual(expected, status, (path, headers.get('Location'), text(body)[-1500:]))
        self.assertNotRegex(body, r'(?i)<[^>]+\sstyle=|<script(?![^>]*\bsrc=)|\son[a-z]+=', 'no inline style, script or handler')
        return body

    def press(self, client, body, op, field=None, expected=200, **more):
        """The page's form that posts to `op` (the one with `field`, a hidden field and its value), sent with `more`."""
        action, fields = self.form(body, op, field)
        status, headers, out = client.request(action, {**fields, **more})
        self.assertEqual(expected, status, (op, headers.get('Location'), text(out)[-1500:]))
        self.assertNotRegex(out, r'(?i)<[^>]+\sstyle=|<script(?![^>]*\bsrc=)', 'no inline style or script')
        return out

    def together(self, client, request):
        found = []
        threads = [threading.Thread(target=lambda: found.append(client.request(*request))) for _ in range(2)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(timeout=60)
        return sorted(found, key=lambda answer: answer[0])

    def question(self, body):
        """The server's question: (heading, the words, its lines, the button's words, the request its answer makes, Cancel)."""
        section = clans.Tree(body).root.one('section', 'rz-staff-question')
        self.assertIsNotNone(section, text(body)[:900])
        form = section.one('form')
        hidden = {i.attrs['name']: i.attrs.get('value', '') for i in form.find('input', type='hidden')}
        lines = [p.text() for p in section.find('p') if 'rz-ask-name' not in p.classes]
        return (section.one('h2').text(), section.one('p', 'rz-ask-name').text(), lines, form.one('button').text(), (form.attrs['action'], hidden),
                form.one('a', 'button').attrs['href'])

    @staticmethod
    def textarea(body, box):
        """What a textarea holds, as the browser reads it."""
        found = re.search(r"<textarea id='" + box + r"'[^>]*>(.*?)</textarea>", body, re.S)
        return None if found is None else html.unescape(found.group(1)[1:] if found.group(1).startswith('\n') else found.group(1))

    def why(self, body):
        """The reason under a refused box: the answered page's one element with the id the form's address ends in."""
        self.assertEqual(1, body.count("id='" + ANSWER + "'"), 'one element has the id')
        return main_of(body).one(None, id=ANSWER).text()

    def two_pages(self, name, me, them):
        """Rows so that a tab has two pages: 26 notices, 'Notice 25' newest, each with a reply on Replies."""
        ids = []
        for n in range(26):
            author = them if name in ('everyone', 'following') else me
            ids.append(self.notice(author, f'Notice {n}', ago=(26 - n) * 600))
            if name == 'replies':
                self.notice(them, f'Answer {n}', ids[-1], ago=(26 - n) * 60)
        return ids

    # The board ------------------------------------------------------------------------------------------------------

    def test_the_first_notice_stands_as_far_under_the_tabs_as_under_the_other_lists(self):
        """16px, as over the board's other lists (maintenance task 91; 12px before), on the board's own pages alone: About's tabs, whose margin is as it was, have no
        notices after them. tests/browser/board.py measures it."""
        css = (ROOT / 'assets/ui/resurrection.css').read_text()
        self.assertIn('\n.rz-boardtabs + .rz-notices { margin-top: 16px; }\n', css)
        self.assertGreater(css.index('.rz-boardtabs + .rz-notices'), css.index('.rz-content .rz-notices { margin: 0 0 16px; }'), 'the later of two as strong rules')
        self.assertIn('\n.rz-boardtabs { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 12px; }\n', css)

    def test_the_board_its_posts_and_the_bio(self):
        client, village = self.signed_in()
        me = self.acctid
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
        # The board (maintenance task 69): no menu, the village beside the title, the title once; the box, the four tabs,
        # today's line, Barnaby's story whole after the notices, the quiet link and the credit, on the board's scene.
        _, body = self.page(client, board)
        self.keys(body)
        self.assertEqual("The Crier's Board", title(body))
        self.assertEqual((village, BOARD + '&op=leave'), wayout(body))
        self.assertEqual([], menu(body))
        self.assertEqual(1, body.count('<h1'))
        content = main_of(body).one('div', 'rz-content')
        self.assertEqual([], content.find('h1') + content.find('h2') + content.find('h3'), 'no heading says the title again')
        self.assertEqual([('Everyone', BOARD, True), ('Following', BOARD + '&op=following', False), ('Replies', BOARD + '&op=replies', False),
                          ('Yours', BOARD + '&op=yours', False)], tabs(body))
        words = text(body)
        for said in ('Pin a Notice', '280 letters at most', QUIET, ENTERING, CREDIT):
            self.assertIn(said, words)
        self.assertLess(words.index(QUIET), words.index('A tall oak board'))
        self.assertLess(words.index(HEAR), words.index('Players You Blocked'))
        self.assertLess(words.index('Players You Blocked'), words.index(CREDIT))
        self.assertIsNone(badge(body))
        self.assertIn(scene_address('board'), body)
        self.assertIn("<textarea id='criersboard-notice' name='text' rows='2' maxlength='280'", body)
        self.assertIn("<a href='https://bonumark.org/' rel='noopener'>Bonumark Stream</a>", body)
        gold = [b.text() for b in content.find('button', 'rz-button-primary') + content.find('a', 'rz-button-primary')]
        self.assertEqual(['Post'], gold, "the page's one gold button")
        # A notice pinned: Everyone, Barnaby's line with a green edge, the notice, escaped.
        action, fields = self.form(body, 'post')
        self.assertEqual({'csrf_token', 'action_token'}, set(fields))
        posted = dict(fields, text='Lost: one goat. <b>Answers</b> to "Gerald" & `2bleats')
        _, body = self.page(client, action, data=posted)
        self.assertEqual([PINNED], done(body))
        self.assertEqual(('Everyone', True), (tabs(body)[0][0], tabs(body)[0][2]))
        self.assertEqual(['Lost: one goat. <b>Answers</b> to "Gerald" & bleats'], words_of(body))
        self.assertNotIn('<b>Answers', body)
        self.assertEqual([('Reply', 'Reply to your notice'), ('Take Down', 'Take down your notice')], notices(body)[0]['buttons'])
        rows = [(me, 0, 'Lost: one goat. <b>Answers</b> to "Gerald" & `2bleats')]
        self.assertEqual(rows, self.rows())
        notice = int(self.query('SELECT noticeid FROM criersboard')[0]['noticeid'])
        # The same POST again: refused, 409, nothing changed.
        status, _, again = client.request(action, posted)
        self.assertEqual(409, status, text(again)[-800:])
        self.assertIn(EXPIRED, text(again))
        self.assertEqual(rows, self.rows())
        # A reply: the box closed until used; Barnaby's line at the new reply, which has the id the page opens at.
        body = self.see(client, me, BOARD)
        self.assertIn("<details class='rz-reply-box'>", body)
        body = self.press(client, body, 'reply', ('notice', str(notice)), text='Seen him by the well.')
        self.assertEqual([REPLIED], done(body))
        reply = main_of(body).one('li', 'rz-reply')
        self.assertEqual((ANSWER, REPLIED), (reply.attrs.get('id'), reply.one('p', 'rz-donenote').text()))
        self.assertEqual([('Farmboy ' + LOGIN, 'Seen him by the well.', [('Take Down', 'Take down your reply')])], notices(body)[0]['replies'])
        rows.append((me, notice, 'Seen him by the well.'))
        self.assertEqual(rows, self.rows())
        for n in range(3):
            body = self.see(client, me, BOARD)
            self.press(client, body, 'post', text=f'Notice {n}')
            rows.append((me, 0, f'Notice {n}'))
        self.assertEqual(rows, self.rows())
        # Twice at once: one pinned.
        self.query('DELETE FROM criersboard_pins')
        body = self.see(client, me, BOARD)
        action, fields = self.form(body, 'post')
        answers = self.together(client, (action, dict(fields, text='Twice at once')))
        self.assertEqual([200, 409], [status for status, _, _ in answers])
        rows.append((me, 0, 'Twice at once'))
        self.assertEqual(rows, self.rows())
        # A GET changes nothing.
        status, _, _ = self.opened(client, me, BOARD + '&op=post')
        self.assertEqual(403, status)
        self.assertEqual(rows, self.rows())
        # The bio page: the player's notices at its foot, to read. It is a paper since maintenance task 98, as it was from the feed since task 97, so what led into the game
        # from there, Take Down and the way to all of them, is pressed on the board and opened at its own address.
        body = self.see(client, me, BOARD)
        _, body = self.page(client, self.link(body, r'bio\.php\?char=' + str(me)))
        words = text(body)
        self.assertIn("Notices on the Crier's Board", words)
        self.assertIn('Following 0, Followers 0', words)
        self.assertNotRegex(body, r'>(?:Follow|Unfollow)</button>', 'none on your own')
        self.assertNotIn('rz-reply-box', body)
        self.assertEqual(5, len(notices(body)))
        self.assertEqual(set(), {b for n in notices(body) for b in n['buttons']})
        self.assertNotIn('module=criersboard', body[body.index('<main'):body.index('</main>')])
        body = self.see(client, me, BOARD + f'&op=notices&id={me}')
        self.assertEqual(f'Notices Pinned by Farmboy {LOGIN}', title(body))
        self.assertEqual(('Your Page', f'bio.php?char={me}'), wayout(body))
        self.assertEqual([], menu(body))
        self.assertIn(CREDIT, text(body))
        self.assertEqual([[]] * 5, [n['buttons'] for n in notices(body)], 'to read')
        self.assertEqual([[]], [r[2] for n in notices(body) for r in n['replies']])
        # Below the level: the board reads, and says from which level in the box's place; no box and no Reply.
        self.query('UPDATE accounts SET level=4 WHERE acctid=?', [me])
        body = self.see(client, me, BOARD)
        self.assertIn('You can pin a notice from level 5, or with a dragon kill.', text(body))
        self.assertNotIn("name='text'", body)
        self.assertNotIn('rz-reply-box', body)
        self.assertIn('Notice 2', text(body))
        # Leaving: straight to the village, with Barnaby's line over the map, once; no page of its own.
        body = self.see(client, me, BOARD)
        status, headers, _ = client.request(self.link(body, r'module=criersboard&amp;op=leave'))
        self.assertIn(status, (302, 303))
        self.assertEqual('village.php', headers.get('Location'))
        _, body = self.page(client, 'village.php')
        self.assertIn(LEFT, text(body))
        self.assertIn('class="rz-parting"', body)
        self.assertNotIn(LEFT, text(self.see(client, me, 'village.php')))

    def test_each_tab_with_none_one_and_twenty_six_notices(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        empty = {'everyone': QUIET, 'following': QUIET, 'replies': UNANSWERED, 'yours': UNPINNED}
        for name in TABS:
            for count in (0, 1, 26):
                with self.subTest((name, count)):
                    self.clear()
                    self.follow(me, them)
                    for n in range(count):
                        author = me if name in ('yours', 'replies') else them
                        nid = self.notice(author, f'{name} notice {n}', ago=(count - n) * 600)
                        if name == 'replies':
                            self.notice(them, f'answer {n}', nid, ago=(count - n) * 60)
                    body = self.see(client, me, tab(name))
                    self.assertEqual([f'{name} notice {n}' for n in reversed(range(count))][:25], words_of(body))
                    self.assertEqual([flag for _, _, flag in tabs(body)], [t == name for t in TABS])
                    self.assertIsNotNone(main_of(body).one('form', 'rz-pin'))
                    self.assertIn('Players You Blocked', text(body))
                    self.assertIn(CREDIT, text(body))
                    self.assertEqual(name == 'everyone', 'A tall oak board' in text(body), 'the story is Everyone\'s')
                    self.assertEqual(count == 0, empty[name] in text(body))
                    self.assertEqual([('Older', tab(name, 2))] if count == 26 else [], pager(body))
                    self.assertNotIn('rz-pager-off', body, 'nothing greyed')
                    if count == 26:
                        body = self.see(client, me, tab(name, 2))
                        self.assertEqual([f'{name} notice 0'], words_of(body))
                        self.assertEqual([('Newer', tab(name))], pager(body))
        # Following nobody: Barnaby's words, and no players' list.
        self.clear()
        body = self.see(client, me, tab('following'))
        self.assertIn(NOBODY, text(body))
        self.assertNotIn('Players You Follow', text(body))

    def test_a_reply_on_the_second_page_of_each_tab_opens_there(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        for name in TABS:
            with self.subTest(name):
                self.clear()
                self.follow(me, them)
                oldest = self.two_pages(name, me, them)[0]
                body = self.see(client, me, tab(name, 2))
                self.assertEqual(['Notice 0'], words_of(body))
                actions = {html.unescape(a) for a in re.findall(r"<form action='([^']*op=reply[^']*)'", body)}
                self.assertEqual({BOARD + '&op=reply#' + ANSWER}, actions, 'the same for every notice, and naming none')
                body = self.press(client, body, 'reply', ('notice', str(oldest)), text='On page two.')
                self.assertEqual(['Notice 0'], words_of(body), 'the page the notice stands on')
                # A reply comes back to Everyone, opened at the reply; one from the player's own two tabs, to its tab.
                back = name if name in ('replies', 'yours') else 'everyone'
                self.assertEqual([flag for _, _, flag in tabs(body)], [t == back for t in TABS])
                new = main_of(body).find('li', 'rz-reply')[-1]
                self.assertEqual((ANSWER, REPLIED, 'On page two.'), (new.attrs.get('id'), new.one('p', 'rz-donenote').text(), new.one('div', 'rz-reply-text').text()))
                self.assertEqual([('Newer', tab(back))], pager(body))

    def test_a_reply_comes_back_to_everyone_opened_at_the_reply(self):
        """From Everyone and from Following, pinned or refused: the same form, the same answer, and the game keeps the same of it."""
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        for what, sent, status in (('pinned', 'Heard you.', 200), ('refused', 'y' * 281, 400)):
            for page in (1, 2):
                with self.subTest(what, page=page):
                    answered = {}
                    for name in ('everyone', 'following'):
                        self.clear()
                        # The same numbers both times: the pages are compared whole.
                        self.query('ALTER TABLE criersboard AUTO_INCREMENT=1')
                        self.follow(me, them)
                        ids = self.two_pages('everyone', me, them)
                        target = ids[-1] if page == 1 else ids[0]
                        body = self.see(client, me, tab(name, page))
                        action, fields = self.form(body, 'reply', ('notice', str(target)))
                        self.assertEqual({'csrf_token', 'action_token', 'notice'}, set(fields) - {'page'}, name)
                        found, _, out = client.request(action, {**fields, 'text': sent})
                        self.assertEqual((status, [True, False, False, False]), (found, [flag for _, _, flag in tabs(out)]))
                        if what == 'pinned':
                            new = main_of(out).one('li', 'rz-reply')
                            self.assertEqual((ANSWER, REPLIED, sent), (new.attrs.get('id'), new.one('p', 'rz-donenote').text(), new.one('div', 'rz-reply-text').text()))
                        else:
                            self.assertEqual(sent, self.textarea(out, f'criersboard-reply-everyone-{target}'))
                            self.assertEqual('Your reply was not pinned: it is longer than 280 characters. Nothing was changed.', self.why(out))
                        kept, links = self.kept(me)
                        self.assertEqual([True, False, False, False], [flag for _, _, flag in tabs(kept)])
                        for part in (kept, links, *re.findall(r'<main.*?</main>', out, re.S)):
                            self.assertNotIn('Players You Follow', part)
                        answered[name] = [self.same(part) for part in (kept, links, ''.join(re.findall(r'<main.*?</main>', out, re.S)))]
                    self.assertEqual(answered['everyone'], answered['following'])

    def test_follow_is_the_press_and_says_which_privately(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        name = 'Farmboy ' + OTHER
        client, _ = self.signed_in()
        me = self.acctid
        self.two_pages('everyone', me, them)
        for page in (1, 2):
            with self.subTest(page=page):
                self.query('DELETE FROM criersboard_follows')
                body = self.see(client, me, tab('everyone', page))
                self.assertEqual([('Reply', f'Reply to {name}'), ('Follow', f'Follow {name}'), ('Report', f'Report the notice by {name}')], notices(body)[0]['buttons'])
                first = self.form(body, 'follow')[1]
                self.assertEqual(({'csrf_token', 'action_token', 'id', 'from'} | ({'page'} if page == 2 else set()), 'everyone'), (set(first), first['from']))
                body = self.press(client, body, 'follow')
                line = main_of(body).one('div', 'rz-boardline')
                self.assertEqual((f'You now follow {name}.', None), (line.one('span').text(), line.one('button')))
                self.assertEqual([(me, them)], self.follows())
                self.assertEqual(words_of(body)[0], 'Notice 25' if page == 1 else 'Notice 0', 'the page the button was on')
                # Followed: the button is the same, and its fields and address; the line offers Unfollow.
                again = self.form(body, 'follow')
                self.assertEqual((BOARD + '&op=follow', {k: v for k, v in first.items() if k != 'action_token'}), (again[0], {k: v for k, v in again[1].items() if k != 'action_token'}))
                body = self.press(client, body, 'follow')
                line = main_of(body).one('div', 'rz-boardline')
                self.assertEqual((f'You already follow {name}.', 'Unfollow'), (line.one('span').text(), line.one('button').text()))
                self.assertEqual([(me, them)], self.follows())
                body = self.press(client, body, 'unfollow')
                self.assertEqual(f'You no longer follow {name}.', main_of(body).one('div', 'rz-boardline').one('span').text())
                self.assertEqual([], self.follows())
                self.assertEqual(words_of(body)[0], 'Notice 25' if page == 1 else 'Notice 0')
                self.assertNotIn('You no longer follow', self.kept(me)[0])
        # Following: no Follow on the notices; the list under them has Unfollow.
        self.follow(me, them)
        body = self.see(client, me, tab('following'))
        self.assertNotIn('>Follow</button>', body)
        rows_ = clans.rows(body)
        self.assertEqual([(name, [('Unfollow', f'Unfollow {name}')])], [(r['name'], r['buttons']) for r in rows_])
        self.assertRegex(rows_[0]['link'], r'\Arunmodule\.php\?module=criersboard&op=bio&to=b[0-9a-f]{16}\Z')
        self.assertIn('Players You Follow', text(body))
        # Twice at once: one follow.
        self.query('DELETE FROM criersboard_follows')
        body = self.see(client, me, BOARD)
        answers = self.together(client, self.form(body, 'follow'))
        self.assertEqual([200, 409], [status for status, _, _ in answers])
        self.assertEqual([(me, them)], self.follows())

    def test_follows_the_following_tab_and_new_replies(self):
        other, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        name = 'Farmboy ' + OTHER
        notice = self.notice(them, 'Heard by those who listen')
        body = self.see(client, me, tab('following'))
        self.assertIn(NOBODY, text(body))
        # Their bio page has the board's counts, and the board's own Follow no more than from the feed (maintenance task 98).
        body = self.see(client, me, f'bio.php?char={them}')
        self.assertIn('Following 0, Followers 0', text(body))
        self.assertNotIn(BOARD.replace('&', '&amp;') + '&amp;op=follow', body)
        # From their notices page: Follow, which ends there and says so.
        body = self.see(client, me, BOARD + f'&op=notices&id={them}')
        action, fields = self.form(body, 'follow', ('id', str(them)))
        _, body = self.page(client, action, data=fields)
        words = text(body)
        self.assertIn(f'You now follow {name}.', words)
        self.assertEqual(f'Notices Pinned by {name}', title(body))
        self.assertEqual(('Their Page', f'bio.php?char={them}'), wayout(body))
        self.assertEqual([], menu(body))
        self.assertEqual([('Report', f'Report the notice by {name}')], notices(body)[0]['buttons'], 'to read, with Report')
        self.assertEqual([(me, them)], self.follows())
        page, links = self.kept(me)
        self.assertNotIn('You now follow', page)
        self.assertNotRegex(page, r'>(?:Follow|Unfollow)</button>')
        for where in (page, links.replace('op=follow"', '').replace('op=unfollow"', '')):
            self.assertNotRegex(where, r'(?i)op(?:=|%3D)(?:un)?follow\b', 'nor the address it was opened with')
        self.assertIn('op=follow"', links)
        self.assertIn('op=unfollow"', links)
        # The same POST again: refused, 409, nothing changed.
        status, _, again = client.request(action, fields)
        self.assertEqual(409, status)
        self.assertIn(EXPIRED, text(again))
        self.assertEqual([(me, them)], self.follows())
        # Refused in plain words, nothing changed: yourself, one not there, and an id that is no whole number.
        for sent, expected, said in ((str(me), 409, 'You cannot follow yourself. Nothing was changed.'),
                                     (str(them + 100000), 404, 'There is no such player on the board. Nothing was changed.'),
                                     ('1 OR 1=1', 400, 'That request cannot be read. Nothing was changed.')):
            body = self.see(client, me, BOARD + f'&op=notices&id={them}')
            out = self.press(client, body, 'unfollow', ('id', str(them)), expected=expected, id=sent)
            self.assertIn(said, text(out))
            self.assertEqual([(me, them)], self.follows())
        # The Following tab: the notice, a Reply box, Players You Follow. What the game keeps of it names nobody.
        body = self.see(client, me, tab('following'))
        words = text(body)
        self.assertIn('Heard by those who listen', words)
        self.assertIn('Players You Follow', words)
        self.assertIn(scene_address('board'), body)
        self.keys(body)
        page, links = self.kept(me)
        for told in (OTHER, 'Heard by those who listen', 'Unfollow', 'rz-secret-->'):
            self.assertNotIn(told, page)
        # No player's page is among them, the player's own neither: it is a paper, which nothing allows (maintenance task 98).
        self.assertEqual([], re.findall(r'bio\.php[^"]*', links))
        self.assertNotIn('id=', links)
        # A reply comes back to Everyone, opened at the reply; a foreign value in the field that names a tab is ignored.
        self.assertNotIn('from', self.form(body, 'reply', ('notice', str(notice)))[1])
        body = self.press(client, body, 'reply', ('notice', str(notice)), text='Heard you.')
        words = text(body)
        self.assertIn(REPLIED, words)
        self.assertEqual(('Everyone', True), (tabs(body)[0][0], tabs(body)[0][2]))
        self.assertNotIn('Players You Follow', words)
        self.assertIn('Heard you.', words)
        action, fields = self.form(body, 'reply', ('notice', str(notice)))
        status, headers, body = client.request(action, dict(fields, text='Heard you twice.', **{'from': 'https://evil.example/following'}))
        self.assertEqual((200, None), (status, headers.get('Location')))
        self.assertNotIn('evil.example', body)
        self.assertEqual(('Everyone', True), (tabs(body)[0][0], tabs(body)[0][2]))
        self.assertNotIn('Players You Follow', text(body))
        # A name there leads to the bio page, by an address that names nobody.
        body = self.see(client, me, tab('following'))
        there = self.link(body, r'op=bio')
        self.assertRegex(there, r'\Arunmodule\.php\?module=criersboard&op=bio&to=b[0-9a-f]{16}\Z')
        status, headers, _ = client.request(there)
        # At the address a name on the board has; its way back is the game, the tab that was left.
        left = self.query('SELECT allowednavs,restorepage FROM accounts WHERE acctid=?', [me])
        self.assertEqual('bio.php?char=' + str(them), headers.get('Location'), status)
        _, bio = self.page(client, headers['Location'])
        self.assertIn('Following 0, Followers 1', text(bio))
        self.assertEqual(left, self.query('SELECT allowednavs,restorepage FROM accounts WHERE acctid=?', [me]))
        # The other player: told of the replies on the tab until it is opened, and never of the follow.
        _, body = self.page(other, 'village.php')
        self.assertNotIn(LOGIN, text(body))
        body = self.see(other, them, BOARD)
        self.assertEqual(2, badge(body))
        body = self.see(other, them, tab('replies'))
        words = text(body)
        self.assertIsNone(badge(body))
        self.assertIn('Heard by those who listen', words)
        self.assertIn('Heard you', words)
        self.keys(body)
        self.assertEqual('replies', self.form(body, 'reply', ('notice', str(notice)))[1]['from'])
        body = self.press(other, body, 'reply', ('notice', str(notice)), text='Good.')
        self.assertEqual(('Replies', True), (tabs(body)[2][0], tabs(body)[2][2]))
        body = self.see(other, them, BOARD)
        self.assertIsNone(badge(body))
        body = self.see(other, them, tab('following'))
        self.assertIn(NOBODY, text(body))
        self.assertEqual([], self.query('SELECT messageid FROM mail WHERE msgto IN (?,?)', [me, them]), 'no game mail')
        # Unfollow from Players You Follow: back on the Following tab, and it says so.
        body = self.see(client, me, tab('following'))
        action, fields = self.form(body, 'unfollow', ('id', str(them)))
        self.assertEqual('following', fields['from'])
        _, body = self.page(client, action, data=fields)
        words = text(body)
        self.assertIn(f'You no longer follow {name}.', words)
        self.assertIn(NOBODY, words)
        self.assertEqual([], self.follows())
        self.assertNotIn(OTHER, self.kept(me)[0])

    def test_the_count_of_new_replies(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        _, _ = self.signed_in(THIRD)
        third = self.acctid
        _, _ = self.signed_in('CriersBoardHttpFourth')
        fourth = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        mine = self.notice(me, 'My notice')
        # The player's own reply, a locked player's and a blocked one's are not counted.
        self.notice(them, 'One', mine, ago=900)
        self.notice(me, 'My own', mine, ago=800)
        self.notice(third, 'A locked one', mine, ago=700)
        self.notice(fourth, 'A blocked one', mine, ago=600)
        self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [third])
        self.block(me, fourth)
        body = self.see(client, me, BOARD)
        self.assertEqual(1, badge(body))
        nav = main_of(body).one('nav', 'rz-boardtabs')
        self.assertEqual(', 1 new', nav.one('span', 'rz-sr').text())
        self.assertNotIn('rz-badge', self.kept(me)[0], 'the count is the player\'s alone')
        body = self.see(client, me, tab('replies'))
        self.assertIsNone(badge(body))
        for name in TABS:
            self.assertIsNone(badge(self.see(client, me, tab(name))), name)
        self.notice(them, 'Two', mine, ago=500)
        self.notice(them, 'Three', mine, ago=400)
        self.assertEqual(2, badge(self.see(client, me, BOARD)))
        # A refused press changes nothing, what is new among it: not from the first page of Replies either.
        body = self.see(client, me, tab('replies'))
        self.notice(them, 'Four', mine, ago=10)
        seen = self.query("SELECT value FROM module_userprefs WHERE modulename='criersboard' AND setting='repliesseen' AND userid=?", [me])
        self.press(client, body, 'reply', ('notice', str(mine)), expected=400, text='x' * 281)
        self.assertEqual(seen, self.query("SELECT value FROM module_userprefs WHERE modulename='criersboard' AND setting='repliesseen' AND userid=?", [me]))
        self.assertIsNone(badge(self.see(client, me, tab('replies'))))
        # The second page of Replies does not clear it.
        for n in range(25):
            self.notice(them, f'Answer {n}', self.notice(me, f'Question {n}', ago=100), ago=50)
        self.assertIsNotNone(badge(self.see(client, me, tab('replies', 2))))
        self.assertIsNone(badge(self.see(client, me, tab('replies'))))

    # Refusals -------------------------------------------------------------------------------------------------------

    def test_a_refused_notice_keeps_what_was_typed_under_its_box(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        refused = (('x' * 281, 'it is longer than 280 characters'), ('`2`@ ', 'it is empty'), ('a\tb', 'it cannot hold line breaks or control characters'))
        for name, page in (('everyone', 1), ('everyone', 2), ('following', 2), ('replies', 2), ('yours', 1), ('yours', 2)):
            with self.subTest((name, page)):
                self.clear()
                self.follow(me, them)
                self.two_pages(name, me, them)
                for typed, why in refused:
                    body = self.see(client, me, tab(name, page))
                    shown = words_of(body)
                    before = self.everything()
                    out = self.press(client, body, 'post', expected=400, text=typed)
                    self.assertEqual(typed, self.textarea(out, 'criersboard-notice'))
                    self.assertEqual(f'Your notice was not pinned: {why}. Nothing was changed.', self.why(out))
                    self.assertEqual(shown, words_of(out), 'the same page')
                    self.assertEqual([flag for _, _, flag in tabs(out)], [t == name for t in TABS])
                    self.assertEqual(before, self.everything())
                    self.assertIn(' aria-invalid=\'true\'', re.search(r"<textarea id='criersboard-notice'[^>]*>", out).group(0))
        # The form's address ends in the id only an answered page has.
        body = self.see(client, me, BOARD)
        self.assertIn(f"<form action='runmodule.php?module=criersboard&amp;op=post#{ANSWER}' method='POST' class='rz-pin'>", body)
        self.assertNotIn(f"id='{ANSWER}'", body)
        out = self.press(client, body, 'post', expected=400, text=b'bad \xff')
        self.assertEqual('Your notice was not pinned: it is not valid text. Nothing was changed.', self.why(out))
        # A line break becomes a space before anything is counted.
        self.clear()
        for typed, pinned in (('one\r\ntwo\rthree\nfour', 'one two three four'), ('a' * 140 + '\r\n' + 'b' * 139, 'a' * 140 + ' ' + 'b' * 139), ('c' * 280 + '\r\n', 'c' * 280)):
            body = self.see(client, me, BOARD)
            self.press(client, body, 'post', text=typed)
            self.assertEqual(pinned, self.rows()[-1][2])
        # The 281st letter, a line break counted as one.
        body = self.see(client, me, BOARD)
        self.query('DELETE FROM criersboard_pins')
        out = self.press(client, body, 'post', expected=400, text='d' * 140 + '\n' + 'e' * 140)
        self.assertEqual('d' * 140 + '\n' + 'e' * 140, self.textarea(out, 'criersboard-notice'))
        # Below the level since the page: today's small page, with what was typed to copy.
        body = self.see(client, me, BOARD)
        self.query('UPDATE accounts SET level=4 WHERE acctid=?', [me])
        before = self.everything()
        out = self.press(client, body, 'post', expected=403, text='Too young')
        self.assertIn('Your notice, not pinned:', text(out))
        self.assertIn('Too young', re.search(r'<textarea id="rz-kept-0"[^>]*>(.*?)</textarea>', out, re.S).group(1))
        self.assertEqual(before, self.everything())

    def test_the_limit_keeps_retry_after_and_barnaby_and_the_box(self):
        client, _ = self.signed_in()
        me = self.acctid
        kept = self.query("SELECT value FROM module_settings WHERE modulename='criersboard' AND setting='postlimit'")
        self.query("UPDATE module_settings SET value='1' WHERE modulename='criersboard' AND setting='postlimit'")
        try:
            body = self.see(client, me, BOARD)
            body = self.press(client, body, 'post', text='The first')
            before = self.everything()
            action, fields = self.form(body, 'post')
            status, headers, out = client.request(action, dict(fields, text='One too many <i>notes</i>'))
            self.assertEqual(429, status, text(out)[-800:])
            self.assertIn(int(headers['Retry-After']), range(1, 601))
            why = self.why(out)
            self.assertIn(BREATHE, why)
            self.assertRegex(why, r'Your notice was not pinned: you can pin 1 notice or reply in 10 minutes\. Try again in .+ Nothing was changed\.')
            self.assertEqual('One too many <i>notes</i>', self.textarea(out, 'criersboard-notice'))
            self.assertNotIn('<i>notes', out)
            self.assertEqual(before, self.everything())
            # A reply counts the same, and its box is open with what was typed.
            notice = int(self.query('SELECT noticeid FROM criersboard')[0]['noticeid'])
            body = self.see(client, me, BOARD)
            before = self.everything()
            out = self.press(client, body, 'reply', ('notice', str(notice)), expected=429, text='And a reply')
            self.assertEqual('And a reply', self.textarea(out, f'criersboard-reply-everyone-{notice}'))
            self.assertIn(BREATHE, self.why(out))
            self.assertEqual(before, self.everything())
        finally:
            self.query("UPDATE module_settings SET value=? WHERE modulename='criersboard' AND setting='postlimit'", [kept[0]['value']])

    def test_a_refused_reply_keeps_what_was_typed_or_today_s_page(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        for name, page in (('everyone', 1), ('everyone', 2), ('following', 1), ('following', 2), ('replies', 2), ('yours', 2)):
            with self.subTest((name, page)):
                self.clear()
                self.follow(me, them)
                ids = self.two_pages(name, me, them)
                target = ids[0] if page == 2 else ids[-1]
                body = self.see(client, me, tab(name, page))
                before = self.everything()
                out = self.press(client, body, 'reply', ('notice', str(target)), expected=400, text='y' * 281)
                box = f"criersboard-reply-{name if name in ('replies', 'yours') else 'everyone'}-{target}"
                self.assertEqual('y' * 281, self.textarea(out, box))
                self.assertEqual('Your reply was not pinned: it is longer than 280 characters. Nothing was changed.', self.why(out))
                opened = [d for d in main_of(out).find('details', 'rz-reply-box') if 'open' in d.attrs]
                self.assertEqual(1, len(opened), 'only the refused box is open')
                self.assertIsNotNone(opened[0].one('textarea', id=box))
                self.assertEqual(words_of(body), words_of(out), 'the same page')
                self.assertEqual(before, self.everything())
        # At 50 there is no Reply, and a line says why; a form from before is today's page.
        self.clear()
        notice = self.notice(me, 'Busy')
        for n in range(49):
            self.notice(them, f'Reply {n}', notice, ago=1000 - n)
        body = self.see(client, me, BOARD)
        self.assertEqual([('Reply', 'Reply to your notice'), ('Take Down', 'Take down your notice')], notices(body)[0]['buttons'])
        self.notice(them, 'The fiftieth', notice, ago=10)
        before = self.everything()
        out = self.press(client, body, 'reply', ('notice', str(notice)), expected=409, text='Fifty one')
        self.assertIn('Your reply was not pinned: that notice has no room for more replies. Nothing was changed.', text(out))
        self.assertNotIn('50', re.sub(r'c=\d+-\d{6}', '', ''.join(re.findall(r'<main.*?</main>', out, re.S))))
        self.assertIn('Fifty one', re.search(r'<textarea id="rz-kept-0"[^>]*>(.*?)</textarea>', out, re.S).group(1))
        self.assertEqual(before, self.everything())
        body = self.see(client, me, BOARD)
        self.assertNotIn('rz-reply-box', body)
        self.assertEqual(FULL, main_of(body).one('p', 'rz-full').text())
        self.assertEqual([('Take Down', 'Take down your notice')], notices(body)[0]['buttons'])
        # The notice gone, a reply to a reply, and a refused reply where the notice can no longer be seen.
        self.clear()
        notice = self.notice(them, 'Soon gone')
        reply = self.notice(me, 'A reply', notice)
        body = self.see(client, me, BOARD)
        for sent, status, said in ((dict(notice=str(reply)), 409, 'you can reply to a notice, not to a reply'), (dict(notice=str(notice + 900)), 404, 'that notice is not on the board'),
                                   (dict(notice='0'), 400, 'That request cannot be read')):
            body = self.see(client, me, BOARD)
            before = self.everything()
            out = self.press(client, body, 'reply', ('notice', str(notice)), expected=status, text='Hello', **sent)
            self.assertIn(said, text(out))
            self.assertIn('Hello', re.search(r'<textarea id="rz-kept-0"[^>]*>(.*?)</textarea>', out, re.S).group(1))
            self.assertEqual(before, self.everything())
        body = self.see(client, me, BOARD)
        self.query('UPDATE criersboard SET removed=99 WHERE noticeid=?', [notice])
        out = self.press(client, body, 'reply', ('notice', str(notice)), expected=400, text='z' * 281)
        self.assertIn('z' * 281, re.search(r'<textarea id="rz-kept-0"[^>]*>(.*?)</textarea>', out, re.S).group(1), 'the box cannot stand')
        self.assertNotIn(ANSWER, out.replace('rz-kept', ''))

    # Taking down ----------------------------------------------------------------------------------------------------

    def test_take_down_asks_first_with_what_goes_with_it(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        cases = ((0, 0, []), (1, 0, ['1 reply by others goes with it.']), (2, 0, ['2 replies by others go with it.']),
                 (0, 1, ['1 reply of yours goes with it.']), (0, 2, ['2 replies of yours go with it.']), (2, 1, ['2 replies by others and 1 reply of yours go with it.']))
        for others, own, lines in cases:
            with self.subTest((others, own)):
                self.clear()
                mine = self.notice(me, 'Mine to `2take down')
                for n in range(others):
                    self.notice(them, f'Theirs {n}', mine, ago=100 - n)
                for n in range(own):
                    self.notice(me, f'Own {n}', mine, ago=50 - n)
                body = self.see(client, me, tab('yours'))
                before = self.everything()
                out = self.press(client, body, 'delete', ('id', str(mine)))
                head, thing, said, button, (action, fields), cancel = self.question(out)
                self.assertEqual(('Take Down Your Notice?', 'Mine to take down', lines, 'Take It Down', tab('yours')), (head, thing, said, button, cancel))
                self.assertEqual(("The Crier's Board", ('The Board', tab('yours')), []), (title(out), wayout(out), menu(out)))
                self.assertEqual(before, self.everything(), 'the question changes nothing')
                _, out = self.page(client, action, data=fields)
                self.assertEqual([TAKEN], done(out))
                self.assertEqual(('Yours', True), (tabs(out)[3][0], tabs(out)[3][2]))
                self.assertEqual([], self.rows())
                status, _, again = client.request(action, fields)
                self.assertEqual((409, True), (status, EXPIRED in text(again)), 'the answer sent again')
        # A reply: no line about what goes; from Replies, back on Replies.
        self.clear()
        mine = self.notice(me, 'Asked')
        self.notice(them, 'Answered', mine)
        reply = self.notice(me, 'My answer back', mine)
        body = self.see(client, me, tab('replies'))
        out = self.press(client, body, 'delete', ('id', str(reply)))
        head, thing, said, _, (action, fields), cancel = self.question(out)
        self.assertEqual(('Take Down Your Reply?', 'My answer back', [], tab('replies')), (head, thing, said, cancel))
        _, out = self.page(client, action, data=fields)
        self.assertEqual(('Replies', True), (tabs(out)[2][0], tabs(out)[2][2]))
        self.assertEqual(['Asked', 'Answered'], [r[2] for r in self.rows()])
        # One that is reported leaves its copy in the audit; one that staff removed shows their line, not its words.
        self.query("INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (?,?,'Rude',NOW(),0)", [mine, them])
        body = self.see(client, me, BOARD)
        _, _, _, _, answered, _ = self.question(self.press(client, body, 'delete', ('id', str(mine))))
        self.page(client, answered[0], data=answered[1])
        self.assertEqual([(str(mine), str(me), '0', 'Asked', '1', '0')], [tuple(map(str, (r['item'], r['author'], r['parent'], r['notice'], r['reports'], r['moderator'])))
                                                                        for r in self.query('SELECT * FROM criersboard_audit WHERE item=?', [mine])])
        self.assertEqual([], self.stored('criersboard_reports'))
        self.clear()
        removed = self.notice(me, 'Staff did not like it', removed=99)
        body = self.see(client, me, tab('yours'))
        self.assertIn('This notice was removed by staff.', text(body))
        out = self.press(client, body, 'delete', ('id', str(removed)))
        self.assertEqual('This notice was removed by staff.', self.question(out)[1])
        self.assertNotIn('Staff did not like it', out)
        _, _, _, _, answered, _ = self.question(out)
        self.page(client, answered[0], data=answered[1])
        self.assertEqual([], self.rows())
        # Twice at once; by GET; another answer; somebody else's; not there; an answer's token is for its own row.
        self.clear()
        first, second = self.notice(me, 'First'), self.notice(me, 'Second')
        theirs = self.notice(them, 'Theirs')

        def asked_for(item):
            """The question's answer, for `item`, from the board; nothing has changed by the page it is on."""
            body = self.see(client, me, BOARD)
            return self.question(self.press(client, body, 'delete', ('id', str(item))))[4]

        asked_for(first)
        before = self.everything()
        status, _, _ = self.opened(client, me, BOARD + '&op=delete')
        self.assertEqual(403, status, 'by GET')
        self.assertEqual(before, self.everything())
        answered = asked_for(first)
        before = self.everything()
        out = self.opened(client, me, answered[0], dict(answered[1], id=str(second)))
        self.assertEqual(409, out[0], 'asked about the first, answered with the second')
        self.assertEqual(before, self.everything())
        answered = asked_for(first)
        before = self.everything()
        out = self.opened(client, me, answered[0], dict(answered[1], confirmed='2'))
        self.assertEqual(400, out[0])
        self.assertEqual(before, self.everything())
        for sent, status, said in ((theirs, 403, 'That was not deleted: it is not yours. Nothing was changed.'), (theirs + 900, 404, 'That was not deleted: it is not on the board. Nothing was changed.')):
            body = self.see(client, me, BOARD)
            before = self.everything()
            out = self.press(client, body, 'delete', ('id', str(first)), expected=status, id=str(sent))
            self.assertIn(said, text(out))
            self.assertEqual(before, self.everything())
        _, _, _, _, answered, _ = self.question(self.press(client, self.see(client, me, BOARD), 'delete', ('id', str(first))))
        answers = self.together(client, answered)
        self.assertEqual([200, 409], [status for status, _, _ in answers])
        self.assertEqual(['Second', 'Theirs'], [r[2] for r in self.rows()])
        # From the second page of Everyone, back to it.
        self.clear()
        ids = self.two_pages('yours', me, them)
        body = self.see(client, me, tab('everyone', 2))
        out = self.press(client, body, 'delete', ('id', str(ids[0])))
        self.assertEqual(tab('everyone', 2), self.question(out)[5])
        # The bio page has the notices to read, and no Take Down since it is a paper (maintenance task 98); from Yours it ends there.
        body = self.see(client, me, f'bio.php?char={me}')
        self.assertIn("Notices on the Crier's Board", text(body))
        self.assertEqual(set(), {b for n in notices(body) for b in n['buttons']})
        body = self.see(client, me, tab('yours'))
        out = self.press(client, body, 'delete', ('id', str(ids[-1])))
        _, _, _, _, answered, cancel = self.question(out)
        self.assertEqual(tab('yours'), cancel)
        self.page(client, answered[0], data=answered[1])
        self.assertNotIn(ids[-1], [int(row['noticeid']) for row in self.query('SELECT noticeid FROM criersboard')])

    def test_the_question_shows_the_notices_letters_and_counts_the_replies_the_player_sees(self):
        """Maintenance task 89: the words as the list shows them, letter for letter, a backtick that is no color's among them (until then
        it and the letter after it were gone), and of the replies the ones that stand under the notice."""
        hidden = []
        for login in ('CrierLocked', 'CrierBlocks', 'CrierBlocked', OTHER):
            self.signed_in(login)
            hidden.append(self.acctid)
        locked, blocks, blocked, them = hidden
        client, _ = self.signed_in()
        me = self.acctid
        written = {'It`s `zed`s `4hats': 'It`s `zed`s hats', '`4Red`0 and `awful, `ébène': 'Red and `awful, `ébène', 'a <i>b</i> &amp; "c" `': 'a <i>b</i> &amp; "c" `',
                   '`8 pence, 5`% off': '`8 pence, 5 off', '🐉`🐉': '🐉`🐉'}
        theirs = self.notice(them, 'Theirs', ago=99)
        items = [[self.notice(me, words, parent, ago=90 - n) for n, words in enumerate(written)] for parent in (0, theirs)]
        body = self.see(client, me, BOARD)
        self.assertEqual([*reversed(written.values()), 'Theirs'], words_of(body))
        self.assertEqual([*written.values()], [words for _, words, _ in notices(body)[-1]['replies']])
        for reply in (0, 1):
            for item, shown in zip(items[reply], written.values()):
                with self.subTest(shown, reply=reply):
                    self.assertEqual(shown, self.question(self.press(client, self.see(client, me, BOARD), 'delete', ('id', str(item))))[1])
        # Two that stand, and the ones that do not: of a locked player, of one on either side of a block, and one staff removed. The
        # player's own that staff removed stands in its place, and is counted.
        self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [locked])
        for own, count in ((0, '2 replies by others go with it.'), (1, '2 replies by others and 2 replies of yours go with it.')):
            with self.subTest(own=own):
                self.clear()
                self.block(blocks, me)
                self.block(me, blocked)
                mine = self.notice(me, 'Mine')
                for n, (who, removed) in enumerate(((them, 0), (locked, 0), (blocks, 0), (them, 77), (blocked, 0), (them, 0), *(((me, 0), (me, 78)) if own else ()))):
                    self.notice(who, f'Reply {n}', mine, ago=100 - n, removed=removed)
                body = self.see(client, me, tab('yours'))
                self.assertEqual(2 + 2 * own, len(notices(body)[0]['replies']))
                self.assertEqual([count], self.question(self.press(client, body, 'delete', ('id', str(mine))))[2])
        # None of them stands: nothing is said of them.
        self.clear()
        mine = self.notice(me, 'Mine')
        self.notice(locked, 'Locked', mine)
        self.notice(them, 'Gone', mine, removed=79)
        self.assertEqual([], self.question(self.press(client, self.see(client, me, tab('yours')), 'delete', ('id', str(mine))))[2])

    def test_take_down_from_following_says_nothing_of_it(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        client, _ = self.signed_in()
        me = self.acctid
        theirs = self.notice(them, 'Followed words', noticeid=501)
        self.notice(me, 'My reply there', theirs, noticeid=502)
        self.follow(me, them)
        asked = {}
        for name in ('following', 'everyone'):
            body = self.see(client, me, tab(name))
            action, fields = self.form(body, 'delete', ('id', '502'))
            self.assertEqual({'csrf_token', 'id'}, set(fields), name)
            _, out = self.page(client, action, data=fields)
            self.assertEqual(BOARD, self.question(out)[5], 'Cancel leads to Everyone')
            self.assertEqual(('The Board', BOARD), wayout(out))
            self.assertNotIn('following', html.unescape(''.join(re.findall(r'<main.*</main>', out, re.S))))
            asked[name] = [self.same(part) for part in self.kept(me)] + [self.same(''.join(re.findall(r'<main.*</main>', out, re.S)))]
        self.assertEqual(asked['everyone'], asked['following'])
        _, _, _, _, answered, _ = self.question(out)
        _, out = self.page(client, answered[0], data=answered[1])
        self.assertEqual(('Everyone', True), (tabs(out)[0][0], tabs(out)[0][2]))
        self.assertEqual([TAKEN], done(out))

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
            _, body = self.page(client, 'village.php') if follows else ({}, board)
            _, board = self.page(client, self.link(body, BOARD_AGAIN))
            self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [them])
            kept = self.kept(me)
            _, body = self.page(client, self.link(board, r'bio\.php\?char=' + str(them)))
            self.assertIn('Following 0, Followers ' + ('1' if follows else '0'), text(body))
            # The board's own buttons aren't there either way, and the page is a paper since maintenance task 98: what is kept is the board, as it was.
            self.assertNotIn('op=follow', body)
            self.assertNotIn('op=unfollow', body)
            self.assertEqual(kept, self.kept(me))
            # The board's foot, from its heading on.
            foot = body[body.index('Notices on the Crier'):body.index('</main>')]
            feet.append(re.sub(r'Followers \d+', 'Followers N', foot))
        self.assertEqual(feet[0], feet[1])

    def stored(self, table):
        return [tuple(row.values()) for row in self.query('SELECT * FROM ' + table + ' ORDER BY 1,2')]

    def everything(self):
        return {table: self.stored(table) for table in TABLES}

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
        kept = re.sub(r'(op=bio&(?:amp;)?to=)b[0-9a-f]{16}', r'\1B', kept)
        kept = re.sub(r'(name=[\'"](?:csrf_token|action_token)[\'"] value=[\'"])[^\'"]*', r'\1T', kept)
        return re.sub(r'Page gen: .*?</', '</', re.sub(r'\d+:\d\d(?::\d\d)?|\d+h ?\d+m(?: ?\d+s)?|\b\d+[sm]\b', 'TIME', kept), flags=re.S)

    def test_report_asks_first_and_keeps_nothing_of_where_it_was_made(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        name = 'Farmboy ' + OTHER
        client, _ = self.signed_in()
        me = self.acctid
        self.query('UPDATE accounts SET level=1 WHERE acctid=?', [me])
        notice = self.notice(them, 'Rude <script>alert(1)</script> & "loud"')
        reply = self.notice(them, 'A rude reply', notice)
        mine = self.notice(me, 'My own notice')
        self.follow(me, them)
        # Report on the Following tab: a POST that changes nothing and opens the page that asks.
        following = self.see(client, me, tab('following'))
        action, fields = self.form(following, 'report', ('id', str(notice)))
        self.assertEqual({'csrf_token', 'id'}, set(fields), 'the button carries no page it came from')
        before = self.everything()
        _, asked = self.page(client, action, data=fields)
        words = text(asked)
        self.assertEqual('Report a Notice', title(asked))
        self.assertEqual(('The Board', BOARD), wayout(asked))
        self.assertEqual([], menu(asked))
        self.assertNotIn(scene_address('board'), asked)
        quoted = main_of(asked).one('blockquote', 'rz-reported')
        self.assertEqual((name, 'Rude <script>alert(1)</script> & "loud"'), (quoted.one('div', 'rz-reported-name').text(), quoted.one('div', 'rz-reported-words').text()))
        self.assertNotIn('<script>alert', asked)
        for said in ('What is wrong with it?', 'You can leave this empty. 100 letters at most.',
                     'Staff read every report, and see who sent it. The player is not told, and the line stays on the board until staff decide.'):
            self.assertIn(said, words)
        send = main_of(asked).one('form', 'rz-report').one('button')
        self.assertEqual(('Report It', f'Report It: the notice by {name}', True), (send.text(), send.attrs['aria-label'], 'rz-button-primary' in send.classes))
        self.assertEqual(('Never mind', BOARD), (main_of(asked).one('a', 'rz-quietlink').text(), main_of(asked).one('a', 'rz-quietlink').attrs['href']))
        self.assertEqual(before, self.everything())
        self.assertEqual({'csrf_token', 'action_token', 'id', 'send'}, set(self.form(asked, 'report')[1]))
        self.assertIn("name='reason' maxlength='100'", asked)
        # What the game keeps of it, and the allowed links, are the same as for one made on Everyone: they tell staff
        # neither whom the player follows nor where they were, and no link names a row.
        from_following = [self.same(part) for part in self.kept(me)]
        board = self.see(client, me, BOARD)
        _, asked_there = self.page(client, action, data=self.form(board, 'report', ('id', str(notice)))[1])
        self.assertEqual(from_following, [self.same(part) for part in self.kept(me)])
        for told in (OTHER, 'Rude', 'Report It'):
            self.assertNotIn(told, self.kept(me)[0])
        self.assertIn(SECRET_NOTE, self.kept(me)[0])
        self.assertNotIn('id=', self.kept(me)[1])
        # Never mind: the board, nothing changed.
        before = self.everything()
        _, body = self.page(client, BOARD)
        self.assertEqual(('Everyone', True), (tabs(body)[0][0], tabs(body)[0][2]))
        self.assertEqual(before, self.everything())
        # A reason that is refused comes back in its box with why, at the reason.
        asked = self.see(client, me, BOARD)
        asked = self.press(client, asked, 'report', ('id', str(notice)))
        for reason, why in (('雪' * 101, 'the reason is longer than 100 characters'), ("one\ntwo", 'the reason cannot hold line breaks or control characters'),
                            (b'bad \xff', 'the reason is not valid text')):
            before = self.everything()
            out = self.press(client, asked, 'report', ('send', '1'), expected=400, reason=reason)
            self.assertEqual(f'Your report was not sent: {why}. Nothing was changed.', self.why(out))
            box = main_of(out).one('input', id='criersboard-reason')
            if not isinstance(reason, bytes):
                self.assertEqual(reason, box.attrs['value'])
            self.assertEqual('true', box.attrs['aria-invalid'])
            self.assertIn(f"action='runmodule.php?module=criersboard&amp;op=report#{ANSWER}'", out)
            self.assertEqual('Report a Notice', title(out))
            self.assertEqual(before, self.everything())
            asked = out
        # Sent, with a reason: on Everyone, said so, one report, and the row says Reported in place of the button.
        before = self.everything()
        sent = dict(self.form(asked, 'report', ('send', '1'))[1], reason='  It <b>is</b> rude & `4loud ')
        _, body = self.page(client, action, data=sent)
        self.assertEqual(['Reported. Staff will look at it.'], done(body))
        self.assertEqual(('Everyone', True), (tabs(body)[0][0], tabs(body)[0][2]))
        self.assertEqual([(str(notice), str(me), 'It <b>is</b> rude & `4loud', '0')], [tuple(map(str, row[:3] + row[4:])) for row in self.stored('criersboard_reports')])
        self.assertEqual(before['criersboard'], self.stored('criersboard'), 'a report alone hides nothing')
        self.assertEqual(1, body.count(">Reported</span>"))
        self.assertEqual(1, body.count(">Report</button>"), 'the reply can still be')
        self.assertEqual([], self.query('SELECT messageid FROM mail WHERE msgto IN (?,?)', [me, them]), 'no game mail')
        # A reply's page says so.
        body = self.see(client, me, BOARD)
        out = self.press(client, body, 'report', ('id', str(reply)))
        self.assertEqual('Report a Reply', title(out))
        # Refused, each changing nothing: replayed; without the form token; by its address alone; and the rules.
        after = self.everything()
        status, _, body = client.request(action, sent)
        self.assertEqual(409, status, text(body)[-500:])
        self.assertIn(EXPIRED, text(body))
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
        self.assertEqual(after, self.everything())
        # Removed since the page was opened: 404, with the reason typed to copy. And a 21st open report: 409.
        token = self.asked_token(client, me, reply)
        self.query('UPDATE criersboard SET removed=99 WHERE noticeid=?', [reply])
        status, _, body = self.opened(client, me, action, dict(token, reason='Mine to keep'))
        self.assertEqual((404, True), (status, gone in text(body)))
        self.assertIn('Your reason, not sent:', text(body))
        self.assertRegex(body, r'<textarea id="rz-kept-0" readonly rows="4" cols="60">\nMine to keep</textarea>')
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
        # Players You Blocked, a quiet link at the board's foot; with none, it says so.
        _, body = self.page(client, 'village.php')
        _, board = self.page(client, self.link(body, BOARD_AGAIN))
        self.keys(board)
        self.assertNotIn('>Block</button>', board, 'on the notices page only')
        _, body = self.page(client, self.link(board, r'op=blocked'))
        self.assertIn('You have not blocked anyone.', text(body))
        self.assertEqual(('Players You Blocked', ('The Board', BOARD), []), (title(body), wayout(body), menu(body)))
        self.assertNotIn(scene_address('board'), body)
        nobody = [self.same(part) for part in self.kept(me)]
        # From their notices page (their bio has the board's buttons no more since it is a paper, maintenance task 98): Block, beside Unfollow. It ends on Blocked players and
        # says so; the follows went both ways.
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        _, bio = self.page(client, self.link(body, r'bio\.php\?char=' + str(them)))
        self.assertNotIn('op=block', bio)
        body = self.see(client, me, BOARD + f'&op=notices&id={them}')
        action, fields = self.form(body, 'block', ('id', str(them)))
        _, body = self.page(client, action, data=fields)
        words = text(body)
        self.assertIn(f"You blocked {name}. Neither of you sees the other's notices or replies.", words)
        self.assertEqual('Players You Blocked', title(body))
        self.assertEqual([(name, [('Unblock', f'Unblock {name}')], None)], [(r['name'], r['buttons'], r['link']) for r in clans.rows(body)])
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
        absent = 'There is no such player on the board. Nothing was changed.'
        third = self.signed_in('CriersBoardHttpThird')[0] and self.acctid
        for op, sent, expected, said in (('block', me, 409, 'You cannot block yourself. Nothing was changed.'), ('block', third + 9000, 404, absent), ('block', third, 404, absent),
                                         ('unblock', third + 9000, 404, absent), ('unblock', '2x', 400, 'That request cannot be read. Nothing was changed.')):
            self.query('UPDATE accounts SET locked=0 WHERE acctid=?', [third])
            if op == 'block':
                token = self.tokens(client, me, BOARD + f'&op=notices&id={third}', op, ('id', str(third)))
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
        # The blocker's own pages: nothing of theirs on the board; their bio has none of the board's buttons, and its foot the counts.
        status, _, body = self.opened(client, me, BOARD)
        self.assertNotIn('Loud words', body)
        status, _, body = self.opened(client, me, f'bio.php?char={them}')
        foot = body[body.index('Notices on the Crier'):]
        self.assertEqual([], re.findall(r'<button', foot))
        self.assertIn('Following 0, Followers 0', text(foot))
        self.assertNotIn('op=unblock', body)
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
        # A bio opened from a name on the board: its way back is the game, which is the board as it was left.
        _, body = self.page(client, self.link(body, BOARD_AGAIN))
        self.assertIn('Loud words', body)
        _, body = self.page(client, self.link(body, r'bio\.php\?char=' + str(them)))
        self.assertEqual('The Game', wayout(body)[0])
        status, headers, _ = client.request(self.link(body, r'badnav\.php'))
        self.assertEqual((303, True), (status, headers['Location'].startswith(BOARD + '&c=')), 'a page with a part that is theirs alone is opened again')
        _, body = self.page(client, headers['Location'])
        self.assertIn('Loud words', body)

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
            follow = self.tokens(client, me, BOARD + f'&op=notices&id={them}', 'follow', ('id', str(them)))
            report = self.asked_token(client, me, notice)
            if how == 'blocked':
                self.query('INSERT INTO criersboard_blocks (blocker,blocked,blockdate) VALUES (?,?,NOW())', [them, me])
            else:
                self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [them])
            before = self.everything()
            got = {}
            for what, path, data in (('the board', BOARD, None), ('the bio', f'bio.php?char={them}', None), ('the notices page', BOARD + f'&op=notices&id={them}', None),
                                     ('Following', BOARD + '&op=following', None), ('Replies', BOARD + '&op=replies', None), ('Yours', BOARD + '&op=yours', None),
                                     ('a reply', BOARD + '&op=reply', dict(reply, text='Hello')),
                                     ('a follow', BOARD + '&op=follow', follow), ('a report', BOARD + '&op=report', report)):
                status, _, body = self.opened(client, me, path, data)
                said = text(body).replace('Players You Blocked', '')
                # The bio's own dots offer Block for everybody (the core's, maintenance task 98).
                if what == 'the bio':
                    self.assertEqual(1, said.count(f'Block Farmboy {OTHER}'), what)
                    said = said.replace(f'Block Farmboy {OTHER}', '')
                self.assertNotRegex(said, r'(?i)\bblock', what)
                self.assertNotIn('Not for you', body, what)
                self.assertNotIn('Nor this', body, what)
                kept, links = self.kept(me)
                got[what] = (status, self.same(body), self.same(kept), self.same(links))
            self.assertEqual(before, self.everything(), how)
            answers[how] = got
        self.assertEqual({'the board': 200, 'the bio': 200, 'the notices page': 404, 'Following': 200, 'Replies': 200, 'Yours': 200, 'a reply': 404, 'a follow': 404, 'a report': 404},
                         {what: got[0] for what, got in answers['blocked'].items()})
        for what in answers['locked']:
            for part, name in enumerate(('status', 'page', 'kept page', 'allowed links')):
                self.assertEqual(answers['locked'][what][part], answers['blocked'][what][part], f'{what}: {name}')
        foot = answers['blocked']['the bio'][1]
        foot = foot[foot.index('Notices on the Crier'):]
        self.assertIn('Following 0, Followers 0', foot)
        self.assertNotIn("<button type='submit'", foot[:foot.index('</main>')] if '</main>' in foot else foot.split('<footer')[0])

    # What must not leak, the frame, the dead -------------------------------------------------------------------------

    def private_pair(self, acctid):
        """A kept page and the allowed links as two players' compare: less tokens, counters and times, the random words of
        the Following tab's names, and the bio foot's counts (which a follow changes for everyone)."""
        page, links = (self.same(part) for part in self.kept(acctid))
        page = re.sub(r'(Following|Followers) \d+', r'\1 N', page)
        links = re.sub(r's:N:"[^"]*op=bio&(?:amp;)?to=B";b:1;', '', links)
        return page, re.sub(r'\Aa:\d+:', 'a:N:', links)

    def test_the_kept_page_and_links_tell_nobody_whom_a_player_follows_or_blocks(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        _, _ = self.signed_in(THIRD)
        quiet = self.acctid
        client, _ = self.signed_in()
        me = self.acctid

        def rows(state):
            self.clear()
            # A press's own new row gets the same number each time, so that the pages differ by nothing but the state.
            self.query('ALTER TABLE criersboard AUTO_INCREMENT = 1000')
            self.notice(them, 'Loud words', noticeid=601, ago=40000)
            self.notice(me, 'My own notice', noticeid=602, ago=30000)
            self.notice(them, 'Their reply', 602, noticeid=603, ago=20000)
            if state == 'follows the loud':
                self.follow(me, them)
            elif state == 'follows the quiet':
                self.follow(me, quiet)
            elif state == 'blocks the quiet':
                self.block(me, quiet)

        def page(address):
            def run():
                self.see(client, me, address)
            return run

        def pressed(address, op, field=None, **more):
            def run():
                body = self.see(client, me, address)
                out = self.press(client, body, op, field, **more)
                if op == 'delete':
                    _, _, _, _, answered, _ = self.question(out)
                    _, out = self.page(client, answered[0], data=answered[1])
            return run

        def asks(address, op, field, **more):
            def run():
                self.press(client, self.see(client, me, address), op, field, **more)
            return run

        def on_theirs(op, address, table=None, columns=None):
            """A press about one player; `table`: the state it needs first, added to whatever else is there."""
            def run():
                if table:
                    self.query(f'INSERT IGNORE INTO criersboard_{table} ({columns}) VALUES (?,?,NOW())', [me, them])
                body = self.see(client, me, address)
                self.press(client, body, op, ('id', str(them)))
            return run

        def sends():
            body = self.press(client, self.see(client, me, BOARD), 'report', ('id', '601'))
            self.press(client, body, 'report', ('send', '1'), reason='Loud')

        pages_ = {name: page(tab(name)) for name in TABS}
        pages_.update({'blocked': page(BOARD + '&op=blocked'), "their notices": page(BOARD + f'&op=notices&id={them}'), 'their bio': page(f'bio.php?char={them}'),
                       "the quiet one's bio": page(f'bio.php?char={quiet}'), 'take down asked': asks(BOARD, 'delete', ('id', '602')), 'report asked': asks(BOARD, 'report', ('id', '601')),
                       'post': pressed(BOARD, 'post', text='Pinned'), 'reply on Everyone': pressed(BOARD, 'reply', ('notice', '601'), text='A reply'),
                       'reply on Replies': pressed(tab('replies'), 'reply', ('notice', '602'), text='A reply'), 'reply on Yours': pressed(tab('yours'), 'reply', ('notice', '602'), text='A reply'),
                       'Follow': pressed(BOARD, 'follow', ('id', str(them))), 'take down': pressed(tab('yours'), 'delete', ('id', '602')), 'report sent': sends,
                       'refused post': lambda: self.press(client, self.see(client, me, BOARD), 'post', expected=400, text='x' * 281),
                       'Block': on_theirs('block', BOARD + f'&op=notices&id={them}'),
                       'Unfollow': on_theirs('unfollow', BOARD + f'&op=notices&id={them}', 'follows', 'follower,followed,followdate'),
                       'Unblock': on_theirs('unblock', BOARD + '&op=blocked', 'blocks', 'blocker,blocked,blockdate')})
        for name, run in pages_.items():
            kept = {}
            for state in ('neither', 'follows the loud', 'follows the quiet', 'blocks the quiet'):
                rows(state)
                run()
                kept[state] = self.private_pair(me)
            with self.subTest(name):
                for state in kept:
                    self.assertEqual(kept['neither'][0], kept[state][0], f'{name}, kept page: {state}')
                    self.assertEqual(kept['neither'][1], kept[state][1], f'{name}, allowed links: {state}')
                self.assertNotIn('rz-badge', kept['neither'][0])
        # On Following itself, names lead by random words only, one a player shown, and no address names a player.
        rows('follows the loud')
        body = self.see(client, me, tab('following'))
        _, links = self.kept(me)
        self.assertEqual(1, len(re.findall(r'op=bio&to=b[0-9a-f]{16}"', links)))
        self.assertNotIn('id=', links)
        self.assertNotIn(OTHER, self.kept(me)[0])
        self.assertIn('Loud words', body)

    def test_a_hosts_older_template_and_the_safe_frame_have_every_page(self):
        _, _ = self.signed_in(OTHER)
        them = self.acctid
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster|strip|wayout', 48):
            client, _ = self.signed_in()
            me = self.acctid
            self.follow(me, them)
            mine = self.notice(me, 'Mine')
            theirs = self.notice(them, 'Theirs')
            self.notice(them, 'Theirs back', mine)
            for address in (*(tab(name) for name in TABS), BOARD + '&op=blocked', BOARD + f'&op=notices&id={them}'):
                with self.subTest(address):
                    body = self.see(client, me, address)
                    self.assertIn('</main>', body)
                    self.assertIn(fights.OLDER, body)
            body = self.see(client, me, BOARD)
            self.assertEqual(4, len(tabs(body)))
            self.assertEqual(['Theirs', 'Mine'], words_of(body))
            self.assertEqual(('Report a Notice', True), (title(self.press(client, body, 'report', ('id', str(theirs)))), True))
            self.assertEqual('Take Down Your Notice?', self.question(self.press(client, self.see(client, me, BOARD), 'delete', ('id', str(mine))))[0])
        template = ROOT / 'templates/resurrection.htm'
        kept = template.read_text()
        try:
            template.write_text('<!--!header-->not a template')
            client, _ = self.signed_in()
            me = self.acctid
            mine = self.notice(me, 'Still mine')
            for address in (*(tab(name) for name in TABS), BOARD + '&op=blocked'):
                with self.subTest('safe ' + address):
                    body = self.see(client, me, address)
                    self.assertIn("The Crier&#039;s Board" if 'blocked' not in address else 'Players You Blocked', body)
                    self.assertIn('Resurrection: Copyright (c) 2026', body)
            self.assertIn('Still mine', self.see(client, me, tab('yours')))
        finally:
            template.write_text(kept)
        # The refused template is logged, and nothing else is.
        log = self.error_log.read_text().splitlines()
        self.assertEqual([], [line for line in log if 'the safe frame is used' not in line])
        self.error_log.write_text('')

    def test_the_dead_another_village_and_the_board_off(self):
        client, village = self.signed_in()
        me = self.acctid
        notice = self.notice(me, 'From before')
        self.query('UPDATE accounts SET location=? WHERE acctid=?', ['Romar', me])
        body = self.see(client, me, BOARD)
        self.assertEqual(('Romar', BOARD + '&op=leave'), wayout(body))
        self.query('UPDATE accounts SET location=?,alive=0,hitpoints=0 WHERE acctid=?', [village, me])
        for name in TABS:
            with self.subTest(name):
                body = self.see(client, me, tab(name))
                self.assertEqual(('The Shades', 'shades.php'), wayout(body))
                self.assertEqual([], menu(body))
        status, headers, _ = self.opened(client, me, BOARD + '&op=leave')
        self.assertEqual('shades.php', headers.get('Location'), status)
        self.query('UPDATE accounts SET alive=1,hitpoints=10 WHERE acctid=?', [me])
        self.query("UPDATE modules SET active=0 WHERE modulename='criersboard'")
        before = self.everything()
        status, _, body = self.opened(client, me, BOARD)
        self.assertIn('no longer active', text(body))
        status, _, body = self.opened(client, me, BOARD + '&op=delete', {'id': str(notice)})
        self.assertIn('no longer active', text(body))
        self.assertEqual(before, self.everything())
        self.assertNotIn('module=criersboard', self.see(client, me, 'village.php'))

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
        self.assertNotIn('staffaudit', body, 'the record is for its own flag')
        _, body = self.page(client, self.link(body, r'module=criersboard&amp;op=staff(?!audit)'))
        self.assertIn('rz-page rz-staff', body)
        self.assertEqual((['Moderation, 0 reported'], ['Moderation, 0 reported']), self.moderation(body))
        self.assertIn('Nothing on the board is reported.', text(body))
        self.assertIn('"Rude <script>alert(1)</script> "q" & red `z"', text(body))
        self.assertNotIn('<script>alert', body)
        self.assertNotRegex(body, r'\buser\.php')
        # Two reports of one line count once; each reporter with their reason, escaped.
        self.query("INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (?,?,?,NOW(),0),(?,?,'',NOW(),0)", [notice, me, 'It is <b>rude</b> & "loud"', notice, them + 9000])
        self.flags(me, 'comments', 'users', 'audit')
        status, _, body = self.opened(client, me, 'superuser.php')
        self.assertEqual((['Moderation, 1 reported'], ['Staff Home']), self.moderation(body))
        self.assertIn("The Crier's Board Reported by players. 1", ' '.join(text(body).split()))
        _, body = self.page(client, self.link(body, r'module=criersboard&amp;op=staff(?!audit)'))
        words = text(body)
        self.assertIn('It is <b>rude</b> & "loud"', words)
        self.assertNotIn('<b>rude', body)
        self.assertIn('a deleted character: no reason given', words)
        self.assertRegex(body, r'<a class="button" href="user\.php\?op=edit&amp;userid=' + str(them) + r'" aria-label="Their Account: Farmboy ' + OTHER + '">Their Account</a>')
        # Remove without a reason, with one too long, and with a control character: 400, the typed reason kept.
        everything = self.everything()

        def act(what, item, reason=None, path=STAFF, expected=200, page=None):
            if page is None:
                status, _, page = self.opened(client, me, path)
                self.assertEqual(200, status)
            fields = next(dict(re.findall(r'<input type=["\']hidden["\'] name=["\']([a-z_]+)["\'] value=["\']([^"\']*)["\']', inner))
                          for inner in re.findall(r"<form method=['\"]POST['\"] action=\"" + re.escape(html.escape(path)) + r"\">(.*?)</form>", page, re.S) if f"name='act' value='{what}'" in inner)
            fields.update({'id': str(item)}, **({} if reason is None else {'reason': reason}))
            status, headers, body = client.request(path, fields)
            if expected == 200:
                # What was done is said on the page it was made on, by a 303 (maintenance task 76; until then the answer was a page).
                self.assertEqual((303, path), (status, headers.get('Location')), text(body)[-600:])
                status, _, body = client.request(path)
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
        self.assertIn('Taken down. Its author reads that staff removed it, and nobody else sees it.', text(body))
        self.assertEqual('Moderation, 0 reported', self.moderation(body)[0][0])
        self.assertNotIn('A reply on it', text(body), 'its replies went with it')
        self.assertEqual(409, self.opened(client, me, STAFF, fields)[0], 'replayed')
        self.assertEqual([(notice, them, 0, rude, 1, me, 'Too <i>rude</i> & "loud" `4', 0)],
                         [(int(r['item']), int(r['author']), int(r['parent']), r['notice'], int(r['reports']), int(r['moderator']), r['reason'], int(r['restoredby']))
                          for r in self.query('SELECT * FROM criersboard_audit')])
        self.assertEqual(["Farmboy " + LOGIN + "`0 kept a reported notice on the Crier's Board", "Farmboy " + LOGIN + "`0 removed a notice on the Crier's Board"],
                         [r['message'] for r in self.query('SELECT message FROM debuglog WHERE actor=? AND target=? ORDER BY id', [me, them])])
        self.assertEqual([], self.query('SELECT messageid FROM mail WHERE msgto IN (?,?)', [me, them]))
        # Its author: the line in Yours, with Take Down and no more. Everyone else, the staff member too: nothing.
        body = self.see(player, them, BOARD)
        self.assertNotIn('This notice was removed by staff.', text(body))
        for hidden in ('Rude ', 'A reply on it', 'Too ', 'loud'):
            self.assertNotIn(hidden, text(body))
        body = self.see(player, them, tab('yours'))
        self.assertEqual(1, text(body).count('This notice was removed by staff.'))
        self.assertEqual([('Take Down', 'Take down your notice')], notices(body)[0]['buttons'])
        for hidden in ('Rude ', 'A reply on it', 'Too ', 'loud', LOGIN):
            self.assertNotIn(hidden, text(body))
        status, _, body = self.opened(client, me, BOARD)
        self.assertNotIn('removed by staff', body)
        self.assertNotIn('Rude ', body)
        # The board's record, chosen on the moderation record, a tab of Moderation since maintenance task 99: Moderation is marked, every value escaped.
        status, _, body = self.opened(client, me, 'moderate.php?op=audit')
        self.assertIn('<option value="runmodule.php?module=criersboard&amp;op=staffaudit">The Crier&#039;s Board</option>', body)
        status, headers, _ = client.request('moderate.php?op=audit', {'show': AUDIT})
        self.assertEqual((303, AUDIT), (status, headers.get('Location')))
        status, _, body = client.request(AUDIT)
        self.assertEqual((['Moderation, 0 reported'], ['Moderation, 0 reported']), self.moderation(body))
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
        self.assertIn('Put back. It is in its place on the board again.', text(body))
        self.assertIn('Put back by Farmboy ' + LOGIN + ', just now.', text(body))
        self.assertEqual('Moderation, 0 reported', self.moderation(body)[0][0], 'its closed reports stay closed')
        self.assertEqual(409, self.opened(client, me, AUDIT, fields)[0], 'replayed')
        self.assertEqual(before['criersboard'], self.stored('criersboard'))
        # Removed again, then deleted by its author: the row is gone, Restore is not offered and is refused.
        act('remove', notice, 'Again')
        body = self.see(player, them, tab('yours'))
        _, _, _, _, answered, _ = self.question(self.press(player, body, 'delete', ('id', str(notice))))
        self.page(player, answered[0], data=answered[1])
        self.assertEqual([], self.rows())
        status, _, page = self.opened(client, me, AUDIT)
        self.assertIn('It is gone: its author deleted it, or the character was deleted.', text(page))
        self.assertNotIn('>Put It Back</button>', page)
        # A Restore from a page opened before: the token of one that can be restored, with the gone one's id.
        self.notice(them, 'Another')
        other = int(self.query('SELECT MAX(noticeid) AS n FROM criersboard')[0]['n'])
        act('remove', other, 'Too')
        gone = int(self.query('SELECT MAX(auditid) AS n FROM criersboard_audit WHERE item=?', [notice])[0]['n'])
        everything = self.everything()
        _, body = act('restore', gone, path=AUDIT, expected=409)
        self.assertIn('That was not restored: it is gone, because its author deleted it or the character was deleted. Nothing was changed.', text(body))
        self.assertIn('Return to the record', text(body))
        self.assertEqual(everything, self.everything())
        # The page numbers: one that cannot be read is refused.
        for path in (STAFF + '&page=x', STAFF + '&reported=0', AUDIT + '&page=-1'):
            self.assertEqual(400, self.opened(client, me, path)[0], path)
        # Off: nothing of it in the count, which is the game's own since maintenance task 99, no way in, and the page itself is closed as every module's is; the data stays.
        self.query("UPDATE modules SET active=0 WHERE modulename='criersboard'")
        status, _, body = self.opened(client, me, 'moderate.php')
        self.assertEqual((['Moderation, 0 reported'], ['Moderation, 0 reported']), self.moderation(body))
        self.assertNotIn('criersboard', body)
        status, _, body = self.opened(client, me, 'superuser.php')
        self.assertNotIn('Reported by players', text(body))
        self.assertIn('Reported by Players Nothing reported. 0', ' '.join(text(body).split()))
        self.assertNotIn("The Crier's Board", text(body))
        status, _, body = self.opened(client, me, STAFF)
        self.assertNotIn('rz-srow', body)
        self.assertEqual(everything, self.everything())


if __name__ == '__main__':
    unittest.main()
