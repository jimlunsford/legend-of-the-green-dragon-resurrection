"""What just happened, refusals and logging out (maintenance task 48; docs/history/maintenance/MAINT48-20261223.md).

- A letter sent answers with a redirect: the inbox, or the letter that was answered, shows one done note, once. Reloading
  that page sends nothing and shows no note, and the note is never in the kept page (accounts_output).
- Every refusal of the mail, the Message of the day and the petition is the small page inside its window: its status as it
  was, one plain sentence, what the player wrote, and one wide button back. It writes nothing to the account, and starts no
  session for a visitor.
- A refusal on a game page is the small page too: its message in the page's text color, one wide button, no picture, no
  menu, nothing beside the title. The 403 writes nothing at all to the account.
- Logging out says what happens to the player, only what is true of them, with one wide button and at most two quiet links,
  each only while the player's last page allows it.

The tests take the player's path: they sign in through the home page's form, press the page's own links, submit its own
forms and follow every redirect by its Location header. They take test_staff_home_http.py's fixture: the server runs on a
symlinked copy of the tree with its own configuration file, on the installed test database the shard's install left, with
mail going to a capture. The class removes its accounts, letters and polls and puts back the settings a test changes. Each
test fails at 0430839, where these refusals were bare text and a letter sent answered with a page.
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

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import mail_capture  # noqa: E402
import page_record  # noqa: E402
from test_account_mail_http import ATTRIBUTION, COPYRIGHT, text  # noqa: E402
from test_anonymous_sessions_http import Browser, TOO_OLD, signed  # noqa: E402
import test_players_admin_http as players  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

GAME = ' | Legend of the Green Dragon: Resurrection'  # after a visitor's title, in the tab

WRITER, READER = 'HappenedWriter', 'HappenedReader'
# The reader's name has colors: a sentence says it as plain text.
READER_NAME, READER_PLAIN = '`#Page `^Maren <b>', 'Page Maren <b>'
MARKER = 'wh48-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
SETTINGS = ('inboxlimit', 'mailsizelimit', 'mail_send_limit', 'pvp', 'pvpimmunity', 'pvpminexp', 'innfee')
ON_ITS_WAY = f'Your letter to {READER_PLAIN} is on its way.'
NOTE = '<p class="rz-donenote" role="status">' + html.escape(ON_ITS_WAY) + '</p>'
SEND = 'mail.php?op=send'
EXPIRED = 'This letter was sent already, or its page is too old. This press sent nothing.'
CHANGED = 'Something about this letter changed while you were writing. Nothing was sent. Copy your words and write it again.'
CHANGED_AGAIN = 'Something about this letter changed while you were writing. Nothing was sent. Read it over and send it again.'
UNREAD = "That request couldn't be read. Nothing was sent."
INBOX = ('mail.php', 'Your Mail')
MOTD, PETITION = ('motd.php', 'Back to the Message of the Day'), ('petition.php', 'Back to the petition')
WORDS = 'Meet me at the inn & bring <i>ale</i>.\nPage two.'
BUTTON = re.compile(r'<div class="rz-next"><a href="(?P<href>[^"]*)"(?: accesskey="[^"]*"[^>]*)? class="button rz-button-primary">(?P<label>[^<]*)</a></div>')


class WhatJustHappenedHttpTests(unittest.TestCase):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    make_account = home.StaffHomeHttpTests.__dict__['make_account']
    remove_account = players.PlayersAdminHttpTests.__dict__['remove_account']
    local, follow, form = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.form
    sign_in, count, setting = home.StaffHomeHttpTests.sign_in, home.StaffHomeHttpTests.count, home.StaffHomeHttpTests.setting
    press = players.PlayersAdminHttpTests.press

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-what-happened-')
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
        cls.db, cls.saved, cls.accounts = None, {}, {}
        try:
            cls.db = subprocess.Popen([cls.php, '-r', shell.DB_LOOP], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, bufsize=1,
                                      env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(cls.config)))
            cls.hash = cls.php_eval("echo password_hash(" + json.dumps(home.PASSWORD) + ", PASSWORD_BCRYPT, ['cost' => 4]);")
            cls.saved = {key: [row['value'] for row in cls.query('SELECT value FROM settings WHERE setting=?', [key])] for key in SETTINGS}
            for login in (WRITER, READER):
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
        """Removes every letter, poll and petition the class made and puts the settings back."""
        ids = list(cls.accounts.values())
        for acctid in ids:
            cls.query('DELETE FROM mail WHERE msgto=? OR msgfrom=?', [acctid, str(acctid)])
            cls.query('DELETE FROM petitions WHERE author=?', [acctid])
            cls.query('DELETE FROM pollresults WHERE account=?', [acctid])
        cls.query('DELETE FROM petitions WHERE body LIKE ?', ['%' + MARKER + '%'])
        cls.query('DELETE FROM motd WHERE motdtitle LIKE ?', ['%' + MARKER + '%'])
        for key, values in cls.saved.items():
            cls.query('DELETE FROM settings WHERE setting=?', [key])
            for value in values:
                cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [key, value])

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        writer, reader = self.accounts[WRITER], self.accounts[READER]
        for acctid, name in ((writer, 'Farmboy ' + WRITER), (reader, READER_NAME)):
            self.query("UPDATE accounts SET name=?,locked=0,alive=1,hitpoints=10,maxhitpoints=10,level=8,age=20,experience=5000,dragonkills=0,pk=0,"
                       "gold=0,superuser=0,boughtroomtoday=0,location='' WHERE acctid=?", [name, acctid])
        page_record.start_in_village(self.query, writer, reader)

    def tearDown(self):
        try:
            self.remove_rows()
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.strip()]
            self.assertEqual([], lines)

    # The page -------------------------------------------------------------------------------------------------------

    def row(self, acctid):
        """Everything stored of an account: its whole row and its kept page."""
        return (self.query('SELECT * FROM accounts WHERE acctid=?', [acctid]), self.query('SELECT * FROM accounts_output WHERE acctid=?', [acctid]))

    def letters(self):
        return self.query('SELECT * FROM mail WHERE msgto=? ORDER BY messageid', [self.accounts[READER]])

    def content(self, body):
        found = re.search(r'<div class="rz-card rz-content"[^>]*>(.*?)</main>', body, re.S)
        self.assertIsNotNone(found, body[:1500])
        return found.group(1)

    def credits(self, body):
        self.assertIn(COPYRIGHT, body)
        self.assertIn(ATTRIBUTION, body)
        self.assertIn("rel='license'", body)

    def small(self, answer, status, title, sentence, way, kept=(), paper=True, signed=True):
        """The answer is the small page: its status, its title, the sentence alone in the page's text color, what was typed, and
        one wide button, the page's one link. A paper's (maintenance task 70; a window's until then) is in the game's frame, with
        the way back to the game, or for a visitor home, beside its title."""
        said, headers, body = answer
        self.assertEqual(status, said, text(body)[:600])
        self.assertIn('no-store', headers['Cache-Control'])
        # A visitor's tab has the game's name after the title (maintenance task 88).
        self.assertIn(f'<title>{html.escape(title)}{"" if signed else GAME}</title>', body)
        self.assertIn('<body class="rz-page">', body)
        if paper:
            beside = re.search(r'<a class="rz-wayout" href="(\w+\.php)[^"]*"[^>]*>.*?<span class="rz-wayout-label">(.*?)</span></a>', body, re.S)
            self.assertEqual(('badnav.php', 'Back to the Game') if signed else ('home.php', 'Home'), beside.groups())
        content = self.content(body)
        message = html.escape(sentence).replace('&#x27;', "'").replace('&quot;', '"')
        said = re.sub(r'(?s)(?:\s|<!--.*?-->)+', ' ', content.replace('&#039;', "'").replace('&quot;', '"'))
        self.assertRegex(said, r'<div class="rz-small"> ?' + re.escape(message) + r' ?(?:<p><label|</div>)', content[:800])
        self.assertNotIn('rz-scene', body)
        found = [(html.unescape(m['href']), html.unescape(m['label'])) for m in BUTTON.finditer(content)]
        self.assertEqual([way], [(re.sub(r'[?&]c=[0-9a-z-]+$', '', href), label) for href, label in found])
        self.assertEqual(1, len(re.findall(r'<a ', content)), 'the button is the content\'s one link')
        self.assertEqual(len(kept), content.count('<textarea'))
        for label, words in kept:
            self.assertRegex(content, re.escape(html.escape(label) + '</label><br><textarea id="rz-kept-') + r'\d" readonly rows="4" cols="60">\n'
                             + re.escape(html.escape(words)) + '</textarea>')
        self.credits(body)
        return found[0][0]

    def unwritten(self, answer, *expected, **options):
        """answer() gives a small page (small()) and writes nothing: the writer's whole account and every letter stay."""
        before, letters = self.row(self.accounts[WRITER]), self.letters()
        way = self.small(answer(), *expected, **options)
        self.assertEqual(before, self.row(self.accounts[WRITER]))
        self.assertEqual(letters, self.letters())
        return way

    def write(self, browser, to=READER, **fields):
        """The letter form to `to`, filled."""
        status, _, body = browser.request('mail.php?op=write&to=' + urllib.parse.quote(to))
        self.assertEqual(200, status, text(body)[:600])
        return dict(self.form(body, lambda target: target == SEND)[1], subject='About tonight', body=WORDS, **fields)

    def again(self, answer, status, sentence, subject='About tonight', words=WORDS):
        """answer() gives the letter's page again (maintenance task 70): the status, why at the top, a new token, the subject and the
        words as typed in their boxes. It writes nothing: the writer's whole account and every letter stay."""
        before, letters = self.row(self.accounts[WRITER]), self.letters()
        said, headers, body = answer()
        self.assertEqual((before, letters), (self.row(self.accounts[WRITER]), self.letters()))
        self.assertEqual(status, said, text(body)[:600])
        self.assertIn('no-store', headers['Cache-Control'])
        self.assertIn('<title>Write a Letter</title>', body)
        self.assertEqual([sentence], [html.unescape(found) for found in re.findall(r'<div class="rz-refused" role="alert">([^<]*)</div>', body)])
        self.assertIn('value="' + html.escape(subject) + '"', body)
        self.assertRegex(body, r"<textarea name='body'[^>]*>\n" + re.escape(html.escape(words).replace('&#x27;', '&#039;')) + '</textarea>')
        self.credits(body)
        return dict(self.form(body, lambda target: target == SEND)[1])

    def search(self, answer, status, sentence, typed):
        """answer() gives the search again (maintenance task 70): the status, why at the top and what was typed; it writes nothing."""
        before = self.row(self.accounts[WRITER])
        said, headers, body = answer()
        self.assertEqual(before, self.row(self.accounts[WRITER]))
        self.assertEqual(status, said, text(body)[:600])
        self.assertIn('no-store', headers['Cache-Control'])
        self.assertEqual([sentence], [html.unescape(found) for found in re.findall(r'<div class="rz-refused" role="alert">([^<]*)</div>', body)])
        self.assertIn('id="to" maxlength="255" value="' + typed + '"', body)
        self.credits(body)

    KEPT = (('Subject, not sent:', 'About tonight'), ('Message, not sent:', WORDS))

    # A letter sent --------------------------------------------------------------------------------------------------

    def test_a_letter_sent_answers_with_a_redirect_and_one_note(self):
        browser, _ = self.sign_in(WRITER)
        form = self.write(browser)
        status, headers, body = browser.request(SEND, form)
        self.assertEqual((303, 'mail.php', ''), (status, headers['Location'], body))
        self.assertEqual([('About tonight', WORDS)], [(row['subject'], row['body']) for row in self.letters()])
        status, _, inbox = browser.request('mail.php')
        self.assertEqual(200, status)
        self.assertTrue(self.content(inbox).lstrip().startswith(NOTE), self.content(inbox)[:600])
        self.assertEqual(1, inbox.count('rz-donenote'))
        self.assertNotIn('Your message was sent!', inbox)
        self.assertEqual([], [r for r in self.query('SELECT output FROM accounts_output WHERE acctid=?', [self.accounts[WRITER]]) if 'rz-donenote' in r['output']])
        # Reloaded: no note, and nothing is sent.
        status, _, inbox = browser.request('mail.php')
        self.assertEqual((200, 0, 1), (status, inbox.count('rz-donenote'), len(self.letters())))
        # The same form again: refused, its words kept, and still one letter.
        self.again(lambda: browser.request(SEND, form), 409, EXPIRED)
        self.assertEqual(1, len(self.letters()))

    def test_an_answer_goes_back_to_the_letter_with_the_note(self):
        self.query("INSERT INTO mail (msgfrom,msgto,subject,body,sent) VALUES (?,?,'Hail','Well met.',NOW())", [str(self.accounts[READER]), self.accounts[WRITER]])
        letter = int(self.query('SELECT MAX(messageid) AS id FROM mail WHERE msgto=?', [self.accounts[WRITER]])[0]['id'])
        browser, _ = self.sign_in(WRITER)
        status, _, body = browser.request(f'mail.php?op=write&replyto={letter}')
        self.assertEqual(200, status)
        status, headers, _ = browser.request(SEND, self.form(body, lambda target: target == SEND)[1])
        self.assertEqual((303, f'mail.php?op=read&id={letter}'), (status, headers['Location']))
        status, _, body = browser.request(headers['Location'])
        self.assertEqual(200, status)
        self.assertTrue(self.content(body).lstrip().startswith(NOTE))
        self.assertIn('Well met.', body)
        self.assertNotIn('rz-donenote', browser.request(headers['Location'])[2])

    def test_the_note_waits_for_a_page_that_is_shown_and_is_never_replayed(self):
        """The player goes back to the game instead of the inbox: a refusal and the log out page leave the note waiting, the game
        page shows it once, and the kept page badnav.php shows again is without it."""
        browser, village = self.sign_in(WRITER)
        browser.request(SEND, self.write(browser))
        self.assertNotIn('rz-donenote', browser.request('mail.php?op=write&nothing=1')[2])
        self.assertNotIn('rz-donenote', browser.request('login.php?op=logout')[2])
        path, status, inn = self.press(browser, village, 'inn.php')
        self.assertEqual((200, 1), (status, inn.count(NOTE)))
        self.assertTrue(self.content(inn).split('</div>', 1)[-1].lstrip().startswith(NOTE) or self.content(inn).lstrip().startswith(NOTE), self.content(inn)[:900])
        status, _, again = browser.request('badnav.php')
        self.assertEqual((200, 0), (status, again.count('rz-donenote')))
        self.assertIn('inn.php?op=bartender', again, 'the kept page is the inn')

    # Mail refused ---------------------------------------------------------------------------------------------------

    def test_every_refusal_of_the_mail_says_what_happened(self):
        title = 'Ye Olde Poste Office'
        browser, _ = self.sign_in(WRITER)
        reader = self.accounts[READER]
        refused = lambda path, data, status, sentence, way=INBOX, kept=(): self.unwritten(
            lambda: browser.request(path, data), status, title, sentence, way, kept)
        with self.subTest('the mailbox is full'):
            self.setting('inboxlimit', '1')
            self.query("INSERT INTO mail (msgfrom,msgto,subject,body,sent) VALUES ('0',?,'x','x',NOW())", [reader])
            form = self.write(browser)
            self.again(lambda: browser.request(SEND, form), 409, f"{READER_PLAIN}'s mailbox is full. Nothing was sent.")
            self.setting('inboxlimit', '50')
        with self.subTest('no recipient'):
            self.search(lambda: browser.request('mail.php?op=write', {'to': ''}), 409, 'Say who the letter is for.', '')
        with self.subTest('too many matches'):
            self.query("INSERT INTO accounts (login,name,password,laston,badguy,companions,allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig) "
                       "SELECT CONCAT(?,a.n*10+b.n),CONCAT(?,a.n*10+b.n),'x',NOW(),'','','','','','','','' FROM "
                       "(SELECT 0 AS n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10) a,"
                       "(SELECT 0 AS n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) b",
                       [MARKER, MARKER])
            try:
                self.search(lambda: browser.request('mail.php?op=write', {'to': MARKER}), 409, 'Too many players match that name. Type more of it.', MARKER)
            finally:
                self.query('DELETE FROM accounts WHERE login LIKE ?', [MARKER + '%'])
        with self.subTest('a name too long'):
            self.search(lambda: browser.request('mail.php?op=write', {'to': 'x' * 256}), 409, 'That name is too long to look up. Nothing was sent.', 'x' * 256)
        # A locked and a deleted recipient give the same sentence; to a renamed one, or after a changed setting, the letter can be sent again.
        for case, change, back in [('renamed', "UPDATE accounts SET name='Someone' WHERE acctid=?", None), ('locked', 'UPDATE accounts SET locked=1 WHERE acctid=?', None),
                                   ('gone', 'UPDATE accounts SET acctid=acctid+1000000 WHERE acctid=?', 'UPDATE accounts SET acctid=acctid-1000000 WHERE acctid=?')]:
            with self.subTest(case):
                form = self.write(browser)
                self.query(change, [reader])
                try:
                    if case == 'renamed':
                        self.again(lambda: browser.request(SEND, form), 409, CHANGED_AGAIN)
                    else:
                        refused(SEND, form, 409, CHANGED, INBOX, self.KEPT)
                finally:
                    if back: self.query(back, [reader + 1000000])
                    self.query('UPDATE accounts SET name=?,locked=0 WHERE acctid=?', [READER_NAME, reader])
        with self.subTest('a setting changed'):
            form = self.write(browser)
            self.setting('mailsizelimit', '900')
            self.again(lambda: browser.request(SEND, form), 409, CHANGED_AGAIN)
        with self.subTest('mail misconfigured'):
            self.setting('mailsizelimit', '0')
            refused('mail.php?op=write&to=' + READER, None, 409, "Mail isn't working right now. Tell the staff with a petition. Nothing was sent.")
            self.setting('mailsizelimit', '1024')
        with self.subTest('a recipient who was not offered'):
            refused(SEND, self.write(browser) | {'to': WRITER}, 409, "That player isn't on this letter's list. Nothing was sent.", INBOX, self.KEPT)
        with self.subTest('a subject too long'):
            form = self.write(browser) | {'subject': 'x' * 256}
            self.again(lambda: browser.request(SEND, form), 409, 'That subject is too long. Shorten it. Nothing was sent.', 'x' * 256)
            refused(f'mail.php?op=write&to={READER}&subject=' + 'x' * 256, None, 409, 'That subject is too long. Shorten it. Nothing was sent.')
        with self.subTest('not text'):
            form = self.write(browser) | {'body': b'A word\xff.'}
            self.again(lambda: browser.request(SEND, form), 409, "Something in this letter can't be sent as text. Nothing was sent.", words='A word?.')
        with self.subTest('a letter that cannot be answered'):
            for letter in (4294967295, int(self.letters()[0]['messageid'])):
                refused(f'mail.php?op=write&replyto={letter}', None, 409, "You can't answer that letter. Nothing was sent.")
        with self.subTest('a sender name'):
            self.search(lambda: browser.request('mail.php?op=write', {'to': READER, 'from': 'Ramius'}), 409, "You can't send a letter under that name. Nothing was sent.", READER)
        with self.subTest('a request that is no letter'):
            refused('mail.php?op=write&nothing=1', None, 400, UNREAD)
            refused(SEND, self.write(browser) | {'msgfrom': '0'}, 400, UNREAD, INBOX, self.KEPT)
        with self.subTest('a letter older than the last form'):
            old = self.write(browser)
            browser.request(SEND, self.write(browser))
            browser.request('mail.php')
            self.again(lambda: browser.request(SEND, old), 409, EXPIRED)

    def test_the_mailbox_refusals(self):
        browser, _ = self.sign_in(WRITER)
        token = self.write(browser)['csrf_token']
        for path, data, status, sentence in [
            ('mail.php?op=process', [('csrf_token', token)] + [('msg[]', str(n)) for n in range(1, 102)], 400, 'You can delete at most 100 letters at once. Nothing was changed.'),
            ('mail.php?op=process', {'csrf_token': token, 'msg[]': 'x'}, 400, "Those letters couldn't be read from the request. Nothing was changed."),
            ('mail.php?op=process', {'csrf_token': token, 'msg': 'x'}, 400, "Those letters couldn't be read from the request. Nothing was changed."),
            ('mail.php?op=del&id=1', None, 403, "That didn't come from your mail page, or the page is too old. Nothing was changed."),
            ('mail.php?op=del', {'csrf_token': '0' * 64, 'id': '1'}, 403, "That didn't come from your mail page, or the page is too old. Nothing was changed."),
        ]:
            with self.subTest(sentence):
                self.unwritten(lambda: browser.request(path, data), status, 'Ye Olde Poste Office', sentence, INBOX)
        # None picked: the page they are picked on again (maintenance task 70), with why.
        before = self.row(self.accounts[WRITER])
        status, _, body = browser.request('mail.php?op=process', {'csrf_token': token})
        self.assertEqual((400, before), (status, self.row(self.accounts[WRITER])))
        self.assertIn('<title>Pick Letters to Delete</title>', body)
        self.assertIn('<div class="rz-refused" role="alert">Pick a letter first. Nothing was deleted.</div>', body)

    def visitor(self, answer, *expected, **options):
        """A visitor's refusal: the small page, and no session starts (no file, no cookie)."""
        sessions = sorted(path.name for path in self.sessions.iterdir())
        browser = Browser(self.port)
        way = self.small(answer(browser), *expected, signed=False, **options)
        self.assertEqual(sessions, sorted(path.name for path in self.sessions.iterdir()))
        self.assertNotIn('PHPSESSID', [name for _, name, _ in browser.set])
        self.assertEqual(200, self.follow(browser, way)[-1][1])

    def test_a_signed_out_visitor_meets_the_small_page(self):
        for path in ('mail.php', 'mail.php?op=write&to=' + READER, SEND, 'mail.php?op=del&id=1'):
            with self.subTest(path):
                self.visitor(lambda browser: browser.request(path), 403, 'Ye Olde Poste Office', "You're signed out. Log in to read your mail.", ('index.php', 'Go to the Login'))
        self.visitor(lambda browser: browser.request('motd.php?op=add'), 403, 'Message of the Day', "That is for the game's staff. Nothing was changed.", MOTD)
        self.visitor(lambda browser: browser.request('motd.php?month=x'), 400, 'Message of the Day', "That isn't a month of the archives.", MOTD)

    # The Message of the day and the petition --------------------------------------------------------------------------

    def test_the_message_of_the_day_refusals(self):
        title = 'Message of the Day'
        poll = self.php_eval("require getenv('ROOT') . '/src/autoload.php'; echo \\Resurrection\\Security\\MotdPoll::encode(['body'=>'Which?','opt'=>['Pony','Gelding']]);")
        self.query('INSERT INTO motd (motdtitle,motdbody,motddate,motdtype,motdauthor) VALUES (?,?,NOW(),1,?)', ['Mounts ' + MARKER, poll, self.accounts[READER]])
        item = str(self.query('SELECT motditem FROM motd WHERE motdtitle=?', ['Mounts ' + MARKER])[0]['motditem'])
        browser, _ = self.sign_in(WRITER)
        votes = lambda: self.count('SELECT COUNT(*) AS n FROM pollresults WHERE account=?', [self.accounts[WRITER]])

        def ballot():
            status, _, body = browser.request('motd.php')
            self.assertEqual(200, status)
            forms = re.findall(r'<form[^>]*op=vote[^>]*>(.*?)</form>', body, re.S)
            mine = next(part for part in forms if f"name='motditem' value='{item}'" in part)
            return {name: re.search(r'name=[\'"]' + name + r'[\'"] value=[\'"]([^\'"]*)', mine).group(1) for name in ('csrf_token', 'action_token', 'motditem')}
        fields = ballot()
        self.unwritten(lambda: browser.request('motd.php?op=vote', fields), 400, title, 'Pick an answer first.', MOTD)
        self.unwritten(lambda: browser.request('motd.php?op=vote', fields | {'choice': 'x'}), 400, title, "That request couldn't be read. Nothing was changed.", MOTD)
        self.unwritten(lambda: browser.request('motd.php?op=vote', fields | {'choice': '0', 'motditem': '4294967295'}), 404, title, 'That item no longer exists. Nothing was changed.', MOTD)
        self.unwritten(lambda: browser.request('motd.php?month=2026-13'), 400, title, "That isn't a month of the archives.", MOTD)
        self.unwritten(lambda: browser.request('motd.php?op=add'), 403, title, "That is for the game's staff. Nothing was changed.", MOTD)
        self.assertEqual(0, votes())
        # None of the refusals spent the ballot: it still votes, once; pressed again, it is refused.
        fields = ballot()
        self.assertIn(browser.request('motd.php?op=vote', fields | {'choice': '1'})[0], (302, 303))
        self.assertEqual(1, votes())
        self.unwritten(lambda: browser.request('motd.php?op=vote', fields | {'choice': '0'}), 409, title, 'That action has expired. Nothing was changed.', MOTD)
        self.assertEqual(1, votes())

    def test_a_refused_petition_keeps_its_words_signed_in_and_signed_out(self):
        """What was written is refused with the form again, its words in their boxes and why at the top (maintenance task 71; the
        small page with the words to copy until then), at the status it had, with a new token."""
        long = ('The bank ate my <b>gold</b> ' + MARKER + '. ') * 120
        petitions = lambda: self.count('SELECT COUNT(*) AS n FROM petitions')
        before = petitions()
        over = len(long.encode()) - 4096
        cases = [(' \n ', "Say what's wrong first. Nothing was sent.", ' \n '),
                 (long, f'Your petition is {over:,} letters too long. Shorten it and send it again. Nothing was sent.', long),
                 (b'\xff' * 5000, "That petition couldn't be read. Nothing was sent.", '?' * 5000)]

        def opened(browser):
            """The petition's form, opened."""
            _, _, body = browser.request('petition.php')
            return self.form(body, lambda target: target == 'petition.php?op=submit')[1]

        def refused(browser, form, description, sentence, words):
            status, headers, body = browser.request('petition.php?op=submit', {**form, 'description': description})
            self.assertEqual(400, status, text(body)[:600])
            self.assertIn('no-store', headers['Cache-Control'])
            self.assertIn('<title>Ask for Help' + ('' if browser.cookies.get('PHPSESSID') else GAME) + '</title>', body)
            self.assertEqual([html.escape(sentence).replace('&#x27;', '&#039;')], re.findall(r'<div class="rz-refused" role="alert">(.*?)</div>', body, re.S))
            again = self.form(body, lambda target: target == 'petition.php?op=submit')[1]
            self.assertEqual(words, html.unescape(re.search(r'<textarea name="description"[^>]*>\n(.*?)</textarea>', body, re.S)[1]))
            self.assertEqual(set(form), set(again))
            if 'action_token' in form:
                self.assertNotEqual(form['action_token'], again['action_token'])
        browser, _ = self.sign_in(WRITER)
        for description, sentence, words in cases:
            with self.subTest(sentence, signed='in'):
                form = opened(browser)
                # The petition's own page saved the navigation and the time as every page does, so it is opened before the
                # copy; the refusal changes nothing after it.
                account = self.row(self.accounts[WRITER])
                refused(browser, form, description, sentence, words)
                self.assertEqual(account, self.row(self.accounts[WRITER]))
        for description, sentence, words in cases:
            with self.subTest(sentence, signed='out'):
                sessions = sorted(path.name for path in self.sessions.iterdir())
                visitor = Browser(self.port)
                refused(visitor, opened(visitor), description, sentence, words)
                self.assertEqual(sessions, sorted(path.name for path in self.sessions.iterdir()))
                self.assertNotIn('PHPSESSID', [name for _, name, _ in visitor.set])
        self.assertEqual(before, petitions())

    def test_a_form_that_is_too_old_says_so_in_its_own_frame(self):
        """Maintenance task 50: the letter, the petition and every form of the Message of the day, a comment's included, with no
        token, a changed one and one from an earlier session (signed in) or past its two hours (signed out). Until then each
        was the bare text "Invalid form submission."."""
        mail_title, petition_title, motd_title = 'Ye Olde Poste Office', 'Ask for Help', 'Message of the Day'
        poll = self.php_eval("require getenv('ROOT') . '/src/autoload.php'; echo \\Resurrection\\Security\\MotdPoll::encode(['body'=>'Which?','opt'=>['Pony','Gelding']]);")
        self.query('INSERT INTO motd (motdtitle,motdbody,motddate,motdtype,motdauthor) VALUES (?,?,NOW(),1,?)', ['Old forms ' + MARKER, poll, self.accounts[READER]])
        item = str(self.query('SELECT motditem FROM motd WHERE motdtitle=?', ['Old forms ' + MARKER])[0]['motditem'])
        words = 'The well ate my <b>bucket</b> & rope ' + MARKER + '.\nTwice.'
        rows = lambda: [self.query(f'SELECT * FROM {table}') for table in ('mail', 'petitions', 'motd', 'pollresults', 'commentary', 'news')]
        early, _ = self.sign_in(WRITER)
        earlier = self.write(early)['csrf_token']
        browser, _ = self.sign_in(WRITER)
        # As staff who may post there, so that each of its forms is one the player has.
        self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [int(self.php_eval("require getenv('ROOT') . '/lib/constants.php'; echo SU_POST_MOTD;")), self.accounts[WRITER]])
        self.assertEqual(200, browser.request('motd.php')[0])  # the flag's change renews the session's own token here
        letter = self.write(browser)
        own, before = letter['csrf_token'], rows()
        self.assertNotEqual(earlier, own)
        comment = {'insertcommentary': 'Synthetic comment', 'section': 'motd', 'counter': '1'}
        for label, token in (('none', {}), ('changed', {'csrf_token': own[:-1] + ('1' if own[-1] == '0' else '0')}), ('too old', {'csrf_token': earlier})):
            for path, fields, title, way, kept in (
                    (SEND, {k: v for k, v in letter.items() if k != 'csrf_token'}, mail_title, INBOX, self.KEPT),
                    ('petition.php?op=submit', {'description': words}, petition_title, PETITION, (('Your petition, not sent:', words),)),
                    ('motd.php?op=vote', {'motditem': item, 'choice': '0'}, motd_title, MOTD, ()), ('motd.php', comment, motd_title, MOTD, ()),
                    ('motd.php?op=add&id=0', {'subject': 'Synthetic', 'body': 'Synthetic'}, motd_title, MOTD, ()),
                    ('motd.php?op=addpoll', {'subject': 'Synthetic', 'body': 'Synthetic', 'opt[]': 'One'}, motd_title, MOTD, ()),
                    (f'motd.php?op=del&id={item}', {'confirmed': '1'}, motd_title, MOTD, ())):
                with self.subTest(path, token=label):
                    self.unwritten(lambda: browser.request(path, {**fields, **token}), 403, title, TOO_OLD, way, kept=kept)
                    self.assertEqual(before, rows())
        # The letter's draft and its token were not spent: it goes.
        self.assertEqual((303, 'mail.php'), (lambda answer: (answer[0], answer[1]['Location']))(browser.request(SEND, letter)))
        before = rows()
        # Signed out: the petition, and a vote.
        secret = self.query("SELECT value FROM settings WHERE setting='anon_form_secret'")[0]['value']

        def opened(visitor):
            visitor.request('petition.php')
            return visitor.cookies['rzform']
        tokens = {'none': lambda nonce, purpose: {}, 'changed': lambda nonce, purpose: {'csrf_token': signed(secret, purpose, nonce, int(time.time()) + 60)[:-4] + 'zzzz'},
                  'too old': lambda nonce, purpose: {'csrf_token': signed(secret, purpose, nonce, int(time.time()) - 60)}}
        for label, token in tokens.items():
            for path, purpose, fields, title, way, kept in (
                    ('petition.php?op=submit', 'petition', {'description': words}, petition_title, PETITION, (('Your petition, not sent:', words),)),
                    ('motd.php?op=vote', 'form', {'motditem': item, 'choice': '0'}, motd_title, MOTD, ())):
                with self.subTest(path, token=label, signed='out'):
                    self.visitor(lambda visitor: visitor.request(path, {**fields, **token(opened(visitor), purpose)}), 403, title, TOO_OLD, way, kept)
        self.assertEqual(before, rows())
        # A GET of an address that takes a form only gets its page's own refusal too (maintenance task 71; the plain text "Invalid
        # form submission." until then), signed in and signed out; it writes nothing.
        for path, title, way in ((SEND, mail_title, INBOX), ('petition.php?op=submit', petition_title, PETITION), ('motd.php?op=vote', motd_title, MOTD)):
            with self.subTest(path, method='GET'):
                self.unwritten(lambda: browser.request(path), 403, title, TOO_OLD, way)
                if path != SEND:
                    self.visitor(lambda visitor: visitor.request(path), 403, title, TOO_OLD, way)
        self.assertEqual(before, rows())

    # Refusals on the game's pages --------------------------------------------------------------------------------------

    def allow(self, *pages):
        navs = 'a:' + str(len(pages)) + ':{' + ''.join(f's:{len(page.encode())}:"{page}";b:1;' for page in pages) + '}'
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', [navs, self.accounts[WRITER]])

    def test_a_refused_form_on_a_game_page_is_the_small_page(self):
        """The 403 writes nothing at all to the account, the 409 only the navigation."""
        writer = self.accounts[WRITER]
        self.query('UPDATE accounts SET gold=500,goldinbank=0 WHERE acctid=?', [writer])
        browser, village = self.sign_in(WRITER)
        # The bank's box is on the bank (maintenance task 59).
        deposit = self.press(browser, village, 'bank.php')[2]
        action, fields = self.form(deposit, lambda target: 'op=depositfinish' in target)
        before = self.row(writer)
        way = self.small(browser.request(action, dict(fields, amount='100', csrf_token='0' * 64)), 403, 'Not Now', 'That action has expired. Nothing was changed.',
                         ('badnav.php', 'Return to the game'), paper=False)
        self.assertEqual(before, self.row(writer))
        # The way out shows the refused form's page again, and it still works.
        status, _, again = browser.request(way)
        self.assertEqual(200, status)
        action, fields = self.form(again, lambda target: 'op=depositfinish' in target)
        self.assertEqual(200, browser.request(action, dict(fields, amount='100'))[0])
        self.assertEqual(('400', '100'), tuple(str(self.query('SELECT gold,goldinbank FROM accounts WHERE acctid=?', [writer])[0][k]) for k in ('gold', 'goldinbank')))
        # The same form again gets the page its first press gave, with a 409, and nothing is done (maintenance task 59).
        self.allow(action)
        status, _, resent = browser.request(action, dict(fields, amount='100'))
        self.assertEqual((409, True), (status, '100 Gold Is in the Bank' in resent))
        self.assertEqual(('400', '100'), tuple(str(self.query('SELECT gold,goldinbank FROM accounts WHERE acctid=?', [writer])[0][k]) for k in ('gold', 'goldinbank')))
        # A token this session never issued: spent, a 409. Of the account only the navigation changes.
        self.allow(action)
        before = self.row(writer)[0][0]
        answer = browser.request(action, dict(fields, amount='100', action_token='0' * 64))
        name = re.search(r'Return to [^<]*', self.content(answer[2])).group(0)
        way = self.small(answer, 409, 'Not Now', 'That action has expired. Nothing was changed.', ('village.php', html.unescape(name)), paper=False)
        after = self.row(writer)[0][0]
        # The navigation, and what every page shown writes: when it was, its size and its time (saveuser()).
        self.assertLessEqual({key for key in after if after[key] != before[key]}, {'allowednavs', 'restorepage', 'laston', 'gensize', 'gentime', 'gentimecount'})
        self.assertIn(way, after['allowednavs'])
        self.assertEqual(1, answer[2].count('href="village.php'), 'the way out is there once, and not beside the title')
        self.assertNotIn('rz-wayout', answer[2])
        self.assertNotIn('<nav class="rz-nav"', answer[2])
        self.assertNotIn('colLtRed', self.content(answer[2]))
        self.assertEqual(200, browser.request(way)[0])

    def test_lost_navs_a_module_and_a_player_who_are_gone(self):
        browser, _ = self.sign_in(WRITER)
        writer = self.accounts[WRITER]
        self.query("UPDATE accounts SET allowednavs='a:0:{}' WHERE acctid=?", [writer])
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [writer])
        answer = browser.request('badnav.php')
        village = re.search(r'Your navs are corrupted, please return to ([^<]*)\.', self.content(answer[2])).group(1)
        way = self.small(answer, 200, 'Your Navs Are Corrupted', f'Your navs are corrupted, please return to {village}.', ('village.php', f'Return to {village}'), paper=False)
        self.assertEqual(200, browser.request(way)[0])
        self.allow('runmodule.php?module=drinksgone')
        self.small(browser.request('runmodule.php?module=drinksgone'), 200, 'Error', 'You are attempting to use a module which is no longer active, or has been uninstalled.',
                   ('village.php', f'Return to {village}'), paper=False)
        # A player's page is a paper since maintenance task 98: nothing allows it, its way back is the game, and an old address's ret does nothing.
        for address in ('bio.php?char=NobodyHere', 'bio.php?char=NobodyHere&ret=list.php'):
            self.small(browser.request(address), 200, 'Character has been deleted', 'This character is already deleted.', ('badnav.php', 'The Game'), paper=False)

    # Logging out ------------------------------------------------------------------------------------------------------

    def log_out_page(self, browser):
        """The log out page as pressed: (its words, its big button's two lines, its quiet links [(href, label)], body). It gives
        no nav of its own, and is not kept: nothing of the account changes."""
        before = self.row(self.accounts[WRITER])
        status, _, body = browser.request('login.php?op=logout')
        self.assertEqual(200, status)
        self.assertEqual(before, self.row(self.accounts[WRITER]))
        self.assertIn('<title>Log Out</title>', body)
        content = self.content(body)
        self.assertNotIn('rz-scene', body)
        self.assertRegex(body, r'(?s)<a class="rz-wayout" href="badnav\.php[^"]*"[^>]* aria-label="Return to the game">.*?<span class="rz-wayout-label">The game</span></a>')
        words = re.sub(r'\s+', ' ', text(re.search(r'<div class="rz-small">(.*?)</div>', content, re.S).group(1))).strip()
        button = re.search(r'<form class="rz-next" action="login\.php\?op=logout" method="POST"><input type="hidden" name="csrf_token" value="[^"]+"><button type="submit" '
                           r'class="button rz-button-primary"><span class="rz-two"><b>([^<]*)</b>(?:<small>([^<]*)</small>)?</span></button></form>', content)
        self.assertIsNotNone(button, content[-900:])
        links = [(html.unescape(href), html.unescape(label)) for href, label in re.findall(r'<li><a href="([^"]*)">([^<]*)</a></li>', content)]
        self.credits(body)
        return words, button.groups(), links, body

    def test_logging_out_says_what_is_true_of_the_player(self):
        browser, _ = self.sign_in(WRITER)
        writer = self.accounts[WRITER]
        fields = 'You\'ll sleep in the fields until you come back.'
        new = {'age': 5, 'experience': 1500, 'dragonkills': 0, 'pk': 0}
        for case, columns, pvp, words in [
            ('with gold', {'gold': 1457}, '1', fields + ' Other players can attack you there and take your gold. You carry 1,457.'),
            ('without gold', {'gold': 0}, '1', fields + ' Other players can attack you there.'),
            ('a new player', {'gold': 1457, **new}, '1', fields + " New players can't be attacked yet, so you're safe there."),
            ('new, but old enough', {**new, 'age': 6}, '1', fields + ' Other players can attack you there.'),
            ('new, but experienced', {**new, 'experience': 1501}, '1', fields + ' Other players can attack you there.'),
            ('new, but with a dragon kill', {**new, 'dragonkills': 1}, '1', fields + ' Other players can attack you there.'),
            ('new, but attacked another', {**new, 'pk': 1}, '1', fields + ' Other players can attack you there.'),
            ('no player fights here', {'gold': 1457}, '0', fields),
            ('dead', {'gold': 1457, 'alive': 0, 'hitpoints': 0}, '1', "You're among the shades until the next day."),
        ]:
            with self.subTest(case):
                values = {'gold': 0, 'age': 20, 'experience': 5000, 'dragonkills': 0, 'pk': 0, 'alive': 1, 'hitpoints': 10} | columns
                self.query('UPDATE accounts SET ' + ','.join(f'{key}=?' for key in values) + ' WHERE acctid=?', [*values.values(), writer])
                for key, value in (('pvp', pvp), ('pvpimmunity', '5'), ('pvpminexp', '1500')): self.setting(key, value)
                said, button, _, _ = self.log_out_page(browser)
                self.assertEqual((words, ('Log Out', 'Sleep in the fields' if values['alive'] else None)), (said, button))

    def test_the_log_out_links_from_the_village_work_and_from_the_shades_there_are_none(self):
        writer = self.accounts[WRITER]
        self.query('UPDATE accounts SET gold=1457 WHERE acctid=?', [writer])
        browser, village = self.sign_in(WRITER)
        stored = lambda page: next(key for key in re.findall(r'"([^"]+)";b:1', self.row(writer)[0][0]['allowednavs']) if key.split('?')[0] == page)
        price = f'Get a Room, {round(8 * (10 + 2.0794415416798357)):,} Gold'
        for place, label in (('inn.php', price), ('bank.php', 'Put Gold in the Bank')):
            with self.subTest(place):
                _, _, links, _ = self.log_out_page(browser)
                self.assertEqual([(stored('inn.php'), price), (stored('bank.php'), 'Put Gold in the Bank')], links)
                href = dict((said, href) for href, said in links)[label]
                self.assertRegex(href, r'\A' + re.escape(place) + r'\?c=\d+-\d{6}\Z')
                status, _, body = browser.request(href)
                self.assertEqual(200, status, 'a press works')
                village = self.press(browser, body, 'village.php')[2]
        with self.subTest('no gold, the room paid for'):
            self.query('UPDATE accounts SET gold=0,boughtroomtoday=1 WHERE acctid=?', [writer])
            self.assertEqual([(stored('inn.php'), 'Go to Your Room')], self.log_out_page(browser)[2])
            self.query('UPDATE accounts SET gold=1457,boughtroomtoday=0 WHERE acctid=?', [writer])
        with self.subTest('the way out shows the page the player left'):
            self.log_out_page(browser)
            status, _, body = browser.request('badnav.php')
            self.assertEqual(200, status)
            self.assertRegex(body, r'href="forest\.php', 'the village')
        with self.subTest('from a page that allows neither'):
            _, _, bank = self.press(browser, body, 'bank.php')
            self.assertEqual([], self.log_out_page(browser)[2])
            self.press(browser, bank, 'village.php')
        with self.subTest('the Shades'):
            self.query("UPDATE accounts SET alive=0,hitpoints=0 WHERE acctid=?", [writer])
            self.allow('shades.php')
            status, _, shades = browser.request('shades.php')
            self.assertEqual(200, status)
            words, button, links, page = self.log_out_page(browser)
            self.assertEqual(([], ('Log Out', None)), (links, button))
            self.assertIn('graveyard.php', browser.request('badnav.php')[2])
        with self.subTest('and out'):
            status, headers, _ = browser.request('login.php?op=logout', self.form(page, lambda target: target == 'login.php?op=logout')[1])
            self.assertEqual((303, 'index.php'), (status, headers['Location']))
            self.assertEqual('0', str(self.row(writer)[0][0]['loggedin']))
        with self.subTest('signed out, the page is as it was'):
            body = Browser(self.port).request('login.php?op=logout')[2]
            self.assertIn('<title>Log out' + GAME + '</title>', body)
            self.assertIn('<input class="button" type="submit" value="Log out"></form>', body)
            self.assertNotIn('rz-small', body)


if __name__ == '__main__':
    unittest.main()
