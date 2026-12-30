"""The shops (maintenance task 58; docs/UI-DESIGN-SPEC.md, "The shops' card and row"): the weapon shop, Pegasus Armor, the
stables and the Mercenary Camp, played over HTTP as a player plays them.

- What you have, then what is for sale, a row each with its button, then the story, whole.
- A purchase from the row to the gold piece, and the page after it: what happened, then the shop as it is now.
- A price changed, gold spent, a thing withdrawn since the page was drawn: nothing is paid that the button did not say, and a
  refusal says why when the game has a reason. A form sent twice pays once; another player's and another row's pay nothing.
- The elves', the humans' and the dwarves' own words, and every line of 1.1.2's four pages, by name.
- A host's own older template and the safe frame.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A module of this file's stands for a
host's: it changes a shop's rows as modify-weapon, modify-armor and alter-companion may, and writes into stables-desc and
stables-nav. The stables' and the camp's own rows are put aside while this file runs, and put back.
"""
import html
import json
import re
import subprocess
import threading
import unittest
from pathlib import Path

import test_fight_page_http as fights
import test_village_page_http as village
from php_runtime import PHP_STRICT, php_output
from test_account_mail_http import text

ROOT = fights.ROOT
said, plain = fights.said, fights.plain
FIXTURE = 'resurrectionshopfixture'
TIER = 200
LONG = 'A Sword With A Name Of Exactly Fifty Characters ab'
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Shop Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_shop_does', '')), true);}
function NAME_dohook($hook,$args){
	global $session;
	if ($hook==='modify-weapon' || $hook==='modify-armor') {
		$name = $args['weaponname'] ?? $args['armorname'] ?? '';
		db_query("INSERT INTO settings (setting,value) VALUES (?,'1') ON DUPLICATE KEY UPDATE value=value+1", true, [substr('fixture:'.$hook, 0, 20)]);
		if (str_contains($name, 'Skipped')) $args['skip'] = true;
		if (str_contains($name, 'Withheld')) $args['unavailable'] = true;
		if (str_contains($name, 'Named Price')) $args['alternatetext'] = '`^Three`0 <favors>';
	}
	if ($hook==='alter-companion' && NAME_does('mighty')) { $args['attack'] += 100; $args['maxhitpoints'] += 1000; $args['hitpoints'] = $args['maxhitpoints']; }
	if ($hook==='alter-companion' && NAME_does('dearer')) $args['companioncostgold'] += 500;
	if ($hook==='companionsallowed' && NAME_does('two')) $args['maxallowed'] = 2;
	if ($hook==='stables-desc' && NAME_does('tells')) output('`2The fixture\'s line about the stables.`0`n');
	if ($hook==='stables-nav' && NAME_does('leads')) addnav('The Fixture\'s Yard','runmodule.php?module=NAME');
	if (($hook==='boughtmount' || $hook==='soldmount') && NAME_does('speaks')) output('`3The fixture saw that.`0`n');
	if ($hook==='everyheader' && NAME_does('named') && !empty($GLOBALS['playermount'])) $GLOBALS['playermount']['newname']='`5Buttercup`0';
	return $args;
}
"""
HOOKS = ['modify-weapon', 'modify-armor', 'alter-companion', 'companionsallowed', 'stables-desc', 'stables-nav', 'boughtmount', 'soldmount', 'everyheader']
SHOPS = {
    'weapon': dict(page='weapons.php', table='weapons', id='weaponid', name='weaponname', stat='damage', Stat='Damage', item='weapon', itemstat='weapondmg', value='weaponvalue', total='attack',
                   title="MightyE's Weaponry", verb='Buy', icon='weapon', pay='payweapon'),
    'armor': dict(page='armor.php', table='armor', id='armorid', name='armorname', stat='defense', Stat='Defense', item='armor', itemstat='armordef', value='armorvalue', total='defense',
                  title='Pegasus Armor', verb='Buy', icon='armor', pay='payarmor'),
}
STABLES, CAMP = "Merick's Stables", 'Mercenary Camp'
MERCHANTS = ('MightyE', 'Pegasus', 'Merick', 'Gadriel', 'Bertold', 'Dwalin')
# 1.1.2's four pages' lines and where each is read now; see test_every_line_of_112_is_read_somewhere.
HISTORICAL = 'historical-source-1.1.2'


def rows(body):
    """Each row for sale or to heal, in the page's order: its name, lines, description, what stands at its end."""
    found = []
    for classes, inner in re.findall(r'<li class="(rz-ware[^"]*)">(.*?)</li>', body, re.S):
        name, line, more, side = re.fullmatch(r'<div class="rz-ware-text"><b>(.*?)</b>(?:<p>(.*?)</p>)?(?:<p class="rz-ware-more">(.*?)</p>)?</div>(.*)', inner.strip(), re.S).groups()
        found.append({'classes': classes.split(), 'name': plain(name), 'line': plain(line or ''), 'more': plain(more or ''), 'name_html': name, **control(side)})
    return found


def control(side):
    """What stands at a row's end or beside the card: a form's button, a link, a quiet link, or words."""
    side = side.strip()
    form = re.fullmatch(r'<form method="POST" action="([^"]+)" class="rz-buy">(.*?)<button type="submit" class="([^"]+)" data-rz-once aria-label="([^"]*)">(.*?)</button></form>', side, re.S)
    if form:
        return {'kind': 'form', 'address': html.unescape(form[1]), 'class': form[3], 'label': html.unescape(form[4]), 'face': plain(form[5]),
                'fields': dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)">', form[2]))}
    link = re.fullmatch(r'<a class="([^"]+)" href="([^"]+)" aria-label="([^"]*)">(.*?)</a>', side, re.S)
    if link:
        return {'kind': 'quiet' if 'rz-short-link' in link[1] else 'link', 'address': html.unescape(link[2]), 'class': link[1], 'label': html.unescape(link[3]), 'face': plain(link[4])}
    words = re.fullmatch(r'<p class="(rz-short[^"]*)">(.*?)</p>', side, re.S)
    if words:
        return {'kind': 'words', 'class': words[1], 'face': plain(words[2]), 'address': None}
    raise AssertionError('unknown row end: ' + side[:300])


def card(body):
    """What the player has: (its name, its line, what stands beside it as HTML), or None."""
    found = re.search(r'<div class="rz-yours"><img class="rz-yours-icon" src="assets/icons/([a-z]+)\.svg[^"]*" alt="" width="40" height="40">'
                      r'<div class="rz-yours-text"><b>(.*?)</b>(?:<p>(.*?)</p>)?</div>(.*?)(?=<h2 class="rz-wares-head">|<p class="rz-(?:banknote|shop-said)">|<ul class="rz-wares">|<div class="rz-shop-story">|</main>)', body, re.S)
    if found is None:
        return None
    aside = found[4].strip()
    assert aside.endswith('</div>'), aside
    return {'icon': found[1], 'name': plain(found[2]), 'line': plain(found[3] or ''), 'aside': aside[:-len('</div>')].strip()}


def does(body):
    """The card's buttons beside the player's animal."""
    found = re.search(r'<div class="rz-yours-does">(.*?)</div>', body, re.S)
    if found is None:
        return []
    return [control(part) for part in re.findall(r'<form method="POST" action="[^"]+" class="rz-buy">.*?</form>|<a class="[^"]+" href="[^"]+" aria-label="[^"]*">.*?</a>', found[1], re.S)]


def heads(body):
    return [plain(found) for found in re.findall(r'<h2 class="rz-wares-head">(.*?)</h2>', body, re.S)]


def banknote(body):
    return [plain(found) for found in re.findall(r'<p class="rz-banknote">(.*?)</p>', body, re.S)]


def line_said(body):
    return [plain(found) for found in re.findall(r'<p class="rz-shop-said">(.*?)</p>', body, re.S)]


def story(body):
    found = re.search(r'<div class="rz-shop-story">(.*?)</div>\s*(?=</main>|</div>\s*</main>)', body, re.S)
    return '' if found is None else found[1]


def answer(body):
    """The answer at the top: (heading, lines, [(icon, number, words)], lost), or None."""
    boxes = re.findall(r'<section class="rz-answer( rz-answer-lost)?" role="status"><h2>([^<]*)</h2>(.*?)</section>', body, re.S)
    if not boxes:
        return None
    assert len(boxes) == 1, 'one answer'
    lost, heading, inside = boxes[0]
    words, _, numbers = inside.partition('<ul class="rz-gains">')
    gains = [tuple(html.unescape(part) for part in gain) for gain in re.findall(
        r'<img class="rz-gain-icon" src="assets/icons/([a-z]+)\.svg[^"]*" alt="" width="28" height="28"><span class="rz-gain-text"><b class="rz-gain-number">([^<]*)</b> '
        r'<span class="rz-gain-words">([^<]*)</span></span>', numbers)]
    return html.unescape(heading), [plain(line) for line in re.findall(r'<(?:p|div class="rz-answer-line")>(.*?)</(?:p|div)>', words, re.S)], gains, lost != ''


class ShopPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'show', 'older_template'):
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
        # The game's own animals and companions stand aside while this file runs.
        cls.mounts_on = [row['mountid'] for row in cls.query('SELECT mountid FROM mounts WHERE mountactive=1')]
        cls.companions_on = [row['companionid'] for row in cls.query('SELECT companionid FROM companions WHERE companionactive=1')]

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
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [FIXTURE])
        self.query('UPDATE mounts SET mountactive=0')
        self.query('UPDATE companions SET companionactive=0')
        self.items, self.animals, self.hands = [], [], []
        self.setting('fixture_shop_does', '')
        self.setting('allowfeed', 0)

    def tearDown(self):
        for kind, ident in self.items:
            self.query(f"DELETE FROM {SHOPS[kind]['table']} WHERE {SHOPS[kind]['id']}=?", [ident])
        for ident in self.animals:
            self.query('DELETE FROM mounts WHERE mountid=?', [ident])
        for ident in self.hands:
            self.query('DELETE FROM companions WHERE companionid=?', [ident])
        for ident in self.mounts_on:
            self.query('UPDATE mounts SET mountactive=1 WHERE mountid=?', [ident])
        for ident in self.companions_on:
            self.query('UPDATE companions SET companionactive=1 WHERE companionid=?', [ident])
        self.query("DELETE FROM settings WHERE setting LIKE 'fixture:%'")
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_shop_does', ' '.join(what))

    def shopper(self, login, **fields):
        """A player at the shops' own tier, which holds only what a test puts there."""
        values = dict(dragonkills=TIER, dragonpoints=self.serialized(['ff'] * TIER), gold=1000, goldinbank=0, gems=10, weapon='Old Sword', weapondmg=8, weaponvalue=400, attack=20,
                      armor='Old Shirt', armordef=8, armorvalue=400, defense=20, hashorse=0, fedmount=0)
        return self.player(login, **{**values, **fields})

    def item(self, kind, name, value, stat, level=TIER):
        shop = SHOPS[kind]
        self.query(f"INSERT INTO {shop['table']} ({shop['name']},value,{shop['stat']},level) VALUES (?,?,?,?)", [name, value, stat, level])
        ident = int(self.query(f"SELECT MAX({shop['id']}) AS id FROM {shop['table']}")[0]['id'])
        self.items.append((kind, ident))
        return ident

    def animal(self, name, gold=0, gems=2, fights=1, rounds=20, category='Horses', stored=None, dk=0, location='all', desc='A fine beast.'):
        if stored is None:
            stored = self.serialized({'name': name, 'rounds': rounds, 'atkmod': 1.1, 'schema': 'mounts'})
        self.query('INSERT INTO mounts (mountname,mountdesc,mountcategory,mountbuff,mountcostgems,mountcostgold,mountactive,mountforestfights,newday,recharge,partrecharge,mountfeedcost,mountlocation,mountdkcost) '
                   'VALUES (?,?,?,?,?,?,1,?,\'\',\'\',\'\',5,?,?)', [name, desc, category, stored, gems, gold, fights, location, dk])
        ident = int(self.query('SELECT MAX(mountid) AS id FROM mounts')[0]['id'])
        self.animals.append(ident)
        return ident

    def hand(self, name, gold=100, gems=0, category='Knight', attack=1, defense=1, hp=10, per=1, location='all', description='A rough sort.'):
        source = self.query('SELECT * FROM companions ORDER BY companionid LIMIT 1')[0]
        source.pop('companionid')
        source.update(name=name, category=category, description=description, attack=attack, attackperlevel=per, defense=defense, defenseperlevel=per, maxhitpoints=hp,
                      maxhitpointsperlevel=per, companioncostgold=gold, companioncostgems=gems, companionlocation=location, companionactive=1, companioncostdks=0, cannotbehealed=0)
        self.query('INSERT INTO companions (' + ','.join(f'`{k}`' for k in source) + ') VALUES (' + ','.join('?' * len(source)) + ')', list(source.values()))
        ident = int(self.query('SELECT MAX(companionid) AS id FROM companions')[0]['id'])
        self.hands.append(ident)
        return ident

    def companion(self, name, hitpoints, most):
        return {'name': name, 'hitpoints': hitpoints, 'maxhitpoints': most, 'attack': 5, 'defense': 5, 'abilities': {'fight': True, 'heal': 0, 'magic': 0, 'defend': False},
                'dyingtext': '', 'healmsg': '', 'healcompanionmsg': '', 'magicfailmsg': ''}

    def state(self, client, *fields):
        row = self.row(client)
        return {name: row[name] for name in fields or ('gold', 'gems', 'goldinbank', 'weapon', 'weapondmg', 'weaponvalue', 'attack', 'armor', 'armordef', 'armorvalue', 'defense',
                                                        'hashorse', 'fedmount', 'companions')}

    def logs(self, client):
        return [row['message'] for row in self.query('SELECT message FROM debuglog WHERE actor=? ORDER BY id', [client.acctid])]

    def kept(self, client):
        return self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid])

    def post(self, client, control_, status=200, title=None, **more):
        """A row's button pressed."""
        self.assertEqual('form', control_['kind'], control_)
        return self.page(client.request(control_['address'], {**control_['fields'], **more}), status, title)

    def row_of(self, body, name):
        found = [row for row in rows(body) if row['name'] == name]
        self.assertEqual(1, len(found), [row['name'] for row in rows(body)])
        return found[0]

    def whole_page(self, body):
        """Every row's parts are in the card, and the story after them."""
        main = body[body.index('<h1'):body.index('</main>')]
        self.assertNotIn('<table', main)
        return main

    def refused(self, client, answer_, title, label, address, words):
        """A refused press with a reason: the small page, 409, the game's words and one button."""
        status, _, body = answer_
        self.assertEqual(409, status, said(body)[:600])
        self.assertIn('<div class="rz-small">', body)
        self.assertEqual([title], [html.unescape(name) for name in re.findall(r'<h1[^>]*>([^<]*)</h1>', body)])
        ways = re.findall(r'<a [^>]*href="([^"]+)"[^>]*class="button rz-button-primary">([^<]*)</a>', body)
        self.assertEqual([label], [html.unescape(name) for _, name in ways], said(body))
        self.assertRegex(html.unescape(ways[0][0]), r'\A' + re.escape(address) + r'[?&]c=[0-9-]+\Z')
        self.assertNotIn('rz-ware', body)
        for part in words:
            self.assertIn(part, said(body))
        return body

    def expired(self, answer_, address='village.php'):
        """Today's refusal of an old form, where no reason is true."""
        status, _, body = answer_
        self.assertEqual(409, status)
        self.assertIn('That action has expired. Nothing was changed.', said(body))
        ways = re.findall(r'<a [^>]*href="([^"]+)"[^>]*class="button rz-button-primary">', body)
        self.assertEqual([address], [re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(way)) for way in ways])

    def foreign(self, client, mine, theirs):
        """Another player's form is refused for its session's token (403); this session's with their action token too."""
        self.assertEqual(403, client.request(mine['address'], theirs['fields'])[0])
        self.expired(client.request(mine['address'], {**mine['fields'], 'action_token': theirs['fields']['action_token']}))

    # The shops' card and rows ----------------------------------------------------------------------------------------

    def test_the_shops_card_and_rows(self):
        for kind, shop in SHOPS.items():
            with self.subTest(kind=kind):
                low = self.item(kind, 'Blunt Thing', 100, 4)
                same = self.item(kind, 'Same Thing', 500, 8)
                near = self.item(kind, 'Keen Thing', 2430 + 300, 9)
                far = self.item(kind, 'Rare Thing', 8850, 15)
                client = self.shopper(f'Looks{kind}', gold=4200, goldinbank=3741, **{shop['value']: 400})
                body = self.show(client, shop['page'], shop['title'])
                self.whole_page(body)
                self.assertEqual({'icon': shop['icon'], 'name': f"Your Old {'Sword' if kind == 'weapon' else 'Shirt'}",
                                  'line': f"{shop['Stat']} 8. Worth 300 gold in trade.",
                                  'aside': '<div class="rz-spend"><b>4,500 gold</b><p>to spend, trade-in included</p></div>'}, card(body))
                self.assertEqual(['Better Than Yours'], heads(body))
                found = rows(body)
                self.assertEqual(['Keen Thing', 'Rare Thing', 'Blunt Thing', 'Same Thing'], [row['name'] for row in found])
                keen, rare, blunt, equal = found
                self.assertEqual((f"{shop['Stat']} 9 +1", 'form', 'Buy 2,430 gold', 'button', f"Buy Keen Thing, 2,430 gold"),
                                 (keen['line'], keen['kind'], keen['face'], keen['class'], keen['label']))
                self.assertEqual({'csrf_token', 'action_token'}, set(keen['fields']))
                self.assertEqual((f"{shop['Stat']} 15 +7", 'words', '8,550 gold 4,350 short', ['rz-ware', 'rz-ware-far']), (rare['line'], rare['kind'], rare['face'], rare['classes']))
                # Worth less than yours: gold back; equal: what you pay.
                self.assertEqual((f"{shop['Stat']} 4 \u22124", 'form', 'Buy 200 gold back'), (blunt['line'], blunt['kind'], blunt['face']))
                self.assertEqual((f"{shop['Stat']} 8", 'form', 'Buy 200 gold'), (equal['line'], equal['kind'], equal['face']))
                self.assertIn('<details class="rz-weaker"><summary>2 more that are no better than yours</summary>', body)
                self.assertNotIn('<details class="rz-weaker" open', body)
                self.assertEqual(['You have 3,741 gold in the bank.'], banknote(body))
                # The order: card, rows, the bank, the fold, then the story.
                main = body[body.index('<h1'):]
                self.assertLess(main.index('rz-yours'), main.index('rz-wares-head'))
                self.assertLess(main.index('Rare Thing'), main.index('gold in the bank'))
                self.assertLess(main.index('gold in the bank'), main.index('rz-weaker'))
                self.assertLess(main.index('rz-weaker'), main.index('rz-shop-story'))
                self.assertNotRegex(story(body), r"class='col")
                self.assertNotIn('rz-shop-link', body)
                self.assertNotIn('id="rz-nav"', body)

    def test_nothing_better_everything_better_and_a_fists_and_t_shirt(self):
        for kind, shop in SHOPS.items():
            with self.subTest(kind=kind):
                self.item(kind, 'Only Thing', 100, 4)
                self.item(kind, 'Other Thing', 200, 5)
                top = self.shopper(f'Best{kind}', **{shop['itemstat']: 100})
                body = self.show(top, shop['page'], shop['title'])
                self.assertEqual(['Better Than Yours'], heads(body))
                self.assertEqual(['Nothing here is better than yours.'], line_said(body))
                self.assertIn('<summary>2 more that are no better than yours</summary>', body)
                self.assertEqual(['Only Thing', 'Other Thing'], [row['name'] for row in rows(body)])
                new = self.shopper(f'New{kind}', gold=4200, **{shop['item']: 'Fists' if kind == 'weapon' else 'T-Shirt', shop['itemstat']: 0, shop['value']: 0})
                body = self.show(new, shop['page'], shop['title'])
                self.assertEqual({'icon': shop['icon'], 'name': 'Your Fists' if kind == 'weapon' else 'Your T-Shirt', 'line': f"{shop['Stat']} 0.",
                                  'aside': '<div class="rz-spend"><b>4,200 gold</b><p>to spend</p></div>'}, card(body))
                self.assertNotIn('rz-weaker', body)
                self.assertNotIn('rz-banknote', body)
                self.assertEqual(['Only Thing', 'Other Thing'], [row['name'] for row in rows(body)])
                # Nothing to spend and nothing in the bank: every row is out of reach, and no note says there is money.
                poor = self.shopper(f'Poor{kind}', gold=0, **{shop['itemstat']: 0, shop['value']: 0})
                body = self.show(poor, shop['page'], shop['title'])
                self.assertEqual(['words', 'words'], [row['kind'] for row in rows(body)])
                self.assertEqual(['100 gold 100 short', '200 gold 200 short'], [row['face'] for row in rows(body)])
                self.assertEqual([], banknote(body))

    def test_names_with_html_colors_quotes_and_fifty_characters(self):
        self.assertEqual(50, len(LONG))
        names = ['<b>Bold</b> Blade', '`$Red`2 Rod', "O'Reilly \"Quoted\" \\ Edge", LONG]
        for kind, shop in SHOPS.items():
            with self.subTest(kind=kind):
                ids = [self.item(kind, name, 300 + number, 9 + number) for number, name in enumerate(names)]
                client = self.shopper(f'Named{kind}', gold=5000, **{shop['item']: "`#Old`0 <i>'Own'"})
                body = self.show(client, shop['page'], shop['title'])
                main = body[body.index('<h1'):body.index('</main>')]
                self.assertNotIn('<b>Bold</b>', main)
                self.assertNotIn("<i>'Own'", main)
                self.assertEqual("Your Old <i>'Own'", card(body)['name'])
                found = rows(body)
                self.assertEqual(['<b>Bold</b> Blade', 'Red Rod', "O'Reilly \"Quoted\" \\ Edge", LONG], [row['name'] for row in found])
                self.assertIn("class='colLtRed'>Red</span>", found[1]['name_html'])
                for row, name in zip(found, ['<b>Bold</b> Blade', 'Red Rod', "O'Reilly \"Quoted\" \\ Edge", LONG]):
                    self.assertRegex(row['label'], r'\ABuy ' + re.escape(name) + r'(, |\Z)')
                # Each is bought by its own button, and the headline is plain.
                name = "O'Reilly \"Quoted\" \\ Edge"
                body = self.post(client, found[2], title=shop['title'])
                self.assertEqual(f'Your New {name}', answer(body)[0])
                self.assertEqual(name, self.row(client)[shop['item']])

    def test_skip_unavailable_and_alternate_text(self):
        for kind, shop in SHOPS.items():
            with self.subTest(kind=kind):
                for name, value in (('Skipped Thing', 100), ('Withheld Thing', 110), ('Withheld Dear Thing', 9000), ('Named Price Thing', 120), ('Named Price Dear Thing', 9100), ('Plain Thing', 130)):
                    self.item(kind, name, value, 9)
                client = self.shopper(f'Hooked{kind}', gold=1000, **{shop['value']: 0})
                self.query("DELETE FROM settings WHERE setting LIKE 'fixture:%'")
                body = self.show(client, shop['page'], shop['title'])
                found = {row['name']: row for row in rows(body)}
                self.assertNotIn('Skipped Thing', found)
                self.assertEqual(('words', '110 gold', ['rz-ware', 'rz-ware-far']), (found['Withheld Thing']['kind'], found['Withheld Thing']['face'], found['Withheld Thing']['classes']))
                self.assertEqual(('words', '9,000 gold 8,000 short'), (found['Withheld Dear Thing']['kind'], found['Withheld Dear Thing']['face']))
                self.assertEqual(('form', 'Buy Three <favors>'), (found['Named Price Thing']['kind'], found['Named Price Thing']['face']))
                self.assertEqual(('words', 'Three <favors> 8,100 short'), (found['Named Price Dear Thing']['kind'], found['Named Price Dear Thing']['face']))
                self.assertEqual('form', found['Plain Thing']['kind'])
                self.assertNotIn('<favors>', body)
                # The hook runs once for each row of the tier.
                hook = self.query('SELECT value FROM settings WHERE setting=?', [('fixture:modify-' + kind)[:20]])
                self.assertEqual('6', hook[0]['value'])

    def test_a_purchase_from_the_row_and_the_next(self):
        for kind, shop in SHOPS.items():
            with self.subTest(kind=kind):
                first = self.item(kind, 'First Buy', 500, 9)
                second = self.item(kind, 'Second Buy', 700, 10)
                third = self.item(kind, 'Third Buy', 5000, 11)
                client = self.shopper(f'Buys{kind}', gold=1000, goldinbank=20, **{shop['value']: 400, shop['total']: 20, shop['itemstat']: 8})
                page = self.show(client, shop['page'], shop['title'])
                button = self.row_of(page, 'First Buy')
                self.assertEqual('Buy 200 gold', button['face'])
                body = self.post(client, button, title=shop['title'])
                after = self.row(client)
                self.assertEqual(('800', 'First Buy', '9', '500', '21'), (after['gold'], after[shop['item']], after[shop['itemstat']], after[shop['value']], after[shop['total']]))
                self.assertEqual([f'spent 200 gold on the First Buy {kind}'], self.logs(client))
                heading, lines_, gains, lost = answer(body)
                self.assertEqual(('Your New First Buy', [(shop['icon'], '9', f"{kind if kind == 'armor' else 'damage'}, 1 more".replace('armor', 'defense'))], False), (heading, gains, lost))
                self.assertIn('takes', lines_[0])
                self.assertIn('Old Sword' if kind == 'weapon' else 'Old Shirt', lines_[0])
                self.assertIn('First Buy', ' '.join(lines_))
                self.assertIn(' rz-main-answer"', re.search(r'<main class="[^"]*"', body)[0])
                # The page as it is now: what you have, what is for sale, what you have left, and no story told again.
                self.assertEqual((f'Your First Buy', f"{shop['Stat']} 9. Worth 375 gold in trade."), (card(body)['name'], card(body)['line']))
                self.assertIn('<b>1,175 gold</b>', card(body)['aside'])
                self.assertEqual('', story(body))
                self.assertNotIn('rz-shop-story', body)
                self.assertEqual(['Second Buy', 'Third Buy', 'First Buy'], [row['name'] for row in rows(body)])
                self.assertEqual(['You have 20 gold in the bank.'], banknote(body))
                # A second purchase from that page.
                body = self.post(client, self.row_of(body, 'Second Buy'), title=shop['title'])
                after = self.row(client)
                self.assertEqual(('475', 'Second Buy', '10', '700', '22'), (after['gold'], after[shop['item']], after[shop['itemstat']], after[shop['value']], after[shop['total']]))
                self.assertEqual([f'spent 200 gold on the First Buy {kind}', f'spent 325 gold on the Second Buy {kind}'], self.logs(client))
                self.assertEqual('Your New Second Buy', answer(body)[0])

    def test_a_price_changed_since_the_page(self):
        for kind, shop in SHOPS.items():
            with self.subTest(kind=kind):
                ident = self.item(kind, 'Moving Thing', 500, 9)
                client = self.shopper(f'Price{kind}', gold=300, **{shop['value']: 400})
                for change in (600, 400):
                    with self.subTest(change=change):
                        page = self.show(client, shop['page'], shop['title'])
                        button = self.row_of(page, 'Moving Thing')
                        self.assertEqual('Buy 200 gold', button['face'])
                        self.query(f"UPDATE {shop['table']} SET value=? WHERE {shop['id']}=?", [change, ident])
                        before = self.state(client)
                        # Still in reach: nothing is paid that the button did not say, and no reason of the game's is true.
                        self.expired(client.request(button['address'], button['fields']))
                        self.assertEqual(before, self.state(client))
                        self.assertEqual([], self.logs(client))
                        self.query(f"UPDATE {shop['table']} SET value=500 WHERE {shop['id']}=?", [ident])
                # Raised out of reach: 1.1.2's story of the theft, alone, and the way to the street.
                page = self.show(client, shop['page'], shop['title'])
                button = self.row_of(page, 'Moving Thing')
                self.query(f"UPDATE {shop['table']} SET value=900 WHERE {shop['id']}=?", [ident])
                before = self.state(client)
                body = self.refused(client, client.request(button['address'], button['fields']), shop['title'], 'Return to Degolburg', 'village.php',
                                    ['Secure in your theft', 'You wake up some time later', 'Moving Thing'])
                self.assertNotIn('rz-yours', body)
                self.assertEqual(before, self.state(client))
                self.assertEqual([], self.logs(client))
                # Lowered, but the gold spent since: out of reach at the new price too, and the story again.
                self.query(f"UPDATE {shop['table']} SET value=500 WHERE {shop['id']}=?", [ident])
                page = self.show(client, shop['page'], shop['title'])
                button = self.row_of(page, 'Moving Thing')
                self.query(f"UPDATE {shop['table']} SET value=450 WHERE {shop['id']}=?", [ident])
                self.put(client.acctid, gold=10)
                self.refused(client, client.request(button['address'], button['fields']), shop['title'], 'Return to Degolburg', 'village.php', ['Secure in your theft'])
                self.assertEqual([], self.logs(client))
                self.put(client.acctid, gold=300)
                # The gold spent since: the same story.
                self.query(f"UPDATE {shop['table']} SET value=500 WHERE {shop['id']}=?", [ident])
                page = self.show(client, shop['page'], shop['title'])
                button = self.row_of(page, 'Moving Thing')
                self.put(client.acctid, gold=10)
                before = self.state(client)
                self.refused(client, client.request(button['address'], button['fields']), shop['title'], 'Return to Degolburg', 'village.php', ['Secure in your theft'])
                self.assertEqual(before, self.state(client))
                # Gold spent but still enough: nothing is true of it, and the refusal is today's.
                self.put(client.acctid, gold=300)
                page = self.show(client, shop['page'], shop['title'])
                button = self.row_of(page, 'Moving Thing')
                self.put(client.acctid, gold=299)
                self.expired(client.request(button['address'], button['fields']))
                self.assertEqual([], self.logs(client))

    def test_a_thing_withdrawn_since_the_page(self):
        for kind, shop in SHOPS.items():
            with self.subTest(kind=kind):
                self.item(kind, 'Stays', 100, 4)
                for how in ('level', 'delete'):
                    ident = self.item(kind, f'Gone {how}', 500, 9)
                    client = self.shopper(f'Gone{kind}{how}', gold=1000)
                    page = self.show(client, shop['page'], shop['title'])
                    button = self.row_of(page, f'Gone {how}')
                    if how == 'level':
                        self.query(f"UPDATE {shop['table']} SET level={TIER + 1} WHERE {shop['id']}=?", [ident])
                    else:
                        self.query(f"DELETE FROM {shop['table']} WHERE {shop['id']}=?", [ident])
                    before = self.state(client)
                    body = self.post(client, button, title=shop['title'])
                    heading, lines_, gains, lost = answer(body)
                    self.assertEqual(('Nothing Bought', [], True), (heading, gains, lost))
                    self.assertIn('one too many bonks', lines_[0])
                    self.assertEqual('Try again?', lines_[-1])
                    self.assertNotRegex(body, r'<a [^>]*>Try again\?</a>')
                    self.assertIsNotNone(card(body))
                    self.assertEqual('', story(body))
                    self.assertEqual(before, self.state(client))
                    self.assertEqual([], self.logs(client))
                    # The same form again gets that page again, and nothing is charged.
                    self.assertEqual(409, client.request(button['address'], button['fields'])[0])
                    self.assertEqual(before, self.state(client))

    def presses(self, client, button, other_client, other_button, title, fields=None):
        """The four wrong ways to press: two at once, again after a reload, another player's form and another row's."""
        answers = []
        threads = [threading.Thread(target=lambda: answers.append(client.request(button['address'], button['fields']))) for _ in range(2)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(60)
        self.assertEqual([200, 409], sorted(status for status, _, _ in answers))
        first, second = sorted(answers, key=lambda found: found[0])
        self.assertEqual(answer(first[2])[0], answer(second[2])[0])
        return first[2]

    def test_two_presses_a_reload_another_form(self):
        for kind, shop in SHOPS.items():
            with self.subTest(kind=kind):
                self.item(kind, 'One Thing', 500, 9)
                self.item(kind, 'Two Thing', 600, 10)
                client = self.shopper(f'Twice{kind}', gold=2000)
                other = self.shopper(f'Other{kind}', gold=2000)
                page = self.show(client, shop['page'], shop['title'])
                button = self.row_of(page, 'One Thing')
                body = self.presses(client, button, None, None, shop['title'])
                self.assertEqual(1, len(self.logs(client)))
                self.assertEqual('1800', self.row(client)['gold'])
                # After a reload of the answered page: the same page, nothing paid again.
                again = client.request(button['address'], button['fields'])
                self.assertEqual(409, again[0])
                self.assertEqual(answer(body)[0], answer(again[2])[0])
                self.assertEqual(1, len(self.logs(client)))
                # Another player's form, and one row's form at another row's address.
                page = self.show(client, shop['page'], shop['title'])
                theirs = self.row_of(self.show(other, shop['page'], shop['title']), 'Two Thing')
                mine = self.row_of(page, 'Two Thing')
                before = self.state(client)
                self.foreign(client, mine, theirs)
                self.assertEqual(before, self.state(client))
                page = self.show(client, shop['page'], shop['title'])
                one, two = self.row_of(page, 'One Thing'), self.row_of(page, 'Two Thing')
                self.expired(client.request(two['address'], one['fields']))
                self.assertEqual(before, self.state(client))
                self.assertEqual(1, len(self.logs(client)))

    # The stables ----------------------------------------------------------------------------------------------------

    def test_the_stables_with_and_without_an_animal(self):
        pony = self.animal('Fixture Pony', gold=0, gems=6, fights=1, rounds=20, desc='A small beast.')
        gelding = self.animal('Fixture Gelding', gold=0, gems=10, fights=2, rounds=40, desc='Fiercely `2loyal`0.')
        stallion = self.animal('Fixture Stallion', gold=0, gems=16, fights=3, rounds=60, desc='Huge <and> powerful!')
        client = self.shopper('NoAnimal', gems=10, gold=0, goldinbank=1000)
        body = self.show(client, 'stables.php', STABLES)
        self.whole_page(body)
        self.assertIsNone(card(body))
        self.assertEqual(['Horses'], heads(body))
        found = rows(body)
        self.assertEqual(['Fixture Pony', 'Fixture Gelding', 'Fixture Stallion'], [row['name'] for row in found])
        self.assertEqual(('1 more forest fight a day. Fights beside you for 20 rounds.', 'A small beast.', 'form', 'Buy 6 gems', 'Buy Fixture Pony, 6 gems', ['rz-ware', 'rz-ware-tall']),
                         (found[0]['line'], found[0]['more'], found[0]['kind'], found[0]['face'], found[0]['label'], found[0]['classes']))
        self.assertEqual(f'stables.php?op=confirmbuy&id={pony}', found[0]['address'])
        self.assertEqual(('2 more forest fights a day. Fights beside you for 40 rounds.', 'Fiercely loyal.'), (found[1]['line'], found[1]['more']))
        # Out of reach: a quiet link to the same address that asks, with nothing asked and nothing taken.
        self.assertEqual(('quiet', f'stables.php?op=buymount&id={stallion}', '16 gems 6 short', ['rz-ware', 'rz-ware-tall', 'rz-ware-far']),
                         (found[2]['kind'], found[2]['address'], found[2]['face'], found[2]['classes']))
        self.assertNotIn('Huge <and>', body)
        self.assertEqual([], banknote(body))
        self.assertNotIn('Merick offers you', said(body))
        self.assertNotIn('id="rz-nav"', body)
        before = self.state(client)
        look = self.page(client.request(found[2]['address']), 200, STABLES)
        heading, lines_, gains, lost = answer(look)
        self.assertEqual(('Not Enough for the Fixture Stallion', True), (heading, lost))
        self.assertIn("Cannae ye see that Fixture Stallion costs 0 gold an' 16 gems?", lines_[0])
        self.assertEqual(before, self.state(client))
        self.assertEqual([], self.logs(client))
        self.assertEqual('', story(look))
        self.assertEqual(3, len(rows(look)))

        # With one of your own: the card, what each does, Trade Up or Trade by what yours cost.
        self.put(client.acctid, hashorse=gelding, gems=3, gold=0, bufflist='a:0:{}')
        body = self.show(client, 'stables.php', STABLES)
        self.assertEqual({'icon': 'mount', 'name': 'Your Fixture Gelding', 'line': '2 more forest fights a day. Fights beside you for 40 rounds.'},
                         {k: v for k, v in card(body).items() if k != 'aside'})
        [sell] = does(body)
        self.assertEqual(('link', 'stables.php?op=sellmount', 'Sell 7 gems', 'Sell Your Fixture Gelding, 7 gems'), (sell['kind'], sell['address'], sell['face'], sell['label']))
        found = {row['name']: row for row in rows(body)}
        self.assertEqual(('link', 'Trade 1 gem back', f'stables.php?op=buymount&id={pony}'), (found['Fixture Pony']['kind'], found['Fixture Pony']['face'], found['Fixture Pony']['address']))
        self.assertEqual(('link', 'Trade 3 gems'), (found['Fixture Gelding']['kind'], found['Fixture Gelding']['face']))
        self.assertEqual(('quiet', '9 gems 6 short'), (found['Fixture Stallion']['kind'], found['Fixture Stallion']['face']))
        self.put(client.acctid, gems=20)
        body = self.show(client, 'stables.php', STABLES)
        found = {row['name']: row for row in rows(body)}
        self.assertEqual(('link', 'Trade Up 9 gems'), (found['Fixture Stallion']['kind'], found['Fixture Stallion']['face']))
        self.assertIn("Prices have your Fixture Gelding's 7 gems taken off.", [note for note in banknote(body)])
        self.assertIn('Merick offers you 0 gold and 7 gems for your Fixture Gelding.', line_said(body))
        main = body[body.index('<h1'):]
        self.assertLess(main.index('Fixture Stallion'), main.index('Prices have'))
        self.assertLess(main.index('Prices have'), main.index('Merick offers'))
        self.assertLess(main.index('Merick offers'), main.index('rz-shop-story'))
        self.assertNotIn('id="rz-nav"', body)

    def test_what_an_animal_does(self):
        cases = [('Fewer', -2, 5, '2 fewer forest fights a day. Fights beside you for 5 rounds.'), ('None', 0, -1, 'No extra forest fights. Fights beside you all day.'),
                 ('One', -1, 1, '1 fewer forest fight a day. Fights beside you for 1 round.'), ('Broken', 2, 'not serialized', '2 more forest fights a day.')]
        ids = {}
        for name, fights_, rounds, _ in cases:
            ids[name] = self.animal('Animal ' + name, gems=0, gold=1234, fights=fights_, rounds=rounds if isinstance(rounds, int) else 1,
                                    stored=rounds if isinstance(rounds, str) else None)
        client = self.shopper('ReadsAnimals', gold=5000)
        body = self.show(client, 'stables.php', STABLES)
        for name, _, _, line in cases:
            row = self.row_of(body, 'Animal ' + name)
            self.assertEqual((line, 'Buy 1,234 gold'), (row['line'], row['face']), name)
        # One whose stored buff cannot be read is still the player's, and the page stands.
        self.put(client.acctid, hashorse=ids['Broken'], bufflist='a:0:{}')
        body = self.show(client, 'stables.php', STABLES)
        self.assertEqual(('Your Animal Broken', '2 more forest fights a day.'), (card(body)['name'], card(body)['line']))

    def test_a_named_animal(self):
        """A name a module gave the player's animal stands for "Your Pony" on the card, the buttons and the question."""
        ident = self.animal('Fixture Pony', gems=6)
        client = self.shopper('NamedMount', hashorse=ident, gems=10)
        self.does('named')
        body = self.show(client, 'stables.php', STABLES)
        self.assertEqual('Buttercup', card(body)['name'])
        self.assertEqual('Sell Buttercup, 4 gems', does(body)[0]['label'])
        self.assertIn("Prices have Buttercup's 4 gems taken off.", banknote(body))
        ask = self.page(client.request(does(body)[0]['address']), 200, STABLES)
        self.assertIn('<h2 id="rz-shop-ask-title">Sell Buttercup?</h2>', ask)
        self.assertRegex(ask, r'<a class="button" href="stables\.php">Keep Buttercup</a>')

    def test_an_animal_with_a_number_above_255(self):
        """Maintenance task 89: accounts.hashorse holds what mounts.mountid does; until then it was a tinyint, and buying such an animal failed."""
        client = self.shopper('RiderLate', gold=1000, gems=20, goldinbank=0, bufflist='a:0:{}')
        for number, name in ((256, 'Fixture Mare'), (70000, 'Fixture Colt')):
            ident = self.animal(name, gold=100, gems=2)
            self.query('UPDATE mounts SET mountid=? WHERE mountid=?', [number, ident])
            self.animals.append(number)
            self.put(client.acctid, hashorse=0)
            body = self.post(client, self.row_of(self.show(client, 'stables.php', STABLES), name), title=STABLES)
            self.assertEqual(str(number), self.row(client)['hashorse'])
            self.assertIn(name, answer(body)[0])
            self.assertIn(name, said(self.show(client, 'stables.php', STABLES)))
            # Gone again before the next one, whose number the table gives.
            self.query('DELETE FROM mounts WHERE mountid=?', [number])
        self.query('ALTER TABLE mounts AUTO_INCREMENT=1')

    def test_a_first_animal_from_its_row_a_trade_and_a_sale(self):
        self.does('speaks')
        pony = self.animal('Fixture Pony', gold=100, gems=6, fights=1, rounds=20)
        gelding = self.animal('Fixture Gelding', gold=200, gems=10, fights=2, rounds=40)
        client = self.shopper('Rider', gold=1000, gems=20, goldinbank=0, bufflist='a:0:{}')
        page = self.show(client, 'stables.php', STABLES)
        body = self.post(client, self.row_of(page, 'Fixture Pony'), title=STABLES)
        self.assertEqual(('900', '14', str(pony)), (self.row(client)['gold'], self.row(client)['gems'], self.row(client)['hashorse']))
        self.assertEqual(['spent 100 gold and spent 6 gems trading  for a new mount, a Fixture Pony'], self.logs(client))
        heading, lines_, gains, lost = answer(body)
        self.assertEqual(('Your New Fixture Pony', [('turns', '1', 'forest fights a day'), ('mount', '20', 'rounds beside you')], False), (heading, gains, lost))
        self.assertIn('The fixture saw that.', lines_[0])
        self.assertIn('Merick leads out a fine Fixture Pony for you!', lines_[1])
        self.assertTrue(any(word in lines_[2] for word in ('foyne', 'fer quality', 'serve ye well', 'finest', 'foyner')), lines_)
        self.assertEqual('Your Fixture Pony', card(body)['name'])
        self.assertIn('Merick offers you 67 gold and 4 gems for your Fixture Pony.', line_said(body))
        self.assertNotIn('rz-shop-story', body)
        # A trade up: it asks first, on a page without a picture, whose way out is the stables.
        link = self.row_of(body, 'Fixture Gelding')
        ask = self.page(client.request(link['address']), 200, STABLES)
        self.assertNotIn('rz-scene', ask)
        self.assertIn('<h2 id="rz-shop-ask-title">Trade Your Fixture Pony for the Fixture Gelding?</h2>', ask)
        self.assertEqual(['You pay 133 gold, 6 gems.', '1 more forest fight a day than now.', 'Merick whistles. "Yer mount shure is a foyne one, lad. Are ye sure ye wish t\' part wae it?" He waits for your answer.'],
                         [p for p in [plain(found) for found in re.findall(r'<p>(.*?)</p>', ask.split('rz-ask rz-shop-ask')[1], re.S)] if p][:3])
        self.assertRegex(ask, r'<a class="button" href="stables\.php">Keep Your Fixture Pony</a>')
        self.assertRegex(ask, r'href="stables\.php\?c=[0-9-]+"[^>]*>.*?The Stables')
        self.assertNotIn('village.php', ask)
        self.assertNotIn('rz-shop-story', ask)
        self.assertEqual(('900', '14', str(pony)), (self.row(client)['gold'], self.row(client)['gems'], self.row(client)['hashorse']))
        [trade] = [control(found) for found in re.findall(r'<form method="POST" action="[^"]+" class="rz-buy">.*?</form>', ask, re.S)]
        self.assertEqual(('Trade', 'button', f'stables.php?op=confirmbuy&id={gelding}'), (trade['face'], trade['class'], trade['address']))
        body = self.post(client, trade, title=STABLES)
        self.assertEqual(('767', '8', str(gelding)), (self.row(client)['gold'], self.row(client)['gems'], self.row(client)['hashorse']))
        self.assertEqual('spent 133 gold and spent 6 gems trading a Fixture Pony for a new mount, a Fixture Gelding', self.logs(client)[-1])
        heading, lines_, gains, _ = answer(body)
        self.assertEqual(('Your New Fixture Gelding', [('turns', '2', 'forest fights a day, 1 more'), ('mount', '40', 'rounds beside you')]), (heading, gains))
        self.assertIn('You hand over the reins to your Fixture Pony', ' '.join(lines_))
        # A sale asks first too.
        ask = self.page(client.request(does(body)[0]['address']), 200, STABLES)
        self.assertIn('<h2 id="rz-shop-ask-title">Sell Your Fixture Gelding?</h2>', ask)
        self.assertIn('<p>You get 133 gold, 7 gems.</p>', ask)
        self.assertIn('<p>You lose the 2 forest fights your Fixture Gelding adds each day.</p>', ask)
        [sell] = [control(found) for found in re.findall(r'<form method="POST" action="[^"]+" class="rz-buy">.*?</form>', ask, re.S)]
        self.assertEqual(('Sell It', 'button rz-button-danger', 'stables.php?op=confirmsell'), (sell['face'], sell['class'], sell['address']))
        body = self.post(client, sell, title=STABLES)
        self.assertEqual(('900', '15', '0'), (self.row(client)['gold'], self.row(client)['gems'], self.row(client)['hashorse']))
        self.assertEqual('gained 133 gold and 7 gems selling their mount, a Fixture Gelding', self.logs(client)[-1])
        heading, lines_, gains, _ = answer(body)
        self.assertEqual(('You Sold Your Fixture Gelding', [('gold', '+133', 'gold'), ('gems', '+7', 'gems')]), (heading, gains))
        self.assertIn('The fixture saw that.', lines_[0])
        self.assertIn('lone tear', ' '.join(lines_))
        self.assertIsNone(card(body))
        self.assertIsNone(self.read(self.row(client)['bufflist']) or None)
        # No animal: the question's address shows the stables.
        body = self.page(client.request(self.allowed_stables(client, 'stables.php?op=sellmount')), 200, STABLES)
        self.assertIsNone(card(body))
        self.assertNotIn('rz-shop-ask', body)
        self.assertIn('rz-shop-story', body)

    def test_the_page_after_a_sale_has_the_prices_of_no_animal(self):
        """The sold animal's worth came off every price under the answer, so the first press from that page was refused
        (task 58's fault)."""
        pony = self.animal('Fixture Pony', gems=6)
        gelding = self.animal('Fixture Gelding', gold=200, gems=10, fights=2)
        client = self.shopper('SellsBuys', gold=1000, gems=9, hashorse=pony, bufflist='a:0:{}')
        page = self.show(client, 'stables.php', STABLES)
        self.assertEqual(('Trade', 'Trade Up'), (self.row_of(page, 'Fixture Pony')['face'].split()[0], ' '.join(self.row_of(page, 'Fixture Gelding')['face'].split()[:2])))
        ask = self.page(client.request(does(page)[0]['address']), 200, STABLES)
        [sell] = [control(found) for found in re.findall(r'<form method="POST" action="[^"]+" class="rz-buy">.*?</form>', ask, re.S)]
        body = self.post(client, sell, title=STABLES)
        self.assertEqual(('1000', '13', '0'), (self.row(client)['gold'], self.row(client)['gems'], self.row(client)['hashorse']))
        self.assertEqual('You Sold Your Fixture Pony', answer(body)[0])
        self.assertIsNone(card(body))
        self.assertNotIn('taken off', body)
        self.assertEqual(('form', 'Buy 6 gems'), (self.row_of(body, 'Fixture Pony')['kind'], self.row_of(body, 'Fixture Pony')['face']))
        self.assertEqual('Buy 200 gold, 10 gems', self.row_of(body, 'Fixture Gelding')['face'])
        # The first press from that page buys, at the full price.
        body = self.post(client, self.row_of(body, 'Fixture Gelding'), title=STABLES)
        self.assertEqual(('800', '3', str(gelding)), (self.row(client)['gold'], self.row(client)['gems'], self.row(client)['hashorse']))
        self.assertEqual('spent 200 gold and spent 10 gems trading  for a new mount, a Fixture Gelding', self.logs(client)[-1])
        self.assertEqual('Your New Fixture Gelding', answer(body)[0])
        # And under that answer the new animal's worth, 133 gold and 7 gems, is what comes off.
        self.assertEqual('Trade 133 gold, 1 gem back', self.row_of(body, 'Fixture Pony')['face'])

    def test_a_trade_down_and_for_the_same_one(self):
        self.animal('Fixture Pony', gold=100, gems=6, fights=1)
        gelding = self.animal('Fixture Gelding', gold=200, gems=10, fights=2)
        client = self.shopper('Downs', hashorse=gelding, gold=1000, gems=10, bufflist='a:0:{}')
        body = self.show(client, 'stables.php', STABLES)
        link = self.row_of(body, 'Fixture Pony')
        # The Gelding is worth 133 gold and 7 gems: the Pony gives 33 gold and 1 gem back.
        self.assertEqual('Trade 33 gold, 1 gem back', link['face'])
        ask = self.page(client.request(link['address']), 200, STABLES)
        self.assertIn('<p>You get 33 gold, 1 gem back.</p>', ask)
        self.assertIn('<p>1 fewer forest fight a day than now.</p>', ask)
        [trade] = [control(found) for found in re.findall(r'<form method="POST" action="[^"]+" class="rz-buy">.*?</form>', ask, re.S)]
        body = self.post(client, trade, title=STABLES)
        self.assertEqual(('1033', '11'), (self.row(client)['gold'], self.row(client)['gems']))
        self.assertEqual('gained 33 gold and gained 1 gems trading a Fixture Gelding for a new mount, a Fixture Pony', self.logs(client)[-1])
        self.assertEqual([('turns', '1', 'forest fights a day, 1 less'), ('mount', '20', 'rounds beside you')], answer(body)[2])
        # The same one again, from that page: it costs what yours did, less two thirds of it.
        link = self.row_of(body, 'Fixture Pony')
        self.assertEqual('Trade 33 gold, 2 gems', link['face'])
        ask = self.page(client.request(link['address']), 200, STABLES)
        self.assertIn('<p>You pay 33 gold, 2 gems.</p>', ask)
        self.assertIn('<p>Your forest fights a day stay the same.</p>', ask)
        [trade] = [control(found) for found in re.findall(r'<form method="POST" action="[^"]+" class="rz-buy">.*?</form>', ask, re.S)]
        body = self.post(client, trade, title=STABLES)
        self.assertEqual(('1000', '9'), (self.row(client)['gold'], self.row(client)['gems']))
        self.assertEqual([('turns', '1', 'forest fights a day, no change'), ('mount', '20', 'rounds beside you')], answer(body)[2])

    def allowed_stables(self, client, address):
        self.allow(client.acctid, address)
        return address

    def test_the_gone_pages_show_the_stables(self):
        pony = self.animal('Fixture Pony', gems=2)
        asleep = self.animal('Fixture Sleeper', gems=1)
        self.query('UPDATE mounts SET mountactive=0 WHERE mountid=?', [asleep])
        client = self.shopper('OldAddresses', gems=10)
        for address in (f'stables.php?op=examine&id={pony}', f'stables.php?op=buymount&id={pony}', 'stables.php?op=feed', 'stables.php?op=confirmbuy&id=' + str(pony),
                        'stables.php?op=confirmsell', 'stables.php?op=sellmount'):
            with self.subTest(address=address):
                self.setting('allowfeed', 1)
                before = self.state(client)
                body = self.page(client.request(self.allowed_stables(client, address)), 200, STABLES)
                self.assertEqual(['Fixture Pony'], [row['name'] for row in rows(body)])
                self.assertIn('rz-shop-story', body)
                self.assertNotIn('rz-answer', body)
                self.assertNotIn('rz-shop-ask', body)
                self.assertNotIn('beestie', body)
                self.assertEqual(before, self.state(client))
        for address in (f'stables.php?op=examine&id={asleep}', f'stables.php?op=buymount&id={asleep}', 'stables.php?op=examine&id=99999999'):
            with self.subTest(address=address):
                body = self.page(client.request(self.allowed_stables(client, address)), 200, STABLES)
                self.assertEqual(['"Ach, thar dinnae be any such beestie here!" shouts the dwarf!'], line_said(body))
                self.assertEqual(['Fixture Pony'], [row['name'] for row in rows(body)])
                self.assertIn('rz-shop-story', body)
        # Feeding off: Merick's answer, at its old address.
        self.setting('allowfeed', 0)
        body = self.page(client.request(self.allowed_stables(client, 'stables.php?op=feed')), 200, STABLES)
        self.assertEqual(('No Feed Here', True), (answer(body)[0], answer(body)[3]))
        self.assertIn('cannae feed yer critter', answer(body)[1][0])

    def test_feeding(self):
        self.setting('allowfeed', 1)
        pony = self.animal('Fixture Pony', gems=2, rounds=20)
        fed = lambda rounds: self.serialized({'mount': {'name': 'Pony', 'rounds': rounds, 'atkmod': 1.1, 'schema': 'mounts'}})
        client = self.shopper('Feeds', hashorse=pony, gold=1000, level=8, bufflist=fed(20))
        body = self.show(client, 'stables.php', STABLES)
        sell, feed = does(body)
        self.assertEqual(('form', 'Feed 40 gold', 'Feed Your Fixture Pony, 40 gold', 'stables.php?op=feed'), (feed['kind'], feed['face'], feed['label'], feed['address']))
        self.assertEqual(['stables.php?op=sellmount'], [sell['address']])
        body = self.post(client, feed, title=STABLES)
        self.assertEqual(('Not Hungry', False), (answer(body)[0], answer(body)[3]))
        self.assertIn("isn't hungry", answer(body)[1][0])
        self.assertEqual('1000', self.row(client)['gold'])
        for name, rounds, price, words, outcome in (('half', 15, 20, '50% discount', 'halfhungry'), ('whole', 3, 40, 'eats all the food greedily', 'hungry')):
            with self.subTest(outcome=outcome):
                self.put(client.acctid, bufflist=fed(rounds), fedmount=0, gold=1000)
                page = self.show(client, 'stables.php', STABLES)
                body = self.post(client, does(page)[1], title=STABLES)
                self.assertEqual(str(1000 - price), self.row(client)['gold'])
                self.assertEqual(f'spent {price} feeding their mount', self.logs(client)[-1])
                self.assertEqual('1', self.row(client)['fedmount'])
                heading, lines_, gains, _ = answer(body)
                self.assertEqual(('Your Fixture Pony Is Fed', [('mount', '20', 'rounds beside you')]), (heading, gains))
                self.assertIn(words, ' '.join(lines_))
                self.assertIn('full o\' foyne grub', ' '.join(lines_))
                # Fed: no Feed button, and the same form again pays nothing.
                self.assertEqual(['Sell 1 gem'], [found['face'] for found in does(body)])
        # Too little gold: the button is there, and Merick answers.
        self.put(client.acctid, bufflist=fed(3), fedmount=0, gold=10, goldinbank=900)
        page = self.show(client, 'stables.php', STABLES)
        self.assertEqual(['You have 900 gold in the bank.'], banknote(page)[-1:])
        body = self.post(client, does(page)[1], title=STABLES)
        self.assertEqual(('Not Enough Gold', True), (answer(body)[0], answer(body)[3]))
        self.assertIn("don't have enough gold", answer(body)[1][0])
        self.assertEqual(('10', '0'), (self.row(client)['gold'], self.row(client)['fedmount']))
        # Each reason a refused feeding has: fed since, the gold spent since.
        for change, words in ((dict(fedmount=1), "full o' foyne grub"), (dict(gold=5), "don't have enough gold")):
            with self.subTest(change=change):
                self.put(client.acctid, bufflist=fed(3), fedmount=0, gold=1000)
                feed = does(self.show(client, 'stables.php', STABLES))[1]
                self.put(client.acctid, **change)
                before = self.state(client)
                self.refused(client, client.request(feed['address'], feed['fields']), STABLES, 'Return to the stables', 'stables.php', [words])
                self.assertEqual(before, self.state(client))
        # The day's price changed since the page: today's refusal.
        self.put(client.acctid, bufflist=fed(3), fedmount=0, gold=1000)
        feed = does(self.show(client, 'stables.php', STABLES))[1]
        self.query('UPDATE mounts SET mountfeedcost=6 WHERE mountid=?', [pony])
        self.expired(client.request(feed['address'], feed['fields']))
        self.assertEqual('1000', self.row(client)['gold'])
        self.setting('allowfeed', 0)
        self.assertEqual(['Sell 1 gem'], [found['face'] for found in does(self.show(client, 'stables.php', STABLES))])

    def test_a_stables_price_changed_withdrawn_or_spent_since(self):
        pony = self.animal('Fixture Pony', gold=500, gems=2)
        client = self.shopper('Waits', gold=800, gems=10)
        page = self.show(client, 'stables.php', STABLES)
        buy = self.row_of(page, 'Fixture Pony')
        for column, value in (('mountcostgold', 600), ('mountcostgold', 400), ('mountcostgems', 3)):
            with self.subTest(changed=(column, value)):
                page = self.show(client, 'stables.php', STABLES)
                buy = self.row_of(page, 'Fixture Pony')
                self.query(f'UPDATE mounts SET {column}=? WHERE mountid=?', [value, pony])
                before = self.state(client)
                self.expired(client.request(buy['address'], buy['fields']))
                self.assertEqual(before, self.state(client))
                self.assertEqual([], self.logs(client))
                self.query('UPDATE mounts SET mountcostgold=500, mountcostgems=2 WHERE mountid=?', [pony])
        for how, change in (('raised', lambda: self.query('UPDATE mounts SET mountcostgold=900 WHERE mountid=?', [pony])), ('spent', lambda: self.put(client.acctid, gold=100))):
            with self.subTest(how=how):
                self.query('UPDATE mounts SET mountcostgold=500, mountcostgems=2 WHERE mountid=?', [pony])
                self.put(client.acctid, gold=800)
                buy = self.row_of(self.show(client, 'stables.php', STABLES), 'Fixture Pony')
                change()
                before = self.state(client)
                price = 900 if how == 'raised' else 500
                self.refused(client, client.request(buy['address'], buy['fields']), STABLES, 'Return to the stables', 'stables.php',
                             ["Cannae ye see that Fixture Pony costs " + str(price) + " gold an' 2 gems?"])
                self.assertEqual(before, self.state(client))
        self.query('UPDATE mounts SET mountcostgold=500 WHERE mountid=?', [pony])
        self.put(client.acctid, gold=800)
        for how, sql in (('withdrawn', 'UPDATE mounts SET mountactive=0 WHERE mountid=?'), ('deleted', 'DELETE FROM mounts WHERE mountid=?')):
            with self.subTest(how=how):
                ident = self.animal(f'Fixture {how}', gold=500, gems=2)
                buy = self.row_of(self.show(client, 'stables.php', STABLES), f'Fixture {how}')
                self.query(sql, [ident])
                before = self.state(client)
                body = self.post(client, buy, title=STABLES)
                self.assertEqual(('Nothing Bought', True), (answer(body)[0], answer(body)[3]))
                self.assertIn('dinnae be any such beestie', answer(body)[1][0])
                self.assertEqual(before, self.state(client))
                self.assertEqual([], self.logs(client))

    def test_a_sale_whose_worth_changed(self):
        pony = self.animal('Fixture Pony', gold=300, gems=3)
        client = self.shopper('SellsLate', hashorse=pony, gold=0, gems=0)
        link = does(self.show(client, 'stables.php', STABLES))[0]
        ask = self.page(client.request(link['address']), 200, STABLES)
        [sell] = [control(found) for found in re.findall(r'<form method="POST" action="[^"]+" class="rz-buy">.*?</form>', ask, re.S)]
        self.query('UPDATE mounts SET mountcostgold=900 WHERE mountid=?', [pony])
        before = self.state(client)
        self.expired(client.request(sell['address'], sell['fields']))
        self.assertEqual(before, self.state(client))

    def test_two_presses_a_reload_another_form_at_the_stables(self):
        pony = self.animal('Fixture Pony', gems=2)
        other_animal = self.animal('Fixture Mule', gems=3)
        client = self.shopper('TwiceRider', gems=20)
        other = self.shopper('OtherRider', gems=20)
        page = self.show(client, 'stables.php', STABLES)
        button = self.row_of(page, 'Fixture Pony')
        body = self.presses(client, button, None, None, STABLES)
        self.assertEqual(('18', str(pony)), (self.row(client)['gems'], self.row(client)['hashorse']))
        self.assertEqual(1, len(self.logs(client)))
        again = client.request(button['address'], button['fields'])
        self.assertEqual((409, answer(body)[0]), (again[0], answer(again[2])[0]))
        self.assertEqual(1, len(self.logs(client)))
        self.put(client.acctid, hashorse=0, bufflist='a:0:{}')
        mine = self.row_of(self.show(client, 'stables.php', STABLES), 'Fixture Mule')
        theirs = self.row_of(self.show(other, 'stables.php', STABLES), 'Fixture Mule')
        before = self.state(client)
        self.foreign(client, mine, theirs)
        page = self.show(client, 'stables.php', STABLES)
        one, two = self.row_of(page, 'Fixture Pony'), self.row_of(page, 'Fixture Mule')
        self.expired(client.request(two['address'], one['fields']))
        self.assertEqual(before, self.state(client))

    # The camp -------------------------------------------------------------------------------------------------------

    def test_the_camp_with_none_one_and_several(self):
        client = self.shopper('Camps', gold=1000, gems=5, level=8, goldinbank=40)
        body = self.show(client, 'mercenarycamp.php', CAMP)
        self.assertEqual(['Hire a Mercenary'], heads(body))
        self.assertIn('No mercenaries off to join you.', said(body))
        self.assertEqual([], rows(body))
        one = self.hand('Fixture Knight', gold=573, gems=4, attack=5, defense=3, hp=100, per=2, description='A <rough> `2warrior`0.')
        body = self.show(client, 'mercenarycamp.php', CAMP)
        self.assertIn('One mercenary offers to join you:', said(body))
        [row] = rows(body)
        self.assertEqual(('Fixture Knight', 'Knight. 21 attack, 19 defense, 116 hit points.', 'A <rough> warrior.', 'form', 'Hire 573 gold, 4 gems', 'Hire Fixture Knight, 573 gold, 4 gems'),
                         (row['name'], row['line'], row['more'], row['kind'], row['face'], row['label']))
        self.assertEqual(f'mercenarycamp.php?op=buy&id={one}', row['address'])
        self.assertNotIn('<rough>', body)
        self.hand('Fixture Healer', gold=2000, gems=3)
        self.hand('Fixture Gemmed', gold=100, gems=9)
        self.hand('Fixture Volunteer', gold=0, gems=0, category='')
        body = self.show(client, 'mercenarycamp.php', CAMP)
        self.assertIn('Several mercenaries offer to join you:', said(body))
        found = {row['name']: row for row in rows(body)}
        self.assertEqual(('words', '2,000 gold, 3 gems 1,000 gold short'), (found['Fixture Healer']['kind'], found['Fixture Healer']['face']))
        self.assertEqual(('words', '100 gold, 9 gems 4 gems short'), (found['Fixture Gemmed']['kind'], found['Fixture Gemmed']['face']))
        # One that is free: a button with no price.
        self.assertEqual(('form', 'Hire', 'Hire Fixture Volunteer'), (found['Fixture Volunteer']['kind'], found['Fixture Volunteer']['face'], found['Fixture Volunteer']['label']))
        self.assertEqual('9 attack, 9 defense, 18 hit points.', found['Fixture Volunteer']['line'])
        self.assertEqual(['You have 40 gold in the bank.'], banknote(body))
        self.assertNotIn('id="rz-nav"', body)
        main = body[body.index('<h1'):]
        self.assertLess(main.index('Fixture Volunteer'), main.index('gold in the bank'))
        self.assertLess(main.index('gold in the bank'), main.index('rz-shop-story'))

    def test_a_hire_from_its_row_and_already_with_you(self):
        knight = self.hand('Fixture Knight', gold=500, gems=2, attack=5, defense=5, hp=40, per=2)
        self.hand('Fixture Healer', gold=100, gems=0)
        self.hand('Fixture Third', gold=10, gems=0)
        self.does('two')
        client = self.shopper('Hires', gold=1000, gems=5, level=10, companions='a:0:{}')
        page = self.show(client, 'mercenarycamp.php', CAMP)
        button = self.row_of(page, 'Fixture Knight')
        self.assertEqual('Knight. 25 attack, 25 defense, 60 hit points.', button['line'])
        body = self.post(client, button, title=CAMP)
        hired = self.read(self.row(client)['companions'])['Fixture Knight']
        self.assertEqual((25, 25, 60, 60, knight), (hired['attack'], hired['defense'], hired['maxhitpoints'], hired['hitpoints'], hired['companionid']))
        self.assertEqual(('500', '3'), (self.row(client)['gold'], self.row(client)['gems']))
        self.assertEqual(['has spent 500 gold and 2 gems on hiring a mercenary (Fixture Knight).'], self.logs(client))
        heading, lines_, gains, lost = answer(body)
        self.assertEqual(('Fixture Knight Joins You', [('attack', '25', 'attack'), ('defense', '25', 'defense'), ('hitpoints', '60', 'hit points')], False), (heading, gains, lost))
        self.assertEqual('You hand over 500 gold and 2 gems.', lines_[0])
        self.assertEqual(2, len(lines_))
        self.assertEqual(('words', 'Already with you'), (self.row_of(body, 'Fixture Knight')['kind'], self.row_of(body, 'Fixture Knight')['face']))
        self.assertEqual('', story(body))
        # A second hire from that page.
        body = self.post(client, self.row_of(body, 'Fixture Healer'), title=CAMP)
        self.assertEqual(('400', '3'), (self.row(client)['gold'], self.row(client)['gems']))
        self.assertEqual('has spent 100 gold and 0 gems on hiring a mercenary (Fixture Healer).', self.logs(client)[-1])
        self.assertEqual('Fixture Healer Joins You', answer(body)[0])
        self.assertEqual(['Fixture Knight', 'Fixture Healer'], list(self.read(self.row(client)['companions'])))
        # A third: the player leads too many, and both lines say so.
        body = self.post(client, self.row_of(body, 'Fixture Third'), title=CAMP)
        self.assertEqual(('No One Will Follow You', ['It seems no one is willing to follow you.', 'You simply lead too many companions at the moment.'], [], True), answer(body))
        self.assertEqual(('400', '3'), (self.row(client)['gold'], self.row(client)['gems']))
        self.assertEqual(2, len(self.logs(client)))
        # The first button again, after another press: its address is no longer one the page allows, and nothing is charged.
        self.assertEqual(302, client.request(button['address'], button['fields'])[0])
        self.assertEqual(2, len(self.logs(client)))

    def test_a_module_changes_the_numbers_on_the_row_and_in_the_hire(self):
        self.does('mighty dearer')
        self.hand('Fixture Knight', gold=100, attack=1, defense=1, hp=10, per=1)
        client = self.shopper('Mighty', gold=1000, level=10, companions='a:0:{}')
        page = self.show(client, 'mercenarycamp.php', CAMP)
        button = self.row_of(page, 'Fixture Knight')
        self.assertEqual(('Knight. 111 attack, 11 defense, 1,020 hit points.', 'Hire 600 gold'), (button['line'], button['face']))
        body = self.post(client, button, title=CAMP)
        hired = self.read(self.row(client)['companions'])['Fixture Knight']
        self.assertEqual((111, 11, 1020), (hired['attack'], hired['defense'], hired['maxhitpoints']))
        self.assertEqual('400', self.row(client)['gold'])
        self.assertIn(('attack', '111', 'attack'), answer(body)[2])

    def test_a_hire_price_gold_or_offer_changed_since(self):
        knight = self.hand('Fixture Knight', gold=500, gems=2)
        client = self.shopper('LateHire', gold=1000, gems=5, companions='a:0:{}')
        # In reach and out of it: the game has no line for a mercenary repriced, so the refusal is today's.
        for column, value in (('companioncostgold', 600), ('companioncostgold', 400), ('companioncostgems', 3), ('companioncostgold', 5000)):
            with self.subTest(changed=(column, value)):
                button = self.row_of(self.show(client, 'mercenarycamp.php', CAMP), 'Fixture Knight')
                self.query(f'UPDATE companions SET {column}=? WHERE companionid=?', [value, knight])
                before = self.state(client)
                self.expired(client.request(button['address'], button['fields']))
                self.assertEqual(before, self.state(client))
                self.query('UPDATE companions SET companioncostgold=500, companioncostgems=2 WHERE companionid=?', [knight])
        button = self.row_of(self.show(client, 'mercenarycamp.php', CAMP), 'Fixture Knight')
        self.put(client.acctid, gold=10)
        before = self.state(client)
        self.expired(client.request(button['address'], button['fields']))
        self.assertEqual(before, self.state(client))
        self.put(client.acctid, gold=1000)
        # Led too many since: the game's two lines.
        button = self.row_of(self.show(client, 'mercenarycamp.php', CAMP), 'Fixture Knight')
        self.put(client.acctid, companions=self.serialized({'Old Friend': self.companion('Old Friend', 10, 10)}))
        before = self.state(client)
        self.refused(client, client.request(button['address'], button['fields']), CAMP, 'Return to the camp', 'mercenarycamp.php',
                     ['It seems no one is willing to follow you.', 'You simply lead too many companions at the moment.'])
        self.assertEqual(before, self.state(client))
        # Withdrawn since: with nobody else offered, the camp's own line; with someone, today's refusal.
        self.put(client.acctid, companions='a:0:{}')
        button = self.row_of(self.show(client, 'mercenarycamp.php', CAMP), 'Fixture Knight')
        self.query('UPDATE companions SET companionactive=0 WHERE companionid=?', [knight])
        before = self.state(client)
        self.refused(client, client.request(button['address'], button['fields']), CAMP, 'Return to the camp', 'mercenarycamp.php', ['No mercenaries off to join you.'])
        self.assertEqual(before, self.state(client))
        other = self.hand('Fixture Healer', gold=100)
        self.query('UPDATE companions SET companionactive=1 WHERE companionid=?', [knight])
        button = self.row_of(self.show(client, 'mercenarycamp.php', CAMP), 'Fixture Knight')
        self.query('UPDATE companions SET companionactive=0 WHERE companionid=?', [knight])
        status, _, body = client.request(button['address'], button['fields'])
        self.assertEqual(409, status)
        self.assertIn('Your situation changed. Return to the camp and try again.', said(body))
        self.assertEqual(before, self.state(client))

    def test_the_wounded(self):
        client = self.shopper('Wounded', gold=200, level=8, goldinbank=7, companions='a:0:{}')
        body = self.show(client, 'mercenarycamp.php', CAMP)
        self.assertNotIn('Heal a Companion', said(body))
        pal = self.companion('Pal', 42, 60)
        self.put(client.acctid, companions=self.serialized({'Pal': pal, 'Fine': self.companion('Fine', 10, 10)}))
        body = self.show(client, 'mercenarycamp.php', CAMP)
        self.assertEqual(['Heal a Companion', 'Hire a Mercenary'], heads(body))
        [row] = [found for found in rows(body) if found['name'] == 'Pal']
        cost = round(__import__('math').log(9) * (18 + 10) * 1.33)
        self.assertEqual(('42 of 60 hit points', 'form', f'Heal {cost} gold', f'Heal Pal, {cost} gold', 'mercenarycamp.php?op=heal&name=Pal'),
                         (row['line'], row['kind'], row['face'], row['label'], row['address']))
        main = said(body)
        self.assertLess(main.index('A surgeon takes a careful look'), main.index('Pal'))
        self.assertNotIn('empty purse', main)
        self.assertLess(main.index('Heal a Companion'), main.index('Hire a Mercenary'))
        body = self.post(client, row, title=CAMP)
        self.assertEqual(60, self.read(self.row(client)['companions'])['Pal']['hitpoints'])
        self.assertEqual(str(200 - cost), self.row(client)['gold'])
        self.assertEqual(f'spent {cost} gold on healing a companion ({cost})', self.logs(client)[-1])
        heading, lines_, gains, lost = answer(body)
        self.assertEqual(('Pal Is Healed', [('hitpoints', '+18', 'hit points, 60 of 60')], False), (heading, gains, lost))
        self.assertIn('bandages them with learned skill', ' '.join(lines_))
        self.assertIn('Pal', lines_[0])
        self.assertNotIn('Heal a Companion', said(body))
        self.assertEqual('', story(body))
        # Three, one dearer than the purse: the dear one says how short, and the three lines stand under the rows.
        three = {name: self.companion(name, hp, 500) for name, hp in (('Ann', 490), ('Ben', 480), ('Cat', 1))}
        self.put(client.acctid, gold=200, companions=self.serialized(three))
        body = self.show(client, 'mercenarycamp.php', CAMP)
        found = {row['name']: row for row in rows(body) if row['name'] in three}
        self.assertEqual(['Ann', 'Ben', 'Cat'], [row for row in found])
        self.assertEqual(['form', 'form', 'words'], [found[name]['kind'] for name in three])
        cat = round(__import__('math').log(9) * (499 + 10) * 1.33)
        self.assertEqual(f'{cat:,} gold {cat - 200:,} short', found['Cat']['face'])
        words = said(body)
        self.assertLess(words.index('Cat'), words.index('The surgeon shakes his head'))
        self.assertIn('No healing for someone who cannot pay.', words)
        self.assertEqual(['You have 7 gold in the bank.'], banknote(body))
        # Gold spent since: the surgeon's lines; healed elsewhere since: today's refusal.
        button = found['Ann']
        self.put(client.acctid, gold=1)
        self.refused(client, client.request(button['address'], button['fields']), CAMP, 'Return to the camp', 'mercenarycamp.php', ['No healing for someone who cannot pay.'])
        self.put(client.acctid, gold=200)
        button = {row['name']: row for row in rows(self.show(client, 'mercenarycamp.php', CAMP))}['Ann']
        self.put(client.acctid, companions=self.serialized({'Ann': self.companion('Ann', 500, 500)}))
        # Healed since: the companion is there and nothing is to heal, so no reason is true, and the refusal is today's.
        status, _, body = client.request(button['address'], button['fields'])
        self.assertEqual(409, status)
        self.assertIn('Your situation changed. Return to the camp and try again.', said(body))
        self.assertEqual('200', self.row(client)['gold'])

    def test_two_presses_a_reload_another_form_at_the_camp(self):
        self.hand('Fixture Knight', gold=100)
        self.hand('Fixture Healer', gold=50)
        self.hand('Fixture Scout', gold=60)
        self.does('two')
        client = self.shopper('TwiceCamp', gold=1000, companions='a:0:{}')
        other = self.shopper('OtherCamp', gold=1000, companions='a:0:{}')
        page = self.show(client, 'mercenarycamp.php', CAMP)
        button = self.row_of(page, 'Fixture Knight')
        body = self.presses(client, button, None, None, CAMP)
        self.assertEqual('900', self.row(client)['gold'])
        self.assertEqual(1, len(self.logs(client)))
        again = client.request(button['address'], button['fields'])
        self.assertEqual((409, answer(body)[0]), (again[0], answer(again[2])[0]))
        self.assertEqual(1, len(self.logs(client)))
        mine = self.row_of(self.show(client, 'mercenarycamp.php', CAMP), 'Fixture Healer')
        theirs = self.row_of(self.show(other, 'mercenarycamp.php', CAMP), 'Fixture Healer')
        before = self.state(client)
        self.foreign(client, mine, theirs)
        self.assertEqual(before, self.state(client))
        # One row's form at another row's address.
        page = self.show(client, 'mercenarycamp.php', CAMP)
        healer, scout = self.row_of(page, 'Fixture Healer'), self.row_of(page, 'Fixture Scout')
        self.expired(client.request(scout['address'], healer['fields']))
        self.assertEqual(before, self.state(client))
        self.assertEqual(1, len(self.logs(client)))

    def test_two_presses_of_a_heal(self):
        client = self.shopper('TwiceHeal', gold=1000, companions=self.serialized({'Pal': self.companion('Pal', 1, 60), 'Pip': self.companion('Pip', 2, 60)}))
        page = self.show(client, 'mercenarycamp.php', CAMP)
        button = {row['name']: row for row in rows(page)}['Pal']
        body = self.presses(client, button, None, None, CAMP)
        self.assertEqual(1, len(self.logs(client)))
        again = client.request(button['address'], button['fields'])
        self.assertEqual((409, answer(body)[0]), (again[0], answer(again[2])[0]))
        self.assertEqual(1, len(self.logs(client)))
        # The other's form is its own, and Pal's does not heal Pip.
        page = self.show(client, 'mercenarycamp.php', CAMP)
        pip = {row['name']: row for row in rows(page)}['Pip']
        status, _, _ = client.request(pip['address'], button['fields'])
        self.assertEqual(409, status)
        self.assertEqual(2, self.read(self.row(client)['companions'])['Pip']['hitpoints'])

    def test_the_old_camp_addresses(self):
        knight = self.hand('Fixture Knight', gold=100)
        client = self.shopper('OldCamp', gold=1000, companions=self.serialized({'Pal': self.companion('Pal', 1, 60)}))
        for address in (f'mercenarycamp.php?op=buy&id={knight}', 'mercenarycamp.php?op=heal&name=Pal', 'mercenarycamp.php?op=heal&name=Nobody', 'mercenarycamp.php?op=buy&id=99999999'):
            with self.subTest(address=address):
                before = self.state(client)
                body = self.page(client.request(self.allowed_stables(client, address)), 200, CAMP)
                self.assertEqual(['Heal a Companion', 'Hire a Mercenary'], heads(body))
                self.assertNotIn('rz-answer', body)
                self.assertIn('rz-shop-story', body)
                self.assertNotIn('Return to the camp', body)
                self.assertEqual(before, self.state(client))
        for address in ('mercenarycamp.php?op=buy&id=abc', 'mercenarycamp.php?op=bogus'):
            self.allow(client.acctid, address)
            self.assertEqual(400, client.request(address)[0])

    # The cities -----------------------------------------------------------------------------------------------------

    def module_words(self, module, hook, location, race, sex=0):
        """Every line a race module gives a shop's texts, as the module's own hook answers for this player."""
        code = (PHP_STRICT + "define('RESURRECTION_ENTRY', true);"
                "function translate_inline($t){return $t;} function getsetting($n,$d=''){return $d;} function get_module_setting($n){return " + json.dumps(location) + ";}"
                "function is_module_active($m){return true;} function blocknav($a,$b=false){}"
                "$session=['user'=>['location'=>" + json.dumps(location) + ",'race'=>" + json.dumps(race) + ",'sex'=>" + str(sex) + ",'weapon'=>'Old Sword','weaponvalue'=>400,'dragonkills'=>0]];"
                "require 'modules/" + module + ".php'; $got = " + module + "_dohook('" + hook + "', ['schemas'=>[]]); unset($got['schemas']);"
                " $out=[]; foreach(['desc','tradein'] as $key) foreach((array)($got[$key] ?? []) as $line) { if(is_array($line)) $line=vsprintf(str_replace('`%','`%%',$line[0]), array_slice($line,1));"
                " $out[]=trim(preg_replace('/`./s','',str_replace('`n',' ',$line))); } echo json_encode($out);")
        return json.loads(php_output(subprocess.run([self.php, '-r', code], cwd=ROOT, capture_output=True, text=True), 'The module\'s words'))

    def test_the_elves_the_humans_and_the_dwarves_words(self):
        self.hand('Fixture Beast', gold=100)
        ident = self.animal('Fixture Pony', gems=2)
        self.item('weapon', 'City Thing', 500, 9)
        for location, race, page, title, words, merchant, others in (
                ('Glorfindal', 'Elf', 'weapons.php', "Gadriel's Weapons", ['The Elven Ranger pads gracefully towards you', 'You warm to his pride in your shared Elven blood',
                                                                            "Gadriel looks at you and says", 'Tell me which instrument of battle you wish to own.'], 'Gadriel', ('MightyE',)),
                ('Glorfindal', 'Human', 'weapons.php', "Gadriel's Weapons", ['Gleaming eyes narrow as his assessment is concluded', "No other being can hope to posess",
                                                                              'Gadriel takes your', 'gold is all I can give you for this.'], 'Gadriel', ('MightyE',)),
                ('Romar', 'Human', 'stables.php', "Bertold's Bestiary", ['Just outside the outskirts of the village', 'Many people from all across the land mingle', 'how can I help you today, my lad?'],
                 'Bertold', ()),
                ('Qexelcrag', 'Dwarf', 'mercenarycamp.php', 'A Bestiarium', ['You are making your way to the Bestiarium deep in the bowels', 'A piercing whistle cuts through the air.',
                                                                             'Greetings, Dwalin!', 'What do you have available this day?'], 'Dwalin', ())):
            with self.subTest(location=location, race=race, page=page):
                client = self.shopper('City' + location + race, location=location, race=race, gold=1000, gems=10, companions=self.serialized({'Pal': self.companion('Pal', 1, 60)}))
                body = self.show(client, page, title)
                told = said(body)
                for line in words:
                    self.assertIn(line, told)
                # Every line of the module's, whole, in its order.
                module, hook = {'weapons.php': ('raceelf', 'weaponstext'), 'stables.php': ('racehuman', 'stabletext'), 'mercenarycamp.php': ('racedwarf', 'mercenarycamptext')}[page]
                lines_ = self.module_words(module, hook, location, race)
                self.assertGreater(len(lines_), 2)
                read, at = ' '.join(plain(body[body.index('<h1'):body.index('</main>')]).split()), 0
                for line in lines_:
                    at = read.find(' '.join(line.split()), at)
                    self.assertGreaterEqual(at, 0, (line, read[:2000]))
                for other in others:
                    self.assertNotIn(other, told)
                if page == 'mercenarycamp.php':
                    self.assertEqual(['Buy a Beast'], heads(body))
                    [row] = rows(body)
                    self.assertEqual(('Buy 100 gold', 'Buy Fixture Beast, 100 gold'), (row['face'], row['label']))
                    # The healing is blocked: none of it shows.
                    for gone in ('Heal', 'surgeon', 'Pal'):
                        self.assertNotIn(gone, told)
                elif page == 'weapons.php':
                    self.assertNotIn('MightyE', told)
                    self.assertEqual(['Better Than Yours'], heads(body))
                else:
                    for row in rows(body):
                        self.assertNotIn('Merick', row['label'])
                    self.assertNotIn('Merick', card(body)['name'] if card(body) else '')

    # 1.1.2's lines --------------------------------------------------------------------------------------------------

    def historical(self, page):
        """1.1.2's texts of a page by name, as PHP reads its array: {name: [line, ...]} with codes gone."""
        source = subprocess.run(['git', 'show', f'{HISTORICAL}:{page}'], cwd=ROOT, capture_output=True, text=True, check=True).stdout
        start = source.index('$basetext=array(')
        block = source[start:source.index('\n);', start) + 3]
        code = (PHP_STRICT + "$session=['user'=>['sex'=>0,'weapon'=>'W','armor'=>'A']];$tradeinvalue=1;$displayname='D';"
                "function translate_inline($t){return $t;} function getsetting($n,$d){return $d;}" + block +
                "$out=[]; foreach($basetext as $name=>$value){ if($name==='schemas') continue; $lines=is_array($value)?$value:[$value];"
                # As output() prints a line: "`%" is a color code, each value's place is marked, then the codes go.
                " foreach($lines as &$line){ if(is_array($line)) $line=$line[0]; $line=vsprintf(str_replace('`%','`%%',$line), array_fill(0,9,\"\\x01\"));"
                " $line=trim(preg_replace('/`./s','',str_replace('`n',' ',$line))); } $out[$name]=array_values($lines); } echo json_encode($out);")
        return json.loads(php_output(subprocess.run([self.php, '-r', code], cwd=ROOT, capture_output=True, text=True), 'The 1.1.2 texts'))

    def reads(self, line, body_text):
        """Whether a 1.1.2 line, its values' places aside, is in the page's words."""
        parts = [re.escape(' '.join(part.split())) for part in line.split('\x01')]
        return re.search(r'.*?'.join(parts), ' '.join(body_text.split())) is not None

    def assertLine(self, line, body_text):
        self.assertTrue(self.reads(line, body_text), f'{line!r} not in: {body_text[:3000]}')

    def words(self, body):
        """A page's main part as its words read, a tag taking no room."""
        return plain(body[body.index('<h1'):body.index('</main>')])

    def test_every_line_of_112_is_read_somewhere(self):
        self.setting('allowfeed', 1)
        found = {page: self.historical(page) for page in ('weapons.php', 'armor.php', 'stables.php', 'mercenarycamp.php')}
        for kind in SHOPS:
            self.item(kind, 'Line ' + kind.capitalize(), 500, 9)
            self.item(kind, 'Stays', 100, 4)
        pony = self.animal('Line Pony', gems=2, gold=10, rounds=20)
        dear = self.animal('Line Dear', gems=999)
        knight = self.hand('Line Knight', gold=100)
        client = self.shopper('ReadsLines', gold=1000, gems=10, companions='a:0:{}', bufflist='a:0:{}')
        read = {}
        for kind, shop in SHOPS.items():
            body = self.show(client, shop['page'], shop['title'])
            read[(shop['page'], 'shop')] = self.words(body)
            button = self.row_of(body, 'Line ' + ('Weapon' if kind == 'weapon' else 'Armor'))
            self.query(f"UPDATE {shop['table']} SET level={TIER + 1} WHERE {shop['name']}=?", ['Line ' + ('Weapon' if kind == 'weapon' else 'Armor')])
            read[(shop['page'], 'gone')] = self.words(self.post(client, button, title=shop['title']))
            self.query(f"UPDATE {shop['table']} SET level={TIER} WHERE {shop['name']}=?", ['Line ' + ('Weapon' if kind == 'weapon' else 'Armor')])
            button = self.row_of(self.show(client, shop['page'], shop['title']), 'Line ' + ('Weapon' if kind == 'weapon' else 'Armor'))
            read[(shop['page'], 'bought')] = self.words(self.post(client, button, title=shop['title']))
            self.put(client.acctid, gold=1000)
            button = self.row_of(self.show(client, shop['page'], shop['title']), 'Line ' + ('Weapon' if kind == 'weapon' else 'Armor'))
            self.put(client.acctid, gold=0, **{shop['value']: 0})
            read[(shop['page'], 'short')] = self.words(client.request(button['address'], button['fields'])[2])
            self.put(client.acctid, gold=1000)
        for name, lines_ in found['weapons.php'].items():
            where = {'title': 'shop', 'desc': 'shop', 'tradein': 'shop', 'nosuchweapon': 'gone', 'tryagain': 'gone', 'notenoughgold': 'short', 'payweapon': 'bought'}[name]
            for line in lines_:
                with self.subTest(page='weapons.php', name=name):
                    # 1.1.2 said "MightyE's Weapons"; the page's title has been the village's name since task 56.
                    self.assertLine(line.replace("MightyE's Weapons", "MightyE's Weaponry"), read[('weapons.php', where)])
        for name, lines_ in found['armor.php'].items():
            where = {'title': 'shop', 'desc': 'shop', 'tradein': 'shop', 'nosuchweapon': 'gone', 'tryagain': 'gone', 'notenoughgold': 'short', 'payarmor': 'bought'}[name]
            for line in lines_:
                with self.subTest(page='armor.php', name=name):
                    self.assertLine(line, read[('armor.php', where)])

        body = self.show(client, 'stables.php', STABLES)
        read['shop'] = self.words(body)
        link = self.row_of(body, 'Line Dear')
        read['short'] = self.words(client.request(link['address'])[2])
        read['nosuch'] = self.words(self.page(client.request(self.allowed_stables(client, 'stables.php?op=examine&id=99999999')), 200, STABLES))
        body = self.post(client, self.row_of(self.show(client, 'stables.php', STABLES), 'Line Pony'), title=STABLES)
        read['newmount'] = self.words(body)
        read['offer'] = read['newmount']
        self.put(client.acctid, bufflist=self.serialized({'mount': {'name': 'x', 'rounds': 20, 'atkmod': 1.1, 'schema': 'mounts'}}))
        body = self.post(client, does(self.show(client, 'stables.php', STABLES))[1], title=STABLES)
        read['nothungry'] = self.words(body)
        for key, rounds in (('halfhungry', 15), ('hungry', 3)):
            self.put(client.acctid, fedmount=0, bufflist=self.serialized({'mount': {'name': 'x', 'rounds': rounds, 'atkmod': 1.1, 'schema': 'mounts'}}))
            read[key] = self.words(self.post(client, does(self.show(client, 'stables.php', STABLES))[1], title=STABLES))
        read['mountfull'] = read['hungry']
        self.put(client.acctid, fedmount=0, gold=0, bufflist='a:0:{}')
        read['nofeedgold'] = self.words(self.post(client, does(self.show(client, 'stables.php', STABLES))[1], title=STABLES))
        self.setting('allowfeed', 0)
        read['nofeed'] = self.words(self.page(client.request(self.allowed_stables(client, 'stables.php?op=feed')), 200, STABLES))
        self.put(client.acctid, gold=1000, gems=50)
        ask = self.page(client.request(does(self.show(client, 'stables.php', STABLES))[0]['address']), 200, STABLES)
        read['confirmsale'] = self.words(ask)
        [sell] = [control(found_) for found_ in re.findall(r'<form method="POST" action="[^"]+" class="rz-buy">.*?</form>', ask, re.S)]
        read['mountsold'] = self.words(self.post(client, sell, title=STABLES))
        ident = self.animal('Line Mule', gems=3)
        self.put(client.acctid, hashorse=pony, bufflist='a:0:{}')
        ask = self.page(client.request(self.row_of(self.show(client, 'stables.php', STABLES), 'Line Mule')['address']), 200, STABLES)
        [trade] = [control(found_) for found_ in re.findall(r'<form method="POST" action="[^"]+" class="rz-buy">.*?</form>', ask, re.S)]
        body = self.post(client, trade, title=STABLES)
        read['replacemount'] = self.words(body)
        read['finebeast'] = read['newmount'] + ' ' + read['replacemount']
        where = {'title': 'shop', 'desc': 'shop', 'nosuchbeast': 'nosuch', 'toolittle': 'short', 'lass': None, 'lad': None}
        for name, lines_ in found['stables.php'].items():
            if name in ('lass', 'lad'):
                continue
            if name == 'finebeast':
                self.assertTrue(any(self.reads(line, read['finebeast']) for line in lines_), lines_)
                continue
            for line in lines_:
                with self.subTest(page='stables.php', name=name):
                    self.assertLine(line, read[where.get(name, name)])

        self.put(client.acctid, gold=1000, gems=10, companions='a:0:{}')
        read = {'shop': said(self.show(client, 'mercenarycamp.php', CAMP))}
        read['onecompanion'] = read['shop']
        self.put(client.acctid, companions=self.serialized({'Old Friend': self.companion('Old Friend', 1, 10)}))
        read['manycompanions'] = read['shop']
        self.hand('Line Healer', gold=10)
        read['manycompanions'] = self.words(self.show(client, 'mercenarycamp.php', CAMP))
        read['healtext'] = read['manycompanions']
        read['buynav'] = read['manycompanions']
        read['healnav'] = read['manycompanions']
        self.query('UPDATE companions SET companionactive=0')
        read['nocompanions'] = self.words(self.show(client, 'mercenarycamp.php', CAMP))
        self.query('UPDATE companions SET companionactive=1 WHERE companionid IN (?,?)', self.hands)
        button = self.row_of(self.show(client, 'mercenarycamp.php', CAMP), 'Line Knight')
        read['toomanycompanions'] = self.words(self.post(client, button, title=CAMP))
        self.put(client.acctid, gold=0)
        read['healnotenough'] = self.words(self.show(client, 'mercenarycamp.php', CAMP))
        self.put(client.acctid, gold=1000)
        button = {row['name']: row for row in rows(self.show(client, 'mercenarycamp.php', CAMP))}['Old Friend']
        read['healpaid'] = self.words(self.post(client, button, title=CAMP))
        where = {'title': 'shop', 'desc': 'shop'}
        for name, lines_ in found['mercenarycamp.php'].items():
            for line in lines_:
                with self.subTest(page='mercenarycamp.php', name=name):
                    # 1.1.2 called the page "A Mercenary Camp" and its menu's two headings were in sentence case.
                    expected = {'A Mercenary Camp': 'Mercenary Camp', 'Hire a mercenary': 'Hire a Mercenary', 'Heal a companion': 'Heal a Companion'}.get(line, line)
                    self.assertLine(expected, read[where.get(name, name)])

    # A host's own template, and the safe frame ----------------------------------------------------------------------

    def whole(self, login):
        """The four pages, the two questions, a purchase and a refusal, whole on whatever template is there."""
        self.item('weapon', 'Frame Thing', 500, 9)
        self.item('armor', 'Frame Thing', 500, 9)
        pony = self.animal('Frame Pony', gems=2)
        self.animal('Frame Mule', gems=3)
        self.hand('Frame Knight', gold=100)
        me = self.shopper(login, gold=1000, gems=20, companions=self.serialized({'Pal': self.companion('Pal', 1, 60)}))
        for kind, shop in SHOPS.items():
            body = self.show(me, shop['page'], shop['title'])
            self.assertEqual(1, len(rows(body)))
            self.assertIsNotNone(card(body))
        body = self.post(me, self.row_of(self.show(me, 'weapons.php'), 'Frame Thing'), title="MightyE's Weaponry")
        self.assertEqual('Your New Frame Thing', answer(body)[0])
        body = self.show(me, 'stables.php', STABLES)
        self.assertEqual(2, len(rows(body)))
        self.put(me.acctid, hashorse=pony, bufflist='a:0:{}')
        ask = self.page(me.request(self.allowed_stables(me, 'stables.php?op=sellmount')), 200, STABLES)
        self.assertIn('rz-shop-ask', ask)
        body = self.show(me, 'mercenarycamp.php', CAMP)
        self.assertEqual(['Pal', 'Frame Knight'], [row['name'] for row in rows(body)])
        for page in (body, ask):
            self.assertIn('</footer>', page)
        return body

    def test_a_template_from_before_the_parts_the_shops_use(self):
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            self.whole('OlderShops')

    def test_the_safe_frame(self):
        with self.template('<!--!header--><html><!--!footer--></html>'):
            self.assertIn('rz-safe-frame', self.whole('SafeShops'))
        self.assertIn('refused', self.error_log.read_text())
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
