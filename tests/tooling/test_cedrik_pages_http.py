"""Cedrik's other business, Violet and Seth (maintenance task 61; docs/UI-DESIGN-SPEC.md, "A bribe" and the entries after it),
played over HTTP as a player plays them.

- The bribe's page: six offers with their keys; each paid, won and lost, to the number, with the dice held; just enough and
  one too little; player fights off, switching off, both off; a press after something changed; two at once.
- What it buys: closed without a bribe, after leaving and after one use; who's upstairs, with nobody and with several; the
  colors, typed and not; a new specialty, never the player's own, with its words and its skill kept.
- The two the player may court: each of the seven tries for a man and a woman, won and lost, at every number of the table
  and either side of it, with 0, 1, 2 and 60 forest fights; the married visit's every ending; a second visit; a new day.
- Both chats at each step of their answers.
- Every line of 1.1.2's bribe, list, colors, specialty, Violet, Seth and chats, by name. A host's own names, older template
  and the safe frame.

The fixtures are test_fight_page_http.py's (its players, its pinned clock, its tree) and test_inn_pages_http.py's (its
readers and presses). A module of this file's stands for a host's: it seeds the dice as a page begins and adds a link to
the menu. What became of a press is read from the account, never from the page alone.
"""
import html
import json
import math
import re
import subprocess
import unittest

import test_fight_page_http as fights
import test_inn_pages_http as inns
import test_bank_pages_http as bank
import test_village_page_http as village

ROOT = fights.ROOT
said, plain = fights.said, fights.plain
words, content, stories, menu, answer, rows, way_out = inns.words, inns.content, inns.stories, inns.menu, inns.answer, inns.rows, bank.way_out
FIXTURE = 'resurrectioncedrikfixture'
INN = "The Boar's Head Inn"
ACTIVE = ['drinks', 'cedrikspotions', 'lovers']
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Cedrik Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	// The dice are held: seeded as a page begins, before anything on it rolls.
	$seed = (string)getsetting('fixture_cedrik_seed', '');
	if ($seed !== '') mt_srand((int)$seed);
	if ($hook==='header-inn' && getsetting('fixture_cedrik_nav', 0) && httpget('op') === 'bartender' && httpget('act') != '') {
		addnav('A Module\'s Corner');
		addnav('Z?The Fixture\'s Link','runmodule.php?module=NAME&op=link');
	}
	return $args;
}
function NAME_run(){ page_header('The Fixture'); require_once('lib/villagenav.php'); villagenav(); page_footer(); }
"""
HOOKS = ['header-inn', 'header-runmodule']
SETTINGS = dict(innchance=0, villagechance=0, barkeep='`tCedrik', barmaid='`%Violet', bard='`^Seth', innname=INN, pvp=1, allowspecialswitch=1,
                pvpimmunity=5, pvpminexp=1500, fixture_cedrik_seed='', fixture_cedrik_nav=0)
BRIBE = 'inn.php?op=bartender&act=bribe'
UPSTAIRS = 'inn.php?op=bartender&act=listupstairs'
COLORS = 'inn.php?op=bartender&act=colors'
SPECIALTY = 'inn.php?op=bartender&act=specialty'
FLIRT = 'runmodule.php?module=lovers&op=flirt'
CHAT = 'runmodule.php?module=lovers&op=chat'
# Level 5's six offers, in the page's order, with their keys and 1.1.2's chance of an answer.
OFFERS = [('gem', 1, '1', 30), ('gem', 2, '2', 60), ('gem', 3, '3', 90), ('gold', 50, '4', 25), ('gold', 250, '5', (250 / 5 - 10) * (50 / 90) + 25), ('gold', 500, '6', 75)]
LABELS = {0: ['Wink', 'Kiss Her Hand', 'Peck Her on the Lips', 'Sit Her on Your Lap', 'Grab Her Backside', 'Carry Her Upstairs', 'Marry Her'],
          1: ['Wink', 'Flutter Eyelashes', 'Drop Hanky', 'Ask Him to Buy You a Drink', 'Kiss Him Soundly', 'Completely Seduce Him', 'Marry Him']}
COSTS = ['Nothing to lose'] * 3 + ['Can cost you charm'] * 2 + ['Costs 2 fights, or charm', "A no ends your day's fights"]
# 1.1.2's seven tries (modules/lovers/lovers_violet.php and lovers_seth.php): what each roll asks, where it stops giving a
# point, and below which charm a no costs one (the sixth at any charm above 0; the last is no roll).
RULES = {1: (2, 4, 0), 2: (4, 7, 0), 3: (7, 11, 0), 4: (11, 14, 10), 5: (14, 18, 13), 6: (18, 25, math.inf), 7: (22, 0, 0)}
MARRIED = 4294967295
CHARM_UP, CHARM_DOWN = 'You gain a charm point!', 'You LOSE a charm point!'
SPECIALTIES = {'DA': ('Dark Arts', 'The dead fight beside you', 'D'), 'MP': ('Mystical Powers', 'Healing, an earthen fist and lightning', 'M'),
               'TS': ('Thieving Skills', 'Tricks, poison and a backstab', 'T')}
NONE_LEFT = "There's no other specialty for you to choose."
CHANGED = 'Your situation changed. Return to the inn and ask again.'
BRIBE_CHANGED = 'Your situation changed. Return to the bartender and try again.'
EXPIRED = 'That action has expired'
HISTORICAL = 'historical-source-1.1.2'


def buttons(markup):
    """Each button or link of a group of choices: what it says (its words and its line), its key, its address, the fields of
    its form and what a screen reader hears."""
    found = []
    pattern = (r'<form method="POST" action="([^"]+)" class="rz-next-form[^"]*">(.*?)<button class="([^"]+)"([^>]*)>(.*?)</button></form>'
               r'|<a class="(button|rz-inn-cant)[^"]*" href="([^"]+)"([^>]*)>(.*?)</a>')
    for action, fields, classes, attributes, inner, kind, href, link_attributes, link_inner in re.findall(pattern, markup, re.S):
        attributes = attributes or link_attributes
        inner = inner or link_inner
        key = re.search(r'aria-keyshortcuts="([^"]*)"', attributes)
        label = re.search(r'aria-label="([^"]*)"', attributes)
        inner = re.sub(r'<span class="rz-key"[^>]*>.</span>', '', inner)
        two = re.fullmatch(r'<span class="rz-two"><b>(.*?)</b>(?: <small>(.*?)</small>)?</span>', inner.strip(), re.S)
        address = html.unescape(action or href)
        found.append({'text': plain(two[1]) if two else plain(inner), 'note': plain(two[2] or '') if two else '', 'key': key[1] if key else '',
                      'label': html.unescape(label[1]) if label else '', 'address': re.sub(r'[?&]c=[0-9-]+\Z', '', address), 'form': bool(action),
                      'once': 'data-rz-once' in attributes, 'primary': 'rz-button-primary' in (classes or ''),
                      'cant': kind == 'rz-inn-cant',
                      'fields': dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)">', fields))})
    return found


def group(body, name):
    """The choices inside the page's group of this class."""
    found = re.search(r'<div class="' + name + r'[^"]*"><div class="rz-next rz-next-ways[^"]*">(.*?)</div></div>', body, re.S)
    return [] if found is None else buttons(found[1])


def offers(body):
    """The six offers of a bribe's page, in order."""
    return [offer for part in re.findall(r'<div class="rz-inn-offers"><div class="rz-next rz-next-ways rz-next-three">(.*?)</div></div>', body, re.S)
            for offer in buttons(part)]


def heads(body):
    return [plain(found) for found in re.findall(r'<h2 class="rz-wares-head">(.*?)</h2>', body, re.S)]


def title(body):
    return html.unescape(re.search(r'<h1 class="rz-title">([^<]*)</h1>', body)[1])


def hints(body):
    return [plain(found) for found in re.findall(r'<p class="rz-hint[^"]*">(.*?)</p>', content(body), re.S)]


def lead(body):
    found = re.search(r'<p class="rz-lead">(.*?)</p>', content(body), re.S)
    return None if found is None else plain(found[1])


class CedrikPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page',
                  'show', 'older_template', 'form', 'everything'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    template = village.VillagePageHttpTests.__dict__['template']
    for _name in ('module_setting', 'potions', 'guest', 'pref', 'purse', 'log', 'get', 'refusal', 'together', 'elixirs', 'sip', 'more'):
        locals()[_name] = inns.InnPagesHttpTests.__dict__[_name]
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
        cls.seeds = {}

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
        self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * (len(ACTIVE) + 1)) + ')', [*ACTIVE, FIXTURE])
        for name, value in SETTINGS.items():
            self.setting(name, value)

    def tearDown(self):
        self.query("DELETE FROM news WHERE accountid IN (" + (','.join(str(i) for i in self.made) or '0') + ")")
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def seed_for(self, *rolls):
        """A seed whose first mt_rand() calls give these: each roll is (low, high, wanted), wanted a number, or 'under' or
        'other' for one under high, or other than the number after it."""
        key = json.dumps(rolls)
        if key not in self.seeds:
            code = ('$rolls = json_decode(' + json.dumps(key) + ', true); for ($s = 1; $s < 100000; $s++) { mt_srand($s); $ok = true; '
                    'foreach ($rolls as $r) { $n = mt_rand($r[0], $r[1]); $w = $r[2]; if ($w === "under" ? $n >= $r[1] : (is_array($w) ? $n === $w[0] : $n !== $w)) { $ok = false; break; } } '
                    'if ($ok) { echo $s; return; } } echo 0;')
            found = int(self.php_eval(code))
            self.assertGreater(found, 0, rolls)
            self.seeds[key] = found
        return self.seeds[key]

    def hold(self, *rolls):
        self.setting('fixture_cedrik_seed', self.seed_for(*rolls))

    def free(self):
        self.setting('fixture_cedrik_seed', '')

    def patron(self, login, **fields):
        """A player at the inn: level 5, 1,000 gold and 10 gems, a student of the dark arts, charm 3."""
        values = dict(level=5, gold=1000, goldinbank=0, gems=10, charm=3, turns=10, specialty='DA', sex=0, playerfights=3, hitpoints=73, maxhitpoints=96)
        client = self.player(login, **{**values, **fields})
        client.login = login
        return client

    def offer_page(self, client):
        return self.get(client, BRIBE)

    def offer(self, client, body, kind, amount, status=200):
        """Press one offer's button: (the request, the page)."""
        request = self.form(body, f'{BRIBE}&type={kind}&amt={amount}')
        return request, self.page(client.request(*request), status)

    def bribed(self, client):
        """A bribe he takes: the page with what he offers."""
        self.put(client.acctid, gems=10)
        self.hold((0, 100, 0))
        _, body = self.offer(client, self.offer_page(client), 'gem', 3)
        self.free()
        self.assertEqual('It Worked', answer(body)[0])
        return body

    def answered(self, client, address):
        """Whether what a bribe buys is open: the status of its page."""
        self.allow(client.acctid, address)
        return client.request(address)[0]

    def allowed(self, client):
        """The addresses the player's last page allows, the counters off."""
        navs = self.read(self.row(client)['allowednavs'])
        return sorted({re.sub(r'[?&]c=[0-9-]+\Z', '', address) for address in navs if '%20' not in address})

    def sleeper(self, login, name, level=5, location=INN, race='Human'):
        acctid = self.account(login, age=20, level=level, hitpoints=50, maxhitpoints=50, experience=3000, location=location, race=race, alive=1, loggedin=0)
        self.put(acctid, name=name, laston='2020-01-01 00:00:00')
        return acctid

    def seen(self, client):
        return self.pref(client, 'lovers', 'seenlover')

    def news(self, client):
        return [row['newstext'] for row in self.query('SELECT newstext FROM news WHERE accountid=? ORDER BY newsid', [client.acctid])]

    def again(self, client, **values):
        """The same player, today's visit not yet made, with these values."""
        self.query('DELETE FROM module_userprefs WHERE modulename=? AND userid=?', ['lovers', client.acctid])
        for table, column in [('news', 'accountid'), ('debuglog', 'actor')]:
            self.query(f'DELETE FROM {table} WHERE {column}=?', [client.acctid])
        self.put(client.acctid, **{'bufflist': 'a:0:{}', 'marriedto': 0, 'turns': 60, **values})

    def court(self, client):
        return self.get(client, FLIRT)

    def attempt(self, client, body, choice, status=200):
        """Press one try (None: the married visit): (the request, the page)."""
        fields = {'action': 'visit'} if choice is None else {'action': 'flirt', 'flirt': str(choice)}
        request = self.form(body, FLIRT, **fields)
        return request, self.page(client.request(*request), status)

    # A bribe --------------------------------------------------------------------------------------------------------

    def test_the_bribe_page_and_its_old_addresses(self):
        client = self.patron('BribePage', gold=1457)
        before = self.row(client)
        body = self.offer_page(client)
        self.assertEqual('Loosen His Tongue', title(body))
        self.assertEqual(('inn.php?op=bartender', 'Cedrik'), way_out(body))
        self.assertEqual([], menu(body))
        self.assertEqual("Pay Cedrik and he may tell you who's sleeping upstairs, let you switch your specialty, or teach you colors. "
                         'More is better. He keeps it either way.', lead(body))
        self.assertIn("<b>who's sleeping upstairs</b>", body.replace('&#039;', "'"))
        self.assertIn('<p class="rz-inn-ask">How much would you like to offer him?</p>', body)
        self.assertEqual(['Gems, You Have 10', 'Gold, You Have 1,457'], heads(body))
        self.assertEqual([('1 Gem', '1'), ('2 Gems', '2'), ('3 Gems', '3'), ('50 Gold', '4'), ('250 Gold', '5'), ('500 Gold', '6')],
                         [(o['text'], o['key']) for o in offers(body)])
        for offer, (kind, amount, key, _) in zip(offers(body), OFFERS):
            self.assertEqual((f'{BRIBE}&type={kind}&amt={amount}', True, True, False), (offer['address'], offer['form'], offer['once'], offer['primary']))
            self.assertEqual('Offer ' + offer['text'], offer['label'])
            self.assertIn(f'data-rz-key="{key}"', body)
        self.assertEqual(["While you know that you won't always get what you want, sometimes the way to a man's information is through your purse. "
                          "It's also always been said that more is better."], stories(body))
        order = [body.index(mark) for mark in ('rz-lead', 'rz-inn-ask', 'Gems, You Have', 'Gold, You Have', 'rz-inn-story')]
        self.assertEqual(sorted(order), order)
        self.assertNotIn('colBlueViolet', body)
        allowed = self.allowed(client)
        self.assertEqual(sorted([f'{BRIBE}&type={kind}&amt={amount}' for kind, amount, _, _ in OFFERS] + ['inn.php?op=bartender']),
                         [address for address in allowed if address.startswith(('inn.php', 'village.php'))])
        after = self.row(client)
        self.assertEqual({k: before[k] for k in ('gold', 'gems', 'charm')}, {k: after[k] for k in ('gold', 'gems', 'charm')})
        # The page with one button is gone: its addresses show the offers, and take nothing.
        for kind, amount, _, _ in OFFERS:
            shown = self.get(client, f'{BRIBE}&type={kind}&amt={amount}')
            self.assertEqual('Loosen His Tongue', title(shown))
            self.assertEqual([o['address'] for o in offers(body)], [o['address'] for o in offers(shown)])
            self.assertIsNone(answer(shown))
        self.assertEqual((1457, 10), self.purse(client, 'gold', 'gems'))
        self.assertEqual([], self.log(client))
        # Only the six offers for the level exist.
        for query in ('type=gem&amt=4', 'type=gem&amt=0', 'type=gold&amt=49', 'type=diamond&amt=1'):
            self.allow(client.acctid, f'{BRIBE}&{query}')
            self.assertEqual(400, client.request(f'{BRIBE}&{query}')[0], query)

    def test_the_offers_have_their_commas_and_a_modules_link_brings_the_menu(self):
        client = self.patron('BribeGrand', level=12, gold=5000)
        self.setting('fixture_cedrik_nav', 1)
        body = self.offer_page(client)
        self.assertEqual(['1 Gem', '2 Gems', '3 Gems', '120 Gold', '600 Gold', '1,200 Gold'], [o['text'] for o in offers(body)])
        self.assertIn('Gold, You Have 5,000', heads(body))
        # The way out is the title's and, above 900 wide, the menu's last row (menu() leaves that row out).
        self.assertEqual([("A Module's Corner", None), ("The Fixture's Link", f'runmodule.php?module={FIXTURE}&op=link')], [entry[:2] for entry in menu(body)])
        self.assertEqual(('inn.php?op=bartender', 'Cedrik'), way_out(body))
        worked = self.bribed(client)
        self.assertEqual(["Who's Upstairs?", 'Tell Me About Colors', 'Switch Specialty'], [c['text'] for c in group(worked, 'rz-inn-choices')])
        self.assertIn(f'runmodule.php?module={FIXTURE}&op=link', [entry[1] for entry in menu(worked)])

    def test_player_fights_and_switching_off(self):
        client = self.patron('BribeOff')
        cases = [(0, 1, "Pay Cedrik and he may let you switch your specialty or teach you colors.", ['Tell Me About Colors', 'Switch Specialty']),
                 (1, 0, "Pay Cedrik and he may tell you who's sleeping upstairs or teach you colors.", ["Who's Upstairs?", 'Tell Me About Colors']),
                 (0, 0, 'Pay Cedrik and he may teach you colors.', ['Tell Me About Colors'])]
        for pvp, switching, said_, offered in cases:
            self.setting('pvp', pvp)
            self.setting('allowspecialswitch', switching)
            self.assertEqual(said_ + ' More is better. He keeps it either way.', lead(self.offer_page(client)))
            worked = self.bribed(client)
            self.assertEqual(offered, [c['text'] for c in group(worked, 'rz-inn-choices')])
            self.assertEqual(403 if not pvp else 200, self.answered(client, UPSTAIRS))
            self.bribed(client)
            self.assertEqual(403 if not switching else 200, self.answered(client, SPECIALTY))

    def test_each_offer_won_and_lost_to_the_number(self):
        for place, (kind, amount, _, chance) in enumerate(OFFERS):
            winning, losing = math.ceil(chance) - 1, math.ceil(chance)
            for roll, won in [(winning, True), (losing, False)]:
                with self.subTest(kind=kind, amount=amount, roll=roll):
                    client = self.patron(f'Bribe{place}{int(won)}', gold=1000, gems=10)
                    body = self.offer_page(client)
                    self.hold((0, 100, roll))
                    _, after = self.offer(client, body, kind, amount)
                    self.free()
                    left = (1000 - amount, 10) if kind == 'gold' else (1000, 10 - amount)
                    self.assertEqual(left, self.purse(client, 'gold', 'gems'))
                    self.assertEqual([f'spent {amount} gems on bribing `tCedrik' if kind == 'gem' else f'spent {amount} gold bribing `tCedrik'], self.log(client))
                    heading, told, gains, lost = answer(after)
                    self.assertEqual([], gains)
                    if won:
                        self.assertEqual(('Cedrik Will Talk', 'It Worked', 'Cedrik leans over the counter toward you. "What can I do for you, kid?" he asks.', False),
                                         (title(after), heading, told, lost))
                        self.assertEqual(['What Do You Want?'], heads(after))
                        self.assertEqual([("Who's Upstairs?", 'Who sleeps here, and which key', 'W', UPSTAIRS), ('Tell Me About Colors', 'For what you say and your name', 'T', COLORS),
                                          ('Switch Specialty', 'Choose another, today', 'S', SPECIALTY)],
                                         [(c['text'], c['note'], c['key'], c['address']) for c in group(after, 'rz-inn-choices')])
                        self.assertEqual(['He answers one question.'], hints(after))
                        self.assertEqual([], offers(after))
                        # The pressed offer's own address stays too, so that a reload gets this page.
                        self.assertEqual(sorted([UPSTAIRS, COLORS, SPECIALTY, 'inn.php?op=bartender', f'{BRIBE}&type={kind}&amt={amount}']),
                                         sorted(a for a in self.allowed(client) if a.startswith(('inn.php', 'village.php'))))
                    else:
                        gone = 'Your Gold Is Gone' if kind == 'gold' else ('Your Gem Is Gone' if amount == 1 else 'Your Gems Are Gone')
                        lines = {'Your Gold Is Gone': 'your gold is gone.', 'Your Gem Is Gone': 'your gem is gone.', 'Your Gems Are Gone': 'your gems are gone.'}
                        self.assertEqual(('Loosen His Tongue', gone, True), (title(after), heading, lost))
                        self.assertEqual('Cedrik begins to wipe down the counter top, an act that really needed doing a long time ago. When he\'s finished, '
                                         + lines[gone] + ' You inquire about the loss, and he stares blankly back at you.', told)
                        self.assertEqual([o[1] for o in OFFERS], [int(o['text'].split()[0].replace(',', '')) for o in offers(after)])
                        self.assertIsNone(lead(after))
                        self.assertEqual([], stories(after))
                        self.assertEqual(f'Gold, You Have {left[0]:,}', heads(after)[1])
                        self.assertEqual(403, self.answered(client, SPECIALTY))

    def test_just_enough_and_one_too_little(self):
        client = self.patron('BribeShort')
        for kind, amount, key, _ in OFFERS:
            with self.subTest(kind=kind, amount=amount):
                field = 'gems' if kind == 'gem' else 'gold'
                address = f'{BRIBE}&type={kind}&amt={amount}'
                self.put(client.acctid, **{field: amount})
                enough = next(o for o in offers(self.offer_page(client)) if o['address'] == address)
                self.assertEqual((True, False, key), (enough['form'], enough['cant'], enough['key']))
                self.put(client.acctid, **{field: amount - 1})
                body = self.offer_page(client)
                short = next(o for o in offers(body) if o['address'] == address)
                words_ = f'{amount} Gem' + ('' if amount == 1 else 's') if kind == 'gem' else f'{amount} Gold'
                self.assertEqual((False, True, words_, '1 short', f'Offer {words_}, 1 short', key),
                                 (short['form'], short['cant'], short['text'], short['note'], short['label'], short['key']))
                before = self.purse(client, 'gold', 'gems')
                after = self.page(client.request(address), 200)
                named = 'Not Enough Gems' if kind == 'gem' else 'Not Enough Gold'
                line = f"You don't have {amount} {'gems' if kind == 'gem' else 'gold'}! Cedrik stands there staring at you blankly."
                self.assertEqual((named, line, [], True), answer(after))
                self.assertEqual(6, len(offers(after)))
                self.assertEqual(before, self.purse(client, 'gold', 'gems'))
                self.assertEqual([], self.log(client))

    def test_a_press_after_something_changed_says_why(self):
        client = self.patron('BribeChanged')
        back = ('Return to the bartender', BRIBE)
        short_gem = ("You don't have 2 gems!", 'Cedrik stands there staring at you blankly.')
        cases = [('gem', 2, dict(gems=1), 409, short_gem), ('gem', 2, dict(gems=9), 409, (BRIBE_CHANGED,)), ('gem', 2, dict(gold=5), 409, (BRIBE_CHANGED,)),
                 ('gem', 2, dict(level=6), 409, (BRIBE_CHANGED,)), ('gold', 250, dict(gold=10), 409, ("You don't have 250 gold!",)),
                 ('gold', 250, dict(gold=2000), 409, (BRIBE_CHANGED,)),
                 # A level changes what the gold offers are: the address is no offer now, as before, and the page says why.
                 ('gold', 250, dict(level=6), 400, (BRIBE_CHANGED,))]
        for kind, amount, change, status, lines in cases:
            with self.subTest(kind=kind, change=change):
                self.put(client.acctid, level=5, gold=1000, gems=10)
                body = self.offer_page(client)
                request = self.form(body, f'{BRIBE}&type={kind}&amt={amount}')
                self.put(client.acctid, **change)
                before = self.purse(client, 'gold', 'gems', 'level')
                self.assertEqual(back, self.refusal(client.request(*request), status, *lines))
                self.assertEqual(before, self.purse(client, 'gold', 'gems', 'level'))
                self.assertEqual([], self.log(client))
        # Charm is not part of what a bribe is bound to: the offer stands.
        self.put(client.acctid, level=5, gold=1000, gems=10)
        body = self.offer_page(client)
        self.put(client.acctid, charm=9)
        self.hold((0, 100, 100))
        self.offer(client, body, 'gem', 1)
        self.free()
        self.assertEqual(9, self.purse(client, 'gems')[0])
        # Another offer's token, another player's form, and one from before: nothing changes.
        body = self.offer_page(client)
        _, one = self.form(body, f'{BRIBE}&type=gem&amt=1')
        two, _ = self.form(body, f'{BRIBE}&type=gem&amt=2')
        self.assertIn(EXPIRED, self.page(client.request(two, one), 409))
        other = self.patron('BribeOther')
        self.allow(other.acctid, two)
        self.assertEqual(403, other.request(two, self.form(self.offer_page(client), two)[1])[0])
        self.assertEqual((9, 1000), self.purse(client, 'gems', 'gold'))
        self.assertEqual(10, self.purse(other, 'gems')[0])

    def test_two_presses_a_reload_and_the_answer_they_keep(self):
        client = self.patron('BribeTwice')
        body = self.offer_page(client)
        request = self.form(body, f'{BRIBE}&type=gem&amt=3')
        self.hold((0, 100, 0))
        first, second = self.together(client, request, request)
        self.free()
        self.assertEqual([200, 409], sorted([first[0], second[0]]))
        for _, page, _ in (first, second):
            self.assertEqual('It Worked', answer(page)[0])
            self.assertEqual(3, len(group(page, 'rz-inn-choices')))
        self.assertEqual((7, 1), (self.purse(client, 'gems')[0], len(self.log(client))))
        # A reload of the answer's POST: the same page, nothing paid, and what it offers is still open.
        reloaded = self.page(client.request(*request), 409)
        self.assertEqual('It Worked', answer(reloaded)[0])
        self.assertEqual(7, self.purse(client, 'gems')[0])
        self.get(client, UPSTAIRS)
        # Two presses that lose are one loss.
        self.free()
        body = self.offer_page(client)
        request = self.form(body, f'{BRIBE}&type=gem&amt=1')
        self.hold((0, 100, 100))
        first, second = self.together(client, request, request)
        self.free()
        self.assertEqual([200, 409], sorted([first[0], second[0]]))
        self.assertEqual(6, self.purse(client, 'gems')[0])
        for _, page, _ in (first, second):
            self.assertEqual('Your Gem Is Gone', answer(page)[0])

    # What it buys ---------------------------------------------------------------------------------------------------

    def test_what_he_tells_is_closed_without_a_bribe(self):
        client = self.patron('BribeClosed')
        for address in (UPSTAIRS, SPECIALTY):
            self.assertEqual(403, self.answered(client, address))
        self.assertEqual(200, self.answered(client, COLORS))
        for leaving in ('inn.php', 'inn.php?op=bartender', BRIBE, COLORS):
            self.bribed(client)
            self.get(client, leaving)
            self.assertEqual((403, 403), (self.answered(client, UPSTAIRS), self.answered(client, SPECIALTY)), leaving)
        # One use: after a new specialty, nothing more.
        self.bribed(client)
        body = self.get(client, SPECIALTY)
        self.page(client.request(*self.form(body, SPECIALTY, specialty='MP')))
        self.assertEqual((403, 403), (self.answered(client, UPSTAIRS), self.answered(client, SPECIALTY)))

    def test_upstairs_with_nobody_and_with_several(self):
        client = self.patron('Upstairs')
        self.bribed(client)
        keys = "Cedrik lays out a set of keys on the counter top, and tells you which key opens whose room. The choice is yours, you may sneak in and attack any one of them."
        body = self.get(client, UPSTAIRS)
        self.assertEqual("Who's Upstairs", title(body))
        self.assertEqual(('inn.php?op=bartender', 'Cedrik'), way_out(body))
        self.assertEqual([keys], stories(body))
        self.assertIn('There are no available targets.', words(content(body)))
        self.assertNotIn('rz-who', body)
        refresh = [('Refresh the List', UPSTAIRS, 'R')]
        self.assertEqual(refresh, inns.also(body))
        self.assertEqual(sorted([UPSTAIRS, 'inn.php?op=bartender']), sorted(a for a in self.allowed(client) if a.startswith(('inn.php', 'village.php'))))
        ids = [self.sleeper('Sleeper' + str(n), 'Yeoman Sleeper ' + str(n), level=4 + n) for n in range(1, 4)]
        self.sleeper('FieldOne', 'Yeoman Field', location='Degolburg')
        body = self.get(client, UPSTAIRS)
        self.assertEqual(3, body.count('<li class="rz-who'))
        for n in range(1, 4):
            self.assertIn(f'Yeoman Sleeper {n}', words(content(body)))
        self.assertIn('There is 1 person sleeping in Degolburg whom you might find interesting.', words(content(body)))
        self.assertLess(body.index('rz-who'), body.index('Refresh the List'))
        self.assertEqual(refresh, inns.also(body))
        for ident in ids:
            self.assertIn(f'bio.php?char={ident}', html.unescape(body))

    def colors(self, client, body, typed, address=None):
        action = html.unescape(re.search(r'<form class="rz-inn-try" action="([^"]+)" method="POST">', body)[1]) if address is None else address
        return self.page(client.request(action, {'testtext': typed}))

    def tried(self, body):
        """(the two lines under the box as words, the box's value, the second line's HTML)."""
        value = html.unescape(re.search(r'<input name="testtext" id="input" autocomplete="off" value="([^"]*)">', body)[1])
        found = re.search(r'<div class="rz-tried"><p>(.*?)</p><p>(.*?)</p></div>', body, re.S)
        if found is None:
            return None, value, None
        return (words(found[1]), words(found[2])), value, found[2]

    def test_the_colors(self):
        client = self.patron('Colors', weapon='Bent `4Spoon')
        body = self.get(client, COLORS)
        self.assertEqual('Colors', title(body))
        self.assertEqual(('inn.php?op=bartender', 'Cedrik'), way_out(body))
        self.assertEqual('Put a mark before your words and they take its color. It works wherever you talk.', lead(body))
        classes = ['colDkBlue', 'colDkGreen', 'colDkCyan', 'colDkRed', 'colDkMagenta', 'colDkYellow', 'colDkWhite', 'colLtBlue', 'colLtGreen', 'colLtCyan',
                   'colLtRed', 'colLtMagenta', 'colLtYellow', 'colLtWhite']
        codes = ['1', '2', '3', '4', '5', '6', '7', '!', '@', '#', '$', '%', '^', '&']
        tiles = re.findall(r"<li><code>`(.*?)</code> <span class='(col\w+)'>Words</span></li>", body)
        self.assertEqual(list(zip(codes, classes)), [(html.unescape(code), name) for code, name in tiles])
        self.assertEqual(["On a phone it's among the symbols. On an iPhone, hold the apostrophe key."], hints(body))
        self.assertIn('<label for="input">You can practice below:</label>', body)
        self.assertIn('>Show Me</button>', body)
        self.assertEqual((None, '', None), self.tried(body))
        lesson = stories(body)[0]
        for line in ('Cedrik leans on the bar. "So you want to know about colors, do you?" he asks.',
                     'You are about to answer when you realize the question was posed in the rhetoric.', 'Cedrik continues, "To do colors, here\'s what you need to do.',
                     'First, you use a ` mark (found right above the tab key) followed by 1, 2, 3, 4, 5, 6, 7,!, @, #, $, %, ^, &.',
                     'Each of those corresponds with a color to look like this: `1 `2 `3 `4 `5 `6 `7 `! `@ `# `$ `% `^ `& Got it?" '
                     'These colors can be used in your name, and in any conversations you have.'):
            self.assertIn(line, lesson)
        for name in classes:
            self.assertIn(name, re.search(r'<div class="rz-inn-story">.*?</div>', body, re.S)[0])
        order = [body.index(mark) for mark in ('rz-lead', 'rz-colors', 'rz-inn-phone', 'rz-inn-try', 'rz-inn-story')]
        self.assertEqual(sorted(order), order)
        for code, name in zip(codes, classes):
            after = self.colors(client, body, f'`{code}Painted')
            (entered, looks), value, markup = self.tried(after)
            self.assertEqual((f'You entered `{code}Painted', 'It looks like Painted'), (entered, looks), code)
            self.assertIn(f"<span class='{name}'>Painted</span>", markup)
            self.assertEqual(f'`{code}Painted', value)
        (entered, looks), value, markup = self.tried(self.colors(client, body, '0'))
        self.assertEqual(('You entered 0', 'It looks like 0', '0'), (entered, looks, value))
        (entered, looks), value, _ = self.tried(self.colors(client, body, 'Ends with `'))
        self.assertEqual(('You entered Ends with `', 'It looks like Ends with `', 'Ends with `'), (entered, looks, value))
        typed = '<b>bold</b> "quoted" \'single\' & `^gold'
        after = self.colors(client, body, typed)
        (entered, looks), value, markup = self.tried(after)
        self.assertEqual(typed, value)
        self.assertEqual('You entered ' + typed, entered)
        self.assertNotIn('<b>bold</b>', after)
        self.assertIn('&lt;b&gt;bold', markup)
        self.assertIn('value="&lt;b&gt;bold&lt;/b&gt; &quot;quoted&quot;', after)
        # What opens the middle, a float, a key's mark or italics ends with its line, and closes nothing it did not open.
        for typed in ('`cmiddle', '`>float', '`<float', '`Hmark', '`Hmark`c', '`iital`bbold', 'a`nb`wc'):
            after = self.colors(client, body, typed)
            _, _, markup = self.tried(after)
            opened = re.findall(r'<(/?)(span|div|b|i|em)\b', markup)
            stack = []
            for closing, tag in opened:
                if closing:
                    self.assertEqual(stack.pop(), tag, (typed, markup))
                else:
                    stack.append(tag)
            self.assertEqual([], stack, (typed, markup))
            self.assertIn('These colors can be used in your name', words(content(after)))
        self.assertEqual((10, 1000), self.purse(client, 'gems', 'gold'))
        extra = COLORS + '&x="><b>q</b>'
        self.allow(client.acctid, extra)
        status, _, page = client.request(extra, {'testtext': 'x'})
        self.assertEqual(200, status)
        self.assertNotIn('"><b>q</b>', page)
        self.assertIn('&quot;&gt;&lt;b&gt;q&lt;/b&gt;', page)

    def specialty_page(self, client):
        self.bribed(client)
        return self.get(client, SPECIALTY)

    def skills(self, client):
        return self.query('SELECT modulename,setting,value FROM module_userprefs WHERE userid=? AND modulename LIKE ? ORDER BY modulename,setting',
                          [client.acctid, 'specialty%'])

    def test_a_new_specialty_never_the_own(self):
        client = self.patron('Switcher')
        self.pref(client, 'specialtydarkarts', 'skill', 7)
        self.pref(client, 'specialtydarkarts', 'uses', 3)
        for own in SPECIALTIES:
            with self.subTest(own=own):
                self.put(client.acctid, specialty=own)
                body = self.specialty_page(client)
                self.assertEqual('Switch Specialty', title(body))
                self.assertEqual(('inn.php?op=bartender', 'Cedrik'), way_out(body))
                self.assertEqual('"What new specialty did you have in mind?"', lead(body))
                others = [key for key in ('DA', 'MP', 'TS') if key != own]
                self.assertEqual([(SPECIALTIES[k][0], SPECIALTIES[k][1], SPECIALTIES[k][2], k, True) for k in others],
                                 [(c['text'], c['note'], c['key'], c['fields'].get('specialty'), c['once']) for c in group(body, 'rz-inn-choices')])
                self.assertEqual([f'Switch to {SPECIALTIES[k][0]}, {SPECIALTIES[k][1]}' for k in others], [c['label'] for c in group(body, 'rz-inn-choices')])
                story = stories(body)[0]
                for line in ('"I want to change my specialty," you announce to Cedrik.', 'With out a word, Cedrik grabs you by the shirt,',
                             'There, he rotates the tap on a small keg labeled "Fine Swill XXX"', 'blue-green tint and all.',
                             '"What? Were you expecting a secret room?" he asks.'):
                    self.assertIn(line, story)
                self.assertNotIn('What new specialty', story)
                order = [body.index(mark) for mark in ('rz-lead', 'rz-inn-choices', 'rz-inn-story')]
                self.assertEqual(sorted(order), order)
                chosen = others[0]
                kept = self.skills(client)
                after = self.page(client.request(*self.form(body, SPECIALTY, specialty=chosen)))
                heading, told, gains, lost = answer(after)
                self.assertEqual((f'Your New Specialty: {SPECIALTIES[chosen][0]}', [], False), (heading, gains, lost))
                for line in ('"Ok then," Cedrik says, "You\'re all set."', '"That\'s it?" you ask him.', "What'd you expect, some sort of fancy arcane ritual???",
                             "just don't ever play poker, eh?", 'Your old use points and skill level still apply to that skill'):
                    self.assertIn(line, told)
                self.assertEqual([('Go Back to Talking to Cedrik', 'inn.php?op=bartender', 'G')], inns.also(after))
                self.assertEqual([], group(after, 'rz-inn-choices'))
                self.assertEqual(chosen, self.row(client)['specialty'])
                self.assertEqual(kept, self.skills(client))
                self.assertEqual((403, 403), (self.answered(client, SPECIALTY), self.answered(client, UPSTAIRS)))

    def test_specialties_off_and_the_forged_own(self):
        client = self.patron('SwitchOff')
        self.query("UPDATE modules SET active=0 WHERE modulename='specialtymysticpower'")
        self.assertEqual(['Thieving Skills'], [c['text'] for c in group(self.specialty_page(client), 'rz-inn-choices')])
        self.query("UPDATE modules SET active=0 WHERE modulename='specialtythiefskills'")
        body = self.specialty_page(client)
        self.assertEqual([], group(body, 'rz-inn-choices'))
        self.assertIn(NONE_LEFT, words(content(body)))
        self.assertTrue(stories(body))
        # The own one, forged with another button's token: nothing changes.
        self.query("UPDATE modules SET active=1 WHERE modulename IN ('specialtymysticpower','specialtythiefskills')")
        body = self.specialty_page(client)
        action, fields = self.form(body, SPECIALTY, specialty='MP')
        self.assertEqual(('Return to Degolburg', 'village.php'), self.refusal(client.request(action, {**fields, 'specialty': 'DA'}), 409, EXPIRED))
        self.assertEqual('DA', self.row(client)['specialty'])
        # A token of the page's own choice, but the specialty changed under it: says why, and the answer is kept.
        body = self.specialty_page(client)
        action, fields = self.form(body, SPECIALTY, specialty='MP')
        self.put(client.acctid, specialty='TS')
        self.assertEqual(('Return to the bartender', SPECIALTY), self.refusal(client.request(action, fields), 409, BRIBE_CHANGED))
        self.assertEqual('TS', self.row(client)['specialty'])
        self.assertEqual(200, self.answered(client, SPECIALTY))
        # Two at once, then a reload: one change, and the same page.
        self.put(client.acctid, specialty='DA')
        body = self.specialty_page(client)
        request = self.form(body, SPECIALTY, specialty='TS')
        first, second = self.together(client, request, request)
        self.assertEqual([200, 409], sorted([first[0], second[0]]))
        for _, page, _ in (first, second):
            self.assertEqual('Your New Specialty: Thieving Skills', answer(page)[0])
        self.assertEqual('TS', self.row(client)['specialty'])
        self.assertEqual('Your New Specialty: Thieving Skills', answer(self.page(client.request(*request), 409))[0])

    # The elixirs ----------------------------------------------------------------------------------------------------

    def test_one_and_several_in_the_elixirs_words(self):
        client = self.patron('Vigor', gems=40)
        self.potions(ischarm=1, ismax=1, istemp=1, isforget=1, istrans=1, charmcost=2, maxcost=2, tempcost=2, forgcost=2, transcost=2, random=0, carrydk=1,
                     transmuteturns=10, defmod=.75, atkmod=.75, survive=1, charmgain=1, vitalgain=1, tempgain=20)
        body = self.elixirs(client)
        _, after = self.sip(client, body, 2)
        self.assertEqual(('A Vitality Elixir', [('hitpoints', '+1', 'max hitpoint')]), (answer(after)[0], answer(after)[2]))
        _, after = self.more(client, after, 2, 4)
        self.assertEqual([('hitpoints', '+2', 'max hitpoints')], answer(after)[2])
        _, after = self.sip(client, after, 3)
        self.assertEqual([('hitpoints', '+20', 'temporary hitpoints')], answer(after)[2])
        self.potions(tempgain=1)
        _, after = self.sip(client, self.elixirs(client), 3)
        self.assertEqual([('hitpoints', '+1', 'temporary hitpoint')], answer(after)[2])

    # Violet and Seth ------------------------------------------------------------------------------------------------

    def test_her_page_and_his(self):
        story = ('You stare dreamily across the room at Violet, who leans across a table to serve a patron a drink. In doing so, she shows perhaps a bit more '
                 "skin than is necessary, but you don't feel the need to object.")
        for sex, login, name, pronoun in [(0, 'HerPage', 'Violet', 'She'), (1, 'HisPage', 'Seth', 'He')]:
            client = self.patron(login, sex=sex, charm=0)
            body = self.court(client)
            self.assertEqual(name, title(body))
            self.assertEqual(('inn.php', 'The Inn'), way_out(body))
            self.assertEqual([], menu(body))
            self.assertEqual(f'{pronoun} has a moment. You can try once a day.', lead(body))
            tries = group(body, 'rz-inn-choices')
            self.assertEqual(list(zip(LABELS[sex], COSTS)), [(t['text'], t['note']) for t in tries])
            self.assertTrue(all(t['form'] and t['once'] and not t['primary'] for t in tries))
            self.assertEqual([str(n) for n in range(1, 8)], [t['fields']['flirt'] for t in tries])
            self.assertEqual(1, len({t['fields']['action_token'] for t in tries}))
            self.assertEqual([f'Each one asks for more charm than the one before. Win {"her" if not sex else "his"} smile and you gain some.'], hints(body))
            self.assertEqual([story] if sex == 0 else [], stories(body))
            # The same page at any charm: it never says how much the player has.
            self.put(client.acctid, charm=30)
            self.assertEqual([(t['text'], t['note']) for t in tries], [(t['text'], t['note']) for t in group(self.court(client), 'rz-inn-choices')])

    def model(self, choice, charm, turns, won):
        """1.1.2's rules: (charm, turns, married, news)."""
        asks, cap, below = RULES[choice]
        married = choice == 7 and won
        news = 1 if married or (choice == 6 and won) else 0
        if choice == 7:
            return charm, turns if won else 0, married, news
        if won:
            if choice == 6 and turns > 0:
                turns = max(0, turns - 2)
            return charm + (1 if charm < cap else 0), turns, married, news
        return charm - (1 if 0 < charm < below else 0), turns, married, news

    def one_try(self, client, sex, choice, charm, turns, won):
        asks = RULES[choice][0]
        self.again(client, charm=charm, turns=turns)
        body = self.court(client)
        if choice < 7 and charm < asks:
            self.hold((charm, asks, asks if won else 'under'))
        _, after = self.attempt(client, body, choice)
        self.free()
        account = self.row(client)
        new_charm, new_turns, married, news = self.model(choice, charm, turns, won)
        self.assertEqual((new_charm, new_turns, MARRIED if married else 0), (int(account['charm']), int(account['turns']), int(account['marriedto'])))
        self.assertEqual('1', self.seen(client))
        self.assertEqual(news, len(self.news(client)))
        self.assertEqual(['lost all turns after being rejected for marriage.'] if choice == 7 and not won else [], self.log(client))
        self.assertEqual(married, 'lover' in str(account['bufflist']))
        name = 'Violet' if sex == 0 else 'Seth'
        heading, told, gains, lost = answer(after)
        self.assertEqual((name, LABELS[sex][choice - 1], not won), (title(after), heading, lost))
        expected = []
        if new_charm > charm:
            expected.append(('new', '+1', CHARM_UP))
        if new_charm < charm:
            expected.append(('new', '-1', CHARM_DOWN))
        tired = ('You feel exhausted!' if choice == 6 else
                 ('Disheartened, you no longer possess the will to pursue any more forest adventures today.' if sex == 0 else
                  'Depressed, you have no more desire to fight in the forest today.'))
        if new_turns < turns:
            expected.append(('turns', f'-{turns - new_turns}', tired))
        self.assertEqual(expected, gains)
        # Each line once: under its number, or with the words.
        self.assertEqual(int(choice == 7 and not won and turns == 0), told.count(tired) if choice in (6, 7) else 0)
        for line in (CHARM_UP, CHARM_DOWN):
            self.assertNotIn(line, told)
        self.assertEqual([f'You think you had better not push your luck with {name} today.'], hints(after))
        self.assertEqual([], group(after, 'rz-inn-choices'))
        self.assertEqual(('inn.php', 'The Inn'), way_out(after))

    def test_each_try_at_every_number_of_the_table(self):
        for sex in (0, 1):
            client = self.patron(f'Tries{sex}', sex=sex)
            for choice, (asks, cap, below) in RULES.items():
                numbers = [n for n in (asks, cap, below) if 0 < n < math.inf]
                charms = sorted({0} | {n + d for n in numbers for d in (-1, 0, 1)})
                for charm in charms:
                    if choice == 7:
                        outcomes = [charm >= asks]
                    else:
                        outcomes = [True, False] if charm < asks else [True]
                    for won in outcomes:
                        for turns in ((0, 1, 2, 60) if choice in (6, 7) else (60,)):
                            with self.subTest(sex=sex, choice=choice, charm=charm, won=won, turns=turns):
                                self.one_try(client, sex, choice, charm, turns, won)
            # The first five with no forest fight left, won and lost.
            for choice in range(1, 6):
                for won in (True, False):
                    with self.subTest(sex=sex, choice=choice, turns=0, won=won):
                        self.one_try(client, sex, choice, 1, 0, won)

    def test_the_married_visit_each_ending(self):
        shes = ['being too busy serving these pigs,', '"that time of month,"', '"a little cold... *cough cough* see?"', 'men all being pigs,']
        hes = ['being too busy tuning his lute,', '"that time of month,"', '"a little cold... *cough cough* see?"', 'wanting you to fetch him a beer,']
        for sex, name, reasons in [(0, 'Violet', shes), (1, 'Seth', hes)]:
            client = self.patron(f'Wed{sex}', sex=sex)
            for charm in (0, 1, 30):
                for reason in (None, 1, 2, 3, 4):
                    with self.subTest(sex=sex, charm=charm, reason=reason):
                        self.again(client, charm=charm, marriedto=MARRIED)
                        body = self.court(client)
                        self.assertEqual(f'Spend some time with {name}?', lead(body))
                        visit, = group(body, 'rz-inn-visit')
                        self.assertEqual(('Visit', 'Can cost you charm', True, True, {'visit'}), (visit['text'], visit['note'], visit['primary'], visit['once'], {visit['fields']['action']}))
                        self.assertNotIn('flirt', visit['fields'])
                        self.hold((1, 4, [1]) if reason is None else (1, 4, 1), *([] if reason is None else [(1, 4, reason)]))
                        _, after = self.attempt(client, body, None)
                        self.free()
                        account = self.row(client)
                        heading, told, gains, lost = answer(after)
                        self.assertEqual(('Visit', reason is not None), (heading, lost))
                        self.assertEqual('1', self.seen(client))
                        self.assertEqual(MARRIED, int(account['marriedto']))
                        if reason is None:
                            self.assertEqual((charm + 1, True), (int(account['charm']), 'lover' in str(account['bufflist'])))
                            self.assertEqual([('new', '+1', CHARM_UP)], gains)
                            self.assertEqual(f'You and {name} take some time to yourselves, and you leave the inn, positively glowing!', told)
                        else:
                            self.assertEqual((max(0, charm - 1), False), (int(account['charm']), 'lover' in str(account['bufflist'])))
                            self.assertEqual([('new', '-1', CHARM_DOWN)] if charm else [], gains)
                            self.assertIn(f'grumbles something about {reasons[reason - 1]} and with a comment like that', told)
                            self.assertNotIn('LOSE', told)

    def test_a_second_visit_and_the_day_after(self):
        for sex, login, name in [(0, 'SecondMan', 'Violet'), (1, 'SecondWoman', 'Seth')]:
            line = f'You think you had better not push your luck with {name} today.'
            client = self.patron(login, sex=sex, charm=0)
            body = self.court(client)
            request, _ = self.attempt(client, body, 1)
            kept = self.everything(client)
            # The inn's own link: her page, the line, nothing to press.
            inn = self.get(client, 'inn.php')
            self.assertIn(FLIRT, [entry[1] for entry in menu(inn)])
            again = self.court(client)
            self.assertEqual((name, ('inn.php', 'The Inn'), [line]), (title(again), way_out(again), stories(again)))
            self.assertNotIn('<form method="POST"', content(again))
            self.assertIsNone(answer(again))
            self.assertIsNone(lead(again))
            # The old form, after another page: the same line, still a 409, nothing changed, back to her.
            self.get(client, 'inn.php')
            self.allow(client.acctid, FLIRT)
            self.assertEqual((f'Return to {name}', FLIRT), self.refusal(client.request(*request), 409, line))
            self.assertEqual({k: kept['account'][k] for k in ('charm', 'turns', 'marriedto', 'gold')}, {k: self.row(client)[k] for k in ('charm', 'turns', 'marriedto', 'gold')})
            self.assertEqual(kept['log'], self.everything(client)['log'])
            # A new day: the tries again, and yesterday's form is nothing.
            self.put(client.acctid, lastnewday='', lasthit='2000-01-01 00:00:00')
            url = 'newday.php?continue=1'
            self.allow(client.acctid, url)
            status, _, page = client.request(url)
            self.assertEqual(200, status, said(page)[:500])
            fields = dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)">', page))
            self.assertEqual(303, client.request(url, {**fields, 'newday': 'normal'})[0])
            self.assertEqual('0', self.seen(client))
            self.allow(client.acctid, FLIRT)
            self.assertEqual(409, client.request(*request)[0])
            self.assertEqual(7, len(group(self.court(client), 'rz-inn-choices')))
            self.assertEqual('0', self.seen(client))

    def test_a_try_refused_or_sent_twice(self):
        client = self.patron('TryRefused', charm=5)
        back = ('Return to Violet', FLIRT)
        for change in (dict(charm=6), dict(turns=9), dict(sex=1), dict(marriedto=MARRIED)):
            with self.subTest(change=change):
                self.again(client, charm=5, sex=0, turns=60)
                body = self.court(client)
                request = self.form(body, FLIRT, action='flirt', flirt='2')
                self.put(client.acctid, **change)
                expected = back if 'sex' not in change else ('Return to Seth', FLIRT)
                self.assertEqual(expected, self.refusal(client.request(*request), 409, CHANGED))
                self.assertIn(self.seen(client), (None, '0'))
        self.again(client, charm=5, sex=0)
        body = self.court(client)
        request = self.form(body, FLIRT, action='flirt', flirt='2')
        other = self.patron('TryOther', charm=5)
        self.allow(other.acctid, FLIRT)
        self.assertEqual(403, other.request(*request)[0])
        self.assertIsNone(self.seen(other))
        # Two at once, then a reload: one try, one point, the same page.
        first, second = self.together(client, request, request)
        self.assertEqual([200, 409], sorted([first[0], second[0]]))
        for _, page, _ in (first, second):
            self.assertEqual('Kiss Her Hand', answer(page)[0])
        self.assertEqual((6, '1'), (self.purse(client, 'charm')[0], self.seen(client)))
        self.assertEqual('Kiss Her Hand', answer(self.page(client.request(*request), 409))[0])
        # Another try with the page's one token is the same form sent again.
        action, fields = request
        self.assertEqual('Kiss Her Hand', answer(self.page(client.request(action, {**fields, 'flirt': '6'}), 409))[0])
        self.assertEqual((6, 60), self.purse(client, 'charm', 'turns'))

    # The chats ------------------------------------------------------------------------------------------------------

    def test_both_chats_at_each_step(self):
        ladder = [(0, 0), (1, 1), (3, 1), (4, 2), (7, 3), (10, 4), (13, 5), (16, 6), (19, 7), (40, 7)]
        chats = {
            0: ('A Chat With Seth', 'Seth', [('armor', 'Ask About Your Manliness', 'He says what he thinks', 'A'), ('sports', 'Discuss Sports', '', 'D')],
                "You make your way over to where Seth is sitting, ale in hand. Sitting down, and waiting for Seth to finish a song, you light your pipe.",
                ["You make me glad I'm not gay!", "I've seen some handsome men in my day, but I'm afraid you aren't one of them.",
                 "I've seen worse my friend, but only trailing a horse.", "You're of fairly average appearance my friend.",
                 "You certainly are something to look at, just don't get too big of a head about it, eh?", "You're quite a bit better than average!",
                 'Few women would be able to resist you!', 'I hate you, why, you are simply the most handsome man ever!']),
            1: ('Gossip With Violet', 'Violet', [('gossip', 'Gossip', '', 'G'), ('fat', 'Ask If Your Chain Mail Makes You Look Fat', 'She says what she thinks', 'A')],
                "You go over to Violet and help her with the drinks she is carrying.",
                ["Your outfit doesn't leave much to the imagination, but some things are best not thought about at all! Get some less revealing clothes as a public service!",
                 "I've seen some lovely ladies in my day, but I'm afraid you aren't one of them.", "I've seen worse my friend, but only trailing a horse.",
                 "You're of fairly average appearance my friend.", "You certainly are something to look at, just don't get too big of a head about it, eh?",
                 "You're quite a bit better than average!", 'Few women could count themselves to be in competition with you!',
                 'I hate you, why, you are simply the most beautiful woman ever!']),
        }
        for sex, (named, partner, questions, story, replies) in chats.items():
            client = self.patron(f'Chat{sex}', sex=sex)
            body = self.get(client, CHAT)
            self.assertEqual(named, title(body))
            self.assertEqual(('inn.php', 'The Inn'), way_out(body))
            self.assertEqual([(text, note, key, f'{CHAT}&act={act}', False) for act, text, note, key in questions],
                             [(c['text'], c['note'], c['key'], c['address'], c['form']) for c in group(body, 'rz-inn-choices')])
            self.assertIn(story, stories(body)[0])
            self.assertIsNone(answer(body))
            self.assertEqual(sorted([f'{CHAT}&act={act}' for act, _, _, _ in questions]), sorted(a for a in self.allowed(client) if a.startswith('runmodule.php?module=lovers')))
            before = self.everything(client)
            for act, text, _, _ in questions:
                if act in ('sports', 'gossip'):
                    after = self.get(client, f'{CHAT}&act={act}')
                    heading, told, gains, lost = answer(after)
                    self.assertEqual((text, [], False), (heading, gains, lost))
                    self.assertIn('dwarf tossing competition' if act == 'sports' else 'She offers you a pickle.', told)
                    self.assertEqual([c['address'] for c in group(body, 'rz-inn-choices')], [c['address'] for c in group(after, 'rz-inn-choices')])
                    self.assertEqual([], stories(after))
                    continue
                for charm, reply in ladder:
                    with self.subTest(sex=sex, charm=charm):
                        self.put(client.acctid, charm=charm)
                        self.hold((-1, 1, 0))
                        after = self.get(client, f'{CHAT}&act={act}')
                        self.free()
                        heading, told, _, _ = answer(after)
                        self.assertEqual(text, heading)
                        self.assertIn(f'{partner} looks you up and down very seriously.', told)
                        self.assertIn(f'states, "{replies[reply]}"', told)
                        self.assertEqual(2, len(group(after, 'rz-inn-choices')))
            self.put(client.acctid, charm=int(before['account']['charm']))
            self.assertEqual({k: before['account'][k] for k in ('charm', 'turns', 'gold', 'gems', 'marriedto')},
                             {k: self.row(client)[k] for k in ('charm', 'turns', 'gold', 'gems', 'marriedto')})
            self.assertEqual(before['prefs'], self.everything(client)['prefs'])
            self.allow(client.acctid, CHAT)
            self.assertIn(client.request(CHAT, {'x': '1'})[0], (403, 405))

    # A host's own ---------------------------------------------------------------------------------------------------

    def whole(self, login):
        """Each of the pages, a whole page with its buttons."""
        client = self.patron(login)
        self.assertEqual(6, len(offers(self.offer_page(client))))
        self.assertEqual(3, len(group(self.bribed(client), 'rz-inn-choices')))
        self.assertIn('Refresh the List', words(content(self.get(client, UPSTAIRS))))
        self.assertIn('rz-colors', self.get(client, COLORS))
        self.assertEqual(2, len(group(self.specialty_page(client), 'rz-inn-choices')))
        self.assertEqual(7, len(group(self.court(client), 'rz-inn-choices')))
        self.assertEqual(2, len(group(self.get(client, CHAT), 'rz-inn-choices')))
        _, after = self.attempt(client, self.court(client), 1)
        self.assertEqual('Wink', answer(after)[0])

    def test_a_template_from_before_the_parts_these_pages_use(self):
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            self.whole('CedrikOlder')

    def test_the_safe_frame(self):
        with self.template('<!--!header--><html><!--!footer--></html>'):
            self.assertIn('rz-safe-frame', self.get(self.patron('SafeBribe'), BRIBE))
            self.whole('SafeCedrik')
        self.assertIn('refused', self.error_log.read_text())
        self.error_log.write_text('')

    def test_a_hosts_own_names_with_colors_html_and_a_quote(self):
        names = dict(innname='The `^<b>Boar\'s "Own"</b>`0 Inn', barkeep='`tCed"<i>rik 100%', barmaid="`%Vi'o<s>let %s", bard='`^Se"th<em>')
        for name, value in names.items():
            self.setting(name, value)
        keeper, woman, man = 'Ced"<i>rik 100%', "Vi'o<s>let %s", 'Se"th<em>'
        for sex, login, partner, bard in [(0, 'HostMan', woman, man), (1, 'HostWoman', man, woman)]:
            client = self.patron(login, sex=sex)
            pages = {'bribe': self.offer_page(client), 'worked': self.bribed(client), 'upstairs': self.get(client, UPSTAIRS), 'colors': self.get(client, COLORS),
                     'specialty': self.specialty_page(client), 'court': self.court(client), 'chat': self.get(client, CHAT)}
            _, pages['tried'] = self.attempt(client, self.court(client), 1)
            pages['second'] = self.court(client)
            # A press that comes too late: the name is the refusal's title and is on its way back.
            self.again(client, specialty='DA')
            request = self.form(self.court(client), FLIRT, action='flirt', flirt='1')
            self.pref(client, 'lovers', 'seenlover', 1)
            late = client.request(*request)
            pages['late'] = late[2]
            self.assertEqual((f'Return to {partner}', FLIRT), self.refusal(late, 409, f'You think you had better not push your luck with {partner} today.'))
            self.assertEqual(partner, title(pages['late']))
            if sex == 1:
                pages['gossip'] = self.get(client, CHAT + '&act=gossip')
            for where, body in pages.items():
                for raw in ('<i>rik', '<s>let', '<em>', '<b>Boar'):
                    self.assertNotIn(raw, body, (where, raw))
            self.assertEqual(('inn.php?op=bartender', keeper), way_out(pages['bribe']))
            self.assertIn(f'Pay {keeper} and he may tell you', lead(pages['bribe']))
            self.assertEqual(f'{keeper} Will Talk', title(pages['worked']))
            self.assertIn(f'{keeper} leans over the counter', answer(pages['worked'])[1])
            self.assertIn(f'{keeper} lays out a set of keys', stories(pages['upstairs'])[0])
            self.assertIn(f'announce to {keeper}.', stories(pages['specialty'])[0])
            self.assertEqual(partner, title(pages['court']))
            self.assertEqual((f'A Chat With {man}' if sex == 0 else f'Gossip With {woman}'), title(pages['chat']))
            self.assertEqual([f'You think you had better not push your luck with {partner} today.'], hints(pages['tried']))
            self.assertEqual([f'You think you had better not push your luck with {partner} today.'], stories(pages['second']))

    # Every line of 1.1.2 --------------------------------------------------------------------------------------------

    # A line 1.1.2 printed as one that now stands in two places: its "Got it?" ends the lesson, and the box's own heading
    # follows it in the same text.
    SPLIT = {'Got it?" You can practice below:': ['Got it?"', 'You can practice below:']}

    def historical(self):
        """Each line 1.1.2's bribe, list, colors, specialty, Violet, Seth and chats printed: (file, the line, its pattern)."""
        def source(path):
            return subprocess.run(['git', 'show', f'{HISTORICAL}:{path}'], cwd=ROOT, capture_output=True, text=True, check=True).stdout
        keeper = source('lib/inn/inn_bartender.php')
        keeper = keeper[keeper.index('}elseif ($act=="bribe"){'):]
        found = [('barkeep', keeper)] + [(name, source(f'modules/lovers/{name}.php')) for name in ('lovers_violet', 'lovers_seth', 'lovers_chat_seth', 'lovers_chat_violet')]
        patterns = []
        for name, text in found:
            for quote, line in re.findall(r'''(?:output|output_notl|translate_inline)\(\s*(["'])((?:\\.|(?!\1).)*)\1''', text, re.S):
                line = line.replace('\\"', '"').replace('\\$', '$').replace("\\'", "'")
                for piece in re.split(r'`n', line):
                    piece = re.sub(r'`[^`]', '', piece.replace('`%', '')).replace('%%', '\x02')
                    piece = piece.replace('&#0096;', '`').strip() if '&#0096;' in piece else piece
                    piece = re.sub(r'\s+', ' ', html.unescape(piece)).strip()
                    if len(piece) < 4 or piece.startswith('<') or re.fullmatch(r'[`1-7!@#$%^& ]+', piece):
                        continue
                    for part in self.SPLIT.get(piece, [piece]):
                        # As words() reads a page: no space before a mark of punctuation.
                        part = re.sub(r'\s+([.,;:?!)])', r'\1', part)
                        pattern = re.escape(part).replace('%s', '.+?').replace('\x02', '%')
                        patterns.append((name, part, pattern))
        return patterns

    def test_every_line_of_112_is_read_somewhere(self):
        seen = []

        def read(body):
            seen.append(words(content(body)))
            return body
        for sex, login in [(0, 'LinesMan'), (1, 'LinesWoman')]:
            client = self.patron(login, sex=sex)
            read(self.offer_page(client))
            self.put(client.acctid, gems=0, gold=0)
            read(self.get(client, f'{BRIBE}&type=gem&amt=2'))
            read(self.get(client, f'{BRIBE}&type=gold&amt=50'))
            self.put(client.acctid, gems=10, gold=1000)
            for kind, amount in [('gem', 1), ('gem', 2), ('gold', 50)]:
                self.hold((0, 100, 100))
                read(self.offer(client, self.offer_page(client), kind, amount)[1])
                self.free()
            read(self.bribed(client))
            read(self.get(client, UPSTAIRS))
            colors = read(self.get(client, COLORS))
            read(self.colors(client, colors, 'x'))
            body = read(self.specialty_page(client))
            read(self.page(client.request(*self.form(body, SPECIALTY, specialty='MP'))))
            self.put(client.acctid, specialty='DA')
            self.again(client, charm=0)
            read(self.court(client))
            for choice, (asks, _, _) in RULES.items():
                for won in (True, False):
                    charm = asks if won else 0
                    self.again(client, charm=charm)
                    body = self.court(client)
                    if choice < 7 and not won:
                        self.hold((0, asks, 'under'))
                    read(self.attempt(client, body, choice)[1])
                    self.free()
            read(self.court(client))
            for reason in (None, 1, 2, 3, 4):
                self.again(client, charm=3, marriedto=MARRIED)
                body = read(self.court(client))
                self.hold((1, 4, [1]) if reason is None else (1, 4, 1), *([] if reason is None else [(1, 4, reason)]))
                read(self.attempt(client, body, None)[1])
                self.free()
            read(self.get(client, CHAT))
            for act in (('armor', 'sports') if sex == 0 else ('gossip', 'fat')):
                if act in ('armor', 'fat'):
                    for charm in (0, 1, 4, 7, 10, 13, 16, 19):
                        self.put(client.acctid, charm=charm)
                        self.hold((-1, 1, 0))
                        read(self.get(client, f'{CHAT}&act={act}'))
                        self.free()
                else:
                    read(self.get(client, f'{CHAT}&act={act}'))
        everything = ' '.join(seen)
        missing = [(name, piece) for name, piece, pattern in self.historical() if not re.search(pattern, everything)]
        self.assertEqual([], missing)


if __name__ == '__main__':
    unittest.main()
