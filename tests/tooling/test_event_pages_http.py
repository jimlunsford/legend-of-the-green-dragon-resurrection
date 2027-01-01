"""Events in the forest and on the road, the outhouses, Audrey in the village and Seth's song (maintenance task 64;
docs/UI-DESIGN-SPEC.md, "An event's page"), played over HTTP as a player plays them.

- A search answers with the event: gold and a gem paid by the search itself, every other by a 303 to its page.
- What guards an event, a visit and a song: a GET pays nothing, a choice goes once, an old form does nothing.
- Every event's page and every end of it, with the purse, the gems, the forest fights and the charm at zero and not.
- A host's own events, in the forest, on the road and in the graveyard.
- The menu's press, in the inn and on the village's map, in an older template and in the safe frame.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. Two modules of this file's stand for a
host's: one seeds the dice, picks the event that is met, counts the hooks, speaks in them and changes the player as a page
ends; the other is an event of a host's own.
"""
import html
import json
import re
import subprocess
import threading
import unittest
import urllib.parse

import test_dragon_pages_http as dragon
import test_fight_page_http as fights
from test_dead_pages_http import content, keyless, shown, words
from test_dragon_pages_http import answer, gains, heading, tale, ways

ROOT = fights.ROOT
FIXTURE = 'resurrectioneventfixture'
HOST = 'resurrectionhostevent'
ROAD = 'runmodule.php?module=cities'
OUTHOUSE = 'runmodule.php?module=outhouse'
AUDREY = 'runmodule.php?module=crazyaudrey&op='
SETH = 'runmodule.php?module=sethsong'
MINUS = '\u2212'
HISTORICAL = 'historical-source-1.1.2'
# The hooks of this task's pages, each counted under a short name: a setting's name holds 20 characters.
COUNTED = {'forest': 'fo', 'forestsearch': 'fs', 'soberup': 'so', 'collect-events': 'ce', 'raceminedeath': 'rm', 'specialtycolor': 'sc', 'specialtynames': 'sn',
           'village': 'vi', 'village-desc': 'vd', 'inn': 'in', 'runevent_findgold': 'r1', 'runevent_findgem': 'r2', 'runevent_fairy': 'r3', 'runevent_foilwench': 'r4',
           'runevent_glowingstream': 'r5', 'runevent_goldmine': 'r6', 'runevent_crazyaudrey': 'r7', 'runevent_' + HOST: 'r8', 'runevent_darkhorse': 'r9'}
LATE = ['footer-forest', 'footer-runmodule', 'footer-inn', 'footer-village']
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Event Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_event_does', '')), true);}
function NAME_dohook($hook,$args){
	global $session;
	if ($hook==='everyhit') mt_srand((int)getsetting('fixture_event_seed', 1));
	if ($hook==='everyhit' && NAME_does('tongues')) $session['translator_links'] = true;
	$counted = COUNTED;
	if (isset($counted[$hook])) {
		db_query('INSERT INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,1) ON DUPLICATE KEY UPDATE value=value+1', true, ['fxe_' . $counted[$hook]]);
		if (str_starts_with($hook, 'runevent_')) {
			if ($GLOBALS['dbinfo']['connection']->inTransaction()) db_query('INSERT INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,1) ON DUPLICATE KEY UPDATE value=value+1', true, ['fxe_inside']);
			unset($args['post']['csrf_token'], $args['post']['action_token']);
			savesetting('fixture_event_args', json_encode($args));
			if (NAME_does('runs')) output("`2The fixture's runevent line.`0`n");
		}
	}
	if (in_array($hook, ['footer-forest','footer-runmodule','footer-inn','footer-village'], true) && NAME_does('late') && $session['user']['alive']) $session['user'][(string)getsetting('fixture_event_late', 'gold')] += 1;
	if ($hook==='forestsearch' && NAME_does('speaks')) output("`2The fixture's `^forestsearch`2 line.`n`n");
	if ($hook==='forest' && NAME_does('speaks')) output("`2The fixture's forest line.`0`n");
	if ($hook==='forest' && NAME_does('leads')) { addnav('Other'); addnav('Z?The Fixture Glade', 'runmodule.php?module=NAME'); }
	if ($hook==='collect-events' && ($met = (string)getsetting('fixture_event_met', '')) !== '') {
		$chosen = [];
		foreach ($args as $event) if ($event['modulename'] === $met) $chosen[] = ['modulename'=>$met, 'rawchance'=>100, 'normchance'=>100];
		if (NAME_does('chances')) savesetting('fixture_event_drawn', json_encode($args));
		return $chosen;
	}
	return $args;
}
function NAME_run(){ page_header('The Fixture Glade'); output('The glade.'); addnav('Return to the Forest','forest.php'); page_footer(); }
"""
HOSTED = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Host Event','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){return $args;}
function NAME_runevent($type,$link){
	global $session;
	$kind = (string)getsetting('fixture_event_host', 'ends');
	$op = httpget('op');
	savesetting('fixture_event_seen', json_encode([$_SERVER['REQUEST_METHOD'], $op, $link, $GLOBALS['dbinfo']['connection']->inTransaction(), array_keys($_POST)]));
	output("`2The host's event, `^%s`2.`0`n", $kind);
	if ($kind === 'ends') { $session['user']['gems'] += 1; return; }
	if ($kind === 'page' && $op !== 'step') { $session['user']['specialinc'] = 'module:NAME'; output('Its own page.'); addnav('Go on', $link . 'op=step'); page_footer(); }
	if ($op === 'step') { $session['user']['gems'] += 1; output('A step taken.'); if ($kind === 'misc') output('It remembered %s.', $session['user']['specialmisc']); return; }
	$session['user']['specialinc'] = 'module:NAME';
	if ($kind === 'misc') $session['user']['specialmisc'] = 'a fixture word';
	if ($kind === 'form') { rawoutput('<form method="POST" action="' . htmlspecialchars($link . 'op=step', ENT_QUOTES) . '">' . resurrection_csrf_field() . '<button class="button">Step</button></form>'); addnav('', $link . 'op=step'); return; }
	addnav('Take the step', $link . 'op=step');
}
function NAME_run(){}
"""
SETTINGS = {'forestchance': 100, 'gravechance': 100, 'villagename': 'Degolburg', 'bard': '`^Seth', 'barkeep': '`tCedrik', 'barmaid': '`%Violet', 'innname': "The Boar's Head Inn", 'suicide': 0,
            'villagechance': 0, 'innchance': 0, 'gardenchance': 0, 'pvp': 1}
ACTIVE = ['fairy', 'foilwench', 'glowingstream', 'goldmine', 'findgold', 'findgem', 'crazyaudrey', 'outhouse', 'sethsong', 'darkhorse', 'drinks', FIXTURE, HOST]


TITLES = {'fairy': 'A Fairy', 'foilwench': "Foilwench's Hut", 'glowingstream': 'A Glowing Stream', 'goldmine': 'An Old Mine', 'crazyaudrey': 'Crazy Audrey'}
OPS = {'fairy': ('give', 'dont'), 'foilwench': ('give', 'dont'), 'glowingstream': ('drink', 'nodrink'), 'goldmine': ('mine', 'no'), 'crazyaudrey': ('play', 'run')}
NUMBERS = [('gold', 'gold', 'gold'), ('gems', 'gem', 'gems'), ('turns', 'forest fight', 'forest fights'), ('hitpoints', 'hit point', 'hit points'), ('maxhitpoints', 'most hit points', 'most hit points'),
           ('charm', 'charm', 'charm'), ('experience', 'experience', 'experience')]
# What a search that only meets an event leaves as it was.
KEEPS = ['gold', 'gems', 'turns', 'hitpoints', 'maxhitpoints', 'charm', 'experience', 'alive', 'badguy', 'bufflist', 'companions', 'location', 'hashorse', 'specialty']
AUDREYS_STORY = ['You stumble across a clearing that is oddly quiet.', 'To one side are three baskets, tightly lidded.', 'Finding this curious, you cautiously approach them when you hear the faint mew of a kitten.',
                 'You reach for the lid of the first basket when out of nowhere, Crazy Audrey appears, ranting feverishly about colored kittens, and pulls the baskets to her.',
                 'Taken somewhat aback, you decide you had best question her about these kittens.', '"Tell me, good woman," you begin...', '"GOOD GOOD good good goodgoodgoodgoodgood..." Audrey begins to repeat.',
                 'Unflustered, you persist.', '"What are these kittens you speak of?"', 'Amazingly, Crazy Audrey suddenly grows quiet and begins to speak in a regal accent both melodious and soft.',
                 '"Of these baskets, have I three,', 'Four kittens inside each there do be.', 'Minds of their own, do they have,', "Should two alike emerge, you'll get this salve.", 'Energy it gives, to fight your foes,',
                 "Merely rub it 'tween your toes.", 'Should no two alike show their head,', "Earlier today, you'll see your bed.", 'That then is my proposition,', 'Shall thou take it, or from me run?"', 'Will you play her game?']


def bar(body):
    """The page's two ways: (words, address, key, gold, what a screen reader hears), a form's or a link's."""
    found = re.search(r'<div class="rz-fightbar rz-cavebar">(.*?)</div>', body, re.S)
    if not found:
        return []
    out = []
    for tag in re.findall(r'(<form method="POST".*?</form>|<a class="button.*?</a>)', found[1], re.S):
        address = html.unescape(re.search(r'(?:action|href)="([^"]+)"', tag)[1])
        opened = re.search(r'<(?:button|a)\b[^>]*>', tag)[0]
        key = re.search(r'(?:data-rz-key|accesskey)="(.)"', opened)
        label = re.search(r'aria-label="([^"]*)"', opened)
        said = words(keyless(re.sub(r'<input[^>]*>', '', tag)))
        out.append((said, address, key[1] if key else '', 'rz-button-primary' in opened, html.unescape(label[1]) if label else said))
    return out


def quiet(body):
    """The quiet links under the searches: (words, address without its counter, key)."""
    block = re.search(r'<ul class="rz-also rz-also-two">(.*?)</ul>', body, re.S)
    return [] if not block else [(words(keyless(inner)), re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(address)), (re.search(r'accesskey="(.)"', rest) or ['', ''])[1])
                                 for address, rest, inner in re.findall(r'<a href="([^"]+)"([^>]*)>(.*?)</a>', block[1], re.S)]


def wayout(body):
    found = re.search(r'<a class="rz-wayout" href="([^"]+)"[^>]*>.*?<span class="rz-wayout-label">(.*?)</span>', body, re.S)
    return (words(found[2]), re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(found[1]))) if found else None


class EventPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page',
                  'form', 'actions', 'everything', 'older_template', 'journey'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        php = '[' + ','.join(f"'{k}'=>'{v}'" for k, v in COUNTED.items()) + ']'
        cls.files = [ROOT / 'modules' / (name + '.php') for name in (FIXTURE, HOST)]
        for file, source, name in zip(cls.files, (MODULE, HOSTED), (FIXTURE, HOST)):
            with file.open('x') as out:
                out.write(source.replace('COUNTED', php).replace('NAME', name))
            cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [name, '1'])
        for hook in ('everyhit', *COUNTED, *LATE):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        for place in ('forest', 'travel', 'graveyard', 'village', 'inn'):
            cls.query('INSERT INTO module_event_hooks (event_type,modulename,event_chance) VALUES (?,?,?)', [place, HOST, 'return 100;'])
        cls.clockrows = cls.query("SELECT setting,value FROM settings WHERE setting IN ('game_epoch','gameoffsetseconds')")
        cls.kept_objprefs = cls.query("SELECT modulename,objtype,setting,objid,value FROM module_objprefs WHERE modulename IN ('goldmine','darkhorse')")

    @classmethod
    def tearDownClass(cls):
        try:
            for file, name in zip(cls.files, (FIXTURE, HOST)):
                file.unlink()
                cls.query('DELETE FROM module_hooks WHERE modulename=?', [name])
                cls.query('DELETE FROM module_event_hooks WHERE modulename=?', [name])
                cls.query('DELETE FROM modules WHERE modulename=?', [name])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(ACTIVE)) + ')', ACTIVE)
        for name, value in SETTINGS.items():
            self.setting(name, value)
        for name, value in (('fixture_event_does', ''), ('fixture_event_seed', 1), ('fixture_event_met', ''), ('fixture_event_host', 'ends')):
            self.setting(name, value)
        self.query("UPDATE module_settings SET value='100' WHERE modulename='cities' AND setting='travelspecialchance'")
        self.clear_hooks()

    def tearDown(self):
        for row in self.clockrows:
            self.setting(row['setting'], row['value'])
        self.query("DELETE FROM settings WHERE setting LIKE 'fxe%' OR setting LIKE 'fixture_event%'")
        self.query("DELETE FROM module_objprefs WHERE modulename IN ('goldmine','darkhorse')")
        for row in self.kept_objprefs:
            self.query('INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES (?,?,?,?,?)', list(row.values()))
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_event_does', ' '.join(what))

    def seed(self, number):
        self.setting('fixture_event_seed', number)

    def meets(self, module):
        """The event every search and every trip meets from now on."""
        self.setting('fixture_event_met', module)

    def clear_hooks(self):
        self.query("DELETE FROM settings WHERE setting LIKE 'fxe%'")

    def ran(self):
        names = {v: k for k, v in COUNTED.items()}
        return {names.get(row['setting'][len('fxe_'):], row['setting']): int(row['value']) for row in self.query("SELECT setting,value FROM settings WHERE setting LIKE 'fxe%'")}

    def module(self, module, **settings):
        for name, value in settings.items():
            self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, name, str(value)])

    def pref(self, client, module, name, value=None):
        """A module's preference for the player: set it, or read it."""
        if value is None:
            found = self.query('SELECT value FROM module_userprefs WHERE modulename=? AND setting=? AND userid=?', [module, name, client.acctid])
            return found[0]['value'] if found else None
        self.query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, name, client.acctid, str(value)])

    def hero(self, login, prefs=(), **fields):
        values = dict(level=8, hitpoints=73, maxhitpoints=96, gold=1457, gems=5, turns=60, charm=10, experience=5075, name='Rowan', title='')
        return self.player(login, prefs=prefs, **{**values, **fields})

    def get(self, client, address, title=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, title)

    def press(self, client, body, address, status=200, title=None, **values):
        request = self.form(body, address, **values)
        return request, self.page(client.request(*request), status, title)

    def allowed(self, client):
        stored = self.row(client)['allowednavs']
        return {re.sub(r'[?&]c=[0-9-]+\Z', '', address) for address in self.read(stored)}

    def search(self, client, forest=None):
        """The forest's gold button: (its request, its answer)."""
        forest = forest or self.get(client, 'forest.php', 'The Forest')
        request = self.form(forest, 'forest.php?op=search', type='')
        return request, client.request(*request)

    def meet(self, client, module, title=None):
        """A search that meets an event with a page of its own: the page its 303 leads to."""
        self.meets(module)
        request, (status, headers, _) = self.search(client)
        self.assertEqual((303, 'forest.php'), (status, headers['Location']))
        self.assertEqual('module:' + module, self.row(client)['specialinc'])
        return self.page(client.request('forest.php'), 200, title)

    def together(self, client, *requests):
        """Presses at once: the answers, by status."""
        answers = []
        def send(request):
            answers.append(client.request(*request))
        threads = [threading.Thread(target=send, args=(request,)) for request in requests]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(timeout=60)
        return sorted(answers, key=lambda found: found[0])

    def begin(self, client, module, title=None, **fields):
        """An event that waits, with the player's fields: its page."""
        self.put(client.acctid, specialinc='module:' + module, **{'alive': 1, 'hitpoints': 73, 'badguy': '', **fields})
        return self.get(client, 'forest.php', title or TITLES.get(module))

    def choose(self, client, body, op, seed=1, link='forest.php?', title=None):
        """A choice of the event's page with these dice: the account before it and after it, and the page."""
        before = self.row(client)
        self.seed(seed)
        _, page = self.press(client, body, link + 'op=' + op, title=title)
        return before, self.row(client), page

    def searches(self, body):
        return [kind for action, part in re.findall(r'<form method="POST" action="([^"]+)"[^>]*>(.*?)</form>', body, re.S) if html.unescape(action) == 'forest.php?op=search'
                for kind in re.findall(r'name="type" value="([^"]*)"', part)]

    def changed(self, before, after):
        """What the answer has to say of the account: every number that differs, in its order, with its sign and its word."""
        found = []
        for column, one, more in NUMBERS:
            change = int(after[column]) - int(before[column])
            if change:
                found.append((('+' if change > 0 else MINUS) + f'{abs(change):,}', one if abs(change) == 1 else more))
        return found

    def ended(self, before, after, body, headline, lost=False, over=(), road=False):
        """An event's end: its answer, its numbers against the account, and what to do next. The answer as a reader has it."""
        box = answer(body, lost)
        self.assertIsNotNone(box, shown(body)[:600])
        self.assertIsNone(answer(body, not lost))
        self.assertEqual(headline, heading(box))
        self.assertEqual(self.changed(before, after), gains(box))
        self.assertEqual(('', ''), (after['specialinc'], after['specialmisc']))
        self.assertIn('<span class="rz-event-over" hidden></span>', body)
        self.assertNotIn('rz-cavebar', body)
        if headline != 'Something Special!':
            self.assertNotIn('Something Special!', shown(body))
        if not int(after['alive']):
            self.assertEqual([('shades.php', 'Go to the Land of the Shades Earn favor while you wait', True, 'L'), ('news.php', 'Daily News', False, 'D')], ways(body))
            self.assertEqual(([], []), (self.searches(body), quiet(body)))
        elif road:
            self.assertEqual([(ROAD + '&op=continue', 'Continue your journey', True, 'C')], ways(body))
            self.assertEqual(([], []), (self.searches(body), quiet(body)))
        else:
            # The searches, for a player who has a forest fight left, then the two quiet links, with the village beside the title.
            self.assertEqual(['', 'slum', 'thrill'] if int(after['turns']) else [], self.searches(body))
            self.assertEqual([("Healer's Hut", 'healer.php', 'H'), ('The Outhouse', OUTHOUSE, 'O')], quiet(body))
            self.assertEqual(('Degolburg', 'village.php'), wayout(body))
            self.assertLess(body.index('class="rz-answer'), body.index('rz-also-two'))
            if int(after['turns']):
                self.assertLess(body.index('class="rz-answer'), body.index('rz-next-ways'))
                self.assertLess(body.index('rz-next-ways'), body.index('rz-also-two'))
        self.assertNotIn('class="rz-nav-panel', content(body))
        return words(box)

    def tell(self, client):
        """What the account's last news and log rows say."""
        return ([row['newstext'] for row in self.query('SELECT newstext FROM news WHERE accountid=? ORDER BY newsid', [client.acctid])],
                [row['message'] for row in self.query('SELECT message FROM debuglog WHERE actor=? ORDER BY id', [client.acctid])])

    def unchanged(self, client, act):
        """Something that changes nothing of the player, the news, the log or a setting; only where they may go and the kept page."""
        def stored():
            everything = self.everything(client)
            for name in ('allowednavs', 'restorepage', 'laston', 'lasthit', 'gentime', 'gentimecount', 'gensize', 'lastip', 'uniqueid'):
                everything['account'].pop(name)
            del everything['kept']
            everything['settings'] = [row for row in everything['settings'] if not row['setting'].startswith('fxe')]
            return everything
        before = stored()
        found = act()
        self.assertEqual(before, stored())
        return found

    # The search that meets an event -----------------------------------------------------------------------------------

    def test_a_search_opens_the_event_it_meets(self):
        me = self.hero('Meets')
        # The Dark Horse's title is its name, without "Something Special!" (maintenance task 65).
        for module, title in {**TITLES, HOST: 'The Forest', 'darkhorse': 'Dark Horse Tavern'}.items():
            with self.subTest(module=module):
                self.setting('fixture_event_host', 'links')
                self.meets(module)
                self.put(me.acctid, specialinc='', specialmisc='')
                before = self.row(me)
                request, (status, headers, body) = self.search(me)
                self.assertEqual((303, 'forest.php', ''), (status, headers['Location'], body))
                after = self.row(me)
                self.assertEqual({**{k: before[k] for k in KEEPS}, 'specialinc': 'module:' + module}, {**{k: after[k] for k in KEEPS}, 'specialinc': after['specialinc']})
                self.assertEqual({'forest.php', 'forest.php?op=search'}, self.allowed(me))
                body = self.page(me.request('forest.php'), 200, title)
                self.assertEqual(module == HOST, 'Something Special!' in shown(body))
                self.assertNotIn('Continue', shown(body))
                self.assertEqual([], self.searches(body))
                # The search's own form again: the same answer, nothing drawn, spent or saved again.
                again = self.unchanged(me, lambda: me.request(*request))
                self.assertEqual((303, 'forest.php'), (again[0], again[1]['Location']))
                # Drawn again, it is the same page.
                self.assertEqual(shown(body), shown(self.page(me.request('forest.php'), 200, title)))

    def test_gold_and_a_gem_are_found_by_the_search_itself(self):
        me = self.hero('Finds')
        for module, line in (('findgold', r'Fortune smiles on you and you find (\d+) gold!'), ('findgem', 'Fortune smiles on you and you find a gem!')):
            with self.subTest(module=module):
                self.clear_hooks()
                self.meets(module)
                forest = self.get(me, 'forest.php', 'The Forest')
                before = self.row(me)
                request, found = self.search(me, forest)
                body = self.page(found, 200, 'The Forest')
                after = self.row(me)
                said = self.ended(before, after, body, 'Something Special!')
                match = re.search(line, said)
                self.assertIsNotNone(match, said)
                if module == 'findgold':
                    self.assertEqual(int(before['gold']) + int(match[1]), int(after['gold']))
                    self.assertTrue(80 <= int(match[1]) <= 400)
                else:
                    self.assertEqual(int(before['gems']) + 1, int(after['gems']))
                self.assertEqual(before['turns'], after['turns'])
                ran = self.ran()
                self.assertEqual((1, 1, None), (ran['runevent_' + module], ran['collect-events'], ran.get('fxe_inside')))
                # The same press again: its page, marked late, and nothing more.
                status, _, again = self.unchanged(me, lambda: me.request(*request))
                self.assertEqual((409, shown(body)), (status, shown(again)))
        self.assertEqual(['found %d gold in the dirt' % (int(self.row(me)['gold']) - 1457), 'found a gem in the dirt'], self.tell(me)[1])

    def test_two_presses_at_once_on_the_search_that_finds_gold(self):
        me = self.hero('FindsTwice')
        self.meets('findgold')
        request = self.form(self.get(me, 'forest.php'), 'forest.php?op=search', type='')
        first, late = self.together(me, request, request)
        self.assertEqual((200, 409), (first[0], late[0]))
        paid = int(re.search(r'you find (\d+) gold', first[2])[1])
        self.assertEqual(1457 + paid, int(self.row(me)['gold']))
        self.assertEqual(1, len(self.tell(me)[1]))

    def test_a_search_or_a_choice_that_fails_halfway_changes_nothing(self):
        me = self.hero('FailsHalfway')
        for module, op, seed, refused in (('findgold', None, 1, 'gold <= 1457'), ('fairy', 'give', 1, 'gems >= 5'), ('goldmine', 'mine', 2, 'gold <= 1457'), ('glowingstream', 'drink', 4, 'alive = 1')):
            with self.subTest(module=module):
                self.put(me.acctid, specialinc='', gold=1457, gems=5, alive=1, hitpoints=73)
                self.meets(module)
                body = self.get(me, 'forest.php') if op is None else self.meet(me, module, TITLES[module])
                request = self.form(body, 'forest.php?op=search', type='') if op is None else self.form(body, 'forest.php?op=' + op)
                self.seed(seed)
                self.query(f"ALTER TABLE accounts ADD CONSTRAINT fixture_event_fails CHECK (login <> 'FailsHalfway' OR {refused})")
                try:
                    answered = self.unchanged(me, lambda: me.request(*request))
                finally:
                    self.query('ALTER TABLE accounts DROP CONSTRAINT fixture_event_fails')
                self.error_log.write_text('')
                body = self.page(answered, 500, 'The Forest')
                self.assertIn('Nothing was changed.', shown(body))
                self.assertIsNone(answer(body) or answer(body, True))
                # The way back is the event, or the forest, and a new press works.
                body = self.get(me, 'forest.php', TITLES[module] if op else 'The Forest')
                self.press(me, body, 'forest.php?op=' + (op or 'search'), **({} if op else {'type': ''}))
                self.assertEqual('', self.row(me)['specialinc'])

    def test_what_was_printed_before_an_event_stands_on_top_of_its_page(self):
        for module, title in (('findgold', 'The Forest'), ('fairy', 'A Fairy'), (HOST, 'The Forest')):
            with self.subTest(module=module):
                me = self.hero('Drunk' + module[:6], prefs=[('drinks', 'drunkeness', 60)])
                self.does('speaks')
                self.setting('fixture_event_host', 'links')
                self.put(me.acctid, specialinc='')
                forest = self.get(me, 'forest.php')
                self.meets(module)
                request, found = self.search(me, forest)
                self.assertLess(int(self.pref(me, 'drinks', 'drunkeness')), 60)
                body = self.page(found if module == 'findgold' else me.request('forest.php'), 200, title)
                heard = re.search(r'<div class="rz-shop-module rz-event-heard">(.*?)</div>', body, re.S)
                self.assertIsNotNone(heard, shown(body)[:400])
                self.assertIn("The fixture's forestsearch line.", words(heard[1]))
                self.assertGreater(len(words(heard[1])), len("The fixture's forestsearch line."), 'the line of sobering up')
                self.assertIn('<span class=\'colLtYellow\'>forestsearch</span>', heard[1])
                story = {'findgold': 'Fortune smiles', 'fairy': 'You encounter a fairy', HOST: "The host's event"}[module]
                self.assertLess(shown(body).index('forestsearch line.'), shown(body).index(story))
                if module != 'findgold':
                    # A reload says it again, and the event's end does not.
                    body = self.get(me, 'forest.php')
                    self.assertIn('forestsearch line.', shown(body))
                    if module == 'fairy':
                        _, body = self.press(me, body, 'forest.php?op=dont')
                        self.assertNotIn('forestsearch line.', shown(body))

    def test_a_module_that_changes_the_player_as_a_page_ends(self):
        """The first press works, whatever a module's footer hook changed after the page's words were made."""
        for column in ('gold', 'gems', 'turns'):
            self.setting('fixture_event_late', column)
            for module, op in (('fairy', 'give'), ('foilwench', 'dont'), ('glowingstream', 'nodrink'), ('goldmine', 'mine'), ('crazyaudrey', 'play')):
                with self.subTest(module=module, column=column):
                    me = self.hero(f'Late{column}{module[:5]}')
                    self.does('late')
                    body = self.begin(me, module)
                    before, after, page = self.choose(me, body, op, 2)
                    self.assertEqual('', after['specialinc'])
        me = self.hero('LateVisits', prefs=[])
        self.setting('fixture_event_late', 'gold')
        body = self.get(me, OUTHOUSE)
        _, body = self.press(me, body, OUTHOUSE + '&op=pay')
        self.press(me, body, OUTHOUSE + '&op=washpay')
        self.module('crazyaudrey', villagepercent=100)
        _, body = self.press(me, self.get(me, 'village.php'), AUDREY + 'pet')
        self.press(me, self.page(me.request(AUDREY + 'baskets')), AUDREY + 'play')
        self.press(me, self.get(me, 'inn.php'), SETH)

    # The events' pages ------------------------------------------------------------------------------------------------

    def test_each_event_is_its_story_and_two_presses(self):
        me = self.hero('Pages')
        gem = lambda count: ('You have ' + (str(count) if count else 'none'))  # noqa: E731
        for gems, turns in ((5, 60), (1, 1), (0, 0)):
            fight = 'Takes 1 forest fight' if turns else 'No forest fights left'
            pages = {
                'fairy': (['You encounter a fairy in the forest.', '"Give me a gem!" she demands.', 'What do you do?'],
                          [('Give Her a Gem ' + gem(gems), 'give', 'G', True, 'Give Her a Gem, ' + gem(gems)), ("Don't Give Her a Gem", 'dont', 'D', False, "Don't Give Her a Gem")]),
                'foilwench': (['You are seeking prey in the forest when you stumble across a strange hut.', 'Ducking inside, you are met by the grizzled face of a battle-hardened old woman.',
                               '"Greetings Rowan, I am Foilwench, master of all."', '"Master of all?" you inquire.', '"Yes, master of all. All the skills are mine to control, and to teach."',
                               '"Yours to teach?" you query.', 'The old woman sighs, "Yes, mine to teach. I will teach you how to advance in Mystical Powers on two conditions."',
                               '"Two conditions?" you repeat inquisitively.', '"Yes. First, you must give me a gem, and second you must stop repeating what I say in the form of a question!"',
                               '"A gem!" you state definitively.', '"Well... I guess that wasn\'t a question. So how about that gem?"'],
                              [('Give Her a Gem ' + gem(gems), 'give', 'G', True, 'Give Her a Gem, ' + gem(gems)), ("Don't Give Her a Gem", 'dont', 'D', False, "Don't Give Her a Gem")]),
                'glowingstream': (['You discover a small stream of faintly glowing water that babbles over round pure white stones.', 'You can sense a magical power in the water.',
                                   'Drinking this water may yield untold powers, or it may result in crippling disability.', 'Do you wish to take a drink?'],
                                  [('Drink', 'drink', 'D', True, 'Drink'), ("Don't Drink", 'nodrink', 'O', False, "Don't Drink")]),
                'goldmine': (['You found an old abandoned mine in the depths of the forest.', 'There is some old mining equipment nearby.',
                              'As you look around you realize that this is going to be a lot of work.', 'So much so in fact that you will lose a forest fight for the day if you attempt it.',
                              'Looking around a bit more, you do notice what looks like evidence of occasional cave-ins in the mine.'],
                             [('Mine for Gold ' + fight, 'mine', 'M', True, 'Mine for Gold, ' + fight), ('Back to the Forest', 'no', 'B', False, 'Back to the Forest')]),
                'crazyaudrey': (AUDREYS_STORY, [('Play Her Game', 'play', 'P', True, 'Play Her Game'), ('Run Away', 'run', 'R', False, 'Run Away')]),
            }
            for module, (story, choices) in pages.items():
                with self.subTest(module=module, gems=gems):
                    body = self.begin(me, module, gems=gems, turns=turns)
                    self.assertEqual([(said, 'forest.php?op=' + op, key, gold, label) for said, op, key, gold, label in choices], bar(body))
                    self.assertEqual(' '.join(story), shown(body)[:len(' '.join(story))])
                    self.assertEqual(''.join(said for said, *_ in choices), shown(body)[len(' '.join(story)):].strip())
                    self.assertIsNone(wayout(body))
                    self.assertNotIn('class="rz-nav"', body)
                    self.assertNotIn('Something Special!', body)
                    # Both choices share one token, and the page lets the player go nowhere else.
                    self.assertEqual(1, len(set(re.findall(r'name="action_token" value="([a-f0-9]{64})"', body))))
                    self.assertEqual({'forest.php?op=' + op for _, op, *_ in choices}, self.allowed(me) - {'forest.php'})
                    # A color of the story's is gone; a name keeps its own.
                    self.assertNotRegex(content(body), r"class='col(?!LtGreen'>Foil|LtWhite'>wench)")
        # Her verses keep their lines.
        self.assertRegex(content(body), r'have I three,<br>\s*Four kittens inside each there do be\.</p>')

    def test_a_reload_and_every_address_draw_the_event_and_pay_nothing(self):
        me = self.hero('Reloads')
        for module, ops in OPS.items():
            with self.subTest(module=module):
                body = self.begin(me, module)
                for op in ('', *ops):
                    for seed in (1, 2, 4):
                        self.seed(seed)
                        again = self.unchanged(me, lambda: self.get(me, 'forest.php?op=' + op if op else 'forest.php', TITLES[module]))
                        self.assertEqual(shown(body), shown(again))
                # The event is the same one however often it is drawn: the first page's own form works.
                self.press(me, body, 'forest.php?op=' + ops[1])
                self.assertEqual('', self.row(me)['specialinc'])

    # How each ends ----------------------------------------------------------------------------------------------------

    def test_the_fairys_ends(self):
        me = self.hero('Fairys')
        give = ('You give the fairy one of your hard-earned gems. She looks at it, squeals with delight, and promises a gift in return. She hovers over your head, sprinkles golden fairy dust down on you '
                'before flitting away. You discover that... ')
        for seed, said in ((1, 'You receive an extra forest fight!'), (2, 'You feel perceptive and notice TWO gems nearby!'), (4, 'Your maximum hitpoints are permanently increased by 1!'), (7, 'You gain a level in Mystical Powers')):
            with self.subTest(seed=seed):
                before, after, page = self.choose(me, self.begin(me, 'fairy', gems=5, turns=60), 'give', seed)
                self.assertIn('A Gift from the Fairy ' + give + said, self.ended(before, after, page, 'A Gift from the Fairy'))
        self.module('fairy', fftoaward=3, hptoaward=4, carrydk=0)
        for seed, said, change in ((1, 'You receive 3 extra forest fights!', ('turns', 3)), (4, 'Your maximum hitpoints are temporarily increased by 4!', ('maxhitpoints', 4))):
            before, after, page = self.choose(me, self.begin(me, 'fairy', gems=1), 'give', seed)
            self.assertIn(said, self.ended(before, after, page, 'A Gift from the Fairy'))
            self.assertEqual((int(before[change[0]]) + change[1], 0), (int(after[change[0]]), int(after['gems'])))
        # No gem: a forest fight is lost, and one that is not there is not (until maintenance task 64 that was an error).
        for turns in (2, 1, 0):
            before, after, page = self.choose(me, self.begin(me, 'fairy', gems=0, turns=turns), 'give')
            said = self.ended(before, after, page, 'Angry Red Fairy Dust', True)
            self.assertIn('when you open your purse, you discover that you have none. The tiny fairy floats before you', said)
            self.assertIn('Having had enough of your mumblings, she sprinkles some angry red fairy dust on you. Your vision blacks out', said)
            self.assertIn('you lose time for a forest fight.', said)
            self.assertEqual(max(0, turns - 1), int(after['turns']))
        for gems, said in ((5, 'Not wanting to part with one of your precious precious gems, you swat the tiny creature to the ground and walk away.'),
                           (0, 'Not having any gems to part with, you swat the tiny creature to the ground and walk away.')):
            before, after, page = self.choose(me, self.begin(me, 'fairy', gems=gems), 'dont')
            self.assertEqual('You Walk Away ' + said, self.ended(before, after, page, 'You Walk Away'))
            self.assertEqual([], self.changed(before, after))

    def test_foilwenchs_ends(self):
        me = self.hero('Wench')
        skill = int(self.pref(me, 'specialtymysticpower', 'skill'))
        before, after, page = self.choose(me, self.begin(me, 'foilwench', gems=2), 'give')
        said = self.ended(before, after, page, 'A Slip of Parchment')
        self.assertIn('You give Foilwench a gem, and she hands you a slip of parchment with instructions on how to advance in your specialty. You study it intensely, shred it up, and eat it lest '
                      'infidels get ahold of the information. Foilwench sighs... "You didn\'t have to eat it... Oh well, now be gone from here!" You gain a level in Mystical Powers to 10!', said)
        self.assertEqual((1, skill + 1), (int(after['gems']), int(self.pref(me, 'specialtymysticpower', 'skill'))))
        before, after, page = self.choose(me, self.begin(me, 'foilwench', gems=0), 'give')
        self.assertEqual('She Throws You Out You hand over your imaginary gem. Foilwench stares blankly back at you. "Come back when you have a real gem you simpleton." "Simpleton?" you ask. '
                         'With that, Foilwench throws you out.', self.ended(before, after, page, 'She Throws You Out'))
        self.assertEqual(skill + 1, int(self.pref(me, 'specialtymysticpower', 'skill')))
        before, after, page = self.choose(me, self.begin(me, 'foilwench', gems=5), 'dont')
        self.assertEqual('You Stomp Away You inform Foilwench that if she would like to get rich, she will have to do so on her efforts, and stomp away.', self.ended(before, after, page, 'You Stomp Away'))

    def test_foilwench_to_a_player_with_no_specialty_ends_at_once(self):
        me = self.hero('NoDirection')
        self.query("DELETE FROM module_userprefs WHERE modulename='specialtymysticpower' AND userid=?", [me.acctid])
        self.put(me.acctid, specialinc='module:foilwench', specialty='')
        body = self.get(me, 'forest.php', "Foilwench's Hut")
        self.assertEqual(['You have no direction in the world, you should rest and make some important decisions about your life.'], tale(body))
        self.assertIsNone(answer(body))
        self.assertEqual(('', []), (self.row(me)['specialinc'], bar(body)))
        self.assertEqual(['', 'slum', 'thrill'], self.searches(body))

    STREAM = 'Knowing that the water could yield deadly results, you decide to take your chances. Kneeling down at the edge of the stream, you take a long hard draught from the cold stream. You feel a warmth growing out from your chest...'
    COLD = ('It is followed by a dreadful clammy cold. You stagger and claw at your breast as you feel what you imagine to be the hand of the reaper placing its unbreakable grip on your heart.',
            'You collapse by the edge of the stream, only just now noticing that the stones you observed before were actually the bleached skulls of other adventurers as unfortunate as you.',
            'Your breath comes shallower and less and less frequently as warm sunshine splashes on your face, in sharp contrast to the void taking residence in your heart.')

    def test_the_streams_six_ends(self):
        me = self.hero('Streams')
        good = [(15, 'You Feel Invigorated!', 'You feel INVIGORATED! Your hitpoints have been restored to full, and you feel the energy for another turn in the forest.'),
                (8, 'You Feel Perceptive!', 'You feel PERCEPTIVE! You notice something glittering under one of the pebbles that line the stream. You find a GEM!'),
                (1, 'You Feel Energetic!', 'You feel ENERGETIC! You receive an extra forest fight!'), (2, 'You Feel Healthy!', 'You feel HEALTHY! Your hitpoints have been restored to full.')]
        for seed, headline, said in good:
            for hitpoints in (1, 96, 130):
                with self.subTest(headline=headline, hitpoints=hitpoints):
                    before, after, page = self.choose(me, self.begin(me, 'glowingstream', hitpoints=hitpoints, turns=0), 'drink', seed)
                    self.assertIn(f'{headline} {self.STREAM} {said}', self.ended(before, after, page, headline))
        for turns, hitpoints in ((3, 73), (0, 5), (0, 1)):
            before, after, page = self.choose(me, self.begin(me, 'glowingstream', hitpoints=hitpoints, turns=turns), 'drink', 5)
            said = self.ended(before, after, page, 'You Narrowly Avoid Death', True)
            self.assertIn('You Narrowly Avoid Death You narrowly avoid death, you lose a forest fight, and most of your hitpoints.', said)
            self.assertNotIn('Kneeling down', said)
            self.assertEqual((max(0, turns - 1), min(hitpoints, 10)), (int(after['turns']), int(after['hitpoints'])))
            story = ' '.join(tale(page))
            for line in (self.STREAM, *self.COLD, 'As you exhale your last breath, you distantly hear a tiny giggle. You find the strength to open your eyes', 'it flits off.'):
                self.assertIn(line, story)
            self.assertLess(page.index('rz-also-two'), page.index('rz-cavetale'))
        before, after, page = self.choose(me, self.begin(me, 'glowingstream', turns=7), 'nodrink')
        self.assertEqual('You Let It Be Fearing the dreadful power in the water, you decide to let it be, and return to the forest.', self.ended(before, after, page, 'You Let It Be'))
        # Death: the gold, the gems and the experience stay, and the two ways are a lost fight's.
        before, after, page = self.choose(me, self.begin(me, 'glowingstream', turns=7), 'drink', 4)
        self.assertEqual((0, 0), (int(after['alive']), int(after['hitpoints'])))
        said = self.ended(before, after, page, 'You Have Died', True)
        self.assertRegex(said, r'\AYou Have Died You have died due to the foul power of the stream\. As the woodland creatures know the danger of this place, none are here to scavenge from your corpse, thus '
                               r"you may keep your gold\. The life lesson learned here balances any experience you would have lost\. You may continue playing again tomorrow\. That's in \d+h \d+m\.")
        self.assertIn(self.COLD[0], ' '.join(tale(page)))
        self.assertLess(page.index('rz-next-ways'), page.index('rz-cavetale'))
        self.assertEqual(['%s encountered strange powers in the forest, and was not seen again.'], self.tell(me)[0])
        self.assertTrue({'shades.php', 'news.php'} <= self.allowed(me))

    def mount(self, name, enter=0, dies=0, saves=0, **messages):
        self.query("INSERT INTO mounts (mountname,mountcategory,mountbuff) VALUES (?,'Fixture','a:0:{}')", [name])
        ident = int(self.query('SELECT MAX(mountid) AS n FROM mounts')[0]['n'])
        self.addCleanup(lambda: self.query('DELETE FROM mounts WHERE mountid=?', [ident]))
        for setting, value in {'entermine': enter, 'dieinmine': dies, 'saveplayer': saves, **messages}.items():
            self.query('INSERT INTO module_objprefs (modulename,objtype,objid,setting,value) VALUES (?,?,?,?,?)', ['goldmine', 'mounts', ident, setting, str(value)])
        return ident

    PICK = 'You pick up the mining equipment and start mining for gold and gems...'
    CAVE = ('After a lot of hard work you believe you have spotted a huge gem and some gold.', 'Anxious to be rich, you rear back and slam the pick home',
            'Unfortunately, you are quickly done in.', 'Your over-exuberant hit caused a massive cave in.')

    def test_the_mines_seven_ends(self):
        me = self.hero('Mines')
        self.module('goldmine', alwaystether=0, percentgoldloss=20, percentgemloss=40)
        self.module('racehuman', minedeathchance=90)
        for seed, headline, lost, said in (
                (6, 'Worthless Stones and One Skull', True, 'After a few hours of hard work you have only found worthless stones and one skull...'),
                (2, 'You Find Gold!', False, r'After a few hours of hard work, you find \d+ gold!'), (4, 'You Find Gems!', False, 'After a few hours of hard work, you find 2 gems!'),
                (13, 'You Find a Gem!', False, 'After a few hours of hard work, you find 1 gem!'),
                (24, 'The Mother Lode!', False, r'You have found the mother lode! After a few hours of hard work, you find \d+ gems and \d+ gold!')):
            with self.subTest(headline=headline):
                before, after, page = self.choose(me, self.begin(me, 'goldmine', turns=1, gold=1000, gems=5), 'mine', seed)
                self.assertRegex(self.ended(before, after, page, headline, lost), re.escape(headline + ' ' + self.PICK) + ' ' + said + ' You lose one forest fight while digging.')
                self.assertEqual(0, int(after['turns']))
        before, after, page = self.choose(me, self.begin(me, 'goldmine', turns=0), 'mine', 2)
        self.assertEqual('Too Tired to Mine You are too tired to mine anymore..', self.ended(before, after, page, 'Too Tired to Mine'))
        before, after, page = self.choose(me, self.begin(me, 'goldmine', turns=4), 'no', 2)
        self.assertEqual("You Leave the Old Mine Behind You decide you don't have time for this slow way to gain gold and gems, and so leave the old mine behind and go on your way...",
                         self.ended(before, after, page, 'You Leave the Old Mine Behind'))
        # The cave-in: its tale under what to do next, what it did in the answer.
        before, after, page = self.choose(me, self.begin(me, 'goldmine', turns=4, gold=1000, gems=5), 'mine', 1)
        said = self.ended(before, after, page, 'Crushed Under a Ton of Rock', True)
        self.assertRegex(said, r'You have been crushed under a ton of rock\. Perhaps the next adventurer will recover your body and bury it properly\. At least you learned something about mining from this '
                               r"experience and have gained 508 experience\. You may continue to play tomorrow That's in \d+h \d+m\. 200 gold and 2 gems were lost when you were buried!")
        self.assertEqual([0, 0, 800, 3, 5583], [int(after[name]) for name in ('alive', 'hitpoints', 'gold', 'gems', 'experience')])
        for line in (self.PICK, *self.CAVE):
            self.assertIn(line, ' '.join(tale(page)))
            self.assertNotIn(line, said)
        self.assertLess(page.index('rz-next-ways'), page.index('rz-cavetale'))
        self.assertEqual(['%s was completely buried after becoming greedy digging in the mines.'], self.tell(me)[0])
        # A race that never dies in a mine gets away with its own words.
        self.module('racehuman', minedeathchance=0)
        self.put(me.acctid, lastnewday=self.today)
        before, after, page = self.choose(me, self.begin(me, 'goldmine', turns=4), 'mine', 1)
        said = self.ended(before, after, page, 'A Close Call', True)
        self.assertIn('Your close call scared you so badly that you cannot face any more opponents today.', said)
        self.assertEqual((1, 0), (int(after['alive']), int(after['turns'])))
        self.assertIn(self.CAVE[3], ' '.join(tale(page)))
        # The dwarf's own, a race that is safer in one.
        self.module('racedwarf', minedeathchance=0)
        self.put(me.acctid, race='Dwarf')
        before, after, page = self.choose(me, self.begin(me, 'goldmine', turns=4), 'mine', 1)
        self.assertIn('A Close Call Fortunately your dwarven skill let you escape unscathed. Your close call scared you', self.ended(before, after, page, 'A Close Call', True))

    def test_the_mine_with_a_mount(self):
        me = self.hero('Mounted')
        self.module('racehuman', minedeathchance=90)
        ways_ = {'tethered': (0, 0, 0, False, True, 'Fortunately you left {} tethered outside. You know that it is trained to return to the village.'),
                 'escapes': (100, 0, 0, False, True, '{} managed to escape being crushed. You know that it is trained to return to the village.'),
                 'dies': (100, 100, 0, False, False, "{}'s bones were buried right alongside yours."),
                 'saves': (100, 0, 100, True, True, '{} managed to drag you to safety in the nick of time!')}
        self.module('goldmine', alwaystether=0)
        for what, (enter, dies, saves, alive, kept, said) in ways_.items():
            with self.subTest(what=what):
                ident = self.mount('`^Rusty `&<b>"100% %s', enter, dies, saves)
                mount = 'Rusty <b>"100% %s'
                body = self.begin(me, 'goldmine', turns=4, hashorse=ident)
                self.assertNotIn(mount, shown(body))
                before, after, page = self.choose(me, body, 'mine', 47)
                box = self.ended(before, after, page, 'A Close Call' if alive else 'Crushed Under a Ton of Rock', True)
                self.assertRegex(box, re.escape(said).replace(r'\{\}', '[Yy]our ' + re.escape(mount)))
                self.assertEqual((int(alive), ident if kept else 0), (int(after['alive']), int(after['hashorse'])))
                self.assertEqual(not enter, 'too small for' in ' '.join(tale(page)))
                self.assertNotIn('<b>"100', content(page))
        # A host's own words for each, where the mount's settings have them.
        ident = self.mount('Mule', 0, 0, 0, tethermsg='`2The mule waits, 100% bored.')
        _, _, page = self.choose(me, self.begin(me, 'goldmine', turns=4, hashorse=ident), 'mine', 2)
        self.assertIn('The mule waits, 100% bored. ' + self.PICK, shown(page))

    def baskets(self, body):
        block = re.search(r'<ol class="rz-baskets">(.*?)</ol>', body, re.S)
        return [] if not block else [(re.sub(r'\?.*', '', image).rsplit('/', 1)[-1], alt, words(name)) for image, alt, name in re.findall(r'<li><img src="([^"]+)" alt="([^"]*)"[^>]*><b>(.*?)</b></li>', block[1], re.S)]

    AUDREYS = {'Two Alike!': (4, 'Garr, you crazy {0}, what do you know? Why I ought to paint you all different colors!" Despite her threatening words, Crazy Audrey pets the {1} on her shoulder and places it back in the '
                              'basket, before giving you your salve, which you rub all over your toes. You gain a forest fight!'),
               'Three Alike!': (28, 'Argh, you are ALL very bad {0}!" shouts Crazy Audrey before hugging her shoulder {1} and putting it back in the basket. "Because my {0} all were alike, I grant you TWO salves." You rub '
                                'the salves on your toes. You gain TWO forest fights!'),
               'Hedgehogs!': (65, 'Hedgehogs? HEDGEHOGS?? Hahahahaha, HEDGEHOGS!!!!" shouts Crazy Audrey as she snatches them up in glee and runs cheering into the {2}. You notice that she has dropped a full BAG of those '
                              'wonderful salves. You gain FIVE forest fights!'),
               'No Two Alike': (1, 'Well done my pretties!" shouts Crazy Audrey. Just then her shoulder-mounted {1} leaps at you. In fending it off, you lose some energy. Finally it hops back in its basket and all is '
                                'quiet. Crazy Audrey cackles quietly and looks at you. You lose a forest fight!')}
    COLORS = {'calico.svg': 'Calico', 'tiger.svg': 'Tiger', 'ginger.svg': 'Ginger', 'white.svg': 'White', 'hedgehog.svg': 'Hedgehog!'}

    def test_audreys_four_ends(self):
        me = self.hero('Audreys')
        host = {'animal': '`QDrag`qon`@, <i>"5% %s"</i>', 'animals': 'Dragons', 'lanimal': '`Qdrag`qon <i>"5% %s"</i>', 'lanimals': 'dra%gons', 'sound': 'ro%sar'}
        for animal in ({}, host):
            self.module('crazyaudrey', **animal)
            many, one = ('dra%gons', 'dragon <i>"5% %s"</i>') if animal else ('kittens', 'kitten')
            for headline, (seed, said) in self.AUDREYS.items():
                with self.subTest(headline=headline, host=bool(animal)):
                    body = self.begin(me, 'crazyaudrey', turns=3)
                    before, after, page = self.choose(me, body, 'play', seed)
                    box = self.ended(before, after, page, headline, headline == 'No Two Alike')
                    self.assertEqual(f'{headline} "' + said.format(many, one, 'forest'), box[:len(headline) + 2 + len(said.format(many, one, 'forest'))])
                    drawn = self.baskets(page)
                    self.assertEqual(3, len(drawn))
                    self.assertEqual({''}, {alt for _, alt, _ in drawn})
                    names = [name for _, _, name in drawn]
                    self.assertEqual({'Two Alike!': 2, 'Three Alike!': 1, 'Hedgehogs!': 1, 'No Two Alike': 3}[headline], len(set(names)))
                    if animal:
                        self.assertEqual(['hedgehog.svg' if name == 'Hedgehog!' else 'other.svg' for name in names], [image for image, _, _ in drawn])
                        self.assertNotIn('<i>"5%', page)
                    else:
                        self.assertEqual(names, [self.COLORS[image] for image, _, _ in drawn])
                    # They stand in the order she thumped them, and her three thumps are the page's tale.
                    story = ' '.join(tale(page))
                    kind = (lambda name: '' if name == 'Hedgehog!' else ' ' + one)
                    for thump, name in zip(("she thumps the first basket on the lid. A {} peeks its head out.", "then thumps the second basket on the lid, and a {} peeks its head out.",
                                            "She thumps the third basket on the lid, and a {} hops out and bounds up to Crazy Audrey's shoulder."), names):
                        self.assertIn(thump.format(name + kind(name)), story)
                    self.assertLess(page.index('rz-baskets'), page.index('class="rz-answer'))
                    self.assertLess(page.index('rz-also-two'), page.index('rz-cavetale'))
        self.query("DELETE FROM module_settings WHERE modulename='crazyaudrey'")
        # With no forest fight a charm point goes, and with no charm nothing does.
        for charm in (2, 0):
            before, after, page = self.choose(me, self.begin(me, 'crazyaudrey', turns=0, charm=charm), 'play', 1)
            box = self.ended(before, after, page, 'No Two Alike', True)
            self.assertIn('In fending it off, you get a nasty scratch along one side of your face.', box)
            self.assertIn('You lose a charm point!', box)
            self.assertEqual((0, max(0, charm - 1)), (int(after['turns']), int(after['charm'])))
        before, after, page = self.choose(me, self.begin(me, 'crazyaudrey'), 'run', 1)
        self.assertEqual('You Run, Very Quickly You run, very quickly, away from this mad woman.', self.ended(before, after, page, 'You Run, Very Quickly'))
        self.assertEqual([], self.baskets(page))

    # On the road --------------------------------------------------------------------------------------------------------

    def trip(self, client, module):
        """A trip from the capital that meets an event: the request, and what it was answered."""
        self.query("DELETE FROM module_userprefs WHERE modulename='cities' AND userid=? AND setting IN ('paidcost','destination','traveltoday')", [client.acctid])
        self.meets(module)
        address = ROAD + '&op=travel&city=Qexelcrag'
        request = self.form(self.get(client, address), address)
        for seed in range(1, 30):
            self.seed(seed)
            found = client.request(*request)
            if found[0] != 302:
                return request, found
            self.put(client.acctid, location='Degolburg')
            self.query("DELETE FROM module_userprefs WHERE modulename='cities' AND userid=? AND setting IN ('paidcost','destination','traveltoday')", [client.acctid])
            request = self.form(self.get(client, address), address)
        self.fail('no trip meets an event')

    def test_events_on_the_road(self):
        for module in ('findgold', 'findgem', 'glowingstream'):
            with self.subTest(module=module):
                me = self.hero('Road' + module[:8], location='Degolburg')
                self.does('speaks')
                before = self.row(me)
                self.clear_hooks()
                request, found = self.trip(me, module)
                if module == 'glowingstream':
                    self.assertEqual((303, ROAD), (found[0], found[1]['Location']))
                    self.assertEqual('module:glowingstream', self.row(me)['specialinc'])
                    again = self.unchanged(me, lambda: me.request(*request))
                    self.assertEqual((303, ROAD), (again[0], again[1]['Location']))
                    body = self.page(me.request(ROAD), 200, 'A Glowing Stream')
                    self.assertEqual([('Drink', ROAD + '&op=drink', 'D'), ("Don't Drink", ROAD + '&op=nodrink', 'O')], [way[:3] for way in bar(body)])
                    self.assertIsNone(wayout(body))
                    # Its two choices, and the trip's own address, for that form alone.
                    self.assertEqual({ROAD + '&op=drink', ROAD + '&op=nodrink', ROAD, ROAD + '&op=travel&city=Qexelcrag'}, self.allowed(me) | {ROAD})
                    before = self.row(me)
                    request, (status, _, page) = (lambda r: (r, me.request(*r)))((self.seed(1), self.form(body, ROAD + '&op=drink'))[1])
                    page = self.page((status, None, page), 200, 'A Glowing Stream')
                    self.assertIn('You receive an extra forest fight!', self.ended(before, self.row(me), page, 'You Feel Energetic!', road=True))
                else:
                    page = self.page(found, 200)
                    after = self.row(me)
                    self.assertIn('Fortune smiles on you', self.ended(before, after, page, 'Something Special!', road=True))
                    self.assertEqual((1, None), (self.ran()['runevent_' + module], self.ran().get('fxe_inside')))
                    self.assertEqual(before['turns'], after['turns'])
                late = self.unchanged(me, lambda: me.request(*request))
                self.assertEqual((409, shown(page)), (late[0], shown(late[2])))
                # The journey goes on, free, and arrives.
                self.meets('')
                self.module('cities', travelspecialchance=0, dangerchance=0, safechance=0)
                address, fields = self.form(self.page(me.request(ROAD + '&op=continue')), ROAD + '&op=continue')
                self.assertEqual(302, me.request(address, fields)[0])
                self.assertEqual('Qexelcrag', self.row(me)['location'])
                self.module('cities', travelspecialchance=100, dangerchance=100, safechance=100)
        # Death by the stream on the road.
        me = self.hero('RoadDeath', location='Degolburg')
        self.trip(me, 'glowingstream')
        body = self.page(me.request(ROAD), 200, 'A Glowing Stream')
        before, after, page = self.choose(me, body, 'drink', 4, ROAD + '&')
        self.ended(before, after, page, 'You Have Died', True)

    # What guards them ---------------------------------------------------------------------------------------------------

    def test_a_choice_goes_once(self):
        """Pressed twice, twice at once, and both choices at once: one of them acts."""
        for module, (first, second) in OPS.items():
            with self.subTest(module=module):
                me = self.hero('Once' + module[:6])
                body = self.begin(me, module)
                request = self.form(body, 'forest.php?op=' + first)
                self.seed(2)
                status, _, page = me.request(*request)
                self.assertEqual(200, status)
                late = self.unchanged(me, lambda: me.request(*request))
                self.assertEqual((409, shown(page)), (late[0], shown(late[2])))
                # The other choice's form, whose token that press spent: the same page.
                late = self.unchanged(me, lambda: me.request(*self.form(body, 'forest.php?op=' + second)))
                self.assertEqual((409, shown(page)), (late[0], shown(late[2])))
                for both in ((first, first), (first, second)):
                    log = len(self.tell(me)[1])
                    self.put(me.acctid, turns=60, gems=5)
                    body = self.begin(me, module)
                    before = self.row(me)
                    answers = self.together(me, *[self.form(body, 'forest.php?op=' + op) for op in both])
                    self.assertEqual([200, 409], [found[0] for found in answers])
                    self.assertEqual(shown(answers[0][2]), shown(answers[1][2]))
                    page = answers[0][2]
                    box = answer(page) or answer(page, True)
                    self.assertEqual(self.changed(before, self.row(me)), gains(box))
                    self.assertLessEqual(len(self.tell(me)[1]) - log, 2)

    def test_a_form_that_is_not_this_events_does_nothing(self):
        me = self.hero('OtherForms')
        for module, (first, second) in OPS.items():
            with self.subTest(module=module):
                old = self.form(self.begin(me, module), 'forest.php?op=' + first)
                self.press(me, self.get(me, 'forest.php'), 'forest.php?op=' + second)
                # An earlier event's form while a later one of the same kind waits: refused, with the way back to it.
                body = self.begin(me, module)
                self.allow(me.acctid, old[0])
                refused = self.page(self.unchanged(me, lambda: me.request(*old)), 409)
                self.assertIn('That action has expired. Nothing was changed.', shown(refused))
                self.assertRegex(refused, r'href="forest\.php[^"]*"')
                body = self.get(me, 'forest.php', TITLES[module])
                # A form of another event.
                other = 'fairy' if module != 'fairy' else 'glowingstream'
                form = self.form(body, 'forest.php?op=' + first)
                self.begin(me, other)
                self.allow(me.acctid, form[0])
                answered = self.unchanged(me, lambda: me.request(*form))
                self.assertIn(answered[0], (400, 409))
                self.get(me, 'forest.php', TITLES[other])
                # With no event at all.
                self.put(me.acctid, specialinc='')
                self.allow(me.acctid, form[0])
                answered = self.unchanged(me, lambda: me.request(*form))
                self.assertEqual(409, answered[0])
                self.get(me, 'forest.php', 'The Forest')

    def test_another_players_form_and_another_sign_in(self):
        me, other = self.hero('SignsIn'), self.hero('SignsInToo')
        self.begin(me, 'fairy')
        mine = self.form(self.begin(me, 'fairy'), 'forest.php?op=give')
        theirs = self.form(self.begin(other, 'fairy'), 'forest.php?op=give')
        self.allow(me.acctid, 'forest.php?op=give')
        self.assertEqual(403, self.unchanged(me, lambda: me.request(*theirs))[0])
        self.page(self.unchanged(me, lambda: me.request(mine[0], {**mine[1], 'action_token': theirs[1]['action_token']})), 409)
        # Left and signed in again: the event waits, is drawn, and its new form works; the old one does nothing.
        for module, (first, _) in OPS.items():
            with self.subTest(module=module):
                old = self.form(self.begin(me, module), 'forest.php?op=' + first)
                again, status, _ = self.sign_in('SignsIn', fights.PASSWORD)
                self.assertEqual(303, status)
                again.acctid = me.acctid
                body = self.get(again, 'forest.php', TITLES[module])
                self.allow(me.acctid, old[0])
                self.assertIn(self.unchanged(me, lambda: again.request(old[0], {**old[1]}))[0], (403, 409))
                body = self.get(again, 'forest.php', TITLES[module])
                self.press(again, body, 'forest.php?op=' + first)
                self.assertEqual('', self.row(me)['specialinc'])
                me = again

    def test_gold_or_a_gem_that_waits_has_one_button(self):
        """Stored by the version before this, or started by a developer: a GET never pays it."""
        me = self.hero('Waiting')
        for module in ('findgold', 'findgem'):
            with self.subTest(module=module):
                self.put(me.acctid, specialinc='module:' + module)
                for _ in range(2):
                    body = self.unchanged(me, lambda: self.get(me, 'forest.php', 'The Forest'))
                self.assertEqual('Something Special! Look Closer', shown(body))
                self.assertEqual([('Look Closer', 'forest.php?op=', 'L', True, 'Look Closer')], bar(body))
                before, after, page = self.choose(me, body, '', 3)
                self.assertIn('Fortune smiles on you', self.ended(before, after, page, 'Something Special!'))

    def test_a_changed_account_a_module_turned_off_and_a_bad_mine(self):
        me = self.hero('Changes')
        # The gold and the gems changed between the page and the press: what is there then counts.
        body = self.begin(me, 'fairy', gems=5)
        self.put(me.acctid, gems=0, gold=3)
        before, after, page = self.choose(me, body, 'give', 1)
        self.ended(before, after, page, 'Angry Red Fairy Dust', True)
        # Its module turned off while it waits: neither a press nor its page pays anything, the way out is the village, and the
        # event goes on when the module is on again.
        for module, (first, _) in OPS.items():
            with self.subTest(module=module):
                request = self.form(self.begin(me, module), 'forest.php?op=' + first)
                self.query('UPDATE modules SET active=0 WHERE modulename=?', [module])
                try:
                    for press in (lambda: me.request(*request), lambda: self.get(me, 'forest.php', status=403)):
                        found = self.unchanged(me, press)
                        body = self.page(found, 403) if isinstance(found, tuple) else found
                        self.assertIn('Event unavailable.', shown(body))
                        self.assertRegex(content(body), r'href="village\.php[^"]*"')
                        self.allow(me.acctid, request[0])
                    self.assertEqual('module:' + module, self.row(me)['specialinc'])
                finally:
                    self.query('UPDATE modules SET active=1 WHERE modulename=?', [module])
                self.press(me, self.get(me, 'forest.php', TITLES[module]), request[0])
                self.assertEqual('', self.row(me)['specialinc'])
        # What decides the mine changed: the old form is refused, back to the mine, whose new form works.
        self.put(me.acctid, turns=5)
        body = self.begin(me, 'goldmine')
        self.module('goldmine', percentgoldloss=77)
        refused = self.page(self.unchanged(me, lambda: me.request(*self.form(body, 'forest.php?op=mine'))), 409)
        self.assertEqual('forest.php', re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(re.search(r'<a [^>]*href="(forest\.php[^"]*)"', refused)[1])))
        self.press(me, self.get(me, 'forest.php', 'An Old Mine'), 'forest.php?op=no')

    def test_an_events_address_when_none_waits(self):
        me = self.hero('NoEvent')
        for op in sorted({op for ops in OPS.values() for op in ops}):
            with self.subTest(op=op):
                body = self.unchanged(me, lambda: self.get(me, 'forest.php?op=' + op, 'The Forest'))
                self.assertEqual(['', 'slum', 'thrill'], self.searches(body))
                self.page(me.request('forest.php'), 200, 'The Forest') if 'forest.php' in self.allowed(me) else None
        self.journey(me)
        for op in ('drink', 'nodrink'):
            body = self.unchanged(me, lambda: self.get(me, ROAD + '&op=' + op))
            self.assertIn('Continue your journey', shown(body))

    # A host's own event ----------------------------------------------------------------------------------------------------

    PLACES = {'forest': ('forest.php', 'forest.php?', 'The Forest', 'forest'), 'road': (ROAD, ROAD + '&', None, 'travel'), 'graveyard': ('graveyard.php', 'graveyard.php?', 'The Graveyard', 'graveyard')}

    def host(self, place, kind):
        """A search or a trip that meets the host's event of this kind: the player, the event's page."""
        self.setting('fixture_event_host', kind)
        me = self.hero(f'H{place[:4]}{kind}', **({'alive': 0, 'hitpoints': 0, 'soulpoints': 90, 'gravefights': 10} if place == 'graveyard' else {'location': 'Degolburg'}))
        self.meets(HOST)
        if place == 'road':
            request, found = self.trip(me, HOST)
        else:
            body = self.get(me, self.PLACES[place][0])
            request = self.form(body, self.PLACES[place][0] + '?op=search', **({'type': ''} if place == 'forest' else {}))
            found = me.request(*request)
        self.assertEqual((303, self.PLACES[place][0]), (found[0], found[1]['Location']))
        self.assertEqual('module:' + HOST, self.row(me)['specialinc'])
        self.assertEqual([], self.query("SELECT value FROM settings WHERE setting='fixture_event_seen'"), 'it ran inside the search')
        again = self.unchanged(me, lambda: me.request(*request))
        self.assertEqual((303, self.PLACES[place][0]), (again[0], again[1]['Location']))
        return me, self.page(me.request(self.PLACES[place][0]), 200, self.PLACES[place][2])

    def test_a_hosts_own_event_in_each_place(self):
        for place, (address, link, title, type_) in self.PLACES.items():
            for kind in ('ends', 'links', 'form', 'misc', 'page'):
                with self.subTest(place=place, kind=kind):
                    self.query("DELETE FROM settings WHERE setting='fixture_event_seen'")
                    me, body = self.host(place, kind)
                    said = shown(body)
                    self.assertIn('Something Special!', said)
                    self.assertIn(f"The host's event, {kind}.", said)
                    seen = json.loads(self.query("SELECT value FROM settings WHERE setting='fixture_event_seen'")[0]['value'])
                    self.assertEqual(['GET', link, False], [seen[0], seen[2], seen[3]])
                    if kind == 'ends':
                        self.assertEqual(('', 6), (self.row(me)['specialinc'], int(self.row(me)['gems'])))
                        self.assertTrue(self.searches(body) if place == 'forest' else len(self.allowed(me)) > 0)
                        continue
                    self.assertEqual('module:' + HOST, self.row(me)['specialinc'])
                    self.assertEqual({link + 'op=step'}, {found for found in self.allowed(me) if 'c=' not in found} - {address, address + '?op=search', ROAD + '&op=travel&city=Qexelcrag'})
                    if kind == 'form':
                        _, body = self.press(me, body, link + 'op=step')
                    else:
                        step = html.unescape(re.search(r'href="(' + re.escape(html.escape(link + 'op=step')) + r'[^"]*)"', body)[1])
                        body = self.page(me.request(step), 200, title)
                    self.assertIn('A step taken.' + (' It remembered a fixture word.' if kind == 'misc' else ''), shown(body))
                    self.assertEqual(('', '', 6), (self.row(me)['specialinc'], self.row(me)['specialmisc'], int(self.row(me)['gems'])))
                    self.assertGreater(len(self.allowed(me)), 0)

    def test_the_hooks_run_once_for_each_page_and_outside_the_transaction(self):
        me = self.hero('Hooks')
        for module, (first, _) in OPS.items():
            with self.subTest(module=module):
                self.put(me.acctid, alive=1, hitpoints=73, turns=60)
                self.clear_hooks()
                self.does('runs')
                body = self.meet(me, module, TITLES[module])
                ran = self.ran()
                self.assertEqual((1, 1, 1, None), (ran['collect-events'], ran['forestsearch'], ran['runevent_' + module], ran.get('fxe_inside')))
                self.assertEqual({'type': 'forest', 'baselink': 'forest.php?', 'get': {'op': ''}, 'post': []}, {**self.arguments(), 'get': self.arguments()['get'] or {'op': ''}, 'post': []})
                self.assertIn("The fixture's runevent line.", shown(body))
                self.seed(2)
                self.press(me, body, 'forest.php?op=' + first)
                ran = self.ran()
                self.assertEqual((1, 2, None), (ran['forestsearch'], ran['runevent_' + module], ran.get('fxe_inside')))
                self.assertEqual({'op': first}, self.arguments()['get'])

    def arguments(self):
        return json.loads(self.query("SELECT value FROM settings WHERE setting='fixture_event_args'")[0]['value'])

    # The outhouses ------------------------------------------------------------------------------------------------------

    DOORS = ('The nearby village has two outhouses, which it keeps way out here in the forest because of the warding effect of their smell on creatures. In typical caste style, there is a privileged '
             'outhouse, and an underprivileged outhouse. The choice is yours!')

    def doors(self, client, **settings):
        """The outhouses on a new day."""
        self.module('outhouse', **settings)
        for name in ('usedouthouse', 'stage'):
            self.pref(client, 'outhouse', name, 0)
        return self.get(client, OUTHOUSE, 'The Outhouses')

    def rows(self, body):
        """The two rows: (name, line, what stands at its end, what a screen reader hears of its button)."""
        found = []
        for part in re.findall(r'<li class="rz-ware[^"]*">(.*?)</li>', body, re.S):
            text_, side = part.split('</div>', 1)
            label = re.search(r'aria-label="([^"]*)"', side)
            found.append((words(re.search(r'<b>(.*?)</b>', text_)[1]), words(re.search(r'<p>(.*?)</p>', text_, re.S)[1]), words(re.sub(r'<input[^>]*>', '', side)), html.unescape(label[1]) if label else None))
        return found

    def test_the_outhouses_two_rows(self):
        me = self.hero('Doors', gold=5)
        free = ('The Public Toilet', 'Hold your breath.', 'Go In Free', 'Go In The Public Toilet, Free')
        for settings, gold, private, note in (
                ({}, 5, ('Go In 5 gold', 'Go In The Private Toilet, 5 gold'), True), ({'cost': 1500}, 1500, ('Go In 1,500 gold', 'Go In The Private Toilet, 1,500 gold'), True),
                ({'cost': 1500}, 3, ('1,500 gold 1,497 short', None), True), ({'cost': 5}, 0, ('5 gold 5 short', None), True), ({'cost': 0}, 0, ('Go In Free', 'Go In The Private Toilet, Free'), True),
                ({'cost': 5, 'goodmusthit': 0}, 5, ('Go In 5 gold', 'Go In The Private Toilet, 5 gold'), False), ({'goodmusthit': 60, 'giveback': 0}, 5, ('Go In 5 gold', 'Go In The Private Toilet, 5 gold'), False)):
            with self.subTest(settings=settings, gold=gold):
                self.put(me.acctid, gold=gold)
                body = self.doors(me, **settings)
                self.assertEqual([('The Private Toilet', 'The cleanest outhouse in the land.', *private), free], self.rows(body))
                self.assertEqual(note, 'Wash your hands after. It pays.' in shown(body))
                short = f' The Private Toilet costs {settings.get("cost", 5)} gold. Looks like you are going to have to hold it or use the Public Toilet!'
                self.assertEqual(self.DOORS + (short if private[1] is None else ''), ' '.join(tale(body)))
                self.assertEqual(('Forest', 'forest.php'), (wayout(body)[0].replace('The ', ''), wayout(body)[1]))
                self.assertNotIn('Hold it', shown(body))
                self.assertNotIn('class="rz-nav-panel', content(body))
                # The player's own page too, by their portrait and name (maintenance task 94).
                self.assertEqual({OUTHOUSE + '&op=free', 'forest.php', f'bio.php?char={me.acctid}&ret=forest.php', *([OUTHOUSE + '&op=pay'] if private[1] else [])}, self.allowed(me) - {'village.php'})

    INSIDE = {'pay': ('Private Toilet', 'You pay your 5 gold to the Toilet Gnome for the privilege of using the paid outhouse. This is the cleanest outhouse in the land! The Toilet Paper Gnome tells you if you need '
                      'anything, just ask. He politely turns his back to you and finishes cleaning the wash stand.', 'washpay'),
              'free': ('Public Toilet!', 'The smell is so strong your eyes tear up and your nose hair curls! After blowing his nose with it, the Toilet Paper Gnome gives you 1 sheet of single-ply TP to use. After looking '
                       'at the stuff covering his hands, you think you might not want to use it. While standing over the big hole in the middle of the room with the TP Gnome observing you closely, you almost slip in. '
                       'You go ahead and take care of business as fast as you can; you can only hold your breath so long.', 'washfree')}

    def visit(self, client, door, end, seed=1, **settings):
        """A whole visit: the account before its end, after it, and its last page."""
        _, body = self.press(client, self.doors(client, **settings), OUTHOUSE + '&op=' + door, title=self.INSIDE[door][0])
        before = self.row(client)
        self.seed(seed)
        request, page = self.press(client, body, OUTHOUSE + '&op=' + end, title='Stinky Hands' if end == 'nowash' else 'Wash Stand')
        self.last = request
        return before, self.row(client), page

    def test_inside_the_outhouses(self):
        me = self.hero('Insides', prefs=[('drinks', 'drunkeness', 60)])
        for door, (title, story, wash) in self.INSIDE.items():
            with self.subTest(door=door):
                gold = int(self.row(me)['gold'])
                body = self.doors(me)
                request, inside = self.press(me, body, OUTHOUSE + '&op=' + door, title=title)
                self.assertEqual(gold - (5 if door == 'pay' else 0), int(self.row(me)['gold']))
                self.assertEqual([('Wash Your Hands', f'{OUTHOUSE}&op={wash}', 'W', True, 'Wash Your Hands'), ('Leave', OUTHOUSE + '&op=nowash', 'L', False, 'Leave')], bar(inside))
                self.assertEqual(story, ' '.join(tale(inside)))
                self.assertIsNone(wayout(inside))
                self.assertEqual({f'{OUTHOUSE}&op={wash}', OUTHOUSE + '&op=nowash'}, self.allowed(me) - {OUTHOUSE + '&op=' + door})
                # The same press again, and the other door's: the page it gave, and nothing more is paid.
                late = self.unchanged(me, lambda: me.request(*request))
                self.assertEqual((409, shown(inside)), (late[0], shown(late[2])))
                # Any address of the outhouses shows the visit as it stands.
                for op in ('', '&op=pay', '&op=free', '&op=washpay', '&op=washfree', '&op=nowash'):
                    self.assertEqual(shown(inside), shown(self.unchanged(me, lambda: self.get(me, OUTHOUSE + op, title))))
        me = self.hero('InsideHer', sex=1)
        _, body = self.press(me, self.doors(me), OUTHOUSE + '&op=pay')
        self.assertIn('She politely turns her back to you', shown(body))
        _, body = self.press(me, self.doors(me), OUTHOUSE + '&op=free')
        self.assertIn('While squatting over the big hole', shown(body))

    def test_how_a_visit_ends(self):
        me = self.hero('Washes')
        washed = 'Washing your hands is always a good thing. You tidy up, straighten your Chain Mail in your reflection in the water, and head on your way.'
        blessed = washed + ' The Wash Room Fairy blesses you! You receive 3 gold for being sanitary and clean!'
        always = {'goodmusthit': 100, 'givegempercent': 100, 'giveturnchance': 100}
        for door, seed, settings, headline, said, change in (
                ('pay', 1, always, 'The Wash Room Fairy Blesses You!', blessed + " Aren't you the lucky one to find a gem there by the doorway! You gained a turn!", (3, 1, 1)),
                ('pay', 1, {**always, 'givegempercent': 0, 'giveturnchance': 0}, 'The Wash Room Fairy Blesses You!', blessed, (3, 0, 0)), ('pay', 1, {'goodmusthit': 0}, 'Clean Hands', washed, (0, 0, 0)),
                ('free', 0, always, 'A Small Bag of Gold', washed + ' You notice a small bag containing 3 gold that someone left by the washstand.', (3, 0, 0)), ('free', 1, always, 'Clean Hands', washed, (0, 0, 0))):
            with self.subTest(headline=headline, door=door, settings=settings):
                before, after, page = self.visit(me, door, 'wash' + door, seed, **settings)
                self.assertEqual(headline + ' ' + said, self.ended(before, after, page, headline)[:len(headline) + 1 + len(said)])
                self.assertEqual(change, tuple(int(after[name]) - int(before[name]) for name in ('gold', 'gems', 'turns')))
        stinky = "Your hands are soiled and real stinky! Didn't your mother teach you any better?"
        news = "Aren't you glad an embarrassing moment like this isn't in the news?"
        for settings, gold, headline, said, took in (
                ({'badmusthit': 100}, 50, 'Soiled and Real Stinky', stinky, 0), ({'badmusthit': 0, 'goldinhand': 1, 'takeback': 10}, 0, 'Soiled and Real Stinky', stinky + ' ' + news, 0),
                ({'badmusthit': 0, 'goldinhand': 1, 'takeback': 10}, 50, 'Thrown to the Floor', stinky + ' The Toilet Paper Gnome has thrown you to the slimy, filthy floor and extracted $10 gold pieces from you due '
                 'to your slovenliness! ' + news, 10), ({'badmusthit': 0, 'goldinhand': 1, 'takeback': 1}, 50, 'Thrown to the Floor', stinky + ' The Toilet Paper Gnome has thrown you to the slimy, filthy floor and '
                 'extracted $1 gold piece from you due to your slovenliness! ' + news, 1), ({'badmusthit': 0, 'goldinhand': 1, 'takeback': 10}, 4, 'Thrown to the Floor', stinky, 4)):
            with self.subTest(settings=settings, gold=gold):
                self.put(me.acctid, gold=gold)
                before, after, page = self.visit(me, 'free', 'nowash', 2, **settings)
                box = self.ended(before, after, page, headline, headline == 'Thrown to the Floor').replace('extracted 1', 'extracted $1')
                self.assertEqual(headline + ' ' + said, box[:len(headline) + 1 + len(said)])
                self.assertEqual(gold - took, int(after['gold']))
        self.assertIn('was seen walking around with a long string of toilet paper stuck to his foot.', self.tell(me)[0][-1])

    def test_a_second_visit_the_same_day_and_the_gold_gone_meanwhile(self):
        me = self.hero('Again', prefs=[('drinks', 'drunkeness', 60)])
        self.does('speaks')
        _, _, page = self.visit(me, 'free', 'washfree')
        heard = re.search(r'<div class="rz-shop-module rz-event-heard">(.*?)</div>', page, re.S)
        self.assertEqual('Leaving the outhouse, you feel a little more sober.', words(heard[1]))
        self.assertLess(page.index('class="rz-answer'), page.index('rz-event-heard'))
        self.assertLess(int(self.pref(me, 'drinks', 'drunkeness')), 60)
        lines = {'The Outhouses are closed for repairs. You will have to hold it till tomorrow!', "You really don't have anything left to relieve today!",
                 "As you draw close to the Outhouses, you realize that you simply don't think you can bear the smell of another visit to the Outhouses today."}
        said = set()
        first = 'The nearby village has two outhouses, which it keeps way out here in the forest because of the warding effect of their smell on creatures. '
        for seed in range(1, 9):
            self.seed(seed)
            body = self.unchanged(me, lambda: self.get(me, OUTHOUSE, 'The Outhouses'))
            story = ' '.join(tale(body))
            self.assertTrue(story.startswith(first) and story.endswith(' You return to the forest.'), story)
            said.add(story[len(first):-len(' You return to the forest.')])
            self.assertEqual(([], ['', 'slum', 'thrill'], ('Degolburg', 'village.php')), (bar(body), self.searches(body), wayout(body)))
        self.assertEqual(lines, said)
        # 1.1.2's words for gold that is gone when the button is pressed: nothing is paid, and the visit is not used.
        body = self.doors(me)
        self.put(me.acctid, gold=2)
        _, page = self.unchanged(me, lambda: self.press(me, body, OUTHOUSE + '&op=pay'))
        self.assertEqual('You reach into your pocket and find that your gold has vanished! Dejected, you return to the forest.', ' '.join(tale(page)))
        self.assertEqual((None, ['', 'slum', 'thrill']), (answer(page) or answer(page, True), self.searches(page)))
        self.assertEqual(('0', '0'), (self.pref(me, 'outhouse', 'usedouthouse'), self.pref(me, 'outhouse', 'stage')))
        # The price changed between the page and the button: refused, back to the outhouses.
        self.put(me.acctid, gold=500)
        body = self.doors(me, cost=5)
        self.module('outhouse', cost=400)
        refused = self.page(self.unchanged(me, lambda: me.request(*self.form(body, OUTHOUSE + '&op=pay'))), 409, 'Not Now')
        self.assertIn(html.escape(OUTHOUSE), refused)
        self.assertEqual('Go In 400 gold', self.rows(self.get(me, OUTHOUSE))[0][2])

    def late(self, client, answers, same):
        """The late press of two at once: the page the first one gave, marked late; the other button's address is not one that page
        lets the player open, so the game shows them the page they are on, which is the same one."""
        first, late = answers
        self.assertEqual((200, 409 if same else 302), (first[0], late[0]))
        page = late[2] if same else self.page(client.request(late[1]['Location']))
        self.assertEqual(shown(first[2]), shown(page))

    def test_one_visit_is_paid_once(self):
        me = self.hero('PaysOnce')
        for first, second in (('pay', 'pay'), ('pay', 'free'), ('free', 'pay')):
            with self.subTest(presses=(first, second)):
                gold = int(self.row(me)['gold'])
                body = self.doors(me)
                answers = self.together(me, *[self.form(body, OUTHOUSE + '&op=' + op) for op in (first, second)])
                self.late(me, answers, first == second)
                paid = 'Toilet Gnome for the privilege' in shown(answers[0][2])
                self.assertEqual(gold - (5 if paid else 0), int(self.row(me)['gold']))
                inside = answers[0][2]
                wash = 'washpay' if paid else 'washfree'
                self.module('outhouse', goodmusthit=100, badmusthit=0, goldinhand=1)
                self.seed(0)
                gold = int(self.row(me)['gold'])
                log = len(self.tell(me)[1])
                answers = self.together(me, *[self.form(inside, OUTHOUSE + '&op=' + op) for op in (wash, 'nowash')])
                self.late(me, answers, False)
                self.assertEqual(log + 1, len(self.tell(me)[1]))
                # The doors' forms of a visit that is over, and both ends of it, do nothing.
                for old in [self.form(body, OUTHOUSE + '&op=' + op) for op in ('pay', 'free')] + [self.form(inside, OUTHOUSE + '&op=' + op) for op in (wash, 'nowash')]:
                    self.allow(me.acctid, old[0])
                    self.assertEqual(409, self.unchanged(me, lambda: me.request(*old))[0])

    # Audrey in the village ------------------------------------------------------------------------------------------------

    ZOO = "Crazy Audrey's Zoo"

    def village(self, client):
        self.module('crazyaudrey', villagepercent=100)
        return self.get(client, 'village.php')

    def pet(self, client, status=200):
        return self.press(client, self.village(client), AUDREY + 'pet', status, self.ZOO if status == 200 else None)

    def test_audrey_in_the_village(self):
        me = self.hero('Pets')
        body = self.village(me)
        tile = re.search(r'<li><form method="POST" action="runmodule\.php\?module=crazyaudrey&amp;op=pet[^"]*" class="rz-navpress">(.*?)</form></li>', body, re.S)
        self.assertEqual("Pet Crazy Audrey's Kittens (5 gold)", words(re.sub(r'<input[^>]*>', '', tile[1])))
        gold, profit = int(self.row(me)['gold']), 5
        request, page = self.pet(me)
        box = words(answer(page))
        self.assertEqual('Warm Fuzzies You cautiously approach Crazy Audrey. Next to her is a sign that reads, "5 gold to pet kittens," and a basket filled with 5 gold! You place your 5 gold in the basket, and spend a '
                         f'few minutes petting one of the kittens. Soon though, Crazy Audrey chases you off, and you stand at a distance admiring the kittens. {MINUS}5 gold +5% defense for 5 rounds', box)
        buff = self.read(self.row(me)['bufflist'])['crazyaudrey']
        self.assertEqual(('Warm Fuzzies', 5, 1.05), (buff['name'], int(buff['rounds']), float(buff['defmod'])))
        self.assertEqual((gold - 5, str(profit + 5)), (int(self.row(me)['gold']), self.query("SELECT value FROM module_settings WHERE modulename='crazyaudrey' AND setting='profit'")[0]['value']))
        self.assertEqual(['After a few minutes, you once again try to approach in order to look into her baskets.'], tale(page))
        self.assertEqual([(AUDREY + 'baskets', 'Look at Her Baskets', True, 'L')], ways(page))
        self.assertEqual(('Degolburg', 'village.php'), wayout(page))
        late = self.unchanged(me, lambda: me.request(*request))
        self.assertEqual((409, shown(page)), (late[0], shown(late[2])))
        # Her baskets, her game, and the village as the gold way on.
        body = self.get(me, AUDREY + 'baskets', 'Crazy Audrey')
        self.assertEqual([('Play Her Game', AUDREY + 'play', 'P', True, 'Play Her Game'), ('Run Away', AUDREY + 'run', 'R', False, 'Run Away')], bar(body))
        story = ["You reach for the lid of one of Crazy Audrey's baskets when you think she is distracted, when out of nowhere, Crazy Audrey appears, ranting feverishly about colored kittens, and pulls the baskets to her.",
                 *AUDREYS_STORY[4:]]
        self.assertEqual(' '.join(story), ' '.join(tale(body)))
        ran = self.unchanged(me, lambda: self.get(me, AUDREY + 'run', 'Crazy Audrey'))
        self.assertIn('You Run, Very Quickly You run, very quickly, away from this mad woman.', shown(ran))
        self.assertEqual('1', self.pref(me, 'crazyaudrey', 'paidvisit'))
        before = self.row(me)
        self.seed(4)
        body = self.get(me, AUDREY + 'baskets', 'Crazy Audrey')
        request, page = self.press(me, body, AUDREY + 'play', title='Crazy Audrey')
        self.assertEqual(('Two Alike!', self.changed(before, self.row(me))), (heading(answer(page)), gains(answer(page))))
        self.assertEqual([('village.php', 'Return to Degolburg', True)], [(re.sub(r'[?&]c=[0-9-]+\Z', '', address), said, gold_) for address, said, gold_, _ in ways(page)])
        self.assertEqual(3, len(self.baskets(page)))
        self.assertIn('she thumps the first basket on the lid.', ' '.join(tale(page)))
        self.assertEqual(('1', '0'), (self.pref(me, 'crazyaudrey', 'played'), self.pref(me, 'crazyaudrey', 'paidvisit')))
        late = self.unchanged(me, lambda: me.request(*request))
        self.assertEqual((409, shown(page)), (late[0], shown(late[2])))
        # Again the same day: they can be petted, and she knows the player.
        known = ('Hey!! I recognize you! You\'ve already played with my kittens today! Get away from here, you pervy kitten fancier!" You quickly step back and admire the kittens from a safe distance.')
        _, page = self.pet(me)
        self.assertIn('After a few minutes, you once again try to approach in order to look into her baskets. As you approach closer, Crazy Audrey looks up and screams at you. "' + known, ' '.join(tale(page)))
        self.assertEqual(['village.php'], [re.sub(r'[?&]c=[0-9-]+\Z', '', address) for address, *_ in ways(page)])
        for op in ('baskets', 'play'):
            page = self.unchanged(me, lambda: self.get(me, AUDREY + op, 'Crazy Audrey'))
            self.assertIn(known, shown(page))
            self.assertEqual([], bar(page))

    def test_audrey_in_the_village_with_too_little_gold_and_twice_at_once(self):
        me = self.hero('Broke', gold=4)
        # The first visit to a village gives a player a home, and to her the two marks of a day; nothing after it does.
        self.village(me)
        for name in ('played', 'paidvisit'):
            self.pref(me, 'crazyaudrey', name, 0)
        for gold in (4, 0):
            self.put(me.acctid, gold=gold)
            _, page = self.unchanged(me, lambda: self.pet(me))
            self.assertEqual('You cautiously approach Crazy Audrey. Next to her is a sign that reads, "5 gold to pet kittens," and a basket filled with 5 gold! Not having 5 gold, you wander sadly away.', ' '.join(tale(page)))
            self.assertIsNone(answer(page) or answer(page, True))
            self.assertEqual(['village.php'], [re.sub(r'[?&]c=[0-9-]+\Z', '', address) for address, *_ in ways(page)])
        self.put(me.acctid, gold=100)
        request = self.form(self.village(me), AUDREY + 'pet')
        self.assertEqual([200, 409], [found[0] for found in self.together(me, request, request)])
        self.assertEqual(95, int(self.row(me)['gold']))
        request = self.form(self.get(me, AUDREY + 'baskets'), AUDREY + 'play')
        turns = int(self.row(me)['turns'])
        self.seed(28)
        first, second = self.together(me, request, request)
        self.assertEqual((200, 409), (first[0], second[0]))
        self.assertEqual(turns + 2, int(self.row(me)['turns']))
        self.assertIn('runs cheering into the crowd', shown(self.hedgehogs(me)))
        # Her address with nothing paid is her sign and the same press; a game that was not paid for is refused.
        self.pref(me, 'crazyaudrey', 'played', 0)
        self.pref(me, 'crazyaudrey', 'paidvisit', 0)
        body = self.unchanged(me, lambda: self.get(me, AUDREY + 'baskets', 'Crazy Audrey'))
        self.assertEqual([(AUDREY + 'pet', "Pet Crazy Audrey's Kittens 5 gold", True, 'P')], ways(body))
        fields = self.form(body, AUDREY + 'pet')[1]
        self.allow(me.acctid, AUDREY + 'play')
        self.assertEqual(409, self.unchanged(me, lambda: me.request(AUDREY + 'play', fields))[0])

    def hedgehogs(self, client):
        self.pref(client, 'crazyaudrey', 'played', 0)
        self.pref(client, 'crazyaudrey', 'paidvisit', 1)
        body = self.get(client, AUDREY + 'baskets', 'Crazy Audrey')
        self.seed(65)
        return self.press(client, body, AUDREY + 'play')[1]

    # Seth's song ----------------------------------------------------------------------------------------------------------

    # Each of his nineteen songs by the dice that give it: what it changes, by 1.1.2's numbers, and words of it he sings.
    SONGS = [(44, {'turns': 2}, 'Green Dragon is green'), (39, {'turns': 1}, ', I scoff at thee and tickleth your toes.'), (71, {'turns': 1}, 'Membrane wins.'), (22, {'gold': 13}, "Gather 'round and I'll tell you a tale"),
             (15, {'hitpoints': 42}, 'So a pirate goes into a bar'), (4, {'turns': -1}, 'Listen close and hear me well'), (47, {'turns': 1}, 'I love MightyE, MightyE weaponry'), (1, {'hitpoints': -10}, 'Was that entertaining enough?'),
             (23, {'gold': -5}, 'What is the sound of one hand clapping?'), (5, {'gems': 1}, 'What do you call a fish with no eyes?'), (10, {'hitpoints': 23}, None), (17, {'turns': -1}, None),
             (2, {'hitpoints': 23}, 'The ants go marching one by one'), (3, {'turns': 1}, 'There once was a lady from Venus'), (8, {'turns': 1}, None), (0, {'turns': 1}, None), (28, {'hitpoints': -19}, "Whoops, careful, you'll shoot your eye out kid!"),
             (9, {}, None), (6, {'charm': -1}, "U-G-L-Y, You ain't got no alibi")]

    def sing(self, client, seed, **fields):
        """A song by the inn's menu: the account before and after it, its request and its page."""
        self.pref(client, 'sethsong', 'been', 0)
        self.put(client.acctid, **{'hitpoints': 73, 'turns': 10, 'gold': 100, 'gems': 5, 'charm': 10, **fields})
        body = self.get(client, 'inn.php')
        before = self.row(client)
        self.seed(seed)
        request, page = self.press(client, body, SETH, title='Seth the Bard')
        return before, self.row(client), request, page

    def test_seths_nineteen_songs(self):
        me = self.hero('Hears')
        self.module('sethsong', mingold=13, maxgold=13, hpgain=20, bhploss=10, shploss=20, goldloss=5)
        for number, (seed, change, sung) in enumerate(self.SONGS):
            with self.subTest(song=number):
                before, after, request, page = self.sing(me, seed)
                self.assertEqual({name: value for name, value in change.items() if value}, {name: int(after[name]) - int(before[name]) for name in ('gold', 'gems', 'turns', 'hitpoints', 'charm') if after[name] != before[name]})
                lost = sum(change.values()) < 0
                box = answer(page, lost)
                if change:
                    self.assertEqual(('That Did You No Good' if lost else 'It Lifts Your Spirits', self.changed(before, after)), (heading(box), gains(box)))
                    self.assertLess(page.index('rz-song'), page.index('class="rz-answer'))
                else:
                    self.assertIsNone(answer(page) or answer(page, True))
                self.assertTrue(' '.join(tale(page)).startswith('Seth clears his throat and begins:' if number != 0 else 'Seth clears'), tale(page))
                italics = [words(part) for part in re.findall(r'<i>(.*?)</i>', page, re.S)]
                if sung is None:
                    self.assertEqual([], italics)
                else:
                    self.assertTrue(any(sung in part for part in italics), italics)
                self.assertNotIn('9900FF', page)
                self.assertNotIn('`', shown(page))
                self.assertIn('He sings for you once a day.', shown(page))
                self.assertEqual(('Inn', 'inn.php'), (wayout(page)[0].replace('The ', ''), wayout(page)[1]))
                self.assertNotIn('class="rz-nav"', page)
                late = self.unchanged(me, lambda: me.request(*request))
                self.assertEqual((409, shown(page)), (late[0], shown(late[2])))
        # A name in a song keeps its color, in italics where he sings it, and what is not the song is in neither.
        page = self.sing(me, 44)[3]
        self.assertRegex(page, r"<i><span class='colLtGreen'>Green Dragon</span> is green,</i><br><i><span class='colLtGreen'>Green Dragon</span> is fierce\.</i>")
        self.assertIn('<p>You gain TWO forest fights for today!</p>', page)
        before, after, _, page = self.sing(self.hero('HearsHer', sex=1), 0)
        self.assertEqual(('It Lifts Your Spirits', [('+1', 'charm')]), (heading(answer(page)), gains(answer(page))))
        self.assertIn('You receive one charm point!', shown(page))

    def test_songs_at_their_edges(self):
        me = self.hero('Edges')
        # No charm to lose (until maintenance task 64 an error page), and a charm point left.
        for charm, said in ((0, "If you had any charm, you'd have been offended, instead, Seth breaks a lute string."), (1, 'Depressed, you lose a charm point.')):
            before, after, _, page = self.sing(me, 6, charm=charm)
            self.assertEqual((0, True), (int(after['charm']), said in shown(page)))
            self.assertEqual(charm == 0, answer(page, True) is None)
        for gems, said in ((0, 'Shaking your head, you turn to go back to the inn.'), (1, 'Shaking your head, you notice a gem in the dust.'), (3, 'Shaking your head, you notice 3 gems in the dust.')):
            self.module('sethsong', mingems=gems, maxgems=gems)
            before, after, _, page = self.sing(me, 5)
            self.assertTrue(shown(page).split(' He sings')[0].split(' It Lifts')[0].endswith(said), shown(page))
            self.assertEqual(gems, int(after['gems']) - int(before['gems']))
            self.assertEqual(gems == 0, answer(page) is None)
        for seed, fields in ((1, {'hitpoints': 1}), (23, {'gold': 4}), (10, {'hitpoints': 96}), (10, {'hitpoints': 200}), (4, {'turns': 0}), (17, {'turns': 0})):
            before, after, _, page = self.sing(me, seed, **fields)
            self.assertEqual([], self.changed(before, after), (seed, fields))
            self.assertIsNone(answer(page) or answer(page, True))
        self.assertIn("attempts to \"liberate\" a small entertainment fee from your purse, but doesn't find enough to bother with.", shown(self.sing(me, 23, gold=4)[3]))

    def test_how_often_he_sings(self):
        me = self.hero('Often')
        tired = 'Seth clears his throat and drinks some water. "I\'m sorry, my throat is just too dry."'
        for visits, hint in ((1, ' He sings for you once a day.'), (3, ' He sings for you 3 times a day.'), (0, '')):
            with self.subTest(visits=visits):
                self.module('sethsong', visits=visits)
                self.pref(me, 'sethsong', 'been', 0)
                for time_ in range(visits + 1):
                    body = self.get(me, 'inn.php')
                    self.seed(9)
                    request = self.form(body, SETH)
                    status, _, page = me.request(*request)
                    self.assertEqual((200, time_ == visits), (status, shown(page) == tired + hint))
                self.assertEqual(visits, int(self.pref(me, 'sethsong', 'been')))
                page = self.unchanged(me, lambda: self.get(me, SETH, 'Seth the Bard'))
                self.assertEqual(tired + hint, shown(page))
        # His address asks, under his name; an old link and a refused press lead there.
        self.module('sethsong', visits=1)
        self.pref(me, 'sethsong', 'been', 0)
        body = self.unchanged(me, lambda: self.get(me, SETH, 'Seth the Bard'))
        self.assertEqual((['Listen to Seth the Bard?'], [(SETH, 'Listen', True, 'L')]), (tale(body), ways(body)))
        old = self.form(body, SETH)
        self.press(me, body, SETH)
        self.pref(me, 'sethsong', 'been', 0)
        self.put(me.acctid, lasthit='2000-01-01 00:00:00')
        # Twice at once, and a form of another day.
        request = self.form(self.get(me, 'inn.php'), SETH)
        self.seed(44)
        turns = int(self.row(me)['turns'])
        self.assertEqual([200, 409], [found[0] for found in self.together(me, request, request)])
        self.assertEqual((turns + 2, '1'), (int(self.row(me)['turns']), self.pref(me, 'sethsong', 'been')))
        request = self.form(self.get(me, 'inn.php'), SETH)
        self.pref(me, 'sethsong', 'been', 0)
        self.put(me.acctid, lasthit='2000-01-02 00:00:00')
        refused = self.page(self.unchanged(me, lambda: me.request(*request)), 409)
        self.assertIn('href="runmodule.php?module=sethsong', refused)
        self.assertEqual('0', self.pref(me, 'sethsong', 'been'))

    # The menu's press -----------------------------------------------------------------------------------------------------

    def keymap(self, body):
        return json.loads(html.unescape(re.search(r"data-rz-keys='([^']*)'", body)[1]))

    def test_the_inns_menu_has_a_press_among_its_links(self):
        for sex in (0, 1):
            with self.subTest(sex=sex):
                me = self.hero(f'Menu{sex}', sex=sex)
                body = self.get(me, 'inn.php')
                nav = re.search(r'<nav class="rz-nav".*?</nav>', body, re.S)[0]
                rows = re.findall(r'<(a|form)\b[^>]*(?:href|action)="([^"]+)"[^>]*>(.*?)</\1>', nav, re.S)
                named = [(kind, words(keyless(re.sub(r'<input[^>]*>', '', inner)))) for kind, _, inner in rows]
                place = named.index(('form', 'Listen to Seth the Bard'))
                self.assertEqual(1, [kind for kind, _ in named].count('form'))
                self.assertTrue(0 < place < len(named) - 1)
                # The row's own look, its key, and its key's entry in the page's map: a press and no address.
                self.assertRegex(rows[place][2], r'<button type="submit" class="rz-navitem nav" accesskey="L" aria-keyshortcuts="L" data-rz-key="L" data-rz-nav data-rz-once><span class="rz-key" aria-hidden="true">L</span>'
                                                 r"<span class=\"rz-navlabel\">Listen to <span class='colLtYellow'>Seth</span> the Bard</span></button>")
                self.assertIn(['L', 'press'], [entry[:2] for entry in self.keymap(body)])
                self.assertNotIn('sethsong', ''.join(str(entry) for entry in self.keymap(body)))
                self.assertIn(SETH, self.allowed(me))
                # Talk that is read meanwhile does not spoil it.
                self.put(me.acctid, recentcomments='2000-01-01 00:00:00')
                self.press(me, body, SETH, title='Seth the Bard')

    def test_the_presses_with_the_translators_links_beside_them(self):
        """A press has its words' own T link right before it, as a link has, and never inside the form; an event's page has its lines'."""
        me = self.hero('Tongues', superuser=262144)
        self.does('tongues')
        self.module('crazyaudrey', villagepercent=100)
        tongue = r"<a href='translatortool\.php\?u=module-{0}&t=([^']*)' class='t(?:hot)?'>T</a>"
        for address, press, module, said in (('inn.php', SETH, 'sethsong', 'L?Listen to %s`0 the Bard'), ('village.php', AUDREY + 'pet', 'crazyaudrey', " ?Pet Crazy Audrey's %s`0 (`^%s gold`0)")):
            with self.subTest(address=address):
                body = self.get(me, address)
                found = re.search(tongue.format(module) + r'\s*<form method="POST" action="' + re.escape(html.escape(press)) + r'[^>]*class="rz-navpress">(.*?)</form>', body, re.S)
                self.assertIsNotNone(found, 'no T link before the press')
                self.assertEqual(said, urllib.parse.unquote_plus(found[1]))
                self.assertNotIn('translatortool', found[2])
                self.press(me, body, press)
        body = self.begin(me, 'fairy')
        told = [urllib.parse.unquote_plus(said) for said in re.findall(tongue.format('fairy'), content(body))]
        self.assertEqual(['`%You encounter a fairy in the forest.', '"`^Give me a gem!`%" she demands.', 'What do you do?'], [line for line in told if line.endswith(('forest.', 'demands.', 'do?'))])
        self.assertTrue({'Give Her a Gem', "Don't Give Her a Gem"} <= set(told), told)

    def every_page(self, login):
        """Each kind of this task's pages, whole, with its buttons and its way on, whatever the frame."""
        me = self.hero(login)
        for module, op in (('fairy', 'give'), ('foilwench', 'dont'), ('goldmine', 'no'), ('crazyaudrey', 'play'), ('glowingstream', 'nodrink')):
            body = self.begin(me, module)
            self.assertEqual(2, len(bar(body)))
            before, after, page = self.choose(me, body, op, 1)
            box = answer(page) or answer(page, True)
            self.assertEqual(self.changed(before, after), gains(box))
            self.assertIn(['', 'slum', 'thrill'], [self.searches(page), self.searches(page)[:3]])
        self.put(me.acctid, specialinc='')
        self.meets('findgold')
        self.assertIn('Fortune smiles on you', shown(self.page(self.search(me)[1], 200, 'The Forest')))
        body = self.get(me, 'inn.php')
        _, body = self.press(me, body, SETH, title='Seth the Bard')
        self.assertIn('He sings for you once a day.', shown(body))
        _, body = self.pet(me)
        self.assertEqual(1, len(ways(body)))
        _, body = self.press(me, self.get(me, AUDREY + 'baskets'), AUDREY + 'play')
        self.assertEqual(3, len(self.baskets(body)))
        for door, wash in (('pay', 'washpay'), ('free', 'nowash')):
            self.visit(me, door, wash)
        before, after, page = self.choose(me, self.begin(me, 'glowingstream'), 'drink', 4)
        self.assertEqual(['shades.php', 'news.php'], [address for address, *_ in ways(page)])

    def test_an_older_template_and_the_safe_frame_give_whole_pages(self):
        with self.older_template('fight(?!erportrait)|day|choice|next|place|master|challenge|newmaster', 44):
            self.every_page('OldFrame')
        with dragon.DragonPagesHttpTests.safe_frame(self):
            self.every_page('SafeFrame')

    # A host's names, and every line of 1.1.2 --------------------------------------------------------------------------------

    NAME = '`^Wild `&<b>"50% %s"</b> `%O\'Dor'
    PLAIN = 'Wild <b>"50% %s"</b> O\'Dor'

    def test_a_hosts_names_with_colors_html_a_quote_and_a_percent(self):
        for name in ('bard', 'barkeep', 'villagename'):
            self.setting(name, self.NAME)
        self.setting('villagename', 'Vil"l% %s <b>age</b>')
        me = self.hero('Names', location='Vil"l% %s <b>age</b>', name=self.NAME)
        body = self.get(me, 'inn.php')
        self.seed(22)
        _, page = self.press(me, body, SETH, title=self.PLAIN + ' the Bard')
        said = ' '.join(tale(page))
        self.assertTrue(said.startswith(self.PLAIN + ' clears his throat and begins:'), said)
        self.assertIn(f'and dark of {self.PLAIN} and his unclean beer', said)
        self.assertIn(f"{self.PLAIN}'s beer really is nasty.", said)
        self.assertNotIn('<b>"50', page)
        animal = {'animal': 'Dr`Qag% %s<i>', 'animals': 'Dr`Qags% %s<i>', 'lanimal': 'dr`Qag% %s<i>', 'lanimals': 'dr`Qags% %s<i>', 'sound': 'r"o% %s<i>', 'buffname': 'W`Qarm% %s "<i>'}
        self.module('crazyaudrey', **animal)
        body = self.village(me)
        self.assertIn("Pet Crazy Audrey's Drags% %s<i> (5 gold)", [words(re.sub(r'<input[^>]*>', '', part)) for part in re.findall(r'class="rz-navpress">(.*?)</form>', body, re.S)])
        _, page = self.pet(me)
        self.assertEqual('Warm% %s "<i>', heading(answer(page)))
        self.assertIn('5 gold to pet drags% %s<i>,', shown(page))
        self.assertEqual('Vil"l% %s <b>age</b>', wayout(page)[0])
        self.assertIn('ranting feverishly about colored drags% %s<i>', shown(self.get(me, AUDREY + 'baskets')))
        body = self.begin(me, 'crazyaudrey')
        self.assertIn('the faint r"o% %s<i> of a drag% %s<i>.', shown(body))
        _, _, page = self.choose(me, body, 'play', 28)
        self.assertIn('hugging her shoulder drag% %s<i> and putting it back', shown(page))
        self.assertEqual('Vil"l% %s <b>age</b>', wayout(page)[0])
        self.assertIn(f'"Greetings {self.PLAIN}, I am Foilwench, master of all."', shown(self.begin(me, 'foilwench')))
        for page in (body, page):
            self.assertNotRegex(content(page), r'<i>[^<]*</?(?:p|section)')
        # The songs that name the player and the player's armor, with their own percent signs.
        self.put(me.acctid, specialinc='', armor='100% %s Mail')
        self.assertIn(f'Membrane man hates {self.PLAIN} man.', shown(self.sing_as(me, 71)))
        self.assertIn('you wipe the swill from your 100% %s Mail.', shown(self.sing_as(me, 9)))

    def sing_as(self, client, seed):
        self.pref(client, 'sethsong', 'been', 0)
        body = self.get(client, 'inn.php')
        self.seed(seed)
        return self.press(client, body, SETH, title=self.PLAIN + ' the Bard')[1]

    def historical(self):
        """Each line 1.1.2's nine modules and lib/events.php printed, as a pattern: (file, the line, its regular expression)."""
        found = []
        for path in [f'modules/{name}.php' for name in ('fairy', 'foilwench', 'glowingstream', 'goldmine', 'findgold', 'findgem', 'crazyaudrey', 'outhouse', 'sethsong')] + ['lib/events.php']:
            source = subprocess.run(['git', 'show', f'{HISTORICAL}:{path}'], cwd=ROOT, check=True, capture_output=True, text=True).stdout
            source = source[source.index('_dohook('):] if '_dohook(' in source else source
            for line in re.findall(r'(?<!\w)(?:output|output_notl)\(\s*"((?:[^"\\]|\\.)*)"', source):
                for piece in re.split('`n', line.replace('\\"', '"').replace('\\$', '$')):
                    piece = re.sub(r'`[^`]', '', piece).replace('%%', '%')
                    piece = re.sub(r'\s+([.,;:?!)])', r'\1', re.sub(r'\s+', ' ', piece)).strip()
                    if len(re.sub(r'[^A-Za-z]', '', piece.replace('%s', '').replace('%d', ''))) < 3 or piece.startswith('<'):
                        continue
                    found.append((path, piece, re.sub('%[sd]', '.*?', re.escape(piece).replace(r'\%', '%'))))
        return found

    def test_every_line_of_1_1_2s_nine_modules_is_read_somewhere(self):
        seen = []

        def read(body):
            seen.append(shown(body))
            return body
        self.module('goldmine', alwaystether=0)
        self.module('racehuman', minedeathchance=90)
        he, she = self.hero('ReadsHim', title='Farmboy'), self.hero('ReadsHer', sex=1)
        def play(module, op, seed=1, **fields):
            read(self.choose(he, read(self.begin(he, module, **{'turns': 9, 'gems': 5, **fields})), op, seed)[2])
        for seed in (1, 2, 4):
            play('fairy', 'give', seed)
        self.module('fairy', fftoaward=2)
        play('fairy', 'give', 1)
        for module in ('fairy', 'foilwench'):
            play(module, 'give', gems=0)
            play(module, 'dont')
            play(module, 'dont', gems=0)
        play('foilwench', 'give')
        for seed in (1, 2, 4, 5, 8, 15):
            play('glowingstream', 'drink', seed)
        play('glowingstream', 'nodrink')
        for seed in (1, 2, 4, 6, 24):
            play('goldmine', 'mine', seed)
        play('goldmine', 'mine', turns=0)
        play('goldmine', 'no')
        for prefs in ((0, 0, 0), (100, 0, 0), (100, 100, 0), (100, 0, 100)):
            play('goldmine', 'mine', 47, hashorse=self.mount('Mule', *prefs))
        self.module('racehuman', minedeathchance=0)
        self.query("UPDATE modules SET active=0 WHERE modulename='racehuman'")
        play('goldmine', 'mine', 1, hashorse=0)
        self.query("UPDATE modules SET active=1 WHERE modulename='racehuman'")
        for seed in (1, 4, 28, 65):
            play('crazyaudrey', 'play', seed)
        play('crazyaudrey', 'play', turns=0)
        play('crazyaudrey', 'run')
        self.put(he.acctid, specialinc='module:foilwench', specialty='')
        read(self.get(he, 'forest.php'))
        self.put(he.acctid, specialty='MP', specialinc='', gold=500, hashorse=0)
        for module in ('findgold', 'findgem'):
            self.meets(module)
            read(self.page(self.search(he)[1]))
        read(self.village(he))
        read(self.pet(he)[1])
        read(self.get(he, AUDREY + 'baskets'))
        read(self.hedgehogs(he))
        read(self.pet(he)[1])
        self.put(he.acctid, gold=0)
        read(self.pet(he)[1])
        read(self.doors(he))
        self.put(he.acctid, gold=500)
        body = self.doors(he)
        self.put(he.acctid, gold=0)
        read(self.press(he, body, OUTHOUSE + '&op=pay')[1])
        for who in (he, she):
            self.put(who.acctid, gold=500)
            for door, end, seed, settings in (('pay', 'washpay', 1, {'goodmusthit': 100, 'givegempercent': 100, 'giveturnchance': 100}), ('free', 'washfree', 0, {}), ('free', 'nowash', 1, {'badmusthit': 0})):
                read(self.press(who, self.doors(who, **settings), OUTHOUSE + '&op=' + door)[1])
                read(self.visit(who, door, end, seed, **settings)[2])
            for seed in range(1, 9):
                self.seed(seed)
                read(self.get(who, OUTHOUSE))
            self.module('sethsong', mingems=0, maxgems=0)
            for seed, *_ in self.SONGS:
                read(self.sing(who, seed)[3])
            self.module('sethsong', mingems=1, maxgems=1)
            read(self.sing(who, 5)[3])
            self.module('sethsong', mingems=2, maxgems=2)
            read(self.sing(who, 5)[3])
            read(self.sing(who, 23, gold=0)[3])
            read(self.sing(who, 6, charm=0)[3])
            read(self.get(who, SETH))
        everything = ' '.join(seen)
        lines = self.historical()
        self.assertGreater(len(lines), 250)
        self.assertEqual([], [(path, piece) for path, piece, pattern in lines if not re.search(pattern, everything)])


if __name__ == '__main__':
    unittest.main()
