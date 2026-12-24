"""The healer's page and healed (maintenance task 54; docs/UI-DESIGN-SPEC.md, "The healer's page"), played over HTTP as a player
plays them.

- A potion's button says what its press gives and costs, to the hit point and the gold piece, and only the potions worth
  having are offered. One press heals, and the page it gives has what there is to do next, at the new prices.
- A form sent twice is charged once; an old page's form charges nothing; the old addresses sell nothing.
- The healer says all the game says, once, and the large number is what the account changed by.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A second module of this file's stands
for a host's: it counts the hooks that ran, changes the prices, and does what a test asks in a hook.
"""
import html
import json
import math
import re
import unittest

import test_fight_page_http as fights
import test_forest_page_http as forest

ROOT, STEAM = fights.ROOT, fights.STEAM
said, plain = fights.said, fights.plain
FIXTURE = 'resurrectionhealerfixture'
HOOKS = ['healmultiply', 'potion', 'forest', 'villagenav', 'validforestloc', 'footer-healer']
HEALER = "Healer's Hut"
SIZES = range(100, 0, -10)
DUCK = ("You duck into the small smoke-filled grass hut. The pungent aroma makes you cough, attracting the attention of a grizzled old person that does a remarkable job of reminding you of a "
        "rock, which probably explains why you didn't notice them until now. Couldn't be your failure as a warrior. Nope, definitely not.")
SEES = ('" See you, I do. Before you did see me, I think, hmm? " the old thing remarks. " Know you, I do; healing you seek. Willing to heal am I, but only if willing to pay are you. " '
        '" Uh, um. How much? " you ask, ready to be rid of the smelly old thing. The old being thumps your ribs with a gnarly staff. " For you... {} gold pieces for a complete heal!! " it says as '
        'it bends over and pulls a clay vial from behind a pile of skulls sitting in the corner. The view of the thing bending over to remove the vial almost does enough mental damage to require a '
        'larger potion. " I also have some, erm... \'bargain\' potions available, " it says as it gestures at a pile of dusty, cracked vials. " They\'ll heal a certain percent of your damage. "')
GRUNTS = ('The old creature grunts as it looks your way. " Need a potion, you do not. Wonder why you bother me, I do. " says the hideous thing. The aroma of its breath makes you wish you hadn\'t '
          'come in here in the first place. You think you had best leave.')
WHACK = ('The old creature glances at you, then in a whirlwind of movement that catches you completely off guard, brings its gnarled staff squarely in contact with the back of your head. You gasp '
         'as you collapse to the ground. Slowly you open your eyes and realize the beast is emptying the last drops of a clay vial down your throat. " No charge for that potion. " is all it has to '
         'say. You feel a strong urge to leave as quickly as you can.')
PAID = ('With a grimace, you up-end the potion the creature hands you, and despite the foul flavor, you feel a warmth spreading through your veins as your muscles knit back together. Staggering '
        'some, you hand it your gold and are ready to be out of here.')
FREE = ('With a grimace, you up-end the potion the creature hands you, and despite the foul flavor, you feel a warmth spreading through your veins. Staggering some you are ready to be out of here.')
GAZE = ('The old creature pierces you with a gaze hard and cruel. Your lightning quick reflexes enable you to dodge the blow from its gnarled staff. Perhaps you should get some more money before '
        'you attempt to engage in local commerce.')
ASKED = 'You recall that the creature had asked for {} gold.'
ALWAYS = ('name', 'gems', 'turns', 'experience', 'level', 'attack', 'defense', 'maxhitpoints', 'badguy', 'seenmaster', 'location', 'alive', 'specialinc', 'dragonkills')

MODULE = """<?php
function NAME_getmoduleinfo(){return ['name'=>'Healer Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_healer_does', '')), true);}
function NAME_dohook($hook,$args){
	global $session;
	db_query("INSERT INTO settings (setting,value) VALUES (?,'1') ON DUPLICATE KEY UPDATE value=value+1", true, [substr('fixture:'.$hook, 0, 20)]);
	if ($hook==='healmultiply') {
		$args['alterpct'] *= (float)getsetting('fixture_healer_pct', 1);
		if (NAME_does('rich') && $session['user']['gold'] >= 1000) $args['alterpct'] *= 2;
	}
	if ($hook==='potion') {
		if (NAME_does('sells')) addnav('S?Strange Brew', 'runmodule.php?module=NAME&op=brew');
		if (NAME_does('nohalves')) blocknav('healer.php?op=buy&pct=50');
		if (NAME_does('gold')) $session['user']['gold'] += 7;
	}
	if ($hook==='forest' && NAME_does('line')) output('`3The fixture adds a line of its own.`0`n');
	if ($hook==='footer-healer' && NAME_does('late')) { $session['user']['gold'] += 0.4; $session['user']['gems'] += 1; }
	return $args;
}
"""


def rounded(value):
    """As PHP's round() has it: a half goes away from zero."""
    return math.floor(value + 0.5)


def potions(level, hurt, more=1.0):
    """What the healer sells a player of this level, hurt by so many hit points, by the rule: {size: (price, points)}."""
    price = rounded(math.log(level) * (hurt + 10) * more)
    every = {pct: (rounded(pct * price / 100), rounded(hurt * pct / 100)) for pct in SIZES}
    def beaten(pct):
        cost, points = every[pct]
        for other, (less, gives) in every.items():
            if other != pct and (gives >= points and less < cost or gives > points and less == cost or (less, gives) == (cost, points) and other > pct):
                return True
        return points <= 0
    return {pct: figures for pct, figures in every.items() if pct == 100 or not beaten(pct)}


class HealerPageHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'foe', 'stored_fight', 'journey', 'row',
                  'foes', 'everything', 'seed', 'page', 'show', 'actions', 'until', 'keys', 'older_template', 'assertSameAnswer', 'assertSmall'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    for _name in ('searches', 'next', 'menu', 'places', 'unchanged', 'new_day'):
        locals()[_name] = forest.ForestPageHttpTests.__dict__[_name]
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
        for name, value in (('fixture_healer_does', ''), ('fixture_healer_pct', 1)):
            self.setting(name, value)

    tearDown = fights.FightPageHttpTests.__dict__['tearDown']

    # What a page has -------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_healer_does', ' '.join(what))

    def ran(self):
        """How often each hook ran since the last time this was asked."""
        found = {row['setting'][len('fixture:'):]: int(row['value']) for row in self.query("SELECT setting,value FROM settings WHERE setting LIKE 'fixture:%'")}
        self.query("DELETE FROM settings WHERE setting LIKE 'fixture:%'")
        return {hook: found.get(hook[:12], 0) for hook in HOOKS}

    def hurt(self, login, hitpoints=73, most=96, **fields):
        return self.player(login, **{'hitpoints': hitpoints, 'maxhitpoints': most, 'gold': 1457, **fields})

    def healer(self, client, address='healer.php'):
        return self.show(client, address, HEALER)

    def buttons(self, body):
        """Every form of the healer's on the page, in its order: [(its address, its key, its words, the line under them)]. Each
        is a POST with the two tokens and nothing else, sent once from the page; Complete Healing is the one gold button,
        across the whole width; and no label has a color code."""
        found, tokens = [], []
        for action, main, inside, look, attributes, words in re.findall(
                r'<form method="POST" action="(healer\.php[^"]*)" class="rz-next-form( rz-next-main)?">(.*?)<button class="([^"]+)"([^>]*)>(.*?)</button></form>', body, re.S):
            fields = dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)">', inside))
            self.assertEqual({'csrf_token', 'action_token'}, set(fields))
            tokens.append(fields['action_token'])
            gold = 'pct=100' in action
            self.assertEqual((' rz-next-main', 'button rz-button-primary') if gold else ('', 'button'), (main, look))
            key = re.fullmatch(r'(?: data-rz-key="(.)" aria-keyshortcuts="\1")? data-rz-once', attributes)
            self.assertIsNotNone(key, attributes)
            shown = re.fullmatch(r'(?:<span class="rz-key" aria-hidden="true">(.)</span>)?<span class="rz-two"><b>([^<]*)</b> <small>([^<]*)</small></span>', words)
            self.assertIsNotNone(shown, words)
            self.assertEqual(key.group(1), shown.group(1))
            found.append((html.unescape(action), key.group(1), html.unescape(shown.group(2)), html.unescape(shown.group(3))))
        self.assertEqual(len(tokens), len(set(tokens)), 'each has a token of its own')
        self.assertEqual(len(found), len(re.findall(r'<form[^>]*healer\.php', body)))
        self.assertNotIn('healer.php', ' '.join(self.menu(body).values()), 'the menu sells nothing')
        return found

    def sells(self, now, most, offers, back=''):
        """The buttons these potions have."""
        lines = []
        for pct, (price, points) in offers.items():
            if pct == 100:
                lines.append((f'healer.php?op=buy&pct=100{back}', 'C', f'Complete Healing, {price:,} Gold' if price else 'Complete Healing, Free', f'{now:,} to {most:,} HP'))
            else:
                lines.append((f'healer.php?op=buy&pct={pct}{back}', str(pct // 10), f'+{points:,} HP', f'{price:,} gold' if price else 'Free'))
        return lines

    def press(self, client, body, address, status=200, title=HEALER):
        """The button of exactly this address, pressed: (the request, the page)."""
        for action, inside in re.findall(r'<form method="POST" action="([^"]+)"[^>]*>(.*?)</form>', body, re.S):
            if html.unescape(action) == address:
                request = address, dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)">', inside))
                return request, self.page(client.request(*request), status, title)
        self.fail(f'no button for {address}: ' + said(body)[:900])

    def answer(self, body):
        """The answer: (its heading, its lines, [(icon, number, words)], whether something was lost), once on the page, first in
        its story."""
        boxes = re.findall(r'<section class="rz-answer( rz-answer-lost)?" role="status"><h2>([^<]*)</h2>(.*?)</section>', body, re.S)
        self.assertEqual(1, len(boxes), said(body)[:900])
        story = body[body.index('id="rz-content"'):]
        self.assertRegex(story, r'(?s)\Aid="rz-content">\s*(?:<!--.*?-->\s*)*<section class="rz-answer')
        # At 900px and below the menu of such a page stands under the story.
        self.assertIn(' rz-main-answer"', re.search(r'<main class="[^"]*"', body).group(0))
        lost, heading, inside = boxes[0]
        words, _, numbers = inside.partition('<ul class="rz-gains">')
        gains = [tuple(html.unescape(part) for part in gain) for gain in re.findall(
            r'<li><img class="rz-gain-icon" src="assets/icons/([a-z]+)\.svg[^"]*" alt="" width="28" height="28"><span class="rz-gain-text"><b class="rz-gain-number">([^<]*)</b> '
            r'<span class="rz-gain-words">([^<]*)</span></span></li>', numbers)]
        return html.unescape(heading), [plain(line) for line in re.findall(r'<p>(.*?)</p>', words, re.S)], gains, lost != ''

    def healed(self, client, before, body, price, points):
        """A potion's page: the answer whole, and the account changed by just what the button said."""
        after = self.row(client)
        self.assertEqual((int(before['gold']) - price, int(before['hitpoints']) + points), (int(after['gold']), int(after['hitpoints'])))
        for name in ALWAYS + ('companions', 'bufflist'):
            self.assertEqual(before[name], after[name], name)
        self.assertEqual(('You Are Healed', [PAID if price else FREE], [('hitpoints', f'+{points:,}', f"hit points, {int(after['hitpoints']):,} of {int(after['maxhitpoints']):,}")], False), self.answer(body))
        self.assertEqual(1, said(body).count('With a grimace'))
        for gone in ('You have been healed', 'You duck into', 'ready to be rid of'):
            self.assertNotIn(gone, said(body))
        return after

    def companion(self, name, hitpoints, most, **more):
        """As the game stores one, its messages with it, so that no page writes it anew."""
        return {'name': name, 'hitpoints': hitpoints, 'maxhitpoints': most, 'attack': 5, 'defense': 5, 'abilities': {'fight': True, 'heal': 0, 'magic': 0, 'defend': False}, 'dyingtext': '',
                **more, 'healmsg': '', 'healcompanionmsg': '', 'magicfailmsg': ''}

    # The potions -----------------------------------------------------------------------------------------------------

    def test_the_healers_page(self):
        """The buttons as drawn, then the healer's words, whole and once; the ways back stay in the menu."""
        client = self.hurt('SeesHealer')
        body = self.healer(client)
        wanted = [('healer.php?op=buy&pct=100', 'C', 'Complete Healing, 69 Gold', '73 to 96 HP')] + [
            (f'healer.php?op=buy&pct={key}0', str(key), f'+{points} HP', f'{price} gold') for key, points, price in
            ((9, 21, 62), (8, 18, 55), (7, 16, 48), (6, 14, 41), (5, 12, 35), (4, 9, 28), (3, 7, 21), (2, 5, 14), (1, 2, 7))]
        self.assertEqual(wanted, self.buttons(body))
        self.assertRegex(body, r'<div class="rz-next rz-next-ways rz-next-three"><form ')
        page = said(body)
        self.assertEqual(1, page.count(DUCK + ' ' + SEES.format(69)), page)
        self.assertLess(page.index('Complete Healing'), page.index('You duck into'))
        self.assertEqual({'Back to the Forest': 'forest.php', 'Return to Degolburg': 'village.php'}, self.menu(body))
        self.assertEqual([['C', 'press'], *([str(key), 'press'] for key in range(9, 0, -1))], [key for key in self.keys(body) if key[1] == 'press'])
        # The story is in the page's text color; what is said, and the price, keep their own.
        story = body[body.index('You duck into'):body.index('</main>')]
        self.assertEqual({'colDkYellow', 'colDkMagenta', 'colLtRed'}, set(re.findall(r"class='(col\w+)'", story)))
        self.assertNotRegex(re.sub(r"<span class='col\w+'>.*?</span>", '', story, flags=re.S), r"class='col")

    def test_each_potions_press_gives_and_costs_what_its_button_says(self):
        """Every size a player is offered, hurt by one, by three, by the drawing's 23 and by hundreds, at several levels."""
        client = self.hurt('PressesEach')
        for level, now, most in ((8, 73, 96), (8, 95, 96), (8, 93, 96), (2, 17, 20), (15, 40, 640), (11, 1, 1250)):
            offers = potions(level, most - now)
            for pct, (price, points) in offers.items():
                with self.subTest(level=level, hurt=most - now, pct=pct):
                    self.put(client.acctid, level=level, hitpoints=now, maxhitpoints=most, gold=20000)
                    body = self.healer(client)
                    self.assertEqual(self.sells(now, most, offers), self.buttons(body))
                    before = self.row(client)
                    self.query('DELETE FROM debuglog WHERE actor=?', [client.acctid])
                    _, body = self.press(client, body, f'healer.php?op=buy&pct={pct}')
                    self.healed(client, before, body, price, points)
                    self.assertEqual([(f'spent gold on healing ({price})', str(price))], [(row['message'], row['value']) for row in self.query('SELECT message,value FROM debuglog WHERE actor=?', [client.acctid])])
                    # What there is next: the rest, at its new prices, or the searches.
                    left = most - now - points
                    self.assertEqual(self.sells(now + points, most, potions(level, left)) if left else [], self.buttons(body))
                    self.assertEqual(3 if left == 0 else 0, len(self.searches(body.replace(' rz-next-three', '-three'))))

    def test_only_the_potions_worth_having_are_offered(self):
        client = self.hurt('WorthHaving')
        seen = set()
        for level in (1, 2, 3, 8, 15):
            for hurt in (1, 2, 3, 4, 5, 7, 9, 23, 150):
                self.put(client.acctid, level=level, hitpoints=200 - hurt, maxhitpoints=200)
                offers = potions(level, hurt)
                self.assertEqual(self.sells(200 - hurt, 200, offers), self.buttons(self.healer(client)), (level, hurt))
                seen.add(len(offers))
                # None gives nothing, and none is beaten: each costs less than the one over it and gives less.
                figures = list(offers.values())
                self.assertTrue(all(points > 0 for _, points in figures))
                self.assertTrue(all(more[0] > less[0] and more[1] > less[1] for more, less in zip(figures[1:], figures[2:])), figures)
        self.assertLessEqual({1, 2, 10}, seen)

    def test_at_level_1_healing_is_free(self):
        client = self.hurt('HealsFree', hitpoints=4, most=10, level=1, gold=0)
        body = self.healer(client)
        self.assertEqual([('healer.php?op=buy&pct=100', 'C', 'Complete Healing, Free', '4 to 10 HP')], self.buttons(body))
        before = self.row(client)
        request, body = self.press(client, body, 'healer.php?op=buy&pct=100')
        self.healed(client, before, body, 0, 6)
        self.assertSameAnswer(client, request, body)
        # Hurt by one, as everywhere: the free potion that heals it all, and no other.
        self.put(client.acctid, hitpoints=9)
        self.assertEqual(1, len(self.buttons(self.healer(client))))

    def test_a_healed_player_is_one_press_from_the_next_fight(self):
        client = self.hurt('NextFight')
        _, body = self.press(client, self.healer(client), 'healer.php?op=buy&pct=100')
        self.assertEqual([forest.PLAIN, forest.SLUM, forest.THRILL], self.searches(body))
        page = said(body)
        self.assertLess(page.index('You Are Healed'), page.index('Look for Something to Kill'))
        # The forest's menu, without the healer's own hut.
        self.assertEqual({'The Outhouse': 'runmodule.php?module=outhouse', 'Return to Degolburg': 'village.php'}, self.menu(body))
        self.assertNotIn('healer.php', {re.sub(r'[?&]c=[0-9-]+\Z', '', link) for link in self.read(self.row(client)['allowednavs'])})
        action, fields = fights.FightPageHttpTests.__dict__['form'](self, body, 'forest.php?op=search', type='')
        self.assertIn('class="rz-fightbar"', self.page(client.request(action, fields), 200, 'The Forest'))
        self.assertEqual(9, int(self.row(client)['turns']))

    def test_a_potion_that_leaves_you_hurt_and_then_another(self):
        """The second is pressed on the page of the first, at the price that page says: with a buff that lends the most hit
        points or takes from them too, where a potion heals the account's own."""
        client = self.hurt('TwoPotions')
        for lent in (None, 50, -9):
            for second in (100, 50, 10):
                with self.subTest(lent=lent, second=second):
                    buffs = {} if lent is None else {'most': {'name': 'Most', 'rounds': 5, 'tempstat-maxhitpoints': lent, 'schema': 'battle'}}
                    self.put(client.acctid, hitpoints=50, maxhitpoints=96, gold=1457, bufflist=self.serialized(buffs) if buffs else 'a:0:{}')
                    body, now = self.healer(client), 50
                    for pct in (50, second):
                        offers = potions(8, 96 - now)
                        self.assertEqual(self.sells(now, 96, offers), self.buttons(body))
                        before = self.row(client)
                        _, body = self.press(client, body, f'healer.php?op=buy&pct={pct}')
                        self.healed(client, before, body, *offers[pct])
                        now += offers[pct][1]
        # Whole but for what a buff lends, there is nothing a potion could give, and none is offered.
        self.put(client.acctid, hitpoints=96, bufflist=self.serialized({'most': {'name': 'Most', 'rounds': 5, 'tempstat-maxhitpoints': 50, 'schema': 'battle'}}))
        body = self.healer(client)
        self.assertEqual([], self.buttons(body))
        self.assertIn(GRUNTS, said(body))
        self.assertEqual(3, len(self.searches(body)))

    def test_too_little_gold(self):
        client = self.hurt('TooPoor', gold=68)
        body = self.healer(client)
        offers = potions(8, 23)
        before = self.row(client)
        request, body = self.press(client, body, 'healer.php?op=buy&pct=100')
        self.assertEqual(('Not Enough Gold', [GAZE, ASKED.format(69)], [], True), self.answer(body))
        self.unchanged(before, self.row(client))
        self.assertEqual([], self.query('SELECT * FROM debuglog WHERE actor=?', [client.acctid]))
        # The potions stand under it again, and one the player can pay for heals.
        self.assertEqual(self.sells(73, 96, offers), self.buttons(body))
        self.assertNotIn('You duck into', said(body))
        self.assertSameAnswer(client, request, body)
        _, body = self.press(client, body, 'healer.php?op=buy&pct=90')
        self.healed(client, before, body, *offers[90])

    # Companions ------------------------------------------------------------------------------------------------------

    def test_companions(self):
        """Each that is hurt and can be healed has a button with a token of its own; you may be whole."""
        party = {'Mortimer': self.companion('Mortimer `^teh`0 javelin man', 140, 180), "Pal O'Reilly \\ 雪": self.companion("Pal O'Reilly \\ 雪 <b>x</b>", 20, 60), 'Whole': self.companion('Whole', 30, 30),
                 'Never': self.companion('Never', 3, 30, cannotbehealed=True), '12': self.companion('Twelve', 5, 6)}
        client = self.hurt('LeadsMany', hitpoints=96, companions=self.serialized(party))
        price = lambda hurt: rounded(math.log(9) * (hurt + 10) * 1.33)  # noqa: E731
        address = lambda name: 'healer.php?op=companion&name=' + {"Pal O'Reilly \\ 雪": 'Pal%20O%27Reilly%20%5C%20%E9%9B%AA'}.get(name, name)  # noqa: E731
        body = self.healer(client)
        # PHP keeps a key of digits as a number, and in its place among the others.
        rows = [(address('Mortimer'), None, 'Mortimer teh javelin man', f'+40 HP for {price(40)} gold'), (address("Pal O'Reilly \\ 雪"), None, "Pal O'Reilly \\ 雪 <b>x</b>", f'+40 HP for {price(40)} gold'),
                (address('12'), None, 'Twelve', f'+1 HP for {price(1)} gold')]
        self.assertEqual(rows, self.buttons(body))
        self.assertRegex(body, r'<h2 class="rz-next-head">Heal Companions</h2>\s*<div class="rz-next rz-next-ways">')
        self.assertIn(DUCK + ' ' + GRUNTS, said(body))
        self.assertEqual({'Back to the Forest': 'forest.php', 'Return to Degolburg': 'village.php'}, self.menu(body))
        self.assertEqual([], self.searches(body.replace('rz-next-ways', '')))
        # From one page, any of them is the first press.
        for name in party:
            if name in ('Whole', 'Never'):
                continue
            with self.subTest(name=name):
                self.put(client.acctid, companions=self.serialized(party), gold=1457)
                before = self.row(client)
                request, body = self.press(client, self.healer(client), address(name))
                shown, hurt = re.sub(r'`.', '', party[name]['name']), party[name]['maxhitpoints'] - party[name]['hitpoints']
                self.assertEqual((f'{shown} Is Healed', [f'With a grimace, {shown} up-ends the potion from the creature.',
                                                         f'Muscles knit back together, cuts close and bruises fade. {shown} is ready to battle once again!',
                                                         'You hand the creature your gold and are ready to be out of here.'],
                                  [('hitpoints', f'+{hurt}', f"hit points, {party[name]['maxhitpoints']} of {party[name]['maxhitpoints']}")], False), self.answer(body))
                after = self.row(client)
                self.assertEqual(int(before['gold']) - price(hurt), int(after['gold']))
                left = self.read(after['companions'])
                for other, companion in self.read(before['companions']).items():
                    self.assertEqual({**companion, 'hitpoints': companion['maxhitpoints']} if other == name else companion, left[other])
                for column in ALWAYS + ('hitpoints', 'bufflist'):
                    self.assertEqual(before[column], after[column], column)
                self.assertEqual([row for row in rows if row[0] != address(name)], self.buttons(body))
                self.assertSameAnswer(client, request, body)
        # The one that is healed last leads to the searches.
        self.put(client.acctid, companions=self.serialized({'Mortimer': party['Mortimer']}), gold=1457)
        _, body = self.press(client, self.healer(client), address('Mortimer'))
        self.assertEqual(3, len(self.searches(body)))

    def test_you_and_a_companion(self):
        client = self.hurt('BothHurt', companions=self.serialized({'Mortimer': self.companion('Mortimer', 140, 180)}))
        body = self.healer(client)
        mine, theirs = self.sells(73, 96, potions(8, 23)), [('healer.php?op=companion&name=Mortimer', None, 'Mortimer', '+40 HP for 146 gold')]
        self.assertEqual(mine + theirs, self.buttons(body))
        page = said(body)
        self.assertLess(page.index('+2 HP'), page.index('Heal Companions'))
        self.assertLess(page.index('+40 HP for 146 gold'), page.index('You duck into'))
        # Each leaves the other's button under the answer, and it works there.
        before = self.row(client)
        _, body = self.press(client, body, 'healer.php?op=buy&pct=100')
        self.healed(client, before, body, 69, 23)
        self.assertEqual(theirs, self.buttons(body))
        _, body = self.press(client, body, 'healer.php?op=companion&name=Mortimer')
        self.assertEqual('Mortimer Is Healed', self.answer(body)[0])
        self.assertEqual((1457 - 69 - 146, 3), (int(self.row(client)['gold']), len(self.searches(body))))
        self.put(client.acctid, companions=self.serialized({'Mortimer': self.companion('Mortimer', 140, 180)}), hitpoints=73)
        _, body = self.press(client, self.healer(client), 'healer.php?op=companion&name=Mortimer')
        self.assertEqual(mine, self.buttons(body))
        self.press(client, body, 'healer.php?op=buy&pct=10')

    def test_a_companion_and_too_little_gold(self):
        client = self.hurt('PoorPal', hitpoints=96, gold=145, companions=self.serialized({'Mortimer': self.companion('Mortimer', 140, 180)}))
        body = self.healer(client)
        before = self.row(client)
        request, body = self.press(client, body, 'healer.php?op=companion&name=Mortimer')
        self.assertEqual(('Not Enough Gold', [GAZE, ASKED.format(146)], [], True), self.answer(body))
        self.unchanged(before, self.row(client))
        self.assertEqual(['healer.php?op=companion&name=Mortimer'], [row[0] for row in self.buttons(body)])
        self.assertSameAnswer(client, request, body)

    # Nothing to heal, and the village --------------------------------------------------------------------------------

    def test_with_nothing_to_heal(self):
        client = self.hurt('IsWhole', hitpoints=96)
        body = self.healer(client)
        self.assertEqual([], self.buttons(body))
        self.assertEqual([forest.PLAIN, forest.SLUM, forest.THRILL], self.searches(body))
        page = said(body)
        self.assertIn('Tougher foes ' + DUCK + ' ' + GRUNTS, page)
        self.assertEqual({'The Outhouse': 'runmodule.php?module=outhouse', 'Return to Degolburg': 'village.php'}, self.menu(body))
        self.assertNotIn(' rz-main-answer', body)
        # Hit points over the most come down, for nothing, whichever of the healer's addresses it is.
        for address in ('healer.php', 'healer.php?op=buy&pct=50'):
            self.put(client.acctid, hitpoints=120)
            before = self.row(client)
            body = self.healer(client, address)
            self.assertIn('Tougher foes ' + DUCK + ' ' + WHACK, said(body))
            self.unchanged({**before, 'hitpoints': '96'}, self.row(client))
            self.press(client, body, 'forest.php?op=search', title='The Forest')
            self.put(client.acctid, badguy='', turns=10)

    def test_from_a_village(self):
        """The village the player came from is the way back, in the menu, and the gold button once nothing is left to heal."""
        client = self.hurt('FromVillage')
        body = self.healer(client, 'healer.php?return=village.php')
        self.assertEqual(self.sells(73, 96, potions(8, 23), '&return=village.php'), self.buttons(body))
        self.assertEqual({}, self.menu(body))
        self.assertEqual(1, len(re.findall(r'href="village\.php', body[body.index('<h1'):body.index('</main>')])))
        self.assertNotIn('forest.php', ' '.join(self.read(self.row(client)['allowednavs'])))
        gold = r'<div class="rz-next rz-next-ways"><a class="button rz-button-primary rz-next-main" href="village\.php\?c=[0-9-]+" accesskey="V" aria-keyshortcuts="V"><span class="rz-key" aria-hidden="true">V</span><span class="rz-two"><b>Return to Degolburg</b></span></a></div>'
        _, body = self.press(client, body, 'healer.php?op=buy&pct=50&return=village.php')
        self.assertEqual(self.sells(85, 96, potions(8, 11), '&return=village.php'), self.buttons(body))
        self.assertNotRegex(body, gold)
        _, body = self.press(client, body, 'healer.php?op=buy&pct=100&return=village.php')
        whole = self.healer(client, 'healer.php?return=village.php')
        self.assertIn('Return to Degolburg ' + DUCK + ' ' + GRUNTS, said(whole))
        for page in (body, whole):
            self.assertRegex(page, gold)
            self.assertEqual(1, len(re.findall(r'href="village\.php', page[page.index('<h1'):page.index('</main>')])))
            self.assertNotIn('forest.php', page[page.index('<h1'):page.index('</main>')])
        way = html.unescape(re.search(r'href="(village\.php[^"]*)"', whole).group(1))
        self.page(client.request(way), 200)

    # What is refused, and what is done once ---------------------------------------------------------------------------

    def test_a_form_sent_twice_is_charged_once(self):
        client = self.hurt('PaysOnce')
        for pct in (50, 100):
            request, body = self.press(client, self.healer(client), f'healer.php?op=buy&pct={pct}')
            gold = int(self.row(client)['gold'])
            self.assertSameAnswer(client, request, body)
            self.assertEqual(gold, int(self.row(client)['gold']))
        # Its address opened as a link, which that page has for the form alone, is its answer again, and sells nothing.
        self.assertEqual(said(body), said(self.page(client.request('healer.php?op=buy&pct=100'), 200, HEALER)))
        self.assertEqual(gold, int(self.row(client)['gold']))
        # Its answer's own buttons work: the search from the page shown again.
        _, _, again = client.request(*request)
        self.press(client, again, 'forest.php?op=search', title='The Forest')
        # Two buttons of one page: the second is an old form by then.
        self.put(client.acctid, hitpoints=73, badguy='')
        first = self.healer(client)
        self.press(client, first, 'healer.php?op=buy&pct=20')
        before = self.row(client)
        self.allow(client.acctid, 'healer.php?op=buy&pct=30')
        for action, inside in re.findall(r'<form method="POST" action="([^"]+)"[^>]*>(.*?)</form>', first, re.S):
            if html.unescape(action).endswith('pct=30'):
                self.assertSmall(client.request('healer.php?op=buy&pct=30', dict(re.findall(r'name="([^"]+)" value="([^"]*)"', inside))), 'Return to Degolburg', 'village.php')
        self.unchanged(before, self.row(client))

    def test_an_old_pages_form_after_the_player_changed(self):
        client = self.hurt('OldForms', companions=self.serialized({'Mortimer': self.companion('Mortimer', 140, 180)}))
        kept = {name: self.row(client)[name] for name in ('hitpoints', 'gold', 'level', 'companions')}
        for what, change in (('hit points', {'hitpoints': 74}), ('gold', {'gold': 9999}), ('level', {'level': 9}), ('a companion', {'companions': self.serialized({'Mortimer': self.companion('Mortimer', 141, 180)})}),
                             ('the prices', None)):
            for address in ('healer.php?op=buy&pct=100', 'healer.php?op=buy&pct=10', 'healer.php?op=companion&name=Mortimer'):
                if change is None and 'companion' in address:
                    continue  # the hook makes nothing of a companion's price
                with self.subTest(what=what, address=address):
                    self.put(client.acctid, **kept)
                    self.setting('fixture_healer_pct', 1)
                    body = self.healer(client)
                    if change is None:
                        self.setting('fixture_healer_pct', 1.5)
                    else:
                        self.put(client.acctid, **change)
                    before = self.row(client)
                    self.press(client, body, address, 409, 'Not Now')
                    self.unchanged(before, self.row(client))

    def test_the_old_addresses_sell_nothing(self):
        """A GET of what 1.1.2 sold on is the healer's page; one of a value that was refused is refused, with the same status."""
        client = self.hurt('OldAddresses', companions=self.serialized({'Mortimer': self.companion('Mortimer', 140, 180), 'Whole': self.companion('Whole', 30, 30), 'Never': self.companion('Never', 3, 30, cannotbehealed=True)}))
        buttons = self.buttons(self.healer(client))
        self.assertEqual(11, len(buttons))
        for address in [f'healer.php?op=buy&pct={pct}' for pct in SIZES] + ['healer.php?op=buy', 'healer.php?op=companion&name=Mortimer', 'healer.php?op=companion&name=Mortimer&compcost=1']:
            with self.subTest(address=address):
                body = self.healer(client, address)
                before = self.row(client)
                body = self.healer(client, address)
                self.assertEqual(buttons, self.buttons(body))
                self.assertIn(DUCK + ' ' + SEES.format(69), said(body))
                self.unchanged(before, self.row(client))
        for address, status in (('healer.php?op=buy&pct=55', 400), ('healer.php?op=buy&pct=abc', 400), ('healer.php?op=bogus', 400), ('healer.php?return=evil.php', 400), ('healer.php?op=buy&pct=50&return=evil.php', 400),
                                ('healer.php?op=companion&name=Nobody', 409), ('healer.php?op=companion', 409), ('healer.php?op=companion&name=Whole', 409), ('healer.php?op=companion&name=Never', 409)):
            with self.subTest(address=address):
                self.allow(client.acctid, address)
                before = self.row(client)
                self.page(client.request(address), status)
                self.unchanged(before, self.row(client))
        # Every check in its order, for a form that was used too: a size that is none, then a field no button sends.
        for size, more, status in ((55, {}, 400), (50, {'pct': '100'}, 400), (50, {'csrf_token': '0' * 64}, 403), (50, {}, 409)):
            with self.subTest(size=size, more=list(more)):
                self.put(client.acctid, hitpoints=73, gold=1457)
                request, answer = self.press(client, self.healer(client), 'healer.php?op=buy&pct=50')
                before, address = self.row(client), f'healer.php?op=buy&pct={size}'
                if size != 50:
                    self.allow(client.acctid, address)
                self.assertEqual(status == 409, said(self.page(client.request(address, {**request[1], **more}), status)) == said(answer))
                self.unchanged(before, self.row(client))

    def test_a_new_day_that_is_due_begins_first(self):
        for number, address in enumerate(('healer.php', 'healer.php?op=buy&pct=50', 'healer.php?return=village.php')):
            with self.subTest(address=address):
                client = self.hurt(f'DayAtHealer{number}')
                self.put(client.acctid, lastnewday='2000-01-01')
                self.allow(client.acctid, address)
                status, headers, _ = client.request(address)
                self.assertEqual((302, 'newday.php'), (status, headers['Location'].split('?')[0]))

    # The hooks -------------------------------------------------------------------------------------------------------

    def test_a_page_whose_hooks_change_the_player_still_has_buttons_that_work(self):
        client = self.hurt('ChangesMe', companions=self.serialized({'Mortimer': self.companion('Mortimer', 140, 180)}))
        kept = {name: self.row(client)[name] for name in ('hitpoints', 'companions')}
        for what, gold in (('gold', 1464), ('late', 1457)):
            for address in ('healer.php?op=buy&pct=100', 'healer.php?op=buy&pct=30', 'healer.php?op=companion&name=Mortimer'):
                with self.subTest(what=what, address=address):
                    self.does(what)
                    self.put(client.acctid, gold=1457, gems=0, **kept)
                    body = self.healer(client)
                    self.assertEqual(gold, int(self.row(client)['gold']))
                    _, body = self.press(client, body, address)
                    self.assertIn('Healed', self.answer(body)[0])
                    # And on the page a potion gives, which its hooks change too.
                    for left in self.buttons(body)[:1]:
                        _, body = self.press(client, body, left[0])
                        self.assertIn('Healed', self.answer(body)[0])

    def test_the_prices_a_hook_makes(self):
        """healmultiply alters every figure of the page, and is asked once more after a potion: here the rich pay twice."""
        client = self.hurt('PaysMore', gold=1010)
        self.does('rich')
        body = self.healer(client)
        offers = potions(8, 23, 2)
        self.assertEqual(self.sells(73, 96, offers), self.buttons(body))
        self.assertIn(SEES.format(offers[100][0]), said(body))
        before = self.row(client)
        _, body = self.press(client, body, 'healer.php?op=buy&pct=50')
        self.healed(client, before, body, *offers[50])
        self.assertEqual(self.sells(85, 96, potions(8, 11)), self.buttons(body))
        before = self.row(client)
        _, body = self.press(client, body, 'healer.php?op=buy&pct=50')
        self.healed(client, before, body, *potions(8, 11)[50])
        self.setting('fixture_healer_pct', 0)
        self.put(client.acctid, hitpoints=73)
        self.assertEqual([('healer.php?op=buy&pct=100', 'C', 'Complete Healing, Free', '73 to 96 HP')], self.buttons(self.healer(client)))

    def test_what_a_module_adds(self):
        self.does('sells', 'nohalves', 'line')
        client = self.hurt('ModuleSells')
        body = self.healer(client)
        self.assertEqual({'Strange Brew': f'runmodule.php?module={FIXTURE}&op=brew', 'Back to the Forest': 'forest.php', 'Return to Degolburg': 'village.php'}, self.menu(body))
        self.assertRegex(re.search(r'<nav [^>]*id="rz-nav".*?</nav>', body, re.S).group(0), r'(?s)<h2 class="rz-navhead">Potions</h2>.*?Strange Brew')
        # An address it blocks has no button, as it had no row.
        self.assertEqual([pct for pct in SIZES if pct != 50], [int(row[0].split('=')[-1]) for row in self.buttons(body)])
        _, body = self.press(client, body, 'healer.php?op=buy&pct=20')
        self.assertIn('Strange Brew', self.menu(body))
        _, body = self.press(client, body, 'healer.php?op=buy&pct=100')
        self.assertNotIn('Strange Brew', self.menu(body))
        self.assertEqual(1, said(body).count('The fixture adds a line of its own.'))

    def test_when_the_hooks_run(self):
        """Where and as often as they did, but that healmultiply is asked once more after a potion that leaves something."""
        client = self.hurt('HooksRun', companions=self.serialized({'Mortimer': self.companion('Mortimer', 140, 180)}))
        kept = {'hitpoints': 73, 'gold': 1457, 'companions': self.row(client)['companions']}
        def ran(page):
            answer = page()
            return {hook: count for hook, count in self.ran().items() if count and hook != 'footer-healer'}, answer
        self.ran()
        for address in ('healer.php', 'healer.php?op=buy&pct=50', 'healer.php?op=companion&name=Mortimer'):
            found, body = ran(lambda: self.healer(client, address))
            self.assertEqual({'healmultiply': 1, 'potion': 1, 'villagenav': 1}, found, address)
        found, (request, page) = ran(lambda: self.press(client, body, 'healer.php?op=buy&pct=50'))
        self.assertEqual({'healmultiply': 3, 'potion': 1, 'villagenav': 1}, found)
        self.assertEqual({}, ran(lambda: self.assertSameAnswer(client, request, page))[0])
        found, (_, page) = ran(lambda: self.press(client, page, 'healer.php?op=buy&pct=100'))
        self.assertEqual({'healmultiply': 2, 'villagenav': 1}, found)
        found, _ = ran(lambda: self.press(client, page, 'healer.php?op=companion&name=Mortimer'))
        self.assertEqual({'healmultiply': 1, 'forest': 1, 'villagenav': 1}, found)
        self.put(client.acctid, **{**kept, 'gold': 3})
        body = self.healer(client)
        self.ran()
        found, _ = ran(lambda: self.press(client, body, 'healer.php?op=buy&pct=100'))
        self.assertEqual({'healmultiply': 2, 'potion': 1, 'villagenav': 1}, found)

    # Everyone who shares it ------------------------------------------------------------------------------------------

    def test_the_page_shown_again_after_signing_in(self):
        client = self.hurt('ComesBack')
        _, left = self.press(client, self.healer(client), 'healer.php?op=buy&pct=50')
        other, status, _ = self.sign_in('ComesBack', fights.PASSWORD)
        self.assertEqual(303, status)
        other.acctid = client.acctid
        body = self.page(other.request('badnav.php'), 200, HEALER)
        self.assertEqual(self.buttons(left), self.buttons(body))
        _, body = self.press(other, body, 'healer.php?op=buy&pct=100')
        self.assertEqual(3, len(self.searches(body)))

    def test_an_older_template_still_gives_whole_pages(self):
        """A host's own copy of the template from before these pages: each part it lacks is the safe frame's."""
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            client = self.hurt('OldFramed', companions=self.serialized({'Mortimer': self.companion('Mortimer', 140, 180)}))
            body = self.healer(client)
            self.assertEqual(11, len(self.buttons(body)))
            _, body = self.press(client, body, 'healer.php?op=companion&name=Mortimer')
            _, body = self.press(client, body, 'healer.php?op=buy&pct=100')
            self.assertEqual(3, len(self.searches(body)))


if __name__ == '__main__':
    unittest.main()
