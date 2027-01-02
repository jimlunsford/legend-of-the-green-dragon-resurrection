"""A player's page and Edit Your Page (maintenance task 98; bio.php, lib/player_page.php), over HTTP as a player without scripts plays it.

- Opened from a place, a fight, an event, the Shades, a staff page, Mail, the feed and the Message of the Day, and used: what was left is as it was, byte for byte, its next
  press works, and each way back leads where it says.
- The two doors into the game: where they are, where they are not, and each sent by hand.
- Each press on the page and each refusal's words, and what the page's script asks and is told.
- Who reads it: one they block, one who blocks them, one who does neither, a visitor; a locked account's page, a deleted one's, one's own. Whom a player follows or
  blocks is in their own answer and in nothing else.
- The pinned post; nothing said at a closed place; Posts' pages; Honors; Report This Page.
- Edit Your Page: each part, all together, each fault with everything kept.
- Mottos and Links, the staff's page, with the gallery off.

What is stored by each call is tests/unit/PostsTest.php's and ModuleCertificationTest.php's; the links to a player's page are test_players_page_links.py's; how the page
looks and what its script does is tests/browser/player-page.js's. The fixtures are test_feed_http.py's.
"""
import html
import json
import re
import unittest

import test_feed_http as feeds
import test_fight_page_http as fights
import test_same_post_http as same
import test_talk_http as talk
from test_account_mail_http import Client, text

plain, said, row, menu, heart, numbers = feeds.plain, feeds.said, feeds.row, feeds.menu, feeds.heart, feeds.numbers
HIDDEN, EDIT_COMMENTS, PETITIONS, EDIT_USERS = feeds.HIDDEN, feeds.EDIT_COMMENTS, feeds.PETITIONS, feeds.EDIT_USERS
NOTHING = ' Nothing was changed.'
DOOR = "You can't go there from where you are in the game." + NOTHING
TABLES = ('account_pages', 'account_page_reports', 'account_follows', 'account_blocks', 'commentary', 'commentary_likes', 'commentary_reports', 'moderatedcomments')
WAYS = {'': ('badnav.php', 'The Game'), 'feed': ('feed.php', "The Crier's Board"), 'motd': ('motd.php', 'The Message of the Day')}


def main(body):
    return re.search(r'(?s)<main.*</main>', body)[0]


def still(body):
    """A page's words and markup without what is one answer's own: tokens, the page counter, the time it took."""
    return re.sub(r'[0-9a-f]{32,}|[?&]c=\d+-\d+', '', main(body))


def counts(body):
    """(posts, following, followers), as the page says them."""
    line = re.search(r"<ul class='rz-counts'>(.*?)</ul>", body)[1]
    found = re.findall(r'<li><b>([\d,]+)</b> (\w+)</li>', line)
    assert [word.rstrip('s') for _, word in found] == ['Post', 'Following', 'Follower'], found
    return tuple(int(count.replace(',', '')) for count, _ in found)


def way(body):
    """The way back: (its address without the counter, its words)."""
    found = re.search(r'(?s)<a class="rz-wayout" href="([^"]+)"[^>]*>(.*?)</a>', body)
    return re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(found[1])), plain(found[2])


def acts(body):
    """The buttons beside the portrait, and what the page's own dots offer, each (what it asks for, its words)."""
    part = re.search(r"(?s)<div class='rz-profile-acts'>(.*?)</div></div>", body)[1]
    shown, _, dots = part.partition("<details class='rz-post-more'>")
    press = lambda markup: [(asks, html.unescape(words)) for asks, words in re.findall(r"<button type='submit' form='rz-press-__page__' name='press' value='([^']*)'[^>]*>([^<]*)</button>", markup)]  # noqa: E731
    return press(shown), press(dots)


class PlayersPageHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'foe', 'stored_fight', 'journey', 'row', 'page', 'show', 'at', 'does', 'slayer', 'setUpClass',
                  'tearDownClass', 'reader', 'someone', 'clan', 'petition', 'pairs', 'press', 'reply', 'why', 'server_log', 'says', 'relate', 'open', 'left', 'forms', 'asks', 'feed', 'told'):
        locals()[_name] = feeds.FeedHttpTests.__dict__[_name]
    del _name

    def setUp(self):
        feeds.FeedHttpTests.__dict__['setUp'](self)
        self.kept_pages = {table: self.query(f'SELECT * FROM {table}') for table in ('account_pages', 'account_page_reports', 'moderatedpages')}
        self.query("UPDATE modules SET active=1 WHERE modulename='gallery'")
        self.clear()

    def tearDown(self):
        self.clear()
        for table, kept in self.kept_pages.items():
            for stored in kept:
                self.query(f'INSERT INTO {table} (' + ','.join(f'`{column}`' for column in stored) + ') VALUES (' + ','.join('?' * len(stored)) + ')', list(stored.values()))
        feeds.FeedHttpTests.__dict__['tearDown'](self)

    def clear(self):
        feeds.FeedHttpTests.__dict__['clear'](self)
        for table in ('account_pages', 'account_page_reports', 'moderatedpages'):
            self.query(f'DELETE FROM {table}')

    # Fixtures -------------------------------------------------------------------------------------------------------

    def theirs(self, client, who, more='', title=None):
        """A player's page, opened by its address alone: no page has to allow it, and it is kept nowhere."""
        answer = client.request(f'bio.php?char={who}{more}')
        self.assertEqual('no-store', answer[1]['Cache-Control'])
        return self.page(answer, 200, title)

    def done(self, client, answer):
        """The page a press leads to: (the page, its address, where it opens)."""
        status, headers, body = answer
        self.assertEqual(303, status, text(body)[:900])
        address, _, at = headers['Location'].partition('#')
        return self.page(client.request(address), 200), address, at

    def stored(self):
        return {table: self.query(f'SELECT * FROM {table}') for table in TABLES}

    def kept(self, who):
        """What stands on a player's page, or {} for nothing at all."""
        found = self.query('SELECT * FROM account_pages WHERE acctid=?', [who])
        return {name: value for name, value in found[0].items() if name not in ('acctid', 'changed') and value not in ('', '0', None)} if found else {}

    def fields(self, body):
        """What the page's one form of presses hands on."""
        address, inside = re.search(r"(?s)<form id='rz-press-__page__' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", body).groups()
        self.assertEqual('bio.php', address)
        return dict(HIDDEN.findall(inside))

    def refused(self, answer, status, words, back=None, kept=None):
        """A refused press: its status, its words, the way back to the page it was on, and what was typed."""
        found, headers, body = answer
        self.assertEqual((status, 'no-store'), (found, headers['Cache-Control']), text(body)[:900])
        self.page(answer, status)
        self.assertIn(words, plain(body))
        if back is not None:
            self.assertEqual([back], [html.unescape(link) for link in re.findall(r'<a [^>]*href="([^"]*)"[^>]*>(?:(?!</a>).)*Return to the page', body)])
        self.assertEqual([] if kept is None else [kept], [html.unescape(typed) for typed in re.findall(r'(?s)<textarea id="rz-kept-\d" readonly[^>]*>\n(.*?)</textarea>', body)])

    def owns(self, who, *keys, worn=None):
        for key in keys:
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery',?,?,'1')", ['o:' + key, who])
            if key.startswith('c:'):
                self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery',?,?,'1')", ['u:' + key, who])
        if worn:
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery','shown',?,?)", [who, worn])

    def shown(self, who):
        """The bought portrait they show, or '' for their own race's."""
        found = self.query("SELECT value FROM module_userprefs WHERE modulename='gallery' AND setting='shown' AND userid=?", [who])
        return found[0]['value'] if found else ''

    # Opened from everywhere -----------------------------------------------------------------------------------------

    def test_what_was_left_is_as_it_was_and_each_way_back_leads_where_it_says(self):
        clan = self.clan()
        you = self.someone('LeftMaren', clanid=clan, clanrank=10)
        other = self.someone('LeftCorwin')
        post = self.says('village', you, 'The first.')
        self.query('INSERT INTO account_pages (acctid,motto,link1,banner) VALUES (?,?,?,?)', [you, 'A motto.', 'https://maren.example', 'inn'])
        self.put(you, level=9, bio='Some words.')

        def village():
            me = self.slayer('FromVillage')
            return me, self.show(me, 'village.php'), None

        def fight():
            me = self.player('FromFight', hitpoints=5000, maxhitpoints=5000)
            self.stored_fight(me, 'forest', self.foe(fights.ETTIN, 4000, 4000))
            return me, self.show(me, 'forest.php?op=fight'), 'op=fight'

        def event():
            me = self.slayer('FromEvent')
            self.query("UPDATE modules SET active=1 WHERE modulename='fairy'")
            self.put(me.acctid, specialinc='module:fairy')
            return me, self.show(me, 'forest.php', 'A Fairy'), 'op=give'

        def shades():
            me = self.slayer('FromShades', hitpoints=0, alive=0)
            return me, self.show(me, 'shades.php'), None

        def staff():
            me = self.slayer('FromStaff', superuser=EDIT_COMMENTS | EDIT_USERS)
            return me, self.show(me, 'moderate.php?op=pages'), None

        for place in (village, fight, event, shades, staff):
            with self.subTest(place=place.__name__):
                for table in TABLES[1:4]:
                    self.query(f'DELETE FROM {table}')
                me, shown, form = place()
                before = self.left(me)
                unchanged = lambda what: self.assertEqual(before, self.left(me), what)  # noqa: E731, B023
                # Every page of it, from where each of its links stands: the game's own pages, the feed and the Message of the Day.
                for end in ('', '&tab=honors', '&page=2', '&from=feed', '&from=motd', '&ret=%2Fforest.php'):
                    self.theirs(me, you, end)
                    unchanged(end)
                self.assertEqual(200, me.request('bio.php?op=edit')[0])
                unchanged('Edit Your Page')
                # Every press of it but the doors.
                body = self.theirs(me, you)
                for press in (f'like:{post}', f'follow:{you}', f'unfollow:{you}', f'block:{you}', f'unblock:{you}', f'unlike:{post}'):
                    answer, _, _ = self.press(me, body, press)
                    unchanged(press)
                    body, address, _ = self.done(me, answer)
                    self.assertEqual(f'bio.php?char={you}', address, press)
                    unchanged('after ' + press)
                if place is not shades:
                    self.done(me, self.reply(me, self.theirs(me, you), post, 'An answer.')[0])
                    unchanged('a reply')
                asked = self.page(self.press(me, self.theirs(me, you), f'reportpage:{you}')[0], 200, 'Report a Page')
                unchanged('asked what is wrong')
                action, sent = next(found for found in self.forms(asked) if found[1].get('send'))
                self.done(me, me.request(action, {**sent, 'reason': 'Rude.'}))
                unchanged('a report')
                # From a player's page to another's, and back to where the first was opened.
                for end, (leads, words) in WAYS.items():
                    opened = self.theirs(me, you, f'&from={end}' if end else '')
                    self.assertEqual((leads, words), way(opened))
                    self.assertEqual({f'bio.php?char={you}' + (f'&from={end}' if end else '')}, {html.unescape(link) for link in re.findall(r"<a class='rz-post-face' href='(bio\.php\?char=%d[^']*)'" % you, opened)})
                    self.assertEqual((leads, words), way(self.theirs(me, other, f'&from={end}' if end else '')))
                    self.assertNotEqual(302, me.request(leads)[0])
                    if leads == 'badnav.php':
                        continue
                    unchanged(leads)
                # Back in the game: the same page, and what can be done there is done.
                again = self.page(me.request('badnav.php'))
                self.assertEqual(re.search(r'<h1[^>]*>([^<]*)<', shown)[1], re.search(r'<h1[^>]*>([^<]*)<', again)[1])
                if form is not None:
                    action, sent = next(found for found in self.forms(again) if form in found[0])
                    self.page(me.request(action, sent))
                    self.assertNotEqual((before['badguy'], before['specialinc']), (self.row(me)['badguy'], self.row(me)['specialinc']))
                else:
                    link = next(link for link in self.read(before['allowednavs']) if link.startswith({'village': 'bank.php', 'shades': 'graveyard.php', 'staff': 'superuser.php'}[place.__name__]))
                    self.assertEqual(200, me.request(link)[0], link)

    def test_from_mail_the_feed_and_the_message_of_the_day(self):
        you = self.someone('PaperMaren')
        post = self.says('motd', you, 'Under the message.')
        me = self.slayer('PaperRowan')
        self.show(me, 'village.php')
        before = self.left(me)
        # One's own, by the portrait and the name of the frame, from a letter: the way back is the game.
        mail = self.page(me.request('mail.php'))
        self.assertEqual({f'bio.php?char={me.acctid}'}, {html.unescape(link) for link in re.findall(r'<a class="rz-me[^>]*href="([^"]*)"', mail)})
        self.assertEqual(('badnav.php', 'The Game'), way(self.theirs(me, me.acctid)))
        # The Message of the Day: every name and portrait on its talk leads there, and back to it. Until maintenance task 98 there was none.
        motd = self.page(me.request('motd.php'))
        self.assertEqual([f'bio.php?char={you}&from=motd'] * 2, [html.unescape(link) for link in re.findall(r"<a (?:class='rz-post-face' )?href='(bio\.php[^']*)'", row(motd, post))])
        opened = self.theirs(me, you, '&from=motd')
        self.assertEqual(('motd.php', 'The Message of the Day'), way(opened))
        self.assertEqual([post], numbers(opened))
        self.page(me.request('motd.php'))
        # A visitor there reads the names, and has no link.
        visitor = self.page(Client(self.port).request('motd.php'), 200)
        self.assertIn('Under the message.', visitor)
        self.assertNotIn('bio.php', visitor)
        # The feed: back to the tab and the page that was left.
        for _ in range(30):
            self.says('inn', you, 'More.')
        for tab_ in ('feed.php', 'feed.php?page=2', 'feed.php?op=yours'):
            self.open(me, tab_)
            opened = self.theirs(me, you, '&from=feed')
            self.assertEqual((tab_, "The Crier's Board"), way(opened))
            honors = self.theirs(me, you, '&tab=honors&from=feed')
            self.assertEqual((tab_, "The Crier's Board"), way(honors))
        self.assertEqual(before, self.left(me))

    def test_ones_own_page_is_on_every_page_and_a_new_day_waits(self):
        """A new day that is due begins on the next page of the game, not on a paper."""
        me = self.slayer('NewDayRowan')
        self.show(me, 'village.php')
        self.put(me.acctid, lastnewday='', lasthit='2000-01-01 00:00:00')
        before = self.left(me)
        body = self.theirs(me, me.acctid)
        self.assertIn('>Edit Your Page</a>', body)
        self.assertEqual(before, self.left(me))

    # The doors ------------------------------------------------------------------------------------------------------

    def test_the_two_doors(self):
        clan = self.clan()
        you, none = self.someone('DoorMaren', clanid=clan, clanrank=10), self.someone('DoorNone')
        me, staff = self.slayer('DoorRowan'), self.slayer('DoorStaff', superuser=EDIT_USERS)
        doors = lambda client, who=you: (f"value='clan:{who}'" in self.theirs(client, who), ('edituser:%d' % who, 'Edit User') in acts(self.theirs(client, who))[1])  # noqa: E731
        sends = lambda client, door, who=you, **more: client.request('bio.php', {**self.fields(self.theirs(client, who)), 'press': f'{door}:{who}', **more})  # noqa: E731

        def shut(client, which, doors_=('clan', 'edituser'), who=you):
            """Neither is there, and sent by hand each is refused with nothing changed."""
            self.assertEqual((False, False), doors(client, who), which)
            self.assertIn('Order of the Post' if who == you else 'DoorNone', plain(self.theirs(client, who)))
            for door in doors_:
                before, stored = self.left(client), self.stored()
                self.refused(sends(client, door, who), 409, DOOR, f'bio.php?char={who}')
                self.assertEqual((before, stored), (self.left(client), self.stored()), (which, door))

        # From a page that allows the village, the clans or Staff Home, each alone, and with no fight and no event on.
        for address, links in (('village.php', None), ('bank.php', None), ('clan.php', {'clan.php?op=waiting': True}), ('superuser.php', {'superuser.php': True}), ('healer.php', {'village.php?c=1': True})):
            with self.subTest(address=address):
                for client, both in ((me, False), (staff, True)):
                    self.show(client, 'village.php')
                    if links is None:
                        self.show(client, address)
                    else:
                        self.put(client.acctid, allowednavs=self.serialized(links))
                    self.assertEqual((True, both), doors(client))
                    self.assertEqual((False, both), doors(client, none))
                    if not both:
                        before = self.left(client)
                        self.refused(sends(client, 'edituser'), 409, DOOR)
                        self.assertEqual(before, self.left(client), 'a player has no way into the editor')
        for client, door, leads, title in ((me, 'clan', f'clan.php?detail={clan}', None), (staff, 'clan', f'clan.php?detail={clan}', None), (staff, 'edituser', f'user.php?op=edit&userid={you}', None)):
            with self.subTest(door=door, staff=client is staff):
                self.show(client, 'village.php')
                before = self.left(client)
                status, headers, _ = sends(client, door)
                self.assertEqual((303, leads), (status, headers['Location']))
                after = self.left(client)
                # One address more is allowed, and nothing else of the page that was left is changed.
                self.assertEqual({leads}, set(self.read(after['allowednavs'])) - set(self.read(before['allowednavs'])))
                self.assertEqual(set(), set(self.read(before['allowednavs'])) - set(self.read(after['allowednavs'])))
                self.assertEqual({key: value for key, value in before.items() if key != 'allowednavs'}, {key: value for key, value in after.items() if key != 'allowednavs'})
                self.page(client.request(leads), 200, title)
        # A page that allows none of the three.
        for client in (me, staff):
            self.show(client, 'village.php')
            self.put(client.acctid, allowednavs=self.serialized({'forest.php': True, 'villagers.php': True, 'runmodule.php?module=village.php': True}))
            shut(client, 'none of the three')
        # A fight, and an event, on a page that allows the village.
        for client in (me, staff):
            self.show(client, 'village.php')
            self.stored_fight(client, 'forest', self.foe(fights.ETTIN, 4000, 4000))
            shut(client, 'a fight')
            self.put(client.acctid, badguy='', specialinc='module:fairy')
            shut(client, 'an event')
            self.put(client.acctid, specialinc='')
            self.assertEqual((True, client is staff), doors(client))
        # Dead: no clan, and staff still reach the account.
        self.show(staff, 'village.php')
        self.put(staff.acctid, alive=0, hitpoints=0)
        self.assertEqual((False, True), doors(staff))
        self.refused(sends(staff, 'clan'), 409, DOOR)
        self.put(staff.acctid, alive=1, hitpoints=500)
        # Multiple Cities: the clan halls are in the capital, and the module blocks them elsewhere.
        self.query("UPDATE modules SET active=1 WHERE modulename IN ('cities','racehuman','raceelf','racedwarf','racetroll')")
        self.show(me, 'village.php')
        self.assertEqual((True, False), doors(me), 'in the capital')
        self.put(me.acctid, location='Glorfindal')
        self.show(me, 'village.php')
        self.assertEqual((False, False), doors(me), 'in another town')
        self.refused(sends(me, 'clan'), 409, DOOR)
        self.query("UPDATE modules SET active=0 WHERE modulename='cities'")
        # No clan, clans off, one's own account, and doors that are none.
        self.put(me.acctid, location='Degolburg')
        self.show(me, 'village.php')
        self.refused(sends(me, 'clan', none), 409, DOOR)
        self.assertEqual((False, False), doors(staff, staff.acctid))
        self.show(staff, 'village.php')
        self.refused(sends(staff, 'edituser', staff.acctid), 409, DOOR)
        for more, status, words in (({'press': f'clan:{none}'}, 400, 'That request cannot be read.'), ({'press': f'rock:{you}'}, 400, 'That request cannot be read.'), ({'char': '4294967000', 'press': 'clan:4294967000'}, 409, DOOR),
                                    ({'csrf_token': '0' * 64}, 403, 'That form is too old to use.'), ({'section': 'village'}, 400, 'That request cannot be read.')):
            before = self.left(me)
            self.refused(sends(me, 'clan', **more), status, words)
            self.assertEqual(before, self.left(me), more)
        self.setting('allowclans', 0)
        self.assertEqual((False, False), doors(me))
        self.assertNotIn('Order of the Post', plain(self.theirs(me, you)))
        self.refused(sends(me, 'clan'), 409, DOOR)

    # The page -------------------------------------------------------------------------------------------------------

    def test_the_page_from_the_top(self):
        clan = self.clan()
        you = self.someone('TopMaren', title='Warrior', level=5, race='Dwarf', specialty='MP', clanid=clan, clanrank=20, bio='Some `#words`0 <b>of</b> mine.', loggedin=0)
        me = self.reader('TopRowan')
        # With nothing of theirs, no part that is empty.
        body = self.theirs(me, you, title='Warrior TopMaren')
        self.assertEqual(['rz-scene rz-cover', 'rz-profile', 'rz-profile-top', 'rz-profile-acts', 'rz-profile-words'], re.findall(r"<div class='(rz-(?:scene rz-cover|profile[a-z-]*))'", body))
        for part in ('rz-profile-motto', 'rz-profile-links', 'rz-boardline', 'rz-person'):
            self.assertNotIn(f"class='{part}'", body)
        # All of it, in its order.
        self.query('INSERT INTO account_pages (acctid,motto,link1,link3,banner) VALUES (?,?,?,?,?)', [you, '`@A `^motto`0 & "more"', 'https://maren.example/?a=1&b=2', 'https://second.example', 'inn'])
        self.relate('account_follows', (you, me.acctid), *((who, you) for who in (self.someone('TopOne'), self.someone('TopTwo'))))
        self.says('village', you, 'One.')
        self.says('inn', you, 'Two.')
        body = self.theirs(me, you)
        order = ["<div class='rz-scene rz-cover'><img class='rz-scene-img' src='assets/scenes/inn.svg?v=", "' alt='' width='1200' height='320'>", "<img class='rz-profile-face' src='assets/portraits/race/dwarf.svg", "value='follow:%d'" % you, 'Send Mail</a>', "<details class='rz-post-more'>",
                 "<p class='rz-profile-motto'><span class='colLtGreen'>A </span><span class='colLtYellow'>motto</span> &amp; &quot;more&quot;</p>", "<p class='rz-profile-line'>Level 5 Dwarf, Mystical Powers. Officer in ", "class='rz-profile-clan'" if 'rz-profile-clan' in body else 'Order of the Post',
                 "<p class='rz-person-status'>Offline</p>", "<div class='rz-profile-words'>Some <span class='colLtCyan'>words</span> &lt;b&gt;of&lt;/b&gt; mine.</div>", "<ul class='rz-profile-links' aria-label='Links'>",
                 "<a href='https://maren.example/?a=1&amp;b=2' rel='nofollow ugc noopener noreferrer'>maren.example/?a=1&amp;b=2</a>", ">second.example</a>", "<ul class='rz-counts'>", 'aria-label=\'This page\'', "<ul class='rz-comments rz-posts'", "Powered by <a href='https://bonumark.org/'"]
        places = [body.index(part) for part in order]
        self.assertEqual(sorted(places), places)
        self.assertEqual((2, 1, 2), counts(body))
        self.assertNotIn('Motto', plain(main(body)))
        self.assertRegex(body, r"<button type='submit' form='rz-press-__page__' name='press' value='follow:%d' class='button rz-button-primary'>Follow</button>" % you)
        # Followed: outlined, and its word is Unfollow.
        self.relate('account_follows', (me.acctid, you))
        body = self.theirs(me, you)
        self.assertRegex(body, r"<button type='submit' form='rz-press-__page__' name='press' value='unfollow:%d' class='button'>Unfollow</button>" % you)
        self.assertEqual((2, 1, 3), counts(body))
        # Online, by the game's own time; one of each has its own word.
        self.query('UPDATE accounts SET loggedin=1,laston=NOW() WHERE acctid=?', [you])
        self.query('DELETE FROM account_follows WHERE follower<>?', [me.acctid])
        self.query('DELETE FROM commentary WHERE section=?', ['inn'])
        body = self.theirs(me, you)
        self.assertIn("<p class='rz-person-status rz-person-online'>Online now</p>", body)
        self.assertIn('<li><b>1</b> Post</li><li><b>0</b> Following</li><li><b>1</b> Follower</li>', body)
        # A banner that isn't there is everybody's first, and no name of a file goes in.
        self.query("UPDATE account_pages SET banner='../ui/mark' WHERE acctid=?", [you])
        self.assertIn("src='assets/scenes/village.svg?v=", self.theirs(me, you))
        # Links below their level, and with a dragon kill.
        self.put(you, level=4)
        self.assertNotIn('maren.example', self.theirs(me, you))
        self.put(you, dragonkills=1)
        self.assertIn('maren.example', self.theirs(me, you))
        # By the login, as 1.1.2's links had it.
        self.assertEqual(still(self.theirs(me, you)), still(self.page(me.request('bio.php?char=TopMaren'))))

    def test_who_reads_it(self):
        you, silent = self.someone('ReadMaren', bio='Words.'), self.someone('ReadSilent', bio='Words.')
        # Numbers nothing else on a page can have, since the two pages are compared without them.
        for was, now in ((you, 880101), (silent, 880102)):
            self.query('UPDATE accounts SET acctid=? WHERE acctid=?', [now, was])
            self.made.append(now)
        you, silent = 880101, 880102
        other = self.someone('ReadOther')
        self.query('INSERT INTO account_pages (acctid,motto,pinned) VALUES (?,?,?)', [you, 'A motto.', post := self.says('village', you, 'Pinned.')])
        self.says('inn', you, 'Another.')
        mine = self.says('village', other, 'A post.')
        self.says('village', you, 'An answer.', 2, mine)
        me = self.reader('ReadRowan')
        name = lambda body, of: still(body).replace(of, 'NAME')  # noqa: E731
        # One who does neither.
        body = self.theirs(me, you)
        self.assertEqual((2, 0, 0), counts(body))
        self.assertEqual([f'follow:{you}'], [asks for asks, _ in acts(body)[0]])
        self.assertEqual([(f'block:{you}', 'Block ReadMaren'), (f'reportpage:{you}', 'Report This Page')], acts(body)[1])
        # They block the reader: nothing tells it. The page is that of a player who never said anything, but for who it is.
        self.relate('account_blocks', (you, me.acctid))
        blocked = self.theirs(me, you)
        self.query('DELETE FROM account_blocks')
        self.query('INSERT INTO account_pages (acctid,motto) VALUES (?,?)', [silent, 'A motto.'])
        never = self.theirs(me, silent)
        alike = lambda body, of, who: re.sub(rf'(?<!\d){who}(?!\d)', 'N', name(body, of))  # noqa: E731
        self.assertEqual(alike(never, 'ReadSilent', silent), alike(blocked, 'ReadMaren', you))
        self.assertEqual((0, 0, 0), counts(blocked))
        self.assertIn("ReadMaren hasn't said anything in the open yet.", plain(blocked))
        self.assertNotRegex(plain(blocked), r'(?i)you blocked|blocks you|Pinned')
        # So say its Honors, and each press on it: Follow and Unfollow are answered, and the page after them is, as that player's who never said anything.
        self.relate('account_blocks', (you, me.acctid))
        self.assertEqual(acts(body), acts(self.theirs(me, you, '&tab=honors')))
        for press in ('follow', 'unfollow'):
            told = [self.done(me, self.press(me, self.theirs(me, who), f'{press}:{who}')[0])[0] for who in (silent, you)]
            self.assertEqual(alike(told[0], 'ReadSilent', silent), alike(told[1], 'ReadMaren', you), press)
            self.assertIn({'follow': 'You now follow ReadMaren.', 'unfollow': "You no longer follow ReadMaren."}[press], plain(told[1]))
        answer = me.request('bio.php', {**self.fields(blocked), 'press': f'like:{post}'})
        self.refused(answer, 404, "That isn't here any more.", f'bio.php?char={you}')
        self.query('DELETE FROM account_blocks')
        # One the reader blocks: the line with Unblock in place of Follow, and no posts of theirs.
        self.relate('account_blocks', (me.acctid, you))
        body = self.theirs(me, you)
        self.assertEqual(([], [(f'reportpage:{you}', 'Report This Page')]), acts(body))
        self.assertRegex(body, r"<div class='rz-boardline'><span>You blocked this player\.</span><button type='submit' form='rz-press-__page__' name='press' value='unblock:%d'[^>]*>Unblock</button></div>" % you)
        self.assertEqual((0, 0, 0), counts(body))
        self.query('DELETE FROM account_blocks')
        # One's own.
        self.query('INSERT INTO account_pages (acctid,motto) VALUES (?,?)', [me.acctid, 'Mine.'])
        body = self.theirs(me, me.acctid)
        self.assertEqual(([], []), (re.findall(r'op=write', main(body)), re.findall(r"value='(?:follow|block|reportpage|edituser)", body)))
        self.assertIn("<a class='button' href='bio.php?op=edit'>Edit Your Page</a>", body)
        self.assertIn("You haven't said anything in the open yet.", plain(body))
        # A locked account's page opens, and has nothing of what they said, as everywhere; a deleted one's says so.
        self.put(you, locked=1)
        body = self.theirs(me, you)
        self.assertEqual((0, 0, 0), counts(body))
        self.assertNotIn('Pinned.', body)
        for more, (leads, words) in (('', WAYS['']), ('&from=feed', WAYS['feed']), ('&from=motd', WAYS['motd'])):
            body = self.theirs(me, 4294967000, more, 'Character has been deleted')
            self.assertIn('This character is already deleted.', plain(body))
            self.assertEqual([(leads, words)], [(re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(link)), plain(text_)) for link, text_ in re.findall(r'(?s)<div class="rz-next"><a href="([^"]*)"[^>]*>(.*?)</a></div>', body)])
        # A visitor is sent where every page sends them, and a press is answered with what was typed.
        visitor = Client(self.port)
        for address in (f'bio.php?char={you}', 'bio.php?op=edit'):
            status, headers, body = visitor.request(address)
            self.assertIn((status, headers['Location']), [(303, 'index.php?op=timeout'), (302, 'index.php?op=timeout')])
            self.assertNotIn('ReadMaren', body)
        answer = visitor.request('bio.php', {'char': str(you), 'press': f'follow:{you}', 'section': '__page__', 'reply': 'What I wrote.'})
        self.refused(answer, 403, "You're signed out, so nothing was changed.", kept='What I wrote.')
        self.assertEqual([], [cookie.name for cookie in visitor.jar if cookie.name.lower().endswith('sessid')])

    def test_nobody_learns_whom_a_player_follows_or_blocks(self):
        """In the reader's own answer and in nothing else: no address, no referrer, no log, no kept page; and the player's own page says it to nobody."""
        you, me = self.someone('QuietMaren'), self.slayer('QuietRowan')
        they = self.reader('QuietThem')
        self.query("UPDATE accounts SET acctid=880001 WHERE acctid=?", [you])
        self.made.append(880001)
        you = 880001
        self.show(me, 'village.php')
        before, asked = self.left(me), len(self.server_log().read_text())
        plainly = self.theirs(they, me.acctid)
        for press in (f'follow:{you}', f'unfollow:{you}', f'block:{you}', f'unblock:{you}'):
            body, address, _ = self.done(me, self.press(me, self.theirs(me, you), press)[0])
            self.assertEqual(before, self.left(me), press)
            self.assertEqual(f'bio.php?char={you}', address)
        self.relate('account_follows', (me.acctid, you))
        self.relate('account_blocks', (me.acctid, they.acctid + 900000))
        # Another reader sees that they follow somebody, and nothing of whom.
        body = self.theirs(they, me.acctid)
        self.assertEqual(((0, 1, 0), 0), (counts(body), main(body).count('QuietMaren')))
        self.assertEqual(still(plainly).replace('<b>0</b> Following', 'F'), still(body).replace('<b>1</b> Following', 'F'))
        self.assertNotIn('Follow', ' '.join(str(found) for found in self.query("SELECT message FROM debuglog WHERE actor=? OR target=?", [me.acctid, me.acctid])))
        log = self.server_log().read_text()[asked:]
        self.assertIn('bio.php', log)
        self.assertNotRegex(log, r'(?:un)?(?:follow|block)[:=]%3A?\d|press=')

    def test_posts_and_their_pages(self):
        you = self.someone('PagesMaren')
        me = self.slayer('PagesRowan')
        posts = [self.says('village' if n % 2 else 'at-forest', you, f'Number {n}.', 100 - n) for n in range(53)]
        for n in range(4):
            self.says('village', me.acctid, f'Answer {n}.', 2, posts[52])
        first = self.theirs(me, you)
        self.assertEqual((53, list(reversed(posts[28:]))), (counts(first)[0], numbers(first)))
        foot = lambda body: re.findall(r"<a class='button' href='([^']*)'[^>]*>(Older|Newer|Refresh)</a>", body[body.index("<div class='rz-talkfoot'>"):])  # noqa: E731
        self.assertEqual([(f'bio.php?char={you}&amp;page=2', 'Older')], [found for found in foot(first) if found[1] != 'Refresh'])
        second = self.theirs(me, you, '&page=2')
        self.assertEqual(list(reversed(posts[3:28])), numbers(second))
        self.assertEqual([(f'bio.php?char={you}&amp;page=3', 'Older'), (f'bio.php?char={you}', 'Newer')], [found for found in foot(second) if found[1] != 'Refresh'])
        third = self.theirs(me, you, '&page=3')
        self.assertEqual((list(reversed(posts[:3])), [(f'bio.php?char={you}&amp;page=2', 'Newer')]), (numbers(third), [found for found in foot(third) if found[1] != 'Refresh']))
        # One past the last is the last, and an address that is none is the first.
        self.assertEqual(numbers(third), numbers(self.theirs(me, you, '&page=99')))
        for odd in ('&page=0', '&page=-1', '&page=x', '&page[]=2', '&tab=x', '&from=x', '&page=99999999999'):
            self.assertEqual(numbers(first), numbers(self.theirs(me, you, odd)), odd)
        # Where each was said, and the links of the feed.
        self.assertEqual({'Degolburg Square', 'The Forest'}, {where for _, _, where in feeds.posts(first)})
        # A press on the second page comes back to it, at the post; "See All" opens there without a script.
        body, address, at = self.done(me, self.press(me, second, f'like:{posts[10]}')[0])
        self.assertEqual((f'bio.php?char={you}&page=2', 'rz-feed-at', (True, '1')), (address, at, heart(body, posts[10])))
        body, address, _ = self.done(me, self.reply(me, body, posts[10], 'Said to ten.')[0])
        self.assertEqual((f'bio.php?char={you}&page=2', True), (address, 'Said to ten.' in row(body, posts[10]) + body))
        self.assertEqual([], [found for found in numbers(body) if found not in posts])
        body, _, _ = self.done(me, self.press(me, first, f'all:{posts[52]}')[0])
        self.assertEqual(4, body.count('Answer '))
        # The one post of a page goes, and the page there was is the last one there is.
        self.query('DELETE FROM commentary WHERE commentid IN (?,?)', posts[1:3])
        fields = {**self.fields(self.theirs(me, you, '&page=3')), 'press': f'like:{posts[0]}'}
        body, address, _ = self.done(me, me.request('bio.php', fields))
        self.assertEqual(f'bio.php?char={you}&page=3', address)

    def test_nothing_said_at_a_closed_place_shows(self):
        you = self.someone('ClosedMaren', clanid=(clan := self.clan()), clanrank=10)
        keeper = self.reader('ClosedKeeper', superuser=EDIT_COMMENTS | PETITIONS, clanid=clan, clanrank=31, dragonkills=1, dragonpoints='a:1:{i:0;s:2:"ff";}', donation=500)
        pet = self.petition(you)
        self.query("UPDATE modules SET active=1 WHERE modulename IN ('darkhorse','cities','racehuman','raceelf','racedwarf','racetroll')")
        open_ = [self.says(section, you, f'Open at {section}.') for section in ('village', 'inn', 'gardens', 'darkhorse', 'motd', 'waiting', 'village-Elf', *(s for s, _ in feeds.STANDS.values() if s.startswith('at-')))]
        closed = [self.says(section, you, f'CLOSED at {section}.') for section in (f'clan-{clan}', 'veterans', 'hunterlodge', 'shade', 'superuser', f'pet-{pet}', 'grotto', 'nowhere')]
        for end in ('', '&tab=honors', '&from=feed'):
            body = self.theirs(keeper, you, end)
            self.assertEqual(len(open_), counts(body)[0])
            self.assertNotIn('CLOSED', body)
        self.assertEqual(sorted(open_, reverse=True), numbers(self.theirs(keeper, you)))
        # Pinned by a hand in the database, it stands nowhere, and the script is told nothing of it.
        self.query('INSERT INTO account_pages (acctid,pinned) VALUES (?,?)', [you, closed[0]])
        body = self.theirs(keeper, you)
        self.assertNotRegex(body, 'CLOSED|Pinned')
        answer = self.script(keeper, you, after=0, posts=','.join(map(str, [*open_[:2], *closed])))
        self.assertEqual((sorted(closed), False), (sorted(answer['gone']), 'CLOSED' in json.dumps(answer)))
        self.assertEqual(404, self.asks(keeper, feed='player', player=you, **{'all': closed[0]})[0])
        # Nor can it be liked or answered from there.
        fields = self.fields(body)
        self.refused(keeper.request('bio.php', {**fields, 'press': f'like:{closed[0]}'}), 404, "That isn't here any more.")
        self.assertEqual([], self.query('SELECT * FROM commentary_likes'))

    # The script's questions -----------------------------------------------------------------------------------------

    def script(self, client, who, **fields):
        """What the page's script asks, its ten seconds over, and its answer."""
        file = self.sessions / ('sess_' + next(cookie.value for cookie in client.jar if cookie.name.lower().endswith('sessid')))
        file.write_bytes(re.sub(rb'commentary_feed_answered\|a:\d+:\{[^}]*\}', b'', file.read_bytes()))
        status, headers, body = self.asks(client, feed='player', player=who, **fields)
        self.assertEqual((200, 'no-store'), (status, headers['Cache-Control']), body[:600])
        return json.loads(body)

    def test_what_the_pages_script_is_told(self):
        me, them = self.reader('ScriptRowan'), self.reader('ScriptMaren')
        post, second = self.says('inn', them.acctid, 'The first.', 9), self.says('village', them.acctid, 'The second.', 8)
        body = self.theirs(me, them.acctid, '&from=feed')
        shown, told = numbers(body), self.told(body)
        self.assertEqual(([second, post], {second, post}), (shown, set(told)))
        self.assertRegex(body, r"<ul class='rz-comments rz-posts' data-rz-talk='chatfeed\.php' data-rz-feed='chatfeed\.php' data-rz-feed-tab='player' data-rz-feed-page='1' data-rz-feed-player='%d' data-rz-feed-from='feed'" % them.acctid)
        names = {'posts': ','.join(map(str, shown)), 'told': ','.join(told[number] for number in shown), 'from': 'feed'}
        answer = self.script(me, them.acctid, after=second, **names)
        self.assertEqual(([], [], []), (answer['rows'], answer['posts'], answer['gone']))
        # A new post doesn't come in by itself; a heart and a reply do, on the one post they are on, drawn as the page has it.
        self.says('village', them.acctid, 'A new one.', 0)
        self.done(them, self.press(them, self.theirs(them, them.acctid), f'like:{post}')[0])
        self.says('inn', them.acctid, 'An answer.', 0, post)
        answer = self.script(me, them.acctid, after=second, **names)
        self.assertEqual(([], [post]), (answer['rows'], [found['id'] for found in answer['posts']]))
        self.assertIn('An answer.', answer['posts'][0]['html'])
        self.assertEqual({f'bio.php?char={them.acctid}&from=feed'}, {html.unescape(link) for link in re.findall(r"href='(bio\.php[^']*)'", answer['posts'][0]['html'])})
        # A heart by the script, and "See All".
        token = {'csrf_token': self.fields(body)['csrf_token']}
        status, _, found = self.asks(me, press=f'like:{post}', **token)
        self.assertEqual((200, {'liked': True, 'likes': 2}), (status, json.loads(found)))
        self.assertEqual([(post, them.acctid), (post, me.acctid)], sorted(self.pairs('commentary_likes', 'commentid', 'acctid'), key=lambda pair: pair[1] == me.acctid))
        status, _, found = self.asks(me, feed='player', player=them.acctid, **{'all': post})
        self.assertEqual((200, post), (status, json.loads(found)['id']))
        # Taken down, and a block: gone from the open page, with nothing that says why.
        self.query('DELETE FROM commentary WHERE commentid=?', [second])
        self.relate('account_blocks', (them.acctid, me.acctid))
        answer = self.script(me, them.acctid, after=second, **names)
        self.assertEqual((sorted(shown), []), (sorted(answer['gone']), answer['posts']))
        self.query('DELETE FROM account_blocks')
        # Another player's posts are not on this page, a page that is none has no answer, and one that was never opened has none either.
        other = self.someone('ScriptOther')
        strange = self.says('village', other, 'Elsewhere.')
        self.assertEqual([strange], self.script(me, them.acctid, after=0, posts=strange)['gone'])
        for fields, status in (({'player': 0}, 400), ({'player': 'x'}, 400), ({'feed': 'players', 'player': other}, 400), ({'player': them.acctid, 'csrf_token': '0' * 64}, 403)):
            self.assertEqual(status, self.asks(me, **{'feed': 'player', 'after': 0, **fields})[0], fields)
        fresh = self.reader('ScriptFresh')
        self.show(fresh, 'village.php')
        self.assertEqual(403, self.asks(fresh, feed='player', player=other, after=0)[0])

    # The pin --------------------------------------------------------------------------------------------------------

    def test_the_pinned_post(self):
        me, you = self.slayer('PinRowan'), self.reader('PinMaren')
        posts = [self.says('at-forest' if n == 3 else 'village', me.acctid, f'Number {n}.', 60 - n) for n in range(28)]
        theirs, closed = self.says('village', you.acctid, 'Theirs.'), self.says('shade', me.acctid, 'Below.')
        answer = self.says('village', me.acctid, 'An answer.', 1, theirs)
        pinned = lambda: int((self.query('SELECT pinned FROM account_pages WHERE acctid=?', [me.acctid]) or [{'pinned': 0}])[0]['pinned'])  # noqa: E731
        pins = lambda body, number: [asks for name, asks, _ in menu(body, number) if 'pin' in asks]  # noqa: E731
        # In the dots of one's own post wherever it is read: the village, the feed and one's page; on no reply, nobody else's and nothing said at a closed place.
        village, feed, page = self.show(me, 'village.php'), self.open(me), self.theirs(me, me.acctid)
        for body in (village, feed, page):
            self.assertEqual([f'pin:{posts[27]}'], pins(body, posts[27]))
        self.assertEqual(([], []), (pins(village, theirs), pins(village, answer)))
        self.put(me.acctid, alive=0, hitpoints=0)
        self.assertEqual([], pins(self.show(me, 'shades.php'), closed))
        self.put(me.acctid, alive=1, hitpoints=500)
        self.assertEqual([], [asks for number in numbers(self.theirs(you, me.acctid)) for asks in pins(self.theirs(you, me.acctid), number)][:1])
        # Pressed in the village: the village opens again, with its words.
        found, _, _ = self.press(me, self.show(me, 'village.php'), f'pin:{posts[27]}')
        self.assertEqual(303, found[0])
        self.assertEqual('village.php', found[1]['Location'].split('?')[0])
        body = self.page(me.request(found[1]['Location'].split('#')[0]))
        self.assertEqual([('Pinned to your page.', [])], said(body))
        self.assertEqual(posts[27], pinned())
        # On the page: another takes its place. It stands on top of the first page with its line, and not again further down; the counts say what they said.
        body, _, _ = self.done(me, self.press(me, self.theirs(me, me.acctid, '&page=2'), f'pin:{posts[2]}')[0])
        self.assertEqual(('Pinned to your page.', posts[2]), (said(body)[0][0], pinned()))
        self.done(me, self.press(me, self.theirs(me, me.acctid, '&page=2'), f'pin:{posts[3]}')[0]) if f'pin:{posts[3]}' in self.theirs(me, me.acctid, '&page=2') else self.done(me, self.press(me, self.theirs(me, me.acctid), f'pin:{posts[3]}')[0])
        first, second = self.theirs(me, me.acctid), self.theirs(me, me.acctid, '&page=2')
        self.assertEqual([posts[3], *reversed(posts[4:])], numbers(first))
        self.assertEqual([posts[2], posts[1], posts[0]], numbers(second))
        self.assertEqual(28, counts(first)[0])
        self.assertRegex(row(first, posts[3]), r"(?s)<p class='rz-post-from[^']*'><svg(?:(?!</svg>).)*</svg>Pinned &middot; The Forest &middot; <time [^>]*>\d+m</time></p>")
        self.assertEqual(1, main(first).count('Pinned &middot; '))
        self.assertEqual([f'unpin:{posts[3]}'], pins(first, posts[3]))
        self.assertEqual([f'pin:{posts[3]}'], pins(self.open(me, 'feed.php?page=2'), posts[3]), 'off one\'s own page it is a post like any other')
        # Another sees it there, and can't take it off.
        other = self.theirs(you, me.acctid)
        self.assertEqual((posts[3], []), (numbers(other)[0], pins(other, posts[3])))
        self.assertIn('Pinned · The Forest', plain(other))
        # Pinned already, unpinned, and unpinned again.
        fields = self.fields(first)
        for press, words, now in ((f'pin:{posts[3]}', "It's pinned already.", posts[3]), (f'unpin:{posts[3]}', 'Unpinned.', 0)):
            body, _, _ = self.done(me, me.request('bio.php', {**fields, 'press': press}))
            self.assertEqual((words, now), (said(body)[0][0], pinned()))
        # Each that can't be, by hand, from the page and from a place.
        before = self.stored()
        for press, status, words in ((f'pin:{theirs}', 403, "That was not pinned: it isn't yours."), (f'pin:{answer}', 409, 'That was not pinned: you can pin a post, not a reply.'), ('pin:4294967000', 404, "That isn't here any more."), (f'pin:{closed}', None, None)):
            result = me.request('bio.php', {**fields, 'press': press})
            if status is not None:
                self.refused(result, status, words + NOTHING, f'bio.php?char={me.acctid}')
            self.assertIn(result[0], (403, 404, 409))
            self.assertEqual(before, self.stored(), press)
        # Gone by whoever's hand, it is pinned no more: taken down by its author, by staff, and it stays so when staff put it back.
        self.done(me, me.request('bio.php', {**fields, 'press': f'pin:{posts[3]}'}))
        asks = self.page(self.press(me, self.theirs(me, me.acctid), f'takedown:{posts[3]}')[0], 200, 'Your Post')
        action, sent = next(found for found in self.forms(asks) if found[1].get('confirmed'))
        self.assertEqual('bio.php', action)
        body, _, _ = self.done(me, me.request(action, sent))
        self.assertEqual((0, False, 27), (pinned(), 'Pinned ·' in plain(body), counts(body)[0]))
        self.done(me, me.request('bio.php', {**fields, 'press': f'pin:{posts[5]}'}))
        keeper = self.reader('PinKeeper', superuser=EDIT_COMMENTS | 64 | 131072)
        asked = self.press(keeper, self.theirs(keeper, me.acctid), str(posts[5]), 'removecomment')[0]
        self.assertEqual(posts[5], pinned(), 'the page that asks why takes nothing down')
        body, _, _ = self.done(keeper, self.why(keeper, asked)[0])
        self.assertEqual(('Taken down. A letter tells %s why.' % re.sub('`.', '', self.query('SELECT name FROM accounts WHERE acctid=?', [me.acctid])[0]['name']), True), (said(body)[0][0], f'bio.php?char={me.acctid}' in body))
        self.assertEqual((0, []), (pinned(), self.query('SELECT commentid FROM commentary WHERE commentid=?', [posts[5]])))
        record = self.query('SELECT modid FROM moderatedcomments WHERE commentid=?', [posts[5]])[0]['modid']
        body = self.show(keeper, 'moderate.php?op=audit')
        address, sent = next(found for found in self.forms(body) if 'subop=undelete' in found[0] and found[1].get('what') == f'line:{record}')
        self.assertEqual(303, keeper.request(address, sent)[0])
        self.assertEqual([posts[5]], [int(found['commentid']) for found in self.query('SELECT commentid FROM commentary WHERE commentid=?', [posts[5]])], 'put back')
        self.assertEqual((0, False), (pinned(), 'Pinned ·' in plain(self.theirs(me, me.acctid))))

    # Honors, a report -----------------------------------------------------------------------------------------------

    def test_honors(self):
        you, me = self.someone('HonorMaren', dragonkills=3, bestdragonage=12, resurrections=4), self.reader('HonorRowan')
        self.query("INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES ('A line of theirs.',CURDATE(),?,'','news')", [you])
        body = self.theirs(me, you, '&tab=honors')
        self.assertEqual(['Dragon kills', 'Fastest dragon kill', 'Creatures beaten', 'Portraits owned', 'Titles reached', 'Resurrections', 'Mount', 'Gender'], re.findall(r'<div><dt>([^<]*)</dt>', body)[:8])
        self.assertIn('<h2>Recent Accomplishments (and Defeats)</h2>', body)
        self.assertIn('A line of theirs.', body)
        self.assertNotIn("class='rz-comments", body)
        tabs = lambda page: re.findall(r"<a class='button' href='([^']*)'( aria-current='page')?><span>(\w+)</span></a>", page[page.index("aria-label='This page'"):])[:2]  # noqa: E731
        self.assertEqual([(f'bio.php?char={you}', '', 'Posts'), (f'bio.php?char={you}&amp;tab=honors', " aria-current='page'", 'Honors')], tabs(body))
        self.assertEqual([(f'bio.php?char={you}&amp;from=feed', " aria-current='page'", 'Posts'), (f'bio.php?char={you}&amp;tab=honors&amp;from=feed', '', 'Honors')], tabs(self.theirs(me, you, '&from=feed')))
        # A press there comes back there.
        body, address, _ = self.done(me, self.press(me, body, f'follow:{you}')[0])
        self.assertEqual((f'bio.php?char={you}&tab=honors', [('You now follow HonorMaren.', [])]), (address, [(words, []) for words, _ in said(body)]))

    def test_report_this_page(self):
        you, me = self.someone('ReportMaren', bio='The `$words`0.', level=9), self.reader('ReportRowan')
        self.query('INSERT INTO account_pages (acctid,motto,link2) VALUES (?,?,?)', [you, 'The motto.', 'https://maren.example/x'])
        page = self.theirs(me, you, '&from=motd')
        answer, _, sent = self.press(me, page, f'reportpage:{you}')
        asks = self.page(answer, 200, 'Report a Page')
        # Whose it is and what stands there: the name, the motto, the words and the links, as text.
        quote = re.search(r"(?s)<blockquote class='rz-reported'>(.*?)</blockquote>", asks)[1]
        self.assertEqual(['Page ReportMaren', 'The motto.', 'The words.', 'maren.example/x'], [plain(part) for part in re.findall(r"(?s)<div class='rz-reported-(?:name|words)'>(.*?)</div>(?=<div|\Z)", quote)])
        self.assertNotIn('<a ', quote)
        self.assertEqual(f'bio.php?char={you}&from=motd', html.unescape(re.search(r"<a class='rz-quietlink' href='([^']*)'>Never mind</a>", asks)[1]))
        action, fields = next(found for found in self.forms(asks) if found[1].get('send'))
        self.assertEqual(('bio.php', f'reportpage:{you}'), (action, fields['press']))
        # A reason that can't be taken is kept to be copied.
        for reason, words in (('x' * 101, 'the reason is longer than 100 letters.'), ('two\nlines', "the reason can't hold line breaks or control characters.")):
            self.refused(me.request(action, {**fields, 'reason': reason}), 400, 'Your report was not sent: ' + words, f'bio.php?char={you}&from=motd', reason)
        self.assertEqual([], self.query('SELECT * FROM account_page_reports'))
        body, address, _ = self.done(me, me.request(action, {**fields, 'reason': ' Rude, & "more". '}))
        self.assertEqual((f'bio.php?char={you}&from=motd', [('Reported. Staff will look at it.', [])]), (address, said(body)))
        stored = self.query('SELECT acctid,reporter,reason,closed FROM account_page_reports')
        self.assertEqual([{'acctid': str(you), 'reporter': str(me.acctid), 'reason': 'Rude, & "more".', 'closed': '0'}], stored)
        # One open report to a reporter and a page: asked again, or the same form sent again, it is the one that is there. Closed, and it can be reported again.
        again = 'You already reported this page.' + NOTHING
        self.refused(self.press(me, self.theirs(me, you), f'reportpage:{you}')[0], 409, again)
        self.refused(me.request(action, {**fields, 'reason': 'Again.'}), 409, again, kept='Again.')
        other = self.reader('ReportCorwin')
        asks = self.page(self.press(other, self.theirs(other, you), f'reportpage:{you}')[0], 200, 'Report a Page')
        action, mine = next(found for found in self.forms(asks) if found[1].get('send'))
        self.done(other, other.request(action, {**mine, 'reason': ''}))
        self.assertEqual(2, len(self.query('SELECT * FROM account_page_reports')))
        self.query('UPDATE account_page_reports SET closed=1 WHERE reporter=?', [me.acctid])
        self.done(me, me.request(action, {**fields, 'reason': ''}))
        self.assertEqual(3, len(self.query('SELECT * FROM account_page_reports')))
        # One's own, nobody's, and a form that is none of the page's.
        for press, more, status, words in ((f'reportpage:{me.acctid}', {'char': str(me.acctid)}, 409, "You can't report your own page."), ('reportpage:4294967000', {'char': '4294967000'}, 404, "that page isn't here any more."), (f'reportpage:{other.acctid}', {}, 400, 'That request cannot be read.')):
            self.refused(me.request('bio.php', {**sent, 'press': press, **more}), status, words)
        # The player is told nothing, and their page is as it was.
        self.assertEqual([], self.query('SELECT * FROM mail WHERE msgto=?', [you]))
        self.assertEqual({'motto': 'The motto.', 'link2': 'https://maren.example/x'}, self.kept(you))

    # Edit Your Page -------------------------------------------------------------------------------------------------

    def edit(self, client, **more):
        """Edit Your Page, opened, and what its form would send with these changes."""
        body = self.page(client.request('bio.php?op=edit'), 200, 'Edit Your Page')
        action, inside = re.search(r"(?s)<form class='rz-editpage' method='POST' action='([^']*)'>(.*?)</form>", body).groups()
        self.assertEqual('bio.php?op=edit#rz-page-why', html.unescape(action))
        return body, {**self.sends(inside), **more}

    def sends(self, inside):
        """What a browser sends of the form as it stands."""
        fields = dict(HIDDEN.findall(inside))
        fields.update({name: html.unescape(value) for name, value in re.findall(r"<input type=['\"]hidden['\"] name=['\"]([^'\"]+)['\"] value=['\"]([^'\"]*)['\"]", inside)})
        fields.update({name: html.unescape(value) for name, value in re.findall(r"<input type='radio' name='(\w+)' value='([^']*)' checked>", inside)})
        fields.update({name: html.unescape(value) for name, value in re.findall(r"<input class='input' type='text' id='[\w-]+' name='(\w+)' value='([^']*)'", inside)})
        fields.update({name: html.unescape(value) for name, value in re.findall(r"(?s)<textarea class='input' id='[\w-]+' name='(\w+)'[^>]*>\n(.*?)</textarea>", inside)})
        return fields

    def save(self, client, fields):
        return client.request('bio.php?op=edit', fields)

    def faults(self, answer, status, client):
        """A refused save: its status, each fault under its own box as {field: words}, and the form as it came back; nothing was saved."""
        found, headers, body = answer
        self.assertEqual((status, 'no-store'), (found, headers['Cache-Control']), text(body)[:900])
        self.page(answer, status, 'Edit Your Page')
        inside = re.search(r"(?s)<form class='rz-editpage'.*?</form>", body)[0]
        marks = dict(re.findall(r"<p class='rz-bet-why' id='([\w-]+)'>([^<]*)</p>", body))
        self.assertIn('rz-page-why', marks, 'the form\'s address ends at the first reason')
        said_ = {}
        for field, at in re.findall(r"(?:name='(\w+)'|aria-labelledby='rz-page-\w+')[^>]* aria-invalid='true' aria-describedby='([\w-]+)", inside):
            said_[field or ('portrait' if "aria-labelledby='rz-page-portrait' aria-invalid" in inside and 'portrait' not in said_ else 'banner')] = html.unescape(marks[at])
        return said_, self.sends(inside), [html.unescape(words) for words in marks.values()]

    def test_edit_each_part_alone_and_all_together(self):
        me = self.slayer('EditRowan', level=9, race='Elf', gold=77)
        self.owns(me.acctid, 'c:7', 'm:3', worn='c:7')
        self.show(me, 'village.php')
        before = self.left(me)
        body, fields = self.edit(me)
        self.assertEqual({'csrf_token', 'action_token', 'portrait', 'banner', 'motto', 'words', *(f'link{n}' for n in range(1, 6))}, set(fields))
        self.assertEqual(('c:7', 'village', '', ''), tuple(fields[name] for name in ('portrait', 'banner', 'motto', 'words')))
        self.assertEqual((f'bio.php?char={me.acctid}', 'Your Page'), way(body))
        self.assertEqual(['Your Portrait', 'Your Banner', 'Your Words', 'Your Links'], re.findall(r"<section><h2[^>]*>([^<]*)</h2>", body))
        # Each alone: only what changed is written.
        for more, check in (({'portrait': 'm:3'}, lambda: (self.shown(me.acctid), 'm:3')), ({'banner': 'dragon'}, lambda: (self.kept(me.acctid), {'banner': 'dragon'})), ({'motto': ' Hail `@all`0. '}, lambda: (self.kept(me.acctid), {'banner': 'dragon', 'motto': 'Hail `@all`0.'})),
                            ({'words': 'Two\r\nlines & <b>more</b>.'}, lambda: (self.row(me)['bio'], 'Two lines & <b>more</b>.')), ({'link4': 'https://rowan.example'}, lambda: (self.kept(me.acctid), {'banner': 'dragon', 'motto': 'Hail `@all`0.', 'link4': 'https://rowan.example'}))):
            with self.subTest(part=next(iter(more))):
                body, address, _ = self.done(me, self.save(me, self.edit(me, **more)[1]))
                self.assertEqual((f'bio.php?char={me.acctid}', [('Your page is saved.', [])]), (address, said(body)))
                self.assertEqual(*check())
                self.assertEqual(before, self.left(me))
        self.assertEqual('77', self.row(me)['gold'], 'nothing is paid')
        # What it shows is what the page shows.
        self.assertIn("src='assets/portraits/master/3.svg", body)
        self.assertIn("src='assets/scenes/dragon.svg", body)
        # The form has all of it, as it was typed.
        _, fields = self.edit(me)
        self.assertEqual(('m:3', 'dragon', 'Hail `@all`0.', 'Two lines & <b>more</b>.', 'https://rowan.example'), tuple(fields[name] for name in ('portrait', 'banner', 'motto', 'words', 'link4')))
        # All together, one's own race among the portraits and every part emptied or changed.
        self.query("UPDATE account_pages SET changed='2020-01-02 03:04:05' WHERE acctid=?", [me.acctid])
        body, _, _ = self.done(me, self.save(me, self.edit(me, portrait='r:elf', banner='travel', motto='', words='', link4='', link1='https://one.example', link5='https://five.example')[1]))
        self.assertEqual(('', {'banner': 'travel', 'link1': 'https://one.example', 'link5': 'https://five.example'}, ''), (self.shown(me.acctid), self.kept(me.acctid), self.row(me)['bio']))
        self.assertNotEqual('2020-01-02 03:04:05', self.query('SELECT changed FROM account_pages WHERE acctid=?', [me.acctid])[0]['changed'])
        # Saved with nothing new: nothing is written.
        stored = self.query('SELECT * FROM account_pages')
        self.done(me, self.save(me, self.edit(me)[1]))
        self.assertEqual(stored, self.query('SELECT * FROM account_pages'))
        # From the feed and the Message of the Day the way back is kept through it.
        for end in ('feed', 'motd'):
            edit = self.page(me.request(f'bio.php?op=edit&from={end}'), 200)
            self.assertEqual((f'bio.php?char={me.acctid}&from={end}', 'Your Page'), way(edit))
            inside = re.search(r"(?s)<form class='rz-editpage' method='POST' action='bio\.php\?op=edit&amp;from=%s#rz-page-why'>(.*?)</form>" % end, edit)[1]
            self.assertEqual(f'bio.php?char={me.acctid}&from={end}', self.done(me, self.save(me, self.sends(inside)))[1])

    def test_edit_says_each_fault_under_its_own_box_and_keeps_everything(self):
        me = self.slayer('FaultRowan', level=9, race='Elf')
        self.put(me.acctid, dragonkills=0)
        self.owns(me.acctid, 'c:7', worn='c:7')
        self.done(me, self.save(me, self.edit(me, motto='Before.', words='Before.', link1='https://before.example')[1]))
        stored = (self.query('SELECT * FROM account_pages'), self.row(me)['bio'], self.row(me)['biotime'], self.shown(me.acctid))
        unchanged = lambda: self.assertEqual(stored, (self.query('SELECT * FROM account_pages'), self.row(me)['bio'], self.row(me)['biotime'], self.shown(me.acctid)))  # noqa: E731
        typed = {'portrait': 'r:elf', 'banner': 'forest', 'motto': 'After.', 'words': 'After.', 'link1': 'https://after.example', 'link2': ''}
        long = 'Your words are %s too long. Shorten them and save again. Nothing was saved.'
        for wrong, status, words in (
                ({'motto': 'x' * 61}, 400, 'Your motto is too long: 60 characters at most.' + NOTHING), ({'motto': 'a\x01b'}, 400, 'Your motto cannot hold line breaks or control characters.' + NOTHING), ({'words': 'y' * 256}, 400, long % '1 letter'), ({'words': 'y' * 300}, 400, long % '45 letters'),
                ({'link2': 'http://plain.example'}, 400, 'Link 2 must start with https://.' + NOTHING), ({'link3': 'nonsense'}, 400, 'Link 3 is not a valid address.' + NOTHING), ({'link5': 'https://user:pass@five.example'}, 400, 'Link 5 cannot hold a user name or password.' + NOTHING),
                ({'portrait': 'c:9'}, 409, "You don't own that portrait." + NOTHING), ({'portrait': 'x'}, 409, "You don't own that portrait." + NOTHING), ({'banner': 'dragon'}, 409, 'That banner is for those who slew the Green Dragon.' + NOTHING),
                ({'banner': 'rock'}, 409, 'That banner is for those who slew the Green Dragon.' + NOTHING), ({'banner': 'lodge'}, 409, "That banner is for the Lodge's members." + NOTHING), ({'banner': 'fallback'}, 400, 'There is no such banner.' + NOTHING), ({'banner': '../ui/mark'}, 400, 'There is no such banner.' + NOTHING)):
            with self.subTest(wrong=wrong):
                sent = self.edit(me, **{**typed, **wrong})[1]
                said_, back, _ = self.faults(self.save(me, sent), status, me)
                [field] = wrong
                self.assertEqual({field: words}, said_)
                unchanged()
                # Everything typed and picked is as it was, a pick that isn't there aside.
                for name, value in {**typed, **wrong}.items():
                    if name in ('portrait', 'banner') and name == field:
                        continue
                    self.assertEqual(value.replace('\x01', '') if name == 'motto' else value, back[name].replace('\x01', ''), name)
        # Several at once: each under its own, and nothing of the rest is saved.
        sent = self.edit(me, **{**typed, 'motto': 'x' * 61, 'words': 'y' * 256, 'link2': 'nonsense', 'link4': 'https://localhost', 'banner': 'lodge', 'portrait': 'd'})[1]
        said_, back, all_ = self.faults(self.save(me, sent), 400, me)
        self.assertEqual({'motto', 'words', 'link2', 'link4', 'banner', 'portrait'}, set(said_))
        self.assertEqual(6, len(all_))
        unchanged()
        # Put right from there, it is saved.
        self.done(me, self.save(me, {**back, **typed, 'link4': ''}))
        self.assertEqual(({'banner': 'forest', 'motto': 'After.', 'link1': 'https://after.example'}, 'After.', ''), (self.kept(me.acctid), self.row(me)['bio'], self.shown(me.acctid)))
        # A field too many, one that is none, a form that is too old, and another player's token.
        stored = (self.query('SELECT * FROM account_pages'), self.row(me)['bio'], self.row(me)['biotime'], self.shown(me.acctid))
        odd = 'That form holds something this page does not take.' + NOTHING
        for more in ({'link6': 'https://six.example'}, {'gold': '5000'}, {'pinned': '1'}, {'mottoblocked': '0'}):
            _, _, all_ = self.faults(self.save(me, self.edit(me, motto='Typed.', **more)[1]), 400, me)
            self.assertEqual([odd], all_)
            unchanged()
        self.refused(self.save(me, self.edit(me, csrf_token='0' * 64, motto='', words='', link1='Typed.')[1]), 403, 'That form is too old to use.', 'bio.php?op=edit', 'Typed.')
        unchanged()

    def test_two_tabs_of_the_browser(self):
        me = self.slayer('TabsRowan', level=9)
        _, one = self.edit(me)
        _, two = self.edit(me)
        # The first is saved. The second of two presses on Save, which holds nothing new, gets what the first got.
        for _ in range(2):
            self.done(me, self.save(me, {**one, 'motto': 'From one.', 'banner': 'inn'}))
            self.assertEqual({'motto': 'From one.', 'banner': 'inn'}, self.kept(me.acctid))
        # The other tab's form is of a page that isn't there any more, so it writes over nothing by itself: it says so, with everything that was typed and picked, and Save there saves it.
        said_, back, all_ = self.faults(self.save(me, {**two, 'motto': 'From two.', 'words': 'Typed.', 'banner': 'bank', 'link1': 'https://two.example'}), 409, me)
        self.assertEqual((['That action has expired.' + NOTHING], {'motto': 'From one.', 'banner': 'inn'}, ''), (all_, self.kept(me.acctid), self.row(me)['bio']))
        self.assertEqual(('From two.', 'Typed.', 'bank', 'https://two.example'), tuple(back[name] for name in ('motto', 'words', 'banner', 'link1')))
        self.done(me, self.save(me, back))
        self.assertEqual(({'motto': 'From two.', 'banner': 'bank', 'link1': 'https://two.example'}, 'Typed.'), (self.kept(me.acctid), self.row(me)['bio']))

    def test_what_staff_blocked_and_links_below_their_level_leave_the_rest_to_be_saved(self):
        me = self.slayer('ShutRowan', level=3)
        self.put(me.acctid, dragonkills=0, bio='Blocked words.', biotime='9999-12-31 23:59:59')
        self.query("INSERT INTO account_pages (acctid,motto,mottoblocked,link1) VALUES (?,'`iBlocked for inappropriate usage`i',1,'https://old.example')", [me.acctid])
        self.setting('linklevel', 7)
        body, fields = self.edit(me)
        self.assertEqual({'csrf_token', 'action_token', 'portrait', 'banner'}, set(fields))
        words = plain(main(body))
        for line in ('Your motto has been blocked by the administrators, so you cannot change it.', 'You cannot modify your bio. It has been blocked by the administrators!', 'Links open at level 7.'):
            self.assertIn(line, words)
        # The rest is saved.
        self.done(me, self.save(me, {**fields, 'banner': 'bank'}))
        self.assertEqual({'banner': 'bank', 'motto': '`iBlocked for inappropriate usage`i', 'mottoblocked': '1', 'link1': 'https://old.example'}, self.kept(me.acctid))
        # Each sent by hand is refused, and nothing is saved.
        stored = self.query('SELECT * FROM account_pages'), self.row(me)['bio']
        for more, line in (({'motto': 'Free.'}, 'You cannot modify your motto. It has been blocked by the administrators!'), ({'words': 'Free.'}, 'You cannot modify your bio. It has been blocked by the administrators!'), ({'link2': 'https://new.example'}, 'Links open at level 7.')):
            answer = self.save(me, self.edit(me, banner='stables', **more)[1])
            self.page(answer, 409, 'Edit Your Page')
            self.assertIn(line, plain(answer[2]))
            self.assertEqual(stored, (self.query('SELECT * FROM account_pages'), self.row(me)['bio']))
        # At the level, and with a dragon kill below it, they open.
        for more in ({'level': 7}, {'level': 1, 'dragonkills': 1}):
            self.put(me.acctid, **{'level': 3, 'dragonkills': 0, **more})
            self.assertEqual('https://old.example', self.edit(me)[1]['link1'])

    def test_the_portraits_and_the_banners(self):
        me = self.slayer('PickRowan', race='Dwarf')
        kit = json.loads((fights.ROOT / 'assets/portraits/creature/kit.json').read_text())['creature']
        keys = [f'c:{number}' for number in list(kit)[:20]]
        self.owns(me.acctid, *keys, worn=keys[13])
        body, _ = self.edit(me)
        picks = lambda part, name: re.findall(r"<label class='rz-pickcard( rz-pickcard-shut)?'><input type='radio' name='%s' value='([^']*)'( checked| disabled)?><img src='([^']*)' alt='' width='\d+' height='\d+' loading='lazy'><span>(?:<svg.*?</svg>)?([^<]*)</span></label>" % name, part)  # noqa: E731
        faces = picks(body, 'portrait')
        # The one they wear, their race's, and the others by name; twelve, and the rest behind a line that opens without a script.
        names = sorted((kit[key[2:]]['name'] for key in keys if key != keys[13]), key=str.lower)
        self.assertEqual([keys[13], 'r:dwarf'], [face[1] for face in faces[:2]])
        self.assertEqual(names, [html.unescape(face[4]) for face in faces[2:]])
        self.assertEqual([keys[13]], [face[1] for face in faces if 'checked' in face[2]])
        front, _, rest = body.partition("<details class='rz-morepicks'><summary class='button'>Show All 21</summary>")
        self.assertEqual((12, 9), (len(picks(front, 'portrait')), len(picks(rest, 'portrait'))))
        self.assertIn('The ones you own. Thornquill&#039;s Gallery, on Market Street, paints more.', body)
        # Twelve and no more have no such line; and none that somebody else owns.
        self.query("DELETE FROM module_userprefs WHERE userid=? AND setting IN (" + ','.join('?' * 9) + ')', [me.acctid, *('o:' + key for key in keys[:9])])
        self.assertNotIn('rz-morepicks', self.edit(me)[0])
        # With the gallery off the part isn't there, and a portrait sent is a field too many; the wall still sells when it is on.
        self.query("UPDATE modules SET active=0 WHERE modulename='gallery'")
        body, fields = self.edit(me)
        self.assertEqual((['Your Banner', 'Your Words', 'Your Links'], False), (re.findall(r"<section><h2[^>]*>([^<]*)</h2>", body), 'portrait' in fields))
        self.faults(self.save(me, {**fields, 'portrait': 'r:dwarf'}), 400, me)
        self.done(me, self.save(me, {**self.edit(me)[1], 'motto': 'Without it.'}))
        self.assertEqual({'motto': 'Without it.'}, self.kept(me.acctid))
        # The banners: 24, in their order, and the three that are earned with how.
        self.put(me.acctid, dragonkills=0)
        names = ['The Village', 'The Forest', 'The Inn', 'The Gardens', 'The Road', 'The Fields', 'The Stables', 'The Training Yard', "The Crier's Board", 'Ye Olde Bank', "MightyE's Weaponry", 'Pegasus Armor', "The Healer's Hut", 'The Mercenary Camp', "The Gypsy's Tent", 'The Clan Halls',
                 "Thornquill's Gallery", "Deimos' Haberdashery", 'The Castle Gate', 'The Graveyard', 'The Shades']
        shut = lambda: {html.unescape(name) for closed, _, state, _, name in picks(self.edit(me)[0], 'banner') if closed and 'disabled' in state}  # noqa: E731
        listed = picks(self.edit(me)[0], 'banner')
        self.assertEqual([*names, 'Slay the Green Dragon', 'Slay the Green Dragon', "For the Lodge's members"], [html.unescape(found[4]) for found in listed])
        self.assertEqual(('travel', 24), (listed[18][1], len({found[3] for found in listed})))
        self.assertEqual({'Slay the Green Dragon', "For the Lodge's members"}, shut())
        self.put(me.acctid, donation=1)
        self.assertEqual({'Slay the Green Dragon'}, shut())
        self.put(me.acctid, donation=0, superuser=EDIT_COMMENTS)
        self.assertEqual({'Slay the Green Dragon'}, shut())
        self.put(me.acctid, superuser=0, dragonkills=1)
        self.assertEqual({"For the Lodge's members"}, shut())
        self.assertEqual(["The Dragon's Cave", 'The Curious Looking Rock'], [html.unescape(found[4]) for found in picks(self.edit(me)[0], 'banner')[21:23]])

    # The staff's page -----------------------------------------------------------------------------------------------

    def test_what_staff_do_about_a_page_with_the_gallery_off(self):
        """Players' Pages, a tab of Moderation since maintenance task 99 (Mottos and Links, a page beside Bios, until then), for the same staff, with a letter and a line in the debug log for each press; and a part that
        was taken down shows on the player's page to nobody."""
        you, other = self.someone('StaffMaren', level=9), self.someone('StaffCorwin')
        keeper, player = self.reader('StaffKeeper', superuser=EDIT_COMMENTS), self.reader('StaffRowan')
        self.query("INSERT INTO account_pages (acctid,motto,link1,link2,changed) VALUES (?,'A `$rude`0 motto.','https://one.example','https://two.example','2027-01-01 10:00:00')", [you])
        self.query("INSERT INTO account_pages (acctid,banner,pinned) VALUES (?,'inn',5)", [other])
        for active in (0, 1):
            self.query("UPDATE modules SET active=? WHERE modulename='gallery'", [active])
            with self.subTest(gallery=active):
                self.query("UPDATE account_pages SET motto='A `$rude`0 motto.',mottoblocked=0,link1='https://one.example',link2='https://two.example' WHERE acctid=?", [you])
                self.query('DELETE FROM mail WHERE msgto=?', [you])
                self.query('DELETE FROM moderatedpages')
                self.query('DELETE FROM debuglog WHERE target=? OR actor=?', [you, keeper.acctid])
                listed = lambda: self.show(keeper, 'moderate.php?op=pages', 'Moderation')  # noqa: E731
                rows_ = plain(main(listed()))
                self.assertIn('A rude motto.', rows_)
                self.assertIn('one.example, two.example', rows_)
                self.assertNotIn('StaffCorwin', rows_)
                self.assertIn('A <span', self.theirs(player, you))

                def press(what, why='Not here.', **more):
                    op = 'write' if what.startswith('motto:') else 'takedown'
                    action, sent = next(found for found in self.forms(listed()) if f'op={op}' in found[0] and found[1].get('what') == what)
                    return keeper.request(action, {**{name: value for name, value in sent.items() if not name.startswith('part[')}, **({'why': why} if op == 'takedown' else {}), **more}), action, sent
                # Without a part ticked nothing is taken down; then it is done, once.
                asked, _, _ = press(f'page:{you}')
                self.assertIn('Tick what to take down.', plain(self.page(asked, 400, 'Moderation')))
                self.assertEqual('A `$rude`0 motto.', self.kept(you)['motto'])
                done, action, sent = press(f'page:{you}', **{'part[motto]': '1'})
                self.assertEqual(303, done[0])
                self.assertEqual(('`iBlocked for inappropriate usage`i', '1'), (self.kept(you)['motto'], self.kept(you)['mottoblocked']))
                self.assertIn('Taken down. A letter tells Page StaffMaren why.', plain(listed()))
                self.allow(keeper.acctid, action)
                self.assertEqual((400, 1), (keeper.request(action, {**sent, 'why': 'Again.', 'part[motto]': '1'})[0], len(self.query('SELECT messageid FROM mail WHERE msgto=?', [you]))), 'the page is another one now')
                # What is stopped shows on the page to nobody: a reader sees none, where "Blocked for inappropriate usage" stood until then.
                for reader in (player, keeper):
                    page = self.theirs(reader, you)
                    self.assertNotIn('Blocked for inappropriate usage', page)
                    self.assertNotIn('rude', plain(main(page)))
                    self.assertIn('one.example', page)
                self.assertEqual(303, press(f'motto:{you}')[0][0])
                self.assertNotIn('motto', self.kept(you))
                self.assertEqual(303, press(f'page:{you}', **{'part[links]': '1'})[0][0])
                self.assertEqual({}, self.kept(you))
                self.assertIn('Nobody has written anything there.', plain(listed()))
                self.assertEqual(3, len(self.query('SELECT messageid FROM mail WHERE msgto=?', [you])))
                self.assertEqual(['took down the links on their page', 'took down the motto on their page', 'unblocked the motto'], sorted(re.sub('`.', '', found['message']).replace('Page StaffKeeper ', '') for found in self.query('SELECT message FROM debuglog WHERE target=?', [you])))
        # Its tab is there for the same staff; a player has neither, and no address of it or of the page that was.
        self.assertIn("Players' Pages", plain(self.show(keeper, 'moderate.php')))
        for address in ('moderate.php?op=pages', 'bios.php?op=mottos', 'bios.php'):
            self.allow(player.acctid, address)
            answer = player.request(address)
            self.assertEqual(403, answer[0])
            self.assertNotIn('StaffMaren', answer[2])
        # The gallery's old addresses lead to Edit Your Page and save nothing.
        for method in (None, {'motto': 'By the old form.'}):
            address = 'runmodule.php?module=gallery&op=' + ('saveprofile' if method else 'profile')
            self.allow(player.acctid, address)
            status, headers, _ = player.request(address, method) if method else player.request(address)
            self.assertEqual((303, 'bio.php?op=edit'), (status, headers['Location']))
        self.assertEqual({}, self.kept(player.acctid))

    # What else the page is made of ---------------------------------------------------------------------------------

    def test_new_replies_are_counted_once_a_page(self):
        """The header, the footer and a phone's tab each have the number, and it is read from the database once; Replies has it at none on the same page."""
        me, you = self.reader('OnceRowan'), self.someone('OnceMaren')
        post = self.says('village', me.acctid, 'Mine.')
        self.says('village', you, 'One.', 2, post)
        self.says('village', you, 'Two.', 1, post)
        code = ("$session=['user'=>['acctid'=>%d,'superuser'=>0,'alive'=>1,'clanid'=>0,'clanrank'=>0,'dragonkills'=>0,'prefs'=>[]],'loggedin'=>true];require_once 'lib/pageparts.php';require_once 'lib/posts.php';"
                "$asked=static fn():int=>(int)$GLOBALS['dbinfo']['queriesthishit'];$before=$asked();$first=resurrection_feed_new();$one=$asked()-$before;$again=[resurrection_feed_new(),resurrection_feed_new()];"
                "$more=$asked()-$before-$one;echo json_encode([$first,$again,$one>0,$more]);" % me.acctid)
        self.assertEqual([2, [2, 2], True, 0], json.loads(self.game(code).splitlines()[-1]))
        body = self.show(me, 'village.php')
        self.assertEqual(((2, 'Feed: 2 new replies', True, False), (2, 'Feed: 2 new replies', False)), (feeds.button(body), feeds.tab(body)))
        for page in (self.theirs(me, you), self.page(me.request('mail.php'))):
            self.assertEqual(2, feeds.button(page)[0])
            self.assertFalse(feeds.button(page)[3], 'a player\'s page is not the feed')
        body = self.open(me, 'feed.php?op=replies')
        self.assertEqual(((0, 'Feed', False, True), (0, 'Feed', True)), (feeds.button(body), feeds.tab(body)))


if __name__ == '__main__':
    unittest.main()
