"""Signing up (maintenance task 50; docs/history/maintenance/MAINT50-20261223.md).

- A refused sign-up is the form again: 400, everything wrong with it found at once and said at its field, the name, the
  address, Female or Male and the invitation kept, both passwords empty. It makes no account and starts no session.
- The sign-up limit is asked first, once the form is in order, and from there every sign-up counts once, however it ends
  (maintenance task 84). A form with something to fix counts for nothing.
- An address another account has, a module that refuses with no reason and an account that could not be made for a reason
  the game does not know get one and the same page. A module's own reason is shown as text.
- A good sign-up signs the player in as login.php does (lib/sign_in.php): the same account row, the same session, both ban
  checks, the same hooks, and a new session ID. Not while the game is full; and whatever goes wrong with the sign-in, the
  page says the character is made and leaves no session.
- An invitation is stored, and pays its 25 points once, at level 4.
- The small pages: sign-up off, an old link, an unknown op, the invitation with sign-up off.

The tests take the visitor's path: the page's own links and forms, and every redirect by its Location header. The server
runs on a symlinked copy of the tree, as test_what_just_happened_http.py's, with a probe module of the test's own that
answers the sign-up's hooks as the test asks. The class removes its accounts and rows and puts back every setting. Each
test fails at 82ffa6f, but the two that hold what did not change: a GET's refusal, and a signed-in player sent back. Those
of maintenance task 84 fail at d5d0608.
"""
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
from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import ATTRIBUTION, COPYRIGHT, ERROR, text  # noqa: E402
from test_anonymous_sessions_http import Browser, CSRF, SESSION  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

INVITER, LOCKED = 'SignUpInviter', 'SignUpLocked'
PASSWORD = 'Synthetic sign-up pass phrase'
PROBE = 'rzsignupprobe'
SETTINGS = ('allowcreation', 'blockdupeemail', 'requireemail', 'requirevalidemail', 'maxonline', 'OnlineCount', 'OnlineCountLast', 'signup_hourly',
            'newestplayer', 'soap', 'account_mail', 'refereraward', 'referminlevel', 'LOGINTIMEOUT', 'fixture_signup')
UNSAID = "This character can't be made with these details. Try another name or another email address."
SHAPE = 'Use 3 to 25 letters and numbers, starting with a letter.'
SHORT, LONG = 'Too short. Use at least 12 characters. A short sentence works.', 'Too long. Use a shorter one.'
DIFFERS, PICK = "This isn't the same as the one above.", 'Pick one.'
NOT_ADDRESS, NEEDED = "That doesn't look like an email address.", 'This game needs an email address.'
MADE = 'Your character is made. Log in to start.'
COUNTS = {1: 'the one thing', 2: 'the two things', 3: 'the three things', 4: 'the four things', 5: 'the five things'}
LEAD = "Your character isn't made yet. Fix {} marked below, and type the password again."
IDS = {'name': 'create-name', 'pass1': 'create-pass1', 'pass2': 'create-pass2', 'email': 'create-email', 'sex': 'create-sex'}
# The probe module: what it does is in the setting fixture_signup, and each hook it was called for a line in its file.
MODULE = r'''<?php
function rzsignupprobe_getmoduleinfo(){ return ['name'=>'Sign-up probe','version'=>'1.0','author'=>'Test','category'=>'Test','download'=>'']; }
function rzsignupprobe_install(){ return true; }
function rzsignupprobe_uninstall(){ return true; }
function rzsignupprobe_dohook($hook, $args){
	global $session;
	$ask = (array)json_decode((string)getsetting('fixture_signup', ''), true);
	file_put_contents(dirname(__DIR__) . '/probe/called', json_encode([$hook, $args, 'passwords' => isset($_POST['pass1']) || isset($_POST['pass2']) || isset($_REQUEST['pass1']),
		'loggedin' => (bool)$session['loggedin']]) . "\n", FILE_APPEND);
	if ($hook === 'create-form') { rawoutput('<input type="hidden" name="probe" value="here">'); return $args; }
	if ($hook === 'check-create' && array_key_exists('blockaccount', $ask)) return $ask + $args;
	if ($hook === 'check-create' && isset($ask['first'])) resurrection_create_account($args['name'], $ask['first']);
	if ($hook === 'process-create' && isset($ask['sql'])) db_query($ask['sql'], true, [$args['acctid']]);
	if (($ask['throw'] ?? '') === $hook) throw new RuntimeException('Synthetic probe failure');
	if (($ask['ends'] ?? '') === $hook) { output('Synthetic probe page'); page_footer(); }
	return $args;
}
'''


class SignUpHttpTests(unittest.TestCase):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, count, setting = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.count, home.StaffHomeHttpTests.setting
    server_time = home.StaffHomeHttpTests.server_time
    press = players.PlayersAdminHttpTests.press

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-sign-up-')
        work = Path(cls.work.name)
        cls.config = work / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")
        cls.tree = work / 'tree'
        cls.tree.mkdir()
        for entry in ROOT.iterdir():
            if entry.name not in {'dbconnect.php', '.git', 'modules', 'resurrection-setup.php', 'resurrection-setup-failures.php'}:
                os.symlink(entry, cls.tree / entry.name)
        os.symlink(cls.config, cls.tree / 'dbconnect.php')
        (cls.tree / 'modules').mkdir()
        for entry in (ROOT / 'modules').iterdir():
            os.symlink(entry, cls.tree / 'modules' / entry.name)
        (cls.tree / 'modules' / (PROBE + '.php')).write_text(MODULE)
        cls.probe = cls.tree / 'probe'
        cls.probe.mkdir()
        cls.probe.chmod(0o777)  # as root, the server runs as nobody
        cls.sessions = work / 'sessions'
        cls.sessions.mkdir()
        cls.error_log = work / 'php-errors.log'
        cls.error_log.touch()
        cls.mail = mail_capture.MailCapture(exit_code=0)
        cls.db, cls.saved, cls.accounts, cls.modules, cls.logs = None, {}, {}, [], {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.saved = {key: [row['value'] for row in cls.query('SELECT value FROM settings WHERE setting=?', [key])] for key in SETTINGS}
            cls.logs = {table: int(cls.query(f'SELECT COALESCE(MAX({key}),0) AS n FROM {table}')[0]['n']) for table, key in
                        (('account_mail_log', 'eventid'), ('debuglog', 'id'), ('gamelog', 'logid'), ('faillog', 'eventid'), ('news', 'newsid'))}
            cls.modules = cls.query('SELECT modulename,active FROM modules')
            for login in (INVITER, LOCKED):
                cls.accounts[login] = cls.make_account(login, 0)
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
                for acctid in cls.accounts.values():
                    cls.remove_account(acctid)
                for row in cls.modules:
                    cls.query('UPDATE modules SET active=? WHERE modulename=?', [row['active'], row['modulename']])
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
        """Removes every account the forms made, the probe and the bans, and puts the settings back."""
        kept = list(cls.accounts.values()) or [0]
        for row in cls.query("SELECT acctid FROM accounts WHERE login LIKE 'SignUp%' AND acctid NOT IN (" + ','.join('?' * len(kept)) + ')', kept):
            for table, column in (('mail', 'msgto'), ('module_userprefs', 'userid')):
                cls.query(f'DELETE FROM {table} WHERE {column}=?', [row['acctid']])
            cls.remove_account(row['acctid'])
        cls.query('DELETE FROM mail WHERE msgto IN (' + ','.join('?' * len(kept)) + ')', kept)
        # The kept page of an account a test or its module deleted: any made after the class's own two.
        cls.query('DELETE FROM accounts_output WHERE acctid>? AND acctid NOT IN (SELECT acctid FROM accounts)', [max(kept)])
        cls.query("DELETE FROM bans WHERE banner='SignUpFixture'")
        cls.query('DELETE FROM modules WHERE modulename=?', [PROBE])
        cls.query('DELETE FROM module_hooks WHERE modulename=?', [PROBE])
        for table, last in cls.logs.items():
            key = {'account_mail_log': 'eventid', 'debuglog': 'id', 'gamelog': 'logid', 'faillog': 'eventid', 'news': 'newsid'}[table]
            cls.query(f'DELETE FROM {table} WHERE {key}>?', [last])
        for key, values in cls.saved.items():
            cls.query('DELETE FROM settings WHERE setting=?', [key])
            for value in values:
                cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [key, value])

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.logged = []  # what a test expects in PHP's error log: one pattern a line
        for path in self.sessions.iterdir():
            path.unlink()
        self.query('UPDATE modules SET active=0')
        for key, value in {'allowcreation': '1', 'blockdupeemail': '0', 'requireemail': '0', 'requirevalidemail': '0', 'maxonline': '0', 'signup_hourly': '100',
                           'account_mail': '0', 'soap': '1', 'refereraward': '25', 'referminlevel': '4', 'fixture_signup': None}.items():
            self.setting(key, value)
        self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [self.accounts[LOCKED]])
        self.query('UPDATE accounts SET locked=0,donation=0,loggedin=0 WHERE acctid=?', [self.accounts[INVITER]])

    def tearDown(self):
        try:
            # No password in any log or kept page, whatever the test did.
            for table in ('faillog', 'gamelog', 'debuglog', 'accounts_output', 'account_mail_log', 'settings'):
                self.assertNotIn(PASSWORD, json.dumps(self.query(f'SELECT * FROM {table}')), table)
            self.remove_rows()
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual(len(self.logged), len(lines), lines)
            for pattern, line in zip(self.logged, lines):
                self.assertRegex(line, pattern)

    # The visitor's path ---------------------------------------------------------------------------------------------

    def ask(self, **what):
        """Turns the probe module on, on every hook of a sign-up, to do `what`."""
        self.setting('fixture_signup', json.dumps(what))
        for path in self.probe.iterdir():
            path.unlink()
        self.query('DELETE FROM modules WHERE modulename=?', [PROBE])
        self.query('DELETE FROM module_hooks WHERE modulename=?', [PROBE])
        self.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [PROBE, '1.0'])
        for hook in ('create-form', 'check-create', 'process-create', 'check-login', 'player-login'):
            self.query('INSERT INTO module_hooks (modulename,location,`function`,whenactive,priority) VALUES (?,?,?,?,?)', [PROBE, hook, PROBE + '_dohook', '', 50])

    def called(self):
        """The hooks the probe was called for, each with what it was given."""
        return [json.loads(line) for path in self.probe.iterdir() for line in path.read_text().splitlines()]

    def good(self, name='SignUpGood', **fields):
        return {'name': name, 'pass1': PASSWORD, 'pass2': PASSWORD, 'email': '', 'sex': '1', **fields}

    def signup(self, fields, browser=None, r=None):
        """create.php's own form, opened and sent with `fields`; None leaves a field out: (status, headers, body)."""
        browser = browser or Browser(self.port)
        status, _, page = browser.request('create.php' + ('' if r is None else '?r=' + r))
        self.assertEqual(200, status)
        action, own = self.form(page, lambda target: target.startswith('create.php'))
        return browser.request(action, {k: v for k, v in {**own, **fields}.items() if v is not None})

    def account(self, login='SignUpGood'):
        rows = self.query('SELECT * FROM accounts WHERE login=?', [login])
        self.assertLessEqual(len(rows), 1)
        return rows[0] if rows else None

    def files(self):
        return sorted(path.name[5:] for path in self.sessions.iterdir())

    def main(self, body):
        return body[body.index('<main'):body.index('</main>')]

    def without_the_clock(self, body):
        """A page without its token and its clock: the count in a link's address holds the second it was made in, and the footer
        the time to the new day."""
        page, footers = re.subn(r'<span class="rz-newday">[^<]*</span>', '', re.sub(r'c=[0-9]+-[0-9]{6}', 'c=', CSRF.sub('', body)))
        self.assertEqual(1, footers)
        return page

    def only_these_play(self):
        """The class's own two are the players the page names as playing now, one a level above the other, for as long as the test takes. Until
        maintenance task 89b it was whoever earlier tests had left there: the time of one could run out between two pages, and of two on one level
        either could stand first."""
        two = [self.accounts[INVITER], self.accounts[LOCKED]]
        kept = self.query('SELECT acctid,level,loggedin,laston,locked FROM accounts WHERE loggedin=1 OR acctid IN (?,?)', two)

        def back():
            for row in kept:
                self.query('UPDATE accounts SET level=?,loggedin=?,laston=?,locked=? WHERE acctid=?', [row[key] for key in ('level', 'loggedin', 'laston', 'locked', 'acctid')])
        self.addCleanup(back)
        self.query('UPDATE accounts SET loggedin=0')
        for level, acctid in enumerate(reversed(two), 1):
            self.query('UPDATE accounts SET level=?,loggedin=1,laston=NOW() + INTERVAL 1 DAY,locked=0 WHERE acctid=?', [level, acctid])

    def tries(self):
        """The rows this test's sign-ups left, in their order: (what became of it, its account)."""
        return [(row['result'], int(row['acctid'])) for row in self.query(
            "SELECT result,acctid FROM account_mail_log WHERE purpose='signup' AND requesterkey='127.0.0.1' AND eventid>? ORDER BY eventid", [self.logs['account_mail_log']])]

    def assertWhole(self, body):
        self.assertNotRegex(body, ERROR)
        self.assertEqual((1, 1), (body.count(COPYRIGHT), body.count(ATTRIBUTION)))

    def assertRefused(self, answer, sent, problems=None, said=None, status=400, needed=False):
        """The form again: over it `said`, or how many fields are marked; each of `problems` at its field; what was sent kept,
        but for the passwords; the form still whole."""
        got, headers, body = answer
        self.assertEqual(status, got, text(body)[:800])
        self.assertWhole(body)
        problems, main = problems or {}, self.main(body)
        self.assertIn('<h1 class="rz-title">Create a Character</h1>', body)
        alert = re.findall(r'<div class="rz-refused" role="alert">(.*?)</div>', main, re.S)
        self.assertEqual([said or LEAD.format(COUNTS[len(problems)])], [html.unescape(line) for line in alert])
        self.assertLess(main.index('role="alert"'), main.index('<form'))
        self.assertEqual(len(problems), main.count('aria-invalid="true"'))
        self.assertEqual(len(problems), main.count('class="rz-why"'))
        for field, why in problems.items():
            name = IDS[field]
            self.assertIn(f'<p class="rz-why" id="{name}-note">{html.escape(why, quote=False)}</p>', main.replace('&#039;', "'"), field)
            self.assertRegex(main, r'aria-invalid="true" aria-describedby="' + name + '-note">', field)
            self.assertNotIn(f'<p class="rz-help" id="{name}-note">', main, 'the reason stands in the help\'s place')
        action, own = self.form(body, lambda target: target.startswith('create.php'))
        self.assertEqual(('', ''), (own['pass1'], own['pass2']))
        self.assertEqual(sent.get('name') or '', own['name'])
        self.assertEqual(sent.get('email') or '', own['email'])
        self.assertEqual(sent.get('sex') if sent.get('sex') in ('0', '1') else None, own.get('sex'))
        self.assertEqual(needed, 'id="create-email"' in main and bool(re.search(r'id="create-email"[^>]* required', main)))
        for password in (sent.get('pass1'), sent.get('pass2')):
            if password:
                self.assertNotIn(html.escape(password), body)
        return action, own

    # The form ---------------------------------------------------------------------------------------------------------

    def test_every_problem_alone(self):
        taken, word = self.accounts[INVITER], self.query("SELECT words FROM nastywords WHERE type='nasty'")[0]['words'].split()
        self.assertTrue(taken and word)
        plain = next(w for w in word if re.fullmatch(r'[a-z]{4,20}', w))
        self.setting('blockdupeemail', '1')
        accents = '\u00e9' * 37  # 37 characters, 74 bytes
        cases = [({'name': name}, {'name': SHAPE}) for name in ('', 'ab', '1abc', 'a' * 26, 'Ro wan', 'R\u00e9mi', '"><script>alert(1)</script>', '{note}{value}', 'Rowan\n')]
        cases += [({'name': INVITER}, {'name': f'{INVITER} is taken. Try another name.'}), ({'name': INVITER.upper()}, {'name': f'{INVITER.upper()} is taken. Try another name.'}),
                  ({'name': plain}, {'name': "That name can't be used here. Try another."}),
                  ({'pass1': 'a' * 11, 'pass2': 'a' * 11}, {'pass1': SHORT}), ({'pass1': '', 'pass2': ''}, {'pass1': SHORT}),
                  ({'pass1': 'a' * 73, 'pass2': 'a' * 73}, {'pass1': LONG}), ({'pass1': accents, 'pass2': accents}, {'pass1': LONG}),
                  ({'pass1': 'Synthetic\0with a NUL', 'pass2': 'Synthetic\0with a NUL'}, {'pass1': LONG}),
                  ({'pass2': 'Another synthetic phrase'}, {'pass2': DIFFERS}), ({'pass2': None}, {'pass2': DIFFERS}),
                  ({'email': 'not an address'}, {'email': NOT_ADDRESS}), ({'email': '"><b>x</b>@example.org'}, {'email': NOT_ADDRESS}),
                  ({'email': 'a' * 120 + '@example.org'}, {'email': NOT_ADDRESS}),
                  ({'sex': None}, {'sex': PICK}), ({'sex': '2'}, {'sex': PICK})]
        accounts = self.count('SELECT COUNT(*) AS n FROM accounts')
        self.ask()
        for changes, problems in cases:
            with self.subTest(changes=changes):
                sent, browser = self.good(**changes), Browser(self.port)
                self.assertRefused(self.signup(sent, browser), sent, problems)
                # No session, no account, nothing counted; and no module was asked about a form that was not right yet.
                self.assertEqual(([], [], {}), (self.files(), [v for _, n, v in browser.set if n == SESSION], {k: v for k, v in browser.cookies.items() if k == SESSION}))
        self.assertEqual(accounts, self.count('SELECT COUNT(*) AS n FROM accounts'))
        self.assertEqual(0, self.count('SELECT COUNT(*) AS n FROM account_mail_log WHERE eventid>?', [self.logs['account_mail_log']]))
        self.assertEqual({'create-form'}, {call['0'] for call in self.called()})
        self.assertEqual({False}, {call['passwords'] for call in self.called()}, 'no password is in reach of the form\'s hook')
        # An address, where the game needs one.
        self.setting('requireemail', '1')
        self.assertRefused(self.signup(self.good()), self.good(), {'email': NEEDED}, needed=True)

    def test_every_problem_at_once_keeps_the_invitation_and_values_that_are_not_text(self):
        self.setting('requireemail', '1')
        sent = {'name': '1x', 'pass1': 'short words', 'pass2': 'other words', 'email': '', 'sex': None}
        action, _ = self.assertRefused(self.signup(sent, r=INVITER), sent, {'name': SHAPE, 'pass1': SHORT, 'pass2': DIFFERS, 'email': NEEDED, 'sex': PICK}, needed=True)
        self.assertEqual('create.php?op=create&r=' + INVITER, action)
        for r, kept in (('=%22%3E%3Cscript%3Ex', ''), ('=No%20One', ''), ('[]=' + INVITER, ''), ('=NobodyHere', '&r=NobodyHere')):
            status, _, body = Browser(self.port).request('create.php?r' + r)
            self.assertEqual((200, 'create.php?op=create' + kept), (status, self.form(body, lambda target: target.startswith('create.php'))[0]))
            self.assertNotIn('<script>x', body)
        # A list where a text belongs is a field with nothing usable in it, never an error.
        browser = Browser(self.port)
        _, _, page = browser.request('create.php')
        fields = {'csrf_token': CSRF.search(page).group(1), 'name[]': 'SignUpGood', 'pass1[]': PASSWORD, 'pass2[]': PASSWORD, 'email[]': 'a@example.org', 'sex[]': '1'}
        self.assertRefused(browser.request('create.php?op=create', fields), {}, {'name': SHAPE, 'pass1': SHORT, 'email': NOT_ADDRESS, 'sex': PICK}, needed=True)

    def test_the_passwords_and_names_that_are_right_make_the_character(self):
        for number, (name, password) in enumerate((('SignUp' + 'a' * 19, 'a' * 12), ('SignUpTwo', 'a' * 72), ('SignUpThree', '\u00e9' * 6), ('SignUpFour', "Rowan's <well> & \\ `4 bucket"))):
            with self.subTest(name=name, password=password):
                browser = Browser(self.port)
                status, headers, body = self.signup(self.good(name, pass1=password, pass2=password, email=f'signup{number}@example.org', sex=str(number % 2)), browser)
                self.assertEqual((303, 'village.php', ''), (status, headers['Location'], body))
                row = self.account(name)
                self.assertEqual((str(number % 2), f'signup{number}@example.org', '0', '1'), (row['sex'], row['emailaddress'], row['referer'], row['loggedin']))
                other = Browser(self.port)
                _, _, page = other.request('home.php')
                self.assertEqual('village.php', other.request('login.php', {**self.form(page, lambda t: t == 'login.php')[1], 'name': name, 'password': password})[1]['Location'])
        self.assertEqual(4, self.count("SELECT COUNT(*) AS n FROM account_mail_log WHERE purpose='signup' AND result='counted' AND eventid>?", [self.logs['account_mail_log']]))

    def test_three_refusals_are_one_page(self):
        self.setting('blockdupeemail', '1')
        address = INVITER.lower() + '@example.org'
        sent = self.good(email=address)
        self.only_these_play()

        def page(prepare, undo):
            """The refusal's whole page without its token, and without the clock."""
            prepare()
            try:
                answer = self.signup(sent)
            finally:
                undo()
            self.assertRefused(answer, sent, said=UNSAID)
            self.assertIsNone(self.account())
            return self.without_the_clock(answer[2])
        off = lambda: self.query('DELETE FROM modules WHERE modulename=?', [PROBE])  # noqa: E731
        free = lambda: self.setting('blockdupeemail', '0')  # noqa: E731
        taken = lambda: self.setting('blockdupeemail', '1')  # noqa: E731
        broken = ("ALTER TABLE accounts ADD CONSTRAINT fixture_signup CHECK (login <> 'SignUpGood')", 'ALTER TABLE accounts DROP CONSTRAINT fixture_signup')
        self.logged.append(r'Resurrection: create\.php failed: RuntimeException at lib/dbwrapper_pdo\.php:\d+$')
        pages = [page(lambda: None, lambda: None),
                 page(lambda: (free(), self.ask(blockaccount=True)), lambda: (off(), taken())),
                 page(lambda: (free(), self.ask(blockaccount=True, msg="`n`4 `0`n")), lambda: (off(), taken())),
                 page(lambda: (free(), self.query(broken[0])), lambda: (self.query(broken[1]), taken()))]
        # The probe's own field is its part of the form, not the refusal.
        pages = [re.sub(r'\n{2,}', '\n', re.sub(r'<input type="hidden" name="probe" value="here">\n*', '', body)) for body in pages]
        self.assertEqual([pages[0]] * 4, pages)
        self.assertEqual(f'<li>Farmboy {INVITER}</li><li>Farmboy {LOCKED}</li>', re.search(r'<ul class="rz-playing-names">(.*?)</ul>', pages[0])[1])
        # With something to fix at a field, the page never says anything about the address.
        short = {**sent, 'pass1': 'tiny word', 'pass2': 'tiny word'}
        self.assertRefused(self.signup(short), short, {'pass1': SHORT})

    def test_a_modules_own_reason_is_text_with_its_colors(self):
        self.ask(blockaccount=1, msg='`$No <b>farmers</b> today{text}.`n`n')
        answer = self.signup(self.good())
        self.assertEqual(400, answer[0])
        self.assertIn('<div class="rz-refused" role="alert"><span class=\'colLtRed\'>No &lt;b&gt;farmers&lt;/b&gt; today{text}.</span></div>', answer[2])
        self.assertEqual({'create-form': None, 'check-create': {'name': 'SignUpGood', 'email': '', 'sex': 1}}, {call['0']: call['1'] or None for call in self.called()})
        self.assertIsNone(self.account())
        # msg alone refuses nobody, as in 1.1.2.
        self.ask(msg='Welcome.')
        self.assertEqual(303, self.signup(self.good())[0])

    def test_the_limit_is_asked_first_and_a_name_taken_in_the_meantime_is_said(self):
        self.setting('signup_hourly', '1')
        self.assertEqual(303, self.signup(self.good('SignUpFirst'))[0])
        sent = self.good(name='ab')
        self.assertRefused(self.signup(sent), sent, {'name': SHAPE})
        status, headers, body = answer = self.signup(self.good())
        minutes = (int(headers['Retry-After']) + 59) // 60
        self.assertRefused(answer, self.good(), status=429, said='Your account was not created: too many sign-ups came from your network in the last hour.'
                           f' Try again in {minutes} minutes. Nothing was changed.')
        # A host's own words for it, with the wait where they put it (maintenance task 89).
        english = 'Your account was not created: too many sign-ups came from your network in the last hour. Try again in %s. Nothing was changed.'
        self.query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES ('en','create',?,?,'tests','1')", [english, 'In %s: 100%% better luck.'])
        try:
            status, headers, body = answer = self.signup(self.good())
            minutes = (int(headers['Retry-After']) + 59) // 60
            self.assertRefused(answer, self.good(), status=429, said=f'In {minutes} minutes: 100% better luck.')
        finally:
            self.query("DELETE FROM translations WHERE author='tests'")
        self.setting('signup_hourly', '100')
        # Someone takes the name after the form was checked: the probe makes that account when check-create runs.
        self.ask(first='Synthetic other phrase')
        self.assertRefused(self.signup(self.good()), self.good(), {'name': 'SignUpGood is taken. Try another name.'})
        self.assertEqual('0', self.account()['loggedin'])

    def test_every_way_a_sign_up_can_end_leaves_one_row(self):
        """From the limit on: an account made leaves its number, and every other end 0, whoever ends the page."""
        self.setting('blockdupeemail', '1')
        used = {'email': INVITER.lower() + '@example.org'}
        constraint = ("ALTER TABLE accounts ADD CONSTRAINT fixture_signup CHECK (login <> 'SignUpGood')", 'ALTER TABLE accounts DROP CONSTRAINT fixture_signup')
        cases = {'an account made': ({}, {}, 303), 'an address in use': ({}, used, 400),
                 "a module's refusal, with its reason": (dict(blockaccount=True, msg='No farmers today.'), {}, 400), "a module's refusal, without one": (dict(blockaccount=True), {}, 400),
                 'a name somebody took in the meantime': (dict(first='Synthetic other phrase'), {}, 400), 'a failure nobody knows': (constraint, {}, 400),
                 'a page a module ends itself': (dict(ends='check-create'), {}, 200), 'a module that fails before the account is made': (dict(throw='check-create'), {}, 500),
                 'a module that fails once it is made': (dict(throw='process-create'), {}, 500)}
        left = []
        for label, (ask, fields, status) in cases.items():
            with self.subTest(label):
                self.query('DELETE FROM accounts WHERE login=?', ['SignUpGood'])
                self.ask(**(ask if isinstance(ask, dict) else {}))
                if ask is constraint:
                    self.query(constraint[0])
                try:
                    got, _, body = self.signup(self.good(**fields))
                finally:
                    if ask is constraint:
                        self.query(constraint[1])
                self.assertEqual(status, got, text(body)[:600])
                left.append(('counted', int(self.account()['acctid']) if label == 'an account made' else 0))
                self.assertEqual(left, self.tries())
                # What it left in PHP's error log: nothing, the game's one line, or PHP's own for a failure nothing catches.
                with self.error_log.open(errors='replace') as log:
                    log.seek(self.log_start)
                    self.assertRegex(log.read(), r'\A' + (r'\[[^\]]*\] Resurrection: create\.php failed: RuntimeException at lib/dbwrapper_pdo\.php:\d+\n\Z' if ask is constraint else
                                                         r'\[[^\]]*\] PHP Fatal error:  Uncaught RuntimeException: Synthetic probe failure in \S+/' + PROBE + r'\.php:\d+\n' if 'throw' in ask else r'\Z'))
                self.log_start = self.error_log.stat().st_size
        self.query('DELETE FROM accounts WHERE login=?', ['SignUpGood'])
        self.ask()
        # A form with something to fix leaves none.
        short = self.good(pass1='tiny word', pass2='tiny word')
        self.assertRefused(self.signup(short), short, {'pass1': SHORT})
        self.assertEqual(left, self.tries())
        # Each of them counts, once: over the limit is one more than there are rows. A try the limit refuses leaves "limited" alone, which counts for nothing.
        self.setting('signup_hourly', str(len(left)))
        for _ in range(2):
            self.assertEqual(429, self.signup(self.good())[0])
            left.append(('limited', 0))
            self.assertEqual(left, self.tries())
        self.assertIsNone(self.account())
        self.setting('signup_hourly', str(len(cases) + 1))
        self.assertEqual(303, self.signup(self.good())[0])
        self.assertEqual([*left, ('counted', int(self.account()['acctid']))], self.tries())
        self.assertEqual(429, self.signup(self.good('SignUpMore'))[0])

    def test_over_the_limit_the_answer_is_one_whatever_address_is_typed(self):
        """Two an hour, and two sign-ups were refused. The page, its status and its headers are the same from then on, but for the
        token and the clock, whether another account has the address or not, and no module is asked about it."""
        self.setting('blockdupeemail', '1')
        self.setting('signup_hourly', '2')
        self.ask()
        inviter, address = self.accounts[INVITER], INVITER.lower() + '@example.org'
        sent = self.good(email=address)
        for _ in range(2):
            self.assertRefused(self.signup(sent), sent, said=UNSAID)
        self.assertEqual([('counted', 0)] * 2, self.tries())
        accounts = self.count('SELECT COUNT(*) AS n FROM accounts')
        answers = []
        try:
            for used in (True, False):
                self.query('UPDATE accounts SET emailaddress=? WHERE acctid=?', [address if used else 'moved-' + address, inviter])
                self.assertEqual(used, self.query('SELECT acctid FROM accounts WHERE emailaddress=?', [address]) != [])
                status, headers, body = answer = self.signup(sent)
                wait = int(headers['Retry-After'])
                self.assertTrue(3000 <= wait <= 3600, wait)
                said = 'Your account was not created: too many sign-ups came from your network in the last hour. Try again in {} minutes. Nothing was changed.'
                self.assertRefused(answer, sent, status=429, said=said.format((wait + 59) // 60))
                # The form's cookie is its token's.
                answers.append((status, [(name, re.sub(r'=[a-f0-9]{24}; expires=[^;]*;', '=;', value)) for name, value in headers.items() if name not in ('Date', 'Retry-After')],
                                self.without_the_clock(body).replace(f'Try again in {(wait + 59) // 60} minutes', '')))
        finally:
            self.query('UPDATE accounts SET emailaddress=? WHERE acctid=?', [address, inviter])
        self.assertEqual(answers[0], answers[1])
        self.assertEqual({'create-form'}, {call['0'] for call in self.called()})
        self.assertEqual([('counted', 0)] * 2 + [('limited', 0)] * 2, self.tries())
        self.assertEqual(accounts, self.count('SELECT COUNT(*) AS n FROM accounts'))

    # Straight into the game -------------------------------------------------------------------------------------------

    def session(self, acctid):
        """What the one session file of `acctid` holds."""
        found = []
        for name in self.files():
            data = json.loads(self.php_eval("ini_set('session.use_cookies','0'); ini_set('session.cache_limiter',''); session_save_path(" + json.dumps(str(self.sessions))
                                            + "); session_id('" + name + "'); session_start(['read_and_close'=>true]); echo json_encode($_SESSION);"))
            if str(data['session']['user'].get('acctid')) == str(acctid):
                found.append(data)
        self.assertEqual(1, len(found))
        return found[0]

    def test_the_sign_in_is_the_one_login_php_makes(self):
        # The same account signed in both ways: by its sign-up, and by login.php for a twin made the same way.
        self.php_eval("chdir(getenv('ROOT')); foreach (['dbwrapper','constants','datacache','settings','accounts'] as $l) require_once 'lib/'.$l.'.php'; require " + json.dumps(str(self.config))
                      + "; db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); resurrection_create_account('SignUpTwin'," + json.dumps(PASSWORD) + ",'',1);")
        self.ask()
        made, twin = Browser(self.port), Browser(self.port)
        # Each has a session already, a refused sign-in's, and has seen its message.
        for browser in (made, twin):
            _, _, page = browser.request('home.php')
            browser.request('login.php', {**self.form(page, lambda t: t == 'login.php')[1], 'name': 'NobodyHere', 'password': 'wrong'})
            page = browser.request('home.php')[2]
        old, old_token = made.cookies[SESSION], self.form(page, lambda t: t == 'login.php')[1]['csrf_token']
        status, headers, _ = self.signup(self.good(), made)
        self.assertEqual((303, 'village.php'), (status, headers['Location']))
        hooks = [call['0'] for call in self.called()]
        self.assertEqual(['create-form', 'check-create', 'process-create', 'check-login', 'player-login'], hooks)
        self.assertEqual([False] * 4 + [True], [call['loggedin'] for call in self.called()])
        status, headers, _ = twin.request('login.php', {**self.form(page, lambda t: t == 'login.php')[1], 'name': 'SignUpTwin', 'password': PASSWORD})
        self.assertEqual((303, 'village.php'), (status, headers['Location']))
        # The rows, but for who they are and when.
        mine, theirs = self.account(), self.account('SignUpTwin')
        own = ('acctid', 'login', 'name', 'password', 'laston', 'regdate')
        self.assertEqual({k: v for k, v in theirs.items() if k not in own}, {k: v for k, v in mine.items() if k not in own})
        self.assertEqual(('1', 'Farmgirl SignUpGood'), (mine['loggedin'], mine['name']))
        # The sessions: the same keys and the same values, but for the account's own, the time, the tokens and how many
        # pages each visitor had opened.
        a, b = self.session(mine['acctid']), self.session(theirs['acctid'])
        self.assertEqual(set(b), set(a))
        self.assertEqual({'session', 'csrf', 'kept_page_reissue', 'auth_version', 'auth_privileges', 'last_visit'}, set(a))
        self.assertEqual((mine['authversion'], '0', True), (str(a['auth_version']), str(a['auth_privileges']), a['kept_page_reissue']))
        # The last page before the sign-in (maintenance task 55): for a new account, the moment it was made.
        self.assertEqual((mine['regdate'], theirs['regdate']), (a['last_visit'], b['last_visit']))
        self.assertEqual({k: v for k, v in b['session'].items() if k not in ('user', 'lasthit', 'counter')},
                         {k: v for k, v in a['session'].items() if k not in ('user', 'lasthit', 'counter')})
        self.assertEqual(set(b['session']), set(a['session']))
        self.assertEqual(set(b['session']['user']), set(a['session']['user']))
        self.assertNotIn('password', a['session']['user'])
        self.assertEqual({k: v for k, v in b['session']['user'].items() if k not in own}, {k: v for k, v in a['session']['user'].items() if k not in own})
        self.assertRegex(a['csrf'], r'\A[a-f0-9]{64}\Z')
        # A new ID; the visitor's old one opens nothing, and its form token passes for nothing.
        self.assertNotIn(made.cookies[SESSION], (old, twin.cookies[SESSION]))
        self.assertNotIn(old, self.files())
        stranger = Browser(self.port)
        stranger.cookies[SESSION] = old
        self.assertIn('index.php', stranger.request('village.php')[1]['Location'])
        self.assertEqual(403, made.request('login.php?op=logout', {'csrf_token': old_token})[0])
        self.assertEqual('1', self.account()['loggedin'])
        # On to the race, as a first sign-in goes.
        hops = self.follow(made, 'village.php')
        self.assertEqual(['village.php', 'newday.php'], [hop[0].split('?')[0] for hop in hops])

    def test_what_a_module_changed_is_what_signs_in(self):
        self.ask(sql="UPDATE accounts SET gold=777,name='`^Squire Changed',superuser=64 WHERE acctid=?")
        self.assertEqual('village.php', self.signup(self.good())[1]['Location'])
        row = self.account()
        session = self.session(row['acctid'])
        self.assertEqual(('777', '`^Squire Changed'), (str(session['session']['user']['gold']), session['session']['user']['name']))
        self.assertEqual((64, int(row['authversion'])), (session['auth_privileges'], session['auth_version']))

    def test_both_ban_checks_hold(self):
        ban = ("INSERT INTO bans (ipfilter,uniqueid,banreason,banner) VALUES (?,?,?,'SignUpFixture')")
        # The visitor's own address: no account.
        self.query(ban, ['127.', '', 'Synthetic address ban'])
        browser = Browser(self.port)
        status, headers, _ = browser.request('create.php?op=create', self.good())
        self.assertEqual((302, 'index.php'), (status, headers['Location']))
        self.assertIn('Synthetic address ban', text(self.follow(browser, 'index.php')[-1][3]))
        self.query("DELETE FROM bans WHERE banner='SignUpFixture'")
        self.assertIsNone(self.account())
        # The account's own last address, which only a module can have set by now: made, and not signed in.
        self.query(ban, ['203.0.113.', '', 'Synthetic account ban'])
        self.ask(sql="UPDATE accounts SET lastip='203.0.113.9' WHERE acctid=?")
        browser = Browser(self.port)
        status, headers, _ = self.signup(self.good(), browser)
        self.assertEqual((302, 'index.php'), (status, headers['Location']))
        self.assertIn('Synthetic account ban', text(self.follow(browser, 'index.php')[-1][3]))
        self.assertEqual('0', self.account()['loggedin'])
        self.assertIn('index.php', browser.request('village.php')[1]['Location'])

    def assertMadeNotSignedIn(self, browser, answer, sentence):
        """The small page: `sentence` and one wide Log In button; the account is made and not playing, and no session is left."""
        status, _, body = answer
        self.assertEqual(200, status, text(body)[:600])
        self.assertWhole(body)
        main = self.main(body)
        self.assertRegex(re.sub(r'(?s)(?:\s|<!--.*?-->)+', ' ', main), r'<div class="rz-small"> ?' + re.escape(sentence) + ' ?</div>')
        self.assertRegex(main, r'<div class="rz-next"><a href="home\.php(?:\?c=[0-9-]+)?"[^>]*class="button rz-button-primary">Log In</a></div>')
        self.assertEqual(1, main.count('<a '))
        self.assertNotIn("isn't made", text(body))
        self.assertNotIn(SESSION, browser.cookies)
        self.assertEqual([], self.files())

    def test_a_full_game_makes_the_character_and_does_not_sign_in(self):
        # Whoever an earlier test left playing is counted too, so the limit is set from the count: one place free, or none.
        # A day to be idle in, so that nobody stops counting while this runs.
        self.setting('LOGINTIMEOUT', '86400')
        self.query('UPDATE accounts SET loggedin=1,laston=NOW() WHERE acctid=?', [self.accounts[INVITER]])
        online = self.count("SELECT COUNT(*) AS n FROM accounts WHERE locked=0 AND loggedin=1 AND laston>?", [self.server_time(-86400)])
        self.assertGreater(online, 0)
        for most, stored, age, full in ((online + 1, online + 1, 0, True), (online + 1, online + 5, 0, True), (online + 1, 0, 0, False),
                                        (online + 1, online + 5, 3600, False), (online, 0, 3600, True), (0, online + 5, 0, False)):
            with self.subTest(most=most, stored=stored, age=age):
                self.query('DELETE FROM accounts WHERE login=?', ['SignUpGood'])
                self.setting('maxonline', str(most))
                browser = Browser(self.port)
                _, _, page = browser.request('create.php')
                # Set once the form is open: every signed-out page takes the count again.
                self.setting('OnlineCount', str(stored))
                self.setting('OnlineCountLast', str(int(self.php_eval('echo time();')) - age))
                answer = browser.request('create.php?op=create', {**self.good(), 'csrf_token': CSRF.search(page).group(1)})
                if full:
                    self.assertMadeNotSignedIn(browser, answer, 'Your character is made. The game is full right now, so log in when some players have left.')
                    self.assertEqual('0', self.account()['loggedin'])
                else:
                    self.assertEqual((303, 'village.php'), (answer[0], answer[1]['Location']))
                    for path in self.sessions.iterdir():
                        path.unlink()

    def test_a_sign_in_that_fails_says_the_character_is_made(self):
        own = r'Resurrection: create\.php failed: '
        cases = {'locked by a module': (dict(sql='UPDATE accounts SET locked=1 WHERE acctid=?'), None),
                 'held back by a module': (dict(sql="UPDATE accounts SET emailvalidation='waiting' WHERE acctid=?"), None),
                 'removed by a module': (dict(sql='DELETE FROM accounts WHERE acctid=?'), None),
                 'refused by resurrection_begin_login()': (dict(), own + r'RuntimeException at lib/dbwrapper_pdo\.php'),
                 'stored state that cannot be read': (dict(sql="UPDATE accounts SET prefs='x' WHERE acctid=?"), own + 'ResurrectionSignInState at lib/sign_in'),
                 'a module that fails before the sign-in is done': (dict(throw='check-login'), own + r'RuntimeException at \S*modules/' + PROBE),
                 'a module that fails after it': (dict(throw='player-login'), own + r'RuntimeException at \S*modules/' + PROBE)}
        for label, (ask, line) in cases.items():
            with self.subTest(label):
                self.query('DELETE FROM accounts WHERE login=?', ['SignUpGood'])
                self.ask(**ask)
                browser = Browser(self.port)
                if line:
                    self.logged.append(line)
                if 'begin_login' in label:
                    self.query("ALTER TABLE accounts ADD CONSTRAINT fixture_signup CHECK (login <> 'SignUpGood' OR loggedin = 0)")
                try:
                    answer = self.signup(self.good(), browser)
                finally:
                    if 'begin_login' in label:
                        self.query('ALTER TABLE accounts DROP CONSTRAINT fixture_signup')
                self.assertMadeNotSignedIn(browser, answer, MADE)
                row = self.account()
                self.assertEqual('removed' in label, row is None)
                if row is not None:
                    self.assertEqual('0', row['loggedin'])
                    self.assertEqual(1, self.count("SELECT COUNT(*) AS n FROM account_mail_log WHERE acctid=? AND result='counted'", [row['acctid']]))

    def test_a_signed_in_player_never_reaches_it(self):
        browser, _ = self.sign_in(INVITER)
        accounts = self.count('SELECT COUNT(*) AS n FROM accounts')
        for data in (None, self.good()):
            for path in ('create.php', 'create.php?op=create', 'create.php?r=' + INVITER):
                status, headers, _ = browser.request(path, data)
                self.assertEqual((302, 'badnav.php'), (status, headers['Location']), path)
        self.assertEqual(accounts, self.count('SELECT COUNT(*) AS n FROM accounts'))
        self.assertEqual('1', self.query('SELECT loggedin FROM accounts WHERE acctid=?', [self.accounts[INVITER]])[0]['loggedin'])

    # An invitation ----------------------------------------------------------------------------------------------------

    def test_an_invitation_is_stored_and_pays_once_at_level_four(self):
        inviter, points = self.accounts[INVITER], lambda: self.query('SELECT donation FROM accounts WHERE acctid=?', [self.accounts[INVITER]])[0]['donation']
        # The inviter is playing all along.
        host, village = self.sign_in(INVITER)
        friend = Browser(self.port)
        _, _, page = friend.request('referral.php?r=' + INVITER)
        path, status, page = self.press(friend, page, 'create.php?r=' + INVITER)
        action, own = self.form(page, lambda target: target.startswith('create.php'))
        sent = self.good(pass1='tiny word', pass2='tiny word')
        action, own = self.assertRefused(friend.request(action, {**own, **sent}), sent, {'pass1': SHORT})
        self.assertEqual(303, friend.request(action, {**own, **self.good()})[0])
        made = self.account()
        self.assertEqual(str(inviter), made['referer'])
        # The race and the specialty are task 51's; here the player is past them, one win from level 4.
        self.query("UPDATE accounts SET race='Human',specialty='MP',lastnewday=?,level=3,experience=100000,attack=1000,defense=1000,hitpoints=1000,maxhitpoints=1000,seenmaster=0,allowednavs=? WHERE acctid=?",
                   [self.today(), 'a:1:{s:11:"village.php";b:1;}', made['acctid']])
        body = self.beat_the_master(friend, 4)
        self.assertEqual(('4', '1'), (self.account()['level'], self.account()['refererawarded']))
        self.assertEqual('25', points())
        letters = self.query('SELECT body FROM mail WHERE msgto=?', [inviter])
        self.assertEqual(1, len(letters))
        # The inviter's next pages keep the points, and referral.php lists the friend.
        self.assertEqual('25', points())
        _, status, _ = self.press(host, village, 'news.php')
        self.assertEqual((200, '25'), (status, points()))
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:12:"referral.php";b:1;}', inviter])
        status, _, listed = host.request('referral.php')
        self.assertEqual(200, status)
        # Maintenance task 66: a row for each friend under "Who Came", with whether the points came.
        row, = re.findall(r'<li class="rz-who">.*?</li>', listed, re.S)
        self.assertRegex(re.sub(r'<[^>]*>|\s+', ' ', row), r'Farmgirl SignUpGood +Level 4\. Your points came *\Z')
        self.assertEqual('25', points())
        # The next level pays nothing more.
        self.query('UPDATE accounts SET seenmaster=0,experience=100000,hitpoints=1000 WHERE acctid=?', [made['acctid']])
        self.press(friend, body, 'village.php')
        self.beat_the_master(friend, 5)
        self.assertEqual(('5', '25'), (self.account()['level'], points()))
        self.assertEqual(1, self.count('SELECT COUNT(*) AS n FROM mail WHERE msgto=?', [inviter]))

    def today(self):
        """The game day, so that no new day waits."""
        return self.php_eval("chdir(getenv('ROOT')); foreach (['dbwrapper','constants','datacache','settings','datetime'] as $l) require_once 'lib/'.$l.'.php'; require "
                             + json.dumps(str(self.config)) + "; db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); echo gmdate('Y-m-d', gametime());")

    def beat_the_master(self, browser, level):
        """From the village by the page's own link to the training yard, a challenge, and rounds until the win: the last page."""
        self.query('UPDATE accounts SET allowednavs=? WHERE login=?', ['a:1:{s:9:"train.php";b:1;}', 'SignUpGood'])
        status, _, body = browser.request('train.php')
        self.assertEqual(200, status, text(body)[:600])
        for op in ['challenge'] + ['fight'] * 40:
            fields = next((dict(f) for target, f in self.forms(body) if target == 'train.php?op=' + op), None)
            self.assertIsNotNone(fields, op + ': ' + text(self.main(body))[:600])
            status, _, body = browser.request('train.php?op=' + op, fields)
            self.assertEqual(200, status, text(body)[:600])
            if self.account()['level'] == str(level):
                return body
        self.fail('no win in forty rounds')

    @staticmethod
    def forms(body):
        forms = home.Forms()
        forms.feed(body)
        return forms.forms

    def test_an_invitation_from_nobody_counts_for_nobody_and_nothing_says_so(self):
        for number, r in enumerate((None, 'NobodyHere', LOCKED, '%22%3E%3Cb%3Ex', "x'%20OR%201=1", INVITER.lower())):
            with self.subTest(r=r):
                name = f'SignUpFrom{number}'
                status, headers, body = self.signup(self.good(name), r=r)
                self.assertEqual((303, 'village.php', ''), (status, headers['Location'], body))
                self.assertEqual(str(self.accounts[INVITER]) if r == INVITER.lower() else '0', self.account(name)['referer'])

    # The small pages ----------------------------------------------------------------------------------------------------

    def assertSmall(self, answer, status, sentence, way, title='Not Now'):
        got, headers, body = answer
        self.assertEqual(status, got, text(body)[:600])
        self.assertWhole(body)
        main = self.main(body)
        self.assertIn(f'<h1 class="rz-title">{title}</h1>', body)
        said = re.sub(r'(?s)(?:\s|<!--.*?-->)+', ' ', main).replace('&#039;', "'")
        self.assertRegex(said, r'<div class="rz-small"> ?' + re.escape(sentence) + ' ?</div>')
        self.assertRegex(main, r'<div class="rz-next"><a href="' + re.escape(html.escape(way[0])) + r'(?:(?:\?|&(?:amp;)?)c=[0-9-]+)?"[^>]*class="button rz-button-primary">' + re.escape(way[1]) + '</a></div>')
        self.assertEqual(1, main.count('<a '))
        self.assertNotIn('rz-scene', body)
        self.assertNotIn('<nav class="rz-nav"', body)

    def test_sign_up_off_an_old_link_and_an_unknown_page(self):
        for path, status, sentence, way in (
                ('create.php?op=val&id=0123456789abcdef', 410, "This link is from an old version of the game. It doesn't work any more.", ('home.php', 'Log In')),
                ('create.php?op=forgot', 400, "That page isn't here. Nothing was changed.", ('create.php', 'Create a Character')),
                ('create.php?op[]=create', 400, "That page isn't here. Nothing was changed.", ('create.php', 'Create a Character'))):
            with self.subTest(path):
                self.assertSmall(Browser(self.port).request(path), status, sentence, way)
        browser = Browser(self.port)
        _, _, page = browser.request('create.php')
        token = CSRF.search(page).group(1)
        self.setting('allowcreation', '0')
        closed = "New characters can't be made right now."
        self.assertSmall(Browser(self.port).request('create.php?r=' + INVITER), 200, closed, ('home.php', 'Home'))
        self.assertSmall(browser.request('create.php?op=create', {**self.good(), 'csrf_token': token}), 200, closed, ('home.php', 'Home'))
        self.assertIsNone(self.account())
        # The invitation: the sentence in the button's place, and the way round.
        status, _, body = Browser(self.port).request('referral.php?r=' + INVITER)
        main = self.main(body)
        self.assertEqual(200, status)
        self.assertNotIn('create.php', body)
        self.assertIn('<div class="rz-goon"><p class="rz-goon-closed">New characters can&#039;t be made right now.</p>', main)
        self.assertRegex(main, r'<a class="rz-quietlink" href="home\.php\?r=' + INVITER + '">Look around first</a>')
        self.assertEqual([], self.files())

    def test_a_get_is_refused_as_it_was(self):
        for path in ('login.php', 'create.php?op=create'):
            self.assertEqual((403, 'Invalid form submission.'), Browser(self.port).request(path)[::2], path)


if __name__ == '__main__':
    unittest.main()
