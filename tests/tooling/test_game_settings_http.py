"""Settings over HTTP, as a staff member uses it: the find and the ten groups, one group, and the question before a save (maintenance task 78;
docs/UI-DESIGN-SPEC.md, "Settings", "One group of settings", "The question before a save").

These tests take the staff member's path: they sign in through the home page's form, press the links and the pages' own buttons with the
fields a browser sends, and follow every redirect by its Location header. What Settings was before, one form with every setting
(maintenance tasks 11, 12, 14, 17 and 19), stored, logged and told modules for each setting is tests/fixtures/settings-saved-ee0e577.json,
made on the code before the task: a save of a group is held to it.

As test_anonymous_sessions_http.py, the server runs on a symlinked copy of the tree with its own configuration file, on
the installed test database the shard's install left, with mail going to a capture: nothing leaves the machine. Each test
puts back every setting row, stored location and game log line it changes, and removes every account it makes. The clock is
pinned as test_event_pages_http.py's is: a game day that has just begun. A module of this file's keeps what the changesetting hook told it.

CI runs no browser, so the pages are read here as a browser without a script gets them. What the script adds (what is changed and
not saved, and the browser's question before leaving) is in tests/browser/staff_shell.py, a local check.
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
import time
import unittest
import urllib.parse

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php, PHP_STRICT, php_json, php_output  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
import page_record  # noqa: E402
import test_dragon_pages_http as dragon  # noqa: E402
import test_fight_page_http as fights  # noqa: E402
from test_account_mail_http import ADMIN, ERROR, INLINE, SENDER, SERVER_URL, text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms, Links  # noqa: E402

PASSWORD = 'Synthetic game settings password'
STAFF = 'GameSettingsStaff'
HOME = 'configuration.php'
FIND = 'configuration.php?op=find'
EXPIRED = 'That action has expired. Nothing was changed.'
CHANGED_FORM = 'That form holds something this page does not take. Nothing was changed.'
MODULE = 'resurrectionsettingsfixture'
CODE = """<?php
function NAME_getmoduleinfo(){return ['name'=>'Settings Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	if ($hook==='changesetting') db_query('INSERT INTO ' . db_prefix('gamelog') . ' (message,category,filed,date,who) VALUES (?,?,0,NOW(),0)', true, [json_encode($args), 'fixturetold']);
	return $args;
}
"""
# The game log line a changed setting writes, as 1.1.2's configuration.php wrote it (lib/typed_editor.php).
LOG = '`@Changed core setting `^{key}`@ from `#{old}`@ to `&{new}`0'
GROUPS = [('server', 'Server and Mail'), ('security', 'Sign-In and Security'), ('accounts', 'Sign-Ups and Accounts'),
          ('chat', 'Talk and Player Mail'), ('names', 'Home Page and Names'), ('day', 'Game Day'), ('play', 'Gameplay'),
          ('economy', 'Economy'), ('housekeeping', 'Housekeeping'), ('languages', 'Languages')]
NAMES = dict(GROUPS)
# How many settings each group held on the one form.
HELD = {'server': 9, 'security': 6, 'accounts': 9, 'chat': 12, 'names': 13, 'day': 2, 'play': 50, 'economy': 17, 'housekeeping': 5, 'languages': 4}
# Nine since Maintenance task 12, which took permacollect off the form (test_retired_translation_settings_are_off_the_form).
DANGEROUS = ['csp_mode', 'villagename', 'daysperday', 'gameoffsetseconds', 'oldmail', 'expirecontent', 'expiretrashacct',
             'expirenewacct', 'expireoldacct']
# The stored value each dangerous setting starts from in test_each_dangerous_setting_asks_first (the install's), the
# value a change sends, another value a changed confirmation sends in its place, and words its confirmation must say.
# villagename, daysperday and gameoffsetseconds are left as the shard has them (moving them by hand would move the
# stored locations and the shard's game day); their changes are checked against them.
START = {'csp_mode': 'enforce', 'oldmail': '14', 'expirecontent': '180', 'expiretrashacct': '1', 'expirenewacct': '10',
         'expireoldacct': '45'}
CHANGES = {
    'csp_mode': ('report-only', 'off', 'Every page will send the policy as Content-Security-Policy-Report-Only'),
    'villagename': ('Mossgrove', 'Fernhollow', ' moves to the new name: '),
    'daysperday': ('5', '3', 'A game day will last 4 hours 48 minutes (now 6 hours).'),
    'gameoffsetseconds': ('3600', '7200', 'The next new day will begin at '),
    'oldmail': ('13', '1', 'Daily maintenance will delete player mail, read or unread, older than 13 days.'),
    'expirecontent': ('179', '1', "Daily maintenance will delete news, the record of what staff took down and what was said at closed places (the clan halls, the Rock, the Hunter's Lodge, the Shades, Staff Chat and the notes on petitions) older than 179 days"),
    'expiretrashacct': ('2', '3', 'Account expiry will delete accounts made more than 2 days ago that have never signed in: '),
    'expirenewacct': ('5', '1', 'Account expiry will delete level 1 accounts with no dragon kills that have not signed in for 5 days: '),
    'expireoldacct': ('15', '1', 'Account expiry will delete accounts that have not signed in for 15 days: '),
}
CSP_CHOICES = {'enforce': 'Enforce (the default)', 'report-only': 'Report only', 'off': 'Off'}
# A setting's line: its class, its key, its label, the words beside it, its help, why it needs something, its control, and why it was refused.
LINE = re.compile(r"<div class='rz-sfield([^']*)' id='rz-row-([A-Za-z0-9_]+)'><div class='rz-sfield-name'><label for='rz-set-\2'>([^<]+)</label>((?: <span class='rz-smark'>[^<]*</span>)*)"
                  r"<span class='rz-form-help' id='rz-set-\2-help'>(.*?)</span>(?:<span class='rz-form-help rz-swhy' id='rz-set-\2-why'>([^<]*)</span>)?</div>"
                  r"<div class='rz-sfield-set'>(.*?)(?:<p class='rz-set-refused' id='rz-set-\2-wrong'>([^<]*)</p>)?</div></div>", re.S)
READ = re.compile(r"<div class='rz-sfield'><div class='rz-sfield-name'><b>([^<]+)</b></div><div class='rz-sfield-set'><p class=\"rz-stored-value\">([^<]*)</p></div></div>")
FOLD = re.compile(r"<details class='rz-fold rz-sline'( id=\"[^\"]*\")?( open)?><summary><b>([^<]*)</b>(?: <span>([^<]*)</span>)?</summary><div class='rz-sline-in'>(.*?)</div></details>(?=\s*(?:<details class='rz-fold rz-sline'|<div class='rz-ssave|</div>))", re.S)
WAY = re.compile(r'<li><a href="([^"]+)"><b>([^<]*)</b>((?:<small(?: class="rz-risk")?>[^<]*</small>)*)</a></li>')
CHECK = re.compile(r"<li class='rz-srow'><div class='rz-srow-text'><b>([^<]+)</b><small>([^<]*) <span class='rz-state( rz-state-bad)?'>(Passing|Needs attention)</span></small></div>"
                   r"<div class='rz-srow-acts'><a class=\"button\" href=\"([^\"]+)\"[^>]*>([^<]+)</a></div></li>")
DONE = re.compile(r'<p class="rz-donenote" role="status">([^<]*)</p>')
TOP = re.compile(r"<p class='rz-form-refused rz-srefused' role='alert'>(.*?)</p>", re.S)
SMALL = re.compile(r'<h1 class="rz-title">Not Now</h1>')


def php_escape(value):
    """htmlspecialchars() with ENT_QUOTES, as the page escapes its text."""
    return value.replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;').replace('"', '&quot;').replace("'", '&#039;')


def save_to(group):
    return 'configuration.php?op=save&group=' + group


def confirm_to(group):
    return 'configuration.php?op=confirm&group=' + group


def page_of(group):
    return 'configuration.php?group=' + group


def content(body):
    return body[body.index('<main'):body.index('</main>')]


def unescaped(value):
    return html.unescape(value)


def declarations():
    """The core settings as lib/configuration_descriptors.php declares them: [(key, label, kind)], the group titles, the
    subtitles and the notes, in order, and the group each setting is in. The label ends at the first comma (or at a "|" default), and the kind is the word
    after it (bool, int, locked, viewonly and so on); a note's text is everything before ",note"."""
    source = (ROOT / 'lib' / 'configuration_descriptors.php').read_text()
    start = source.index('$setup = array(')
    body = source[start:source.index('\n\t);', start)]
    settings, where, group = [], {}, None
    for title, key, declaration in re.findall(r'^\s*(?:"([^"]+),title"|"([A-Za-z0-9_]+)"=>"([^"]*)")', body, re.M):
        if title:
            group = next(anchor for anchor, name in GROUPS if name == title)
            continue
        where[key] = group
        parts = declaration.split('|', 1)[0].split(',')
        settings.append((key, parts[0].strip(), parts[1].strip() if len(parts) > 1 else 'string'))
    titles = re.findall(r'^\s*"([^"]+),title",\s*$', body, re.M)
    subtitles = re.findall(r'^\s*"([^"]+),subtitle",\s*$', body, re.M)
    notes = re.findall(r'^\s*"(.*),note",\s*$', body, re.M)
    return settings, titles, subtitles, notes, where


class BrowserForms(Forms):
    """Forms, read as a browser reads a text box: a new line just after its start tag is not part of its value."""

    def handle_endtag(self, tag):
        if tag == 'textarea' and self.textarea is not None and self.textarea[1].startswith('\n'):
            self.textarea[1] = self.textarea[1][1:]
        super().handle_endtag(tag)


class GameSettingsHttpTests(unittest.TestCase):
    maxDiff = None
    older_template = fights.FightPageHttpTests.__dict__['older_template']
    safe_frame = dragon.DragonPagesHttpTests.__dict__['safe_frame']

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-game-settings-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'resurrection-setup.php', 'resurrection-setup-failures.php', 'cron.php'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                     '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args()]
        environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
        cls.server, cls.port = start_php_server(arguments, cls.tree, cls.tree, environment, work / 'server.out')
        cls.declared, cls.titles, cls.subtitles, cls.notes, cls.where = declarations()
        cls.keys = [key for key, _, kind in cls.declared if kind != 'viewonly']
        cls.labels = {key: label for key, label, _ in cls.declared}
        # A declaration is a list set apart by commas, so a label with commas of its own stands beside it (lib/game_settings.php).
        cls.labels['expirecontent'] = "Delete closed rooms' talk, and news, older than this many days"
        cls.kinds = {key: kind for key, _, kind in cls.declared}
        cls.exempt = int(cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; echo NO_ACCOUNT_EXPIRATION;"))
        cls.flags = int(cls.query('SELECT superuser FROM accounts WHERE login=?', [ADMIN])[0]['superuser'])
        cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
        cls.staff = cls.make_account(STAFF, superuser=cls.flags)
        cls.clock = cls.query("SELECT setting,value FROM settings WHERE setting IN ('game_epoch','gameoffsetseconds')")
        cls.settings({'game_epoch': time.strftime('%Y-%m-%d %H:%M:%S +0000', time.gmtime(time.time() - 60 - 30 * 86400)), 'gameoffsetseconds': '0'})
        cls.file = ROOT / 'modules' / (MODULE + '.php')
        with cls.file.open('x') as out:
            out.write(CODE.replace('NAME', MODULE))
        cls.batch([("INSERT INTO modules (modulename,active,version) VALUES (?,1,'1')", [MODULE]),
                   ("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,'changesetting',?,100,'')", [MODULE, MODULE + '_dohook'])])

    @classmethod
    def tearDownClass(cls):
        try:
            cls.file.unlink()
            cls.settings({name: None for name in ('game_epoch', 'gameoffsetseconds')} | {row['setting']: row['value'] for row in cls.clock})
            cls.batch([('DELETE FROM accounts_output WHERE acctid=?', [cls.staff]), ('DELETE FROM accounts WHERE acctid=?', [cls.staff]),
                       ('DELETE FROM module_hooks WHERE modulename=?', [MODULE]), ('DELETE FROM modules WHERE modulename=?', [MODULE])])
        finally:
            cls.server.terminate()
            cls.server.wait(timeout=10)
            cls.mail.cleanup()
            cls.work.cleanup()

    def setUp(self):
        self.made = []
        self.saved = self.snapshot()
        self.first_log = self.log_marker()
        self.log_start = self.error_log.stat().st_size
        # No page of the test before is waiting.
        page_record.start_in_village(self.query, self.staff)

    def tearDown(self):
        statements = []
        for acctid in self.made:
            statements += [('DELETE FROM accounts_output WHERE acctid=?', [acctid]), ('DELETE FROM accounts WHERE acctid=?', [acctid])]
        statements.append(('DELETE FROM gamelog WHERE logid>?', [self.first_log]))
        self.batch(statements)
        self.restore(self.saved)
        # Nothing in the PHP error log.
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            lines = [line for line in log.read().splitlines() if line.strip()]
        self.assertEqual([], lines)
        self.assertEqual([], self.mail.raw(), 'Settings sent mail')

    # Fixtures -------------------------------------------------------------------------------------------------------

    @classmethod
    def php_eval(cls, code):
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT)))
        return php_output(result, 'php_eval')

    @classmethod
    def batch(cls, statements):
        """Run (sql, parameters) statements in one PHP process; the rows of each, as a list."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); $out=[];"
                " foreach (json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR) as [$sql,$parameters]) {"
                " $rows=db_query($sql,true,$parameters); $out[]=is_array($rows)?$rows:[]; }"
                " echo json_encode($out,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);")
        result = subprocess.run([cls.php, '-r', PHP_STRICT + code], input=json.dumps([[sql, list(parameters)] for sql, parameters in statements]),
                                capture_output=True, text=True, timeout=120, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
        return php_json(result, 'Fixture query')

    @classmethod
    def query(cls, sql, parameters=()):
        return cls.batch([(sql, parameters)])[0]

    @classmethod
    def make_account(cls, login, **fields):
        """An account with PASSWORD, seen now (no new day waits): its acctid."""
        address = login.lower() + '@example.org'
        values = {'emailaddress': address, 'emailverified': address, 'superuser': 0, 'locked': 0, 'emailvalidation': '',
                  'lastip': '192.0.2.10', 'uniqueid': hashlib.md5(login.encode()).hexdigest(), 'regdate': '2026-11-12 00:00:00', **fields}
        values.update({'login': login, 'name': 'Farmboy ' + login, 'password': cls.hash, 'restorepage': 'village.php', 'badguy': '',
                       'companions': 'a:0:{}', 'allowednavs': 'a:0:{}', 'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}',
                       'prefs': 'a:0:{}', 'donationconfig': ''})
        columns = ','.join('`' + k + '`' for k in values)
        rows = cls.batch([('INSERT INTO accounts (' + columns + ',laston,lasthit) VALUES (' + ','.join('?' * len(values)) + ',NOW(),NOW())', list(values.values())),
                          ('SELECT acctid FROM accounts WHERE login=?', [login])])
        acctid = int(rows[1][0]['acctid'])
        cls.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        return acctid

    def account(self, login, **fields):
        """An account made for one test, removed in tearDown()."""
        acctid = self.make_account(login, **fields)
        self.made.append(acctid)
        return acctid

    def snapshot(self):
        """What the tests change: every settings row, and each account's, companion's and mount's stored location."""
        settings, accounts, companions, mounts = self.batch([('SELECT setting,value FROM settings', []), ('SELECT acctid,location FROM accounts', []),
                                                             ('SELECT companionid,companionlocation FROM companions', []),
                                                             ('SELECT mountid,mountlocation FROM mounts', [])])
        return {'settings': {row['setting']: row['value'] for row in settings}, 'accounts': {row['acctid']: row['location'] for row in accounts},
                'companions': {row['companionid']: row['companionlocation'] for row in companions},
                'mounts': {row['mountid']: row['mountlocation'] for row in mounts}}

    def restore(self, saved):
        """Puts back a snapshot(): the settings table as it was, and every stored location that moved."""
        now = self.snapshot()
        statements = []
        if now['settings'] != saved['settings']:
            statements.append(('DELETE FROM settings', []))
            statements += [('INSERT INTO settings (setting,value) VALUES (?,?)', [name, value]) for name, value in saved['settings'].items()]
        for table, column, key in [('accounts', 'location', 'acctid'), ('companions', 'companionlocation', 'companionid'), ('mounts', 'mountlocation', 'mountid')]:
            for row, value in saved[table].items():
                if row in now[table] and now[table][row] != value:
                    statements.append((f'UPDATE {table} SET {column}=? WHERE {key}=?', [value, row]))
        if statements:
            self.batch(statements)

    @classmethod
    def settings(cls, values):
        """Stores (or, for None, removes) settings rows directly, as the fixture of a test."""
        statements = []
        for name, value in values.items():
            statements.append(('DELETE FROM settings WHERE setting=?', [name]))
            if value is not None:
                statements.append(('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)]))
        cls.batch(statements)

    def stored(self):
        """The core settings' rows, as stored: {key: value}."""
        rows = self.query('SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(self.keys)) + ')', self.keys)
        return {row['setting']: row['value'] for row in rows}

    def log_marker(self):
        return int(self.query('SELECT COALESCE(MAX(logid),0) AS n FROM gamelog')[0]['n'])

    def logged(self, marker):
        """The settings lines the game log gained after `marker`."""
        return [row['message'] for row in self.query("SELECT message FROM gamelog WHERE logid>? AND category='settings' ORDER BY logid", [marker])]

    def told(self, marker):
        """What the changesetting hook told modules after `marker`."""
        return [json.loads(row['message']) for row in self.query("SELECT message FROM gamelog WHERE logid>? AND category='fixturetold' ORDER BY logid", [marker])]

    def allow(self, url):
        """Opens the 1.1.2 nav filter for one address, as the project's other adversarial tests do, so that what refuses
        a request is the business boundary under test and not the filter."""
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:' + str(len(url)) + ':"' + url + '";b:1;}', self.staff])

    # The staff member's path ----------------------------------------------------------------------------------------

    def local(self, base, location):
        """A Location header, resolved against the page that sent it, as a path on this server."""
        origin = f'http://127.0.0.1:{self.port}/'
        absolute = urllib.parse.urljoin(origin + base, location)
        self.assertTrue(absolute.startswith(origin), absolute)
        return absolute[len(origin):]

    def follow(self, browser, path, data=None):
        """The request, then every redirect by its Location header, as a browser follows them: [(path, status, headers, body)]."""
        hops = []
        while True:
            status, headers, body = browser.request(path, data)
            hops.append((path, status, headers, body))
            if status not in (301, 302, 303, 307, 308):
                browser.at = body
                # Seth's own settings have a note that begins with the word (their page shows it since maintenance task 78b).
                self.assertNotRegex(body.replace('Warning: If a player', ''), ERROR, path)
                return hops
            self.assertLess(len(hops), 10, [hop[:2] for hop in hops])
            path, data = self.local(path, headers['Location']), None

    def form(self, body, action):
        """The fields a browser submits with the one form that posts to `action`: {name: value}."""
        forms = BrowserForms()
        forms.feed(body)
        found = [fields for target, fields in forms.forms if target == action]
        self.assertEqual(1, len(found), f'one form posting to {action}: ' + str([target for target, _ in forms.forms]))
        return dict(found[0])

    def values(self, body, group):
        """The values a group's form shows: {key: value}, its one-use fields left out."""
        return {name: value for name, value in self.form(body, save_to(group)).items() if name in self.labels}

    def link(self, body, prefix, exact=False):
        """The first address on the page that starts with `prefix` (or is `prefix`, with exact=True)."""
        parser = Links()
        parser.feed(body)
        found = next((address for address in parser.found if (address == prefix if exact else address.startswith(prefix))), None)
        self.assertIsNotNone(found, 'no link to ' + prefix + ': ' + text(body)[:800])
        return found

    def nav(self, body, path):
        """The page's own link to `path` (a nav link carries only the game's c= counter after it), as the page offers it."""
        parser = Links()
        parser.feed(body)
        found = next((address for address in parser.found if re.fullmatch(re.escape(path) + r'(?:\?c=[0-9A-Za-z-]+)?', address)), None)
        self.assertIsNotNone(found, 'no link to ' + path + ': ' + text(body)[:800])
        return found

    def press(self, browser, body, action, changes=None, button=None):
        """Presses a button of the form that posts to `action`, after typing `changes`: the hops of the POST."""
        fields = {**self.form(body, action), **(changes or {})}
        if button:
            fields[button[0]] = button[1]
        return self.follow(browser, action, fields)

    def to_settings(self, browser, body):
        """Settings by the links of the page this browser has open: the staff's menu, or, from a refusal that offers only the village, the village first."""
        body = browser.at
        if 'href="configuration.php' not in body:
            if 'href="superuser.php' not in body:
                body = self.follow(browser, self.link(body, 'village.php'))[-1][3]
            body = self.follow(browser, self.link(body, 'superuser.php'))[-1][3]
        hops = self.follow(browser, self.nav(body, 'configuration.php'))
        self.assertEqual((200, 'configuration.php'), (hops[-1][1], hops[-1][0].split('?')[0]), text(hops[-1][3])[:300])
        self.assertIn('<h1 class="rz-title">Settings</h1>', hops[-1][3])
        return hops[-1][3]

    def open_settings(self, login=STAFF):
        """Signs a staff member in through the home page's form and opens Settings by the links: (browser, body)."""
        browser = Browser(self.port)
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**self.form(home, 'login.php'), 'name': login, 'password': PASSWORD})
        self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
        return browser, self.to_settings(browser, hops[-1][3])

    def open_group(self, browser, body, group):
        """A group's page, by its row on Settings."""
        body = self.to_settings(browser, body)
        hops = self.follow(browser, self.link(body, page_of(group), exact=True))
        self.assertEqual((200, page_of(group)), (hops[-1][1], hops[-1][0]))
        self.assertIn(f'<h1 class="rz-title">{NAMES[group]}</h1>', hops[-1][3])
        return hops[-1][3]

    def save(self, browser, body, group, changes, said=None):
        """A group's page sent with `changes`, which save: the group's page again, by a 303, with one line. The page."""
        hops = self.press(browser, body, save_to(group), changes)
        self.assertEqual([(save_to(group), 303), (page_of(group), 200)], [hop[:2] for hop in hops], text(hops[-1][3])[:600])
        self.assertDone(hops[-1][3], said)
        return hops[-1][3]

    def assertDone(self, body, said):
        found = [html.unescape(line) for line in DONE.findall(body)]
        self.assertEqual(1, len(found), text(body)[:400])
        if said is not None:
            self.assertEqual(said, found[0])
        else:
            self.assertTrue(found[0].startswith('Saved: '), found[0])

    def refused(self, hops, group):
        """A refused save's page: why beside each setting, {key: line}, and the line at the top that links to each of them, no other."""
        path, status, headers, body = hops[-1]
        self.assertEqual((400, 1), (status, len(hops)), text(body)[:500])
        self.assertEqual('no-store', headers['Cache-Control'])
        self.assertIn(f'<h1 class="rz-title">{NAMES[group]}</h1>', body)
        self.assertEqual([], DONE.findall(body))
        lines = self.lines(body)
        wrong = {key: line['wrong'] for key, line in lines.items() if line['wrong'] is not None}
        [top] = TOP.findall(body)
        self.assertTrue(top.startswith('Nothing was saved. Look at: '), top)
        # The comma or the period after a name is in its link, so that it stays with it (maintenance task 78b).
        self.assertEqual([(f'#rz-set-{key}', self.labels[key], '.' if key == list(wrong)[-1] else ',') for key in wrong],
                         [(html.unescape(href), html.unescape(label), after) for href, label, after in re.findall(r'<a href="([^"]+)"><span>([^<]*)</span>(.)</a>', top)])
        for key, line in lines.items():
            told = re.search(r"aria-describedby='([^']*)'", line['control'])[1].split()
            self.assertEqual(key in wrong, f'rz-set-{key}-wrong' in told, key)
            self.assertEqual(key in wrong, " aria-invalid='true'" in line['control'], key)
            self.assertEqual(key in wrong, 'rz-badfield' in line['class'], key)
        return wrong

    def assertSmall(self, hops, status, said, group=None):
        """The small page, in the staff's frame, with the way back to the group."""
        body = hops[-1][3]
        self.assertEqual(status, hops[-1][1], text(body)[:400])
        self.assertRegex(body, SMALL)
        self.assertIn(said, text(body))
        self.assertIn('<body class="rz-page rz-staff"', body)
        way = page_of(group) if group else HOME
        self.assertIn(way, [re.sub(r'[?&]c=[0-9A-Za-z-]+\Z', '', html.unescape(href)) for href in re.findall(r'<a [^>]*href="([^"]+)"', content(body))], way)
        return body

    # Reading the page -----------------------------------------------------------------------------------------------

    def lines(self, body):
        """Each setting's line on a group's page, in its order: {key: its parts}; a key shown twice fails."""
        lines = {}
        for match in LINE.finditer(content(body)):
            self.assertNotIn(match[2], lines, match[2] + ' is shown twice')
            lines[match[2]] = {'class': match[1].split(), 'label': html.unescape(match[3]), 'marks': re.findall(r"'rz-smark'>([^<]*)<", match[4]), 'help': html.unescape(text(match[5])).strip(), 'markup': match[5],
                               'why': None if match[6] is None else html.unescape(match[6]), 'control': match[7], 'wrong': None if match[8] is None else html.unescape(match[8]), 'at': match.start()}
        self.assertEqual(content(body).count("id='rz-row-"), len(lines), 'a line the pattern does not read')
        return lines

    def folds(self, body):
        """The lines that open: {name: (open, a few words, what is in it)}."""
        found = {html.unescape(name): (bool(opened), html.unescape(said), inside) for _, opened, name, said, inside in FOLD.findall(content(body))}
        self.assertEqual(content(body).count("class='rz-fold rz-sline'"), len(found))
        return found

    def rows(self, body):
        """The rows of Settings: {name: (address, [its lines], whether in the color of a warning)}."""
        return {html.unescape(name): (html.unescape(href), [html.unescape(line) for line in re.findall(r'<small[^>]*>([^<]*)<', lines)], 'class="rz-risk"' in lines) for href, name, lines in WAY.findall(content(body))}

    def checklist(self, body):
        """The setup checklist: [(title, word, reason, href, link text)], in order."""
        inside = self.folds(body)['Setup Checklist'][2]
        lines = CHECK.findall(inside)
        self.assertEqual(inside.count('<li'), len(lines), inside)
        for _, _, bad, word, *_ in lines:
            self.assertEqual(bool(bad), word == 'Needs attention')
        return [(html.unescape(title), word, html.unescape(reason), html.unescape(href), html.unescape(label)) for title, reason, _, word, href, label in lines]

    def question(self, hops, group):
        """The question: its heading, [(label, from, to, [what it will do])] for each that asks, and the other changes' lines."""
        path, status, headers, body = hops[-1]
        self.assertEqual((200, 1), (status, len(hops)), text(body)[:500])
        self.assertEqual('no-store', headers['Cache-Control'])
        self.assertIn('<h1 class="rz-title">Settings</h1>', body)
        self.assertRegex(content(body), r'<a class="rz-wayout" href="' + re.escape(html.escape(page_of(group))) + r'"[^>]*>.*?' + re.escape(NAMES[group]))
        [(heading, inside)] = re.findall(r'<section class="rz-ask" aria-labelledby="rz-settings-question"><h2 id="rz-settings-question">([^<]*)</h2>(.*?)<form', body, re.S)
        asks, others, before = [], [], []
        for name, line in re.findall(r'<p(?: class="(rz-ask-name|rz-ask-also)")?>(.*?)</p>', inside):
            line = html.unescape(re.sub(r'</?strong>', '', line))
            if name == 'rz-ask-name':
                asks.append((*re.fullmatch(r'(?s)(.*?), from (.*) to (.*)', line).groups(), []))
            elif name:
                others.append(line)
            else:
                before.append(line)
                asks[-1][3].append(line)
        self.assertEqual('Nothing is saved yet.', before[-1])
        self.assertEqual(['Save It', 'Go Back'], re.findall(r'<button type="submit" class="button(?: rz-button-primary)?" name="decision" value="(?:confirm|cancel)">([^<]*)</button>', body))
        self.assertEqual('Save This Change?' if len(asks) + len(others) == 1 else 'Save These Changes?', heading)
        return asks, others

    def age_count(self, key, new, old):
        """The count line the confirmation of `oldmail` or `expirecontent` must show, counted here as daily maintenance
        deletes (lib/newday/newday_runonce.php, lib/retention.php): what is older than the new limit, and than the current
        one. Also how many more the new limit deletes."""
        def older(table, column, days):
            return int(self.query(f'SELECT COUNT(*) AS n FROM {table} WHERE {column}<DATE_SUB(NOW(),INTERVAL ? DAY)', [days])[0]['n'])
        plural = (lambda n, one, many: f'{n:,} ' + (one if n == 1 else many))
        if key == 'oldmail':
            total = int(self.query('SELECT COUNT(*) AS n FROM mail')[0]['n'])
            at_new, at_old = older('mail', 'sent', new), older('mail', 'sent', old)
            # Maintenance task 14: "that is 0 of the 0 messages players have now" (it read "0 messages of the 0 players").
            return (f'At its next run that is {at_new:,} of the {plural(total, "message", "messages")} players have now'
                    f' ({at_old:,} at the current setting).'), at_new - at_old
        # What was said in the open stays (maintenance task 96), so only closed places' lines count.
        closed = "(SELECT * FROM commentary WHERE section NOT IN ('village','inn','gardens','motd','waiting','darkhorse') AND section NOT LIKE 'village-%') closed"
        comments, news = older(closed, 'postdate', new), older('news', 'newsdate', new)
        comments_now, news_now = older(closed, 'postdate', old), older('news', 'newsdate', old)
        return (f'At its next run that is {plural(comments, "comment", "comments")} said at closed places and {plural(news, "news line", "news lines")}'
                f' ({comments_now:,} and {news_now:,} at the current setting).'), comments - comments_now

    def shown(self, key, value):
        """A value as the question shows it: a choice's words."""
        return CSP_CHOICES[value] if key == 'csp_mode' else {'0': 'No later', '3600': '1 hour'}.get(value, value) if key == 'gameoffsetseconds' else value

    # The pages -------------------------------------------------------------------------------------------------------

    def test_settings_is_the_find_ten_rows_and_three_lines_that_open(self):
        """Settings: the find, a row for each of the ten groups, each the way in, and three lines that open; nothing under "This page", no
        setting's box, and no script or style of its own. (Before: one form with every setting under a list of ten groups.)"""
        browser, body = self.open_settings()
        main = content(body)
        self.assertEqual([name for _, name in GROUPS], self.titles, 'the layout declares the ten groups')
        rows = self.rows(body)
        self.assertEqual([(name, page_of(group)) for group, name in GROUPS], [(name, address) for name, (address, _, _) in rows.items()])
        self.assertTrue(all(len(lines) == 1 and lines[0] for _, lines, _ in rows.values()), rows)
        self.assertEqual(['Setup Checklist', 'Updates', "The Modules' Settings"], list(self.folds(body)))
        self.assertLess(main.index('role="search"'), main.index('<ul class="rz-topics">'))
        self.assertLess(main.index('<ul class="rz-topics">'), main.index("class='rz-fold rz-sline'"))
        self.assertNotIn('rz-pagenav', body)
        self.assertNotIn('rz-set-', main.replace('#rz-set-', ''))
        self.assertNotRegex(body, INLINE)
        self.assertRegex(main, r'<label for="rz-find-find">Find a setting, such as mail or day</label><input type="search" name="find" id="rz-find-find" maxlength="200" value="">')
        for group, _ in GROUPS:
            with self.subTest(group=group):
                self.assertNotRegex(self.open_group(browser, body, group), INLINE)

    def test_every_setting_once_in_its_group_with_label_and_help(self):
        """Every setting on exactly one group's page, with its label tied to its box and its help and nothing else; the nine that ask say so in their
        help; no key on the page; every heading and every note the layout declares, where it stands; the ways out."""
        self.settings({'account_mail': '0'})
        browser, body = self.open_settings()
        seen, headings, notes = {}, [], []
        for group, name in GROUPS:
            page = self.open_group(browser, body, group)
            main = content(page)
            self.assertRegex(main, r'<a class="rz-wayout" href="configuration\.php"[^>]*>.*?Settings')
            lines = self.lines(page)
            self.assertEqual(HELD[group], len(lines))
            self.assertEqual([key for key in self.keys if self.where[key] == group], list(lines), 'in the order they are declared')
            for key, line in lines.items():
                self.assertNotIn(key, seen, key + ' is on two pages')
                seen[key] = group
                self.assertEqual(self.labels[key], line['label'])
                self.assertTrue(line['help'], key)
                self.assertEqual(1, page.count(f'id="rz-set-{key}"'), 'the label names one box')
                self.assertIn(f"rz-set-{key}-help", re.search(r"aria-describedby='([^']+)'", line['control'])[1].split(), 'the help is tied to the box')
                self.assertEqual(0 if self.kinds[key] == 'locked' else 1, len(re.findall(r'\sname="' + key + '"', page)), key)
                self.assertEqual(key in DANGEROUS, line['help'].endswith('Asks you first, and shows what changes.'), key)
                self.assertNotIn('Asks first', page)
            self.assertNotIn('<code>', main)
            headings += re.findall(r"<div class='rz-shead'><h2>([^<]*)</h2>", main) if group != 'play' else list(self.folds(page))
            notes += re.findall(r'<p class="rz-snote rz-sset-note">([^<]*)</p>', main)
        self.assertEqual(sorted(self.keys), sorted(seen))
        self.assertEqual(127, len(seen))
        self.assertEqual(self.subtitles, [html.unescape(heading) for heading in headings])
        self.assertTrue(all(heading == heading[:1].upper() + heading[1:] and all(word[0].isupper() or word in ('and', 'of', 'the') for word in heading.split()) for heading in self.subtitles + self.titles))
        self.assertEqual(self.notes, [html.unescape(note) for note in notes])
        self.assertEqual({'spaceinname': 'accounts', 'allowoddadminrenames': 'accounts', 'selfdelete': 'accounts', 'LOGINTIMEOUT': 'security', 'innfee': 'play', 'mailfromname': 'server'},
                         {key: seen[key] for key in ('spaceinname', 'allowoddadminrenames', 'selfdelete', 'LOGINTIMEOUT', 'innfee', 'mailfromname')})
        self.assertEqual(['New days in a real day', 'Start each day later by'], [self.labels[key] for key in ('daysperday', 'gameoffsetseconds')])

    def test_every_setting_is_stored_logged_and_told_as_the_one_form_did(self):
        """Each of the 126 settings of that form, changed on its group's page: what is stored, the line in the game log and what the changesetting hook is
        told are, byte for byte, what the one form of ee0e577 gave for the same change; the nine that ask did, and do; every other row is as it was.
        And linklevel, which was Thornquill's Gallery's until maintenance task 98, in the same way."""
        before = json.loads((ROOT / 'tests' / 'fixtures' / 'settings-saved-ee0e577.json').read_text())
        before['settings']['linklevel'] = {'sent': '7', 'stored': '7', 'asked': False, 'logged': ['`@Changed core setting `^linklevel`@ from `#5`@ to `&7`0'], 'told': [{'module': 'core', 'setting': 'linklevel', 'old': '5', 'new': '7'}]}
        self.assertEqual(sorted(self.keys), sorted(before['settings']))
        self.assertEqual(sorted(DANGEROUS), sorted(key for key, row in before['settings'].items() if row['asked']))
        self.settings(before['start'])
        self.settings({'villagename': 'Degolburg', 'daysperday': '4', 'gameoffsetseconds': '0', **{key: row['told'][0]['old'] for key, row in before['settings'].items() if key != 'requirevalidemail'}})
        start = self.snapshot()
        browser, home = self.open_settings()
        page, on = None, None
        for key, was in before['settings'].items():
            with self.subTest(setting=key):
                group = self.where[key]
                if key == 'requirevalidemail':
                    self.settings(self.mail_on())
                    page = None
                if page is None or group != on:
                    page, on = self.open_group(browser, page or home, group), group
                stored, marker = self.stored(), self.log_marker()
                hops = self.press(browser, page, save_to(group), {key: was['sent']})
                asked = 'id="rz-settings-question"' in hops[-1][3]
                self.assertEqual(was['asked'], asked)
                if asked:
                    self.assertEqual((stored, [], []), (self.stored(), self.logged(marker), self.told(marker)))
                    hops = self.press(browser, hops[-1][3], confirm_to(group), button=('decision', 'confirm'))
                self.assertEqual((page_of(group), 200), hops[-1][:2])
                self.assertDone(hops[-1][3], f'Saved: {self.labels[key]}.')
                now = self.stored()
                self.assertEqual(was, {'sent': was['sent'], 'stored': now[key], 'asked': asked, 'logged': self.logged(marker), 'told': self.told(marker)})
                self.assertEqual({k: v for k, v in stored.items() if k != key}, {k: v for k, v in now.items() if k != key})
                if key in ('villagename', 'innname', 'serverlanguages', 'csp_mode', 'daysperday', 'gameoffsetseconds'):
                    self.restore(start)
                    page = None
                else:
                    page = hops[-1][3]

    def test_an_ordinary_change_saves_and_logs(self):
        """A setting that does not ask first saves at once: 303 to the group's page, one line on what was saved, which a second look no longer has;
        what several changes say; and nothing changed."""
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'play')
        shown, stored = self.values(page, 'play'), self.stored()
        marker = self.log_marker()
        page = self.save(browser, page, 'play', {'turns': '11' if shown['turns'] != '11' else '12'}, 'Saved: Forest fights per day.')
        new = self.stored()['turns']
        self.assertEqual({**stored, 'turns': new}, self.stored())
        self.assertEqual([LOG.format(key='turns', old=stored['turns'], new=new)], self.logged(marker))
        self.assertEqual({**shown, 'turns': new}, self.values(page, 'play'), 'nothing else the form shows changed')
        self.assertEqual([], DONE.findall(self.open_group(browser, page, 'play')))
        page = self.open_group(browser, page, 'play')
        page = self.save(browser, page, 'play', {'turns': '13', 'pvp': '0'}, 'Saved: Forest fights per day and 1 more.')
        page = self.save(browser, page, 'play', {'pvpday': '4', 'turns': '14', 'pvp': '1'}, 'Saved: Forest fights per day and 2 more.')
        stored, marker = self.stored(), self.log_marker()
        self.save(browser, page, 'play', {}, 'Nothing was changed.')
        self.assertEqual((stored, [], []), (self.stored(), self.logged(marker), self.told(marker)))

    # The groups' rows, the three lines and the checklist ---------------------------------------------------------------

    def mail_on(self):
        """Account mail on, with its test mail confirmed."""
        fingerprint = hashlib.sha256((SERVER_URL + '\n' + SENDER.lower()).encode()).hexdigest()
        return {'serverurl': SERVER_URL, 'gameadminemail': SENDER, 'account_mail': '1', 'requirevalidemail': '0', 'account_mail_proof': json.dumps({'time': '2026-11-12 10:00:00', 'acctid': self.staff, 'fp': fingerprint})}

    def good(self):
        stamp = time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime())
        return {'serverurl': SERVER_URL, 'gameadminemail': SENDER, 'maintenance_last_run': json.dumps({'time': stamp, 'path': 'cli', 'result': 'complete'}), 'csp_mode': 'enforce',
                'sourceurl': 'https://example.org/source.git', 'account_mail': '0', 'update_check': '1', 'update_check_last': None}

    def test_a_groups_row_says_what_needs_you_or_one_fact(self):
        """Each group's line: with nothing needed one fact from what is stored; with something, how many of the checklist's lines name one of its settings, in
        the color of a warning. A line of the checklist that names no setting counts in no group."""
        self.settings({**self.good(), 'allowcreation': '1', 'signup_hourly': '5', 'soap': '1', 'oldmail': '14', 'villagename': 'Degolburg', 'innname': "The Boar's Head Inn", 'daysperday': '4', 'turns': '10',
                       'mininterest': '1', 'maxinterest': '10', 'serverlanguages': 'en,English'})
        browser, body = self.open_settings()
        facts = {'server': 'All good', 'security': 'All good', 'accounts': 'Open, 5 an hour from one address', 'chat': 'Rude words filtered, mail kept 14 days', 'names': "Degolburg, The Boar's Head Inn", 'day': '4 new days a day',
                 'play': '10 forest fights a day', 'economy': 'Bank interest 1% to 10%', 'housekeeping': 'What gets deleted, and when', 'languages': 'English'}
        said = lambda body: {group: self.rows(body)[name][1:] for group, name in GROUPS}
        self.assertEqual({group: ([fact], False) for group, fact in facts.items()}, said(body))
        cases = [({'allowcreation': '0', 'soap': '0', 'oldmail': '1', 'daysperday': '1', 'gameoffsetseconds': '0', 'turns': '1', 'mininterest': '0', 'serverlanguages': 'en,English,de,Deutsch', 'villagename': '`%Moss <b>'},
                  {'accounts': 'Closed to new players', 'chat': 'Rude words not filtered, mail kept 1 day', 'day': '1 new day a day', 'play': '1 forest fight a day', 'economy': 'Bank interest 0% to 10%', 'languages': 'English, Deutsch',
                   'names': "Moss <b>, The Boar's Head Inn"}, {}),
                 # The numbers the game uses, where the stored ones are outside their range.
                 ({'allowcreation': '1', 'signup_hourly': '900', 'oldmail': '0'}, {'accounts': 'Open, 100 an hour from one address'}, {}),
                 ({'serverurl': 'http://game.example.org/'}, {}, {'server': '1 thing needs you'}),
                 ({'gameadminemail': '', 'sourceurl': 'nowhere', 'update_check': '0', 'csp_mode': 'off'}, {}, {'server': '4 things need you', 'security': '1 thing needs you'}),
                 # Maintenance and account mail are no setting's.
                 ({**self.good(), 'maintenance_last_run': None, 'account_mail': '1', 'account_mail_proof': None}, {}, {'server': None, 'security': None}),
                 # A newer release leads to the updates.
                 ({'account_mail': '0', 'update_check_last': json.dumps({'time': '2026-12-01 00:00:00', 'result': 'ok', 'latest': '9.9.9', 'url': 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v9.9.9'})}, {}, {})]
        wanted = {group: ([fact], False) for group, fact in facts.items()}
        for values, changed, needs in cases:
            with self.subTest(stored=values):
                self.settings(values)
                body = self.to_settings(browser, body)
                wanted.update({group: ([fact], False) for group, fact in changed.items()})
                wanted.update({group: ([need or facts[group]], need is not None) for group, need in needs.items()})
                self.assertEqual(wanted, said(body))

    def test_setup_checklist_says_passing_or_needs_attention_and_why(self):
        """Each line of the checklist from what the game stores, passing or needing attention for the right reason, with its link to its setting's own
        place or its page. The setting says so beside its label, with that reason. The line that holds them stands open while one needs attention."""
        browser, body = self.open_settings()
        now = time.time()
        stamp = (lambda seconds_ago: time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(now - seconds_ago)))
        release = 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v'
        fingerprint = hashlib.sha256((SERVER_URL + '\n' + SENDER.lower()).encode()).hexdigest()
        NEWER = 'This server runs the latest release'
        cases = [
            ('everything needs attention', {
                'serverurl': 'http://game.example.org/', 'gameadminemail': 'postmaster@localhost.com', 'maintenance_last_run': None,
                'csp_mode': 'report-only', 'sourceurl': 'ftp://example.org/source', 'account_mail': '1', 'account_mail_proof': None,
                'update_check': '0', 'update_check_last': None}, [
                ('The game address is https', 'Needs attention', 'It is http://game.example.org/: account mail needs an https:// address, and every link in mail would use this one.'),
                ('The sender address is your own', 'Needs attention', 'It is still the shipped default, postmaster@localhost.com: account mail refuses it, and mail from it is likely refused or lost.'),
                ('Daily maintenance ran recently', 'Needs attention', 'Daily maintenance has not run yet: run cron.php on a schedule, or turn on web maintenance.'),
                ('The Content Security Policy is enforced', 'Needs attention', 'It is Report only: browsers block nothing and only report what Enforce would block.'),
                ('The source code address is set', 'Needs attention', "It is not set, or not an http or https address, so View PHP Source opens the project's own source."),
                ('Account mail is off, or on with a confirmed test mail', 'Needs attention',
                 'Switched on but stopped: the game address is not https; the sender address is the default or not valid; no test mail has been confirmed.'),
                ('The update check is on', 'Needs attention', 'It is off: this server does not ask for new releases, so a fix can go unnoticed.')]),
            ('everything passes', {
                'serverurl': SERVER_URL, 'gameadminemail': SENDER, 'maintenance_last_run': json.dumps({'time': stamp(3600), 'path': 'cli', 'result': 'complete'}),
                'csp_mode': 'enforce', 'sourceurl': 'https://example.org/source.git', 'account_mail': '0', 'update_check': '1',
                'update_check_last': json.dumps({'time': stamp(7200), 'result': 'ok', 'latest': '1.0.0', 'url': release + '1.0.0'})}, [
                ('The game address is https', 'Passing', f'It is {SERVER_URL}, and every link in mail uses it.'),
                ('The sender address is your own', 'Passing', f'Mail from the game is sent from {SENDER}.'),
                ('Daily maintenance ran recently', 'Passing', f'The last run, at {stamp(3600)} UTC, was complete.'),
                ('The Content Security Policy is enforced', 'Passing', "Browsers run only the game's own script and style files."),
                ('The source code address is set', 'Passing', 'View PHP Source opens https://example.org/source.git.'),
                ('Account mail is off, or on with a confirmed test mail', 'Passing', 'Off: password recovery and address checks by mail are not offered.'),
                ('The update check is on', 'Passing', f'The last check, at {stamp(7200)} UTC, found this server up to date.')]),
            ('the other reasons', {
                'serverurl': '', 'gameadminemail': 'not an address', 'maintenance_last_run': json.dumps({'time': stamp(2 * 86400), 'path': 'web', 'result': 'complete'}),
                'csp_mode': 'off', 'sourceurl': 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection', 'account_mail': '0', 'update_check': '1',
                'update_check_last': json.dumps({'time': stamp(600), 'result': 'failed', 'stage': 'connect', 'reason': 'The release server could not be reached'})}, [
                ('The game address is https', 'Needs attention', 'No game address is set, so mail can hold no link to the game.'),
                ('The sender address is your own', 'Needs attention', 'It is not a valid address, so account mail refuses it.'),
                ('Daily maintenance ran recently', 'Needs attention', f'The last run was at {stamp(2 * 86400)} UTC, more than a game day (6 hours) and an hour ago: check its schedule.'),
                ('The Content Security Policy is enforced', 'Needs attention', 'It is Off: pages send no policy.'),
                ('The source code address is set', 'Passing', "View PHP Source opens the project's own source: right while you run the game unchanged."),
                ('Account mail is off, or on with a confirmed test mail', 'Passing', 'Off: password recovery and address checks by mail are not offered.'),
                ('The update check is on', 'Needs attention', f'The last check, at {stamp(600)} UTC, failed: The release server could not be reached.')]),
            ('account mail on, a failed run, a newer release', {
                'serverurl': SERVER_URL, 'gameadminemail': SENDER, 'maintenance_last_run': json.dumps({'time': stamp(300), 'path': 'cli', 'result': 'failed'}),
                'csp_mode': 'enforce', 'account_mail': '1', 'account_mail_proof': json.dumps({'time': '2026-11-12 10:00:00', 'acctid': self.staff, 'fp': fingerprint}),
                'update_check': '1', 'update_check_last': json.dumps({'time': stamp(900), 'result': 'ok', 'latest': '9.9.9', 'url': release + '9.9.9'})}, [
                ('Daily maintenance ran recently', 'Needs attention', f'The last run, at {stamp(300)} UTC, failed (see the PHP error log).'),
                ('Account mail is off, or on with a confirmed test mail', 'Passing', 'On, with a test mail confirmed on 2026-11-12 10:00:00 UTC.'),
                # Maintenance task 74: a newer release needs attention, and its line leads to the Updates section beside it.
                (NEWER, 'Needs attention', f'The last check, at {stamp(900)} UTC, found Resurrection 9.9.9, newer than this server (see Updates).')]),
            ('no check yet, a run already done', {
                'maintenance_last_run': json.dumps({'time': stamp(60), 'path': 'web', 'result': 'already-complete'}), 'update_check': '1', 'update_check_last': None}, [
                ('Daily maintenance ran recently', 'Passing', f'The last run, at {stamp(60)} UTC, was already done for that game day.'),
                ('The update check is on', 'Passing', 'No check has run yet: the first comes with daily maintenance.')]),
        ]
        links = {'The game address is https': ('serverurl', 'Set the game address'),
                 'The sender address is your own': ('gameadminemail', 'Set the sender address'),
                 'Daily maintenance ran recently': ('configuration.php?op=webcron', 'Open Web Maintenance'),
                 'The Content Security Policy is enforced': ('csp_mode', 'Change the policy'),
                 'The source code address is set': ('sourceurl', 'Set the source code address'),
                 'Account mail is off, or on with a confirmed test mail': ('configuration.php?op=accountmail', 'Open Account Mail'),
                 'The update check is on': ('update_check', 'Change the update check')}
        place = lambda key: f'configuration.php?group={self.where[key]}&set={key}#rz-row-{key}' if key in self.where else key
        for name, values, expected in cases:
            with self.subTest(case=name):
                self.settings(values)
                body = self.to_settings(browser, body)
                lines = self.checklist(body)
                newer = '9.9.9' in (values.get('update_check_last') or '')
                self.assertEqual(list(links)[:-1] + [NEWER if newer else 'The update check is on'], [line[0] for line in lines])
                found = {title: (word, reason) for title, word, reason, _, _ in lines}
                for title, word, reason in expected:
                    self.assertEqual((word, reason), found[title], title)
                needs = [line for line in lines if line[1] == 'Needs attention']
                opened, few, _ = self.folds(body)['Setup Checklist']
                self.assertEqual((bool(needs), {0: 'All good', 1: '1 thing needs you'}.get(len(needs), f'{len(needs)} things need you')), (opened, few))
                asks = {}
                for title, word, reason, href, label in lines:
                    key, words = links[title] if title != NEWER else ('#rz-update-title', 'See Updates')
                    self.assertEqual((place(key), words), (href, label))
                    if title == NEWER:
                        self.assertIn('<details class=\'rz-fold rz-sline\' id="rz-update-title" open>', body)
                    if key in self.where:
                        asks[key] = reason if word == 'Needs attention' else None
                for group in ('server', 'security'):
                    page = self.open_group(browser, body, group)
                    for key, line in self.lines(page).items():
                        self.assertEqual((['Needs attention'], asks[key]) if asks.get(key) else ([], None), (line['marks'], line['why']), key)
                        self.assertEqual(bool(asks.get(key)), f'rz-set-{key}-why' in line['control'], 'the reason is tied to the box')
        # The two pages the checklist links open from it.
        for address in ('configuration.php?op=webcron', 'configuration.php?op=accountmail'):
            body = self.to_settings(browser, body)
            hops = self.follow(browser, self.link(body, address, exact=True))
            self.assertEqual((200, address), (hops[-1][1], hops[-1][0]))
            body = hops[-1][3]

    def test_the_updates_line_and_when_it_stands_open(self):
        """"Updates": a few words on how it is, open while the check is off, its last one failed or a newer release is out."""
        browser, body = self.open_settings()
        check = lambda **fields: json.dumps({'time': '2026-12-01 00:00:00', 'result': 'ok', 'latest': '1.0.0', 'url': 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v1.0.0', **fields})
        newer = {'latest': '9.9.9', 'url': 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v9.9.9'}
        for values, opened, few, inside in [({'update_check': '0', 'update_check_last': None}, True, 'The check is off', 'Off. The game makes no connection to check for updates.'),
                                            ({'update_check': '1'}, False, 'No check has run yet', 'Last check none yet'),
                                            ({'update_check_last': check()}, False, 'Up to date', 'the latest release is 1.0.0. This server is up to date.'),
                                            ({'update_check_last': check(**newer)}, True, 'Resurrection 9.9.9 is out', 'Resurrection 9.9.9 is available.'),
                                            ({'update_check_last': check(result='failed', stage='connect', reason='The release server could not be reached')}, True, 'The last check failed', 'failed at the connect stage: The release server could not be reached.')]:
            with self.subTest(stored=values):
                self.settings(values)
                body = self.to_settings(browser, body)
                found = self.folds(body)['Updates']
                self.assertEqual((opened, few), found[:2])
                self.assertIn(inside, text(found[2]))
                self.assertIn('<a href="configuration.php?group=server&amp;set=update_check#rz-row-update_check">Check for new releases once a day</a>, under Server and Mail.', found[2])

    def test_the_modules_settings_are_a_line_that_opens_by_kind(self):
        """"The Modules' Settings": closed, with how many there are, and in it, under their kinds, every module that has settings, one that is off too; for staff
        with the settings' flag alone, and each that is on opens for them. One that is off is a row that leads nowhere for them, and the way in for staff who
        manage modules (maintenance task 78b; until then it led them to a refusal)."""
        flag = int(self.php_eval("require getenv('ROOT') . '/lib/constants.php'; echo SU_EDIT_CONFIG;"))
        self.account('GsConfigOnly', superuser=flag)
        # All of them on but one.
        was = self.query("SELECT modulename,active FROM modules WHERE infokeys LIKE '%|settings|%' ORDER BY modulename")
        self.addCleanup(self.batch, [('UPDATE modules SET active=? WHERE modulename=?', [int(row['active']), row['modulename']]) for row in was])
        self.batch([('UPDATE modules SET active=? WHERE modulename=?', [int(row is not was[1]), row['modulename']]) for row in was])
        rows = self.query("SELECT modulename,formalname,category,active FROM modules WHERE infokeys LIKE '%|settings|%' ORDER BY category,formalname")
        kinds = {}
        for row in rows:
            kinds.setdefault(f'{row["category"]} Modules', []).append((row['formalname'], 'configuration.php?op=modulesettings&module=' + row['modulename'], int(row['active']) == 0))
        for login in (STAFF, 'GsConfigOnly'):
            with self.subTest(staff=login):
                browser, body = self.open_settings(login)
                opened, few, inside = self.folds(body)["The Modules' Settings"]
                self.assertEqual((False, f'{len(rows)} modules'), (opened, few))
                found = {html.unescape(kind): [(html.unescape(name), html.unescape(href), bool(off)) for href, name, off in re.findall(r"<li class='rz-srow(?: rz-srow-in)?'>(?:<a class='rz-srow-text' href=\"([^\"]+)\">|<div class='rz-srow-text'>)<b>([^<]*)</b>(<small>Turned off</small>)?</(?:a|div)></li>", its)]
                         for kind, its in re.findall(r'<h3 class="rz-skind">([^<]*)</h3>(.*?</ul>)', inside)}
                leads = lambda address, off: '' if off and login == 'GsConfigOnly' else address
                self.assertEqual({kind: [(name, leads(address, off), off) for name, address, off in its] for kind, its in kinds.items()}, found)
                self.assertEqual(sum(map(len, kinds.values())), inside.count("<li class='rz-srow"), 'every row was read')
        # The one that is off opens for staff who manage modules, as before.
        self.assertEqual([was[1]['modulename']], [row['modulename'] for row in rows if int(row['active']) == 0])
        for _, address, off in [row for its in kinds.values() for row in its]:
            if off:
                manager, page = self.open_settings()
                self.assertEqual(200, self.follow(manager, self.link(page, address, exact=True))[-1][1])
                continue
            hops = self.follow(browser, self.link(body, address, exact=True))
            self.assertEqual((200, address), (hops[-1][1], hops[-1][0]))
            page = hops[-1][3]
            # They may not open Modules, so the page belongs to Settings for them, whose way out it has.
            self.assertRegex(page, r'<a href="configuration\.php\?c=[0-9A-Za-z-]+"[^>]*aria-current="page"')
            self.assertRegex(page, r'<a class="rz-wayout" href="configuration\.php"[^>]*>.*?<span class="rz-wayout-label">Settings</span></a>')
            self.assertIn(html.escape(address) + '&amp;save=1', page)
            body = self.to_settings(browser, page)

    def test_the_other_settings_pages_have_no_list_of_their_own(self):
        """Web Maintenance, Account Mail and a module's settings had one closed "Module settings (N)" list each under "This page", after Settings, Web
        maintenance and Account mail, from maintenance task 17 to 78b. The three are entries of the menu on each of them, and every module the list held is
        a row in Settings' one line, and on Modules, both one press away."""
        browser, body = self.open_settings()
        inside = self.folds(body)["The Modules' Settings"][2]
        expected = [html.unescape(href) for href in re.findall(r"<a class='rz-srow-text' href=\"(configuration\.php\?op=modulesettings&amp;module=[A-Za-z0-9_]+)\">", inside)]
        self.assertEqual({row['modulename'] for row in self.query("SELECT modulename FROM modules WHERE infokeys LIKE '%|settings|%'")}, {address.rpartition('=')[2] for address in expected})
        self.assertGreater(len(expected), 1)
        module = expected[0].rpartition('=')[2]
        name = self.query('SELECT formalname FROM modules WHERE modulename=?', [module])[0]['formalname']
        pages = [('Settings', body)]
        for path, title in ((expected[0], name), ('configuration.php?op=webcron&', 'Web Maintenance'), ('configuration.php?op=accountmail&', 'Account Mail'), ('modules.php?c=', 'Modules')):
            hops = self.follow(browser, self.link(pages[-1][1], path, exact=path == expected[0]))
            self.assertEqual(200, hops[-1][1])
            pages.append((title, hops[-1][3]))
        for title, page in pages:
            with self.subTest(page=title):
                self.assertEqual([title], [html.unescape(found) for found in re.findall(r'<h1 class="rz-title">([^<]*)</h1>', page)])
                self.assertNotIn('rz-pagenav', page)
                self.assertNotIn('rz-navmore', page)
                nav = page[page.index('<nav class="rz-staffnav"'):]
                nav = nav[:nav.index('</nav>')]
                entries = [re.sub(r'[?&]c=[0-9A-Za-z-]+', '', html.unescape(href)) for href in re.findall(r'<a href="([^"]+)"', nav)]
                for address in ('configuration.php', 'configuration.php?op=webcron', 'configuration.php?op=accountmail', 'modules.php'):
                    self.assertEqual(1, entries.count(address), address)
        self.assertLessEqual(set(expected), {html.unescape(href) for href in re.findall(r"<a class='rz-srow-text' href=\"([^\"]*)\">", pages[-1][1])})

    def test_the_three_lines_for_staff_with_each_flag(self):
        """Settings opens for the settings' flag, whatever else an account has, with all three lines; for no other flag, a megauser's by itself among them."""
        flags = json.loads(self.php_eval("require getenv('ROOT') . '/lib/constants.php'; echo json_encode(array_filter(get_defined_constants(true)['user'], fn($n) => str_starts_with($n, 'SU_') && $n !== 'SU_DOESNT_GIVE_GROTTO', ARRAY_FILTER_USE_KEY));"))
        config = flags['SU_EDIT_CONFIG']
        client = Browser(self.port)
        acctid = self.account('GsFlags', superuser=config)
        client, body = self.open_settings('GsFlags')
        for name, flag in flags.items():
            if flag & (flag - 1) or flag <= 0:
                continue
            with self.subTest(flag=name):
                for held in (flag, flag | config):
                    self.query('UPDATE accounts SET superuser=?,allowednavs=? WHERE acctid=?', [held, 'a:1:{s:17:"configuration.php";b:1;}', acctid])
                    status, _, body = client.request(HOME)
                    self.assertEqual(200 if held & config else 403, status)
                    if status == 200:
                        self.assertEqual(['Setup Checklist', 'Updates', "The Modules' Settings"], list(self.folds(body)))

    # The find ----------------------------------------------------------------------------------------------------------

    def find(self, browser, body, words):
        """What is sought from Settings: a POST that answers with the address that has the words. (the address, the page)"""
        hops = self.press(browser, self.to_settings(browser, body), FIND, {'find': words})
        self.assertEqual([303, 200], [hop[1] for hop in hops])
        return hops[-1][0], hops[-1][3]

    def test_the_find(self):
        """Every word typed is in a setting's label, its help or its key, whatever the capitals: a row for each such setting, with what it is set to in the words the page
        uses, its group and its key. Nothing found says so. "Show Every Group" takes the find away."""
        long = 'A long text, with `%colors`0 and <b>markup</b>, that goes on and on, past what a row has room for.'
        self.settings({'account_mail': '0', 'loginbanner': long, 'gameoffsetseconds': '5400', 'turns': '10', 'csp_mode': 'report-only', 'impressum': ''})
        browser, body = self.open_settings()
        source = {key: (line['label'] + '\n' + line['help'] + '\n' + key).lower() for group, _ in GROUPS for key, line in self.lines(self.open_group(browser, body, group)).items()}
        # The words a locked setting's help ends in lead elsewhere, and are not its own.
        source['requirevalidemail'] = source['requirevalidemail'].split(' open the account mail page')[0] + '\nrequirevalidemail'
        for words in ('Forest fights per day', 'fights DAY', 'tinyint', 'forestgemchance', 'FORESTGEM', 'mail', 'mail delete', 'asks you first', '  day   real ', 'percent (', '%', 'é', 'sign-in', '<b>', '"><script>alert(1)</script>', 'W' * 200, "'", '\\', 'a'):
            with self.subTest(find=words):
                address, page = self.find(browser, body, words)
                wanted = [key for key in self.keys if all(word in source[key] for word in words.lower().split())]
                rows = self.rows(page)
                self.assertEqual([f'configuration.php?group={self.where[key]}&set={key}#rz-row-{key}' for key in wanted], [href for href, _, _ in rows.values()])
                self.assertEqual([self.labels[key] for key in wanted], list(rows))
                self.assertEqual([f'{NAMES[self.where[key]]} · {key}' for key in wanted], [lines[1] for _, lines, _ in rows.values()])
                self.assertEqual(not wanted, "<p class='rz-snote'>Nothing has those words.</p>" in page)
                self.assertEqual('configuration.php?find=' + urllib.parse.quote(' '.join(words.split()), safe='~'), address)
                self.assertIn(f'value="{php_escape(" ".join(words.split()))}"', page)
                self.assertRegex(content(page), r'<a class="button" href="configuration\.php">Show Every Group</a>')
                self.assertNotIn('<script>alert', page)
                body = page
        _, page = self.find(browser, body, 'gameoffsetseconds')
        self.assertEqual(['1 hour 30 minutes', 'Game Day · gameoffsetseconds'], self.rows(page)['Start each day later by'][1])
        self.assertEqual({'turns': '10', 'csp_mode': 'Report only', 'impressum': '(empty)', 'pvp': 'Yes', 'requirevalidemail': 'No', 'loginbanner': 'A long text, with `%colors`0 and <b>markup</b>, that goes on...'},
                         {key: self.rows(self.find(browser, page, key)[1])[self.labels[key]][1][0] for key in ('turns', 'csp_mode', 'impressum', 'pvp', 'requirevalidemail', 'loginbanner')})
        # Nothing typed, and more than the box holds.
        self.assertEqual((HOME, 10), (lambda found: (found[0], len(self.rows(found[1]))))(self.find(browser, page, ' \t ')))
        address, page = self.find(browser, page, 'x' * 5000)
        self.assertEqual('configuration.php?find=' + 'x' * 200, address)
        body = self.follow(browser, self.link(page, HOME, exact=True))[-1][3]
        self.assertEqual(10, len(self.rows(body)))
        # A find is the form's: a GET, a list in place of the words, and no token.
        self.allow(FIND)
        self.assertSmall([(FIND, *browser.request(FIND))], 405, 'Use the buttons on the page. Nothing was changed.')
        body = self.to_settings(browser, self.follow(browser, HOME)[-1][3])
        token = self.form(body, FIND)['csrf_token']
        self.assertSmall(self.follow(browser, FIND, {'csrf_token': token, 'find[]': 'x'}), 400, CHANGED_FORM)
        self.allow(FIND)
        self.assertEqual(403, browser.request(FIND, {'find': 'mail'})[0])

    def test_a_row_leads_to_the_setting_with_its_line_open(self):
        """A row of the find, and every other link to a setting, leads to its group's page at the setting's line, which stands open in Gameplay while every other is closed.
        A locked one is there too. A group or a setting there is not, and one of another group's, is refused on the small page."""
        self.settings({'account_mail': '0'})
        browser, body = self.open_settings()
        for key in ('innfee', 'requirevalidemail', 'turns', 'gameoffsetseconds', 'impressum'):
            with self.subTest(setting=key):
                group = self.where[key]
                _, page = self.find(browser, body, key)
                [href] = [href for href, _, _ in self.rows(page).values() if f'&set={key}#' in href]
                self.assertEqual(f'configuration.php?group={group}&set={key}#rz-row-{key}', href)
                hops = self.follow(browser, href.split('#')[0])
                self.assertEqual(200, hops[-1][1])
                body = hops[-1][3]
                line = self.lines(body)[key]
                self.assertIn(f"id='rz-row-{key}'", body)
                self.assertEqual([] if key == 'requirevalidemail' else [key], [name for name in self.keys if name in self.lines(body) and ' autofocus' in self.lines(body)[name]['control']])
                if group == 'play':
                    self.assertEqual([{'innfee': 'The Inn', 'turns': 'Forest'}[key]], [name for name, (opened, _, _) in self.folds(body).items() if opened])
                    self.assertIn(line['control'], self.folds(body)[{'innfee': 'The Inn', 'turns': 'Forest'}[key]][2])
        for address, way in (('configuration.php?group=nowhere', None), ('configuration.php?group[]=day', None), ('configuration.php?group=', None), ('configuration.php?group=day&set=nothing', 'day'), ('configuration.php?group=day&set=turns', 'day'),
                             ('configuration.php?group=day&set[]=daysperday', 'day'), ('configuration.php?group=day&set=dayduration', 'day'), ('configuration.php?group=names&set=permacollect', 'names')):
            with self.subTest(address=address):
                self.allow(address)
                self.assertSmall(self.follow(browser, address), 404, "That setting isn't on this page. Nothing was changed." if way else "That isn't one of the groups of settings. Nothing was changed.", way)
        for address in ('configuration.php?op=nothing', 'configuration.php?op[]=save'):
            self.allow(address)
            self.assertSmall(self.follow(browser, address), 400, "That isn't an address of Settings. Nothing was changed.")
        # No group is Settings, whatever else the address says.
        self.allow('configuration.php?set=turns')
        self.assertEqual(10, len(self.rows(self.follow(browser, 'configuration.php?set=turns')[-1][3])))

    def test_gameplays_headings_are_lines_that_open(self):
        """Gameplay's ten headings are lines that open with no script, each with how many settings are in it, closed but for one that holds a stored value it can't take; in every other group a heading is
        a heading."""
        self.settings({'autofightfull': '9'})
        browser, body = self.open_settings()
        folds = self.folds(self.open_group(browser, body, 'play'))
        self.assertEqual({'Forest': '7 settings', 'Combat': '2 settings', 'Groups of Foes': '14 settings', 'Training': '3 settings', 'New Days and the Dead': '3 settings', 'Random Events': '4 settings', 'The Inn': '3 settings', 'Player Fights': '9 settings',
                          'Companions': '3 settings', 'Stables and Clans': '2 settings'}, {name: said for name, (_, said, _) in folds.items()})
        self.assertEqual(['Combat'], [name for name, (opened, _, _) in folds.items() if opened])
        for name, (_, said, inside) in folds.items():
            self.assertEqual(int(said.split()[0]), inside.count("id='rz-row-"), name)
        self.assertIn('A group&#039;s size is a random number', folds['Groups of Foes'][2])
        for group, _ in GROUPS:
            if group != 'play':
                self.assertNotIn('rz-fold', content(self.open_group(browser, body, group)))

    def test_game_day_has_its_times_under_right_now(self):
        """Game Day: its two settings first, each a choice, then "Right Now" with five times that are only read; the choices of "Start each day later by" are the steps it takes, in words,
        and a stored value between two of them is a choice of its own, kept by a save of the other."""
        self.settings({'daysperday': '4', 'gameoffsetseconds': '0'})
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'day')
        main = content(page)
        self.assertLess(main.index("id='rz-row-gameoffsetseconds'"), main.index('<h2>Right Now</h2>'))
        self.assertEqual(['Length of a game day', 'Game time now', 'Server time now', 'Last new day began', 'Next new day begins'], [name for name, _ in READ.findall(main[main.index('<h2>Right Now</h2>'):])])
        self.assertEqual('6 hours', dict(READ.findall(main))['Length of a game day'])
        options = lambda page, key: re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', self.lines(page)[key]['control'])
        self.assertEqual([(str(n), ' selected' if n == 4 else '', str(n)) for n in range(1, 7)], options(page, 'daysperday'))
        steps = options(page, 'gameoffsetseconds')
        self.assertEqual([str(n) for n in range(0, 21601, 300)], [value for value, _, _ in steps])
        words = {int(value): said for value, _, said in steps}
        self.assertEqual({0: 'No later', 300: '5 minutes', 3600: '1 hour', 5400: '1 hour 30 minutes', 7500: '2 hours 5 minutes', 21600: '6 hours'}, {n: words[n] for n in (0, 300, 3600, 5400, 7500, 21600)})
        self.settings({'gameoffsetseconds': '450'})
        page = self.open_group(browser, page, 'day')
        self.assertEqual([('300', '', '5 minutes'), ('450', ' selected', '7 minutes 30 seconds'), ('600', '', '10 minutes')], options(page, 'gameoffsetseconds')[1:4])
        self.assertEqual([], self.lines(page)['gameoffsetseconds']['marks'], 'a value it can take')
        asks, _ = self.question(self.press(browser, page, save_to('day'), {'daysperday': '5'}), 'day')
        self.assertEqual([('New days in a real day', '4', '5')], [ask[:3] for ask in asks])
        self.settings({'gameoffsetseconds': '90000'})
        line = self.lines(self.open_group(browser, page, 'day'))['gameoffsetseconds']
        self.assertEqual((['Outside the range'], True), (line['marks'], '<option value="90000" selected>25 hours (not a valid choice)</option>' in line['control']))

    def test_with_a_stored_day_the_game_cannot_use_settings_says_so(self):
        """A stored number of new days the game cannot use leaves no page to show: the small page says why, with the way to Staff Home."""
        browser, body = self.open_settings()
        days = self.stored()['daysperday']
        self.settings({'daysperday': '9'})
        status, _, page = browser.request(self.nav(body, 'configuration.php'))
        self.settings({'daysperday': days})
        self.assertEqual(500, status)
        self.assertIn("How many new days a real day has is stored as something the game can't use, so Settings can't be shown.", html.unescape(page))
        self.assertIn('href="superuser.php"', re.sub(r'[?&]c=[0-9-]+', '', content(page)))
        with self.error_log.open() as log:
            log.seek(self.log_start)
            self.assertRegex(log.read(), r'configuration\.php failed: DomainException at lib/configuration_descriptors\.php')
        self.log_start = self.error_log.stat().st_size

    # Values ------------------------------------------------------------------------------------------------------------

    def untouched(self, before, marker):
        """No setting row, no line in the game log, and nothing told to a module."""
        self.assertEqual((before, [], []), (self.stored(), self.logged(marker), self.told(marker)))

    def test_a_setting_with_no_row_shows_the_games_value_and_a_save_leaves_it_unstored(self):
        """Maintenance task 12: a setting with no stored row shows the default the game reads it with, not the smallest value its declaration allows, and a save of another
        setting neither stores nor logs it. LOGINTIMEOUT's row cannot stay missing over HTTP: common.php reads it on every request with
        getsetting('LOGINTIMEOUT', 900), which stores 900 before any page runs (GameSettingsDefaultsTest checks the save leaves it unstored)."""
        unstored = {'mailsizelimit': '1024', 'inboxlimit': '50', 'specialtybonus': '1'}
        self.settings({key: None for key in [*unstored, 'LOGINTIMEOUT']})
        browser, body = self.open_settings()
        shown = {**self.values(self.open_group(browser, body, 'chat'), 'chat'), **self.values(self.open_group(browser, body, 'play'), 'play'), **self.values(self.open_group(browser, body, 'security'), 'security')}
        self.assertEqual({**unstored, 'LOGINTIMEOUT': '900'}, {key: shown[key] for key in [*unstored, 'LOGINTIMEOUT']})
        for key in unstored:
            self.assertNotIn(key, self.stored(), key + ' was stored by opening the page')
        self.assertEqual('900', self.stored().get('LOGINTIMEOUT'), 'common.php stores the default it reads')
        for group, key in (('chat', 'maxcolors'), ('play', 'turns')):
            before, marker = self.stored(), self.log_marker()
            value = str(int(shown[key]) + 1)
            page = self.save(browser, self.open_group(browser, body, group), group, {key: value})
            self.assertEqual({**before, key: value}, self.stored(), 'only the change is stored')
            self.assertEqual([LOG.format(key=key, old=before[key], new=value)], self.logged(marker))
            self.assertEqual({k: v for k, v in unstored.items() if self.where[k] == group}, {k: v for k, v in self.values(page, group).items() if k in unstored})

    def test_a_stored_value_the_form_cannot_take_is_shown_marked_and_kept(self):
        """Maintenance task 12: a stored choice that is not one of the options, and a number outside its range, are shown as they are stored, marked beside the label
        and in the help, and kept by a save of another setting; picking an option saves it, and the mark goes."""
        self.settings({'defaultlanguage': 'xx', 'autofightfull': '9', 'comment_post_limit': '500', 'innname': 'W' * 30, 'turns': 'many'})
        browser, body = self.open_settings()
        kept = 'It is kept until you save another.'
        for key, mark, line in [('defaultlanguage', 'Not a valid choice', 'The stored value is not one of the choices. It is kept until you pick one.'),
                                ('autofightfull', 'Not a valid choice', 'The stored value is not one of the choices. It is kept until you pick one.'),
                                ('comment_post_limit', 'Outside the range', 'The stored value is outside the range. ' + kept),
                                ('innname', 'Too long', 'The stored name is longer than the 25 characters a stored location holds. ' + kept),
                                ('turns', 'Not a valid value', 'The stored value is not one this setting takes. ' + kept)]:
            with self.subTest(setting=key):
                found = self.lines(self.open_group(browser, body, self.where[key]))[key]
                self.assertEqual([mark], found['marks'])
                self.assertTrue(found['help'].endswith(line), found['help'])
        self.assertEqual("<select name=\"defaultlanguage\" id=\"rz-set-defaultlanguage\" aria-describedby='rz-set-defaultlanguage-help'><option value=\"xx\" selected>xx (not a valid choice)</option><option value=\"en\">English</option></select>",
                         self.lines(self.open_group(browser, body, 'languages'))['defaultlanguage']['control'])
        self.assertEqual("<input type=\"text\" name=\"comment_post_limit\" id=\"rz-set-comment_post_limit\" aria-describedby='rz-set-comment_post_limit-help' value=\"500\" inputmode=\"numeric\" autocomplete=\"off\">",
                         self.lines(self.open_group(browser, body, 'chat'))['comment_post_limit']['control'])
        page = self.open_group(browser, body, 'play')
        self.assertEqual({'autofightfull': '9', 'turns': 'many'}, {key: self.values(page, 'play')[key] for key in ('autofightfull', 'turns')})
        before, marker = self.stored(), self.log_marker()
        page = self.save(browser, page, 'play', {'pvpday': '4'})
        self.assertEqual({**before, 'pvpday': '4'}, self.stored(), 'the others are kept as stored')
        self.assertEqual([LOG.format(key='pvpday', old=before['pvpday'], new='4')], self.logged(marker))
        marker = self.log_marker()
        page = self.save(browser, page, 'play', {'autofightfull': '1'})
        self.assertEqual([LOG.format(key='autofightfull', old='9', new='1')], self.logged(marker))
        self.assertEqual([], self.lines(page)['autofightfull']['marks'])

    def test_a_text_as_long_as_its_description_says(self):
        """Maintenance task 89: "About the operator" takes the 4,096 bytes its help says, is kept whole, logged once, shown whole on the About page and in its box, and saved
        again as it is; every other text takes 255 letters, whatever the letters. Until then the first held 255 letters, and the others 255 bytes."""
        long = ('Run by the realm keeper, Žofie & co.\n' * 200)[:3000] + '龍'
        long += 'w' * (4096 - len(long.encode()) - 5) + ' end.'
        self.assertEqual(4096, len(long.encode()))
        self.settings({'impressum': '', 'loginbanner': 'Hello.', 'barkeep': '`tCedrik'})
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'server')
        marker = self.log_marker()
        page = self.save(browser, page, 'server', {'impressum': long}, 'Saved: About the operator.')
        self.assertEqual(long, self.stored()['impressum'].replace('\r\n', '\n'))
        self.assertEqual(1, len(self.logged(marker)))
        self.assertEqual(long, self.values(page, 'server')['impressum'].replace('\r\n', '\n'))
        self.assertEqual([], self.lines(page)['impressum']['marks'])
        self.save(browser, page, 'server', {}, 'Nothing was changed.')
        status, _, about = Browser(self.port).request('about.php')
        self.assertEqual((200, True), (status, re.sub(r'\s+', ' ', long) in text(about)), text(about)[-900:])
        for key, letters in (('loginbanner', 'é' * 255), ('barkeep', '龍' * 255)):
            with self.subTest(key):
                page = self.save(browser, self.open_group(browser, page, 'names'), 'names', {key: letters})
                self.assertEqual(letters, self.stored()[key])
                self.assertEqual([], self.lines(page)[key]['marks'])

    def test_a_save_stores_and_logs_only_what_changed(self):
        """Maintenance task 12: nothing changed stores and logs nothing; a text box stored with bare line feeds, which a browser sends back with CR LF, is not rewritten; a yes or
        no stored empty is not rewritten; and a setting another staff member changed after the page was drawn keeps that change when this page saves another one."""
        impressum = 'Run by the realm keeper.\nWrite to the keeper for help.'
        self.settings({'impressum': impressum, 'instantexp': ''})
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'server')
        sent = self.form(page, save_to('server'))
        self.assertEqual(impressum, sent['impressum'])
        before, marker = self.stored(), self.log_marker()
        page = self.save(browser, page, 'server', {'impressum': impressum.replace('\n', '\r\n')}, 'Nothing was changed.')
        self.untouched(before, marker)
        play = self.open_group(browser, page, 'play')
        self.assertEqual('0', self.values(play, 'play')['instantexp'], 'stored empty, shown as No')
        play = self.save(browser, play, 'play', {}, 'Nothing was changed.')
        self.untouched(before, marker)
        # Another staff member changes turns after this page was drawn; this page then saves another setting.
        self.account('GsOtherStaff', superuser=self.flags)
        second, other = self.open_settings('GsOtherStaff')
        turns = str(int(self.values(play, 'play')['turns']) + 1)
        self.save(second, self.open_group(second, other, 'play'), 'play', {'turns': turns})
        before, marker = self.stored(), self.log_marker()
        self.assertEqual(turns, before['turns'])
        play = self.save(browser, play, 'play', {'pvpday': '4' if before['pvpday'] != '4' else '5'}, 'Saved: Player fights per day.')
        self.assertEqual({**before, 'pvpday': self.stored()['pvpday']}, self.stored(), "the other staff member's turns and instantexp are kept")
        self.assertEqual((turns, '', 1), (self.stored()['turns'], self.stored()['instantexp'], len(self.logged(marker))))
        self.assertEqual(turns, self.values(play, 'play')['turns'])

    def test_a_group_takes_its_own_settings_and_no_other(self):
        """A form with another group's setting, one there is not, one that is retired or locked, a list, or nothing in it is refused whole on the small page, with the way back to the group; so is a form with no token, one that is too old, and an address
        opened without a form."""
        self.settings({'account_mail': '0'})
        browser, body = self.open_settings()
        for changes, drop in (({'turns': '12'}, False), ({'nothing': '1'}, False), ({'permacollect': '1'}, False), ({'requirevalidemail': '1'}, False), ({'daysperday[]': '5'}, True), ({}, True)):
            with self.subTest(sent=changes):
                page = self.open_group(browser, body, 'accounts' if 'requirevalidemail' in changes else 'day')
                group = 'accounts' if 'requirevalidemail' in changes else 'day'
                before, marker = self.stored(), self.log_marker()
                fields = self.form(page, save_to(group))
                if drop:
                    fields = {name: value for name, value in fields.items() if name in ('csrf_token', 'action_token')}
                else:
                    fields = {**fields, **({'allowcreation': '0'} if group == 'accounts' else {'daysperday': '5'})}
                self.assertSmall(self.follow(browser, save_to(group), {**fields, **changes}), 400, CHANGED_FORM, group)
                self.untouched(before, marker)
        page = self.open_group(browser, body, 'day')
        before, marker = self.stored(), self.log_marker()
        fields = self.form(page, save_to('day'))
        self.assertSmall(self.follow(browser, save_to('day'), {**fields, 'daysperday': '5', 'action_token': 'x'}), 409, EXPIRED, 'day')
        self.assertSmall(self.follow(browser, save_to('day'), {name: value for name, value in fields.items() if name != 'action_token'}), 409, EXPIRED, 'day')
        # The one form Settings was: no group.
        self.allow('configuration.php?op=save')
        self.assertSmall(self.follow(browser, 'configuration.php?op=save', fields), 409, EXPIRED)
        for address, group in ((save_to('day'), 'day'), (confirm_to('day'), 'day'), ('configuration.php?op=save', None)):
            self.allow(address)
            self.assertSmall([(address, *browser.request(address))], 405, 'Use the buttons on the page. Nothing was changed.', group)
            self.allow(address)
            self.assertEqual(403, browser.request(address, {'daysperday': '5'})[0])
        self.allow(save_to('nowhere'))
        self.assertSmall(self.follow(browser, save_to('nowhere'), fields), 404, "That isn't one of the groups of settings. Nothing was changed.")
        self.untouched(before, marker)
        # Whoever has not the settings' flag.
        self.account('GsNoFlag', superuser=int(self.php_eval("require getenv('ROOT') . '/lib/constants.php'; echo SU_EDIT_COMMENTS;")))
        other = Browser(self.port)
        self.follow(other, 'login.php', {**self.form(other.request('home.php')[2], 'login.php'), 'name': 'GsNoFlag', 'password': PASSWORD})
        for address in (HOME, page_of('day'), save_to('day')):
            self.query('UPDATE accounts SET allowednavs=? WHERE login=?', ['a:1:{s:' + str(len(address)) + ':"' + address + '";b:1;}', 'GsNoFlag'])
            self.assertEqual(403, other.request(address)[0], address)

    def test_a_failure_is_the_small_page(self):
        """A save the database refuses: 500, the small page with the way back to the group, and nothing stored, though another setting of the same save was fine."""
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'play')
        before, marker = self.stored(), self.log_marker()
        # A constraint, for MySQL lets only an administrator make a trigger while its binary log is on.
        self.query(f"ALTER TABLE settings ADD CONSTRAINT gs_refuses CHECK (setting<>'turns' OR value='{before['turns']}')")
        try:
            hops = self.press(browser, page, save_to('play'), {'dropmingold': '1' if before['dropmingold'] != '1' else '0', 'turns': '12'})
        finally:
            self.query('ALTER TABLE settings DROP CONSTRAINT gs_refuses')
        self.assertSmall(hops, 500, 'Something went wrong. Nothing was changed. The PHP error log says why.', 'play')
        self.untouched(before, marker)
        self.assertGreater(self.error_log.stat().st_size, self.log_start)
        self.log_start = self.error_log.stat().st_size

    # Refusals ----------------------------------------------------------------------------------------------------------

    def test_every_kind_of_refusal_beside_its_box(self):
        """Every kind of value a setting can't take, each on its kind of box: 400, the form again with everything that was typed, a line at the top that links to it, and why beside it; Gameplay's line it is in stands open, and no other. Nothing is stored,
        logged or told to a module. (Before: some of these were a bare page that lost it all.)"""
        self.settings({'account_mail': '0', 'multibasemin': '2', 'multibasemax': '3', 'mininterest': '1', 'maxinterest': '10', 'daysperday': '4', 'gameoffsetseconds': '0'})
        browser, body = self.open_settings()
        whole = 'Use a whole number from {} to {}, with no commas.'
        choice, address = 'Choose from what stands here.', 'Use the full address players use, starting with https:// or http://, such as https://game.example.org/.'
        cases = [('server', 'account_mail_hourly', ['9', '1001', '-5', '', 'many', '1,000', '100.5', ' 100', '0100'], whole.format(10, 1000)),
                 ('play', 'turns', ['4', '31', 'many', ''], whole.format(5, 30)),
                 ('play', 'suicidedk', ['many', '', '1,000', '5.5', '1e3'], 'Use a whole number, with no commas.'),
                 ('play', 'suicidedk', ['99999999999', '-2147483648'], whole.format(-2147483647, 2147483647)),
                 ('play', 'pvpattgain', ['0.1', '20.25', 'some', ''], 'Use a number from 0.25 to 20, with no commas.'),
                 ('play', 'innfee', ['some', '5%%', '', '1.5%'], 'Use a whole number, or one with a percent sign after it, with no commas: -6 or 5%.'),
                 ('play', 'pvp', ['2', '', 'yes'], choice), ('play', 'autofightfull', ['7', ''], choice), ('security', 'csp_mode', ['bogus'], choice), ('languages', 'defaultlanguage', ['zz'], choice),
                 ('day', 'daysperday', ['0', '7', 'many'], choice), ('day', 'gameoffsetseconds', ['21601', '-300', 'late'], choice),
                 # What its own description says, in bytes, or 255 letters (maintenance task 89; until then 255 bytes, and 255 letters of "About the operator").
                 ('names', 'loginbanner', ['w' * 256, 'é' * 256], 'Too long. It holds 255 characters, and this has 256.'),
                 ('server', 'impressum', ['w' * 4097], 'Too long. It holds 4,096 bytes, and this has 4,097.'),
                 ('server', 'impressum', ['é' * 2049], 'Too long. It holds 4,096 bytes, and this has 4,098.'),
                 ('names', 'villagename', ['W' * 26], 'Too long. It holds 25 characters, and this has 26.'), ('names', 'innname', ['é' * 30], 'Too long. It holds 25 characters, and this has 30.'),
                 ('server', 'mailfromname', ['W' * 65], 'Too long. It holds 64 characters, and this has 65.'),
                 ('server', 'mailfromname', ['Two\nlines', 'A\r\nBcc: x@example.org', 'A\x07bell'], 'Use one line of text, with no line break or other control character.'),
                 ('server', 'serverurl', ['game.example.org', 'ftp://game.example.org/', 'https://game example.org/', 'https://game.example.org/?page=1', ''], address),
                 ('server', 'sourceurl', ['nowhere', 'ftp://example.org/', ''], 'Use a full address that starts with https:// or http://.')]
        self.assertEqual({'bool', 'int', 'range', 'floatrange', 'amount', 'enum', 'textarea', 'string'}, {self.kind(key) for _, key, _, _ in cases})
        before, marker, places = self.stored(), self.log_marker(), self.snapshot()
        for group, key, values, why in cases:
            for value in values:
                with self.subTest(setting=key, sent=value[:40]):
                    page = self.open_group(browser, body, group)
                    beside = next(name for name in self.lines(page) if name != key and self.kinds[name] == 'bool') if any(self.kinds[name] == 'bool' for name in self.lines(page) if name != key) else None
                    changes = {key: value, **({beside: '1' if self.values(page, group)[beside] == '0' else '0'} if beside else {})}
                    sent = {**self.values(page, group), **changes}
                    hops = self.press(browser, page, save_to(group), changes)
                    self.assertEqual({key: why}, self.refused(hops, group))
                    self.assertEqual({name: re.sub(r'\r\n?', '\n', typed) for name, typed in sent.items()}, {name: re.sub(r'\r\n?', '\n', typed) for name, typed in self.values(hops[-1][3], group).items()}, 'everything typed is kept')
                    if group == 'play':
                        self.assertEqual([name for name, (_, _, inside) in self.folds(page).items() if f"id='rz-row-{key}'" in inside], [name for name, (opened, _, _) in self.folds(hops[-1][3]).items() if opened])
                    body = hops[-1][3]
        self.untouched(before, marker)
        self.assertEqual(places, self.snapshot())

    def kind(self, key):
        """A setting's kind of value, from its declaration: one bounded in code is a whole number."""
        kind = self.kinds[key]
        return 'int' if kind.startswith('$') or kind.startswith('{') or kind == '' else kind

    def test_several_refusals_at_once(self):
        """All of what is wrong at once, each beside its own box, in lines that were closed: a number outside its range, one that is none, a choice there is not, and a lowest above a highest, beside both; what is right is kept too. Put right, all of it is saved at once."""
        self.settings({'multibasemin': '2', 'multibasemax': '3', 'turns': '10', 'pvpday': '3', 'innchance': '0', 'allowclans': '1', 'multislummin': '9', 'multislummax': '1'})
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'play')
        self.assertEqual([], [name for name, (opened, _, _) in self.folds(page).items() if opened])
        before, marker = self.stored(), self.log_marker()
        changes = {'turns': '99', 'multibasemin': '5', 'pvpday': 'three', 'innchance': '12', 'allowclans': 'x'}
        sent = {**self.values(page, 'play'), **changes}
        hops = self.press(browser, page, save_to('play'), changes)
        self.assertEqual({'turns': 'Use a whole number from 5 to 30, with no commas.', 'multibasemin': 'This can\'t be above "Largest group", which is 3.', 'multibasemax': 'This can\'t be below "Smallest group", which is 5.',
                          'pvpday': 'Use a whole number from 1 to 10, with no commas.', 'allowclans': 'Choose from what stands here.'}, self.refused(hops, 'play'), 'and not the pair nobody touched')
        self.assertEqual(sent, self.values(hops[-1][3], 'play'))
        self.assertEqual(['Forest', 'Groups of Foes', 'Player Fights', 'Stables and Clans'], [name for name, (opened, _, _) in self.folds(hops[-1][3]).items() if opened])
        self.untouched(before, marker)
        # The boxes say what is stored, for the script that counts what is not saved.
        self.assertEqual({'turns': '10', 'multibasemin': '2', 'pvpday': '3', 'innchance': '0', 'allowclans': '1'},
                         {key: html.unescape(line['control'].split('data-rz-stored="')[1].split('"')[0]) for key, line in self.lines(hops[-1][3]).items() if 'data-rz-stored' in line['control']})
        right = {'turns': '12', 'multibasemax': '6', 'pvpday': '5', 'allowclans': '0'}
        self.save(browser, hops[-1][3], 'play', right, 'Saved: Forest fights per day and 5 more.')
        self.assertEqual({**before, 'multibasemin': '5', 'innchance': '12', **right}, self.stored())
        self.assertEqual((6, 6), (len(self.logged(marker)), len(self.told(marker))))

    def test_a_reversed_pair_is_refused_beside_both(self):
        """Every pair whose lowest is above its highest is refused beside both boxes, whichever of them was sent; a save that puts it right saves it."""
        pairs = [('economy', 'mininterest', 'maxinterest', '5', '5', '4'), ('play', 'multibasemin', 'multibasemax', '2', '3', '5'), ('play', 'multislummin', 'multislummax', '0', '1', '2'),
                 ('play', 'multithrillmin', 'multithrillmax', '1', '2', '3'), ('play', 'multisuimin', 'multisuimax', '2', '4', '5')]
        self.settings({key: value for _, low, high, a, b, _ in pairs for key, value in ((low, a), (high, b))})
        browser, body = self.open_settings()
        for group, low, high, a, b, over in pairs[1:]:
            with self.subTest(pair=low):
                page = self.open_group(browser, body, group)
                before, marker = self.stored(), self.log_marker()
                hops = self.press(browser, page, save_to(group), {low: over})
                self.assertEqual({low: f'This can\'t be above "{self.labels[high]}", which is {b}.', high: f'This can\'t be below "{self.labels[low]}", which is {over}.'}, self.refused(hops, group))
                self.untouched(before, marker)
                body = self.save(browser, hops[-1][3], group, {high: over})
                self.assertEqual({**before, low: over, high: over}, self.stored())
                self.assertEqual(2, len(self.logged(marker)))
        # The bank's two ranges meet at 5: only a stored value can cross them.
        self.settings({'mininterest': '8', 'maxinterest': '9'})
        page = self.open_group(browser, body, 'economy')
        hops = self.press(browser, page, save_to('economy'), {'maxinterest': '6'})
        self.assertEqual({'mininterest': 'This can\'t be above "Highest interest rate (percent)", which is 6.', 'maxinterest': 'This can\'t be below "Lowest interest rate (percent)", which is 8.'}, self.refused(hops, 'economy'))

    def test_a_day_shorter_than_its_offset_is_refused(self):
        """More new days in a real day than leave room for the stored start: refused beside "Start each day later by" with how long a game day lasts then, before any question; both changed together are asked about."""
        self.settings({'daysperday': '4', 'gameoffsetseconds': '21600'})
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'day')
        before, marker = self.stored(), self.log_marker()
        hops = self.press(browser, page, save_to('day'), {'daysperday': '6'})
        self.assertEqual({'gameoffsetseconds': "A game day lasts 4 hours then, and this can't be longer."}, self.refused(hops, 'day'))
        self.assertEqual({'daysperday': '6', 'gameoffsetseconds': '21600'}, self.values(hops[-1][3], 'day'))
        self.untouched(before, marker)
        asks, others = self.question(self.press(browser, hops[-1][3], save_to('day'), {'gameoffsetseconds': '3600'}), 'day')
        self.assertEqual(([('New days in a real day', '4', '6'), ('Start each day later by', '6 hours', '1 hour')], []), ([ask[:3] for ask in asks], others))
        self.assertIn('What this does together with the change to New days in a real day is described there.', asks[1][3])

    def test_graveyard_fights_and_attack_timeout_are_bounded(self):
        """Maintenance task 11: on the form, in Gameplay, with their bounds in the help; a value outside them is refused and nothing saved; the ends and a value inside save and are logged."""
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'play')
        for key, label, low, high, inside in [('gravefightsperday', 'Graveyard fights per day', 1, 100, '12'), ('pvptimeout', 'Seconds a player is safe after being attacked', 60, 86400, '900')]:
            with self.subTest(setting=key):
                line = self.lines(page)[key]
                self.assertEqual(label, line['label'])
                self.assertRegex(line['control'], rf"\A<input type=\"text\" name=\"{key}\" id=\"rz-set-{key}\" aria-describedby='rz-set-{key}-help' value=\"\d+\" inputmode=\"numeric\" autocomplete=\"off\">\Z")
                self.assertTrue(line['help'].startswith(f'From {low} to {high} '), line['help'])
                for value in (str(low - 1), str(high + 1), '-5'):
                    before, marker = self.stored(), self.log_marker()
                    hops = self.press(browser, page, save_to('play'), {key: value})
                    self.assertEqual({key: f'Use a whole number from {low} to {high}, with no commas.'}, self.refused(hops, 'play'))
                    self.untouched(before, marker)
                    page = hops[-1][3]
                for value in (str(low), str(high), inside):
                    old, marker = self.stored().get(key, ''), self.log_marker()
                    page = self.save(browser, page, 'play', {key: value}, f'Saved: {label}.')
                    self.assertEqual(value, self.stored()[key])
                    self.assertEqual([LOG.format(key=key, old=old, new=value)], self.logged(marker))

    def test_player_mail_limits_and_its_age_are_bounded(self):
        """Maintenance task 12: the longest message 1 to 65535 bytes, the inbox 1 to 10000 messages, and mail kept 1 to 3650 days; a value outside is refused and nothing changes, and
        the ends save. A stored oldmail of 0 is shown marked, and the game reads it as 1 day: Your Mail says so."""
        self.settings({'mailsizelimit': '1024', 'inboxlimit': '50', 'oldmail': '14'})
        browser, body = self.open_settings()
        for key, low, high in [('mailsizelimit', 1, 65535), ('inboxlimit', 1, 10000), ('oldmail', 1, 3650)]:
            group = self.where[key]
            page = self.open_group(browser, body, group)
            with self.subTest(setting=key):
                self.assertTrue(self.lines(page)[key]['help'].startswith(f'From {low} to {high} '))
                for value in ('0', str(high + 1), '-1'):
                    before, marker = self.stored(), self.log_marker()
                    hops = self.press(browser, page, save_to(group), {key: value})
                    self.assertEqual({key: f'Use a whole number from {low} to {high}, with no commas.'}, self.refused(hops, group))
                    self.untouched(before, marker)
                    page = hops[-1][3]
                for value in (str(low), str(high)):
                    marker = self.log_marker()
                    hops = self.press(browser, page, save_to(group), {key: value})
                    if key == 'oldmail':
                        hops = self.press(browser, hops[-1][3], confirm_to(group), button=('decision', 'confirm'))
                    self.assertDone(hops[-1][3], f'Saved: {self.labels[key]}.')
                    self.assertEqual((value, 1), (self.stored()[key], len(self.logged(marker))))
                    page = hops[-1][3]
        self.settings({'oldmail': '0'})
        page = self.open_group(browser, page, 'housekeeping')
        line = self.lines(page)['oldmail']
        self.assertEqual((['Outside the range'], True), (line['marks'], line['help'].endswith('Asks you first, and shows what changes. The stored value is outside the range. It is kept until you save another.')), line['help'])
        self.assertIn(' value="0" ', line['control'])
        hops = self.follow(browser, self.link(page, 'mail.php'))
        self.assertIn('Letters are deleted after 1 day.', text(hops[-1][3]))
        self.assertEqual('0', self.stored()['oldmail'], 'reading it changed nothing')

    def test_village_and_inn_names_hold_no_more_than_a_stored_location(self):
        """Maintenance task 12: a name one character longer than a stored location holds (25) is refused and nothing changes; a name of 25 characters saves and moves accounts, companions and mounts (the inn's, accounts)."""
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'names')
        village, inn = (self.values(page, 'names')[key] for key in ('villagename', 'innname'))
        long = 'Thornwick-under-the-Mountain'[:26]
        for key in ('villagename', 'innname'):
            with self.subTest(setting=key):
                self.assertIn('maxlength="25"', self.lines(page)[key]['control'])
                before, marker, locations = self.stored(), self.log_marker(), self.snapshot()
                hops = self.press(browser, self.open_group(browser, page, 'names'), save_to('names'), {key: long})
                self.assertEqual({key: 'Too long. It holds 25 characters, and this has 26.'}, self.refused(hops, 'names'))
                self.assertEqual(long, self.values(hops[-1][3], 'names')[key])
                self.untouched(before, marker)
                self.assertEqual(locations, self.snapshot())
        new_village, new_inn = long[:25], 'The Boar and Lantern Inn.'
        villager, guest = self.account('GsVillager25', location=village), self.account('GsGuest25', location=inn)
        mount = int(self.query('SELECT MIN(mountid) AS n FROM mounts')[0]['n'])
        self.query('UPDATE mounts SET mountlocation=? WHERE mountid=?', [village, mount])
        marker = self.log_marker()
        page = self.open_group(browser, hops[-1][3], 'names')
        hops = self.press(browser, page, save_to('names'), {'villagename': new_village})
        self.assertEqual([('Name of the main village', village, new_village)], [ask[:3] for ask in self.question(hops, 'names')[0]])
        hops = self.press(browser, hops[-1][3], confirm_to('names'), button=('decision', 'confirm'))
        self.assertDone(hops[-1][3], 'Saved: Name of the main village.')
        self.save(browser, hops[-1][3], 'names', {'innname': new_inn}, 'Saved: Name of the inn.')
        self.assertEqual((new_village, new_inn), (self.stored()['villagename'], self.stored()['innname']))
        self.assertEqual([new_village, new_inn], [self.query('SELECT location FROM accounts WHERE acctid=?', [acctid])[0]['location'] for acctid in (villager, guest)])
        self.assertEqual(new_village, self.query('SELECT mountlocation FROM mounts WHERE mountid=?', [mount])[0]['mountlocation'])
        self.assertEqual([], self.query('SELECT acctid FROM accounts WHERE location IN (?,?)', [village, inn]))
        self.assertEqual([LOG.format(key='villagename', old=village, new=new_village), LOG.format(key='innname', old=inn, new=new_inn)], self.logged(marker))

    def test_the_sender_name_is_in_server_and_mail(self):
        """Maintenance task 19: the sender name for game mail right after the sender address, one line of at most 64 characters, with its help; one of 64 saves, and a longer one or one with a line break beside another change is refused and both are kept."""
        self.settings({'mailfromname': 'Legend of the Green Dragon'})
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'server')
        lines = self.lines(page)
        order = list(lines)
        self.assertEqual('mailfromname', order[order.index('gameadminemail') + 1])
        self.assertEqual(('Sender name for game mail', [], 'The name mail clients show beside the From address, in every mail the game sends. Blank sends the address alone, as before.'
                          ' At most 64 characters on one line: a save refuses a line break or any other control character. Default: Legend of the Green Dragon.'), tuple(lines['mailfromname'][part] for part in ('label', 'marks', 'help')))
        self.assertEqual("<input type=\"text\" name=\"mailfromname\" id=\"rz-set-mailfromname\" aria-describedby='rz-set-mailfromname-help' value=\"Legend of the Green Dragon\" maxlength=\"64\">", lines['mailfromname']['control'])
        long = 'The Green Dragon of the Northern Wood and the Southern Marshes, too'[:65]
        other = {'emailpetitions': '1' if self.values(page, 'server')['emailpetitions'] == '0' else '0'}
        before, marker = self.stored(), self.log_marker()
        for value in ('Legend of the\nGreen Dragon', 'Legend of the Green Dragon\r\nBcc: other@example.org', long):
            hops = self.press(browser, page, save_to('server'), {**other, 'mailfromname': value})
            self.assertEqual(['mailfromname'], list(self.refused(hops, 'server')))
            self.assertEqual({**other, 'mailfromname': value}, {key: self.values(hops[-1][3], 'server')[key] for key in ('emailpetitions', 'mailfromname')})
            page = hops[-1][3]
        self.untouched(before, marker)
        self.save(browser, page, 'server', {**other, 'mailfromname': long[:64]}, 'Saved: Sender name for game mail and 1 more.')
        self.assertEqual(long[:64], self.stored()['mailfromname'])

    def test_requirevalidemail_says_why_it_is_locked_and_links_account_mail(self):
        """Phase 6 task 7: while account mail is off, the setting is shown locked, says why, and links the Account Mail page, which opens; while it is on, it is a setting like any other."""
        self.settings({'account_mail': '0', 'requirevalidemail': '1'})
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'accounts')
        line = self.lines(page)['requirevalidemail']
        self.assertEqual(('Sign-ups confirm their address by mail', ['Locked']), (line['label'], line['marks']))
        self.assertTrue(line['help'].startswith('Locked off. Turn on account mail first: a sign-up confirms its address by a link the game mails, and the game sends account mail only while it is on.'), line['help'])
        self.assertEqual("<select id=\"rz-set-requirevalidemail\" disabled aria-describedby='rz-set-requirevalidemail-help'><option selected>No</option></select>", line['control'])
        self.assertNotIn('name="requirevalidemail"', page)
        self.assertRegex(line['markup'], r'See <a href="[^"]+">&quot;Mail&quot; in the host guide</a>\.')
        address = re.search(r'<a href="([^"]+)">Open the Account Mail page</a>', line['markup']).group(1)
        self.assertEqual('configuration.php?op=accountmail', address)
        hops = self.follow(browser, address)
        self.assertEqual((200, address), (hops[-1][1], hops[-1][0]))
        self.settings(self.mail_on())
        line = self.lines(self.open_group(browser, hops[-1][3], 'accounts'))['requirevalidemail']
        self.assertEqual(([], True), (line['marks'], 'name="requirevalidemail"' in line['control']))

    def test_retired_translation_settings_are_off_the_form(self):
        """Maintenance tasks 11 and 12: beta, betaperplayer, charset, permacollect, tl_maxallowed and collecttexts are on no page and in no find; their rows stay, and a save keeps them."""
        rows = {'permacollect': '1', 'tl_maxallowed': '7', 'collecttexts': '', 'beta': '0', 'betaperplayer': '1', 'charset': 'UTF-8'}
        self.settings(rows)
        browser, body = self.open_settings()
        for key in rows:
            self.assertEqual({}, self.rows(self.find(browser, body, key)[1]), key)
        page = self.open_group(browser, body, 'languages')
        self.save(browser, page, 'languages', {'cachetranslations': '1' if self.values(page, 'languages')['cachetranslations'] == '0' else '0'})
        self.assertEqual(rows, {row['setting']: row['value'] for row in self.query('SELECT setting,value FROM settings WHERE setting IN (' + ','.join('?' * len(rows)) + ')', list(rows))})

    # Tabs, and somebody else ---------------------------------------------------------------------------------------------

    def test_two_groups_in_two_tabs_both_save(self):
        """What a form showed is kept for each group by itself, and its token is bound to it: two groups open in two tabs both save, in either order, one after a question in the other; every other group's form stays good too."""
        self.settings({'turns': '10', 'motditems': '5', 'oldmail': '14'})
        browser, body = self.open_settings()
        play, names, house = (self.open_group(browser, body, group) for group in ('play', 'names', 'housekeeping'))
        asked = self.press(browser, house, save_to('housekeeping'), {'oldmail': '13'})[-1][3]
        self.save(browser, play, 'play', {'turns': '11'}, 'Saved: Forest fights per day.')
        self.save(browser, names, 'names', {'motditems': '6'}, 'Saved: Messages of the day listed at once.')
        hops = self.press(browser, asked, confirm_to('housekeeping'), button=('decision', 'confirm'))
        self.assertDone(hops[-1][3], 'Saved: Delete player mail older than this many days.')
        self.assertEqual(['11', '6', '13'], [self.stored()[key] for key in ('turns', 'motditems', 'oldmail')])

    def test_the_same_group_in_two_tabs(self):
        """The same group in two tabs: the first to save saves; the other's form is too old then, on the small page with the way back, and nothing of it is stored. A second press of a form that saved is refused the same way, and a refused save leaves the form good."""
        self.settings({'turns': '10', 'pvpday': '3'})
        browser, body = self.open_settings()
        first, second = self.open_group(browser, body, 'play'), self.open_group(browser, body, 'play')
        self.refused(self.press(browser, first, save_to('play'), {'turns': '99'}), 'play')
        self.save(browser, first, 'play', {'turns': '11'})
        before, marker = self.stored(), self.log_marker()
        for old in (second, first):
            hops = self.press(browser, old, save_to('play'), {'pvpday': '4'})
            back = self.assertSmall(hops, 409, EXPIRED, 'play')
            self.untouched(before, marker)
            page = self.follow(browser, self.link(back, page_of('play')))[-1][3]
        self.save(browser, page, 'play', {'pvpday': '4'})

    def test_what_somebody_else_changed_meanwhile(self):
        """A value another staff member changed after this form was drawn: untouched when this form didn't change it (test_a_save_stores_and_logs_only_what_changed); the later save wins when it did, logged from what it replaced; changed to the same, nothing is changed, and the
        page says so; and a pair they broke is looked at as it is stored now."""
        self.settings({'turns': '10', 'multibasemin': '2', 'multibasemax': '6', 'oldmail': '14'})
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'play')
        self.settings({'turns': '12'})
        marker = self.log_marker()
        # The later save wins, and the line says what it replaced (maintenance task 94).
        page = self.save(browser, page, 'play', {'turns': '11'}, 'Saved: Forest fights per day. It had changed to 12 since you opened this page.')
        self.assertEqual([LOG.format(key='turns', old='12', new='11')], self.logged(marker))
        self.settings({'turns': '15'})
        before, marker = self.stored(), self.log_marker()
        page = self.save(browser, page, 'play', {'turns': '15'}, 'Nothing was changed.')
        self.untouched(before, marker)
        # The highest goes down to 3 behind this page, which sends a lowest of 5.
        self.settings({'multibasemax': '3'})
        before, marker = self.stored(), self.log_marker()
        hops = self.press(browser, page, save_to('play'), {'multibasemin': '5', 'pvpday': '4'})
        self.assertEqual({'multibasemin': 'This can\'t be above "Largest group", which is 3.', 'multibasemax': 'This can\'t be below "Smallest group", which is 5.'}, self.refused(hops, 'play'))
        self.assertEqual(('5', '3', '4'), tuple(self.values(hops[-1][3], 'play')[key] for key in ('multibasemin', 'multibasemax', 'pvpday')))
        self.untouched(before, marker)
        # And one they put right lets this one through, which would have been wrong when the page was drawn.
        self.settings({'multibasemax': '20'})
        self.save(browser, hops[-1][3], 'play', {'multibasemin': '9', 'multibasemax': '3'}, 'Saved: Smallest group and 1 more.')
        self.assertEqual(('9', '20'), tuple(self.stored()[key] for key in ('multibasemin', 'multibasemax')))

    def test_what_a_save_replaced_is_said_by_name_for_one_of_several_and_for_more_than_one(self):
        """Maintenance task 94: among several saved the one that had changed meanwhile is named with its value; for more than one, their names. One
        this save didn't change, and one changed to what this save sets, say nothing."""
        self.settings({'turns': '10', 'multibasemin': '2', 'multibasemax': '6', 'pvpday': '3'})
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'play')
        self.settings({'multibasemax': '8', 'pvpday': '5'})
        page = self.save(browser, page, 'play', {'turns': '11', 'multibasemax': '7'}, 'Saved: Forest fights per day and 1 more. Largest group had changed to 8 since you opened this page.')
        self.assertEqual(('11', '7', '5'), tuple(self.stored()[key] for key in ('turns', 'multibasemax', 'pvpday')))
        self.settings({'turns': '15', 'multibasemax': '9'})
        page = self.save(browser, page, 'play', {'turns': '12', 'multibasemax': '8'}, 'Saved: Forest fights per day and 1 more. Forest fights per day and Largest group had changed since you opened this page.')
        # The page as saved is what was opened: nothing to say of it, nor of a value changed to the same.
        self.settings({'turns': '13'})
        page = self.save(browser, page, 'play', {'turns': '13'}, 'Nothing was changed.')
        self.save(browser, page, 'play', {'multibasemin': '3'}, 'Saved: Smallest group.')

    def test_a_pair_broken_while_the_question_stood(self):
        """The rules between settings are looked at again, under the lock, as "Save It" saves: a start of the day somebody made too late meanwhile refuses it beside its box, with everything typed kept and nothing stored."""
        self.settings({'daysperday': '4', 'gameoffsetseconds': '0'})
        browser, body = self.open_settings()
        asked = self.press(browser, self.open_group(browser, body, 'day'), save_to('day'), {'daysperday': '6'})[-1][3]
        self.settings({'gameoffsetseconds': '18000'})
        before, marker = self.stored(), self.log_marker()
        hops = self.press(browser, asked, confirm_to('day'), button=('decision', 'confirm'))
        self.assertEqual({'gameoffsetseconds': "A game day lasts 4 hours then, and this can't be longer."}, self.refused(hops, 'day'))
        self.assertEqual({'daysperday': '6', 'gameoffsetseconds': '18000'}, self.values(hops[-1][3], 'day'))
        self.untouched(before, marker)

    # The question ------------------------------------------------------------------------------------------------------

    def test_each_dangerous_setting_asks_first(self):
        """Each of the nine: the question from the server, nothing saved, from what to what with what it will do; "Go Back" saves nothing and shows what was typed; "Save It" saves and logs; pressed again it is refused, and so is one with another value, and one with a change slipped in; no form
        around the question saves it."""
        self.settings(START)
        start = self.snapshot()
        # Two player messages and two comments of a closed place between the current age limits (14 and 180 days) and the new
        # ones (13 and 179), with three as old of two public places, which daily maintenance leaves, and two news lines well past both and well inside both, so that the counts the questions show
        # differ between the limits; removed after the test.
        tag = f'gs-age-{os.getpid()}'
        self.batch([("INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES ('0',0,?,'',DATE_SUB(NOW(),INTERVAL 324 HOUR),0,0)", [tag])] * 2
                   + [("INSERT INTO commentary (section,author,comment,postdate) VALUES (?,0,?,DATE_SUB(NOW(),INTERVAL 4308 HOUR))", [section, tag]) for section in ('gs-age', 'gs-age', 'village', 'village', 'darkhorse')]
                   + [("INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES (?,DATE(DATE_SUB(NOW(),INTERVAL ? DAY)),0,'','news')", [tag, days])
                      for days in (200, 100)])
        self.addCleanup(self.batch, [('DELETE FROM mail WHERE subject=?', [tag]), ('DELETE FROM commentary WHERE comment=?', [tag]),
                                     ('DELETE FROM news WHERE newstext=?', [tag])])
        browser, body = self.open_settings()
        for key in DANGEROUS:
            with self.subTest(setting=key):
                # Each from the start, on a page drawn for it.
                self.restore(start)
                group, (new, other, says) = self.where[key], CHANGES[key]
                page = self.open_group(browser, body, group)
                shown = self.values(page, group)
                old = shown[key]
                self.assertNotEqual(old, new, 'the fixture starts from another value')
                before, marker = self.stored(), self.log_marker()
                hops = self.press(browser, page, save_to(group), {key: new})
                asks, others = self.question(hops, group)
                self.assertEqual(([(self.labels[key], self.shown(key, old), self.shown(key, new))], []), ([ask[:3] for ask in asks], others))
                self.assertTrue(any(says in line for line in asks[0][3]), asks[0][3])
                if key in ('oldmail', 'expirecontent'):
                    # The count, read only: what daily maintenance would delete at the new limit and at the current one.
                    line, more = self.age_count(key, int(new), int(old))
                    self.assertIn(line, asks[0][3])
                    self.assertGreaterEqual(more, 2, 'the synthetic rows lie between the two limits')
                self.untouched(before, marker)
                # Go Back: nothing saved, and the form again with the value sent.
                hops = self.press(browser, hops[-1][3], confirm_to(group), button=('decision', 'cancel'))
                self.assertEqual((1, 200), (len(hops), hops[-1][1]))
                back = hops[-1][3]
                self.assertDone(back, 'Nothing was saved. What you typed is still here.')
                self.assertEqual({**shown, key: new}, self.values(back, group))
                self.assertEqual({}, {name: line['wrong'] for name, line in self.lines(back).items() if line['wrong']})
                self.untouched(before, marker)
                # A form sent around the question: the page's own token is not the question's, and neither is none.
                around = {**{name: value for name, value in self.form(back, save_to(group)).items() if name in ('csrf_token', 'action_token')}, key: new, 'decision': 'confirm'}
                self.assertSmall(self.follow(browser, confirm_to(group), around), 409, EXPIRED, group)
                self.assertSmall(self.follow(browser, confirm_to(group), {name: value for name, value in around.items() if name != 'action_token'}), 409, EXPIRED, group)
                self.untouched(before, marker)
                # Saved again from there, with a value changed in the question, one slipped into it, and one that is another group's.
                hops = self.press(browser, self.open_group(browser, hops[-1][3], group), save_to(group), {key: new})
                asked = hops[-1][3]
                slipped = next(name for name in shown if name != key)
                for changes, status, said in (({key: other}, 409, EXPIRED), ({slipped: shown[slipped] + '1'}, 409, EXPIRED), ({'turns' if group != 'play' else 'soap': '1'}, 400, CHANGED_FORM), ({'decision': 'perhaps'}, 400, CHANGED_FORM)):
                    self.assertSmall(self.press(browser, asked, confirm_to(group), {**({'decision': 'confirm'} | changes)}), status, said, group)
                    self.untouched(before, marker)
                    asked = self.press(browser, self.open_group(browser, self.follow(browser, page_of(group))[-1][3], group), save_to(group), {key: new})[-1][3]
                # Save It: saved and logged, and nothing else changed.
                sent = self.form(asked, confirm_to(group))
                self.assertEqual({key: new}, {name: value for name, value in sent.items() if name in self.labels}, 'the question sends the change and nothing else')
                hops = self.press(browser, asked, confirm_to(group), button=('decision', 'confirm'))
                self.assertEqual([(confirm_to(group), 303), (page_of(group), 200)], [hop[:2] for hop in hops])
                self.assertDone(hops[-1][3], f'Saved: {self.labels[key]}.')
                saved = self.stored()
                self.assertEqual({**before, key: new}, saved)
                self.assertEqual([LOG.format(key=key, old=before.get(key, ''), new=new)], self.logged(marker))
                # Pressed again.
                marker = self.log_marker()
                hops = self.follow(browser, confirm_to(group), {**sent, 'decision': 'confirm'})
                body = self.assertSmall(hops, 409, EXPIRED, group)
                self.untouched(saved, marker)

    def test_the_question_lists_and_saves_only_the_changes(self):
        """Two that ask in one save, beside three that don't: each of the two with what it does, then the others, a line each, a long text by its first words; "Save It" stores and logs exactly these."""
        impressum = 'Run by the realm keeper.\nWrite to the keeper for help.'
        self.settings({'expirecontent': '180', 'oldmail': '14', 'expireoldacct': '45', 'impressum': impressum, 'csp_mode': 'enforce', 'LOGINTIMEOUT': '900', 'maxonline': '0', 'loginbanner': 'Hello.', 'villagename': 'Degolburg', 'homecurtime': '1', 'motditems': '5'})
        browser, body = self.open_settings()
        before, marker = self.stored(), self.log_marker()
        page = self.open_group(browser, body, 'housekeeping')
        hops = self.press(browser, page, save_to('housekeeping'), {'expirecontent': '179', 'oldmail': '13', 'expireoldacct': '46'})
        asks, others = self.question(hops, 'housekeeping')
        self.assertEqual(([('Delete player mail older than this many days', '14', '13'), ("Delete closed rooms' talk, and news, older than this many days", '180', '179'), ('Delete any account idle for this many days', '45', '46')], []), ([ask[:3] for ask in asks], others))
        self.untouched(before, marker)
        banner = '`%Welcome`0 & "hello" to <b>everybody</b> who comes here from far away and near, today.'
        hops = self.press(browser, self.open_group(browser, hops[-1][3], 'names'), save_to('names'), {'loginbanner': banner, 'homecurtime': '0', 'villagename': 'Moss & <Co>', 'motditems': '6'})
        asks, others = self.question(hops, 'names')
        self.assertEqual([('Name of the main village', 'Degolburg', 'Moss & <Co>')], [ask[:3] for ask in asks])
        self.assertEqual(['Text under the sign-in form, from Hello. to `%Welcome`0 & "hello" to <b>everybody</b> who comes here...', 'Show the game time on the home page, from Yes to No', 'Messages of the day listed at once, from 5 to 6'], others)
        sent = {'loginbanner': banner, 'homecurtime': '0', 'villagename': 'Moss & <Co>', 'motditems': '6'}
        self.assertEqual(sent, {name: value for name, value in self.form(hops[-1][3], confirm_to('names')).items() if name in self.labels})
        self.untouched(before, marker)
        hops = self.press(browser, hops[-1][3], confirm_to('names'), button=('decision', 'confirm'))
        self.assertDone(hops[-1][3], 'Saved: Text under the sign-in form and 3 more.')
        self.assertEqual({**before, **sent}, self.stored())
        self.assertEqual(sorted(LOG.format(key=key, old=before[key], new=value) for key, value in sent.items()), sorted(self.logged(marker)))
        self.assertEqual(4, len(self.told(marker)))

    def test_the_expiry_question_counts_the_accounts_it_would_delete(self):
        """Maintenance task 11: with synthetic accounts idle past the new expiry and not the current one, each expiry's question
        shows how many accounts it would delete now and at the current setting, and the total."""
        self.settings({'expireoldacct': '45', 'expirenewacct': '10', 'expiretrashacct': '1'})
        made = {'old': [], 'new': [], 'never': []}
        for index in range(3):
            made['old'].append(self.account(f'GsIdleOld{index}', level=5, dragonkills=1))
        for index in range(2):
            made['new'].append(self.account(f'GsIdleNew{index}', level=1, dragonkills=0))
        for index in range(4):
            made['never'].append(self.account(f'GsNever{index}', level=1, dragonkills=0))
        self.batch([(f'UPDATE accounts SET laston=DATE_SUB(NOW(),INTERVAL 20 DAY), regdate=DATE_SUB(NOW(),INTERVAL 60 DAY) WHERE acctid IN ({",".join("?" * 3)})', made['old']),
                    (f'UPDATE accounts SET laston=DATE_SUB(NOW(),INTERVAL 7 DAY), regdate=DATE_SUB(NOW(),INTERVAL 30 DAY) WHERE acctid IN ({",".join("?" * 2)})', made['new']),
                    (f'UPDATE accounts SET regdate=DATE_SUB(NOW(),INTERVAL 36 HOUR), laston=regdate WHERE acctid IN ({",".join("?" * 4)})', made['never'])])
        rules = {'expireoldacct': 'laston < DATE_SUB(NOW(),INTERVAL ? DAY)',
                 'expirenewacct': 'laston < DATE_SUB(NOW(),INTERVAL ? DAY) AND level=1 AND dragonkills=0',
                 'expiretrashacct': 'regdate < DATE_SUB(NOW(),INTERVAL ? DAY) AND laston <= regdate'}

        def count(where, parameters, only=None):
            sql = 'SELECT COUNT(*) AS n FROM accounts WHERE (superuser&?)=0 AND (' + where + ')'
            if only:
                sql += ' AND acctid IN (' + ','.join('?' * len(only)) + ')'
            return int(self.query(sql, [self.exempt, *parameters, *(only or [])])[0]['n'])

        def total(days):
            parts = [(f'({rules[key]})', [days[key]]) for key in rules if int(days[key]) > 0]
            return count(' OR '.join(part for part, _ in parts), [value for _, values in parts for value in values])

        def accounts(n):
            return f'{n:,} account' + ('' if n == 1 else 's')
        # The synthetic accounts are where they should be: past each new expiry, not the current one.
        self.assertEqual((3, 0), (count(rules['expireoldacct'], [15], made['old']), count(rules['expireoldacct'], [45], made['old'])))
        self.assertEqual((2, 0), (count(rules['expirenewacct'], [5], made['new']), count(rules['expirenewacct'], [10], made['new'])))
        self.assertEqual((0, 4), (count(rules['expiretrashacct'], [2], made['never']), count(rules['expiretrashacct'], [1], made['never'])))
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'housekeeping')
        what = {'expireoldacct': ('15', 'accounts that have not signed in for 15 days'),
                'expirenewacct': ('5', 'level 1 accounts with no dragon kills that have not signed in for 5 days'),
                'expiretrashacct': ('2', 'accounts made more than 2 days ago that have never signed in')}
        current = {'expireoldacct': '45', 'expirenewacct': '10', 'expiretrashacct': '1'}
        for key, (new, words) in what.items():
            with self.subTest(setting=key):
                before = self.stored()
                hops = self.press(browser, page, save_to('housekeeping'), {key: new})
                asks, _ = self.question(hops, 'housekeeping')
                self.assertEqual([self.labels[key]], [ask[0] for ask in asks])
                line = f'Account expiry will delete {words}: {accounts(count(rules[key], [int(new)]))} now ({count(rules[key], [int(current[key])]):,} at the current setting).'
                self.assertIn(line, asks[0][3])
                after = {**current, key: new}
                self.assertIn(f'In all, the next account expiry (during daily maintenance, at most once every 23 hours) would delete {accounts(total(after))}'
                                  f' at these settings, {total(current):,} at the current ones. Accounts marked never to expire are kept.', asks[-1][3])
                hops = self.press(browser, hops[-1][3], confirm_to('housekeeping'), button=('decision', 'cancel'))
                self.assertEqual(before, self.stored())
                page = self.open_group(browser, hops[-1][3], 'housekeeping')
        # All three in one save: each line, and the total at all three.
        hops = self.press(browser, page, save_to('housekeeping'), {key: new for key, (new, _) in what.items()})
        asks, _ = self.question(hops, 'housekeeping')
        self.assertEqual([self.labels[key] for key in ('expiretrashacct', 'expirenewacct', 'expireoldacct')], [ask[0] for ask in asks])
        after = {key: new for key, (new, _) in what.items()}
        self.assertIn(f'In all, the next account expiry (during daily maintenance, at most once every 23 hours) would delete {accounts(total(after))}'
                          f' at these settings, {total(current):,} at the current ones. Accounts marked never to expire are kept.', asks[-1][3])
        self.assertGreaterEqual(total(after) - total(current), 3 + 2 - 4)

    def test_village_rename_moves_accounts_companions_and_mounts(self):
        """Maintenance task 11: a new name for the main village moves every account, companion and mount stored at the old one; the question says how many of each."""
        browser, body = self.open_settings()
        page = self.open_group(browser, body, 'names')
        old = self.values(page, 'names')['villagename']
        new = 'Mossgrove' if old != 'Mossgrove' else 'Fernhollow'

        def at(name):
            rows = self.batch([('SELECT COUNT(*) AS n FROM accounts WHERE location=?', [name]), ('SELECT COUNT(*) AS n FROM companions WHERE companionlocation=?', [name]),
                               ('SELECT COUNT(*) AS n FROM mounts WHERE mountlocation=?', [name])])
            return tuple(int(found[0]['n']) for found in rows)
        villager = self.account('GsVillager', location=old)
        mount = int(self.query('SELECT MIN(mountid) AS n FROM mounts')[0]['n'])
        self.query('UPDATE mounts SET mountlocation=? WHERE mountid=?', [old, mount])
        moved = at(old)
        self.assertEqual((0, 0, 0), at(new))
        self.assertTrue(all(moved), moved)
        hops = self.press(browser, page, save_to('names'), {'villagename': new})
        asks, _ = self.question(hops, 'names')
        self.assertEqual([('Name of the main village', old, new)], [ask[:3] for ask in asks])
        plural = (lambda n, word: f'{n:,} {word}' + ('' if n == 1 else 's'))
        self.assertIn(f'Everything stored at {old} moves to the new name: {plural(moved[0], "account")}, {plural(moved[1], "companion")} and {plural(moved[2], "mount")}.', asks[0][3])
        self.assertEqual(moved, at(old), 'nothing moved before the answer')
        marker = self.log_marker()
        hops = self.press(browser, hops[-1][3], confirm_to('names'), button=('decision', 'confirm'))
        self.assertDone(hops[-1][3], 'Saved: Name of the main village.')
        self.assertEqual(new, self.stored()['villagename'])
        self.assertEqual(((0, 0, 0), moved), (at(old), at(new)))
        self.assertEqual(new, self.query('SELECT location FROM accounts WHERE acctid=?', [villager])[0]['location'])
        self.assertEqual(new, self.query('SELECT mountlocation FROM mounts WHERE mountid=?', [mount])[0]['mountlocation'])
        self.assertEqual([LOG.format(key='villagename', old=old, new=new)], self.logged(marker))

    def test_the_mail_question_sentence_reads_correctly(self):
        """Maintenance task 14: the question before a shorter mail age says how many of the messages players have now daily maintenance deletes at its next run."""
        tag = f'gs-sentence-{os.getpid()}'
        self.settings({'oldmail': '30'})
        self.batch([("INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES ('0',0,?,'',DATE_SUB(NOW(),INTERVAL ? DAY),0,0)", [tag, days])
                    for days in (40, 20, 20)])
        self.addCleanup(self.batch, [('DELETE FROM mail WHERE subject=?', [tag])])
        browser, body = self.open_settings()
        asks, _ = self.question(self.press(browser, self.open_group(browser, body, 'housekeeping'), save_to('housekeeping'), {'oldmail': '10'}), 'housekeeping')
        self.assertEqual([('Delete player mail older than this many days', '30', '10')], [ask[:3] for ask in asks])
        total = int(self.query('SELECT COUNT(*) AS n FROM mail')[0]['n'])
        at_new = int(self.query('SELECT COUNT(*) AS n FROM mail WHERE sent<DATE_SUB(NOW(),INTERVAL 10 DAY)')[0]['n'])
        at_old = int(self.query('SELECT COUNT(*) AS n FROM mail WHERE sent<DATE_SUB(NOW(),INTERVAL 30 DAY)')[0]['n'])
        self.assertGreaterEqual((total, at_new, at_old), (3, 3, 1))
        sentence = f'At its next run that is {at_new:,} of the {total:,} messages players have now ({at_old:,} at the current setting).'
        self.assertIn(sentence, asks[0][3])
        self.assertFalse([line for line in asks[0][3] if ' messages of the ' in line], asks[0][3])

    # No script, the worst, and other frames ------------------------------------------------------------------------------

    def test_without_javascript_the_pages_work(self):
        """As a browser without a script gets a page: one save at the foot of the form, the words beside it hidden until the script fills them, nothing the browser would stop the form for in a line that is closed, no inline script or style, and the policy that says so."""
        browser, body = self.open_settings()
        for group, _ in GROUPS:
            with self.subTest(group=group):
                body = self.open_group(browser, body, group)
                self.assertRegex(content(body), r"<div class='rz-ssave'><button type='submit' class='button rz-button-primary'>Save</button><p class=\"rz-ssave-said\" data-rz-changes-said data-rz-none=\"Nothing changed yet\""
                                 r' data-rz-one="1 change not saved" data-rz-many="%s changes not saved" aria-live="polite" hidden></p></div></form>')
                self.assertEqual(1, body.count("type='submit' class='button rz-button-primary'"))
                self.assertIn('novalidate data-rz-changes data-rz-unsaved="Unsaved">', body)
                self.assertRegex(body, r'<script src="assets/ui/showform\.js\?v=[^"]+" defer></script>')
                self.assertNotRegex(body, INLINE)
        policy = browser.request(self.nav(body, 'configuration.php'))[1]['Content-Security-Policy']
        self.assertIn("script-src 'self';", policy)
        self.assertIn("style-src 'self';", policy)
        self.assertNotIn('unsafe-inline', policy)

    def test_the_longest_values_and_markup_are_text(self):
        """The longest value each setting's box holds, with markup, quotes and color codes: shown as text in its box, in a row of the find, on Settings and in the question, and given back as it was typed."""
        nasty = '</textarea><b onclick="x">\'&amp;`4{nav}`b'
        self.settings({'account_mail': '0'})
        browser, body = self.open_settings()
        texts = {key: descriptor for key, descriptor in (('impressum', 255), ('loginbanner', 255), ('superuseryommessage', 255), ('barkeep', 255), ('barmaid', 255), ('gameadminemail', 255), ('mailfromname', 64), ('innname', 25))}
        for group in ('server', 'chat', 'names'):
            page = self.open_group(browser, body, group)
            changes = {key: (nasty + 'W' * length)[:length] for key, length in texts.items() if self.where[key] == group}
            page = self.save(browser, page, group, changes)
            self.assertEqual(changes, {key: self.values(page, group)[key] for key in changes})
            self.assertEqual(changes, {key: self.stored()[key] for key in changes})
            self.assertNotIn('<b onclick', page)
            body = self.to_settings(browser, page)
            self.assertNotIn('<b onclick', body)
            for key in changes:
                found = self.find(browser, body, key)[1]
                self.assertNotIn('<b onclick', found)
                self.assertIn(self.labels[key], self.rows(found))
        hops = self.press(browser, self.open_group(browser, body, 'names'), save_to('names'), {'villagename': nasty[:25], 'barkeep': nasty})
        asks, others = self.question(hops, 'names')
        self.assertEqual(nasty[:25], asks[0][2])
        self.assertTrue(others[0].endswith(' to ' + nasty), others)
        self.assertNotIn('<b onclick', hops[-1][3])

    def looked(self):
        """Settings, a find, a group, the question and a refusal, each a whole page."""
        browser, body = self.open_settings()
        yield body
        body = self.to_settings(browser, body)
        self.assertEqual(10, len(self.rows(body)))
        yield self.find(browser, body, 'mail')[1]
        page = self.open_group(browser, body, 'day')
        yield page
        asked = self.press(browser, page, save_to('day'), {'daysperday': '5'})
        self.assertEqual(200, asked[-1][1])
        yield asked[-1][3]
        page = self.open_group(browser, asked[-1][3], 'play')
        refused = self.press(browser, page, save_to('play'), {'turns': '99'})
        self.assertEqual(['turns'], list(self.refused(refused, 'play')))
        yield refused[-1][3]
        yield self.save(browser, refused[-1][3], 'play', {'turns': '12'})

    def test_in_an_older_template(self):
        """A host's own copy of an older template, without the shell's parts and the place for a way out: whole pages, the ways out among their links."""
        self.settings({'turns': '10', 'daysperday': '4', 'gameoffsetseconds': '0'})
        with self.older_template('(?:wayout|staff|pagenav)', 1):
            for number, body in enumerate(self.looked()):
                self.assertIn('</html>', body)
                self.assertRegex(body, r'assets/ui/staff\.css')
                if number > 1:
                    self.assertIn('configuration.php?group=day' if number == 3 else 'configuration.php"', re.sub(r'[?&](?:amp;)?c=[0-9-]+', '', content(body)) + re.sub(r'[?&](?:amp;)?c=[0-9-]+', '', body))
        self.assertEqual(5, number)

    def test_in_the_safe_frame(self):
        """The safe frame gives whole pages, and every press works in it."""
        self.settings({'turns': '10', 'daysperday': '4', 'gameoffsetseconds': '0'})
        with self.safe_frame():
            pages = list(self.looked())
        self.assertEqual(6, len(pages))
        for body in pages:
            self.assertIn('Resurrection: Copyright (c) 2026', body)
            self.assertRegex(body, r'assets/ui/staff\.css')

    # The links ---------------------------------------------------------------------------------------------------------

    def test_every_link_to_a_setting_leads_to_its_place(self):
        """What led to a place on the old page leads to the setting's: Staff Home's "Fix" and sign-ups, Rude Words, Account Mail and the update notice's; and no page of the staff's has an old address."""
        self.settings({'serverurl': '', 'gameadminemail': 'postmaster@localhost.com', 'csp_mode': 'off', 'sourceurl': 'nowhere', 'update_check': '0', 'allowcreation': '0', 'account_mail': '0'})
        browser, body = self.open_settings()
        home = self.follow(browser, self.link(body, 'superuser.php'))[-1][3]
        words = self.follow(browser, self.link(home, 'badword.php'))[-1][3]
        mail = self.follow(browser, self.link(words, 'configuration.php?op=accountmail'))[-1][3]
        place = lambda key: f'configuration.php?group={self.where[key]}&set={key}#rz-row-{key}'
        links = lambda page: [html.unescape(href) for href in re.findall(r"""<a [^>]*href=["'](configuration\.php[^"']*)["']""", content(page))]
        self.assertEqual({place(key) for key in ('serverurl', 'gameadminemail', 'csp_mode', 'sourceurl', 'update_check', 'allowcreation')}, {href for href in links(home) if 'op=' not in href})
        self.assertEqual([place('soap')], links(words))
        self.assertIn(place('account_mail_hourly'), links(mail))
        for page in (home, words, mail, body):
            self.assertNotRegex(content(page), r'#rz-(?:group|set)-')
        for source, keys in ((home, ('serverurl', 'gameadminemail', 'csp_mode', 'sourceurl', 'update_check', 'allowcreation')), (words, ('soap',)), (mail, ('account_mail_hourly',))):
            for key in keys:
                with self.subTest(setting=key):
                    address = place(key).split('#')[0]
                    self.allow(address)
                    hops = self.follow(browser, address)
                    self.assertEqual(200, hops[-1][1])
                    self.assertIn(key, self.lines(hops[-1][3]))

    def test_the_session_keeps_no_more_than_what_a_form_showed(self):
        """What the session keeps of Settings: each group's shown values under its own name, and the groups' tokens; no password and no secret is on the pages, and no value of a setting in an address."""
        secret = 'Synthetic secret of the settings'
        self.settings({'fixture_secret': secret, 'webcron_secret_hash': 'f' * 64, 'turns': '10'})
        browser, body = self.open_settings()
        pages = [body] + [self.open_group(browser, body, group) for group, _ in GROUPS]
        for page in pages:
            self.assertNotIn(secret, page)
            self.assertNotIn('f' * 64, page)
            for href in re.findall(r'href="(configuration\.php\?group=[^"]*)"', page):
                self.assertRegex(html.unescape(href), r'\Aconfiguration\.php\?group=[a-z]+(?:&set=[A-Za-z_]+#rz-row-[A-Za-z_]+)?\Z')
        kept = next(file.read_text(errors='replace') for file in self.sessions.iterdir() if any(value in file.name for value in browser.cookies.values()))
        self.assertEqual({group for group, _ in GROUPS}, set(re.findall(r's:\d+:"([a-z]+)";a:\d+:\{s:\d+:"[A-Za-z_]+";s:', kept[kept.index('game_settings_shown'):])))
        self.assertNotIn('game_settings_snapshot', kept)
        self.assertNotIn(secret, kept)


if __name__ == '__main__':
    unittest.main()
