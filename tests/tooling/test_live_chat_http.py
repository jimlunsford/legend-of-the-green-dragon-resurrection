"""The chat feed's answers over HTTP (maintenance task 37; chatfeed.php, resurrection_commentary_feed() in lib/commentary.php).

What the PHP CLI cannot show (LiveChatFeedTest runs the rest there): the headers. A 200 is JSON in UTF-8, no-store,
with the game's security headers exactly as the village page sends them; a 429 carries Retry-After; a 405 carries
Allow; a signed-out request gets the redirect every page gives, and no rows.

The server runs on a symlinked copy of the tree with its own configuration file, on the installed test database the
shard's install left, with mail going to a capture (mail_capture.py). The class removes the account it makes and the
village's comments it adds.
"""
import hashlib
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

PASSWORD = 'Synthetic live chat password'
LOGIN = 'LiveChatHttpPlayer'
CSRF = re.compile(r'name=[\'"]csrf_token[\'"] value=[\'"]([a-f0-9]{64})')
SECURITY = ('X-Frame-Options', 'X-Content-Type-Options', 'Referrer-Policy', 'Content-Security-Policy')


class LiveChatHttpTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-live-chat-')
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
        cls.comments = []

    @classmethod
    def tearDownClass(cls):
        try:
            if cls.comments:
                cls.query('DELETE FROM commentary WHERE commentid IN (' + ','.join('?' * len(cls.comments)) + ')', cls.comments)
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
        """A player seen now (no new day waits), on the village page with its link allowed, signed in in a new browser: the client."""
        values = {'login': LOGIN, 'name': 'Farmboy ' + LOGIN, 'password': self.hash, 'emailaddress': '', 'emailverified': '', 'superuser': 0,
                  'locked': 0, 'emailvalidation': '', 'lastip': '192.0.2.37', 'uniqueid': hashlib.md5(LOGIN.encode()).hexdigest(),
                  'regdate': '2026-12-21 00:00:00', 'restorepage': 'village.php', 'badguy': '', 'companions': 'a:0:{}', 'allowednavs': 'a:1:{s:11:"village.php";b:1;}',
                  'specialmisc': '', 'bufflist': 'a:0:{}', 'dragonpoints': 'a:0:{}', 'prefs': 'a:0:{}', 'donationconfig': '', 'race': 'Human',
                  'specialty': 'TS', 'turns': 10}
        self.query('DELETE FROM accounts WHERE login=?', [LOGIN])
        self.query('INSERT INTO accounts (' + ','.join('`' + k + '`' for k in values) + ',laston,lasthit,lastmotd) VALUES ('
                   + ','.join('?' * len(values)) + ',NOW(),NOW(),NOW())', list(values.values()))
        type(self).acctid = int(self.query('SELECT acctid FROM accounts WHERE login=?', [LOGIN])[0]['acctid'])
        self.query("INSERT INTO accounts_output (acctid,output) VALUES (?,'')", [self.acctid])
        self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,NOW())', ['village', self.acctid, 'Is this thing on?'])
        self.comments.append(int(self.query('SELECT MAX(commentid) AS id FROM commentary')[0]['id']))
        client = Client(self.port)
        _, _, home = client.request('home.php')
        status, headers, _ = client.request('login.php', {'csrf_token': CSRF.search(home).group(1), 'name': LOGIN, 'password': PASSWORD})
        self.assertEqual((303, 'village.php'), (status, headers.get('Location')))
        return client

    def test_the_feeds_answers_and_their_headers(self):
        client = self.signed_in()
        status, page_headers, page = client.request('village.php')
        self.assertEqual(200, status, (page_headers.get('Location'), page[:500]))
        self.assertIn("data-rz-feed='chatfeed.php?section=village' data-rz-feed-after='" + str(self.comments[-1]) + "'", page)

        status, headers, body = client.request('chatfeed.php?section=village&after=0')
        self.assertEqual(200, status, body)
        self.assertEqual('application/json; charset=UTF-8', headers['Content-Type'])
        self.assertEqual('no-store', headers['Cache-Control'])
        for name in SECURITY:
            self.assertIsNotNone(page_headers[name], name)
            self.assertEqual(page_headers[name], headers[name], name)
        self.assertIsNone(headers['Set-Cookie'], 'the feed starts and renews nothing')
        answer = json.loads(body)
        self.assertEqual(['rows', 'posts', 'gone', 'more', 'now'], list(answer))
        self.assertIsInstance(answer['now'], int)
        self.assertEqual([self.comments[-1]], [row['id'] for row in answer['rows']])
        self.assertEqual('rz-comment rz-comment-own rz-post', answer['rows'][0]['class'])
        self.assertIn('Is this thing on?', answer['rows'][0]['html'])
        self.assertNotRegex(body, r'rz-comment-(?:new|since)')
        self.assertFalse(answer['more'])
        # Markup in the answer is escaped for JSON as well: no raw <, >, &, ' or " inside a string.
        self.assertNotRegex(body, r"<|>|&|'")

        status, headers, body = client.request('chatfeed.php?section=village&after=0')
        self.assertEqual(429, status, body)
        self.assertIn(int(headers['Retry-After']), range(1, 11))
        self.assertEqual(('application/json; charset=UTF-8', 'no-store'), (headers['Content-Type'], headers['Cache-Control']))
        self.assertEqual({'error': 'Too soon.'}, json.loads(body))

        # A POST is a heart since maintenance task 96: without the page's form token it is refused; with it, and the button's own value, it says what it did.
        address = 'chatfeed.php?section=village'
        status, headers, body = client.request(address, {'press': f'like:{self.comments[-1]}'})
        self.assertEqual((403, 'application/json; charset=UTF-8', 'no-store'), (status, headers['Content-Type'], headers['Cache-Control']), body)
        token = CSRF.search(page).group(1)
        for press, expected in (('like', {'liked': True, 'likes': 1}), ('like', {'liked': True, 'likes': 1}), ('unlike', {'liked': False, 'likes': 0})):
            status, headers, body = client.request(address, {'csrf_token': token, 'press': f'{press}:{self.comments[-1]}'})
            self.assertEqual((200, 'application/json; charset=UTF-8', 'no-store', expected), (status, headers['Content-Type'], headers['Cache-Control'], json.loads(body)))
        for press, status in (('like:4294967000', 404), ('report:1', 400), ('like:', 400)):
            self.assertEqual(status, client.request(address, {'csrf_token': token, 'press': press})[0], press)
        status, headers, _ = client.request('chatfeed.php?section=superuser&after=0')
        self.assertEqual((403, 'application/json; charset=UTF-8'), (status, headers['Content-Type']))
        status, headers, _ = client.request('chatfeed.php?section=village&after=x')
        self.assertEqual((400, 'application/json; charset=UTF-8'), (status, headers['Content-Type']))

        # Signed out: the redirect every page gives, and no rows.
        status, headers, body = Client(self.port).request('chatfeed.php?section=village&after=0')
        self.assertEqual((302, 'index.php?op=timeout'), (status, headers.get('Location')))
        self.assertNotIn('rows', body)


if __name__ == '__main__':
    unittest.main()
