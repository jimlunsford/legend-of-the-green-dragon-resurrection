"""The inn, its drinks and its rooms (maintenance task 60; docs/UI-DESIGN-SPEC.md, "The inn", "The barkeep", "The elixirs" and
"A room for the night"), played over HTTP as a player plays them.

- The inn's one group of links, "Things to Do", its keys, its story, what the hooks bring, an event, a closed talk.
- The barkeep: his drinks as rows, how drunk you are, what else he has, his talk; each drink to the number, with the dice
  held, the answer, the debug log; what cannot be had and why; the dwarves' bar and a module's own.
- The elixirs, each to the number, at each way of pricing them, the two that ask, and the box for more than one dose.
- A room from the purse and from the bank, to the gold piece, with each kind of fee; paid already; logged out.
- A price, a level or the gold changed while the page is open; a form sent twice, two at once, another player's, another
  form's: nothing is paid that the button did not say.
- Back to Dag from a player's page. Every line of 1.1.2's inn, bar, elixirs and room, by name. A host's own names, older
  template and the safe frame.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree; test_shop_pages_http.py's readers
read a row and the answer. A module of this file's stands for a host's: it writes into the inn's hooks, seeds the dice as a
drink is bought, and makes a bar of its own with drinks-text and drinks-check.
"""
import base64
import html
import json
import re
import subprocess
import threading
import unittest
import urllib.parse
from contextlib import contextmanager

import test_fight_page_http as fights
import test_shop_pages_http as shops
import test_bank_pages_http as bank
import test_village_page_http as village
from php_runtime import PHP_STRICT, php_output

ROOT = fights.ROOT
said, plain = fights.said, fights.plain
way_out = bank.way_out
FIXTURE = 'resurrectioninnfixture'
INN, KEEP = "The Boar's Head Inn", 'Cedrik the Barkeep'
ACTIVE = ['drinks', 'cedrikspotions', 'dag', 'lovers', 'sethsong']
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Inn Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_inn_does', '')), true);}
function NAME_dohook($hook,$args){
	global $session;
	if ($hook==='innchatter' && NAME_does('chatter')) $args = ['`5the fixture'];
	if ($hook==='inn-desc' && NAME_does('tells')) output('`n`2The fixture\'s corner line.`0`n');
	if ($hook==='inn' && NAME_does('tells')) output('`3The fixture\'s inn line.`0`n');
	if ($hook==='inn' && NAME_does('leads')) { addnav('Things to do'); addnav('Z?The Fixture\'s Table','runmodule.php?module=NAME'); }
	if ($hook==='innrooms' && NAME_does('tells')) output('`2The fixture\'s line about rooms.`0`n');
	if ($hook==='blockcommentarea' && NAME_does('closed') && ($args['section'] ?? '') === 'inn') $args['block'] = 'yes';
	if ($hook==='header-inn' && NAME_does('gift') && httpget('op') === 'bartender' && httpget('act') == '') {
		addnav_notl(sanitize(getsetting('barkeep','`tCedrik')));
		addnav('A Gift','runmodule.php?module=NAME&op=gift');
	}
	if ($hook==='ale' && NAME_does('menu')) addnav('A Table of Our Own','runmodule.php?module=NAME&op=table');
	// The dice are held: seeded as a drink is weighed under the lock, just before it is rolled.
	if ($hook==='drinks-check' && NAME_does('dice')) mt_srand((int)getsetting('fixture_inn_seed', 1));
	if ($hook==='drinks-check' && NAME_does('bar') && $session['user']['location'] === 'Fixture Town') $args['allowdrink'] = (int)$args['drinkid'] === 1 ? 1 : 0;
	if ($hook==='drinks-text' && NAME_does('bar') && $session['user']['location'] === 'Fixture Town') {
		$args['title'] = NAME_does('percent') ? '100% %s Bar' : 'The Fixture Bar';
		$args['barkeep'] = '`5Fixie';
		$args['return'] = 'B?Return to the Bar';
		$args['returnlink'] = 'runmodule.php?module=NAME&op=bar';
		$args['demand'] = 'You rap the counter';
		$args['toodrunk'] = ' and {barkeep} shakes their head.';
		$args['toomany'] = '{barkeep} says that is enough of the strong stuff.';
	}
	return $args;
}
function NAME_runevent($type, $link){ output('`2The fixture\'s event at the inn.`0`n'); }
function NAME_run(){
	page_header('The Fixture Bar');
	addnav('Drinks');
	modulehook('ale');
	output('The fixture\'s bar line.');
	require_once('lib/villagenav.php');
	villagenav();
	page_footer();
}
"""
HOOKS = ['innchatter', 'inn-desc', 'inn', 'innrooms', 'blockcommentarea', 'header-inn', 'ale', 'drinks-check', 'drinks-text']
SETTINGS = dict(innchance=0, villagechance=0, innfee='5%', barkeep='`tCedrik', barmaid='`%Violet', bard='`^Seth', innname=INN, pvp=1,
                allowspecialswitch=1)
POTIONS = dict(ischarm=1, ismax=1, istemp=1, isforget=1, istrans=1, charmcost=2, maxcost=2, tempcost=2, forgcost=2, transcost=2, random=0,
               minrand=2, maxrand=5, randcost=2, transmuteturns=10, defmod=.75, atkmod=.75, survive=1, charmgain=1, vitalgain=1, tempgain=20, carrydk=1)
ALE = '25% more attack for 10 rounds. May heal you or add a forest fight.'
MARTINI = '10% more attack, 50% more damage and 10% less defense for 12 rounds. May heal or hurt you, and may add or cost a forest fight.'
MULE = '30% more damage for 15 rounds, and foes who hit you are hurt back. May hurt you or add forest fights.'
NO_MONEY = "You don't have enough money. How can you buy {} if you don't have any money!?!"
DEMAND = 'Pounding your fist on the bar, you demand another drink'
CHANGED = 'Your situation changed. Return to the inn and ask again.'
EXPIRED = 'That action has expired'
HISTORICAL = 'historical-source-1.1.2'


def words(markup):
    """Markup as a reader sees it: its blocks and its lines apart, its spaces one."""
    return re.sub(r'\s+([.,;:?!)])', r'\1', plain(re.sub(r'<br ?/?>|</(?:p|div|li|h2|summary|label)>', ' ', markup)))


def content(body):
    """The page's card."""
    found = body[body.index('id="rz-content"'):body.index('</main>')]
    return found[found.index('>') + 1:]


def stories(body):
    """Each block of the story, as words."""
    return [words(found) for found in re.findall(r'<div class="rz-(?:inn-story|shop-story|shop-lines)[^"]*">(.*?)</div>(?=\s*(?:<(?!br)|\Z))', content(body), re.S)]


def menu(body):
    """The menu: (heading, None, '') and (words, address, key), in the page's order, without the way out's row."""
    found = re.search(r'<nav class="rz-nav".*?</nav>', body, re.S)
    if found is None:
        return []
    listed = re.sub(r'<div class="rz-navout">.*?</div>', '', found[0], flags=re.S)
    entries = []
    # A press (Seth's song, since maintenance task 64) is a form with a button in the link's place: read as the link it was.
    listed = re.sub(r'<form method="POST" action="([^"]+)" class="rz-navpress">.*?<button type="submit" class="rz-navitem nav"( accesskey="." aria-keyshortcuts=".")[^>]*>(.*?)</button></form>',
                    r'<a href="\1"\2 class="rz-navitem nav" >\3</a>', listed, flags=re.S)
    for head, href, key, label in re.findall(r'<h2 class="rz-navhead">(.*?)</h2>|<a href="([^"]+)"\s*(?:accesskey="(.)" aria-keyshortcuts=".")?\s*class="rz-navitem nav"\s*[^>]*>.*?<span class="rz-navlabel">(.*?)</span></a>', listed, re.S):
        entries.append((plain(head), None, '') if head else (plain(label), re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(href)), key))
    return entries


def also(body):
    """What else the barkeep has, and the way back from a drink: (words, address, key)."""
    found = []
    for listed in re.findall(r'<ul class="rz-also rz-else[^"]*">(.*?)</ul>', body, re.S):
        for href, key, label in re.findall(r'<a href="([^"]+)"(?: accesskey="(.)" aria-keyshortcuts=".")?\s*[^>]*>(?:<span class="rz-key"[^>]*>.</span>)?<span>(.*?)</span></a>', listed, re.S):
            found.append((plain(label), re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(href)), key))
    return found


def answer(body):
    """The answer at the top: (heading, what it says, [(icon, number, words)], lost), or None."""
    boxes = re.findall(r'<section class="rz-answer( rz-answer-lost)?" role="status"><h2>([^<]*)</h2>(.*?)</section>', body, re.S)
    if not boxes:
        return None
    assert len(boxes) == 1, 'one answer'
    lost, heading, inside = boxes[0]
    told, _, numbers = inside.partition('<ul class="rz-gains">')
    gains = [(icon or '', html.unescape(number), html.unescape(what)) for icon, number, what in re.findall(
        r'<li>(?:<img class="rz-gain-icon" src="assets/icons/([a-z]+)\.svg[^"]*" alt="" width="28" height="28">)?<span class="rz-gain-text"><b class="rz-gain-number">([^<]*)</b> '
        r'<span class="rz-gain-words">([^<]*)</span></span>', numbers)]
    return html.unescape(heading), words(told), gains, lost != ''


def rows(body):
    """Each row of a bar or of the elixirs: name, line, and what stands at its end (a form, a quiet link, words, or a part
    that asks first: its summary's words and label, what it says, and its form)."""
    found = []
    for classes, inner in re.findall(r'<li class="(rz-ware[^"]*)">(.*?)</li>', body, re.S):
        name, line, side = re.fullmatch(r'<div class="rz-ware-text"><b>(.*?)</b>(?:<p>(.*?)</p>)?</div>(.*)', inner.strip(), re.S).groups()
        asks = re.fullmatch(r'<details class="rz-sure"><summary class="button" aria-label="([^"]*)">(.*?)</summary><div class="rz-sure-ask"><p>(.*?)</p>(.*)</div></details>', side.strip(), re.S)
        if asks:
            side_is = {**shops.control(asks[4]), 'kind': 'asks', 'summary': words(asks[2]), 'summary_label': html.unescape(asks[1]), 'loses': words(asks[3])}
        elif side.strip():
            side_is = shops.control(side)
        else:
            side_is = {'kind': 'none'}
        found.append({'classes': classes.split(), 'name': plain(name), 'line': plain(line or ''), **side_is})
    return found


def fold(body):
    """The box for more than one dose: (summary, address, hidden fields, label, the wishes as (value, words, checked)), or None."""
    found = re.search(r'<details class="rz-atonce"><summary>(.*?)</summary>\s*<form action=\'([^\']+)\' method=\'POST\'>(.*?)</form></details>', body, re.S)
    if found is None:
        return None
    wishes = [(int(value), words(label), checked != '') for value, checked, label in
              re.findall(r'<label><input type="radio" name="wish" value="([1-5])"( checked)?>(.*?)</label>', found[3], re.S)]
    return (plain(found[1]), html.unescape(found[2]), dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)">', found[3])),
            plain(re.search(r"<label for='cedrik-gemcount'>(.*?)</label>", found[3])[1]), wishes)


class InnPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'show', 'older_template', 'form', 'everything'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    template = village.VillagePageHttpTests.__dict__['template']
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.second = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.second.open('x') as file:
            file.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in HOOKS:
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        cls.drinks = {row['name']: row for row in cls.query('SELECT * FROM drinks')}
        cls.kept_drinks = cls.query('SELECT drinkid,active,costperlevel FROM drinks')

    @classmethod
    def tearDownClass(cls):
        try:
            cls.second.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM module_event_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * (len(ACTIVE) + 1)) + ')', [*ACTIVE, FIXTURE])
        for name, value in SETTINGS.items():
            self.setting(name, value)
        self.setting('fixture_inn_does', '')
        self.setting('fixture_inn_seed', 1)
        self.potions(**POTIONS)
        self.drink_settings(maxdrunk=66, hardlimit=3)
        self.query("DELETE FROM module_objprefs WHERE modulename='racedwarf'")

    def tearDown(self):
        self.query('DELETE FROM module_event_hooks WHERE modulename=?', [FIXTURE])
        for row in self.kept_drinks:
            self.query('UPDATE drinks SET active=?,costperlevel=? WHERE drinkid=?', [row['active'], row['costperlevel'], row['drinkid']])
        self.query("DELETE FROM drinks WHERE name LIKE 'Fixture%'")
        self.query("DELETE FROM module_objprefs WHERE modulename='racedwarf'")
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_inn_does', ' '.join(what))

    def module_setting(self, module, name, value):
        self.query('DELETE FROM module_settings WHERE modulename=? AND setting=?', [module, name])
        self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', [module, name, str(value)])

    def potions(self, **values):
        for name, value in values.items():
            self.module_setting('cedrikspotions', name, value)

    def drink_settings(self, **values):
        for name, value in values.items():
            self.module_setting('drinks', name, value)

    def guest(self, login, prefs=(), **fields):
        """A player at the inn: level 8, 1,457 gold on them and 3,741 in the bank, 6 gems, 73 of 96 hit points."""
        values = dict(gold=1457, goldinbank=3741, gems=6, hitpoints=73, maxhitpoints=96, turns=10, charm=3, sex=0, boughtroomtoday=0)
        return self.player(login, prefs, **{**values, **fields})

    def pref(self, client, module, name, value=None):
        if value is not None:
            self.query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, name, client.acctid, str(value)])
        found = self.query('SELECT value FROM module_userprefs WHERE modulename=? AND setting=? AND userid=?', [module, name, client.acctid])
        return found[0]['value'] if found else None

    def purse(self, client, *keys):
        row = self.row(client)
        return tuple(int(row[key]) if str(row[key]).lstrip('-').isdigit() else row[key] for key in keys or ('gold', 'goldinbank', 'gems'))

    def log(self, client):
        return [row['message'] for row in self.query('SELECT message FROM debuglog WHERE actor=? ORDER BY id', [client.acctid])]

    def get(self, client, address, title=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, title)

    def bar(self, client):
        return self.get(client, 'inn.php?op=bartender', KEEP)

    def elixirs(self, client):
        return self.get(client, 'runmodule.php?module=cedrikspotions&op=gems', 'Magic Elixirs')

    def buy(self, client, body, ident, status=200):
        """Press the drink's row: (the request, the page)."""
        request = self.form(body, f'runmodule.php?module=drinks&act=buy&id={ident}')
        return request, self.page(client.request(*request), status)

    def sip(self, client, body, wish, status=200):
        """Press one elixir's button."""
        row = next(row for row in rows(body) if row.get('fields', {}).get('wish') == str(wish))
        request = (row['address'], {key: value for key, value in row['fields'].items()})
        return request, self.page(client.request(*request), status)

    def more(self, client, body, wish, gemcount, status=200):
        """The box for more than one dose."""
        _, address, fields, _, _ = fold(body)
        request = (address, {**fields, 'wish': str(wish), 'gemcount': str(gemcount)})
        return request, self.page(client.request(*request), status)

    def together(self, client, first, second):
        """Two requests at once: their (status, page)."""
        got, barrier = {}, threading.Barrier(2)

        def go(key, request):
            barrier.wait()
            status, headers, body = client.request(*request)
            got[key] = (status, body, headers.get('Location'))
        threads = [threading.Thread(target=go, args=item) for item in (('a', first), ('b', second))]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(60)
        return got['a'], got['b']

    def refusal(self, answered, status, *lines):
        """A small page: its status, its words, and its one way out as (words, address)."""
        found, _, body = answered
        self.assertEqual(status, found, said(body)[:900])
        for line in lines:
            self.assertIn(line, words(body[body.index('<h1'):body.index('</main>')]))
        link = re.search(r'<div class="rz-next"><a href="([^"]+)"[^>]*>(.*?)</a></div>', body, re.S)
        return (plain(link[2]), re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(link[1]))) if link else None

    def whole(self, login):
        """The inn, the bar, the elixirs and a room, each a whole page with its rows and buttons; then an ale."""
        guest = self.guest(login)
        inn = self.get(guest, 'inn.php', INN)
        self.assertIn(('Get a Room (Log Out)', 'inn.php?op=room', 'G'), menu(inn))
        bar_page = self.bar(guest)
        self.assertEqual(3, len(rows(bar_page)))
        self.assertEqual(2, len(also(bar_page)))
        elixirs = self.elixirs(guest)
        self.assertEqual(5, len(rows(elixirs)))
        self.assertIsNotNone(fold(elixirs))
        room = self.get(guest, 'inn.php?op=room', 'A Room for the Night')
        self.assertIn('Take the Room', words(content(room)))
        _, bought = self.buy(guest, self.bar(guest), self.drinks['Ale']['drinkid'])
        self.assertEqual('Ale', answer(bought)[0])

    # The inn --------------------------------------------------------------------------------------------------------

    def test_the_inn_is_one_group_with_the_room_last_and_every_key_as_it_was(self):
        self.does('leads')
        for sex, login, flirt, chat, key in [(0, 'InnMan', 'Flirt with Violet', 'Chat with Seth', 'h'), (1, 'InnWoman', 'Flirt with Seth', 'Gossip with Violet', 'o')]:
            body = self.get(self.guest(login, sex=sex), 'inn.php', INN)
            self.assertEqual([('Things to Do', None, ''), ('Converse with Patrons', 'inn.php?op=converse', 'C'), ('Talk to Cedrik the Barkeep', 'inn.php?op=bartender', 'B'),
                              ('Talk to Dag Durnick', 'runmodule.php?module=dag', 'D'), (flirt, 'runmodule.php?module=lovers&op=flirt', 'F'), (chat, 'runmodule.php?module=lovers&op=chat', key),
                              ('Listen to Seth the Bard', 'runmodule.php?module=sethsong', 'L'), ("The Fixture's Table", f'runmodule.php?module={FIXTURE}', 'Z'),
                              ('Get a Room (Log Out)', 'inn.php?op=room', 'G')], menu(body), login)
            self.assertEqual(('village.php', 'Degolburg'), way_out(body))
            self.assertNotIn('Other', body[body.index('<nav class="rz-nav"'):body.index('</nav>')])
            # The picture, the menu, then the story, as a phone and a screen reader meet them.
            self.assertLess(body.index('rz-scene-img'), body.index('<nav class="rz-nav"'))
            self.assertLess(body.index('<nav class="rz-nav"'), body.index('rz-inn-story'))

    def test_the_story_whole_in_the_text_color_and_what_the_hooks_bring_in_its_place(self):
        guest = self.guest('InnStory', sex=1)
        self.does('tells', 'chatter')
        body = self.get(guest, 'inn.php', INN)
        story = stories(body)[0]
        for line in ('You duck into a dim tavern that you know well. The pungent aroma of pipe tobacco fills the air. You wave to several patrons that you know.',
                     'You give a special wave and wink to Seth who is tuning his harp by the fire.', 'Cedrik the innkeep stands behind his counter, chatting with someone.',
                     "You can't quite make out what he is saying, but it's something about the fixture.", 'The clock on the mantle reads '):
            self.assertIn(line, story)
        # The text color, but what a hook printed keeps its own; no violet.
        own = re.search(r'<div class="rz-inn-story">(.*?)<div class="rz-shop-module">', body, re.S)[1]
        self.assertNotIn('class=', own)
        self.assertNotIn('colBlueViolet', body)
        heard = re.search(r'<div class="rz-shop-module">(.*?)</div>', body, re.S)[1]
        self.assertIn('Dag Durnick sits, sulking in the corner', heard)
        self.assertIn("<span class='colDkGreen'>The fixture's corner line.</span>", heard)
        self.assertIn("The fixture's inn line.", content(body))
        self.assertLess(body.index("The fixture's corner line."), body.index("The fixture's inn line."))

    def fly(self, guest):
        """From the Dragon's cave, by the forest's own button, back to the inn: the page after."""
        # With Multiple Cities the capital has no forest to seek the Dragon in.
        self.query("UPDATE modules SET active=0 WHERE modulename='cities'")
        cave = self.get(guest, 'forest.php')
        status, _, _ = guest.request(*self.form(cave, 'forest.php?op=dragon'))
        self.assertEqual(200, status)
        flight = self.get(guest, 'inn.php?op=fleedragon', INN)
        status, _, fled = guest.request(*self.form(flight, 'inn.php?op=fleedragon'))
        return self.page((status, {}, fled), 200, INN)

    def test_after_a_night_upstairs_and_after_the_flight_from_the_dragon(self):
        guest = self.guest('InnFlight', level=15, charm=2, experience=100000)
        upstairs = self.get(guest, 'inn.php?op=strolldown', INN)
        self.assertTrue(stories(upstairs)[0].startswith('You stroll down the stairs of the inn, once again ready for adventure! You wave to several patrons'))
        fled = self.fly(guest)
        story = stories(fled)[0]
        self.assertTrue(story.startswith('You pelt into the inn as if the Devil himself is at your heels. Slowly you catch your breath and look around. Violet catches your eye '
                                         'and then looks away in disgust at your cowardice! You lose a charm point.'), story)
        self.assertIn("You <span class='colLtRed'>lose</span> a charm point.", fled)
        self.assertEqual((1, 'Degolburg'), self.purse(guest, 'charm', 'location'))

    def test_an_event_a_closed_talk_and_player_fights_off(self):
        guest = self.guest('InnQuiet')
        self.does('closed')
        self.setting('pvp', 0)
        body = self.get(guest, 'inn.php', INN)
        self.assertEqual(['Things to Do', 'Talk to Cedrik the Barkeep', 'Flirt with Violet', 'Chat with Seth', 'Listen to Seth the Bard', 'Get a Room (Log Out)'],
                         [words_ for words_, _, _ in menu(body)])
        self.assertNotIn('Dag Durnick sits', body)
        # An event with no links of its own takes the story's place; the menu is the inn's.
        self.does('')
        self.setting('pvp', 1)
        self.query("INSERT INTO module_event_hooks (event_type,modulename,event_chance) VALUES ('inn',?,'100')", [FIXTURE])
        self.setting('innchance', 100)
        body = self.get(guest, 'inn.php', INN)
        self.assertIn('Something Special!', body)
        self.assertIn("The fixture's event at the inn.", body)
        self.assertNotIn('You duck into a dim tavern', body)
        # As before, an event that is done leaves the story and the hooks out; the menu is as that page had it.
        self.assertNotIn('Dag Durnick sits', body)
        self.assertEqual([('Leave', None, ''), ('Return to Degolburg', 'village.php', 'V')], menu(body))

    # The barkeep ----------------------------------------------------------------------------------------------------

    def test_the_barkeeps_page(self):
        guest = self.guest('InnBar')
        body = self.bar(guest)
        self.assertEqual(('inn.php', 'The Inn'), way_out(body))
        self.assertEqual([], menu(body))
        listed = rows(body)
        self.assertEqual([('Ale', ALE), ('Habanero Martini', MARTINI), ('Mule Daniels', MULE)], [(row['name'], row['line']) for row in listed])
        self.assertEqual([('form', 'Drink 80 gold', 'Drink Ale, 80 gold'), ('form', 'Drink 120 gold', 'Drink Habanero Martini, 120 gold'),
                          ('form', 'Drink 200 gold', 'Drink Mule Daniels, 200 gold')], [(row['kind'], row['face'], row['label']) for row in listed])
        self.assertIn('<p class="rz-banknote">You now feel stone cold sober.</p>', body)
        self.assertEqual([('Magic Elixirs, 2 Gems Each', 'runmodule.php?module=cedrikspotions&op=gems', 'G'), ('Bribe Him to Talk', 'inn.php?op=bartender&act=bribe', 'B')], also(body))
        self.assertEqual(["Cedrik looks at you sort-of sideways like. He never was the sort who would trust a man any farther than he could throw them, which gave dwarves a decided "
                          "advantage, except in provinces where dwarf tossing was made illegal. Cedrik polishes a glass, holds it up to the light of the door as another patron opens "
                          "it to stagger out into the street. He then makes a face, spits on the glass and goes back to polishing it. \"What d'ya want?\" he asks gruffly."], stories(body))
        order = [body.index(mark) for mark in ('class="rz-bar"', 'rz-banknote', 'What Else He Has', 'rz-inn-story')]
        self.assertEqual(sorted(order), order)
        for drunk, word in [(33, 'almost drunk. 33 of 100.'), (1, 'quite sober. 1 of 100.'), (66, 'sloshed. 66 of 100.'), (100, 'about to pass out. 100 of 100.')]:
            self.pref(guest, 'drinks', 'drunkeness', drunk)
            self.assertIn(f'<p class="rz-banknote">You now feel {word}</p>', self.bar(guest), drunk)
        # A module's link under his name is with what else he has; its own drinks link stays a menu's.
        self.does('gift')
        # Its place among them is the order it was added: the gift's hook runs after the elixirs'.
        self.assertEqual(['Magic Elixirs, 2 Gems Each', 'A Gift', 'Bribe Him to Talk'], [entry[0] for entry in also(self.bar(guest))])
        # A link a module adds elsewhere keeps a menu column.
        self.does('menu')
        body = self.bar(guest)
        self.assertEqual([('Drinks', None, ''), ('A Table of Our Own', f'runmodule.php?module={FIXTURE}&op=table')], [entry if entry[1] is None else entry[:2] for entry in menu(body)][:2])

    def test_the_old_address_shows_the_bar_and_the_quiet_link_says_why(self):
        guest = self.guest('InnOld')
        ale = self.drinks['Ale']['drinkid']
        body = self.get(guest, f'runmodule.php?module=drinks&act=buy&id={ale}', KEEP)
        self.assertIsNone(answer(body))
        self.assertEqual(3, len(rows(body)))
        self.assertNotIn('for 80 gold?', said(body))
        self.put(guest.acctid, gold=80)
        self.assertEqual(['form', 'quiet', 'quiet'], [row['kind'] for row in rows(self.bar(guest))])
        self.put(guest.acctid, gold=79)
        short = rows(self.bar(guest))[0]
        self.assertEqual(('quiet', '80 gold 1 short', 'Ale, 80 gold, 1 short', f'runmodule.php?module=drinks&act=buy&id={ale}'),
                         (short['kind'], short['face'], short['label'], short['address']))
        before = self.row(guest)
        status, _, body = guest.request(short['address'])
        self.page((status, {}, body), 200, KEEP)
        self.assertEqual(('Not Enough Gold', f'{DEMAND}. {NO_MONEY.format("Ale")}', [], True), answer(body))
        self.assertEqual(('79', before['turns']), (str(self.row(guest)['gold']), self.row(guest)['turns']))

    def outcome(self, drink, seed, maxhitpoints, hitpoints, turns):
        """What a drink does to hit points and forest fights with the dice at this seed, by its own row, as 1.1.2 rolled."""
        row = self.drinks[drink]
        code = ('require "lib/e_rand.php"; $r=json_decode(base64_decode("' + base64.b64encode(json.dumps(row).encode()).decode() + '"),true); mt_srand(' + str(int(seed)) + '); $hp=false; $t=false;'
                ' if ($r["hpchance"]>0 || $r["turnchance"]>0) { $x=e_rand(1,(int)$r["hpchance"]+(int)$r["turnchance"]); if ($x<=$r["hpchance"] && $r["hpchance"]>0) $hp=true; else $t=true; }'
                ' $hp = $hp || $r["alwayshp"]; $t = $t || $r["alwaysturn"];'
                f' $turns={turns}; if ($t) $turns=max(0,$turns+e_rand((int)$r["turnmin"],(int)$r["turnmax"]));'
                f' $life={hitpoints}; if ($hp) {{ $add=$r["hppercent"]!=0 ? (int)round({maxhitpoints}*($r["hppercent"]/100),0) : e_rand((int)$r["hpmin"],(int)$r["hpmax"]); $life=max(1,$life+$add); }}'
                ' echo json_encode([$life,$turns]);')
        return json.loads(self.game(code))

    def test_each_drink_to_the_number_with_the_dice_held(self):
        self.does('dice')
        seen = set()
        for number, (name, cost, drunk, hard, buff) in enumerate([
                ('Ale', 80, 33, 0, {'name': '`#Buzz', 'rounds': 10, 'atkmod': 1.25, 'wearoff': 'Your buzz fades.', 'roundmsg': "You've got a nice buzz going."}),
                ('Habanero Martini', 120, 50, 1, {'name': '`$Hot Hands', 'rounds': 12, 'atkmod': 1.1, 'defmod': 0.9, 'dmgmod': 1.5}),
                ('Mule Daniels', 200, 50, 1, {'name': '`#Mulekick', 'rounds': 15, 'dmgmod': 1.3, 'damageshield': 1.3})]):
            for seed in (1, 2, 3, 4, 5, 6):
                guest = self.guest(f'InnDrink{number}x{seed}')
                self.setting('fixture_inn_seed', seed)
                body = self.bar(guest)
                _, bought = self.buy(guest, body, self.drinks[name]['drinkid'])
                life, turns = self.outcome(name, seed, 96, 73, 10)
                seen.add((name, (life > 73) - (life < 73), (turns > 10) - (turns < 10)))
                self.assertEqual((1457 - cost, 3741, 6, life, turns), self.purse(guest, 'gold', 'goldinbank', 'gems', 'hitpoints', 'turns'), (name, seed))
                self.assertEqual(str(drunk), self.pref(guest, 'drinks', 'drunkeness'))
                self.assertEqual(str(hard), self.pref(guest, 'drinks', 'harddrinks') or '0')
                stored = self.read(self.row(guest)['bufflist'])['buzz']
                for key, value in buff.items():
                    self.assertEqual(str(value), str(stored[key]), (name, key))
                self.assertEqual([f'spent {cost} on {name}'], self.log(guest))
                gains = []
                if turns != 10:
                    gains.append(('turns', f'{turns - 10:+,}', 'You feel vigorous!' if turns > 10 else 'You feel lethargic!'))
                if life != 73:
                    gains.append(('hitpoints', f'{life - 73:+,}', 'You feel healthy!' if life > 73 else 'You feel sick!'))
                heading, told, numbers, lost = answer(bought)
                self.assertEqual((name, gains, bool(gains) and turns <= 10 and life <= 73), (heading, numbers, lost), (name, seed))
                self.assertTrue(told.startswith(f'{DEMAND}. '), told)
                self.assertIn({'Ale': 'Cedrik pulls out a glass, and pours a foamy ale from a tapped barrel behind him.', 'Habanero Martini': 'You toss it back and grimace',
                               'Mule Daniels': 'From across the room, you hear Violet laugh at you.'}[name], told)
                # The bar as it is now under the answer: how drunk, the way back in place of his other links, and no talk.
                self.assertEqual(3, len(rows(bought)))
                self.assertIn(f'<p class="rz-banknote">You now feel {"almost drunk. 33" if drunk == 33 else "solidly drunk. 50"} of 100.</p>', bought)
                self.assertEqual([('Go Back to Talking to Cedrik', 'inn.php?op=bartender', 'G')], also(bought))
                self.assertEqual(('inn.php', 'The Inn'), way_out(bought))
                self.assertEqual(([], []), (menu(bought), stories(bought)))
        self.assertGreater(len(seen), 5, 'the seeds roll both ways')

    def test_a_second_press_just_enough_gold_and_the_limits(self):
        guest = self.guest('InnLimit', gold=160)
        ale, martini = self.drinks['Ale']['drinkid'], self.drinks['Habanero Martini']['drinkid']
        _, first = self.buy(guest, self.bar(guest), ale)
        self.assertEqual((80,), self.purse(guest, 'gold'))
        # From the page after it, to the last gold piece.
        _, second = self.buy(guest, first, ale)
        self.assertEqual((0,), self.purse(guest, 'gold'))
        self.assertEqual(['quiet'] * 3, [row['kind'] for row in rows(second)])
        self.assertEqual(['spent 80 on Ale'] * 2, self.log(guest))
        # At the limit he still pours; one over, and the words stand where the rows were.
        for drunk, pours in [(66, True), (67, False)]:
            self.pref(guest, 'drinks', 'drunkeness', drunk)
            self.put(guest.acctid, gold=1000)
            body = self.bar(guest)
            self.assertEqual(pours, len(rows(body)) == 3, drunk)
            if not pours:
                self.assertEqual([], rows(body))
                self.assertIn(f"{DEMAND}, but Cedrik continues to clean the glass he was working on. \"You've had enough lad,\" he declares.", stories(body)[0])
        # The third hard drink is the last: then the soft ones only, and his line once, with his name.
        for sex, login in [(0, 'InnHard'), (1, 'InnHardTwo')]:
            hard = self.guest(login, gold=2000, sex=sex)
            self.pref(hard, 'drinks', 'harddrinks', 2)
            body = self.bar(hard)
            self.assertNotIn('enough of the hard stuff', body)
            _, after = self.buy(hard, body, martini)
            self.assertEqual(('3', 1880), (self.pref(hard, 'drinks', 'harddrinks'), self.purse(hard, 'gold')[0]))
            for page in (after, self.bar(hard)):
                self.assertEqual(['Ale'], [row['name'] for row in rows(page)])
                self.assertEqual(1, page.count('had enough of the hard stuff'))
                self.assertIn('Cedrik eyes you critically. "Ya\'ve had enough of the hard stuff, my friend. No more of that for you today."', stories(page)[0])
                self.assertNotIn('{barkeep}', page)
        self.put(hard.acctid, gold=80)
        self.pref(hard, 'drinks', 'drunkeness', 90)
        body = self.bar(hard)
        self.assertEqual([], rows(body))
        self.assertIn('\"You\'ve had enough lass,\" he declares.', stories(body)[0])
        self.assertEqual(1, body.count('had enough of the hard stuff'))

    def test_a_drink_refused_because_something_changed_says_why(self):
        ale, martini = self.drinks['Ale']['drinkid'], self.drinks['Habanero Martini']['drinkid']
        bartender = ('Return to the bartender', 'inn.php?op=bartender')
        cases = [
            ('gold spent', ale, lambda g: self.put(g.acctid, gold=5), [f'{DEMAND}.', NO_MONEY.format('Ale')]),
            ('price raised', ale, lambda g: self.query('UPDATE drinks SET costperlevel=11 WHERE drinkid=?', [ale]), [CHANGED]),
            ('price raised out of reach', ale, lambda g: self.query('UPDATE drinks SET costperlevel=1000 WHERE drinkid=?', [ale]), [NO_MONEY.format('Ale')]),
            ('level up', ale, lambda g: self.put(g.acctid, level=9), [CHANGED]),
            ('gold arrived', ale, lambda g: self.put(g.acctid, gold=1600), [CHANGED]),
            ('too drunk', ale, lambda g: self.pref(g, 'drinks', 'drunkeness', 70), [f"{DEMAND}, but Cedrik continues to clean the glass he was working on."]),
            ('limit lowered', ale, lambda g: (self.pref(g, 'drinks', 'drunkeness', 5), self.drink_settings(maxdrunk=1)), ['but Cedrik continues to clean the glass']),
            ('hard drinks had', martini, lambda g: self.pref(g, 'drinks', 'harddrinks', 3), ["Cedrik eyes you critically. \"Ya've had enough of the hard stuff, my friend."]),
        ]
        for number, (what, ident, change, lines) in enumerate(cases):
            with self.subTest(what):
                guest = self.guest(f'InnWhy{number}')
                request = self.form(self.bar(guest), f'runmodule.php?module=drinks&act=buy&id={ident}')
                change(guest)
                kept = self.everything(guest)
                answered = guest.request(*request)
                self.assertEqual(bartender, self.refusal(answered, 409, *lines))
                now = self.everything(guest)
                for part in ('account', 'prefs', 'log'):
                    self.assertEqual({k: v for k, v in kept[part].items() if k not in ('laston', 'gentime', 'gentimecount', 'gensize', 'allowednavs', 'restorepage')} if part == 'account' else kept[part],
                                     {k: v for k, v in now[part].items() if k not in ('laston', 'gentime', 'gentimecount', 'gensize', 'allowednavs', 'restorepage')} if part == 'account' else now[part], (what, part))
                self.query('UPDATE drinks SET costperlevel=10 WHERE drinkid=?', [ale])
                self.drink_settings(maxdrunk=66)
        # A drink no longer offered: as before.
        guest = self.guest('InnGone')
        request = self.form(self.bar(guest), f'runmodule.php?module=drinks&act=buy&id={ale}')
        self.query('UPDATE drinks SET active=0 WHERE drinkid=?', [ale])
        self.assertEqual(bartender[1], self.refusal(guest.request(*request), 404, 'Drink unavailable. Nothing was changed.')[1])
        self.assertEqual((1457,), self.purse(guest, 'gold'))

    def test_two_presses_a_reload_an_old_form_and_another_players(self):
        ale, martini = self.drinks['Ale']['drinkid'], self.drinks['Habanero Martini']['drinkid']
        guest = self.guest('InnTwice')
        body = self.bar(guest)
        request = self.form(body, f'runmodule.php?module=drinks&act=buy&id={ale}')
        one, two = self.together(guest, request, request)
        self.assertEqual([200, 409], sorted([one[0], two[0]]))
        self.assertEqual(answer(one[1]), answer(two[1]))
        self.assertEqual((1377,), self.purse(guest, 'gold'))
        self.assertEqual(['spent 80 on Ale'], self.log(guest))
        status, _, again = guest.request(*request)
        self.assertEqual((409, answer(one[1])), (status, answer(again)))
        self.assertEqual((1377,), self.purse(guest, 'gold'))
        # A drink's form is no other drink's, and an old one is spent: the refusal of any old form.
        body = self.bar(guest)
        _, bought = self.buy(guest, body, ale)
        address, fields = self.form(body, f'runmodule.php?module=drinks&act=buy&id={martini}')
        self.allow(guest.acctid, address)
        self.assertIn(EXPIRED, said(guest.request(address, fields)[2]))
        address, fields = self.form(bought, f'runmodule.php?module=drinks&act=buy&id={ale}')
        other = f'runmodule.php?module=drinks&act=buy&id={martini}'
        self.allow(guest.acctid, other)
        status, _, refused = guest.request(other, fields)
        self.assertEqual(409, status)
        self.assertIn(EXPIRED, said(refused))
        self.assertEqual((1297,), self.purse(guest, 'gold'))
        stranger = self.guest('InnStranger')
        self.allow(stranger.acctid, address)
        self.assertEqual(403, stranger.request(address, fields)[0])
        self.assertEqual((1457,), self.purse(stranger, 'gold'))
        self.allow(guest.acctid, address)
        self.assertEqual(403, guest.request(address, {'action_token': fields['action_token']})[0])

    # A bar of a module's own -----------------------------------------------------------------------------------------

    def serve(self, *names):
        for name in names:
            self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('racedwarf','drinks','servedkeg',?,'1')", [self.drinks[name]['drinkid']])

    def kegs(self, login, **fields):
        return self.guest(login, race='Dwarf', location='Qexelcrag', **fields)

    def test_the_dwarves_bar(self):
        keg = 'runmodule.php?module=racedwarf&op=ale'
        story = ('You make your way over to the great kegs of ale lined up near by, looking to score a hearty draught from their mighty reserves. '
                 'A mighty dwarven barkeep named Gargoyle stands at least 4 feet tall, and is serving out the drinks to the boisterous crowd.')
        guest = self.kegs('KegNone')
        body = self.get(guest, keg, 'Great Kegs of Ale')
        self.assertEqual([], rows(body))
        self.assertIn('Nothing is on tap here today.', said(body))
        self.assertEqual([story], stories(body))
        self.assertEqual(('village.php', 'Qexelcrag'), way_out(body))
        self.assertEqual([], menu(body))
        self.serve('Ale')
        self.assertEqual([('Ale', ALE, 'Drink Ale, 80 gold')], [(row['name'], row['line'], row['label']) for row in rows(self.get(guest, keg))])
        self.serve('Habanero Martini', 'Mule Daniels')
        body = self.get(guest, keg, 'Great Kegs of Ale')
        self.assertEqual(['Ale', 'Habanero Martini', 'Mule Daniels'], [row['name'] for row in rows(body)])
        self.assertLess(body.index('class="rz-wares"'), body.index('rz-shop-story'))
        _, bought = self.buy(guest, body, self.drinks['Mule Daniels']['drinkid'])
        self.page((200, {}, bought), 200, 'Great Kegs of Ale')
        heading, told, _, _ = answer(bought)
        self.assertEqual('Mule Daniels', heading)
        self.assertTrue(told.startswith(f'{DEMAND}. Gargoyle drags a large pony-keg out'), told)
        self.assertIn('From across the room, you hear a stranger laugh at you.', told)
        self.assertEqual([('Return to the Bar', keg, 'B')], also(bought))
        self.assertEqual(('village.php', 'Qexelcrag'), way_out(bought))
        self.assertEqual((3, [], []), (len(rows(bought)), menu(bought), stories(bought)))
        # The bar's own words for too drunk and too many, once.
        self.pref(guest, 'drinks', 'harddrinks', 3)
        self.pref(guest, 'drinks', 'drunkeness', 0)
        body = self.get(guest, keg)
        self.assertEqual(['Ale'], [row['name'] for row in rows(body)])
        self.assertEqual(1, body.count('any more of'))
        self.assertIn('Gargoyle the bartender furrows his balding head. "You\'re too weak to handle any more of MY brew. Begone!"', words(content(body)))
        self.pref(guest, 'drinks', 'drunkeness', 90)
        body = self.get(guest, keg)
        self.assertEqual([], rows(body))
        self.assertIn(f'{DEMAND}, but Gargoyle the bartender continues to clean the stein he was working on and growls, "No more of my drinks for you!"', words(content(body)))
        # Refused at this bar: its words, and the way back to it; no "inn" where there is none.
        self.pref(guest, 'drinks', 'drunkeness', 0)
        self.pref(guest, 'drinks', 'harddrinks', 0)
        request = self.form(self.get(guest, keg), f"runmodule.php?module=drinks&act=buy&id={self.drinks['Ale']['drinkid']}")
        self.put(guest.acctid, gold=1)
        self.assertEqual(('Return to the bar', keg), self.refusal(guest.request(*request), 409, f'{DEMAND}.', NO_MONEY.format('Ale')))
        self.put(guest.acctid, gold=900)
        request = self.form(self.get(guest, keg), f"runmodule.php?module=drinks&act=buy&id={self.drinks['Ale']['drinkid']}")
        self.put(guest.acctid, gold=901)
        status, _, body = guest.request(*request)
        self.assertEqual(409, status)
        self.assertIn(EXPIRED, said(body))

    def test_a_bar_of_any_module_that_uses_the_two_hooks(self):
        self.does('bar')
        address = f'runmodule.php?module={FIXTURE}&op=bar'
        guest = self.guest('BarOwn', location='Fixture Town')
        body = self.get(guest, address, 'The Fixture Bar')
        self.assertEqual(['Ale'], [row['name'] for row in rows(body)])
        _, bought = self.buy(guest, body, self.drinks['Ale']['drinkid'])
        self.page((200, {}, bought), 200, 'The Fixture Bar')
        self.assertTrue(answer(bought)[1].startswith('You rap the counter. Cedrik pulls out a glass'), answer(bought)[1])
        self.assertEqual([('Return to the Bar', address, 'B')], also(bought))
        self.assertEqual(('village.php', 'Fixture Town'), way_out(bought))
        self.pref(guest, 'drinks', 'drunkeness', 90)
        self.assertIn('You rap the counter, and Fixie shakes their head.', words(content(self.get(guest, address))))

    def test_a_percent_sign_in_a_bars_own_title(self):
        """The title is a value of the page's header, so a % in it is a letter, translated first in the bar's own part (maintenance task 91; until
        then the page had no title). The bar's refusals have it too."""
        self.does('bar', 'percent')
        guest = self.guest('BarPercent', location='Fixture Town')
        bar, gone = (f'runmodule.php?module=drinks&act=buy&id={ident}' for ident in (self.drinks['Ale']['drinkid'], 9999))
        try:
            for says, title in ((None, '100% %s Bar'), ("L'auberge `4100%`0", "L'auberge 100%")):
                if says is not None:
                    self.query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES ('en','module-drinks','100% %s Bar',?,'Tests','1')", [says])
                for address, status in ((bar, 200), (gone, 404)):
                    with self.subTest(title=title, status=status):
                        body = self.get(guest, address, status=status)
                        self.assertEqual([title] * 2, [html.unescape(re.search(tag, body)[1]) for tag in (r'<title>(.*?)</title>', r'<h1 class="rz-title">(.*?)</h1>')])
        finally:
            self.query("DELETE FROM translations WHERE uri='module-drinks' AND author='Tests'")

    # The elixirs ----------------------------------------------------------------------------------------------------

    LINES = ['1 more charm.', '1 more max hitpoint, permanent.', 'Heals you completely, then adds 20 hitpoints.', 'You lose your specialty and choose another on your next new day.',
             "You lose your race and choose another on your next new day. You're sick for 10 rounds, with 25% less attack and 25% less defense."]
    NAMES = ['Charm', 'Vitality', 'Health', 'Forgetfulness', 'Transmutation']

    def test_the_elixirs_page(self):
        guest = self.guest('ElixirPage')
        body = self.elixirs(guest)
        self.assertEqual(('inn.php?op=bartender', 'Cedrik'), way_out(body))
        self.assertEqual([], menu(body))
        self.assertEqual(['"You have gems, do ya?" Cedrik asks. "Well, I\'ll make you a magic elixir for 2 gems!"'], [re.sub(r'\s+', ' ', line) for line in stories(body)])
        self.assertIn('<p class="rz-inn-have">You have 6 gems.</p>', body)
        order = [body.index(mark) for mark in ('rz-inn-story', 'You have 6 gems', 'And What Do You Wish For?', 'class="rz-wares"', 'Give Him More at Once')]
        self.assertEqual(sorted(order), order)
        listed = rows(body)
        self.assertEqual(list(zip(self.NAMES, self.LINES)), [(row['name'], row['line']) for row in listed])
        self.assertEqual(['form'] * 3 + ['asks'] * 2, [row['kind'] for row in listed])
        self.assertEqual([('Drink 2 gems', 'Drink Charm, 2 gems'), ('Drink 2 gems', 'Drink Vitality, 2 gems'), ('Drink 2 gems', 'Drink Health, 2 gems'),
                          ('Yes, Drink It 2 gems', 'Yes, Drink It: Forgetfulness, 2 gems'), ('Yes, Drink It 2 gems', 'Yes, Drink It: Transmutation, 2 gems')],
                         [(row['face'], row['label']) for row in listed])
        self.assertEqual([('Drink 2 gems', 'Drink Forgetfulness, 2 gems', "You'll have no specialty until your next new day, when you choose one."),
                          ('Drink 2 gems', 'Drink Transmutation, 2 gems', "You'll have no race until your next new day, when you choose one. You'll be sick for 10 rounds.")],
                         [(row['summary'], row['summary_label'], row['loses']) for row in listed[3:]])
        self.assertNotRegex(body, r'<details class="rz-(?:sure|atonce)" open')
        summary, address, _, label, wishes = fold(body)
        self.assertEqual(('Give Him More at Once', 'Give him how many gems?'), (summary, label))
        self.assertTrue(address.startswith('runmodule.php?module=cedrikspotions&op=gems&c='), address)
        self.assertEqual([(n + 1, name, n == 0) for n, name in enumerate(self.NAMES)], wishes)

    def test_each_elixir_to_the_number_and_the_next(self):
        guest = self.guest('ElixirEach', gems=20, specialty='DA', race='Human')
        body = self.elixirs(guest)
        _, body = self.sip(guest, body, 1)
        self.assertEqual((18, 4), self.purse(guest, 'gems', 'charm'))
        self.assertEqual(('A Charm Elixir', [('', '+1', 'charm')], False), (answer(body)[0], answer(body)[2], answer(body)[3]))
        for line in ('You place 2 gems on the counter.', 'You drink the potion Cedrik hands you in exchange for your gems, and.....', 'You feel charming!', '(You gain 1 charm point.)'):
            self.assertIn(line, answer(body)[1])
        self.assertIn('<p class="rz-inn-have">You have 18 gems.</p>', body)
        self.assertEqual([], stories(body))
        _, body = self.sip(guest, body, 2)
        self.assertEqual((16, 97, 74), self.purse(guest, 'gems', 'maxhitpoints', 'hitpoints'))
        self.assertEqual('1', self.pref(guest, 'cedrikspotions', 'extrahps'))
        # One is a hitpoint (maintenance task 61; until then "+1 max hitpoints").
        self.assertEqual(('A Vitality Elixir', [('hitpoints', '+1', 'max hitpoint')]), (answer(body)[0], answer(body)[2]))
        self.assertIn('(You permanently gain 1 max hitpoint.)', answer(body)[1])
        _, body = self.sip(guest, body, 3)
        self.assertEqual((14, 97, 117), self.purse(guest, 'gems', 'maxhitpoints', 'hitpoints'))
        self.assertEqual(('A Health Elixir', [('hitpoints', '+20', 'temporary hitpoints')]), (answer(body)[0], answer(body)[2]))
        _, body = self.sip(guest, body, 4)
        self.assertEqual((12, ''), self.purse(guest, 'gems', 'specialty'))
        self.assertEqual(('A Forgetfulness Elixir', [], False), (answer(body)[0], answer(body)[2], answer(body)[3]))
        self.assertIn('(Your specialty has been reset.)', answer(body)[1])
        _, body = self.sip(guest, body, 5)
        row = self.row(guest)
        self.assertEqual((10, self.game('require "lib/constants.php"; echo RACE_UNKNOWN;')), (int(row['gems']), row['race']))
        sick = self.read(row['bufflist'])['transmute']
        self.assertEqual((10, 0.75, 0.75), (int(sick['rounds']), float(sick['atkmod']), float(sick['defmod'])))
        self.assertEqual('A Transmutation Elixir', answer(body)[0])
        self.assertEqual([f'used 2 gems on {kind} potions' for kind in ('charm', 'vitality', 'health', 'forgetfulness', 'transmutation')], self.log(guest))
        self.assertEqual(self.NAMES, [row['name'] for row in rows(body)])

    def test_one_price_five_prices_and_the_random_one(self):
        guest = self.guest('ElixirPrices', gems=30)
        self.potions(charmcost=1, maxcost=2, tempcost=3, forgcost=4, transcost=5)
        self.assertEqual('Magic Elixirs', also(self.bar(guest))[0][0])
        body = self.elixirs(guest)
        self.assertIn('I\'ll make you a magic elixir for between 1 and 5 gems, depending on which one you want!', words(content(body)))
        self.assertEqual(['1 gem', '2 gems', '3 gems', '4 gems', '5 gems'], [row['face'].split(' ', 1 if row['kind'] == 'form' else 3)[-1] for row in rows(body)])
        self.assertEqual(['Charm (1 gem for 1 charm)', 'Vitality (2 gems for 1 permanent max hitpoint)', 'Health (3 gems for 20 hitpoints)', 'Forgetfulness (4 gems)', 'Transmutation (5 gems)'],
                         [re.sub(r'\s*\(', ' (', wish[1]) for wish in fold(body)[4]])
        for wish, gems in [(1, 29), (2, 27), (3, 24), (4, 20), (5, 15)]:
            _, body = self.sip(guest, body, wish)
            self.assertEqual((gems,), self.purse(guest, 'gems'), wish)
        # Transmutation leaves no race, and the next place asks for one.
        self.put(guest.acctid, race='Human', specialty='MP')
        self.potions(random=1, randcost=3, minrand=2, maxrand=5)
        self.assertEqual('Magic Elixirs, 3 Gems Each', also(self.bar(guest))[0][0])
        body = self.elixirs(guest)
        self.assertIn('I\'ll make you a magic elixir for 3 gems!', words(content(body)))
        _, body = self.sip(guest, body, 2)
        self.assertEqual((12,), self.purse(guest, 'gems'))
        self.potions(random=0, charmcost=1, maxcost=1, tempcost=1, forgcost=1, transcost=1)
        self.assertEqual('Magic Elixirs, 1 Gem Each', also(self.bar(guest))[0][0])
        self.assertIn('I\'ll make you a magic elixir for 1 gem!', words(content(self.elixirs(guest))))

    def test_each_switched_off_and_none_on_and_the_hosts_amounts(self):
        guest = self.guest('ElixirOff')
        keys = ['ischarm', 'ismax', 'istemp', 'isforget', 'istrans']
        for number, key in enumerate(keys):
            self.potions(**{name: int(name != key) for name in keys})
            body = self.elixirs(guest)
            left = [name for n, name in enumerate(self.NAMES) if n != number]
            self.assertEqual(left, [row['name'] for row in rows(body)], key)
            self.assertEqual(left, [wish[1] for wish in fold(body)[4]], key)
        self.potions(**{name: 0 for name in keys})
        body = self.elixirs(guest)
        self.assertEqual(([], None), (rows(body), fold(body)))
        self.assertNotIn('And What Do You Wish For?', body)
        self.assertIn('<p class="rz-inn-have">You have 6 gems.</p>', body)
        self.potions(**{name: 1 for name in keys}, charmgain=3, vitalgain=2, carrydk=0, tempgain=1, transmuteturns=1, atkmod=1, defmod=.5)
        self.assertEqual(['3 more charm.', '2 more max hitpoints, until you slay the Green Dragon.', 'Heals you completely, then adds 1 hitpoint.', self.LINES[3],
                          "You lose your race and choose another on your next new day. You're sick for 1 round, with 50% less defense."],
                         [row['line'] for row in rows(self.elixirs(guest))])

    def test_the_box_for_more_than_one_dose(self):
        guest = self.guest('ElixirMore', gems=9)
        body = self.elixirs(guest)
        for wish, offered, gems, heading, lines in [
                (1, 10, 9, 'Not Enough Gems', ['Cedrik stares at you blankly.', "\"You don't have that many gems, go get some more gems!\" he says."]),
                (1, 1, 9, 'No Elixir', ['You place 1 gem on the counter.', 'Cedrik, knowing about your fundamental misunderstanding of math, hands some of them back to you.',
                                        'You feel as though your gems would be better used elsewhere, not on some smelly potion.']),
                (1, 5, 5, 'A Charm Elixir', ['knowing about your fundamental misunderstanding of math', 'You feel charming!', '(You gain 2 charm points.)']),
                (4, 4, 3, 'A Forgetfulness Elixir', ['Cedrik, feeling sorry for you, prevents you from paying for multiple doses of a potion that only needs a single dose.'])]:
            _, body = self.more(guest, body, wish, offered)
            heading_, told, gains, lost = answer(body)
            self.assertEqual((heading, heading == 'Not Enough Gems', (gems,)), (heading_, lost, self.purse(guest, 'gems')), (wish, offered))
            for line in lines:
                self.assertIn(line, told, (wish, offered))
        self.assertEqual((5,), self.purse(guest, 'charm'))
        for nothing in ('0', '', '-2', '1.5'):
            fields = fold(body)[2]
            address = fold(body)[1]
            status, _, refused = guest.request(address, {**fields, 'wish': '1', 'gemcount': nothing})
            self.assertEqual(400, status, nothing)
            self.assertIn('Invalid potion request.', said(refused))
            body = self.elixirs(guest)
        self.assertEqual((3,), self.purse(guest, 'gems'))

    def test_an_elixir_refused_or_sent_twice(self):
        potions = ('Return to the potions', 'runmodule.php?module=cedrikspotions&op=gems')
        short = ['Cedrik stares at you blankly.', "\"You don't have that many gems, go get some more gems!\" he says."]
        for number, (what, change, status, lines) in enumerate([
                ('gems spent', lambda g: self.put(g.acctid, gems=1), 409, short),
                ('gems arrived', lambda g: self.put(g.acctid, gems=7), 409, [CHANGED]),
                ('price raised', lambda g: self.potions(charmcost=3), 409, [CHANGED]),
                ('price out of reach', lambda g: self.potions(charmcost=9), 409, short),
                ('switched off', lambda g: self.potions(ischarm=0), 400, ['Potion unavailable. Nothing was changed.'])]):
            with self.subTest(what):
                self.potions(charmcost=2, ischarm=1)
                guest = self.guest(f'ElixirWhy{number}')
                body = self.elixirs(guest)
                request = (rows(body)[0]['address'], rows(body)[0]['fields'])
                change(guest)
                before = self.purse(guest, 'gems', 'charm')
                self.assertEqual(potions, self.refusal(guest.request(*request), status, *lines))
                self.assertEqual(before, self.purse(guest, 'gems', 'charm'))
        self.potions(charmcost=2, ischarm=1)
        guest = self.guest('ElixirTwice')
        body = self.elixirs(guest)
        request = (rows(body)[0]['address'], rows(body)[0]['fields'])
        one, two = self.together(guest, request, request)
        self.assertEqual([200, 409], sorted([one[0], two[0]]))
        self.assertEqual(answer(one[1]), answer(two[1]))
        status, _, again = guest.request(*request)
        self.assertEqual((409, answer(one[1]), (4, 4)), (status, answer(again), self.purse(guest, 'gems', 'charm')))
        # A button's form is its own elixir's, and no other player's.
        address, fields = rows(self.elixirs(guest))[0]['address'], rows(self.elixirs(guest))[0]['fields']
        status, _, refused = guest.request(address, {**fields, 'drink': '2', 'wish': '2'})
        self.assertEqual(409, status)
        self.assertIn(EXPIRED, said(refused))
        body = self.elixirs(guest)
        address, fields = rows(body)[0]['address'], rows(body)[0]['fields']
        status, _, refused = guest.request(address, {**fields, 'wish': '2'})
        self.assertEqual(400, status)
        stranger = self.guest('ElixirStranger')
        self.allow(stranger.acctid, address)
        self.assertEqual(403, stranger.request(address, fields)[0])
        self.assertEqual(((4, 4), (6, 3)), (self.purse(guest, 'gems', 'charm'), self.purse(stranger, 'gems', 'charm')))

    # A room ---------------------------------------------------------------------------------------------------------

    def room(self, client):
        return self.get(client, 'inn.php?op=room', 'A Room for the Night')

    def buttons(self, body):
        """The room's ways to pay, in order: (kind, words, address, primary)."""
        found = []
        for match in re.finditer(r'<form method="POST" action="([^"]+)"[^>]*>(.*?)</form>|<a class="rz-short rz-short-link" href="([^"]+)" aria-label="[^"]*">(.*?)</a>', content(body), re.S):
            if match[1]:
                label = words(re.sub(r'<span class="rz-key"[^>]*>[^<]*</span>', '', re.search(r'<button[^>]*>(.*?)</button>', match[2], re.S)[1]))
                found.append(('button', label, html.unescape(match[1]), 'rz-button-primary' in match[2]))
            else:
                found.append(('quiet', words(match[4]), html.unescape(match[3]), False))
        return found

    def take(self, client, body, pay):
        request = self.form(body, f'inn.php?op=room&pay={pay}')
        status, headers, _ = client.request(*request)
        return request, status, headers.get('Location')

    def rented(self, client):
        return self.purse(client, 'gold', 'goldinbank', 'boughtroomtoday', 'loggedin', 'location', 'restorepage')

    def test_a_room_from_the_purse_and_from_the_bank(self):
        guest = self.guest('RoomPage')
        body = self.room(guest)
        self.assertEqual(('inn.php', 'The Inn'), way_out(body))
        self.assertEqual([], menu(body))
        self.assertIn('<p class="rz-lead">Sleep here and it&#039;s far harder for anyone to attack you than in the fields. Taking the room logs you out.</p>', body)
        self.assertEqual([('button', 'Take the Room 97 gold', 'inn.php?op=room&pay=1', True), ('button', 'Pay from the Bank, 102 Gold', 'inn.php?op=room&pay=2', False)], self.buttons(body))
        self.assertIn('<span class="rz-hint">5% more, for the transaction.</span>', body)
        story = stories(body)[0]
        for line in ('You stroll over to the bartender and request a room.', 'He eyes you up and says, "It will cost 97 gold for the night in a standard room.',
                     "And since you are such a fine person, I'll even offer you a rate of 102 gold if you pay direct from the bank. That includes a 5% transaction fee.",
                     'Also, those bodyguards sound pretty safe to you.'):
            self.assertIn(line, story)
        self.assertIn('Bodyguard Assistance Program\' — BAP.', html.unescape(body).replace('\u2014', '—'))
        for pay, expected, login in [('1', (0, 102, 1, 0), 'RoomPurse'), ('2', (97, 0, 1, 0), 'RoomBank')]:
            guest = self.guest(login, gold=97, goldinbank=102)
            request, status, location = self.take(guest, self.room(guest), pay)
            self.assertEqual((303, 'index.php'), (status, location))
            self.assertEqual((*expected, INN, 'inn.php?op=strolldown'), self.rented(guest))
            self.assertEqual([f'spent {97 if pay == "1" else 102} gold on an inn room'], self.log(guest))
            # Logged out: the session can neither play nor pay again.
            self.assertIn(guest.request('inn.php')[0], (302, 303))
            self.assertNotEqual(200, guest.request(*request)[0])
            self.assertEqual((*expected, INN, 'inn.php?op=strolldown'), self.rented(guest))

    def test_one_gold_short_each_way_and_the_fee(self):
        guest = self.guest('RoomShort', gold=96, goldinbank=102)
        body = self.room(guest)
        self.assertEqual([('quiet', '97 gold 1 short', 'inn.php?op=room&pay=1', False), ('button', 'Pay from the Bank, 102 Gold', 'inn.php?op=room&pay=2', True)], self.buttons(body))
        status, _, said_no = guest.request('inn.php?op=room&pay=1')
        self.page((status, {}, said_no), 200, 'A Room for the Night')
        heading, told, _, lost = answer(said_no)
        self.assertEqual(('Not Enough Gold', True), (heading, lost))
        self.assertEqual('"Aah, so that\'s how it is," Cedrik says as he puts the key he had retrieved back on to its hook behind his counter. '
                         "Perhaps you'd like to get sufficient funds before you attempt to engage in local commerce.", told)
        self.put(guest.acctid, goldinbank=101)
        self.assertEqual([('quiet', '97 gold 1 short', 'inn.php?op=room&pay=1', False)], self.buttons(self.room(guest)))
        self.assertIn('Aah', said(self.get(guest, 'inn.php?op=room&pay=2')))
        self.assertIsNone(answer(self.get(guest, 'inn.php?op=room&pay=1' if False else 'inn.php?op=room')))
        self.put(guest.acctid, gold=97, goldinbank=101)
        self.assertEqual([('button', 'Take the Room 97 gold', 'inn.php?op=room&pay=1', True)], self.buttons(self.room(guest)))
        self.assertNotIn('for the transaction', self.room(guest))
        self.assertIsNone(answer(self.get(guest, 'inn.php?op=room&pay=1')))
        self.put(guest.acctid, gold=2000, goldinbank=2000, level=100)
        price = int(self.game('require "lib/inn_economy.php"; echo resurrection_inn_room_prices(100)["expense"];'))
        self.assertGreater(price, 1000)
        for fee, extra, hint in [('5%', round(price * 5 / 100), '5% more, for the transaction.'), ('10', 10, '10 gold more, for the transaction.'),
                                 ('1500', 1500, '1,500 gold more, for the transaction.'), ('0', 0, None), ('0%', 0, None)]:
            self.setting('innfee', fee)
            self.put(guest.acctid, goldinbank=20000)
            body = self.room(guest)
            self.assertEqual([('button', f'Take the Room {price:,} gold', 'inn.php?op=room&pay=1', True), ('button', f'Pay from the Bank, {price + extra:,} Gold', 'inn.php?op=room&pay=2', False)],
                             self.buttons(body), fee)
            self.assertEqual([hint] if hint else [], [html.unescape(found) for found in re.findall(r'<span class="rz-hint">(.*?)</span>', body)], fee)
            # The game's own lines keep their numbers as they are.
            self.assertIn(f'It will cost {price} gold', said(body))
        self.setting('innfee', '10')
        self.put(guest.acctid, gold=0, goldinbank=price + 10)
        _, status, _ = self.take(guest, self.room(guest), '2')
        self.assertEqual((303, (0, 0)), (status, self.purse(guest, 'gold', 'goldinbank')))

    def test_a_room_already_paid_for(self):
        guest = self.guest('RoomPaid', boughtroomtoday=1, gold=3)
        body = self.room(guest)
        self.assertEqual(['You already paid for a room for the day.'], stories(body))
        self.assertEqual([('button', 'Go to Your Room', 'inn.php?op=room&pay=1', True)], self.buttons(body))
        self.assertNotIn('Sleep here', body)
        _, status, location = self.take(guest, body, '1')
        self.assertEqual((303, 'index.php', (3, 3741, 1, 0)), (status, location, self.purse(guest, 'gold', 'goldinbank', 'boughtroomtoday', 'loggedin')))
        self.assertEqual([], self.log(guest))

    def test_a_room_refused_because_something_changed_and_two_at_once(self):
        back = ('Return to the room', 'inn.php?op=room')
        aah = '"Aah, so that\'s how it is," Cedrik says'
        for number, (what, pay, change, lines) in enumerate([
                ('gold spent', '1', lambda g: self.put(g.acctid, gold=96), [aah]),
                ('bank emptied', '2', lambda g: self.put(g.acctid, goldinbank=0), [aah]),
                ('level up', '1', lambda g: self.put(g.acctid, level=9), [CHANGED]),
                ('level up out of reach', '1', lambda g: self.put(g.acctid, level=200), [aah]),
                ('fee changed', '2', lambda g: self.setting('innfee', '6%'), [CHANGED]),
                ('gold arrived', '1', lambda g: self.put(g.acctid, gold=2000), [CHANGED])]):
            with self.subTest(what):
                self.setting('innfee', '5%')
                guest = self.guest(f'RoomWhy{number}')
                request = self.form(self.room(guest), f'inn.php?op=room&pay={pay}')
                change(guest)
                before = self.purse(guest, 'gold', 'goldinbank', 'boughtroomtoday', 'loggedin')
                self.assertEqual(back, self.refusal(guest.request(*request), 409, *lines))
                self.assertEqual(before, self.purse(guest, 'gold', 'goldinbank', 'boughtroomtoday', 'loggedin'))
        self.setting('innfee', '5%')
        guest, stranger = self.guest('RoomTwo'), self.guest('RoomOther')
        body = self.room(guest)
        address, fields = self.form(body, 'inn.php?op=room&pay=1')
        self.allow(stranger.acctid, address)
        self.assertEqual(403, stranger.request(address, fields)[0])
        self.allow(guest.acctid, address)
        other = 'inn.php?op=room&pay=2'
        self.allow(guest.acctid, other)
        self.assertEqual(409, guest.request(other, fields)[0])
        body = self.room(guest)
        request = self.form(body, 'inn.php?op=room&pay=1')
        one, two = self.together(guest, request, request)
        # One room is paid for. The second press finds itself logged out, as before: the front page, which says so.
        self.assertEqual(['index.php', 'index.php?op=timeout'], sorted([one[2], two[2]]), (one[0], two[0]))
        self.assertTrue({one[0], two[0]} <= {302, 303}, (one[0], two[0]))
        self.assertEqual((1360, 3741, 1, 0), self.purse(guest, 'gold', 'goldinbank', 'boughtroomtoday', 'loggedin'))
        self.assertEqual(['spent 97 gold on an inn room'], self.log(guest))

    def test_innrooms_stands_in_its_place(self):
        self.does('tells')
        guest = self.guest('RoomHook')
        body = self.room(guest)
        self.assertLess(body.index('class="rz-next'), body.index("The fixture's line about rooms."))
        self.assertLess(body.index("The fixture's line about rooms."), body.index('You stroll over to the bartender'))
        self.assertIn("<span class='colDkGreen'>The fixture's line about rooms.</span>", body)

    # Dag ------------------------------------------------------------------------------------------------------------

    def test_a_name_in_dags_list_leads_back_to_dag(self):
        guest = self.guest('DagBack')
        wanted = self.guest('DagWanted')
        self.query("INSERT INTO bounty (amount,target,setter,setdate) VALUES (500,?,0,'2026-01-01 00:00:00')", [wanted.acctid])
        try:
            dag = self.get(guest, 'runmodule.php?module=dag', "Dag Durnick's Table")
            link = re.search(r'<a class="rz-who-text" href="([^"]+)">', dag)[1]
            link = html.unescape(link)
            self.assertEqual(f'bio.php?char={wanted.acctid}', link)
            left = (self.row(guest)['allowednavs'], self.row(guest)['restorepage'])
            status, _, bio = guest.request(link)
            self.assertEqual(200, status)
            # A paper since maintenance task 98: its way back is the game, and that is Dag's table as it was left.
            self.assertEqual(left, (self.row(guest)['allowednavs'], self.row(guest)['restorepage']))
            back = re.search(r'<a class="rz-wayout" href="([^"]+)"', bio)[1]
            self.assertEqual('badnav.php', re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(back)))
            self.page(guest.request(html.unescape(back)), 200, "Dag Durnick's Table")
        finally:
            self.query('DELETE FROM bounty WHERE target=?', [wanted.acctid])

    def test_a_made_up_address_leads_nowhere_new(self):
        """An old address of a player's page had the page it came back to, ret. Since maintenance task 98 it opens the page, and whatever ret holds does nothing."""
        guest, wanted = self.guest('DagMadeUp'), self.guest('DagNamed')
        self.get(guest, 'runmodule.php?module=dag', "Dag Durnick's Table")
        left = (self.row(guest)['allowednavs'], self.row(guest)['restorepage'])
        for ret in ('runmodule.php?module=dag', 'runmodule.php?module=dag&op=finalize&x=1', 'runmodule.php?op=x&module=dag&c=2-101010', '/logd/runmodule.php?module=dag', 'runmodule.php?module=dagger', 'runmodule.php?xmodule=dag',
                    'runmodule.php?module=drinks', 'runmodule.php', 'https://example.com/runmodule.php?module=dag', 'runmodule.php?module=criersboard', 'dag.php?module=dag'):
            with self.subTest(ret=ret):
                body = self.page(guest.request(f'bio.php?char={wanted.acctid}&ret=' + urllib.parse.quote(ret, safe='')), 200)
                self.assertEqual('badnav.php', re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(re.search(r'<a class="rz-wayout" href="([^"]+)"', body)[1])))
                self.assertNotIn('runmodule.php', body[body.index('<main'):body.index('</main>')])
                self.assertEqual(left, (self.row(guest)['allowednavs'], self.row(guest)['restorepage']))

    # A host's own ---------------------------------------------------------------------------------------------------

    def test_a_hosts_own_names_with_colors_html_and_a_quote(self):
        names = dict(innname='The `^<b>Boar\'s "Own"</b>`0 Inn', barkeep='`tCed"<i>rik', barmaid="`%Vi'o<s>let", bard='`^Se"th<em>')
        for name, value in names.items():
            self.setting(name, value)
        for sex, login in [(0, 'NamesMan'), (1, 'NamesWoman')]:
            guest = self.guest(login, sex=sex)
            partner = 'Se"th<em>' if sex else "Vi'o<s>let"
            inn = self.get(guest, 'inn.php')
            self.assertIn(f'to {partner} who is', said(inn))
            self.assertIn('Ced"<i>rik the innkeep', said(inn))
            self.assertIn('Talk to Ced"<i>rik the Barkeep', [entry[0] for entry in menu(inn)])
            for page, address in [('inn', 'inn.php'), ('bar', 'inn.php?op=bartender'), ('elixirs', 'runmodule.php?module=cedrikspotions&op=gems'), ('room', 'inn.php?op=room')]:
                body = self.get(guest, address)
                for raw in ('<i>rik', '<s>let', '<em>', '<b>Boar'):
                    self.assertNotIn(raw, body, (page, raw))
            bar_page = self.bar_of(guest)
            self.assertIn('Ced"<i>rik looks at you sort-of sideways like.', stories(bar_page)[0])
            self.assertIn('class="rz-title">Ced&quot;&lt;i&gt;rik the Barkeep</h1>', bar_page)
            _, bought = self.buy(guest, bar_page, self.drinks['Ale']['drinkid'])
            # The bundled drinks' remarks name Cedrik themselves (1.1.2's rows); {lover} and {barkeep} take the host's names.
            self.assertIn(f'give {partner} an ale-foam mustache smile.', answer(bought)[1])
            self.assertIn(('Go Back to Talking to Ced"<i>rik', 'inn.php?op=bartender', 'G'), also(bought))
            elixirs = self.get(guest, 'runmodule.php?module=cedrikspotions&op=gems')
            self.assertEqual(('inn.php?op=bartender', 'Ced"<i>rik'), way_out(elixirs))
            _, sipped = self.sip(guest, elixirs, 1)
            self.assertIn('Ced"<i>rik hands you', answer(sipped)[1])

    def test_names_with_a_percent_sign_in_the_titles(self):
        """Maintenance task 89: a name is a value, once: what looks like a mark of the text's own in it is a letter of the name."""
        for number, (inn, barkeep) in enumerate([('The `^100% Boar`0', '`tCed 50% rik'), ('%s & %d%% Inn', '`t%s of %1$s, %%')]):
            with self.subTest(inn=inn):
                self.setting('innname', inn)
                self.setting('barkeep', barkeep)
                guest = self.guest(f'Percent{number}')
                named, keeper = plain(re.sub('`.', '', inn).replace('&', '&amp;')), re.sub('`.', '', barkeep)
                self.get(guest, 'inn.php', named)
                bar_page = self.get(guest, 'inn.php?op=bartender', f'{keeper} the Barkeep')
                _, bought = self.buy(guest, bar_page, self.drinks['Ale']['drinkid'])
                self.assertIn(f'<title>{html.escape(keeper)} the Barkeep</title>', bought.replace('&#039;', '&#x27;'))

    def bar_of(self, client):
        return self.get(client, 'inn.php?op=bartender')

    def test_a_template_from_before_the_parts_these_pages_use(self):
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            self.whole('InnOlder')

    def test_the_safe_frame(self):
        with self.template('<!--!header--><html><!--!footer--></html>'):
            self.assertIn('rz-safe-frame', self.get(self.guest('SafeInn'), 'inn.php'))
            self.whole('SafeAll')
        self.assertIn('refused', self.error_log.read_text())
        self.error_log.write_text('')

    # Every line of 1.1.2 --------------------------------------------------------------------------------------------

    # What 1.1.2 printed that is no line of the game's story: its markup and its PHP format for the demand, a line it had
    # commented out, and the three things the innkeeper may be talking about, one of which a visit's dice pick.
    NO_LINE = {'%s$end', 'Note, bodyguard levels not yet implemented'}
    CHATTER = {'dragons', 'MightyE', 'fine drinks'}

    def historical(self):
        """Each line 1.1.2's inn, bar, elixirs and room printed, as a pattern: (file, the line, its regular expression)."""
        def source(path):
            return subprocess.run(['git', 'show', f'{HISTORICAL}:{path}'], cwd=ROOT, capture_output=True, text=True, check=True).stdout
        default = source('lib/inn/inn_default.php')
        room = source('lib/inn/inn_room.php')
        keeper = source('lib/inn/inn_bartender.php')
        keeper = keeper[:keeper.index('}elseif ($act=="bribe"){')]
        run = source('modules/drinks/run.php')
        texts = source('modules/drinks/misc_functions.php')
        texts = texts[:texts.index('function drinks_editor')]
        potions = source('modules/cedrikspotions.php')
        potions = potions[potions.index('function cedrikspotions_run'):]
        found = []
        for name, text in [('inn', default), ('room', room), ('barkeep', keeper), ('drinks', run), ('elixirs', potions)]:
            for quote, line in re.findall(r'''(?:output|output_notl|translate_inline)\(\s*(["'])((?:\\.|(?!\1).)*)\1''', text, re.S):
                found.append((name, line))
        for key in ('demand', 'toodrunk', 'toomany'):
            line = re.search(rf'"{key}"=>"((?:\\.|[^"\\])*)"', texts)[1]
            found.append(('texts', line))
        patterns = []
        for name, line in found:
            line = line.replace('\\"', '"').replace('\\$', '$').replace("\\'", "'")
            for piece in re.split(r'`n', line):
                piece = re.sub(r'`[^`]', '', piece.replace('`%', '')).replace('%%', '\x02')
                piece = piece.replace('{barkeep}', '%s').replace('{lover}', '%s')
                piece = re.sub(r'\s+', ' ', html.unescape(piece)).strip()
                if len(piece) < 4 or piece.startswith('<') or piece in self.NO_LINE or piece in self.CHATTER:
                    continue
                pattern = re.escape(piece).replace('%s', '.+?').replace('\x02', '%')
                pattern = re.sub(r'\.\+\?\\\)', '.+?\\)', pattern)
                patterns.append((name, piece, pattern))
        return patterns

    def test_every_line_of_112_is_read_somewhere(self):
        seen = []

        def read(body):
            seen.append(words(content(body)))
            return body
        for sex, login in [(0, 'LinesMan'), (1, 'LinesWoman')]:
            guest = self.guest(login, sex=sex, gems=40)
            read(self.get(guest, 'inn.php'))
            read(self.get(guest, 'inn.php?op=strolldown'))
            read(self.bar(guest))
            for name in ('Ale', 'Habanero Martini', 'Mule Daniels'):
                for seed in (1, 2, 3, 4, 5):
                    self.put(guest.acctid, gold=2000, hitpoints=73, turns=10)
                    self.pref(guest, 'drinks', 'drunkeness', 0)
                    self.pref(guest, 'drinks', 'harddrinks', 0)
                    self.does('dice')
                    self.setting('fixture_inn_seed', seed)
                    read(self.buy(guest, self.bar(guest), self.drinks[name]['drinkid'])[1])
            self.does('')
            self.pref(guest, 'drinks', 'harddrinks', 3)
            self.pref(guest, 'drinks', 'drunkeness', 90)
            read(self.bar(guest))
            self.put(guest.acctid, gold=1, goldinbank=1)
            self.pref(guest, 'drinks', 'drunkeness', 0)
            self.pref(guest, 'drinks', 'harddrinks', 0)
            read(self.get(guest, f"runmodule.php?module=drinks&act=buy&id={self.drinks['Ale']['drinkid']}"))
            read(self.get(guest, 'inn.php?op=room&pay=1'))
            self.put(guest.acctid, gold=2000, goldinbank=3000)
            read(self.room(guest))
            for fee in ('5', '5%'):
                self.setting('innfee', fee)
                read(self.room(guest))
            self.put(guest.acctid, boughtroomtoday=1)
            read(self.room(guest))
            self.potions(charmcost=2, maxcost=2, tempcost=2, forgcost=2, transcost=2)
            body = read(self.elixirs(guest))
            self.put(guest.acctid, gems=40)
            body = read(self.elixirs(guest))
            for wish in (1, 2, 3, 4, 5):
                body = read(self.sip(guest, body, wish)[1])
            for wish, offered in [(1, 100), (1, 1), (1, 3), (4, 4)]:
                body = read(self.more(guest, body, wish, offered)[1])
            self.potions(maxcost=4, vitalgain=3, tempgain=1, charmgain=2, carrydk=0)
            body = read(self.elixirs(guest))
            for wish, offered in [(2, 4), (3, 2), (1, 2)]:
                body = read(self.more(guest, body, wish, offered)[1])
            self.potions(maxcost=2, vitalgain=1, tempgain=20, charmgain=1, carrydk=1)
        read(self.fly(self.guest('LinesFlight', level=15, experience=100000)))
        everything = ' '.join(seen)
        missing = []
        for name, piece, pattern in self.historical():
            if not re.search(pattern, everything):
                missing.append((name, piece))
        self.assertEqual([], missing)
        # The things he may talk about are still the ones he had.
        for chat in self.CHATTER:
            self.assertIn(chat + '"),', (ROOT / 'lib/inn/inn_default.php').read_text())


if __name__ == '__main__':
    unittest.main()
