"""Every link to a player's page in the game (maintenance task 98), found by a search of the code and not from a list.

The page is a paper (bio.php, lib/player_page.php): its address is whose page it is, with the tab, the page and where its way back leads, and nothing else. So no address
in the game has the page it came back to (ret), and no page allows one: a link that is allowed would say in the stored links whom a player's page named. Which addresses
each page prints is read from the pages by test_players_page_http.py and the tests of each list.
"""
import re
import subprocess
import unittest
from pathlib import Path

from php_runtime import PHP_STRICT, ROOT, php_json, supported_php

# What an address of the page may have after its number: the game's own ends of it (RESURRECTION_PAGE_FROM), and the page's own tab and page number.
WRITES = re.compile(r'\bbio\.php\b')


def shipped():
    """Every PHP file of the game, and its scripts and templates."""
    names = subprocess.run(['git', 'ls-files', '--cached', '--others', '--exclude-standard'], cwd=ROOT, capture_output=True, text=True, check=True).stdout.splitlines()
    return [name for name in names if re.search(r'\.(?:php|js|htm|html)\Z', name) and not name.startswith(('tests/', 'scripts/', 'vendor/', 'lab/', 'docs/'))]


def php(program, *arguments):
    """What a PHP program printed as JSON."""
    return php_json(subprocess.run([supported_php(), '-r', PHP_STRICT + program, '--', *arguments], cwd=ROOT, capture_output=True, text=True, timeout=60))


def code(name):
    """A file without its comments, by PHP's own reading of it; a script or a template as it stands."""
    text = (ROOT / name).read_text(encoding='utf-8', errors='replace')
    if not name.endswith('.php') or WRITES.search(text) is None and 'resurrection_page_address' not in text:
        return text
    return ''.join(php("$text=(string)file_get_contents($argv[1]);echo json_encode(array_map(static fn($t)=>is_array($t)?(in_array($t[0],[T_COMMENT,T_DOC_COMMENT],true)?' ':$t[1]):$t,token_get_all($text)),JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);", str(ROOT / name)))


class PlayersPageLinksTests(unittest.TestCase):
    maxDiff = None

    @classmethod
    def setUpClass(cls):
        cls.files = {name: text for name, text in ((name, code(name)) for name in shipped()) if WRITES.search(text) or 'resurrection_page_address' in text}

    def test_the_search_finds_the_links_there_are(self):
        """The search is of every file; these are the ones known to have a link, so that an empty search proves nothing."""
        known = {'list.php', 'hof.php', 'lib/clan_view.php', 'lib/petition_pages.php', 'lib/account_page.php', 'lib/pvplist.php', 'lib/commentary.php', 'lib/feed.php', 'lib/pageparts.php', 'lib/player_page.php', 'lib/prefs_view.php',
                 'modules/criersboard.php', 'modules/dag/table.php', 'modules/gallery.php'}
        self.assertEqual(set(), known - set(self.files))

    def test_no_address_has_the_page_it_came_back_to(self):
        for name, text in self.files.items():
            with self.subTest(file=name):
                for found in re.finditer(r'(?:bio\.php|resurrection_page_address)', text):
                    statement = text[max(text.rfind(';', 0, found.start()), text.rfind('{', 0, found.start())) + 1:].split(';')[0]
                    self.assertIsNone(re.search(r'\bret\s*=|[?&]ret\b|[\'"]ret[\'"]', statement), statement[:300])
        self.assertEqual([], [name for name, text in self.files.items() if 'resurrection_bio_return' in text])

    def test_no_page_allows_one(self):
        """addnav() with the address, in the one statement or through a variable of the same function that has it, is a link the stored links would name."""
        for name, text in self.files.items():
            with self.subTest(file=name):
                for part in re.split(r'(?=\bfunction\s+\w+\s*\()', text):
                    named = set(re.findall(r'(\$\w+)\s*=\s*[^;=][^;]*(?:bio\.php|resurrection_page_address\()', part))
                    for call in re.findall(r'\baddnav\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)', part):
                        self.assertNotRegex(call, r'bio\.php|resurrection_page_address', name)
                        self.assertEqual(set(), {variable for variable in named if re.search(re.escape(variable) + r'\b', call)}, (name, call))
        # A list's row is given its link, and allows one that is no paper's alone (lib/player_row.php).
        self.assertRegex(code('lib/player_row.php'), r'!\s*resurrection_paper_address\(')

    def test_an_address_is_whose_page_it_is_and_nothing_else(self):
        """Each literal address, as far as it is written: the number, and after it only the page's own words."""
        written = {(name, address) for name, text in self.files.items() for address in re.findall(r'bio\.php\?[^\'"\s<>]*', text)}
        self.assertIn(('lib/prefs_view.php', 'bio.php?op=edit'), written)
        for name, address in sorted(written):
            with self.subTest(file=name, address=address):
                # The pattern of a check, lib/pageparts.php's and the page's own, is none of a link's.
                self.assertRegex(address, r'\Abio\.php\?(?:char=(?:[A-Za-z0-9$%{}\[\]>_()-]*)|op=edit(?:&from=feed|&from=motd)?|(?:char|op)=\Z)')

    def test_one_function_makes_the_address(self):
        made = php("define('RESURRECTION_ENTRY',true);chdir($argv[1]);require 'src/autoload.php';require 'lib/pageparts.php';"
                        "$all=[];foreach(RESURRECTION_PAGE_FROM as $from)$all[]=[resurrection_page_address(7,$from),resurrection_paper_address(resurrection_page_address(7,$from)),resurrection_page_quiet($from)];echo json_encode($all,JSON_THROW_ON_ERROR);", str(ROOT))
        self.assertEqual([['bio.php?char=7', True, ''], ['bio.php?char=7&from=feed', True, " rel='noreferrer'"], ['bio.php?char=7&from=motd', True, '']], made)
        self.assertTrue(Path(ROOT / 'bio.php').read_text().index('define("OVERRIDE_FORCED_NAV",true);') < Path(ROOT / 'bio.php').read_text().index('require_once("common.php");'))


if __name__ == '__main__':
    unittest.main()
