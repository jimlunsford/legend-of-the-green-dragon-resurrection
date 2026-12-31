"""What search engines and shared links get, over HTTP (maintenance task 88; docs/history/maintenance/MAINT88-20261228.md).

- A walk from the front address, as a crawler does it, ends: every address once, none with a counter.
- Each page on the list of public pages (lib/public_pages.php) has its whole head, the same at every address that shows it,
  and each kind of page off it says noindex; with the Game address set, missing, not valid, with a sub-folder and with a port.
- An invitation's head, a host's translation, an older template and the safe frame. A signed-in player's page, the staff's and
  a window's are as they were.
- The sitemap against the pages themselves: each address in it is opened, and found to be a page on the list.
- The front address: home at the game's folder and at index.php, in each state of the game, with home's hooks and saved values;
  signing in, a refusal, a time-out and signing out through it; and the redirect for an address a server hands to index.php.

The server, its tree and the fixtures are test_anonymous_sessions_http.py's; a module of this file's stands for a host's.
"""
from contextlib import contextmanager
import html
import json
import os
from pathlib import Path
import re
import tempfile
import unittest
import urllib.parse
import urllib.request
import xml.etree.ElementTree as ET

import test_anonymous_sessions_http as anonymous
from asset_urls import asset_url
from loopback_server import start_php_server
from test_account_mail_http import ATTRIBUTION, COPYRIGHT, INLINE, text
from test_anonymous_sessions_http import Browser, CRAWLER, FORM, INCORRECT, Links, PASSWORD, ROOT, SESSION
from test_operator_pages import CSP, ICON_LINKS

GAME = 'Legend of the Green Dragon: Resurrection'
BASE = 'https://game.example.org/'
PICTURE = 'assets/brand/social-preview.png'
ALT = 'The Green Dragon on her hoard.'
FRONT = ('A free fantasy game you play in your browser. Fight in the forest, train under the masters, and get strong enough to slay '
         'the Green Dragon.')
# Each page on the list: its one address, its own title, its description, and other addresses that show it.
PAGES = {
    '': (GAME, FRONT, ['index.php', 'home.php', 'home.php?op=timeout', 'index.php?op=timeout', '?op=timeout', '?r=NobodyAtAll', 'home.php?x=%22%3E%3Cb%3E', '?c=1-120000']),
    'create.php': ('Create a Character', 'Pick a name and a password, and start playing Legend of the Green Dragon: Resurrection, a free fantasy game in your browser.',
                   ['create.php?r=FrontInviter', 'create.php?r=%22%3E', 'create.php?op=', 'create.php?c=1-120000']),
    'news.php': ('Daily News', 'What happened in the realm today: who beat their master, who fell in the forest, and who slew the Green Dragon.',
                 ['news.php?offset=0', 'news.php?offset=-3', 'news.php?offset=x', 'news.php?page=1', 'news.php?offset=0&page=0', 'news.php?c=1-120000']),
    'list.php': ('List Warriors', 'The warriors of the realm: who is playing right now, their level, their race and where they are.', ['list.php?op=', 'list.php?x=1', 'list.php?c=1-120000']),
    'about.php': ('About Resurrection', "What Resurrection is, who made it, and the original game in its authors' own words.", ['about.php?op=x', 'about.php?op=', 'about.php?op[]=setup']),
    'about.php?op=setup': ('Its Settings', 'How this game is set: forest fights, game days, fights between players, the bank, the mail and how long things are kept.', ['about.php?op=setup&c=1-120000', 'about.php?c=1&op=setup']),
    'about.php?op=listmodules': ('Its Modules', 'Every module this game runs, with its version and its author.', ['about.php?op=listmodules&x=y']),
    'about.php?op=license': ('License', "The licenses the game is under today, and the 1.1.2 authors' own explanation of theirs.", ['about.php?op=license&x=y']),
    'petition.php?op=faq': ('New Player Help', 'Help for new players: a primer, questions and answers, and the way to ask the staff.', ['petition.php?op=faq&x=y']),
    'petition.php?op=primer': ('New Player Primer', 'Your first day in the game: the village square, the forest, your master, dying and coming back.', ['petition.php?x=y&op=primer']),
    'petition.php?op=faq1': ('How the Game Works', 'Questions and answers about playing: the Green Dragon, levels, turns, new days, emotes and colors in your name.', ['petition.php?op=faq1&x=y']),
    'petition.php?op=faq3': ('Technical Questions', 'Answers about cookies, errors, and being attacked while you were away.', ['petition.php?op=faq3&x=y']),
}
# A message of PHP's on a page; "Technical Questions" quotes two of 1.1.2's own.
ERROR = re.compile(anonymous.ERROR.pattern.replace('warning:', 'warning:(?! mysql_)'))
NOINDEX = '<meta name="robots" content="noindex">\n'
PROBE = 'rzfrontprobe'
# A host's module on home's hooks: a line of its own on the page, and what each hook found.
MODULE = r"""<?php
function rzfrontprobe_getmoduleinfo(){ return ['name'=>'Front probe','version'=>'1.0','author'=>'Test','category'=>'Test','download'=>'']; }
function rzfrontprobe_dohook($hook, $args){
	global $SCRIPT_NAME, $REQUEST_URI;
	file_put_contents(dirname(__DIR__) . '/probe/called', json_encode([$hook, $args['script'] ?? null, $SCRIPT_NAME, $REQUEST_URI, basename($_SERVER['SCRIPT_NAME']), $_GET]) . "\n", FILE_APPEND);
	if ($hook === 'index') { addnav('Fixture Place', 'list.php?x=1'); output('`3The host\'s line on home.`0'); }
	return $args;
}
"""
HOOKS = ('everyheader', 'header-home', 'index', 'footer-home', 'everyfooter')
ASIDE = ('news', 'motd')
TABLES = ('settings', 'accounts', 'accounts_output', 'petitions', 'faillog', 'news', 'gamelog', 'debuglog', 'referers', 'untranslated')


def esc(value):
    """As the game writes a value into the head."""
    return html.escape(value).replace('&#x27;', '&#039;').replace('{', '&#123;').replace('}', '&#125;')


def head(body):
    return body[body.index('<head>\n') + 7:body.index('</head>')]


def listed(page, base=BASE, title=None, own=None, address=None, game=GAME, description=None):
    """What a page on the list has after the icons' links: its lines, whole and in order."""
    own = PAGES[page][0] if own is None else own
    description = esc(PAGES[page][1] if description is None else description)
    lines = [f'<meta name="description" content="{description}">']
    if base:
        lines += [f'<link rel="canonical" href="{base}{page}">']
    lines += ['<meta property="og:type" content="website">', f'<meta property="og:site_name" content="{esc(game)}">', f'<meta property="og:title" content="{esc(own)}">',
              f'<meta property="og:description" content="{description}">']
    if base:
        lines += [f'<meta property="og:url" content="{base}{page if address is None else address}">', f'<meta property="og:image" content="{base}{asset_url(PICTURE)}">',
                  '<meta property="og:image:width" content="1280">', '<meta property="og:image:height" content="640">', f'<meta property="og:image:alt" content="{ALT}">']
    return ''.join(line + '\n' for line in lines + ['<meta name="twitter:card" content="summary_large_image">'])


# The stylesheets of a game that is down (maintenance task 79).
DOWN = ('assets/ui/resurrection.css', 'assets/ui/setup.css')


class PublicPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'batch', 'query', 'account', 'restore_settings', 'files', 'local', 'follow', 'form', 'link', 'cookies_set', 'sign_in', 'assertSignedIn', 'village',
                  'sign_out', 'assertNoSessionCookie'):
        locals()[_name] = anonymous.AnonymousSessionsHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        anonymous.AnonymousSessionsHttpTests.__dict__['setUpClass'].__func__(cls)
        # The module's own folder of links, so that this file writes nothing into the game's.
        (cls.tree / 'modules').unlink()
        (cls.tree / 'modules').mkdir()
        for entry in (ROOT / 'modules').iterdir():
            os.symlink(entry, cls.tree / 'modules' / entry.name)
        (cls.tree / 'modules' / (PROBE + '.php')).write_text(MODULE)
        cls.probe = cls.tree / 'probe'
        cls.probe.mkdir()
        cls.probe.chmod(0o777)
        cls.kept = {row['setting']: row['value'] for row in cls.query('SELECT setting,value FROM settings')}
        cls.kept_modules = cls.query('SELECT modulename,active FROM modules')
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,0,?)', [PROBE, '1.0'])
        for hook in HOOKS:
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [PROBE, hook, PROBE + '_dohook'])

    @classmethod
    def tearDownClass(cls):
        try:
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [PROBE])
            cls.query('DELETE FROM modules WHERE modulename=?', [PROBE])
        finally:
            anonymous.AnonymousSessionsHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        anonymous.AnonymousSessionsHttpTests.setUp(self)
        # The news and the messages other tests left are set aside: what a page shows, and so which it is, depends on them.
        for table in ASIDE:
            self.batch([(f'DROP TABLE IF EXISTS front_fixture_{table}', []), (f'CREATE TABLE front_fixture_{table} AS SELECT * FROM {table}', []), (f'DELETE FROM {table}', [])])

    def tearDown(self):
        self.query("DELETE FROM translations WHERE author='FrontFixture'")
        self.query('UPDATE modules SET active=0 WHERE modulename=?', [PROBE])
        for row in self.kept_modules:
            self.query('UPDATE modules SET active=? WHERE modulename=?', [row['active'], row['modulename']])
        now = {row['setting']: row['value'] for row in self.query('SELECT setting,value FROM settings')}
        for name in now.keys() | self.kept.keys():
            if now.get(name) != self.kept.get(name):
                self.settings({name: self.kept.get(name)})
        for table in ASIDE:
            self.batch([(f'DELETE FROM {table}', []), (f'INSERT INTO {table} SELECT * FROM front_fixture_{table}', []), (f'DROP TABLE front_fixture_{table}', [])])
        anonymous.AnonymousSessionsHttpTests.tearDown(self)

    def settings(self, values):
        anonymous.AnonymousSessionsHttpTests.settings(self, values)

    # What a page is -------------------------------------------------------------------------------------------------

    def get(self, address, status=200, browser=None):
        """A page as a visitor who keeps no cookies gets it: whole, with no script but the game's files, no message, no session."""
        crawler = browser or Browser(self.port, keep=False, agent=CRAWLER)
        found, headers, body = crawler.request(address)
        self.assertEqual(status, found, f'{address}: {text(body)[:800]}')
        self.assertEqual(CSP, headers['Content-Security-Policy'], address)
        self.assertNotRegex(body, ERROR, address)
        self.assertIsNone(INLINE.search(body), address)
        self.assertEqual((1, 1), (body.count(COPYRIGHT), body.count(ATTRIBUTION)), address)
        self.assertNoSessionCookie(crawler, address)
        self.assertEqual([], self.files(), address)
        return body

    def assertHead(self, body, title, lines, label, styles=('assets/ui/resurrection.css',)):
        """The whole head: the title, the stylesheets, the icons, `lines`, the scripts, and nothing else."""
        expected = ('<meta name="viewport" content="width=device-width, initial-scale=1">\n<title>' + title + '</title>\n'
                    + ''.join(f'<link rel="stylesheet" href="{asset_url(style)}">\n' for style in styles)
                    + ''.join(ICON_LINKS) + ('\n' + lines if lines else '') + f'<script src="{asset_url("assets/ui/behaviors.js")}" defer></script>')
        found = head(body)
        self.assertEqual(expected, found[:len(expected)], label)
        # The key map, data of the page's own links (assets/ui/keys.js).
        self.assertRegex(found[len(expected):], r'''\A(?:<script src="assets/ui/keys\.js\?v=[0-9a-f]{12}" defer data-rz-keys='[^']*'></script>)?\n\Z''', label)

    def title(self, own, game=GAME):
        return esc(game if own == game else own + ' | ' + game)

    def bare(self, body):
        """A page without its form token and its clocks."""
        body = anonymous.CSRF.sub('', body)
        body = re.sub(r'<span class="rz-newday">[^<]*</span>', '', body)
        return re.sub(r'<div><b>[^<]*</b><span>(Village time|Until next day)</span>', r'\1', body)

    def rows(self):
        return self.batch([('SELECT * FROM ' + table, []) for table in TABLES])

    def news(self, lines, days=0):
        """`lines` lines of news, `days` days ago; removed in tearDown()."""
        self.batch([("INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES ('A synthetic line.',DATE_SUB(CURDATE(),INTERVAL ? DAY),0,'','news')", [days])] * lines)

    @contextmanager
    def served(self, files=None, config=None, folder=''):
        """The game on a server of its own: `files` {name: text or None} in place of the tree's (None leaves one out), `config` in place
        of its configuration file, in `folder` of the server's root. self.port is that server's meanwhile."""
        files = dict(files or {})
        if config is not None:
            files['dbconnect.php'] = config
        with tempfile.TemporaryDirectory(prefix='resurrection-public-pages-') as work:
            root = Path(work) / 'root'
            tree = root / folder if folder else root
            tree.mkdir(parents=True)
            for entry in self.tree.iterdir():
                if entry.name not in {name.split('/')[0] for name in files}:
                    os.symlink(entry, tree / entry.name)
            for name, content in files.items():
                if content is not None:
                    (tree / name).parent.mkdir(exist_ok=True)
                    (tree / name).write_text(content)
            arguments = [self.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(self.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(self.sessions), '-d', 'session.gc_probability=0', *self.mail.args()]
            environment = {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}
            server, port = start_php_server(arguments, root, tree, environment, Path(work) / 'server.out')
            kept, self.port = self.port, port
            try:
                yield
            finally:
                self.port = kept
                server.terminate()
                server.wait(timeout=10)

    def forgive(self, pattern):
        """The error log's lines this test expects: each fits `pattern`, and there is one at least."""
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            lines = [line for line in log.read().splitlines() if line.strip()]
        self.assertTrue(lines)
        for line in lines:
            self.assertRegex(line, pattern)
        self.log_start = self.error_log.stat().st_size

    # The walk and the list --------------------------------------------------------------------------------------------

    def test_a_walk_from_the_front_ends_with_every_address_once_and_none_with_a_counter(self):
        """At 4a0a39c every link of the menu and the way out carried the second it was made in, so that a walk that took its
        time found new addresses for as long as it went on."""
        self.settings({'serverurl': f'http://127.0.0.1:{self.port}/', 'allowcreation': '1'})
        self.query('UPDATE modules SET active=(modulename IN (?,?))', ['cities', PROBE])
        self.news(51)
        self.news(1, 2)
        self.account('FrontWalker', loggedin=1)
        origin = f'http://127.0.0.1:{self.port}/'
        crawler = Browser(self.port, keep=False, agent=CRAWLER)
        order, pages, queue = [''], {}, ['']
        while queue:
            address = queue.pop(0)
            status, headers, body = crawler.request(address)
            self.assertEqual(200, status, address)
            self.assertNotRegex(body, ERROR, address)
            pages[address] = body
            links = Links()
            links.feed(body)
            for link in links.found:
                target = urllib.parse.urldefrag(urllib.parse.urljoin(origin + address, link))[0]
                if not target.startswith(origin) or re.search(r'\.(?:css|js|svg|png|webp|ico|txt|gif)(?:\?|\Z)', target):
                    continue
                self.assertNotRegex(target, r'[?&]c=', f'{address} leads to {target}')
                if target[len(origin):] not in order:
                    order.append(target[len(origin):])
                    queue.append(target[len(origin):])
            self.assertLess(len(order), 60, 'the walk does not end')
        self.assertEqual({'', 'index.php', 'home.php', 'create.php', 'list.php', 'list.php?x=1', 'list.php?page=1', 'news.php', 'news.php?offset=0', 'news.php?offset=0&page=1',
                          'news.php?offset=0&page=2', 'news.php?offset=1', 'news.php?offset=2', 'about.php', 'about.php?op=setup', 'about.php?op=listmodules', 'about.php?op=license',
                          'motd.php', 'motd.php?refresh=1', 'petition.php', 'petition.php?op=faq', 'petition.php?op=primer', 'petition.php?op=faq1', 'petition.php?op=faq2',
                          'petition.php?op=faq3', 'runmodule.php?module=cities&op=faq'}, set(order))
        # Each page says one address, or noindex; the addresses they say are the list.
        said = {}
        for address, body in pages.items():
            canonical = re.findall(r'<link rel="canonical" href="([^"]*)">', body)
            self.assertEqual(1, len(canonical) + body.count(NOINDEX), address)
            for one in canonical:
                said.setdefault(html.unescape(one)[len(origin):], []).append(address)
        self.assertEqual(set(PAGES), set(said))
        self.assertEqual(['', 'home.php', 'index.php'], sorted(said['']))
        self.assertEqual(['news.php', 'news.php?offset=0', 'news.php?offset=0&page=1'], sorted(said['news.php']))
        # The key map's addresses, which keys.js opens, have no counter either.
        for address, body in pages.items():
            self.assertNotRegex(body, r'[?&;]c=[0-9]', address)

    def test_each_page_on_the_list_has_its_whole_head_at_every_address_that_shows_it(self):
        self.settings({'serverurl': BASE, 'allowcreation': '1'})
        self.account('FrontInviter')
        before = self.rows()
        for page, (own, _, others) in PAGES.items():
            for address in [page, *others]:
                with self.subTest(address=address):
                    self.assertHead(self.get(address), self.title(own), listed(page), address)
        # The cookie's message and the counts aside, reading them all wrote nothing.
        after = self.rows()
        for table, was, now in zip(TABLES, before, after):
            if table == 'settings':
                was, now = ([row for row in rows if not row['setting'].startswith('OnlineCount')] for rows in (was, now))
            self.assertEqual(was, now, table)

    def test_each_kind_of_page_off_the_list_says_noindex_and_nothing_else(self):
        self.settings({'serverurl': BASE, 'allowcreation': '1'})
        self.query("UPDATE modules SET active=1 WHERE modulename='cities'")
        self.news(51)
        self.news(1, 2)
        for address, status, own in [
                ('news.php?offset=1', 200, 'Daily News'), ('news.php?offset=99', 200, 'Daily News'), ('news.php?page=2', 200, 'Daily News'), ('news.php?offset=0&page=9', 200, 'Daily News'),
                ('list.php?page=1', 200, 'List Warriors'), ('list.php?page=0', 200, 'List Warriors'), ('list.php?op=clan', 200, 'List Warriors'), ('list.php?op=search', 200, 'List Warriors'),
                ('petition.php', 200, 'Ask for Help'), ('petition.php?op=x', 200, 'Ask for Help'), ('petition.php?op=faq2', 200, 'How the Game Works, with Spoilers'),
                ('petition.php?problem=%22%3E%3Cb%3E', 200, 'Ask for Help'), ('motd.php', 200, 'Message of the Day'), ('runmodule.php?module=cities&op=faq', 200, 'Travel and the Other Villages'),
                ('create.php?op=x', 400, 'Not Now'), ('create.php?op=val', 410, 'Not Now'), ('login.php?op=logout', 200, None), ('mail.php', 403, None),
                ('account.php', 400, None), ('account.php?op=reset', 400, None),
                # More path after a page's name is no address of a page's: the first shows the Message of the Day.
                ('motd.php/home.php', 200, 'Message of the Day'), ('home.php/more', 200, GAME)]:
            with self.subTest(address=address):
                body = self.get(address, status)
                if own is None:
                    own = html.unescape(re.search(r'<h1 class="rz-title">(.*?)</h1>', body)[1])
                self.assertHead(body, self.title(own), NOINDEX, address)
        # A form that is refused, a sign-up that is refused.
        browser = Browser(self.port)
        fields = self.form(browser.request('create.php')[2], 'create.php?op=create')
        for data, status, own in [({**fields, 'name': 'x'}, 400, 'Create a Character'), ({'name': 'x'}, 403, 'Not Now')]:
            found, _, body = browser.request('create.php?op=create', data)
            self.assertEqual(status, found)
            self.assertHead(body, self.title(own), NOINDEX, own)

    def test_the_news_is_todays_by_what_it_shows(self):
        """With no older line stored, a past day is today, which is what the page shows; with none past the first page, a later
        page is the first."""
        self.settings({'serverurl': BASE})
        self.assertEqual([], self.query('SELECT newsid FROM news'))
        for address in ('news.php?offset=3', 'news.php?page=7'):
            self.assertHead(self.get(address), self.title('Daily News'), listed('news.php'), address)

    def test_sign_up_closed_takes_its_page_off_the_list(self):
        for stored, open_ in [('0', False), ('', False), ('1', True), (None, True)]:
            with self.subTest(stored=stored):
                self.settings({'serverurl': BASE, 'allowcreation': stored})
                sitemap = Browser(self.port).request('sitemap.php')[2]
                self.assertEqual(open_, BASE + 'create.php<' in sitemap)
                body = self.get('create.php')
                if open_:
                    self.assertHead(body, self.title('Create a Character'), listed('create.php'), stored)
                else:
                    self.assertHead(body, self.title('Not Now'), NOINDEX, stored)
                self.assertHead(self.get(''), GAME, listed(''), stored)

    # The addresses ----------------------------------------------------------------------------------------------------

    def test_every_address_is_made_from_the_game_address_alone_and_nothing_is_saved(self):
        forged = {'Host': 'wrong.example', 'X-Forwarded-Host': 'wrong.example', 'X-Forwarded-Proto': 'https'}
        for stored, base in [(None, None), ('', None), ('game.example.org', None), ('https://user:secret@example.org/', None), ('https://example.org/?a="><b>', None),
                             ('javascript:alert(1)', None), ('https://example.org/', 'https://example.org/'), ('https://example.org', 'https://example.org/'),
                             ('https://game.example.org:8443/play', 'https://game.example.org:8443/play/'), ('http://[::1]/', 'http://[::1]/')]:
            with self.subTest(stored=stored):
                self.settings({'serverurl': stored})
                self.get('')  # the counts home saves
                before = self.query("SELECT setting,value FROM settings WHERE setting NOT LIKE 'OnlineCount%' ORDER BY setting")
                for page in ('', 'news.php', 'petition.php?op=primer'):
                    self.assertHead(self.get(page), self.title(PAGES[page][0]), listed(page, base), page)
                    request = urllib.request.Request(f'http://127.0.0.1:{self.port}/{page}', headers=forged)
                    with urllib.request.urlopen(request, timeout=30) as response:
                        body = response.read().decode()
                    self.assertHead(body, self.title(PAGES[page][0]), listed(page, base), page)
                    self.assertNotIn('wrong.example', body)
                self.assertHead(self.get('referral.php?r=NobodyAtAll'), self.title('Welcome to Resurrection'), listed('', base, own='Welcome to Resurrection', address='referral.php'), stored)
                self.assertHead(self.get('motd.php'), self.title('Message of the Day'), NOINDEX, stored)
                self.assertEqual(before, self.query("SELECT setting,value FROM settings WHERE setting NOT LIKE 'OnlineCount%' ORDER BY setting"))

    def test_a_game_in_a_sub_folder(self):
        with self.served(folder='game'):
            base = f'http://127.0.0.1:{self.port}/game/'
            self.settings({'serverurl': base})
            for address, page in [('game/', ''), ('game/index.php', ''), ('game/index.php?op=timeout', ''), ('game/home.php', ''), ('game/list.php', 'list.php')]:
                with self.subTest(address=address):
                    self.assertHead(self.get(address), self.title(PAGES[page][0]), listed(page, base), address)
            for address in ('game/nowhere?x=1', 'game/index.php/more?x=1'):
                self.assertEqual((302, '/game/home.php?x=1'), self.redirect(address))
            sitemap = Browser(self.port).request('game/sitemap.php')[2]
            self.assertIn(f'<loc>{base}</loc>', sitemap)

    def test_the_picture_is_there_as_it_was_approved(self):
        status, headers, _ = Browser(self.port).request(asset_url(PICTURE), method='HEAD')
        self.assertEqual((200, 'image/png'), (status, headers.get_content_type()))
        data = (ROOT / PICTURE).read_bytes()
        self.assertEqual((1280, 640), (int.from_bytes(data[16:20]), int.from_bytes(data[20:24])))

    # The invitation ---------------------------------------------------------------------------------------------------

    def test_an_invitation_is_the_fronts_and_names_a_player_only(self):
        self.settings({'serverurl': BASE})
        player, locked = self.account('FrontInviter'), self.account('FrontLocked', locked=1)
        quoted = self.account('FrontQuoted')
        name = '`#Sir "Quote" <b>O\'Dell</b> {nav} & Co`0'
        self.query('UPDATE accounts SET name=? WHERE acctid=?', [name, quoted])
        plain = 'Sir "Quote" <b>O\'Dell</b> {nav} & Co'
        for address, own, says in [('referral.php?r=FrontInviter', 'Farmboy FrontInviter Invites You', 'referral.php?r=FrontInviter'),
                                   # The login that is stored, however it was sent, and nothing else that was.
                                   ('referral.php?r=frontINVITER&x=%22%3E%3Cb%3E', 'Farmboy FrontInviter Invites You', 'referral.php?r=FrontInviter'),
                                   ('referral.php?r=FrontQuoted', plain + ' Invites You', 'referral.php?r=FrontQuoted'),
                                   ('referral.php?r=FrontLocked', 'Welcome to Resurrection', 'referral.php'), ('referral.php?r=NobodyAtAll', 'Welcome to Resurrection', 'referral.php'),
                                   ('referral.php?r=%22%3E%3Cb%3E', 'Welcome to Resurrection', 'referral.php'), ('referral.php?r[]=FrontInviter', 'Welcome to Resurrection', 'referral.php'),
                                   ('referral.php', 'Welcome to Resurrection', 'referral.php')]:
            with self.subTest(address=address):
                body = self.get(address)
                self.assertHead(body, self.title(own), listed('', own=own, address=says), address)
        # Sign-up closed: still the front's.
        self.settings({'allowcreation': '0'})
        self.assertHead(self.get('referral.php?r=FrontInviter'), self.title('Farmboy FrontInviter Invites You'),
                        listed('', own='Farmboy FrontInviter Invites You', address='referral.php?r=FrontInviter'), 'closed')

    # A host's own -----------------------------------------------------------------------------------------------------

    def translate(self, schema, words, theirs):
        self.query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES ('en',?,?,?,'FrontFixture','1')", [schema, words, theirs])

    def test_a_hosts_translation(self):
        self.settings({'serverurl': BASE})
        name, first, news = '`^Drachen & "Helden"`0', 'Ein Spiel im Browser: "kostenlos" & frei.', 'Was heute geschah, {nav} & mehr.'
        self.translate('home', GAME, name)
        self.translate('home', FRONT, first)
        self.translate('news', 'Daily News', 'Tagesblatt')
        self.translate('publicpages', PAGES['news.php'][1], news)
        game = 'Drachen & "Helden"'
        for address in ('', 'index.php', 'home.php'):
            self.assertHead(self.get(address), esc(game), listed('', own=game, game=game, description=first), address)
        self.assertHead(self.get('news.php'), self.title('Tagesblatt', game), listed('news.php', own='Tagesblatt', game=game, description=news), 'news.php')
        self.assertHead(self.get('motd.php'), self.title('Message of the Day', game), NOINDEX, 'motd.php')
        self.assertHead(self.get('referral.php'), self.title('Welcome to Resurrection', game), listed('', own='Welcome to Resurrection', address='referral.php', game=game, description=first), 'referral.php')

    def test_an_older_template_and_the_safe_frame(self):
        self.settings({'serverurl': BASE})
        template = (ROOT / 'templates/resurrection.htm').read_text()
        older = re.sub(r'(?m)^<!--!(?:next|place|fight(?!erportrait)|day|choice|lead|bigbutton|wayout|strip)[a-z]*-->.*\n', '', template)
        self.assertLess(older.count('<!--!'), template.count('<!--!') - 20)
        for label, content, styles in [('older', older, ('assets/ui/resurrection.css',)), ('safe frame', '<!--!header-->not a template', ('assets/ui/safeframe.css', 'assets/ui/resurrection.css'))]:
            with self.subTest(label), self.served({'templates/resurrection.htm': content}):
                for page in ('', 'news.php', 'petition.php?op=faq'):
                    self.assertHead(self.get(page), self.title(PAGES[page][0]), listed(page), f'{label}: {page}', styles)
                self.assertHead(self.get('motd.php'), self.title('Message of the Day'), NOINDEX, label, styles)
        self.forgive('the safe frame is used')

    # Everyone else's --------------------------------------------------------------------------------------------------

    def test_a_players_the_staffs_and_the_windows_heads_are_as_they_were(self):
        self.settings({'serverurl': BASE})
        self.account('FrontPlayer')
        staff = self.account('FrontStaff', superuser=self.staff_flags | 262144)  # and a translator, whose tool opened in a window until maintenance task 82b
        for login, addresses in [('FrontPlayer', {'news.php': 'Daily News', 'list.php': 'List Warriors', 'about.php': 'About Resurrection', 'petition.php?op=primer': 'New Player Primer',
                                                  'motd.php': 'Message of the Day', 'referral.php': 'Invite Friends'}),
                                 ('FrontStaff', {'superuser.php': 'Staff Home', 'configuration.php': 'Settings', 'about.php': 'About Resurrection',
                                                 'translatortool.php?u=home&t=x': 'One Text'})]:
            browser = Browser(self.port)
            hops = self.sign_in(browser, login)
            self.assertEqual(200, hops[-1][1])
            for address, own in addresses.items():
                with self.subTest(login=login, address=address):
                    self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', ['a:1:{s:' + str(len(address)) + ':"' + address + '";b:1;}', self.made[0] if login == 'FrontPlayer' else staff])
                    status, _, body = browser.request(address)
                    self.assertEqual(200, status, text(body)[:500])
                    # A page in the staff shell links the staff's stylesheet too (maintenance task 74), and so does a paper with an editor's form (task 82b); no other does.
                    sheet = f'<link rel="stylesheet" href="{asset_url("assets/ui/staff.css")}">\n'
                    if address.startswith('translatortool.php'):
                        # On a paper it follows the scripts.
                        self.assertEqual(1, head(body).count(sheet))
                        body, sheet = body.replace('\n' + sheet, '', 1), ''
                    self.assertHead(body, own, sheet if address in ('superuser.php', 'configuration.php') else '', address)
                    if address in ('news.php', 'configuration.php'):
                        # The links of a signed-in player's page keep their counter.
                        self.assertRegex(body, r'href="[a-z]+\.php\?c=[0-9]+-[0-9]{6}"')
                        kept = self.query('SELECT allowednavs FROM accounts WHERE login=?', [login])[0]['allowednavs']
                        self.assertRegex(kept, r'"[a-z]+\.php\?c=[0-9]+-[0-9]{6}"')

    # The sitemap ------------------------------------------------------------------------------------------------------

    def test_the_sitemap_lists_the_pages_that_say_they_are_on_the_list(self):
        self.settings({'serverurl': BASE, 'allowcreation': '1'})
        status, headers, body = Browser(self.port).request('sitemap.php')
        self.assertEqual((200, 'application/xml'), (status, headers.get_content_type()))
        found = [loc.text for loc in ET.fromstring(body).iter('{http://www.sitemaps.org/schemas/sitemap/0.9}loc')]
        self.assertEqual([BASE + page for page in PAGES], found)
        for address in found:
            with self.subTest(address=address):
                page = self.get(address[len(BASE):])
                self.assertEqual([address], [html.unescape(one) for one in re.findall(r'<link rel="canonical" href="([^"]*)">', page)])
                self.assertNotIn('noindex', page)

    # The front address ------------------------------------------------------------------------------------------------

    def redirect(self, address, data=None):
        status, headers, _ = Browser(self.port).request(address, data)
        return status, headers['Location']

    def test_the_front_is_home_with_its_hooks_and_what_it_saves(self):
        self.query('UPDATE modules SET active=(modulename=?)', [PROBE])
        # Nobody is online: whoever another test left signed in is signed in again afterwards.
        online = [row['acctid'] for row in self.query('SELECT acctid FROM accounts WHERE loggedin=1')]
        self.query('UPDATE accounts SET loggedin=0')
        self.addCleanup(lambda: [self.query('UPDATE accounts SET loggedin=1 WHERE acctid=?', [acctid]) for acctid in online])
        for query in ('', '?op=timeout', '?r=FrontInviter', '?a[]=1&b=%22%3E%3Cb%3E&op=x'):
            asked = {}
            for address in ('home.php', '', 'index.php'):
                self.settings({'OnlineCount': '7', 'OnlineCountLast': '0', 'homecurtime': None})
                (self.probe / 'called').unlink(missing_ok=True)
                browser = Browser(self.port)
                status, headers, body = browser.request(address + query)
                self.assertEqual(200, status, text(body)[:500])
                self.assertIn("The host's line on home.", text(body))
                self.assertIsNone(headers['Location'])
                sent = sorted((name, value) for name, value in headers.items() if name not in ('Date', 'Host', 'Set-Cookie', 'Connection'))
                cookies = sorted(name for _, name, _ in browser.set)
                called = (self.probe / 'called').read_text()
                saved = {row['setting']: row['value'] for row in self.query("SELECT setting,value FROM settings WHERE setting IN ('OnlineCount','homecurtime')")}
                asked[address] = (self.bare(body), sent, cookies, called, saved)
                self.assertEqual([], self.files())
            self.assertEqual({'OnlineCount': '0', 'homecurtime': '1'}, asked['home.php'][4])
            self.assertEqual(['lgi', FORM], asked['home.php'][2])
            hooks = [json.loads(line) for line in asked['home.php'][3].splitlines()]
            self.assertEqual(sorted(HOOKS), sorted({hook[0] for hook in hooks}))
            self.assertEqual({('home.php', 'home.php' + query, 'home.php')}, {(hook[2], hook[3], hook[4]) for hook in hooks})
            self.assertEqual(asked['home.php'], asked[''], query)
            self.assertEqual(asked['home.php'], asked['index.php'], query)

    def test_any_other_address_a_server_hands_to_index_php_gets_the_redirect(self):
        # PHP's built-in server hands an address it does not know to the root index.php.
        # To the game's folder, whatever stands before or after (maintenance task 89): from index.php/more a relative home.php is index.php/home.php, which is sent on again.
        for address, location in [('nowhere', '/home.php?'), ('nowhere/', '/home.php?'), ('nowhere?op=timeout&x=1', '/home.php?op=timeout&x=1'), ('index.php/more', '/home.php?'),
                                  ('index.php/more/and/more?r=x', '/home.php?r=x'), ('nowhere/index', '/home.php?'), ('home', '/home.php?')]:
            with self.subTest(address=address):
                self.assertEqual((302, location), self.redirect(address))
                self.assertEqual(200, Browser(self.port).request(location[1:])[0])
        # The address itself, written another way, is the front's.
        self.assertEqual(200, Browser(self.port).request('%69ndex.php')[0])

    def states(self):
        """Home at each of its addresses, as (status, page without its token and clocks)."""
        found = {}
        for address in ('home.php', '', 'index.php'):
            status, headers, body = Browser(self.port).request(address)
            self.assertIsNone(headers['Location'], address)
            self.assertNotRegex(body, ERROR, address)
            found[address] = (status, self.bare(body))
        self.assertEqual(found['home.php'], found[''])
        self.assertEqual(found['home.php'], found['index.php'])
        return found['']

    def test_every_state_of_the_game_shows_at_the_front(self):
        self.settings({'serverurl': BASE})
        with self.subTest('not installed'), self.served({'dbconnect.php': None}):
            status, body = self.states()
            self.assertEqual(503, status)
            self.assertHead(body, 'Not Installed Yet', '', 'not installed', DOWN)
        for label, config in [('damaged', '<?php $DB_HOST = ;'), ('empty', '<?php\n')]:
            with self.subTest(label), self.served(config=config):
                status, body = self.states()
                self.assertEqual(503, status)
                self.assertHead(body, 'The Game Is Down', '', label, DOWN)
        self.forgive('configuration file')
        with self.subTest('no database server'), self.served(config=re.sub(r'\$DB_HOST = "[^"]*"', '$DB_HOST = "127.0.0.1:1"', self.config.read_text())):
            status, body = self.states()
            self.assertEqual(503, status)
            self.assertHead(body, 'The Game Is Down', '', 'no database server', DOWN)
        with self.error_log.open(errors='replace'):
            self.log_start = self.error_log.stat().st_size
        with self.subTest('behind'):
            version = self.query("SELECT version FROM modules WHERE modulename='findgold'")[0]['version']
            try:
                self.query("UPDATE modules SET version='0.1' WHERE modulename='findgold'")
                status, body = self.states()
                # An upgrade must not tell a search engine to forget the game: 503 with Retry-After says to come back (maintenance task
                # 79; until then the page was a 200, which it could take for the game).
                self.assertEqual(503, status)
                refresh = '<meta http-equiv="refresh" content="30">\n'
                self.assertEqual(1, body.count(refresh))
                self.assertHead(body.replace(refresh, ''), 'Back Soon', '', 'behind', DOWN)
            finally:
                self.query("UPDATE modules SET version=? WHERE modulename='findgold'", [version])
        with self.subTest('full'):
            self.account('FrontOnline', loggedin=1)
            self.settings({'maxonline': '1', 'OnlineCountLast': '0'})
            status, body = self.states()
            self.assertEqual(200, status)
            self.assertIn('Please wait until some users have logged out.', text(body))
            self.assertHead(body, GAME, listed(''), 'full')

    def test_signing_in_being_refused_timing_out_and_signing_out_through_the_front(self):
        acctid = self.account('FrontSigner')
        for front in ('', 'index.php'):
            with self.subTest(front=front):
                # Refused: the front says so, once.
                browser = Browser(self.port)
                _, _, home = browser.request(front)
                hops = self.follow(browser, 'login.php', {**self.form(home, 'login.php'), 'name': 'FrontSigner', 'password': 'Not the password at all'})
                self.assertEqual([('login.php', 303), ('index.php', 200)], [hop[:2] for hop in hops])
                self.assertIn(INCORRECT, text(hops[-1][3]))
                status, _, home = browser.request(front)
                self.assertNotIn(INCORRECT, text(home))
                # Signed in, from that page's own form.
                hops = self.follow(browser, 'login.php', {**self.form(home, 'login.php'), 'name': 'FrontSigner', 'password': PASSWORD})
                self.assertSignedIn(hops, acctid)
                self.assertEqual([browser.cookies[SESSION]], self.files())
                village = self.village(browser, hops[-1][3])
                # The front, for a signed-in player: the page they left, where home.php sends them.
                for address in (front, front + '?op=timeout', 'home.php'):
                    hops = self.follow(browser, address)
                    self.assertEqual([(address, 302), ('badnav.php', 200)], [hop[:2] for hop in hops])
                    self.assertSignedIn(hops, acctid)
                    self.assertEqual(re.search(r'<h1 class="rz-title">.*?</h1>', village)[0], re.search(r'<h1 class="rz-title">.*?</h1>', hops[-1][3])[0])
                # Signed out.
                _, _, page = browser.request(self.link(hops[-1][3], 'login.php?op=logout'))
                hops = self.follow(browser, 'login.php?op=logout', self.form(page, 'login.php?op=logout'))
                self.assertEqual([('login.php?op=logout', 303), ('index.php', 200)], [hop[:2] for hop in hops])
                self.assertEqual([], self.files())
                self.assertNotIn(SESSION, browser.cookies)
                # Timed out, on the way to a page and at the front itself.
                for address in ('village.php', front):
                    hops = self.sign_in(browser, 'FrontSigner')
                    self.assertSignedIn(hops, acctid)
                    self.query('UPDATE accounts SET laston=DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE acctid=?', [acctid])
                    hops = self.follow(browser, address)
                    self.assertEqual([(address, 303), ('index.php?op=timeout', 200)], [hop[:2] for hop in hops])
                    self.assertIn('Your session has timed out, you must log in again.', text(hops[-1][3]))
                    self.assertEqual({'name', 'password', 'csrf_token'}, set(self.form(hops[-1][3], 'login.php')))
                    self.assertEqual([], self.files())
                self.query('UPDATE accounts SET loggedin=0,laston=NOW() WHERE acctid=?', [acctid])

    def test_look_around_first_keeps_the_invitation_at_the_front(self):
        self.account('FrontInviter')
        browser = Browser(self.port)
        _, _, invitation = browser.request('referral.php?r=FrontInviter')
        self.assertEqual('home.php?r=FrontInviter', self.link(invitation, 'home.php?r='))
        for address in ('home.php?r=FrontInviter', '?r=FrontInviter', 'index.php?r=FrontInviter'):
            _, _, home = browser.request(address)
            links = Links()
            links.feed(home)
            self.assertEqual(['create.php?r=FrontInviter'] * 2, [link for link in links.found if link.startswith('create.php')], address)
        _, _, create = browser.request('create.php?r=FrontInviter')
        fields = {**self.form(create, 'create.php?op=create&r=FrontInviter'), 'name': 'FrontInvited', 'pass1': PASSWORD, 'pass2': PASSWORD, 'email': '', 'sex': '0'}
        self.settings({'requireemail': '0', 'requirevalidemail': '0', 'blockdupeemail': '0'})
        status, headers, body = browser.request('create.php?op=create&r=FrontInviter', fields)
        self.assertEqual((303, 'village.php'), (status, headers['Location']), text(body)[:500])
        row = self.query("SELECT acctid,referer FROM accounts WHERE login='FrontInvited'")[0]
        self.made.append(int(row['acctid']))
        self.assertEqual(self.made[0], int(row['referer']))

    def test_homes_menu_names_the_settings_page_as_the_page_names_itself(self):
        for address in ('', 'home.php'):
            body = self.get(address)
            links = re.findall(r'<a href="([^"]*)"[^>]*class="rz-navitem nav"[^>]*>.*?<span class="rz-navlabel">([^<]*)</span>', body)
            self.assertEqual([('create.php', 'Create a character'), ('list.php', 'List Warriors'), ('news.php', 'Daily News'), ('about.php', 'About Resurrection'),
                              ('about.php?op=setup', 'Its Settings')], links)


if __name__ == '__main__':
    unittest.main()
