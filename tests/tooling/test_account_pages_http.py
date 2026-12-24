"""The pages a mailed link opens (maintenance task 50b; docs/history/maintenance/MAINT50B-20261223.md): account.php.

- Each page has its title once, its words, one way out beside the title (Home for a visitor, Back to the Game for a
  signed-in player), no menu, and its form or one wide button.
- Back to the Game shows a signed-in player the page they left, and no page of account.php adds anywhere they may go:
  the links they may follow and their return page are the same after it as before.
- Every link that cannot be used gets one small page, whatever the reason.
- A new password that is refused is the form again, with each problem at its field in sign-up's words.
- After the password is changed, nobody is signed in by it, and a browser that was signed in is not any more.

As test_account_recovery_http.py, whose fixtures this class borrows: the server runs on a symlinked copy of the tree with
its own configuration file, on the installed test database the shard's install left, with mail going to a capture. A
link a test needs is made as the game stores one (its SHA-256 only), so that no test waits for a mail it is not about.
"""
import hashlib
import html
import json
import re
import secrets
import time
import unittest

import test_account_recovery_http as recovery
from test_account_mail_http import ADMIN, EXPIRED, SENDER, SERVER_URL, Client, text

PASSWORD = recovery.PASSWORD
NEW = 'A new password for the game'
CSRF = recovery.CSRF
BUTTON = 'button rz-button-primary rz-button-big'
ANSWER = recovery.ANSWER
OFF = recovery.OFF
HINT = ("If your account has an address you've confirmed, a link to choose a new password goes to it. No address, or no way "
        'into it? Ask the staff to reset your password.')
OTHER = "This link is for another account than the one you're playing. Log out, then open the link from the mail again. Nothing has changed."
CHANGED = ('Log in with your new password. Every other place you were logged in has been logged out, and a notice is on its way '
           'to your address.')
MARKED = "Your password isn't changed yet. Fix what's marked below."
SHORT, LONG = 'Too short. Use at least 12 characters. A short sentence works.', 'Too long. Use a shorter one.'
DIFFERS = "This isn't the same as the one above."
TOO_OLD = 'That form is too old to use. Nothing was sent.'
PETITION = ' target="_blank" rel="noopener" data-rz-popup="550x300" data-rz-popup-media="desktop"'
VILLAGE_NAV = 'a:1:{s:11:"village.php";b:1;}'


def escaped(value):
    """Text as the game escapes it (PHP writes an apostrophe as &#039;)."""
    return html.escape(value).replace('&#x27;', '&#039;')


def said(body):
    """A page's text as a reader sees it, without the space text() leaves before a mark after a tag."""
    return re.sub(r'\s+([.,;:?])', r'\1', text(body))


def main(body):
    return body[body.index('<main'):body.index('</main>')]


def settled(body):
    """A page less the counter in its links, which holds the second the page was made in."""
    return re.sub(r'([?&](?:amp;)?c=)\d+-\d+', r'\1N', body)


class AccountPagesHttpTests(unittest.TestCase):
    for _name in ('setUp', 'tearDown', 'php_eval', 'query', 'query_search', 'setting', 'on', 'account', 'allow', 'sign_in', 'assertPage',
                  'assertAccountHeaders'):
        locals()[_name] = recovery.AccountRecoveryHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        recovery.AccountRecoveryHttpTests.__dict__['setUpClass'].__func__(cls)
        # A game day that has just begun, as test_web_application.py pins one: this file runs before that one in a shard,
        # and a day that turned over in the middle of a test would send its player to the new day instead of the page.
        cls.clock = {row['setting']: row['value'] for row in cls.query(
            "SELECT setting,value FROM settings WHERE setting IN ('game_epoch','gameoffsetseconds')")}
        cls.put_clock({'game_epoch': time.strftime('%Y-%m-%d %H:%M:%S +0000', time.gmtime(time.time() - 60 - 30 * 86400)),
                       'gameoffsetseconds': '0'})

    @classmethod
    def put_clock(cls, settings):
        for name in ('game_epoch', 'gameoffsetseconds'):
            cls.query('DELETE FROM settings WHERE setting=?', [name])
            if name in settings:
                cls.query('INSERT INTO settings (setting,value) VALUES (?,?)', [name, settings[name]])

    @classmethod
    def tearDownClass(cls):
        try:
            cls.put_clock(cls.clock)
        finally:
            recovery.AccountRecoveryHttpTests.__dict__['tearDownClass'].__func__(cls)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def row(self, acctid):
        """What a page of account.php must leave as it was."""
        return self.query('SELECT allowednavs,restorepage FROM accounts WHERE acctid=?', [acctid])[0]

    def token(self, acctid, purpose, address):
        """A live link for an account, stored as the game stores one: only its hash."""
        token = secrets.token_urlsafe(32)
        version = self.query('SELECT authversion FROM accounts WHERE acctid=?', [acctid])[0]['authversion']
        self.query('INSERT INTO account_tokens (acctid,purpose,tokenhash,address,authversion,created,expires,opened,used) '
                   'VALUES (?,?,?,?,?,NOW(),DATE_ADD(NOW(), INTERVAL 1 HOUR),0,NULL)',
                   [acctid, purpose, hashlib.sha256(token.encode()).hexdigest(), address, version])
        return token

    def token_id(self, token):
        return int(self.query('SELECT tokenid FROM account_tokens WHERE tokenhash=?', [hashlib.sha256(token.encode()).hexdigest()])[0]['tokenid'])

    def change_link(self, acctid, old, new):
        """An email change's link, with the companion the game makes for it."""
        self.token(acctid, 'email-from', old)
        return self.token(acctid, 'email', new)

    def mailtest_link(self):
        """The test mail's link, for the administrator's own address, waiting to be confirmed."""
        address = 'fixtureadmin@example.org'
        self.query("UPDATE accounts SET emailaddress=?,emailverified='' WHERE acctid=?", [address, self.admin])
        token = self.token(self.admin, 'mailtest', address)
        self.setting('account_mail_pending', json.dumps({'tokenid': self.token_id(token), 'acctid': self.admin,
                                                         'fp': hashlib.sha256((SERVER_URL + '\n' + SENDER.lower()).encode()).hexdigest()}))
        return token

    def open(self, client, token, where):
        self.query("DELETE FROM account_mail_log WHERE purpose='open'")
        status, headers, body = client.request('account.php?op=open&t=' + token)
        self.assertEqual((303, 'account.php?op=' + where, ''), (status, headers['Location'], body), text(body)[:500])

    def play(self, login):
        """A player signed in and standing in the village, on this game day: (browser, village)."""
        acctid = int(self.query('SELECT acctid FROM accounts WHERE login=?', [login])[0]['acctid'])
        self.query("UPDATE accounts SET race='Human',specialty='DA',allowednavs=?,restorepage='village.php',loggedin=0,laston=NOW(),"
                   'lasthit=NOW(),lastmotd=NOW() WHERE acctid=?', [VILLAGE_NAV, acctid])
        client, status, location = self.sign_in(login, PASSWORD)
        self.assertEqual((303, 'village.php'), (status, location))
        status, _, village = client.request('village.php')
        self.assertEqual(200, status, text(village)[:800])
        self.assertIn('href="forest.php', village, text(village)[:800])
        return client, village

    def link(self, body, page):
        """The page's own link to `page`."""
        found = re.search(r'href="(' + re.escape(page) + r'(?:(?:\?|&(?:amp;)?)c=[0-9-]+)?)"', body)
        self.assertIsNotNone(found, page + ': ' + text(body)[:800])
        return html.unescape(found.group(1))

    def csrf(self, client):
        """The session's own form token, from a page with a form."""
        return CSRF.search(client.request('account.php?op=forgot')[2]).group(1)

    # What a page shows -----------------------------------------------------------------------------------------------

    def assertShows(self, answer, title, signed_in, words, status=200):
        """A page of account.php: its status and headers, its title once and no other heading, its words, the one way out
        beside the title and no menu. Returns the page."""
        code, headers, body = answer
        self.assertPage(code, headers, body, status)
        self.assertAccountHeaders(headers)
        page = main(body)
        self.assertEqual(['<h1 class="rz-title">' + title + '</h1>'], re.findall(r'<h[1-6][^>]*>.*?</h[1-6]>', page), text(page)[:800])
        for line in words:
            self.assertIn(line, said(page))
        link, label = ('badnav.php', 'Back to the Game') if signed_in else ('home.php', 'Home')
        ways = re.findall(r'<a class="rz-wayout" href="([^"]+)"[^>]*aria-label="([^"]*)">.*?<span class="rz-wayout-label">([^<]*)</span></a>', page)
        self.assertEqual(1, len(ways), page[:1500])
        self.assertRegex(ways[0][0], r'\A' + re.escape(link) + r'\?c=[0-9-]+\Z')
        self.assertEqual((label, label), ways[0][1:])
        self.assertNotIn('id="rz-nav"', body)
        self.assertNotIn('rz-account-title', body)
        return body

    def assertSmall(self, answer, status, sentence, button):
        """The small page: its title, its sentence and one wide button, and no other way."""
        code, headers, body = answer
        self.assertPage(code, headers, body, status)
        self.assertAccountHeaders(headers)
        page = main(body)
        self.assertEqual(['<h1 class="rz-title">Not Now</h1>'], re.findall(r'<h[1-6][^>]*>.*?</h[1-6]>', page), text(page)[:800])
        self.assertIn(sentence, said(page))
        name, address = button
        found = re.findall(r'<a href="([^"]+)"[^>]*class="button[^"]*"[^>]*>([^<]*)</a>', page)
        self.assertEqual(1, len(found), page)
        self.assertRegex(found[0][0], r'\A' + re.escape(escaped(address)) + r'(?:\?|&amp;)c=[0-9-]+\Z')
        self.assertEqual(name, found[0][1])
        self.assertNotIn('rz-wayout', body)
        self.assertNotIn('id="rz-nav"', body)
        self.assertNotIn('<form', page)
        return body

    def assertButton(self, body, address, label, attributes=''):
        """One wide gold button that is a link."""
        page = main(body)
        self.assertEqual(['<a href="' + address + '"' + attributes + ' class="' + BUTTON + '">' + label + '</a>'],
                         re.findall(r'<a [^>]*class="' + BUTTON + r'">[^<]*</a>', page), page)

    def assertForm(self, body, action, label):
        """One form to `action`, with its token, submitted by one wide gold button."""
        page = main(body)
        forms = re.findall(r'<form[^>]*action="([^"]*)"[^>]*>(.*?)</form>', page, re.S)
        self.assertEqual([action], [target for target, _ in forms])
        self.assertIn('name="csrf_token"', forms[0][1])
        self.assertEqual(['<input type="submit" class="' + BUTTON + '" value="' + label + '">'],
                         re.findall(r'<input type="submit"[^>]*>', page))

    # Tests ----------------------------------------------------------------------------------------------------------

    def pages(self, signed_in):
        """Every page of account.php, for a visitor or for a signed-in player, as drawn."""
        def browser(login):
            return self.play(login)[0] if signed_in else Client(self.port)
        done = ('badnav.php', 'Back to the Game') if signed_in else ('home.php', 'Log In')
        tag = 'In' if signed_in else 'Out'

        # Forgot your password, the form, then what came of it, and with account mail off.
        self.account('PageForgot' + tag)
        client = browser('PageForgot' + tag)
        page = self.assertShows(client.request('account.php?op=forgot'), 'Forgot Your Password?', signed_in, [HINT])
        self.assertIn('<label for="rz-forgot-who">Character name or email address</label><input type="text" name="who" id="rz-forgot-who" '
                      'maxlength="128" autocomplete="username" required>', page)
        self.assertForm(page, 'account.php?op=forgot', 'Email Me a Link')
        self.assertIn('<a href="petition.php"' + PETITION + '>Ask the staff</a>', page)
        answer = client.request('account.php?op=forgot', {'csrf_token': CSRF.search(page).group(1), 'who': 'Nobody by that name'})
        page = self.assertShows(answer, 'Check Your Mail', signed_in, [ANSWER])
        self.assertNotIn('<form', main(page))
        self.assertNotIn('class="' + BUTTON, page)
        self.setting('account_mail', '0')
        page = self.assertShows(client.request('account.php?op=forgot'), 'Forgot Your Password?', signed_in, [OFF])
        self.assertButton(page, 'petition.php', 'Petition for Help', PETITION)
        self.assertNotIn('<form', main(page))
        self.on()

        # A new password: the form, a refused one, then the change (which signs the account out, tested on its own).
        reset = self.account('PageReset' + tag)
        client = browser('PageReset' + tag)
        self.open(client, self.token(reset, 'recover', 'pagereset' + tag.lower() + '@example.org'), 'reset')
        page = self.assertShows(client.request('account.php?op=reset'), 'Choose a New Password', signed_in,
                                ['For PageReset' + tag + '. It signs you out everywhere else.', 'At least 12 characters. A short sentence works.'])
        self.assertIn('<strong>PageReset' + tag + '</strong>', page)
        self.assertIn('<label for="rz-reset-pass1">New password</label><input type="password" name="pass1" id="rz-reset-pass1" '
                      'autocomplete="new-password" required aria-describedby="rz-reset-pass1-note">', page)
        self.assertIn('<label for="rz-reset-pass2">The same again</label><input type="password" name="pass2" id="rz-reset-pass2" '
                      'autocomplete="new-password" required>', page)
        self.assertForm(page, 'account.php?op=reset', 'Save the New Password')
        self.assertNotIn('role="alert"', page)
        answer = client.request('account.php?op=reset', {'csrf_token': CSRF.search(page).group(1), 'pass1': NEW, 'pass2': NEW + ' not'})
        page = self.assertShows(answer, 'Choose a New Password', signed_in, [MARKED, DIFFERS])
        self.assertIn('<div class="rz-refused" role="alert">' + escaped(MARKED) + '</div>', page)
        answer = client.request('account.php?op=reset', {'csrf_token': CSRF.search(page).group(1), 'pass1': NEW, 'pass2': NEW})
        page = self.assertShows(answer, 'Password Changed', False, [CHANGED])
        self.assertButton(page, 'home.php', 'Log In')

        # Confirming a sign-up's or Preferences' address, one of them waiting for it.
        for pending in (True, False):
            login = f'PageVerify{tag}{int(pending)}'
            account = self.account(login, emailverified='', emailvalidation='rz-pending' if pending else '')
            address = login.lower() + '@example.org'
            client = browser(login) if not pending else Client(self.port)
            signed = signed_in and not pending
            self.open(client, self.token(account, 'verify', address), 'confirm')
            page = self.assertShows(client.request('account.php?op=confirm'), 'Confirm Your Email Address', signed,
                                    [f'Confirm {address} as the address of {login}? Nothing changes until you press Confirm.'])
            self.assertIn(f'<strong>{address}</strong> as the address of <strong>{login}</strong>?', page)
            self.assertForm(page, 'account.php?op=confirm', 'Confirm')
            answer = client.request('account.php?op=confirm', {'csrf_token': CSRF.search(page).group(1)})
            words = f'{address} belongs to {login} now. If you ever lose your password, a link goes there.'
            page = self.assertShows(answer, 'Address Confirmed', signed, [words + (' You can log in now.' if pending else '')])
            self.assertEqual(pending, 'You can log in now.' in said(page))
            self.assertButton(page, *(done if signed else ('home.php', 'Log In')))

        # A change of address, with a notice to the old one and without one to send.
        for verified in (True, False):
            login = f'PageChange{tag}{int(verified)}'
            old, new = login.lower() + '@example.org', login.lower() + '-new@example.org'
            account = self.account(login, emailverified=old if verified else '')
            client = browser(login)
            self.open(client, self.change_link(account, old, new), 'confirm')
            page = self.assertShows(client.request('account.php?op=confirm'), 'Confirm Your Email Address', signed_in,
                                    [f'Make {new} the address of {login}? Nothing changes until you press Confirm.'])
            self.assertForm(page, 'account.php?op=confirm', 'Confirm')
            answer = client.request('account.php?op=confirm', {'csrf_token': CSRF.search(page).group(1)})
            page = self.assertShows(answer, 'Address Changed', signed_in, [f'{new} belongs to {login} now. If you ever lose your password, a link goes there.'])
            self.assertEqual(verified, 'A notice is on its way to the old address.' in said(page))
            self.assertButton(page, *done)

        # The test mail, its own sentences: whoever opens the administrator's link.
        self.account('PageMail' + tag)
        client = browser('PageMail' + tag)
        self.open(client, self.mailtest_link(), 'confirm')
        page = self.assertShows(client.request('account.php?op=confirm'), 'Confirm the Test Mail', signed_in,
                                [f'This link came in the test mail sent from the Account mail page to the address of the account {ADMIN}.',
                                 "Confirming it proves that mail from the game arrives and that its links reach the game, and verifies that "
                                 "account's email address. Nothing changes until you press Confirm."])
        self.assertForm(page, 'account.php?op=confirm', 'Confirm')
        answer = client.request('account.php?op=confirm', {'csrf_token': CSRF.search(page).group(1)})
        page = self.assertShows(answer, 'Test Mail Confirmed', signed_in,
                                [f"The test mail reached the inbox of the account {ADMIN}, and its link reached this game. That account's email address is now verified.",
                                 'An administrator can now turn on account mail on the Account mail page.'])
        self.assertButton(page, *done)

    def test_a_visitor_sees_each_page_as_drawn(self):
        self.pages(False)

    def test_a_signed_in_player_sees_each_page_as_drawn(self):
        self.pages(True)

    def test_an_unconfirmed_sign_up_and_what_came_of_sending_the_link_again(self):
        pending = self.account('PagePending', emailverified='', emailvalidation='rz-pending')
        self.account('PagePendingPlayer')
        words = 'PagePending can log in once its email address is confirmed. Open the link in the mail sent when the account was made, and press Confirm on the page it shows.'
        client, status, location = self.sign_in('PagePending', PASSWORD)
        self.assertEqual((303, 'account.php?op=resend'), (status, location))
        page = self.assertShows(client.request('account.php?op=resend'), 'Confirm Your Email Address First', False, [words])
        self.assertIn('<strong>PagePending</strong>', page)
        self.assertForm(page, 'account.php?op=resend', 'Send the Link Again')
        self.assertNotIn('role="', main(page))
        for label, mail, role, sentence in [
                ('sent', 0, '<p class="rz-account-said" role="status">', 'A new link is on its way to the address you signed up with. It works for 24 hours. Check your spam folder too.'),
                ('refused by the transport', 1, '<div class="rz-refused" role="alert">', 'The mail could not be sent. Try again later, or use Petition for Help.'),
                ('limited', 0, '<div class="rz-refused" role="alert">', 'Too many links were sent for this account. Try again later.')]:
            with self.subTest(label):
                self.mail.answer(mail)
                if label == 'limited':
                    self.query('INSERT INTO account_mail_log (date,purpose,acctid,addresskey,requesterkey,result) VALUES '
                               + ','.join(["(NOW(),'verify',?,'','127.0.0.1','sent')"] * 10), [pending] * 10)
                answer = client.request('account.php?op=resend', {'csrf_token': CSRF.search(page).group(1)})
                page = self.assertShows(answer, 'Confirm Your Email Address First', False, [sentence, words])
                self.assertIn(role + escaped(sentence), page)
                self.assertLess(page.index(escaped(sentence)), page.index('can log in once'), 'what came of it stands over the words')
        # A browser that asked for this and then signed in as another player keeps the grant for ten minutes.
        self.mail.answer(0)
        self.query("UPDATE accounts SET allowednavs=?,restorepage='village.php',loggedin=0 WHERE login='PagePendingPlayer'", [VILLAGE_NAV])
        _, _, home = client.request('home.php')
        status, headers, _ = client.request('login.php', {'csrf_token': CSRF.search(home).group(1), 'name': 'PagePendingPlayer', 'password': PASSWORD})
        self.assertEqual((303, 'village.php'), (status, headers['Location']))
        self.assertShows(client.request('account.php?op=resend'), 'Confirm Your Email Address First', True, [words])

    def test_a_link_for_another_account_asks_the_player_to_log_out_first(self):
        target = self.account('PageTarget', emailverified='')
        self.account('PagePlaying')
        client = self.play('PagePlaying')[0]
        for purpose, where in [('recover', 'reset'), ('verify', 'confirm')]:
            with self.subTest(purpose):
                token = self.token(target, purpose, 'pagetarget@example.org')
                self.open(client, token, where)
                page = self.assertShows(client.request('account.php?op=' + where), 'Log Out First', True, [OTHER])
                part = main(page)
                forms = re.findall(r'<form[^>]*action="([^"]*)"[^>]*>(.*?)</form>', part, re.S)
                self.assertEqual(['login.php?op=logout'], [action for action, _ in forms])
                self.assertIn('<input type="submit" class="' + BUTTON + '" value="Log Out">', forms[0][1])
                self.assertIn('<a class="rz-quietlink" href="badnav.php">Keep playing as PagePlaying</a>', part)
                self.assertNotIn('pass1', part)
                self.assertEqual([{'used': None}], self.query('SELECT used FROM account_tokens WHERE tokenid=?', [self.token_id(token)]))
        # Log Out is the Log Out page's own form; then the link from the mail opens as for a visitor.
        csrf = re.search(r'name="csrf_token" value="([a-f0-9]{64})"', forms[0][1]).group(1)
        status, headers, _ = client.request('login.php?op=logout', {'csrf_token': csrf})
        self.assertEqual((303, 'index.php'), (status, headers['Location']))
        self.open(client, token, 'confirm')
        self.assertShows(client.request('account.php?op=confirm'), 'Confirm Your Email Address', False, ['as the address of PageTarget?'])

    def test_every_unusable_link_gets_one_small_page(self):
        self.account('PageExpiredPlayer')
        player = self.play('PageExpiredPlayer')[0]
        for signed_in, client, way in [(False, Client(self.port), ('Home', 'home.php')), (True, player, ('Back to the Game', 'badnav.php'))]:
            with self.subTest(signed_in=signed_in):
                self.query("DELETE FROM account_mail_log WHERE purpose='open'")
                used = self.token(self.admin, 'recover', 'used@example.org')
                self.query('UPDATE account_tokens SET used=NOW() WHERE tokenid=?', [self.token_id(used)])
                gone = self.token(self.admin, 'recover', 'gone@example.org')
                self.query('UPDATE account_tokens SET expires=? WHERE tokenid=?', ['2000-01-01 00:00:00', self.token_id(gone)])
                cases = ['account.php?op=open&t=' + 'A' * 43, 'account.php?op=open&t=abc', 'account.php?op=open&t=' + used,
                         'account.php?op=open&t=' + gone, 'account.php', 'account.php?op=nothing', 'account.php?op=reset',
                         'account.php?op=confirm', 'account.php?op=resend']
                pages = {path: settled(self.assertSmall(client.request(path), 400, EXPIRED, way)) for path in cases}
                self.assertEqual(1, len(set(pages.values())), {path: text(body)[:300] for path, body in pages.items()})

    def test_the_way_back_leads_to_the_page_left_and_adds_nowhere_to_go(self):
        chance = self.query("SELECT value FROM settings WHERE setting='forestchance'")
        try:
            self.setting('forestchance', '0')
            for state in ('in a forest fight', 'dead'):
                with self.subTest(state):
                    self.way_back(state)
        finally:
            self.setting('forestchance', chance[0]['value'] if chance else None)

    def way_back(self, state):
        login = 'PageFighter' if state == 'in a forest fight' else 'PageShade'
        acctid = self.account(login, emailverified='')
        address = login.lower() + '@example.org'
        client, village = self.play(login)
        if state == 'dead':
            self.query('UPDATE accounts SET alive=0,hitpoints=0,allowednavs=? WHERE acctid=?', ['a:1:{s:10:"shades.php";b:1;}', acctid])
            status, _, left = client.request('shades.php')
        else:
            status, _, forest = client.request(self.link(village, 'forest.php'))
            self.assertEqual(200, status, text(forest)[:800])
            status, _, left = client.request(self.link(forest, 'forest.php?op=search'))
            if 'action="forest.php?op=search' in left:
                action = html.unescape(re.search(r'action="(forest\.php\?op=search[^"]*)"', left).group(1))
                hidden = dict(re.findall(r'<input type="hidden" name="([a-z_]+)" value="([^"]*)"', left))
                status, _, left = client.request(action, hidden)
            self.assertNotEqual('', self.query('SELECT badguy FROM accounts WHERE acctid=?', [acctid])[0]['badguy'], text(left)[:800])
        self.assertEqual(200, status, text(left)[:800])
        before = self.row(acctid)
        kept = self.query('SELECT output FROM accounts_output WHERE acctid=?', [acctid])[0]['output']
        self.assertIn('<main', kept)

        # Every page of account.php this player can reach: a form, what came of it, each kind of link, a form too old.
        answers = [client.request('account.php?op=forgot')]
        csrf = CSRF.search(answers[0][2]).group(1)
        answers.append(client.request('account.php?op=forgot', {'csrf_token': csrf, 'who': 'Nobody by that name'}))
        answers += [client.request(path) for path in ('account.php', 'account.php?op=reset', 'account.php?op=confirm', 'account.php?op=resend',
                                                      'account.php?op=open&t=' + 'A' * 43)]
        answers.append(client.request('account.php?op=forgot', {'csrf_token': '0' * 64, 'who': login}))
        self.open(client, self.token(self.admin, 'recover', 'someone@example.org'), 'reset')
        answers.append(client.request('account.php?op=reset'))
        self.open(client, self.token(acctid, 'recover', address), 'reset')
        answers.append(client.request('account.php?op=reset'))
        csrf = CSRF.search(answers[-1][2]).group(1)
        answers.append(client.request('account.php?op=reset', {'csrf_token': csrf, 'pass1': 'short', 'pass2': 'short'}))
        self.open(client, self.token(acctid, 'verify', address), 'confirm')
        answers.append(client.request('account.php?op=confirm'))
        answers.append(client.request('account.php?op=confirm', {'csrf_token': CSRF.search(answers[-1][2]).group(1)}))
        self.open(client, self.change_link(acctid, address, login.lower() + '-new@example.org'), 'confirm')
        answers.append(client.request('account.php?op=confirm'))
        answers.append(client.request('account.php?op=confirm', {'csrf_token': CSRF.search(answers[-1][2]).group(1)}))
        self.open(client, self.mailtest_link(), 'confirm')
        answers.append(client.request('account.php?op=confirm'))
        answers.append(client.request('account.php?op=confirm', {'csrf_token': CSRF.search(answers[-1][2]).group(1)}))
        self.assertEqual({200, 400, 403}, {answer[0] for answer in answers})

        self.assertEqual(before, self.row(acctid), 'the links the player may follow and the return page are as they were')
        self.assertEqual(kept, self.query('SELECT output FROM accounts_output WHERE acctid=?', [acctid])[0]['output'])
        # The village is refused: the game sends the player back to their page.
        status, headers, _ = client.request('village.php')
        self.assertEqual((302, 'badnav.php'), (status, headers['Location']))
        status, _, back = client.request('badnav.php')
        self.assertEqual(200, status, text(back)[:800])
        self.assertEqual(self.story(left), self.story(back), 'Back to the Game shows the page the player left')
        self.assertEqual(before, self.row(acctid))

    def story(self, body):
        """The title and the story of a game page, and the links its menu offers, less what each press makes anew."""
        page = main(body)
        content = page[page.index('class="rz-card rz-content"'):]
        content = re.sub(r'(name="(?:csrf|action)_token" value=")[a-f0-9]+', r'\1T', settled(content))
        return (re.search(r'<h1 class="rz-title">.*?</h1>', page).group(0), content,
                sorted(re.findall(r'<a href="([^"]*)"[^>]*class="rz-navitem', settled(body))))

    def test_a_new_password_is_refused_field_by_field(self):
        marks = [('11 bytes', 'Elevenbytes', 'Elevenbytes', {'pass1': SHORT}),
                 ('73 bytes', 'L' * 73, 'L' * 73, {'pass1': LONG}),
                 ('two that differ', 'Two that differ one', 'Two that differ two', {'pass2': DIFFERS}),
                 ('11 bytes and another', 'Elevenbytes', 'Not the same!', {'pass1': SHORT, 'pass2': DIFFERS})]
        account = self.account('PageRefused')
        client = Client(self.port)
        self.open(client, self.token(account, 'recover', 'pagerefused@example.org'), 'reset')
        _, _, page = client.request('account.php?op=reset')
        before = self.query('SELECT password,authversion FROM accounts WHERE acctid=?', [account])
        for label, one, two, problems in marks:
            with self.subTest(label):
                answer = client.request('account.php?op=reset', {'csrf_token': CSRF.search(page).group(1), 'pass1': one, 'pass2': two})
                page = self.assertShows(answer, 'Choose a New Password', False, [MARKED])
                self.assertEqual(1, page.count('role="alert"'))
                for field, identifier in [('pass1', 'rz-reset-pass1'), ('pass2', 'rz-reset-pass2')]:
                    tag = re.search(r'<input type="password" name="' + field + r'"[^>]*>', page).group(0)
                    self.assertNotIn('value=', tag)
                    if field in problems:
                        self.assertIn('aria-invalid="true" aria-describedby="' + identifier + '-note"', tag)
                        self.assertIn('<div class="rz-field rz-bad"><label for="' + identifier + '">', page)
                        self.assertIn('<p class="rz-why" id="' + identifier + '-note">' + escaped(problems[field]) + '</p>', page)
                    else:
                        self.assertNotIn('aria-invalid', tag)
                self.assertEqual(len(problems), page.count('class="rz-why"'))
                self.assertNotIn(one, page)
                self.assertNotIn(two, page)
                self.assertEqual(before, self.query('SELECT password,authversion FROM accounts WHERE acctid=?', [account]))
        passwords = [entry for case in marks for entry in case[1:3]]
        # 12 and 72 bytes are taken.
        for label, password in [('12 bytes', 'Twelve bytes'), ('72 bytes', 'S' * 72)]:
            with self.subTest(label):
                account = self.account('PageTaken' + label.split()[0])
                client = Client(self.port)
                self.open(client, self.token(account, 'recover', 'pagetaken' + label.split()[0] + '@example.org'), 'reset')
                _, _, page = client.request('account.php?op=reset')
                answer = client.request('account.php?op=reset', {'csrf_token': CSRF.search(page).group(1), 'pass1': password, 'pass2': password})
                page = self.assertShows(answer, 'Password Changed', False, [CHANGED])
                self.assertNotIn(password, page)
                passwords.append(password)
        self.assertEqual({}, self.query_search(passwords))
        log = self.error_log.read_text(errors='replace')
        self.assertEqual('', log.strip())
        for password in passwords:
            self.assertNotIn(password, log)

    def test_markup_is_text(self):
        login = 'PageMarkup'
        account = self.account(login, emailverified='')
        address = '<b>"x"</b>@example.org'
        self.query('UPDATE accounts SET emailaddress=? WHERE acctid=?', [address, account])
        client = Client(self.port)
        self.open(client, self.token(account, 'verify', address), 'confirm')
        _, _, page = client.request('account.php?op=confirm')
        self.assertNotIn('<b>', page)
        self.assertIn('<strong>&lt;b&gt;&quot;x&quot;&lt;/b&gt;@example.org</strong>', page)
        who = '<script>alert(1)</script> & "quoted"'
        visitor = Client(self.port)
        _, _, form = visitor.request('account.php?op=forgot')
        answer = visitor.request('account.php?op=forgot', {'csrf_token': CSRF.search(form).group(1), 'who': who})
        page = self.assertShows(answer, 'Check Your Mail', False, [ANSWER])
        for piece in ['<script>alert', 'alert(1)', 'quoted']:
            self.assertNotIn(piece, page)

    def test_after_the_password_is_changed_nobody_is_signed_in(self):
        account = self.account('PageSignedOut')
        client = self.play('PageSignedOut')[0]
        self.open(client, self.token(account, 'recover', 'pagesignedout@example.org'), 'reset')
        _, _, page = client.request('account.php?op=reset')
        answer = client.request('account.php?op=reset', {'csrf_token': CSRF.search(page).group(1), 'pass1': NEW, 'pass2': NEW})
        page = self.assertShows(answer, 'Password Changed', False, [CHANGED])
        # Nothing on the page is a signed-in player's.
        for mark in ["href='mail.php'", 'rz-character-inner"><div class="rz-stats', 'rz-phonehead', 'badnav.php']:
            self.assertNotIn(mark, page)
        self.assertEqual('0', self.query('SELECT loggedin FROM accounts WHERE acctid=?', [account])[0]['loggedin'])
        # The same browser is a visitor's: no session to time out.
        self.assertShows(client.request('account.php?op=forgot'), 'Forgot Your Password?', False, [HINT])
        status, _, home = client.request('home.php')
        self.assertEqual(200, status)
        self.assertIn('name="password"', home)

    def test_a_signed_in_players_form_that_is_too_old(self):
        account = self.account('PageOldForm', emailverified='')
        pending = self.account('PageOldPending', emailverified='', emailvalidation='rz-pending')
        client, status, _ = self.sign_in('PageOldPending', PASSWORD)
        self.assertEqual(303, status)
        self.query("UPDATE accounts SET race='Human',specialty='DA',allowednavs=?,restorepage='village.php',laston=NOW(),lasthit=NOW(),lastmotd=NOW() "
                   'WHERE acctid=?', [VILLAGE_NAV, account])
        _, _, home = client.request('home.php')
        status, headers, _ = client.request('login.php', {'csrf_token': CSRF.search(home).group(1), 'name': 'PageOldForm', 'password': PASSWORD})
        self.assertEqual((303, 'village.php'), (status, headers['Location']))
        self.assertEqual(200, client.request('village.php')[0])
        state = lambda: (self.query('SELECT password,authversion,emailaddress,emailverified,emailvalidation,allowednavs,restorepage,laston FROM accounts WHERE acctid IN (?,?) ORDER BY acctid', [account, pending]),  # noqa: E731
                         self.query('SELECT tokenid,opened,used FROM account_tokens ORDER BY tokenid'),
                         self.query('SELECT eventid FROM account_mail_log ORDER BY eventid'), len(self.mail.raw()))
        for op, purpose, token, data in [('forgot', None, None, {'who': 'PageOldForm'}),
                                         ('reset', 'recover', account, {'pass1': NEW, 'pass2': NEW}),
                                         ('confirm', 'verify', account, {}),
                                         ('resend', None, None, {})]:
            with self.subTest(op):
                if purpose:
                    self.open(client, self.token(token, purpose, 'pageoldform@example.org'), op)
                self.assertEqual(200, client.request('account.php?op=' + op)[0])
                before = state()
                answer = client.request('account.php?op=' + op, {**data, 'csrf_token': '0' * 64})
                self.assertEqual(before, state(), 'nothing is done, counted or saved')
                self.assertEqual(['no-store'], answer[1].get_all('Cache-Control'))
                page = self.assertSmall(answer, 403, TOO_OLD, ('Try Again', 'account.php?op=' + op))
                for value in data.values():
                    self.assertNotIn(value, main(page))
                self.assertEqual(200, client.request('account.php?op=' + op)[0], 'Try Again goes to the form')
        # The player is still signed in and the page they left is still theirs.
        status, _, back = client.request('badnav.php')
        self.assertEqual(200, status, text(back)[:800])
        self.assertIn('href="forest.php', back)


if __name__ == '__main__':
    unittest.main()
