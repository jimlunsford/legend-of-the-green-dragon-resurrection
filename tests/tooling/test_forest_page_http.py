"""The forest's page, a win, a loss and a flight (maintenance task 53; docs/UI-DESIGN-SPEC.md, "The forest's page" and "A win, a
loss and a flight"), played over HTTP as a player plays them.

- Every search is one button, one press and one forest fight, whichever page has it, and a page's first press always works.
- Who cannot search gets the page without them; the old addresses show the forest's page; a new day that is due begins first.
- A win and a loss say all the game says, and their large numbers are what the account changed by.
- The forest's hooks run once after a win and after a flight, and not during a fight or after a loss.
- The game's own lines are in the text color, whichever page has them (maintenance task 83).

The fixtures are test_fight_page_http.py's: its players, its foes, its dice and its pinned clock. A second module of this
file's stands for a host's: it counts the hooks that ran, does what a test asks in them, and has fights of its own.
"""
import html
import json
import re
import unittest

import test_fight_page_http as fights
from test_account_mail_http import text

ROOT, ROAD, ETTIN, STEAM, MINUS = fights.ROOT, fights.ROAD, fights.ETTIN, fights.STEAM, fights.MINUS
said, plain, cards, runs = fights.said, fights.plain, fights.cards, fights.runs
FIXTURE = 'resurrectionforestfixture'
HOOKS = ['forest', 'forest-desc', 'forestsearch', 'battle-victory', 'battle-defeat', 'footer-forest']
POND = f'runmodule.php?module={FIXTURE}&op='
SEARCH, FIGHT, RUN, SPECIAL = 'forest.php?op=search', 'forest.php?op=fight', 'forest.php?op=run', 'forest.php?op=specialty'
TIRED = 'You are too tired to search the forest any longer today. Perhaps tomorrow you will have more energy.'
STORY = ('The Forest, home to evil creatures and evildoers of all sorts. The thick foliage of the forest restricts your view to only a few yards in most places. The paths would be '
         'imperceptible except for your trained eye. You move as silently as a soft breeze across the thick moss covering the ground, wary to avoid stepping on a twig or any of the numerous '
         'pieces of bleached bone that populate the forest floor, lest you betray your presence to one of the vile beasts that wander the forest.')
FLED = 'You have successfully fled your opponent!'
ETTIN_SAID, STEAM_SAID = 'They did all right until they hit each other.', 'There was just enough steam left to make an espresso.'
# Each search as its button says it: (its type or None for the Dragon's, its key, its words, the second line under them).
PLAIN, SLUM = ('', 'L', 'Look for Something to Kill', '10 forest fights left today'), ('slum', 'S', 'Go Slumming', 'Weaker foes')
THRILL, SUICIDE = ('thrill', 'T', 'Go Thrillseeking', 'Tougher foes'), ('suicide', '*', 'Search Suicidally', 'The toughest foes')
DRAGON = (None, 'G', 'Seek Out the Green Dragon', '')
# What making a page writes in an account, whatever the page.
PAGE = ('laston', 'allowednavs', 'restorepage', 'gentime', 'gentimecount', 'gensize')

MODULE = """<?php
function NAME_getmoduleinfo(){return ['name'=>'Forest Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_forest_does', '')), true);}
function NAME_dohook($hook,$args){
	global $session;
	db_query("INSERT INTO settings (setting,value) VALUES (?,'1') ON DUPLICATE KEY UPDATE value=value+1", true, [substr('fixture:'.$hook, 0, 20)]);
	if ($hook==='forest') {
		if (NAME_does('lake')) addnav('L?The Lake', 'runmodule.php?module=NAME&op=lake');
		if (NAME_does('noslums')) blocknav('forest.php?op=search&type=slum');
		if (NAME_does('nosearch')) blocknav('forest.php?op=search', true);
		if (NAME_does('line')) output('`3The fixture adds a line of its own.`0`n');
		if (NAME_does('gold')) $session['user']['gold'] += 7;
		if (NAME_does('half')) $session['user']['gold'] += 0.4;
	}
	if ($hook==='forest-desc' && NAME_does('desc')) output('`2The fixture adds to the story.`0`n');
	if ($hook==='forestsearch' && NAME_does('circle')) { blocknav('forest.php'); output('`2The fixture leads you round in a circle.`0`n'); }
	if (($hook==='battle-victory' || $hook==='battle-defeat') && NAME_does('reads')) set_module_pref('read', $args['fightoutput'], 'NAME');
	if ($hook==='battle-victory' && NAME_does('cheers')) output('`5The fixture cheers.`0`n');
	if ($hook==='battle-defeat' && NAME_does('sighs')) output('`5The fixture sighs.`0`n');
	if ($hook==='footer-forest' && NAME_does('late')) $session['user']['gems'] += 1;
	return $args;
}
// A host's module with fights of its own: battle.php and what follows it, or what follows it alone.
function NAME_run(){
	global $session,$options,$newenemies,$badguy;
	require_once 'lib/forestoutcomes.php';
	$op=httpget('op');
	$foe=db_query('SELECT * FROM creatures WHERE creatureid=304')[0];
	foreach ($foe as $name=>$value) if ($value===null) unset($foe[$name]); elseif (ctype_digit((string)$value)) $foe[$name]=(int)$value;
	$foes=[json_decode((string)getsetting('fixture_forest_foe', '{}'), true)+['creaturemaxhealth'=>84,'playerstarthp'=>500,'diddamage'=>1,'dead'=>false,'istarget'=>true]+$foe];
	page_header('The Pond');
	output('`2You fish.`0`n');
	if ($op==='win' || $op==='lose') {
		$session['user']['badguy']=createstring(['enemies'=>$foes,'options'=>['type'=>'pond','maxattacks'=>4,'didsurprise'=>1]]);
		httpset('op', 'fight');
		$victory=false; $defeat=false;
		require 'battle.php';
		$session['user']['badguy']='';
		if ($victory) { forestvictory($newenemies); addnav('Back to the village', 'village.php'); }
		elseif ($defeat) forestdefeat($newenemies, 'at the pond');
		else output('`2Neither.`0`n');
	} elseif ($op==='plainwin') {
		$options=['experience'=>[89]];
		output('`#The water is blue,');
		forestvictory($foes);
		output('`2You fish on.`0`n');
		addnav('Back to the village', 'village.php');
	} elseif ($op==='plainlose') {
		$badguy=$foes[0];
		forestdefeat($foes, 'at the pond');
	}
	page_footer();
}
"""


class ForestPageHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'foe', 'stored_fight', 'journey', 'row', 'assertCard',
                  'foes', 'everything', 'seed', 'page', 'show', 'form', 'actions', 'press', 'until', 'keys', 'older_template', 'assertSameAnswer', 'assertSmall'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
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

    @classmethod
    def tearDownClass(cls):
        try:
            cls.second.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', [FIXTURE, 'outhouse'])
        for name, value in (('suicide', 0), ('suicidedk', 10), ('multifightdk', 10), ('dropmingold', 1), ('forestgemchance', 10 ** 6), ('forestexploss', 10), ('addexp', 5),
                            ('fixture_forest_does', ''), ('fixture_forest_foe', '{}')):
            self.setting(name, value)

    tearDown = fights.FightPageHttpTests.__dict__['tearDown']

    # What a page has -------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_forest_does', ' '.join(what))

    def ran(self):
        """How often each of the forest's hooks ran since the last time this was asked."""
        found = {row['setting']: int(row['value']) for row in self.query("SELECT setting,value FROM settings WHERE setting LIKE 'fixture:%'")}
        self.query("DELETE FROM settings WHERE setting LIKE 'fixture:%'")
        return found.get('fixture:forest', 0), found.get('fixture:forest-desc', 0)

    def next(self, body):
        """The block of what to do next, once on the page at the most: its HTML, or ''."""
        found = re.findall(r'<div class="rz-next rz-next-ways">.*?</div>', body, re.S)
        self.assertLessEqual(len(found), 1)
        return found[0] if found else ''

    def searches(self, body):
        """The page's searches in their order, as SLUM and the others above say them. Each is the POST it always was, sent once
        from the page, with the one-use token they share; the first is the one gold button, across the whole width."""
        block, found, tokens = self.next(body), [], set()
        for number, (action, main, inside, look, attributes, words) in enumerate(re.findall(
                r'<form method="POST" action="([^"]+)" class="rz-next-form( rz-next-main)?">(.*?)<button class="([^"]+)"([^>]*)>(.*?)</button></form>', block, re.S)):
            fields = dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)">', inside))
            kind = fields.get('type')
            self.assertEqual({'csrf_token', 'action_token'} | ({'type'} if kind is not None else set()), set(fields))
            self.assertEqual(SEARCH if kind is not None else 'forest.php?op=dragon', html.unescape(action))
            gold = kind == ''
            self.assertEqual((' rz-next-main' if gold else '', 'button rz-button-primary' if gold else 'button', gold), (main, look, kind == '' and number == 0))
            if kind is not None:
                tokens.add(fields['action_token'])
            key = re.fullmatch(r' data-rz-key="(.)" aria-keyshortcuts="\1" data-rz-once', attributes).group(1)
            shown = re.fullmatch(r'<span class="rz-key" aria-hidden="true">(.)</span><span class="rz-two"><b>([^<]*)</b>(?: <small>([^<]*)</small>)?</span>', words)
            self.assertEqual(key, shown.group(1))
            found.append((kind, key, html.unescape(shown.group(2)), html.unescape(shown.group(3) or '')))
        self.assertEqual(block.count('<form'), len(found))
        self.assertEqual(len(found), body.count('op=search"') + body.count('op=dragon"'), 'a search outside the block')
        self.assertLessEqual(len(tokens), 1)
        return found

    def result(self, body):
        """A win's or a loss's words: ([(a heading, [its lines])], {what: how much}, whether it is a loss)."""
        boxes = re.findall(r'<section class="rz-answer( rz-answer-lost)?" role="status">(.*?)</section>', body, re.S)
        self.assertEqual(1, len(boxes), said(body)[:900])
        lost, box = boxes[0]
        words, _, numbers = box.partition('<ul class="rz-gains">')
        rows = lambda lines: [plain(row) for line in re.findall(r'<(?:p|div class="rz-answer-line")>(.*?)</(?:p|div)>(?=<(?:p>|div class="rz-answer-line">)|\s*\Z)', lines, re.S)  # noqa: E731
                              for row in re.split(r"(?<=</div>)\s*(?=<div class='rz-center'>)", line)]
        parts = [(plain(heading), rows(lines)) for heading, lines in re.findall(r'<h2>(.*?)</h2>(.*?)(?=<h2>|\Z)', words, re.S)]
        gains = {}
        for icon, number, what in re.findall(r'<li><img class="rz-gain-icon" src="assets/icons/([a-z]+)\.svg[^"]*" alt="" width="28" height="28"><span class="rz-gain-text">'
                                             r'<b class="rz-gain-number">([^<]*)</b> <span class="rz-gain-words">([^<]*)</span></span></li>', numbers):
            self.assertRegex(html.unescape(number), r'\A[+' + MINUS + r']\d[\d,]*\Z')
            self.assertEqual({'gold': 'gold', 'experience': 'experience', 'gem': 'gems'}[what], icon)
            gains[what] = int(html.unescape(number).replace(',', '').replace(MINUS, '-'))
        self.assertEqual(numbers.count('<li>'), len(gains))
        return parts, gains, lost != ''

    def order(self, body):
        """The parts of a page after a fight, in the page's order."""
        names = {'rz-fighters': 'cards', 'rz-answer': 'result', 'rz-next rz-next-ways': 'next', 'rz-fightbar rz-placebar': 'places', 'rz-fightbar': 'bar', 'rz-battle-log': 'lines',
                 'rz-battle-group rz-battle-group-special': 'special', 'rz-battle-result rz-battle-result-victory': 'old', 'rz-battle-result rz-battle-result-defeat': 'old'}
        found = [names[name] for name in re.findall(r'<(?:div|section) class="(rz-fighters|rz-answer(?= |")|rz-next rz-next-ways|rz-fightbar rz-placebar|rz-fightbar|rz-battle-log|'
                                                    r'rz-battle-group rz-battle-group-special|rz-battle-result rz-battle-result-[a-z]+)[" ]', body[body.index('<h1'):body.index('</main>')])]
        self.assertEqual(len(set(found)), len(found), found)
        return found

    def menu(self, body):
        """The menu's links: {what it says: its address}, each with no counter."""
        nav = re.search(r'<nav [^>]*id="rz-nav".*?</nav>', body, re.S)
        links = re.findall(r'<a href="([^"]+)"[^>]*>(.*?)</a>', nav.group(0) if nav else '', re.S)
        return {re.sub(r'\A(?:.(?= ))? ', '', plain(re.sub(r'<span class="rz-key"[^>]*>.*?</span>', ' ', words))).strip(): re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(link)) for link, words in links}

    def places(self, body):
        """The two links over a phone's tabs, where Fight and Run stood: [(words, address)]."""
        bar = re.search(r'<div class="rz-fightbar rz-placebar">(.*?)</div>', body, re.S)
        return [(html.unescape(words), html.unescape(link)) for link, words in re.findall(r'<a class="button" href="([^"]+)">([^<]*)</a>', bar.group(1) if bar else '')]

    def unchanged(self, before, after):
        """The two accounts are one, but for what making a page writes."""
        self.assertEqual({k: v for k, v in before.items() if k not in PAGE}, {k: v for k, v in after.items() if k not in PAGE})

    def forest(self, client, address='forest.php'):
        return self.show(client, address, 'The Forest')

    def win(self, client, *foes, kind='forest', seen=lambda body: True, **fields):
        """The player beats these foes with one press of Fight: (the account before it, the request, its page)."""
        def prepare():
            self.stored_fight(client, kind, *foes, **{'hitpoints': 500, **fields})
            return self.show(client, fights.KINDS[kind][2])
        def press(page):
            before = self.row(client)
            return before, *self.press(client, page, fights.FIGHT[kind])
        return self.until(prepare, press, lambda body: 'You Have Slain' in body and seen(body))

    def lose(self, client, *foes, kind='forest', address=None, seen=lambda body: True, sent=(), **fields):
        def prepare():
            self.stored_fight(client, kind, *foes, **{'hitpoints': 1, 'defense': 0, 'alive': 1, 'gold': 1457, 'experience': 7000, **fields})
            return self.show(client, fights.KINDS[kind][2])
        def press(page):
            before = self.row(client)
            return before, *self.press(client, page, address or fights.FIGHT[kind], **dict(sent))
        return self.until(prepare, press, lambda body: 'You Have Been Slain' in body and seen(body))

    # The searches ----------------------------------------------------------------------------------------------------

    def test_each_search_from_the_forests_page_is_one_press(self):
        for name, value in (('suicide', 1), ('suicidedk', 0)):
            self.setting(name, value)
        words = {'': None, 'slum': "contain foes that you're a bit more comfortable with.", 'thrill': 'hoping to find one of them injured.', 'suicide': 'looking for the biggest and baddest ones there.'}
        client = self.player('SearchOnce')
        for kind, says in words.items():
            with self.subTest(kind=kind or 'plain'):
                self.put(client.acctid, badguy='', turns=10, hitpoints=500, bufflist='a:0:{}')
                forest = self.forest(client)
                self.assertEqual([PLAIN, SLUM, THRILL, SUICIDE], self.searches(forest))
                request, body = self.press(client, forest, SEARCH, type=kind)
                self.assertEqual(['cards', 'bar', 'lines', 'special'], self.order(body))
                self.assertEqual(9, int(self.row(client)['turns']))
                self.assertEqual(1, len(self.foes(client)))
                for other in filter(None, words.values()):
                    self.assertEqual(other == says, other in said(body), other)
                # Pressed again, and with another search of the same page: the page the first press gave, and nothing more.
                self.assertSameAnswer(client, request, body)
                for other in words:
                    status, _, answer = client.request(*self.form(forest, SEARCH, type=other))
                    self.assertEqual((409, body), (status, answer), other)
                self.assertEqual(9, int(self.row(client)['turns']))

    def test_who_is_offered_which_search(self):
        """1.1.2's conditions, each at its edge: Slumming from level 2, the suicidal search by its two settings, the Dragon at
        level 15 to one who has not sought it, in a place that has a forest (with the cities on, the capital has none). The count
        of fights counts one as one."""
        one = ('', 'L', 'Look for Something to Kill', '1 forest fight left today')
        cases = [({'level': 1}, {}, [PLAIN, THRILL]), ({'level': 2}, {}, [PLAIN, SLUM, THRILL]), ({'level': 14}, {}, [PLAIN, SLUM, THRILL]), ({'turns': 1}, {}, [one, SLUM, THRILL]),
                 ({'turns': 1250}, {}, [(*PLAIN[:3], '1,250 forest fights left today'), SLUM, THRILL]),
                 ({'dragonkills': 3}, {'suicide': 1, 'suicidedk': 4}, [PLAIN, SLUM, THRILL]), ({'dragonkills': 3}, {'suicide': 1, 'suicidedk': 3}, [PLAIN, SLUM, THRILL, SUICIDE]),
                 ({'dragonkills': 3}, {'suicide': 0, 'suicidedk': 3}, [PLAIN, SLUM, THRILL]),
                 ({'level': 15}, {}, [PLAIN, SLUM, THRILL, DRAGON]), ({'level': 15, 'seendragon': 1}, {}, [PLAIN, SLUM, THRILL]), ({'level': 15, 'location': 'Degolburg'}, {}, [PLAIN, SLUM, THRILL]),
                 ({'level': 15, 'dragonkills': 3}, {'suicide': 1, 'suicidedk': 3}, [PLAIN, SLUM, THRILL, SUICIDE, DRAGON])]
        client = self.player('OfferedWhat')
        for fields, settings, wanted in cases:
            with self.subTest(fields=fields, settings=settings):
                kills = fields.get('dragonkills', 0)
                self.put(client.acctid, **{'level': 8, 'turns': 10, 'seendragon': 0, 'dragonkills': 0, 'location': 'Romar', 'dragonpoints': self.serialized(['at'] * kills), **fields})
                for name, value in {'suicide': 0, 'suicidedk': 10, **settings}.items():
                    self.setting(name, value)
                body = self.forest(client)
                self.assertEqual(wanted, self.searches(body))
                self.assertNotIn(TIRED, said(body))
                # Each has 1.1.2's key, and the menu has none of them.
                self.assertLessEqual({(key, 'press') for _, key, _, _ in wanted}, {tuple(entry[:2]) for entry in self.keys(body)})
                self.assertEqual({"Healer's Hut": 'healer.php', 'The Outhouse': 'runmodule.php?module=outhouse', 'Return to ' + fields.get('location', 'Romar'): 'village.php'}, self.menu(body))

    def test_a_search_a_module_blocks_is_not_offered(self):
        """blocknav() on the address 1.1.2's link had, in the forest's own hook, as it hid that link."""
        client = self.player('BlockedOnes', level=15, location='Romar')
        for what, wanted in (('noslums', [PLAIN, THRILL, DRAGON]), ('nosearch', [DRAGON])):
            self.does(what)
            body = self.forest(client)
            self.assertEqual(wanted, self.searches(body), what)
            allowed = self.read(self.row(client)['allowednavs'])
            self.assertEqual((PLAIN in wanted, True), (SEARCH in allowed, 'forest.php?op=dragon' in allowed), what)

    def test_seeking_the_green_dragon_is_one_press(self):
        client = self.player('SeeksDragon', level=15, location='Romar')
        request, body = self.press(client, self.forest(client), 'forest.php?op=dragon')
        self.assertIn('You approach the blackened entrance of a cave deep in the forest', said(body))
        self.assertEqual((1, 10), (int(self.row(client)['seendragon']), int(self.row(client)['turns'])))
        # The cave's two ways are its forms, in the page; it has no menu (maintenance task 63).
        self.assertEqual({}, self.menu(body))
        self.assertEqual(['dragon.php?op=begin', 'inn.php?op=fleedragon'], re.findall(r'<form method="POST" action="([^"]+)"', body))
        self.assertLessEqual({'dragon.php', 'dragon.php?op=begin', 'inn.php?op=fleedragon'}, {address.split('&c=')[0].split('?c=')[0] for address in self.read(self.row(client)['allowednavs'])})
        self.assertSameAnswer(client, request, body)

    def test_with_no_forest_fights_left(self):
        client = self.player('TooTired')
        with_turns = self.form(self.forest(client), SEARCH, type='')
        self.put(client.acctid, turns=0)
        body = self.forest(client)
        self.assertEqual([], self.searches(body))
        self.assertEqual(TIRED, plain(self.next(body)))
        self.assertIn(TIRED + ' ' + STORY, said(body))
        # A search posted all the same is this page, and nothing is spent.
        for request in (with_turns, (SEARCH, {**with_turns[1], 'type': 'thrill'})):
            self.allow(client.acctid, SEARCH)
            before = self.row(client)
            body = self.page(client.request(*request), 200, 'The Forest')
            self.assertIn(TIRED + ' ' + STORY, said(body))
            self.assertEqual([], self.searches(body))
            self.unchanged(before, self.row(client))
        # The Green Dragon costs no forest fight.
        self.put(client.acctid, level=15, location='Romar')
        body = self.forest(client)
        self.assertEqual([DRAGON], self.searches(body))
        self.assertIn(TIRED, plain(self.next(body)))
        self.press(client, body, 'forest.php?op=dragon')
        self.assertEqual(1, int(self.row(client)['seendragon']))

    def test_who_gets_no_search(self):
        client = self.player('GetsNone')
        def none(body, title='The Forest'):
            self.page((200, None, body), 200, title)
            self.assertEqual(('', []), (self.next(body), self.searches(body)))
            self.assertNotIn(TIRED, said(body))
            return body
        # The dead have one way on: no healer, and nothing a module adds.
        self.does('lake')
        self.put(client.acctid, alive=0, hitpoints=0)
        body = none(self.forest(client))
        self.assertIn(STORY, said(body))
        way = list(self.read(self.row(client)['allowednavs']))
        # And their own page, by their portrait and name (maintenance task 94).
        self.assertEqual({'shades.php', f'bio.php?char={client.acctid}&ret=shades.php'}, {re.sub(r'[?&]c=[0-9-]+\Z', '', link) for link in way})
        self.page(client.request(way[-1]), 200, 'Land of the Shades')
        self.does()
        # A fight that is stored: the forest's own is shown in the page's place, another's leaves the page without them.
        self.stored_fight(client, 'forest', self.foe(ETTIN, 90, 90), alive=1, hitpoints=500)
        self.assertEqual(['cards', 'bar', 'special'], self.order(none(self.show(client, 'forest.php'))))
        self.stored_fight(client, 'road', self.foe(ETTIN, 90, 90))
        self.assertIn(STORY, said(none(self.forest(client))))
        # An event that is open: its own page in the forest, and the healer's page without them.
        self.query("UPDATE modules SET active=1 WHERE modulename='darkhorse'")
        self.put(client.acctid, badguy='', specialinc='module:darkhorse')
        # The tavern's own title, its name, in place of "Something Special!" (maintenance task 65).
        tavern = said(none(self.show(client, 'forest.php'), 'Dark Horse Tavern'))
        self.assertIn('A cluster of trees nearby looks familiar', tavern)
        self.assertNotIn('Something Special!', tavern)
        self.put(client.acctid, specialinc='module:darkhorse')
        self.assertIn('You think you had best leave.', said(none(self.show(client, 'healer.php'), "Healer's Hut")))
        # A buff list the search refuses: each effect is one the game knows, and the two together leave less than no attack.
        buffs = {'curse': {'name': 'Curse', 'rounds': 5, 'tempstat-attack': -17, 'schema': 'battle'},
                 'share': {'name': 'Share', 'rounds': 5, 'atkmod': '(<attack>?(1+((1+floor(<level>/5))/<attack>)):0)', 'schema': 'battle'}}
        self.put(client.acctid, specialinc='', bufflist=self.serialized(buffs))
        self.assertIn(STORY, said(none(self.forest(client))))
        self.put(client.acctid, bufflist='a:0:{}')
        self.assertEqual([PLAIN, SLUM, THRILL], self.searches(self.forest(client)))

    def test_the_old_addresses_show_the_forests_page(self):
        client = self.player('OldAddress', level=15, location='Romar')
        for address in (SEARCH, SEARCH + '&type=slum', SEARCH + '&type=thrill', SEARCH + '&type=suicide', 'forest.php?op=dragon', 'forest.php?op=dragon&type=slum'):
            with self.subTest(address=address):
                before = self.row(client)
                body = self.forest(client, address)
                self.assertEqual([PLAIN, SLUM, THRILL, DRAGON], self.searches(body))
                self.assertIn(STORY, said(body))
                self.unchanged(before, self.row(client))
        # Their searches work as the page's own do; an address no search ever had is refused.
        self.press(client, self.forest(client, SEARCH + '&type=slum'), SEARCH, type='thrill')
        self.assertEqual(9, int(self.row(client)['turns']))
        self.put(client.acctid, badguy='')
        self.allow(client.acctid, SEARCH + '&type=other')
        self.assertIn('Invalid Forest action.', said(self.page(client.request(SEARCH + '&type=other'), 400)))

    # The rollover ----------------------------------------------------------------------------------------------------

    def new_day(self, client):
        """From the page that says a day waits to the page its way on leads to."""
        waiting = self.page(client.request('newday.php'), 200, 'A New Day Awaits')
        status, headers, _ = client.request(*self.form(waiting, 'newday.php', newday='normal'))
        self.assertEqual((303, 'newday.php'), (status, headers['Location']))
        day = self.page(client.request('newday.php'), 200, 'A New Day')
        ways = re.findall(r'<a href="([^"]+)"[^>]*class="button rz-button-primary[^"]*">', day)
        self.assertEqual(1, len(ways), said(day)[:600])
        return html.unescape(ways[0]), self.page(client.request(html.unescape(ways[0])), 200, 'The Forest')

    def test_the_forests_page_begins_the_day_that_is_due(self):
        for number, address in enumerate(('forest.php', SEARCH, SEARCH + '&type=thrill', 'forest.php?op=dragon')):
            with self.subTest(address=address):
                client = self.player(f'DayDue{number}')
                self.put(client.acctid, turns=0, level=15, lastnewday='2000-01-01')
                self.allow(client.acctid, address)
                status, headers, body = client.request(address)
                self.assertEqual((302, 'newday.php'), (status, headers['Location'].split('?')[0]), said(body)[:300] if '<h1' in body else body[:300])
                way, forest = self.new_day(client)
                self.assertRegex(way, r'\A' + re.escape(address) + r'[?&]c=[0-9-]+\Z')
                turns = int(self.row(client)['turns'])
                self.assertGreater(turns, 0)
                self.assertEqual((*PLAIN[:3], f'{turns} forest fights left today'), self.searches(forest)[0])
                # And the first press works.
                self.press(client, forest, SEARCH, type='')
                self.assertEqual(turns - 1, int(self.row(client)['turns']))
        # Not while a fight is stored, nor while an event is open.
        client = self.player('DayWaits')
        self.stored_fight(client, 'forest', self.foe(ETTIN, 90, 90), lastnewday='2000-01-01')
        self.assertEqual('bar', self.order(self.show(client, 'forest.php'))[1])
        self.stored_fight(client, 'road', self.foe(ETTIN, 90, 90))
        self.assertIn(STORY, said(self.forest(client)))
        self.query("UPDATE modules SET active=1 WHERE modulename='findgold'")
        self.put(client.acctid, badguy='', specialinc='module:findgold')
        self.assertIn('Something Special! L Look Closer', said(self.show(client, 'forest.php')))

    def test_a_button_from_the_day_before(self):
        for number, (address, values) in enumerate(((SEARCH, {'type': ''}), (SEARCH, {'type': 'thrill'}), ('forest.php?op=dragon', {}))):
            with self.subTest(address=address, **values):
                client = self.player(f'DayBefore{number}', level=15, location='Romar')
                request = self.form(self.forest(client), address, **values)
                self.put(client.acctid, lastnewday='2000-01-01')
                before = self.row(client)
                for _ in range(2):
                    self.allow(client.acctid, request[0])
                    answer = client.request(*request)
                    way = self.assertSmall(answer, 'Begin the new day', 'forest.php')
                    self.assertIn('A new day has begun.', said(answer[2]))
                    self.assertNotIn('Nothing was changed', said(answer[2]))
                self.unchanged(before, self.row(client))
                status, headers, _ = client.request(way)
                self.assertEqual((302, 'newday.php'), (status, headers['Location'].split('?')[0]))
                way, forest = self.new_day(client)
                self.assertRegex(way, r'\Aforest\.php[?&]c=[0-9-]+\Z')
                self.press(client, forest, address, **values)

    # The first press always works ------------------------------------------------------------------------------------

    def test_a_page_whose_hooks_change_the_player_still_has_searches_that_work(self):
        """The tokens are made after everything on the page has changed what it changes, and of the player as the next request
        reads them."""
        client = self.player('ChangesMe')
        for what, name, value in (('gold', 'gold', 107), ('half', 'gold', 100), ('late', 'gems', 1)):
            for where in ('forest', 'win'):
                with self.subTest(what=what, where=where):
                    self.does()
                    self.put(client.acctid, badguy='', gold=100, gems=0, turns=10, hitpoints=500)
                    if where == 'win':
                        self.stored_fight(client, 'forest', self.foe(ETTIN, 1, 84, creaturegold=0))
                        _, body = self.until(lambda: self.show(client, FIGHT), lambda page: (self.does(what), self.press(client, page, FIGHT)[1]), lambda page: 'You Have Slain' in page)
                    else:
                        self.does(what)
                        body = self.forest(client)
                    self.assertEqual(value, int(self.row(client)[name]))
                    turns = int(self.row(client)['turns'])
                    self.press(client, body, SEARCH, type='thrill')
                    self.assertEqual(turns - 1, int(self.row(client)['turns']))

    def test_the_searches_of_a_page_shown_again_after_signing_in(self):
        """The page the player left, the forest's or a win's, comes back with searches that work in the new session."""
        for where, name in (('forest', 'BackAgain'), ('win', 'BackFromWin')):
            with self.subTest(where=where):
                client = self.player(name)
                left = self.forest(client) if where == 'forest' else self.win(client, self.foe(ETTIN, 1, 84, diddamage=1), turns=10)[-1]
                other, status, _ = self.sign_in(name, fights.PASSWORD)
                self.assertEqual(303, status)
                other.acctid = client.acctid
                body = self.page(other.request('badnav.php'), 200, 'The Forest')
                self.assertEqual([PLAIN, SLUM, THRILL], self.searches(body))
                self.assertEqual(self.places(left), self.places(body))
                self.press(other, body, SEARCH, type='slum')
                self.assertEqual(9, int(self.row(client)['turns']))

    def test_a_key_is_the_searches_before_a_modules_link(self):
        self.does('lake')
        client = self.player('LakeKey')
        body = self.forest(client)
        self.assertEqual([PLAIN, SLUM, THRILL], self.searches(body))
        keys = {key[0]: key[1:] for key in self.keys(body)}
        self.assertEqual(['press'], keys['L'])
        self.assertIn(POND + 'lake', self.menu(body)['The Lake'])
        self.assertEqual(['healer.php', 'village.php', 'village.php'], [re.sub(r'[?&]c=[0-9-]+\Z', '', keys[key][1]) for key in 'HVR'])

    # A win -----------------------------------------------------------------------------------------------------------

    def assertWin(self, client, before, body, parts, gem=0, turns=0, searches=(PLAIN, SLUM, THRILL), start=None, home='Degolburg'):
        """All a win's page has: its order, its words and nothing else, its gains, which are what the account changed by, and
        the forest's menu, its searches and its two links under them."""
        self.page((200, None, body), 200, 'The Forest')
        self.assertEqual(['cards', 'result', 'next', 'places', 'lines'], self.order(body))
        found, gains, lost = self.result(body)
        self.assertFalse(lost)
        self.assertEqual(parts, found)
        after, start = self.row(client), start or before
        change = {'gold': int(after['gold']) - int(start['gold']), 'experience': int(after['experience']) - int(start['experience']), 'gem': int(after['gems']) - int(start['gems'])}
        self.assertEqual({what: number for what, number in change.items() if number or what == 'experience'}, gains)
        self.assertEqual((gem, turns, ''), (change['gem'], int(after['turns']) - int(before['turns']), after['badguy']))
        # What the gains and the heading say now is said nowhere else.
        for old in ('You have slain', 'gold!', 'total experience', 'Victory'):
            self.assertNotIn(old, said(body))
        self.assertEqual(list(searches), [search if search[0] != '' else (*search[:3], '10 forest fights left today' if int(after['turns']) == 10 else search[3]) for search in self.searches(body)])
        self.assertEqual({"Healer's Hut": 'healer.php', 'The Outhouse': 'runmodule.php?module=outhouse', 'Return to ' + home: 'village.php'}, self.menu(body))
        self.assertEqual([("Healer's Hut", 'healer.php'), ('Return to ' + home, 'village.php')], self.places(body))
        self.assertNotIn(STORY[:40], said(body))
        return found, gains

    def test_a_win_over_one_foe_or_more(self):
        client = self.player('WinsOver')
        ettin, steam = self.foe(ETTIN, 1, 84, diddamage=1), self.foe(STEAM, 0, 84, diddamage=1)
        silent = self.foe(ETTIN, 0, 84, diddamage=1, creaturename='Quiet One')
        del silent['creaturelose']
        slain, steamed = ('You Have Slain Ettin Warrior!', [ETTIN_SAID]), ('You Have Slain Steam Elemental!', [STEAM_SAID])
        for foes, parts in (([ettin], [slain]), ([steam, ettin], [steamed, slain]), ([self.foe(ETTIN, 0, 84, diddamage=1), ettin], [slain, slain]),
                            # A foe with no last words says none: 1.1.2 repeated the last foe's.
                            ([steam, silent, ettin], [steamed, ('You Have Slain Quiet One!', []), slain])):
            with self.subTest(foes=[foe['creaturename'] for foe in foes]):
                before, _, body = self.win(client, *foes)
                self.assertWin(client, before, body, parts)
                self.assertEqual(['player'] + ['foe'] * len(foes), [card['kind'] for card in cards(body)])

    def test_a_win_says_why_the_experience_was_more_or_less(self):
        client = self.player('MoreOrLess')
        worth = int(self.creatures[ETTIN]['creatureexp'])
        for step, says in ((1, '***Because of the difficult nature of this fight, you are awarded an additional {0} experience!'), (0, None),
                           (-1, '***Because of the simplistic nature of this fight, you are penalized {0} experience!')):
            with self.subTest(step=step):
                before, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=1, creaturelevel=8 + step))
                change = round(worth * 0.25)
                total = worth + step * change
                lines = [] if step == 0 else [says.format(change), f"({worth} {'+' if step > 0 else '-'} {change} = {total})"]
                _, gains = self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', [ETTIN_SAID, *lines])])
                self.assertEqual(total, gains['experience'])

    def test_a_win_with_instant_experience(self):
        """Each foe's part is paid as it falls, in a line of its own; the gains are the whole fight's, as the account has them,
        and the last line says what the end of the fight added or took."""
        self.setting('instantexp', 1)
        client = self.player('PaidAtOnce')
        for step in (0, 1, -1):
            with self.subTest(step=step):
                foes = [self.foe(ETTIN, 1, 84, diddamage=1, creaturelevel=8 + step), self.foe(STEAM, 1, 84, diddamage=1, creaturelevel=8 + step, creatureattack=1)]
                def prepare():
                    self.stored_fight(client, 'forest', *foes, hitpoints=500, attack=60, turns=10)
                    return self.row(client), self.show(client, FIGHT)
                def press(given):
                    (start, page), paid = given, 0
                    for _ in range(4):
                        before = self.row(client)
                        _, page = self.press(client, page, FIGHT)
                        paid += sum(int(part) for part in re.findall(r'You receive (\d+) experience!', said(page)))
                        if self.row(client)['badguy'] == '':
                            break
                    return start, before, paid, page
                start, before, paid, body = self.until(prepare, press, lambda page: 'You Have Slain' in page and 'experience!' in page)
                parts, gains, _ = self.result(body)
                self.assertEqual(['You Have Slain Ettin Warrior!', 'You Have Slain Steam Elemental!'], [heading for heading, _ in parts])
                self.assertEqual(int(self.row(client)['experience']) - int(start['experience']), gains['experience'])
                self.assertWin(client, before, body, parts, start=start)
                more = gains['experience'] - paid
                why = [f'***Because of the {nature} nature of this fight, you are {what} {abs(more)} experience!' for nature, what, so in
                       (('difficult', 'awarded an additional', more > 0), ('simplistic', 'penalized', more < 0)) if so]
                self.assertEqual([[ETTIN_SAID], [STEAM_SAID, *why]], [lines for _, lines in parts])

    def test_a_win_with_a_gem_and_one_with_no_gold(self):
        client = self.player('GemNoGold')
        self.setting('forestgemchance', 1)
        before, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=1))
        _, gains = self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', [ETTIN_SAID, 'You find A GEM!'])], gem=1)
        self.assertEqual(['gold', 'experience', 'gem'], list(gains))
        self.setting('forestgemchance', 10 ** 6)
        before, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=1, creaturegold=0))
        _, gains = self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', [ETTIN_SAID])])
        self.assertEqual(['experience'], list(gains))

    def test_a_flawless_win_of_each_kind(self):
        client = self.player('NotAScratch')
        ettin = {'diddamage': 0}
        for foe, fields, says, turns in ((ettin, {}, 'You receive an extra turn!', 1), ({**ettin, 'creaturelevel': 7}, {}, 'A more difficult fight would have yielded an extra turn.', 0),
                                         (ettin, {'experience': 99999}, 'Your master is waiting. A flawless fight yields no extra turn until you have trained.', 0),
                                         ({**ettin, 'denyflawless': 'It was asleep.'}, {}, 'It was asleep.', 0)):
            with self.subTest(says=says):
                before, _, body = self.win(client, self.foe(ETTIN, 1, 84, **foe), seen=lambda page: 'Flawless' in page, turns=9 if turns else 10, **{'experience': 4980, **fields})
                lines = self.result(body)[0][0][1]
                extra = [line for line in lines if line.startswith(('***', '('))]
                self.assertEqual(2 if foe.get('creaturelevel') else 0, len(extra))
                self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', [ETTIN_SAID, *extra, '~~ Flawless Fight! ~~', says])], turns=turns)
        # The road's gives no turn, and says so.
        before, _, body = self.win(client, self.foe(ETTIN, 1, 84, **ettin), kind='road', seen=lambda page: 'Flawless' in page, turns=9)
        self.assertEqual([('You Have Slain Ettin Warrior!', [ETTIN_SAID, '~~ Flawless Fight! ~~', 'This fight would have yielded an extra turn except it was during travel.'])], self.result(body)[0])
        self.assertEqual(9, int(self.row(client)['turns']))

    def test_the_mushrooms(self):
        """A win with no hit points left: the foe's last blow breaks on a shield, and kills it."""
        client = self.player('Mushrooms')
        shield = self.serialized({'shield': {'name': 'Shield', 'rounds': 9, 'damageshield': 9, 'effectmsg': '', 'effectnodmgmsg': '', 'effectfailmsg': '', 'schema': 'battle'}})
        before, _, body = self.win(client, self.foe(ETTIN, 30, 84, diddamage=1, creatureattack=60), seen=lambda page: 'mushrooms' in page, hitpoints=1, attack=1, defense=1, bufflist=shield)
        self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', [
            ETTIN_SAID, 'With your dying breath you spy a small stand of mushrooms off to the side. You recognize them as some of the ones that the healer had drying in the hut and taking a chance, '
            'cram a handful into your mouth. Even raw they have some restorative properties.'])])
        self.assertEqual('1', self.row(client)['hitpoints'])
        # A win: you are not fallen, and the card says what the last round left (maintenance task 83).
        yours, theirs = cards(body)
        self.assertEqual(('0 / 500', [], 'lost', '0'), (yours['hp'], yours['state'], yours['change'], yours['fill']))
        self.assertEqual(('0 / 84 · DEAD', ['rz-fighter-down']), (theirs['hp'], theirs['state']))

    def test_a_win_with_a_gem_and_the_mushrooms(self):
        """The gem's line keeps its color to itself: until maintenance task 83's follow-up it left one open, which the mushrooms' lines
        had. In a win with no gem they have none either."""
        client = self.player('GemMushrooms')
        shield = self.serialized({'shield': {'name': 'Shield', 'rounds': 9, 'damageshield': 9, 'effectmsg': '', 'effectnodmgmsg': '', 'effectfailmsg': '', 'schema': 'battle'}})
        mushrooms = ('With your dying breath you spy a small stand of mushrooms off to the side. You recognize them as some of the ones that the healer had drying in the hut and taking a chance, '
                     'cram a handful into your mouth. Even raw they have some restorative properties.')
        for chance, gem in ((1, ['You find A GEM!']), (10 ** 6, [])):
            with self.subTest(gem=bool(gem)):
                self.setting('forestgemchance', chance)
                before, _, body = self.win(client, self.foe(ETTIN, 30, 84, diddamage=1, creatureattack=60), seen=lambda page: 'mushrooms' in page, hitpoints=1, attack=1, defense=1, turns=10, bufflist=shield)
                self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', [ETTIN_SAID, *gem, mushrooms])], gem=len(gem))
                for line in gem:
                    self.assertEqual([(line, 'colLtWhite', False)], runs(body, line))
                self.assertPlain(body, mushrooms)

    def test_a_win_with_no_fights_left_and_one_at_level_15(self):
        client = self.player('LastFight', turns=0)
        before, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=1))
        self.assertEqual(TIRED, plain(self.next(body)))
        self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', [ETTIN_SAID])], searches=())
        self.put(client.acctid, turns=10, level=15, location='Romar')
        before, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=1, creaturelevel=15))
        self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', [ETTIN_SAID])], searches=(PLAIN, SLUM, THRILL, DRAGON), home='Romar')
        self.press(client, body, 'forest.php?op=dragon')
        self.assertEqual(1, int(self.row(client)['seendragon']))

    def test_what_a_module_says_of_a_win_and_of_a_loss_stands_in_its_place(self):
        self.does('cheers', 'line', 'sighs')
        client = self.player('ModuleSays')
        before, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=1))
        self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', ['The fixture cheers.', ETTIN_SAID])])
        # The forest hook's own words come after the fight's.
        page = said(body)
        self.assertEqual(1, page.count('The fixture adds a line of its own.'))
        self.assertGreater(page.index('The fixture adds a line of its own.'), page.index('You hit Ettin Warrior'))
        _, _, body = self.lose(client, self.foe(ETTIN, 90, 90))
        self.assertEqual('The fixture sighs.', self.result(body)[0][0][1][0])

    # A loss ----------------------------------------------------------------------------------------------------------

    def assertLoss(self, client, before, body, slayer, words=(), title='The Forest', where='in the forest'):
        """All a loss's page has, and that its two ways on are the only ones the player has and open."""
        self.page((200, None, body), 200, title)
        self.assertEqual(['cards', 'result', 'next', 'lines'], self.order(body))
        # The player's card is a fallen foe's (maintenance task 83), and the foes who stand are not.
        yours, *theirs = cards(body)
        self.assertEqual(('0 / 500 · DEAD', ['rz-fighter-down']), (yours['hp'], yours['state']))
        self.assertCard(yours, before['hitpoints'], 0, 500)
        for card in theirs:
            self.assertEqual('DEAD' in card['hp'], 'rz-fighter-down' in card['state'], card)
        parts, gains, lost = self.result(body)
        left = re.search(r'Next new day in (\d+h \d+m)', said_whole(body)).group(1)
        self.assertEqual(([(f'You Have Been Slain by {slayer}', [*words, 'All gold on hand has been lost!', '10 % of experience has been lost!',
                                                                 f"You may begin fighting again tomorrow. That's in {left}."])], True), (parts, lost))
        after = self.row(client)
        change = {what: int(after[what]) - int(before[what]) for what in ('gold', 'experience')}
        self.assertEqual({what: number for what, number in change.items() if number}, gains)
        self.assertEqual(('0', '0', '0', ''), (after['gold'], after['hitpoints'], after['alive'], after['badguy']))
        news = self.query('SELECT newstext,arguments FROM news WHERE accountid=? ORDER BY newsid DESC LIMIT 1', [client.acctid])[0]
        self.assertEqual(('`%%s`5 has been slain %s by %s.`n%s', where, slayer), (news['newstext'], *list(self.read(news['arguments']))[1:3]))
        # The two ways on, the first in gold and across the whole width, with 1.1.2's news under its own words.
        self.assertEqual([('rz-button-primary rz-next-main', 'shades.php', 'L', 'Go to the Land of the Shades', 'Earn favor while you wait'), ('', 'news.php', 'D', 'Daily News', '')], [
            (look.strip(), html.unescape(link), key, html.unescape(name), html.unescape(note)) for look, link, key, name, note in re.findall(
                r'<a class="button([^"]*)" href="([^"]+)" accesskey="(.)" aria-keyshortcuts="\3"><span class="rz-key" aria-hidden="true">\3</span><span class="rz-two"><b>([^<]*)</b>(?: <small>([^<]*)</small>)?</span></a>',
                self.next(body))])
        self.assertEqual({'L': 'shades.php', 'D': 'news.php'}, {key: link for key, _, link in self.keys(body)})
        # No menu, no way out beside the title, and nowhere else to go but the last form's own address.
        self.assertNotIn('id="rz-nav"', body)
        self.assertNotIn('rz-wayout', body)
        allowed = self.row(client)['allowednavs']
        self.assertEqual({'shades.php', 'news.php'}, {link for link in self.read(allowed) if not re.search(r'[?&]op=', link)})
        for address, name in (('shades.php', 'Land of the Shades'), ('news.php', 'Daily News')):
            self.put(client.acctid, allowednavs=allowed)
            self.page(client.request(address), 200, name)

    def test_a_loss_with_gold_and_with_none(self):
        client = self.player('LosesGold')
        for gold, experience in ((1457, 7000), (0, 7000), (1457, 0), (0, 0)):
            with self.subTest(gold=gold, experience=experience):
                before, _, body = self.lose(client, self.foe(ETTIN, 90, 90), gold=gold, experience=experience)
                self.assertLoss(client, before, body, 'Ettin Warrior')

    def test_a_loss_to_several_foes_names_the_one_that_struck(self):
        client = self.player('LosesToOne')
        # The first foe cannot hurt; the second strikes the last blow; each says its own words, in their order.
        foes = [self.foe(STEAM, 900, 900, creatureattack=0, creaturedefense=1, creaturewin='Steam rises.'), self.foe(ETTIN, 90, 90, creatureattack=300, creaturewin='Two heads laugh.')]
        before, _, body = self.lose(client, *foes, attack=60, defense=16, seen=lambda page: 'by Ettin Warrior' in page)
        self.assertLoss(client, before, body, 'Ettin Warrior', ['Steam rises.', 'Two heads laugh.'])

    def test_a_loss_on_the_road_and_one_by_an_abilitys_round(self):
        client = self.player('LosesElsewhere')
        before, _, body = self.lose(client, self.foe(ETTIN, 90, 90), kind='road')
        self.assertLoss(client, before, body, 'Ettin Warrior', title="You've been waylaid!", where='travelling to Qexelcrag')
        before, _, body = self.lose(client, self.foe(ETTIN, 90, 90), address=SPECIAL, sent={'level': '2'})
        self.assertLoss(client, before, body, 'Ettin Warrior')

    def test_a_loss_with_instant_experience(self):
        """battle.php hands over only the foes that had fallen: with none, a loss was an error and nothing was saved."""
        self.setting('instantexp', 1)
        client = self.player('LosesAtOnce')
        for kind, title, where in (('forest', 'The Forest', 'in the forest'), ('road', "You've been waylaid!", 'travelling to Qexelcrag')):
            with self.subTest(kind=kind):
                before, _, body = self.lose(client, self.foe(ETTIN, 90, 90, creaturewin='Two heads laugh.'), kind=kind)
                self.assertLoss(client, before, body, 'Ettin Warrior', ['Two heads laugh.'], title, where)
                self.assertEqual([('foe', 'Ettin Warrior')], [(card['kind'], card['name']) for card in cards(body)[1:]])

    # The lines in the text color (maintenance task 83) ---------------------------------------------------------------

    def assertPlain(self, body, *lines, bold=False):
        """Each of these lines has no color of its own, names and numbers included."""
        for line in lines:
            self.assertEqual([(line, None, bold)], runs(body, line))

    def test_what_a_search_says_first_is_in_the_text_color(self):
        self.setting('suicide', 1)
        self.setting('suicidedk', 0)
        client = self.player('TextSearch')
        heads = 'You head for the section of forest '
        for kind, line in (('slum', heads + "you know to contain foes that you're a bit more comfortable with."),
                           ('thrill', heads + 'which contains creatures of your nightmares, hoping to find one of them injured.'),
                           ('suicide', heads + 'which contains creatures of your nightmares, looking for the biggest and baddest ones there.')):
            with self.subTest(kind=kind):
                _, body = self.press(client, self.forest(client), SEARCH, type=kind)
                self.assertPlain(body, line)
                self.put(client.acctid, badguy='', hitpoints=500)
        for name, value in (('multifightdk', 0), ('multichance', 100), ('multibasemin', 3), ('multibasemax', 3), ('allowpackofmonsters', 1)):
            self.setting(name, value)
        def prepare():
            self.put(client.acctid, badguy='', hitpoints=500, turns=10)
            return self.forest(client)
        _, body = self.until(prepare, lambda page: self.press(client, page, SEARCH, type=''), lambda page: 'You encounter a group of' in page)
        names = {card['name'] for card in cards(body)[1:]}
        self.assertEqual((1, 3), (len(names), len(cards(body)[1:])))
        # 1.1.2 wrote the number with %i, which no PHP prints (maintenance task 89; until then the page said "a group of  Halfling Mage").
        self.assertPlain(body, f'You encounter a group of 3 {names.pop()}.')

    def test_what_a_win_brings_is_in_the_text_color(self):
        """Why the experience was more or less, with its sum and with instant experience; what a flawless fight brings and why it does not,
        the road's reason and a module's, which keeps the color it has of its own to itself."""
        client = self.player('TextWins')
        awarded, penalized = 'you are awarded an additional 22 experience!', 'you are penalized 22 experience!'
        for instant in (0, 1):
            self.setting('instantexp', instant)
            for step, line, total in ((1, '***Because of the difficult nature of this fight, ' + awarded, '(89 + 22 = 111)'), (-1, '***Because of the simplistic nature of this fight, ' + penalized, '(89 - 22 = 67)')):
                with self.subTest(instant=instant, step=step):
                    _, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=1, creaturelevel=8 + step, creatureexp=89))
                    self.assertPlain(body, line, *([] if instant else [total]))
                    if instant:
                        self.assertPlain(body, 'You receive 89 experience!')
        self.setting('instantexp', 0)
        flawless = lambda page: 'Flawless' in page  # noqa: E731
        for foe, fields, line, bold in (({}, {}, 'You receive an extra turn!', True), ({'creaturelevel': 7}, {}, 'A more difficult fight would have yielded an extra turn.', False),
                                        ({}, {'experience': 99999}, 'Your master is waiting. A flawless fight yields no extra turn until you have trained.', True)):
            with self.subTest(line=line):
                _, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=0, **foe), seen=flawless, **{'experience': 4980, **fields})
                self.assertPlain(body, line, bold=bold)
                # Its own line over it is as it was.
                self.assertEqual([('~~ Flawless Fight! ~~', 'colLtWhite', True)], runs(body, 'Flawless Fight!'))
        _, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=0), kind='road', seen=flawless)
        self.assertPlain(body, 'This fight would have yielded an extra turn except it was during travel.')
        _, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=0, denyflawless='It was `@asleep.'), seen=flawless)
        self.assertEqual([('It was ', None, False), ('asleep.', 'colLtGreen', False)], runs(body, 'It was asleep.'))

    def assertLossPlain(self, body):
        """A loss's lines: bold where 1.1.2's unclosed `b made them so."""
        self.assertPlain(body, 'All gold on hand has been lost!', '10 % of experience has been lost!')
        left = re.search(r'Next new day in (\d+h \d+m)', said_whole(body)).group(1)
        self.assertPlain(body, f"You may begin fighting again tomorrow. That's in {left}.", bold=True)

    def test_what_a_loss_takes_is_in_the_text_color(self):
        """In the forest, by an ability's round, on the road, and in a module's fight with a battle screen and with none."""
        client = self.player('TextLoses')
        for more in ({}, {'kind': 'road'}, {'address': SPECIAL, 'sent': {'level': '2'}}):
            with self.subTest(**more):
                self.assertLossPlain(self.lose(client, self.foe(ETTIN, 90, 90), **more)[2])
        for op in ('lose', 'plainlose'):
            with self.subTest(op=op):
                self.setting('fixture_forest_foe', json.dumps({'creaturehealth': 80}))
                def prepare():
                    self.put(client.acctid, alive=1, badguy='', gold=300, experience=7000, hitpoints=1, defense=0)
                self.assertLossPlain(self.until(prepare, lambda _: (self.show(client, POND + op, 'The Pond'),), lambda page: 'You Have Been Slain' in page)[0])
        # A win's lines with no battle screen, after a color the page left open.
        self.setting('fixture_forest_foe', json.dumps({'diddamage': 0, 'creaturelevel': 9}))
        self.put(client.acctid, alive=1, badguy='', gold=300, experience=4980, hitpoints=500, defense=16)
        body = self.show(client, POND + 'plainwin', 'The Pond')
        self.assertPlain(body, '***Because of the difficult nature of this fight, you are awarded an additional 22 experience!', '(89 + 22 = 111)')
        self.assertPlain(body, 'You receive an extra turn!', bold=True)
        self.assertIn(('The water is blue,', 'colLtCyan', False), [(words.strip(), color, thick) for words, color, thick in runs(body, 'The water is blue,')])

    def test_a_modules_hook_reads_the_fights_own_words(self):
        """battle-victory's and battle-defeat's fightoutput: every line in its words and its order, whatever its color."""
        self.does('reads')
        client = self.player('TextHook')
        def read():
            stored, = self.query("SELECT value FROM module_userprefs WHERE modulename=? AND setting='read' AND userid=?", [FIXTURE, client.acctid])
            return plain(re.sub(r'<br ?/?>|</?div[^>]*>', ' ', stored['value']))
        # A search that loses at once: what the page said before the fight, whom you met, who struck first, and the blow.
        def prepare():
            self.put(client.acctid, badguy='', alive=1, hitpoints=1, defense=0, turns=10)
            return self.forest(client)
        _, body = self.until(prepare, lambda page: self.press(client, page, SEARCH, type='thrill'), lambda page: 'You Have Been Slain' in page)
        foe = cards(body)[1]
        weapon = foe['sub'].split(' · ')[1]
        self.assertRegex(read(), re.escape('You head for the section of forest which contains creatures of your nightmares, hoping to find one of them injured. '
                                           f"You have encountered {foe['name']} which lunges at you with {weapon}! {foe['name']} surprises you and gets the first round of attack! ")
                         + '.*' + re.escape(foe['name']) + r' hits you for \d+ damage!')
        self.setting('instantexp', 1)
        self.win(client, self.foe(ETTIN, 1, 84, diddamage=1, creatureexp=89), alive=1, defense=16, attack=60)
        self.assertRegex(read(), r'You hit Ettin Warrior for \d+ damage! You receive 89 experience!\Z')

    # A flight, and what ends in the forest ---------------------------------------------------------------------------

    def flee(self, client, **fields):
        def prepare():
            self.stored_fight(client, 'forest', self.foe(ETTIN, 90, 90), hitpoints=500, **fields)
            return self.show(client, FIGHT)
        return self.until(prepare, lambda page: self.press(client, page, RUN), lambda page: FLED in said(page))

    def test_a_flight(self):
        self.does('desc')
        client = self.player('RunsAway')
        request, body = self.flee(client)
        self.page((200, None, body), 200, 'The Forest')
        self.assertEqual(['next', 'places'], self.order(body))
        self.assertEqual([PLAIN, SLUM, THRILL], self.searches(body))
        page = said(body)
        self.assertLess(page.index(FLED), page.index('Look for Something to Kill'))
        self.assertLess(page.index('Look for Something to Kill'), page.index(STORY[:40]))
        self.assertIn(STORY + ' The fixture adds to the story.', page)
        self.assertEqual([("Healer's Hut", 'healer.php'), ('Return to Degolburg', 'village.php')], self.places(body))
        self.assertEqual({"Healer's Hut": 'healer.php', 'The Outhouse': 'runmodule.php?module=outhouse', 'Return to Degolburg': 'village.php'}, self.menu(body))
        self.assertEqual('', self.row(client)['badguy'])
        self.assertSameAnswer(client, request, body)

    def test_the_two_places_open(self):
        client = self.player('TwoPlaces')
        for ended in (lambda: self.win(client, self.foe(ETTIN, 1, 84, diddamage=1))[-1], lambda: self.flee(client)[-1]):
            for address, title in (('healer.php', "Healer's Hut"), ('village.php', None)):
                self.assertIn(address, [link for _, link in self.places(ended())])
                self.page(client.request(address), 200, title)

    def test_an_event_that_ends_in_the_forest(self):
        """The search that finds gold is paid and answers itself (maintenance task 64; until then a page with "Continue encounter",
        and two more presses), whatever a module printed or blocked on the way; an event with a page of its own opens by itself,
        and ends over the searches."""
        self.setting('forestchance', 100)
        self.query("UPDATE modules SET active=1 WHERE modulename='findgold'")
        self.query("DELETE FROM module_settings WHERE modulename='findgold'")
        client = self.player('MeetsEvent')
        for what, first in (('circle', 'The fixture leads you round in a circle. '), ('', '')):
            with self.subTest(what=what):
                self.does(*filter(None, [what]))
                gold = int(self.row(client)['gold'])
                _, body = self.press(client, self.forest(client), SEARCH, type='')
                page = said(body)
                found = re.search(r'The Forest Degolburg ' + re.escape(first) + r'Something Special! Fortune smiles on you and you find (\d+) gold! \+(\d+) gold L Look for Something to Kill', page)
                self.assertIsNotNone(found, page[:600])
                self.assertEqual((gold + int(found[1]), found[1]), (int(self.row(client)['gold']), found[2]))
                self.assertEqual(['result', 'next'], self.order(body))
                self.assertEqual([PLAIN, SLUM, THRILL], self.searches(body))
                self.assertNotIn(STORY[:40], page)
                self.assertEqual(('', '', '10'), tuple(self.row(client)[name] for name in ('specialinc', 'badguy', 'turns')))
        # One with a page of its own: the search leads to it, whatever a module blocks, and its end has the searches.
        self.query("UPDATE modules SET active=(modulename='glowingstream') WHERE modulename IN ('findgold','glowingstream')")
        self.does('circle')
        status, headers, _ = client.request(*self.form(body, SEARCH, type=''))
        self.assertEqual((303, 'forest.php'), (status, headers['Location']))
        self.assertEqual('module:glowingstream', self.row(client)['specialinc'])
        body = self.page(client.request('forest.php'), 200, 'A Glowing Stream')
        self.assertIn('The fixture leads you round in a circle.', said(body))
        self.assertEqual([], self.searches(body))
        self.does()
        _, body = self.press(client, body, 'forest.php?op=nodrink')
        self.assertIn('You Let It Be Fearing the dreadful power in the water, you decide to let it be, and return to the forest. L Look for Something to Kill', said(body))
        self.assertEqual([PLAIN, SLUM, THRILL], self.searches(body))
        self.assertNotIn(STORY[:40], said(body))
        self.setting('forestchance', 0)
        self.press(client, body, SEARCH, type='thrill')

    def test_the_healer_and_the_outhouse_show_the_searches_with_no_story(self):
        client = self.player('HealthyAnd')
        body = self.show(client, 'healer.php', "Healer's Hut")
        # The searches first since maintenance task 54, then the healer's words; its menu has no link to the hut itself.
        self.assertRegex(said(body), r'Healer\'s Hut .*L Look for Something to Kill .* T Go Thrillseeking Tougher foes You duck into .* You think you had best leave\.\Z')
        self.assertEqual([PLAIN, SLUM, THRILL], self.searches(body))
        self.assertNotIn('healer.php', ' '.join(self.menu(body).values()))
        self.assertEqual([], self.places(body))
        self.press(client, body, SEARCH, type='slum')
        self.put(client.acctid, badguy='', turns=10)
        # The outhouse ends in the forest; the address of its choice, opened as a page, shows the visit (maintenance task 64).
        self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('outhouse','usedouthouse',?,'1'),('outhouse','stage',?,'2')", [client.acctid] * 2)
        address = 'runmodule.php?module=outhouse&op=nowash'
        _, body = self.press(client, self.show(client, address), address)
        self.assertIn("Didn't your mother teach you any better?", said(body))
        self.assertEqual([PLAIN, SLUM, THRILL], self.searches(body))
        self.assertNotIn(STORY[:40], said(body))
        self.press(client, body, SEARCH, type='')
        self.assertEqual(9, int(self.row(client)['turns']))

    # The hooks -------------------------------------------------------------------------------------------------------

    def test_when_the_forests_hooks_run(self):
        client = self.player('HooksRun')
        self.ran()
        self.forest(client)
        self.assertEqual((1, 1), self.ran())
        self.show(client, 'healer.php')
        self.assertEqual((1, 0), self.ran())
        self.stored_fight(client, 'forest', self.foe(ETTIN, 9000, 9000))
        _, body = self.press(client, self.show(client, FIGHT), FIGHT)
        self.press(client, body, SPECIAL, level='1')
        self.assertEqual((0, 0), self.ran())
        def alone(end):
            """The hooks of the press that ends the fight, and none of the pages before it."""
            answer = end()
            return self.ran(), answer
        ran, (_, request, body) = alone(lambda: self.win(client, self.foe(ETTIN, 1, 84, diddamage=1)))
        self.assertEqual((1, 0), ran)
        self.assertSameAnswer(client, request, body)
        self.assertEqual((0, 0), self.ran())
        ran, (request, body) = alone(lambda: self.flee(client))
        self.assertEqual((1, 1), ran)
        self.assertSameAnswer(client, request, body)
        self.assertEqual((0, 0), self.ran())
        self.assertEqual((0, 0), alone(lambda: self.win(client, self.foe(ETTIN, 1, 84, diddamage=1), kind='road'))[0])
        self.assertEqual((0, 0), alone(lambda: self.lose(client, self.foe(ETTIN, 90, 90)))[0])

    # Everyone who shares it ------------------------------------------------------------------------------------------

    def test_an_ability_that_ends_the_fight(self):
        client = self.player('AbilityWins')
        def prepare():
            self.stored_fight(client, 'forest', self.foe(ETTIN, 1, 84, diddamage=1), hitpoints=500)
            self.query("UPDATE module_userprefs SET value='9' WHERE modulename='specialtymysticpower' AND userid=?", [client.acctid])
            return self.show(client, FIGHT)
        def press(page):
            before = self.row(client)
            return before, *self.press(client, page, SPECIAL, level='2')
        before, request, body = self.until(prepare, press, lambda page: 'You Have Slain' in page)
        self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', [ETTIN_SAID])])
        self.assertSameAnswer(client, request, body)
        self.press(client, body, SEARCH, type='')

    def test_a_win_on_the_road(self):
        """The forest's result, then the journey's own form where the searches would stand, and no menu of the forest's."""
        client = self.player('RoadWins')
        before, request, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=1), kind='road')
        self.page((200, None, body), 200, "You've been waylaid!")
        self.assertEqual(['cards', 'result', 'next', 'lines'], self.order(body))
        parts, gains, _ = self.result(body)
        self.assertEqual([('You Have Slain Ettin Warrior!', [ETTIN_SAID])], parts)
        self.assertEqual({what: int(self.row(client)[what]) - int(before[what]) for what in ('gold', 'experience')}, {'gold': 0, **gains})
        self.assertEqual([ROAD + 'continue'], self.actions(self.next(body)))
        self.assertEqual(('Continue your journey', [], {}, []), (plain(self.next(body)), self.searches(body.replace('rz-next-ways', '')), self.menu(body), self.places(body)))
        self.assertSameAnswer(client, request, body)
        # With no journey left to continue, the travel page and the village, in the menu, as before.
        self.query("DELETE FROM module_userprefs WHERE modulename='cities' AND userid=? AND setting IN ('paidcost','destination')", [client.acctid])
        self.put(client.acctid, badguy=self.row(client)['badguy'])
        try:
            self.journey = lambda _client: None
            _, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=1), kind='road')
        finally:
            del self.journey
        self.assertEqual({'Travel': ROAD + 'travel', 'Return to Degolburg': 'village.php'}, self.menu(body))
        self.assertEqual('', self.next(body))

    def test_the_end_of_a_fight_sent_twice_and_its_searches(self):
        client = self.player('EndsTwice')
        for name, end in (('win', lambda: self.win(client, self.foe(ETTIN, 1, 84, diddamage=1))[1:]), ('flight', lambda: self.flee(client))):
            with self.subTest(ends=name):
                self.put(client.acctid, turns=10)
                request, body = end()
                self.assertSameAnswer(client, request, body)
                _, _, again = client.request(*request)
                self.press(client, again, SEARCH, type='thrill')
                self.assertEqual(9, int(self.row(client)['turns']))
        before, request, body = self.lose(client, self.foe(ETTIN, 90, 90))
        self.assertSameAnswer(client, request, body)
        _, _, again = client.request(*request)
        self.assertLoss(client, before, again, 'Ettin Warrior')

    def test_a_modules_own_fight(self):
        """A host's module that calls forestvictory() and forestdefeat() as 1.1.2's did, after battle.php and with no battle
        screen on the page at all."""
        client = self.player('OwnFight')
        def pond(op, **foe):
            self.setting('fixture_forest_foe', json.dumps({'creaturehealth': 1 if op == 'win' else 80, **foe}))
            fields = {'hitpoints': 500, 'defense': 16} if op.endswith('win') else {'hitpoints': 1, 'defense': 0}
            def prepare():
                self.put(client.acctid, alive=1, badguy='', gold=300, experience=7000, **fields)
                return self.row(client)
            return self.until(prepare, lambda before: (before, self.show(client, POND + op, 'The Pond')), lambda page: 'You Have ' in page)
        before, body = pond('win')
        self.assertEqual(['cards', 'result', 'lines'], self.order(body))
        self.assertEqual([('You Have Slain Ettin Warrior!', [ETTIN_SAID])], self.result(body)[0])
        # Its one link is the way out beside the title, as on every page.
        self.assertRegex(body, r'<a [^>]*class="rz-wayout[^"]*"[^>]*href="village\.php[^"]*"|<a [^>]*href="village\.php[^"]*"[^>]*class="rz-wayout')
        self.assertEqual(('500 / 500', []), (cards(body)[0]['hp'], cards(body)[0]['state']))
        before, body = pond('lose')
        self.assertLoss(client, before, body, 'Ettin Warrior', title='The Pond', where='at the pond')
        # With no battle screen: the box stands where it was called, and a color left open before it ends there.
        before, body = pond('plainwin')
        self.assertEqual(['result'], self.order(body))
        parts, gains, _ = self.result(body)
        self.assertEqual(([('You Have Slain Ettin Warrior!', [ETTIN_SAID])], 89), (parts, gains['experience']))
        self.assertEqual(89, int(self.row(client)['experience']) - int(before['experience']))
        page = said(body)
        self.assertLess(page.index('The water is blue,'), page.index('You Have Slain'))
        self.assertLess(page.index('You Have Slain'), page.index('You fish on.'))
        self.assertRegex(body, r"<span class='colLtCyan'>The water is blue,\s*</span>\s*<section class=\"rz-answer\"")
        before, body = pond('plainlose', creaturewin='Two heads laugh.')
        self.assertEqual(['result', 'next'], self.order(body))
        self.assertEqual([('You Have Been Slain by Ettin Warrior', 4)], [(heading, len(lines)) for heading, lines in self.result(body)[0]])
        self.assertEqual({'gold': -300, 'experience': -700}, self.result(body)[1])
        self.assertIn('Go to the Land of the Shades', self.next(body))

    def test_an_older_template_still_gives_whole_pages(self):
        """A host's own copy of the template from before these pages: each part it lacks is the safe frame's."""
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            client = self.player('OldFramed')
            self.press(client, self.forest(client), SEARCH, type='slum')
            before, _, body = self.win(client, self.foe(ETTIN, 1, 84, diddamage=1), turns=10)
            self.assertWin(client, before, body, [('You Have Slain Ettin Warrior!', [ETTIN_SAID])])
            self.press(client, body, SEARCH, type='')
            _, body = self.flee(client, turns=10)
            self.assertEqual(['next', 'places'], self.order(body))
            self.put(client.acctid, turns=0)
            self.assertEqual(TIRED, plain(self.next(self.forest(client))))
            before, _, body = self.lose(client, self.foe(ETTIN, 90, 90))
            self.assertLoss(client, before, body, 'Ettin Warrior')


def said_whole(body):
    """The whole page as a reader sees it, its footer included."""
    return re.sub(r'\s+', ' ', text(body))


if __name__ == '__main__':
    unittest.main()
