"""A player's portrait and name open their own page (maintenance tasks 94 and 98; docs/UI-DESIGN-SPEC.md, "Your own page").

In the character panel, the strip and the phone's header, which are what the three widths show: the link on every page a
player is signed in on, a fight, an event, a new day, a press and a paper among them, since their page is a paper; that it
needs no allowing and changes nothing of the page it was pressed on; the way back; and no link on the player's own page, on
a page that is never kept and on one whose bytes are always the same.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree.
"""
import html
import json
import re
import unittest

import test_dragon_pages_http as dragon
import test_fight_page_http as fights
from test_dead_pages_http import shown

LINK = re.compile(r'<a class="(rz-me(?: rz-me-portrait)?)"( aria-hidden="true" tabindex="-1")? href="([^"]+)">(.*?)</a>', re.S)
WAY = re.compile(r'<a class="rz-wayout" href="([^"]+)"')
GALLERY = 'runmodule.php?module=gallery'
FIXTURE = 'resurrectionownfixture'
PRIVATE = f'runmodule.php?module={FIXTURE}'
# A module's page with a part that is the player's alone, which the game never keeps: the way back asks for the page anew (The Crier's Board's had one, until maintenance task 101).
MODULE = """<?php
function NAME_getmoduleinfo(){return ['name'=>'Own Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_run(){
	page_header('The Fixture');
	rawoutput('<p>Everybody reads this.</p>');
	resurrection_private_output('<p>'.(int)$GLOBALS['session']['user']['acctid'].' alone reads this.</p>');
	villagenav();
	page_footer();
}
"""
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
        cls.module = fights.ROOT / 'modules' / (FIXTURE + '.php')
        with cls.module.open('x') as out:
            out.write(MODULE.replace('NAME', FIXTURE))
        cls.query("INSERT INTO modules (modulename,formalname,category,active,version) VALUES (?,'Own Fixture','Tests',0,'1')", [FIXTURE])

    @classmethod
    def tearDownClass(cls):
        try:
            cls.module.unlink()
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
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

    LEFT = ('allowednavs', 'restorepage', 'badguy', 'specialinc', 'location', 'turns', 'hitpoints', 'lastnewday', 'soulpoints', 'specialmisc')

    def left(self, client):
        """What is stored of the page a player left: its links, its address, what was going on there, and its kept page."""
        row = self.row(client)
        return {**{name: row[name] for name in self.LEFT}, 'kept': self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid])}

    def linked(self, client, body, places=3, end=''):
        """The page has the portrait and the name in `places` places, each a link to the player's own page, which no page has to allow."""
        found = self.links(body)
        address = f'bio.php?char={client.acctid}{end}'
        self.assertEqual({address}, {one[2] for one in found}, shown(body)[:600])
        self.assertEqual([('rz-me', False)] * places, [one[:2] for one in found if one[0] == 'rz-me'])
        self.assertEqual([('rz-me rz-me-portrait', True)] * places, [one[:2] for one in found if one[0] != 'rz-me'])
        for kind, _, _, inside in found:
            if kind == 'rz-me':
                self.assertIn('Rowan', inside)
                self.assertNotIn('<img', inside)
            else:
                self.assertRegex(inside, r'\A<img [^>]*src="assets/')
        self.assertEqual([], [link for link in self.allowed(client) if link.startswith('bio.php')])
        return address

    def unlinked(self, client, body):
        self.assertIn('rz-statname', body, 'a page without the character panel proves nothing')
        self.assertEqual([], self.links(body), shown(body)[:600])

    def there_and_back(self, client, address, way='badnav.php', words='The Game'):
        """One press to the player's own page, which changes nothing of the page that was left, and its way back pressed: what opens then."""
        before = self.left(client)
        bio = self.page(client.request(address), 200)
        self.assertEqual(['Gold Rowan <b>'], [html.unescape(t) for t in re.findall(r'<h1[^>]*>([^<]*)</h1>', bio)])
        self.assertEqual([], self.links(bio), 'no link on their own page')
        self.assertIn('>Edit Your Page</a>', bio)
        found = WAY.search(bio) or re.search(r'<a href="([^"]+)"[^>]*class=[\'"]rz-navitem nav[\'"][^>]*>(?:(?!</a>).)*?' + re.escape(words), bio, re.S)
        self.assertIsNotNone(found, shown(bio)[:600])
        self.assertEqual(way, keyless(found[1]))
        self.assertIn(words, html.unescape(re.sub(r'<[^>]+>', ' ', bio)))
        self.assertEqual(before, self.left(client), 'the page that was left is as it was')
        return client.request(html.unescape(found[1]))

    def back_in_the_game(self, client, body, answer):
        """The way back's answer is the page that was left, as it was kept; one with a part of the player's own, which is never kept, is asked for again."""
        status, headers, found = answer
        if status in (302, 303):
            status, headers, found = client.request(headers['Location'])
        self.assertEqual(200, status, shown(found)[:600])
        titles = lambda page: [html.unescape(t) for t in re.findall(r'<h1[^>]*>([^<]*)</h1>', page)]  # noqa: E731
        self.assertEqual(titles(body), titles(found))
        return found

    # The tests ------------------------------------------------------------------------------------------------------

    def test_the_link_on_each_kind_of_page_and_the_way_back(self):
        me = self.hero('OwnPages')
        self.turn('dag', FIXTURE)
        self.setting('borrowperlevel', 20)
        other = self.hero('OwnPagesOther')
        for address in ('village.php', 'forest.php', 'bank.php', 'bank.php?op=borrow', 'inn.php', 'inn.php?op=converse', 'inn.php?op=bartender&act=colors', 'gardens.php', 'weapons.php', 'about.php', 'about.php?op=license',
                        'news.php', 'list.php', 'hof.php', GALLERY, GALLERY + '&op=rolls', GALLERY + '&op=wall', PRIVATE, 'runmodule.php?module=dag&op=list', 'lodge.php', 'prefs.php'):
            with self.subTest(address=address):
                self.linked(me, self.get(me, address))
        # Pressed, and back: the page that was left opens as it was, and its next press works.
        for address in ('village.php', 'bank.php', 'inn.php?op=converse', 'forest.php', GALLERY + '&op=rolls', GALLERY, PRIVATE, 'about.php?op=license'):
            with self.subTest(press=address):
                body = self.get(me, address)
                again = self.back_in_the_game(me, body, self.there_and_back(me, self.linked(me, body)))
                self.assertEqual(set(self.links(body)), set(self.links(again)))
                # A link that stands on it, in the order they stand there; an address that only a form goes to is none.
                onward = next(link for link in dict.fromkeys(html.unescape(found) for found in re.findall(r'<a [^>]*href=["\']([^"\']+)["\']', again)) if link in self.allowed(me) and keyless(link) != address
                              and link.startswith(('village.php', 'inn.php', 'news.php', 'about.php', 'runmodule.php', 'forest.php', 'bank.php')) and 'op=search' not in link)
                self.assertIn(me.request(onward)[0], (200, 302, 303), onward)
                self.assertNotIn('badnav.php', str(self.row(me)['restorepage']))
        # Somebody else's page has one's own behind the portrait, and it leads back to where the first was opened.
        body = self.page(me.request(f'bio.php?char={other.acctid}'), 200)
        self.there_and_back(me, self.linked(me, body))

    def test_the_dead_have_it_too(self):
        me = self.hero('OwnDead', alive=0, hitpoints=0)
        for address in ('shades.php', 'graveyard.php', 'graveyard.php?op=enter'):
            with self.subTest(address=address):
                body = self.get(me, address)
                self.back_in_the_game(me, body, self.there_and_back(me, self.linked(me, body)))

    def test_a_fight_an_event_and_a_new_day_are_as_they_were(self):
        me = self.hero('OwnFights')
        self.linked(me, self.get(me, 'forest.php'))
        self.stored_fight(me, 'forest', self.foe(fights.STEAM, 100, 100))
        body = self.get(me, 'forest.php?op=fight')
        answer = self.there_and_back(me, self.linked(me, body))
        self.back_in_the_game(me, body, answer)
        self.assertNotEqual('', self.row(me)['badguy'])
        # The fight's next press still works: its links are what they were.
        onward = next(link for link in self.allowed(me) if link.startswith('forest.php?op=fight'))
        self.assertEqual(200, me.request(onward)[0])
        self.put(me.acctid, badguy='', specialinc='module:goldmine')
        self.turn('goldmine')
        body = self.get(me, 'forest.php')
        self.assertEqual('module:goldmine', self.row(me)['specialinc'])
        self.back_in_the_game(me, body, self.there_and_back(me, self.linked(me, body)))
        self.assertEqual('module:goldmine', self.row(me)['specialinc'])
        # A new day that waits is not begun by it, and waits behind it.
        self.put(me.acctid, specialinc='', lastnewday='', lasthit='2000-01-01 00:00:00')
        body = self.get(me, 'newday.php')
        self.there_and_back(me, self.linked(me, body))

    def test_a_press_a_paper_and_ones_own_page(self):
        me = self.hero('OwnEvery')
        self.turn('darkhorse')
        # The Dark Horse's way out is a press: it has the link as every page does.
        self.put(me.acctid, specialinc='module:darkhorse')
        body = self.get(me, 'forest.php?op=tavern')
        self.assertIn('rz-wayout-press', body)
        self.back_in_the_game(me, body, self.there_and_back(me, self.linked(me, body)))
        self.put(me.acctid, specialinc='')
        # Every paper has it too, and the page's way back is where the first was opened.
        self.get(me, 'village.php')
        for paper, way, words in (('mail.php', 'badnav.php', 'The Game'), ('petition.php?op=faq', 'badnav.php', 'The Game'), ('feed.php', 'feed.php', "The Crier's Board"), ('motd.php', 'motd.php', 'The Message of the Day')):
            with self.subTest(paper=paper):
                body = self.page(me.request(paper), 200)
                end = {'feed.php': '&from=feed', 'motd.php': '&from=motd'}.get(way, '')
                self.assertEqual(200, self.there_and_back(me, self.linked(me, body, end=end), way, words)[0])
        # One's own page, by number and by login, with its Honors and Edit Your Page's way back to it.
        for address in (f'bio.php?char={me.acctid}', 'bio.php?char=OwnEvery', f'bio.php?char={me.acctid}&tab=honors', f'bio.php?char={me.acctid}&ret=village.php'):
            with self.subTest(address=address):
                self.unlinked(me, self.page(me.request(address), 200))
        self.linked(me, self.page(me.request('bio.php?op=edit'), 200))

    def test_no_link_on_a_page_that_is_never_kept_or_always_the_same(self):
        """account.php's pages have the same bytes for everybody (RESURRECTION_QUIET_FOOTER), and a one-time page is never kept (RESURRECTION_NO_KEPT_PAGE)."""
        me = self.hero('OwnQuiet')
        self.linked(me, self.get(me, 'village.php'))
        status, _, body = me.request('account.php?op=forgot')
        self.assertIn(status, (200, 404), body[:300])
        self.assertEqual([], self.links(body))
        self.assertNotIn(f'bio.php?char={me.acctid}', body)
        # The one place that decides it, for both kinds.
        for name in ('RESURRECTION_NO_KEPT_PAGE', 'RESURRECTION_QUIET_FOOTER'):
            with self.subTest(constant=name):
                code = "require_once 'lib/pageparts.php';$session=['user'=>['acctid'=>7]];%sresurrection_own_page_way();echo json_encode($GLOBALS['resurrection_own_page']);"
                self.assertEqual('bio.php?char=7', json.loads(self.game(code % '').splitlines()[-1]))
                self.assertIsNone(json.loads(self.game(code % f"define('{name}',true);").splitlines()[-1]))

    def test_an_older_template_and_the_safe_frame_have_it_too(self):
        with self.older_template('wayout|strip|stripportrait|stripcount', 1):
            older = self.hero('OwnOlder')
            # No strip in this one: the panel and the phone's header.
            for address in ('village.php', 'forest.php', GALLERY + '&op=rolls'):
                with self.subTest(older=address):
                    body = self.get(older, address)
                    answer = self.there_and_back(older, self.linked(older, body, 2))
                    # The gallery names its way out without a row of its own, and this frame has nowhere to add it: that page allows nothing to come back to.
                    if 'gallery' not in address:
                        self.back_in_the_game(older, body, answer)
        with self.safe_frame():
            me = self.hero('OwnSafe')
            # The safe frame's header has no place for the phone's: the panel and the strip.
            self.linked(me, self.get(me, 'forest.php'), 2)

if __name__ == '__main__':
    unittest.main()
