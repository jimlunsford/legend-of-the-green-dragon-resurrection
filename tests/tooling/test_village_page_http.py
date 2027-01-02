"""The village's page (maintenance task 56; docs/UI-DESIGN-SPEC.md, "The village's map" and "In the square"), over HTTP as a
player reads it.

- The links: every address, key, order and entry in the pages a player may open is what it was at b125a9d, read from that
  commit once (tests/fixtures/village-links-b125a9d.json), and so is every hook, with its arguments and as often: for a
  player, for staff, in each race's village, in the capital, and with the player fight, clans and companions off.
- The map: its order, a tile's picture, key, name and words, a module's links and lines, what is blocked, the gold button.
- The village's words in each of the six villages, in their order, whole, in the page's color but for a line's value.
- An event, a closed talk, comments posted, deleted and paged, and a host's own older template and the safe frame.

The fixtures are test_fight_page_http.py's: its players and its pinned clock. A module of this file's stands for a host's: it
adds links and lines to the menu, writes each hook into the page where it runs, closes the talk and has an event here. How the
page looks is in tests/browser/village.py.
"""
import base64
import html
import json
import os
import re
import tempfile
import unittest
from contextlib import contextmanager
from pathlib import Path
from urllib.parse import unquote

import test_fight_page_http as fights
from loopback_server import start_php_server
from test_account_mail_http import text

ROOT = fights.ROOT
plain = fights.plain
FIXTURE = 'resurrectionvillagefixture'
BEFORE = ROOT / 'tests/fixtures/village-links-b125a9d.json'
CAPITAL = 'Degolburg'
RACES = {'Human': 'Romar', 'Elf': 'Glorfindal', 'Dwarf': 'Qexelcrag', 'Troll': 'Glukmoore'}
HOOKS = ['village', 'village-desc', 'villagetext', 'blockcommentarea', 'collapse{', '}collapse', 'collapse-nav{', '}collapse-nav', 'validlocation', 'charstats', 'count-travels',
         'header-village', 'footer-village', 'viewcommentary', 'insertcomment', 'commentary', 'villagenav'] + [f'{hook}-{name}' for hook in ('village', 'village-desc', 'villagetext') for name in (CAPITAL, *RACES.values())]
# Every staff flag but the two that print their own lines on a page (SU_DEBUG_OUTPUT, SU_SHOW_PHPNOTICE).
STAFF = 0x7FFFFFFF & ~(8192 | 33554432)
ALL = ['cities', 'racehuman', 'raceelf', 'racedwarf', 'racetroll', 'gallery', 'haberdasher', 'crazyaudrey', 'drinks', 'specialtydarkarts', 'specialtymysticpower', 'specialtythiefskills']
ALONE = [name for name in ALL if name != 'cities' and not name.startswith('race')] + ['racehuman']
TRAVEL, HEALER = 'runmodule.php?module=cities&op=travel', 'healer.php?return=village.php'
GALLERY, HATS, KITTENS = ('runmodule.php?module=' + name for name in ('gallery', 'haberdasher', 'crazyaudrey&op=pet'))
# The Crier's Board's module, whose link the record has and the village no more (maintenance task 101): the board is the feed's page, behind the button Feed.
BOARD = 'runmodule.php?module=criersboard'
FAQ, LOGOUT = 'petition.php?op=faq', 'login.php?op=logout'
# Every place in the map's order: its picture, its name in the main village and what it is for.
PLACES = {
    TRAVEL: ('travel', 'Travel', '3 free trips left today'), HEALER: ('healer', "Healer's Hut", 'Get your wounds seen to'),
    'weapons.php': ('weapons', "MightyE's Weaponry", 'Buy a weapon'), 'armor.php': ('armor', 'Pegasus Armor', 'Buy armor'), 'bank.php': ('bank', 'Ye Olde Bank', 'Keep your gold safe'),
    'train.php': ('train', "Bluspring's Warrior Training", 'Challenge your master'), 'inn.php': ('inn', "The Boar's Head Inn", 'Drinks, gossip, a room'),
    'stables.php': ('stables', "Merick's Stables", 'Buy a mount'), 'pvp.php': ('fields', 'Slay Other Players', 'Find them asleep'),
    'mercenarycamp.php': ('mercenarycamp', 'Mercenary Camp', 'Hire a companion'), 'clan.php': ('clan', 'Clan Halls', 'Join or start a clan'), 'gypsy.php': ('gypsy', 'Ze Gypsy Tent', 'Talk to the dead'),
    GALLERY: ('gallery', "Thornquill's Gallery", 'Buy a portrait'), HATS: ('hats', "Deimos' Haberdashery", 'Buy a hat'), 'lodge.php': ('lodge', "JCP's Hunter Lodge", 'See how to get in'),
    'gardens.php': ('gardens', 'The Gardens', 'Stroll and talk'), 'rock.php': ('rock', 'Curious Looking Rock', 'Just a rock. Probably.')}
QUIET = {'news.php': 'Daily News', 'list.php': 'List Warriors', 'hof.php': "Hall o' Fame", FAQ: 'New Player Help', 'prefs.php': 'Preferences',
         LOGOUT: 'Log Out and Sleep in the Fields'}
# Each village's own words, as 1.1.2, Multiple Cities 1.0 and the race modules have them, but for the colon of the line to the talk.
TIME, NAME = '9:41 am', 'Farmboy Alaric'
VILLAGES = {
    'main': ('In the Square', [
        "The clock on the inn reads <span class='colLtYellow'>TIME</span>.",
        "Wandering near the inn is <span class='colLtWhite'>NAME</span>, looking completely lost.",
        "The village of Degolburg hustles and bustles.  No one really notices that you're standing there.  You see various shops and businesses along main street.  There is a curious looking rock to one side.  "
        "On every side the village is surrounded by deep dark forest.",
        'Nearby some villagers talk.']),
    CAPITAL: ('Around You', [
        'All around you, the people of the city of Degolburg move about their business.  No one seems to pay much attention to you as they all seem absorbed in their own lives and problems.  Along various streets '
        'you see many different types of shops, each with a sign out front proclaiming the business done therein.  Off to one side, you see a very curious looking rock which attracts your eye with its strange '
        'shape and color.  People are constantly entering and leaving via the city gates to a variety of destinations.',
        "The clock on the inn reads <span class='colLtYellow'>TIME.</span>", 'Nearby some villagers talk.']),
    'Romar': ('Around You', [
        "You are standing in the heart of Romar.  Though called a city, this stronghold of humans is little more than a fortified village.  The city's low defensive walls are surrounded by rolling plains which "
        'gradually turn into thick forest in the distance.  Some residents are engaged in conversation around the well in the village square.',
        "The great sundial at the heart of the city reads <span class='colLtWhite'>TIME</span>.", "Wandering the village, jaw agape, is <span class='colLtWhite'>NAME</span>.", 'Nearby some villagers talk.']),
    'Glorfindal': ('Around You', [
        "<div class='rz-center'><b>Glorfindal, Ancestral Home of the Elves</b></div><br>\nYou stand on the forest floor.  Glorfindal rises about you, appearing to be one with the forest.  Ancient, frail-looking "
        'buildings appear to grow from the forest floor, the tree limbs, and on the very treetops.  The magnificent trees clutch delicately to these homes of elves.  Bright motes of light swirl around you as you '
        'move about.',
        "Capturing one of the tiny lights, you peer delicately into your hands.<br>\nThe fairy within tells you that it is <span class='colLtYellow'>TIME</span> before disappearing in a tiny sparkle.",
        "Looking at the buildings high above, and looking a little queasy at the prospect of such heights is <span class='colLtYellow'>NAME</span>.", 'Nearby some villagers converse.']),
    'Qexelcrag': ('Around You', [
        "<div class='rz-center'><b>Cavernous Qexelcrag, home of the dwarves</b></div><br>\nDeep in the heart of Mount Qexelcrag lie the ancient caverns that the Dwarves have called home for centuries.  Colossal "
        'columns, covered with deeply carved geometric shapes, stretch up into the darkness, supporting the massive weight of the mountain above.  All around you, stout dwarves discuss legendary treasures and drink '
        'heartily from mighty steins, which they readily fill from tremendous barrels nearby.',
        'A cleverly crafted crystal prism allows a beam of light to fall through a crack in the great ceiling.<br>\nIt illuminates age old markings carved into the cavern floor, telling you that on the surface it is '
        "<span class='colLtCyan'>TIME</span>.",
        "Pounding an empty stein against a yet unopened barrel of ale, wondering how to get to the sweet nectar inside is <span class='colLtCyan'>NAME</span>.", 'Nearby some villagers brag.']),
    'Glukmoore': ('Around You', [
        "<b><div class='rz-center'>Glukmoore, Home of the Trolls</div></b><br>\nYou are standing in a pile of mud, in the heart of a vast swamp.  Around you are the fetid skin-covered hovels that trolls call home.  "
        "Well actually, they call them 'ughrrnk', but that's a bit hard on the throats of non-trolls.  Nearby some local peasants squabble over the rapidly decaying remains of the morning's hunt.  Perched atop one of "
        "the huts, a badly scarred troll smears indescribable filth over his home's surface in an ill fated attempt to water proof it.",
        "Based on what's left of the morning's kill, you can tell that it is <span class='colLtGreen'>TIME</span>.",
        "Picking their teeth with a sliver of bone is <span class='colLtGreen'>NAME</span>, still covered with bits of shell from the hatchery.", 'Nearby some villagers squabble.']),
}
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Village Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_village_does', '')), true);}
function NAME_dohook($hook,$args){
	if (NAME_does('trace')) $GLOBALS['NAME_ran'][] = [$hook, substr(hash('sha256', json_encode($args, JSON_THROW_ON_ERROR)), 0, 12)];
	if ($hook==='footer-village' && NAME_does('trace')) register_shutdown_function(static function () { echo '<!--ran '.base64_encode(json_encode($GLOBALS['NAME_ran'])).'-->'; });
	if ($hook==='blockcommentarea' && NAME_does('closes')) $args['block']='yes';
	if ($hook==='villagetext' && NAME_does('tongues')) $GLOBALS['session']['translator_links']=true;
	if ($hook==='collapse{' && NAME_does('collapses')) rawoutput('<!--in '.$args['name'].'-->');
	if ($hook==='}collapse' && NAME_does('collapses')) rawoutput('<!--out-->');
	if ($hook==='village-desc') {
		if (NAME_does('describes')) output('`n`%The fixture`0 is here with its `#cat`%!`n');
		if (isset($args['calendar']) && NAME_does('calendar')) { tlschema($args['schemas']['calendar']); output($args['calendar'], 'Moonday', 3, 'Frost', 412); tlschema(); }
	}
	if ($hook==='villagetext') {
		if (NAME_does('blocks')) { blocknav('bank.php'); blocknavcat($args['tavernnav']); }
		if (NAME_does('titled')) { $args['text']=['`3`c`b%s Square`b`c`nMud, and more `$mud`3.', getsetting('villagename', LOCATION_FIELDS)]; $args['schemas']['text']='module-NAME'; }
	}
	if ($hook==='village' && NAME_does('links')) {
		addnav('Fixture Row');
		addnav('W?The Fixture\'s Shop','runmodule.php?module=NAME');
		addnav(' ?`%A Quiet`0 Corner','runmodule.php?module=NAME&op=corner');
		addnav('A Window','runmodule.php?module=NAME&op=window',false,true,'300x200');
		addnav('A Table at the Inn','inn.php?op=fixture');
		addnav('A line of the fixture.','');
		addnav('<i class="fixture-raw">Raw.</i>','!!!addraw!!!',true);
		addnav($args['infonav']);
		addnav('The Fixture\'s Letters','runmodule.php?module=NAME&op=letters');
		addnav('Superuser');
		if ($GLOBALS['session']['user']['superuser']) addnav('The Fixture\'s Desk','runmodule.php?module=NAME&op=desk');
	}
	if ($hook==='village' && NAME_does('twice')) { addnav('Fixture Row'); addnav('A Second Door','bank.php'); addnav('Old News','news.php'); }
	if ($hook==='village' && NAME_does('says')) output('`n`5The fixture has the last word.`n');
	if ($hook==='village' && NAME_does('back')) addnav('Return to the Fixture','runmodule.php?module=NAME&op=back');
	if ($hook==='footer-village' && NAME_does('ad')) $args['navad'][] = '<p class="fixture-ad">An ad.</p>';
	return $args;
}
function NAME_runevent($type,$link){
	output('`^A pedlar of the fixture bows to you.`n');
	if (NAME_does('leads')) addnav('Follow the pedlar', $link.'op=follow');
}
"""


def bare(link):
    """An address without the counter the game puts in it."""
    return re.sub(r'([?&])c=\d+-\d+(?:&|(?=#)|\Z)', lambda found: '', html.unescape(link)) if re.search(r'[?&]c=\d+-\d+', html.unescape(link)) else html.unescape(link)


def anchors(markup):
    """Every link: (address, key, whether it opens a popup, its words without the key's badge, its whole markup). A press (Crazy
    Audrey's tile, since maintenance task 64) is a form with a button in the link's place."""
    found = []
    for whole, _, link, rest, words, action, button, face in re.findall(
            r'((<a\s([^>]*?href="[^"]*")([^>]*)>(.*?)</a>)|<form method="POST" action="([^"]*)" class="rz-navpress">.*?<button type="submit"([^>]*)>(.*?)</button></form>)', markup, re.S):
        attributes = link + rest if link else f'href="{action}"{button}'
        words = words or face
        key = re.search(r' accesskey="([^"]*)"', attributes)
        found.append((bare(re.search(r'href="([^"]*)"', attributes).group(1)), html.unescape(key.group(1)) if key else '', "target='_blank'" in attributes,
                      plain(re.sub(r'<span class="rz-key"[^>]*>.*?</span>|<small>.*?</small>', ' ', words)), whole))
    return found


def menu(body):
    """The page's map, or its menu column where it has none."""
    return ''.join(re.findall(r'<nav class="rz-(?:map|nav)".*?</nav>', body, re.S))


def tiles(body):
    """The map's tiles in their order: address: (picture, key, name, line)."""
    found = {}
    for item in re.findall(r'<li>(.*?)</li>', ''.join(re.findall(r'<ul class="rz-places">(.*?)</ul>', body, re.S)), re.S):
        (link, key, _, name, whole), = anchors(item)
        picture = re.search(r'<img src="assets/places/([a-z]+)\.webp\?v=[0-9a-f]{12}" alt="" width="368" height="160" loading="lazy">', whole)
        badge = re.search(r'<span class="rz-key" aria-hidden="true">([^<]*)</span>', whole)
        assert (html.unescape(badge.group(1)) if badge else '') == key and link not in found, whole
        assert ('rz-place-plain' in whole) == (picture is None), whole
        found[link] = (picture.group(1) if picture else None, key, name, plain(''.join(re.findall(r'<small>(.*?)</small>', whole))))
    return found


def also(body, staff=False):
    """The quiet links, or the staff's: [(address, key, name)]."""
    nav = menu(body)
    group = re.search(r'<div class="rz-map-staff">(.*?)</div>', nav, re.S)
    markup = (group.group(1) if group else '') if staff else re.sub(r'(?s)<div class="rz-map-staff">.*?</div>', '', nav)
    return [link[:2] + (link[3],) for link in anchors(''.join(re.findall(r'<ul class="rz-also">(.*?)</ul>', markup, re.S)))]


def gate(body):
    """The gold button: (address, key, name, line), or None."""
    found = re.search(r'<div class="rz-next rz-next-ways">(.*?)</div>', menu(body), re.S)
    if not found:
        return None
    (link, key, _, name, whole), = anchors(found.group(1))
    assert 'rz-button-primary' in whole, whole
    return link, key, name, plain(re.search(r'<small>(.*?)</small>', whole).group(1))


def sight(body):
    """The village's own words: (the heading or None, [(kind, markup)] in the page's order)."""
    section = re.search(r"<section class='rz-sight'>(.*?)</section>", body, re.S)
    if not section:
        return None, []
    heading = re.search(r"\A<h2 class='rz-sight-head'>([^<]*)</h2>", section.group(1).strip())
    return heading.group(1) if heading else None, [(kind, re.sub(r'\n+', '\n', words.strip())) for kind, words in re.findall(r'<div class="rz-sight-(line|module)">(.*?)</div>\s*(?=<div class="rz-sight-|<!--|\Z)', section.group(1), re.S)]


class VillagePageHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'show', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.kept_comments = cls.query('SELECT * FROM commentary ORDER BY commentid')
        cls.second = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.second.open('x') as file:
            file.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in HOOKS:
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        cls.query("INSERT INTO module_event_hooks (event_type,modulename,event_chance) VALUES ('village',?,'100')", [FIXTURE])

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
        for name, value in (('villagechance', 0), ('allowclans', 1), ('newestplayer', NAME), ('automaster', 1), ('comment_post_limit', 100)):
            self.setting(name, value)
        self.does()
        self.active(ALONE)
        self.query("DELETE FROM module_settings WHERE modulename IN ('crazyaudrey','racehuman','raceelf','racedwarf','racetroll') AND setting IN ('villagepercent','villagename')")
        self.audrey(0)
        for race, name in RACES.items():
            self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', ['race' + race.lower(), 'villagename', name])
        self.query('DELETE FROM commentary')

    def tearDown(self):
        self.query("DELETE FROM translations WHERE uri IN ('village','module-racehuman') AND author='fixture'")
        self.query('DELETE FROM moderatedcomments WHERE moderator IN (' + (','.join(str(i) for i in self.made) or '0') + ')')
        self.query('DELETE FROM commentary')
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_village_does', ' '.join(what))

    def active(self, names):
        self.query('UPDATE modules SET active=(modulename IN (' + ','.join('?' * (len(names) + 2)) + '))', [*names, FIXTURE, fights.FIXTURE])

    def audrey(self, percent):
        self.query("REPLACE INTO module_settings (modulename,setting,value) VALUES ('crazyaudrey','villagepercent',?)", [str(percent)])

    def newest(self, village, acctid):
        self.query("REPLACE INTO module_settings (modulename,setting,value) VALUES ('cities',?,?)", ['newest-' + village, str(acctid)])

    def at(self, client, place, home=None):
        """The player in this village, at home in `home`."""
        self.put(client.acctid, location=place)
        self.query("DELETE FROM module_userprefs WHERE modulename='cities' AND setting='homecity' AND userid=?", [client.acctid])
        if home is not None:
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('cities','homecity',?,?)", [client.acctid, home])

    def translate(self, space, before, after):
        self.query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES ('en',?,?,?,'fixture','1')", [space, before, after])

    def village(self, client, address='village.php'):
        return self.show(client, address)

    # The links, as they were ----------------------------------------------------------------------------------------

    def links(self, client):
        """All a player can do from the page: each link of the menu, the keys, the addresses the page allows, in their order, and the hooks."""
        found = {}
        body = self.village(client)
        ran = json.loads(base64.b64decode(re.search(r'<!--ran (\S+)-->', body).group(1)))
        found['menu'] = sorted([link, key, popup] for link, key, popup, _, _ in anchors(menu(body)))
        keys = re.search(r"data-rz-keys='([^']*)'", body)
        found['keys'] = [[bare(part) for part in entry] for entry in json.loads(html.unescape(keys.group(1)))]
        found['allowed'] = list(dict.fromkeys(bare(link) for link in self.read(self.row(client)['allowednavs'])))
        found['hooks'] = sorted([name, hashed, ran.count([name, hashed])] for name, hashed in {tuple(hook) for hook in ran})
        found['order'] = [name for name, _ in ran if name.startswith('village')]
        return found

    def cases(self):
        """Every case the links are read in: a name, and what the page allowed."""
        everything = ('trace',)
        player, staff = self.player('VillagePlayer'), self.player('VillageStaff', superuser=STAFF)
        for who, client in (('player', player), ('staff', staff)):
            self.active(ALONE)
            self.at(client, CAPITAL)
            for case, settings, does, percent in (('the main village', {}, (), 0), ('with no player fight', {'pvp': 0}, (), 0), ('with no clans', {'allowclans': 0}, (), 0),
                                                  ('with no companions', {'enablecompanions': 0}, (), 0), ('with none of the three', {'pvp': 0, 'allowclans': 0, 'enablecompanions': 0}, (), 0),
                                                  ('with a host\'s module', {}, ('links',), 100), ('with a place and a street blocked', {}, ('links', 'blocks'), 0)):
                for name in ('pvp', 'allowclans', 'enablecompanions'):
                    self.setting(name, settings.get(name, 1))
                self.does(*everything, *does)
                self.audrey(percent)
                yield f'{who}, {case}', self.links(client)
            for name in ('pvp', 'allowclans', 'enablecompanions'):
                self.setting(name, 1)
            self.audrey(0)
            self.does(*everything)
            self.active(ALL)
            for place, home in [(CAPITAL, 'Romar'), (CAPITAL, None)] + [(name, name) for name in RACES.values()] + [('Glorfindal', 'Romar'), ('Romar', 'Glukmoore')]:
                self.at(client, place, home)
                yield f'{who}, {place}, at home in {home}', self.links(client)

    def test_every_link_key_and_hook_is_what_it_was(self):
        before = json.loads(BEFORE.read_text())['cases']
        found = dict(self.cases())
        self.assertEqual(list(before), list(found))
        self.assertEqual(30, len(found))
        for case, was in before.items():
            # The player's own page, where their portrait and name lead, is a paper since maintenance task 98, which no page allows (from task 94 until then it was one link more).
            self.assertEqual([], [link for link in found[case]['allowed'] if 'bio.php' in link], case)
            # The other change since: the help is a page of the game, in the same tab (maintenance task 70; a window until then).
            self.assertEqual(1, len([link for link in was['menu'] if link == [FAQ, '?', True]]))
            was['menu'] = [[FAQ, '?', False] if link[0] == FAQ else link for link in was['menu']]
            self.assertEqual(1, len([key for key in was['keys'] if key[:3] == ['?', 'popup', FAQ]]))
            was['keys'] = [['?', 'go', FAQ] if key[0] == '?' else key for key in was['keys']]
            # And the board's own link, which went with its module: one in the menu, its key V and its address, in every case.
            self.assertEqual(([[BOARD, 'V', False]], [['V', 'go', BOARD]], 1), ([link for link in was['menu'] if link[0] == BOARD], [key for key in was['keys'] if BOARD in key], was['allowed'].count(BOARD)))
            was['menu'] = [link for link in was['menu'] if link[0] != BOARD]
            was['keys'] = [key for key in was['keys'] if BOARD not in key]
            was['allowed'] = [link for link in was['allowed'] if link != BOARD]
            for part in ('menu', 'keys', 'allowed', 'hooks'):
                with self.subTest(case=case, part=part):
                    self.assertEqual(was[part], found[case][part])
            with self.subTest(case=case, part='the last hooks'):
                self.assertEqual(was['order'], found[case]['order'])
        # The cases are not all alike, and none is empty.
        self.assertNotIn('forest.php', [link[0] for link in found['player, Degolburg, at home in Romar']['menu']])
        self.assertGreater(len(found['staff, the main village']['allowed']), len(found['player, the main village']['allowed']))

    # The map --------------------------------------------------------------------------------------------------------

    def test_the_map(self):
        """The gold button, the places in the map's order, the quiet links, and no menu column."""
        me = self.player('MapPlayer', turns=60)
        body = self.show(me, 'village.php', 'Degolburg Square')
        self.assertEqual(('forest.php', 'F', 'The Forest', '60 forest fights left today'), gate(body))
        expected = {link: place for link, place in PLACES.items() if link not in (TRAVEL, HEALER)}
        keys = dict(zip(expected, 'WABuIeSMCZyDJGR'))
        self.assertEqual([(link, (picture, name, line)) for link, (picture, name, line) in expected.items()], [(link, (tile[0], tile[2], tile[3])) for link, tile in tiles(body).items()])
        self.assertEqual({link: key.lower() for link, key in keys.items()}, {link: tile[1].lower() for link, tile in tiles(body).items()})
        self.assertEqual([(link, name) for link, name in QUIET.items()], [(link, name) for link, _, name in also(body)])
        self.assertEqual(['N', 'L', 'o', '?', 'P', 'Q'], [key for _, key, _ in also(body)])
        self.assertEqual([], also(body, staff=True))
        self.assertEqual(1, body.count('<nav class="rz-map" id="rz-map" aria-label="Navigation">'))
        for gone in ('id="rz-nav"', 'rz-main-menu', 'rz-strip-menu', 'rz-navhead', 'City Gates', 'Market Street', 'Blades Boulevard', 'Tavern Street', 'Quit', 'newbies'):
            self.assertNotIn(gone, body)
        # The map is the first thing in the card, where "Skip to content" lands, under the picture; the panel and the tabs know.
        self.assertRegex(re.sub(r'(?s)<!--.*?-->', '', body), r'<div class="rz-scene">.*?</div>\s*<div class="rz-card rz-content" id="rz-content">\s*<nav class="rz-map"')
        self.assertEqual(['#rz-map', 'feed.php', '#rz-character', '#rz-more'], re.findall(r'<a class="rz-tab" href="([^"]*)"', body))
        self.assertIn('<a class="rz-skip" href="#rz-content">', body)
        # Nothing on it has a style or a handler of its own, and every address is the page's to give.
        allowed = {bare(link) for link in self.read(self.row(me)['allowednavs'])}
        self.assertEqual(set(), {link[0] for link in anchors(menu(body))} - allowed)

    def test_the_gold_button(self):
        me = self.player('MapForest')
        for turns, words in ((0, 'No forest fights left today'), (1, '1 forest fight left today'), (2, '2 forest fights left today'), (1234, '1,234 forest fights left today')):
            self.put(me.acctid, turns=turns)
            self.assertEqual(('forest.php', 'F', 'The Forest', words), gate(self.village(me)))
        # In the capital a player with a home elsewhere finds no forest, and so no button; one with none still does.
        self.active(ALL)
        self.at(me, CAPITAL, 'Romar')
        body = self.village(me)
        self.assertIsNone(gate(body))
        self.assertNotIn('forest.php', menu(body))
        self.assertEqual([TRAVEL, HEALER, 'bank.php', 'inn.php', 'stables.php', 'pvp.php', 'mercenarycamp.php', 'clan.php', 'gypsy.php', GALLERY, HATS, 'lodge.php', 'gardens.php', 'rock.php'], list(tiles(body)))
        self.at(me, CAPITAL)
        self.assertEqual('The Forest', gate(self.village(me))[2])

    def test_what_a_place_is_for(self):
        """The words that a setting or the player makes untrue, and what they are then."""
        me = self.player('MapWords', level=14)
        line = lambda link: tiles(self.village(me))[link][3]  # noqa: E731
        self.assertEqual(('Drinks, gossip, a room', 'Join or start a clan', 'Challenge your master'), (line('inn.php'), line('clan.php'), line('train.php')))
        self.active([name for name in ALONE if name != 'drinks'])
        self.assertEqual('Gossip and a room', line('inn.php'))
        self.query("INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc) VALUES (77,'The Fixture','FIX','','')")
        try:
            for rank, words in ((0, 'Join or start a clan'), (10, 'Meet your clan'), (31, 'Meet your clan')):
                self.put(me.acctid, clanid=77, clanrank=rank)
                self.assertEqual(words, line('clan.php'))
        finally:
            self.query('DELETE FROM clans WHERE clanid=77')
        self.put(me.acctid, level=15)
        self.assertEqual('Nothing left but memories', line('train.php'))
        # The lodge (maintenance task 66): a member reads what points are for, a player with none how to get in, a moderator as a
        # member. One who gets in and has none left to spend is told what they would buy (maintenance task 87b).
        self.assertEqual('See how to get in', line('lodge.php'))
        for points, spent, words in ((1, 0, 'Spend your points'), (0, 0, 'See how to get in'), (50, 49, 'Spend your points'), (50, 50, 'See what points buy'), (1, 1, 'See what points buy')):
            self.put(me.acctid, donation=points, donationspent=spent)
            self.assertEqual(words, line('lodge.php'))
        self.put(me.acctid, superuser=16, donation=0, donationspent=0)
        self.assertEqual('See what points buy', line('lodge.php'))
        self.put(me.acctid, donation=1)
        self.assertEqual('Spend your points', line('lodge.php'))
        self.put(me.acctid, superuser=0, donation=0)
        # The trips left are the character panel's, a mount's or a module's among them.
        self.active(ALL)
        self.at(me, 'Romar', 'Romar')
        for allowance, used, words, panel in ((3, 0, '3 free trips left today', '3'), (3, 2, '1 free trip left today', '1'), (3, 3, 'No free trips left today', '0'), (3, 5, 'No free trips left today', '0')):
            self.query("UPDATE module_settings SET value=? WHERE modulename='cities' AND setting='allowance'", [str(allowance)])
            self.query("REPLACE INTO module_userprefs (modulename,setting,userid,value) VALUES ('cities','traveltoday',?,?)", [me.acctid, str(used)])
            body = self.village(me)
            self.assertEqual((words, panel), (tiles(body)[TRAVEL][3], plain(re.search(r'Free Travel.*?<span class="rz-statvalue">(.*?)</div>', body, re.S).group(1))))

    def test_a_race_s_village_keeps_its_own_names(self):
        me = self.player('MapRaces')
        self.active(ALL)
        for name, stables in (('Romar', "Bertold's Bestiary"), ('Glorfindal', None), ('Qexelcrag', None), ('Glukmoore', None)):
            self.at(me, name, name)
            found = tiles(self.village(me))
            # The dwarves' own place comes after the game's, a plain tile.
            own = {'Qexelcrag': ['runmodule.php?module=racedwarf&op=ale']}.get(name, [])
            self.assertEqual([link for link in PLACES if link in found] + own, list(found), name)
            self.assertEqual([None] * len(own), [found[link][0] for link in own])
            self.assertEqual(('travel', 'Travel'), (found[TRAVEL][0], found[TRAVEL][2]))
            self.assertEqual(stables, found.get('stables.php', (None, None, None))[2])
            # Its Info and its Other, whatever it calls them.
            self.assertEqual(['news.php', 'list.php', FAQ, 'prefs.php', LOGOUT], [link for link, _, _ in also(self.village(me))])

    def test_a_module_s_links(self):
        """After the places, in the order they were added: with a picture by the page they lead to, or without; a popup; one with
        no key; its lines under the quiet links as they are; its street's name nowhere."""
        me = self.player('MapModule', gold=500)
        self.does('links')
        self.audrey(100)
        body = self.village(me)
        found = tiles(body)
        shop = 'runmodule.php?module=' + FIXTURE
        self.assertEqual([link for link in PLACES if link in found] + [KITTENS, shop, shop + '&op=corner', shop + '&op=window', 'inn.php?op=fixture'], list(found))
        self.assertEqual((None, "The Fixture's Shop", ''), (found[shop][0], found[shop][2], found[shop][3]))
        self.assertEqual((None, '', 'A Quiet Corner', ''), found[shop + '&op=corner'])
        self.assertEqual(('inn', 'A Table at the Inn', ''), (found['inn.php?op=fixture'][0], *found['inn.php?op=fixture'][2:]))
        self.assertEqual("Pet Crazy Audrey's Kittens (5 gold)", found[KITTENS][2])
        # Its colors, closed in its name.
        self.assertIn("<b><span class='colLtMagenta'>A Quiet</span> Corner</b>", body)
        window, = [whole for _, _, popup, _, whole in anchors(menu(body)) if popup]
        self.assertIn('data-rz-popup="300x200"', window)
        # The game's own help is an ordinary link, with no counter (maintenance task 70).
        self.assertRegex(next(whole for link, _, _, _, whole in anchors(menu(body)) if link == FAQ), r'<a\s+href="petition\.php\?op=faq"[^>]*>')
        self.assertEqual([*list(QUIET)[:-1], shop + '&op=letters', LOGOUT], [link for link, _, _ in also(body)])
        self.assertRegex(body, r'</ul><div class="rz-map-lines"><div class="rz-navhelp">A line of the fixture\.</div>\s*<i class="fixture-raw">Raw\.</i></div></nav>')
        self.assertNotIn('Fixture Row', body)
        # The keys are found on the page, not only in its data: none is another's.
        keys = [key.lower() for _, key, _, _, _ in anchors(menu(body)) if key]
        self.assertEqual(len(keys), len(set(keys)))

    def test_a_module_s_link_to_a_place_of_the_game_s(self):
        """The game's own keeps its place and its words; the module's is one of its links, with that page's picture."""
        me = self.player('MapTwice')
        self.does('twice')
        body = self.village(me)
        places = re.search(r'<ul class="rz-places">(.*?)</ul>', body, re.S).group(1)
        found = [(link, name, 'bank.webp' in whole, 'Keep your gold safe' in whole) for link, _, _, name, whole in anchors(places)]
        self.assertEqual(('bank.php', 'Ye Olde Bank', True, True), found[2])
        self.assertEqual([('rock.php', 'Curious Looking Rock', False, False), ('bank.php', 'A Second Door', True, False), ('news.php', 'Old News', False, False)], found[-3:])
        self.assertEqual(['news.php', 'list.php'], [link for link, _, _ in also(body)][:2])

    def test_what_is_blocked_is_not_there(self):
        me = self.player('MapBlocked')
        self.does('blocks')
        body = self.village(me)
        self.assertEqual([link for link in PLACES if link not in (TRAVEL, HEALER, 'bank.php', 'inn.php', 'stables.php', 'gardens.php', 'rock.php', 'clan.php')], list(tiles(body)))
        allowed = {bare(link) for link in self.read(self.row(me)['allowednavs'])}
        self.assertEqual(set(), {'bank.php', 'inn.php', 'stables.php', 'gardens.php', 'rock.php', 'clan.php'} & allowed)

    def test_the_staff_s_links(self):
        staff = self.player('MapStaff', superuser=STAFF)
        self.does('links')
        body = self.village(staff)
        self.assertEqual([('moderate.php', 'Moderation'), ('superuser.php', 'Staff Home'), ('newday.php', 'New Day'), (f'runmodule.php?module={FIXTURE}&op=desk', "The Fixture's Desk")],
                         [(link, name) for link, _, name in also(body, staff=True)])
        self.assertEqual([',', 'X', '/'], [key for _, key, _ in also(body, staff=True)][:3])
        self.assertRegex(body, r'<div class="rz-map-staff"><h2 class="rz-navhead">Superuser</h2>\s*<ul class="rz-also">')
        self.assertLess(body.index(LOGOUT.replace('&', '&amp;')), body.index('rz-map-staff'))
        self.assertLess(body.index('rz-map-staff'), body.index('rz-map-lines'))
        self.assertIn('<b>Staff Home</b>', body)

    def test_what_a_module_puts_beside_the_menu(self):
        """What goes in {navad} still has the menu's column; a module's way back stands beside the title, as on every page."""
        me = self.player('MapAd')
        self.does('ad')
        body = self.village(me)
        self.assertRegex(body, r'<nav class="rz-nav" id="rz-nav" aria-label="Navigation"><div class="rz-card rz-nav-panel">\s*<p class="fixture-ad">An ad\.</p>\s*</div></nav>')
        self.assertIn('rz-main-menu', body)
        self.assertEqual(('forest.php', 15), (gate(body)[0], len(tiles(body))))
        self.assertEqual('#rz-map', re.search(r'<a class="rz-tab" href="([^"]*)"', body).group(1))
        self.does('back')
        body = self.village(me)
        beside = re.search(r'<a class="rz-wayout" href="([^"]*)"[^>]*accesskey="[^"]+"[^>]* aria-label="Return to the Fixture">', body)
        self.assertEqual(f'runmodule.php?module={FIXTURE}&op=back', bare(beside.group(1)))
        self.assertNotIn(f'module={FIXTURE}', menu(body))
        self.assertNotIn('id="rz-nav"', body)

    def test_a_translation(self):
        """The map's own words are found under the village's name; where only the link's are translated, those show."""
        me = self.player('MapTongue')
        self.translate('village', 'The Forest', 'Der Wald')
        self.translate('village', '%s forest fights left today', 'Noch %s Kaempfe')
        self.translate('village', 'Buy armor', 'Ruestung kaufen')
        self.translate('village', 'Q?`%Quit`0 to the fields', 'Q?Zu den `%Feldern`0')
        self.translate('village', 'B?Ye Olde Bank', 'B?Die alte Bank')
        body = self.village(me)
        self.assertEqual(('Der Wald', 'Noch 10 Kaempfe'), gate(body)[2:])
        self.assertEqual(('Ruestung kaufen', 'Die alte Bank'), (tiles(body)['armor.php'][3], tiles(body)['bank.php'][2]))
        self.assertEqual((LOGOUT, 'Q', 'Zu den Feldern'), also(body)[-1])
        self.assertIn("<span>Zu den <span class='colLtMagenta'>Feldern</span></span>", body)

    def test_a_translator_s_links(self):
        """With the T links on, each link of the map has its own right before it, for its own words, and so has each line."""
        staff = self.player('MapTranslator', superuser=262144)
        self.does('tongues')
        body = self.village(staff)
        nav = menu(body)
        tongue = r"<a href='translatortool\.php\?u=(?:village|module-[a-z]+)&t=([^']*)' class='t(?:hot)?'>T</a>"
        places = {bare(link): unquote(words) for words, link in re.findall(r'<li>' + tongue + r'<a class="rz-place" href="([^"]*)"', nav)}
        self.assertEqual({'weapons.php': "W?MightyE's Weaponry", 'bank.php': 'B?Ye Olde Bank', 'inn.php': "I?The Boar's Head Inn`0", 'gypsy.php': 'Z?Ze Gypsy Tent', 'rock.php': 'R?Curious Looking Rock'},
                         {link: words for link, words in places.items() if link in ('weapons.php', 'bank.php', 'inn.php', 'gypsy.php', 'rock.php')})
        self.assertEqual({link for link in PLACES if link not in (TRAVEL, HEALER)}, set(places))
        self.assertEqual(['F?Forest'], [unquote(words) for words in re.findall(tongue + r'<div class="rz-next', nav)])
        self.assertEqual([('N?Daily News', 'news.php'), ('Q?`%Quit`0 to the fields', LOGOUT)],
                         [(unquote(words), bare(link)) for words, link in re.findall(r'<li[^>]*>' + tongue + r'<a href="([^"]*)"', nav) if bare(link) in ('news.php', LOGOUT)])
        self.assertEqual(['The clock on the inn reads `^%s`@.`n', '`n`2Wandering near the inn is `&%s`2, looking completely lost.', '`n`%`@Nearby some villagers talk:`n'],
                         [unquote(words) for words in re.findall(r'<div class="rz-sight-line">' + tongue, body) if 'hustles' not in words])
        self.assertEqual(4, len(re.findall(r'<div class="rz-sight-line">' + tongue, body)))

    # The square -----------------------------------------------------------------------------------------------------

    def words(self, body, name=NAME):
        """The village's words, the clock's time and the newest player's name as VILLAGES has them."""
        heading, lines = sight(body)
        said = [re.sub(r'\b\d{1,2}:\d\d [ap]m\b', 'TIME', html.unescape(words)).replace(name, 'NAME') if kind == 'line' else (kind, words) for kind, words in lines]
        return heading, said

    def test_the_words_of_each_village(self):
        """The heading, the order, each line whole, its color gone and its value's there."""
        me, newest = self.player('SquareReader'), self.account('SquareNewest')
        self.put(newest, name=NAME)
        self.assertEqual(VILLAGES['main'], self.words(self.show(me, 'village.php', 'Degolburg Square')))
        self.active(ALL)
        for name, title in ((CAPITAL, 'Degolburg, the Capital City'), ('Romar', 'Romar, City of Men'), ('Glorfindal', 'Glorfindal City'), ('Qexelcrag', 'The Caverns of Qexelcrag'),
                            ('Glukmoore', 'The Swamps of Glukmoore')):
            with self.subTest(name):
                self.newest(name, newest)
                self.at(me, name, 'Romar' if name == CAPITAL else name)
                body = self.show(me, 'village.php', title)
                self.assertEqual(VILLAGES[name], self.words(body))
                # The talk has the village's own section, its verb and the names its words are translated under.
                race = next((race for race, home in RACES.items() if home == name), None)
                fields = dict(re.findall(r"<input type='hidden' name='([a-z]+)' value='([^']*)'>", body[body.index("class='rz-talkform'"):]))
                self.assertEqual(('village', 'says', 'village') if race is None else ('village-' + race, {'Human': 'says', 'Elf': 'converses', 'Dwarf': 'brags', 'Troll': 'squabbles'}[race], 'module-race' + race.lower()),
                                 (fields['section'], fields['talkline'], fields['schema']))

    def test_the_square_s_order_and_its_module_s_words(self):
        """The main village: the clock, what the hooks print, the newest player, the text, the line to the talk, the village's
        hooks. A village of a module's keeps 1.1.2's order. The collapse hooks move with their lines, and a module's colors stay."""
        me, newest = self.player('SquareOrder'), self.account('SquareOrderNewest')
        self.put(newest, name=NAME)
        self.does('describes', 'says')
        body = self.village(me)
        cat = ('module', "<span class='colLtMagenta'>The fixture</span> is here with its <span class='colLtCyan'>cat</span><span class='colLtMagenta'>!<br>\n</span>")
        last = ('module', "<span class='colDkMagenta'>The fixture has the last word.<br>\n</span>")
        main, lines = VILLAGES['main'][1], self.words(body)[1]
        self.assertEqual([main[0], cat, main[1], main[2], main[3], last], lines)
        self.does('collapses')
        body = self.village(me)
        self.assertEqual(['in villageclock-Degolburg', 'out', 'in villagenewest-Degolburg', 'out', 'in villagedesc-Degolburg', 'out'],
                         re.findall(r'<!--(in village[a-z]+-[A-Z][a-z]+|out)-->', body[body.index("<section class='rz-sight'>"):body.index("<section class='rz-talkplace'>")]))
        self.assertRegex(body, r'<!--in villagedesc-Degolburg-->\s*<div class="rz-sight-line">The village of')
        self.active(ALL)
        self.newest('Romar', newest)
        self.at(me, 'Romar', 'Romar')
        self.does('describes', 'says')
        romar = VILLAGES['Romar'][1]
        self.assertEqual([romar[0], romar[1], cat, romar[2], romar[3], last], self.words(self.village(me))[1])
        self.does('collapses')
        body = self.village(me)
        self.assertEqual(['in villagedesc-Romar', 'out', 'in villageclock-Romar', 'out', 'in villagenewest-Romar', 'out'],
                         re.findall(r'<!--(in village[a-z]+-[A-Z][a-z]+|out)-->', body[body.index("<section class='rz-sight'>"):body.index("<section class='rz-talkplace'>")]))

    def test_a_calendar_s_line(self):
        """A calendar module prints what the village gave it, in its own colors, where the village-desc hooks are."""
        me = self.player('SquareCalendar')
        self.query("INSERT INTO modules (modulename,active,version) VALUES ('calendar',1,'1')")
        calendar = ROOT / 'modules' / 'calendar.php'
        try:
            with calendar.open('x') as file:
                file.write("<?php\nfunction calendar_getmoduleinfo(){return ['name'=>'Calendar','version'=>'1','author'=>'Tests','category'=>'Tests'];}\n")
            self.active([*ALL, 'calendar'])
            self.does('calendar')
            self.at(me, 'Romar', 'Romar')
            _, lines = sight(self.village(me))
            self.assertEqual([('module', "<span class='colDkWhite'>A smaller contraption next to it reads </span><span class='colLtWhite'>Moonday</span><span class='colDkWhite'>, </span>"
                               "<span class='colLtWhite'>3 Frost 412</span><span class='colDkWhite'>.<br>\n</span>")], lines[2:3])
        finally:
            calendar.unlink(missing_ok=True)
            self.query("DELETE FROM modules WHERE modulename='calendar'")

    def test_the_newest_player(self):
        """Another, by name, their own colors theirs; oneself; none; and the staff's link to edit them."""
        me = self.player('SquareSelf')
        other = self.account('SquareOther')
        self.put(other, name='`@Green `4Rowan')
        self.setting('newestplayer', other)
        self.query("DELETE FROM settings WHERE setting='newest'")
        line = "Wandering near the inn is <span class='colLtWhite'></span><span class='colLtGreen'>Green </span><span class='colDkRed'>Rowan</span>, looking completely lost."
        self.assertEqual(('line', line), sight(self.village(me))[1][1])
        staff = self.player('SquareEditor', superuser=STAFF)
        body = self.village(staff)
        self.assertEqual(('line', line + f" [<a href='user.php?op=edit&userid={other}'>Edit</a>]"), sight(body)[1][1])
        self.assertIn(f'user.php?op=edit&userid={other}', self.read(self.row(staff)['allowednavs']))
        self.setting('newestplayer', me.acctid)
        self.assertEqual(('line', "You're the newest member of the village.  As such, you wander around, gaping at the sights, and generally looking lost."), sight(self.village(me))[1][1])
        self.setting('newestplayer', '')
        self.assertEqual([VILLAGES['main'][1][n] for n in (0, 2, 3)], self.words(self.village(me))[1])
        self.active(ALL)
        self.newest('Romar', me.acctid)
        self.at(me, 'Romar', 'Romar')
        self.assertEqual(('line', 'As you wander your new home, you feel your jaw dropping at the wonders around you.'), sight(self.village(me))[1][2])

    def test_a_translation_of_the_square_s_words(self):
        """1.1.2's words are looked up as they were, colors and all, and the colors go after that."""
        me = self.player('SquareTongue')
        self.translate('village', 'The clock on the inn reads `^%s`@.`n', '`@Die Uhr zeigt `^%s`@ an.`n')
        self.translate('village', '`n`2Wandering near the inn is `&%s`2, looking completely lost.', '`n`2Beim Gasthaus: `&%s`2.')
        self.translate('village', '`n`%`@Nearby some villagers talk:`n', '`n`@Einige reden:`n')
        self.translate('village', "`@The village of %s hustles and bustles.  No one really notices that you're standing there.  You see various shops and businesses along main street.  "
                       'There is a curious looking rock to one side.  On every side the village is surrounded by deep dark forest.`n`n', '`@Das Dorf %s ist `$laut`@.`n`n')
        self.translate('village', 'In the Square', 'Auf dem Platz')
        self.translate('village', 'Villagers Talking Nearby', 'Die Leute reden')
        body = self.village(me)
        self.assertEqual(('Auf dem Platz', ["Die Uhr zeigt <span class='colLtYellow'>TIME</span> an.", "Beim Gasthaus: <span class='colLtWhite'>NAME</span>.", 'Das Dorf Degolburg ist laut.', 'Einige reden.']), self.words(body))
        self.assertIn("<h2 class='rz-talkplace-head'>Die Leute reden</h2>", body)

    def test_a_first_line_that_is_the_title(self):
        """It is not said twice, whatever module says it; the page's own title stays."""
        me = self.player('SquareTitled')
        self.does('titled')
        body = self.show(me, 'village.php', 'Degolburg Square')
        heading, lines = self.words(body)
        self.assertEqual(('Around You', 'Mud, and more mud.'), (heading, lines[0]))
        self.assertNotIn('Degolburg Square', body[body.index('</h1>'):])

    # An event, and who does not see the village ---------------------------------------------------------------------

    def test_an_event(self):
        """Its text stands over the map, and there is no square then; one that is still going has its own links and no map."""
        me = self.player('EventPlayer')
        self.does('describes', 'says')
        self.setting('villagechance', 100)
        for case in ('drawn', 'waiting'):
            with self.subTest(case):
                if case == 'waiting':
                    self.setting('villagechance', 0)
                    self.put(me.acctid, specialinc='module:' + FIXTURE)
                body = self.village(me)
                card = body[body.index('<div class="rz-card rz-content"'):]
                order = [card.index(part) for part in ('Something Special!', 'A pedlar of the fixture bows to you.', '<nav class="rz-map"', 'Nearby some villagers talk.', 'The fixture has the last word.', "class='rz-talkplace-head'")]
                self.assertEqual(sorted(order), order)
                self.assertEqual((None, ['Nearby some villagers talk.']), (self.words(body)[0], self.words(body)[1][:1]))
                for gone in ('In the Square', 'Around You', 'The clock on the inn', 'hustles and bustles', 'is here with its'):
                    self.assertNotIn(gone, body)
                self.assertEqual(('forest.php', 15), (gate(body)[0], len(tiles(body))))
                self.assertEqual('', self.row(me)['specialinc'])
        self.does('leads')
        self.put(me.acctid, specialinc='module:' + FIXTURE)
        body = self.village(me)
        self.assertNotIn('rz-map', body)
        self.assertEqual([('village.php?op=follow', 'Follow the pedlar')], [(link, words) for link, _, _, words, _ in anchors(menu(body))])
        self.assertIn('#rz-nav', re.search(r'<a class="rz-tab" href="([^"]*)"', body).group(1))
        self.assertNotIn('Villagers Talking Nearby', body)
        # Nothing to say and nobody talking: nothing stands under the map.
        self.does('closes')
        self.put(me.acctid, specialinc='module:' + FIXTURE)
        body = self.village(me)
        self.assertIn('A pedlar of the fixture', body)
        self.assertNotIn('rz-square', body)

    def test_who_never_sees_it(self):
        """The dead, a truant and one whose new day is due still go where they went."""
        for login, fields, where in (('GoneDead', {'alive': 0, 'hitpoints': 0}, 'shades.php'), ('GoneTruant', {'experience': 90000, 'seenmaster': 0}, 'train.php?op=autochallenge'),
                                     ('GoneDay', {'lastnewday': '2000-01-01'}, 'newday.php')):
            with self.subTest(login):
                me = self.player(login)
                self.put(me.acctid, **fields)
                self.allow(me.acctid, 'village.php')
                status, headers, body = me.request('village.php')
                self.assertEqual((302, where), (status, bare(headers['Location'])))
                self.assertNotIn('rz-map', body)
        # A place that is none is the main village.
        me = self.player('GoneAstray', location='Nowhere')
        self.assertEqual('In the Square', sight(self.show(me, 'village.php', 'Degolburg Square'))[0])
        self.assertEqual(CAPITAL, self.row(me)['location'])

    # The talk -------------------------------------------------------------------------------------------------------

    def test_a_closed_talk(self):
        me = self.player('TalkClosed')
        self.does('closes', 'says')
        body = self.village(me)
        self.assertEqual([*VILLAGES['main'][1][:3], ('module', "<span class='colDkMagenta'>The fixture has the last word.<br>\n</span>")], self.words(body)[1])
        for gone in ('Nearby some villagers', 'Villagers Talking Nearby', 'rz-talk', 'inputinsertcommentary'):
            self.assertNotIn(gone, body)

    def test_a_comment_leads_back_to_the_village(self):
        """Posted, deleted and paged, and no event is drawn on the way."""
        me = self.player('TalkPoster', superuser=16)
        self.setting('villagechance', 100)
        body = self.village(me, 'village.php?refresh=1')
        self.assertEqual(1, body.count("<h2 class='rz-talkplace-head'>Villagers Talking Nearby</h2>"))
        self.assertRegex(body, r"<label for='inputinsertcommentary'>\s*Speak\s*</label>")
        form = re.search(r"<form[^>]*action=[\"']([^\"']*)[\"'][^>]*class='rz-talkform'|<form[^>]*class='rz-talkform'[^>]*action=[\"']([^\"']*)[\"']", body)
        action = html.unescape(form.group(1) or form.group(2))
        fields = {name: html.unescape(value) for name, value in re.findall(r"<input type=['\"]hidden['\"] name=['\"]([a-z_]+)['\"] value=['\"]([^'\"]*)['\"]", body[form.start():body.index('</form>', form.start())])}
        self.assertEqual('village', fields['section'])
        body = self.page(me.request(action, {**fields, 'insertcommentary': 'Well met.'}), 200, 'Degolburg Square')
        self.assertIn('Well met.', body)
        self.assertEqual(('In the Square', 'forest.php'), (sight(body)[0], gate(body)[0]))
        self.assertEqual(['Well met.'], [row['comment'] for row in self.query("SELECT comment FROM commentary WHERE section='village'")])
        # A moderator's press stands among the line's dots since maintenance task 96, a button of the talk's one form ("Delete" until task 99): it asks why on a page of its own, whose answer leads to the village again. Their
        # own line has none.
        self.assertNotIn("name='removecomment'", body)
        self.query("UPDATE commentary SET author=? WHERE section='village'", [self.account('TalkNeighbour')])
        body = self.village(me, 'village.php?refresh=1')
        action, inside = re.search(r"<form id='rz-press-village' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", body, re.S).groups()
        fields = {name: html.unescape(value) for name, value in re.findall(r'''name=['"]([a-z_]+)['"] value=['"]([^'"]*)['"]''', inside)}
        [number] = re.findall(r"<button type='submit' form='rz-press-village' name='removecomment' value='(\d+)'>Take It Down</button>", body)
        asked = self.page(me.request(html.unescape(action), {**fields, 'removecomment': number}), 200, 'Take Down a Post')
        self.assertIn('Well met.', asked)
        self.assertEqual(['Well met.'], [row['comment'] for row in self.query("SELECT comment FROM commentary WHERE section='village'")])
        status, headers, _ = me.request(html.unescape(action), {**fields, 'removecomment': number, 'why': 'Not here.'})
        self.assertEqual((303, 'village.php?refresh=1'), (status, headers['Location'].split('&c=')[0].split('#')[0]))
        body = self.page(me.request(headers['Location'].split('#')[0]), 200, 'Degolburg Square')
        self.assertNotIn('Well met.', body)
        self.assertEqual([], self.query("SELECT comment FROM commentary WHERE section='village'"))
        for n in range(30):
            self.query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('village',?,?,NOW())", [me.acctid, f'c{n:02}'])
        body = self.village(me, 'village.php?refresh=1')
        older = dict((words, html.unescape(link)) for link, words in re.findall(r"<a class='button' href='([^']*)'>([^<]*)</a>", body))['Older']
        body = self.page(me.request(older.split('#')[0]), 200, 'Degolburg Square')
        self.assertEqual([f'c{n:02}' for n in reversed(range(5))], re.findall(r'\bc\d\d\b', ''.join(re.findall(r"<ul class='rz-comments rz-posts'.*?<div class='rz-talkfoot'>", body, re.S))))
        self.assertEqual('In the Square', sight(body)[0])
        self.assertNotIn('Something Special!', body)

    # The titles -----------------------------------------------------------------------------------------------------

    def test_a_page_s_title_is_its_name_in_the_village(self):
        me = self.player('TitleReader', dragonkills=1, dragonpoints='a:1:{i:0;s:2:"ff";}')
        found = tiles(self.village(me))
        for address in ('weapons.php', 'armor.php', 'mercenarycamp.php', 'gypsy.php', 'lodge.php'):
            self.show(me, address, found[address][2])

    # Other frames ---------------------------------------------------------------------------------------------------

    @contextmanager
    def template(self, source):
        """The game with this text for its template, on a server and a tree of its own, as older_template() has it."""
        with tempfile.TemporaryDirectory(prefix='resurrection-village-template-') as work:
            os.chmod(work, 0o755)
            tree = Path(work) / 'tree'
            tree.mkdir()
            for entry in self.tree.iterdir():
                if entry.name != 'templates':
                    (tree / entry.name).symlink_to(entry.readlink())
            (tree / 'templates').mkdir()
            (tree / 'templates' / 'resurrection.htm').write_text(source)
            arguments = [self.php, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' + str(self.error_log), '-d', 'error_reporting=-1',
                         '-d', 'session.save_path=' + str(self.sessions), *self.mail.args()]
            server, port = start_php_server(arguments, tree, tree, {k: v for k, v in os.environ.items() if k != 'LOGD_DBCONNECT'}, Path(work) / 'server.out')
            kept, self.port = self.port, port
            try:
                yield
            finally:
                self.port = kept
                server.terminate()
                server.wait(timeout=10)

    def whole(self, login):
        """A whole village, its map in the card, whatever frame is round it."""
        me = self.player(login)
        body = self.show(me, 'village.php', 'Degolburg Square')
        self.assertEqual(('forest.php', 'F', 'The Forest', '10 forest fights left today'), gate(body))
        self.assertEqual([link for link in PLACES if link not in (TRAVEL, HEALER)], list(tiles(body)))
        self.assertEqual(list(QUIET), [link for link, _, _ in also(body)])
        self.assertEqual(VILLAGES['main'], self.words(body))
        self.assertIn('Villagers Talking Nearby', body)
        self.assertLess(body.index('class="rz-card rz-content"'), body.index('<nav class="rz-map"'))
        self.assertNotIn('id="rz-nav"', body)
        return body

    def test_a_template_from_before_the_parts_the_map_uses(self):
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            self.whole('FrameParts')

    def test_a_template_from_before_the_player_s_frame(self):
        """One from before maintenance task 47 has no strip, no way out and none of the frame's later tags."""
        source = (ROOT / 'templates/resurrection.htm').read_text()
        older = re.sub(r'(?m)^<!--!(?:next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster|strip|wayout)[a-z]*-->.*\n', '', source)
        for tag in ('{strip}', '{mainclass}', '{mainid}', '{wayout}', '{pagescene}', '{pagemenu}', '{storyid}'):
            self.assertIn(tag, older)
            older = older.replace(tag, ' id="rz-content"' if tag == '{mainid}' else '')
        with self.template(older):
            body = self.whole('FrameOlder')
            self.assertNotIn('rz-main-player', body)
            self.assertEqual(['#rz-map', 'feed.php', '#rz-character', '#rz-more'], re.findall(r'<a class="rz-tab" href="([^"]*)"', body))

    def test_the_safe_frame(self):
        with self.template('<!--!header--><html><!--!footer--></html>'):
            self.assertIn('rz-safe-frame', self.whole('FrameSafe'))
        self.assertIn('refused', self.error_log.read_text())
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
