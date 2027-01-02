"""The feed and its button (maintenance task 97; feed.php, lib/feed.php, lib/posts.php, lib/pageparts.php), over HTTP as a player without scripts plays it.

- The button Feed stands on every page that has Mail's, with how many new replies the player has; the kept page and what staff see of it have it without the number.
- The feed, and a player's page opened from it, change nothing of the page the player left, whose next press works.
- A post goes where the player stands, and stands there and in the feed and nowhere else. Nothing said at a closed place shows in the feed.
- Each press on each tab, each refusal with its words kept, a reload after each; the dead, and a line and a reply asked the same questions.
- On Following no address names a post or a player.
- What the page's script is told.

The one rule is tests/unit/PostsTest.php's; how the page looks and what its script does is tests/browser/feed.py's. The fixtures are test_same_post_http.py's.
"""
import base64
import html
import json
import re
import time
import unittest

import test_fight_page_http as fights
import test_same_post_http as same
import test_talk_http as talk
from test_account_mail_http import Client, text

plain, said, line, row, menu, heart = same.plain, same.said, same.line, same.row, same.menu, same.heart
HIDDEN, NOTHING = same.HIDDEN, same.NOTHING
EDIT_COMMENTS, PETITIONS, EDIT_USERS, GROTTO = 16, 8, 64, 0x1fffff
TABS = {'Everyone': 'feed.php', 'Following': 'feed.php?op=following', 'Replies': 'feed.php?op=replies', 'Yours': 'feed.php?op=yours'}
TITLE = "The Crier's Board"
DEAD = "The dead can read and like here. You can post once you're alive again."
LINE, REPLY = 'Your comment was not posted: ', 'Your reply was not posted: '
CLOSED = {'superuser', 'shade', 'veterans', 'hunterlodge'}
# Each page a player can stand on that is a place of its own, and what the feed calls it: the page, its section, its name.
STANDS = {
    'village.php': ('village', 'Degolburg Square'), 'inn.php': ('inn', "The Boar's Head Inn"), 'inn.php?op=converse': ('inn', "The Boar's Head Inn"), 'inn.php?op=bartender': ('inn', "The Boar's Head Inn"),
    'gardens.php': ('gardens', 'The Gardens'), 'clan.php?op=waiting': ('waiting', "The Clans' Waiting Area"), 'forest.php': ('at-forest', 'The Forest'), 'healer.php': ('at-healer', "Healer's Hut"),
    'bank.php': ('at-bank', 'Ye Olde Bank'), 'weapons.php': ('at-weapons', "MightyE's Weaponry"), 'armor.php': ('at-armor', 'Pegasus Armor'), 'stables.php': ('at-stables', "Merick's Stables"),
    'train.php': ('at-training', "Bluspring's Warrior Training"), 'mercenarycamp.php': ('at-mercenaries', 'Mercenary Camp'),
}
# And pages that are no such place: the square of the town.
ELSEWHERE = ('rock.php', 'lodge.php', 'list.php', 'hof.php', 'prefs.php', 'news.php', 'clan.php', 'gypsy.php')
NAMES = {section: name for section, name in STANDS.values()} | {'motd': 'The Message of the Day', 'darkhorse': 'Dark Horse Tavern'}


def button(body):
    """The feed's button in the header: (its number, its words, whether it is gold, whether it is the marked one), or None."""
    found = re.findall(r"(?s)<a href='feed\.php'( aria-current='page')? class='rz-control rz-control-feed (hotmotd|motd)' aria-label='([^']*)' title=\"([^\"]*)\">(.*?)</a>", body)
    assert len(found) <= 1, found
    if not found:
        return None
    here, hot, label, title, inside = found[0]
    assert html.unescape(label) == html.unescape(title) and "<span class='rz-control-label'>Feed</span>" in inside
    number = re.search(r"<span class='rz-badge' aria-hidden='true'>(\d+)</span>", inside)
    return int(number[1]) if number else 0, html.unescape(label), hot == 'hotmotd', bool(here)


def tab(body):
    """The feed's tab at the bottom of a phone: (its number, what it says to a screen reader, whether it is the marked one), or None."""
    bar = re.search(r'(?s)<nav class="rz-tabbar".*?</nav>', body)
    found = re.search(r'(?s)<a class="rz-tab" href="feed\.php"( aria-current="page")?>(.*?)</a>', bar[0]) if bar else None
    if found is None:
        return None
    number = re.search(r"<span class='rz-tabmark' aria-hidden='true'>(\d+)</span>", found[2])
    heard = re.search(r"<span class='rz-sr'>([^<]*)</span>", found[2])
    return int(number[1]) if number else 0, heard[1] if heard else plain(found[2]), bool(found[1])


def both(count, here=False):
    words = 'Feed' if count == 0 else 'Feed: 1 new reply' if count == 1 else f'Feed: {count} new replies'
    return (count, words, count > 0, here), (count, words, here)


def posts(body):
    """The feed's posts in their order: [(the number, the words, its place)]."""
    return [(int(number), plain(words), plain(place).split(' · ')[0]) for number, place, words in
            re.findall(r"(?s)<li class='rz-comment[^']* rz-post' id='rz-line-(\d+)'>.*?<p class='rz-post-from'>(.*?)</p>.*?<div class='rz-comment-text[^']*'>(.*?)</div>", body)]


def numbers(body):
    return [number for number, _, _ in posts(body)]


class FeedHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'foe', 'stored_fight', 'journey', 'row', 'page', 'show', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    for _name in ('at', 'does', 'slayer', 'setUpClass', 'tearDownClass'):
        locals()[_name] = talk.TalkHttpTests.__dict__[_name]
    for _name in ('reader', 'someone', 'clan', 'petition', 'stored', 'pairs', 'press', 'reply', 'why', 'server_log'):
        locals()[_name] = same.SamePostHttpTests.__dict__[_name]
    del _name

    def setUp(self):
        talk.TalkHttpTests.__dict__['setUp'](self)
        self.kept_rows = {table: self.query(f'SELECT * FROM {table}') for table in (*same.TABLES, 'account_feed')}
        self.clear()

    def tearDown(self):
        self.clear()
        for table, kept in self.kept_rows.items():
            for stored in kept:
                self.query(f'INSERT INTO {table} (' + ','.join(f'`{column}`' for column in stored) + ') VALUES (' + ','.join('?' * len(stored)) + ')', list(stored.values()))
        talk.TalkHttpTests.__dict__['tearDown'](self)

    def clear(self):
        for table in (*same.TABLES, 'account_feed', 'commentary'):
            self.query(f'DELETE FROM {table}')

    # Fixtures -------------------------------------------------------------------------------------------------------

    def says(self, section, author, words, minutes=5, parent=0):
        """One more line, as the game stores it, and its number."""
        answered = int(self.query('SELECT author FROM commentary WHERE commentid=?', [parent])[0]['author']) if parent else 0
        self.query('INSERT INTO commentary (section,author,comment,postdate,parent,answered) VALUES (?,?,?,?,?,?)', [section, author, words, self.at(minutes), parent, answered])
        return int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])

    def relate(self, table, *pairs):
        one, other, date = {'account_blocks': ('blocker', 'blocked', 'blockdate'), 'account_follows': ('follower', 'followed', 'followdate')}[table]
        for pair in pairs:
            self.query(f'INSERT INTO {table} ({one},{other},{date}) VALUES (?,?,NOW())', list(pair))

    def open(self, client, address='feed.php', title=TITLE):
        """A page of the feed, or a player's from it, opened by its link alone: it asks no page for leave."""
        return self.page(client.request(address), 200, title)

    def left(self, client):
        """What the page the player left is made of: its links, its address, its kept copy, its event and its fight."""
        stored = self.row(client)
        return {**{name: stored[name] for name in ('allowednavs', 'restorepage', 'specialinc', 'specialmisc', 'badguy', 'location', 'turns', 'hitpoints')},
                'kept': self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid])[0]['output']}

    def after(self, client, answer):
        """The page a press leads back to: (the page, its address)."""
        found, headers, body = answer
        self.assertEqual(303, found, text(body)[:900])
        address, _, at = headers['Location'].partition('#')
        self.assertIn(at, ('', 'rz-feed-at'))
        return self.open(client, address), address

    def box(self, body):
        """The feed's box: (the place it names, its fields)."""
        found = re.findall(r"(?s)<div class='rz-feedbox'><label for='inputinsertcommentary'>Say something from <b>([^<]*)</b></label>\s*<form action=\"feed\.php\" method='POST' autocomplete='false' class='rz-talkform'>(.*?)</form>", body)
        self.assertEqual(1, len(found), plain(body)[:600])
        fields = {name: html.unescape(value) for name, value in re.findall(r"<input type=['\"]hidden['\"] name=['\"]([^'\"]+)['\"] value=['\"]([^'\"]*)['\"]", found[0][1])}
        self.assertEqual({'csrf_token', 'action_token', 'section', 'tab', 'page', 'players'}, set(fields))
        return html.unescape(found[0][0]), fields

    def post(self, client, words, body=None, **more):
        """A line sent from the feed's box: the answer and its fields."""
        _, fields = self.box(body if body is not None else self.open(client))
        fields = {**fields, 'insertcommentary': words, **more}
        return client.request('feed.php', fields), fields

    def assertRefused(self, answer, status, words, way, kept=None, label=None):
        """A refused press in the feed's frame: the words, what was typed and the way back to the tab."""
        found, headers, body = answer
        self.assertEqual((status, 'no-store'), (found, headers['Cache-Control']), text(body)[:900])
        self.page(answer, status, 'Commentary')
        self.assertIn(words, plain(body))
        self.assertEqual([] if kept is None else [kept], [html.unescape(typed) for typed in re.findall(r'<textarea id="rz-kept-0" readonly[^>]*>\n(.*?)</textarea>', body, re.S)])
        if kept is not None:
            self.assertIn(label, plain(body))
        self.assertEqual([way], [html.unescape(link) for link in re.findall(r'<a [^>]*href="([^"]*)"[^>]*>(?:(?!</a>).)*Return to the page', body)])

    def places(self, number):
        """Where a line stands: every section it is stored at."""
        return [(found['section'], found['comment']) for found in self.query('SELECT section,comment FROM commentary WHERE commentid=?', [number])]

    # The button -----------------------------------------------------------------------------------------------------

    def test_the_button_on_every_page_that_has_mails(self):
        me, you, other = self.player('ButtonRowan', superuser=GROTTO), self.someone('ButtonMaren'), self.someone('ButtonOther')
        mine = self.says('inn', me.acctid, 'Mine.')
        for who in (you, other):
            self.says('inn', who, 'An answer.', 4, mine)
        for address, here, staff in (('village.php', False, False), ('mail.php', False, False), ('motd.php', False, False), ('petition.php?op=faq', False, False), ('superuser.php', False, True), ('moderate.php', False, True), ('feed.php', True, False),
                                     ('feed.php?op=yours', True, False), ('feed.php?op=blocked', True, False), (f'bio.php?char={you}&from=feed', False, False)):
            with self.subTest(address=address):
                body = self.show(me, address)
                wanted = both(2, here)
                self.assertEqual((wanted[0], None if staff else wanted[1]), (button(body), tab(body)))
                # The header's first, before Mail's; on a phone the header has Mail alone, and the feed is the tab where Talk was.
                self.assertRegex(body, r"(?s)<div class=\"rz-header-actions\"><a href='feed\.php'(?:(?!</a>).)*</a><a href='mail\.php'")
                if not staff:
                    self.assertNotIn('feed.php', re.search(r'(?s)<div class="rz-phonehead".*?<div class="rz-phonehead-bars"', body)[0])
                    labels = [plain(label) for label in re.findall(r'<span class="rz-tab-label">(.*?)</span></a>', body)]
                    self.assertEqual(('Feed' in labels[0] or 'Feed' in labels[1], True), (True, 'Talk' not in labels))
        # A fight, and a page that refuses.
        fighter = self.player('ButtonFighter')
        self.stored_fight(fighter, 'forest', self.foe(fights.ETTIN, 400, 400))
        self.assertEqual(both(0), (button(body := self.show(fighter, 'forest.php?op=fight')), tab(body)))
        # Not for a visitor.
        visitor = Client(self.port)
        for address in ('home.php', 'motd.php', 'petition.php', 'about.php'):
            self.assertNotIn('feed.php', self.page(visitor.request(address)))

    def test_the_number_is_the_players_alone(self):
        """A block changes it, so neither the kept page nor the staff's view of it has one; the page shown again has the moment's."""
        me, keeper = self.player('NumberRowan'), self.player('NumberStaff', superuser=GROTTO)
        you, other, shut = self.someone('NumberMaren'), self.someone('NumberOther'), self.someone('NumberLocked', locked=1)
        mine = self.says('village', me.acctid, 'Mine.')
        for who in (you, other, shut, me.acctid):
            self.says('village', who, 'An answer.', 4, mine)
        village = self.show(me, 'village.php')
        self.assertEqual(both(2), (button(village), tab(village)))
        self.relate('account_blocks', (me.acctid, you))
        village = self.show(me, 'village.php')
        self.assertEqual(both(1), (button(village), tab(village)))
        kept = self.left(me)['kept']
        self.assertNotRegex(kept, r'(?<!chat)feed\.php|new repl|rz-tabmark')
        marks = {name: base64.b64decode(held).decode() for name, held in re.findall(r'<!--rz-kept-mark:([a-z]+):([A-Za-z0-9+/=]*)-->', kept)}
        self.assertEqual({'feed', 'feedtab', 'mail', 'motd'}, set(marks))
        self.assertEqual(both(0), (button(marks['feed']), tab(f'<nav class="rz-tabbar">{marks["feedtab"]}</nav>')))
        address = f'user.php?op=lasthit&userid={me.acctid}'
        self.allow(keeper.acctid, address)
        status, _, seen = keeper.request(address)
        self.assertEqual((200, *both(0)), (status, button(seen), tab(seen)))
        # Going back shows the number of then, whatever it was.
        self.says('village', other, 'Another.', 1, mine)
        again = self.page(me.request('badnav.php'))
        self.assertEqual(both(2), (button(again), tab(again)))
        self.query('DELETE FROM commentary')
        again = self.page(me.request('badnav.php'))
        self.assertEqual(both(0), (button(again), tab(again)))

    def test_a_template_without_its_place_and_the_safe_frame(self):
        """A host's own copy of the template from before the feed has the button beside Mail's, and its tab made from the part that jumps; so has the safe frame the button."""
        def before(template):
            self.assertEqual((1, 1), (template.count('{feed}'), template.count('href="{link}"{current}')))
            return template.replace('{feed}', '').replace('href="{link}"{current}', 'href="#{target}"')
        with self.older_template('next|place', 4, before):
            me, you = self.player('OldRowan'), self.someone('OldMaren')
            self.says('village', you, 'An answer.', 4, self.says('village', me.acctid, 'Mine.'))
            for address, here in (('village.php', False), ('mail.php', False), ('feed.php', True)):
                body = self.show(me, address)
                self.assertEqual(both(1, here), (button(body), tab(body)))
                self.assertRegex(body, r"(?s)<div class=\"rz-header-actions\"><a href='feed\.php'(?:(?!</a>).)*</a><a href='mail\.php'")
                # The other tabs jump on the page as they did.
                self.assertEqual(['#rz-character', '#rz-more'], re.findall(r'<a class="rz-tab" href="([^"]*)"', body)[-2:])
            self.assertEqual(both(1)[0], button(self.page(me.request('badnav.php'))))
        # Without the line every template must carry it is the safe frame, which has no tabs.
        with self.older_template('next|place', 4, lambda template: template.replace('Phoenix 2:33 LLC</a> Project.', 'Somebody')):
            self.older = False
            me = self.player('SafeRowan')
            for address, here in (('village.php', False), ('feed.php', True)):
                body = self.show(me, address)
                self.assertIn('rz-safe-frame', body)
                self.assertEqual((both(0, here)[0], None), (button(body), tab(body)))
            self.assertEqual(303, self.post(me, 'Said in the safe frame.')[0][0])
        log = self.error_log.read_text()
        self.error_log.write_text('')
        self.assertIn('template', log)

    # A paper --------------------------------------------------------------------------------------------------------

    def test_the_page_the_player_left_is_as_it_was(self):
        """Opened from the village, a fight, an event of the forest and one of the gardens, the Shades and a clan's hall, used, and left again: the page is there, and its next press works."""
        you = self.someone('LeftMaren')
        post = self.says('village', you, 'The first.')
        clan = self.clan()

        def village():
            me = self.slayer('LeftVillage')
            return me, self.show(me, 'village.php')

        def fight():
            me = self.player('LeftFighter', hitpoints=5000, maxhitpoints=5000)
            self.stored_fight(me, 'forest', self.foe(fights.ETTIN, 4000, 4000))
            return me, self.show(me, 'forest.php?op=fight')

        def fairy():
            me = self.slayer('LeftFairy')
            self.query("UPDATE modules SET active=1 WHERE modulename='fairy'")
            self.put(me.acctid, specialinc='module:fairy')
            return me, self.show(me, 'forest.php', 'A Fairy')

        def event():
            me = self.slayer('LeftGardens')
            self.setting('gardenchance', 100)
            body = self.show(me, 'gardens.php')
            self.assertIn('Something Special!', body)
            return me, body

        def shades():
            me = self.slayer('LeftShades', hitpoints=0, alive=0)
            return me, self.show(me, 'shades.php')

        def hall():
            me = self.slayer('LeftHall', clanid=clan, clanrank=10)
            return me, self.show(me, 'clan.php')

        for place in (village, fight, fairy, event, shades, hall):
            with self.subTest(place=place.__name__):
                me, shown = place()
                before = self.left(me)
                for address in (*TABS.values(), 'feed.php?op=blocked', f'bio.php?char={you}&from=feed'):
                    self.open(me, address, None)
                    self.assertEqual(before, self.left(me), address)
                body = self.open(me)
                for press in (f'like:{post}', f'follow:{you}:{post}'):
                    body, _ = self.after(me, self.press(me, body, press)[0])
                    self.assertEqual(before, self.left(me), press)
                if place is not shades:
                    answer, _ = self.post(me, f'Said from {place.__name__}.')
                    self.after(me, answer)
                    self.assertEqual(before, self.left(me), 'a post')
                # Back to it: the same page, and what can be done there is done.
                self.assertIn(('The Game', 'badnav.php'), [(plain(words), link.split('?c=')[0]) for link, words in re.findall(r'(?s)<a class="rz-wayout" href="([^"]*)"[^>]*>(.*?)</a>', body)])
                again = self.page(me.request('badnav.php'))
                self.assertEqual(re.search(r'<h1[^>]*>([^<]*)<', shown)[1], re.search(r'<h1[^>]*>([^<]*)<', again)[1])
                if place is fight:
                    action, fields = next(found for found in self.forms(again) if 'op=fight' in found[0])
                    self.page(me.request(action, fields))
                    self.assertNotEqual(before['badguy'], self.row(me)['badguy'], 'the round was fought')
                elif place is fairy:
                    self.assertEqual('module:fairy', self.row(me)['specialinc'])
                    action, fields = next(found for found in self.forms(again) if 'op=give' in found[0])
                    self.page(me.request(action, fields))
                    self.assertEqual('', self.row(me)['specialinc'], 'the event was answered')
                elif place is event:
                    link = html.unescape(next(link for link in re.findall(r'href="([a-z]+\.php\?c=[^"]*)"', again) if not link.startswith('badnav')))
                    self.assertEqual(200, me.request(link)[0])
                else:
                    action, fields = talk.TalkHttpTests.__dict__['talkform'](self, again)
                    section = fields['section']
                    self.page(me.request(action, {**fields, 'insertcommentary': 'Said at the place itself.'}))
                    self.assertEqual([section], [found['section'] for found in self.query("SELECT section FROM commentary WHERE comment LIKE '%at the place itself%' AND author=?", [me.acctid])], 'the box of the page that was left still posts')

    def forms(self, body):
        found = []
        for tag, inside in re.findall(r'(?s)(<form\b[^>]*>)(.*?)</form>', body):
            action = re.search(r"""action=(["'])(.*?)\1""", tag)
            fields = {name: html.unescape(value) for name, value in re.findall(r"""<input type=['"]hidden['"] name=['"]([^'"]+)['"] value=['"]([^'"]*)['"]""", inside)}
            pressed = re.search(r"""<button[^>]*\bname=(["'])(.*?)\1[^>]*\bvalue=(["'])(.*?)\3""", inside)
            if action:
                found.append((html.unescape(action[2]), {**fields, **({pressed[2]: pressed[4]} if pressed else {})}))
        return found

    def test_a_visitor_and_a_session_that_ran_out(self):
        you = self.someone('OutMaren')
        self.says('village', you, 'The first.')
        visitor = Client(self.port)
        for method in (None, {'insertcommentary': 'Hello?', 'csrf_token': '0' * 64}, {'press': 'like:1', 'section': '__feed__'}):
            status, headers, body = visitor.request('feed.php', method) if method else visitor.request('feed.php')
            self.page((status, headers, body), 403, TITLE)
            self.assertIn("You're signed out. Log in to read the board.", plain(body))
            self.assertRegex(body, r'<a [^>]*href="index\.php"[^>]*>(?:(?!</a>).)*Go to the Login')
            self.assertNotIn('The first.', body)
        self.assertEqual(0, len([cookie for cookie in visitor.jar if cookie.name.lower().endswith('sessid')]), 'no session starts')
        # Signed in, and the time ran out while they wrote: the words are there to copy.
        me = self.player('OutRowan')
        _, fields = self.box(self.open(me))
        self.put(me.acctid, laston='2020-01-01 00:00:00')
        status, _, body = me.request('feed.php', {**fields, 'insertcommentary': 'What I "wrote".'})
        self.assertEqual(403, status, text(body)[:500])
        self.assertIn("You're signed out. Log in to read the board.", plain(body))
        self.assertEqual(['What I "wrote".'], [html.unescape(typed) for typed in re.findall(r'(?s)<textarea id="rz-kept-0" readonly[^>]*>\n(.*?)</textarea>', body)])
        self.assertEqual(1, len(self.query('SELECT commentid FROM commentary')))
        # A reader whose time ran out goes where every page sends them.
        me = self.player('OutReader')
        self.put(me.acctid, laston='2020-01-01 00:00:00')
        status, headers, _ = me.request('feed.php')
        self.assertEqual((303, 'index.php?op=timeout'), (status, headers['Location']))

    # Where a post goes ----------------------------------------------------------------------------------------------

    def test_a_post_goes_where_the_player_stands(self):
        me, reader = self.slayer('StandRowan', clanid=0, gold=5000), self.player('StandMaren')
        self.query("UPDATE modules SET active=1 WHERE modulename='darkhorse'")
        wanted = {**STANDS, **{address: STANDS['village.php'] for address in ELSEWHERE}}
        said_ = {}
        for address, (section, name) in wanted.items():
            with self.subTest(address=address):
                self.show(me, address)
                place, fields = self.box(self.open(me))
                self.assertEqual((name, section), (place, fields['section']))
                answer, _ = self.post(me, f'Said from {address}.')
                body, to = self.after(me, answer)
                number, words, where = posts(body)[0]
                self.assertEqual(('feed.php', f'Said from {address}.', name), (to, words, where))
                # Only a session that was shown the place's box has its verb.
                verb = 'whispers' if section == 'gardens' else None
                self.assertEqual([(section, f':`3{verb}, "`#{words}`3"' if verb else words)], self.places(number))
                said_.setdefault(section, []).append(words)
        # No page at all, and one that isn't the game's.
        for page in ('', 'runmodule.php?module=dag', 'runmodule.php?module=outhouse', 'nowhere.php'):
            self.put(me.acctid, restorepage=page)
            self.assertEqual('Degolburg Square', self.box(self.open(me))[0], page)
        # The tavern, met in the forest and on the road, its games' pages too.
        for page in ('forest.php?op=tavern', 'forest.php?op=tables', 'runmodule.php?module=cities&op=travel', 'runmodule.php?module=game_dice'):
            self.put(me.acctid, restorepage=page, specialinc='module:darkhorse')
            self.assertEqual('darkhorse', self.box(self.open(me))[1]['section'], page)
        self.query("UPDATE modules SET active=0 WHERE modulename='darkhorse'")
        self.put(me.acctid, restorepage='forest.php?op=tavern')
        self.assertEqual('at-forest', self.box(self.open(me))[1]['section'], 'a tavern that is off is no place')
        self.put(me.acctid, specialinc='')
        # Each stands at its place, in the feed, and nowhere else.
        for address, section in (('village.php', 'village'), ('inn.php?op=converse', 'inn'), ('gardens.php', 'gardens'), ('clan.php?op=waiting', 'waiting'), ('motd.php', 'motd')):
            shown = talk.lists(self.show(reader, address))
            self.assertEqual(sorted(said_.get(section, [])), sorted(words for words in (shown[0] if shown else []) if words.startswith('Said from')), section)
        everyone = [words for _, words, _ in posts(self.open(reader))]
        self.assertEqual(sorted(words for all_ in said_.values() for words in all_), sorted(everyone))

    def test_both_towns(self):
        self.query("UPDATE modules SET active=1 WHERE modulename IN ('cities','racehuman','raceelf','racedwarf','racetroll')")
        home = self.query("SELECT value FROM module_settings WHERE modulename='raceelf' AND setting='villagename'")
        elves = home[0]['value'] if home else 'Glorfindal'
        me = self.slayer('TownRowan', race='Elf')
        for town, section, name in (('Degolburg', 'village', 'Degolburg Square'), (elves, 'village-Elf', f'City of {elves}')):
            for address in ('village.php', 'news.php', 'list.php'):
                with self.subTest(town=town, address=address):
                    self.put(me.acctid, location=town)
                    self.show(me, address)
                    place, fields = self.box(self.open(me))
                    self.assertEqual((name, section), (place, fields['section']))
            body, _ = self.after(me, self.post(me, f'Said in {town}.')[0])
            self.assertEqual((f'Said in {town}.', name), posts(body)[0][1:])
            self.put(me.acctid, location=town)
            self.assertEqual([f'Said in {town}.'], talk.lists(self.show(me, 'village.php'))[0])

    def test_a_place_that_was_left_or_closed_since(self):
        me = self.slayer('SinceStand')
        self.show(me, 'inn.php')
        body = self.open(me)
        self.show(me, 'forest.php')
        answer, _ = self.post(me, 'Still at the inn.', body)
        self.assertEqual(('Still at the inn.', "The Boar's Head Inn"), posts(self.after(me, answer)[0])[0][1:])
        # A place that isn't public, however it is asked for, takes nothing, and the words are kept.
        before = self.stored()
        for section in ('shade', 'superuser', 'veterans', 'hunterlodge', 'clan-1', 'pet-1', 'nowhere', '__feed__'):
            self.assertRefused(self.post(me, 'Let me in.', section=section)[0], 409, LINE + same.LATE + NOTHING, 'feed.php', 'Let me in.', 'Your comment, not posted:')
        self.assertRefused(self.post(me, 'Let me in.', section='no place!')[0], 400, 'Invalid comment.', 'feed.php')
        self.assertEqual(before, self.stored())

    # Closed places --------------------------------------------------------------------------------------------------

    def test_nothing_said_at_a_closed_place_shows(self):
        """Not to one who was shown all of them: not in a tab, a count, an answer of the script's or by a number asked for by hand."""
        clan = self.clan()
        me, you = self.player('ShutRowan', superuser=GROTTO, clanid=clan, clanrank=31, donation=100, dragonkills=1, dragonpoints='a:1:{i:0;s:2:"ff";}'), self.someone('ShutMaren', clanid=clan, clanrank=10)
        petition = self.petition(me.acctid)
        self.relate('account_follows', (me.acctid, you))
        places = {'superuser': 'superuser.php?op=chat', 'shade': None, 'veterans': 'rock.php', 'hunterlodge': 'lodge.php', f'clan-{clan}': 'clan.php', f'pet-{petition}': f'viewpetition.php?op=view&id={petition}', 'nowhere': None}
        shut = []
        for section, address in places.items():
            theirs, mine = self.says(section, you, f'Closed, at {section}.', 9), self.says(section, me.acctid, f'Closed too, at {section}.', 8)
            shut += [theirs, mine, self.says(section, you, 'Closed: an answer.', 7, mine)]
            if address:
                self.show(me, address)
        mine, theirs = self.says('village', me.acctid, 'Open, mine.', 6), self.says('inn', you, 'Open, theirs.', 5)
        under = self.says('village', you, 'Open: an answer.', 4, mine)
        self.assertEqual(both(1)[0], button(self.show(me, 'village.php')))
        pages = {name: self.open(me, address) for name, address in TABS.items()}
        self.assertEqual({'Everyone': [theirs, mine], 'Following': [theirs], 'Replies': [mine], 'Yours': [mine]}, {name: numbers(body) for name, body in pages.items()})
        for name, body in pages.items():
            self.assertNotIn('Closed', re.search(r'(?s)<main.*</main>', body)[0], name)
        for tab_ in ('everyone', 'following', 'replies', 'yours'):
            answer = self.feed(me, tab_, 0, [*shut, mine, theirs, under], [*shut, mine])
            self.assertNotIn('Closed', json.dumps(answer))
            self.assertEqual(set(shut) | {under}, set(answer['gone']) & (set(shut) | {under}))
            for number in shut[:3]:
                self.assertEqual(404, self.all(me, tab_, number)[0])
        # Pressed by hand, each is one that isn't there.
        before = self.stored()
        body = pages['Everyone']
        for number in shut:
            self.assertRefused(self.by_hand(me, body, f'like:{number}'), 404, "That isn't here any more." + NOTHING, 'feed.php')
        for what, words, more in (('reply', REPLY + "that post isn't here any more.", {'reply': 'Hm.'}), ('takedown', "That was not taken down: it isn't here any more.", {}), ('report', "Your report was not sent: that isn't here any more.", {}), ('all', "That isn't here any more.", {})):
            for number in shut[:6:5]:
                kept = {'kept': 'Hm.', 'label': 'Your reply, not posted:'} if more else {}
                self.assertRefused(self.by_hand(me, body, f'{what}:{number}', **more), 404, words + NOTHING, 'feed.php', **kept)
        self.assertEqual(before, self.stored())

    def by_hand(self, client, body, press, **more):
        """A press no button of the page has: the answer."""
        inside = re.search(r"(?s)<form id='rz-press-__feed__' class='rz-press' method='POST' action='feed\.php' hidden>(.*?)</form>", body)[1]
        token = re.search(r'name="action_token" value="([0-9a-f]{64})"', body[body.index('rz-posts'):])
        return client.request('feed.php', {**dict(HIDDEN.findall(inside)), 'press': press, **({'action_token': token[1]} if press.startswith('reply') and token else {}), **more})

    # The script's questions -----------------------------------------------------------------------------------------

    def asks(self, client, **fields):
        """A question of the page's script, its ten seconds over."""
        file = self.sessions / ('sess_' + next(cookie.value for cookie in client.jar if cookie.name.lower().endswith('sessid')))
        stored = file.read_bytes()
        file.write_bytes(re.sub(rb'commentary_feed_answered\|a:\d+:\{[^}]*\}', b'', stored))
        token = re.search(rb'csrf\|s:64:"([0-9a-f]{64})"', stored)[1].decode()
        return client.request('chatfeed.php', {'csrf_token': token, **{name: str(value) for name, value in fields.items()}})

    def feed(self, client, tab_, after, named=(), opened=(), told=None, page=1):
        fields = {'feed': tab_, 'page': page, 'after': after, 'posts': ','.join(map(str, named)), 'open': ','.join(map(str, opened)), **({} if told is None else {'told': ','.join(told.get(number, '') for number in named)})}
        status, headers, body = self.asks(client, **fields)
        self.assertEqual((200, 'no-store'), (status, headers['Cache-Control']), body[:400])
        self.length = len(body)
        return json.loads(body)

    def all(self, client, tab_, number):
        return self.asks(client, feed=tab_, all=number)

    def told(self, body):
        found = re.search(r" data-rz-feed-told='([^']*)'", body)[1]
        return {int(number): like for number, like in (one.split(':') for one in found.split(',') if one)}

    def test_an_open_feed_is_told_of_what_everybody_does(self):
        me, them = self.reader('OpenRowan'), self.reader('OpenMaren')
        self.relate('account_follows', (me.acctid, them.acctid))
        first, second = self.says('inn', them.acctid, 'The first.', 9), self.says('village', me.acctid, 'The second.', 8)
        for tab_ in ('everyone', 'following'):
            with self.subTest(tab=tab_):
                body = self.open(me, 'feed.php' if tab_ == 'everyone' else 'feed.php?op=following')
                shown, told = numbers(body), self.told(body)
                self.assertEqual((shown, [second, first] if tab_ == 'everyone' else [first]), (list(told), [n for n in shown if n <= second]))
                newest = max(shown)
                # Nothing new: no post is named, and the answer is small.
                answer = self.feed(me, tab_, newest, shown, told=told)
                self.assertEqual(([], [], [], False), (answer['rows'], answer['posts'], answer['gone'], answer['more']))
                self.assertLess(self.length, 200)
                # A post of theirs comes whole, with its place, every button and the name's link.
                number = numbers(self.after(them, self.post(them, f'New to {tab_}.')[0])[0])[0]
                answer = self.feed(me, tab_, newest, shown, told=told)
                [new] = answer['rows']
                fresh = f"<li class='{new['class']}' id='rz-line-{number}'>{new['html']}</li>"
                self.assertEqual((number, [(number, f'New to {tab_}.', 'Degolburg Square')], ['Follow OpenMaren', 'Block OpenMaren', 'Report This'], (False, 'Like')), (new['id'], posts(fresh), [words for _, _, words in menu(fresh, number)], heart(fresh, number)))
                self.assertEqual([f'bio.php?char={them.acctid}&from=feed'] * 2, [html.unescape(link) for link in re.findall(r"href='([^']*)'[^>]* rel='noreferrer'", new['html'])])
                self.assertIn(">just now</time>", new['html'])
                # As the page itself has it.
                body = self.open(me, 'feed.php' if tab_ == 'everyone' else 'feed.php?op=following')
                self.assertEqual(re.sub(r'<time[^>]*>[^<]*', 'T', line(body, number)), re.sub(r'<time[^>]*>[^<]*', 'T', fresh[:-5]))
                self.assertEqual(self.told(body)[number], new['told'])
                # A heart and a reply: the one post they are on, and no other.
                shown, told = numbers(body), self.told(body)
                self.after(them, self.press(them, self.open(them), f'like:{first}')[0])
                answer = self.feed(me, tab_, number, shown, told=told)
                self.assertEqual([first], [post['id'] for post in answer['posts']])
                told[first] = answer['posts'][0]['told']
                self.after(them, self.reply(them, self.open(them), first, f'To {tab_}.')[0])
                answer = self.feed(me, tab_, number, shown, told=told)
                self.assertEqual(([first], True), ([post['id'] for post in answer['posts']], f'To {tab_}.' in answer['posts'][0]['html']))
                told[first] = answer['posts'][0]['told']
                self.assertEqual([], self.feed(me, tab_, number, shown, told=told)['posts'])
                # Its buttons work, pressed from the page that has been open all along.
                self.assertEqual(303, self.by_hand(me, body, f'like:{number}')[0])
                self.query('DELETE FROM commentary_likes')
                # Taken down, and it is gone.
                asks = self.page(self.press(them, self.open(them), f'takedown:{number}')[0], 200, 'Your Post')
                action, fields = next(found for found in self.forms(asks) if found[1].get('confirmed'))
                self.assertEqual(('feed.php', 303), (action, them.request(action, fields)[0]))
                self.assertEqual([number], self.feed(me, tab_, number, [number, first])['gone'])
        # On Yours and Replies no post comes in, and those shown keep their counts.
        self.says('village', me.acctid, 'Mine, elsewhere.', 0)
        for tab_ in ('yours', 'replies'):
            body = self.open(me, f'feed.php?op={tab_}')
            self.assertEqual([], self.feed(me, tab_, 0, numbers(body), told=self.told(body))['rows'])
        # A block: their posts are gone from the open page, and what they said under others'.
        body = self.open(me)
        self.says('village', them.acctid, 'Under yours.', 0, second)
        answer = self.feed(me, 'everyone', max(numbers(body)), numbers(body), told=self.told(body))
        self.assertIn('Under yours.', json.dumps(answer['posts']))
        self.after(them, self.press(them, self.open(them), f'block:{me.acctid}:{second}')[0])
        answer = self.feed(me, 'everyone', max(numbers(body)), numbers(body), told=self.told(body))
        self.assertEqual(([first], False), (answer['gone'], 'Under yours.' in json.dumps(answer)))

    def test_the_scripts_questions_have_the_places_limits_and_stops(self):
        me, you = self.player('StopRowan'), self.someone('StopMaren')
        post = self.says('village', you, 'The first.')
        for n in range(4):
            self.says('inn', you, f'Answer {n}.', 4, post)
        body = self.open(me)
        # "See All" waits for nothing, and answers every reply.
        status, _, answer = self.all(me, 'everyone', post)
        self.assertEqual((200, 4), (status, json.loads(answer)['html'].count("class='rz-comment-text'")))
        token = re.search(r'name="csrf_token" value="([0-9a-f]{64})"', body)[1]
        fields = {'csrf_token': token, 'feed': 'everyone', 'after': '0'}
        self.assertEqual(200, self.asks(me, feed='everyone', after=0)[0])
        status, headers, _ = me.request('chatfeed.php', fields)
        self.assertEqual((429, True), (status, 0 < int(headers['Retry-After']) <= 10))
        for more, status in (({'csrf_token': '0' * 64}, 403), ({'feed': 'nowhere'}, 400), ({'feed': 'blocked'}, 400), ({'after': 'x'}, 400), ({'posts': '1,x'}, 400), ({'posts': ','.join(str(n) for n in range(1, 102))}, 400), ({'told': 'xyz'}, 400)):
            self.assertEqual(status, self.asks(me, **{**fields, **more})[0], more)
        # Without the page's grant there is no answer, and neither for one whose staff flags changed since.
        self.put(me.acctid, superuser=EDIT_COMMENTS)
        self.assertEqual(403, self.asks(me, feed='everyone', after=0)[0])
        # More than an answer holds: the page says that they wait.
        self.open(me)
        for n in range(26):
            self.says('inn', you, f'Number {n}.', 1)
        self.assertEqual(([], True), (lambda found: (found['rows'], found['more']))(self.feed(me, 'everyone', post)))
        # The dead are told so: their posts have no bubble any more.
        body = self.open(me)
        shown = numbers(body)[:1]
        self.put(me.acctid, hitpoints=0, alive=0)
        answer = self.feed(me, 'everyone', shown[0], shown, told=self.told(body))
        self.assertNotIn('rz-post-reply', answer['posts'][0]['html'])

    # The presses ----------------------------------------------------------------------------------------------------

    def test_each_press_on_each_tab(self):
        """Without a script: what it does, that the same tab opens at the same post, that the form sent again does nothing more, and a reload neither."""
        for n, (name, address) in enumerate(TABS.items()):
            with self.subTest(tab=name):
                self.clear()
                me, you, other = self.reader(f'PressRowan{n}'), self.someone(f'PressMaren{n}'), self.someone(f'PressOther{n}')
                own = name in ('Replies', 'Yours')
                self.relate('account_follows', (me.acctid, you), (me.acctid, other))
                older = [self.says('inn', me.acctid if own else other, f'Older {m}.', 100 - m) for m in range(30)]
                if name == 'Replies':
                    for m, number in enumerate(older):
                        self.says('inn', other, f'Re {m}.', 60 - m, number)
                post = older[2]
                answers = [self.says('inn', who, words, 9, post) for who, words in ((you, 'One.'), (other, 'Two.'), (you, 'Three.'), (me.acctid, 'Four.'))] if name != 'Replies' else [self.says('inn', who, words, 99, post) for who, words in ((me.acctid, 'Two.'), (me.acctid, 'Three.'), (me.acctid, 'Four.'))]
                second = address + ('&' if '?' in address else '?') + 'page=2'
                body = self.open(me, second)
                self.assertIn(post, numbers(body))

                def opened(body, number):
                    """Whether the page opens at this line."""
                    return re.search(rf"id='rz-line-{number}'><span id='rz-feed-at'></span>", body) is not None

                # A heart on the post, and the same form again; then on a reply that isn't shown until "See All" is pressed.
                body, to = self.after(me, (pressed := self.press(me, body, f'like:{post}'))[0])
                self.assertEqual((second, True, (True, '1')), (to, opened(body, post), heart(body, post)))
                self.after(me, me.request(pressed[1], pressed[2]))
                self.assertEqual(1, len(self.pairs('commentary_likes', 'commentid', 'acctid')))
                body, _ = self.after(me, self.press(me, self.open(me, second), f'unlike:{post}')[0])
                self.assertEqual([], self.pairs('commentary_likes', 'commentid', 'acctid'))
                hidden = answers[1]
                self.assertIsNone(line(body, hidden))
                body, to = self.after(me, self.press(me, body, f'all:{post}')[0])
                self.assertEqual((second, True), (to, opened(body, post)))
                body, to = self.after(me, self.press(me, body, f'like:{hidden}')[0])
                self.assertEqual((second, True, (True, '1')), (to, opened(body, hidden), heart(body, hidden)))
                # A reload shows the same, and another page of it nothing of that.
                self.assertTrue(opened(self.open(me, second), hidden))
                self.open(me, address)
                body = self.open(me, second)
                self.assertEqual((False, None), (opened(body, hidden), line(body, hidden)))

                # A reply, with a token that is used once.
                body, to = self.after(me, (sent := self.reply(me, body, post, 'Well met.'))[0])
                mine = int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])
                self.assertEqual((second, True, [('inn', 'Well met.')]), (to, opened(body, mine), self.places(mine)))
                self.assertRefused(me.request(sent[1], sent[2]), 409, REPLY + same.LATE + NOTHING, second, 'Well met.', 'Your reply, not posted:')

                # Follow, from the dots of somebody else's line there: the page opens at the line, with the words over its post.
                who, called = other, f'PressOther{n}'
                at = older[3] if not own else int(self.query('SELECT commentid FROM commentary WHERE author=? AND parent=?', [other, post])[0]['commentid'])
                over = post if own else at
                if name != 'Following':
                    self.query('DELETE FROM account_follows WHERE followed=?', [who])
                body, to = self.after(me, self.press(me, self.whole(me, second, over), f'follow:{who}:{at}')[0])
                words = f'You already follow {called}.' if name == 'Following' else f'You now follow {called}.'
                self.assertEqual((second, [(words, [(f'unfollow:{who}:{at}', 'Unfollow')])]), (to, said(body)))
                self.assertRegex(body, rf"(?s)<li class='rz-feed-said' id='rz-feed-at'>.*?</li><li class='rz-comment[^']* rz-post' id='rz-line-{over}'>")
                self.assertIsNotNone(line(body, at))
                self.assertEqual([], said(self.open(me, second)), 'a reload says nothing any more')
                self.assertIn((me.acctid, who), self.pairs('account_follows', 'follower', 'followed'))

                # A report: a page that asks, then the words.
                asks = self.page(self.press(me, self.whole(me, second, over), f'report:{at}')[0], 200)
                self.assertRegex(asks, r"<a class='rz-quietlink' href='" + re.escape(html.escape(second)) + "'>Never mind</a>")
                action, fields = next(found for found in self.forms(asks) if 'send' in found[1])
                body, to = self.after(me, me.request(action, {**fields, 'reason': 'Rude.'}))
                self.assertEqual((second, [(same.REPORTED, [])], [(at, me.acctid)]), (to, said(body), self.pairs('commentary_reports', 'commentid', 'reporter')))
                self.assertRefused(me.request(action, {**fields, 'reason': 'Rude.'}), 409, 'You already reported that.' + NOTHING, second, 'Rude.', 'Your reason, not sent:')

                # A block: theirs are gone, and the same tab opens where the line stood; and Unblock beside the words.
                body, to = self.after(me, self.press(me, self.whole(me, second, over), f'block:{who}:{at}')[0])
                self.assertEqual([(same.NEITHER.format(called), [(f'unblock:{who}:{at}', 'Unblock')])], said(body))
                self.assertTrue(to.startswith(address))
                self.assertIsNone(line(body, at))
                body, to = self.after(me, self.press(me, body, f'unblock:{who}:{at}')[0])
                self.assertEqual(([(f'You unblocked {called}.', [])], []), (said(body), self.pairs('account_blocks', 'blocker', 'blocked')))
                if name == 'Following':
                    self.relate('account_follows', (me.acctid, who))

                # Take Down, of a reply and, where it is one's own, of a post: the page opens at the post, or at the next older one.
                asks = self.page(self.press(me, self.whole(me, second, post), f'takedown:{mine}')[0], 200, 'Your Reply')
                self.assertRegex(asks, r"<a class='button' href=\"" + re.escape(html.escape(second)) + '">Cancel</a>')
                action, fields = next(found for found in self.forms(asks) if found[1].get('confirmed'))
                body, to = self.after(me, me.request(action, fields))
                self.assertEqual((second, [('Your reply is down.', [])], []), (to, said(body), self.places(mine)))
                self.assertRegex(body, rf"(?s)<li class='rz-feed-said' id='rz-feed-at'>.*?</li><li class='rz-comment[^']* rz-post' id='rz-line-{post}'>")
                self.assertRefused(me.request(action, fields), 404, "That was not taken down: it isn't here any more." + NOTHING, second)
                if name == 'Yours':
                    asks = self.page(self.press(me, self.open(me, second), f'takedown:{post}')[0], 200, 'Your Post')
                    action, fields = next(found for found in self.forms(asks) if found[1].get('confirmed'))
                    body, to = self.after(me, me.request(action, fields))
                    self.assertEqual((second, [('Your post is down.', [])]), (to, said(body)))
                    self.assertRegex(body, rf"(?s)<li class='rz-feed-said' id='rz-feed-at'>.*?</li><li class='rz-comment[^']* rz-post' id='rz-line-{older[1]}'>")

    def whole(self, client, address, post):
        """A page of the feed with every reply to one post on it."""
        body = self.open(client, address)
        return self.after(client, self.press(client, body, f'all:{post}')[0])[0] if f"value='all:{post}'" in body else body

    def test_a_moderators_take_it_down(self):
        """"Delete" until maintenance task 99: a page asks why first, and its answer leads back to the feed."""
        keeper, you = self.player('DeleteKeeper', superuser=EDIT_COMMENTS), self.someone('DeleteMaren')
        post, older = self.says('inn', you, 'The post.', 5), self.says('village', you, 'Another.', 4)
        answer = self.says('inn', you, 'The answer.', 3, post)
        body = self.open(keeper)
        for number, left_ in ((answer, [older, post]), (older, [post]), (post, [])):
            self.assertIn(('removecomment', str(number), 'Take It Down'), menu(body, number))
            asked = self.press(keeper, body, str(number), 'removecomment')[0]
            self.assertEqual(sorted([*left_, number] if number != answer else [*left_, answer]), sorted(int(found['commentid']) for found in self.query('SELECT commentid FROM commentary')), 'nothing is down yet')
            body, to = self.after(keeper, self.why(keeper, asked, 'Take Down a Reply' if number == answer else 'Take Down a Post', why='Not here.')[0])
            self.assertEqual(('feed.php', left_, [('Taken down. A letter tells Page DeleteMaren why.', [])]), (to, numbers(body), said(body)))
        self.assertEqual(sorted([post, older, answer]), [int(found['commentid']) for found in self.query('SELECT commentid FROM moderatedcomments ORDER BY commentid')])

    def test_each_refusal_keeps_what_was_typed(self):
        me, you = self.player('NoRowan'), self.someone('NoMaren')
        post = self.says('inn', you, 'The first.')
        under, full = self.says('inn', you, 'An answer.', 4, post), self.says('village', you, 'Full.', 9)
        for n in range(50):
            self.says('village', you, f'{n}', 8, full)
        gone = 4000000000
        typed = 'What I had to "say" & <more>: `4red`0.'
        for tab_ in ('everyone', 'following'):
            self.relate('account_follows', (me.acctid, you)) if tab_ == 'following' else None
            way = TABS[tab_.capitalize()]
            body = self.open(me, way)
            self.assertIn('This post has no room for more replies.', plain(row(body, full)))
            for press, status, words, more, kept, label in (
                    (f'like:{gone}', 404, "That isn't here any more.", {}, None, None), (f'reply:{post}', 400, REPLY + 'it is empty.', {'reply': ' '}, None, None),
                    (f'reply:{gone}', 404, REPLY + "that post isn't here any more.", {'reply': typed}, typed, 'Your reply, not posted:'), (f'reply:{under}', 409, REPLY + 'you can reply to a post, not to a reply.', {'reply': typed}, typed, 'Your reply, not posted:'),
                    (f'reply:{full}', 409, REPLY + 'that post has no room for more replies.', {'reply': typed}, typed, 'Your reply, not posted:'), (f'takedown:{post}', 403, "That was not taken down: it isn't yours.", {}, None, None),
                    (f'report:{post}', 400, 'Your report was not sent: the reason is longer than 100 letters.', {'send': '1', 'reason': 'é' * 101}, 'é' * 101, 'Your reason, not sent:'), (f'follow:{gone}', 404, 'There is no such player here.', {}, None, None),
                    (f'block:{me.acctid}', 409, "You can't block yourself.", {}, None, None), ('like', 400, 'That request cannot be read.', {}, None, None), (f'like:{post}:x', 400, 'That request cannot be read.', {}, None, None),
                    (f'like:{post}', 400, 'That request cannot be read.', {'section': 'village'}, None, None)):
                with self.subTest(tab=tab_, press=press, words=words):
                    before = self.stored()
                    self.assertRefused(self.by_hand(me, body, press, **more), status, words + NOTHING, way, kept, label)
                    self.assertEqual(before, self.stored())
        # A form that is too old, and a request that asks for nothing.
        answer = self.by_hand(me, body, f'reply:{post}', reply=typed, csrf_token='0' * 64)
        self.assertRefused(answer, 403, 'That form is too old to use. Nothing was sent.', 'feed.php?op=following', typed, 'Your reply, not posted:')
        self.assertEqual(400, me.request('feed.php', {'csrf_token': re.search(r'name="csrf_token" value="([0-9a-f]{64})"', body)[1]})[0])
        # A place's page doesn't take the feed's presses, nor the feed a place's.
        self.allow(me.acctid, 'village.php?comment=1')
        before = self.stored()
        self.assertEqual(400, me.request('village.php?comment=1', {'press': f'like:{post}', 'section': '__feed__', 'csrf_token': re.search(r'name="csrf_token" value="([0-9a-f]{64})"', body)[1]})[0])
        self.assertEqual(before, self.stored())

    # The box --------------------------------------------------------------------------------------------------------

    def test_a_line_from_the_box(self):
        me = self.slayer('BoxRowan')
        body = self.open(me)
        self.assertRegex(body, r"(?s)<input name='insertcommentary' id='inputinsertcommentary'[^>]* data-rz-preview-limit='280'[^>]*\smaxlength='280'\s*>.*<input type='submit' class='button rz-button-primary' value='Post'>.*<nav class='rz-boardtabs rz-feedtabs'.*<ul class='rz-comments rz-posts'.*<div class='rz-talkfoot'>")
        # From another tab, Everyone opens at the top. The same form again does nothing, and keeps the words.
        answer, fields = self.post(me, 'Hello, all.', self.open(me, 'feed.php?op=yours'))
        self.assertEqual('feed.php', answer[1]['Location'])
        body, _ = self.after(me, answer)
        self.assertEqual(['Hello, all.'], [words for _, words, _ in posts(body)])
        self.assertRefused(me.request('feed.php', fields), 409, LINE + same.LATE + NOTHING, 'feed.php?op=yours', 'Hello, all.', 'Your comment, not posted:')
        self.assertEqual(['Hello, all.'], [words for _, words, _ in posts(self.open(me))])
        # The same words twice in a row at a place, and none, are answered as there.
        body, _ = self.after(me, self.post(me, 'Hello, all.')[0])
        self.assertEqual(([('Double post?', [])], 1), (said(body), len(posts(body))))
        for words in ('', '  ', ':', '/me', '`4'):
            body, _ = self.after(me, self.post(me, words)[0])
            self.assertEqual(([('Well, they say silence is a virtue.', [])], 1), (said(body), len(posts(body))), words)
        # 280 letters, and 281 that are cut to them, as at a place.
        for typed in ('x' * 30 + ' ' + 'word ' * 49 + 'endw', 'x' * 30 + ' ' + 'word ' * 49 + 'endwx'):
            number = numbers(self.after(me, self.post(me, typed)[0])[0])[0]
            self.assertEqual([('village', typed[:280])], self.places(number))
            self.says('village', me.acctid, 'Between.')

    def test_the_limit_counts_the_places_and_the_feed_together(self):
        me, you = self.slayer('LimitRowan'), self.someone('LimitMaren')
        self.setting('comment_post_limit', 6)
        self.setting('comment_post_window', 60)
        post = self.says('inn', you, 'The first.')
        body = self.show(me, 'village.php')
        for n in range(2):
            action, fields = talk.TalkHttpTests.__dict__['talkform'](self, body)
            body = self.page(me.request(action, {**fields, 'insertcommentary': f'At the place, {n}.'}))
        for n in range(2):
            self.after(me, self.post(me, f'In the feed, {n}.')[0])
        for n in range(2):
            self.after(me, self.reply(me, self.open(me), post, f'An answer, {n}.')[0])
        before = self.stored()
        words = 'Your comment was not posted: you can post 6 comments in 60 seconds. Try again in '
        page = self.open(me)
        answer, _ = self.post(me, 'The seventh.', page)
        self.assertRefused(answer, 429, words, 'feed.php', 'The seventh.', 'Your comment, not posted:')
        self.assertTrue(0 < int(answer[1]['Retry-After']) <= 60)
        self.assertRefused(self.reply(me, page, post, 'The seventh.')[0], 429, words, 'feed.php', 'The seventh.', 'Your reply, not posted:')
        self.assertEqual(before, self.stored())
        # The same page sends both once the wait is over.
        self.setting('comment_post_limit', 100)
        self.assertEqual(303, self.post(me, 'The seventh.', page)[0][0])
        self.assertEqual(303, self.reply(me, page, post, 'The eighth.')[0][0])

    def test_the_dead_read_and_like(self):
        me, you = self.player('DeadRowan', hitpoints=0, alive=0), self.someone('DeadMaren')
        post = self.says('village', you, 'The first.')
        self.says('village', you, 'An answer.', 4, post)
        self.says('shade', you, 'Said below.')
        for address in TABS.values():
            body = self.open(me, address)
            self.assertEqual((1, 0, 0), (plain(body).count(DEAD), body.count('rz-talkform'), body.count('rz-feedbox')))
            self.assertNotIn('rz-post-reply', body.replace('rz-post-replies', ''))
        body = self.open(me)
        self.assertEqual(([post], 1), (numbers(body), len(re.findall("class='rz-post-act[ ']", row(body, post)))), 'the heart alone')
        body, _ = self.after(me, self.press(me, body, f'like:{post}')[0])
        self.assertEqual((True, '1'), heart(body, post))
        # Slain while the page was open: neither goes, and the words are kept. At the Message of the Day they may answer, and not from here.
        self.put(me.acctid, hitpoints=10, alive=1)
        body = self.open(me)
        self.put(me.acctid, hitpoints=0, alive=0)
        notice = self.says('motd', you, 'A notice.')
        self.show(me, 'motd.php')
        before = self.stored()
        self.assertRefused(self.post(me, 'I was saying.', body)[0], 409, LINE + 'the dead can read and like here.', 'feed.php', 'I was saying.', 'Your comment, not posted:')
        self.assertRefused(self.reply(me, body, post, 'I was saying.')[0], 409, REPLY + 'the dead can read and like here.', 'feed.php', 'I was saying.', 'Your reply, not posted:')
        self.assertRefused(self.by_hand(me, body, f'reply:{notice}', reply='I was saying.'), 409, REPLY, 'feed.php', 'I was saying.', 'Your reply, not posted:')
        self.assertEqual(before, self.stored())

    def test_a_line_and_a_reply_are_asked_the_same_questions(self):
        """Whether a module mutes the player at the place comes first, for a line as for a reply, at the place and in the feed: the module's words, and what was typed."""
        me, you = self.slayer('AskRowan'), self.someone('AskMaren')
        post = self.says('village', you, 'The first.')
        village, feed = self.show(me, 'village.php'), self.open(me)
        self.does('mutes')
        before = self.stored()
        action, fields = talk.TalkHttpTests.__dict__['talkform'](self, village)
        for label, answer, way in (('Your comment, not posted:', lambda: me.request(action, {**fields, 'insertcommentary': 'Let me speak.'}), 'village.php?refresh=1'),
                                   ('Your reply, not posted:', lambda: self.reply(me, village, post, 'Let me speak.')[0], 'village.php?refresh=1'),
                                   ('Your comment, not posted:', lambda: self.post(me, 'Let me speak.', feed)[0], 'feed.php'), ('Your reply, not posted:', lambda: self.reply(me, feed, post, 'Let me speak.')[0], 'feed.php')):
            with self.subTest(label=label, way=way):
                if way != 'feed.php':
                    self.allow(me.acctid, action)
                found, headers, body = answer()
                self.page((found, headers, body), 403, 'Commentary')
                self.assertIn(talk.MUTED + NOTHING, plain(body))
                self.assertEqual(['Let me speak.'], re.findall(r'(?s)<textarea id="rz-kept-0" readonly[^>]*>\n(.*?)</textarea>', body))
                self.assertIn(label, plain(body))
                self.assertEqual(before, self.stored())
        # The feed has the module's words in the box's place, and a count for a bubble, as the place has.
        self.says('village', you, 'An answer.', 1, post)
        body = self.open(me)
        self.assertEqual((1, 0), (plain(body).count(talk.MUTED), body.count('rz-talkform')))
        self.assertNotIn("<details class='rz-post-reply'>", body)
        self.does()
        # The pages that were open still send, once nobody mutes them.
        self.allow(me.acctid, action)
        self.assertEqual(200, me.request(action, {**fields, 'insertcommentary': 'I may.'})[0])
        self.assertEqual(303, self.post(me, 'I may here.', feed)[0][0])
        self.assertEqual(303, self.reply(me, feed, post, 'And so.')[0][0])

    # The lists ------------------------------------------------------------------------------------------------------

    def test_the_tabs_and_their_pages(self):
        me, you, other = self.player('ListRowan'), self.someone('ListMaren'), self.someone('ListOther')
        quiet = {'Everyone': '"Quiet day," Barnaby says, and sounds a little disappointed.', 'Following': '"Nobody you\'re listening for yet," Barnaby says. "Find a name you like on the board and follow it. I\'ll do the shouting."',
                 'Replies': 'Nobody has replied to your posts yet.', 'Yours': "You haven't said anything in the open yet."}
        for name, address in TABS.items():
            body = self.open(me, address)
            self.assertIn(quiet[name], plain(body), name)
            self.assertEqual(name == 'Everyone', 'A tall oak board stands at the edge of the square' in plain(body))
            self.assertEqual([name], [plain(words) for words in re.findall(r"<a class='button' href='[^']*' aria-current='page'>(.*?)</a>", body)])
            self.assertRegex(body, r"<a href=\"feed\.php\?op=blocked\">Players You Blocked</a>")
            self.assertRegex(body, r'<div class="rz-scene"><img class="rz-scene-img" src="assets/scenes/board\.')
        self.relate('account_follows', (me.acctid, you), (me.acctid, other))
        self.assertIn(quiet['Everyone'], plain(self.open(me, TABS['Following'])))
        lines = [self.says(('village', 'inn', 'at-forest')[n % 3], (me.acctid, you, other)[n % 3], f'c{n}', 200 - n) for n in range(90)]
        mine = lines[::3]
        # The oldest of mine has the newest answer.
        for n, number in enumerate(reversed(mine)):
            self.says('inn', you, f'r{n}', 50 - n, number)
        wanted = {'Everyone': lines[::-1], 'Following': [n for n in reversed(lines) if n not in mine], 'Replies': mine, 'Yours': mine[::-1]}
        for name, address in TABS.items():
            with self.subTest(tab=name):
                all_, pages = wanted[name], (len(wanted[name]) + 24) // 25
                for page in range(1, pages + 2):
                    body = self.open(me, address + (('&' if '?' in address else '?') + f'page={page}' if page > 1 else ''))
                    there = min(page, pages)
                    self.assertEqual(all_[25 * (there - 1):25 * there], numbers(body), page)
                    foot = re.search(r"(?s)<div class='rz-talkfoot'>.*?</div>", body)[0]
                    self.assertEqual((['Older'] if there < pages else []) + (['Newer'] if there > 1 else []), [words for words in re.findall(r"<a class='button' href='[^']*'>([^<]*)</a>", foot.split('<noscript>')[0])])
                    self.assertIn("Powered by <a href='https://bonumark.org/' rel='noopener'>Bonumark Stream</a>", foot)
        for address in ('feed.php?op=nowhere', 'feed.php?op[]=x', 'feed.php?page=0', 'feed.php?page=x', 'feed.php?page=-1'):
            self.assertEqual(wanted['Everyone'][:25], numbers(self.open(me, address)), address)
        # There is no line between new and old, and a reply has its own time and no place.
        body = self.open(me, TABS['Replies'])
        self.assertNotIn('rz-comment-since', body)
        self.assertNotIn('rz-post-from', re.search(r"(?s)<ul class='rz-post-replies'.*?</ul>", body)[0])

    def test_the_places_by_the_feeds_names(self):
        me, you = self.player('NameRowan'), self.someone('NameMaren')
        self.query("UPDATE modules SET active=1 WHERE modulename='darkhorse'")
        tavern = self.query("SELECT value FROM module_settings WHERE modulename='darkhorse' AND setting='tavernname'")
        names = {**NAMES, 'darkhorse': tavern[0]['value'] if tavern else 'Dark Horse Tavern'}
        for section in names:
            self.says(section, you, f'At {section}.')
        found = {words[3:-1]: place for _, words, place in posts(self.open(me))}
        self.assertEqual({section: re.sub(r'`.', '', name) for section, name in names.items()}, found)
        # Moderation has the eight by their names, in its choice and in its lists.
        keeper = self.player('NameKeeper', superuser=EDIT_COMMENTS)
        body = self.show(keeper, 'moderate.php?op=said')
        for section, name in names.items():
            if section.startswith('at-'):
                self.assertIn(name, plain(body))
                self.assertIn(f'At {section}.', plain(self.show(keeper, f'moderate.php?op=said&area={section}')))

    def test_following_and_blocked_players(self):
        me = self.player('PeopleRowan')
        people = {name: self.someone(name) for name in (f'People{n:02}' for n in range(30))}
        locked = self.someone('PeopleShut', locked=1)
        self.relate('account_follows', *((me.acctid, acctid) for acctid in (*people.values(), locked)))
        rows = lambda body: [plain(name) for name in re.findall(r'(?s)<span class="rz-who-name"><b>(.*?)</b>', body)]  # noqa: E731
        first = self.open(me, TABS['Following'])
        self.assertEqual([f'Page People{n:02}' for n in range(25)], rows(first))
        self.assertEqual(['feed.php?op=following&players=2'], [html.unescape(link) for link in re.findall(r"<a class='button' href='([^']*)'>Next</a>", first)])
        self.assertTrue(all(re.fullmatch(r'<a class="rz-who-text" href="bio\.php\?char=\d+&amp;from=feed" rel="noreferrer">', link) for link in re.findall(r'<a class="rz-who-text"[^>]*>', first)))
        second = self.open(me, 'feed.php?op=following&players=2')
        self.assertEqual([f'Page People{n:02}' for n in range(25, 30)] + ['Page PeopleShut'], rows(second))
        self.assertEqual(rows(second), rows(self.open(me, 'feed.php?op=following&players=9')))
        # Unfollow, a locked one too, and the same page of them again.
        body, to = self.after(me, self.press(me, second, f'unfollow:{locked}')[0])
        self.assertEqual(('feed.php?op=following&players=2', [('You no longer follow PeopleShut.', [])], 5), (to, said(body), len(rows(body))))
        # Players You Blocked, each with Unblock and no link.
        self.assertIn('You have not blocked anyone.', plain(self.open(me, 'feed.php?op=blocked', 'Players You Blocked')))
        self.query('DELETE FROM account_follows')
        self.relate('account_blocks', *((me.acctid, acctid) for acctid in people.values()))
        body = self.open(me, 'feed.php?op=blocked', 'Players You Blocked')
        self.assertEqual((25, 0), (len(rows(body)), re.search(r'(?s)<main.*</main>', body)[0].count('from=feed')))
        body = self.open(me, 'feed.php?op=blocked&page=2', 'Players You Blocked')
        last = people['People29']
        body, to = (lambda answer: (self.open(me, answer[1]['Location'].split('#')[0], 'Players You Blocked'), answer[1]['Location']))(self.press(me, body, f'unblock:{last}')[0])
        self.assertEqual(('feed.php?op=blocked&page=2#rz-feed-at', [('You unblocked People29.', [])], 4), (to, said(body), len(rows(body))))
        self.assertEqual(29, len(self.pairs('account_blocks', 'blocker', 'blocked')))

    # What a player has read -----------------------------------------------------------------------------------------

    def test_the_replies_a_player_has_not_seen(self):
        me, you, blocked, shut = self.player('ReadRowan'), self.someone('ReadMaren'), self.someone('ReadBlocked'), self.someone('ReadLocked', locked=1)
        self.relate('account_blocks', (blocked, me.acctid))
        count = lambda client=me: button(self.show(client, 'list.php'))[0]  # noqa: E731
        posts_ = [self.says('village', me.acctid, f'Mine {n}.', 90 - n) for n in range(3)]
        closed = self.says('shade', me.acctid, 'Mine, below.', 80)
        self.assertEqual(0, count())
        for who, post in ((you, posts_[0]), (me.acctid, posts_[0]), (blocked, posts_[0]), (shut, posts_[0]), (you, closed), (you, posts_[1]), (you, posts_[1]), (you, posts_[1])):
            self.says('village' if post != closed else 'shade', who, 'An answer.', 50, post)
        self.assertEqual(4, count(), 'not one\'s own, a blocked player\'s, a locked one\'s or one at a closed place')
        # Taken down since, it is none.
        self.query('DELETE FROM commentary WHERE commentid=(SELECT n FROM (SELECT MAX(commentid) AS n FROM commentary) AS x)')
        self.assertEqual(3, count())
        # Neither another tab nor an older page of this one reads them, nor a refusal.
        for address in ('feed.php', TABS['Yours'], 'feed.php?op=blocked'):
            self.open(me, address, None)
        self.assertEqual(3, count())
        self.by_hand(me, self.open(me), 'like:4000000000', tab='replies')
        self.assertEqual(3, count())
        other_tab = self.open(me)
        # Opened, each post with a new one has all its replies, and the page itself has no number any more.
        body = self.open(me, TABS['Replies'])
        self.assertEqual((posts_[1::-1], both(0, True)), (numbers(body), (button(body), tab(body))))
        self.assertEqual({posts_[1]: 2, posts_[0]: 2}, {number: len(re.findall("<li class='rz-comment", line(body, number))) - 1 for number in numbers(body)})
        self.assertNotIn('See All', body)
        self.assertEqual(0, count())
        # Later ones are new again, and the other tab of the browser, opened before, changes nothing.
        self.assertEqual(3, button(other_tab)[0])
        for _ in range(3):
            self.says('village', you, 'Later.', 1, posts_[2])
        self.assertEqual(3, count())
        body = self.open(me, TABS['Replies'])
        self.assertEqual((posts_[::-1], 3), (numbers(body), len(re.findall("<li class='rz-comment", line(body, posts_[2]))) - 1))
        # Read, it is folded, as at a place.
        self.assertIn('See All 3 Replies', plain(line(self.open(me, TABS['Replies']), posts_[2])))
        newest = int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])
        self.assertEqual([(me.acctid, newest)], self.pairs('account_feed', 'acctid', 'repliesseen'))

    # Whom a player follows ------------------------------------------------------------------------------------------

    def test_following_tells_nobody(self):
        """After each tab and each press the page the player left is byte for byte what it was, and no address asked for names a post or a player but the links on names."""
        me, you, other = self.slayer('QuietRowan'), self.someone('QuietMaren'), self.someone('QuietOther')
        self.show(me, 'village.php')
        self.relate('account_follows', (me.acctid, you), (me.acctid, other))
        # Posts with numbers that nothing else in an address has. A new database's first are 1 to 30, and so are the counter in the way out and a page's number; the other number
        # there is the time, 235959 at most. The next test's are from the lowest free number on again, once this one's are gone.
        self.addCleanup(self.query, 'ALTER TABLE commentary AUTO_INCREMENT=1')
        self.query('ALTER TABLE commentary AUTO_INCREMENT=700001')
        lines = [self.says('inn', (you, other)[n % 2], f'c{n}', 99 - n) for n in range(30)]
        self.assertGreater(min(lines), 700000)
        for n in range(4):
            self.says('inn', other, f'r{n}', 9 - n, lines[3])
        before, log = self.left(me), self.server_log()
        start = log.stat().st_size
        body = self.open(me, TABS['Following'])
        for address in ('feed.php?op=following&page=2', *TABS.values(), 'feed.php?op=blocked', 'feed.php?op=following&page=2'):
            body = self.open(me, address, None)
            self.assertEqual(before, self.left(me), address)
        post = lines[3]
        self.assertNotRegex(re.search(r'(?s)<main.*</main>', body)[0].replace('&amp;', '&'), r"(?:href|action)=['\"][^'\"]*\b(?:" + '|'.join(map(str, lines)) + r')\b')
        for press in (f'all:{post}', f'like:{post}', f'unlike:{post}', 'reply', f'follow:{other}:{post}', f'report:{post}', 'send', f'unfollow:{other}', f'follow:{you}:{lines[2]}', f'block:{you}:{lines[2]}', f'unblock:{you}:{lines[2]}'):
            with self.subTest(press=press):
                if press == 'reply':
                    answer = self.reply(me, body, post, 'Well met.')[0]
                elif press == 'send':
                    action, fields = next(found for found in self.forms(body) if 'send' in found[1])
                    answer = me.request(action, {**fields, 'reason': 'Rude.'})
                else:
                    answer = self.by_hand(me, body if "id='rz-press-" in body else self.open(me, TABS['Following']), press)
                if answer[0] == 303:
                    self.assertRegex(answer[1]['Location'], r'\Afeed\.php\?op=following(?:&page=\d+)?#rz-feed-at\Z')
                    body = self.open(me, answer[1]['Location'].split('#')[0])
                else:
                    self.assertEqual('Report a Post', plain(re.search(r'<h1[^>]*>(.*?)</h1>', answer[2])[1]))
                    body = self.page(answer)
                self.assertEqual(before, self.left(me))
        # The script's questions, and "See All" by it.
        self.relate('account_follows', (me.acctid, other))
        body = self.open(me, TABS['Following'])
        self.feed(me, 'following', max(numbers(body)), numbers(body), told=self.told(body))
        self.assertEqual(200, self.all(me, 'following', numbers(body)[0])[0])
        self.page(me.request('badnav.php'))
        asked = re.findall(r'(?:GET|POST) (\S+)', log.read_text()[start:])
        self.assertGreater(len(asked), 25)
        self.assertEqual([], [address for address in asked if not re.fullmatch(r'/(?:feed\.php(?:\?op=(?:following|replies|yours|blocked))?(?:&page=\d)?|chatfeed\.php|badnav\.php)', address)])

    # A player's page ------------------------------------------------------------------------------------------------

    def test_a_players_page_from_the_feed(self):
        clan = self.clan()
        me, you = self.slayer('BioRowan'), self.someone('BioMaren', clanid=clan, clanrank=10)
        self.query("UPDATE modules SET active=1 WHERE modulename IN ('criersboard','gallery')")
        self.query("INSERT INTO criersboard (author,parent,notice,postdate) VALUES (?,0,'Pinned.',NOW())", [you]) if 'criersboard' in {next(iter(found.values())) for found in self.query('SHOW TABLES')} else None
        post = self.says('inn', you, 'The first.')
        self.says('village', you, 'An answer.', 3, post)
        self.show(me, 'village.php')
        before = self.left(me)
        for tab_ in ('feed.php', 'feed.php?op=following'):
            if tab_ != 'feed.php':
                self.relate('account_follows', (me.acctid, you))
            body = self.open(me, tab_)
            # The name and the portrait, of a post and of a reply.
            links = [html.unescape(link) for link in re.findall(r"<a class='rz-post-face' href='([^']*)' rel='noreferrer' tabindex='-1' aria-hidden='true'><img |<a href='(bio\.php[^']*)' class='rz-plain-link rz-comment-name' rel='noreferrer'>", body) for link in link if link]
            self.assertEqual([f'bio.php?char={you}&from=feed'] * 4, links)
            page = self.open(me, links[0], 'Page BioMaren')
            main = re.search(r'(?s)<main.*</main>', page)[0]
            self.assertEqual([(tab_, TITLE)], [(html.unescape(link), plain(words)) for link, words in re.findall(r'(?s)<a class="rz-wayout" href="([^"]*)"[^>]*>(.*?)</a>', page)])
            self.assertNotIn('id="rz-nav"', page)
            self.assertIn('Member in Order of the Post', plain(main))
            # Nothing there leads into the game but the letter, the way back and, by a press, the clan; its tabs and its posts are the page's own, and keep the way back.
            own = f'bio.php?char={you}'
            self.assertEqual({'mail.php?op=write&to=BioMaren', html.unescape(tab_), own + '&from=feed', own + '&tab=honors&from=feed', 'bio.php'},
                             {html.unescape(link) for link in re.findall(r"""<(?:a|form)\b[^>]*\b(?:href|action)=["']([^"']*)["']""", main) if not link.startswith(('http', '#'))})
            self.assertEqual(before, self.left(me))
        # Blocked: it says so, and Unblock works there, by an address that names nobody.
        self.relate('account_blocks', (me.acctid, you))
        page = self.open(me, f'bio.php?char={you}&from=feed', 'Page BioMaren')
        self.assertIn('You blocked this player.', plain(page))
        self.assertIn("name='press' value='unblock:%d'" % you, page)
        action, inside = re.search(r"(?s)<form id='rz-press-__page__' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", page).groups()
        fields = {**dict(HIDDEN.findall(inside)), 'press': f'unblock:{you}'}
        self.assertEqual(('bio.php', 'feed', str(you)), (action, fields['from'], fields['char']))
        for more, status, words in (({'press': f'pin:{post}'}, 404, "That isn't here any more."), ({'press': 'unblock:4294967000'}, 404, 'There is no such player here.'), ({'csrf_token': '0' * 64}, 403, 'That form is too old to use.')):
            answer = me.request(action, {**fields, **more})
            self.page(answer, status, 'Commentary')
            self.assertIn(words, plain(answer[2]))
            # The way back is the page it was pressed on, which names nobody the press did not.
            self.assertRegex(answer[2], rf'<a [^>]*href="bio\.php\?char={you}&amp;from=feed"[^>]*>(?:(?!</a>).)*Return to the page')
        status, headers, _ = me.request(action, fields)
        self.assertEqual((303, f'bio.php?char={you}&from=feed#rz-feed-at', []), (status, headers['Location'], self.pairs('account_blocks', 'blocker', 'blocked')))
        self.assertIn('You unblocked BioMaren.', plain(self.open(me, headers['Location'].split('#')[0], 'Page BioMaren')))
        self.assertEqual(before, self.left(me))
        # Opened from a place it is the same paper since maintenance task 98, whose way back is the game; an old address with ret opens it, and ret does nothing.
        for address in (f'bio.php?char={you}', f'bio.php?char={you}&ret=%2Fvillage.php'):
            page = self.open(me, address, 'Page BioMaren')
            self.assertRegex(page, r'<a class="rz-wayout" href="badnav\.php\?c=[0-9-]+"')
            self.assertEqual(before, self.left(me))
        self.assertIn('already deleted', plain(self.open(me, 'bio.php?char=4000000000&from=feed', 'Character has been deleted')))

if __name__ == '__main__':
    unittest.main()
