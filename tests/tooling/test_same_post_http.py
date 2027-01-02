"""The same post in every chat (maintenance task 96; lib/post_view.php, lib/commentary.php), over HTTP as a player without scripts plays it.

- All fourteen places to talk and the four races' villages have the same post, the same box and the same foot.
- Each press at a village, a clan's hall, the Shades, the Message of the Day, Staff Chat and a petition: what it does, where its page opens, that
  the same form sent again and the page loaded again do nothing more, and that no event of the place runs.
- Each refusal: its status, its words, what was typed kept, the way back, and nothing stored.
- Whom a player follows, blocks and reports stands in no kept page, allowed link, address or log.
- What a reader sees with a block; a muted player; one slain or out of the clan since; the 50th reply; 280 letters and 281.
- The chat feed: what an open page is told of a new post, a reply, a like, a post taken down and a block, and of posts it has no business with.
- Daily maintenance leaves what was said in the open.

Who may do what is tests/unit/PostsTest.php's; how the page looks and what its script does is tests/browser/talk.py's. The fixtures are
test_talk_http.py's: its players, its module and its commentary.
"""
import html
import json
import os
import re
import subprocess
import time
import unittest
import urllib.parse

import test_fight_page_http as fights
import test_talk_http as talk
from php_runtime import php_json
from test_account_mail_http import Client, text

ROOT, plain = fights.ROOT, fights.plain
EDIT_COMMENTS, PETITIONS, GAMEMASTER = 16, 8, 67108864
TABLES = ('commentary_likes', 'commentary_reports', 'commentary_taken', 'account_follows', 'account_blocks', 'moderatedcomments', 'clans', 'petitions')
NOTHING = ' Nothing was changed.'
REPLY = 'Your reply was not posted: '
LATE = 'the page you wrote it on is out of date. Go back to it and send it again.'
NEITHER = "You blocked {}. Neither of you sees the other's posts."
BLOCKED = "You blocked this player. Neither of you sees the other's posts."
REPORTED = 'Reported. Staff will look at it.'
HIDDEN = re.compile(r"""<input type=['"]hidden['"] name=['"]([^'"]+)['"] value=['"]([^'"]*)['"]""")


def said(body):
    """What the last press did, over the box: its words, and its button as (what it asks for, its words)."""
    found = re.findall(r"(?s)<div class='rz-boardline' role='status'><span>(.*?)</span>(.*?)</div>", body)
    return [(plain(words), re.findall(r"name='press' value='([^']*)'[^>]*>([^<]*)</button>", button)) for words, button in found]


def line(body, number):
    """One line's own markup on a page, a post with its replies or a reply alone."""
    start = re.search(rf"<li class='rz-comment[^']*' id='rz-line-{number}'>", body)
    if start is None:
        return None
    depth, at = 0, start.start()
    for tag in re.finditer(r'<(/?)li\b', body[at:]):
        depth += -1 if tag[1] else 1
        if depth == 0:
            return body[at:at + tag.start()]
    raise AssertionError('an item without its end')


def row(body, number):
    """The same without the replies under it."""
    return line(body, number).split("<ul class='rz-post-replies'")[0]


def menu(body, number):
    """What a line's dots offer: (name, value, words)."""
    dots = re.search(r"(?s)<details class='rz-post-more'><summary aria-label='More'>.*?</details>", row(body, number))
    return [] if dots is None else [(name, value, html.unescape(words)) for name, value, words in re.findall(r"<button type='submit' form='rz-press-[\w-]+' name='(\w+)' value='([^']*)'>([^<]*)</button>", dots[0])]


def heart(body, number):
    """A line's heart: (whether it is pressed, what it says)."""
    found = re.search(rf"(?s)<button type='submit' form='rz-press-[\w-]+' name='press' value='(like|unlike):{number}' class='rz-post-act( rz-liked)?' aria-pressed='(true|false)'[^>]*>.*?<span class='rz-sr'( hidden)?>Like, </span><span>([^<]*)</span></button>", body)
    if found is None:
        return None
    assert (found[1] == 'unlike') == bool(found[2]) == (found[3] == 'true') and bool(found[4]) == (found[5] == 'Like'), found[0]
    return found[1] == 'unlike', found[5]


class SamePostHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'show'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    for _name in ('at', 'does', 'slayer', 'talkform', 'setUpClass', 'tearDownClass'):
        locals()[_name] = talk.TalkHttpTests.__dict__[_name]
    del _name

    def setUp(self):
        talk.TalkHttpTests.__dict__['setUp'](self)
        self.kept_rows = {table: self.query(f'SELECT * FROM {table}') for table in TABLES}
        self.clear()

    def tearDown(self):
        self.clear()
        for table, kept in self.kept_rows.items():
            for stored in kept:
                self.query(f'INSERT INTO {table} (' + ','.join(f'`{column}`' for column in stored) + ') VALUES (' + ','.join('?' * len(stored)) + ')', list(stored.values()))
        talk.TalkHttpTests.__dict__['tearDown'](self)

    def clear(self):
        for table in TABLES:
            self.query(f'DELETE FROM {table}')

    # Fixtures -------------------------------------------------------------------------------------------------------

    def says(self, section, author, words, minutes=5, parent=0):
        """One more line of a place's talk, and its number."""
        self.query('INSERT INTO commentary (section,author,comment,postdate,parent) VALUES (?,?,?,?,?)', [section, author, words, self.at(minutes), parent])
        return int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])

    def reader(self, login, **fields):
        """A signed-in player with a title before the name, as the game gives one."""
        return self.player(login, name=f'Page {login}', title='Page', **fields)

    def someone(self, login, title='Page', **fields):
        """A player who isn't signed in here, by a title and a name."""
        acctid = self.account(login)
        self.put(acctid, **{'name': f'{title} {login}', 'title': title, 'race': 'Elf', **fields})
        return acctid

    def clan(self):
        self.query("INSERT INTO clans (clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES ('Order of the Post','POST','','We keep the fire.',0,0,'chants')")
        return int(self.query('SELECT MAX(clanid) AS n FROM clans')[0]['n'])

    def petition(self, author):
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,NOW(),0,'[charname] x','','127.0.0.1','post')", [author])
        return int(self.query('SELECT MAX(petitionid) AS n FROM petitions')[0]['n'])

    def stored(self):
        """All that a press could change."""
        return {table: self.query(f'SELECT * FROM {table}') for table in ('commentary', *TABLES)}

    def pairs(self, table, one, other):
        return [(int(found[one]), int(found[other])) for found in self.query(f'SELECT {one},{other} FROM {table} ORDER BY {one},{other}')]

    def press(self, client, body, press, name='press', **more):
        """A button of the talk's one form pressed: the answer, and where it was sent."""
        self.assertRegex(body, rf"<button type='submit' form='rz-press-[\w-]+' name='{name}' value='{re.escape(press)}'", press)
        address, inside = re.search(r"(?s)<form id='rz-press-[\w-]+' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", body).groups()
        address, fields = html.unescape(address), {**dict(HIDDEN.findall(inside)), name: press, **more}
        return client.request(address, fields), address, fields

    def reply(self, client, body, post, words, **more):
        """The box under a post, sent: the answer, where it was sent and what."""
        found = re.search(rf"(?s)<form method='POST' action='([^']*)' autocomplete='off'>((?:(?!</form>).)*name='press' value='reply:{post}'.*?)</form>", body)
        self.assertIsNotNone(found, 'no box for a reply to it')
        address, fields = html.unescape(found[1]), {**dict(HIDDEN.findall(found[2])), 'reply': words, **more}
        return client.request(address, fields), address, fields

    def after(self, client, answer, status=303):
        """The page a press leads back to: (the page, its address without the counter, the place it opens at)."""
        found, headers, body = answer
        self.assertEqual(status, found, text(body)[:900])
        address, _, at = headers['Location'].partition('#')
        return self.page(client.request(address)), re.sub(r'[?&]c=[0-9-]+\Z', '', address), at

    def why(self, client, answer, title='Take Down a Post', **more):
        """The page a moderator's "Take It Down" opens, which asks why (maintenance task 99), answered: the answer to that, where it was sent and what."""
        asks = self.page(answer, 200, title)
        address, inside = re.search(r"(?s)<form class='rz-modask rz-modask-page' method='POST' action=\"([^\"]*)\">(.*?)</form>", asks).groups()
        reason = html.unescape(re.search(r"<input class='input' type='text' id='rz-line-\d+-why' name='why' maxlength='255' autocomplete='off' value=\"([^\"]*)\"", inside)[1])
        address, fields = html.unescape(address), {**dict(HIDDEN.findall(inside)), 'why': reason, **more}
        return client.request(address, fields), address, fields

    def assertRefused(self, answer, status, words, way, kept=None, label=None):
        """A refused press: the frame, the words, what was typed and the way back to the page, which is there."""
        found, headers, body = answer
        self.assertEqual((status, 'no-store'), (found, headers['Cache-Control']), text(body)[:900])
        self.page(answer, status, None)
        self.assertIn(words, plain(body))
        self.assertEqual([] if kept is None else [kept], [html.unescape(typed) for typed in re.findall(r'<textarea id="rz-kept-0" readonly[^>]*>\n(.*?)</textarea>', body, re.S)])
        if kept is not None:
            self.assertIn(label, plain(body))
        link = re.search(r'(?s)<a [^>]*href="([^"]*)"[^>]*>(?:(?!</a>).)*Return to the page', body)
        self.assertIsNotNone(link, 'no way back')
        self.assertEqual(way, re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(link[1])))
        return html.unescape(link[1])

    # Every place ----------------------------------------------------------------------------------------------------

    def enter(self, login, place):
        """A player, or staff, on the page of a place: (the client, its section, its address, its page)."""
        clan = self.clan() if place == 'hall' else 0
        self.query("UPDATE modules SET active=1 WHERE modulename IN ('darkhorse','lodgebook')")
        flags = {'staff chat': EDIT_COMMENTS, 'petition': PETITIONS, 'moderation': EDIT_COMMENTS}.get(place, 0)
        client = self.slayer(login, laston=self.at(60), donation=100, gold=5000, superuser=flags, clanid=clan, clanrank=31 if clan else 0,
                             **({'hitpoints': 0, 'alive': 0} if place == 'shades' else {}), **({'specialinc': 'module:darkhorse'} if place == 'tables' else {}))
        petition = self.petition(client.acctid) if place == 'petition' else 0
        section, address = {
            'village': ('village', 'village.php'), 'inn': ('inn', 'inn.php?op=converse'), 'gardens': ('gardens', 'gardens.php'), 'tables': ('darkhorse', 'forest.php?op=tables'), 'motd': ('motd', 'motd.php'),
            'waiting': ('waiting', 'clan.php?op=waiting'), 'hall': (f'clan-{clan}', 'clan.php'), 'rock': ('veterans', 'rock.php'), 'lodge': ('hunterlodge', 'lodge.php'), 'shades': ('shade', 'shades.php'),
            'tent': ('shade', 'gypsy.php?op=talk'), 'staff chat': ('superuser', 'superuser.php?op=chat'), 'petition': (f'pet-{petition}', f'viewpetition.php?op=view&id={petition}'), 'moderation': ('X', 'moderate.php?op=said'),
        }.get(place) or (place, 'village.php')
        if place.startswith('village-'):
            self.query("UPDATE modules SET active=1 WHERE modulename IN ('cities','racehuman','raceelf','racedwarf','racetroll')")
            race = place.split('-')[1]
            home = self.query('SELECT value FROM module_settings WHERE modulename=? AND setting=?', ['race' + race.lower(), 'villagename'])
            self.put(client.acctid, race=race, location=home[0]['value'] if home else {'Human': 'Romar', 'Elf': 'Glorfindal', 'Dwarf': 'Qexelcrag', 'Troll': 'Glukmoore'}[race])
        if place == 'tent':
            found = re.search(r"(?s)<form[^>]*action=['\"](gypsy\.php\?op=pay[^'\"]*)['\"][^>]*>(.*?)</form>", self.show(client, 'gypsy.php'))
            status, headers, _ = client.request(html.unescape(found[1]), dict(HIDDEN.findall(found[2])))
            self.assertEqual((302, 'gypsy.php?op=talk'), (status, headers['Location']))
        return client, section, address

    PLACES = ('village', 'inn', 'gardens', 'tables', 'motd', 'waiting', 'hall', 'rock', 'lodge', 'shades', 'tent', 'staff chat', 'petition', 'village-Human', 'village-Elf', 'village-Dwarf', 'village-Troll')

    # The public ones, as CLAUDE.md, "The one feed", has them.
    OPEN = ('village', 'inn', 'gardens', 'tables', 'motd', 'waiting', 'village-Human', 'village-Elf', 'village-Dwarf', 'village-Troll')

    HEADINGS = {'inn': ['At the Next Table'], 'gardens': ['In the Gardens'], 'tables': ['Etchings in the Table'], 'motd': ['Commentary'], 'waiting': ['The Waiting Area'], 'hall': ['Clan Mates'], 'rock': ['The Veterans'],
                'lodge': ['Rugged Hunters'], 'shades': ['Lost Souls Lamenting Nearby'], 'tent': ['The Dead'], 'staff chat': [], 'petition': [], **dict.fromkeys(('village', 'village-Human', 'village-Elf', 'village-Dwarf', 'village-Troll'), ['Villagers Talking Nearby'])}

    def test_every_place_has_the_same_post_the_same_box_and_the_same_foot(self):
        you = self.someone('PlaceMaren')
        seen = {}
        for n, place in enumerate(self.PLACES):
            with self.subTest(place=place):
                self.query('DELETE FROM commentary')
                self.query('DELETE FROM commentary_likes')
                me, section, address = self.enter(f'PlaceSame{n}', place)
                post = self.says(section, you, 'The first.', 30)
                answers = [self.says(section, you, 'An answer.', 20, post), self.says(section, me.acctid, 'Mine.', 10, post)]
                game, mine = self.says(section, 0, '/gameA bell.', 8), self.says(section, me.acctid, ':waves.', 7)
                self.query('INSERT INTO commentary_likes (commentid,acctid,likedate) VALUES (?,?,NOW()),(?,?,NOW())', [post, me.acctid, answers[1], you])
                body = self.show(me, address)
                self.assertEqual([['waves.', 'A bell.', 'The first.']], talk.lists(body))
                self.assertEqual({mine: [], game: [], post: ['An answer.', 'Mine.']}, talk.replies(body))
                # A moderator's press, on everybody's line but their own, which has "Take Down" (maintenance task 99; "Delete", on their own too, until then).
                staff = [('removecomment', 'N', 'Take It Down')] if place == 'staff chat' else []
                theirs = [('press', f'follow:{you}', 'Follow PlaceMaren'), ('press', f'block:{you}', 'Block PlaceMaren')]
                strip = lambda found: [(name, 'N' if name == 'removecomment' else value, words) for name, value, words in found]  # noqa: E731
                self.assertEqual([*theirs, ('press', f'report:{post}', 'Report This'), *staff], strip(menu(body, post)))
                self.assertEqual([*theirs, ('press', f'report:{answers[0]}', 'Report This'), *staff], strip(menu(body, answers[0])))
                # One's own, said in the open, can be pinned to one's page (maintenance task 98); nothing said at a closed place can.
                pins = [('press', f'pin:{mine}', 'Pin to Your Page')] if place in self.OPEN else []
                self.assertEqual([*pins, ('press', f'takedown:{mine}', 'Take Down')], strip(menu(body, mine)))
                self.assertEqual(staff, strip(menu(body, game)), "the game's own line has no dots but a moderator's")
                self.assertEqual([(True, '1'), (False, 'Like'), (False, '1'), (False, 'Like'), (False, 'Like')], [heart(body, number) for number in (post, *answers, mine, game)])
                # A bubble and its box under each post, and none under a reply.
                self.assertEqual([1, 0, 0, 1, 1], [row(body, number).count("<details class='rz-post-reply'>") for number in (post, *answers, mine, game)])
                # The box for a reply, and the place's own, have the list of players while a name is written where a name calls somebody: in the open (maintenance task 100).
                names = " data-rz-names='chatfeed.php'" if place in self.OPEN else ''
                self.assertEqual(4 if names else 0, body.count('data-rz-names'))
                self.assertEqual(3, len(re.findall(r"<input type='text' id='rz-reply-\d+' name='reply' maxlength='280'" + names + r"><button type='submit' class='button rz-button-primary' data-rz-once>Reply</button></form>", body)))
                # The box over the posts, the foot under them.
                self.assertRegex(body, r"(?s)<input name='insertcommentary' id='inputinsertcommentary'[^>]* data-rz-preview-limit='280'[^>]*\smaxlength='280'\s*>.*<input type='submit' class='button rz-button-primary' value='Post'>.*<ul class='rz-comments rz-posts'.*<div class='rz-talkfoot'>")
                self.assertEqual(1, body.count("<p class='rz-poweredby'>Powered by <a href='https://bonumark.org/' rel='noopener'>Bonumark Stream</a></p></div>"))
                self.assertNotIn('>Send<', body.replace("value='Send'", '>Send<') if 'petition' not in place else '')
                # Each place has its own heading, and a heading of its page's where it stands alone.
                self.assertEqual(self.HEADINGS[place], re.findall(r"<h2 class='rz-talkplace-head'>([^<]*)</h2>", body))
                # Every portrait and every name of a player leads to their page, from the Message of the Day back to it (maintenance task 98).
                end = '&from=motd' if place == 'motd' else ''
                self.assertEqual([f'bio.php?char={who}{end}' for who in (me.acctid, me.acctid, you, you, you, you, me.acctid, me.acctid)], [html.unescape(link) for link in re.findall(r"<a (?:class='rz-post-face' )?href='(bio\.php[^']*)'", re.search(r"(?s)<ul class='rz-comments rz-posts'.*<div class='rz-talkfoot'>", body)[0])])
                # The same markup at each, but for the place's name, its address and its numbers, what a moderator has more, and the pin, which only what is said in the open has.
                shape = re.search(r"(?s)<li class='rz-comment[^']*' id='rz-line-\d+'>.*</li>(?=</ul>\s*<div class='rz-talkfoot'>)", body)[0]
                for pattern, name in ((re.escape(names) or r'(?!)', ''), (r"<li><button type='submit' form='[^']*' name='removecomment' value='\d+'>Take It Down</button></li>", ''), (r"<li><button type='submit' form='[^']*' name='press' value='pin:\d+'>Pin to Your Page</button></li>", ''), (r"(?<=<a class='rz-post-face' href=')bio\.php[^']*", 'PAGE'), (r"<details class='rz-post-more'><summary aria-label='More'><svg(?:(?!</svg>).)*</svg></summary><ul class='rz-post-menu'></ul></details>", ''),
                                      (r'rz-press-[\w-]+', 'rz-press-S'), (r"name='section' value='[^']*'", 'S'), (r"action='[^']*'", 'A'), (r'value="[0-9a-f]{64}"', 'T'), (r"(?<=rz-line-)\d+|(?<=rz-reply-)\d+|(?<=value='[a-z])([a-z]+):\d+", 'N'),
                                      (r"<(?:a href='bio\.php[^']*'|span) class='(?:rz-plain-link )?rz-comment-name'>(.*?)</(?:a|span)>", 'WHO'), (r"<span class='rz-comment-clan.*?</span></span> ?", ''), (r"<img class='rz-comment-portrait'[^>]*>", 'FACE'), (r"datetime='[^']*'>[^<]*", 'WHEN')):
                    shape = re.sub(pattern, name, shape)
                seen.setdefault(shape, []).append(place)
        self.assertEqual([list(self.PLACES)], list(seen.values()), 'one shape of a post for every place')

    def test_moderations_box_is_the_same_box(self):
        """The fourteenth place shows no posts of its own, and its box speaks at every one."""
        keeper, _, address = self.enter('PlaceKeeper', 'moderation')
        body = self.show(keeper, address)
        self.assertRegex(body, r"(?s)id='inputinsertcommentary'[^>]* data-rz-preview-limit='280'[^>]*\smaxlength='280'[^>]*>.*<select name='section'.*value='Post'>")
        self.assertNotIn('rz-posts', body)
        action, inside = re.search(r"(?s)<form action=\"([^\"]*)\" method='POST' autocomplete='false' class='rz-talkform'>(.*?)</form>", body).groups()
        self.page(keeper.request(html.unescape(action), {**dict(HIDDEN.findall(inside)), 'section': 'inn', 'insertcommentary': 'x' * 280}), 200, 'Moderation')
        self.assertEqual(['inn'], [found['section'] for found in self.query('SELECT section FROM commentary')])

    def test_a_visitor_reads_the_counts_and_has_no_button(self):
        you, other = self.someone('SeenMaren'), self.someone('SeenOther')
        post = self.says('motd', you, 'Saturday.')
        for n in range(3):
            self.says('motd', other, f'Answer {n}.', 4 - n, post)
        quiet = self.says('motd', you, 'Nobody answers.', 1)
        self.query('INSERT INTO commentary_likes (commentid,acctid,likedate) VALUES (?,?,NOW()),(?,?,NOW())', [post, you, post, other])
        visitor = Client(self.port)
        body = self.page(visitor.request('motd.php'))
        self.assertEqual([['Nobody answers.', 'Saturday.']], talk.lists(body))
        self.assertEqual({quiet: [], post: ['Answer 0.']}, talk.replies(body))
        part = body[body.index("<ul class='rz-comments"):body.index("<div class='rz-talkfoot'>")]
        self.assertNotRegex(part, r'<button|<form|<details|data-rz-talk')
        self.assertEqual(['2', '3'], re.findall(r"<span class='rz-post-act'>(?:(?!</span>).)*(?:Like|Reply), </span><span>([^<]*)</span></span>", part))
        self.assertNotIn("class='rz-press'", body)
        # All of them, at an address of their own.
        link = html.unescape(re.search(r"<a class='rz-post-all' href='([^']*)' data-rz-post='\d+'>See All 3 Replies</a>", part)[1])
        self.assertEqual(f'motd.php?replies={post}&refresh=1#rz-line-{post}', link)
        self.assertEqual({quiet: [], post: ['Answer 0.', 'Answer 1.', 'Answer 2.']}, talk.replies(self.page(visitor.request(link.split('#')[0]))))
        # And nothing of theirs is taken.
        before = self.stored()
        for fields in ({'press': f'like:{post}'}, {'press': f'reply:{post}', 'reply': 'Hm.'}, {'press': f'follow:{you}'}):
            self.assertEqual(403, visitor.request('motd.php?comment=1', {**fields, 'section': 'motd', 'csrf_token': '0' * 64})[0])
        self.assertEqual(before, self.stored())

    # The presses ----------------------------------------------------------------------------------------------------

    def test_each_press_at_six_places(self):
        """Without a script: what it does, where the page opens, that the form sent again is answered and does nothing more, and a reload neither."""
        for n, place in enumerate(('village', 'hall', 'shades', 'motd', 'staff chat', 'petition')):
            with self.subTest(place=place):
                self.query('DELETE FROM commentary')
                self.clear()
                you = self.someone(f'PressMaren{n}')
                me, section, address = self.enter(f'PressRowan{n}', place)
                here = address + ('&' if '?' in address else '?')
                hides = place not in ('staff chat', 'petition')
                post, mine = self.says(section, you, 'The first.', 30), self.says(section, me.acctid, 'Mine.', 20)
                body = self.show(me, address)

                # Like, and back.
                answer, sent, fields = self.press(me, body, f'like:{post}')
                self.assertEqual(here + 'comment=1', sent)
                body, back, at = self.after(me, answer)
                self.assertEqual((here + 'refresh=1', f'rz-line-{post}', (True, '1'), []), (back, at, heart(body, post), said(body)))
                self.after(me, me.request(sent, fields))
                self.assertEqual([(post, me.acctid)], self.pairs('commentary_likes', 'commentid', 'acctid'))
                body, _, _ = self.after(me, self.press(me, body, f'unlike:{post}')[0])
                self.assertEqual(((False, 'Like'), []), (heart(body, post), self.pairs('commentary_likes', 'commentid', 'acctid')))

                # A reply, with the place's verb.
                answer, sent, fields = self.reply(me, body, post, 'Well met.')
                body, back, at = self.after(me, answer)
                answered = int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])
                verb = {'hall': 'chants', 'shades': 'despairs'}.get(place)
                self.assertEqual((here + 'refresh=1', f'rz-line-{answered}', []), (back, at, said(body)))
                self.assertEqual({post: ['Well met.'], mine: []}, talk.replies(body))
                self.assertEqual([(section, me.acctid, post, f':`3{verb}, "`#Well met.`3"' if verb else 'Well met.')],
                                 [(r['section'], int(r['author']), int(r['parent']), r['comment']) for r in self.query('SELECT * FROM commentary WHERE commentid=?', [answered])])
                self.assertEqual([verb] if verb else [], re.findall(r"<span class='rz-comment-verb'>([^<]*)</span>", line(body, answered)))
                # The same form again: its token is spent. And the page loaded again sends nothing.
                self.assertRefused(me.request(sent, fields), 409, REPLY + LATE + NOTHING, here + 'refresh=1', 'Well met.', 'Your reply, not posted:')
                body = self.show(me, back)
                self.assertEqual(3, len(self.query('SELECT commentid FROM commentary')))

                # Follow, twice, and Unfollow beside it.
                name = f'PressMaren{n}'
                self.assertEqual([f'follow:{you}', f'block:{you}'], [value for _, value, _ in menu(body, post)][:2])
                answer, sent, fields = self.press(me, body, f'follow:{you}')
                body, back, at = self.after(me, answer)
                self.assertEqual((here + 'refresh=1', 'rz-talk', [(f'You now follow {name}.', [(f'unfollow:{you}', 'Unfollow')])]), (back, at, said(body)))
                self.assertEqual(['Follow ' + name, 'Block ' + name, 'Report This'], [words for _, _, words in menu(body, post)][:3], 'the dots tell nothing')
                again, _, _ = self.after(me, me.request(sent, fields))
                self.assertEqual([(f'You already follow {name}.', [(f'unfollow:{you}', 'Unfollow')])], said(again))
                # A reload of the page says nothing any more, and does nothing.
                self.assertEqual([], said(self.show(me, back)))
                self.assertEqual([(me.acctid, you)], self.pairs('account_follows', 'follower', 'followed'))
                body, _, _ = self.after(me, self.press(me, body, f'unfollow:{you}')[0])
                self.assertEqual(([(f'You no longer follow {name}.', [])], []), (said(body), self.pairs('account_follows', 'follower', 'followed')))

                # Report: a page that asks, then the line over the box.
                answer, sent, fields = self.press(me, body, f'report:{post}')
                asks = self.page(answer, 200, 'Report a Post')
                self.assertEqual([], self.query('SELECT * FROM commentary_reports'), 'the page that asks stores nothing')
                self.assertEqual(('Page ' + name, 'The first.'), tuple(plain(words) for words in re.search(r"(?s)<div class='rz-reported-name'>(.*?)</div><div class='rz-reported-words'>(.*?)</div>", asks).groups()))
                self.assertIn(html.escape(here + 'refresh=1', quote=False), re.search(r"<a class='rz-quietlink' href='([^']*)'>Never mind</a>", asks)[1])
                to, inside = re.search(r"(?s)<form action='([^']*)' method='POST' class='rz-paperform rz-report'>(.*?)</form>", asks).groups()
                fields = {**dict(HIDDEN.findall(inside)), 'reason': 'Rude.'}
                body, back, at = self.after(me, me.request(html.unescape(to), fields))
                self.assertEqual((here + 'refresh=1', 'rz-talk', [(REPORTED, [])]), (back, at, said(body)))
                self.assertRefused(me.request(html.unescape(to), fields), 409, 'You already reported that.' + NOTHING, here + 'refresh=1', 'Rude.', 'Your reason, not sent:')
                self.assertEqual([(post, me.acctid, 'Rude.')], [(int(r['commentid']), int(r['reporter']), r['reason']) for r in self.query('SELECT * FROM commentary_reports')])
                body = self.show(me, address)

                # Block: neither sees the other, but where the staff work together; and Unblock beside it.
                # It takes this player's own follow away. The other's of them stands, and nothing tells them (maintenance task 99; both went until then).
                self.query('INSERT INTO account_follows (follower,followed,followdate) VALUES (?,?,NOW()),(?,?,NOW())', [you, me.acctid, me.acctid, you])
                answer, sent, fields = self.press(me, body, f'block:{you}')
                body, back, at = self.after(me, answer)
                self.assertEqual((here + 'refresh=1', 'rz-talk', [(NEITHER.format(name), [(f'unblock:{you}', 'Unblock')])]), (back, at, said(body)))
                self.assertEqual(([['Mine.']] if hides else [['Mine.', 'The first.']]), talk.lists(body))
                self.after(me, me.request(sent, fields))
                self.assertEqual(([(me.acctid, you)], [(you, me.acctid)]), (self.pairs('account_blocks', 'blocker', 'blocked'), self.pairs('account_follows', 'follower', 'followed')))
                body, _, _ = self.after(me, self.press(me, body, f'unblock:{you}')[0])
                self.assertEqual(([(f'You unblocked {name}.', [])], [['Mine.', 'The first.']], []), (said(body), talk.lists(body), self.pairs('account_blocks', 'blocker', 'blocked')))

                # Take Down: it asks, and then the post goes with what hangs on it.
                self.says(section, you, 'To yours.', 5, mine)
                answer, sent, fields = self.press(me, self.show(me, address), f'takedown:{mine}')
                asks = self.page(answer, 200, 'Your Post')
                self.assertEqual('Take Down Your Post? Mine. 1 reply by others goes with it. Take It Down Cancel', plain(re.search(r"(?s)<section class='rz-ask.*?</section>", asks)[0].replace('</', ' </')))
                self.assertEqual(here + 'refresh=1', html.unescape(re.search(r"<a class='button' href=\"([^\"]*)\">Cancel</a>", asks)[1]))
                self.assertEqual(5, len(self.query('SELECT commentid FROM commentary')) + 1, 'nothing is gone yet')
                to, inside = re.search(r"(?s)<form action=\"([^\"]*)\" method='POST' class='rz-askbar'>(.*?)</form>", asks).groups()
                fields = dict(re.findall(r"""<input type=['"]hidden['"] name=['"]([^'"]+)['"] value=['"]([^'"]*)['"]""", inside))
                body, back, at = self.after(me, me.request(html.unescape(to), fields))
                self.assertEqual((here + 'refresh=1', 'rz-talk', [('Your post is down.', [])], [['The first.']]), (back, at, said(body), talk.lists(body)))
                self.assertRefused(me.request(html.unescape(to), fields), 404, "That was not taken down: it isn't here any more." + NOTHING, here + 'refresh=1')
                body = self.show(me, address)
                asks = self.page(self.press(me, body, f'takedown:{answered}')[0], 200, 'Your Reply')
                self.assertIn('Take Down Your Reply? Well met. Take It Down', plain(asks.replace('</', ' </')))
                fields = dict(HIDDEN.findall(re.search(r"(?s)<form action=\"[^\"]*\" method='POST' class='rz-askbar'>(.*?)</form>", asks)[1]))
                body, _, _ = self.after(me, me.request(html.unescape(to), fields))
                self.assertEqual(([('Your reply is down.', [])], {post: []}), (said(body), talk.replies(body)))
                self.assertEqual([post], [int(r['commentid']) for r in self.query('SELECT commentid FROM commentary')])
                if place == 'petition':
                    self.assertEqual(me.acctid, int(self.query('SELECT closeuserid FROM petitions')[0]['closeuserid']), 'a reply to a note touches the petition, as a note does')
                # Every page of it stood in its own frame: the staff's navigation, or the player's panel.
                self.assertEqual(place in ('staff chat', 'petition'), 'rz-staff' in re.search(r'<body class="([^"]*)"', asks)[1])

    def test_no_event_runs_after_a_press_and_a_press_finds_its_page(self):
        """With an event at every visit to the gardens; and a line of an older page, or one that isn't shown without the rest, is where the page opens."""
        me, you = self.player('BackRowan', laston=self.at(60)), self.someone('BackMaren')
        self.setting('gardenchance', 100)
        lines = [self.says('gardens', you, f'c{n}', 200 - n) for n in range(40)]
        answers = [self.says('gardens', you, f'r{n}', 50 - n, lines[3]) for n in range(4)]
        body = self.show(me, 'gardens.php?comscroll=1&refresh=1')
        self.assertIn('c3', talk.lists(body)[0])
        for press, at, shown in ((f'like:{lines[3]}', lines[3], ['r0']), (f'like:{answers[0]}', answers[0], ['r0'])):
            answer, _, _ = self.press(me, body, press)
            body, back, where = self.after(me, answer)
            self.assertEqual(('gardens.php?comscroll=1&refresh=1', f'rz-line-{at}', shown), (back, where, talk.replies(body)[lines[3]]))
            self.assertNotIn('Something Special!', body)
        # All of them shown stays so, at a like of one of them; a reply that isn't among the shown opens them.
        link = html.unescape(re.search(r"<a class='rz-post-all' href='([^']*)' data-rz-post='\d+'>See All 4 Replies</a>", body)[1])
        self.assertEqual(f'gardens.php?comscroll=1&replies={lines[3]}&refresh=1#rz-line-{lines[3]}', link)
        body = self.page(me.request(link.split('#')[0]))
        self.assertEqual(['r0', 'r1', 'r2', 'r3'], talk.replies(body)[lines[3]])
        body, back, where = self.after(me, self.press(me, body, f'like:{answers[2]}')[0])
        self.assertEqual((f'gardens.php?comscroll=1&replies={lines[3]}&refresh=1', f'rz-line-{answers[2]}', ['r0', 'r1', 'r2', 'r3']), (back, where, talk.replies(body)[lines[3]]))
        body = self.show(me, 'gardens.php?comscroll=1&refresh=1')
        body, back, where = self.after(me, self.reply(me, body, lines[3], 'The fifth.')[0])
        self.assertEqual((f'gardens.php?comscroll=1&replies={lines[3]}&refresh=1', 5), (back, len(talk.replies(body)[lines[3]])))
        # A post that has moved to the next page since.
        body = self.show(me, 'gardens.php?refresh=1')
        last = lines[40 - 30]
        self.assertIsNotNone(line(body, last))
        self.says('gardens', you, 'One more.', 0)
        body, back, where = self.after(me, self.press(me, body, f'like:{last}')[0])
        self.assertEqual(('gardens.php?comscroll=1&refresh=1', f'rz-line-{last}', (True, '1')), (back, where, heart(body, last)))
        self.assertNotIn('Something Special!', body)
        # What the other presses say stands on the page they were made on.
        body, back, where = self.after(me, self.press(me, body, f'follow:{you}')[0])
        self.assertEqual(('gardens.php?comscroll=1&refresh=1', 'rz-talk', 'You now follow BackMaren.'), (back, where, said(body)[0][0]))
        self.assertEqual(0, len(re.findall('Something Special!', self.show(me, 'gardens.php?refresh=1'))))
        # The event is there for who just walks in.
        self.assertIn('Something Special!', self.show(me, 'gardens.php'))

    def test_taking_down_from_the_dots(self):
        """A moderator's "Take It Down": a page asks why, and its answer takes the line down and opens the place where it was, with what was done over the box. Until maintenance task 99 it was "Delete",
        which did it at once and said nothing; a form from then gets the page too."""
        keeper, you = self.player('DotsKeeper', superuser=EDIT_COMMENTS), self.someone('DotsMaren')
        post = self.says('village', you, 'The post.')
        answer, game = self.says('village', you, 'The answer.', 4, post), self.says('village', 0, '/gameA bell.', 3)
        body = self.show(keeper, 'village.php')
        for number, at in ((answer, f'rz-line-{post}'), (game, 'rz-talk'), (post, 'rz-talk')):
            self.assertIn(('removecomment', str(number), 'Take It Down'), menu(body, number))
            pressed, sent, fields = self.press(keeper, body, str(number), 'removecomment')
            before = self.stored()
            pressed, _, answered = self.why(keeper, pressed, 'Take Down a Reply' if number == answer else 'Take Down a Post')
            self.assertEqual("It broke the game's rules.", answered['why'])
            self.assertEqual(len(before['commentary']) - 1, len(self.stored()['commentary']), 'the page that asks takes nothing down')
            body, back, where = self.after(keeper, pressed)
            self.assertEqual(('village.php?refresh=1', at, None), (back, where, line(body, number)))
            self.assertEqual([('Taken down.' + ('' if number == game else ' A letter tells Page DotsMaren why.'), [])], said(body))
        self.assertEqual([], talk.lists(body))
        self.assertEqual([post, answer, game], [int(found['commentid']) for found in self.query('SELECT commentid FROM moderatedcomments ORDER BY commentid')], 'each is in the record')
        for again in (fields, answered):
            self.show(keeper, 'village.php')
            self.assertRefused(keeper.request(sent, again), 404, "That isn't here any more." + NOTHING, 'village.php?refresh=1')
        self.assertEqual(3, len(self.query('SELECT modid FROM moderatedcomments')), 'one that is gone already changes nothing')

    # The refusals ---------------------------------------------------------------------------------------------------

    def test_each_refusal_says_why_and_stores_nothing(self):
        for place, address in (('village', 'village.php'), ('motd', 'motd.php')):
            with self.subTest(place=place):
                self.query('DELETE FROM commentary')
                self.query('DELETE FROM account_blocks')
                me, you = self.player('NoRowan' + place, laston=self.at(60)), self.someone('NoMaren' + place)
                shut, other = self.someone('NoLocked' + place, locked=1), self.someone('NoOther' + place)
                post, mine = self.says(place, you, 'The first.'), self.says(place, me.acctid, 'Mine.')
                under, game, gone = self.says(place, you, 'An answer.', 4, post), self.says(place, 0, '/gameA bell.'), self.says(place, other, 'Going.')
                full = self.says(place, you, 'Full.', 9)
                for n in range(50):
                    self.says(place, other, f'{n}', 8, full)
                body = self.show(me, address)
                self.assertIn('This post has no room for more replies.', plain(row(body, full)))
                self.assertNotIn('rz-post-reply', row(body, full))
                self.query('DELETE FROM commentary WHERE commentid=?', [gone])
                way = address + '?refresh=1'

                def refused(press, status, words, kept=None, label=None, **more):
                    before = self.stored()
                    page = self.show(me, address)
                    to, inside = re.search(r"(?s)<form id='rz-press-[\w-]+' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", page).groups()
                    fields = {**dict(HIDDEN.findall(inside)), 'press': press, **more}
                    if press.startswith('reply:'):
                        fields['action_token'] = re.search(r"name=\"action_token\" value=\"([0-9a-f]{64})\"", page)[1]
                    answer = me.request(html.unescape(to), fields)
                    self.assertRefused(answer, status, words + NOTHING, way, kept, label)
                    self.assertEqual(before, self.stored(), press)
                    return answer

                typed = 'What I had to "say" & <more>: `4red`0.'
                reply = {'label': 'Your reply, not posted:', 'kept': typed, 'reply': typed}
                refused(f'like:{gone}', 404, "That isn't here any more.")
                refused(f'like:{self.says("shade", you, "x")}', 404, "That isn't here any more.")
                for words in ('', '   ', ':', '/me', '`4'):
                    refused(f'reply:{post}', 400, REPLY + 'it is empty.', words if words.strip() else None, 'Your reply, not posted:', reply=words)
                refused(f'reply:{post}', 400, REPLY + "it can't hold line breaks or control characters.", 'One\ntwo', 'Your reply, not posted:', reply='One\ntwo')
                refused(f'reply:{gone}', 404, REPLY + "that post isn't here any more.", **reply)
                refused(f'reply:{under}', 409, REPLY + 'you can reply to a post, not to a reply.', **reply)
                refused(f'reply:{full}', 409, REPLY + 'that post has no room for more replies.', **reply)
                refused(f'takedown:{gone}', 404, "That was not taken down: it isn't here any more.")
                refused(f'takedown:{post}', 403, "That was not taken down: it isn't yours.")
                refused(f'takedown:{post}', 403, "That was not taken down: it isn't yours.", confirmed='1')
                refused(f'report:{gone}', 404, "Your report was not sent: that isn't here any more.")
                refused(f'report:{gone}', 404, "Your report was not sent: that isn't here any more.", 'Rude.', 'Your reason, not sent:', send='1', reason='Rude.')
                refused(f'report:{post}', 400, "Your report was not sent: the reason can't hold line breaks or control characters.", 'One\ntwo', 'Your reason, not sent:', send='1', reason='One\ntwo')
                refused(f'report:{post}', 400, 'Your report was not sent: the reason is longer than 100 letters.', 'é' * 101, 'Your reason, not sent:', send='1', reason='é' * 101)
                refused(f'report:{mine}', 409, "You can't report your own post.")
                refused(f'report:{game}', 409, "That is the game's own line, so there is nobody to report.")
                for press in ('follow', 'block'):
                    refused(f'{press}:4294967000', 404, 'There is no such player here.')
                    refused(f'{press}:{shut}', 404, 'There is no such player here.')
                    refused(f'{press}:{me.acctid}', 409, f"You can't {press} yourself.")
                for press in ('like', 'like:', 'like:0', 'like:01', f'love:{post}', f'like:{post},1', 'follow:99999999999'):
                    refused(press, 400, 'That request cannot be read.')
                # The most of each.
                for n in range(20):
                    self.query("INSERT INTO commentary_reports (commentid,reporter,reason,reportdate,closed) VALUES (?,?,'',NOW(),0)", [900000000 + n, me.acctid])
                refused(f'report:{post}', 409, 'You already have 20 reports waiting for staff, the most you can. Staff read those first.')
                for table, one, other_, date, press, words in (('account_follows', 'follower', 'followed', 'followdate', 'follow', 'You already follow 500 players, the most you can. Unfollow someone first.'),
                                                               ('account_blocks', 'blocker', 'blocked', 'blockdate', 'block', 'You already block 500 players, the most you can. Unblock someone first.')):
                    self.query(f'INSERT INTO {table} ({one},{other_},{date}) VALUES ' + ','.join(['(?,?,NOW())'] * 500), [value for n in range(500) for value in (me.acctid, 800000000 + n)])
                    refused(f'{press}:{you}', 409, words)
                # The limit over time: the chat's own sentence, how long to wait, and what was typed.
                self.setting('comment_post_limit', 1)
                self.says(place, me.acctid, 'Just now.', 0)
                before, page = self.stored(), self.show(me, address)
                answer, _, _ = self.reply(me, page, post, typed)
                self.assertRefused(answer, 429, 'Your comment was not posted: you can post 1 comment in 60 seconds. Try again in ', way, typed, 'Your reply, not posted:')
                self.assertTrue(0 < int(answer[1]['Retry-After']) <= 60)
                self.assertEqual(before, self.stored())
                # A refused reply leaves its page's token as it was: the same page sends it once the wait is over.
                self.setting('comment_post_limit', 100)
                self.allow(me.acctid, address + '?comment=1')
                self.assertEqual(303, self.reply(me, page, post, typed)[0][0])
                # A button of a session's that isn't this one.
                before = self.stored()
                answer, _, _ = self.press(me, self.show(me, address), f'like:{post}', csrf_token='0' * 64)
                self.assertEqual((403, before), (answer[0], self.stored()))
                self.assertEqual(200, me.request(address + '?comment=1&press=like:' + str(post))[0] if place == 'motd' else 200, 'an address presses nothing')
                self.assertEqual(before['commentary_likes'], self.query('SELECT * FROM commentary_likes'))

    def test_a_muted_player_and_one_slain_or_out_of_the_clan_since(self):
        me, you = self.player('SinceRowan', clanid=self.clan(), clanrank=10), self.someone('SinceMaren')
        clan = int(self.query('SELECT MAX(clanid) AS n FROM clans')[0]['n'])
        village, hall = self.says('village', you, 'In the square.'), self.says(f'clan-{clan}', you, 'In the hall.')
        # A module mutes them: no box and no bubble, the module's words in the box's place, and for a reply from a page they had before.
        body = self.show(me, 'village.php')
        self.does('mutes')
        quiet = self.show(me, 'village.php')
        self.assertEqual((1, 0, 0, (False, 'Like')), (plain(quiet).count(talk.MUTED), quiet.count('rz-talkform'), quiet.count('rz-post-reply'), heart(quiet, village)))
        before = self.stored()
        self.show(me, 'village.php')
        answer, _, _ = self.reply(me, body, village, 'Let me speak.')
        self.assertRefused(answer, 403, talk.MUTED + NOTHING, 'village.php?refresh=1', 'Let me speak.', 'Your reply, not posted:')
        self.assertEqual(before, self.stored())
        # They like as ever.
        self.assertEqual((True, '1'), heart(self.after(me, self.press(me, self.show(me, 'village.php'), f'like:{village}')[0])[0], village))
        self.does()
        # Slain while the page was open: the reply is late, the like goes through, and the way back leads the dead to the Shades.
        body = self.show(me, 'village.php')
        self.put(me.acctid, hitpoints=0, alive=0)
        way = self.assertRefused(self.reply(me, body, village, 'I was saying.')[0], 409, REPLY + LATE + NOTHING, 'village.php?refresh=1', 'I was saying.', 'Your reply, not posted:')
        status, headers, _ = me.request(way)
        self.assertEqual((302, 'shades.php'), (status, re.sub(r'\?c=[0-9-]+\Z', '', headers['Location'])))
        self.allow(me.acctid, 'village.php?comment=1')
        self.assertEqual(303, self.press(me, body, f'unlike:{village}' if 'unlike:' in body else f'like:{village}')[0][0])
        self.put(me.acctid, hitpoints=500, alive=1)
        # Out of the clan: what stands in the hall isn't theirs to answer, like or see.
        body = self.show(me, 'clan.php')
        self.put(me.acctid, clanid=0, clanrank=0)
        self.assertRefused(self.reply(me, body, hall, 'Farewell.')[0], 404, REPLY + "that post isn't here any more." + NOTHING, 'clan.php?refresh=1', 'Farewell.', 'Your reply, not posted:')
        self.allow(me.acctid, 'clan.php?comment=1')
        self.assertRefused(self.press(me, body, f'like:{hall}')[0], 404, "That isn't here any more." + NOTHING, 'clan.php?refresh=1')
        # Taken down it can be all the same: a line of their own goes wherever it was said.
        own = self.says(f'clan-{clan}', me.acctid, 'I said this.')
        self.allow(me.acctid, 'village.php')
        body = self.show(me, 'village.php')
        to, inside = re.search(r"(?s)<form id='rz-press-village' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", body).groups()
        self.assertEqual(303, me.request(html.unescape(to), {**dict(HIDDEN.findall(inside)), 'press': f'takedown:{own}', 'confirmed': '1'})[0])
        self.assertEqual([], self.query('SELECT commentid FROM commentary WHERE commentid=?', [own]))

    def test_the_fiftieth_reply_and_what_280_letters_hold(self):
        me, you = self.slayer('FullRowan'), self.someone('FullMaren')
        post = self.says('village', you, 'The post.')
        for n in range(49):
            self.says('village', you, f'{n}', 9, post)
        body, _, _ = self.after(me, self.reply(me, self.show(me, 'village.php'), post, 'The fiftieth.')[0])
        self.assertEqual(50, len(talk.replies(body)[post]))
        self.assertIn('This post has no room for more replies.', plain(row(body, post)))
        # The words are cut to 280 letters, in a post and in a reply, and the place's verb stands round them whole.
        family = '👩‍👩‍👧'
        lines = {'x' * 30 + ' ' + 'word ' * 49 + 'endw': 280, 'x' * 30 + ' ' + 'word ' * 49 + 'endwx': 280, '`4' + 'word ' * 55 + 'end': 280, '`4' + 'word ' * 55 + 'endx': 280, 'word ' * 55 + family: 280, 'word ' * 55 + 'x' + family: 276, '雪 ' * 140: 279}
        for address, section, verb in (('village.php', 'village', ''), ('gardens.php', 'gardens', 'whispers')):
            above = self.says(section, you, 'Say something.')
            for typed, most in lines.items():
                with self.subTest(section=section, typed=typed[-8:], letters=len(typed)):
                    for how in ('post', 'reply'):
                        body = self.show(me, address)
                        if how == 'post':
                            action, fields = self.talkform(body)
                            self.assertEqual(200, me.request(html.unescape(action), {**fields, 'insertcommentary': typed})[0])
                        else:
                            self.assertEqual(303, self.reply(me, body, above, typed)[0][0])
                        stored = self.query('SELECT comment FROM commentary ORDER BY commentid DESC LIMIT 1')[0]['comment']
                        words = re.fullmatch(rf':`3{verb}, "`#(.*)`3"', stored)[1] if verb else stored
                        self.assertEqual(typed.strip()[:most], words, how)

    def test_what_a_reader_with_a_block_sees(self):
        """The count at a bubble, the replies under it and how many go with one's post are what this reader sees, for each reader."""
        me, them = self.player('BlockRowan'), self.player('BlockMaren')
        you, shut = self.someone('BlockOther'), self.someone('BlockLocked', locked=1)
        post = self.says('village', me.acctid, 'Mine.')
        for n, who in enumerate((you, them.acctid, shut, you, me.acctid)):
            self.says('village', who, f'r{n}', 9 - n, post)
        self.query('INSERT INTO account_blocks (blocker,blocked,blockdate) VALUES (?,?,NOW())', [me.acctid, them.acctid])
        for client, seen in ((me, ['r0', 'r3', 'r4']), (them, None)):
            body = self.show(client, 'village.php')
            self.assertEqual([['Mine.']] if seen else [], talk.lists(body))
            if seen:
                self.assertEqual(['r0'], talk.replies(body)[post])
                self.assertIn('See All 3 Replies', plain(line(body, post)))
                self.assertRegex(row(body, post), r"<span class='rz-sr'>Reply, </span><span>3</span></summary>")
                self.assertEqual(seen, talk.replies(self.show(client, f'village.php?replies={post}&refresh=1'))[post])
                asks = self.page(self.press(client, self.show(client, 'village.php'), f'takedown:{post}')[0], 200, 'Your Post')
                self.assertIn('2 replies by others and 1 reply of yours go with it.', plain(asks))
        self.query('DELETE FROM account_blocks')
        self.assertIn('See All 4 Replies', plain(line(self.show(them, 'village.php'), post)))

    # Whom a player follows, blocks and reports ----------------------------------------------------------------------

    def test_nothing_tells_whom_a_player_follows_blocks_or_reports(self):
        """The kept page, the allowed links, the addresses asked for and the logs, compared between two players whom it was done to."""
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        log = self.server_log()
        found = {}
        for who in ('first', 'second'):
            self.query('DELETE FROM commentary')
            me = self.player('Quiet' + who, laston=self.at(60))
            people = {name: self.someone(name + who) for name in ('Anna', 'Bert')}
            lines = {name: self.says('village', acctid, f'By {name}.') for name, acctid in people.items()}
            whom, about = (found_[{'first': 'Anna', 'second': 'Bert'}[who]] for found_ in (people, lines))
            # Whose each number is, so that Anna's is hers on both pages, and every other number the same.
            whose = {**{str(acctid): name for name, acctid in people.items()}, **{str(number): f'by{name}' for name, number in lines.items()}, str(me.acctid): 'me'}
            def mark(markup, whose=whose, who=who):
                markup = re.sub(r'c=[0-9-]+', 'c=N', markup).replace(who, 'WHO')
                return re.sub(r'\d+(?:[.:]\d+)*s?', '0', re.sub(r'(char=|(?:follow|block|like|report|takedown|reply):|rz-line-|rz-reply-|replies=)(\d+)', lambda found_: found_[1] + whose[found_[2]], markup))
            states = []
            start = log.stat().st_size
            body = self.show(me, 'village.php')
            for press in (f'follow:{whom}', f'unfollow:{whom}', f'report:{about}', 'send', f'block:{whom}', f'unblock:{whom}'):
                if press == 'send':
                    to, inside = re.search(r"(?s)<form action='([^']*)' method='POST' class='rz-paperform rz-report'>(.*?)</form>", body).groups()
                    answer = me.request(html.unescape(to), {**dict(HIDDEN.findall(inside)), 'reason': f'About {who}.'})
                else:
                    answer = self.press(me, body, press)[0] if press.split(':')[0] not in ('unfollow', 'unblock') else self.press(me, body, press)[0]
                if answer[0] == 303:
                    body, back, at = self.after(me, answer)
                    self.assertEqual(('village.php?refresh=1', 'rz-talk'), (back, at))
                else:
                    body = self.page(answer)
                stored = self.row(me)
                kept = self.query('SELECT output FROM accounts_output WHERE acctid=?', [me.acctid])[0]['output']
                # Of what a press said nothing is left there, not even the note; of whom a report is about, and its reason, the note.
                self.assertEqual(1 if press.startswith('report') else 0, kept.count('<p class="rz-secret-note">'), press)
                # What the press said, and the reported line, are on the page and not in the kept one.
                self.assertNotRegex(kept, r'rz-boardline|rz-reported|unfollow:|unblock:|You (?:now|no longer|already|un?blocked)|name=.press. value=.report:\d+.><')
                navs = sorted(re.sub(r'c=[0-9-]+', 'c=N', address) for address in self.read(stored['allowednavs']))
                # A blocked player's posts aren't shown, so the page after it can't have them: that is what a block is.
                states.append((press.split(':')[0], [address for address in navs if 'bio.php' not in address], stored['restorepage'].split('&c=')[0], mark(kept) if not press.startswith('block') else ''))
            # Followed, blocked: the same page with the same links as before, but for what was blocked.
            asked = re.findall(r'(?:GET|POST) (\S+)', log.read_text()[start:])
            self.assertGreater(len(asked), 10)
            self.assertNotRegex(' '.join(re.sub(r'[?&]c=[0-9-]+', '', address) for address in asked), rf'follow|block|report|like|(?<!comment=)(?<!refresh=)\b(?:{whom}|{about})\b')
            found[who] = states
            told = ' '.join(json.dumps(self.query(f'SELECT * FROM {table}')) for table in ('debuglog', 'gamelog', 'mail', 'news'))
            self.assertNotIn('Anna' + who, told)
            self.assertNotIn('Bert' + who, told)
        for one, other in zip(found['first'], found['second']):
            self.assertEqual(one, other, one[0])

    def server_log(self):
        """The address of every request the server answered, as an access log has it."""
        return next(path for path in (self.sessions.parent / name for name in ('server.out', 'server.log')) if path.exists())

    def test_a_blocked_players_page(self):
        """For who blocked them it says so, in their own answer and in nothing kept, and Unblock works there."""
        me, you, other = self.player('BioRowan'), self.someone('BioMaren'), self.someone('BioOther')
        self.show(me, 'village.php')
        # Byte for byte: a player's page is a paper since maintenance task 98, and changes nothing of the page that was left.
        left = lambda: (self.query('SELECT output FROM accounts_output WHERE acctid=?', [me.acctid]), self.row(me)['allowednavs'], self.row(me)['restorepage'])  # noqa: E731
        paper = lambda address, title=None: self.page(me.request(address), 200, title)  # noqa: E731
        address, line_ = f'bio.php?char={you}', 'You blocked this player.'
        before = left()
        self.assertNotIn('rz-boardline', paper(address, 'Page BioMaren'))
        self.assertEqual(before, left())
        self.query('INSERT INTO account_blocks (blocker,blocked,blockdate) VALUES (?,?,NOW())', [me.acctid, you])
        body = paper(address, 'Page BioMaren')
        self.assertIn(line_, plain(body))
        self.assertEqual(before, left(), 'neither the kept page nor the links tell')
        # Nobody else's page says so, nor one's own.
        for who in (other, me.acctid):
            self.assertNotIn('rz-boardline', paper(f'bio.php?char={who}'))
        answer, sent, fields = self.press(me, paper(address), f'unblock:{you}')
        self.assertEqual('bio.php', sent)
        status, headers, _ = answer
        self.assertEqual((303, address + '#rz-feed-at'), (status, headers['Location']))
        body = paper(address, 'Page BioMaren')
        self.assertEqual(([('You unblocked BioMaren.', [])], []), (said(body), self.pairs('account_blocks', 'blocker', 'blocked')))
        self.assertNotIn(line_, plain(body))
        self.assertNotIn('rz-boardline', paper(address))
        # Each press that cannot be: not one that is there, oneself, nobody, and a form that is too old.
        for more, status in (({'press': f'follow:{me.acctid}'}, 409), ({'press': f'unblock:{me.acctid}'}, 409), ({'press': 'unblock:4294967000'}, 404), ({'press': f'bless:{you}'}, 400), ({'csrf_token': '0' * 64}, 403)):
            self.assertEqual(status, me.request('bio.php', {**fields, **more})[0], more)
        self.assertEqual(([], []), (self.pairs('account_blocks', 'blocker', 'blocked'), self.pairs('account_follows', 'follower', 'followed')))
        self.assertEqual(before, left())

    # The feed -------------------------------------------------------------------------------------------------------

    def feed(self, client, section, after, posts=(), opened=()):
        """An open page's next question, its ten seconds over."""
        file = self.sessions / ('sess_' + next(cookie.value for cookie in client.jar if cookie.name.lower().endswith('sessid')))
        file.write_bytes(re.sub(rb'commentary_feed_answered\|a:\d+:\{[^}]*\}', b'', file.read_bytes()))
        status, headers, body = client.request(f'chatfeed.php?section={section}&after={after}' + (f'&posts={",".join(map(str, posts))}' if posts else '') + (f'&open={",".join(map(str, opened))}' if opened else ''))
        self.assertEqual((200, 'no-store'), (status, headers['Cache-Control']), body)
        return json.loads(body)

    def test_an_open_page_is_told_of_what_everybody_does(self):
        me, them = self.reader('FeedRowan', laston=self.at(60)), self.reader('FeedMaren', laston=self.at(60))
        first, second = self.says('village', them.acctid, 'The first.', 9), self.says('village', me.acctid, 'The second.', 8)
        mine, theirs = self.show(me, 'village.php'), self.show(them, 'village.php')
        posts = [second, first]
        under = lambda answer, number: next(post['html'] for post in answer['posts'] if post['id'] == number)  # noqa: E731
        answer = self.feed(me, 'village', second, posts)
        self.assertEqual(([], [first, second], [], False), (answer['rows'], [post['id'] for post in answer['posts']], answer['gone'], answer['more']))
        # As the page has it, but for the tokens, which are this session's own.
        for number in posts:
            self.assertEqual(re.search(r"(?s)<div class='rz-post-acts'>.*</div>(?=</div>\Z)", line(mine, number))[0], under(answer, number))
        # A new post of theirs comes whole, with every button; their reply, their like.
        action, fields = self.talkform(theirs)
        self.assertEqual(200, them.request(html.unescape(action), {**fields, 'insertcommentary': 'The third.'})[0])
        theirs = self.show(them, 'village.php')
        theirs, _, _ = self.after(them, self.reply(them, theirs, second, 'An answer.')[0])
        theirs, _, _ = self.after(them, self.press(them, theirs, f'like:{second}')[0])
        answer = self.feed(me, 'village', second, posts)
        [new] = answer['rows']
        third = new['id']
        self.assertEqual(('rz-comment rz-post', [first, second]), (new['class'], [post['id'] for post in answer['posts']]))
        fresh = f"<li class='{new['class']}' id='rz-line-{third}'>{new['html']}</li>"
        self.assertEqual(((False, 'Like'), ['Follow FeedMaren', 'Block FeedMaren', 'Report This']), (heart(fresh, third), [words for _, _, words in menu(fresh, third)]))
        # Its portrait and its name lead to the player's page, as every post's do (maintenance task 98), and the answer names nobody else's.
        self.assertEqual([f'bio.php?char={them.acctid}'] * 2, re.findall(r"href='(bio\.php[^']*)'", new['html']))
        self.assertEqual(((False, '1'), True), (heart(under(answer, second), second), 'An answer.' in under(answer, second)))
        # Its buttons work: pressed from the page that has been open all along.
        answers = int(self.query('SELECT commentid FROM commentary WHERE parent=?', [second])[0]['commentid'])
        self.assertEqual(303, self.press(me, mine.replace("</ul>", fresh + '</ul>', 1), f'like:{third}')[0][0])
        mine = self.show(me, 'village.php')
        box = re.search(rf"(?s)<form method='POST' action='([^']*)' autocomplete='off'>((?:(?!</form>).)*value='reply:{third}'.*?)</form>", new['html'])
        self.assertEqual('village.php?comment=1', html.unescape(box[1]))
        self.assertEqual(303, me.request(html.unescape(box[1]), {**dict(HIDDEN.findall(box[2])), 'reply': 'From an open page.'})[0])
        # Taken down, and a block: each is gone from the other's page, and the names of whom never come.
        self.show(me, 'village.php')
        theirs = self.show(them, 'village.php')
        fields = dict(HIDDEN.findall(re.search(r"(?s)class='rz-askbar'>(.*?)</form>", self.page(self.press(them, theirs, f'takedown:{first}')[0]))[1]))
        self.assertEqual(303, them.request('village.php?comment=1', fields)[0])
        self.assertEqual([first], self.feed(me, 'village', third, [third, second, first])['gone'])
        theirs = self.show(them, 'village.php')
        self.assertEqual(303, self.press(them, theirs, f'block:{me.acctid}')[0][0])
        answer = self.feed(me, 'village', third, [third, second])
        self.assertEqual(([third], [second]), (answer['gone'], [post['id'] for post in answer['posts']]))
        self.assertNotIn('An answer.', under(answer, second))
        self.assertEqual([answers], [int(r['commentid']) for r in self.query('SELECT commentid FROM commentary WHERE commentid=?', [answers])])

    def test_posts_named_from_elsewhere_get_one_answer(self):
        me, you = self.player('AskRowan'), self.someone('AskMaren')
        here, inn, shade = self.says('village', you, 'Here.'), self.says('inn', you, 'At the inn.'), self.says('shade', you, 'Below.')
        under = self.says('village', you, 'An answer.', 4, here)
        self.show(me, 'village.php')
        answer = self.feed(me, 'village', here, [here, inn, shade, under, 4294967000], [inn, shade])
        self.assertEqual(([here], [inn, shade, under, 4294967000], []), ([post['id'] for post in answer['posts']], answer['gone'], answer['rows']))
        self.assertNotRegex(json.dumps(answer), r'At the inn|Below')
        # None named: what is new, and nothing of what is there.
        answer = self.feed(me, 'village', 0)
        self.assertEqual(([here], [], []), ([row_['id'] for row_ in answer['rows']], answer['posts'], answer['gone']))
        # A place whose talk wasn't shown has no answer at all, and neither has "See All" of a post from there.
        self.assertEqual(403, me.request(f'chatfeed.php?section=inn&after=0&posts={inn}')[0])
        self.assertEqual(403, me.request(f'chatfeed.php?section=shade&all={shade}')[0])
        for number in (inn, shade, under, 4294967000):
            self.assertEqual(404, me.request(f'chatfeed.php?section=village&all={number}')[0])
        # See All: every reply under the post, without the ten seconds' wait.
        for n in range(3):
            self.says('village', you, f'r{n}', 3, here)
        for _ in range(2):
            status, _, body = me.request(f'chatfeed.php?section=village&all={here}')
            self.assertEqual((200, here, True), (status, json.loads(body)['id'], all(f'>{words}<' in json.loads(body)['html'] for words in ('An answer.', 'r0', 'r1', 'r2'))))
        self.assertNotIn('rz-post-all', json.loads(body)['html'])

    def test_a_heart_pressed_by_the_script(self):
        me, you = self.player('HeartRowan'), self.someone('HeartMaren')
        post, hidden = self.says('village', you, 'The post.'), self.says('shade', you, 'Below.')
        token = dict(HIDDEN.findall(re.search(r"(?s)<form id='rz-press-village'.*?</form>", self.show(me, 'village.php'))[0]))['csrf_token']
        address = 'chatfeed.php?section=village'
        send = lambda client, **fields: client.request(address, fields)  # noqa: E731
        for press, liked, likes in ((f'like:{post}', True, 1), (f'like:{post}', True, 1), (f'unlike:{post}', False, 0), (f'unlike:{post}', False, 0)):
            status, headers, body = send(me, press=press, csrf_token=token)
            self.assertEqual((200, 'application/json; charset=UTF-8', {'liked': liked, 'likes': likes}), (status, headers['Content-Type'], json.loads(body)))
        before, account = self.stored(), self.row(me)
        for fields, status in (({'press': f'like:{post}'}, 403), ({'press': f'like:{post}', 'csrf_token': '0' * 64}, 403), ({'press': f'like:{hidden}', 'csrf_token': token}, 404), ({'press': 'like:4294967000', 'csrf_token': token}, 404),
                               ({'press': f'takedown:{post}', 'csrf_token': token}, 400), ({'press': f'follow:{you}', 'csrf_token': token}, 400), ({'csrf_token': token}, 400)):
            found, headers, body = send(me, **fields)
            self.assertEqual((status, ['error']), (found, list(json.loads(body))), fields)
        found, headers, _ = send(Client(self.port), press=f'like:{post}', csrf_token=token)
        self.assertEqual((302, 'index.php?op=timeout'), (found, headers['Location']))
        self.assertEqual((before, account), (self.stored(), self.row(me)), 'nothing stored, and the page the player has stays theirs')

    # Daily maintenance ----------------------------------------------------------------------------------------------

    def maintain(self):
        self.query("DELETE FROM settings WHERE setting='maintenance_day' OR setting LIKE 'mh:%'")
        done = subprocess.run([self.php, 'cron.php'], cwd=ROOT, env=dict(os.environ, LOGD_DBCONNECT=str(self.config)), capture_output=True, text=True, timeout=60)
        self.assertEqual('complete', php_json(done, 'cron.php', stderr=False)['maintenance'])

    def test_what_was_said_in_the_open_stays_and_at_closed_places_goes_with_age(self):
        you = self.someone('OldMaren', laston=self.at(0), regdate=self.at(5), level=5)
        public = ['village', 'inn', 'gardens', 'motd', 'waiting', 'darkhorse', 'village-Human', 'village-Elf', 'village-Dwarf', 'village-Troll']
        closed = ['clan-3', 'veterans', 'hunterlodge', 'shade', 'superuser', 'pet-5', 'grassyfield']
        self.setting('update_check', 0)
        for cities in (1, 0):
            for days, gone in ((180, True), (0, False)):
                with self.subTest(cities=cities, days=days):
                    self.setting('expirecontent', days)
                    self.query("UPDATE modules SET active=? WHERE modulename='cities'", [cities])
                    self.query('DELETE FROM commentary')
                    old = {section: self.says(section, you, 'Long ago.', 181 * 1440) for section in public + closed}
                    answers = {section: self.says(section, you, 'And then.', 181 * 1440, old[section]) for section in public + closed}
                    young = {section: self.says(section, you, 'Lately.', 179 * 1440) for section in public + closed}
                    self.maintain()
                    left = {int(r['commentid']) for r in self.query('SELECT commentid FROM commentary')}
                    self.assertEqual({*young.values(), *(lines[section] for lines in (old, answers) for section in (public if gone else public + closed))}, left)


if __name__ == '__main__':
    unittest.main()
