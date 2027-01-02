"""Modules, one module's settings, Web Maintenance and Account Mail over HTTP, as a staff member uses them (maintenance task 78b;
docs/UI-DESIGN-SPEC.md, "Modules" and the four sections after it).

These tests take the staff member's path: they sign in through the home page's form, press the links and the pages' own buttons with the
fields a browser sends, and follow every redirect by its Location header. What each module's own presses did to the database, and what each
module's setting stored, logged and told modules, before the task is tests/fixtures/modules-479e5db.json, made on the code before it by
record() below: the pages are held to it, row by row.

As test_game_settings_http.py, the server runs on a symlinked copy of the tree with its own configuration file, on the installed test
database the shard's install left, with mail going to a capture: nothing leaves the machine. The clock is pinned as
test_event_pages_http.py's is: a game day that has just begun. Every table is compared with what it was, and put back, when a test ends.

CI runs no browser, so the pages are read here as a browser without a script gets them. What the script adds, and how the pages look, is in
tests/browser/staff_shell.py, a local check.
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
import threading
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request
from contextlib import contextmanager

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from php_runtime import supported_php, PHP_STRICT, php_output  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
import page_record  # noqa: E402
import test_dragon_pages_http as dragon  # noqa: E402
import test_fight_page_http as fights  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402
from test_account_mail_http import ERROR, INLINE, LINK, text  # noqa: E402
from test_anonymous_sessions_http import Browser, Forms, Links  # noqa: E402

PASSWORD = 'Synthetic modules and mail password'
STAFF, OTHER = 'ModulesStaff', 'ModulesOther'
SERVER_URL, SENDER = 'https://game.example.org/', 'keeper@example.org'
FIXTURE = ROOT / 'tests' / 'fixtures' / 'modules-479e5db.json'
# A module of this file's keeps what the changesetting hook told it.
TOLD = 'resurrectiontoldfixture'
# The end of what Thornquill's Gallery says of itself since maintenance task 98 (gallery_since()).
GALLERY_SAYS = " Also a player's honors on their page."
TOLD_CODE = """<?php
function NAME_getmoduleinfo(){return ['name'=>'Told Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	if ($hook==='changesetting') db_query('INSERT INTO ' . db_prefix('gamelog') . ' (message,category,filed,date,who) VALUES (?,?,0,NOW(),0)', true, [json_encode($args), 'fixturetold']);
	return $args;
}
"""
# What every page that is shown writes, and what holds a time: left out of the comparison of a table's rows.
PASSING = {'accounts': ['laston', 'lasthit', 'allowednavs', 'restorepage', 'gentime', 'gentimecount', 'gensize', 'lastip', 'uniqueid', 'loggedin', 'authversion', 'lastmotd'],
           'companions': ['companionid'], 'drinks': ['drinkid'], 'modules': ['installdate', 'filemoddate']}
LEFT = ('accounts_output', 'gamelog', 'debuglog', 'referers', 'faillog', 'untranslated', 'account_mail_log', 'account_tokens')
# What the game stores by itself while its pages are shown.
SETTLES = ('newestplayer', 'newestplayername', 'OnlineCount', 'OnlineCountLast', 'last_char_expire', 'lastdboptimize', 'anon_form_secret')
# Two rows of a module's own that no reinstall may touch, and a value that every module that has a setting of its own gets.
MARK = 'mm_fixture'
RACES = [('Dwarf', 'DA', 'racedwarf'), ('Elf', 'MP', 'raceelf'), ('Human', 'TS', 'racehuman'), ('Troll', 'DA', 'racetroll')]
PLACES = {'racedwarf': 'Qexelcrag', 'raceelf': 'Glorfindal', 'racehuman': 'Romar', 'racetroll': 'Glukmoore'}
OPS = ['activate', 'deactivate', 'activate', 'reinstall', 'uninstall', 'install']
SNAPSHOT = r"""
$out = [];
foreach (db_query('SHOW TABLES') as $table) {
	$table = (string)array_values($table)[0];
	if (in_array($table, $left, true)) continue;
	$rows = [];
	foreach (db_query('SELECT * FROM ' . db_identifier($table)) as $row) $rows[] = array_diff_key($row, array_flip($passing[$table] ?? []));
	$columns = array_column(db_query('SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION', true, [$table]), 'c');
	$out[$table] = ['columns' => $columns, 'rows' => $rows];
}
"""


class StaffPages:
    """A server on the installed test database, two staff members, and the way through the pages."""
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
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-modules-and-mail-')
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
        cls.db, cls.file, cls.accounts = None, None, {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            lines = cls.php_eval("require getenv('ROOT') . '/lib/constants.php'; foreach (get_defined_constants(true)['user'] as $n => $v)"
                                 " if (str_starts_with($n, 'SU_') && is_int($v)) echo $n, '=', $v, ' ';").split()
            cls.flags = {line.split('=')[0]: int(line.split('=')[1]) for line in lines}
            single = 0
            for value in cls.flags.values():
                if value & (value - 1) == 0:
                    single |= value
            cls.every = single & ~(cls.flags['SU_DOESNT_GIVE_GROTTO'] | cls.flags['SU_ANYONE_CAN_SET'] | cls.flags['SU_IS_TRANSLATOR'] | cls.flags['SU_DEBUG_OUTPUT'])
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            for login in (STAFF, OTHER):
                cls.accounts[login] = cls.make_account(login, cls.every)
            cls.clock = cls.query("SELECT setting,value FROM settings WHERE setting IN ('game_epoch','gameoffsetseconds')")
            for name, value in {'game_epoch': time.strftime('%Y-%m-%d %H:%M:%S +0000', time.gmtime(time.time() - 60 - 30 * 86400)), 'gameoffsetseconds': '0'}.items():
                cls.setting(name, value)
            cls.file = ROOT / 'modules' / (TOLD + '.php')
            with cls.file.open('x') as out:
                out.write(TOLD_CODE.replace('NAME', TOLD))
            cls.query("INSERT INTO modules (modulename,formalname,moduleauthor,category,description,filename,installdate,installedby,filemoddate,infokeys,active,version)"
                      " VALUES (?,'Told Fixture','Tests','Tests','',?,NOW(),'Tests',NOW(),'|name|',1,'1')", [TOLD, TOLD + '.php'])
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,'changesetting',?,100,'')", [TOLD, TOLD + '_dohook'])
            cls.server = None
            cls.server, cls.port = cls.start_server(work / 'server.out')
        except BaseException:
            cls.cleanup()
            raise

    @classmethod
    def start_server(cls, output, *more):
        arguments = [cls.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(cls.error_log), '-d', 'error_reporting=-1',
                     '-d', 'session.save_path=' + str(cls.sessions), '-d', 'session.gc_probability=0', *cls.mail.args(), *more]
        environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
        # Presses at once need more than one worker.
        environment['PHP_CLI_SERVER_WORKERS'] = '4'
        return start_php_server(arguments, cls.tree, cls.tree, environment, output)

    @classmethod
    def cleanup(cls):
        try:
            if cls.file is not None and cls.file.exists():
                cls.file.unlink()
            if cls.db is not None and cls.db.poll() is None:
                for row in getattr(cls, 'clock', []):
                    cls.setting(row['setting'], row['value'])
                for table in ('module_hooks', 'modules'):
                    cls.query(f'DELETE FROM {table} WHERE modulename=?', [TOLD])
                for acctid in cls.accounts.values():
                    cls.query('DELETE FROM accounts_output WHERE acctid=?', [acctid])
                    cls.query('DELETE FROM accounts WHERE acctid=?', [acctid])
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

    # The database ---------------------------------------------------------------------------------------------------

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
    def setting(cls, name, value):
        """Stores a setting's row, or removes it (None)."""
        cls.query('DELETE FROM settings WHERE setting=?', [name])
        if value is not None:
            cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, str(value)])

    @classmethod
    def make_account(cls, login, flags, **fields):
        """An account with PASSWORD, seen now, at the village: its acctid."""
        address = login.lower() + '@example.org'
        values = {'login': login, 'name': 'Farmboy ' + login, 'password': cls.hash, 'superuser': flags, 'emailaddress': address, 'emailverified': address, 'locked': 0,
                  'emailvalidation': '', 'lastip': '192.0.2.78', 'uniqueid': hashlib.md5(login.encode()).hexdigest(), 'regdate': '2026-12-01 00:00:00', 'restorepage': 'village.php',
                  'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:0:{}', 'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': '', **fields}
        cls.query('DELETE FROM accounts WHERE login=?', [login])
        columns = ','.join('`' + k + '`' for k in values)
        cls.query('INSERT INTO accounts (' + columns + ',laston,lasthit,lastmotd) VALUES (' + ','.join('?' * len(values)) + ',NOW(),NOW(),NOW())', list(values.values()))
        acctid = int(cls.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        cls.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [acctid])
        return acctid

    def snapshot(self, passing=True):
        """Every table's columns and rows, in one PHP process; what a page that is shown writes left out (unless the tables are to be put back)."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME);"
                " [$left, $passing] = json_decode(stream_get_contents(STDIN), true);" + SNAPSHOT +
                " echo json_encode($out, JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);")
        result = subprocess.run([self.php, '-r', PHP_STRICT + code], input=json.dumps([list(LEFT), PASSING if passing else {}]), capture_output=True, text=True, timeout=120,
                                env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.config)))
        tables = json.loads(php_output(result, 'snapshot'))
        tables['settings']['rows'] = [row for row in tables['settings']['rows'] if row['setting'] not in SETTLES]
        return tables

    def difference(self, before, after):
        """What is not in both snapshots: {table: {'gone': rows, 'new': rows}}, a table that went or came with its columns, and of the accounts
        this class made each column that changed. An id and a name of this run's own are said by the login."""
        logins = {str(acctid): login for login, acctid in self.accounts.items()}
        def said(row):
            row = {k: v if v is None else logins.get(str(v), str(v)) if k in ('userid', 'acctid', 'setter', 'target') else str(v) for k, v in row.items()}
            if 'installedby' in row:
                row['installedby'] = {f'Farmboy {login}': login for login in self.accounts}.get(row['installedby'], row['installedby'])
            return json.dumps(row, sort_keys=True)
        found = {}
        for table in sorted({*before, *after}):
            was, now = before.get(table), after.get(table)
            if was == now:
                continue
            if table == 'accounts':
                rows = [{str(row['acctid']): row for row in tables['rows']} for tables in (was, now)]
                changed = {login: {k: [v, rows[1][acctid][k]] for k, v in rows[0][acctid].items() if rows[1][acctid][k] != v} for acctid, login in logins.items()}
                if any(changed.values()):
                    found[table] = {login: columns for login, columns in changed.items() if columns}
                continue
            old, new = sorted(map(said, (was or {'rows': []})['rows'])), sorted(map(said, (now or {'rows': []})['rows']))
            gone, came = list(old), []
            for row in new:
                if row in gone:
                    gone.remove(row)
                else:
                    came.append(row)
            change = {'gone': [json.loads(row) for row in gone], 'new': [json.loads(row) for row in came]}
            if (was or {}).get('columns') != (now or {}).get('columns'):
                change['columns'] = [(was or {}).get('columns'), (now or {}).get('columns')]
            if change != {'gone': [], 'new': []}:
                found[table] = change
        return found

    def put_back(self, tables):
        """Every table as snapshot(False) had it: the ones a module makes are there again, with the rows they had."""
        now = self.snapshot(False)
        for table, was in tables.items():
            if now.get(table) == was or table in LEFT:
                continue
            keep = was['rows']
            if table == 'accounts':
                rows = {row['acctid']: row for row in now[table]['rows']}
                for row in keep:
                    changed = [k for k, v in row.items() if k not in PASSING['accounts'] and rows.get(row['acctid'], row)[k] != v]
                    if changed:
                        self.query('UPDATE accounts SET ' + ','.join(f'`{k}`=?' for k in changed) + ' WHERE acctid=?', [*(row[k] for k in changed), row['acctid']])
                continue
            if table == 'settings':
                self.query('DELETE FROM settings WHERE setting NOT IN (' + ','.join('?' * len(SETTLES)) + ')', list(SETTLES))
            else:
                self.query('DELETE FROM `' + table + '`')
            for row in keep:
                self.query('INSERT INTO `' + table + '` (' + ','.join('`' + c + '`' for c in row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))

    def count(self, sql, parameters=()):
        return int(self.query(sql, parameters)[0]['n'])

    def log_marker(self):
        return self.count('SELECT COALESCE(MAX(logid),0) AS n FROM gamelog')

    def logged(self, marker):
        """The settings lines the game log gained after `marker`."""
        return [row['message'] for row in self.query("SELECT message FROM gamelog WHERE logid>? AND category='settings' ORDER BY logid", [marker])]

    def told(self, marker):
        """What the changesetting hook told modules after `marker`."""
        return [json.loads(row['message']) for row in self.query("SELECT message FROM gamelog WHERE logid>? AND category='fixturetold' ORDER BY logid", [marker])]

    # The way through the pages --------------------------------------------------------------------------------------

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
                # Seth's own settings have a note that begins with the word.
                self.assertNotRegex(body.replace('Warning: If a player', ''), ERROR, path)
                return hops
            self.assertLess(len(hops), 10, [hop[:2] for hop in hops])
            path, data = self.local(path, headers['Location']), None

    def form(self, body, action):
        """The fields a browser submits with the one form that posts to `action`: [(name, value)]."""
        forms = Forms()
        forms.feed(body)
        found = [fields for target, fields in forms.forms if target == action]
        self.assertEqual(1, len(found), f'one form posting to {action}: ' + str([target for target, _ in forms.forms]))
        return list(found[0])

    def allow(self, address, login=STAFF):
        """Opens the 1.1.2 nav filter for one address, so that what answers a request is the page and not the filter."""
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:' + str(len(address.encode())) + ':"' + address + '";b:1;}', self.accounts[login]])

    def sign_in(self, login=STAFF):
        """Signs `login` in through the home page's form, on to the village: its browser."""
        page_record.start_in_village(self.query, self.accounts[login])
        self.query('UPDATE accounts SET loggedin=0, laston=NOW(), lasthit=NOW() WHERE acctid=?', [self.accounts[login]])
        browser = Browser(self.port)
        status, _, home = browser.request('home.php')
        self.assertEqual(200, status)
        hops = self.follow(browser, 'login.php', {**dict(self.form(home, 'login.php')), 'name': login, 'password': PASSWORD})
        self.assertEqual(200, hops[-1][1], [hop[:2] for hop in hops])
        browser.login = login
        return browser

    def open(self, browser, address):
        """An address typed in the address bar, the filter opened for it: the hops."""
        self.allow(address, browser.login)
        return self.follow(browser, address)


def declared(module, php):
    """A module's settings as its file declares them: {key: (label, type, the numbers after it, default)}."""
    code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); function getsetting($n,$d=''){return $d;} function translate_inline($t,$s=false){return $t;}"
            " function is_module_active($m){return false;} function debug($t){} function db_prefix($t){return $t;} foreach (glob('modules/*.php') as $f) { $m=basename($f,'.php');"
            " if (!in_array($m, explode(',', getenv('NAMES')), true)) continue; require_once $f; $i=($m.'_getmoduleinfo')(); $out[$m]=['name'=>$i['name'],'version'=>$i['version'],'author'=>$i['author'],"
            "'category'=>$i['category'],'description'=>$i['description']??'','settings'=>(object)array_filter($i['settings']??[],'is_string',ARRAY_FILTER_USE_KEY),'notes'=>array_values(array_filter($i['settings']??[],'is_int',ARRAY_FILTER_USE_KEY))]; }"
            " echo json_encode($out);")
    result = subprocess.run([php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60, env=dict(os.environ, ROOT=str(ROOT), NAMES=','.join(module)))
    return json.loads(php_output(result, 'declared'))


def bundled():
    """The modules the game ships, in its own order."""
    source = (ROOT / 'lib' / 'installer' / 'bundled_modules.php').read_text()
    return re.findall(r"'([a-z_]+)'", re.search(r'function resurrection_bundled_modules\(\): array \{\s*return \[(.*?)\];', source, re.S)[1])


def another(key, declaration):
    """Another value a setting takes, one step from its default, down for the lower of a pair: (its default, the other)."""
    declaration = declaration[0] if isinstance(declaration, list) else declaration
    form, _, default = declaration.partition('|')
    parts = [part.strip() for part in form.split(',')]
    kind = parts[1] if len(parts) > 1 else ''
    if kind == 'bool':
        return default, '0' if default == '1' else '1'
    if kind == 'floatrange':
        step = float(parts[4])
        return default, ('%g' % (float(default) + step)) if float(default) + step <= float(parts[3]) else ('%g' % (float(default) - step))
    if kind in ('int', 'range'):
        high = int(parts[3]) if len(parts) > 3 else int(default) if key.startswith('min') else None
        return default, str(int(default) + 1 if high is None or int(default) < high else int(default) - 1)
    return default, default + ' Again'


def short(module, did):
    """A difference() in few words, for the fixture: a row by its values, less the module's own name, and one that only changed by what did."""
    found = {}
    for table, change in did.items():
        if table == 'accounts':
            found[table] = change
            continue
        gone, new, line = list(change['gone']), list(change['new']), []
        for row in list(gone):
            same = [other for other in new if all(other.get(key) == row.get(key) for key in ('modulename', 'setting', 'location', 'event_type', 'userid', 'objid', 'objtype') if key in row)]
            if table in ('modules', 'module_settings') and len(same) == 1:
                line.append(['~', row['modulename'] if table == 'modules' else row['setting'], {key: [value, same[0][key]] for key, value in row.items() if same[0][key] != value}])
                gone.remove(row)
                new.remove(same[0])
        for mark, rows in (('-', gone), ('+', new)):
            line += [mark + ' | '.join('' if value is None else str(value) for key, value in row.items() if (key, value) != ('modulename', module)) for row in rows]
        if 'columns' in change:
            line.append(['columns', *(None if columns is None else ' '.join(columns) for columns in change['columns'])])
        found[table] = line
    return found


class ModuleWalk(StaffPages):
    """Every module's presses, one after the other, and what each does to the tables."""

    def people(self):
        """One account for each race the game has, with a specialty, at home in its village."""
        for race, specialty, module in RACES:
            login = 'Modules' + race
            self.accounts[login] = self.make_account(login, 0, race=race, specialty=specialty, location=PLACES[module])

    def there(self):
        for race, specialty, module in RACES:
            self.query('UPDATE accounts SET race=?,specialty=?,location=? WHERE login=?', [race, specialty, PLACES[module], 'Modules' + race])
        self.query("UPDATE companions SET companionlocation=? WHERE name='Grizzly Bear'", [PLACES['racedwarf']])

    def do(self, browser, op, module):
        """A press, by the question at its address: the last page."""
        hops = self.open(browser, f'modules.php?op={op}&module={module}&cat=')
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:500])
        forms = Forms()
        forms.feed(hops[-1][3])
        action, fields = next((target, fields) for target, fields in forms.forms if f'op={op}&module={module}' in target)
        hops = self.follow(browser, action, fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:500])
        return hops

    def walk(self, browser, module):
        """What each of OPS does to the tables, from the module as an install leaves it, with rows of a player's and a thing's own."""
        self.there()
        for op in ('uninstall', 'install'):
            self.do(browser, op, module)
        self.there()
        self.query("INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,'kept')", [module, MARK])
        self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,'1')", [module, MARK, self.accounts[STAFF]])
        self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES (?,'mounts',?,1,'kept')", [module, MARK])
        self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES (?,'drinks',?,1,'kept')", [TOLD, MARK])
        did, before = [], self.snapshot()
        for op in OPS:
            self.do(browser, op, module)
            after = self.snapshot()
            did.append([op, short(module, self.difference(before, after))])
            before = after
        self.query('DELETE FROM module_objprefs WHERE setting=?', [MARK])
        self.query('DELETE FROM module_settings WHERE setting=?', [MARK])
        self.query('DELETE FROM module_userprefs WHERE setting=?', [MARK])
        return did


CONTENT = re.compile(r'<div class="rz-card rz-content[^"]*"[^>]*>(.*)</main>', re.S)
ROW = re.compile(r"<li class='rz-srow( rz-srow-in)?'>(.*?)</li>(?=<li class='rz-srow|</[ou]l>)", re.S)
FOLD = re.compile(r"<details class='rz-fold rz-sline'(?: id=\"[^\"]*\")?( open)?><summary><b>([^<]*)</b>(?: <span>([^<]*)</span>)?</summary><div class='rz-sline-in'>(.*?)</div></details>", re.S)
DONE = re.compile(r'<p class="rz-donenote" role="status">([^<]*)</p>')
WARNING = re.compile(r"<p class='rz-warnline( rz-warnline-good)?'><b>([^<]*)</b> ([^<]*)</p>")
QUESTION = re.compile(r"<section class='rz-ask rz-staff-question' aria-labelledby='rz-staff-question-title'>(.*?)</section>", re.S)
SMALL = re.compile(r'<h1 class="rz-title">([^<]*)</h1>.*?<div class="rz-small">(.*?)</div><div class="rz-next"><a href="([^"]*)"[^>]*>(.*?)</a>', re.S)
TITLE = re.compile(r'<h1 class="rz-title">([^<]*)</h1>')
WAY = re.compile(r'<a class="rz-wayout" href="([^"]+)"[^>]*>.*?<span class="rz-wayout-label">(.*?)</span>', re.S)
EXPIRED = 'That action has expired. Nothing was changed.'
TAKEN = 'That form holds something this page does not take. Nothing was changed.'
BUTTONS = 'Use the buttons on the page. Nothing was changed.'
CHANGED = 'That module changed since you opened the page. Nothing was changed.'
ONLY_OWN = "That isn't one of the game's own modules. Any other can only be turned off. Nothing was changed."
BACK = ('Back to Modules', 'modules.php')


def plain(markup):
    """Markup's words as a reader has them: no tags, one space between."""
    return html.unescape(re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', markup))).strip()


def bare(address):
    """A nav's address without the game's counter."""
    return re.sub(r'[?&]c=[0-9A-Za-z-]+\Z', '', html.unescape(address))


def content(body):
    return body[body.index('<main'):body.index('</main>')]


def rows(markup):
    """A list's rows: what each says and where it and its buttons lead. A button is [label, address, 'link' or 'form', what a screen reader hears]."""
    found = []
    for way, inner in ROW.findall(markup):
        more = re.search(r"<details class='rz-smore'><summary class='button'[^>]*>[^<]*</summary><div>(.*?)</div></details>", inner, re.S)
        acts = inner.replace(more[0], '') if more else inner
        words = re.search(r"<(?:a|div) class='rz-srow-text'(?: href=\"([^\"]*)\")?><b>(.*?)</b>(.*?)</(?:a|div)>", inner, re.S)
        state = re.search(r"<span class='rz-state( rz-state-bad)?'>([^<]*)</span>", inner)
        number = re.search(r"<span class='rz-stepn( rz-stepn-done)?' aria-hidden='true'>(\d+)</span>", inner)
        count = re.search(r"<b class='rz-count[^']*'[^>]*>([0-9,]+)</b>", inner)
        def buttons(part):
            out = []
            for tag in re.findall(r'(<form method="POST".*?</form>|<a class="button.*?</a>)', part, re.S):
                label = re.search(r'aria-label="([^"]*)"', tag)
                out.append([plain(re.sub(r'<input[^>]*>', '', tag)), html.unescape(re.search(r'(?:action|href)="([^"]+)"', tag)[1]), 'form' if tag.startswith('<form') else 'link', html.unescape(label[1]) if label else ''])
            return out
        found.append({'name': plain(words[2]), 'href': html.unescape(words[1]) if way else None, 'step': int(number[2]) if number else None, 'done': bool(number and number[1]),
                      'lines': [plain(re.sub(r"<span class='rz-state.*?</span>", '', line)) for line in re.findall(r'<small>(.*?)</small>', words[3], re.S)],
                      'state': (html.unescape(state[2]), not state[1]) if state else None, 'number': int(count[1].replace(',', '')) if count else None,
                      'acts': buttons(acts), 'more': buttons(more[1]) if more else [], 'said': [plain(line) for line in re.findall(r"<p class='rz-smore-line'>(.*?)</p>", inner, re.S)]})
    assert len(found) == len(re.findall(r"<li class='rz-srow", markup)), 'a row the pattern does not read'
    return found


def options(body):
    """"Show": [(address, words, chosen, its group)]."""
    inner = re.search(r'<select name="list" id="rz-find-list">(.*?)</select>', body, re.S)[1]
    found, group = [], ''
    for name, value, chosen, words in re.findall(r'<optgroup label="([^"]*)">|<option value="([^"]*)"( selected)?>([^<]*)</option>|</optgroup>', inner):
        if name or not (value or words):
            group = html.unescape(name)
        else:
            found.append((html.unescape(value), html.unescape(words), bool(chosen), group))
    return found


def gallery_since(before):
    """The record, which has Thornquill's Gallery at 1.1, with what maintenance task 98 made of it, 1.2, and nothing else: the hooks of a player's page and of the staff's menu and
    the setting linklevel went to the game with the motto and the links, and the two hooks of Edit Your Page's portraits came; its description says so."""
    was = " Also the profile page: honors, a motto and links on the bio page."
    for press in before['modules']['gallery']:
        for sign, hooks in ((sign, press[1].get('module_hooks', [])) for sign in '-+'):
            if hooks and hooks[0][0] == sign:
                rows_ = {hook.split(' | ')[1]: hook for hook in hooks}
                for gone in ('bioactions', 'bioinfo', 'superuser'):
                    del rows_[gone]
                for new in ('chooseportrait', 'ownportraits'):
                    rows_[new] = f'{sign}gallery_dohook | {new} | 50 | '
                press[1]['module_hooks'] = sorted(rows_.values())
        if 'module_settings' in press[1]:
            press[1]['module_settings'] = [row for row in press[1]['module_settings'] if row[1:] != 'linklevel | 5']
        for n, row in enumerate(press[1].get('modules', [])):
            if isinstance(row, str):
                assert row.count(was) == 1 and row.endswith(' | 1.1'), row
                press[1]['modules'][n] = row.replace(was, GALLERY_SAYS)[:-len('1.1')] + '1.2'
    del before['settings']['gallery']['linklevel']
    return before


class ModuleRecordTests(ModuleWalk, unittest.TestCase):
    """The pages held to what the code before the task did."""

    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        try:
            cls.before = gallery_since(json.loads(FIXTURE.read_text()))
            # The record has The Crier's Board's module too, which is gone since maintenance task 101.
            for part in ('modules', 'settings'):
                del cls.before[part]['criersboard']
            cls.names = bundled()
        except BaseException:
            cls.tearDownClass()
            raise

    def setUp(self):
        self.people()
        self.kept = self.snapshot(False)
        self.first_log = self.log_marker()
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        self.put_back(self.kept)
        self.query('DELETE FROM gamelog WHERE logid>?', [self.first_log])
        for race, _, _ in RACES:
            acctid = self.accounts.pop('Modules' + race)
            self.query('DELETE FROM accounts_output WHERE acctid=?', [acctid])
            self.query('DELETE FROM accounts WHERE acctid=?', [acctid])
        self.assertEqual('', self.error_log.read_text(errors='replace')[self.log_start:])
        self.assertEqual([], self.mail.raw())

    def held(self, part):
        """A third of the modules, each walked through every press, against what the fixture has of it."""
        self.assertEqual(sorted(self.names), sorted(self.before['modules']))
        browser = self.sign_in()
        for module in self.names[part::3]:
            with self.subTest(module=module):
                self.assertEqual(self.before['modules'][module], json.loads(json.dumps(self.walk(browser, module))))

    def test_every_press_of_a_third_of_the_modules_does_to_the_tables_what_it_did(self):
        """Each bundled module turned on, off and on, reinstalled, uninstalled and installed: every row of every table that went, came or changed is
        the one the code before the task left, the tables a module makes and what its own steps do to the players among them."""
        self.held(0)

    def test_every_press_of_a_second_third_of_the_modules_does_what_it_did(self):
        self.held(1)

    def test_every_press_of_the_last_third_of_the_modules_does_what_it_did(self):
        self.held(2)

    def stored(self, part):
        """Every other module's settings, each changed alone on its module's page, against what the fixture has of it."""
        about = declared(self.names, self.php)
        self.assertEqual({module: sorted(about[module]['settings']) for module in self.names if about[module]['settings']}, {module: sorted(keys) for module, keys in self.before['settings'].items()})
        browser = self.sign_in()
        for module, keys in self.before['settings'].items():
            for key, declaration in about[module]['settings'].items():
                self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, key, another(key, declaration)[0]])
        for module, keys in list(self.before['settings'].items())[part::2]:
            page = f'configuration.php?op=modulesettings&module={module}'
            for number, (key, was) in enumerate(keys.items()):
                with self.subTest(module=module, setting=key):
                    self.there()
                    default = another(key, about[module]['settings'][key])[0]
                    alone = number == 0
                    others = self.query('SELECT setting,value FROM module_settings WHERE modulename=? AND setting<>?', [module, key])
                    if alone:
                        self.query('DELETE FROM module_settings WHERE modulename=? AND setting<>?', [module, key])
                    body = self.open(browser, page)[-1][3]
                    before, marker = self.snapshot(), self.log_marker()
                    hops = self.follow(browser, page + '&save=1', {**dict(self.form(body, page + '&save=1')), key: was['sent']})
                    self.assertEqual([303, 200], [hop[1] for hop in hops], text(hops[-1][3])[:500])
                    self.assertEqual(page, hops[-1][0])
                    self.assertEqual(was, {'sent': was['sent'], 'did': json.loads(json.dumps(short(module, self.difference(before, self.snapshot())))), 'logged': self.logged(marker), 'told': self.told(marker)})
                    if alone:
                        for row in others:
                            self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', [module, row['setting'], row['value']])
                    self.query('UPDATE module_settings SET value=? WHERE modulename=? AND setting=?', [default, module, key])

    def test_every_setting_of_half_the_modules_is_stored_logged_and_told_as_it_was(self):
        """Each setting of each module, changed alone on its module's page: the row that is stored, what the module does about it, the line in the
        game log and what the changesetting hook is told are what the one form gave before the task. Nothing else is written: not a row that
        changed, nor one there wasn't, with none of the module's other settings stored."""
        self.stored(0)

    def test_every_setting_of_the_other_half_is_stored_logged_and_told_as_it_was(self):
        self.stored(1)


class ModulesAndMailHttpTests(StaffPages, unittest.TestCase):
    """The pages themselves."""

    def setUp(self):
        self.kept = self.snapshot(False)
        self.first_log = self.log_marker()
        self.log_start = self.error_log.stat().st_size
        self.expected_log = []
        self.mail.clear()
        self.made = []

    def tearDown(self):
        self.put_back(self.kept)
        self.query('DELETE FROM gamelog WHERE logid>?', [self.first_log])
        self.query('DELETE FROM account_tokens')
        self.query('DELETE FROM account_mail_log')
        for login in self.made:
            acctid = self.accounts.pop(login)
            self.query('DELETE FROM accounts_output WHERE acctid=?', [acctid])
            self.query('DELETE FROM accounts WHERE acctid=?', [acctid])
        lines = [line for line in self.error_log.read_text(errors='replace')[self.log_start:].splitlines() if line.strip()]
        # A failure a test makes writes the line it says it does, and nothing else is in the log.
        self.assertEqual([], [line for line in lines if not any(known in line for known in self.expected_log)])
        self.assertEqual('1', str(self.query("SELECT IS_FREE_LOCK('resurrection-module-manager') AS n")[0]['n']), 'the lock is held still')

    # What a page is ----------------------------------------------------------------------------------------------------

    def staff(self, login, flags, **fields):
        """Another staff member, for one test."""
        self.accounts[login] = self.make_account(login, flags, **fields)
        self.made.append(login)
        return self.sign_in(login)

    def only(self, *names):
        """The flags named, and no other."""
        return sum(self.flags[name] for name in names)

    def page(self, hops, status=200, title=None):
        """The last page of the hops: its status, its title and the frame's own."""
        body = hops[-1][3]
        self.assertEqual(status, hops[-1][1], text(body)[:800])
        if title is not None:
            self.assertEqual(title, plain(TITLE.search(body)[1]))
        # In the tags alone, and beside an attribute's value: another test's tavern has a name like one, which the game log shows as text.
        tags = re.sub(r'>[^<]*', '>', body)
        self.assertNotRegex(tags, r'(?i)=\s*["\']?\s*javascript:')
        self.assertIsNone(INLINE.search(re.sub(r'"[^"]*"|\'[^\']*\'', '""', tags)))
        self.assertIn('Jim Lunsford</a>. A <a href="https://phoenix233.com"', body)
        self.assertNotIn('>This page<', body)
        return body

    def refused(self, hops, status, message, way=BACK, title='Not Now'):
        """A small page: its status, its words and its one way on, which leads there."""
        body = self.page(hops, status, title)
        found = SMALL.search(body)
        self.assertIsNotNone(found, text(body)[:500])
        self.assertEqual((message, *way), (plain(found[2]), plain(re.sub(r'<span class="rz-key".*?</span>', '', found[4])), bare(found[3])))
        return body

    def go(self, browser, body, address):
        """Presses the page's link to `address`: the hops."""
        parser = Links()
        parser.feed(body)
        found = next((href for href in parser.found if bare(href.split('#')[0]) == address), None)
        self.assertIsNotNone(found, f'no link to {address}: ' + ', '.join(sorted({bare(href) for href in parser.found if 'php' in href}))[:1500])
        return self.follow(browser, found.split('#')[0])

    def press(self, browser, body, address, *more, **changes):
        """Presses a button of the form that posts to `address`: the hops."""
        fields = [(name, changes.get(name, value)) for name, value in self.form(body, address)]
        return self.follow(browser, address, fields + list(more))

    def done(self, hops, address, line):
        """A press's answer: a 303 to `address`, whose page has the line, and has it once."""
        self.assertEqual([303, 200], [hop[1] for hop in hops], text(hops[-1][3])[:500])
        self.assertEqual(address, hops[-1][0])
        body = self.page(hops)
        self.assertEqual([line], [html.unescape(found) for found in DONE.findall(body)])
        return body

    def list(self, browser, address='modules.php'):
        """Modules, by the staff's menu, and the list at `address`, by "Show"."""
        body = self.page(self.open(browser, 'modules.php'), title='Modules')
        if address != 'modules.php':
            hops = self.press(browser, body, 'modules.php', list=address)
            self.assertEqual([303, 200], [hop[1] for hop in hops])
            self.assertEqual(address, hops[-1][0])
            body = self.page(hops, title='Modules')
        return body

    def row(self, body, name):
        found = [row for row in rows(content(body)) if re.fullmatch(re.escape(name) + r'(?: [0-9.]+)?', row['name'])]
        self.assertEqual(1, len(found), name + ': ' + str([row['name'] for row in rows(content(body))]))
        return found[0]

    def more(self, body, name, label):
        """The address a button of a module's row leads to, "More" and what stands beside it."""
        row = self.row(body, name)
        found = [address for said, address, _, _ in row['acts'] + row['more'] if said == label]
        self.assertEqual(1, len(found), (name, label, row))
        return found[0]

    def active(self, *modules):
        return {row['modulename']: int(row['active']) for row in self.query('SELECT modulename,active FROM modules WHERE modulename IN (' + ','.join('?' * len(modules)) + ')', list(modules))}

    def turn(self, on, *modules):
        self.query('UPDATE modules SET active=? WHERE modulename IN (' + ','.join('?' * len(modules)) + ')', [on, *modules])

    def names(self, order, *parameters):
        return [plain(re.sub(r'`.', '', row['formalname'])) for row in self.query('SELECT formalname FROM modules ' + order, list(parameters))]

    def shown(self, body):
        """The modules a list has, in its order, without their versions."""
        return [re.sub(r' [0-9][0-9.]*\Z', '', row['name']) for row in rows(content(body))]

    # Modules: the lists -----------------------------------------------------------------------------------------------

    def test_show_offers_each_list_at_the_address_it_had(self):
        """"Show": every module in four orders, each kind with how many it has in a group of its own, and the ones not installed; each leads by a
        303 to the address the old page had for it, in the order that address gave, and stands chosen there. A list there is not is refused."""
        browser = self.sign_in()
        installed = self.count('SELECT COUNT(*) AS n FROM modules')
        kinds = [(row['category'], int(row['n'])) for row in self.query('SELECT category,COUNT(*) AS n FROM modules GROUP BY category ORDER BY category')]
        body = self.list(browser)
        files = {path.stem for path in (ROOT / 'modules').glob('*.php')} - {row['modulename'] for row in self.query('SELECT modulename FROM modules')}
        expected = [('modules.php', f'All {installed}, by kind', True, ''), ('modules.php?sortby=formalname&order=1', 'All, by name', False, ''), ('modules.php?sortby=active&order=1', 'Turned off first', False, ''),
                    ('modules.php?sortby=installdate&order=0', 'Newest first', False, ''), *(('modules.php?cat=' + urllib.parse.quote(kind), f'{kind} ({count})', False, 'One Kind') for kind, count in kinds),
                    ('modules.php?show=uninstalled', f'Not installed ({len(files)})', False, '')]
        self.assertEqual(expected, options(body))
        self.assertIn('<label for="rz-find-list">Show</label>', body)
        self.turn(1, 'dag', 'fairy')
        orders = {'modules.php': ('ORDER BY category, category, formalname', []), 'modules.php?sortby=formalname&order=1': ('ORDER BY formalname, category', []), 'modules.php?sortby=active&order=1': ('ORDER BY active, category, formalname', []),
                  'modules.php?sortby=installdate&order=0': ('ORDER BY installdate DESC, category, formalname', []), **{'modules.php?cat=' + urllib.parse.quote(kind): ('WHERE category=? ORDER BY installdate DESC, formalname', [kind]) for kind, _ in kinds}}
        for address, (order, parameters) in orders.items():
            with self.subTest(list=address):
                body = self.list(browser, address)
                self.assertEqual([address], [option[0] for option in options(body) if option[2]])
                self.assertEqual(expected and [option[0] for option in expected], [option[0] for option in options(body)])
                self.assertEqual(self.names(order, *parameters), self.shown(body))
                heads = re.findall(r"<div class='rz-shead'><h2>([^<]*)</h2>", content(body))
                self.assertEqual([kind for kind, _ in kinds] if address == 'modules.php' else [html.unescape(kind) for kind in parameters], [html.unescape(head) for head in heads])
                # The page read again is the same list, and its own link in the menu is Modules.
                self.assertEqual(self.shown(body), self.shown(self.page(self.follow(browser, address))))
        for wrong in ('modules.php?op=uninstall&module=dag', 'modules.php?cat=Nobody', 'village.php', ''):
            self.refused(self.press(browser, self.list(browser), 'modules.php', list=wrong), 400, "That isn't a list this page has. Nothing was changed.")

    def test_an_address_with_an_order_of_the_old_headings_gives_that_order(self):
        """Every order the headings of the old lists had, both ways, still answers at its address, and says which it is; no page leads there.
        An order there is not is refused; a kind nobody has any more is every module."""
        browser = self.sign_in()
        self.turn(1, 'dag', 'fairy', 'cities')
        said = {('active', 0): 'turned on first', ('active', 1): 'turned off first', ('formalname', 0): 'by name, Z to A', ('formalname', 1): 'by name', ('moduleauthor', 0): 'by author, Z to A', ('moduleauthor', 1): 'by author',
                ('installdate', 0): 'newest first', ('installdate', 1): 'oldest first', ('category', 1): 'by kind, Z to A'}
        for (column, order), words in said.items():
            address = f'modules.php?sortby={column}&order={order}'
            way = ('DESC' if order else 'ASC') if column == 'category' else ('ASC' if order else 'DESC')
            with self.subTest(address=address):
                body = self.page(self.open(browser, address))
                self.assertEqual(self.names(f'ORDER BY {column} {way}, category, formalname'), self.shown(body))
                first = options(body)[0]
                if address in ('modules.php?sortby=formalname&order=1', 'modules.php?sortby=active&order=1', 'modules.php?sortby=installdate&order=0'):
                    self.assertEqual('modules.php', first[0])
                else:
                    self.assertEqual((address, 'All, ' + words, True, ''), first)
                    self.assertNotIn(address, [option[0] for option in options(self.list(browser))])
            if column != 'category':
                address = f'modules.php?cat=Inn&sortby={column}&order={order}'
                with self.subTest(address=address):
                    body = self.page(self.open(browser, address))
                    self.assertEqual(self.names(f"WHERE category='Inn' ORDER BY {column} {way}, formalname"), self.shown(body))
                    self.assertEqual('modules.php?cat=Inn' if (column, order) == ('installdate', 0) else address, next(option[0] for option in options(body) if option[2]))
        links = re.findall(r'href="([^"]*)"', content(self.list(browser)))
        self.assertEqual([], [link for link in links if 'sortby=' in link or 'order=' in link])
        for address in ('modules.php?sortby=nothing', 'modules.php?show=uninstalled&sorting=active', 'modules.php?cat[]=Inn', 'modules.php?op=nothing'):
            self.refused(self.open(browser, address), 400, "That isn't an address of Modules. Nothing was changed.")
        body = self.page(self.open(browser, 'modules.php?cat=Nobody'))
        self.assertEqual('modules.php', next(option[0] for option in options(body) if option[2]))

    def test_a_modules_row(self):
        """A row: the name and version, who made it as sentences, on or off, and what the module says of itself; the way in to its settings
        for staff who may change them, with "Settings" beside it; under "More" what can be done and its file, when it was installed and by whom.
        No color code and no <br> leaves a mark. A module that isn't one of the game's own says so, and can only be turned off."""
        self.query("UPDATE modules SET installedby='`^Admin `$Rowan',installdate=DATE_SUB(NOW(),INTERVAL 3 DAY) WHERE modulename='dag'")
        self.turn(1, 'dag')
        self.query("UPDATE modules SET formalname='`4Bad <b>Name</b>`0<br>Two',description='`@Green <i>words</i>`n& more',moduleauthor='`#One<br>`$Two.<br />' WHERE modulename=?", [TOLD])
        both = self.sign_in()
        body = self.list(both)
        self.assertNotRegex(content(body), r'`.')
        dag = self.row(body, 'Dag Durnick Bounties')
        settings = 'configuration.php?op=modulesettings&module=dag'
        self.assertEqual(('Dag Durnick Bounties 1.3', settings, ['Darrel Morrone. Updates by Andrew Senger, JT Traub, and Eric Stevens.'], ('On', True)), (dag['name'], dag['href'], dag['lines'], dag['state']))
        self.assertEqual([['Settings', settings, 'link', 'Settings: Dag Durnick Bounties']], dag['acts'])
        self.assertEqual([['Turn Off', 'modules.php?op=deactivate&module=dag', 'link', 'Turn Off: Dag Durnick Bounties'], ['Reinstall', 'modules.php?op=reinstall&module=dag', 'form', 'Reinstall: Dag Durnick Bounties'],
                          ['Uninstall', 'modules.php?op=uninstall&module=dag', 'link', 'Uninstall: Dag Durnick Bounties']], dag['more'])
        self.assertEqual(['dag.php. Installed 3 days ago by Admin Rowan.'], dag['said'])
        self.assertRegex(body, r'<a class="button rz-button-danger" href="modules\.php\?op=uninstall&amp;module=dag"')
        lodge = self.row(body, "The Lodge's Book")
        self.assertEqual(('Off', False), lodge['state'])
        self.assertEqual("What points buy at the Hunter's Lodge: colors in a name, a name for a weapon, an armor or a mount, and nights at the inn paid for ahead. Also points for each dragon kill.", lodge['lines'][1])
        self.assertEqual(['Turn On', 'modules.php?op=activate&module=lodgebook', 'form', "Turn On: The Lodge's Book"], lodge['more'][0])
        # A module without settings leads nowhere, and so does every row for staff who may not change settings.
        gems = self.row(body, 'Find Gems')
        self.assertEqual((None, []), (gems['href'], gems['acts']))
        other = self.staff('ModulesNoSettings', self.only('SU_MANAGE_MODULES'))
        plainly = self.list(other)
        self.assertEqual([], [row['name'] for row in rows(content(plainly)) if row['href'] or row['acts']])
        self.assertNotIn('modulesettings', content(plainly))
        self.assertEqual(dag['more'], self.row(plainly, 'Dag Durnick Bounties')['more'])
        # One that isn't the game's own.
        own = self.row(body, 'Bad <b>Name</b> Two')
        self.assertEqual((None, ['One. Two.', 'Green <i>words</i> & more', "Not one of the game's own modules: it can only be turned off."]), (own['href'], own['lines']))
        self.assertEqual([['Turn Off', f'modules.php?op=deactivate&module={TOLD}', 'link', 'Turn Off: Bad <b>Name</b> Two']], own['more'])
        self.query('UPDATE modules SET active=0 WHERE modulename=?', [TOLD])
        self.assertEqual([], self.row(self.list(both), 'Bad <b>Name</b> Two')['more'])


    # Modules: a press and its question --------------------------------------------------------------------------------

    SAID = {'activate': '{} is on.', 'deactivate': "{} is off. Its settings and every player's preferences for it are kept.", 'reinstall': "{} is installed again. It's off until you turn it on.",
            'uninstall': '{} is uninstalled.', 'install': "{} is installed. It's off until you turn it on."}

    def test_each_press_says_what_it_did_and_goes_back_to_the_list_it_came_from(self):
        """From each choice in "Show" and from an old order: every press answers with a 303 to that list, whose top has one line; the page read
        again has it no more, and the same form sent again is refused with the way back to that list and changes nothing."""
        browser, name = self.sign_in(), 'Find Gems'
        lists = ['modules.php', 'modules.php?sortby=formalname&order=1', 'modules.php?sortby=active&order=1', 'modules.php?sortby=installdate&order=0', 'modules.php?cat=Forest%20Specials',
                 'modules.php?sortby=moduleauthor&order=0', 'modules.php?cat=Forest%20Specials&sortby=active&order=1']
        for address in lists:
            query = address.partition('?')[2]
            self.turn(0, 'findgem')
            with self.subTest(list=address):
                body = self.page(self.open(browser, address))
                for op, label in (('activate', 'Turn On'), ('deactivate', 'Turn Off'), ('reinstall', 'Reinstall'), ('uninstall', 'Uninstall')):
                    to = self.more(body, name, label)
                    self.assertEqual(f'modules.php?op={op}&module=findgem' + ('&' + query if query else ''), to)
                    if op in ('deactivate', 'uninstall'):
                        before = self.kept_rows('findgem')
                        question = self.page(self.go(browser, body, to), title='Modules')
                        self.assertEqual(before, self.kept_rows('findgem'))
                        self.assertEqual(('Modules', address), (plain(WAY.search(question)[2]), bare(WAY.search(question)[1])))
                        self.assertIn(f'<a class=\'button\' href="{html.escape(address)}">Cancel</a>', question)
                        body = question
                    sent = self.form(body, to)
                    self.assertEqual(['action_token', *(['confirmed'] if op in ('deactivate', 'uninstall') else []), 'csrf_token'], sorted(field for field, _ in sent))
                    body = self.done(self.follow(browser, to, sent), address, self.SAID[op].format(name))
                    self.assertEqual([], DONE.findall(self.page(self.follow(browser, address))))
                    before = self.snapshot()
                    self.allow(to)
                    self.refused(self.follow(browser, to, sent), 409, EXPIRED if op != 'uninstall' else CHANGED, ('Back to Modules', address))
                    self.assertEqual({}, self.difference(before, self.snapshot()))
                    body = self.page(self.open(browser, address))
                # And installed again, from the list of the ones that aren't.
                body = self.list(browser, 'modules.php?show=uninstalled')
                to = self.more(body, name, 'Install')
                self.done(self.press(browser, body, to), 'modules.php?show=uninstalled', self.SAID['install'].format(name))

    def kept_rows(self, module):
        """Everything the game holds for one module."""
        return {table: self.query(f'SELECT * FROM {table} WHERE modulename=?', [module]) for table in ('modules', 'module_settings', 'module_userprefs', 'module_objprefs', 'module_hooks', 'module_event_hooks')}

    def test_the_question_before_a_press(self):
        """"Turn Off" and "Uninstall" ask on the asking card, by the module's name, with what they said before and every count; the other three
        still answer their address with one. The button is pressed once. Nothing is changed by looking, nor by an answer it does not offer."""
        browser = self.sign_in()
        self.turn(1, 'dag')
        for table in ('module_userprefs', 'module_objprefs'):
            self.query(f"DELETE FROM {table} WHERE modulename='dag'")
        self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('dag',?,?,'1'),('dag',?,?,'1'),('dag','another',?,'1')", [MARK, self.accounts[STAFF], MARK, self.accounts[OTHER], self.accounts[OTHER]])
        self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('dag','mounts',?,1,'x')", [MARK])
        self.query('DELETE FROM bounty')
        self.query('INSERT INTO bounty (amount,target,setter,setdate) VALUES (100,?,?,NOW()),(200,?,?,NOW())', [self.accounts[STAFF], self.accounts[OTHER]] * 2)
        hooks = self.count("SELECT (SELECT COUNT(*) FROM module_hooks WHERE modulename='dag') + (SELECT COUNT(*) FROM module_event_hooks WHERE modulename='dag') AS n")
        cards = {'deactivate': ('Turn Off Dag Durnick Bounties?', 'Turn Off', ['Players stop seeing it at once: its pages, its events and its links are gone until it is turned on again.', "Its settings and every player's preferences for it are kept."]),
                 'activate': ('Turn On Dag Durnick Bounties?', 'Turn On', ['Players see it at once: its pages, its events and its links.']),
                 'reinstall': ('Reinstall Dag Durnick Bounties?', 'Reinstall', ["Its install step runs again and registers its hooks again. Its settings and every player's preferences for it are kept, and it is left off."]),
                 'uninstall': ('Uninstall Dag Durnick Bounties?', 'Uninstall', ['Uninstalling deletes, for good:', 'Its settings: 5 stored values.', "Every player's preferences for it: 3 values for 2 accounts.",
                               'Its preferences on mounts, creatures and other things: 1 value.', f'Its {hooks} hooks and its entry in this list.', 'Its own uninstall step deletes the bounty table: every bounty, open or closed (2 now).',
                               'This cannot be undone: installing it again starts it with its default settings. To take it out of the game for a while and keep all of this, turn it off instead.'])}
        before = self.snapshot()
        for op, (question, button, lines) in cards.items():
            for address in (f'modules.php?op={op}&module=dag', f'modules.php?op={op}&module=dag&cat=Inn'):
                with self.subTest(address=address):
                    body = self.page(self.open(browser, address), title='Modules')
                    card = QUESTION.search(body)[1]
                    self.assertEqual(question, plain(re.search(r'<h2[^>]*>(.*?)</h2>', card)[1]))
                    self.assertEqual(['Dag Durnick Bounties (dag)', *lines], [plain(line) for line in re.findall(r'<(?:p|li)[^>]*>(.*?)</(?:p|li)>', card, re.S)])
                    self.assertIn(f"<button type='submit' class='button rz-button-danger' data-rz-once>{button}</button>", card)
        self.assertEqual({}, self.difference(before, self.snapshot()))
        address = 'modules.php?op=uninstall&module=dag'
        body = self.page(self.open(browser, address))
        self.refused(self.press(browser, body, address, confirmed='2'), 400, TAKEN)
        # A press that asks first is asked of a form that doesn't say it was, a page from before the task among them.
        fields = [field for field in self.form(self.page(self.open(browser, address)), address) if field[0] != 'confirmed']
        self.assertIn('Uninstall Dag Durnick Bounties?', self.page(self.follow(browser, address, fields)))
        self.assertEqual({}, self.difference(before, self.snapshot()))
        # Installing asks at its address too.
        self.query("DELETE FROM modules WHERE modulename='findgem'")
        body = self.page(self.open(browser, 'modules.php?op=install&module=findgem&show=uninstalled'))
        self.assertIn('Install Find Gems?', plain(QUESTION.search(body)[1]))
        self.assertIn('It is installed with its default settings and left off; turn it on to let players see it.', plain(QUESTION.search(body)[1]))
        self.done(self.press(browser, body, 'modules.php?op=install&module=findgem&show=uninstalled'), 'modules.php?show=uninstalled', self.SAID['install'].format('Find Gems'))

    def test_a_press_that_cannot_be_is_a_small_page_and_changes_nothing(self):
        """A name there is not, one that isn't the game's own, a state that changed, a form that is too old, one that holds something else, no token,
        no POST and a manager that is busy: each its status and its words on the small page, with the way back to the list."""
        browser = self.sign_in()
        self.turn(0, 'dag')
        before = self.snapshot()
        inn = ('Back to Modules', 'modules.php?cat=Inn')
        for address, status, message in [('modules.php?op=activate&module=nobody&cat=Inn', 400, ONLY_OWN), ('modules.php?op=activate&module=x.y&cat=Inn', 400, ONLY_OWN), ('modules.php?op=activate&cat=Inn', 400, ONLY_OWN),
                                         (f'modules.php?op=uninstall&module={TOLD}&cat=Inn', 400, ONLY_OWN), (f'modules.php?op=activate&module={TOLD}&cat=Inn', 400, ONLY_OWN), ('modules.php?op=deactivate&module=nobody&cat=Inn', 400, ONLY_OWN),
                                         ('modules.php?op=install&module=dag&cat=Inn', 409, CHANGED), ('modules.php?op=mass&cat=Inn', 405, BUTTONS),
                                         ('modules.php?op=activate&module=dag&cat=Inn&page=2', 400, "That isn't an address of Modules. Nothing was changed."),
                                         ('modules.php?op=activate&module[]=dag&cat=Inn', 400, "That isn't an address of Modules. Nothing was changed."),
                                         ('modules.php?op=mass&cat=Inn&module=dag', 400, "That isn't an address of Modules. Nothing was changed.")]:
            with self.subTest(address=address):
                self.refused(self.open(browser, address), status, message, inn)
        self.assertEqual({}, self.difference(before, self.snapshot()))
        address = 'modules.php?op=activate&module=dag&cat=Inn'
        made = self.query("SELECT filemoddate FROM modules WHERE modulename='dag'")[0]['filemoddate']
        # Changed meanwhile, by somebody else or an update: the form is of another state.
        for change, back, message in [("UPDATE modules SET active=1 WHERE modulename='dag'", "UPDATE modules SET active=0 WHERE modulename='dag'", EXPIRED), ("UPDATE modules SET filemoddate='2020-01-01 00:00:00' WHERE modulename='dag'", f"UPDATE modules SET filemoddate='{made}' WHERE modulename='dag'", EXPIRED),
                                      ("UPDATE modules SET modulename='dagaway' WHERE modulename='dag'", "UPDATE modules SET modulename='dag' WHERE modulename='dagaway'", CHANGED)]:
            body = self.page(self.open(browser, address))
            self.query(change)
            self.refused(self.press(browser, body, address), 409, message, inn)
            self.query(back)
        body = self.page(self.open(browser, address))
        fields = self.form(body, address)
        self.refused(self.follow(browser, address, [*fields, ('other', '1')]), 400, TAKEN, inn)
        body = self.page(self.open(browser, address))
        self.refused(self.press(browser, body, address, action_token='0' * 64), 409, EXPIRED, inn)
        body = self.page(self.open(browser, address))
        self.refused(self.press(browser, body, address, csrf_token='0' * 64), 403, EXPIRED, ('Return to the game', 'badnav.php'))
        self.assertEqual({}, self.difference(before, self.snapshot()))
        # A module that is uninstalled by somebody else while its question is open.
        self.query("DELETE FROM modules WHERE modulename='findgem'")
        self.refused(self.open(browser, 'modules.php?op=uninstall&module=findgem'), 409, CHANGED)

    def test_a_manager_that_is_busy_is_a_failure_that_changes_nothing(self):
        """Another request holds the manager's lock and does not let it go: 500 on the small page, and the reason in the PHP error log."""
        browser = self.sign_in()
        self.turn(0, 'dag')
        body = self.list(browser)
        self.expected_log.append('modules.php failed: RuntimeException at ')
        self.assertEqual('1', str(self.query("SELECT GET_LOCK('resurrection-module-manager', 0) AS n")[0]['n']))
        try:
            hops = self.press(browser, body, 'modules.php?op=activate&module=dag')
        finally:
            self.query("SELECT RELEASE_LOCK('resurrection-module-manager') AS n")
        self.refused(hops, 500, 'Something went wrong. Nothing was changed. The PHP error log says why.')
        self.assertEqual({'dag': 0}, self.active('dag'))

    def test_two_presses_at_once_do_it_once(self):
        """The same button pressed twice before the first answer comes: one is done, and the other is refused."""
        browser = self.sign_in()
        self.turn(0, 'dag')
        body = self.list(browser)
        to = self.more(body, 'Dag Durnick Bounties', 'Turn On')
        fields = self.form(body, to)
        answers = []
        threads = [threading.Thread(target=lambda: answers.append(browser.request(to, fields))) for _ in range(2)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(timeout=60)
        self.assertEqual([303, 409], sorted(answer[0] for answer in answers))
        self.assertEqual({'dag': 1}, self.active('dag'))

    # Modules: with files of their own ---------------------------------------------------------------------------------

    @contextmanager
    def files(self, changes):
        """The game with other files in modules/, on a server of its own: {module: its file's text, or a function that makes it from the game's}."""
        with tempfile.TemporaryDirectory(prefix='resurrection-other-modules-') as work:
            tree = Path(work) / 'tree'
            tree.mkdir()
            for entry in self.tree.iterdir():
                if entry.name != 'modules':
                    (tree / entry.name).symlink_to(entry.readlink())
            (tree / 'modules').mkdir()
            for entry in (ROOT / 'modules').iterdir():
                (tree / 'modules' / entry.name).symlink_to(entry)
            for module, change in changes.items():
                file = tree / 'modules' / (module + '.php')
                source = change if isinstance(change, str) else change(file.read_text())
                file.unlink(missing_ok=True)
                file.write_text(source)
            kept, tree_kept = (self.server, self.port), self.tree
            type(self).tree = tree
            try:
                server, self.port = self.start_server(Path(work) / 'server.out')
                try:
                    yield tree
                finally:
                    server.terminate()
                    server.wait(timeout=10)
            finally:
                type(self).tree = tree_kept
                self.port = kept[1]

    def test_the_modules_not_installed(self):
        """A row each: who made it, what it says of itself, what it needs and whether that is there, and "Install"; one that can't be installed says
        why and has no button. "Every module is installed." when there is none. No file but the game's own is run to be listed."""
        def needing(source):
            return source.replace('"download"=>"core_module",', '"download"=>"core_module","requires"=>array("cities"=>"1.0|Eric Stevens","fairy"=>"9.9|By a fairy","nobody"=>"2.0|`4The <b>Nobody</b> Module","findgold"=>"1.1|Gold"),', 1)
        self.query("DELETE FROM modules WHERE modulename IN ('findgem','gallery','dag')")
        self.turn(1, 'findgold')
        self.turn(0, 'cities')
        ran = self.work.name + '/ran'
        with self.files({'findgem': needing, 'dag': "<?php\n// dag_getmoduleinfo dag_install\n", 'straylibrary': f"<?php touch('{ran}');"}):
            browser = self.sign_in()
            body = self.list(browser, 'modules.php?show=uninstalled')
            self.assertEqual("<div class='rz-shead'><h2>Not Installed</h2></div>", re.search(r"<div class='rz-shead'>.*?</div>", content(body))[0])
            self.assertEqual(['dag.php', 'Find Gems', "Thornquill's Gallery", 'straylibrary.php'], self.shown(body))
            gems = self.row(body, 'Find Gems')
            self.assertEqual(['Eric Stevens.', "Needs Multiple Cities 1.0, which is turned off.", 'Needs Forest Fairy 9.9, and 1.1 is here.', "Needs The <b>Nobody</b> Module 2.0, which isn't installed.", 'Needs Find Gold 1.1, which is on.'], gems['lines'])
            self.assertEqual([['Install', 'modules.php?op=install&module=findgem&show=uninstalled', 'form', 'Install: Find Gems']], gems['acts'])
            for name, why in (('dag.php', "Its file isn't whole: a part every module has is missing, so it can't be installed."), ('straylibrary.php', "Not one of the game's own modules, so it can't be installed.")):
                self.assertEqual(([why], [], []), tuple(self.row(body, name)[part] for part in ('lines', 'acts', 'more')))
            self.assertFalse(Path(ran).exists())
            for sorting, order in (('name', ['dag.php', 'Find Gems', 'straylibrary.php', "Thornquill's Gallery"]), ('author', None), ('category', None)):
                shown = self.shown(self.page(self.open(browser, f'modules.php?show=uninstalled&sorting={sorting}&order=0')))
                self.assertEqual(sorted(shown), sorted(order or shown))
                self.assertEqual(4, len(shown))
            # What it needs isn't there: the line names both, and nothing is changed.
            before = self.snapshot()
            hops = self.press(browser, self.list(browser, 'modules.php?show=uninstalled'), 'modules.php?op=install&module=findgem&show=uninstalled')
            self.done(hops, 'modules.php?show=uninstalled', "Find Gems can't be installed: it needs Multiple Cities 1.0, which is turned off; Forest Fairy 9.9, and 1.1 is here; The <b>Nobody</b> Module 2.0, which isn't installed. Nothing was changed.")
            self.assertEqual({}, self.difference(before, self.snapshot()))
        self.query("DELETE FROM modules WHERE modulename=?", [TOLD])
        for module, version in (('findgem', '1.1'), ('gallery', '1.2'), ('dag', '1.3')):
            self.query('INSERT INTO modules (modulename,active,version) VALUES (?,0,?)', [module, version])
        self.query("INSERT INTO modules (modulename,active,version) VALUES (?,0,'1')", [TOLD])
        body = self.list(self.sign_in(), 'modules.php?show=uninstalled')
        self.assertEqual(([], True), (rows(content(body)), 'Every module is installed.' in body))
        self.assertNotIn('Several at Once', body)

    def test_a_module_whose_need_is_gone_cannot_be_turned_on(self):
        """Turned on or installed again without what it needs: the line names the module and what it needs, and nothing of it is changed."""
        def needing(source):
            return source.replace('"download"=>"core_module",', '"download"=>"core_module","requires"=>array("cities"=>"1.0|Eric Stevens"),', 1)
        with self.files({'findgem': needing}):
            browser = self.sign_in()
            for on, ops in ((0, ('activate', 'reinstall')), (1, ('reinstall',))):
                self.turn(on, 'findgem')
                for op in ops:
                    before = self.snapshot()
                    to = f'modules.php?op={op}&module=findgem'
                    self.done(self.press(browser, self.list(browser), to), 'modules.php', f"Find Gems can't be {'turned on' if op == 'activate' else 'installed again'}: it needs Multiple Cities 1.0, which is turned off. Nothing was changed.")
                    self.assertEqual({}, self.difference(before, self.snapshot()))
            self.turn(1, 'cities')
            self.turn(0, 'findgem')
            self.done(self.press(browser, self.list(browser), 'modules.php?op=activate&module=findgem'), 'modules.php', 'Find Gems is on.')

    def test_an_uninstall_or_an_install_that_stops_halfway(self):
        """An uninstall step that throws, and one that ran before the module's rows could not be deleted: 500, each in its own words, and the module
        is still installed, with every row, and off. An install step that throws says so too. What a step prints is on no page."""
        def thrower(step):
            return lambda source: source.replace(f'function findgem_{step}(){{', f"function findgem_{step}(){{ output('A line of the step.'); debug('A line for the debug flag.'); throw new RuntimeException('The step stopped.');", 1)
        kept = {table: rows for table, rows in self.kept_rows('findgem').items() if table != 'modules'}
        rows_ = lambda: {table: rows for table, rows in self.kept_rows('findgem').items() if table != 'modules'}
        address = 'modules.php?op=uninstall&module=findgem&cat=Forest%20Specials'
        way = ('Back to Modules', 'modules.php?cat=Forest%20Specials')
        self.expected_log += ['The step stopped.', 'Module uninstall of findgem failed']
        self.turn(1, 'findgem')
        with self.files({'findgem': thrower('uninstall')}):
            browser = self.staff('ModulesDebugs', self.every | self.flags['SU_DEBUG_OUTPUT'])
            hops = self.press(browser, self.page(self.open(browser, address)), address)
            body = self.refused(hops, 500, 'Find Gems: the module uninstall script failed. Its entry, hooks, settings, user prefs and object prefs were not deleted. The module is still installed and is now off. The PHP error log says why.', way)
            self.assertNotIn('A line', body)
            self.assertEqual(({'findgem': 0}, kept), (self.active('findgem'), rows_()))
        browser = self.staff('ModulesDebugsToo', self.every | self.flags['SU_DEBUG_OUTPUT'])
        self.turn(1, 'findgem')
        body = self.page(self.open(browser, address))
        self.query('RENAME TABLE module_objprefs TO module_objprefs_fixture')
        try:
            hops = self.press(browser, body, address)
        finally:
            self.query('RENAME TABLE module_objprefs_fixture TO module_objprefs')
        self.refused(hops, 500, 'Find Gems: the module uninstall script ran, but deleting its entry, hooks, settings, user prefs and object prefs failed, so none of them were deleted. The module is still installed and is now off. Uninstall it again to finish. The PHP error log says why.', way)
        self.assertEqual(({'findgem': 0}, kept), (self.active('findgem'), rows_()))
        self.done(self.press(browser, self.page(self.open(browser, address)), address), 'modules.php?cat=Forest%20Specials', 'Find Gems is uninstalled.')
        self.expected_log.append('modules.php failed: RuntimeException at ')
        with self.files({'findgem': thrower('install')}):
            browser = self.staff('ModulesDebugsThree', self.every | self.flags['SU_DEBUG_OUTPUT'])
            address = 'modules.php?op=install&module=findgem&show=uninstalled'
            hops = self.press(browser, self.list(browser, 'modules.php?show=uninstalled'), address)
            body = self.refused(hops, 500, "Find Gems: the module's own install step failed. The module is installed and off. Reinstall it to finish, or uninstall it. The PHP error log says why.", ('Back to Modules', 'modules.php?show=uninstalled'))
            self.assertNotIn('A line', body)
            self.assertEqual({'findgem': 0}, self.active('findgem'))

    def test_what_a_module_prints_is_shown_nowhere(self):
        """What a module prints while it is installed and removed, and its lines for the debug flag, are on neither the answer nor the page after."""
        def printing(source):
            for step in ('install', 'uninstall'):
                source = source.replace(f'function findgem_{step}(){{', f"function findgem_{step}(){{ output('A line of the step.'); echo 'A bare line.'; debug('A line for the debug flag.');", 1)
            return source
        with self.files({'findgem': printing}):
            browser = self.staff('ModulesPrints', self.every | self.flags['SU_DEBUG_OUTPUT'])
            for op, line in (('reinstall', self.SAID['reinstall']), ('uninstall', self.SAID['uninstall'])):
                to = f'modules.php?op={op}&module=findgem'
                hops = self.press(browser, self.page(self.open(browser, to)), to)
                self.done(hops, 'modules.php', line.format('Find Gems'))
                for _, _, _, body in hops:
                    self.assertNotRegex(body, r'A line of the step|A bare line|for the debug flag|Performing|Deleting module|Running module')

    # Modules: several at once -----------------------------------------------------------------------------------------

    def several(self, body, address):
        """The line that opens at the foot of a list: (what is in it in words, its boxes [(module, name, word)], its buttons)."""
        open_, name, said, inside = FOLD.findall(content(body))[-1]
        self.assertEqual(('', 'Several at Once'), (open_, name))
        self.assertIn(f'<form method="POST" action="{html.escape(address)}">', inside)
        boxes = [(html.unescape(module), html.unescape(words), html.unescape(word)) for module, words, word in re.findall(r"<label><input type='checkbox' name='module\[\]' value=\"([^\"]*)\"><span>([^<]*)(?: <small>([^<]*)</small>)?</span></label>", inside)]
        return html.unescape(said), boxes, re.findall(r'<button type="submit" class="button(?: rz-button-danger)?" name="([a-z]+)" value="1">([^<]*)</button>', inside)

    def test_several_at_once(self):
        """At the foot of one kind's list, a box for each module of it and the four buttons: none, one, several and all of them; "Turn Off" and
        "Uninstall" ask first, naming each with what it loses. Every module in "Not Installed" has a box there, and "Install"."""
        browser = self.sign_in()
        inn, to = 'modules.php?cat=Inn', 'modules.php?op=mass&cat=Inn'
        modules = [row['modulename'] for row in self.query("SELECT modulename FROM modules WHERE category='Inn' ORDER BY installdate DESC, formalname")]
        self.turn(0, *modules)
        body = self.list(browser, inn)
        said, boxes, buttons = self.several(body, to)
        self.assertEqual((f'{len(modules)} modules', modules, {'Off'}), (said, [box[0] for box in boxes], {box[2] for box in boxes}))
        self.assertEqual([('activate', 'Turn On'), ('deactivate', 'Turn Off'), ('reinstall', 'Reinstall'), ('uninstall', 'Uninstall')], buttons)
        self.assertNotIn('Several at Once', self.list(browser))
        tick = lambda *names: [('module[]', name) for name in names]
        # None.
        for op in ('activate', 'deactivate', 'reinstall', 'uninstall'):
            before = self.snapshot()
            body = self.done(self.press(browser, self.list(browser, inn), to, (op, '1')), inn, 'Nothing was ticked. Nothing was changed.')
            self.assertEqual({}, self.difference(before, self.snapshot()))
        # One, several, and all of them; some of them on already.
        body = self.done(self.press(browser, body, to, ('activate', '1'), *tick('dag')), inn, 'Dag Durnick Bounties is on.')
        body = self.done(self.press(browser, body, to, ('activate', '1'), *tick('dag')), inn, 'Dag Durnick Bounties was on already. Nothing was changed.')
        body = self.done(self.press(browser, body, to, ('activate', '1'), *tick(*modules)), inn, f'{len(modules)} modules are on.')
        self.assertEqual({1}, set(self.active(*modules).values()))
        body = self.done(self.press(browser, body, to, ('activate', '1'), *tick(*modules)), inn, f'{len(modules)} modules were on already. Nothing was changed.')
        # "Turn Off" asks.
        question = self.page(self.press(browser, body, to, ('deactivate', '1'), *tick('dag', 'drinks')), title='Modules')
        card = QUESTION.search(question)[1]
        self.assertEqual(['Dag Durnick Bounties (dag)', 'Exotic Drinks (drinks)', 'Players stop seeing them at once: their pages, their events and their links are gone until they are turned on again.',
                          "Their settings and every player's preferences for them are kept."], [plain(line) for line in re.findall(r'<(?:p|li)[^>]*>(.*?)</(?:p|li)>', card, re.S)])
        self.assertEqual('Turn Off These 2 Modules?', plain(re.search(r'<h2[^>]*>(.*?)</h2>', card)[1]))
        self.assertIn(f'<a class=\'button\' href="{inn}">Cancel</a>', card)
        self.assertEqual({'dag': 1, 'drinks': 1}, self.active('dag', 'drinks'))
        fields = self.form(question, to)
        self.assertEqual(['action_token', 'confirmed', 'csrf_token', 'deactivate', 'module[]', 'module[]'], sorted(name for name, _ in fields))
        # An answer for others than the question named, or one from before a module changed, is refused.
        self.refused(self.follow(browser, to, [field for field in fields if field != ('module[]', 'drinks')]), 409, EXPIRED, ('Back to Modules', inn))
        self.assertEqual({'dag': 1, 'drinks': 1}, self.active('dag', 'drinks'))
        body = self.done(self.follow(browser, to, fields), inn, "2 modules are off. Their settings and every player's preferences for them are kept.")
        self.refused(self.follow(browser, to, fields), 409, EXPIRED, ('Back to Modules', inn))
        body = self.done(self.press(browser, self.list(browser, inn), to, ('reinstall', '1'), *tick('dag', 'lovers', 'sethsong')), inn, "3 modules are installed again. They're off until you turn them on.")
        # "Uninstall" says what each loses.
        question = self.page(self.press(browser, body, to, ('uninstall', '1'), *tick('dag', 'lovers', 'sethsong')))
        card = QUESTION.search(question)[1]
        words = plain(card)
        self.assertTrue(words.startswith('Uninstall These 3 Modules? Uninstalling deletes, for good, for each of them: Dag Durnick Bounties (dag) Its settings: 5 stored values.'), words[:300])
        self.assertIn('Its own uninstall step deletes the bounty table: every bounty, open or closed', words)
        self.assertIn('turn them off instead.', words)
        self.assertEqual(3, len(re.findall(r'<p class="rz-ask-name"><strong>', card)))
        self.assertEqual(3, self.count("SELECT COUNT(*) AS n FROM modules WHERE modulename IN ('dag','lovers','sethsong')"))
        self.done(self.press(browser, question, to), inn, '3 modules are uninstalled.')
        # And back, from the list of those that aren't installed; one is by its name.
        out, to = 'modules.php?show=uninstalled', 'modules.php?op=mass&show=uninstalled'
        body = self.list(browser, out)
        said, boxes, buttons = self.several(body, to)
        self.assertEqual(('3 modules', ['dag', 'lovers', 'sethsong'], [('install', 'Install')]), (said, [box[0] for box in boxes], buttons))
        body = self.done(self.press(browser, body, to, ('install', '1'), *tick('lovers')), out, "Violet and Seth Lovers is installed. It's off until you turn it on.")
        self.done(self.press(browser, body, to, ('install', '1'), *tick('dag', 'sethsong')), out, "2 modules are installed. They're off until you turn them on.")
        self.assertEqual(3, self.count("SELECT COUNT(*) AS n FROM modules WHERE active=0 AND modulename IN ('dag','lovers','sethsong')"))

    def test_several_at_once_that_cannot_all_be(self):
        """Among several, one that can't be turned on for what it needs is named with that, and the others are done; one that isn't the game's own
        refuses them all; a list that changed is refused; an uninstall that stops halfway says which went before it and which were not begun."""
        browser = self.sign_in()
        kind, to = 'modules.php?cat=Forest%20Specials', 'modules.php?op=mass&cat=Forest%20Specials'
        way = ('Back to Modules', kind)
        tick = lambda *names: [('module[]', name) for name in names]
        self.query("UPDATE modules SET category='Forest Specials' WHERE modulename=?", [TOLD])
        self.turn(0, 'fairy', 'findgem', 'foilwench')
        before = self.snapshot()
        self.refused(self.press(browser, self.list(browser, kind), to, ('activate', '1'), *tick('fairy', TOLD)), 400, ONLY_OWN, way)
        body = self.list(browser, kind)
        self.turn(1, 'foilwench')
        self.refused(self.press(browser, body, to, ('activate', '1'), *tick('fairy')), 409, EXPIRED, way)
        self.turn(0, 'foilwench')
        for more in ([('activate', '1'), ('reinstall', '1'), *tick('fairy')], [('install', '1'), *tick('fairy')], [('activate', '1'), *tick('fairy', 'fairy')], [('activate', '1'), ('confirmed', '1'), *tick('fairy')], [('other', '1')], [*tick('fairy')]):
            self.refused(self.press(browser, self.list(browser, kind), to, *more), 400, TAKEN, way)
        self.refused(self.press(browser, self.list(browser, kind), to, ('activate', '1'), *tick('dag')), 400, TAKEN, way)
        self.assertEqual({}, self.difference(before, self.snapshot()))
        self.done(self.press(browser, self.page(self.press(browser, self.list(browser, kind), to, ('deactivate', '1'), *tick(TOLD))), to), kind, "Told Fixture is off. Its settings and every player's preferences for it are kept.")
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [TOLD])
        def needing(source):
            return source.replace('"download"=>"core_module",', '"download"=>"core_module","requires"=>array("cities"=>"1.0|Eric Stevens"),', 1)
        def thrower(source):
            return source.replace('function findgem_uninstall(){', "function findgem_uninstall(){ throw new RuntimeException('The step stopped.');", 1)
        self.turn(0, 'cities')
        with self.files({'findgem': lambda source: thrower(needing(source))}):
            browser = self.sign_in()
            self.done(self.press(browser, self.list(browser, kind), to, ('activate', '1'), *tick('fairy', 'findgem', 'foilwench')), kind, "2 modules are on. Find Gems can't be turned on: it needs Multiple Cities 1.0, which is turned off.")
            self.assertEqual({'fairy': 1, 'findgem': 0, 'foilwench': 1}, self.active('fairy', 'findgem', 'foilwench'))
            self.expected_log += ['The step stopped.', 'Module uninstall of findgem failed']
            question = self.page(self.press(browser, self.list(browser, kind), to, ('uninstall', '1'), *tick('fairy', 'findgem', 'foilwench')))
            self.refused(self.press(browser, question, to), 500, 'Find Gems: the module uninstall script failed. Its entry, hooks, settings, user prefs and object prefs were not deleted. The module is still installed and is now off. The PHP error log says why. '
                         'Uninstalled before it: Forest Fairy. Not begun: Foilwench.', way)
            self.assertEqual({'findgem': 0, 'foilwench': 1}, self.active('fairy', 'findgem', 'foilwench'))


    # One module's settings --------------------------------------------------------------------------------------------

    @staticmethod
    def to(module, list=''):
        return f'configuration.php?op=modulesettings&module={module}' + ('&' + list if list else '')

    @staticmethod
    def saves(module, list=''):
        return f'configuration.php?op=modulesettings&module={module}&save=1' + ('&' + list if list else '')

    def values(self, body, module, list=''):
        return {name: value for name, value in self.form(body, self.saves(module, list)) if name not in ('csrf_token', 'action_token')}

    def lines(self, body):
        """The form's lines: {key: (its label, the words beside it, its help, why it was refused, its control)}."""
        found = {}
        for key, name, inside in re.findall(r"<div class='rz-sfield[^']*' id='rz-row-([A-Za-z0-9_]+)'><div class='rz-sfield-name'>(.*?)</div><div class='rz-sfield-set'>(.*?)</div></div>", body, re.S):
            label = re.search(r"<label for='rz-set-" + key + r"'>([^<]*)</label>", name)
            help_ = re.search(r"<span class='rz-form-help' id='rz-set-" + key + r"-help'>([^<]*)</span>", name)
            wrong = re.search(r"<p class='rz-set-refused' id='rz-set-" + key + r"-wrong'>([^<]*)</p>", inside)
            control = re.search(r'<(?:input|select|textarea)[^>]*>', inside)[0]
            self.assertIn(f'id="rz-set-{key}"', control)
            told = [part for part, there in ((f'rz-set-{key}-help', help_), (f'rz-set-{key}-wrong', wrong)) if there]
            self.assertEqual(' '.join(told), (re.search(r"aria-describedby='([^']*)'", control) or ['', ''])[1])
            self.assertEqual(bool(wrong), "aria-invalid='true'" in control)
            found[key] = (html.unescape(label[1]), [html.unescape(mark) for mark in re.findall(r"<span class='rz-smark'>([^<]*)</span>", name)], html.unescape(help_[1]) if help_ else '', html.unescape(wrong[1]) if wrong else '', control)
        return found

    def settings_of(self, module):
        return {row['setting']: row['value'] for row in self.query('SELECT setting,value FROM module_settings WHERE modulename=?', [module])}

    def give(self, module, **values):
        for key, value in values.items():
            self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, key, value])

    def defaults(self, module):
        """The module with every setting as its file declares it: {key: value}."""
        about = declared([module], self.php)[module]
        values = {key: another(key, declaration)[0] for key, declaration in about['settings'].items()}
        self.query('DELETE FROM module_settings WHERE modulename=?', [module])
        self.give(module, **values)
        return values

    def test_a_modules_settings_page(self):
        """Titled by the module's name, its way out the list of Modules it was opened from; the module's own labels, its ranges under them, a yes or
        no and a list as a choice and a number in a plain box; its notes where it has them, and several sections as headings without its name."""
        browser = self.sign_in()
        self.turn(1, 'cedrikspotions', 'dag', 'drinks', 'crazyaudrey', 'sethsong')
        for module in ('cedrikspotions', 'dag', 'drinks', 'crazyaudrey', 'sethsong'):
            self.defaults(module)
        for level, address in enumerate(('modules.php', 'modules.php?cat=Inn', 'modules.php?sortby=active&order=1', 'modules.php?cat=Inn&sortby=moduleauthor&order=0'), 4):
            query = address.partition('?')[2]
            body = self.page(self.open(browser, address))
            row = self.row(body, 'Dag Durnick Bounties')
            self.assertEqual(self.to('dag', query), row['href'])
            body = self.page(self.go(browser, body, row['href']), title='Dag Durnick Bounties')
            self.assertEqual(('Modules', address), (plain(WAY.search(body)[2]), bare(WAY.search(body)[1])))
            self.assertEqual(['Modules'], [plain(item) for item in re.findall(r'<a [^>]*aria-current="page"[^>]*><span class="rz-key"[^>]*>[^<]*</span><span class="rz-navlabel">(.*?)</span>', body)])
            body = self.done(self.press(browser, body, self.saves('dag', query), bountylevel=str(level)), self.to('dag', query), 'Saved: Minimum player level for being a bounty target.')
            self.page(self.go(browser, body, address), title='Modules')
        self.assertEqual(['bountymin', 'bountymax', 'bountylevel', 'bountyfee', 'maxbounties'], list(self.lines(body)))
        self.assertNotIn("<div class='rz-shead'>", content(body))
        self.assertNotIn('Bounty Settings', content(body))
        self.assertIn('data-rz-none="Nothing changed yet" data-rz-one="1 change not saved" data-rz-many="%s changes not saved"', body)
        lines = self.lines(self.page(self.open(browser, self.to('dag'))))
        self.assertEqual(('Percentage of bounty kept by Dag Durnick', [], '', ''), lines['bountyfee'][:4])
        self.assertIn('<input type="text" name="bountyfee"', lines['bountyfee'][4])
        self.assertIn('inputmode="numeric"', lines['bountyfee'][4])
        # Three sections, with a note in the second.
        body = self.page(self.open(browser, self.to('cedrikspotions')), title="Cedrik's Potion Shop")
        self.assertEqual(['Potion Availability', 'Costs', 'Effects'], [html.unescape(head) for head in re.findall(r"<div class='rz-shead'><h2>([^<]*)</h2>", body)])
        lines = self.lines(body)
        self.assertEqual(('Cost for Charm Potion', 'From 1 to 10.'), (lines['charmcost'][0], lines['charmcost'][2]))
        self.assertEqual('From 0.1 to 2.', lines['defmod'][2])
        self.assertIn('inputmode="decimal"', lines['defmod'][4])
        # A top that is PHP's own is not named (maintenance task 89b).
        for module, key, says in (('gallery', 'titleprice', '0 or more.'), ('gallery', 'levelprice', 'From 0 to 6628035.'), ('haberdasher', 'lowesthat', '1 or more.')):
            self.defaults(module)
            self.assertEqual(says, self.lines(self.page(self.open(browser, self.to(module))))[key][2], key)
        self.assertIn('<select name="random"', lines['random'][4])
        self.assertRegex(body, r'<select name="random"[^>]*><option value="0" selected>No</option><option value="1">Yes</option></select>')
        note = '<p class="rz-snote rz-sset-note">Note: Each &lt;x&gt; amount of gems spent will give the effect the potion. The actual effects can vary based on configuration.</p>'
        self.assertLess(body.index("id='rz-row-randcost'"), body.index(note))
        self.assertLess(body.index(note), body.index('<h2>Effects</h2>'))
        # What a label fills in, and no color code; notes in a page of one section.
        self.assertEqual("How drunk before Cedrik won't serve you?", self.lines(self.page(self.open(browser, self.to('drinks'))))['maxdrunk'][0])
        self.assertIn('<p class="rz-snote rz-sset-note">The last ones only need to be different for languages which do not capitalize nouns</p>', self.page(self.open(browser, self.to('crazyaudrey'))))
        body = self.page(self.open(browser, self.to('sethsong')))
        self.assertLess(body.index("id='rz-row-mingems'"), body.index('Set these equal to each other for a fixed amount</p>'))
        self.assertLess(body.index('Set these equal to each other for a fixed amount</p>'), body.index("id='rz-row-mingold'"))
        # With no row stored the page shows what the module's code reads, and a stored value a setting can't take as it is, marked and kept.
        self.query("DELETE FROM module_settings WHERE modulename='dag'")
        self.give('dag', bountyfee='many')
        self.give('cedrikspotions', charmcost='40', ischarm='yes')
        body = self.page(self.open(browser, self.to('dag')))
        self.assertEqual({'bountymin': '50', 'bountymax': '200', 'bountylevel': '3', 'bountyfee': 'many', 'maxbounties': '5'}, self.values(body, 'dag'))
        self.assertEqual((['Not a valid value'], 'The stored value is not one this setting takes. It is kept until you save another.'), self.lines(body)['bountyfee'][1:3])
        body = self.page(self.open(browser, self.to('cedrikspotions')))
        self.assertEqual((['Outside the range'], 'From 1 to 10. The stored value is outside the range. It is kept until you save another.'), self.lines(body)['charmcost'][1:3])
        self.done(self.press(browser, body, self.saves('cedrikspotions'), maxcost='3'), self.to('cedrikspotions'), 'Saved: Cost for Vitality Potion.')
        self.assertEqual(('40', 'yes', '3'), tuple(self.settings_of('cedrikspotions')[key] for key in ('charmcost', 'ischarm', 'maxcost')))

    def test_a_save_stores_only_what_was_changed_whatever_else_changed_meanwhile(self):
        """What play itself changes while the form is open, what another staff member changed and a value that was touched by nobody stay; the same
        setting changed on both sides is this save's; a pair that was broken meanwhile is refused against what is stored now."""
        self.defaults('crazyaudrey')
        self.turn(1, 'crazyaudrey')
        browser, other = self.sign_in(), self.sign_in(OTHER)
        body = self.page(self.open(browser, self.to('crazyaudrey')))
        self.give('crazyaudrey', profit='1205')
        theirs = self.page(self.open(other, self.to('crazyaudrey')))
        self.assertEqual('1205', self.values(theirs, 'crazyaudrey')['profit'])
        self.done(self.press(other, theirs, self.saves('crazyaudrey'), sound='purr', cost='9'), self.to('crazyaudrey'), 'Saved: Cost to pet and 1 more.')
        marker, before = self.log_marker(), self.snapshot()
        # The later save wins and says what it replaced (maintenance task 94).
        body = self.done(self.press(browser, body, self.saves('crazyaudrey'), cost='7', villagepercent='25'), self.to('crazyaudrey'), 'Saved: Cost to pet and 1 more. Cost to pet had changed to 9 since you opened this page.')
        self.assertEqual({'module_settings': [['~', 'cost', {'value': ['9', '7']}], ['~', 'villagepercent', {'value': ['20', '25']}]]}, short('crazyaudrey', self.difference(before, self.snapshot())))
        self.assertEqual(['`@Changed module(`5crazyaudrey`@) setting `^cost`@ from `#9`@ to `&7`0', '`@Changed module(`5crazyaudrey`@) setting `^villagepercent`@ from `#20`@ to `&25`0'], self.logged(marker))
        self.assertEqual([{'module': 'crazyaudrey', 'setting': 'cost', 'old': '9', 'new': '7'}, {'module': 'crazyaudrey', 'setting': 'villagepercent', 'old': '20', 'new': '25'}], self.told(marker))
        self.assertEqual(('1205', 'purr'), (self.values(body, 'crazyaudrey')['profit'], self.values(body, 'crazyaudrey')['sound']))
        # Three of them, none, and one that somebody else set to the same meanwhile.
        body = self.done(self.press(browser, body, self.saves('crazyaudrey'), cost='8', sound='mew', animal='Cat'), self.to('crazyaudrey'), 'Saved: Cost to pet and 2 more.')
        marker, before = self.log_marker(), self.snapshot()
        body = self.done(self.press(browser, body, self.saves('crazyaudrey')), self.to('crazyaudrey'), 'Nothing was changed.')
        self.assertEqual(({}, [], []), (self.difference(before, self.snapshot()), self.logged(marker), self.told(marker)))
        self.give('crazyaudrey', cost='11')
        body = self.done(self.press(browser, body, self.saves('crazyaudrey'), cost='11'), self.to('crazyaudrey'), 'Nothing was changed.')
        self.assertEqual([], self.logged(marker))
        # One setting saved over somebody else's: the line says the value it replaced.
        self.give('crazyaudrey', cost='12')
        self.done(self.press(browser, body, self.saves('crazyaudrey'), cost='6'), self.to('crazyaudrey'), 'Saved: Cost to pet. It had changed to 12 since you opened this page.')
        # A pair broken meanwhile.
        self.defaults('findgold')
        self.turn(1, 'findgold')
        body = self.page(self.open(browser, self.to('findgold')))
        self.give('findgold', maxgold='20')
        hops = self.press(browser, body, self.saves('findgold'), mingold='30')
        body = self.page(hops, 400, 'Find Gold')
        self.assertEqual("This can't be above \"Maximum gold to find (multiplied by level)\", which is 20.", self.lines(body)['mingold'][3])
        self.assertEqual(('30', '20'), tuple(self.values(body, 'findgold')[key] for key in ('mingold', 'maxgold')))
        self.assertEqual('10', self.settings_of('findgold')['mingold'])
        # A pair that is broken as it is stored stops nothing else.
        self.give('sethsong', mingold='90', maxgold='50')
        self.turn(1, 'sethsong')
        body = self.page(self.open(browser, self.to('sethsong')))
        self.done(self.press(browser, body, self.saves('sethsong'), goldloss='6'), self.to('sethsong'), 'Saved: Amount of gold that can be lost.')

    REFUSED = "<p class='rz-form-refused rz-srefused' role='alert'>Nothing was saved. Look at: {}</p>"

    def look(self, *boxes):
        """The line at the top of a refused form: a link to each box, its comma or its period in it."""
        return self.REFUSED.format(' '.join(f"<a href=\"#rz-set-{key}\"><span>{html.escape(label, quote=True).replace('&#x27;', '&#039;')}</span>{',' if place < len(boxes) - 1 else '.'}</a>" for place, (key, label) in enumerate(boxes)))

    def test_every_refusal_is_said_beside_its_box(self):
        """Every kind of value a setting can't take, and every rule between two of them, one and several at once: 400, the form again with everything
        that was typed, a link to each at the top, why beside each; nothing is stored, logged or told."""
        browser = self.sign_in()
        self.turn(1, 'cedrikspotions', 'cities', 'crazyaudrey', 'lodgebook', 'haberdasher', 'dag', 'sethsong', 'findgold')
        whole = lambda low, high: f'Use a whole number from {low} to {high}, with no commas.'
        any_ = 'Use a whole number, with no commas.'
        above = lambda label, value: f'This can\'t be above "{label}", which is {value}.'
        below = lambda label, value: f'This can\'t be below "{label}", which is {value}.'
        low, high, now, random = 'Minimum cost per point of effect', 'Maximum cost per point of effect', 'Current random cost', 'Is the cost per point of potion random'
        zero = "This can't be below 0."
        cases = [('crazyaudrey', {'cost': 'five'}, {'cost': any_}), ('crazyaudrey', {'cost': '1,000'}, {'cost': any_}), ('crazyaudrey', {'cost': ''}, {'cost': any_}), ('crazyaudrey', {'cost': '5.5'}, {'cost': any_}),
                 ('crazyaudrey', {'cost': '99999999999'}, {'cost': whole(-2147483647, 2147483647)}), ('crazyaudrey', {'animal': 'x' * 256}, {'animal': 'Too long. It holds 255 characters, and this has 256.'}), ('crazyaudrey', {'animal': 'a\0b'}, {'animal': "That couldn't be read. Type it again."}),
                 ('lodgebook', {'killpoints': '1000001'}, {'killpoints': whole(0, 1000000)}), ('cedrikspotions', {'forgcost': '0', 'charmcost': '11'}, {'charmcost': whole(1, 10), 'forgcost': whole(1, 10)}),
                 ('haberdasher', {'sizebase': '1'}, {'sizebase': 'Use a number from 1.01 to 10, with no commas.'}), ('haberdasher', {'sizebase': 'much'}, {'sizebase': 'Use a number from 1.01 to 10, with no commas.'}),
                 ('cedrikspotions', {'random': '2'}, {'random': 'Choose from what stands here.'}), ('cedrikspotions', {'charmcost': '11', 'defmod': '3', 'ischarm': 'maybe'}, {'ischarm': 'Choose from what stands here.', 'charmcost': whole(1, 10), 'defmod': 'Use a number from 0.1 to 2, with no commas.'}),
                 ('cities', {'safechance': '80'}, {'safechance': above('Chance to be waylaid on a dangerous trip', 66), 'dangerchance': below('Chance to be waylaid on a safe trip', 80)}),
                 ('dag', {'bountymax': '40'}, {'bountymin': above('Maximum amount per level of target for bounty', 40), 'bountymax': below('Minimum amount per level of target for bounty', 50)}),
                 ('sethsong', {'mingems': '3', 'mingold': '60'}, {'mingems': above('Most gems that can be found', 1), 'maxgems': below('Fewest gems that can be found', 3), 'mingold': above('Maximum amount gold you can find', 50), 'maxgold': below('Minimum amount gold you can find', 60)}),
                 ('findgold', {'mingold': '50', 'maxgold': '49'}, {'mingold': above('Maximum gold to find (multiplied by level)', 49), 'maxgold': below('Minimum gold to find (multiplied by level)', 50)}),
                 ('cedrikspotions', {'minrand': '6'}, {'minrand': above(high, 5), 'maxrand': below(low, 6)}),
                 ('cedrikspotions', {'charmgain': '-1', 'vitalgain': '-2', 'tempgain': '-3'}, {'charmgain': zero, 'vitalgain': zero, 'tempgain': zero}),
                 ('cedrikspotions', {'random': '1', 'randcost': '7'}, {'random': f'With this on, "{now}" has to be from the lowest to the highest.', 'maxrand': below(now, 7), 'randcost': above(high, 5)}),
                 ('cedrikspotions', {'random': '1', 'minrand': '3'}, {'random': f'With this on, "{now}" has to be from the lowest to the highest.', 'minrand': above(now, 2), 'randcost': below(low, 3)})]
        for module in {case[0] for case in cases}:
            self.defaults(module)
        labels = {module: {key: line[0] for key, line in self.lines(self.page(self.open(browser, self.to(module)))).items()} for module in {case[0] for case in cases}}
        for module, typed, wrong in cases:
            with self.subTest(module=module, typed=typed):
                body = self.page(self.open(browser, self.to(module)))
                shown = self.values(body, module)
                before, marker = self.snapshot(), self.log_marker()
                body = self.page(self.press(browser, body, self.saves(module), **typed), 400)
                lines = self.lines(body)
                self.assertEqual(wrong, {key: line[3] for key, line in lines.items() if line[3]})
                self.assertIn(self.look(*((key, labels[module][key]) for key in lines if key in wrong)), body)
                self.assertEqual({**shown, **typed}, self.values(body, module))
                self.assertEqual(({}, [], []), (self.difference(before, self.snapshot()), self.logged(marker), self.told(marker)))
                self.assertEqual([], DONE.findall(body))
        # Put right, what was typed is saved from the same page.
        body = self.page(self.open(browser, self.to('dag')))
        body = self.page(self.press(browser, body, self.saves('dag'), bountymax='40', maxbounties='6'), 400)
        self.done(self.press(browser, body, self.saves('dag'), bountymin='30'), self.to('dag'), 'Saved: Minimum amount per level of target for bounty and 2 more.')
        self.assertEqual({'bountymin': '30', 'bountymax': '40', 'bountylevel': '3', 'bountyfee': '10', 'maxbounties': '6'}, self.settings_of('dag'))
        # A random cost in order is saved, and what it says holds against what the day made of it meanwhile.
        self.defaults('cedrikspotions')
        body = self.done(self.press(browser, self.page(self.open(browser, self.to('cedrikspotions'))), self.saves('cedrikspotions'), random='1', randcost='4'), self.to('cedrikspotions'), f'Saved: {random} and 1 more.')
        self.give('cedrikspotions', randcost='5')
        body = self.page(self.press(browser, body, self.saves('cedrikspotions'), maxrand='4'), 400)
        self.assertEqual({'maxrand': below(now, 5), 'randcost': above(high, 4)}, {key: line[3] for key, line in self.lines(body).items() if line[3]})
        # A cost out of its ends as it is stored stops no other setting.
        self.give('cedrikspotions', randcost='9')
        body = self.page(self.open(browser, self.to('cedrikspotions')))
        self.done(self.press(browser, body, self.saves('cedrikspotions'), charmcost='3', charmgain='2'), self.to('cedrikspotions'), 'Saved: Cost for Charm Potion and 1 more.')

    def test_a_save_that_cannot_be_is_a_small_page(self):
        """A form sent twice, an older one, one with a field the page has not, without its token, by a link; a module there is not, one that has
        nothing to set, and one that is gone: each its status and words, with the way back, and nothing is changed."""
        browser, fresh = self.sign_in(), self.sign_in(OTHER)
        self.turn(1, 'dag', 'findgem')
        self.defaults('dag')
        way = ('Back to Dag Durnick Bounties', self.to('dag', 'cat=Inn'))
        address, save = self.to('dag', 'cat=Inn'), self.saves('dag', 'cat=Inn')
        first = self.page(self.open(browser, address))
        self.done(self.press(browser, first, save, bountyfee='11'), address, 'Saved: Percentage of bounty kept by Dag Durnick.')
        before = self.snapshot()
        self.allow(save)
        self.refused(self.press(browser, first, save, bountyfee='11'), 409, EXPIRED, way)
        body = self.page(self.open(browser, address))
        fields = self.form(body, save)
        for more, status, message in (([('other', '1')], 400, TAKEN), ([('bountyfee[]', '3')], 400, TAKEN)):
            self.allow(save)
            self.refused(self.follow(browser, save, [field for field in fields if more[0][0] != field[0] + '[]'] + more), status, message, way)
        self.allow(save)
        self.refused(self.press(browser, body, save, csrf_token='0' * 64), 403, EXPIRED, ('Return to the game', 'badnav.php'))
        self.refused(self.open(browser, save), 405, BUTTONS, way)
        token = dict(self.form(self.page(self.open(fresh, 'modules.php')), 'modules.php'))['csrf_token']
        self.allow(save, OTHER)
        self.refused(self.follow(fresh, save, [('csrf_token', token), ('bountyfee', '3')]), 409, EXPIRED, way)
        modules = ('Back to Modules', 'modules.php?cat=Inn')
        for module, message in (('nobody', "That isn't one of the modules here. Nothing was changed."), ('core', "That isn't one of the modules here. Nothing was changed."), ('x.y', "That isn't one of the modules here. Nothing was changed."),
                                ('findgem', 'This module has nothing to set. Nothing was changed.')):
            self.refused(self.open(browser, self.to(module, 'cat=Inn')), 404, message, modules)
        self.assertEqual({}, self.difference(before, self.snapshot()))
        body = self.page(self.open(browser, address))
        self.query("DELETE FROM modules WHERE modulename='dag'")
        self.refused(self.press(browser, body, save, bountyfee='12'), 404, "That isn't one of the modules here. Nothing was changed.", modules)
        self.assertEqual('11', self.settings_of('dag')['bountyfee'])

    def test_a_module_that_is_turned_off_opens_only_for_who_manages_modules(self):
        """Its settings open, with a line at the top, for staff who manage modules, and save; other staff get 403 and the way to Settings, where its
        row says "Turned off" and leads nowhere. Whoever can't open Modules has "Settings" as the way out."""
        self.defaults('dag')
        self.turn(0, 'dag')
        self.turn(1, 'crazyaudrey')
        browser = self.sign_in()
        body = self.page(self.open(browser, self.to('dag')), title='Dag Durnick Bounties')
        self.assertEqual([('', 'This module is turned off.', "What you set here counts once it's on.")], [tuple(map(html.unescape, found)) for found in WARNING.findall(body)])
        self.done(self.press(browser, body, self.saves('dag'), bountyfee='12'), self.to('dag'), 'Saved: Percentage of bounty kept by Dag Durnick.')
        settings = rows(content(self.page(self.open(browser, 'configuration.php'))))
        self.assertEqual((self.to('dag'), ['Turned off']), next((row['href'], row['lines']) for row in settings if row['name'] == 'Dag Durnick Bounties'))
        other = self.staff('ModulesConfigures', self.only('SU_EDIT_CONFIG'))
        message = "This module is turned off. Until it's on, only staff who manage modules can open its settings."
        for address in (self.to('dag'), self.saves('dag')):
            self.refused(self.open(other, address), 403, message, ('Back to Settings', 'configuration.php'))
        settings = rows(content(self.page(self.open(other, 'configuration.php'))))
        self.assertEqual((None, ['Turned off'], []), next((row['href'], row['lines'], row['acts']) for row in settings if row['name'] == 'Dag Durnick Bounties'))
        audrey = next(row for row in settings if row['name'] == "Crazy Audrey's Petting Zoo")
        self.assertEqual((self.to('crazyaudrey'), []), (audrey['href'], audrey['lines']))
        body = self.page(self.open(other, self.to('crazyaudrey', 'cat=Inn')), title="Crazy Audrey's Petting Zoo")
        self.assertEqual(('Settings', 'configuration.php'), (plain(WAY.search(body)[2]), bare(WAY.search(body)[1])))
        self.assertEqual([], WARNING.findall(body))
        self.assertEqual('12', self.settings_of('dag')['bountyfee'])

    def test_a_hosts_own_module(self):
        """A module that isn't the game's own, with the longest words, markup and color codes in its name, its labels, its notes and its values:
        text everywhere, its several kinds of settings saved; one that declares what the page can't show says so."""
        word = 'W' * 200
        code = """<?php
function hostsown_getmoduleinfo(){return ['name'=>'x','version'=>'1','author'=>'x','category'=>'x','settings'=>['`^Hosts <b>Own</b> WORD: First,title','one'=>'`$A <i>label</i> WORD|`^<script>x</script>','<u>A note</u> WORD,note','two'=>'Pick one,enum,0,`@None,1,Two <b>of</b> them|0',
 'Second,title','three'=>'Long text,textarea|WORD','four'=>'Short,string,20|abc','five'=>'Seen,viewonly|1','six'=>'A price,amount|5%']];}
function hostsown_dohook($h,$a){return $a;}
""".replace('WORD', word)
        self.query("INSERT INTO modules (modulename,formalname,moduleauthor,category,description,filename,installdate,installedby,filemoddate,infokeys,active,version) VALUES ('hostsown',?,?,?,?,'hostsown.php',NOW(),?,NOW(),'|settings|',1,?)",
                   ['`^Hosts <b>Own</b> ' + word, '`4' + word + '<br><i>x</i>', '`#Kind <b>' + 'K' * 30, word, '`@' + 'B' * 40, '1.' + '0' * 8])
        with self.files({'hostsown': code}):
            browser = self.sign_in()
            body = self.list(browser)
            self.assertNotRegex(content(body), r'`.|<i>x</i>|Kind <b>')
            name = 'Hosts <b>Own</b> ' + word
            row = next(row for row in rows(content(body)) if row['name'].startswith('Hosts'))
            self.assertEqual((name + ' 1.' + '0' * 8, [word + '. <i>x</i>.', word, "Not one of the game's own modules: it can only be turned off."]), (row['name'], row['lines']))
            body = self.page(self.go(browser, body, row['href']), title=name)
            self.assertNotRegex(content(body), r'`[$@]|<script>x|<i>label|<u>A note')
            self.assertEqual(['First', 'Second'], [html.unescape(head) for head in re.findall(r"<div class='rz-shead'><h2>([^<]*)</h2>", content(body))])
            lines = self.lines(body)
            self.assertEqual(['one', 'two', 'three', 'four', 'six'], list(lines))
            self.assertEqual('A <i>label</i> ' + word, lines['one'][0])
            self.assertEqual({'one': '`^<script>x</script>', 'two': '0', 'three': '\n' + word, 'four': 'abc', 'six': '5%'}, self.values(body, 'hostsown'))
            body = self.done(self.press(browser, body, self.saves('hostsown'), one='`$<b>', two='1', three='a\r\nb', six='-6'), self.to('hostsown'), 'Saved: A <i>label</i> ' + word + ' and 3 more.')
            self.assertEqual({'one': '`$<b>', 'two': '1', 'three': 'a\r\nb', 'six': '-6'}, self.settings_of('hostsown'))
            body = self.page(self.press(browser, body, self.saves('hostsown'), four='x' * 21, six='many'), 400)
            self.assertEqual({'four': 'Too long. It holds 20 bytes, and this has 21.', 'six': 'Use a whole number, or one with a percent sign after it, with no commas: -6 or 5%.'}, {key: line[3] for key, line in self.lines(body).items() if line[3]})
        self.expected_log.append('configuration.php failed: DomainException at ')
        with self.files({'hostsown': code.replace("'A price,amount|5%'", "'A color,color|red'")}):
            self.refused(self.open(self.sign_in(), self.to('hostsown')), 500, "This module declares a setting that this page can't show. Nothing was changed. The PHP error log says why.")


    # Web Maintenance -------------------------------------------------------------------------------------------------

    WEB = 'configuration.php?op=webcron'
    WEB_BACK = ('Back to Web Maintenance', 'configuration.php?op=webcron')
    DONE_ALREADY = "That was done already. If you didn't copy the address, make a new one."

    @staticmethod
    def utc(seconds):
        return time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time() - seconds))

    def ran(self, seconds=None, path='cli', result='complete'):
        """The last run of daily maintenance, as it records it, or none."""
        self.setting('maintenance_last_run', None if seconds is None else json.dumps({'time': self.utc(seconds), 'path': path, 'result': result}))

    def web(self, enabled, made=0, used=None):
        """Web maintenance on, with an address nobody has, or off."""
        for name, value in (('webcron_enabled', '1' if enabled else '0'), ('webcron_secret_hash', hashlib.sha256(b'nobody has this one').hexdigest() if enabled else ''),
                            ('webcron_secret_made', self.utc(made) if enabled else ''), ('webcron_last_attempt', None if used is None else '%010d' % (time.time() - used))):
            self.setting(name, value)

    def stands(self, body):
        """How the page says daily maintenance stands: ('warning', what is so, what follows) or ('quiet', the line)."""
        warnings, quiet = WARNING.findall(content(body)), re.findall(r"<p class='rz-snote'>(Daily maintenance [^<]*)</p>", content(body))
        self.assertEqual(1, len(warnings) + len(quiet), (warnings, quiet))
        return ('warning', html.unescape(warnings[0][1]), html.unescape(warnings[0][2])) if warnings else ('quiet', html.unescape(quiet[0]))

    def test_how_daily_maintenance_stands(self):
        """At the top, by the setup checklist's rule, so that the two never disagree: a warning when it has never run, when the last run failed or when
        it is late; else a quiet line. "A schedule on your server" is "Never seen", "Working", "The Last Run Failed" since maintenance task 89b
        (until then "Working", or nothing once it was late), or says nothing."""
        browser = self.sign_in()
        self.setting('daysperday', '4')
        late, fine = 6 * 3600 + 3600 + 120, 6 * 3600 + 3000
        never = ('warning', 'Daily maintenance has never run.', 'It clears old mail, old talk and unused accounts, once a game day.')
        states = [(None, never, ('Never seen', False)), ((7200, 'cli', 'complete'), ('quiet', 'Daily maintenance ran 2 hours ago, by the command.'), ('Working', True)), ((90, 'web', 'complete'), ('quiet', 'Daily maintenance ran a minute ago, by the web address.'), None),
                  ((fine, 'cli', 'already-complete'), ('quiet', 'Daily maintenance ran 6 hours ago, by the command.'), ('Working', True)),
                  ((300, 'cli', 'locked'), ('quiet', 'Daily maintenance was asked for 5 minutes ago, by the command, and skipped: another run or an upgrade was under way.'), ('Working', True)),
                  ((10800, 'web', 'failed'), ('warning', 'Daily maintenance failed.', 'The last run was 3 hours ago, by the web address. The PHP error log says why.'), None),
                  ((late, 'cli', 'complete'), ('warning', 'Daily maintenance is late.', 'The last run was 7 hours ago, by the command, and a game day is 6 hours. Check its schedule.'), None),
                  ((late * 10, 'web', 'complete'), ('warning', 'Daily maintenance is late.', 'The last run was 2 days ago, by the web address, and a game day is 6 hours. Check its schedule.'), None),
                  ((600, 'cli', 'failed'), ('warning', 'Daily maintenance failed.', 'The last run was 10 minutes ago, by the command. The PHP error log says why.'), ('The Last Run Failed', False)),
                  ((late * 10, 'cli', 'failed'), ('warning', 'Daily maintenance failed.', 'The last run was 2 days ago, by the command. The PHP error log says why.'), ('The Last Run Failed', False))]
        for run, stands, schedule in states:
            with self.subTest(run=run):
                self.ran(*(run or ()))
                body = self.page(self.open(browser, self.WEB), title='Web Maintenance')
                self.assertEqual(stands, self.stands(body))
                first = rows(content(body))[0]
                self.assertEqual((1, 'A schedule on your server', ["Best. In your hosting panel, run php cron.php in the game's folder, every 15 minutes."], schedule, []), (first['step'], first['name'], first['lines'], first['state'], first['acts']))
                self.assertIn('<code>php cron.php</code>', body)
                checklist = content(self.page(self.open(browser, 'configuration.php')))
                row = next(row for row in rows(checklist) if row['name'] == 'Daily maintenance ran recently')
                self.assertEqual(stands[0] == 'quiet', row['state'][1])
                self.assertEqual([['Open Web Maintenance', self.WEB, 'link', 'Open Web Maintenance: Daily maintenance ran recently']], row['acts'])
        self.setting('maintenance_last_run', '{"time":"never","path":"cli","result":"complete"}')
        self.assertEqual(never, self.stands(self.page(self.open(browser, self.WEB))))

    def test_the_two_ways_and_their_questions(self):
        """"Pick One": a web address is "Off" with "Turn On", or "On" with when it was made and last used, "Make a New One" and "Turn Off"; those two
        ask first, on the asking card, and nothing is changed until it is answered. "Turn Off" ends in a 303 with its line."""
        browser = self.sign_in()
        self.ran()
        self.web(False)
        body = self.page(self.open(browser, self.WEB))
        self.assertIn("<div class='rz-shead'><h2>Pick One</h2></div><ol class='rz-srows'>", body)
        off = {'name': 'A web address', 'href': None, 'step': 2, 'done': False, 'lines': ['For a panel that can only fetch an address. The game makes a secret one.'], 'state': ('Off', False), 'number': None,
               'acts': [['Turn On', 'configuration.php?op=webcron_on', 'form', 'Turn On: A web address']], 'more': [], 'said': []}
        self.assertEqual(off, rows(content(body))[1])
        for used, said in ((None, 'Made 3 days ago. Not used yet.'), (300, 'Made 3 days ago. Last used 5 minutes ago.')):
            self.web(True, 3 * 86400 + 60, used)
            body = self.page(self.open(browser, self.WEB))
            self.assertEqual({**off, 'lines': [said], 'state': ('On', True), 'acts': [['Make a New One', 'configuration.php?op=webcron_new', 'form', 'Make a New One: A web address'], ['Turn Off', 'configuration.php?op=webcron_off', 'form', 'Turn Off: A web address']]}, rows(content(body))[1])
        self.assertEqual(2, len(re.findall(r'<button type="submit" class="button" data-rz-once', content(body))))
        before = self.snapshot()
        for op, question, lines, button in (('webcron_new', 'Make a New Address?', ["The address in use stops working at once: a scheduler that fetches it gets nothing, and the game's daily maintenance does not run from it.",
                                                                                     'The new address is shown once, on the next page. Put it in your scheduler.'], 'Make a New One'),
                                            ('webcron_off', 'Turn Off Web Maintenance?', ["The address in use stops working at once: a scheduler that fetches it gets nothing, and the game's daily maintenance does not run from it.",
                                                                                           'Turning web maintenance on again makes a new address. Daily maintenance needs the command (php cron.php) or that address.'], 'Turn Off')):
            to = 'configuration.php?op=' + op
            sent = self.form(body, to)
            asked = self.page(self.follow(browser, to, sent), title='Web Maintenance')
            card = QUESTION.search(asked)[1]
            self.assertEqual([question, 'The address made 3 days ago', *lines], [plain(line) for line in re.findall(r'<(?:h2|p)[^>]*>(.*?)</(?:h2|p)>', card, re.S)])
            self.assertIn(f"<button type='submit' class='button rz-button-danger' data-rz-once>{button}</button> <a class='button' href=\"{self.WEB}\">Cancel</a>", card)
            self.assertEqual(('Web Maintenance', self.WEB), (plain(WAY.search(asked)[2]), bare(WAY.search(asked)[1])))
            # The question read again: its press is spent, and it has done nothing.
            self.refused(self.follow(browser, to, sent), 409, EXPIRED, self.WEB_BACK)
            self.assertEqual({}, self.difference(before, self.snapshot()))
            body = self.page(self.open(browser, self.WEB))
            asked = self.page(self.press(browser, body, to))
            body = self.page(self.go(browser, asked, self.WEB))
        self.refused(self.press(browser, asked, to, confirmed='2'), 400, 'That answer is not one the question offered. Nothing was changed.', ('Go back', self.WEB), 'Web Maintenance')
        self.assertEqual({}, self.difference(before, self.snapshot()))
        asked = self.page(self.press(browser, self.page(self.open(browser, self.WEB)), to))
        marker = self.log_marker()
        body = self.done(self.press(browser, asked, to), self.WEB, "Web maintenance is off. The address doesn't work any more.")
        self.assertEqual(off, rows(content(body))[1])
        self.assertEqual(['Turned off web maintenance'], self.logged(marker))
        self.assertEqual({'webcron_enabled': '0', 'webcron_secret_hash': '', 'webcron_secret_made': ''}, self.webcron())
        self.allow(to)
        self.refused(self.press(browser, asked, to), 409, 'That was done already. Nothing was changed.', self.WEB_BACK)

    def webcron(self):
        return {row['setting']: row['value'] for row in self.query("SELECT setting,value FROM settings WHERE setting IN ('webcron_enabled','webcron_secret_hash','webcron_secret_made')")}

    def nowhere(self, *secrets):
        """No secret is in a session, the saved copy of a page, any table, the game log, the PHP error log or the server's own log: only the fingerprint
        of the one in use is stored."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG');"
                " db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME); $needles=json_decode(stream_get_contents(STDIN),true); $found=[];"
                " foreach (db_query('SHOW TABLES') as $t) { $t=(string)array_values($t)[0]; foreach (db_query('SELECT * FROM '.db_identifier($t)) as $row) {"
                " foreach ($row as $column=>$value) { foreach ($needles as $n) { if (is_string($value) && str_contains($value,$n)) $found[]=$t.'.'.$column; } } } } echo json_encode($found);")
        result = subprocess.run([self.php, '-r', PHP_STRICT + code], input=json.dumps(secrets), capture_output=True, text=True, timeout=120, env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.config)))
        self.assertEqual('[]', php_output(result, 'nowhere'))
        files = [*self.sessions.iterdir(), self.error_log, Path(self.work.name) / 'server.out']
        for file in files:
            # The scheduler's requests this test makes have the address, as any server's log of them would: they are not the pages'.
            held = '\n'.join(line for line in file.read_text(errors='replace').split('\n') if 'GET /webcron.php?key=' not in line)
            for secret in secrets:
                self.assertFalse(secret in held, 'a secret is in ' + file.name)

    def shown_once(self, hops):
        """The page that made an address: (the address, its key), read from its boxes, which can be selected with no script."""
        body = self.page(hops, title='Web Maintenance')
        self.assertEqual([200], [hop[1] for hop in hops])
        self.assertEqual(['no-store'], hops[-1][2].get_all('Cache-Control'))
        card = re.search(r'<section class="rz-ask rz-once" aria-labelledby="rz-once-title"><h2 id="rz-once-title">Copy This Now</h2><p>(.*?)</p>(.*?)</section>(.*)', content(body), re.S)
        self.assertEqual('You see it <b>once</b>. The game keeps only a fingerprint of it. If you lose it, make a new one.', card[1])
        box = r'<div class="rz-once-copy"><label for="{0}">{1}</label><input type="text" id="{0}" value="([^"]*)" readonly autocomplete="off" spellcheck="false"><button type="button" class="{2}" data-rz-copy="{0}" data-rz-copied="Copied" hidden>Copy It</button></div>'
        address = html.unescape(re.fullmatch(box.format('rz-webcron-address', 'The address', 'button rz-button-primary'), card[2])[1])
        opened, name, said, inside = FOLD.search(card[3]).groups()
        self.assertEqual((None, 'Your Scheduler Can Send a Header', 'Safer: the key stays out of address logs'), (opened, name, said))
        key = re.search(box.format('rz-webcron-key', 'The key', 'button'), inside)[1]
        self.assertRegex(key, r'\A[A-Za-z0-9_-]{43}\Z')
        self.assertEqual(SERVER_URL + 'webcron.php?key=' + key, address)
        self.assertIn(f'<p>Send the key in the header <code>X-Resurrection-Maintenance-Key</code>, to <code>{SERVER_URL}webcron.php</code>.</p>', inside)
        self.assertIn("<p class='rz-snote'>Give it to your scheduler, every 5 to 15 minutes. It answers OK whatever happens. This page says how the last run went.</p>", card[3])
        # On this page the key is in its two boxes and nowhere else.
        self.assertEqual(2, body.count(key))
        return address, key

    def kept_page(self):
        return self.query('SELECT output FROM accounts_output WHERE acctid=?', [self.accounts[STAFF]])[0]['output']

    def test_the_address_is_shown_once_and_is_nowhere_else(self):
        """"Turn On", "Make a New One" and "Turn Off", each once, read again, pressed twice, and from a second tab: the page that makes an address shows
        it, says how maintenance stands, and is the only place it is ever in; read again it is refused and makes no other, so what was copied works."""
        browser = self.sign_in()
        self.setting('serverurl', SERVER_URL)
        self.setting('daysperday', '4')
        self.ran(7200)
        self.web(False)
        epoch = time.mktime(time.strptime(self.query("SELECT value FROM settings WHERE setting='game_epoch'")[0]['value'][:19], '%Y-%m-%d %H:%M:%S')) - time.timezone
        # Today's work is done, so that a scheduler's request gets its answer and runs nothing.
        self.setting('maintenance_day', time.strftime('%Y-%m-%d', time.gmtime((time.time() - epoch) * 4)))
        on, new, off = (f'configuration.php?op=webcron_{op}' for op in ('on', 'new', 'off'))
        first_tab = self.page(self.open(browser, self.WEB))
        second_tab = self.page(self.open(browser, self.WEB))
        marker = self.log_marker()
        sent = self.form(first_tab, on)
        hops = self.follow(browser, on, sent)
        address, key = self.shown_once(hops)
        self.assertEqual(('quiet', 'Daily maintenance ran 2 hours ago, by the command.'), self.stands(hops[-1][3]))
        self.assertEqual(('1', hashlib.sha256(key.encode()).hexdigest()), tuple(self.webcron()[name] for name in ('webcron_enabled', 'webcron_secret_hash')))
        self.assertEqual(['Turned on web maintenance'], self.logged(marker))
        self.nowhere(key)
        self.assertIn('A secret was shown here once. It is not kept, so it cannot be shown again.', self.kept_page())
        self.assertEqual((200, 'OK\n'), self.fetch('webcron.php?key=' + key))
        # The page read again, and the button of the other tab, with the filter's own leave: refused, and the address copied works still.
        stored = self.webcron()
        for body, address_ in ((first_tab, on), (second_tab, on)):
            self.refused(self.follow(browser, address_, self.form(body, address_)), 409, self.DONE_ALREADY, self.WEB_BACK)
            self.allow(address_)
            self.assertEqual(stored, self.webcron())
        self.allow(on)
        self.refused(self.follow(browser, on, [field for field in sent if field[0] != 'action_token']), 409, self.DONE_ALREADY, self.WEB_BACK)
        self.setting('webcron_last_attempt', None)
        self.assertEqual((200, 'OK\n'), self.fetch('webcron.php', {'X-Resurrection-Maintenance-Key': key}))
        body = self.page(self.open(browser, self.WEB))
        self.assertEqual(['Made just now. Last used just now.'], rows(content(body))[1]['lines'])
        # A new one: the old one stops, the new one works, and reading the page again makes no third.
        self.query("UPDATE settings SET value=? WHERE setting='webcron_secret_made'", [self.utc(3600)])
        body = self.page(self.open(browser, self.WEB))
        other_tab = self.page(self.press(browser, body, new))
        asked = self.page(self.press(browser, self.page(self.open(browser, self.WEB)), new))
        sent = self.form(asked, new)
        address2, key2 = self.shown_once(self.follow(browser, new, sent))
        self.assertNotEqual(key, key2)
        self.nowhere(key, key2)
        stored = self.webcron()
        for body, message in ((asked, self.DONE_ALREADY), (other_tab, EXPIRED)):
            self.allow(new)
            self.refused(self.follow(browser, new, self.form(body, new)), 409, message, self.WEB_BACK)
        self.assertEqual(stored, self.webcron())
        self.setting('webcron_last_attempt', None)
        self.assertEqual((404, ''), self.fetch('webcron.php?key=' + key))
        self.assertEqual((200, 'OK\n'), self.fetch('webcron.php?key=' + key2))
        self.assertEqual(['Turned on web maintenance', 'Made a new web maintenance address'], self.logged(marker))
        # Off, from a page of before the new one was made, too.
        self.query("UPDATE settings SET value=? WHERE setting='webcron_secret_made'", [self.utc(1800)])
        asked = self.page(self.press(browser, self.page(self.open(browser, self.WEB)), off))
        another = self.page(self.open(browser, self.WEB))
        body = self.done(self.press(browser, asked, off), self.WEB, "Web maintenance is off. The address doesn't work any more.")
        self.setting('webcron_last_attempt', None)
        self.assertEqual((404, ''), self.fetch('webcron.php?key=' + key2))
        self.refused(self.press(browser, another, new), 409, 'Web maintenance was turned off meanwhile. Nothing was changed.', self.WEB_BACK)
        self.allow(off)
        self.refused(self.press(browser, another, off), 409, 'That was done already. Nothing was changed.', self.WEB_BACK)
        self.assertEqual({'webcron_enabled': '0', 'webcron_secret_hash': '', 'webcron_secret_made': ''}, self.webcron())
        self.nowhere(key, key2)
        # Pressed twice before the first answer comes: one address is made.
        page = self.page(self.open(browser, self.WEB))
        answers = []
        fields = self.form(page, on)
        threads = [threading.Thread(target=lambda: answers.append(browser.request(on, fields))) for _ in range(2)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(timeout=60)
        self.assertEqual([200, 409], sorted(answer[0] for answer in answers))
        key3 = re.search(r'id="rz-webcron-key" value="([^"]*)"', next(answer[2] for answer in answers if answer[0] == 200))[1]
        self.assertEqual(hashlib.sha256(key3.encode()).hexdigest(), self.webcron()['webcron_secret_hash'])
        self.nowhere(key, key2, key3)

    def fetch(self, path, headers=None):
        """A scheduler's request, with no cookies: (status, body)."""
        request = urllib.request.Request(f'http://127.0.0.1:{self.port}/{path}', headers=headers or {})
        try:
            with urllib.request.urlopen(request, timeout=60) as response:
                return response.status, response.read().decode()
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode()

    def test_a_press_of_web_maintenance_that_cannot_be(self):
        """No POST, no token, a field it has not: the small page, and nothing is changed. The address follows the game's own, or this server's."""
        browser = self.sign_in()
        self.web(False)
        to = 'configuration.php?op=webcron_on'
        before = self.snapshot()
        for op in ('on', 'new', 'off'):
            self.refused(self.open(browser, 'configuration.php?op=webcron_' + op), 405, BUTTONS, self.WEB_BACK)
        body = self.page(self.open(browser, self.WEB))
        self.refused(self.press(browser, body, to, csrf_token='0' * 64), 403, EXPIRED, ('Return to the game', 'badnav.php'))
        self.allow(to)
        self.refused(self.press(browser, body, to, ('other', '1')), 400, TAKEN, self.WEB_BACK)
        self.refused(self.open(browser, 'configuration.php?op=webcronx'), 400, "That isn't an address of Settings. Nothing was changed.", ('Back to Settings', 'configuration.php'))
        self.assertEqual({}, self.difference(before, self.snapshot()))
        self.setting('serverurl', None)
        body = self.page(self.press(browser, self.page(self.open(browser, self.WEB)), to))
        self.assertIn(f'value="http://127.0.0.1:{self.port}/webcron.php?key=', body)


    # Account Mail ----------------------------------------------------------------------------------------------------

    MAIL = 'configuration.php?op=accountmail'
    MAIL_BACK = ('Back to Account Mail', 'configuration.php?op=accountmail')
    ADDRESS_SET, SENDER_SET, LIMIT_SET = ('configuration.php?group=server&set=' + name + '#rz-row-' + name for name in ('serverurl', 'gameadminemail', 'account_mail_hourly'))

    def mail_is(self, serverurl=SERVER_URL, sender=SENDER, switch='0', proof=None, own=None, staff='1', by=None):
        """Account mail as the settings have it; `proof` is how many seconds ago a test was confirmed, for this address and sender."""
        self.query('DELETE FROM account_tokens')
        self.query('DELETE FROM account_mail_log')
        fingerprint = hashlib.sha256(((serverurl or '') + '\n' + (sender or '').lower()).encode()).hexdigest()
        proved = None if proof is None else json.dumps({'time': self.utc(proof), 'acctid': self.accounts[STAFF] if by is None else by, 'fp': fingerprint})
        for name, value in (('serverurl', serverurl), ('gameadminemail', sender), ('account_mail', switch), ('account_mail_proof', proved), ('account_mail_pending', None), ('account_mail_hourly', '100'), ('account_mail_staff', staff)):
            self.setting(name, value)
        address = STAFF.lower() + '@example.org' if own is None else own
        self.query('UPDATE accounts SET emailaddress=?,emailverified=? WHERE acctid=?', [address, address, self.accounts[STAFF]])

    def mail_page(self, browser):
        return self.page(self.open(browser, self.MAIL), title='Account Mail')

    def top(self, body):
        found = WARNING.findall(content(body))
        self.assertEqual(1, len(found))
        return bool(found[0][0]), html.unescape(found[0][1]), html.unescape(found[0][2])

    def steps(self, body):
        """The four steps: [(its line, its state, whether its number is drawn as done, its button)]."""
        found = [row for row in rows(content(body)) if row['step']]
        self.assertEqual(['Give the game its address', 'Give mail a real sender', 'Send yourself a test', 'Turn it on'], [row['name'] for row in found])
        self.assertEqual([1, 2, 3, 4], [row['step'] for row in found])
        for row in found:
            self.assertEqual(row['done'], row['state'] == ('Done', True))
            self.assertLessEqual(len(row['acts']), 1)
        return [(row['lines'][0], row['state'][0] if row['state'] else None, tuple(row['acts'][0][:2]) if row['acts'] else None) for row in found]

    SEND, ON, OFF = ('Send', 'configuration.php?op=accountmail_test'), ('Turn On', 'configuration.php?op=accountmail_on'), ('Turn Off', 'configuration.php?op=accountmail_off')

    def test_account_mail_says_how_it_stands_in_every_state(self):
        """The top, the four steps, each "Done" or "To do" with its button while there is something to do, and how it is doing."""
        browser = self.sign_in()
        nobody, ready = (False, 'Off.', 'Nobody can get back in by email until these four are done.'), (False, 'Off.', 'Everything is ready.')
        nothing = (False, 'Nothing is being sent.', 'Account mail is turned on, but something it needs is missing.')
        on = (True, 'On.', 'Players can get back in by email, and confirm the email of their account.')
        address, sender = ('Settings has ' + SERVER_URL + '.', 'Done', None), ('Settings has ' + SENDER + '.', 'Done', None)
        closed, test = ('Opens when the first three are done.', None, None), ('Open it and press Confirm.', 'To do', self.SEND)
        confirmed = ('Confirmed 3 hours ago by ' + STAFF + '.', 'Done', self.SEND)
        preferences = ('Preferences', 'prefs.php#rz-prefs-email')
        cases = [(dict(serverurl='http://localhost/', sender='postmaster@localhost.com'), nobody, [('Settings has http://localhost/. Links in mail need https.', 'To do', ('Settings', self.ADDRESS_SET)), ('Settings has the default one, which gets lost.', 'To do', ('Settings', self.SENDER_SET)), test, closed]),
                 (dict(serverurl=None, sender=''), nobody, [('Settings has none. Links in mail need https.', 'To do', ('Settings', self.ADDRESS_SET)), ('Settings has none.', 'To do', ('Settings', self.SENDER_SET)), test, closed]),
                 (dict(sender='nobody at all'), nobody, [address, ("Settings has nobody at all, which isn't a valid address.", 'To do', ('Settings', self.SENDER_SET)), test, closed]),
                 (dict(), nobody, [address, sender, test, closed]), (dict(own=''), nobody, [address, sender, ('You need an email in Preferences first.', 'To do', preferences), closed]),
                 (dict(proof=10800), ready, [address, sender, confirmed, ('Players can get back in by email then.', 'To do', self.ON)]),
                 (dict(proof=10800, by=4000000000), ready, [address, sender, ('Confirmed 3 hours ago by a removed account.', 'Done', self.SEND), ('Players can get back in by email then.', 'To do', self.ON)]),
                 (dict(proof=10800, own='nowhere'), ready, [address, sender, ('Confirmed 3 hours ago by ' + STAFF + '.', 'Done', preferences), ('Players can get back in by email then.', 'To do', self.ON)]),
                 (dict(proof=10800, switch='1'), on, [address, sender, confirmed, ('It is sent as players ask for it.', 'Done', self.OFF)])]
        for state, top, steps in cases:
            with self.subTest(**state):
                self.mail_is(**state)
                body = self.mail_page(browser)
                self.assertEqual((top, steps), (self.top(body), self.steps(body)))
        # Something is missing again: the address has changed since the test was confirmed, or it is no address any more.
        self.mail_is(proof=10800, switch='1')
        self.setting('serverurl', 'https://other.example.org/')
        changed = ('Confirmed 3 hours ago by ' + STAFF + ', but the address or the sender has changed since.', 'To do', self.SEND)
        body = self.mail_page(browser)
        self.assertEqual((nothing, [('Settings has https://other.example.org/.', 'Done', None), sender, changed, ('Nothing goes out until the first three are done.', 'Done', self.OFF)]), (self.top(body), self.steps(body)))
        self.setting('serverurl', 'http://other.example.org/')
        self.setting('account_mail', '0')
        body = self.mail_page(browser)
        self.assertEqual((nobody, [('Settings has http://other.example.org/. Links in mail need https.', 'To do', ('Settings', self.ADDRESS_SET)), sender, changed, closed]), (self.top(body), self.steps(body)))
        # How it is doing.
        self.mail_is(proof=10800, switch='1')
        for refused, words in ((0, 'Up to 1,000 an hour. None refused.'), (1, 'Up to 1,000 an hour. 1 refused.'), (1200, 'Up to 1,000 an hour. 1,200 refused.')):
            self.query('DELETE FROM account_mail_log')
            self.setting('account_mail_hourly', '1000')
            for result, count in (('sent', 1204), ('refused', refused), ('limited', 7)):
                if count:
                    self.query('INSERT INTO account_mail_log (date,purpose,acctid,addresskey,requesterkey,result) VALUES ' + ','.join(["(NOW(),'recover',1,'','','" + result + "')"] * count))
            self.query("INSERT INTO account_mail_log (date,purpose,acctid,addresskey,requesterkey,result) VALUES (DATE_SUB(NOW(),INTERVAL 25 HOUR),'recover',1,'','','sent')")
            body = self.mail_page(browser)
            sent, leaves, staff = [row for row in rows(content(body)) if not row['step']]
            self.assertEqual(('Sent in the last day', 1204, [words], [['Settings', self.LIMIT_SET, 'link', 'Settings: Sent in the last day']]), (sent['name'], sent['number'], sent['lines'], sent['acts']))
            self.assertIn("<span class='rz-sr'>1,204 account mails</span>", body)
        self.assertEqual(('How mail leaves the server', ["PHP mail() (the server's own mail program)."], []), (leaves['name'], leaves['lines'], leaves['acts']))
        self.assertEqual(('Staff can get back in by mail', ['Every other full administrator hears about it.'], ('On', True), [['Stop That', 'configuration.php?op=accountmail_staff_off', 'form', 'Stop That: Staff can get back in by mail']]), (staff['name'], staff['lines'], staff['state'], staff['acts']))
        fold = FOLD.search(content(body)).groups()
        self.assertEqual((None, 'What a Confirmed Test Proves', "And what it doesn&#039;t"), fold[:3])
        self.assertIn('It does not prove that mail reaches every provider or keeps working: the counts above show refusals, and the game log has a line for each.', plain(fold[3]))
        self.assertIn("<div class='rz-shead'><h2>How It&#039;s Doing</h2></div>", body)

    def test_a_test_mail_from_the_press_to_the_switch(self):
        """The test goes to one's own address alone; the page says when it was sent, by whom, that it is too old or for another address or sender,
        that the mail program refused it, and who confirmed it; then the switch is offered, goes on, off, and is refused where it can't be."""
        browser = self.sign_in()
        self.mail_is()
        test, on, off = self.SEND[1], self.ON[1], self.OFF[1]
        body = self.mail_page(browser)
        marker = self.log_marker()
        body = self.done(self.press(browser, body, test), self.MAIL, 'A test is on its way to you. Open it and press Confirm on the page its link shows.')
        self.assertEqual(('Sent just now. Open it and press Confirm.', 'To do', self.SEND), self.steps(body)[2])
        self.assertEqual([STAFF.lower() + '@example.org'], [message['To'] for message in self.mail.messages()])
        token = LINK.search(self.mail.raw()[-1])[1]
        self.assertFalse(token in body)
        self.nowhere(token)
        # The switch, posted by hand before a test is confirmed.
        self.allow(on)
        hops = self.follow(browser, on, self.form(body, test))
        body = self.done(hops, self.MAIL, "Nothing was changed. Account mail can't be turned on until the first three are done.")
        self.assertEqual([], self.logged(marker))
        # Too old, for another sender, and somebody else's.
        self.query("UPDATE account_mail_log SET date=DATE_SUB(NOW(),INTERVAL 2 DAY)")
        self.query("UPDATE account_tokens SET expires=DATE_SUB(NOW(),INTERVAL 1 DAY)")
        self.assertEqual('The last one, sent 2 days ago, is too old to confirm.', self.steps(self.mail_page(browser))[2][0])
        self.query("UPDATE account_tokens SET expires=DATE_ADD(NOW(),INTERVAL 1 DAY)")
        self.setting('gameadminemail', 'another@example.org')
        self.assertEqual('The address or the sender has changed since the last one was sent, 2 days ago.', self.steps(self.mail_page(browser))[2][0])
        self.setting('gameadminemail', SENDER)
        self.query('UPDATE account_tokens SET acctid=?', [self.accounts[OTHER]])
        self.assertEqual("Another administrator sent one 2 days ago, to their own address. It's theirs to open and confirm.", self.steps(self.mail_page(browser))[2][0])
        self.query('UPDATE account_tokens SET acctid=?', [self.accounts[STAFF]])
        # Confirmed through its link, in another browser.
        reader = Browser(self.port)
        self.assertEqual(303, reader.request('account.php?op=open&t=' + token)[0])
        confirm = reader.request('account.php?op=confirm')[2]
        self.assertIn('<h1 class="rz-title">Confirm the Test Mail</h1>', confirm)
        self.assertEqual(200, reader.request('account.php?op=confirm', [(name, value) for name, value in self.form(confirm, 'account.php?op=confirm')])[0])
        body = self.mail_page(browser)
        self.assertEqual(('Confirmed just now by ' + STAFF + '.', 'Done', self.SEND), self.steps(body)[2])
        marker = self.log_marker()
        body = self.done(self.press(browser, body, on), self.MAIL, 'Account mail is on.')
        self.assertEqual((True, 'On.'), self.top(body)[:2])
        sent = self.form(body, off)
        body = self.done(self.press(browser, body, off), self.MAIL, 'Account mail is off.')
        self.assertEqual(['Turned on account mail', 'Turned off account mail'], self.logged(marker))
        self.allow(off)
        self.refused(self.follow(browser, off, sent), 409, EXPIRED, self.MAIL_BACK)
        # Off is always allowed, with something missing too.
        self.setting('account_mail', '1')
        self.setting('serverurl', 'http://game.example.org/')
        self.done(self.press(browser, self.mail_page(browser), off), self.MAIL, 'Account mail is off.')
        self.assertEqual('0', self.query("SELECT value FROM settings WHERE setting='account_mail'")[0]['value'])

    def test_a_press_of_account_mail_that_sends_or_changes_nothing(self):
        """No address of one's own, not ready, the limit, a mail program that refuses, a form sent twice, one that is not the page's and one from before
        somebody else changed the switch: each says that nothing was sent or changed, and nothing was."""
        browser = self.sign_in()
        test = self.SEND[1]
        self.mail_is()
        body = self.mail_page(browser)
        self.query("UPDATE accounts SET emailaddress='' WHERE acctid=?", [self.accounts[STAFF]])
        self.done(self.press(browser, body, test), self.MAIL, 'Nothing was sent. Your account has no valid email: add one in Preferences first.')
        self.mail_is(serverurl='http://game.example.org/')
        self.done(self.press(browser, self.mail_page(browser), test), self.MAIL, 'Nothing was sent. Give the game its address and mail a real sender first.')
        self.mail_is()
        self.query('INSERT INTO account_mail_log (date,purpose,acctid,addresskey,requesterkey,result) VALUES ' + ','.join(["(DATE_SUB(NOW(),INTERVAL 5 MINUTE),'mailtest',?,'','','sent')"] * 5), [self.accounts[STAFF]] * 5)
        self.done(self.press(browser, self.mail_page(browser), test), self.MAIL, 'Nothing was sent. At most 5 tests go out in an hour, and 5 account mails a day to one address. Try again later.')
        self.assertEqual([], self.mail.raw())
        self.mail_is()
        body = self.mail_page(browser)
        first = self.form(body, test)
        self.done(self.follow(browser, test, first), self.MAIL, 'A test is on its way to you. Open it and press Confirm on the page its link shows.')
        self.allow(test)
        self.refused(self.follow(browser, test, first), 409, EXPIRED, self.MAIL_BACK)
        self.assertEqual(1, len(self.mail.raw()))
        body = self.mail_page(browser)
        self.refused(self.press(browser, body, test, ('other', '1')), 400, TAKEN, self.MAIL_BACK)
        self.allow(test)
        self.refused(self.press(browser, body, test, csrf_token='0' * 64), 403, EXPIRED, ('Return to the game', 'badnav.php'))
        for op in ('test', 'on', 'off', 'staff_on', 'staff_off'):
            self.refused(self.open(browser, 'configuration.php?op=accountmail_' + op), 405, BUTTONS, self.MAIL_BACK)
        body = self.mail_page(browser)
        self.setting('account_mail', '1')
        self.refused(self.press(browser, body, test), 409, EXPIRED, self.MAIL_BACK)
        self.assertEqual(1, len(self.mail.raw()))
        # The mail program refuses it.
        self.mail_is()
        self.mail.clear()
        refusing = mail_capture.MailCapture(exit_code=1)
        kept = self.server, self.port, self.mail
        self.expected_log.append('')
        try:
            type(self).mail = refusing
            server, self.port = self.start_server(Path(self.work.name) / 'refusing.out')
            try:
                other = self.sign_in()
                body = self.done(self.press(other, self.mail_page(other), test), self.MAIL, 'The mail program refused the test. Nothing was sent. The host guide says what to look at, under Mail.')
                self.assertEqual(('The mail program refused the last one, just now.', 'To do', self.SEND), self.steps(body)[2])
                self.assertEqual(['Up to 100 an hour. 1 refused.'], next(row['lines'] for row in rows(content(body)) if row['name'] == 'Sent in the last day'))
            finally:
                server.terminate()
                server.wait(timeout=10)
        finally:
            type(self).mail, self.port = kept[2], kept[1]
            refusing.cleanup()

    def test_whether_staff_get_back_in_by_mail(self):
        """"Stop That" and "Allow It", each with what it means, and its line; pressed twice at once it is done once."""
        browser = self.sign_in()
        self.mail_is()
        stop, allow = 'configuration.php?op=accountmail_staff_off', 'configuration.php?op=accountmail_staff_on'
        marker = self.log_marker()
        body = self.done(self.press(browser, self.mail_page(browser), stop), self.MAIL, "Staff can't get back in by mail any more.")
        row = next(row for row in rows(content(body)) if row['name'] == 'Staff can get back in by mail')
        self.assertEqual((['An administrator resets their passwords, in Accounts.'], ('Off', False), [['Allow It', allow, 'form', 'Allow It: Staff can get back in by mail']]), (row['lines'], row['state'], row['acts']))
        self.done(self.press(browser, body, allow), self.MAIL, 'Staff can get back in by mail.')
        self.assertEqual(['Excluded staff accounts from password recovery by mail', 'Allowed password recovery by mail for staff accounts'], self.logged(marker))
        body = self.mail_page(browser)
        fields, answers = self.form(body, stop), []
        threads = [threading.Thread(target=lambda: answers.append(browser.request(stop, fields))) for _ in range(2)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(timeout=60)
        self.assertEqual([303, 409], sorted(answer[0] for answer in answers))

    # Who may, and the frame --------------------------------------------------------------------------------------------

    def each_flag(self, part):
        """Half of the flags, each alone, and none, at every page and every press."""
        self.defaults('dag')
        self.turn(1, 'dag')
        self.web(False)
        self.mail_is()
        modules = ['modules.php', 'modules.php?show=uninstalled', *(f'modules.php?op={op}&module=dag' for op in ('activate', 'deactivate', 'reinstall', 'uninstall', 'install')), 'modules.php?op=mass&cat=Inn']
        settings = [self.to('dag'), self.saves('dag'), self.WEB, *('configuration.php?op=webcron_' + op for op in ('on', 'new', 'off')), self.MAIL, *('configuration.php?op=accountmail_' + op for op in ('test', 'on', 'off', 'staff_on', 'staff_off'))]
        single = {name: flag for name, flag in self.flags.items() if flag and flag & (flag - 1) == 0}
        self.assertGreater(len(single), 15)
        login = 'ModulesOneFlag'
        browser = self.staff(login, 0)
        before = self.snapshot()
        for name, flag in [('nobody', 0), *single.items()][part::2]:
            self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [flag, self.accounts[login]])
            for address in modules + settings:
                may = name == ('SU_MANAGE_MODULES' if address.startswith('modules.php') else 'SU_EDIT_CONFIG')
                self.allow(address, login)
                # A press is a POST, a page is opened.
                status, headers, body = browser.request(address, [('x', '1')] if re.search(r'op=(?!modulesettings|webcron$|accountmail$)|save=1', address) else None)
                with self.subTest(flag=name, address=address):
                    if may:
                        self.assertNotIn('This action is not authorized.', body)
                    else:
                        self.assertEqual((403, 'This action is not authorized.'), (status, body.strip()))
        self.query('UPDATE accounts SET superuser=0 WHERE acctid=?', [self.accounts[login]])
        self.assertEqual({}, self.difference(before, self.snapshot()))

    def test_who_may_open_each_page_and_press_each_button(self):
        """Each flag alone: Modules and its presses are for who manages modules, the rest for who may change settings, and no flag opens more; staff
        without it, and a player, are refused before anything is looked at, and nothing is changed."""
        self.each_flag(0)

    def test_who_may_with_each_of_the_other_flags(self):
        self.each_flag(1)

    def test_the_names_of_the_two_pages(self):
        """The menu, the checklist, the note in Settings and a locked setting say "Web Maintenance" and "Account Mail"."""
        browser = self.sign_in()
        self.mail_is()
        body = self.page(self.open(browser, 'superuser.php'))
        entries = [plain(found) for found in re.findall(r'<span class="rz-navlabel">(.*?)</span>', body)]
        self.assertIn('Web Maintenance', entries)
        self.assertIn('Account Mail', entries)
        body = self.page(self.open(browser, 'configuration.php'))
        acts = [act[0] for row in rows(content(body)) for act in row['acts']]
        self.assertIn('Open Web Maintenance', acts)
        self.assertIn('Open Account Mail', acts)
        self.assertIn('Password recovery and email verification by mail are turned on on the Account Mail page, once a test mail has been confirmed.', self.page(self.open(browser, 'configuration.php?group=server')))
        self.assertIn('Open the Account Mail page', self.page(self.open(browser, 'configuration.php?group=accounts')))

    def test_a_hosts_older_template_and_the_safe_frame_give_whole_pages(self):
        """A host's own copy of an older template, and the frame that stands for one that is refused, have the four pages whole, with their ways out."""
        self.defaults('dag')
        self.turn(1, 'dag')
        self.web(True)
        self.mail_is(proof=60)
        for frame in (lambda: self.older_template('staff|page|way', 3), self.safe_frame):
            with frame():
                browser = self.sign_in()
                for address, title in (('modules.php', 'Modules'), ('modules.php?op=uninstall&module=dag', 'Modules'), (self.to('dag'), 'Dag Durnick Bounties'), (self.WEB, 'Web Maintenance'), (self.MAIL, 'Account Mail')):
                    hops = self.open(browser, address)
                    body = hops[-1][3]
                    self.assertEqual((200, title), (hops[-1][1], plain(TITLE.search(body)[1])))
                    self.assertIn('staff.css', body)
                    if address == self.to('dag'):
                        self.assertRegex(body, r'href="modules\.php(?:\?c=[^"]*)?"[^>]*>')
                body = self.page(self.press(browser, self.open(browser, self.WEB)[-1][3], 'configuration.php?op=webcron_new'))
                self.shown_once_in(self.press(browser, body, 'configuration.php?op=webcron_new'))

    def shown_once_in(self, hops):
        self.assertEqual(200, hops[-1][1])
        self.assertRegex(hops[-1][3], r'id="rz-webcron-key" value="[A-Za-z0-9_-]{43}"')

    def test_every_box_has_its_label_and_every_press_its_name(self):
        """On every page of these, in each of its states: each box has a label, each button and link words, no id is there twice, and no heading has
        a line over it; the names of buttons that many rows have end with whose they are."""
        self.defaults('cedrikspotions')
        self.turn(1, 'cedrikspotions', 'dag')
        self.web(True)
        self.mail_is(proof=60)
        self.query("DELETE FROM modules WHERE modulename='findgem'")
        browser = self.sign_in()
        for address in ('modules.php', 'modules.php?cat=Inn', 'modules.php?show=uninstalled', 'modules.php?op=uninstall&module=dag', self.to('cedrikspotions'), self.WEB, self.MAIL):
            with self.subTest(address=address):
                body = content(self.page(self.open(browser, address)))
                ids = re.findall(r'\bid=["\']([^"\']+)["\']', body)
                self.assertEqual(len(ids), len(set(ids)))
                labelled = set(re.findall(r'<label for=["\']([^"\']+)["\']', body))
                for box in re.findall(r'<(?:input|select|textarea)\b[^>]*>', body):
                    if 'type="hidden"' in box or "type='hidden'" in box or "type='checkbox'" in box:
                        continue
                    self.assertIn(re.search(r'id="([^"]+)"', box)[1], labelled, box)
                self.assertEqual(body.count("type='checkbox'"), len(re.findall(r"<label><input type='checkbox'[^>]*><span>[^<]+", body)))
                for part in re.findall(r'<(?:button|a|summary)\b[^>]*>(.*?)</(?:button|a|summary)>', body, re.S):
                    self.assertNotEqual('', plain(part))
                for row in rows(body):
                    for said, _, _, heard in row['more']:
                        self.assertTrue(heard.startswith(said + ': '), heard)


def written(found):
    """FIXTURE's text: a line for each press, and for each setting."""
    modules = ',\n'.join(json.dumps(name) + ': [' + ',\n '.join(json.dumps(press, sort_keys=True) for press in walk) + ']' for name, walk in sorted(found['modules'].items()))
    settings = ',\n'.join(json.dumps(name) + ': {' + ',\n '.join(json.dumps(key) + ': ' + json.dumps(did, sort_keys=True) for key, did in keys.items()) + '}' for name, keys in sorted(found['settings'].items()))
    return '{"modules": {' + modules + '},\n"settings": {' + settings + '}}\n'


def record(path):
    """Makes FIXTURE, on the code before the task: every module's walk, and each setting of each module changed alone from its own page. Run as
    `python3 test_modules_and_mail_http.py record PATH` in a copy of 479e5db that this file is put in."""
    class Recorder(ModuleWalk, unittest.TestCase):
        def runTest(self):
            self.people()
            browser = self.sign_in()
            # RECORD_PART=1/3 makes a third of it, so that three can run at once, each on a database of its own.
            part, parts = (int(number) for number in os.environ.get('RECORD_PART', '1/1').split('/'))
            names = bundled()[part - 1::parts]
            about = declared(names, self.php)
            out = {'modules': {}, 'settings': {}}
            for module in names:
                out['modules'][module] = self.walk(browser, module)
            for module in names:
                for key, declaration in about[module]['settings'].items():
                    self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, key, another(key, declaration)[0]])
            for module in names:
                for key, declaration in about[module]['settings'].items():
                    self.there()
                    old, new = another(key, declaration)
                    page = f'configuration.php?op=modulesettings&module={module}'
                    body = self.open(browser, page)[-1][3]
                    before, marker = self.snapshot(), self.log_marker()
                    fields = {**dict(self.form(body, page + '&save=1')), key: new}
                    hops = self.follow(browser, page + '&save=1', fields)
                    self.assertEqual(200, hops[-1][1], module + ' ' + key + text(hops[-1][3])[:300])
                    did = short(module, self.difference(before, self.snapshot()))
                    out['settings'].setdefault(module, {})[key] = {'sent': new, 'did': did, 'logged': self.logged(marker), 'told': self.told(marker)}
                    self.query('UPDATE module_settings SET value=? WHERE modulename=? AND setting=?', [old, module, key])
            Path(path).write_text(written(out))
    Recorder.setUpClass()
    try:
        Recorder().debug()
    finally:
        Recorder.tearDownClass()


if __name__ == '__main__':
    if sys.argv[1:2] == ['record']:
        record(sys.argv[2])
    else:
        unittest.main()
