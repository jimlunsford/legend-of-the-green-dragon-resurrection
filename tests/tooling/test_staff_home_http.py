"""Staff home's dashboard and the Staff chat page over HTTP (Maintenance task 14; docs/history/maintenance/MAINT14-20261203.md).

Staff Home shows what needs attention, in place of 1.1.2's Grotto flavour text, in the parts of maintenance task 74 (docs/UI-DESIGN-SPEC.md,
"Staff Home"): the update notice as before; "Waiting for You" (petitions, each page a module offers for moderation, bans ending
this week, what was said today, the staff chat; since maintenance task 99 what players reported too); "The Server Needs These", what the checklist in Settings finds wrong, each with
the way to put it right, with a line on what works and one on what is off by choice; and "Changed Lately", the game log's last ten
entries, escaped. Each part shows only to staff whose flags open the page it comes from. The flavour text and the staff chat are on
their own page, Staff Chat (superuser.php?op=chat), reached from Staff Home.

These tests take the staff member's path: they sign in through the home page's form, press the village's Staff home link
and the page's own links, and follow every redirect by its Location header. Each fails at b23201b, where Staff home is
the flavour text and the chat.

As test_staff_shell_http.py, whose helpers it borrows (the module, not its test class, so that no test runs twice), the
server runs on a symlinked copy of the tree with its own configuration file, on the installed test database the shard's
install left, with mail going to a capture. The synthetic rows carry the class's marker and are removed; the settings
a test changes are put back. Nothing here runs daily maintenance or the update check: the page reads what those store,
so the tests store it as they do (lib/maintenance.php, lib/update_check.php), and the page connects nowhere.

The page at 390 wide is checked in a browser locally (the evidence doc); CI runs no browser.
"""
import datetime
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
import urllib.parse

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import supported_php, PHP_STRICT, php_output  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import ERROR, text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

PASSWORD = 'Synthetic staff home password'
ALL, MODERATOR, NOCONFIG, CONFIG, TRANSLATOR, PLAYER = ('StaffHomeAll', 'StaffHomeModerator', 'StaffHomeNoConfig', 'StaffHomeConfig',
                                                       'StaffHomeTranslator', 'StaffHomePlayer')
MARKER = 'sh14-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
# The settings the tiles read that these tests change, put back after each test.
SETTINGS = ('maintenance_last_run', 'update_check', 'update_check_last', 'allowcreation', 'signup_hourly')
FLAVOUR = 'You duck into a secret cave that few know about.'
CHAT = 'Engage in idle conversation with other gods:'
RELEASES = 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v'

# The parts of a staff page (lib/staff_parts.php).
PART = re.compile(r"""<div class='rz-shead'><h2(?: id="[^"]*")?>(?P<title>[^<]*)</h2>(?:<a href="(?P<href>[^"]*)">(?P<label>[^<]*)</a>)?</div>""")
ROW = re.compile(r"<li class='rz-srow'>(.*?)</li>", re.S)
ACT = re.compile(r'<a class="button" href="(?P<href>[^"]*)" aria-label="(?P<said>[^"]*)">(?P<label>[^<]*)</a>')
DAY = re.compile(r"<h(?P<level>[23]) class='rz-slog-day'>(?P<day>[^<]*)</h[23]><ul class='rz-slog'>(?P<lines>.*?)</ul>", re.S)
LINE = re.compile(r'<li><time datetime="(?P<exact>[^"]*)" title="(?P<ago>[^"]*)">(?P<time>[^<]*)</time><div><p>(?P<words>[^<]*)</p><small>(?P<who>[^<]*)</small></div></li>')
NOTE = re.compile(r"<p class='rz-snote(?: rz-snote-links)?'>(.*?)</p>", re.S)
NOTICE = re.compile(r'<div class="rz-update-notice" role="status">.*?</div>', re.S)


def unescape(value):
    return html.unescape(value)


def content(body):
    """The page's content, inside its card."""
    start = re.search(r'<div class="rz-card rz-content"[^>]*>', body).end()
    return body[start:body.index('</main>', start)]


def parts(body):
    """The page's parts, by heading: {title: ((label, href) or None, its markup up to the next)}; what stands before the first is ''."""
    whole = content(body)
    heads = list(PART.finditer(whole))
    found = {'': (None, whole[:heads[0].start()] if heads else whole)}
    for n, head in enumerate(heads):
        title = unescape(head['title'])
        assert title not in found, title
        found[title] = ((unescape(head['label']), unescape(head['href'])) if head['href'] else None, whole[head.end():heads[n + 1].start() if n + 1 < len(heads) else None])
    return found


def rows(markup):
    """A list's rows: [{'name', 'href' (the name's link) or None, 'lines', 'number' or None, 'quiet', 'said' or None, 'act': (label,
    address, what a screen reader hears) or None}]."""
    found = []
    for inner in ROW.findall(markup):
        words = re.search(r"<div class='rz-srow-text'><b>(?:<a href=\"([^\"]*)\"[^>]*>)?([^<]*)(?:</a>)?</b>((?:<small>[^<]*</small>)*)</div>", inner)
        count = re.search(r"<b class='rz-count( rz-count-none)?'(?: aria-hidden='true')?>([0-9,]+)</b>(?:<span class='rz-sr'>([^<]*)</span>)?", inner)
        act = ACT.search(inner)
        found.append({'name': unescape(words[2]), 'href': unescape(words[1]) if words[1] else None, 'lines': [unescape(line) for line in re.findall(r'<small>([^<]*)</small>', words[3])],
                      'number': int(count[2].replace(',', '')) if count else None, 'quiet': bool(count and count[1]), 'said': unescape(count[3]) if count and count[3] else None,
                      'act': (unescape(act['label']), unescape(act['href']), unescape(act['said'])) if act else None})
    assert len(found) == markup.count("class='rz-srow'"), 'a row the pattern does not read'
    return found


def log_lines(markup):
    """Log lines: [{'day', 'time', 'exact', 'ago', 'words', 'who'}] in order; each day once."""
    found, days = [], []
    for day in DAY.finditer(markup):
        days.append(unescape(day['day']))
        found += [{'day': days[-1], **{key: unescape(line[key]) for key in ('time', 'exact', 'ago', 'words', 'who')}} for line in LINE.finditer(day['lines'])]
    assert len(set(days)) == len(days), days
    assert len(found) == markup.count('<li><time '), 'a line the pattern does not read'
    return found


def options(body, name):
    """A choice's options: [(value, words, chosen)]."""
    inner = re.search(r'<select name="' + name + r'" id="rz-find-' + name + r'">(.*?)</select>', body, re.S)[1]
    return [(unescape(value), unescape(words), bool(chosen)) for value, chosen, words in re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', inner)]


def notes(markup):
    """The quiet lines: their text."""
    return [' '.join(text(note).split()).replace(' .', '.').replace(' ,', ',') for note in NOTE.findall(markup)]


def duration(seconds):
    """A length of time as the page words it: days and hours from a day up, else hours and minutes."""
    days, hours, minutes = seconds // 86400, seconds % 86400 // 3600, seconds % 3600 // 60
    unit = (lambda n, word: f'{n} {word}' + ('' if n == 1 else 's'))
    parts = ([unit(days, 'day')] if days else []) + ([unit(hours, 'hour')] if hours else []) + ([unit(minutes, 'minute')] if minutes and not days else [])
    return ' '.join(parts) or 'less than a minute'


class StaffHomeHttpTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-staff-home-')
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
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            f = cls.flags
            # Every staff flag: each single flag, but those that give no staff page (SU_DOESNT_GIVE_GROTTO) and those any
            # player may hold (SU_ANYONE_CAN_SET: debug output, PHP notices).
            single = 0
            for value in f.values():
                if value & (value - 1) == 0:
                    single |= value
            every = single & ~(f['SU_DOESNT_GIVE_GROTTO'] | f['SU_ANYONE_CAN_SET'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.accounts = {}
            for login, flags in ((ALL, every), (MODERATOR, f['SU_EDIT_COMMENTS']), (NOCONFIG, every & ~(f['SU_EDIT_CONFIG'] | f['SU_MEGAUSER'])),
                                 (CONFIG, f['SU_EDIT_CONFIG']), (TRANSLATOR, f['SU_IS_TRANSLATOR']), (PLAYER, 0)):
                cls.accounts[login] = cls.make_account(login, flags)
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
                    cls.query('DELETE FROM debuglog WHERE actor=? OR target=?', [acctid, acctid])
                    for table, column in (('commentary', 'author'), ('accounts_output', 'acctid'), ('accounts', 'acctid')):
                        cls.query(f'DELETE FROM {table} WHERE {column}=?', [acctid])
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

    @classmethod
    def remove_rows(cls):
        """Removes every synthetic row the class made: they all carry MARKER."""
        like = '%' + MARKER + '%'
        cls.query('DELETE FROM petitions WHERE body LIKE ?', [like])
        cls.query('DELETE FROM bans WHERE banreason LIKE ?', [like])
        cls.query('DELETE FROM commentary WHERE comment LIKE ? OR section LIKE ?', [like, MARKER[:12] + '%'])
        cls.query('DELETE FROM gamelog WHERE message LIKE ?', [like])

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.saved = {row['setting']: row['value'] for row in self.query(
            'SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(SETTINGS)) + ')', list(SETTINGS))}

    def tearDown(self):
        try:
            self.remove_rows()
            for key in SETTINGS:
                self.setting(key, self.saved.get(key))
        finally:
            # Nothing in the PHP error log.
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT)))
        return php_output(result, 'php_eval')

    @classmethod
    def query(cls, sql, parameters=()):
        """One statement on the class's own connection (test_staff_shell_http.DB_LOOP): its rows."""
        cls.db.stdin.write(json.dumps([sql, list(parameters)]) + '\n')
        cls.db.stdin.flush()
        answer = json.loads(cls.db.stdout.readline() or '{"error": "the database helper stopped"}')
        if isinstance(answer, dict):
            raise AssertionError('Fixture query failed: ' + answer['error'])
        return answer

    @classmethod
    def make_account(cls, login, flags):
        """An account with PASSWORD, seen now, at the village: its acctid."""
        address = login.lower() + '@example.org'
        values = {'login': login, 'name': 'Farmboy ' + login, 'password': cls.hash, 'superuser': flags, 'emailaddress': address,
                  'emailverified': address, 'locked': 0, 'emailvalidation': '', 'lastip': '192.0.2.14', 'uniqueid': hashlib.md5(login.encode()).hexdigest(),
                  'regdate': '2026-12-01 00:00:00', 'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:0:{}',
                  'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': ''}
        cls.query('DELETE FROM accounts WHERE login=?', [login])
        columns = ','.join('`' + k + '`' for k in values)
        cls.query('INSERT INTO accounts (' + columns + ',laston,lasthit,lastmotd) VALUES (' + ','.join('?' * len(values)) + ',NOW(),NOW(),NOW())', list(values.values()))
        acctid = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        cls.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        return acctid

    def setting(self, key, value):
        """Stores a setting's row, or removes it (None)."""
        self.query('DELETE FROM settings WHERE setting=?', [key])
        if value is not None:
            self.query('INSERT INTO settings (setting,value) VALUES (?,?)', [key, value])

    def server_time(self, seconds=0):
        """The game server's local time `seconds` from now, as the game stores dates (date('Y-m-d H:i:s'))."""
        return self.php_eval(f"echo date('Y-m-d H:i:s', time() + ({int(seconds)}));")

    @staticmethod
    def utc(seconds=0):
        """UTC `seconds` from now, as daily maintenance records its runs (gmdate('Y-m-d H:i:s'))."""
        return (datetime.datetime.now(datetime.timezone.utc) + datetime.timedelta(seconds=seconds)).strftime('%Y-%m-%d %H:%M:%S')

    def count(self, sql, parameters=()):
        return int(self.query(sql, parameters)[0]['n'])

    # The staff member's path ----------------------------------------------------------------------------------------

    def local(self, base, location):
        origin = f'http://127.0.0.1:{self.port}/'
        absolute = urllib.parse.urljoin(origin + base, location)
        self.assertTrue(absolute.startswith(origin), absolute)
        return absolute[len(origin):]

    def follow(self, browser, path, data=None):
        """The request, then every redirect by its Location header: [(path, status, headers, body)]."""
        hops = []
        while True:
            status, headers, body = browser.request(path, data)
            hops.append((path, status, headers, body))
            if status not in (301, 302, 303, 307, 308):
                self.assertNotRegex(body, ERROR, path)
                return hops
            self.assertLess(len(hops), 10, [hop[:2] for hop in hops])
            path, data = self.local(path, headers['Location']), None

    def form(self, body, match, field=None):
        """The fields of the one form whose action `match` accepts, and which has `field` where one is named: (action, {name: value})."""
        forms = Forms()
        forms.feed(body)
        found = [(target, fields) for target, fields in forms.forms if match(target) and (field is None or field in dict(fields))]
        self.assertEqual(1, len(found), [target for target, _ in forms.forms])
        return found[0][0], dict(found[0][1])

    def press(self, browser, body, address):
        """Presses the page's link to `address` (as shell.normal() gives it, the fragment kept on the link and left out of the
        request, as a browser does): the final page's (path, status, body)."""
        hrefs = [html.unescape(h) for h in re.findall(r'<a [^>]*href="([^"]+)"', body)]
        href = next((h for h in hrefs if shell.normal(h) == address), None)
        self.assertIsNotNone(href, f'no link to {address} on the page: ' + ', '.join(sorted({shell.normal(h) for h in hrefs}))[:1500])
        hops = self.follow(browser, href.split('#')[0])
        return hops[-1][0], hops[-1][1], hops[-1][3]

    def sign_in(self, login):
        """Signs `login` in through the home page's form, on to the village: (browser, village)."""
        acctid = self.accounts[login]
        self.query("UPDATE accounts SET restorepage='village.php', allowednavs='a:0:{}', loggedin=0, laston=NOW(), lasthit=NOW() WHERE acctid=?", [acctid])
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
        browser = Browser(self.port)
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(home, lambda target: target == 'login.php')[1], 'name': login, 'password': PASSWORD})
        body = hops[-1][3]
        for _ in range(3):
            if re.search(r'href="forest\.php', body):
                return browser, body
            body = self.press(browser, body, 'village.php')[2]
        self.fail('the sign-in did not lead to the village: ' + text(body)[:500])

    def staff_home(self, login):
        """Signs a staff member in and presses the village's Staff home: (browser, village, Staff home)."""
        browser, village = self.sign_in(login)
        path, status, body = self.press(browser, village, 'superuser.php')
        self.assertEqual((200, 'superuser.php'), (status, path.split('?')[0]))
        self.assertEqual('Staff Home', shell.title(body))
        return browser, village, body

    def again(self, browser, body):
        """Staff home again, by the shell's Staff home entry on `body`, the last page the browser was shown (a link from an
        earlier page is refused by the game's navigation check, which shows the last page again)."""
        path, status, home = self.press(browser, body, 'superuser.php')
        self.assertEqual(200, status)
        return home

    # Reading the page -----------------------------------------------------------------------------------------------

    def dashboard(self, body):
        """Staff Home's parts: 'waiting' {name: row}, 'needs' {name: (why, Fix's address)} or None where the part is not shown,
        'lines' the quiet lines under the needs, 'log' the entries or None, 'notice' the update notice's text or None, 'none'
        whether the nothing-for-your-flags line shows."""
        found = parts(body)
        self.assertEqual(['', 'Waiting for You'], list(found)[:2])
        waiting = {row['name']: row for row in rows(found['Waiting for You'][1])}
        needs = lines = log = None
        if 'The Server Needs These' in found:
            markup = found['The Server Needs These'][1]
            needs = {}
            for row in rows(markup):
                self.assertEqual(('Fix', 'Fix: ' + row['name'], None), (row['act'][0], row['act'][2], row['number']))
                needs[row['name']] = (row['lines'], row['act'][1])
            lines = notes(markup)
        if 'Changed Lately' in found:
            self.assertEqual(('Game Log', 'gamelog.php'), found['Changed Lately'][0])
            log = log_lines(found['Changed Lately'][1])
        notice = NOTICE.findall(body)
        self.assertLessEqual(len(notice), 1)
        return {'waiting': waiting, 'needs': needs, 'lines': lines, 'log': log, 'notice': text(notice[0]).strip() if notice else None,
                'none': 'Nothing here for your staff flags' in found['Waiting for You'][1]}

    def content_links(self, body):
        """The links in Staff Home's content, in order: [(label, href)]."""
        return [(text(label).strip(), html.unescape(href)) for href, label in re.findall(r'<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>', content(body), re.S)]

    # Synthetic data -------------------------------------------------------------------------------------------------

    def petitions(self):
        """One petition in each of the eight states, and a second waiting one that came in 3000 days and 5 hours ago."""
        player = self.accounts[PLAYER]
        for status in range(8):
            self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,?,?,?,'','192.0.2.14',?)",
                       [player, self.server_time(-600), status, f'[description] {MARKER} state {status}', MARKER[:32]])
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,?,0,?,'','192.0.2.14',?)",
                   [player, self.server_time(-(3000 * 86400 + 5 * 3600 + 600)), f'[description] {MARKER} the oldest', MARKER[:32]])

    def bans(self):
        """Bans ending in 3 days and in 30 days, a permanent one, one that ended yesterday, and one whose end date is today,
        earlier today (maintenance task 15: it holds until midnight, as sign-in treats it, so it counts)."""
        today = self.php_eval("echo date('Y-m-d 00:00:00');")
        for ip, ends in (('192.0.2.141', 3 * 86400), ('192.0.2.142', 30 * 86400), ('192.0.2.143', None), ('192.0.2.144', -86400), ('192.0.2.145', 'today')):
            self.query("INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner,lasthit) VALUES (?,'',?,?,'StaffHomeAll',NOW())",
                       [ip, None if ends is None else today if ends == 'today' else self.server_time(ends), f'{MARKER} ban'])

    def comments(self):
        """Four comments today in three sections, and one before today."""
        sections = [MARKER[:12] + suffix for suffix in ('a', 'b', 'c')]
        for section in (sections[0], sections[0], sections[1], sections[2]):
            self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)', [section, self.accounts[PLAYER], f'{MARKER} today', self.server_time()])
        yesterday = self.php_eval("echo date('Y-m-d 23:00:00', strtotime('yesterday'));")
        self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)', [sections[0], self.accounts[PLAYER], f'{MARKER} yesterday', yesterday])

    def log_lines(self, count):
        """`count` game log lines, oldest first, every other one made by ALL: [(category, message, who)]."""
        made = []
        for n in range(count):
            line = ('staffhome', f'Synthetic change {n} {MARKER}', self.accounts[ALL] if n % 2 else 0)
            self.query("INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,?)", [line[1], line[0], self.server_time(), line[2]])
            made.append(line)
        return made

    def counts(self, home):
        """The numbers of Waiting for You: {name: (number, line, the button's address or None)}."""
        found = self.dashboard(home)['waiting']
        chat = found.pop('Staff Chat')
        self.assertEqual((None, ('Open', 'superuser.php?op=chat', 'Open: Staff Chat')), (chat['number'], chat['act']))
        for name, row in found.items():
            self.assertEqual(row['number'] == 0, row['quiet'], name)
            self.assertEqual(1, len(row['lines']), name)
        return {name: (row['number'], row['lines'][0], row['act'][1] if row['act'] else None) for name, row in found.items()}

    # Tests ----------------------------------------------------------------------------------------------------------

    def test_every_flag_sees_each_count_need_and_line(self):
        """TESTS 1: an account with every staff flag sees the counts, what the server needs and the game log's last ten
        entries, each with the right values: petitions in each state, bans ending in 3 and in 30 days, what was said today
        across sections, the game log; maintenance never run, then run (on time, late, failed); account mail off; the update
        check off, then on (not yet run, a release available, up to date); sign-ups open and closed, and the number of accounts."""
        browser, village, home = self.staff_home(ALL)
        before = self.counts(home)
        self.assertEqual(['Petitions', 'Reported by Players', 'Bans Ending This Week', 'Said Today'], list(before))
        self.assertEqual((0, 'Nothing reported.', 'moderate.php'), before['Reported by Players'], 'it can always be opened')
        self.petitions()
        self.bans()
        self.comments()
        lines = self.log_lines(11)
        home = self.again(browser, home)
        after = self.counts(home)
        # Each count is what the database holds, and grew by exactly the synthetic rows it counts.
        waiting = self.count('SELECT COUNT(*) AS n FROM petitions WHERE status=0')
        progress = self.count('SELECT COUNT(*) AS n FROM petitions WHERE status=1')
        self.assertEqual((waiting, before['Petitions'][0] + 2), (after['Petitions'][0], after['Petitions'][0]))
        oldest = self.query('SELECT body FROM petitions WHERE status=0 ORDER BY date LIMIT 1')[0]['body']
        self.assertEqual(f'[description] {MARKER} the oldest', oldest)
        self.assertEqual(f'The oldest came 3000 days 5 hours ago. {progress} being worked on.', after['Petitions'][1])
        # Sign-in's rule (maintenance task 15): the 3-day ban and the one whose end date is today, not the others.
        self.assertEqual(before['Bans Ending This Week'][0] + 2, after['Bans Ending This Week'][0], 'the 3-day ban and the one ending today, not the others')
        in_force = self.count("SELECT COUNT(*) AS n FROM bans WHERE (banexpire IS NULL OR banexpire>=?) AND banexpire IS NOT NULL AND banexpire<=?",
                              [self.php_eval("echo date('Y-m-d');"), self.server_time(7 * 86400)])
        self.assertEqual(in_force, after['Bans Ending This Week'][0])
        # The first to end is the one ending today, at midnight: hours and minutes from now (a day or more: days and hours).
        self.assertRegex(after['Bans Ending This Week'][1], r'\AThe first ends in (?:[0-9]+ days?(?: [0-9]+ hours?)?|[0-9]+ hours?(?: [0-9]+ minutes?)?|[0-9]+ minutes?|less than a minute)\.\Z')
        self.assertEqual(before['Said Today'][0] + 4, after['Said Today'][0])
        sections = self.count("SELECT COUNT(DISTINCT section) AS n FROM commentary WHERE postdate>=?", [self.php_eval("echo date('Y-m-d 00:00:00');")])
        self.assertEqual(f'In {sections} place{"" if sections == 1 else "s"}.', after['Said Today'][1])
        self.assertEqual({'Petitions': 'viewpetition.php', 'Bans Ending This Week': 'user.php?op=removeban&duration=1+week', 'Said Today': 'moderate.php?op=said', 'Reported by Players': 'moderate.php'},
                         {name: href for name, (_, _, href) in after.items()})
        # Changed Lately: the last ten entries, newest first, the eleventh gone; who made each and its category.
        name = 'Farmboy ' + ALL
        shown = self.dashboard(home)['log']
        self.assertEqual([(message, f'{name if who else "The game"} · {category}') for category, message, who in reversed(lines[1:])], [(line['words'], line['who']) for line in shown])
        for line in shown:
            self.assertRegex(line['exact'], r'\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\Z')
            self.assertRegex(line['time'], r'\A(?:1[0-2]|[1-9]):[0-9]{2} [ap]m\Z')
        self.assertIn(('Game Log', 'gamelog.php'), self.content_links(home))

        # Daily maintenance: never run, on time, late (a game day and an hour), failed.
        stored = {row['setting']: row['value'] for row in self.query(
            "SELECT setting,value FROM settings WHERE setting IN ('daysperday','webcron_enabled','webcron_secret_hash')")}
        perday = int(stored.get('daysperday') or 4)
        day = 86400 // (perday if 1 <= perday <= 6 else 4)
        web = stored.get('webcron_enabled') == '1' and len(stored.get('webcron_secret_hash', '')) == 64
        self.setting('maintenance_last_run', None)
        home = self.again(browser, home)
        self.assertEqual((['Run cron.php on a schedule, or turn on web maintenance.'], 'configuration.php?op=webcron'), self.dashboard(home)['needs']['Daily maintenance has never run'])
        ago = r'(?:[0-9]+ (?:days?|hours?|minutes?) ?)+ago'
        for path, result, age, need, words in [
                ('cli', 'complete', 1800, None, r'daily maintenance ran ' + ago),
                ('web', 'already-complete', 1800, None, r'daily maintenance ran ' + ago),
                ('cli', 'complete', day + 3600 + 600, 'Daily maintenance is late', r'\AThe last run was ' + ago + r', and a game day is ' + re.escape(duration(day)) + r'\. Check its schedule\.\Z'),
                ('web', 'failed', 600, 'Daily maintenance failed', r'\AThe last run was ' + ago + r'\. The PHP error log says why\.\Z')]:
            with self.subTest(result=result, age=age):
                self.setting('maintenance_last_run', json.dumps({'time': self.utc(-age), 'path': path, 'result': result}))
                home = self.again(browser, home)
                board = self.dashboard(home)
                self.assertEqual([need] if need else [], [name for name in board['needs'] if name.startswith('Daily maintenance')])
                if need:
                    self.assertEqual('configuration.php?op=webcron', board['needs'][need][1])
                    self.assertRegex(board['needs'][need][0][0], words)
                    self.assertNotIn('daily maintenance', board['lines'][0])
                else:
                    self.assertRegex(board['lines'][0], words)
        self.assertEqual(web, 'web maintenance is on' in board['lines'][0])
        self.assertEqual(not web, ('Web Maintenance', 'configuration.php?op=webcron') in self.content_links(home))
        # Account mail: off, as the shard's install leaves it, by choice.
        self.assertIn(('Account Mail', 'configuration.php?op=accountmail'), self.content_links(home))
        self.assertTrue(board['lines'][1].startswith('Off by choice: Account Mail'), board['lines'])

        # The update check: off, then on with no check yet, a newer release found, and this version up to date.
        self.setting('update_check', '0')
        self.setting('update_check_last', None)
        home = self.again(browser, home)
        board = self.dashboard(home)
        self.assertEqual((['A fix can go unnoticed.'], 'configuration.php?group=server&set=update_check#rz-row-update_check'), board['needs']['The update check is off'])
        self.assertTrue(board['notice'].startswith('The update check is off'), board['notice'])
        self.setting('update_check', '1')
        home = self.again(browser, home)
        board = self.dashboard(home)
        self.assertEqual([], [name for name in board['needs'] if 'update' in name or 'release' in name])
        self.assertIn('the update check is on', board['lines'][0])
        version = self.php_eval("require getenv('ROOT') . '/src/Version.php'; echo \\Resurrection\\Version::CURRENT;")
        for latest in ('9.9.9', '1.0.0'):
            with self.subTest(latest=latest):
                self.setting('update_check_last', json.dumps({'time': '2026-12-03 06:00:00', 'result': 'ok', 'latest': latest, 'url': RELEASES + latest}))
                home = self.again(browser, home)
                board = self.dashboard(home)
                self.assertEqual(([f'Resurrection 9.9.9. This server runs {version}.'], 'configuration.php#rz-update-title') if latest == '9.9.9' else None, board['needs'].get('A newer release is out'))
                self.assertEqual(latest == '1.0.0', 'the update check is on' in board['lines'][0])
                self.assertEqual(latest == '9.9.9', (board['notice'] or '').startswith('Resurrection 9.9.9 is available.'), board['notice'])
        self.setting('update_check', '0')

        # Sign-ups: open, then closed; the number of accounts, linked to Accounts (Edit Users).
        for allowed in ('1', '0'):
            with self.subTest(allowcreation=allowed):
                self.setting('allowcreation', allowed)
                home = self.again(browser, home)
                board = self.dashboard(home)
                self.assertEqual(allowed == '1', 'sign-ups are open' in board['lines'][0])
                self.assertEqual(allowed == '0', ('sign-ups', 'configuration.php?group=accounts&set=allowcreation#rz-row-allowcreation') in self.content_links(home))
                accounts = self.count('SELECT COUNT(*) AS n FROM accounts')
                self.assertIn((f'{accounts:,} accounts', 'user.php'), self.content_links(home))
                self.assertTrue(board['lines'][1].endswith(f' {accounts:,} accounts.'), board['lines'])

    def test_each_account_sees_only_its_own_items(self):
        """TESTS 2: a moderator-only account's Staff Home shows only what players reported (maintenance task 99), what was said today and the staff chat; an account with
        every flag but Edit Game Configurations (and megauser) sees the petitions, bans and comments and nothing of the server,
        no game log line and no update notice; an account with only Edit Game Configurations sees the server's needs and the
        game log and no count, and no number of accounts (Edit Users); a translator sees what its flag opens (since maintenance
        task 17): Texts to Translate, and the switch for the T beside every text, a row each since task 82b. The staff chat is everyone's."""
        self.setting('update_check', '0')
        self.log_lines(2)
        expected = {MODERATOR: (['Reported by Players', 'Said Today'], False), NOCONFIG: (['Petitions', 'Reported by Players', 'Bans Ending This Week', 'Said Today'], False), CONFIG: ([], True), TRANSLATOR: ([], False)}
        for login, (counts, config) in expected.items():
            with self.subTest(login=login):
                browser, village, home = self.staff_home(login)
                board = self.dashboard(home)
                self.assertEqual(counts + ['Staff Chat'], list(board['waiting']))
                self.assertEqual([config] * 4, [board['needs'] is not None, board['lines'] is not None, board['log'] is not None, board['notice'] is not None])
                self.assertFalse(board['none'])
                # The translator's section shows for every account holding the flag: the translator, and the account
                # with every flag but Edit Game Configurations.
                for words in ("<h2>Translation</h2>", '<a class="button" href="untranslated.php" aria-label="Open: Texts to Translate">Open</a>', 'aria-label="Turn On: Put a T beside every text">Turn On</button>'):
                    self.assertEqual(login in (NOCONFIG, TRANSLATOR), words in home, words)
                links = [href for _, href in self.content_links(home)]
                self.assertEqual(config, any(href.startswith('configuration.php') for href in links), links)
                self.assertEqual(config, 'gamelog.php' in links, links)
                self.assertEqual(config, MARKER in home, 'a game log line')
                if login == CONFIG:
                    self.assertNotIn('user.php', links)
                    self.assertNotRegex(text(home), r'[0-9]+ accounts?\b')
                if login == NOCONFIG:
                    self.assertNotIn('The Server Needs These', home)
                    self.assertNotIn('Changed Lately', text(home))
                    self.assertNotIn('rz-update', home)

    def test_reports_on_the_criers_board_wait_for_the_comment_moderation_flag(self):
        """Maintenance task 41: while The Crier's Board is on, Waiting for You also shows how many of its lines players
        reported, for the comment moderation flag, leading to the board's staff page, with nothing reported too; off, it is as
        it was."""
        name = "The Crier's Board"
        page = 'runmodule.php?module=criersboard&op=staff'
        me = self.accounts[MODERATOR]
        browser, village, home = self.staff_home(MODERATOR)
        self.assertEqual(['Reported by Players', 'Said Today'], list(self.counts(home)))
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        try:
            home = self.again(browser, home)
            self.assertEqual(['Reported by Players', name, 'Said Today'], list(self.counts(home)))
            self.assertEqual((0, 'Nothing reported.', page), self.counts(home)[name])
            for words in ('First', 'Second'):
                self.query('INSERT INTO criersboard (author,parent,notice,postdate) VALUES (?,0,?,NOW())', [me, words])
            for item in self.query('SELECT noticeid FROM criersboard'):
                self.query("INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (?,?,'',NOW(),0)", [item['noticeid'], me + 1000])
            home = self.again(browser, home)
            self.assertEqual((2, 'Reported by players.', page), self.counts(home)[name])
            self.assertEqual((0, 'Nothing reported.', 'moderate.php'), self.counts(home)['Reported by Players'], 'its own number is the game\'s own alone')
            path, status, body = self.press(browser, home, page)
            self.assertEqual((200, 'rz-page rz-staff'), (status, re.findall(r'<body class="([^"]*)">', body)[0]))
            self.assertEqual(['Moderation, 2 reported'], [item[2] for item in shell.staff_nav(body) if item[5]])
            # Without the flag: nothing of it.
            browser, village, home = self.staff_home(CONFIG)
            self.assertEqual([], list(self.counts(home)))
        finally:
            self.query('DELETE FROM criersboard_reports')
            self.query('DELETE FROM criersboard')
            self.query("UPDATE modules SET active=0 WHERE modulename='criersboard'")
        browser, village, home = self.staff_home(MODERATOR)
        self.assertEqual(['Reported by Players', 'Said Today'], list(self.counts(home)))

    def test_game_log_markup_shows_as_text(self):
        """TESTS 3: a game log line holding markup, an entity and the game's colour codes shows on Staff Home as its text,
        escaped, never as markup."""
        message = f'<b>Bold</b> <script>alert(1)</script> <img src=x onerror=alert(2)> &amp; `4red`0 {MARKER}'
        self.query("INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,0)", [message, '<i>cat</i>', self.server_time()])
        browser, village, home = self.staff_home(ALL)
        first = self.dashboard(home)['log'][0]
        self.assertEqual((f'<b>Bold</b> <script>alert(1)</script> <img src=x onerror=alert(2)> &amp; red {MARKER}', 'The game · <i>cat</i>'), (first['words'], first['who']))
        for raw in ('<b>Bold</b>', '<script>alert(1)', '<img src=x', '<i>cat</i>'):
            self.assertNotIn(raw, home)
        self.assertIn('&lt;b&gt;Bold&lt;/b&gt; &lt;script&gt;alert(1)&lt;/script&gt; &lt;img src=x onerror=alert(2)&gt; &amp;amp; red ' + MARKER, home)

    def test_each_link_on_the_home_opens_its_page_in_the_shell(self):
        """TESTS 4: every link in Staff Home's content, pressed from Staff Home, opens its page in the staff shell with its
        entry marked (a link to a part of Settings opens Settings, which holds that part), the staff chat among them."""
        self.setting('update_check', '0')
        self.setting('allowcreation', '0')
        self.setting('maintenance_last_run', None)
        self.petitions()
        self.bans()
        self.comments()
        self.log_lines(1)
        browser, village, home = self.staff_home(ALL)
        waiting = self.count('SELECT COUNT(*) AS n FROM petitions WHERE status=0')
        expected = {
            'configuration.php?op=webcron': ('Web Maintenance', None),
            'configuration.php?op=accountmail': ('Account Mail', None),
            'configuration.php?group=server&set=update_check#rz-row-update_check': ('Settings', "id='rz-row-update_check'"),
            'configuration.php?group=accounts&set=allowcreation#rz-row-allowcreation': ('Settings', "id='rz-row-allowcreation'"),
            'user.php': ('Accounts', None),
            'viewpetition.php': (f'Petitions, {waiting} waiting', None),
            'user.php?op=removeban&duration=1+week': ('Bans', 'Every Ban Ending within 1 week'),
            'moderate.php': ('Moderation, 0 reported', 'Nothing reported.'),
            'moderate.php?op=said': ('Moderation, 0 reported', 'Say Something as Staff'),
            'gamelog.php': ('Game Log', None),
            'superuser.php?op=chat': ('Staff Home', None),
            # Maintenance task 17: a translator's Staff home names Texts to Translate, what the translator flag opens.
            'untranslated.php': ('Texts to Translate', None),
        }
        # What else the checklist finds wrong with the shard's install: each leads to its setting, which Settings holds.
        for href in {href for _, href in self.dashboard(home)['needs'].values()} - set(expected):
            self.assertRegex(href, r'\Aconfiguration\.php\?group=[a-z]+&set=([a-z_]+)#rz-row-\1\Z')
            expected[href] = ('Settings', f"id='{href.split('#')[1]}'")
        links = self.content_links(home)
        self.assertEqual(sorted(expected), sorted({href for _, href in links}))
        for label, href in links:
            with self.subTest(link=label, address=href):
                path, status, page = self.press(browser, home, href)
                self.assertEqual((200, href.split('#')[0].split('?')[0]), (status, path.split('?')[0]))
                self.assertEqual(['rz-page rz-staff'], re.findall(r'<body class="([^"]*)">', page))
                entry, holds = expected[href]
                self.assertEqual([entry], [item[2] for item in shell.staff_nav(page) if item[5]])
                if holds:
                    self.assertIn(holds, page if holds.startswith('id=') else re.sub(r'\s+', ' ', text(page)))
                    if entry == 'Bans':
                        self.assertIn('<option value="1 week" selected>', page)
                self.assertIsNotNone(shell.footer(page))
                self.assertEqual(shell.footer(village), shell.footer(page))
                home = self.again(browser, page)

    def test_the_staff_chat_has_its_own_page(self):
        """TESTS 5: the Grotto's flavour text and the staff chat are on their own page, Staff Chat, reached from Staff Home
        by its row, with Staff Home its way out; Staff Home holds neither. A comment posted with the chat's form is stored in the
        same section as before ("superuser"), shows on the page, and the moderator and the administrator both see it. The talk
        comes first, then the story, whole, then who reads it (maintenance task 74)."""
        browser, village, home = self.staff_home(ALL)
        self.assertNotIn(FLAVOUR, text(home))
        self.assertNotIn(CHAT, text(home))
        self.assertNotIn('rz-talkform', home)
        self.assertEqual([], shell.page_links(home))
        path, status, chat = self.press(browser, home, 'superuser.php?op=chat')
        self.assertEqual((200, 'Staff Chat'), (status, shell.title(chat)))
        self.assertEqual(['rz-page rz-staff'], re.findall(r'<body class="([^"]*)">', chat))
        self.assertEqual([('superuser.php', 'Staff Home')], shell.WAYOUT.findall(chat))
        self.assertEqual([], shell.page_links(chat))
        self.assertIn("<p class='rz-scave'>You duck into a secret cave that few know about. Inside you are greeted by the sight of numerous scantily clad buxom women who wave palm fronds at you "
                      "and offer to feed you grapes as you lounge on Greco-Roman couches draped with silk.</p><p class='rz-snote'>Only staff read this.</p>", chat)
        self.assertIn(CHAT, text(chat))
        self.assertLess(chat.index("class='rz-talkplace'"), chat.index(CHAT))
        self.assertLess(chat.index(CHAT), chat.index(FLAVOUR))
        self.assertNotIn('Waiting for You', chat)
        action, fields = self.form(chat, lambda target: 'comment=1' in target, 'insertcommentary')
        self.assertEqual('superuser', fields['section'])
        line = f'Synthetic staff chat line {MARKER}'
        hops = self.follow(browser, action.lstrip('/'), {**fields, 'insertcommentary': line})
        self.assertEqual(200, hops[-1][1])
        self.assertEqual('superuser.php?op=chat', shell.normal(hops[-1][0]).split('&comment=')[0])
        self.assertIn(line, text(hops[-1][3]))
        self.assertEqual([{'section': 'superuser', 'author': str(self.accounts[ALL])}],
                         [{k: str(v) for k, v in row.items()} for row in self.query('SELECT section,author FROM commentary WHERE comment=?', [line])])
        # Another staff member sees it on the same page.
        other, _, other_home = self.staff_home(MODERATOR)
        path, status, other_chat = self.press(other, other_home, 'superuser.php?op=chat')
        self.assertEqual(200, status)
        self.assertIn(line, text(other_chat))
        self.query('DELETE FROM commentary WHERE comment=?', [line])


if __name__ == '__main__':
    unittest.main()
