"""The talk (maintenance task 55; docs/UI-DESIGN-SPEC.md, "Commentary" and "A place to talk"), over HTTP as a player reads it.

- "Before your last visit" stands where a real sign-in says (maintenance task 96; "New since you were here" until then, over the first
  new one, the newest last): under the last comment after the player's last page before it, over their own last one, where an older
  one follows it, on each page and in each list, with PHP on three clocks, whatever a new day does.
- The gardens, the Veteran's Club and the inn's tables have the heading, the box, the short line under it, the posts with the newest
  first, the foot, then the whole story and what a module prints under it: with the talk closed, an event, a muted player.
- A comment posted and one deleted there lead back to that page, and each page has its one way out.
- Every hook runs as often as before the task and in its order, but for gardens and rock, which run after the talk.

The fixtures are test_fight_page_http.py's: its players and its pinned clock. A second module of this file's stands for a
host's: it writes each hook into the page where it runs, closes a talk, mutes a player and has an event in the gardens, and
leaves a color open, as 1.1.2's modules did. The commentary is this file's own while it runs, and is put back. A comment's date
is minutes from now, and what a test expects of it holds for minutes more: none compares a clock to the second. How a row
looks is in tests/browser/talk.py.
"""
import base64
import html
import json
import os
import re
import tempfile
import time
import unittest
from contextlib import contextmanager
from pathlib import Path

import test_fight_page_http as fights
import test_forest_page_http as forests
from loopback_server import start_php_server
from test_account_mail_http import Client, text
from test_account_recovery_http import CSRF

ROOT, PASSWORD = fights.ROOT, fights.PASSWORD
said, plain = fights.said, fights.plain
FIXTURE = 'resurrectiontalkfixture'
HOOKS = ['villagenav', 'gardens', 'rock', 'blockcommentarea', 'viewcommentary', 'insertcomment', 'commentary', 'collapse{', '}collapse', 'moderate', 'playerportrait']
LINE = 'Before your last visit'
# The moderator's list keeps its own line, over its first new one.
NEW = 'New since you were here'
SU_EDIT_COMMENTS = 16
MUTED = 'The fixture says hush.'
# The game's own words, as 1.1.2 has them, but for the inn's, which ended in a colon.
GARDENS = ('You walk through a gate and on to one of the many winding paths that makes its way through the well-tended gardens. From the flowerbeds that bloom even in darkest winter, to the '
           'hedges whose shadows promise forbidden secrets, these gardens provide a refuge for those seeking out the Green Dragon; a place where they can forget their troubles for a while and '
           'just relax. One of the fairies buzzing about the garden flies up to remind you that the garden is a place for roleplaying and peaceful conversation, and to confine out-of-character '
           'comments to the other areas of the game.')
CLUB = ('Something in you compels you to examine the curious rock. Some dark magic, locked up in age old horrors. When you arrive at the rock, an old scar on your arm begins to throb in '
        'succession with a mysterious light that now seems to come from the rock. As you stare at it, the rock shimmers, shaking off an illusion. You realize that this is more than a rock. It is, '
        'in fact, a doorway, and over the threshold you see others bearing an identical scar to yours. It somehow reminds you of the head of one of the great serpents from legend. You have '
        "discovered The Veteran's Club.")
TABLES = 'You stroll over to a table, place your foot up on the bench and listen in on the conversation.'
ROCK = ('You approach the curious looking rock. After staring and looking at it for a little while, it continues to look just like a curious looking rock. Bored, you decide to leave the rock alone.')
VILLAGE, INN = {'Return to Degolburg': 'village.php'}, {'Return to the Inn': 'inn.php'}
# Each place: its section, its address, its title, its heading, the box's label, the short line, the story, how many comments a
# page has, the verb, the one way out, and what the module adds under the story.
PLACES = {'gardens': ('gardens.php', 'The Gardens', 'In the Gardens', 'Whisper here', 'For roleplaying and peaceful conversation.', GARDENS, 30, 'whispers', VILLAGE, 'The fixture adds a bench.'),
          'veterans': ('rock.php', "The Veteran's Club", 'The Veterans', 'Boast here', 'Only dragon slayers see this door.', CLUB, 30, 'boasts', VILLAGE, 'The fixture adds a stone.'),
          'inn': ('inn.php?op=converse', 'The Common Room', 'At the Next Table', 'Add to the conversation?', '', TABLES, 20, '', INN, '')}

MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Talk Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_talk_does', '')), true);}
function NAME_dohook($hook,$args){
	static $ran = 0;
	if (NAME_does('trace')) rawoutput('<!--ran '.$hook.' '.base64_encode(json_encode($args, JSON_THROW_ON_ERROR)).' '.(++$ran).'-->');
	if ($hook==='blockcommentarea' && NAME_does('closes')) $args['block']='yes';
	if ($hook==='insertcomment' && NAME_does('mutes')) { $args['mute']=true; $args['mutemsg']='`$The fixture says hush.`n'; }
	if ($hook==='gardens' && NAME_does('adds')) output('`3The fixture adds a bench.`0`n');
	if ($hook==='rock' && NAME_does('adds')) output('`3The fixture adds a stone.`0`n');
	return $args;
}
function NAME_runevent($type,$link){
	output('`^A fairy of the fixture bows to you.`n');
	if (NAME_does('leads')) addnav('Follow the fairy', $link.'op=follow');
}
"""


def posts(body):
    """The page without the posts' dots and replies, which are lists of their own in an item."""
    return re.sub(r"(?s)<ul class='rz-post-replies'[^>]*>.*?</ul>", '', re.sub(r"(?s)<details class='rz-post-more'>.*?</details>", '', body))


def lists(body):
    """The talk's lists, each as what its items say, in the page's order: a comment's words, or its line. A list that waits for its first has none."""
    found = []
    for kind, markup in re.findall(r"<ul class='rz-comments( rz-mrows| rz-posts)?'[^>]*>(.*?)</ul>", posts(body), re.S):
        if not markup:
            continue
        items = re.findall(r"<li class='([^']*)'( id='rz-line-\d+')?>(.*?)</li>", markup, re.S)
        assert ''.join(f"<li class='{name}'{at}>{inside}</li>" for name, at, inside in items) == re.sub(r'\s*\n\s*(?=<li|\Z)', '', markup).strip(), 'something in the list is no item: ' + markup[:900]
        found.append([])
        line = LINE if kind == ' rz-posts' else NEW
        for name, at, inside in items:
            if name == 'rz-comment-since':
                assert inside == f'<span>{line}</span>', inside
                found[-1].append(line)
            else:
                assert name.split()[0] == 'rz-comment' and bool(at) == (name.split()[-1] == 'rz-post') == (kind == ' rz-posts'), name
                found[-1].append(plain(re.search(r"<div class='rz-comment-text[^']*'>(.*?)</div>", inside, re.S).group(1)))
    return found


def replies(body):
    """The words of the replies that stand under each post, by the post's number."""
    found = {}
    for post, inside in re.findall(r"(?s)<li class='rz-comment[^']* rz-post' id='rz-line-(\d+)'>(.*?)(?=<li class='rz-comment[^']* rz-post'|<li class='rz-comment-since'|<div class='rz-talkfoot'>)",
                                   re.sub(r"(?s)<details class='rz-post-more'>.*?</details>", '', body)):
        found[int(post)] = [plain(words) for words in re.findall(r"(?s)<div class='rz-comment-text[^']*'>(.*?)</div>", inside.partition("<ul class='rz-post-replies'")[2])]
    return found


def order(body):
    """The parts of a place to talk, each once at the most, in the page's order: what a player sees from the top down."""
    parts = {'<span class="rz-talk" id="rz-talk">': 'anchor', "<h2 class='rz-talkplace-head'>": 'heading', "<ul class='rz-comments": 'list', "<label for='inputinsertcommentary'>": 'label',
             "<p class='rz-talk-label'>": 'no box', "class='rz-talkform'": 'box', "<p class='rz-hint'>": 'hint', "<div class='rz-talkfoot'>": 'foot', "<div class='rz-daystory'>": 'story',
             'The fixture adds a ': 'module', 'Something Special!': 'event', 'A fairy of the fixture bows to you.': 'fairy', MUTED: 'muted'}
    main = re.sub(r"<ul class='rz-comments[^>]*></ul>", '', re.sub(r'(?s)<!--.*?-->', '', body[body.index('<h1'):body.index('</main>')]))
    found = [parts[part] for part in re.findall('|'.join(map(re.escape, parts)), main)]
    assert len(set(found)) == len(found), found
    return found


class TalkHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'show', 'form', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name
    menu = forests.ForestPageHttpTests.__dict__['menu']

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.kept_comments = cls.query('SELECT * FROM commentary ORDER BY commentid')
        cls.offset = int(cls.php_eval("echo date('Z');"))
        cls.second = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.second.open('x') as file:
            file.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in HOOKS:
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        cls.query("INSERT INTO module_event_hooks (event_type,modulename,event_chance) VALUES ('gardens',?,'100')", [FIXTURE])

    @classmethod
    def tearDownClass(cls):
        try:
            cls.second.unlink()
            for table in ('module_hooks', 'module_event_hooks', 'modules'):
                cls.query(f'DELETE FROM {table} WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM commentary')
            for row in cls.kept_comments:
                cls.query('INSERT INTO commentary (' + ','.join(row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [FIXTURE])
        for name, value in (('fixture_talk_does', ''), ('gardenchance', 0), ('innchance', 0), ('villagechance', 0), ('comment_post_limit', 100)):
            self.setting(name, value)
        self.query('DELETE FROM commentary')

    def tearDown(self):
        self.query('DELETE FROM moderatedcomments WHERE moderator IN (' + (','.join(str(i) for i in self.made) or '0') + ')')
        self.query('DELETE FROM commentary')
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def at(self, minutes):
        """The server's own time so many minutes ago, as the game stores it."""
        return time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time() + self.offset - 60 * minutes))

    @contextmanager
    def clock_of(self, zone):
        """The game on a server whose PHP is on another zone's time; None is the server every test has."""
        if zone is None:
            yield
            return
        with tempfile.TemporaryDirectory(prefix='resurrection-talk-zone-') as work:
            arguments = [self.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(self.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(self.sessions), '-d', 'date.timezone=' + zone, *self.mail.args()]
            server, port = start_php_server(arguments, self.tree, self.tree, {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}, Path(work) / 'server.out')
            kept = self.port, self.offset
            self.port, self.offset = port, int(self.php_eval("date_default_timezone_set('" + zone + "');echo date('Z');"))
            try:
                yield
            finally:
                self.port, self.offset = kept
                server.terminate()
                server.wait(timeout=10)

    def says(self, section, *rows):
        """More of a section's talk: (author, words, minutes ago or a date), the oldest first."""
        for author, words, when in rows:
            self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)', [section, author, words, when if isinstance(when, str) else self.at(when)])

    def said(self, section, *rows):
        """All that was ever said, anywhere."""
        self.query('DELETE FROM commentary')
        self.says(section, *rows)

    def does(self, *what):
        self.setting('fixture_talk_does', ' '.join(what))

    def talk(self, client, address='gardens.php'):
        """What the page's one talk says."""
        found = lists(self.show(client, address))
        self.assertLessEqual(len(found), 1)
        return found[0] if found else []

    def slayer(self, login, **fields):
        return self.player(login, dragonkills=1, dragonpoints='a:1:{i:0;s:2:"ff";}', **fields)

    # Before your last visit ----------------------------------------------------------------------------------------

    def test_the_line_stands_under_the_last_new_comment(self):
        for number, zone in enumerate((None, 'America/New_York', 'Asia/Tokyo')):
            with self.subTest(zone=zone), self.clock_of(zone):
                last = self.at(60)
                me = self.player(f'LineReader{number}', laston=last)
                you, i = self.account(f'LineTalker{number}'), me.acctid
                for case, rows, expected in (
                        ('under the last new one', [(you, 'a', 90), (you, 'b', 61), (you, 'c', 30), (you, 'd', 10)], ['d', 'c', LINE, 'b', 'a']),
                        ("over the player's own last one", [(you, 'a', 90), (you, 'b', 50), (i, 'mine', 20), (you, 'c', 10)], ['c', LINE, 'mine', 'b', 'a']),
                        ("only the player's last one counts", [(i, 'first', 50), (you, 'a', 40), (i, 'second', 30), (you, 'b', 20), (you, 'c', 10)], ['c', 'b', LINE, 'second', 'a', 'first']),
                        ('their own from the last visit is no bound', [(i, 'mine', 90), (you, 'a', 70), (you, 'b', 30)], ['b', LINE, 'a', 'mine']),
                        ("none when the newest is the player's", [(you, 'a', 30), (i, 'mine', 5)], ['mine', 'a']),
                        ('none with nothing new', [(you, 'a', 90), (you, 'b', 61)], ['b', 'a']),
                        ('none when everything is new', [(you, 'a', 40), (you, 'b', 30)], ['b', 'a']),
                        ("under a game master's line", [(you, 'a', 90), (0, '/game The gates close.', 30)], ['The gates close.', LINE, 'a']),
                        ('what stood there at the last page is not new', [(you, 'a', last), (you, 'b', 30)], ['b', LINE, 'a']),
                        ('nothing said', [], [])):
                    with self.subTest(case):
                        self.said('gardens', *rows)
                        self.assertEqual(expected, self.talk(me))

    def test_each_page_of_a_talk_has_its_own_line(self):
        me, you = self.player('LinePager', laston=self.at(60)), self.account('LinePaged')
        self.said('gardens', *((you, f'c{n}', 70 - n if n < 3 else 59 - n) for n in range(40)))
        body = self.show(me, 'gardens.php')
        # All thirty of the first page are new, so there is nothing for a line to part.
        self.assertEqual([[f'c{n}' for n in range(39, 9, -1)]], lists(body))
        pages = lambda body: [(html.unescape(link), words) for link, words in re.findall(r"<a class='button' href='([^']*)'>([^<]*)</a>", body)]  # noqa: E731
        [(older, _), (refresh, _)] = pages(body)
        self.assertEqual(['Older', 'Refresh'], [words for _, words in pages(body)])
        self.assertEqual(('gardens.php?comscroll=1&refresh=1#gardens', True), (older, refresh.startswith('gardens.php?refresh=1')))
        body = self.show(me, older.split('#')[0])
        self.assertEqual([[f'c{n}' for n in range(9, 2, -1)] + [LINE, 'c2', 'c1', 'c0']], lists(body))
        # From the older page there is no older one, and Newer leads back. Refresh is for a browser without scripts alone.
        self.assertEqual(['Newer', 'Refresh'], [words for _, words in pages(body)])
        self.assertEqual(['Refresh'], [words for _, words in pages(''.join(re.findall(r'(?s)<noscript>(.*?)</noscript>', body)))])
        self.assertEqual([[f'c{n}' for n in range(39, 9, -1)]], lists(self.show(me, pages(body)[0][0].split('#')[0])))

    def test_the_message_of_the_day(self):
        """A popup's talk has the line for a player, none for a visitor."""
        me, you = self.player('LineMotd', laston=self.at(60)), self.account('LineMotdOther')
        self.said('motd', (you, 'a', 90), (you, 'b', 30))
        self.assertEqual(['b', LINE, 'a'], self.talk(me, 'motd.php'))
        self.assertEqual([['b', 'a']], lists(self.page(Client(self.port).request('motd.php'))))

    def test_the_moderators_list_has_one_line(self):
        """Every place is in one list since maintenance task 76, in the order it was said, with one line over the first that is new and
        after the moderator's own last one; until then each place had a list, and a line, of its own."""
        staff, you = self.player('LineStaff', laston=self.at(60), superuser=SU_EDIT_COMMENTS), self.account('LineSaid')
        self.said('gardens', (you, 'g1', 90), (you, 'g2', 30))
        self.says('inn', (you, 'i1', 20))
        self.says('veterans', (you, 'v1', 40), (staff.acctid, 'v2', 30), (you, 'v3', 10))
        self.says('village', (you, 'w1', 90))
        body = self.show(staff, 'moderate.php?op=said')
        self.assertEqual([['g1', 'g2', 'i1', 'v1', 'v2', NEW, 'v3', 'w1']], [[words for words in items if words == NEW or re.fullmatch('[givw][123]', words)] for items in lists(body)])
        self.assertEqual(['g1', NEW, 'g2'], self.talk(staff, 'moderate.php?op=said&area=gardens'))

    def test_a_new_character_has_no_line_over_what_was_said_before(self):
        you = self.account('LineOldHand')
        self.said('gardens', (you, 'long ago', 9000), (you, 'a', 30), (you, 'b', 2))
        client = Client(self.port)
        _, _, body = client.request('create.php')
        status, headers, body = client.request('create.php?op=create', {'csrf_token': CSRF.search(body).group(1), 'name': 'LineNewcomer', 'pass1': PASSWORD, 'pass2': PASSWORD, 'email': '', 'sex': '0'})
        self.assertEqual((303, 'village.php'), (status, headers['Location']), text(body)[:900])
        client.acctid = int(self.query("SELECT acctid FROM accounts WHERE login='LineNewcomer'")[0]['acctid'])
        self.made.append(client.acctid)
        # Who they are is asked on their first page; that is not this test's.
        self.put(client.acctid, race='Human', specialty='MP', lastnewday=self.today)
        self.assertEqual(['b', 'a', 'long ago'], self.talk(client))
        self.says('gardens', (you, 'after that', -1))
        self.assertEqual(['after that', LINE, 'b', 'a', 'long ago'], self.talk(client))

    def test_the_next_sign_in_moves_it(self):
        me, you = self.player('LineTwice', laston=self.at(60)), self.account('LineOften')
        self.said('gardens', (you, 'a', 90), (you, 'b', 40))
        self.assertEqual(['b', LINE, 'a'], self.talk(me))
        # As long as this visit lasts it stands where it did.
        self.assertEqual(['b', LINE, 'a'], self.talk(me))
        # The page just made is the last one before the next sign-in, and all of it was read.
        again, status, _ = self.sign_in('LineTwice', PASSWORD)
        self.assertEqual(303, status)
        again.acctid = me.acctid
        self.assertEqual(['b', 'a'], self.talk(again))
        self.says('gardens', (you, 'c', -1))
        self.assertEqual(['c', LINE, 'b', 'a'], self.talk(again))

    def begin_day(self, client):
        """A new day that is due sends the player there before anything of the talk is printed, and they begin it."""
        self.put(client.acctid, lastnewday='2000-01-01')
        self.allow(client.acctid, 'gardens.php')
        status, headers, body = client.request('gardens.php')
        self.assertEqual((302, 'newday.php'), (status, (headers['Location'] or '').split('?')[0]))
        self.assertNotIn('rz-comment', body)
        body = self.show(client, 'newday.php')
        status, headers, body = client.request(*self.form(body, 'newday.php', newday='normal'))
        self.assertEqual((303, 'newday.php'), (status, headers['Location']), text(body)[:900])
        self.show(client, 'newday.php')

    def test_a_new_day_moves_nothing(self):
        """1.1.2's New ran from recentcomments, which a new day sets to a time long before the last visit's end."""
        me, you = self.player('LineDays', laston=self.at(60)), self.account('LineDaily')
        self.said('gardens', (you, 'a', 90), (you, 'b', 40))
        self.assertEqual(['b', LINE, 'a'], self.talk(me))
        before = self.row(me)
        self.begin_day(me)
        after = self.row(me)
        self.assertEqual((before['lasthit'], self.today), (after['recentcomments'], after['lastnewday'][:10]), 'the new day keeps its own time for the bios')
        self.assertEqual(['b', LINE, 'a'], self.talk(me))
        # The next visit begins with a new day: what the last one read stays read.
        self.put(me.acctid, laston=self.at(20))
        self.says('gardens', (you, 'c', 10))
        again, status, _ = self.sign_in('LineDays', PASSWORD)
        self.assertEqual(303, status)
        again.acctid = me.acctid
        self.begin_day(again)
        self.assertEqual(['c', LINE, 'b', 'a'], self.talk(again))

    def test_a_session_without_that_time_has_none(self):
        """One from before the upgrade, and one of an account that never had a page."""
        me, you = self.player('LineBefore', laston=self.at(60)), self.account('LineBeforeOther')
        self.said('gardens', (you, 'a', 90), (you, 'b', 40))
        self.assertEqual(['b', LINE, 'a'], self.talk(me))
        file = self.sessions / ('sess_' + next(cookie.value for cookie in me.jar if cookie.name.lower().endswith('sessid')))
        older, times = re.subn(rb'last_visit\|s:19:"[^"]*";', b'', file.read_bytes())
        self.assertEqual(1, times)
        file.write_bytes(older)
        self.assertEqual(['b', 'a'], self.talk(me))
        self.assertEqual(['b', 'a'], self.talk(self.player('LineNever', laston=None)))

    # Three places to talk -------------------------------------------------------------------------------------------

    def ways(self, body):
        """The ways out, by what they say: the one beside the title, and any in the menu."""
        beside = re.search(r'<a class="rz-wayout" href="([^"]*)"[^>]* aria-label="([^"]*)">', body)
        return {html.unescape(beside.group(2)): re.sub(r'\?c=[0-9-]+\Z', '', beside.group(1)), **{words: link for words, link in self.menu(body).items() if link in ('village.php', 'inn.php', 'shades.php')}}

    def place(self, client, section, address=None):
        """One of the three pages: its title, its menu's one way out and its parts in their order: (the order, the page)."""
        where, title, heading, label, hint, story, _, _, way, module = PLACES[section]
        body = self.show(client, address or where, title)
        self.assertEqual(way, self.ways(body))
        found = order(body)
        for part, expected, pattern in (('heading', heading, r"<h2 class='rz-talkplace-head'>(.*?)</h2>"), ('label', label, r"<label for='inputinsertcommentary'>(.*?)</label>"),
                                        ('hint', hint, r"<p class='rz-hint'>(.*?)</p>"), ('story', story, r"<div class='rz-daystory'>(.*?)</div>")):
            says = re.findall(pattern, body, re.S)
            self.assertEqual([expected] if part in found else [], [plain(re.sub(r'<br\s*/?>', ' ', words)) for words in says], part)
            # None of it has a color of its own.
            self.assertNotRegex(''.join(says), r'<span|<font', part)
        # Nor does the page round them: nothing is left open over the talk or the story.
        content = re.sub(r'(?s)<!--.*?-->', '', body[body.index('<div class="rz-card rz-content"'):])
        for start in ("<section class='rz-talkplace'>", "<div class='rz-daystory'>"):
            above = content[:content.index(start)] if start in content else ''
            self.assertEqual(above.count('<span'), above.count('</span>'), start)
        self.assertEqual([module] if 'module' in found else [], re.findall(r"<span class='colDkCyan'>(The fixture adds a [a-z]+\.)</span>", body), 'what a module prints keeps its color')
        return found, body

    def test_the_talk_first_and_the_story_whole_under_it(self):
        me, you = self.slayer('PlaceReader', laston=self.at(60)), self.account('PlaceTalker')
        self.does('adds')
        for section, (_, _, _, _, hint, _, _, _, _, module) in PLACES.items():
            for rows, expected in (((), []), (((you, 'Well met.', 90), (you, 'And you.', 30)), [['And you.', LINE, 'Well met.']])):
                with self.subTest(section=section, rows=len(rows)):
                    self.said(section, *rows)
                    found, body = self.place(me, section)
                    self.assertEqual(['anchor', 'heading', 'label', 'box'] + ['hint'] * bool(hint) + ['list'] * bool(rows) + ['foot', 'story'] + ['module'] * bool(module), found)
                    self.assertEqual(expected, lists(body))
                    # No page leads on: Refresh alone, for a browser without scripts.
                    self.assertEqual(['Refresh'], re.findall(r"<a class='button' href='[^']*'>([^<]*)</a>", body))
                    self.assertEqual(1, len(re.findall(r"<noscript><nav class='rz-pager' aria-label='Comment pages'><a class='button' href='[^']*'>Refresh</a></nav></noscript>", body)))
                    # No empty line opens the story.
                    self.assertNotRegex(body, r"<div class='rz-daystory'>\s*<br")

    def test_a_talk_a_module_closes(self):
        """The heading and the short line go with it; the gardens and the club keep their story, the inn has none without it."""
        me = self.slayer('PlaceClosed')
        self.does('adds', 'closes')
        for section, (_, _, _, _, _, _, _, _, _, module) in PLACES.items():
            with self.subTest(section=section):
                self.said(section, (me.acctid, 'Well met.', 90))
                found, body = self.place(me, section)
                self.assertEqual(['story', 'module'] if module else [], found)
                self.assertNotIn('Well met.', body)
                self.assertEqual(section == 'inn', 'You stroll over to a table' not in body and not module)

    def test_an_event_in_the_gardens(self):
        """Its text is first, over the talk, and then there is no story: by the draw, and one that was waiting."""
        me = self.player('PlaceEvent')
        self.does('adds')
        self.said('gardens', (me.acctid, 'Well met.', 90))
        expected = ['event', 'fairy', 'anchor', 'heading', 'label', 'box', 'hint', 'list', 'foot', 'module']
        self.setting('gardenchance', 100)
        self.assertEqual(expected, self.place(me, 'gardens')[0])
        # The pager's links and the talk's own draw none.
        self.assertEqual(expected[2:-1] + ['story', 'module'], self.place(me, 'gardens', 'gardens.php?refresh=1')[0])
        self.setting('gardenchance', 0)
        self.put(me.acctid, specialinc='module:' + FIXTURE)
        self.assertEqual(expected, self.place(me, 'gardens')[0])
        # An event that leads somewhere has the page to itself, as before.
        self.does('leads')
        self.put(me.acctid, specialinc='module:' + FIXTURE)
        self.assertEqual(['event', 'fairy'], order(self.show(me, 'gardens.php', 'The Gardens')))

    def test_a_player_who_may_not_speak(self):
        """Without the box there is no short line."""
        for section, (_, _, _, _, hint, _, size, _, _, module) in PLACES.items():
            with self.subTest(section=section):
                me, you = self.slayer('PlaceMute' + section), self.account('PlaceLoud' + section)
                self.said(section, (you, 'Well met.', 90))
                self.does('adds', 'mutes')
                found, body = self.place(me, section)
                self.assertEqual(['anchor', 'heading', 'muted', 'list', 'foot', 'story'] + ['module'] * bool(module), found)
                # And no box for a reply; the heart and the dots stay.
                self.assertNotIn('rz-post-reply', body)
                self.assertEqual((1, 1), (body.count("value='like:"), body.count("class='rz-post-more'")))
                # Half a page of one's own in a day keeps nobody from the box since maintenance task 96; the limit over time is the only one.
                self.does('adds')
                self.said(section, *((you, f'c{n}', 90) for n in range(size // 2 + 3)), *((me.acctid, f'm{n}', 0) for n in range(size // 2)))
                for address in (None, PLACES[section][0] + ('&' if '?' in PLACES[section][0] else '?') + 'comscroll=1'):
                    found, body = self.place(me, section, address)
                    self.assertEqual(['anchor', 'heading', 'label', 'box'] + ['hint'] * bool(hint) + ['list', 'foot', 'story'] + ['module'] * bool(module), found)
                    self.assertNotRegex(fights.said(body), r'out of posts|exhausted your posts|posts left today')

    def test_who_sees_the_club(self):
        """A dragon slayer, and staff who moderate comments whether they ever slew it or not; to anyone else it is a rock."""
        for login, fields in (('PlaceSlayer', {'dragonkills': 1, 'dragonpoints': 'a:1:{i:0;s:2:"ff";}'}), ('PlaceStaff', {'dragonkills': 0, 'superuser': SU_EDIT_COMMENTS})):
            with self.subTest(login):
                self.assertEqual(['anchor', 'heading', 'label', 'box', 'hint', 'foot', 'story'], self.place(self.player(login, **fields), 'veterans')[0])
        me = self.player('PlaceNew', dragonkills=0)
        self.said('veterans', (me.acctid, 'Not for you.', 30))
        self.does('adds')
        body = self.show(me, 'rock.php', 'Curious Looking Rock')
        self.assertEqual(ROCK, plain(re.sub(r'<br\s*/?>', ' ', re.search(r'<div class="rz-card rz-content"[^>]*>(.*?)</div>', re.sub(r'(?s)<!--.*?-->', '', body), re.S).group(1))))
        self.assertEqual([], order(body))
        self.assertEqual(VILLAGE, self.ways(body))
        # They post nothing there either.
        self.allow(me.acctid, 'rock.php?comment=1')
        self.page(me.request('rock.php?comment=1', {'csrf_token': '0' * 64, 'section': 'veterans', 'insertcommentary': 'Let me in.', 'counter': '1'}), 200, 'Curious Looking Rock')
        self.assertEqual(1, len(self.query('SELECT commentid FROM commentary')))

    def test_every_other_page_of_the_inn_has_its_own_way_out(self):
        me = self.player('PlaceInn')
        self.assertEqual(VILLAGE, self.ways(self.show(me, 'inn.php', "The Boar's Head Inn")))
        # From the barkeep the one way out is the inn (maintenance task 60; until then the village stood too), and from a
        # bribe's page it is him (task 61; until then the inn and the village).
        self.assertEqual(INN, self.ways(self.show(me, 'inn.php?op=bartender', 'Cedrik the Barkeep')))
        bribe = self.ways(self.show(me, 'inn.php?op=bartender&act=bribe', 'Loosen His Tongue'))
        self.assertEqual({'Return to Cedrik': 'inn.php?op=bartender'}, {words: re.sub(r'&amp;c=[0-9-]+\Z', '', link) for words, link in bribe.items()})

    # Posting and deleting -------------------------------------------------------------------------------------------

    def talkform(self, body):
        """The page's one box: (its address, its fields)."""
        found = re.findall(r"<form action=\"([^\"]*)\" method='POST' autocomplete='false' class='rz-talkform'>(.*?)</form>", body, re.S)
        self.assertEqual(1, len(found))
        fields = {name: html.unescape(value) for name, value in re.findall(r"<input type=['\"]hidden['\"] name=['\"]([^'\"]+)['\"] value=['\"]([^'\"]*)['\"]", found[0][1])}
        self.assertEqual({'csrf_token', 'talkline', 'schema', 'counter', 'section'}, set(fields))
        return html.unescape(found[0][0]), fields

    def test_posting_and_deleting_lead_back_to_the_page(self):
        me, staff = self.slayer('PostPlayer', laston=self.at(60)), self.slayer('PostStaff', laston=self.at(60), superuser=SU_EDIT_COMMENTS)
        words = "It's <b>I</b>, `%all`0 of me & you."
        for section, (address, title, _, _, hint, _, _, verb, _, _) in PLACES.items():
            with self.subTest(section=section):
                self.said(section, (staff.acctid, 'Well met.', 30))
                shown = ['anchor', 'heading', 'label', 'box'] + ['hint'] * bool(hint) + ['list', 'foot', 'story']
                action, fields = self.talkform(self.show(me, address, title))
                self.assertEqual(address + ('&' if '?' in address else '?') + 'comment=1', action)
                body = self.page(me.request(action, {**fields, 'insertcommentary': words}), 200, title)
                self.assertEqual((shown, [["It's <b>I</b>, all of me & you.", 'Well met.']]), (order(body), lists(body)))
                self.assertIn("It's &lt;b&gt;I&lt;/b&gt;, <span class='colLtMagenta'>all</span> of me &amp; you.", body)
                self.assertEqual([(section, me.acctid, f':`3{verb}, "`#{words}`3"' if verb else words)],
                                 [(row['section'], int(row['author']), row['comment']) for row in self.query('SELECT * FROM commentary WHERE author=?', [me.acctid])])
                self.assertIn(f"<span class='rz-comment-verb'>{verb}</span>" if verb else 'rz-comment-own', body)
                # What the player posted is their own; to the other it is new.
                body = self.show(staff, address, title)
                self.assertEqual([["It's <b>I</b>, all of me & you.", LINE, 'Well met.']], lists(body))
                # A moderator's "Take It Down" is in everybody else's dots, a button of the page's one form ("Delete", and in their own too, until maintenance task 99): it asks why on a page of its own, whose answer
                # leads back to a page that sends nothing when it is loaded again.
                deletes = re.findall(rf"<button type='submit' form='rz-press-{section}' name='removecomment' value='(\d+)'>Take It Down</button>", body)
                self.assertEqual([str(row['commentid']) for row in self.query('SELECT commentid FROM commentary WHERE author=?', [me.acctid])], deletes)
                to, fields = re.search(rf"(?s)<form id='rz-press-{section}' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", body).groups()
                fields = dict(re.findall(r"""<input type=['"]hidden['"] name=['"]([^'"]+)['"] value=['"]([^'"]*)['"]""", fields))
                self.assertEqual(action, html.unescape(to))
                asked = self.page(staff.request(action, {**fields, 'removecomment': deletes[0]}), 200, 'Take Down a Post')
                self.assertIn("It's &lt;b&gt;I&lt;/b&gt;, <span class='colLtMagenta'>all</span> of me &amp; you.", asked)
                self.assertEqual(2, len(self.query('SELECT commentid FROM commentary')))
                status, headers, _ = staff.request(action, {**fields, 'removecomment': deletes[0], 'why': 'Not here.'})
                back, _, at = headers['Location'].partition('#')
                self.assertEqual((303, address + ('&' if '?' in address else '?') + 'refresh=1', 'rz-talk'), (status, re.sub(r'&c=[0-9-]+\Z', '', back), at))
                body = self.page(staff.request(back), 200, title)
                self.assertEqual((shown, [['Well met.']]), (order(body), lists(body)))
                self.assertEqual(1, len(self.query('SELECT commentid FROM commentary')))

    def test_a_long_run_is_broken_between_letters_and_a_drunk_speaks_in_whole_ones(self):
        """Said as a player says them, sober and drunk: each is stored and shown, and every letter is whole."""
        me = self.slayer('SaysLetters')
        self.query("UPDATE modules SET active=1 WHERE modulename='drinks'")
        letters = lambda line: self.php_eval('require ' + json.dumps(str(ROOT / 'src' / 'autoload.php')) + "; preg_match_all(\\Resurrection\\Security\\MailContent::LETTER," + json.dumps(line, ensure_ascii=False).replace('$', '\\$') + ",$m); echo json_encode($m[0]);")  # noqa: E731
        lines = {'🐉' * 12: '🐉' * 12, 'é' * 30: 'é' * 30, '👩\u200d👩\u200d👧' * 5: '👩\u200d👩\u200d👧' * 5, 'é' * 50: 'é' * 45 + ' ' + 'é' * 5, 'x' * 44 + '`4é': 'x' * 44 + ' `4é', 'w' * 100: 'w' * 45 + ' ' + 'w' * 46 + ' ' + 'w' * 9}
        for drunk in (0, 99):
            self.query("DELETE FROM module_userprefs WHERE modulename='drinks' AND userid=?", [me.acctid])
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('drinks','drunkeness',?,?)", [me.acctid, str(drunk)])
            for n, (line, stored) in enumerate(lines.items()):
                # A drunk's line grows: a shorter one, so that it is still said.
                line = line if not drunk else line[:30] if line[0] != '👩' else line[:20]
                with self.subTest(line[:4], drunk=drunk):
                    self.query('DELETE FROM commentary')
                    self.setting('fixture_fight_seed', n + 1)
                    action, fields = self.talkform(self.show(me, 'gardens.php', 'The Gardens'))
                    body = self.page(me.request(action, {**fields, 'insertcommentary': line}), 200, 'The Gardens')
                    [row] = self.query('SELECT comment FROM commentary')
                    said_ = re.sub(r'^:`3(?:drunkenly )?whispers, "`#|`3"$', '', row['comment'])
                    if not drunk:
                        self.assertEqual(stored, said_)
                    else:
                        self.assertIn('hic', said_)
                        plainly = re.sub(r'\*hic(?:\*hic)*\*| ', '', said_)
                        self.assertEqual([one for one in json.loads(letters(line)) if len(one.encode()) > 1], [one for one in json.loads(letters(plainly)) if len(one.encode()) > 1])
                    self.assertNotIn('\ufffd', body)
                    self.assertEqual(1, len(lists(body)[0]))

    def test_a_line_of_talk_the_game_adds_to_is_cut_to_the_280_letters_that_are_kept(self):
        """The words are cut to 280 letters (maintenance task 96; 200 with the place's verb until then), and the verb stands round them whole."""
        me = self.slayer('SaysAll')
        self.query("UPDATE modules SET active=1 WHERE modulename='drinks'")
        cases = [(0, 'w' * 276), (0, 'é' * 280), (0, '👩\u200d👩\u200d👧' * 54), (0, '`4é' * 5 + 'é' * 265), (0, 'The dragon sleeps under the hill. ' * 7 + 'Bring a long spear.')]
        cases += [(drunk, line[:length]) for drunk in (33, 99) for line in ('She sells seashells by the well, my friend, and I will have one more. ' * 5, 'x' * 280) for length in (210, 260, 279)]
        for n, (drunk, line) in enumerate(cases):
            with self.subTest(drunk=drunk, line=line[:8], length=len(line)):
                self.query('DELETE FROM commentary')
                self.query("DELETE FROM module_userprefs WHERE modulename='drinks' AND userid=?", [me.acctid])
                self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('drinks','drunkeness',?,?)", [me.acctid, str(drunk)])
                self.setting('fixture_fight_seed', n + 1)
                action, fields = self.talkform(self.show(me, 'gardens.php', 'The Gardens'))
                body = self.page(me.request(action, {**fields, 'insertcommentary': line}), 200, 'The Gardens')
                [row] = self.query('SELECT comment FROM commentary')
                # The verb's quotes are round the words, whole.
                said_ = re.fullmatch(r':`3(?:drunkenly )?whispers, "`#(.*)`3"', row['comment'], re.S).group(1)
                self.assertLessEqual(len(said_), 280)
                self.assertGreater(len(said_), 250 if len(line) > 240 else 210)
                if drunk == 0:
                    self.assertTrue(line.replace(' ', '').startswith(said_.replace(' ', '')), row['comment'])
                self.assertNotIn('\ufffd', body)
                self.assertEqual(1, len(lists(body)[0]))

    def test_the_limits_line_in_a_hosts_own_words(self):
        """One line for every place with a talk, with the numbers where the host put them (maintenance task 89b)."""
        me = self.slayer('SaysLimited')
        self.setting('comment_post_limit', 1)
        for english, words in ((None, r'Your comment was not posted: you can post 1 comment in 60 seconds\. Try again in \d+ seconds?\. Nothing was changed\.'),
                               ('Your comment was not posted: you can post %s comment in %s. Try again in %s. Nothing was changed.', r'Wait \d+ seconds?: 1 in 60 seconds is 100% enough\.')):
            if english:
                self.query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES ('en','commentary',?,'Wait %3$s: %1$s in %2$s is 100%% enough.','tests','1')", [english])
            try:
                for section, (address, title, *_) in PLACES.items():
                    with self.subTest(section=section, own=english is not None):
                        self.said(section, (me.acctid, 'Said already.', 0))
                        action, fields = self.talkform(self.show(me, address, title))
                        status, headers, body = me.request(action, {**fields, 'insertcommentary': 'And more.'})
                        self.assertEqual((429, True), (status, 0 < int(headers['Retry-After']) <= 60))
                        self.assertRegex(plain(body[body.index('<h1'):body.index('</main>')]), words)
                        self.assertEqual(['And more.'], re.findall(r'<textarea id="rz-kept-0" readonly[^>]*>\n?(.*?)</textarea>', body))
                        self.assertEqual(1, len(self.query('SELECT commentid FROM commentary')))
            finally:
                self.query("DELETE FROM translations WHERE author='tests'")

    # A host's modules and template ----------------------------------------------------------------------------------

    def test_every_hook_runs_as_often_and_where_it_did(self):
        """What c67f702, the commit before this one, ran on each page, but for gardens and rock, which ran before the talk."""
        me, you = self.slayer('HookReader', laston=self.at(60)), self.account('HookTalker')
        # In the order they ran, which the fixture counts: the box is printed over the posts, and insertcomment still runs after they are made.
        talk = ['blockcommentarea', 'blockcommentarea', 'playerportrait', 'moderate', 'collapse{', 'viewcommentary', 'viewcommentary', 'viewcommentary', 'insertcomment', '}collapse']
        self.does('trace')
        # The last portrait of each page is the player's own, in the frame.
        for section, expected in (('gardens', ['villagenav', *talk, 'gardens', 'playerportrait']), ('veterans', [*talk, 'rock', 'villagenav', 'playerportrait']), ('inn', ['villagenav', *talk, 'playerportrait'])):
            with self.subTest(section=section):
                self.said(section, (you, 'a', 90), (you, 'b', 40), (you, 'c', 30))
                body = self.show(me, PLACES[section][0])
                self.assertEqual([['c', 'b', LINE, 'a']], lists(re.sub(r'<!--ran .*?-->', '', body)))
                ran = [(hook, json.loads(base64.b64decode(given))) for hook, given, _ in sorted(re.findall(r'<!--ran (\S+) (\S+) (\d+)-->', body), key=lambda found: int(found[2]))]
                self.assertEqual(expected, [hook for hook, _ in ran])
                given = {hook: args for hook, args in ran if hook not in ('viewcommentary', 'playerportrait', 'moderate')}
                self.assertEqual({'villagenav': [], 'gardens': [], 'rock': [], 'blockcommentarea': {'section': section}, 'insertcomment': {'section': section},
                                  'collapse{': {'name': 'com-' + section}, '}collapse': []}, {'gardens': [], 'rock': [], **given})
                rows = [args for hook, args in ran if hook == 'viewcommentary']
                self.assertEqual([['commentline']] * 3, [list(args) for args in rows])
                self.assertEqual(['c', 'b', 'a'], [plain(re.search(r"<div class='rz-comment-text'>(.*?)</div>", args['commentline'], re.S).group(1)) for args in rows], 'each comment, and never the line')

    def test_an_older_template_still_gives_whole_pages(self):
        """A host's own copy of the template from before the pages of tasks 47 to 54."""
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            me, you = self.slayer('OldFramed', laston=self.at(60)), self.account('OldFramedToo')
            for section, (address, title, _, _, hint, _, _, _, _, _) in PLACES.items():
                with self.subTest(section=section):
                    self.said(section, (you, 'a', 90), (you, 'b', 30))
                    found, body = self.place(me, section)
                    self.assertEqual(['anchor', 'heading', 'label', 'box'] + ['hint'] * bool(hint) + ['list', 'foot', 'story'], found)
                    self.assertEqual([['b', LINE, 'a']], lists(body))
                    action, fields = self.talkform(body)
                    self.assertEqual([['c', 'b', 'a']], lists(self.page(me.request(action, {**fields, 'insertcommentary': 'c'}), 200, title)))


if __name__ == '__main__':
    unittest.main()
