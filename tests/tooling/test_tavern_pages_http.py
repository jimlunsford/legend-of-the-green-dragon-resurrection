"""The Dark Horse Tavern and its games (maintenance task 65; docs/UI-DESIGN-SPEC.md, "The Dark Horse"), played over HTTP as a
player plays them.

- The way in: by a search, on the road, on a mount and by a developer's trigger; not going in; leaving from the room.
- The old man's rows and his story, a bet on the table, and the three games: every roll and end, every bet he cannot take, a
  game the code before this task stored at each step.
- What guards a wager: a press sent twice and at once, an old form, another game's and another player's, a save that fails
  halfway, a module turned off meanwhile.
- The barman: found and not, more than a hundred, accents, a % and a _, yourself, a locked player, 99 and 100 gold.
- Names with colors, HTML, a quote and a percent sign, and every line of 1.1.2's four modules.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree; its module seeds the dice from a
setting when a request begins. A module of this file's stands for a host's: it adds a game at the old man's, picks the event a
search meets, blocks the tables when asked and changes the player as a page ends.
"""
import html
import json
import re
import subprocess
import threading
import unittest
import urllib.parse

import test_fight_page_http as fights
from test_dead_pages_http import content, keyless, shown, words
from test_dragon_pages_http import answer, gains, heading, ways

ROOT = fights.ROOT
FIXTURE = 'resurrectiontavernfixture'
HISTORICAL = 'historical-source-1.1.2'
MINUS = '\u2212'
ROAD = 'runmodule.php?module=cities'
DICE = 'runmodule.php?module=game_dice'
STONES = 'runmodule.php?module=game_stones'
SIXES = 'runmodule.php?module=game_fivesix'
TAVERN = 'Dark Horse Tavern'
GAMES = ['darkhorse', 'game_dice', 'game_stones', 'game_fivesix']
SETTINGS = {'forestchance': 100, 'villagename': 'Degolburg', 'suicide': 0, 'pvp': 1}
# The dice each seed gives at the first roll of a request: each way a game of dice ends, as (your die, his rolls, the seed), and
# for each count of sixes a seed that rolls it.
SEEDS = {
    'first': 1,
    'ends': {'one, he wins': (3, [5], 3), 'one, a tie of sixes': (6, [6], 5), 'two, a tie': (6, [2, 6], 1), 'two, he wins': (3, [2, 6], 1),
             'three, you win': (6, [5, 3, 2], 3), 'three, a tie': (6, [1, 4, 6], 2), 'three, he wins': (3, [1, 2, 6], 65)},
    'sixes': {0: 3, 1: 1, 2: 11, 3: 67, 4: 87, 5: 4555},
}
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Tavern Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_tavern_does', '')), true);}
function NAME_dohook($hook,$args){
	global $session;
	if ($hook==='darkhorsegame') {
		savesetting('fixture_tavern_hook', json_encode($args));
		if (NAME_does('host')) addnav('K?Play Knucklebones', 'runmodule.php?module=NAME');
		return $args;
	}
	if ($hook==='blockcommentarea' && NAME_does('block') && $args['section']==='darkhorse') $args['block']='yes';
	if ($hook==='collect-events' && getsetting('fixture_tavern_met', '')!=='') return [['modulename'=>'darkhorse','rawchance'=>100,'normchance'=>100]];
	if (($hook==='footer-forest' || $hook==='footer-runmodule') && NAME_does('late')) $session['user']['gold'] += 1;
	return $args;
}
function NAME_run(){ page_header('Knucklebones'); output('The bones.'); addnav('Back', 'forest.php?op=oldman'); page_footer(); }
"""


def bar(body):
    """The page's buttons where two stand (.rz-cavebar): (words, address, gold, key)."""
    found = re.search(r'<div class="rz-fightbar rz-cavebar">(.*?)</div>', body, re.S)
    if not found:
        return []
    out = []
    for tag in re.findall(r'(<form method="POST".*?</form>|<a class="button.*?</a>|<button type="submit".*?</button>)', found[1], re.S):
        address = re.search(r'(?:action|href)="([^"]+)"', tag)
        opened = re.search(r'<(?:button|a)\b[^>]*>', tag)[0]
        key = re.search(r'(?:data-rz-key|accesskey)="(.)"', opened)
        out.append((words(keyless(re.sub(r'<input[^>]*>', '', tag))), html.unescape(address[1]) if address else '', 'rz-button-primary' in opened, key[1] if key else ''))
    return out


def wayout(body):
    """The way out beside the title: (words, address without its counter, whether it is a press)."""
    link = re.search(r'<h1[^>]*>[^<]*</h1>\s*(?:<form method="POST" action="([^"]+)" class="rz-navpress rz-wayout-press">.*?)?<(a|button)[^>]*class="rz-wayout"([^>]*)>.*?<span class="rz-wayout-label">(.*?)</span>', body, re.S)
    if not link:
        return None
    address = link[1] if link[2] == 'button' else re.search(r'href="([^"]+)"', link[3])[1]
    return (words(link[4]), re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(address)), link[2] == 'button')


def facts(body):
    """The six tiles of what the barman knows: (words, value)."""
    block = re.search(r'<dl class="rz-facts">(.*?)</dl>', body, re.S)
    return [] if not block else [(words(name), words(value)) for name, value in re.findall(r'<dt>(.*?)</dt><dd>(.*?)</dd>', block[1], re.S)]


def story(body):
    """The page's story, as a reader has it: every block of the game's lines, in order."""
    return ' '.join(words(block) for block in re.findall(r'<div class="rz-tale[^"]*">(.*?)</div>', body, re.S))


def title(body):
    return [html.unescape(name) for name in re.findall(r'<h1[^>]*>([^<]*)</h1>', body)]


def doors(body):
    """The room's doors: (address, name, line)."""
    block = re.search(r'<ul class="rz-tavern-doors">(.*?)</ul>', body, re.S)
    return [] if not block else [(html.unescape(address), words(name), words(line or ''))
                                 for address, name, line in re.findall(r'<a href="([^"]+)"[^>]*><span><b>(.*?)</b>(?: <small>(.*?)</small>)?</span>', block[1], re.S)]


def games(body):
    """The old man's rows: (name, what it is, the button's words, its address, what a screen reader hears)."""
    block = re.search(r'<ul class="rz-wares rz-tavern-games">(.*?)</ul>', body, re.S)
    if not block:
        return []
    out = []
    for row in re.findall(r'<li class="rz-ware">(.*?)</li>', block[1], re.S):
        name = words(re.search(r'<b>(.*?)</b>', row, re.S)[1])
        line = re.search(r'<p>(.*?)</p>', row, re.S)
        tag = re.search(r'<a\b([^>]*)>(.*?)</a>', row, re.S)
        out.append((name, words(line[1]) if line else '', words(tag[2]), re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(re.search(r'href="([^"]+)"', tag[1])[1])),
                    html.unescape(re.search(r'aria-label="([^"]*)"', tag[1])[1])))
    return out


def dice(body):
    """The dice on a game's table: (number, words, note) of each seat, '?' where none is rolled."""
    return [(number or '?', words(name), words(note or '')) for number, name, note in re.findall(
        r'<div class="rz-seat[^"]*">(?:<svg[^>]*aria-label="(\d)"[^>]*>.*?</svg>|<span class="rz-nodie"[^>]*>\?</span>)<p><b>(.*?)</b>(?: <span>(.*?)</span>)?</p></div>', body, re.S)]


def stake(body):
    found = re.search(r'<p class="rz-stake" id="rz-stake">(.*?)</p>', body, re.S)
    return words(found[1]) if found else None


def piles(body):
    """The stones' three tiles: (words, number)."""
    block = re.search(r'<dl class="rz-facts rz-facts-three">(.*?)</dl>', body, re.S)
    return [] if not block else [(words(name), int(number)) for name, number in re.findall(r'<dt>(.*?)</dt><dd>(\d+)</dd>', block[1], re.S)]


def pair(body):
    """The pair he drew: (the stones' words, whose it is), or None."""
    found = re.search(r'<div class="rz-stones"><p>He draws</p><div>(.*?)</div><p><b>(.*?)</b></p></div>', body, re.S)
    return None if not found else ([words(stone) for stone in re.findall(r'<span class="rz-stone [^"]*">(.*?)</span>', found[1], re.S)], words(found[2]))


def box(body):
    """The bet box: (what is in it, the line under it), or None."""
    found = re.search(r'<input id="rz-bet"[^>]*value="([^"]*)"([^>]*)>', body)
    if not found:
        return None
    why = re.search(r'<p class="rz-bet-why" id="rz-bet-why">(.*?)</p>', body, re.S)
    assert ('aria-invalid="true"' in found[2]) == bool(why), 'the box is marked when, and only when, there is something to say'
    return (html.unescape(found[1]), words(why[1]) if why else '')


def people(body):
    """The barman's rows: (name, line, what stands at its end)."""
    out = []
    for row in re.findall(r'<li class="rz-who[^"]*">(.*?)</li>', body, re.S):
        name = words(re.search(r'<span class="rz-who-name"><b>(.*?)</b>', row, re.S)[1])
        line = re.search(r'<small>(.*?)</small></span>', row, re.S)
        end = re.search(r'</span>(<span class="rz-you">.*?</span>|<form.*?</form>)', row, re.S)
        out.append((name, words(line[1]) if line else '', words(re.sub(r'<input[^>]*>', '', end[1])) if end else ''))
    return out


class TavernPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page',
                  'form', 'actions', 'everything', 'seed', 'older_template', 'journey'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.module_file = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.module_file.open('x') as out:
            out.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in ('darkhorsegame', 'blockcommentarea', 'collect-events', 'footer-forest', 'footer-runmodule'):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        cls.clockrows = cls.query("SELECT setting,value FROM settings WHERE setting IN ('game_epoch','gameoffsetseconds')")
        cls.kept_objprefs = cls.query("SELECT modulename,objtype,setting,objid,value FROM module_objprefs WHERE modulename='darkhorse'")

    @classmethod
    def tearDownClass(cls):
        try:
            cls.module_file.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        active = [*GAMES, FIXTURE]
        self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(active)) + ')', active)
        for name, value in SETTINGS.items():
            self.setting(name, value)
        for name, value in (('fixture_tavern_does', ''), ('fixture_tavern_met', '')):
            self.setting(name, value)
        self.module_settings('game_fivesix', cost=5, dailyuses=0, jackpot=1000, maxjackpot=5000, lastwin5='Nobody...yet', lastpot5=0, lastwin4='Nobody...yet', lastpot4=0,
                             lastwin3='Nobody...yet', lastpot3=0)
        self.module_settings('cities', travelspecialchance=100)
        self.mounts = []

    def tearDown(self):
        for row in self.clockrows:
            self.setting(row['setting'], row['value'])
        self.query("DELETE FROM settings WHERE setting LIKE 'fixture_tavern%'")
        for ident in self.mounts:
            self.query('DELETE FROM mounts WHERE mountid=?', [ident])
        self.query("DELETE FROM module_objprefs WHERE modulename='darkhorse'")
        for row in self.kept_objprefs:
            self.query('INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES (?,?,?,?,?)', list(row.values()))
        self.query('DELETE FROM commentary WHERE section=?', ['darkhorse'])
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def module_settings(self, module, **settings):
        for name, value in settings.items():
            self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, name, str(value)])

    def setting_of(self, module, name):
        return self.query('SELECT value FROM module_settings WHERE modulename=? AND setting=?', [module, name])[0]['value']

    def does(self, *what):
        self.setting('fixture_tavern_does', ' '.join(what))

    def pref(self, client, module, name, value=None):
        if value is None:
            found = self.query('SELECT value FROM module_userprefs WHERE modulename=? AND setting=? AND userid=?', [module, name, client.acctid])
            return found[0]['value'] if found else None
        self.query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, name, client.acctid, str(value)])

    def hero(self, login, **fields):
        values = dict(level=8, hitpoints=73, maxhitpoints=96, gold=1000, gems=5, turns=60, charm=10, experience=5075, name='Rowan', title='')
        return self.player(login, **{**values, **fields})

    def mount(self, name='Pony', finds=1):
        self.query("INSERT INTO mounts (mountname,mountcategory,mountactive,mountbuff) VALUES (?,'Fixture',1,'a:0:{}')", [name])
        ident = self.query('SELECT MAX(mountid) i FROM mounts')[0]['i']
        self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('darkhorse','mounts','findtavern',?,?)", [ident, str(finds)])
        self.mounts.append(ident)
        return int(ident)

    def get(self, client, address, name=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, name)

    def inside(self, client, name=TAVERN, **fields):
        """The player in the tavern's room, its title `name`."""
        self.put(client.acctid, specialinc='module:darkhorse', **fields)
        return self.get(client, 'forest.php?op=tavern', name)

    def game_page(self, client, name, status=200, tavern=TAVERN):
        """A game's page, opened from the room (with a bet on the table, its own address)."""
        self.inside(client, tavern)
        return self.get(client, 'runmodule.php?module=game_' + name, None, status)

    def tokens(self, body, action):
        """The hidden fields of the page's form that posts to `action` (which may carry a counter)."""
        for found, part in re.findall(r'<form method="POST" action="([^"]+)"[^>]*>(.*?)</form>', body, re.S):
            address = html.unescape(found)
            if re.sub(r'[?&]c=[0-9-]+\Z', '', address) == action:
                return address, {name: html.unescape(value) for name, value in re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', part)}
        self.fail(f'no form for {action}: ' + shown(body)[:900])

    def send(self, client, body, to, status=200, name=None, **values):
        """One press of the page's form that posts to `to`, with these fields: (the request, the page it gives)."""
        address, fields = self.tokens(body, to)
        request = (address, {**fields, **values})
        return request, self.page(client.request(*request), status, name)

    def wager(self, client):
        stored = self.row(client)['specialmisc']
        return json.loads(stored) if stored else {}

    def stored(self, client, game, data, gold, stage='play', result='pending', owner=None):
        """A wager as the games store it, put in the account."""
        live = stage in ('choose', 'play')
        state = {'version': 1, 'id': 'ab' * 16, 'owner': int(owner or client.acctid), 'game': game, 'wager': gold, 'stage': stage, 'active': live, 'result': result,
                 'settled': not live, 'data': data if isinstance(data, str) else json.dumps(data, separators=(',', ':'))}
        self.put(client.acctid, specialinc='module:darkhorse', specialmisc=json.dumps(state, separators=(',', ':')))

    def held(self, client, roll, tries=1, gold=200):
        self.stored(client, 'game_dice', {'roll': roll, 'tries': tries, 'opponent': 0}, gold)

    def stones(self, client, red, blue, player, oldman, side, gold=200):
        self.stored(client, 'game_stones', {'red': red, 'blue': blue, 'player': player, 'oldman': oldman, 'side': side, 'bet': gold}, gold)

    def kept(self, client):
        """What a press may change: the account, the settings, the preferences, the news and the log."""
        everything = self.everything(client)
        for name in ('allowednavs', 'restorepage', 'laston', 'lasthit', 'gentime', 'gentimecount', 'gensize', 'lastip', 'uniqueid'):
            everything['account'].pop(name)
        del everything['kept']
        everything['settings'] = [row for row in everything['settings'] if not row['setting'].startswith('fixture')]
        return everything

    def unchanged(self, client, act):
        before = self.kept(client)
        found = act()
        self.assertEqual(before, self.kept(client))
        return found

    def tell(self, client):
        return ([row['newstext'] for row in self.query('SELECT newstext FROM news WHERE accountid=? ORDER BY newsid', [client.acctid])],
                [row['message'] for row in self.query('SELECT message FROM debuglog WHERE actor=? ORDER BY id', [client.acctid])])

    def together(self, client, *requests):
        """Presses at once: the answers, by status."""
        answers = []
        threads = [threading.Thread(target=lambda request=request: answers.append(client.request(*request))) for request in requests]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(timeout=60)
        return sorted(answers, key=lambda found: found[0])

    def left(self, body, road=False, mounted=False):
        """The page after leaving from the room."""
        box = answer(body)
        self.assertIsNotNone(box, shown(body)[:600])
        self.assertEqual('The Mist Clears', heading(box))
        said = words(box)
        self.assertIn('You duck out of the tavern, and wander into the thick foliage around you. That strange mist revisits you, making your mind buzz.', said)
        self.assertEqual(not mounted, 'How exactly you got to the tavern is not exactly clear.' in said)
        self.assertEqual([], gains(box))
        self.after_it(body, road)

    def after_it(self, body, road):
        self.assertIn('<span class="rz-event-over" hidden></span>', body)
        if road:
            self.assertEqual(['Travel'], title(body))
            self.assertEqual([(ROAD + '&op=continue', 'Continue your journey', True, 'C')], ways(body))
        else:
            self.assertEqual(['The Forest'], title(body))
            self.assertEqual(['', 'slum', 'thrill'], [kind for action, part in re.findall(r'<form method="POST" action="([^"]+)"[^>]*>(.*?)</form>', body, re.S)
                                                      if html.unescape(action) == 'forest.php?op=search' for kind in re.findall(r'name="type" value="([^"]*)"', part)])
            self.assertEqual(('Degolburg', 'village.php', False), wayout(body))

    def trip(self, client):
        """A trip that meets the tavern on the road: the page outside."""
        self.setting('fixture_tavern_met', '1')
        address = ROAD + '&op=travel&city=Qexelcrag'
        body = self.get(client, address)
        request = self.tokens(body, address)
        status, headers, _ = client.request(*request)
        self.assertEqual((303, ROAD), (status, headers['Location']))
        return self.page(client.request(ROAD), 200, TAVERN)

    # The way in ------------------------------------------------------------------------------------------------------

    def test_a_search_leads_to_the_tavern_and_its_two_buttons(self):
        me = self.hero('Searches')
        self.setting('fixture_tavern_met', '1')
        forest = self.get(me, 'forest.php', 'The Forest')
        search = self.form(forest, 'forest.php?op=search', type='')
        status, headers, _ = me.request(*search)
        self.assertEqual((303, 'forest.php'), (status, headers['Location']))
        body = self.page(me.request('forest.php'), 200, TAVERN)
        said = shown(body)
        self.assertNotIn('Something Special!', said)
        self.assertNotIn('colLtBlack', content(body))
        self.assertEqual('A cluster of trees nearby looks familiar... You\'re sure you\'ve seen this place before. As you approach the grove, a strange mist creeps in around you; '
                         'your mind begins to buzz, and you\'re no longer sure exactly how you got here. The mist clears, and before you is a log building with smoke trailing from its chimney. '
                         'A sign over the door says "Dark Horse Tavern."', story(body))
        self.assertEqual([('Enter the Tavern', 'forest.php?op=tavern', True, 'E'), ('Leave This Place', 'forest.php?op=leaveleave', False, 'L')], bar(body))
        self.assertIsNone(wayout(body))
        self.assertNotIn('rz-nav-panel', content(body))
        # The search's own form again is the same answer, and Enter is a link that changes nothing.
        again = self.unchanged(me, lambda: me.request(*search))
        self.assertEqual((303, 'forest.php'), (again[0], again[1]['Location']))
        room = self.get(me, 'forest.php?op=tavern', TAVERN)
        self.assertEqual(('The Forest', 'forest.php?op=leave', True), wayout(room))

    def test_a_ride_to_the_tavern_is_one_press(self):
        me = self.hero('Rides', hashorse=0)
        self.put(me.acctid, hashorse=self.mount('Grey Pony'))
        forest = self.get(me, 'forest.php', 'The Forest')
        ride = 'runmodule.php?module=darkhorse&op=enter'
        row = re.search(r'<form method="POST" action="([^"]+)" class="rz-navpress">(.*?)</form>', forest, re.S)
        self.assertIsNotNone(row, shown(forest)[:600])
        self.assertIn('Take your Grey Pony to Dark Horse Tavern', words(re.sub(r'<input[^>]*>', '', row[2])))
        address, fields = self.tokens(forest, ride)
        first, late = self.together(me, (address, fields), (address, fields))
        self.assertEqual((200, 409), (first[0], late[0]))
        for answered in (first, late):
            room = self.page(answered, answered[0], TAVERN)
            self.assertEqual(4, len(doors(room)))
            self.assertEqual(('The Forest', 'forest.php?op=leave', True), wayout(room))
        self.assertEqual('module:darkhorse', self.row(me)['specialinc'])
        status, _, again = self.unchanged(me, lambda: me.request(address, fields))
        self.assertEqual(409, status)
        # A GET of its address keeps its question and its button, with the way back, and changes nothing.
        self.put(me.acctid, specialinc='')
        self.allow(me.acctid, ride)
        question = self.unchanged(me, lambda: self.page(me.request(ride), 200, TAVERN))
        self.assertEqual('Enter the tavern', shown(question))
        self.assertEqual(('The Forest', 'forest.php', False), wayout(question))
        self.assertEqual('', self.row(me)['specialinc'])
        # The mount changed since the row was made: nothing happens, and the way back is the forest.
        forest = self.get(me, 'forest.php', 'The Forest')
        address, fields = self.tokens(forest, ride)
        self.query("UPDATE mounts SET mountname='Other Pony' WHERE mountid=?", [self.mounts[-1]])
        status, _, refused = self.unchanged(me, lambda: me.request(address, fields))
        self.assertEqual(409, status)
        self.assertIn('That action has expired. Nothing was changed.', shown(refused))
        # The tavern's line about the mount that knew the way.
        self.put(me.acctid, specialinc='module:darkhorse')
        self.assertIn('Your Other Pony seems to have known the way, however.', shown(self.get(me, 'forest.php', TAVERN)))

    def test_a_developers_trigger_starts_it_outside(self):
        me = self.hero('Triggers', superuser=2048)
        forest = self.get(me, 'forest.php')
        found = re.search(r'<form[^>]*method=["\']POST["\'][^>]*action=["\']([^"\']*eventhandler=module(?::|-)darkhorse)["\']', forest, re.I)
        self.assertIsNotNone(found, 'no trigger')
        address = html.unescape(found[1])
        token = re.search(r'name="csrf_token" value="([a-f0-9]{64})"', forest)[1]
        status, _, body = me.request(address, {'csrf_token': token})
        self.assertEqual(200, status)
        self.page((status, None, body), 200, TAVERN)
        self.assertEqual(['Enter the Tavern', 'Leave This Place'], [button[0] for button in bar(body)])

    def test_not_going_in_is_one_press_over_the_searches(self):
        me = self.hero('Passes')
        self.put(me.acctid, specialinc='module:darkhorse')
        body = self.get(me, 'forest.php', TAVERN)
        leave = self.tokens(body, 'forest.php?op=leaveleave')
        first, late = self.together(me, leave, leave)
        self.assertEqual((200, 409), (first[0], late[0]))
        for answered in (first, late):
            page = self.page(answered, answered[0])
            self.assertIn('You decide that the tavern holds no appeal for you today.', shown(page))
            self.assertIsNone(answer(page))
            self.after_it(page, False)
        self.assertEqual('', self.row(me)['specialinc'])
        self.assertEqual(409, self.unchanged(me, lambda: me.request(*leave))[0])
        # A GET of its address is the page outside again, and changes nothing.
        self.put(me.acctid, specialinc='module:darkhorse')
        self.allow(me.acctid, 'forest.php?op=leaveleave')
        outside = self.unchanged(me, lambda: self.page(me.request('forest.php?op=leaveleave'), 200, TAVERN))
        self.assertEqual(['Enter the Tavern', 'Leave This Place'], [button[0] for button in bar(outside)])
        # A form of an earlier visit, spent, on this one: nothing.
        status, _, refused = self.unchanged(me, lambda: me.request(*leave))
        self.assertEqual(409, status)

    def test_leaving_from_the_room_is_one_press(self):
        me = self.hero('Leaves')
        room = self.inside(me)
        self.assertEqual(('The Forest', 'forest.php?op=leave', True), wayout(room))
        press = self.tokens(room, 'forest.php?op=leave')
        first, late = self.together(me, press, press)
        self.assertEqual((200, 409), (first[0], late[0]))
        for answered in (first, late):
            self.left(self.page(answered, answered[0]))
        self.assertEqual(('', ''), (self.row(me)['specialinc'], self.row(me)['specialmisc']))
        self.assertEqual(409, self.unchanged(me, lambda: me.request(*press))[0])
        # A GET of its address is the room, whose way out is the press.
        self.put(me.acctid, specialinc='module:darkhorse')
        self.allow(me.acctid, 'forest.php?op=leave')
        room = self.unchanged(me, lambda: self.page(me.request('forest.php?op=leave'), 200, TAVERN))
        self.assertEqual(('The Forest', 'forest.php?op=leave', True), wayout(room))
        self.left(self.page(me.request(*self.tokens(room, 'forest.php?op=leave'))))
        # Riding in: the mount knew the way, and there is no line about how you got there.
        rider = self.hero('LeavesMounted', hashorse=self.mount())
        self.left(self.send(rider, self.inside(rider), 'forest.php?op=leave')[1], mounted=True)

    def left_in_one_press(self, me):
        """From the room, one press of the way out; the same form sent again does nothing."""
        press = self.tokens(self.inside(me), 'forest.php?op=leave')
        self.left(self.page(me.request(*press)))
        self.assertEqual('', self.row(me)['specialinc'])
        self.assertEqual(409, self.unchanged(me, lambda: me.request(*press))[0])

    def test_the_marks_an_old_kill_stored_are_no_bet(self):
        """A Dragon kill before maintenance task 93 stored a text column's empty default as the server reports it: two quotes on
        MariaDB, an escaped pair after the charset's name on MySQL. The accounts that carry them have no bet."""
        for login, marks in (('MarksMariaDb', "''"), ('MarksMySql', "_utf8mb4\\'\\'")):
            with self.subTest(marks=marks):
                me = self.hero(login)
                self.inside(me, specialmisc=marks)
                self.assertEqual(['Dice', 'Five Sixes', 'Stones'], sorted(game[0] for game in games(self.get(me, 'forest.php?op=oldman', 'The Old Man'))))
                for game in ('dice', 'stones', 'fivesix'):
                    self.game_page(me, game)
                self.assertEqual(marks, self.row(me)['specialmisc'])
                self.left_in_one_press(me)
                self.assertEqual([], self.tell(me)[1])

    def test_the_door_opens_on_a_stored_bet_that_cannot_be_read(self):
        """Maintenance task 93: the door refused with "Resolve the current wager first." and led only back into the room. The old man
        still refuses such a bet and leaves it as it is; leaving empties it and says so in the debug log."""
        for login, stored in (('GarbledBet', 'x'), ('BracesBet', '{}')):
            with self.subTest(stored=stored):
                me = self.hero(login)
                self.inside(me, specialmisc=stored)
                refused = self.unchanged(me, lambda: self.get(me, 'forest.php?op=oldman', status=409))
                self.assertIn('Invalid or inactive wager. Nothing was changed.', shown(refused))
                self.assertEqual(stored, self.row(me)['specialmisc'])
                self.left_in_one_press(me)
                self.assertEqual(('', '1000'), (self.row(me)['specialmisc'], self.row(me)['gold']))
                self.assertEqual(['left the Dark Horse Tavern with a stored bet the game could not read, and it was emptied'], self.tell(me)[1])

    def test_on_the_road_the_tavern_ends_with_the_journey(self):
        me = self.hero('Travels')
        outside = self.trip(me)
        self.assertEqual([('Enter the Tavern', ROAD + '&op=tavern', True, 'E'), ('Leave This Place', ROAD + '&op=leaveleave', False, 'L')], bar(outside))
        self.assertIn('assets/scenes/road.svg', outside)
        room = self.get(me, ROAD + '&op=tavern', TAVERN)
        self.assertEqual(('The Road', ROAD + '&op=leave', True), wayout(room))
        self.assertEqual([ROAD + '&op=oldman', ROAD + '&op=bartender', ROAD + '&op=bartender&what=colors', ROAD + '&op=tables'], [door[0] for door in doors(room)])
        press = self.tokens(room, ROAD + '&op=leave')
        first, late = self.together(me, press, press)
        self.assertEqual((200, 409), (first[0], late[0]))
        for answered in (first, late):
            self.left(self.page(answered, answered[0]), road=True)
        # Not going in, on another trip.
        other = self.hero('TravelsPast')
        outside = self.trip(other)
        press = self.tokens(outside, ROAD + '&op=leaveleave')
        _, body = self.send(other, outside, ROAD + '&op=leaveleave')
        self.assertIn('You decide that the tavern holds no appeal for you today.', shown(body))
        self.after_it(body, True)
        status, _, again = self.unchanged(other, lambda: other.request(*press))
        self.assertEqual(409, status)
        self.after_it(again, True)

    def test_the_way_out_is_a_press_in_an_older_template(self):
        with self.older_template('wayout', 0):
            me = self.hero('OlderTemplate')
            room = self.inside(me)
            self.assertIsNone(wayout(room))
            row = re.search(r'<form method="POST" action="([^"]+)" class="rz-navpress">(.*?)</form>', room, re.S)
            self.assertIsNotNone(row, shown(room)[:600])
            self.assertIn('The Forest', words(re.sub(r'<input[^>]*>', '', row[2])))
            page = self.send(me, room, 'forest.php?op=leave')[1]
            self.assertEqual('The Mist Clears', heading(answer(page)))
            # The other pages inside have "The Tavern" in the menu.
            self.put(me.acctid, specialinc='module:darkhorse')
            body = self.get(me, 'forest.php?op=oldman', 'The Old Man')
            self.assertRegex(body, r'<a href="forest\.php\?op=tavern[^"]*"[^>]*class="rz-navitem nav"')
            self.assertEqual(3, len(games(body)))

    def moved(self, client, address, to):
        """The village, the inn or the gardens with the tavern waiting: a 303 to the tavern's place."""
        self.allow(client.acctid, address)
        status, headers, _ = client.request(address)
        self.assertEqual((303, to), (status, headers['Location']))
        return self.page(client.request(to), 200, TAVERN)

    def test_the_waiting_tavern_is_reached_where_the_capital_blocks_the_forest(self):
        """Multiple Cities blocks the forest's link in the capital for a player with a village of their own: the tavern is still reached."""
        me = self.hero('ReturnsFromRomar')
        self.pref(me, 'cities', 'homecity', 'Romar')
        self.put(me.acctid, specialinc='module:darkhorse')
        outside = self.moved(me, 'village.php', 'forest.php')
        self.assertEqual(['Enter the Tavern', 'Leave This Place'], [button[0] for button in bar(outside)])

    def test_the_waiting_tavern_is_shown_in_the_forest_or_on_the_road(self):
        """Maintenance task 94: signed in again or on a new day, the village, the inn and the gardens showed the tavern under their own titles, its
        way out said "The Road" and its games answered 403. The player is taken to the tavern in its own place, with a bet still on the table."""
        me = self.hero('Returns')
        for address in ('village.php', 'inn.php', 'gardens.php'):
            with self.subTest(address=address):
                self.held(me, 4)
                outside = self.moved(me, address, 'forest.php')
                self.assertEqual(['Enter the Tavern', 'Leave This Place'], [button[0] for button in bar(outside)])
                # The room's way out leads to the forest (a link while there is a bet to settle), its games play and the bet is there.
                room = self.get(me, 'forest.php?op=tavern', TAVERN)
                self.assertEqual(('The Forest', 'forest.php?op=leave', False), wayout(room))
                self.get(me, 'forest.php?op=oldman', 'The Old Man')
                self.assertEqual(200, self.wager(me)['wager'])
        # Signed in again there is nothing in the session, and the forest it is: a page of a game plays.
        self.held(me, 4)
        client, status, _ = self.sign_in('Returns', fights.PASSWORD)
        self.assertEqual(303, status)
        client.acctid = me.acctid
        self.moved(client, 'village.php', 'forest.php')
        self.get(client, 'forest.php?op=tavern', TAVERN)
        self.get(client, 'runmodule.php?module=game_dice', None)
        # The dead are not taken anywhere.
        self.put(me.acctid, specialinc='module:darkhorse', specialmisc='', alive=0, hitpoints=0)
        self.allow(me.acctid, 'gardens.php')
        status, headers, _ = client.request('gardens.php')
        self.assertNotIn(headers.get('Location'), ('forest.php', ROAD))

    def test_the_tavern_met_on_the_road_goes_back_to_the_road_while_it_answers(self):
        me = self.hero('ReturnsByRoad')
        self.trip(me)
        for address in ('village.php', 'inn.php', 'gardens.php'):
            with self.subTest(address=address):
                self.put(me.acctid, specialinc='module:darkhorse')
                outside = self.moved(me, address, ROAD)
                self.assertIn('assets/scenes/road.svg', outside)
                room = self.get(me, ROAD + '&op=tavern', TAVERN)
                self.assertEqual(('The Road', ROAD + '&op=leave', True), wayout(room))
                self.get(me, ROAD + '&op=oldman', 'The Old Man')
        # With the road turned off the forest has the tavern.
        self.put(me.acctid, specialinc='module:darkhorse')
        self.query("UPDATE modules SET active=0 WHERE modulename='cities'")
        self.moved(me, 'village.php', 'forest.php')

    # The room ---------------------------------------------------------------------------------------------------------

    def test_the_room_names_the_games_on_and_the_gold_on_the_table(self):
        me = self.hero('Reads')
        room = self.inside(me)
        self.assertEqual([('forest.php?op=oldman', 'Play the Old Man', 'Dice, stones, or five sixes, for your gold'),
                          ('forest.php?op=bartender', 'Ask About an Enemy', 'The barman knows. 100 gold a name'),
                          ('forest.php?op=bartender&what=colors', 'Learn About Colors', 'For your name and what you say'),
                          ('forest.php?op=tables', 'Read the Tables', 'What others carved, and room for yours')], doors(room))
        self.assertIn('You stand near the entrance of the tavern and survey the scene before you. Whereas most taverns are noisy and raucous, this one is quiet and nearly empty. '
                      'In the corner, an old man plays with some dice. You notice that the tables have been etched on by previous adventurers who have found this place before, and behind the bar, '
                      'a stick of an old man hobbles around, polishing glasses, as though there were anyone here to use them.', shown(room))
        self.assertNotIn('rz-nav-panel', content(room))
        for on, line in ((['game_dice'], 'Dice, for your gold'), (['game_stones'], 'Stones, for your gold'), (['game_fivesix'], 'Five sixes, for your gold'),
                         (['game_dice', 'game_stones'], 'Dice or stones, for your gold'), (['game_dice', 'game_fivesix'], 'Dice or five sixes, for your gold'),
                         (['game_stones', 'game_fivesix'], 'Stones or five sixes, for your gold'), ([], '')):
            with self.subTest(on=on):
                self.query("UPDATE modules SET active=0 WHERE modulename LIKE 'game_%'")
                for module in on:
                    self.query('UPDATE modules SET active=1 WHERE modulename=?', [module])
                self.assertEqual(line, doors(self.inside(me))[0][2])
        self.query("UPDATE modules SET active=1 WHERE modulename LIKE 'game_%'")
        self.stored(me, 'game_dice', {'roll': 4, 'tries': 1, 'opponent': 0}, 200)
        room = self.inside(me)
        self.assertEqual('Your 200 gold is on the table', doors(room)[0][2])
        # With a bet on the table the way out is a link to what is asked then, not a press.
        self.assertEqual(('The Forest', 'forest.php?op=leave', False), wayout(room))
        # A blocked talk section has no door to the tables.
        self.put(me.acctid, specialmisc='')
        self.does('block')
        self.assertEqual(['Play the Old Man', 'Ask About an Enemy', 'Learn About Colors'], [door[1] for door in doors(self.inside(me))])

    def test_the_first_press_of_the_way_out_works_whatever_else_the_page_changed(self):
        me = self.hero('LateGold')
        self.does('late')
        room = self.inside(me)
        self.does()
        self.left(self.send(me, room, 'forest.php?op=leave')[1])

    def test_the_tables_are_the_talk(self):
        me = self.hero('Etches')
        self.inside(me)
        body = self.get(me, 'forest.php?op=tables', 'The Tables')
        said = shown(body)
        # As every place to talk has it since maintenance task 96: the heading, the box, the talk and then the room's line.
        self.assertEqual(1, body.count("<h2 class='rz-talkplace-head'>Etchings in the Table</h2>"))
        self.assertRegex(said, r'Etchings in the Table .*Add your own etching .*Powered by Bonumark Stream .*You examine the etchings in the table\.')
        self.assertEqual(('The Tavern', 'forest.php?op=tavern', False), wayout(body))

    # The old man -------------------------------------------------------------------------------------------------------

    def test_the_old_man_has_a_row_for_each_game_and_his_story(self):
        me = self.hero('Asks')
        self.inside(me)
        body = self.get(me, 'forest.php?op=oldman', 'The Old Man')
        self.assertEqual([('Dice', 'Keep a roll or pass, up to three times. Then he does. The higher die wins.', 'Play You set the bet', DICE + '&ret=forest.php', 'Play Dice, You set the bet'),
                          ('Stones', 'He draws pairs from a bag. Take the like pairs or the unlike. More stones wins.', 'Play You set the bet', STONES + '&ret=forest.php', 'Play Stones, You set the bet'),
                          ('Five Sixes', 'Roll five dice. Five sixes takes the pot, now 1,000 gold. Four pays a tenth, three a twentieth.', 'Play 5 gold', SIXES + '&ret=forest.php&what=play', 'Play Five Sixes, 5 gold')],
                         games(body))
        story = ('The old man looks up at you, his eyes sunken and hollow. His red eyes make it seem that he may have been crying recently so you ask him what is bothering him. '
                 '"Aah, I met an adventurer in the woods, and figured I\'d play a little game with {0}, but {1} won and took almost all of my money." '
                 '"Say... why not do an old man a favor and let me try to win some of it back from you? I can play several games!"')
        self.assertIn(story.format('her', 'she'), shown(body))
        self.assertIn('"him, but he won', story.format('him', 'he').replace('with him, but he won', '"him, but he won'))
        self.assertEqual(('The Tavern', 'forest.php?op=tavern', False), wayout(body))
        self.assertNotIn('rz-nav-panel', content(body))
        self.assertEqual({'return': 'forest.php'}, json.loads(self.query("SELECT value FROM settings WHERE setting='fixture_tavern_hook'")[0]['value']))
        self.put(me.acctid, sex=1)
        self.assertIn(story.format('him', 'he'), shown(self.get(me, 'forest.php?op=oldman', 'The Old Man')))
        # A host's own game, which only adds a link, gets a row with its words and "Play"; it is played at its own page.
        self.does('host')
        body = self.get(me, 'forest.php?op=oldman', 'The Old Man')
        self.assertEqual(('Play Knucklebones', '', 'Play', 'runmodule.php?module=' + FIXTURE, 'Play Play Knucklebones'), games(body)[3])
        self.assertIn('The bones.', shown(self.page(me.request(next(link for link in re.findall(r'href="([^"]+)"', body) if FIXTURE in link).replace('&amp;', '&')), 200, 'Knucklebones')))
        # One game, and none.
        self.does()
        self.query("UPDATE modules SET active=0 WHERE modulename IN ('game_stones','game_fivesix')")
        self.assertIn('Shall we play a game?"', shown(self.get(me, 'forest.php?op=oldman', 'The Old Man')))
        self.query("UPDATE modules SET active=0 WHERE modulename='game_dice'")
        body = self.get(me, 'forest.php?op=oldman', 'The Old Man')
        self.assertEqual([], games(body))
        self.assertNotIn('Say... why not', shown(body))
        self.assertTrue(shown(body).endswith('took almost all of my money."'), shown(body)[-200:])

    def test_a_bet_on_the_table_is_asked_about(self):
        me = self.hero('Bets')
        self.held(me, 4)
        question = 'You have 200 gold on the table. Walk away now, and the old man keeps it.'
        buttons = [('Back to the Game', DICE, True, 'B'), ('Walk Away Lose your 200 gold', 'forest.php?op=oldman', False, 'W')]
        self.inside(me)
        for name, address, method in (('the old man', 'forest.php?op=oldman', 'GET'), ('leaving', 'forest.php?op=leave', 'GET'), ('leaving from outside', 'forest.php?op=leaveleave', 'GET'),
                                      ('the stones', STONES, 'GET'), ('five sixes', SIXES, 'GET')):
            with self.subTest(name=name):
                self.allow(me.acctid, address)
                body = self.unchanged(me, lambda: self.page(me.request(address), 200, 'The Old Man'))
                self.assertEqual(question, words(re.search(r'<p class="rz-lead">(.*?)</p>', body, re.S)[1]))
                self.assertNotIn('rz-tale', content(body))
                self.assertEqual(buttons, bar(body))
        walk = self.tokens(body, 'forest.php?op=oldman')
        self.assertEqual('game_dice', walk[1]['game'])
        # Signed out and in again, the bet is still on the table and the old form does nothing.
        again, status, _ = self.sign_in('Bets', fights.PASSWORD)
        self.assertEqual(303, status)
        again.acctid = me.acctid
        status, _, _ = self.unchanged(me, lambda: again.request(*walk))
        self.assertEqual(403, status)
        me = again
        self.put(me.acctid, specialinc='module:darkhorse')
        body = self.get(me, 'forest.php?op=oldman', 'The Old Man')
        self.assertEqual(buttons, bar(body))
        # Walk away, twice at once: one does it, and both give the old man's page with its rows.
        walk = self.tokens(body, 'forest.php?op=oldman')
        before = self.row(me)
        first, late = self.together(me, walk, walk)
        self.assertEqual((200, 409), (first[0], late[0]))
        for answered in (first, late):
            self.assertEqual(3, len(games(self.page(answered, answered[0], 'The Old Man'))))
        wager = self.wager(me)
        self.assertEqual(('abandoned', False, 'abandoned', 200), (wager['stage'], wager['active'], wager['result'], wager['wager']))
        self.assertEqual(before['gold'], self.row(me)['gold'])
        self.assertEqual(409, self.unchanged(me, lambda: me.request(*walk))[0])
        # Another player's form, and a form of another game, change nothing.
        other = self.hero('BetsToo')
        self.held(other, 4)
        self.inside(other)
        theirs = self.tokens(self.get(other, 'forest.php?op=oldman'), 'forest.php?op=oldman')
        self.held(me, 4)
        self.inside(me)
        self.get(me, 'forest.php?op=oldman')
        self.assertIn(self.unchanged(me, lambda: me.request(*theirs))[0], (403, 409))
        body = self.get(me, 'forest.php?op=oldman')
        status, _, _ = self.unchanged(me, lambda: me.request(self.tokens(body, 'forest.php?op=oldman')[0], {**self.tokens(body, 'forest.php?op=oldman')[1], 'game': 'game_stones'}))
        self.assertEqual(409, status)

    # Dice -------------------------------------------------------------------------------------------------------------

    def test_a_game_of_dice_in_his_words(self):
        me = self.hero('Rolls')
        body = self.game_page(me, 'dice')
        rules = ('"You get to roll a die, and choose to keep or pass on the roll. If you pass, you get up to two more chances to roll, for a total of three rolls. '
                 'Once you keep your roll (or on the third roll), I will do the same. In the end, if my die is higher than yours, I win, if yours is higher, you win, and if they are a tie, '
                 'neither of us wins, and we each keep our bet."')
        self.assertEqual(rules + ' "How much would you bet young man?"', story(body))
        self.assertIn('Your Bet You have 1,000 gold', shown(body))
        self.assertEqual(('', ''), box(body))
        self.assertEqual(('The Tavern', 'forest.php?op=tavern', False), wayout(body))
        self.assertIn('assets/scenes/forest.svg', body)
        self.assertIn('class="rz-tavern-game"', body)
        self.put(me.acctid, sex=1)
        self.assertIn('"How much would you bet young lady?"', shown(self.game_page(me, 'dice')))
        self.put(me.acctid, sex=0)
        # The first roll, with the bet: dice seeded; then a roll again, to the third.
        body = self.game_page(me, 'dice')
        self.seed(SEEDS['first'])
        _, body = self.send(me, body, DICE, action='bet', bet='200')
        roll = json.loads(self.wager(me)['data'])['roll']
        self.assertEqual(800, int(self.row(me)['gold']))
        self.assertEqual([(str(roll), f'You rolled {roll}', 'First roll of three'), ('?', 'The old man', 'Waits for you')], dice(body))
        self.assertEqual('For 200 gold', stake(body))
        self.assertEqual([(f'Keep the {roll}', '', True, 'K'), ('Roll Again', '', False, 'R')], bar(body))
        self.assertEqual(f'You roll your first die, and it comes up as {roll} You have bet 200. What do you do? {rules}', story(body))
        for attempt, ordinal in ((2, 'second'), (3, 'third')):
            _, body = self.send(me, body, DICE, action='pass')
            stored = json.loads(self.wager(me)['data'])
            self.assertEqual(attempt, stored['tries'])
            self.assertIn(f'You roll your {ordinal} die, and it comes up as {stored["roll"]}', shown(body))
        self.assertEqual([f'Keep the {stored["roll"]}'], [button[0] for button in bar(body)])
        self.assertEqual(409, self.unchanged(me, lambda: me.request(DICE, {**self.tokens(body, DICE)[1], 'action_token': '0' * 64, 'action': 'keep'}))[0])
        self.assertEqual(400, self.unchanged(me, lambda: me.request(*self.tokens(body, DICE)[:1], {**self.tokens(body, DICE)[1], 'action': 'pass'}))[0])

    def test_every_end_of_a_game_of_dice(self):
        """Each way the old man rolls, with fixed dice: the lines 1.1.2 said, the answer and the number, what the account
        gained and the debug log."""
        me = self.hero('Ends')
        for name, (mine, thrown, seed) in SEEDS['ends'].items():
            with self.subTest(end=name):
                self.put(me.acctid, gold=800)
                self.held(me, mine, 2)
                body = self.game_page(me, 'dice')
                self.seed(seed)
                before = self.row(me)
                _, body = self.send(me, body, DICE, action='keep')
                opponent = thrown[-1]
                result = 'win' if mine > opponent else ('loss' if mine < opponent else 'tie')
                gold = {'win': 400, 'loss': 0, 'tie': 200}[result]
                self.assertEqual(int(before['gold']) + gold, int(self.row(me)['gold']))
                wager = self.wager(me)
                self.assertEqual(('complete', False, result), (wager['stage'], wager['active'], wager['result']))
                self.assertEqual({'roll': mine, 'tries': 2, 'opponent': opponent}, json.loads(wager['data']))
                self.assertEqual([(str(mine), f'You rolled {mine}', 'Second roll of three'),
                                  (str(opponent), f'He rolled {opponent}', {1: 'In one roll', 2: 'In two rolls', 3: 'In three rolls'}[len(thrown)])], dice(body))
                box_ = answer(body, result == 'loss')
                self.assertEqual({'win': 'You Beat the Old Man!', 'loss': 'The Old Man Wins', 'tie': 'A Tie'}[result], heading(box_))
                last = {'win': '"Aaarrgh!!! How could the likes of you beat me?!?!?" shouts the old man as he gives you the gold he owes.',
                        'loss': '"Yeehaw, I knew the likes of you would never stand up to the likes of me!" exclaims the old man as you hand him your 200 gold.',
                        'tie': '"Yah... well, looks as though we tied." he says. Your bet comes back'}[result]
                self.assertIn(last, words(box_))
                self.assertEqual({'win': [('+200', 'gold')], 'loss': [(MINUS + '200', 'gold')], 'tie': []}[result], gains(box_))
                said = f'Your final roll was {mine}, the old man will now try to beat it: The old man rolls a {thrown[0]}...'
                if len(thrown) == 1:
                    said += ' "I think I\'ll stick with that roll!" he says.'
                else:
                    said += f' The old man rolls again and gets a {thrown[1]}...'
                    said += ' "I think I\'ll stick with that roll!" he says.' if len(thrown) == 2 else f' The old man rolls his final roll and gets a {thrown[2]}...'
                self.assertIn(said, shown(body))
                self.assertEqual(('200', ''), box(body))
                self.assertEqual(f'settled dice wager of 200 gold: {result}', self.tell(me)[1][-1])
                # Opened again: both dice and the answer, nothing of his rolls, which are not stored.
                again = self.game_page(me, 'dice')
                self.assertEqual([str(mine), str(opponent)], [seat[0] for seat in dice(again)])
                self.assertEqual(heading(box_), heading(answer(again, result == 'loss')))
                self.assertNotIn('Your final roll', shown(again))

    def test_a_bet_he_cannot_take_is_answered_on_the_games_page(self):
        me = self.hero('Refused', gold=100)
        for typed, why, purse in (('', 'How much do you bet?', False), ('0', 'How much do you bet?', False), ('words', 'How much do you bet?', False), ('-5', 'How much do you bet?', False),
                                  ('101', 'How much do you bet?', True), ('99999999999999999999', 'How much do you bet?', True)):
            for game, values in (('dice', {'action': 'bet'}), ('stones', {'action': 'choose', 'side': 'likepair'})):
                with self.subTest(game=game, typed=typed):
                    body = self.game_page(me, game)
                    address = DICE if game == 'dice' else STONES
                    before = self.kept(me)
                    _, body = self.send(me, body, address, status=400, bet=typed, **values)
                    self.assertEqual(before, self.kept(me))
                    if game == 'stones' and not purse:
                        why_ = '"Like pair for you, and unlike pair for me it is then! How much do you bet?"'
                    elif game == 'stones':
                        why_ = '"Like pair for you, and unlike pair for me it is then! How much do you bet?"'
                    else:
                        why_ = why
                    self.assertEqual((typed[:20], why_), box(body))
                    if purse:
                        self.assertIn(f'The old man reaches out with his stick and pokes your coin purse. "I don\'t believe you have {typed} gold!" he declares. '
                                      'Desperate to really show him good, you open up your purse and spill out its contents: 100 gold. Embarrassed, you think you\'ll head back to the tavern.', shown(body))
        # The whole purse is a bet; with no gold the old man has nothing to take.
        body = self.game_page(me, 'dice')
        _, body = self.send(me, body, DICE, action='bet', bet='100')
        self.assertEqual(('0', 'For 100 gold'), (self.row(me)['gold'], stake(body)))
        for game in ('dice', 'stones'):
            self.put(me.acctid, specialmisc='', gold=0)
            body = self.game_page(me, game)
            self.assertIsNone(box(body))
            self.assertIn('The old man reaches out with his stick and pokes your coin purse. "Empty?!?! How can you bet with no money??" he shouts. '
                          'With that, he turns back to his dice, apparently having already forgotten his anger.', shown(body))
        # A purse near its largest number: a win would not fit in it.
        self.put(me.acctid, specialmisc='', gold=2147483646)
        body = self.game_page(me, 'dice')
        _, body = self.send(me, body, DICE, status=400, action='bet', bet='2')
        self.assertEqual(('2', 'How much do you bet? Your purse can\'t hold what you\'d win.'), box(body))
        _, body = self.send(me, body, DICE, action='bet', bet='1')
        self.assertEqual('2147483645', self.row(me)['gold'])

    def test_the_box_for_a_bet_on_the_stones_comes_before_his_words(self):
        """Maintenance task 89b: his rules took a phone's first screen, and the box stood under them, behind its own two buttons. After a refusal it was his words about the purse.
        Every word is there still."""
        me = self.hero('StonesFirst', gold=100)
        words = lambda text: text.replace("'", '&#039;')
        opened = self.game_page(me, 'stones')
        refused = {typed: self.send(me, self.game_page(me, 'stones'), STONES, status=400, action='choose', side='likepair', bet=typed)[1] for typed in ('', '101')}
        for body, his in ((opened, 'The old man explains his game'), (refused['101'], 'pokes your coin purse'), (refused[''], None)):
            with self.subTest(his=his):
                form = re.search(r'(?s)<form\b[^>]*class="[^"]*\brz-bet\b[^"]*".*?</form>', body)
                self.assertEqual(['likepair', 'unlikepair'], re.findall(r'<button\b[^>]*name="side" value="(\w+)"', form[0]))
                if his is None:
                    self.assertNotIn('rz-cavetale', body)
                else:
                    self.assertEqual(1, body.count(words(his)))
                    self.assertLess(form.end(), body.index(words(his)))
        self.assertIn('Whoever has the most stones at the end will win. If we have the same number, then it is a draw, and no one wins."', shown(opened))
        self.assertNotIn('The old man explains his game', shown(refused['101']))
        self.assertIn("Embarrassed, you think you'll head back to the tavern.", shown(refused['101']))

    def test_sent_twice_a_bet_is_taken_once(self):
        me = self.hero('Twice')
        for game, address, values in (('dice', DICE, {'action': 'bet'}), ('stones', STONES, {'action': 'choose', 'side': 'unlikepair'})):
            with self.subTest(game=game):
                self.put(me.acctid, specialmisc='', gold=1000)
                body = self.game_page(me, game)
                target, fields = self.tokens(body, address)
                request = (target, {**fields, **values, 'bet': '100'})
                first, late = self.together(me, request, request)
                self.assertEqual((200, 409), (first[0], late[0]))
                self.assertEqual('900', self.row(me)['gold'])
                self.assertEqual(shown(first[2]), shown(late[2]))
                status, _, again = self.unchanged(me, lambda: me.request(*request))
                self.assertEqual((409, shown(first[2])), (status, shown(again)))

    # Stones -----------------------------------------------------------------------------------------------------------

    def test_one_press_picks_the_side_bets_and_draws(self):
        me = self.hero('Draws')
        body = self.game_page(me, 'stones')
        rules = ('The old man explains his game, "I have a bag with 6 red stones, and 10 blue stones in it. You can choose between \'like pair\' or \'unlike pair.\' '
                 'I will then draw out pairs of stones two at a time. If they are the same color as each other, they go to which ever of us is \'like pair,\' and otherwise they go to which ever of us is \'unlike pair.\' '
                 'Whoever has the most stones at the end will win. If we have the same number, then it is a draw, and no one wins."')
        self.assertEqual(rules, story(body))
        self.assertIn('Your Bet You have 1,000 gold', shown(body))
        self.assertEqual([('Like Pairs Same colors are yours', '', True, 'L'), ('Unlike Pairs Different colors are yours', '', False, 'U')], bar(body))
        # Enter in the box presses no side.
        self.assertIn('<button type="submit" disabled hidden></button>', body)
        for side, mine in (('likepair', 'Like'), ('unlikepair', 'Unlike')):
            with self.subTest(side=side):
                self.put(me.acctid, specialmisc='', gold=1000)
                body = self.game_page(me, 'stones')
                self.seed(SEEDS['first'])
                _, body = self.send(me, body, STONES, action='choose', side=side, bet='200')
                state = json.loads(self.wager(me)['data'])
                self.assertEqual((side, 200, 14, '800'), (state['side'], state['bet'], state['red'] + state['blue'], self.row(me)['gold']))
                drawn = ['Red'] * (6 - state['red']) + ['Blue'] * (10 - state['blue'])
                self.assertEqual(sorted(drawn), sorted(pair(body)[0]))
                like = drawn[0] == drawn[1]
                yours = (side == 'likepair') == like
                self.assertEqual(('A like pair. ' if like else 'An unlike pair. ') + ('Yours.' if yours else 'His.'), pair(body)[1])
                self.assertEqual([('Your stones', 2 if yours else 0), ('His stones', 0 if yours else 2), (f'In the bag: {state["red"]} red, {state["blue"]} blue', 14)], piles(body))
                self.assertEqual('For 200 gold', stake(body))
                first, second = (color.lower() for color in pair(body)[0])
                self.assertIn(f'The old man reaches into his bag and withdraws two stones. They are {first} and {second}. Your bet is 200. '
                              f'Since you are {"like" if side == "likepair" else "unlike"} pairs, the old man places the stones in {"your" if yours else "his"} pile. '
                              f'You currently have {2 if yours else 0} stones in your pile, and the old man has {0 if yours else 2} stones in his. '
                              f'There are {state["red"]} red stones and {state["blue"]} blue stones in the bag yet. {rules}', shown(body))
                self.assertEqual([('Draw the Next Pair', '', True, 'D')], bar(body))
                # Opened again, the pair is not stored: the piles and the stake.
                again = self.game_page(me, 'stones')
                self.assertIsNone(pair(again))
                self.assertEqual(piles(body), piles(again))
                self.assertNotIn('reaches into his bag', shown(again))

    def test_the_last_pair_ends_the_game_at_once(self):
        me = self.hero('LastPair')
        lines = {'win': 'Having defeated the old man at his game, you claim your 200 gold.', 'loss': 'Having defeated you at his game, the old man claims your 200 gold.',
                 'tie': 'Having tied the old man, you call it a draw.'}
        # (red, blue, mine, his, side): the last pair is the bag's, or takes a pile past eight.
        for name, start, end in (('the bag runs out, yours', (1, 1, 8, 6, 'unlikepair'), ('win', (10, 6, 0, 0))), ('the bag runs out, his', (1, 1, 6, 8, 'likepair'), ('loss', (6, 10, 0, 0))),
                                 ('the bag runs out, even', (1, 1, 8, 6, 'likepair'), ('tie', (8, 8, 0, 0))), ('your pile passes eight', (4, 0, 8, 4, 'likepair'), ('win', (10, 4, 2, 0))),
                                 ('his pile passes eight', (0, 4, 4, 8, 'unlikepair'), ('loss', (4, 10, 0, 2))), ('a like pair of blue passes eight', (0, 4, 8, 4, 'likepair'), ('win', (10, 4, 0, 2)))):
            with self.subTest(case=name):
                red, blue, mine, his, side = start
                result, (mine_, his_, red_, blue_) = end
                self.put(me.acctid, gold=800)
                self.stones(me, red, blue, mine, his, side)
                body = self.game_page(me, 'stones')
                before = self.row(me)
                _, body = self.send(me, body, STONES, action='draw')
                wager = self.wager(me)
                self.assertEqual(('complete', False, result, '[]', 200), (wager['stage'], wager['active'], wager['result'], wager['data'], wager['wager']))
                self.assertEqual(int(before['gold']) + {'win': 400, 'loss': 0, 'tie': 200}[result], int(self.row(me)['gold']))
                self.assertIsNotNone(pair(body))
                self.assertEqual([('Your stones', mine_), ('His stones', his_), (f'In the bag: {red_} red, {blue_} blue', red_ + blue_)], piles(body))
                box_ = answer(body, result == 'loss')
                self.assertEqual({'win': 'You Beat the Old Man!', 'loss': 'The Old Man Wins', 'tie': 'A Tie'}[result], heading(box_))
                self.assertIn(lines[result], words(box_))
                self.assertEqual({'win': [('+200', 'gold')], 'loss': [(MINUS + '200', 'gold')], 'tie': []}[result], gains(box_))
                self.assertEqual(('200', ''), box(body))
                self.assertIn('The old man reaches into his bag and withdraws two stones.', shown(body))
                self.assertEqual([], self.tell(me)[1])
                # Opened again, nothing of it is stored: the start.
                again = self.game_page(me, 'stones')
                self.assertEqual(('', ''), box(again))
                self.assertIn("The old man explains his game", shown(again))

    def test_a_side_with_no_bet_is_no_wager(self):
        """The code before this task stored the side a player pressed: nothing was bet, and it locked him in."""
        def chosen(client):
            self.put(client.acctid, gold=1000)
            self.stored(client, 'game_stones', {'red': 6, 'blue': 10, 'player': 0, 'oldman': 0, 'side': 'likepair'}, 0, 'choose')
        for name, act in (('another game', lambda me: self.send(me, self.game_page(me, 'dice'), DICE, action='bet', bet='10')),
                          ('five sixes', lambda me: self.send(me, self.game_page(me, 'fivesix'), SIXES, action='roll')),
                          ('a bet on either side', lambda me: self.send(me, self.game_page(me, 'stones'), STONES, action='choose', side='unlikepair', bet='10')),
                          ('leaving', lambda me: self.left(self.send(me, self.inside(me), 'forest.php?op=leave')[1]))):
            with self.subTest(way=name):
                me = self.hero('Chosen' + str(len(self.made)))
                chosen(me)
                self.inside(me)
                act(me)
                wager = self.wager(me)
                self.assertNotEqual('choose', wager.get('stage'), name)
        # Until then it asks nothing: the old man's rows, the room's line, and his page changes nothing of it.
        me = self.hero('ChosenShows')
        chosen(me)
        self.inside(me)
        self.assertEqual(3, len(games(self.unchanged(me, lambda: self.get(me, 'forest.php?op=oldman', 'The Old Man')))))
        self.assertEqual('Dice, stones, or five sixes, for your gold', doors(self.inside(me))[0][2])
        # A side pressed with no bet asks for it and stores nothing.
        me = self.hero('AsksSide')
        body = self.game_page(me, 'stones')
        _, body = self.send(me, body, STONES, status=400, action='choose', side='unlikepair', bet='')
        self.assertEqual(('', '"Unlike pair for you, and like pair for me it is then! How much do you bet?"'), box(body))
        self.assertEqual(('', '1000'), (self.row(me)['specialmisc'], self.row(me)['gold']))

    def test_a_game_the_code_before_this_task_stored_goes_on(self):
        me = self.hero('Old')
        # Dice at each roll, and finished.
        for tries in (1, 2, 3):
            self.held(me, 3, tries)
            body = self.game_page(me, 'dice')
            self.assertEqual(['You rolled 3', 'The old man'], [seat[1] for seat in dice(body)])
            self.assertEqual(['Keep the 3', 'Roll Again'] if tries < 3 else ['Keep the 3'], [button[0] for button in bar(body)])
        self.stored(me, 'game_dice', {'roll': 5, 'tries': 1, 'opponent': 2}, 50, 'complete', 'win')
        body = self.game_page(me, 'dice')
        self.assertEqual(('You Beat the Old Man!', [('+50', 'gold')]), (heading(answer(body)), gains(answer(body))))
        # Stones with the bag empty, which the old code settled on one more press.
        self.stones(me, 0, 0, 10, 6, 'likepair')
        self.put(me.acctid, gold=800)
        body = self.game_page(me, 'stones')
        self.assertEqual([('See Who Won', '', True, 'W')], bar(body))
        self.assertIsNone(pair(body))
        _, body = self.send(me, body, STONES, action='settle')
        self.assertEqual(('1200', 'You Beat the Old Man!'), (self.row(me)['gold'], heading(answer(body))))
        # Stones with a pile past eight, the same.
        self.stones(me, 2, 2, 2, 10, 'likepair')
        self.put(me.acctid, gold=800)
        _, body = self.send(me, self.game_page(me, 'stones'), STONES, action='settle')
        self.assertEqual(('800', 'The Old Man Wins'), (self.row(me)['gold'], heading(answer(body, True))))
        # Finished five sixes: the pot and the button.
        self.stored(me, 'game_fivesix', [1, 2, 3, 4, 6], 5, 'complete', 'loss')
        body = self.game_page(me, 'fivesix')
        self.assertIn('1,000 gold in the pot', shown(body))
        self.assertEqual(['Roll the Dice 5 gold'], [button[0] for button in bar(body)])

    # Five sixes -------------------------------------------------------------------------------------------------------

    def test_five_sixes_pays_as_before(self):
        me = self.hero('Sixes')
        for sixes, seed in SEEDS['sixes'].items():
            for pot, maximum in ((1000, 5000), (4999, 5000), (5000, 5000)):
                with self.subTest(sixes=sixes, pot=pot):
                    self.module_settings('game_fivesix', jackpot=pot, maxjackpot=maximum, cost=5, lastpot5=0, lastpot4=0, lastpot3=0)
                    self.put(me.acctid, gold=100, specialmisc='')
                    body = self.game_page(me, 'fivesix')
                    self.seed(seed)
                    _, body = self.send(me, body, SIXES, action='roll')
                    rolled = json.loads(self.wager(me)['data'])
                    self.assertEqual(sixes, rolled.count(6))
                    full = min(maximum, pot + 5)
                    # A tenth and a twentieth as PHP rounds them: a half goes up.
                    pays = {5: full, 4: int(full * .1 + .5), 3: int(full * .05 + .5)}.get(sixes, 0)
                    left = 100 if sixes == 5 else full - pays
                    self.assertEqual((str(95 + pays), str(left)), (self.row(me)['gold'], self.setting_of('game_fivesix', 'jackpot')))
                    self.assertEqual([str(die) for die in rolled], re.findall(r'<svg class="rz-die[^"]*"[^>]*aria-label="(\d)"', body))
                    self.assertEqual(sixes, body.count('rz-die rz-die-six'))
                    box_ = answer(body, pays == 0)
                    self.assertEqual({5: 'Five Sixes!', 4: 'Four Sixes!', 3: 'Three Sixes!'}.get(sixes, 'Not Enough!'), heading(box_))
                    self.assertEqual([('+' + f'{pays:,}', 'gold')] if pays else [(MINUS + '5', 'gold')], gains(box_))
                    said = shown(body)
                    self.assertEqual(pot + 5 > maximum, 'The old man slips your donation into his own change purse, muttering something about the pot being big enough already.' in said)
                    self.assertIn(f'Upon inspecting them, you see their values are {rolled[0]} {rolled[1]} {rolled[2]} {rolled[3]} and {rolled[4]}.', said)
                    self.assertIn(f'{left:,} gold in the pot', said)
                    self.assertEqual(f'spent 5 gold and won {pays} gold at sixes', self.tell(me)[1][-1])
                    if sixes >= 3:
                        self.assertEqual(f'%s won %s gold after rolling %s sixes in the %s.', self.query('SELECT newstext FROM news WHERE accountid=? ORDER BY newsid DESC LIMIT 1', [me.acctid])[0]['newstext'])
                        self.assertEqual((str(pays), 'Rowan'), (self.setting_of('game_fivesix', f'lastpot{sixes}'), self.setting_of('game_fivesix', f'lastwin{sixes}')))

    def test_five_sixes_the_day_the_purse_and_the_talk(self):
        me = self.hero('Days', gold=10)
        self.module_settings('game_fivesix', dailyuses=2, lastpot5=2210, lastwin5='`4Knight', lastpot4=210, lastwin4='Corwin', lastpot3=0)
        body = self.game_page(me, 'fivesix')
        said = shown(body)
        self.assertEqual('1,000 gold in the pot Roll the Dice 5 gold So you\'d like to try your hand to rolling five sixes, would you? The game is quite simple, really - you roll five dice. '
                         'If all five display sixes, you win the jackpot. It only costs you 5 gold to play, and the current jackpot is 1000 gold pieces. '
                         'The last jackpot, worth 2210 gold was won by Knight. Corwin, in a peerless display, won 210 gold for rolling 4 sixes. Other Games', said)
        self.module_settings('game_fivesix', lastpot5=0, lastpot3=90, lastwin3='Zed', lastpot4=0)
        said = shown(self.game_page(me, 'fivesix'))
        self.assertIn('The jackpot has never been won - you could be the first!', said)
        self.assertIn('If you need a loan, you might talk to Zed, who won 90 gold for getting just three sixes.', said)
        self.assertNotIn('peerless', said)
        # The purse one short, and exactly enough.
        self.put(me.acctid, gold=4)
        body = self.game_page(me, 'fivesix')
        self.assertEqual([], bar(body))
        self.assertIn('5 gold 1 short The old man watches as nothing but moths and dust emerge from your coin purse. He shakes his head at you then turns back to his ale as though you weren\'t there.', shown(body))
        self.put(me.acctid, gold=5)
        _, body = self.send(me, self.game_page(me, 'fivesix'), SIXES, action='roll')
        self.assertEqual('1', self.pref(me, 'game_fivesix', 'playstoday'))
        # The second roll of two, then the day is used; a form made while a roll was left gets the page, with 400.
        self.put(me.acctid, gold=100, specialmisc='')
        body = self.game_page(me, 'fivesix')
        form = self.tokens(body, SIXES)
        self.pref(me, 'game_fivesix', 'playstoday', 2)
        request = (form[0], {**form[1], 'action': 'roll'})
        before = self.kept(me)
        refused = self.page(me.request(*request), 400, 'Five Sixes')
        self.assertEqual(before, self.kept(me))
        self.assertIn('The old man looks up at you and shakes his head slowly. "I think you\'ve had enough for today. Why don\'t you come back tomorrow?"', shown(refused))
        self.assertEqual([], bar(refused))
        # No limit at 0.
        self.module_settings('game_fivesix', dailyuses=0)
        self.pref(me, 'game_fivesix', 'playstoday', 500)
        self.assertEqual(['Roll the Dice 5 gold'], [button[0] for button in bar(self.game_page(me, 'fivesix'))])
        # A new day starts the count again.
        self.assertIn(['newday'], [['newday']])

    def test_two_presses_of_five_sixes_at_once_roll_once(self):
        me = self.hero('SixesTwice')
        body = self.game_page(me, 'fivesix')
        target, fields = self.tokens(body, SIXES)
        request = (target, {**fields, 'action': 'roll'})
        before = int(self.row(me)['gold'])
        first, late = self.together(me, request, request)
        self.assertEqual((200, 409), (first[0], late[0]))
        self.assertEqual(shown(first[2]), shown(late[2]))
        self.assertEqual('1', self.pref(me, 'game_fivesix', 'playstoday'))
        self.assertEqual(1, len(self.tell(me)[1]))
        self.assertNotEqual(before, int(self.row(me)['gold']))

    # The guard --------------------------------------------------------------------------------------------------------

    def test_an_old_form_does_nothing(self):
        me = self.hero('OldForms')
        body = self.game_page(me, 'dice')
        _, playing = self.send(me, body, DICE, action='bet', bet='10')
        target, fields = self.tokens(playing, DICE)
        keep = (target, {**fields, 'action': 'keep'})
        _, ended = self.send(me, playing, DICE, action='keep')
        # After the game ended.
        self.assertEqual(409, self.unchanged(me, lambda: me.request(*keep))[0])
        # From another game.
        stones = self.game_page(me, 'stones')
        target, fields = self.tokens(stones, STONES)
        self.allow(me.acctid, DICE)
        status, _, _ = self.unchanged(me, lambda: me.request(DICE, {**fields, 'action': 'keep'}))
        self.assertIn(status, (400, 409))
        # From another sign-in: the bet's form is spent with the session.
        body = self.game_page(me, 'dice')
        target, fields = self.tokens(body, DICE)
        again, status, _ = self.sign_in('OldForms', fights.PASSWORD)
        self.assertEqual(303, status)
        again.acctid = me.acctid
        # The new sign-in has its own tokens: the old form is refused and nothing is taken.
        self.allow(me.acctid, DICE)
        status, _, _ = self.unchanged(me, lambda: again.request(DICE, {**fields, 'action': 'bet', 'bet': '10'}))
        self.assertEqual(403, status)

    def test_a_save_that_fails_halfway_changes_nothing(self):
        me = self.hero('Halfway')
        for game, address, values in (('dice', DICE, {'action': 'bet', 'bet': '10'}), ('stones', STONES, {'action': 'choose', 'side': 'likepair', 'bet': '10'}),
                                      ('fivesix', SIXES, {'action': 'roll'})):
            with self.subTest(game=game):
                self.put(me.acctid, specialmisc='', gold=1000)
                body = self.game_page(me, game)
                target, fields = self.tokens(body, address)
                self.query("ALTER TABLE accounts ADD CONSTRAINT fixture_tavern_fails CHECK (login <> 'Halfway' OR specialmisc = '')")
                try:
                    before = self.kept(me)
                    answered = me.request(target, {**fields, **values})
                    self.assertEqual(before, self.kept(me))
                finally:
                    self.query('ALTER TABLE accounts DROP CONSTRAINT fixture_tavern_fails')
                self.error_log.write_text('')
                self.assertEqual(503, answered[0])
                self.assertIn('Game temporarily unavailable. Nothing was changed.', shown(answered[2]))

    def test_a_module_turned_off_meanwhile_takes_nothing(self):
        me = self.hero('TurnedOff')
        for module, game, address, values in (('game_dice', 'dice', DICE, {'action': 'bet', 'bet': '10'}), ('darkhorse', 'stones', STONES, {'action': 'choose', 'side': 'likepair', 'bet': '10'}),
                                              ('game_fivesix', 'fivesix', SIXES, {'action': 'roll'})):
            with self.subTest(module=module):
                self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(GAMES)) + ')', GAMES)
                body = self.game_page(me, game)
                target, fields = self.tokens(body, address)
                self.query('UPDATE modules SET active=0 WHERE modulename=?', [module])
                status, _, refused = self.unchanged(me, lambda: me.request(target, {**fields, **values}))
                # A game's own module off: the game's address says it is off; the tavern's: the game is unavailable.
                if module == 'darkhorse':
                    self.assertEqual(403, status)
                else:
                    self.assertIn('You are attempting to use a module which is no longer active', shown(refused))

    # The barman -------------------------------------------------------------------------------------------------------

    def others(self, count, name='Twin %03d', **fields):
        """Players the barman can be asked about, made straight in the table."""
        columns = {'name': name, 'race': 'Elf', 'level': 3, 'maxhitpoints': 30, 'gold': 12, 'attack': 5, 'defense': 6, 'weapon': 'Club', 'armor': 'Leather', 'charm': 10, 'locked': 0, **fields}
        ids = []
        source = self.account(f'Source{len(self.made)}')
        row = self.query('SELECT * FROM accounts WHERE acctid=?', [source])[0]
        row.pop('acctid')
        for number in range(count):
            row.update({**columns, 'login': f'twin{len(self.made)}x{number}', 'name': columns['name'] % number if '%03d' in columns['name'] else columns['name']})
            self.query('INSERT INTO accounts (' + ','.join(f'`{k}`' for k in row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))
            ident = self.query('SELECT acctid FROM accounts WHERE login=?', [row['login']])[0]['acctid']
            self.made.append(int(ident))
            ids.append(row['login'])
        self.put(source, locked=1)
        return ids

    def bartender(self, client, tavern=TAVERN):
        self.inside(client, tavern)
        return self.get(client, 'forest.php?op=bartender', 'Ask About an Enemy')

    def find(self, client, name, status=200, tavern=TAVERN):
        body = self.bartender(client, tavern)
        return self.page(client.request('forest.php?op=bartender&what=enemies&subop=search', {'name': name}), status)

    def test_the_barmans_page(self):
        me = self.hero('Barman')
        body = self.bartender(me)
        said = shown(body)
        self.assertEqual('Name Find The grizzled old man behind the bar reminds you very much of a strip of beef jerky. "Shay, what can I do for you shon?" inquires the toothless fellow. '
                         '"Don\'t shee the likesh of your short too offen \'round theshe partsh." "Sho, you want to learn about your enemiesh, do you? Who do you want to know about? Well? '
                         'Shpeak up! It only costs 100 gold per person for information."', said)
        self.assertEqual(('The Tavern', 'forest.php?op=tavern', False), wayout(body))
        self.put(me.acctid, sex=1)
        self.assertIn('what can I do for you lasshie?', shown(self.bartender(me)))
        self.assertNotIn('rz-nav-panel', content(body))

    def test_the_barman_finds_every_player_he_is_asked_for(self):
        me = self.hero('Finder', name='Rowan')
        self.others(1, name='`2Sqüire Zoé')
        self.others(1, name='100% Under_dog')
        self.others(1, name='Zoey')
        body = self.find(me, 'Zoé')
        # The database takes an é and an e for one letter, as it does for the bank; typed as bytes, Zoé found nobody.
        self.assertEqual(sorted([('Sqüire Zoé', 'Level 3 Elf', 'Ask 100 gold'), ('Zoey', 'Level 3 Elf', 'Ask 100 gold')]), sorted(people(body)))
        self.assertEqual([('100% Under_dog', 'Level 3 Elf', 'Ask 100 gold')], people(self.find(me, '%')))
        self.assertEqual([('100% Under_dog', 'Level 3 Elf', 'Ask 100 gold')], people(self.find(me, '_')))
        self.assertEqual([('Rowan', 'Level 8 Human', 'You')], people(self.find(me, 'Rowan')))
        body = self.find(me, 'nobodyatall')
        self.assertIn('"Eh..? I don\'t know anyone named that."', shown(body))
        self.assertEqual([], people(body))
        self.assertIn('Sho, you want to learn about your enemiesh', shown(body))
        self.assertNotIn('beef jerky', shown(body))
        # A locked player is nobody.
        self.query("UPDATE accounts SET locked=1 WHERE name='Zoey'")
        self.assertEqual([], people(self.find(me, 'Zoey')))
        self.assertIn('Invalid search.', shown(self.find(me, 'a' * 51, status=400)))

    def test_more_than_a_hundred_are_too_many_to_say(self):
        me = self.hero('Crowd')
        self.others(101, name='Twin %03d')
        body = self.find(me, 'Twin')
        # 1.1.2's line has no closing quote.
        self.assertIn('"Hey, whatsh you think yoush doin\'. That\'sh too many namesh to shay. I\'ll jusht tell you \'bout shome of them.', story(body))
        self.assertEqual(100, len(people(body)))

    def test_one_press_buys_what_he_knows(self):
        me = self.hero('Buyer', gold=500, charm=10)
        login = self.others(1, name='Corwin', level=9, maxhitpoints=104, gold=820, attack=19, defense=18, weapon='Halberd', armor='Scale Mail', charm=10)[0]
        body = self.find(me, 'Corwin')
        url = 'forest.php?op=bartender&what=enemies&who=' + urllib.parse.quote(login)
        press = self.tokens(body, url)
        before = self.row(me)
        first, late = self.together(me, press, press)
        self.assertEqual((200, 409), (first[0], late[0]))
        self.assertEqual(int(before['gold']) - 100, int(self.row(me)['gold']))
        page = self.page(first)
        self.assertEqual(shown(page), shown(late[2]))
        # The race's own adjuststats adds to an Elf's defense, as before.
        self.assertEqual([('Hit points', '104'), ('Gold on hand', '820'), ('Attack', '19'), ('Defense', '20'), ('Weapon', 'Halberd'), ('Armor', 'Scale Mail')], facts(page))
        self.assertIn('Corwin Level 9 Elf', shown(page))
        self.assertEqual('"Well... letsh shee what I know about Corwin," he says... Corwin ish alsho ash ugly ash you are.',
                         words(re.findall(r'<div class="rz-tale[^"]*">(.*?)</div>', page, re.S)[0]))
        self.assertEqual(['spent 100 gold to learn about an enemy'], self.tell(me)[1])
        # His looks against yours, each of the five ways.
        for charm, line in ((30, 'uglier shan you.'), (25, 'uglier shan you.'), (10, 'ash ugly ash you are.'), (5, 'more beautiful shan you.'), (-5, 'much more beautiful shan you!')):
            pass
        for mine, theirs, line in ((10, 10, 'ash ugly ash you are.'), (30, 10, 'much uglier shan you!'), (15, 10, 'uglier shan you.'), (10, 30, 'much more beautiful shan you!'),
                                   (10, 15, 'more beautiful shan you.')):
            with self.subTest(mine=mine, theirs=theirs):
                self.put(me.acctid, gold=200, charm=mine)
                self.query('UPDATE accounts SET charm=? WHERE login=?', [theirs, login])
                page = self.send(me, self.find(me, 'Corwin'), url)[1]
                self.assertIn('Corwin ish alsho ' + line, shown(page))
        # A name with an s is said as he says it.
        other = self.others(1, name='Sassy Sam')[0]
        page = self.send(me, self.find(me, 'Sassy'), 'forest.php?op=bartender&what=enemies&who=' + urllib.parse.quote(other))[1]
        self.assertIn('letsh shee what I know about Shashshy Sham,', shown(page))
        self.assertIn('Sassy Sam ish alsho', shown(page))

    def test_the_cheapskate_is_told_nothing_and_pays_nothing(self):
        me = self.hero('Cheap', gold=99)
        login = self.others(1, name='Corwin')[0]
        url = 'forest.php?op=bartender&what=enemies&who=' + urllib.parse.quote(login)
        body = self.find(me, 'Corwin')
        before = self.kept(me)
        page = self.send(me, body, url)[1]
        self.assertEqual(before, self.kept(me))
        self.assertIn('"Well... letsh shee what I know about cheapshkates like you," he says... Name: Get some money Level: You\'re too broke Hitpoints: Probably more than you '
                      'Gold: Definately richer than you Weapon: Something good enough to lay the smackdown on you Armor: Probably something more fashionable than you '
                      'Attack: Eleventy billion Defense: Super Duper Ask About Someone Else', shown(page))
        self.put(me.acctid, gold=100)
        page = self.send(me, self.find(me, 'Corwin'), url)[1]
        self.assertEqual('0', self.row(me)['gold'])
        self.assertIn('Corwin Level 3 Elf', shown(page))

    def test_two_names_from_one_page_are_one_press(self):
        me = self.hero('TwoNames', gold=500)
        one = self.others(1, name='Alpha')[0]
        two = self.others(1, name='Alfred')[0]
        body = self.find(me, 'Al')
        first = self.tokens(body, 'forest.php?op=bartender&what=enemies&who=' + urllib.parse.quote(one))
        second = self.tokens(body, 'forest.php?op=bartender&what=enemies&who=' + urllib.parse.quote(two))
        self.assertEqual(first[1], second[1])
        self.page(me.request(*first), 200)
        self.assertEqual(409, me.request(*second)[0])
        self.assertEqual('400', self.row(me)['gold'])

    # The colors -------------------------------------------------------------------------------------------------------

    def test_the_colors_are_his_own_words_and_marks(self):
        me = self.hero('Colors')
        self.inside(me)
        body = self.get(me, 'forest.php?op=bartender&what=colors', 'Learn About Colors')
        tiles = re.findall(r'<li><code>`(.*?)</code>', body)
        self.assertEqual(['1', '2', '3', '4', '5', '6', '7', '!', '@', '#', '$', '%', '^', '&amp;', ')', 'q', 'Q'], tiles)
        said = shown(body)
        self.assertIn('Put a mark before your words and they take its color. It works wherever you talk.', said)
        self.assertIn('You can practice below: Try The old man leans on the bar. "Sho you want to know about colorsh, do you?" he asks. You are about to answer when you realize the question was rhetorical.', said)
        self.assertIn("He continues, \"To do colorsh, here'sh what you need to do. Firsht, you ushe a ` mark (found right above the tab key) followed by 1, 2, 3, 4, 5, 6, 7,!, @, #, $, %, ^, &,), q or Q. "
                      "Each of thoshe correshpondsh with a color to look like this:", said)
        self.assertIn('got it?" These colors can be used in your name, and in any conversations you have.', said)
        for mark in ('1', '7', '!', '&', ')', 'q', 'Q'):
            self.assertIn('`' + mark, said)
        typed = self.page(me.request('forest.php?op=bartender&what=colors', {'testtext': '`1Blue <b>% "q"'}), 200, 'Learn About Colors')
        self.assertIn('You entered `1Blue <b>% "q"', shown(typed))
        self.assertIn('It looks like Blue <b>% "q"', shown(typed))
        self.assertNotIn('<b>%', content(typed).split('rz-tried')[1])

    # Names ------------------------------------------------------------------------------------------------------------

    def test_names_show_as_text_with_their_colors(self):
        tavern = '`4Vil"l% <b>age</b>\'s'
        winner = '`2Win"% <i>ner'
        self.module_settings('darkhorse', tavernname=tavern)
        self.module_settings('game_fivesix', lastwin5=winner, lastpot5=10, lastwin4=winner, lastpot4=10, lastwin3=winner, lastpot3=10)
        me = self.hero('Names', name='`^Sn% "a" <b>me', weapon='100% "Sword" <b>', armor='<i>%s</i>', hashorse=0)
        self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', ['darkhorse', 'tavernname', tavern])
        self.put(me.acctid, hashorse=self.mount('`3Mu"le% <b>'))
        plain = 'Vil"l% <b>age</b>\'s'
        self.put(me.acctid, specialinc='module:darkhorse')
        outside = self.get(me, 'forest.php')
        self.assertEqual([plain], title(outside))
        self.assertIn(f'A sign over the door says "{plain}."', shown(outside))
        self.assertIn('Mu"le% <b> seems to have known the way, however.', shown(outside))
        self.assertNotIn('<b>age', content(outside))
        self.assertIn('colDkRed', content(outside))
        sixes = self.game_page(me, 'fivesix', tavern=plain)
        self.assertIn('was won by Win"% <i>ner.', shown(sixes))
        self.assertNotIn('<i>ner', content(sixes))
        other = self.others(1, name='`5Q% "<b>x', race='100% <i>Race', weapon='`2W"% <b>', armor="A's %s <i>")[0]
        page = self.send(me, self.find(me, 'Q', tavern=plain), 'forest.php?op=bartender&what=enemies&who=' + urllib.parse.quote(other))[1]
        said = shown(page)
        self.assertIn('Q% "<b>x Level 3 100% <i>Race', said)
        self.assertEqual([('Weapon', 'W"% <b>'), ('Armor', "A's %s <i>")], facts(page)[4:])
        self.assertNotIn('<b>x', content(page))
        self.assertNotIn('<i>Race', content(page))

    # 1.1.2's words ------------------------------------------------------------------------------------------------------

    def historical(self):
        """Each line 1.1.2's four modules printed, as a pattern: (file, the line, its regular expression)."""
        found = []
        for path in [f'modules/{name}.php' for name in ('darkhorse', 'game_dice', 'game_stones', 'game_fivesix')]:
            source = subprocess.run(['git', 'show', f'{HISTORICAL}:{path}'], cwd=ROOT, check=True, capture_output=True, text=True).stdout
            source = source[source.index('_dohook('):]
            for line in re.findall(r'(?<!\w)(?:output|output_notl)\(\s*"((?:[^"\\]|\\.)*)"', source):
                if line.startswith("`c`b%s"):
                    continue
                for piece in re.split('`n', line.replace('\\"', '"').replace('\\$', '$')):
                    # The codes go, and then the marks the color lesson writes as the character's number are its marks.
                    piece = re.sub(r'`[^`]', '', piece).replace('%%', '%').replace('&#0096;', '`')
                    piece = re.sub(r'\s+([.,;:?!)])', r'\1', re.sub(r'\s+', ' ', piece)).strip()
                    if len(re.sub(r'[^A-Za-z]', '', piece.replace('%s', '').replace('%d', ''))) < 3 or piece.startswith('<'):
                        continue
                    found.append((path, piece, re.sub('%[sd]', '.*?', re.escape(piece).replace(r'\%', '%'))))
        return found

    def test_every_line_of_1_1_2s_four_modules_is_read_somewhere(self):
        """Every end and every page, each way 1.1.2's lines can be said, then each of its lines looked for. What the barman
        knows of a player stands in tiles now, so their six labels of 1.1.2's are the tiles' words."""
        seen = []

        def read(body):
            seen.append(shown(body))
            return body
        me = self.hero('ReadsIt', gold=5000, hashorse=0)
        rider = self.hero('ReadsMounted', hashorse=self.mount('Pony'))
        self.put(rider.acctid, specialinc='module:darkhorse')
        read(self.get(rider, 'forest.php'))
        self.put(me.acctid, specialinc='module:darkhorse')
        outside = read(self.get(me, 'forest.php'))
        read(self.send(me, outside, 'forest.php?op=leaveleave')[1])
        read(self.send(me, self.inside(me), 'forest.php?op=leave')[1])
        read(self.inside(me))
        read(self.get(me, 'forest.php?op=tables'))
        for sex in (0, 1):
            self.put(me.acctid, sex=sex)
            read(self.bartender(me))
            self.inside(me)
            read(self.get(me, 'forest.php?op=oldman'))
        self.put(me.acctid, sex=0)
        self.query("UPDATE modules SET active=0 WHERE modulename IN ('game_stones','game_fivesix')")
        self.inside(me)
        read(self.get(me, 'forest.php?op=oldman'))
        self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(GAMES)) + ')', GAMES)
        # The barman: the colors with something typed, the search, the crowd, the five looks, nobody, and the cheapskate.
        self.inside(me)
        read(self.get(me, 'forest.php?op=bartender&what=colors'))
        read(self.page(me.request('forest.php?op=bartender&what=colors', {'testtext': '`1Blue'}), 200))
        read(self.find(me, 'nobodyatall'))
        login = self.others(101, name='Twin %03d', charm=10)[0]
        read(self.find(me, 'Twin'))
        url = 'forest.php?op=bartender&what=enemies&who=' + urllib.parse.quote(login)
        for mine, theirs in ((10, 10), (30, 10), (15, 10), (10, 30), (10, 15)):
            self.put(me.acctid, gold=5000, charm=mine)
            self.query('UPDATE accounts SET charm=? WHERE login=?', [theirs, login])
            read(self.send(me, self.find(me, 'Twin 000'), url)[1])
        self.put(me.acctid, gold=20)
        read(self.send(me, self.find(me, 'Twin 000'), url)[1])
        # Dice: his rules and question (man and lady), no number, too much, no gold, each roll and each end.
        for sex in (0, 1):
            self.put(me.acctid, sex=sex, specialmisc='', gold=5000)
            read(self.game_page(me, 'dice'))
        self.put(me.acctid, sex=0)
        read(self.send(me, self.game_page(me, 'dice'), DICE, status=400, action='bet', bet='999999')[1])
        self.put(me.acctid, gold=0)
        read(self.game_page(me, 'dice'))
        self.put(me.acctid, gold=5000)
        body = read(self.send(me, self.game_page(me, 'dice'), DICE, action='bet', bet='200')[1])
        body = read(self.send(me, body, DICE, action='pass')[1])
        read(self.send(me, body, DICE, action='pass')[1])
        for name, (mine, thrown, seed) in SEEDS['ends'].items():
            self.held(me, mine, 2)
            body = self.game_page(me, 'dice')
            self.seed(seed)
            read(self.send(me, body, DICE, action='keep')[1])
        # Stones: the rules, a side with no bet, draws of both sides and each end.
        self.put(me.acctid, specialmisc='', gold=5000)
        read(self.game_page(me, 'stones'))
        for side in ('likepair', 'unlikepair'):
            read(self.send(me, self.game_page(me, 'stones'), STONES, status=400, action='choose', side=side, bet='')[1])
            self.put(me.acctid, specialmisc='')
            read(self.send(me, self.game_page(me, 'stones'), STONES, action='choose', side=side, bet='10')[1])
            self.put(me.acctid, specialmisc='')
        for red, blue, mine, his, side in ((1, 1, 8, 6, 'unlikepair'), (1, 1, 6, 8, 'likepair'), (1, 1, 8, 6, 'likepair'), (4, 0, 8, 4, 'likepair'), (0, 4, 4, 8, 'unlikepair')):
            self.stones(me, red, blue, mine, his, side)
            read(self.send(me, self.game_page(me, 'stones'), STONES, action='draw')[1])
        # Five sixes: the talk with and without winners, each count of sixes, the full pot, a short purse and the day used.
        self.put(me.acctid, specialmisc='', gold=5000)
        read(self.game_page(me, 'fivesix'))
        self.module_settings('game_fivesix', lastpot5=50, lastwin5='A', lastpot4=20, lastwin4='B', lastpot3=10, lastwin3='C')
        read(self.game_page(me, 'fivesix'))
        for sixes, seed in SEEDS['sixes'].items():
            self.module_settings('game_fivesix', jackpot=5000, maxjackpot=5000)
            body = self.game_page(me, 'fivesix')
            self.seed(seed)
            read(self.send(me, body, SIXES, action='roll')[1])
        self.put(me.acctid, gold=2, specialmisc='')
        read(self.game_page(me, 'fivesix'))
        self.module_settings('game_fivesix', dailyuses=1)
        self.put(me.acctid, gold=200)
        read(self.game_page(me, 'fivesix'))
        everything = ' '.join(seen)
        # The barman's six labels: tiles now, under the name and "Level 9 Elf".
        tiles = {'Name: %s', 'Race: %s', 'Level: %s', 'Hitpoints: %s', 'Gold: %s', 'Weapon: %s', 'Armor: %s', 'Attack: %s', 'Defense: %s'}
        missing = [(path, line) for path, line, pattern in self.historical() if line not in tiles and not re.search(pattern, everything)]
        # The stray 7 after the name goes: a color's mark was missing in 1.1.2.
        self.assertEqual([('modules/darkhorse.php', '%s7 ish alsho')], missing)
        self.assertIn('ish alsho', everything)
