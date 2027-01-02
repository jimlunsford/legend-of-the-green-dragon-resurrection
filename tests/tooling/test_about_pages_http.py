"""The About and License pages say what the game is now and who made it, then keep the 1.1.2 authors' text word for
word (maintenance task 22; docs/history/maintenance/MAINT22-20261204.md).

Jim's brief, DO 1 and DO 2, and his decisions of 2026-12-04 (ROADMAP.md, "1.1.0"): the About page (about.php,
lib/about/about_default.php) opens with "About Resurrection", what the game is now, and "Who made Resurrection", in
Jim's words, with jimlunsford.com linked; then a heading, "The original game, in its authors' words", and 1.1.2's text
exactly as it was, with its notes that it may not be modified; then the server's own section (the impressum setting)
and the navigation, as in 1.1.2. The License page (about.php?op=license, lib/about/about_license.php) opens with "The
licenses today" in plain words, with LICENSE.txt, NOTICE and assets/LICENSE linked at the tag this version was cut from
(resurrection_doc_url(), lib/source_link.php), and one line saying it is not legal advice; then "The 1.1.2 authors'
explanation" and MightyE's text exactly as it was.

TESTS 1 and 2: a visitor who is not signed in opens the home page and presses About, then License Info, as the pages
offer them, following every redirect by its Location header. Each page's Resurrection sections come first, their text
exactly as written; the 1.1.2 authors' code is the historical tag's, string for string, and the page shows each of its
strings after the heading, in order. The server runs on a symlinked copy of the tree with its own configuration file,
on the installed test database the shard's install left, with mail going to a capture; the one setting a test changes
(impressum) is put back as it was. Each test fails at 8750686, where the pages were 1.1.2's alone.

Maintenance task 27 (Jim's brief of 2026-12-20, rows D3, D4, B1 and C2): the About page's two sections are Jim's new
text, "About Resurrection" and "Who Made Resurrection", with its links, and every heading of the two pages is in title
case ("The Original Game, in Its Authors' Words", "The Licenses Today", "The 1.1.2 Authors' Explanation"). TESTS 3:
the Module Info page opens with who made the modules, and each module's "Core Distribution" link opens the game's own
modules folder at the running version's tag, or main for a -dev version (1.1.2's DragonPrime downloads page is gone).
TESTS 4: the home page no longer says "Game server running version:"; the footer still shows the version. Each fails at
2d3c16e.

Maintenance task 72 (Jim's decision of 2026-12-22): the page is titled "About Resurrection", so that section has no heading of
its own; the four choices stand in a row at its top and the way out beside its title, where 1.1.2 had a menu; "Its Modules" is a
list under one link to their source, with no table. Three of Jim's texts changed with it: the heading that went, "credited in the
Module Author column", now "credited under its name", and the "Core Distribution" links, now one, "See Their Source". The
authors' code is still the tag's, string for string; test_help_and_about_http.py plays the rest.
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

from php_runtime import supported_php  # noqa: E402
from loopback_server import start_php_server  # noqa: E402
import doc_urls  # noqa: E402
import mail_capture  # noqa: E402
from test_account_mail_http import text  # noqa: E402
from test_anonymous_sessions_http import Browser  # noqa: E402
from test_event_pages_http import wayout  # noqa: E402
import test_staff_home_http as home  # noqa: E402
import test_staff_shell_http as shell  # noqa: E402

MARKER = 'ab22-' + hashlib.sha256(os.urandom(16)).hexdigest()[:10]
TAG = 'historical-source-1.1.2'

# What the game is now, and who made it: Jim's words, word for word (maintenance task 27, his brief of 2026-12-20; task
# 22 wrote the first text, Jim's brief DO 1). Each section's paragraphs, as a reader reads them, and each one's links.
ABOUT_NOW = [
    "Legend of the Green Dragon is a classic browser game, a remake of the BBS door game Legend of the Red Dragon. "
    "Resurrection rebuilds it to run on today's servers, starting from version 1.1.2 by Eric Stevens, JT Traub and the "
    "DragonPrime Development Team.",
    "The game plays the way players remember it: the village, the forest, a set number of fights each new day, and the "
    "Green Dragon at the end of it all. What's changed is underneath. The security is rebuilt and defects are fixed. One "
    "new interface replaces the old skins, with original art for the scenes, creatures and icons. Account mail lets "
    "players recover a lost password and confirm their address. Staff run the game from rebuilt tools.",
    "Its source is public, under the same Creative Commons license as the original. A host can install it from a setup "
    "page or the command line, and upgrade from one release to the next. Every release is tested on three PHP and "
    "database setups before it ships.",
]
ABOUT_NOW_LINKS = [[], [], [('https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection', 'Its source')]]
MAKERS = [
    "Jim Lunsford preserved the 1.1.2 source on GitHub in 2019, and in 2026 he brought the game back. He writes the "
    "requirements and the build plan, directs the work with AI, tests every build on his own server, and decides what "
    "ships.",
    "Jim builds and maintains web applications, browser games, and publishing software, using AI workflows he built for "
    "coding and publishing. Resurrection is a project of his company, Phoenix 2:33 LLC. Its other work includes Free "
    "Country, a free browser game about war and survival, in development; Bonumark Stream, software for running your own "
    "microblog; Only Empowerment, a free learning app with no accounts; and Proof, the WordPress theme that runs "
    "JimLunsford.com.",
    "See the company's work at phoenix233.com. Read Jim's writing at jimlunsford.com.",
]
MAKERS_LINKS = [[], [('https://freecountrygame.com/', 'Free Country'), ('https://bonumark.org/', 'Bonumark Stream'),
                     ('https://onlyempowerment.com/', 'Only Empowerment'), ('https://github.com/jimlunsford/proof', 'Proof')],
                [('https://phoenix233.com', 'phoenix233.com'), ('https://jimlunsford.com', 'jimlunsford.com')]]
# The headings in title case since maintenance task 27.
ABOUT_HEADINGS = ['Who Made Resurrection', "The Original Game, in Its Authors' Words"]
# Its Modules (about.php?op=listmodules), above the list (maintenance task 27): who made the modules, in
# Jim's words, his company and his name linked as in the footer's attribution line.
MODULES_CREDIT = ("Each module is its author's work, credited under its name. For Resurrection, Phoenix 2:33 "
                  "LLC modernized every module that ships with the game. Jim Lunsford directed the work with AI: each "
                  "module was brought up to today's PHP and the game's security rules, then tested on its own and with all "
                  "the others active.")
MODULES_CREDIT_LINKS = [('https://phoenix233.com', 'Phoenix 2:33 LLC'), ('https://jimlunsford.com', 'Jim Lunsford')]
# Each link opens in a new tab, as the pages' links did.
NEW_TAB = " target='_blank' rel='noopener noreferrer'"

# DO 2: the licenses today, in plain words, each line within the licenses (LICENSE.txt's public hosting sentence quoted).
LICENSE_LINES = [
    "The game's code and text are under the Creative Commons Attribution-NonCommercial-ShareAlike 2.0 license, with the "
    "authors' terms in LICENSE.txt: no commercial use, changes shared under the same license, and the copyright notices and "
    "the authors' credit kept intact. The game shows them on every page.",
    "Resurrection's changes and additions are Copyright (c) 2026 Jim Lunsford, under the same license.",
    "The original art (the scenes, portraits, icons and the game's icon) is under the Creative Commons Attribution-ShareAlike "
    "4.0 license, credited \"Art: Copyright (c) 2026 Jim Lunsford, CC BY-SA 4.0\".",
    "The fonts are under the SIL Open Font License 1.1.",
    "LICENSE.txt says that a server which lets people \"outside of a normal circle of family and its social acquaintances\" "
    "play the game must make any and all changes made to the game available on request, arrange a special license with the "
    "authors, or remove the code. The View PHP Source link at the foot of every page opens the address this server gives "
    "for its source (Source code address, in Settings, under Server and Mail).",
]
LICENSE_HEADINGS = ['The Licenses Today', "The 1.1.2 Authors' Explanation"]
LICENSE_FILES = ['LICENSE.txt', 'NOTICE', 'assets/LICENSE']
OUTPUT = re.compile(r'(?<![_a-z])output\("((?:[^"\\]|\\.)*)"')


def at_tag(path):
    return subprocess.run(['git', 'show', f'{TAG}:{path}'], cwd=ROOT, capture_output=True, text=True, check=True).stdout


def shown(literal):
    """What the page shows of one of 1.1.2's output() strings, every space left out: the PHP escapes read, the color and
    layout codes (`@, `n and the like) and the HTML tags dropped, the entities read."""
    value = re.sub(r'\\(.)', r'\1', literal)
    assert '$' not in value, value
    value = re.sub(r'`.', '', value)
    value = re.sub(r'<[^>]+>', '', value)
    return re.sub(r'\s+', '', html.unescape(value))


def literals(code):
    """The first argument of each output() call in `code`, in order; a line commented out (1.1.2 left one) shows nothing."""
    return OUTPUT.findall(re.sub(r'(?m)^[ \t]*//.*$', '', code))


def plain(fragment):
    """A fragment of the page as a reader reads it: its tags dropped (a link's text read in its sentence), its entities
    read, its spaces collapsed."""
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', '', fragment))).strip()


def headings(content):
    return [plain(found) for found in re.findall(r'<h2[^>]*>(.*?)</h2>', content, re.S)]


class AboutPagesHttpTests(unittest.TestCase):
    php_eval = home.StaffHomeHttpTests.__dict__['php_eval']
    query = home.StaffHomeHttpTests.__dict__['query']
    local, follow, press, setting = home.StaffHomeHttpTests.local, home.StaffHomeHttpTests.follow, home.StaffHomeHttpTests.press, \
        home.StaffHomeHttpTests.setting

    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-about-pages-')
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
            cls.impressum = [row['value'] for row in cls.query("SELECT value FROM settings WHERE setting='impressum'")]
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
            if cls.db is not None and cls.db.poll() is None and hasattr(cls, 'impressum'):
                cls.query("DELETE FROM settings WHERE setting='impressum'")
                for value in cls.impressum:
                    cls.query("INSERT INTO settings (setting,value) VALUES ('impressum',?)", [value])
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

    def setUp(self):
        self.log_start = self.error_log.stat().st_size

    def tearDown(self):
        self.query("DELETE FROM settings WHERE setting='impressum'")
        for value in self.impressum:
            self.query("INSERT INTO settings (setting,value) VALUES ('impressum',?)", [value])
        with self.error_log.open(errors='replace') as log:
            log.seek(self.log_start)
            self.assertEqual([], [line for line in log.read().splitlines() if line.strip()])

    def visit(self, *chain):
        """A visitor who is not signed in opens the home page and presses each link of `chain` in turn: the last page's
        main content."""
        browser = Browser(self.port)
        hops = self.follow(browser, 'home.php')
        self.assertEqual(200, hops[-1][1])
        page = hops[-1][3]
        for address in chain:
            path, status, page = self.press(browser, page, address)
            self.assertEqual(200, status, path)
        self.page = page
        return page[page.index('<main'):page.index('</main>')]

    def assertShownInOrder(self, strings, shown_text, start):
        """Each of 1.1.2's strings shows in the page text, every space left out, after `start` and after the one before it:
        the position after the last."""
        at = start
        for literal in strings:
            expected = shown(literal)
            if not expected:
                continue
            found = shown_text.find(expected, at)
            self.assertGreaterEqual(found, 0, f'not shown after the one before it: {expected[:120]}')
            at = found + len(expected)
        return at

    # TESTS 1: the About page ----------------------------------------------------------------------------------------

    def test_the_about_page_says_what_the_game_is_now_and_who_made_it_then_keeps_the_authors_text(self):
        """About: its title, "About Resurrection", what the game is now and "Who Made Resurrection" first, their text exactly as written and their links
        opening in a new tab; then "The Original Game, in Its Authors' Words" and 1.1.2's text, its code the historical tag's string
        for string (the "may not be modified" notes kept) and each of its strings shown in order; then the server's own
        section, the impressum; the page's other parts are the choices at its top. At 8750686 the page opened with 1.1.2's text."""
        impressum = f'Server notes {MARKER}'
        self.setting('impressum', impressum)
        content = self.visit('about.php')
        self.assertEqual(ABOUT_HEADINGS, headings(content))
        self.assertEqual(['About Resurrection'], [plain(found) for found in re.findall(r'<h1[^>]*>(.*?)</h1>', self.page, re.S)])
        for key, paragraphs, links in (('rz-about-now', ABOUT_NOW, ABOUT_NOW_LINKS), ('rz-about-makers', MAKERS, MAKERS_LINKS)):
            # The first section's heading is the page's title.
            head = rf"id='{key}'>" if key == 'rz-about-now' else rf"aria-labelledby='{key}'><h2 id='{key}'>[^<]*</h2>"
            found = re.search(rf"<section class='rz-about-section' {head}\s*((?:<p>.*?</p>\s*)+)</section>",
                              content, re.S)
            self.assertIsNotNone(found, key)
            shown_paragraphs = re.findall(r'<p>(.*?)</p>', found.group(1), re.S)
            self.assertEqual(paragraphs, [plain(paragraph) for paragraph in shown_paragraphs], key)
            self.assertEqual(links, [re.findall(r"<a href='([^']*)'[^>]*>([^<]*)</a>", paragraph) for paragraph in shown_paragraphs], key)
            # Every link opens in a new tab.
            self.assertEqual([href for paragraph in links for href, _ in paragraph],
                             re.findall(r"<a href='([^']*)'" + NEW_TAB + ">", found.group(1)), key)

        # The authors' code: the historical tag's, string for string, both its sections (the authors' text and the
        # server's own), to the end of its loop.
        source = (ROOT / 'lib' / 'about' / 'about_default.php').read_text(encoding='utf-8')
        original = at_tag('lib/about/about_default.php')
        self.assertIn('lib/about/about_default.php', at_tag('about.php').replace('about_$op', ''), 'the 1.1.2 about page is this file')
        block = lambda code: code[code.index('\tswitch($val){'):code.index('\n}\n', code.index('\tswitch($val){')) + 3]
        self.assertEqual(block(original), block(source))
        self.assertTrue(original[original.index(block(original)) + len(block(original)):].startswith('addnav("About LoGD");'), 'the block is the whole loop')
        self.assertTrue(original[original.index(block(original)):].endswith(block(original) + original[original.index('addnav("About LoGD");'):]))
        self.assertIn('$order=array("1","2");\n', source)
        self.assertIn('This section may not be modified', block(source))
        authors = block(original)
        authors = authors[authors.index('case "1":'):]
        strings = literals(authors)
        self.assertEqual(20, len(strings))
        self.assertIn('We hope you enjoy the game!', strings[-1])

        # The page: Resurrection's sections, the heading, the authors' text in order, then the impressum.
        page = re.sub(r'\s+', '', text(content))
        now, makers = page.index(shown(ABOUT_NOW[0])), page.index(shown(MAKERS[0]))
        heading = page.index(shown(ABOUT_HEADINGS[1]))
        self.assertLess(now, makers)
        self.assertLess(makers, heading)
        end = self.assertShownInOrder(strings, page, heading)
        self.assertGreaterEqual(page.index(shown(impressum)), end)
        self.assertEqual([('about.php', 'The Game'), ('about.php?op=setup', 'Its Settings'), ('about.php?op=listmodules', 'Its Modules'), ('about.php?op=license', 'License')],
                         re.findall(r'<a class="button" href="([^"]+)"[^>]*><span>([^<]*)</span></a>', content))
        self.assertEqual(('Home', 'home.php'), wayout(self.page))

    # TESTS 2: the License page --------------------------------------------------------------------------------------

    def test_the_license_page_leads_with_the_licenses_today_then_keeps_mightyes_explanation(self):
        """License: "The Licenses Today" first, its five lines exactly as written, LICENSE.txt, NOTICE and
        assets/LICENSE linked at the tag of the running version (at main for a -dev version), and the line that it is
        not legal advice; then "The 1.1.2 Authors' Explanation" and MightyE's text, its code the historical tag's string
        for string and each string shown in order. At 8750686 the page was MightyE's text alone."""
        content = self.visit('about.php', 'about.php?op=license')
        self.assertEqual(LICENSE_HEADINGS, headings(content))
        found = re.search(r"<section class='rz-about-section' aria-labelledby='rz-license-today'><h2 id='rz-license-today'>The Licenses Today</h2>"
                          r"<ul class='rz-about-list'>(.*?)</ul><p>(.*?)</p><p>(.*?)</p></section>", content, re.S)
        self.assertIsNotNone(found)
        items, read, advice = found.groups()
        self.assertEqual(LICENSE_LINES, [plain(item) for item in re.findall(r'<li>(.*?)</li>', items, re.S)])
        self.assertEqual('Read them in full, as they stand for this version: LICENSE.txt, NOTICE and assets/LICENSE.', plain(read))
        # At the running version's tag; a -dev version, never tagged, at main (Version::docRef(), as every document
        # link). Maintenance task 22 wrote this at 1.1.0-rc.3 and pinned the tag; maintenance task 24 set 1.1.1-dev.
        self.assertEqual([(f'{doc_urls.REPOSITORY}/blob/{doc_urls.doc_ref()}/{name}', name) for name in LICENSE_FILES],
                         re.findall(r'<a href="([^"]*)">([^<]*)</a>', read))
        for name in LICENSE_FILES:
            self.assertTrue((ROOT / name).is_file(), name)
        self.assertEqual('This page is a summary, not legal advice: the license texts are what apply.', plain(advice))

        # MightyE's code: the historical tag's, string for string; the page shows each string after the heading, in order.
        source = (ROOT / 'lib' / 'about' / 'about_license.php').read_text(encoding='utf-8')
        original = at_tag('lib/about/about_license.php')
        mighty = lambda code: code[code.index('output("`@MightyE tells you'):]
        self.assertEqual(mighty(original), mighty(source))
        strings = literals(mighty(original))
        self.assertEqual(18, len(strings))
        page = re.sub(r'\s+', '', text(content))
        today = page.index(shown(LICENSE_LINES[0]))
        heading = page.index(shown(LICENSE_HEADINGS[1]))
        self.assertLess(today, heading)
        self.assertShownInOrder(strings, page, heading)

    # TESTS 3: the Module Info page --------------------------------------------------------------------------------

    def test_the_module_info_page_credits_the_modules_and_links_the_games_own_modules(self):
        """Its Modules: one paragraph above the list, exactly as written, Phoenix 2:33 LLC and Jim Lunsford linked as in the
        footer's attribution line; then one link, "See Their Source", at the game's own modules folder, at the running
        version's tag (main for a -dev version), and each module with its version and its author's credit. At 2d3c16e the
        page had no paragraph and the link went to DragonPrime; at c500288 each core module had one of its own."""
        kept = self.query("SELECT modulename, active FROM modules WHERE modulename IN ('crazyaudrey','haberdasher')")
        self.assertEqual(2, len(kept))
        try:
            self.query("UPDATE modules SET active=1 WHERE modulename IN ('crazyaudrey','haberdasher')")
            content = self.visit('about.php', 'about.php?op=listmodules')
        finally:
            for row in kept:
                self.query('UPDATE modules SET active=? WHERE modulename=?', [row['active'], row['modulename']])
        paragraphs = re.findall(r"<p class='rz-about-credit'>(.*?)</p>", content, re.S)
        self.assertEqual([MODULES_CREDIT], [plain(paragraph) for paragraph in paragraphs])
        self.assertEqual(MODULES_CREDIT_LINKS, re.findall(r"<a href='([^']*)'" + NEW_TAB + ">([^<]*)</a>", paragraphs[0]))
        modules = f'{doc_urls.REPOSITORY}/tree/{doc_urls.doc_ref()}/modules'
        self.assertEqual([(modules, 'See Their Source')], re.findall(r"<p class='rz-modsource'><a class='rz-tap' href='([^']*)'" + NEW_TAB + ">([^<]*)</a></p>", content))
        self.assertLess(content.index("<p class='rz-about-credit'>"), content.index("<p class='rz-modsource'>"))
        self.assertLess(content.index("<p class='rz-modsource'>"), content.index("<ul class='rz-mods'>"))
        self.assertNotIn('Core Distribution', content)
        rows = {plain(name): (plain(version), plain(credit)) for name, version, credit in
                re.findall(r"(?s)<li><b>(.*?)</b> <span class='rz-mod-version'>(.*?)</span>.*?<small>(.*?)</small></li>", content)}
        self.assertEqual(('1.1', 'Eric Stevens'), rows["Crazy Audrey's Petting Zoo"])
        self.assertEqual('Red Yates', rows["Deimos' Haberdashery"][1])
        self.assertTrue((ROOT / 'modules' / 'crazyaudrey.php').is_file())
        self.assertTrue((ROOT / 'modules' / 'haberdasher.php').is_file())
        self.assertNotIn('dragonprime.net/index.php?module=Downloads', content)

    # TESTS 4: the home page ---------------------------------------------------------------------------------------

    def test_the_home_page_leaves_the_version_to_the_footer(self):
        """Home: no "Game server running version:" line; the footer shows the version on every page, the home page too.
        At 2d3c16e the home page said both."""
        content = self.visit()
        current = re.search(r"CURRENT = '([^']+)'", (ROOT / 'src' / 'Version.php').read_text(encoding='utf-8')).group(1)
        self.assertNotIn('Game server running version', text(content))
        self.assertNotIn('Game server running version', self.page)
        self.assertEqual(1, plain(self.page).count(f'Version: Resurrection {current}, based on LoGD 1.1.2 Dragonprime Edition'))


if __name__ == '__main__':
    unittest.main()
