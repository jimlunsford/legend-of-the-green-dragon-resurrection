"""Travel, the gypsy, the lodge and the hats (maintenance task 66; docs/UI-DESIGN-SPEC.md, "The gypsy", "The lodge's door
and points", "Inviting friends", "The hats" and "Travel"), played over HTTP as a player plays them.

- The gypsy: one press pays and opens the trance; with too little gold, the price, what is missing and her line.
- The lodge: the guard at the door and the Points page, for a player with none, one, some spent and all spent, and a moderator;
  inviting friends, and who came.
- Deimos' hats: one page with the box; every refusal; the sizes at each step; the least upgrade; the whole list.
- Travel: a row for each village, each press its own; the journey; staff; a host's villages.
- A host's own older template and the safe frame.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A module of this file's stands for a
host's: it speaks and links in the gypsy's tent, the lodge and at the gates, sells for points, changes who grants them, adds
villages, and records the travel page's hooks.
"""
import html
import json
import re
import threading
import unittest
from fractions import Fraction
from math import ceil

import test_fight_page_http as fights
import test_village_page_http as village

ROOT = fights.ROOT
said, plain = fights.said, fights.plain
FIXTURE = 'resurrectiontravelfixture'
HATS = 'runmodule.php?module=haberdasher'
ROAD = 'runmodule.php?module=cities&op=travel'
CONTINUE = 'runmodule.php?module=cities&op=continue'
GYPSY_PAY = 'gypsy.php?op=pay'
SU_EDIT_COMMENTS, SU_EDIT_USERS = 16, 64
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Travel Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_travel_does', '')), true);}
function NAME_dohook($hook,$args){
	if (NAME_does('record') && in_array($hook, ['count-travels','collapse{','}collapse','pre-travel','travel'], true)) debuglog('fxt:'.$hook.' '.json_encode($args));
	$village = (string)getsetting('fixture_travel_name', 'Newtown');
	if ($hook==='gypsy' && NAME_does('gypsy')) { output('`2The fixture\'s word in the tent.`0`n'); addnav('Fixture Cards','runmodule.php?module=NAME'); }
	if ($hook==='lodge' && NAME_does('lodge')) { output('`2The fixture\'s shelf in the lodge.`0`n'); addnav('Fixture Shelf','runmodule.php?module=NAME'); }
	if ($hook==='pointsdesc' && NAME_does('sells')) { output($args['format'], 'A lantern, 25 points.', true); $args['count']++; }
	if ($hook==='donator_point_messages' && NAME_does('adds')) $args['messages']['fixture'] = '`3The fixture\'s message about points.`n';
	if ($hook==='donator_point_messages' && NAME_does('replaces')) $args['messages']['default'] = '`3Points come from the fixture alone.`n';
	if ($hook==='validlocation' && NAME_does('village')) $args[$village] = 'village-'.(string)getsetting('fixture_travel_race', 'Orc');
	if ($hook==='validlocation' && NAME_does('plain')) $args['Hollow'] = 'village';
	if ($hook==='travel' && NAME_does('village')) addnav(array('Go to %s', $village), 'runmodule.php?module=cities&op=travel&city='.urlencode($village));
	if ($hook==='travel' && NAME_does('plain')) addnav('Go to Hollow', 'runmodule.php?module=cities&op=travel&city=Hollow');
	if ($hook==='travel' && NAME_does('detour')) addnav('Fixture Detour','runmodule.php?module=NAME');
	if ($hook==='travel' && NAME_does('says')) output('`2The fixture speaks at the gates.`0`n');
	if ($hook==='pre-travel' && NAME_does('pretravel')) output('`2The fixture\'s line before the road.`0`n');
	return $args;
}
function NAME_run(){ page_header('Fixture'); output('Fixture page.'); addnav('Return to the village','village.php'); page_footer(); }
"""
HOOKS = ['gypsy', 'lodge', 'pointsdesc', 'donator_point_messages', 'validlocation', 'travel', 'pre-travel', 'count-travels', 'collapse{', '}collapse']
# The words of 1.1.2's gypsy, lodge and referral pages and of the archive's two modules that each page still says.
TENT = ['You duck into a gypsy tent like many you have seen throughout the realm.',
        'All of them promise to let you talk with the deceased, and most of them surprisingly seem to work.',
        'There are also rumors that the gypsy have the power to speak over distances other than just those of the afterlife.',
        'In typical gypsy style, the old woman sitting behind a somewhat smudgy crystal ball informs you that the dead only speak with the paying.']
GUARD = ['You follow a narrow path away from the stables and come across a rustic Hunter\'s Lodge.',
         'A guard stops you at the door and asks to see your membership card.',
         "You pull out your Frequent Boozer Card from The Boar's Head Inn, with 9 out of the 10 slots punched out with a small profile of Cedrik's Head.",
         'The guard glances at it, advises you not to drink so much, and directs you down the path.']
POINTS = ['"But what are points," you ask?', 'Points can be redeemed for various advantages in the game.', "You'll find access to these advantages in the Hunter's Lodge.",
          'As time goes on, more advantages will likely be added, which can be purchased when they are made available.',
          "Even one contributor point will gain you a membership card to the Hunter's Lodge, an area reserved exclusively for contributors.",
          'You can also gain contributor points for contributing in other ways that the administration may specify.']
REFERRED = ['There is another way that you can obtain points: by referring other people to our site!',
            "Even one person making it to level 4 will gain you access to the Hunter's Lodge."]
ROADSTORY = ['Travelling the world can be a dangerous occupation.',
             'Although other villages might offer things not found in your current one, getting from village to village is no easy task, and might subject you to various dangerous creatures or brigands.',
             "Be sure you're willing to take on the adventure before you set out, as not everyone arrives at their destination intact.",
             'Also, pay attention to the signs, some roads are safer than others.']
TIRED = "You don't feel as if you could face the prospect of walking to another city today, it's far too exhausting."


def read(body):
    """The main part's words with no space put in at a tag, so that a colored name stays in its sentence."""
    return plain(body[body.index('<h1'):body.index('</main>')])


def lead(body):
    found = re.search(r'<p class="rz-lead">(.*?)</p>', body, re.S)
    return None if found is None else plain(found[1])


def heads(body):
    return [plain(found) for found in re.findall(r'<h2 class="rz-wares-head">(.*?)</h2>', body, re.S)]


def ways(body):
    """The lodge's rows: (name, line, the link at its end or None)."""
    found = []
    for name, line, side in re.findall(r'<li class="rz-ware"><div class="rz-ware-text"><b>(.*?)</b><p>(.*?)</p></div>(.*?)</li>', body, re.S):
        link = re.fullmatch(r'<a class="button rz-button-primary" href="([^"]+)" aria-label="([^"]*)">(.*?)</a>', side.strip())
        found.append((plain(name), plain(line), None if link is None else (html.unescape(link[1]), html.unescape(link[2]), plain(link[3]))))
        assert link is not None or side.strip() == '', side
    return found


def people(part):
    """Each player row: (rank or None, name, line, whether it is the player's own)."""
    found = []
    for classes, inner in re.findall(r'<li class="(rz-who[^"]*)">(.*?)</li>', part, re.S):
        rank = re.search(r'<span class="rz-rank">(\d+)</span>', inner)
        name = re.search(r'<span class="rz-who-name"><b>(.*?)</b>', inner, re.S)[1]
        line = re.search(r'<small>(.*?)</small>', inner, re.S)
        found.append((None if rank is None else int(rank[1]), plain(name), '' if line is None else plain(line[1]), 'You</span>' in inner))
    return found


def roads(body):
    """Each village's row: its name, who lives there, how the road is, its press."""
    found = []
    listed = re.search(r'<ul class="rz-people rz-roads">(.*?)</ul>', body, re.S)
    for inner in re.findall(r'<li class="rz-who">(.*?)</li>', '' if listed is None else listed[1], re.S):
        portrait = re.search(r'<img src="assets/portraits/race/([a-z]+)\.svg', inner)
        name = plain(re.search(r'<span class="rz-who-name"><b>(.*?)</b>', inner, re.S)[1])
        small = re.search(r'<small>(.*?)</small>', inner, re.S)[1]
        who = re.search(r'\A<span>(.*?)</span> <span class="rz-', small)
        road = re.search(r'<span class="(rz-safe|rz-risk)">(.*?)</span>\Z', small)
        form = re.search(r'<form method="POST" action="([^"]+)" class="rz-navpress">(.*?)<button type="submit" class="button"([^>]*)>(.*?)</button></form>', inner, re.S)
        found.append({'name': name, 'portrait': portrait[1], 'who': '' if who is None else plain(who[1]), 'road': (road[1], plain(road[2])),
                      'address': html.unescape(form[1]), 'fields': dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)">', form[2])),
                      'attributes': form[3], 'label': plain(re.sub(r'<span class="rz-key"[^>]*>[^<]*</span>', '', form[4]))})
    return found


def buttons(body):
    """The page's forms' buttons, as a reader hears them."""
    return [plain(re.sub(r'<span class="rz-key"[^>]*>[^<]*</span>', '', inner)) for inner in re.findall(r'<form method="POST"[^>]*>(?:(?!</form>).)*?<button[^>]*>(.*?)</button>', body, re.S)]


def menu(body):
    found = re.search(r'<nav class="rz-nav"[^>]*>(.*?)</nav>', body, re.S)
    if found is None:
        return []
    return [plain(re.sub(r'<span class="rz-key"[^>]*>[^<]*</span>', '', item)) for item in re.findall(r'<(?:a|button)\b[^>]*>(.*?)</(?:a|button)>', found[1], re.S)]


def wayout(body):
    found = re.search(r'<(?:a|form)[^>]*class="(?:rz-wayout|rz-navpress rz-wayout-press)"[^>]*>.*?<span class="rz-wayout-label">(.*?)</span>', body, re.S)
    return None if found is None else plain(found[1])


def amount(body):
    """The hats' box: what is in it, its label, what the purse says, what is wrong, the button."""
    found = re.search(r'<form method="POST" action="([^"]+)" class="rz-bet">(.*?)</form>', body, re.S)
    if found is None:
        return None
    inner = found[2]
    why = re.search(r'<p class="rz-bet-why" id="rz-hat-why">(.*?)</p>', inner, re.S)
    value = re.search(r'<input id="rz-hat" name="amount" type="text" inputmode="numeric" autocomplete="off" maxlength="20" value="([^"]*)"( aria-invalid="true" aria-describedby="rz-hat-why")?>', inner)
    assert (why is None) == (value[2] is None), inner
    return {'address': html.unescape(found[1]), 'value': html.unescape(value[1]), 'why': None if why is None else plain(why[1]),
            'label': plain(re.search(r'<label for="rz-hat">(.*?)</label>', inner, re.S)[1]), 'have': plain(re.search(r'<span id="rz-hat-have">(.*?)</span>', inner, re.S)[1]),
            'button': plain(re.sub(r'<span class="rz-key"[^>]*>[^<]*</span>', '', re.search(r'<button[^>]*>(.*?)</button>', inner, re.S)[1])),
            'under': plain(inner[inner.index('</button>') + len('</button></div>'):])}


def missing(body):
    found = re.search(r'<div class="rz-stead"><p class="rz-short">(.*?)</p></div>', body, re.S)
    return None if found is None else plain(found[1])


def answer(body):
    found = re.search(r'<section class="rz-answer( rz-answer-lost)?" role="status">(.*?)</section>', body, re.S)
    if found is None:
        return None
    inner = found[2]
    gains = [(icon, plain(number), plain(words)) for icon, number, words in re.findall(
        r'<img class="rz-gain-icon" src="assets/icons/([a-z]+)\.svg[^"]*"[^>]*><span class="rz-gain-text"><b class="rz-gain-number">(.*?)</b> <span class="rz-gain-words">(.*?)</span>', inner, re.S)]
    return (plain(re.search(r'<h2>(.*?)</h2>', inner)[1]), plain(re.sub(r'(?s)<ul class="rz-gains">.*|<h2>.*?</h2>', '', inner)), gains)


class TravelLodgePagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page',
                  'show', 'form', 'actions', 'everything', 'older_template', 'journey'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    template = village.VillagePageHttpTests.__dict__['template']
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.host = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.host.open('x') as out:
            out.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in HOOKS:
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        cls.clockrows = cls.query("SELECT setting,value FROM settings WHERE setting IN ('game_epoch','gameoffsetseconds')")

    @classmethod
    def tearDownClass(cls):
        try:
            cls.host.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query("UPDATE modules SET active=1 WHERE modulename IN (?,?)", [FIXTURE, 'haberdasher'])
        self.query("DELETE FROM module_userprefs WHERE modulename='haberdasher'")
        self.setting('fixture_travel_does', '')
        self.setting('fixture_travel_name', 'Newtown')
        self.setting('fixture_travel_race', 'Orc')
        # No road holds a foe unless a test says so.
        self.cities(safechance=0, dangerchance=0)

    def tearDown(self):
        for row in self.clockrows:
            self.setting(row['setting'], row['value'])
        self.query("DELETE FROM settings WHERE setting LIKE 'fixture_travel%'")
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_travel_does', ' '.join(what))

    def cities(self, **settings):
        for name, value in settings.items():
            self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('cities',?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)", [name, str(value)])

    def hats(self, **settings):
        for name, value in settings.items():
            self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('haberdasher',?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)", [name, str(value)])

    def pref(self, client, module, name, value=None):
        if value is None:
            found = self.query('SELECT value FROM module_userprefs WHERE modulename=? AND setting=? AND userid=?', [module, name, client.acctid])
            return found[0]['value'] if found else None
        self.query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [module, name, client.acctid, str(value)])

    def hat(self, client, worth, size):
        self.pref(client, 'haberdasher', 'hatgold', worth)
        self.pref(client, 'haberdasher', 'hatsize', size)

    def hero(self, login, **fields):
        values = dict(level=8, hitpoints=73, maxhitpoints=96, gold=1457, gems=5, turns=60, name='Rowan', title='', sex=0)
        return self.player(login, **{**values, **fields})

    def logs(self, client):
        return [row['message'] for row in self.query("SELECT message FROM debuglog WHERE actor=? AND message NOT LIKE 'fxt:%' ORDER BY id", [client.acctid])]

    def get(self, client, address, title=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, title)

    def allowed(self, client):
        """The addresses the last page allows, without the menu's counter."""
        return sorted({re.sub(r'[?&]c=[0-9-]+\Z', '', address) for address in self.read(self.row(client)['allowednavs'])})

    def together(self, client, *requests):
        answers = []
        threads = [threading.Thread(target=lambda request=request: answers.append(client.request(*request))) for request in requests]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(timeout=60)
        return sorted(answers, key=lambda found: (found[0], found[1].get('Location') or ''))

    def send(self, client, request, status=200, title=None, **more):
        address, fields = request
        return self.page(client.request(address, {**fields, **more}), status, title)

    def state(self, client):
        row = self.row(client)
        return (row['location'], int(row['turns']), int(row['gold']), self.pref(client, 'cities', 'traveltoday') or '0',
                self.pref(client, 'cities', 'paidcost') or '0', self.pref(client, 'cities', 'destination') or '')

    # The gypsy ------------------------------------------------------------------------------------------------------

    def test_the_tent_and_one_press_to_the_dead(self):
        me = self.hero('TentOne')
        body = self.get(me, 'gypsy.php', 'Ze Gypsy Tent')
        self.assertEqual(['Talk to the Dead 160 gold'], buttons(body))
        self.assertRegex(body, r'<button class="button rz-button-primary" data-rz-key="P" aria-keyshortcuts="P" data-rz-once>')
        self.assertEqual(None, missing(body))
        self.assertEqual('Degolburg', wayout(body))
        self.assertEqual([], menu(body))
        self.assertNotIn('<nav class="rz-nav"', body)
        words = said(body)
        for line in TENT:
            self.assertIn(line, words)
        self.assertIn('"For you, my handsome, the price is a trifling 160 gold.", she rasps.', words)
        self.assertLess(words.index('160 gold'), words.index(TENT[0]))
        self.assertIn('she rasps.', words.split('informs you')[1])
        address, fields = self.form(body, GYPSY_PAY)
        status, headers, _ = me.request(address, fields)
        self.assertEqual((302, 'gypsy.php?op=talk'), (status, headers.get('Location')))
        self.assertEqual('1297', self.row(me)['gold'])
        self.assertEqual(['spent 160 gold to speak to the dead'], self.logs(me))
        # A woman is her pretty one.
        she = self.hero('TentShe', sex=1)
        self.assertIn('"For you, my pretty, the price is a trifling 160 gold.", she rasps.', said(self.get(she, 'gypsy.php')))

    def test_exactly_enough_one_short_and_none(self):
        exact = self.hero('TentExact', gold=160)
        address, fields = self.form(self.get(exact, 'gypsy.php'), GYPSY_PAY)
        self.assertEqual(302, exact.request(address, fields)[0])
        self.assertEqual('0', self.row(exact)['gold'])
        for login, gold, short in (('TentShort', 159, '160 gold 1 short'), ('TentNone', 0, '160 gold 160 short')):
            with self.subTest(gold=gold):
                me = self.hero(login, gold=gold)
                body = self.get(me, 'gypsy.php', 'Ze Gypsy Tent')
                self.assertEqual(short, missing(body))
                self.assertEqual([], buttons(body))
                words = said(body)
                line = (f"You offer the old gypsy woman your {gold} gold for your gen-u-wine say-ance, however she informs you that the dead may be dead, but they ain't cheap.")
                self.assertIn(line, words)
                self.assertGreater(words.index(line), words.index('she rasps.'))
                self.assertEqual((str(gold), []), (self.row(me)['gold'], self.logs(me)))

    def test_two_presses_a_get_and_a_changed_price(self):
        me = self.hero('TentTwice', gold=1000)
        body = self.get(me, 'gypsy.php')
        # A GET of the payment's address shows the tent and changes nothing.
        again = self.get(me, GYPSY_PAY, 'Ze Gypsy Tent')
        self.assertEqual(['Talk to the Dead 160 gold'], buttons(again))
        self.assertEqual(('1000', []), (self.row(me)['gold'], self.logs(me)))
        request = self.form(again, GYPSY_PAY)
        first, late = self.together(me, request, request)
        self.assertEqual(302, first[0])
        self.assertEqual(['gypsy.php?op=talk'], [headers.get('Location') for status, headers, _ in (first, late) if headers.get('Location', '').startswith('gypsy')])
        self.assertEqual(('840', 1), (self.row(me)['gold'], len(self.logs(me))))
        self.allow(me.acctid, GYPSY_PAY)
        self.page(me.request(*request), 409)
        self.assertEqual(('840', 1), (self.row(me)['gold'], len(self.logs(me))))
        # A level's gain makes the price another: the old form does nothing.
        request = self.form(self.get(me, 'gypsy.php'), GYPSY_PAY)
        self.put(me.acctid, level=9)
        self.allow(me.acctid, GYPSY_PAY)
        self.page(me.request(*request), 409)
        self.assertEqual(('840', 1), (self.row(me)['gold'], len(self.logs(me))))
        # The purse short since the page was drawn: the tent as it is now, and nothing taken.
        request = self.form(self.get(me, 'gypsy.php'), GYPSY_PAY)
        self.put(me.acctid, gold=50)
        self.allow(me.acctid, GYPSY_PAY)
        page = self.page(me.request(*request), 409, 'Ze Gypsy Tent')
        self.assertEqual('180 gold 130 short', missing(page))
        self.assertIn('You offer the old gypsy woman your 50 gold', said(page))
        self.assertEqual(('50', 1), (self.row(me)['gold'], len(self.logs(me))))
        # Still enough, but not what the form was drawn with: refused.
        self.put(me.acctid, gold=600)
        request = self.form(self.get(me, 'gypsy.php'), GYPSY_PAY)
        self.put(me.acctid, gold=599)
        self.allow(me.acctid, GYPSY_PAY)
        self.page(me.request(*request), 409)
        self.assertEqual(('599', 1), (self.row(me)['gold'], len(self.logs(me))))
        # Another player's form, or one with no form token.
        other = self.hero('TentOther')
        theirs = self.form(self.get(other, 'gypsy.php'), GYPSY_PAY)
        self.allow(me.acctid, GYPSY_PAY)
        self.page(me.request(*theirs), 403)
        self.allow(me.acctid, GYPSY_PAY)
        self.page(me.request(GYPSY_PAY, {'action_token': theirs[1]['action_token']}), 403)
        self.assertEqual(('599', 1), (self.row(me)['gold'], len(self.logs(me))))

    def test_a_payment_that_fails(self):
        me = self.hero('TentFails')
        request = self.form(self.get(me, 'gypsy.php'), GYPSY_PAY)
        self.query("ALTER TABLE accounts ADD CONSTRAINT fixture_travel_gypsy CHECK (login <> 'TentFails' OR gold = 1457)")
        try:
            body = self.page(me.request(*request), 500)
        finally:
            self.query('ALTER TABLE accounts DROP CONSTRAINT fixture_travel_gypsy')
        self.assertIn('Nothing was changed. Return to the gypsy and try again.', said(body))
        self.assertEqual(('1457', []), (self.row(me)['gold'], self.logs(me)))
        self.get(me, 'gypsy.php?op=talk', status=403)
        self.allow(me.acctid, GYPSY_PAY)
        self.page(me.request(*request), 409)
        self.assertEqual('1457', self.row(me)['gold'])
        self.error_log.write_text('')

    def test_the_trance_paid_unpaid_left_and_opened_again(self):
        me = self.hero('TentTrance')
        self.get(me, 'gypsy.php?op=talk', status=403)
        address, fields = self.form(self.get(me, 'gypsy.php'), GYPSY_PAY)
        self.assertEqual(302, me.request(address, fields)[0])
        body = self.get(me, 'gypsy.php?op=talk', 'In a Deep Trance')
        self.assertEqual('Wake Up', wayout(body))
        self.assertRegex(body, r'class="rz-wayout" href="gypsy\.php[^"]*"')
        self.assertNotIn('<nav class="rz-nav"', body)
        words = said(body)
        self.assertIn("<h2 class='rz-talkplace-head'>The Dead</h2>", body)
        self.assertLess(words.index('The Dead'), words.index('While in a deep trance, you are able to talk with the dead.'))
        self.assertIn("<input type='hidden' name='section' value='shade'>", body)
        self.assertIn("name='talkline' value='projects'", body)
        self.assertRegex(body, r"<label for='inputinsertcommentary'>\s*Project\s*</label>")
        self.assertIn("name='schema' value='gypsy'", body)
        # Open again while it is, however often it is opened.
        self.get(me, 'gypsy.php?op=talk', 'In a Deep Trance')
        self.get(me, 'gypsy.php')
        self.get(me, 'gypsy.php?op=talk', status=403)
        self.assertEqual('1297', self.row(me)['gold'])

    def test_a_moderator_and_a_module_in_the_tent(self):
        moderator = self.hero('TentMod', superuser=SU_EDIT_COMMENTS, gold=0)
        body = self.get(moderator, 'gypsy.php', 'Ze Gypsy Tent')
        self.assertEqual(['Superuser Entry', 'Return to Degolburg'], menu(body))
        self.assertEqual('160 gold 160 short', missing(body))
        self.get(moderator, 'gypsy.php?op=talk', 'In a Deep Trance')
        self.assertEqual(('0', []), (self.row(moderator)['gold'], self.logs(moderator)))
        self.does('gypsy')
        me = self.hero('TentModule')
        body = self.get(me, 'gypsy.php')
        self.assertEqual(['Fixture Cards', 'Return to Degolburg'], menu(body))
        self.assertIn('<div class="rz-shop-module">', body)
        words = said(body)
        self.assertGreater(words.index("The fixture's word in the tent."), words.index('she rasps.'))

    # The lodge ------------------------------------------------------------------------------------------------------

    def assertDoor(self, body):
        self.assertEqual('A guard stops you at the door. The lodge is for members, and one point makes you a member. You have none yet.', lead(body))
        self.assertIn('<b>one point</b>', body)
        self.assertEqual(['How to Get Points', 'What Points Buy'], heads(body))
        self.assertEqual([('Invite a Friend', '25 points when someone you invited reaches level 4.', ('referral.php', 'Invite a Friend', 'Invite')),
                          ('From the Staff', 'They give points when they see fit.', None)], ways(body))
        words = read(body)
        for line in GUARD + POINTS + REFERRED:
            self.assertIn(line, words)
        self.assertIn("There's nothing to buy with points here yet.", words)
        self.assertNotIn('Please talk to your admin', words)
        self.assertNotIn("Contributor points are granted by this server's staff.", words)
        self.assertNotIn("The Hunter's Lodge", words)
        self.assertLess(words.index('What Points Buy'), words.index(GUARD[0]))

    def test_the_door_for_a_player_with_no_point(self):
        me = self.hero('DoorNone', donation=0)
        for address in ('lodge.php', 'lodge.php?op=points'):
            with self.subTest(address):
                body = self.get(me, address, "JCP's Hunter Lodge")
                self.assertDoor(body)
                # No menu (maintenance task 66b): the "Invite" button and the way out beside the title.
                self.assertNotIn('<nav class="rz-nav"', body)
                self.assertEqual('Degolburg', wayout(body))
                # And the player's own page, by their portrait and name (maintenance task 94).
                self.assertEqual([f'bio.php?char={me.acctid}&ret=village.php', 'referral.php', 'village.php'], self.allowed(me))
        self.assertIn('See how to get in', said(self.get(me, 'village.php')))

    def test_a_members_points(self):
        cases = [('DoorOne', 1, 0, 'You have 1 point to spend.'), ('DoorSome', 100, 25, 'You have 75 points to spend. You have earned 100 points in all.'),
                 ('DoorAll', 50, 50, 'You have no points to spend. You have earned 50 points in all.'), ('DoorMany', 25, 0, 'You have 25 points to spend.')]
        for login, donation, spent, line in cases:
            with self.subTest(login):
                me = self.hero(login, donation=donation, donationspent=spent)
                room = self.get(me, 'lodge.php', "JCP's Hunter Lodge")
                words = said(room)
                self.assertIn("The Hunter's Lodge", words)
                self.assertIn(f'You have earned {donation} points and have {donation - spent} points available to spend', words)
                self.assertEqual(['Invite Friends', 'Points', 'Return to Degolburg'], menu(room))
                body = self.get(me, 'lodge.php?op=points', "JCP's Hunter Lodge")
                self.assertEqual(line, lead(body))
                self.assertEqual('The Lodge', wayout(body))
                self.assertEqual(['Invite Friends', 'Points', 'Back to the Lodge', 'Return to Degolburg'], menu(body))
                # And the player's own page, by their portrait and name (maintenance task 94), back to the Lodge.
                self.assertEqual([f'bio.php?char={me.acctid}&ret=lodge.php', 'lodge.php', 'lodge.php?op=points', 'referral.php', 'village.php'], self.allowed(me))
                self.assertEqual(['How to Get Points', 'What Points Buy'], heads(body))
                self.assertEqual(2, len(ways(body)))
                words = said(body)
                for said_ in POINTS + REFERRED:
                    self.assertIn(said_, words)
                self.assertNotIn(GUARD[2], words)
                # With none left to spend the village's map says what they would buy (maintenance task 87b).
                self.assertIn('Spend your points' if donation > spent else 'See what points buy', said(self.get(me, 'village.php')))
        moderator = self.hero('DoorMod', donation=0, superuser=SU_EDIT_COMMENTS)
        self.assertIn('You have earned 0 points', said(self.get(moderator, 'lodge.php')))
        self.assertEqual('You have no points to spend.', lead(self.get(moderator, 'lodge.php?op=points')))
        self.assertIn('See what points buy', said(self.get(moderator, 'village.php')))

    def test_no_points_for_a_friend(self):
        self.setting('refereraward', '0')
        me = self.hero('DoorNoFriend', donation=0)
        for address in ('lodge.php?op=points', 'lodge.php'):
            with self.subTest(address):
                body = self.get(me, address)
                # No button to invite with, so the menu keeps it.
                self.assertEqual(['Invite Friends', 'Return to Degolburg'], menu(body))
                self.assertEqual('Degolburg', wayout(body))
                # And the player's own page, by their portrait and name (maintenance task 94).
                self.assertEqual([f'bio.php?char={me.acctid}&ret=village.php', 'referral.php', 'village.php'], self.allowed(me))
        self.assertEqual([('From the Staff', 'They give points when they see fit.', None)], ways(body))
        words = said(body)
        for line in REFERRED:
            self.assertNotIn(line, words)
        invite = self.get(me, 'referral.php', 'Invite Friends')
        self.assertEqual(None, lead(invite))
        self.assertNotIn('points', said(invite).lower())
        friend = self.hero('NoRewardFriend', referer=me.acctid, level=2)
        self.assertEqual([(None, 'Rowan', 'Level 2', False)], people(self.get(me, 'referral.php')))
        self.assertTrue(friend.acctid)

    def test_modules_on_the_lodges_hooks(self):
        self.does('sells', 'adds', 'lodge')
        me = self.hero('DoorModules', donation=0)
        body = self.get(me, 'lodge.php')
        words = said(body)
        self.assertIn('A lantern, 25 points.', words)
        self.assertNotIn("There's nothing to buy with points here yet.", words)
        self.assertGreater(words.index('A lantern, 25 points.'), words.index('What Points Buy'))
        self.assertIn("The fixture's message about points.", words)
        self.assertEqual(2, len(ways(body)))
        self.assertNotIn("The fixture's shelf", words)
        member = self.hero('DoorShelf', donation=40)
        room = self.get(member, 'lodge.php')
        self.assertIn("The fixture's shelf in the lodge.", said(room))
        self.assertIn('Fixture Shelf', menu(room))
        self.does('replaces')
        body = self.get(me, 'lodge.php?op=points')
        self.assertEqual(['Invite a Friend'], [row[0] for row in ways(body)])
        self.assertIn('Points come from the fixture alone.', said(body))
        self.assertIn("There's nothing to buy with points here yet.", said(body))

    # Inviting friends -----------------------------------------------------------------------------------------------

    def test_inviting_and_who_came(self):
        me = self.hero('Inviter', donation=0)
        body = self.get(me, 'referral.php', 'Invite Friends')
        self.assertEqual('The Lodge', wayout(body))
        self.assertEqual('You get 25 points for each friend who starts from your link and reaches level 4.', lead(body))
        self.assertIn('assets/scenes/lodge.svg', body)
        self.assertIn('Copy it and send it to a friend.', said(body))
        self.assertRegex(body, r"<h2 class=\"rz-wares-head\">Who Came</h2>\s*<p class='rz-people-note'>Nobody yet\.</p>")
        words = said(body)
        for line in ('How does the site know that I referred a person?', 'Easy! When you tell your friends about this site, give out the following link:',
                     'If you do, the site will know that you were the one who sent them here.'):
            self.assertIn(line, words)
        for login, level, awarded, kills in (('FriendNine', 9, 1, 0), ('FriendOne', 1, 0, 0), ('FriendThree', 3, 0, 0), ('FriendFour', 4, 0, 0), ('FriendDk', 1, 0, 1)):
            self.put(self.account(login), name=login, race='Human', referer=me.acctid, level=level, refererawarded=awarded, dragonkills=kills)
        rows = people(self.get(me, 'referral.php'))
        self.assertEqual([('FriendOne', 'Level 1. 3 levels to go'), ('FriendThree', 'Level 3. 1 level to go'), ('FriendFour', 'Level 4. Your points come with the next level'),
                          ('FriendNine', 'Level 9. Your points came'), ('FriendDk', 'Level 1. Your points come with the next level')], [(row[1], row[2]) for row in rows])

    def test_the_link_with_and_without_the_servers_address(self):
        me = self.hero('Linker Name')
        link = lambda body: html.unescape(re.search(r'<input id="rz-invite" type="text" readonly value="([^"]*)">', body)[1])
        self.setting('serverurl', 'https://game.example/')
        body = self.get(me, 'referral.php')
        self.assertEqual('https://game.example/referral.php?r=Linker%20Name', link(body))
        self.assertIn(link(body), said(body))
        self.query("DELETE FROM settings WHERE setting='serverurl'")
        found = link(self.get(me, 'referral.php'))
        self.assertRegex(found, r'\Ahttp://[^/]+/referral\.php\?r=Linker%20Name\Z')
        self.assertEqual([], self.query("SELECT value FROM settings WHERE setting='serverurl'"))

    # The hats -------------------------------------------------------------------------------------------------------

    def hat_page(self, me, title="Deimos' Haberdashery", address=HATS, status=200):
        return self.get(me, address, title, status)

    def buy(self, me, value, status=200, address=HATS):
        box = amount(self.hat_page(me, address=address))
        self.assertIsNotNone(box)
        _, fields = self.form(self.hat_page(me, address=address), box['address'])
        return self.send(me, (box['address'], fields), status, amount=value)

    def test_the_page_without_a_hat_and_with_one(self):
        me = self.hero('HatPage')
        for address in (HATS, HATS + '&op=buy', HATS + '&op=upgrade'):
            with self.subTest(address):
                body = self.hat_page(me, address=address)
                self.assertEqual("You don't have a hat. They start at 1,000 gold, and more gold makes a grander one.", lead(body))
                box = amount(body)
                self.assertEqual((HATS + '&op=bought', '1000', 'How much gold do you want to spend on your hat?', 'You have 1,457 gold', None, 'Buy a Hat', ''),
                                 (box['address'], box['value'], box['label'], box['have'], box['why'], box['button'], box['under']))
                words = read(body)
                self.assertNotIn("Deimos' Haberdashery You", words.split('Degolburg', 1)[1])
                for line in ('You step into a respectable building, and see Deimos hard at work on a hat, as usual.', "You currently do not have a hat.",
                             '"I think I\'d like to buy a hat," you say.', 'You expect it\'d look rather charming, or maybe help you defend yourself.',
                             'Hats start at 1000 gold, for the basic model."'):
                    self.assertIn(line, words)
                self.assertRegex(body, r"<span class='colLtRed'>Deimos</span>")
                self.assertEqual(['The Grandest Hats in Town'], heads(body))
                self.assertEqual([], menu(body))
        self.hat(me, 1200, 2)
        body = self.hat_page(me)
        self.assertEqual('Your size 2 hat is worth 1,200 gold. Deimos wants at least 120 gold to improve it.', lead(body))
        box = amount(body)
        self.assertEqual((HATS + '&op=upgraded', '120', 'Improve Your Hat'), (box['address'], box['value'], box['button']))
        words = said(body)
        for line in ('You have a size 2 hat.', 'You inform Deimos that you want a bigger hat.', "You'll have to spend at least 10 percent of what you've already spent on your hat to make it worth my doing.\"",
                     'Your size 2 hat is worth 1200 gold so far.'):
            self.assertIn(line, words)
        self.assertEqual(('1457', []), (self.row(me)['gold'], self.logs(me)))

    def test_bought_improved_twice_and_at_once(self):
        me = self.hero('HatBuy', gold=5000)
        box = amount(self.hat_page(me))
        request = self.form(self.hat_page(me), box['address'])
        first, late = self.together(me, (request[0], {**request[1], 'amount': '1210'}), (request[0], {**request[1], 'amount': '1210'}))
        self.assertEqual([200, 409], [first[0], late[0]])
        self.assertEqual(answer(first[2]), answer(late[2]))
        heading, words, gains = answer(first[2])
        self.assertEqual('A Size 3 Hat', heading)
        for line in ('Deimos quickly and skillfully fashions you a hat as you try and follow what he is doing.', 'When he is done he hands the hat to you and watches you don it.',
                     "You pay Deimos his 1210 gold and are now the proud owner of a size 3 hat."):
            self.assertIn(line, words)
        self.assertEqual([('gold', '\u22121,210', 'gold')], gains)
        self.assertEqual(('3790', ['spent 1210 gold buying a hat.'], '1210', '3'),
                         (self.row(me)['gold'], self.logs(me), self.pref(me, 'haberdasher', 'hatgold'), self.pref(me, 'haberdasher', 'hatsize')))
        self.assertEqual('Your size 3 hat is worth 1,210 gold. Deimos wants at least 121 gold to improve it.', lead(first[2]))
        # From the answered page, the next: its own form.
        upgrade = self.form(first[2], HATS + '&op=upgraded')
        body = self.send(me, upgrade, amount='121')
        heading, words, gains = answer(body)
        self.assertEqual('A Size 4 Hat', heading)
        self.assertIn('You pay Deimos his 121 gold. You now have a size 4 hat, worth 1331 gold!', words)
        self.assertEqual(('3669', 2), (self.row(me)['gold'], len(self.logs(me))))
        # Sent again: the same page, with 409, and nothing paid; the older form too.
        self.allow(me.acctid, HATS + '&op=upgraded')
        again = self.page(me.request(upgrade[0], {**upgrade[1], 'amount': '121'}), 409)
        self.assertEqual(answer(body), answer(again))
        self.allow(me.acctid, HATS + '&op=bought')
        self.page(me.request(request[0], {**request[1], 'amount': '1210'}), 409)
        self.assertEqual(('3669', 2), (self.row(me)['gold'], len(self.logs(me))))
        other = self.hero('HatOther')
        theirs = self.form(self.hat_page(other), HATS + '&op=bought')
        self.allow(me.acctid, HATS + '&op=bought')
        self.page(me.request(theirs[0], {**theirs[1], 'amount': '1000'}), 403)
        self.assertEqual(('3669', 2), (self.row(me)['gold'], len(self.logs(me))))

    def test_every_wrong_amount_is_answered_on_the_page(self):
        me = self.hero('HatWrong')
        start = self.row(me)['gold']
        for value, status, why, words in (
                ('999', 200, 'You need to spend at least 1000 gold on a hat.', 'I thought we went over this,'),
                ('1458', 200, "That's more gold than you have.", "Deimos stares at you blankly, as you don't have that much gold, then walks off to do more important things."),
                ('cap', 400, 'You did not buy a hat: the gold to spend must be a whole number from 1. Nothing was changed.', None),
                ('', 400, 'You did not buy a hat: the gold to spend must be a whole number from 1. Nothing was changed.', None),
                ('0', 400, 'You did not buy a hat: the gold to spend must be a whole number from 1. Nothing was changed.', None),
                ('-5', 400, 'You did not buy a hat: the gold to spend must be a whole number from 1. Nothing was changed.', None),
                ('1e3', 400, 'You did not buy a hat: the gold to spend must be a whole number from 1. Nothing was changed.', None),
                ('<b>"1%', 400, 'You did not buy a hat: the gold to spend must be a whole number from 1. Nothing was changed.', None)):
            with self.subTest(value=value):
                body = self.buy(me, value, status)
                box = amount(body)
                self.assertEqual((value, why, HATS + '&op=bought'), (box['value'], box['why'], box['address']))
                self.assertEqual(None, answer(body))
                if words is not None:
                    self.assertIn(words, read(body))
                    self.assertIn('<div class="rz-hat-said" role="status">', body)
                else:
                    self.assertNotIn('rz-hat-said', body)
                self.assertEqual((start, []), (self.row(me)['gold'], self.logs(me)))
                self.assertIn(self.pref(me, 'haberdasher', 'hatsize'), (None, '0'))
        # A word sent with no gold, or with less than the least: said over the short purse.
        box = amount(self.hat_page(me))
        request = self.form(self.hat_page(me), box['address'])
        self.put(me.acctid, gold=500)
        body = self.send(me, request, 400, amount='cap')
        self.assertEqual(None, amount(body))
        self.assertEqual('1,000 gold 500 short', missing(body))
        self.assertIn('the gold to spend must be a whole number from 1', said(body))
        # No gold, from a page drawn with gold.
        self.put(me.acctid, gold=2000)
        request = self.form(self.hat_page(me), HATS + '&op=bought')
        self.put(me.acctid, gold=0)
        body = self.send(me, request, amount='1000')
        self.assertIn("Deimos stares at you blankly, as you don't have any gold, then walks off to do more important things.", read(body))
        self.assertEqual('1,000 gold 1,000 short', missing(body))
        self.assertEqual(None, amount(body))
        # Upgrading, too little.
        self.put(me.acctid, gold=600)
        self.hat(me, 1200, 2)
        body = self.buy(me, '119')
        box = amount(body)
        self.assertEqual(('119', 'You need to improve your hat by at least 10 percent.'), (box['value'], box['why']))
        self.assertEqual(('600', []), (self.row(me)['gold'], self.logs(me)))

    def test_the_edges_of_the_purse_and_spend_all(self):
        me = self.hero('HatEdges', gold=999)
        body = self.hat_page(me)
        self.assertEqual('1,000 gold 1 short', missing(body))
        self.assertEqual(None, amount(body))
        self.put(me.acctid, gold=1000)
        self.assertEqual('A Size 1 Hat', answer(self.buy(me, '1000'))[0])
        self.assertEqual(('0', ['spent 1000 gold buying a hat.']), (self.row(me)['gold'], self.logs(me)))
        body = self.hat_page(me)
        self.assertEqual('100 gold 100 short', missing(body))
        self.put(me.acctid, gold=600)
        self.assertEqual('A Size 5 Hat', answer(self.buy(me, '600'))[0])
        self.assertEqual('0', self.row(me)['gold'])
        # Spend all: 0 or nothing means all of it, and the page says so.
        self.hats(spendall=1)
        other = self.hero('HatSpendAll', gold=1500)
        self.assertEqual('Enter 0 or nothing to spend all your gold on your hat.', amount(self.hat_page(other))['under'])
        self.assertEqual('A Size 5 Hat', answer(self.buy(other, ''))[0])
        self.assertEqual(('0', ['spent 1500 gold buying a hat.']), (self.row(other)['gold'], self.logs(other)))
        self.put(other.acctid, gold=400)
        self.assertEqual('A Size 7 Hat', answer(self.buy(other, '0'))[0])
        self.assertEqual('0', self.row(other)['gold'])
        third = self.hero('HatSpendPoor', gold=1457)
        box = amount(self.hat_page(third))
        self.assertIsNotNone(box)
        request = self.form(self.hat_page(third), box['address'])
        self.put(third.acctid, gold=999)
        body = self.send(third, request, amount='')
        self.assertIn('You need to spend at least 1000 gold on a hat.', said(body))
        self.assertEqual(('999', []), (self.row(third)['gold'], self.logs(third)))
        self.put(third.acctid, gold=1457)
        self.assertEqual(400, self.buy_status(third, 'abc'))
        self.assertIn('or nothing to spend all your gold', said(self.buy(third, 'abc', 400)))

    def buy_status(self, me, value):
        request = self.form(self.hat_page(me), HATS + '&op=bought')
        return me.request(request[0], {**request[1], 'amount': value})[0]

    def test_the_sizes_at_each_step_and_one_gold_under(self):
        for start, base in ((1000, '1.1'), (500, '1.05'), (300, '1.2')):
            with self.subTest(start=start, base=base):
                exact = Fraction(base)
                size = lambda gold: sum(1 for k in range(400) if start * exact ** k <= gold)
                golds = []
                for k in range(10):
                    step = ceil(start * exact ** k)
                    golds += [step, step - 1]
                found = self.game("chdir(" + json.dumps(str(self.tree)) + ");require 'modules/haberdasher.php';"
                                  f"$settings=['sizebase'=>{base},'lowesthat'=>{start}];echo json_encode(array_map(static fn($g)=>haberdasher_rawsizecalc($g,$settings), {json.dumps(golds)}));")
                self.assertEqual([size(gold) for gold in golds], json.loads(found))
        # Played: 1,000 is size 1, and the least upgrade on it, 100, makes size 2.
        me = self.hero('HatStep', gold=1100)
        self.assertEqual('A Size 1 Hat', answer(self.buy(me, '1000'))[0])
        self.assertEqual('A Size 2 Hat', answer(self.buy(me, '100'))[0])
        other = self.hero('HatStep4', gold=1331)
        self.assertEqual('A Size 4 Hat', answer(self.buy(other, '1331'))[0])

    def test_the_least_upgrade_at_a_percentage(self):
        for percent, least in ((7, 77), (10, 110), (33, 363)):
            with self.subTest(percent=percent):
                self.hats(improvemin=percent)
                me = self.hero(f'HatPercent{percent}', gold=1000)
                self.hat(me, 1100, 2)
                body = self.hat_page(me)
                self.assertEqual(f'Your size 2 hat is worth 1,100 gold. Deimos wants at least {least:,} gold to improve it.', lead(body))
                self.assertEqual(str(least), amount(body)['value'])
                self.assertIsNone(answer(self.buy(me, str(least - 1))))
                self.assertEqual('1000', self.row(me)['gold'])
                self.assertIsNotNone(answer(self.buy(me, str(least))))
                self.assertEqual(str(1000 - least), self.row(me)['gold'])

    def test_a_hat_worth_less_than_a_raised_starting_price(self):
        self.hats(lowesthat=2000, improvemin=10)
        me = self.hero('HatUnder', gold=1457)
        self.hat(me, 1210, 3)
        body = self.hat_page(me)
        self.assertEqual('Your size 3 hat is worth 1,210 gold. Deimos wants at least 790 gold to improve it.', lead(body))
        self.assertEqual('790', amount(body)['value'])
        for line in ('You have a size 3 hat.', 'Your size 3 hat is worth 1210 gold so far.'):
            self.assertIn(line, read(body))
        self.assertNotIn('size 0', read(body))
        # 1.1.2 module's rule and words stay: less than what reaches the starting price is refused.
        for value in ('121', '789'):
            with self.subTest(value):
                body = self.buy(me, value, 409)
                self.assertIn('You did not upgrade your hat: it would still be worth less than 2000 gold, the price of the basic model. Nothing was changed.', said(body))
                self.assertEqual(('1457', []), (self.row(me)['gold'], self.logs(me)))
        self.put(me.acctid, gold=789)
        body = self.hat_page(me)
        self.assertEqual(('790 gold 1 short', None), (missing(body), amount(body)))
        self.put(me.acctid, gold=790)
        body = self.hat_page(me)
        self.assertEqual((None, '790'), (missing(body), amount(body)['value']))
        # Its new worth, 2,000, gives size 1: the hat keeps its 3.
        body = self.buy(me, '790')
        self.assertEqual('A Size 3 Hat', answer(body)[0])
        self.assertEqual(('0', '2000', '3'), (self.row(me)['gold'], self.pref(me, 'haberdasher', 'hatgold'), self.pref(me, 'haberdasher', 'hatsize')))
        # The next upgrade: the percentage again, and 2,200 gives size 2, so still 3; 2,700 gives 4.
        self.put(me.acctid, gold=700)
        body = self.hat_page(me)
        self.assertEqual('Your size 3 hat is worth 2,000 gold. Deimos wants at least 200 gold to improve it.', lead(body))
        self.assertEqual('A Size 3 Hat', answer(self.buy(me, '200'))[0])
        self.assertEqual('A Size 4 Hat', answer(self.buy(me, '500'))[0])
        self.assertEqual(('0', '2700', '4'), (self.row(me)['gold'], self.pref(me, 'haberdasher', 'hatgold'), self.pref(me, 'haberdasher', 'hatsize')))
        # Where the percentage is more than what is missing, the percentage.
        other = self.hero('HatUnderNear', gold=1457)
        self.hat(other, 1900, 3)
        self.assertEqual('190', amount(self.hat_page(other))['value'])
        self.assertEqual([(1, 'Rowan', 'Size 4', True), (2, 'Rowan', 'Size 3', False)], people(self.hat_page(me, address=HATS + '&op=listing')))

    def test_every_refusal_keeps_its_words(self):
        for login, prefs, settings, gold, words in (
                ('HatHas', None, {}, 5000, 'You did not buy a hat: you already have one. Nothing was changed.'),
                ('HatWorth', (2147483000, 80), {}, 5000, 'You did not upgrade your hat: a hat can be worth at most 2147483647 gold. Nothing was changed.'),
                ('HatRaised', (1000, 1), {'lowesthat': 100000}, 60000, 'You did not upgrade your hat: it would still be worth less than 100000 gold, the price of the basic model. Nothing was changed.'),
                ('HatGone', (0, 0), {}, 5000, 'You did not upgrade your hat: you do not have one. Nothing was changed.')):
            with self.subTest(login):
                self.hats(**{'lowesthat': 1000})
                me = self.hero(login, gold=gold)
                if login == 'HatHas':
                    request = self.form(self.hat_page(me), HATS + '&op=bought')
                    self.hat(me, 1000, 1)
                    value = '1000'
                elif login == 'HatGone':
                    self.hat(me, 1000, 1)
                    request = self.form(self.hat_page(me), HATS + '&op=upgraded')
                    self.hat(me, 0, 0)
                    value = '100'
                else:
                    self.hat(me, *prefs)
                    self.hats(improvemin=0 if login == 'HatWorth' else 10)
                    request = self.form(self.hat_page(me), HATS + '&op=upgraded')
                    self.hats(**settings)
                    value = str(gold) if login == 'HatRaised' else '1000'
                body = self.send(me, request, 409, amount=value)
                self.assertIn(words, said(body))
                self.assertEqual((str(gold), []), (self.row(me)['gold'], self.logs(me)))

    def test_the_whole_list(self):
        me = self.hero('HatLister', name='Lister', gold=0)
        body = self.hat_page(me)
        self.assertIn("Nobody has yet bought one of Deimos' fine hats. Why not be the first?", said(body))
        self.assertIn('>The Whole List</span></a>', body)
        listing = self.hat_page(me, address=HATS + '&op=listing')
        self.assertIn("Nobody has yet bought one of Deimos' fine hats.", said(listing))
        self.assertEqual('The Shop', wayout(listing))
        owners = [self.hero(f'HatOwner{n}', name=f'Owner{n}') for n in range(4)]
        for n, owner in enumerate(owners[:2]):
            self.hat(owner, 1000, 10 - n)
        self.hat(me, 1000, 3)
        body = self.hat_page(me)
        top = body[body.index('<div class="rz-hats-top">'):body.index('>The Whole List<')]
        self.assertEqual([(1, 'Owner0', 'Size 10', False), (2, 'Owner1', 'Size 9', False), (3, 'Lister', 'Size 3', True)], people(top))
        self.hat(owners[2], 1000, 2)
        body = self.hat_page(me)
        top = body[body.index('<div class="rz-hats-top">'):body.index('>The Whole List<')]
        self.assertEqual(3, len(people(top)))
        self.assertEqual(4, len(people(self.hat_page(me, address=HATS + '&op=listing'))))
        self.hat(owners[3], 1000, 1)
        self.hats(perpage=2)
        for page, ranks, links in ((1, [1, 2], ['Page 1 of 3', 'Next 2']), (2, [3, 4], ['Previous 2', 'Page 2 of 3', 'Next 2']), (3, [5], ['Previous 2', 'Page 3 of 3']),
                                   (99, [5], ['Previous 2', 'Page 3 of 3'])):
            with self.subTest(page=page):
                body = self.hat_page(me, address=HATS + f'&op=listing&page={page}')
                self.assertEqual(ranks, [row[0] for row in people(body)])
                listed = re.search(r'<ul class="rz-also rz-people-links">(.*?)</ul>', body, re.S)[1]
                self.assertEqual(links, [plain(item) for item in re.findall(r'<li[^>]*>(.*?)</li>', listed, re.S)])
        self.assertEqual([True], [row[3] for row in people(self.hat_page(me, address=HATS + '&op=listing&page=2')) if row[1] == 'Lister'])
        body = self.hat_page(me, title=None, address=HATS + '&op=listing&page=0', status=400)
        self.assertIn("There is no such page of Deimos' Customer List. Nothing was changed.", said(body))

    # Travel ---------------------------------------------------------------------------------------------------------

    def travel(self, me, title=None, address=ROAD):
        return self.get(me, address, title)

    def test_the_road_from_the_capital_and_from_a_village(self):
        me = self.hero('RoadCapital')
        body = self.travel(me, 'The Road from Degolburg')
        self.assertEqual('You have 3 free trips left today. Something may stop you on any road.', lead(body))
        self.assertIn('<b>3 free trips</b>', body)
        found = roads(body)
        self.assertEqual({('Qexelcrag', 'dwarf', 'The dwarves', 'rz-safe'), ('Glorfindal', 'elf', 'The elves', 'rz-safe'),
                          ('Romar', 'human', 'The humans', 'rz-safe'), ('Glukmoore', 'troll', 'The trolls', 'rz-safe')},
                         {(row['name'], row['portrait'], row['who'], row['road'][0]) for row in found})
        self.assertEqual({'A safer road'}, {row['road'][1] for row in found})
        self.assertEqual([f"Set Out to {row['name']}, a free trip" for row in found], [row['label'] for row in found])
        for row in found:
            self.assertIn('data-rz-once', row['attributes'])
            self.assertEqual({'csrf_token', 'action_token'}, set(row['fields']))
        self.assertEqual('Degolburg', wayout(body))
        self.assertEqual([], menu(body))
        words = said(body)
        for line in ROADSTORY:
            self.assertIn(line, words)
        self.assertLess(words.index(found[-1]['name']), words.index(ROADSTORY[0]))
        away = self.hero('RoadVillage', location='Romar')
        body = self.travel(away, 'The Road from Romar')
        found = roads(body)
        self.assertEqual('Degolburg', found[0]['name'])
        self.assertEqual(('human', 'The capital', ('rz-safe', 'A safer road')), (found[0]['portrait'], found[0]['who'], found[0]['road']))
        self.assertEqual({('rz-risk', 'A dangerous road')}, {row['road'] for row in found[1:]})
        self.assertNotIn('Romar', [row['name'] for row in found])
        self.assertEqual('Romar', wayout(body))
        # A race module turned off takes its village.
        self.query("UPDATE modules SET active=0 WHERE modulename='raceelf'")
        self.assertNotIn('Glorfindal', [row['name'] for row in roads(self.travel(away))])

    def test_what_there_is_to_travel_with(self):
        me = self.hero('RoadLeft', turns=20)
        self.pref(me, 'cities', 'traveltoday', 2)
        body = self.travel(me)
        self.assertEqual('You have 1 free trip left today. Something may stop you on any road.', lead(body))
        self.assertTrue(all(row['label'].endswith(', a free trip') for row in roads(body)))
        self.pref(me, 'cities', 'traveltoday', 3)
        body = self.travel(me)
        self.assertEqual('No free trips left today. Setting out takes 1 turn, and you have 20.', lead(body))
        self.assertTrue(all(row['label'].endswith(', 1 turn') for row in roads(body)))
        self.put(me.acctid, turns=1)
        self.assertEqual('No free trips left today. Setting out takes 1 turn, and you have 1.', lead(self.travel(me)))
        self.put(me.acctid, turns=0)
        body = self.travel(me)
        self.assertEqual(TIRED, lead(body))
        self.assertEqual([], roads(body))
        self.assertEqual([], buttons(body))
        self.assertEqual([], menu(body))
        self.assertIn(ROADSTORY[0], said(body))
        self.assertEqual(('Degolburg', 0, 1457, '3', '0', ''), self.state(me))

    def test_each_row_sets_out_on_its_own(self):
        me = self.hero('RoadEach')
        first_page = self.travel(me)
        found = roads(first_page)
        for row in (found[0], found[-1], found[1]):
            with self.subTest(row['name']):
                self.put(me.acctid, location='Degolburg')
                self.pref(me, 'cities', 'traveltoday', 0)
                page = self.travel(me)
                pressed = next(r for r in roads(page) if r['name'] == row['name'])
                self.assertEqual(f"runmodule.php?module=cities&op=travel&city={row['name']}", re.sub(r'&c=[0-9-]+', '', pressed['address']))
                status, headers, _ = me.request(pressed['address'], pressed['fields'])
                self.assertEqual((302, 'village.php'), (status, headers.get('Location')))
                self.assertEqual((row['name'], 60, 1457, '1', '0', ''), self.state(me))
        self.assertEqual([], self.logs(me))
        # With no free trip left, a turn pays.
        self.put(me.acctid, location='Degolburg')
        self.pref(me, 'cities', 'traveltoday', 3)
        pressed = roads(self.travel(me))[0]
        self.assertEqual(302, me.request(pressed['address'], pressed['fields'])[0])
        self.assertEqual((pressed['address'].split('city=')[1].split('&')[0], 59, 1457, '3', '0', ''), self.state(me))

    def test_two_presses_two_pages_and_a_get(self):
        me = self.hero('RoadTwice')
        body = self.travel(me)
        first_row, other_row = roads(body)[0], roads(body)[1]
        first, late = self.together(me, (first_row['address'], first_row['fields']), (first_row['address'], first_row['fields']))
        self.assertEqual(['village.php'], [headers.get('Location') for status, headers, _ in (first, late) if headers.get('Location') == 'village.php'])
        self.assertEqual((first_row['name'], 60, 1457, '1', '0', ''), self.state(me))
        # The other village's press, from the page before: refused, nothing paid.
        self.allow(me.acctid, re.sub(r'&c=[0-9-]+', '', other_row['address']))
        self.page(me.request(re.sub(r'&c=[0-9-]+', '', other_row['address']), other_row['fields']), 409)
        self.assertEqual((first_row['name'], 60, 1457, '1', '0', ''), self.state(me))
        # Another player's press.
        self.put(me.acctid, location='Degolburg')
        other = self.hero('RoadOther')
        theirs = roads(self.travel(other))[0]
        address = re.sub(r'&c=[0-9-]+', '', theirs['address'])
        self.allow(me.acctid, address)
        self.page(me.request(address, theirs['fields']), 403)
        self.assertEqual(('Degolburg', 60, 1457, '0', '0', ''), self.state(other))
        # A GET of a village's address shows the travel page and changes nothing.
        before = self.state(me)
        body = self.travel(me, 'The Road from Degolburg', ROAD + '&city=Glorfindal')
        self.assertIn('Glorfindal', [row['name'] for row in roads(body)])
        self.assertEqual(before, self.state(me))
        # The refusals stay.
        for address, status, words in ((ROAD + '&city=Atlantis', 400, 'there is no such place to travel to'), (ROAD + '&city=Degolburg', 409, 'you are already in Degolburg'),
                                       (ROAD + '&city=Romar&su=1', 403, 'only staff who can edit users travel as a superuser')):
            with self.subTest(address):
                self.assertIn(words, said(self.get(me, address, status=status)))
        self.assertEqual(before, self.state(me))

    def test_the_staffs_trip(self):
        me = self.hero('RoadStaff', superuser=SU_EDIT_USERS)
        body = self.travel(me)
        self.assertEqual(['Go to Glorfindal', 'Go to Glukmoore', 'Go to Qexelcrag', 'Go to Romar'], sorted(item for item in menu(body) if item.startswith('Go to')))
        self.assertNotIn('su=1', ''.join(re.findall(r'<a [^>]*href="([^"]+)"', body)))
        nav = re.search(r'<nav class="rz-nav"[^>]*>.*?</nav>', body, re.S)[0]
        self.assertEqual(4, nav.count('class="rz-navpress"'))
        address, fields = self.form(body, ROAD + '&city=Romar&su=1')
        status, headers, _ = me.request(address, fields)
        self.assertEqual((302, 'village.php'), (status, headers.get('Location')))
        self.assertEqual(('Romar', 60, 1457, '0', '0', ''), self.state(me))
        # With no trip and no turn: the sentence, no rows, the staff's trips alone.
        self.put(me.acctid, location='Degolburg', turns=0)
        self.pref(me, 'cities', 'traveltoday', 3)
        body = self.travel(me)
        self.assertEqual(TIRED, lead(body))
        self.assertEqual([], roads(body))
        self.assertEqual(4, len([item for item in menu(body) if item.startswith('Go to')]))
        address, fields = self.form(body, ROAD + '&city=Qexelcrag&su=1')
        self.assertEqual(302, me.request(address, fields)[0])
        self.assertEqual(('Qexelcrag', 0, 1457, '3', '0', ''), self.state(me))
        # From a village the capital's free trip is there, and no link to where the player stands.
        self.put(me.acctid, location='Romar', turns=5)
        body = self.travel(me)
        self.assertIn('Go to Degolburg', menu(body))
        self.assertNotIn('Go to Romar', menu(body))

    def test_a_hosts_villages_and_links(self):
        self.does('village', 'plain', 'detour', 'says', 'pretravel')
        me = self.hero('RoadHost')
        body = self.travel(me)
        found = {row['name']: row for row in roads(body)}
        self.assertEqual(('unknown', 'Orc'), (found['Newtown']['portrait'], found['Newtown']['who']))
        self.assertEqual(('unknown', ''), (found['Hollow']['portrait'], found['Hollow']['who']))
        self.assertEqual(['Fixture Detour', 'Return to Degolburg'], menu(body))
        words = said(body)
        self.assertLess(words.index("The fixture's line before the road."), words.index(found['Newtown']['name']))
        self.assertIn('The fixture speaks at the gates.', words)
        pressed = found['Newtown']
        status, headers, _ = me.request(pressed['address'], pressed['fields'])
        self.assertEqual((302, 'village.php'), (status, headers.get('Location')))
        self.assertEqual('Newtown', self.row(me)['location'])

    def test_names_with_colors_html_quotes_and_percent(self):
        town, race = '`$Ash<b>"`0 10%', '`2Gn<i>\'o%s`0'
        self.setting('fixture_travel_name', town)
        self.setting('fixture_travel_race', race)
        self.does('village')
        name = '`#Ro<b>"w\'%s`0'
        me = self.hero('RoadNames')
        self.put(me.acctid, name=name)
        body = self.travel(me)
        self.assertNotIn('<b>"', body)
        row = next(r for r in roads(body) if 'Ash' in r['name'])
        self.assertEqual(('Ash<b>" 10%', 'Gn<i>\'o%s', "Set Out to Ash<b>\" 10%, a free trip"), (row['name'], row['who'], row['label']))
        self.assertEqual(302, me.request(row['address'], row['fields'])[0])
        self.assertEqual(town, self.row(me)['location'])
        self.assertEqual('The Road from Ash<b>" 10%', html.unescape(re.search(r'<h1 class="rz-title">(.*?)</h1>', self.travel(me))[1]))
        self.journey(me)
        self.pref(me, 'cities', 'destination', town)
        self.put(me.acctid, location='Degolburg')
        body = self.travel(me)
        self.assertEqual('The Road to Ash<b>" 10%', html.unescape(re.search(r'<h1 class="rz-title">(.*?)</h1>', body)[1]))
        self.assertIn('You are on the road to Ash<b>" 10%.', said(body))
        self.pref(me, 'cities', 'paidcost', 0)
        inviter = self.hero('NameInviter')
        self.put(me.acctid, referer=inviter.acctid)
        body = self.get(inviter, 'referral.php')
        self.assertNotIn('<b>"', body)
        self.assertEqual("Ro<b>\"w'%s", people(body)[0][1])
        self.hat(me, 1000, 4)
        body = self.hat_page(inviter)
        self.assertEqual("Ro<b>\"w'%s", people(body)[0][1])
        self.assertNotIn('<b>"', body)

    def test_a_journey_and_a_fight_that_wait(self):
        me = self.hero('RoadJourney')
        self.journey(me)
        for address in (ROAD, ROAD + '&city=Romar'):
            with self.subTest(address):
                body = self.travel(me, 'The Road to Qexelcrag', address)
                self.assertIn('You are on the road to Qexelcrag.', said(body))
                self.assertEqual(['Continue your journey'], buttons(body))
                self.assertRegex(body, r'<form method="POST" action="runmodule\.php\?module=cities&amp;op=continue" class="rz-next-form rz-next-main">')
                self.assertEqual([], menu(body))
                self.assertEqual(None, wayout(body))
                self.assertEqual([], re.findall(r'<a [^>]*href="(?:village|runmodule)', body[body.index('<h1'):body.index('</main>')]))
                self.assertIn('assets/scenes/road.svg', body)
        address, fields = self.form(body, CONTINUE)
        status, headers, _ = me.request(address, fields)
        self.assertEqual((302, 'village.php'), (status, headers.get('Location')))
        self.assertEqual('Qexelcrag', self.row(me)['location'])
        # A fight on the road waits: its page, from either address.
        self.cities(safechance=100, dangerchance=100)
        other = self.hero('RoadFight', hitpoints=500, maxhitpoints=500)
        for seed in range(1, 40):
            self.setting('fixture_fight_seed', seed)
            row = roads(self.travel(other))[0]
            status, _, body = other.request(row['address'], row['fields'])
            if status == 200:
                break
            self.put(other.acctid, location='Degolburg')
            self.pref(other, 'cities', 'traveltoday', 0)
        self.assertIn("You've been waylaid!", said(body))
        for address in (ROAD, ROAD + '&city=Romar'):
            self.assertIn("You've been waylaid!", said(self.travel(other, address=address)))

    def test_the_travel_pages_hooks_run_as_before(self):
        self.does('record')
        me = self.hero('RoadHooks')
        self.query("DELETE FROM debuglog WHERE actor=?", [me.acctid])
        self.travel(me)
        found = [row['message'][4:] for row in self.query("SELECT message FROM debuglog WHERE actor=? AND message LIKE 'fxt:%' ORDER BY id", [me.acctid])]
        self.assertEqual(['count-travels {"available":3,"used":0}', 'collapse{ {"name":"traveldesc"}', '}collapse []', 'pre-travel []', 'travel []'], found[:5])
        self.assertEqual((1, 1), (sum(1 for line in found if line.startswith('pre-travel ')), sum(1 for line in found if line.startswith('travel '))))

    # A host's own template, and the safe frame ----------------------------------------------------------------------

    def whole(self, login):
        me = self.hero(login, donation=30, gold=5000)
        self.assertEqual(['Talk to the Dead 160 gold'], buttons(self.show(me, 'gypsy.php')))
        address, fields = self.form(self.show(me, 'gypsy.php'), GYPSY_PAY)
        self.assertEqual(302, me.request(address, fields)[0])
        self.assertIn('The Dead', said(self.show(me, 'gypsy.php?op=talk')))
        self.assertEqual('You have 30 points to spend.', lead(self.show(me, 'lodge.php?op=points')))
        self.assertEqual(2, len(ways(self.show(me, 'lodge.php?op=points'))))
        none = self.hero(login + 'Door', donation=0)
        self.assertEqual(2, len(ways(self.show(none, 'lodge.php'))))
        self.assertIsNotNone(re.search(r'id="rz-invite"', self.show(me, 'referral.php')))
        body = self.show(me, HATS)
        self.assertIsNotNone(amount(body))
        self.assertEqual('A Size 1 Hat', answer(self.send(me, self.form(body, HATS + '&op=bought'), amount='1000'))[0])
        self.assertEqual(1, len(people(self.show(me, HATS + '&op=listing'))))
        body = self.show(me, ROAD)
        self.assertEqual(4, len(roads(body)))
        row = roads(body)[0]
        self.assertEqual(302, me.request(row['address'], row['fields'])[0])
        self.journey(me)
        self.assertEqual(['Continue your journey'], buttons(self.show(me, ROAD)))

    def test_a_template_from_before_the_parts_these_pages_use(self):
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            self.whole('OlderTravel')

    def test_the_safe_frame(self):
        with self.template('<!--!header--><html><!--!footer--></html>'):
            self.whole('SafeTravel')
        self.assertIn('refused', self.error_log.read_text())
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
