"""The text the LoGD 1.1.2 license and about page require Resurrection to keep.

1.1.2's about page says: "Users of the source are free to view and modify the source, but original copyright
information, and original text from the about page must be preserved, though they may be added to." LICENSE.txt holds
the authors' terms and README.txt their credits.

Compared to the historical tag, the about page's files (about.php and every lib/about/*.php, one per op) must still
hold every original copyright line and every sentence of the original displayed text, but for the titles, ways, table
headings and settings' names that REPLACED lists one by one with what holds each one's place. LICENSE.txt and README.txt must
each be exactly its approved note (tests/tooling/license_notes.py; Jim, 2026-12-20, maintenance task 29), one blank line,
then the tag's copy byte for byte, with nothing before, between or after. Added text passes; removed or altered original
text fails.
"""
from pathlib import Path
import re
import subprocess
import sys
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from license_notes import NOTES  # noqa: E402
TAG = 'historical-source-1.1.2'
TAG_COMMIT = 'bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2'
BYTE_IDENTICAL = ('LICENSE.txt', 'README.txt')
# The functions whose string arguments the about page shows: page text, translated labels, the page title and the
# navigation labels. The setup page's labels are array values ("pvp"=>"Enable Slay Other Players,viewonly").
SHOWN = r'(?:output|output_notl|rawoutput|translate_inline|addnav|page_header)'
STRING = r"""'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*\""""
COPYRIGHT = re.compile(r'copyright|©|\(c\)', re.I)
# The original strings the about pages no longer hold, file by file in their order, and what holds each one's place. None is of
# the authors' text or their explanation of the license, which stand string for string (test_about_pages_http.py): they are
# the pages' titles and ways, the module list's table and the settings' names, which Jim's decision of 2026-12-22 replaced
# (maintenance task 72; docs/CHANGES-FROM-1.1.2.md), and the module list's link to DragonPrime's downloads page, which is
# gone (maintenance task 27, his decision of 2026-12-19).
VIEW = 'lib/help_view.php'
WAYS = {'About LoGD': ('about.php', 'resurrection_about_way("about.php", "About");'), 'about.php': ('about.php', 'resurrection_about_way("about.php", "About");'),
        'Game Setup Info': (VIEW, "'about.php?op=setup' => 'Its Settings'"), 'about.php?op=setup': (VIEW, "'about.php?op=setup' => 'Its Settings'"),
        'Module Info': (VIEW, "'about.php?op=listmodules' => 'Its Modules'"), 'about.php?op=listmodules': (VIEW, "'about.php?op=listmodules' => 'Its Modules'"),
        'License Info': (VIEW, "'about.php?op=license' => 'License'"), 'about.php?op=license': (VIEW, "'about.php?op=license' => 'License'")}
LIST = 'lib/about/about_listmodules.php'
ROW, CATEGORY = (VIEW, "return '<li><b>'"), (LIST, '<h2 class=\'rz-wares-head\'>" . resurrection_help_plain((string)$row[\'category\'])')
SOURCE = (LIST, 'resurrection_help_plain("See Their Source")')
FIELD = {name: (VIEW, f"$row['{name}']") for name in ('formalname', 'version', 'moduleauthor')}
DOWNLOAD = (VIEW, "resurrection_help_plain('Download')")


def setting(name, words):
    """A setting's row: the setting it reads and what it is called, both in the shared file."""
    return VIEW, f"'{name}'", f"'{words}'" if "'" not in words else f'"{words}"'


FOR_GOOD = (VIEW, "translate_inline('For good')")
REPLACED = {
    'about.php': [('About Legend of the Green Dragon', ('about.php', 'page_header("About Resurrection")')), ('Return to the news', ('about.php', '"Daily News"')),
                  ('news.php', ('about.php', '"news.php", "Daily News"')), ('Login Page', ('about.php', '"home.php", "Home"')), ('index.php', ('about.php', '"home.php", "Home"'))],
    'lib/about/about_default.php': [(old, WAYS[old]) for old in ('About LoGD', 'Game Setup Info', 'about.php?op=setup', 'Module Info', 'about.php?op=listmodules', 'License Info', 'about.php?op=license')],
    'lib/about/about_license.php': [(old, WAYS[old]) for old in ('About LoGD', 'About LoGD', 'about.php', 'Game Setup Info', 'about.php?op=setup', 'Module Info', 'about.php?op=listmodules')],
    LIST: [(old, WAYS[old]) for old in ('About LoGD', 'About LoGD', 'about.php', 'Game Setup Info', 'about.php?op=setup', 'License Info', 'about.php?op=license')] + [
        ('Module Name', FIELD['formalname']), ('Version', FIELD['version']), ('Module Author', (LIST, 'credited under its name.')), ('Download Location', DOWNLOAD),
        ("<table border='0' cellpadding='2' cellspacing='1' bgcolor='#999999'>", (LIST, "<ul class='rz-mods'>")),
        ("<tr class='trhead'><td>$mname</td><td>$mver</td><td>$mauth</td><td>$mdown</td></tr>", ROW), ("<tr class='trlight'><td colspan='4' align='center'>", (LIST, 'rawoutput("<p>" . ')),
        ('</td></tr>', (LIST, '"</p>")')), ("<tr class='trhead'><td colspan='4' align='left'>", CATEGORY), (':</td></tr>', CATEGORY), ("<tr class='", ROW), ('trlight', ROW), ('trdark', ROW),
        ("<td valign='top'>", ROW), ('`&%s`0', FIELD['formalname']), ('formalname', FIELD['formalname']), ("<td valign='top'>", ROW), ('`^%s`0', FIELD['version']), ('version', FIELD['version']),
        ("</td><td valign='top'>", ROW), ('`^%s`0', FIELD['moduleauthor']), ('moduleauthor', FIELD['moduleauthor']), ("</td><td nowrap valign='top'>", ROW),
        ("<a href='http://dragonprime.net/index.php?module=Downloads;catd=4' target='_blank'>", (LIST, 'htmlspecialchars(resurrection_modules_url(), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')')),
        ('Core Distribution', SOURCE), ('`\\$Contact Admin for Release', (VIEW, "resurrection_help_plain('`$Contact Admin for Release')")), ("<a href='{$row['download']}' target='_blank'>", (VIEW, "$row['download']")),
        ('Download', DOWNLOAD), ('`\\$Not publically released.`0', (VIEW, "$download !== '' && $download !== 'core_module'")), ('</td>', ROW), ('</tr>', ROW), ('</table>', (LIST, 'rawoutput("</ul>")'))],
    'lib/about/about_setup.php': [(old + ',viewonly', setting(name, words)) for old, name, words in [
        ('Enable Slay Other Players', 'pvp', 'Players can attack each other'), ('Player Fights per day', 'pvpday', 'Attacks a day'), ('Days that new players are safe from PvP', 'pvpimmunity', 'Days a new player is safe'),
        ('Amount of experience when players become killable in PvP', 'pvpminexp', 'Experience that ends the safety'),
        ('Clean user posts (filters bad language and splits words over 45 chars long)', 'soap', 'Rude words in talk'), ('Amount of gold to start a new character with', 'newplayerstartgold', 'Gold to start with'),
        ('Player must have fewer than how many forest fights to earn interest?', 'fightsforinterest', 'Most forest fights left that still earn interest'), ('Max Interest Rate (%)', 'maxinterest', 'Highest interest'),
        ('Min Interest Rate (%)', 'mininterest', 'Lowest interest'), ('Game days per calendar day', 'daysperday', 'Game days in a real day'), ('Extra daily uses in specialty area', 'specialtybonus', 'Extra uses of your specialty a day'),
        ('Max amount player can borrow per level', 'borrowperlevel', 'Gold you can borrow, for each level'), ('Are players allowed to transfer gold', 'allowgoldtransfer', 'Players can send gold'),
        ('Max amount player can transfer per level of recipient (if transfers are enabled)', 'transferperlevel', 'Most in one gift, for each level of who gets it'),
        ('Minimum level a player has to be before they can transfer gold (if transfers are enabled)', 'mintransferlev', 'Level to send gold from'),
        ('Total transfers a player can receive in one play day (if transfers are enabled)', 'transferreceive', 'Gifts a player can get a day'),
        ('Max amount total a player can transfer to others per level (if transfers are enabled)', 'maxtransferout', 'Most you can send a day, for each of your levels'), ('Forest Fights per day', 'turns', 'Forest fights a day'),
        ('Forest Creatures always drop at least 1/4 of possible gold', 'dropmingold', 'Creatures always drop at least a quarter of their gold'), ('Message size limit per message', 'mailsizelimit', 'Longest letter'),
        ('Limit # of messages in inbox', 'inboxlimit', 'Letters that fill a mailbox'), ('Automatically delete old messages after (days)', 'oldmail', 'Days a letter is kept')]]
    + [('Days to keep comments and news?', setting('expirecontent', 'Talk in closed rooms, and news')), ('(0 for infinite),viewonly', FOR_GOOD),
       ('Days to keep accounts that were never logged in to?', setting('expiretrashacct', 'A character nobody ever played')), ('(0 for infinite),viewonly', FOR_GOOD),
       ('Days to keep level 1 accounts with no dragon kills?', setting('expirenewacct', 'A character at level 1 with no dragon kills')), ('(0 for infinite),viewonly', FOR_GOOD),
       ('Days to keep all other accounts?', setting('expireoldacct', 'Any other character nobody plays')), ('(0 for infinite),viewonly', FOR_GOOD),
       ('Seconds of inactivity before auto-logoff,viewonly', setting('LOGINTIMEOUT', "Time until you're logged out")), ('Day Duration,viewonly', (VIEW, "'How long a game day lasts'")),
       ('Current game time,viewonly', (VIEW, "'The time in the game'")), ('Current Server Time,viewonly', (VIEW, '"The server\'s time"')), ('Last new day,viewonly', (VIEW, "'The last new day'")),
       ('Next new day,viewonly', (VIEW, "'The next new day'"))]
    + [(old, WAYS[old]) for old in ('About LoGD', 'About LoGD', 'about.php', 'Module Info', 'about.php?op=listmodules', 'License Info', 'about.php?op=license')]
    + [('`@<h3>Settings for this game</h3>`n`n', ('about.php', 'page_header("Its Settings")'))],
}

def historical(path):
    return subprocess.run(['git', '-C', str(ROOT), 'show', f'{TAG}:{path}'], capture_output=True, check=True).stdout


def historical_paths():
    listing = subprocess.run(['git', '-C', str(ROOT), 'ls-tree', '-r', '--name-only', TAG, '--', 'about.php', 'lib/about/'],
                             capture_output=True, check=True, text=True).stdout
    return sorted(listing.split())


def shown_strings(source):
    """Every string literal passed to a function that shows text, or given as an array value, as written."""
    found = [literal.group(1)[1:-1] for literal in re.finditer(r'=>\s*(' + STRING + ')', source)]
    for call in re.finditer(r'\b' + SHOWN + r'\s*\(', source):
        depth, index = 1, call.end()
        while index < len(source) and depth:
            literal = re.compile(STRING).match(source, index)
            if literal:
                found.append(literal.group(0)[1:-1])
                index = literal.end()
                continue
            depth += {'(': 1, ')': -1}.get(source[index], 0)
            index += 1
    return found


def sentences(text):
    """A shown string split after each sentence end that is followed by whitespace."""
    return [part for part in re.split(r'(?<=[.!?])\s+', text) if part.strip()]


def copyright_lines(source):
    return [line.strip() for line in source.splitlines() if COPYRIGHT.search(line)]


def missing(original, current):
    """The original copyright lines and shown sentences that the current source no longer holds."""
    lines = {line.strip() for line in current.splitlines()}
    shown = '\n'.join(shown_strings(current))
    gone = [('copyright line', line) for line in copyright_lines(original) if line not in lines]
    gone += [('sentence', sentence) for text in shown_strings(original) for sentence in sentences(text) if sentence not in shown]
    return gone


class LicenseTextTests(unittest.TestCase):
    def test_tag_is_the_historical_source(self):
        commit = subprocess.run(['git', '-C', str(ROOT), 'rev-parse', TAG + '^{commit}'], capture_output=True, check=True, text=True)
        self.assertEqual(TAG_COMMIT, commit.stdout.strip())

    def test_license_and_credits_are_the_note_then_the_tags_bytes(self):
        for path in BYTE_IDENTICAL:
            with self.subTest(path=path):
                self.assertEqual(NOTES[path] + b'\r\n' + historical(path), (ROOT / path).read_bytes(),
                                 path + ' is not its note, a blank line and the ' + TAG + ' copy')

    def test_the_notes_are_ascii_with_crlf_endings(self):
        for path, note in NOTES.items():
            with self.subTest(path=path):
                note.decode('ascii')
                self.assertTrue(note.endswith(b'\r\n'))
                self.assertNotIn(b'\n', note.replace(b'\r\n', b''))

    def test_the_check_fails_when_the_authors_text_below_a_note_changes(self):
        for path in BYTE_IDENTICAL:
            with self.subTest(path=path):
                expected = NOTES[path] + b'\r\n' + historical(path)
                changed = bytearray(expected)
                changed[len(NOTES[path]) + 2 + 10] ^= 1
                self.assertNotEqual(expected, bytes(changed))
                self.assertEqual(expected, (ROOT / path).read_bytes())
                self.assertNotEqual(bytes(changed), (ROOT / path).read_bytes())

    def test_about_page_keeps_every_original_copyright_line_and_sentence(self):
        paths = historical_paths()
        # about.php and its four ops: default, setup, listmodules, license.
        self.assertEqual(['about.php', 'lib/about/about_default.php', 'lib/about/about_license.php',
                          'lib/about/about_listmodules.php', 'lib/about/about_setup.php'], paths)
        checked = 0
        for path in paths:
            with self.subTest(path=path):
                self.assertTrue((ROOT / path).is_file(), path + ' was removed')
                original = historical(path).decode('utf-8')
                current = (ROOT / path).read_text(encoding='utf-8')
                self.assertEqual([('sentence', old) for old, _ in REPLACED[path]], missing(original, current), path)
                for old, (holder, *now) in REPLACED[path]:
                    self.assertIn(old, original)
                    for text in now:
                        self.assertIn(text, (ROOT / holder).read_text(encoding='utf-8'), old)
                checked += len(copyright_lines(original)) + sum(len(sentences(text)) for text in shown_strings(original))
        # The comparison is not vacuous: the 1.1.2 files hold this many copyright lines and shown sentences.
        self.assertGreater(checked, 100)

    def test_about_page_still_serves_every_op(self):
        about = (ROOT / 'about.php').read_text(encoding='utf-8')
        self.assertIn('case "setup": case "listmodules": case "license":', about)
        self.assertIn('require("lib/about/about_$op.php");', about)
        self.assertIn('require("lib/about/about_default.php");', about)

    def test_the_check_fails_when_original_text_is_removed_or_altered(self):
        original = historical('lib/about/about_default.php').decode('utf-8')
        line = 'output("`@\\"`2Users of the source are free to view and modify the source, but original copyright information, and original text from the about page must be preserved, though they may be added to.`@\\"`n`n");'
        self.assertIn(line, original)
        self.assertEqual([], missing(original, original + '\noutput("Added by an operator.");\n'))
        removed = missing(original, original.replace(line, ''))
        self.assertEqual(['copyright line', 'sentence'], [kind for kind, _ in removed])
        self.assertTrue(all('original text from the about page must be preserved' in text for _, text in removed))
        self.assertNotEqual([], missing(original, original.replace('Eric Stevens & JT Traub`n', 'Somebody Else`n')))
        notice = ' * @copyright Copyright © 2002-2005, Eric Stevens & JT Traub, © 2006-2009, Dragonprime Development Team'
        self.assertIn(notice, original)
        self.assertEqual([('copyright line', notice.strip())], missing(original, original.replace(notice, ' *')))


if __name__ == '__main__':
    unittest.main()
