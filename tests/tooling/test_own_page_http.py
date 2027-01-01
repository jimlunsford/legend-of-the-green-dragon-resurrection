"""A player's portrait and name open their own page (maintenance task 94; docs/UI-DESIGN-SPEC.md, "Your own page").

In the character panel, the strip and the phone's header, which are what the three widths show: the link on each kind of
page a player may leave, its address and the way back from the page it opens, and no link where the page does not let the
player leave, in a fight, an event, a new day, on a press, on a paper and on the player's own page.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree.
"""
import html
import re
import unittest
import urllib.parse

import test_dragon_pages_http as dragon
import test_fight_page_http as fights
from test_dead_pages_http import shown

LINK = re.compile(r'<a class="(rz-me(?: rz-me-portrait)?)"( aria-hidden="true" tabindex="-1")? href="([^"]+)">(.*?)</a>', re.S)
WAY = re.compile(r'<a class="rz-wayout" href="([^"]+)"')
GALLERY = 'runmodule.php?module=gallery'
BOARD = 'runmodule.php?module=criersboard'
NAME = '`^Gold`0 Rowan <b>'


def keyless(address):
    """An address without the page counter."""
    return re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(address))


class OwnPageHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page',
                  'form', 'show', 'press', 'actions', 'everything', 'seed', 'older_template', 'safe_frame', 'journey', 'stored_fight', 'foe'):
        locals()[_name] = fights.FightPageHttpTests.__dict__.get(_name)
    del _name
    safe_frame = dragon.DragonPagesHttpTests.__dict__['safe_frame']

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)

    @classmethod
    def tearDownClass(cls):
        fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)

    def tearDown(self):
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def turn(self, *modules):
        self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(modules)) + ')', list(modules))

    def hero(self, login, **fields):
        return self.player(login, **{'name': NAME, 'gold': 1000, 'gems': 5, **fields})

    def get(self, client, address, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status)

    def allowed(self, client):
        return set(self.read(self.row(client)['allowednavs']) or {})

    def links(self, body):
        """Every link to the player's own page: (class, hidden, address, what is in it)."""
        return [(kind, hidden != '', html.unescape(address), inside) for kind, hidden, address, inside in LINK.findall(body)]

    def mine(self, client, back):
        return f'bio.php?char={client.acctid}&ret=' + urllib.parse.quote(back, safe='')

    def linked(self, client, body, back, places=3):
        """The page has the portrait and the name in `places` places, each a link to the player's own page, back to `back`."""
        found = self.links(body)
        address = self.mine(client, back)
        self.assertEqual({address}, {one[2] for one in found}, shown(body)[:600])
        self.assertEqual([('rz-me', False)] * places, [one[:2] for one in found if one[0] == 'rz-me'])
        self.assertEqual([('rz-me rz-me-portrait', True)] * places, [one[:2] for one in found if one[0] != 'rz-me'])
        for kind, _, _, inside in found:
            if kind == 'rz-me':
                self.assertIn('Rowan', inside)
                self.assertNotIn('<img', inside)
            else:
                self.assertRegex(inside, r'\A<img [^>]*src="assets/')
        self.assertIn(address, self.allowed(client))
        return address

    def unlinked(self, client, body):
        self.assertIn('rz-statname', body, 'a page without the character panel proves nothing')
        self.assertEqual([], self.links(body), shown(body)[:600])
        self.assertEqual([], [address for address in self.allowed(client) if address.startswith(f'bio.php?char={client.acctid}&')])

    def there_and_back(self, client, address, back):
        """One press to the player's own page, whose way out is `back`, and one press back."""
        bio = self.page(client.request(address), 200)
        self.assertEqual(['Gold Rowan <b>'], [html.unescape(t) for t in re.findall(r'<h1[^>]*>([^<]*)</h1>', bio)])
        self.assertEqual([], self.links(bio), 'no link on their own page')
        # Its way out beside the title, or in an older template the menu's row.
        way = WAY.search(bio) or re.search(r'<a href="([^"]+)"[^>]*class=[\'"]rz-navitem nav[\'"][^>]*>(?:(?!</a>).)*?Return whence you came', bio, re.S)
        self.assertIsNotNone(way, shown(bio)[:600])
        self.assertEqual(back, keyless(way[1]))
        return self.page(client.request(html.unescape(way[1])), 200)

    # The tests ------------------------------------------------------------------------------------------------------

    def test_the_link_on_each_kind_of_page_and_the_way_back(self):
        me = self.hero('OwnPages')
        self.turn('dag')
        self.setting('borrowperlevel', 20)
        for address, back in (('village.php', 'village.php'), ('forest.php', 'village.php'), ('bank.php', 'village.php'), ('inn.php', 'village.php'),
                              ('inn.php?op=converse', 'inn.php'), ('gardens.php', 'village.php'), ('weapons.php', 'village.php'),
                              ('about.php', 'news.php'), ('about.php?op=license', 'about.php'), ('news.php', 'village.php'),
                              ('runmodule.php?module=gallery&op=rolls', GALLERY), ('runmodule.php?module=gallery&op=wall', GALLERY), ('runmodule.php?module=dag&op=list', 'inn.php')):
            with self.subTest(address=address):
                self.linked(me, self.get(me, address), back)
        for address, back, lands in (('village.php', 'village.php', 'Degolburg'), ('bank.php', 'village.php', 'Degolburg'), ('inn.php?op=converse', 'inn.php', None),
                                     ('forest.php', 'village.php', 'Degolburg'), ('runmodule.php?module=gallery&op=rolls', GALLERY, "Thornquill's Gallery"),
                                     ('about.php', 'news.php', 'Daily News'), ('about.php?op=license', 'about.php', 'About Resurrection')):
            with self.subTest(press=address):
                found = self.linked(me, self.get(me, address), back)
                self.there_and_back(me, found, back)
        # The gallery's and the board's front pages leave by a step of their own, op=leave: the way back is the front page itself.
        self.turn('criersboard')
        for address, lands in ((GALLERY, "Thornquill's Gallery"), (BOARD, "The Crier's Board")):
            with self.subTest(front=address):
                body = self.get(me, address)
                self.assertEqual(address + '&op=leave', keyless(WAY.search(body)[1]))
                found = self.there_and_back(me, self.linked(me, body, address), address)
                self.assertEqual([lands], [html.unescape(t) for t in re.findall(r'<h1[^>]*>([^<]*)</h1>', found)])
        # A bank page of its own leads back to the bank.
        self.linked(me, self.get(me, 'bank.php?op=borrow'), 'bank.php')
        # Somebody else's page: its way out is where the list was, and the link leads back to it.
        other = self.hero('OwnPagesOther')
        body = self.get(me, f'bio.php?char={other.acctid}&ret=forest.php')
        self.there_and_back(me, self.linked(me, body, 'forest.php'), 'forest.php')

    def test_the_dead_have_it_too(self):
        me = self.hero('OwnDead', alive=0, hitpoints=0)
        for address, back in (('shades.php', 'shades.php'), ('graveyard.php', 'shades.php'), ('graveyard.php?op=enter', 'graveyard.php')):
            with self.subTest(address=address):
                self.linked(me, self.get(me, address), back)
        self.there_and_back(me, self.linked(me, self.get(me, 'shades.php'), 'shades.php'), 'shades.php')

    def test_a_fight_an_event_and_a_new_day_are_not_left_by_it(self):
        me = self.hero('OwnFights')
        # With nothing under way the forest has it.
        self.linked(me, self.get(me, 'forest.php'), 'village.php')
        self.stored_fight(me, 'forest', self.foe(fights.STEAM, 100, 100))
        body = self.get(me, 'forest.php?op=fight')
        self.unlinked(me, body)
        status, headers, _ = me.request(self.mine(me, 'forest.php'))
        self.assertEqual((302, 'badnav.php'), (status, headers['Location'].split('?')[0]))
        self.put(me.acctid, badguy='', specialinc='module:goldmine')
        self.turn('goldmine')
        body = self.get(me, 'forest.php')
        self.assertEqual('module:goldmine', self.row(me)['specialinc'])
        self.unlinked(me, body)
        status, headers, _ = me.request(self.mine(me, 'forest.php'))
        self.assertEqual((302, 'badnav.php'), (status, headers['Location'].split('?')[0]))
        # A new day has no link: it is left by beginning it.
        self.put(me.acctid, specialinc='', lastnewday='', lasthit='2000-01-01 00:00:00')
        self.unlinked(me, self.get(me, 'newday.php'))

    def test_no_link_on_a_press_a_paper_or_ones_own_page(self):
        me = self.hero('OwnNever')
        self.turn('darkhorse')
        # The same player has it in the village.
        self.linked(me, self.get(me, 'village.php'), 'village.php')
        # The Dark Horse's way out is a press.
        self.put(me.acctid, specialinc='module:darkhorse')
        body = self.get(me, 'forest.php?op=tavern')
        self.assertIn('rz-wayout-press', body)
        self.unlinked(me, body)
        self.put(me.acctid, specialinc='')
        # A paper's way out is badnav.php.
        self.allow(me.acctid, 'mail.php')
        paper = self.page(me.request('mail.php'), 200)
        self.assertEqual([], self.links(paper))
        # One's own page, by number and by login.
        for address in (f'bio.php?char={me.acctid}&ret=village.php', 'bio.php?char=OwnNever&ret=village.php'):
            with self.subTest(address=address):
                self.unlinked(me, self.get(me, address))
        # A way out with words of its own after it is another page than bio.php would return to.
        self.unlinked(me, self.get(me, 'inn.php?op=bartender&act=colors'))

    def test_an_older_template_and_the_safe_frame_have_it_too(self):
        with self.older_template('wayout|strip|stripportrait|stripcount', 1):
            older = self.hero('OwnOlder')
            # No strip in this one: the panel and the phone's header.
            for address, back in (('village.php', 'village.php'), ('forest.php', 'village.php'), ('runmodule.php?module=gallery&op=rolls', None)):
                with self.subTest(older=address):
                    body = self.get(older, address)
                    if back is None:
                        # The gallery names its way out without a row of its own, and this frame has nowhere to add it.
                        self.assertEqual([], self.links(body))
                    else:
                        self.there_and_back(older, self.linked(older, body, back, 2), back)
        with self.safe_frame():
            me = self.hero('OwnSafe')
            # The safe frame's header has no place for the phone's: the panel and the strip.
            self.linked(me, self.get(me, 'forest.php'), 'village.php', 2)

if __name__ == '__main__':
    unittest.main()
