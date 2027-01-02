"""No page has a talk of its own (maintenance task 96; lib/commentary.php, lib/post_view.php).

Every page that shows what players say, or takes it, is found in the code, and each goes through viewcommentary() and talkform(): a page that draws
lines itself, reads their words itself, has a box of its own or stores a line itself fails here. Two lists are another thing and are named below:
Moderation's, and The Crier's Board's, whose notices aren't lines of the talk. Since maintenance task 97 there is the feed too (lib/feed.php), which shows what was said at
every public place: its posts are drawn by the same functions and its box is the same box, and it takes no line and stores none itself. Since maintenance task 98 a player's
page (lib/player_page.php) shows what that player said there, drawn by the same functions, and has no box for a line at all.
"""
from pathlib import Path
import re
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
TOKEN = re.compile(r"""'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|/\*.*?\*/|//[^\n]*|\#(?!\[)[^\n]*""", re.S)
# The one way to show a talk and to take a line, and what it is made of. Who else may use a part: the two lists above, and a count.
SHOWS = re.compile(r'\b(viewcommentary|commentdisplay|resurrection_talk_place)\(')
DRAWS = re.compile(r'\b(resurrection_post_item|resurrection_post_whole|resurrection_post_under|resurrection_post_view|resurrection_posts_built|resurrection_talk_foot|resurrection_talk_form|resurrection_post_reply_box)\(')
ROW = re.compile(r'\b(resurrection_comment_row|resurrection_comment_parts)\(')
MARKUP = re.compile(r"""class=\\?['"](?:rz-comments?|rz-post)[ '"]""")
BOX = re.compile(r"""previewfield\(\s*['"]insertcommentary|name=\\?['"]insertcommentary""")
TABLE = re.compile(r"""db_prefix\(\s*['"]commentary['"]\s*\)|\bresurrection_posts_from\(|\b(?:FROM|JOIN|INTO|UPDATE)\s+`?commentary`?\b""")
STORES = re.compile(r"""INSERT INTO\s*(?:['"]\s*\.\s*db_prefix\(\s*['"]commentary['"]\s*\)|`?commentary`?\b)|\binject(?:raw|)comment(?:ary|)\(""")
TALK = {'lib/commentary.php', 'lib/post_view.php'}
LISTS = {'lib/moderation_list.php', 'modules/criersboard.php'}
# The feed: it may draw posts, by these functions alone, and its list has their class.
FEED = 'lib/feed.php'
FEED_DRAWS = {'resurrection_post_item', 'resurrection_posts_built', 'resurrection_post_view', 'resurrection_talk_foot', 'resurrection_talk_form'}
# And a player's page, in the same way, in the feed's own list (resurrection_feed_posts()).
PAGE = 'lib/player_page.php'
# What else names the table, and why: none of them shows a line to anybody.
NAMES_THE_TABLE = {
    'lib/posts.php': 'the one rule and the actions', 'lib/feed.php': "the feed's lists, by the one rule and the public places", 'lib/player_page.php': "a player's own posts, by the one rule and the public places", 'lib/commentary_security.php': 'the moderator takes down and puts back', 'lib/moderation_list.php': "the moderator's lists",
    'lib/moderation_acts.php': 'which reported lines wait for a staff member, by their place: Moderation draws them',
    'lib/abuse_limits.php': 'the limit over time counts', 'lib/charcleanup.php': "a deleted player's petitions go", 'lib/petition_admin.php': 'a deleted petition goes', 'lib/petition_pages.php': 'counts the notes',
    'lib/staff_home.php': 'counts, and the time of the last line', 'lib/game_settings.php': 'counts what daily maintenance would take', 'lib/newday/newday_runonce.php': 'daily maintenance',
}
STORES_A_LINE = {'lib/commentary.php': 'what somebody says', 'lib/posts.php': 'a reply, through lib/commentary.php', 'lib/commentary_security.php': 'what a moderator puts back', 'lib/petition_pages.php': 'the note that a petition was answered by mail'}
# The fourteen places: where each is shown, and its section as the code has it. The village's is the races' villages' too, and Moderation's has a box and no posts.
# Each has its heading over its talk but the two named here: a petition's notes, and the lodge's older room, which stands where The Lodge's Book is off.
WITHOUT_A_HEADING = {'lodge.php', 'lib/petition_pages.php'}
PLACES = {
    'village.php': ["$texts['section']"], 'inn.php': ['"inn"'], 'gardens.php': ['"gardens"'], 'modules/darkhorse.php': ['"darkhorse"'], 'motd.php': ['"motd"'], 'lib/clan/waiting.php': ['"waiting"'],
    'lib/clan_view.php': ['"clan-$clanid"'], 'rock.php': ['"veterans"'], 'lib/lodge_view.php': ["'hunterlodge'"], 'lodge.php': ['"hunterlodge"'], 'shades.php': ['"shade"'], 'gypsy.php': ['"shade"'],
    'superuser.php': ['"superuser"'], 'lib/petition_pages.php': ['"pet-$id"'],
}
# Each page that takes a line, a press or a deletion does it in addcommentary(), and shows its talk with these.
TAKES = {'feed.php', 'village.php', 'inn.php', 'gardens.php', 'modules/darkhorse.php', 'motd.php', 'clan.php', 'rock.php', 'lodge.php', 'shades.php', 'gypsy.php', 'superuser.php', 'viewpetition.php', 'moderate.php', 'lib/player_page.php'}


def code(source):
    """PHP without its comments."""
    return TOKEN.sub(lambda found: found[0] if found[0][0] in '\'"' else ' ', source)


def own_talk(name, source):
    """What a file has of a talk of its own."""
    source, found = code(source), []
    if name not in TALK:
        if {call[1] for call in DRAWS.finditer(source)} - (FEED_DRAWS if name in (FEED, PAGE) else set()):
            found.append('draws posts')
        if name not in LISTS and (ROW.search(source) or [markup for markup in MARKUP.findall(source) if name != FEED or markup != "class='rz-comments "]):
            found.append('draws lines')
        if BOX.search(source):
            found.append('has a box')
        if TABLE.search(source) and name not in NAMES_THE_TABLE:
            found.append('reads the table')
        if STORES.search(source) and name not in STORES_A_LINE:
            found.append('stores a line')
    return found


def function(source, name):
    start = source.index(f'function {name}(')
    end = re.search(r'\n}', source[start:])
    return source[start:start + end.start()]


class NoTalkOfItsOwnTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        listed = subprocess.run(['git', '-C', str(ROOT), 'ls-files', '-co', '--exclude-standard', '--', '*.php'], capture_output=True, text=True, check=True).stdout.split('\n')
        # Without git's list (a copy of the tree), every file.
        names = [name for name in listed if name] or [str(path.relative_to(ROOT)) for path in ROOT.rglob('*.php')]
        cls.files = {name: (ROOT / name).read_text(errors='replace') for name in names
                     if not name.startswith(('tests/', 'docs/', 'vendor/', 'upgrades/', 'scripts/')) and (ROOT / name).is_file()}
        cls.code = {name: code(source) for name, source in cls.files.items()}

    def test_every_page_shows_and_takes_talk_through_the_one_way(self):
        self.assertGreater(len(self.files), 300)
        self.assertEqual(TALK, TALK & set(self.files), 'the one way is there')
        self.assertEqual({}, {name: found for name, source in self.files.items() if (found := own_talk(name, source))})
        # And what this looks for is there to be found: a list nobody needs any more is taken out.
        self.assertEqual([], [name for name in NAMES_THE_TABLE if not TABLE.search(self.code[name])])
        self.assertEqual([], [name for name in STORES_A_LINE if not STORES.search(self.code[name])])
        self.assertEqual([], [name for name in LISTS if not ROW.search(self.code[name])])

    def test_a_talk_of_its_own_is_found(self):
        for source, what in (("<?php $rows = db_query('SELECT comment FROM ' . db_prefix('commentary'));", 'reads the table'), ('<?php $r = db_query("SELECT * FROM commentary");', 'reads the table'),
                             ("<?php foreach (resurrection_posts_from() as $x) {}", 'reads the table'), ('<?php rawoutput("<li class=\'rz-comment rz-post\'>");', 'draws lines'), ('<?php echo resurrection_comment_row($row, true, false)["html"];', 'draws lines'),
                             ('<?php echo resurrection_post_whole($post, $view, true);', 'draws posts'), ('<?php rawoutput("<input name=\'insertcommentary\'>");', 'has a box'), ('<?php previewfield("insertcommentary", "x");', 'has a box'),
                             ('<?php injectcommentary("inn", "says", "x");', 'stores a line')):
            with self.subTest(source=source):
                self.assertEqual([what], own_talk('page.php', source))
        self.assertEqual([], own_talk('page.php', "<?php // resurrection_comment_row($row)\n/* FROM commentary */ # INSERT INTO commentary\n$a = 'commentary'; viewcommentary('inn');"))

    def test_the_fourteen_places_and_no_other(self):
        shown, headed = {}, {}
        for name, source in self.code.items():
            if name in TALK:
                continue
            for call in re.finditer(SHOWS.pattern + r'(.*?)\);|' + SHOWS.pattern + r'(.*?)\)\)\s*\{', source, re.S):
                arguments = re.findall(r"""(?:'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|[^,'"])+""", call[2] or call[4])
                shown.setdefault(name, []).append(arguments[0 if (call[1] or call[3]) == 'viewcommentary' else 1].strip())
                headed[name] = (call[1] or call[3]) == 'resurrection_talk_place'
        self.assertEqual(PLACES, shown)
        self.assertEqual(WITHOUT_A_HEADING, {name for name, heading in headed.items() if not heading})
        self.assertEqual({*PLACES, 'moderate.php', 'feed.php'} - {'lib/clan/waiting.php', 'lib/clan_view.php', 'lib/lodge_view.php', 'lib/petition_pages.php'} | {'clan.php', 'viewpetition.php', PAGE}, TAKES)
        self.assertEqual(TAKES, {name for name, source in self.code.items() if name not in TALK and re.search(r'\baddcommentary\(', source)})
        self.assertEqual({'lib/moderation_list.php', FEED}, {name for name, source in self.code.items() if name not in TALK and re.search(r'\btalkform\(', source)}, "Moderation's own box and the feed's are the same box")

    def test_the_one_way_is_one(self):
        source = self.code['lib/commentary.php']
        for name in ('commentdisplay', 'resurrection_talk_place'):
            self.assertEqual(1, len(re.findall(r'\bviewcommentary\(', function(source, name))), name)
        drawn = function(source, 'viewcommentary')
        for part in ('resurrection_post_item', 'talkform', 'resurrection_talk_foot', 'resurrection_talk_form', 'resurrection_talk_said'):
            self.assertEqual(1, len(re.findall(rf'\b{part}\(', drawn)), part)
        # A post drawn for the chat feed is the page's own, and its box is talkform()'s alone. The feed's answer draws by the same two functions.
        self.assertIn('resurrection_post_whole(', function(source, 'resurrection_commentary_feed_row'))
        for name, text in (('resurrection_commentary_feed', source), ('resurrection_feed_answer', self.code[FEED])):
            for part in ('resurrection_commentary_feed_row', 'resurrection_commentary_feed_standing'):
                self.assertEqual(1, len(re.findall(rf'\b{part}\(', function(text, name))), (name, part))
        self.assertIn('resurrection_post_whole(', function(self.code['lib/post_view.php'], 'resurrection_post_item'))
        self.assertEqual(1, len(BOX.findall(source)))
        self.assertRegex(function(source, 'talkform'), BOX)
        # The feed's page draws each post once, and its queries go by the one rule and the public places.
        for name in (FEED, PAGE):
            page = self.code[name]
            self.assertEqual(1, len(re.findall(r'\bresurrection_post_item\(', page)), name)
            self.assertEqual(page.count('resurrection_posts_from()'), page.count('resurrection_posts_shown()'), name)
            self.assertGreater(page.count('resurrection_posts_shown()'), 0, name)
        self.assertEqual(1, len(re.findall(r'\bresurrection_feed_open\(', function(self.code[PAGE], 'resurrection_page_condition'))), 'the public places')
        self.assertIn('resurrection_feed_posts(', self.code[PAGE])
        # Every press is taken in addcommentary(), before anything else is.
        self.assertRegex(function(source, 'addcommentary'), r'(?s)resurrection_talk_press\(.*insertcommentary')


if __name__ == '__main__':
    unittest.main()
