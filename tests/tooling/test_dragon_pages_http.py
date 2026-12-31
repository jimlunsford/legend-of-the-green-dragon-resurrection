"""The pages of the Green Dragon (maintenance task 63; docs/UI-DESIGN-SPEC.md, "The pages of the Green Dragon"), played over
HTTP as a player plays them.

- Her cave: charm 0, 1 and 40, a partner with HTML in the name, a drunk player, a lasting buff, a companion and a mount;
  entered, fled, reloaded, shown again after signing in; the gold changed before the press; two presses.
- Her fight: begun with her first blow and with yours, a round, each ability, automatic fighting, a reload, a staff member's
  two buttons, a fight the code before this task stored.
- Her fall and yours; what she says after the first, second, eighth and fortieth kill, with and without a hat, a mount, a clan.
- Dragon Points: one, two and nine; each kind; a total too low, too high and none; a module's kind and a module's label.
- Every first press works when a module changes the player as the page ends, the abilities' in the forest, on the road and
  against the dragon among them.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A module of this file's stands for a
host's: it seeds the dice, counts and speaks in the hooks, changes the player as a page ends and changes the points' kinds.
"""
import html
import json
import os
import re
import subprocess
import tempfile
import threading
import unittest
from contextlib import contextmanager
from pathlib import Path

import test_fight_page_http as fights
from test_dead_pages_http import content, keyless, shown, words
from loopback_server import start_php_server

ROOT = fights.ROOT
FIXTURE = 'resurrectiondragonfixture'
HISTORICAL = 'historical-source-1.1.2'
# The hooks of this task's pages, each counted under a short name: a setting's name holds 20 characters.
COUNTED = {'header-dragon': 'hd', 'footer-dragon': 'fd', 'header-forest': 'hf', 'footer-forest': 'ff', 'buffdragon': 'bd', 'hprecalc': 'hp',
           'dk-preserve': 'dk', 'dragonkilltext': 'dt', 'dragonkill': 'dn', 'dkpointlabels': 'dl', 'pdkpointrecalc': 'pr'}
HOOKS = ['everyhit', *COUNTED, 'footer-runmodule']
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Dragon Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_dragon_does', '')), true);}
function NAME_dohook($hook,$args){
	global $session,$pdks;
	if ($hook==='everyhit') mt_srand((int)getsetting('fixture_dragon_seed', 1));
	$counted = COUNTED;
	if (isset($counted[$hook])) db_query('INSERT INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,1) ON DUPLICATE KEY UPDATE value=value+1', true, ['fxr_' . $counted[$hook]]);
	if (($hook==='footer-dragon' || $hook==='footer-forest' || $hook==='footer-runmodule') && NAME_does('late') && $session['user']['alive']) {
		$key = (string)getsetting('fixture_dragon_late', 'gold');
		$session['user'][$key] += 1;
	}
	if ($hook==='dragonkilltext' && NAME_does('speaks')) output("`n`n`2The fixture's dragonkilltext line.`0`n");
	if ($hook==='hprecalc' && NAME_does('mutters')) output("`2The fixture's hprecalc line.`0`n");
	if ($hook==='dragonkill' && NAME_does('gives')) { $session['user']['gems'] += 2; $session['user']['charm'] += 1; $session['user']['maxhitpoints'] += 3; output("`^The fixture gives you 2 gems.`0`n"); }
	if ($hook==='dkpointlabels') {
		if (NAME_does('extra')) { $args['desc']['extra'] = (string)getsetting('fixture_dragon_label', 'Extra <b>"100%"</b> point'); $args['buy']['extra'] = 1; }
		if (NAME_does('rename')) $args['desc']['hp'] = (string)getsetting('fixture_dragon_label', '`@Stouter <Heart> "100%"`0');
	}
	if ($hook==='pdkpointrecalc' && NAME_does('recalc')) { $pdks['ff'] += $pdks['hp']; $pdks['hp'] = 0; }
	return $args;
}
"""
SETTINGS = {'autofight': 0, 'autofightfull': 0, 'villagename': 'Degolburg', 'newplayerstartgold': 50, 'maxrestartgold': 300, 'maxrestartgems': 10,
            'barmaid': '`%Violet', 'bard': '`^Seth', 'turns': 10}
DRAGONFOE = {'creaturename': '`@The Green Dragon`0', 'creatureweapon': 'Great Flaming Maw', 'creaturelevel': 18, 'creatureattack': 45,
             'creaturedefense': 25, 'creaturehealth': 300, 'creaturemaxhealth': 300, 'diddamage': 0, 'type': 'dragon'}
ENCOUNTER = '0123456789abcdef' * 2
SPECIALTIES = {'DA': 'specialtydarkarts', 'MP': 'specialtymysticpower', 'TS': 'specialtythiefskills'}
ABILITIES = {'DA': ['Skeleton Crew', 'Voodoo', 'Curse Spirit', 'Wither Soul'], 'MP': ['Regeneration', 'Earth Fist', 'Siphon Life', 'Lightning Aura'],
             'TS': ['Insult', 'Poison Blade', 'Hidden Attack', 'Backstab']}
# A fight the code before this task (07b9fec) stored: begun at dragon.php?op=begin and fought one round there.
STORED_FIGHT = (
    'a:2:{s:7:"enemies";a:1:{i:0;a:11:{s:12:"creaturename";s:20:"`@The Green Dragon`0";s:13:"creaturelevel";i:18;s:14:"creatureweapon";s:17:"Great Flaming '
    'Maw";s:14:"creatureattack";i:85;s:15:"creaturedefense";i:265;s:14:"creaturehealth";d:2538;s:9:"diddamage";i:1;s:4:"type";s:6:"dragon";s:17:"creaturema'
    'xhealth";d:2540;s:4:"dead";b:0;s:8:"istarget";b:1;}}s:7:"options";a:4:{s:4:"type";s:6:"dragon";s:15:"dragonEncounter";s:32:"b0500e1dc95a54b18f0014fcf9'
    '496642";s:10:"maxattacks";s:1:"4";s:11:"didsurprise";i:1;}}')
FIGHT = 'dragon.php'
FALL = 'dragon.php?op=prologue1'


def answer(body, lost=False):
    """The page's answer box."""
    found = re.search(r'<section class="rz-answer' + (' rz-answer-lost' if lost else '') + r'" role="status">(.*?)</section>', body, re.S)
    return found[1] if found else None


def heading(box):
    return words(re.search(r'<h2>(.*?)</h2>', box, re.S)[1])


def gains(box):
    return [(words(number), words(word)) for number, word in re.findall(r'<b class="rz-gain-number">(.*?)</b> <span class="rz-gain-words">(.*?)</span>', box, re.S)]


def ways(body):
    """The buttons and links of the page's next ways: (address, words, gold, key)."""
    found = []
    for block in re.findall(r'<div class="rz-next rz-next-ways">(.*?)</div>', body, re.S):
        for tag in re.findall(r'(<a class="[^"]*"[^>]*>.*?</a>|<form method="POST"[^>]*>.*?</form>)', block, re.S):
            address = re.search(r'(?:href|action)="([^"]+)"', tag)[1]
            key = re.search(r'(?:accesskey|data-rz-key)="(.)"', tag)
            said = words(keyless(re.sub(r'<input[^>]*>', '', tag)))
            found.append((html.unescape(address), said, 'rz-button-primary' in tag, key[1] if key else ''))
    return found


def buttons(body):
    """The fight's buttons by their group: (words, key)."""
    found = {}
    bar = re.search(r'<div class="rz-fightbar">(.*?)</div>', body, re.S)
    if bar:
        found['bar'] = [(words(keyless(face)), (re.search(r'data-rz-key="(.)"', tag) or [None, ''])[1])
                        for tag, face in re.findall(r'(<button[^>]*>)(.*?)</button>', bar[1], re.S)]
    for group in re.findall(r'<section class="rz-battle-group rz-battle-group-(\w+)"[^>]*>(.*?)</section>', body, re.S):
        found[group[0]] = [(words(keyless(face)), (re.search(r'data-rz-key="(.)"', tag) or [None, ''])[1])
                           for tag, face in re.findall(r'(<button[^>]*>)(.*?)</button>', group[1], re.S)]
    return found


def tale(body):
    """The paragraphs of the page's tales, in order."""
    return [words(p) for block in re.findall(r'<div class="rz-tale[^"]*">(.*?)</div>', body, re.S) for p in re.findall(r'<p>(.*?)</p>', block, re.S)]


class DragonPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page',
                  'form', 'actions', 'everything', 'older_template', 'journey', 'stored_fight', 'foe', 'foes', 'change_foe'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.second = ROOT / 'modules' / (FIXTURE + '.php')
        php = '[' + ','.join(f"'{k}'=>'{v}'" for k, v in COUNTED.items()) + ']'
        with cls.second.open('x') as file:
            file.write(MODULE.replace('COUNTED', php).replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in HOOKS:
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        cls.clockrows = cls.query("SELECT setting,value FROM settings WHERE setting IN ('game_epoch','gameoffsetseconds')")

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
        for name, value in SETTINGS.items():
            self.setting(name, value)
        self.setting('fixture_dragon_does', '')
        self.setting('fixture_dragon_seed', 1)
        self.clear_hooks()

    def tearDown(self):
        for row in self.clockrows:
            self.setting(row['setting'], row['value'])
        self.query("DELETE FROM settings WHERE setting LIKE 'fxr%' OR setting LIKE 'fixture_dragon%'")
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_dragon_does', ' '.join(what))

    def seed(self, number):
        self.setting('fixture_dragon_seed', number)

    def clear_hooks(self):
        self.query("DELETE FROM settings WHERE setting LIKE 'fxr%'")

    def ran(self):
        names = {v: k for k, v in COUNTED.items()}
        return {names[row['setting'][len('fxr_'):]]: int(row['value']) for row in self.query("SELECT setting,value FROM settings WHERE setting LIKE 'fxr%'")}

    def hero(self, login, specialty='MP', prefs=(), **fields):
        """A level 15 player with the dragon not yet sought, a thief's or a dark artist's abilities where asked."""
        values = dict(level=15, hitpoints=5000, maxhitpoints=5000, attack=40, defense=40, dragonkills=0, dragonpoints='a:0:{}', seendragon=0, location='Romar',
                      specialty=specialty, gold=120, gems=18, charm=10, experience=42000, name=login, title='')
        extra = [(SPECIALTIES[specialty], name, 9) for name in ('skill', 'uses')] if specialty != 'MP' else []
        return self.player(login, prefs=[*extra, *prefs], **{**values, **fields})

    def get(self, client, address, title=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, title)

    def press(self, client, body, address, status=200, title=None, **values):
        request = self.form(body, address, **values)
        return request, self.page(client.request(*request), status, title)

    def allowed(self, client):
        stored = self.row(client)['allowednavs']
        return {re.sub(r'[?&]c=[0-9-]+\Z', '', address) for address in self.read(stored)}

    def cave(self, client):
        """The cave, by the forest's button: the forest's page, then its "Seek Out the Green Dragon"."""
        forest = self.get(client, 'forest.php', 'The Forest')
        self.clear_hooks()
        return self.press(client, forest, 'forest.php?op=dragon', title="The Dragon's Cave")[1]

    def fighting(self, client, health=None, **fields):
        """A stored fight with the dragon: its page."""
        foe = dict(DRAGONFOE, **({'creaturehealth': health} if health is not None else {}))
        self.put(client.acctid, badguy=self.serialized({'enemies': [foe], 'options': {'type': 'dragon', 'maxattacks': 4, 'didsurprise': 1, 'dragonEncounter': ENCOUNTER}}), **fields)
        return self.get(client, FIGHT, 'The Green Dragon!')

    def fallen(self, client, flawless=False, **fields):
        """The dragon slain and waiting: her fall's page."""
        kills = int(fields.get('dragonkills', self.row(client)['dragonkills']))
        self.put(client.acctid, badguy=self.serialized({'dragonVictory': flawless, 'dragonkills': kills, 'dragonEncounter': ENCOUNTER}), **fields)
        return self.get(client, FALL, 'The Green Dragon!')

    def speech(self, client, flawless=False, **fields):
        """What she says, by "Go Closer": the page."""
        body = self.fallen(client, flawless, **fields)
        return self.press(client, body, FALL, title='Victory!')[1]

    def together(self, client, request):
        """The same press twice at once: the two answers."""
        answers = []
        def send():
            answers.append(client.request(*request))
        threads = [threading.Thread(target=send) for _ in range(2)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(timeout=60)
        return sorted(answers, key=lambda found: found[0])

    # Her cave ---------------------------------------------------------------------------------------------------------

    CAVE_STORY = ['You approach the blackened entrance of a cave deep in the forest, though the trees are scorched to stumps',
                  'A thin tendril of smoke escapes', 'The mouth of the cave lies up a dozen feet', 'Stalactites and stalagmites near the entrance',
                  'You cautiously approach the entrance of the cave', 'The sound starts again, and stops again in a regular rhythm.',
                  "You clamber up the debris pile leading to the mouth of the cave", 'Every instinct in your body wants to run', 'What do you do?']

    def test_the_cave_is_its_story_and_two_presses(self):
        for charm, price in ((0, ''), (1, '1 charm'), (40, '1 charm')):
            with self.subTest(charm=charm):
                me = self.hero(f'CaveCharm{charm}', charm=charm)
                body = self.cave(me)
                text_ = shown(body)
                places = [text_.index(line) for line in self.CAVE_STORY]
                self.assertEqual(sorted(places), places)
                self.assertNotIn('class="colLtRed"', content(body))
                self.assertNotIn('rz-wayout', body)
                self.assertNotIn('class="rz-nav"', body)
                bar = re.search(r'<div class="rz-fightbar rz-cavebar">(.*?)</div>', body, re.S)[1]
                self.assertLess(text_.index('What do you do?'), text_.index('Enter the Cave'))
                faces = [words(keyless(face)) for face in re.findall(r'<button[^>]*>(.*?)</button>', bar, re.S)]
                self.assertEqual(['Enter the Cave', ('Run Away Like a Baby ' + price).strip()], faces)
                self.assertEqual(['E', 'R'], re.findall(r'data-rz-key="(.)"', bar))
                self.assertEqual(1, bar.count('rz-button-primary'))
                self.assertIn('aria-label="' + ('Run Away Like a Baby, 1 charm' if price else 'Run Away Like a Baby') + '"', bar)
                self.assertEqual(['dragon.php?op=begin', 'inn.php?op=fleedragon'], [html.unescape(a) for a in re.findall(r'action="([^"]+)"', bar)])
                allowed = self.allowed(me)
                self.assertEqual(set(), {'dragon.php', 'dragon.php?op=begin', 'inn.php?op=fleedragon'} - allowed)
                self.assertEqual(set(), {'forest.php', 'village.php', 'forest.php?op=search'} & allowed)
                self.assertEqual(('1', '', str(charm)), tuple(self.row(me)[k] for k in ('seendragon', 'badguy', 'charm')))
                self.assertEqual((1, 1), (self.ran().get('header-forest'), self.ran().get('footer-forest')))

    def test_the_partner_keeps_the_hosts_name_and_colors(self):
        named = '`%Vi<b>"o"</b> 100% `@green\''
        self.setting('barmaid', named)
        me = self.hero('CavePartner', sex=0)
        body = self.cave(me)
        self.assertIn('Vi&lt;b&gt;&quot;o&quot;&lt;/b&gt; 100% </span><span class=\'colLtGreen\'>green\'</span>', content(body))
        self.assertNotIn('<b>"o"</b>', body)

    def test_the_cave_entered_fled_and_reloaded(self):
        for login, drunk, fields in (('CaveEnter', 66, {}), ('CaveRun', 0, {'bufflist': None, 'companions': None, 'hashorse': 1})):
            with self.subTest(login=login):
                prefs = [('drinks', 'drunkeness', drunk)] if drunk else []
                me = self.hero(login, prefs=prefs)
                if fields:
                    buffs = {'blessing': {'name': 'Blessing', 'rounds': 20, 'atkmod': 1.1, 'survivenewday': 1, 'schema': 'module-x'}}
                    companions = {'Grizzled': {'name': 'Grizzled', 'hitpoints': 30, 'maxhitpoints': 30, 'attack': 3, 'defense': 3, 'abilities': {'fight': 1}}}
                    self.put(me.acctid, bufflist=self.serialized(buffs), companions=self.serialized(companions), hashorse=1)
                body = self.cave(me)
                # A reload of the cave: the forest's page again (the address is the search's), nothing spent twice.
                if login == 'CaveEnter':
                    _, fought = self.press(me, body, 'dragon.php?op=begin', title='The Green Dragon!')
                    self.assertNotEqual('', self.row(me)['badguy'])
                    self.assertIn('Fighting down every urge to flee', shown(fought))
                else:
                    charm = int(self.row(me)['charm'])
                    _, inn = self.press(me, body, 'inn.php?op=fleedragon')
                    self.assertEqual(str(charm - 1), self.row(me)['charm'])
                    self.assertIn('You pelt into the inn as if the Devil himself is at your heels.', shown(inn))
                    self.assertIn('You lose a charm point.', shown(inn))

    def test_the_gold_changed_before_the_press_and_the_refusal_leads_back_to_the_cave(self):
        me = self.hero('CaveGold')
        body = self.cave(me)
        request = self.form(body, 'dragon.php?op=begin')
        self.put(me.acctid, gold=121)
        before = self.row(me)['badguy']
        refused = self.page(me.request(*request), 409, 'Not Now')
        self.assertEqual(before, self.row(me)['badguy'])
        self.assertRegex(refused, r'href="dragon\.php[?"]')
        inside = self.get(me, 'dragon.php', 'The Green Dragon!')
        self.assertIn('Fighting down every urge to flee', shown(inside))
        self.assertIn('Confront the Green Dragon', shown(inside))
        _, fought = self.press(me, inside, 'dragon.php?op=begin', title='The Green Dragon!')
        self.assertNotEqual('', self.row(me)['badguy'])
        # The cave's inside without its story, as before.
        self.put(me.acctid, badguy='')
        bare = self.get(me, 'dragon.php?nointro=1', 'The Green Dragon!')
        self.assertNotIn('Fighting down', bare)

    def test_the_cave_shown_again_after_signing_in(self):
        me = self.hero('CaveAgain')
        left = self.cave(me)
        other, status, _ = self.sign_in('CaveAgain', fights.PASSWORD)
        self.assertEqual(303, status)
        other.acctid = me.acctid
        again = self.page(other.request('badnav.php'), 200, "The Dragon's Cave")
        self.assertEqual(shown(left), shown(again))
        # Her offer of the flight stays with the session that saw her, as before.
        _, refused = self.press(other, again, 'inn.php?op=fleedragon', status=409)
        self.assertIn('There is no dragon to run from.', shown(refused))
        again = self.page(other.request('badnav.php'), 200)
        other.acctid = me.acctid
        entry = self.cave_again(other, left)
        self.assertIn('Fighting down every urge to flee', shown(entry))

    def cave_again(self, client, left):
        """The cave's "Enter the Cave", by the kept copy the session was shown."""
        body = self.get(client, 'dragon.php', 'The Green Dragon!')
        return self.press(client, body, 'dragon.php?op=begin', title='The Green Dragon!')[1]

    def test_two_presses_at_once_act_once(self):
        me = self.hero('CaveTwice')
        body = self.cave(me)
        request = self.form(body, 'dragon.php?op=begin')
        first, second = self.together(me, request)
        self.assertEqual((200, 409), (first[0], second[0]))
        self.assertEqual(first[2].count('rz-battle'), second[2].count('rz-battle'))
        me = self.hero('CaveTwiceRun')
        body = self.cave(me)
        first, second = self.together(me, self.form(body, 'inn.php?op=fleedragon'))
        self.assertEqual((200, 409), (first[0], second[0]))
        self.assertEqual('9', self.row(me)['charm'])
        self.assertIn('You pelt into the inn', second[2])


    # Her fight --------------------------------------------------------------------------------------------------------

    INSIDE = ['Fighting down every urge to flee, you cautiously enter the cave entrance', 'Sadly, this is not to be the case']
    TAIL = "The creature's tail blocks the only exit to its lair!"

    def assertFightPage(self, body, begun):
        """A page of the fight: its forms, the tail line last, the cave's inside only on the first page."""
        text_ = shown(body)
        self.assertEqual(begun, self.INSIDE[0] in text_, text_[-600:])
        if begun:
            self.assertIn(self.INSIDE[1], text_)
        self.assertTrue(text_.endswith(self.TAIL), text_[-400:])
        self.assertEqual(1, text_.count(self.TAIL))
        found = buttons(body)
        self.assertEqual([('Fight', 'F')], found['bar'])
        self.assertNotIn('Run', [face for face, _ in found['bar']])
        self.assertNotIn('rz-wayout', body)
        self.assertNotIn('class="rz-nav"', body)
        self.assertNotIn('rz-main-fight', body)
        order = [body.index(mark) for mark in ('rz-fighters', 'rz-fightbar', 'rz-battle-group-special', 'rz-lair-exit') if mark in body]
        self.assertEqual(sorted(order), order)
        if begun:
            self.assertLess(body.index('rz-battle-group-special'), body.index(self.INSIDE[0][:20]))

    def test_the_fight_is_begun_with_her_first_blow_and_with_yours(self):
        seen = set()
        me = self.hero('BegunBoth', specialty='TS')
        for number in range(1, 60):
            self.seed(number)
            self.put(me.acctid, badguy='', seendragon=0, hitpoints=5000)
            cave = self.cave(me)
            _, first = self.press(me, cave, 'dragon.php?op=begin', title='The Green Dragon!')
            state = self.read(self.row(me)['badguy'])
            self.assertIn('enemies', state)
            said = shown(first)
            who = 'hers' if 'surprises you and gets the first round' in said else 'yours' if 'get the first attack' in said else None
            self.assertIsNotNone(who, said[:400])
            if who not in seen:
                seen.add(who)
                with self.subTest(who=who):
                    self.assertFightPage(first, True)
            if len(seen) == 2:
                break
        self.assertEqual({'hers', 'yours'}, seen)

    def test_a_round_a_reload_and_each_ability(self):
        for specialty, names in ABILITIES.items():
            me = self.hero('Ability' + specialty, specialty=specialty, prefs=[] if specialty != 'MP' else [])
            body = self.fighting(me, health=100000, hitpoints=5000, maxhitpoints=5000)
            self.assertFightPage(body, False)
            self.assertEqual([(name, str(key)) for key, name in enumerate(names, 1)], [(face.rsplit(' ', 2)[0] if face.endswith('use') or face.endswith('uses') else face, key) for face, key in buttons(body)['special']])
            _, page = self.press(me, body, FIGHT + '?op=fight')
            self.assertFightPage(page, False)
            reloaded = self.get(me, FIGHT, 'The Green Dragon!')
            self.assertFightPage(reloaded, False)
            for level, name in zip((1, 2, 3, 5), names):
                with self.subTest(specialty=specialty, ability=name):
                    for module, setting, value in ((SPECIALTIES[specialty], 'uses', 9), (SPECIALTIES[specialty], 'skill', 9)):
                        self.query('UPDATE module_userprefs SET value=? WHERE modulename=? AND setting=? AND userid=?', [str(value), module, setting, me.acctid])
                    body = self.fighting(me, health=100000, hitpoints=5000)
                    _, used = self.press(me, body, FIGHT + '?op=specialty', level=str(level))
                    left = self.query("SELECT value FROM module_userprefs WHERE modulename=? AND setting='uses' AND userid=?", [SPECIALTIES[specialty], me.acctid])[0]['value']
                    self.assertEqual(str(9 - level), left)
                    self.assertFightPage(used, False)

    def test_automatic_fighting_and_a_staff_members_buttons(self):
        self.setting('autofight', 1)
        self.setting('autofightfull', 1)
        me = self.hero('AutoFight', superuser=2048)
        body = self.fighting(me, health=100000)
        self.assertEqual([('For 5 Rounds', '5'), ('For 10 Rounds', '0'), ('Until End', 'U')], buttons(body)['auto'])
        self.assertEqual(['GOD MODE', 'Restart encounter'], [face for face, _ in buttons(body)['other']])
        _, page = self.press(me, body, FIGHT + '?op=fight', auto='five')
        self.assertFightPage(page, False)
        _, again = self.press(me, page, FIGHT + '?op=restart')
        self.assertFightPage(again, True)
        self.change_foe(me, creaturehealth=1)
        again = self.get(me, FIGHT, 'The Green Dragon!')
        _, slain = self.press(me, again, FIGHT + '?op=godmode')
        self.assertIn('You Have Slain the Green Dragon!', shown(slain))

    def test_a_fight_stored_before_this_task_goes_on(self):
        me = self.hero('StoredFight')
        self.put(me.acctid, badguy=STORED_FIGHT)
        body = self.get(me, FIGHT, 'The Green Dragon!')
        self.assertFightPage(body, False)
        _, page = self.press(me, body, FIGHT + '?op=fight')
        self.assertFightPage(page, False)

    # Her fall, and yours ----------------------------------------------------------------------------------------------

    def slay(self, client, flawless, both=False):
        """The dragon's last blow: by you, or by a shield that takes both."""
        fields = {}
        if both:
            buffs = {'shield': {'name': 'Shield', 'rounds': 20, 'damageshield': 100, 'survivenewday': 1, 'schema': 'module-tests'}}
            fields = {'bufflist': self.serialized(buffs), 'hitpoints': 1, 'defense': 1, 'attack': 1}
        for number in range(1, 80):
            self.seed(number)
            body = self.fighting(client, health=1, **fields)
            if not flawless:
                self.change_foe(client, diddamage=1)
                body = self.get(client, FIGHT, 'The Green Dragon!')
            _, page = self.press(client, body, FIGHT + '?op=fight')
            stored = self.row(client)['badguy']
            if stored and 'dragonVictory' in stored and self.read(stored)['dragonVictory'] is flawless:
                if not both or int(self.row(client)['hitpoints']) <= 1 and self.row(client)['alive'] == '1':
                    return page
            self.put(client.acctid, badguy='', hitpoints=5000, alive=1, gold=120)
        self.fail('no seed slays her so')

    def assertFall(self, body):
        box = answer(body)
        self.assertEqual('You Have Slain the Green Dragon!', heading(box))
        self.assertEqual(['With a mighty final blow, The Green Dragon lets out a tremendous bellow and falls at your feet, dead at last.',
                          'All across the land, people rejoice!'], [words(p) for p in re.findall(r'<p>(.*?)</p>', box, re.S)])
        self.assertNotIn('class="col', box)
        self.assertEqual([(FALL, 'Go Closer', True, 'C')], ways(body))
        self.assertNotIn('Continue', shown(body))
        self.assertNotIn('class="rz-nav"', body)
        self.assertIn(FALL, self.allowed_of[id(self)])

    def test_her_fall_by_your_blow_or_both_flawless_or_not(self):
        for login, flawless, both in (('FallClean', True, False), ('FallHurt', False, False), ('FallBoth', False, True)):
            with self.subTest(login=login):
                me = self.hero(login)
                page = self.slay(me, flawless, both)
                self.allowed_of = {id(self): self.allowed(me)}
                self.assertFall(page)
                # She has fallen, and you have not (maintenance task 83).
                yours, hers = fights.cards(page)
                self.assertEqual([], yours['state'])
                self.assertNotIn('DEAD', yours['hp'])
                self.assertEqual(['rz-fighter-down'], hers['state'])
                self.assertLess(page.index('rz-answer'), page.index('rz-battle-log'))
                self.assertLess(page.index('Go Closer'), page.index('rz-battle-log'))
                reloaded = self.get(me, FALL, 'The Green Dragon!')
                self.assertFall(reloaded)
                self.assertNotIn('rz-battle-log', reloaded)
                # "Go Closer" is one press, once.
                request, spoken = self.press(me, reloaded, FALL, title='Victory!')
                self.assertEqual('1', self.row(me)['dragonkills'])
                repeated = self.page(me.request(*request), 409, 'Victory!')
                self.assertEqual('1', self.row(me)['dragonkills'])

    def test_a_blow_that_takes_you_both_is_a_win(self):
        """Your shield kills her as her blow kills you: her fall is the answer, and your card says what is left, not that you fell
        (maintenance task 83)."""
        me = self.hero('BothFall')
        shield = self.serialized({'shield': {'name': 'Shield', 'rounds': 20, 'damageshield': 100, 'survivenewday': 1, 'schema': 'module-tests'}})
        for number in range(1, 80):
            self.seed(number)
            body = self.fighting(me, health=1, bufflist=shield, hitpoints=1, defense=1, attack=1, alive=1)
            _, page = self.press(me, body, FIGHT + '?op=fight')
            row = self.row(me)
            if row['alive'] == '0' and 'dragonVictory' in row['badguy']:
                break
            self.put(me.acctid, badguy='', hitpoints=5000, alive=1)
        else:
            self.fail('no seed takes both')
        self.allowed_of = {id(self): self.allowed(me)}
        self.assertFall(page)
        yours, hers = fights.cards(page)
        self.assertEqual(('0 / 5000', [], 'lost', '0'), (yours['hp'], yours['state'], yours['change'], yours['fill']))
        self.assertEqual(['rz-fighter-down'], hers['state'])

    def lose(self, client, gold):
        for number in range(1, 80):
            self.seed(number)
            body = self.fighting(client, health=100000, hitpoints=1, gold=gold, alive=1, defense=1)
            _, page = self.press(client, body, FIGHT + '?op=fight')
            if self.row(client)['alive'] == '0':
                return page
        self.fail('no seed slays you')

    def test_your_loss_with_gold_and_with_none(self):
        for login, gold in (('LossGold', 120), ('LossPoor', 0)):
            with self.subTest(gold=gold):
                me = self.hero(login, experience=42000)
                news = len(self.query('SELECT newsid FROM news'))
                page = self.lose(me, gold)
                row = self.row(me)
                self.assertEqual(('0', '0', '0', '', '42000'), tuple(row[k] for k in ('alive', 'gold', 'hitpoints', 'badguy', 'experience')))
                box = answer(page, lost=True)
                self.assertEqual('You Have Been Slain by The Green Dragon', heading(box))
                told = words(box)
                for line in ('You have been slain by The Green Dragon!!!', 'All gold on hand has been lost!', 'You may begin fighting again tomorrow.'):
                    self.assertIn(line, told)
                self.assertRegex(told, r"That's in (\d+h )?\d+m\.")
                # In the text color, but for the line with her name (maintenance task 83).
                self.assertEqual([('All gold on hand has been lost!', None, False)], fights.runs(page, 'All gold on hand has been lost!'))
                left = re.search(r"That's in .*?m\.", told)[0]
                self.assertEqual([('You may begin fighting again tomorrow. ' + left, None, False)], fights.runs(page, 'You may begin fighting again tomorrow.'))
                yours, hers = fights.cards(page)
                self.assertEqual(('0 / 5000 · DEAD', ['rz-fighter-down'], 'lost', '0', '1'), (yours['hp'], yours['state'], yours['change'], yours['fill'], yours['was']))
                self.assertEqual([], hers['state'])
                self.assertEqual([('\u2212120', 'gold')] if gold else [], gains(box))
                self.assertEqual([('shades.php', 'Go to the Land of the Shades Earn favor while you wait', True, 'L'),
                                  ('news.php', 'Daily News', False, 'D')], ways(page))
                self.assertNotIn('class="rz-nav"', page)
                self.assertNotIn(self.TAIL, shown(page))
                self.assertEqual(news + 1, len(self.query('SELECT newsid FROM news')))


    # What she says ----------------------------------------------------------------------------------------------------

    SPEECH = ['Before you, the great dragon lies immobile', '"Why have you come here mortal?', '"Why do you tell me this?', '"Pray tell oh mighty beast!"',
              'The great beast pauses, gathering the last of its energy.', 'Realizing that already the edges of your vision', 'As your vision winks out',
              'You wake up in the midst of some trees.']

    def assertSpeech(self, client, page, kills, flawless, gems_before, name_before, kept=('your 18 gems',)):
        row = self.row(client)
        self.assertEqual((str(kills), '', '1'), tuple(row[k] for k in ('dragonkills', 'badguy', 'slaydragon')))
        text_ = shown(page)
        places = [text_.index(line) for line in self.SPEECH]
        self.assertEqual(sorted(places), places)
        paragraphs = tale(page)
        self.assertGreaterEqual(len(paragraphs), 8, paragraphs)
        self.assertNotIn('class="col', content(page).split('<section')[0])
        flawless_line = "You fall forward, and remember at the last moment that you at least managed to grab some of the dragon's treasure"
        self.assertEqual(flawless, flawless_line in text_)
        self.assertEqual(flawless, '<p class="rz-flawless">~~ Flawless Fight ~~</p>' in page)
        box = answer(page)
        name = re.sub('`.', '', row['name'])
        self.assertEqual(f'You Are Now Known as {name}!', heading(box))
        times = 'time' if kills == 1 else 'times'
        told = words(box)
        self.assertIn(f"Because you have slain the dragon {kills} {times}, you start with some extras. You also keep additional permanent hitpoints you've earned.", told)
        self.assertIn('You gain FIVE charm points for having defeated the dragon!', told)
        self.assertNotIn('You start again at level 1', text_)
        self.assertNotIn('You are now known as', text_)
        gems = int(row['gems']) - gems_before
        wanted = [('1', 'dragon point'), (format(int(row['maxhitpoints']), ','), 'hit points'), (format(int(row['gold']), ','), 'gold to start'), ('+5', 'charm')]
        if gems:
            wanted.append((f'+{gems}', 'gem' if gems == 1 else 'gems'))
        self.assertEqual(wanted, gains(box))
        keep = re.search(r'<p class="rz-keep">(.*?)</p>', box, re.S)
        sentence = None
        if kept:
            sentence = 'You keep ' + (kept[0] if len(kept) == 1 else ', '.join(kept[:-1]) + ' and ' + kept[-1]) + '.'
        self.assertEqual(sentence, words(keep[1]) if keep else None)
        self.assertEqual([('news.php', 'It Is a New Day', True, 'I')], ways(page))
        self.assertNotIn('class="rz-nav"', page)
        self.assertIn('news.php', self.allowed(client))

    def test_what_she_says_after_each_kill(self):
        for kills, flawless in ((1, False), (2, True), (8, False), (40, True)):
            with self.subTest(kills=kills, flawless=flawless):
                login = f'Speech{kills}'
                me = self.hero(login, dragonkills=kills - 1, dragonpoints=self.serialized(['ff'] * (kills - 1)), gems=18, charm=10, gold=4000)
                self.clear_hooks()
                page = self.speech(me, flawless, dragonkills=kills - 1)
                self.assertSpeech(me, page, kills, flawless, 18, login)
                row = self.row(me)
                start = min(300, 50 + 50 * kills) + (150 if flawless else 0)
                extra = max(0, min(10, kills - 7)) if 50 + 50 * kills > 300 else 0
                self.assertEqual((start, 18 + extra + (1 if flawless else 0), 15), (int(row['gold']), int(row['gems']), int(row['charm'])))
                ran = self.ran()
                self.assertEqual({'hprecalc': 1, 'dk-preserve': 1, 'dragonkilltext': 1, 'dragonkill': 1},
                                 {k: v for k, v in ran.items() if k in ('hprecalc', 'dk-preserve', 'dragonkilltext', 'dragonkill')})

    def test_what_she_says_with_a_mount_a_clan_and_a_hat(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='haberdasher'")
        for name, value in (('losepercent', 50), ('lowesthat', 1000), ('sizebase', 1.1)):
            self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('haberdasher',?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)", [name, str(value)])
        self.query("INSERT INTO clans (clanname,clanshort) VALUES ('The Hatters','HAT')")
        clanid = self.query("SELECT clanid FROM clans WHERE clanshort='HAT'")[0]['clanid']
        try:
            for login, fields, hat, kept in (('HatAll', {'hashorse': 1, 'clanid': clanid, 'clanrank': 10}, 5000, ('your 18 gems', 'your mount', 'your clan')),
                                             ('HatApplicant', {'clanid': clanid, 'clanrank': 0}, 1500, ('your 18 gems',)),
                                             ('HatNothing', {'gems': 0}, 0, ()),
                                             ('HatOneGem', {'gems': 1, 'hashorse': 1}, 0, ('your gem', 'your mount'))):
                with self.subTest(login=login):
                    prefs = [('haberdasher', 'hatgold', hat)] if hat else []
                    me = self.hero(login, prefs=prefs, **fields)
                    gems = int(self.row(me)['gems'])
                    page = self.speech(me)
                    self.assertSpeech(me, page, 1, False, gems, login, kept=kept)
                    text_ = shown(page)
                    self.assertEqual(hat >= 5000, 'You find a hat nearby, somewhat burnt, but still wearable.' in text_)
                    self.assertEqual(0 < hat < 5000, "You find a hat nearby, but it's too badly burnt to be worth wearing." in text_)
                    if hat:
                        self.assertLess(text_.index('You find a hat nearby'), text_.index('You Are Now Known as'))
        finally:
            self.query('UPDATE accounts SET clanid=0 WHERE clanid=?', [clanid])
            self.query('DELETE FROM clans WHERE clanid=?', [clanid])

    def test_a_kill_leaves_no_marks_and_the_dark_horse_lets_him_out(self):
        """The kill put each column it resets back to the default as DESCRIBE reports it, so a text column's empty default went in as
        two quotes, and the Dark Horse Tavern would not let the slayer out again (maintenance task 93). A whole kill, his new day, his
        mount's way to the tavern, the old man and the door."""
        import test_tavern_pages_http as tavern  # that file imports from this one at its top
        self.query('UPDATE modules SET active=1 WHERE modulename IN (' + ','.join('?' * len(tavern.GAMES)) + ')', tavern.GAMES)
        buff = self.serialized({'name': 'Pony', 'rounds': 20, 'atkmod': 1.1, 'schema': 'mounts'})
        self.query("INSERT INTO mounts (mountname,mountcategory,mountactive,mountbuff) VALUES ('Grey Pony','Fixture',1,?)", [buff])
        mount = self.query('SELECT MAX(mountid) i FROM mounts')[0]['i']
        try:
            self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('darkhorse','mounts','findtavern',?,'1')", [mount])
            me = self.hero('SlayerAtTheHorse', hashorse=mount)
            self.press(me, self.slay(me, False), FALL, title='Victory!')
            row = self.row(me)
            self.assertEqual(('1', '', '', ''), (row['dragonkills'], row['specialmisc'], row['specialinc'], row['badguy']))
            self.assertEqual([], [column for column, value in row.items() if value is not None and ("''" in value or "\\'\\'" in value)])

            # "It Is a New Day": the point he earned, the race and the specialty the kill asks him for again, and a day that is due.
            self.put(me.acctid, lastnewday='')
            status, headers, _ = me.request('news.php')
            self.assertEqual('newday.php', headers['Location'], status)
            body = self.page(me.request('newday.php'), 200, 'Dragon Points')
            for choice in ({'allocation': 'single', 'type': 'hp'}, {'onboarding': 'race', 'setrace': 'Human'}, {'onboarding': 'specialty', 'setspecialty': 'MP'}):
                status, headers, _ = me.request(*self.form(body, 'newday.php?continue=1', **choice))
                self.assertEqual((303, 'newday.php'), (status, headers['Location']), choice)
                body = self.page(me.request('newday.php'))
            self.assertEqual(('1', 'Human', 'MP'), tuple(self.row(me)[k] for k in ('age', 'race', 'specialty')))

            ride = 'runmodule.php?module=darkhorse&op=enter'
            _, room = self.press(me, self.get(me, 'forest.php', 'The Forest'), ride, title=tavern.TAVERN)
            oldman = self.page(me.request(tavern.doors(room)[0][0]), 200, 'The Old Man')
            self.assertEqual(['Dice', 'Five Sixes', 'Stones'], sorted(game[0] for game in tavern.games(oldman)))
            self.assertGreater(int(self.row(me)['gold']), 0)
            room = self.get(me, 'forest.php?op=tavern', tavern.TAVERN)
            _, out = self.press(me, room, 'forest.php?op=leave', title='The Forest')
            self.assertEqual('The Mist Clears', heading(answer(out)))
            self.assertEqual(('', ''), (self.row(me)['specialinc'], self.row(me)['specialmisc']))
        finally:
            self.query("DELETE FROM module_objprefs WHERE modulename='darkhorse' AND objtype='mounts' AND objid=?", [mount])
            self.query('DELETE FROM mounts WHERE mountid=?', [mount])

    def test_a_title_too_long_for_the_name_keeps_the_old_name(self):
        name = 'Longname' + 'x' * 50
        me = self.hero('LongTitle', name=name)
        page = self.speech(me)
        self.assertEqual(name, self.row(me)['name'])
        self.assertEqual(f'You Are Now Known as {name}!', heading(answer(page)))

    def test_a_hosts_name_with_colors_html_and_a_percent_in_it(self):
        me = self.hero('HostName', name='`@Ha<b>"%s"`0')
        page = self.speech(me)
        self.assertIn('Ha&lt;b&gt;&quot;%s&quot;!</h2>', answer(page))
        self.assertNotIn('<b>"', content(page))

    def test_a_hosts_village_name_holds_on_the_way_out_of_the_cave_and_after_a_kill(self):
        named = '`@V<b>"%s"`0'
        self.setting('villagename', named)
        runner = self.hero('VillageRun', charm=3)
        _, inn = self.press(runner, self.cave(runner), 'inn.php?op=fleedragon')
        self.assertEqual(named, self.row(runner)['location'])
        self.assertNotIn('<b>"', content(inn))
        slayer = self.hero('VillageSlay')
        page = self.speech(slayer)
        self.assertEqual(named, self.row(slayer)['location'])
        self.assertNotIn('<b>"', content(page))

    def test_a_module_speaks_in_the_reset_and_changes_the_account_after_it(self):
        self.does('speaks', 'mutters', 'gives')
        me = self.hero('SpeechModule', gems=18, charm=10)
        self.clear_hooks()
        page = self.speech(me)
        text_ = shown(page)
        self.assertLess(text_.index('As your vision winks out'), text_.index("The fixture's hprecalc line."))
        self.assertLess(text_.index("The fixture's hprecalc line."), text_.index('You wake up in the midst'))
        self.assertLess(text_.index('You wake up in the midst'), text_.index("The fixture's dragonkilltext line."))
        self.assertLess(text_.index("The fixture's dragonkilltext line."), text_.index('You Are Now Known as'))
        box = answer(page)
        self.assertIn('The fixture gives you 2 gems.', words(box))
        row = self.row(me)
        self.assertEqual(('20', '16'), (row['gems'], row['charm']))
        self.assertIn(('+2', 'gems'), gains(box))
        self.assertIn(('+6', 'charm'), gains(box))
        self.assertIn((format(int(row['maxhitpoints']), ','), 'hit points'), gains(box))
        self.assertIn('You keep your 18 gems.', words(box))


    # Dragon Points ----------------------------------------------------------------------------------------------------

    KINDS = ['+5 Hit Points', '+1 Forest Fight', '+1 Attack', '+1 Defense']
    PAGE = 'newday.php'
    SPEND = 'newday.php?continue=1'

    def pointer(self, login, kills, points=(), **fields):
        """A player who has slain the dragon `kills` times and spent `points`, with no race or specialty yet."""
        values = dict(dragonkills=kills, dragonpoints=self.serialized(list(points)), race='Horrible Gelatinous Blob', specialty='', level=1,
                      hitpoints=32, maxhitpoints=32, attack=5, defense=1, gold=300, gems=18, lastnewday=self.today)
        client = self.player(login)
        self.put(client.acctid, **{**values, **fields})
        return client

    def points(self, body):
        """The rows: (name, lines, the control's kind, what it sends or holds)."""
        found = []
        for row in re.findall(r'<li class="rz-ware[^"]*">(.*?)</li>', body, re.S):
            name = words(re.search(r'<b>(.*?)</b>', row, re.S)[1])
            line = re.search(r'<span id="dk-[a-z0-9_]+-about">(.*?)</span>', row, re.S)[1]
            choose = re.search(r'name="type" value="([^"]+)".*?<button[^>]* aria-label="([^"]*)"', row, re.S)
            number = re.search(r'<input class="rz-point-set" id="dk-[a-z0-9_]+" name="([^"]+)" type="number" min="0" max="(\d+)" step="1" value="([^"]*)" required', row)
            control = ('choose', choose[1], html.unescape(choose[2])) if choose else ('number', number[1], number[3]) if number else ('none', '', '')
            found.append((name, [words(part) for part in line.split('<br>')], control))
        return found

    def bulk(self, body, **counts):
        action, part = re.search(r'<form id="dkForm" method="POST" action="([^"]+)"[^>]*>(.*?)</form>', body, re.S).group(1, 2)
        fields = {name: html.unescape(found) for name, found in re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', part)}
        self.assertEqual('bulk', fields['allocation'])
        return html.unescape(action), {**fields, **{key: str(value) for key, value in counts.items()}}

    def spend(self, client, request):
        """A good press: a 303 to newday.php, then the page it leads to."""
        status, headers, body = client.request(*request)
        self.assertEqual((303, self.PAGE, ''), (status, headers['Location'], body))
        return self.page(client.request(headers['Location']))

    def stored(self, client):
        row = self.row(client)
        return (self.read(row['dragonpoints']), int(row['maxhitpoints']), int(row['attack']), int(row['defense']))

    def test_one_point_is_one_press_and_the_next_question_has_the_words_on_top(self):
        for kind, expected in (('hp', (['ff', 'ff', 'hp'], 37, 5, 1)), ('ff', (['ff', 'ff', 'ff'], 32, 5, 1)),
                               ('at', (['ff', 'ff', 'at'], 32, 6, 1)), ('de', (['ff', 'ff', 'de'], 32, 5, 2))):
            with self.subTest(kind=kind):
                me = self.pointer('One' + kind, 3, ['ff', 'ff'])
                body = self.get(me, self.PAGE, 'Dragon Points')
                self.assertIn('You have 1 dragon point to spend. You earn one each time you slay the dragon, and what you choose is permanent.', shown(body))
                self.assertIn('<b>1 dragon point</b>', body)
                rows = self.points(body)
                self.assertEqual(self.KINDS, [name for name, _, _ in rows])
                self.assertEqual([['32 becomes 37', 'Not chosen yet'], ['Every day, from today', 'Chosen 2 times before'],
                                  ['5 becomes 6', 'Not chosen yet'], ['1 becomes 2', 'Not chosen yet']], [lines for _, lines, _ in rows])
                self.assertEqual([('choose', t, f'Choose {n}, 1 dragon point') for t, n in zip(('hp', 'ff', 'at', 'de'), self.KINDS)], [c for _, _, c in rows])
                self.assertNotIn('rz-wayout', body)
                self.assertNotIn('class="rz-nav"', body)
                request = self.form(body, self.SPEND, allocation='single', type=kind)
                page = self.spend(me, request)
                self.assertEqual(expected, self.stored(me))
                self.assertIn('Your Dragon Points have been allocated permanently.', words(re.search(r'<p class="rz-donenote" role="status">(.*?)</p>', page)[1]))
                self.assertIn('<h1 class="rz-title">Choose Your Race</h1>', page)
                # The same form again gets the same way on; another row's does nothing.
                status, headers, _ = me.request(*request)
                self.assertEqual((303, self.PAGE), (status, headers['Location']))
                self.assertEqual(expected, self.stored(me))
                other = (request[0], {**request[1], 'type': 'at' if kind != 'at' else 'de'})
                self.assertEqual(409, me.request(*other)[0])
                self.assertEqual(expected, self.stored(me))

    def test_chosen_once_and_one_press_twice_at_once(self):
        me = self.pointer('OneOnce', 2, ['hp'])
        body = self.get(me, self.PAGE, 'Dragon Points')
        self.assertEqual(['32 becomes 37', 'Chosen once before'], self.points(body)[0][1])
        request = self.form(body, self.SPEND, allocation='single', type='at')
        first, second = self.together(me, request)
        self.assertEqual((303, 303), (first[0], second[0]))
        self.assertEqual((['hp', 'at'], 32, 6, 1), self.stored(me))

    def test_several_points_are_numbers_spent_together(self):
        for kills, spent, counts, expected in ((2, [], {'hp': 1, 'ff': 1}, (['ff', 'hp'], 37, 5, 1)),
                                                (9, ['at'], {'hp': 2, 'ff': 2, 'at': 2, 'de': 2}, (['at', 'at', 'at', 'de', 'de', 'ff', 'ff', 'hp', 'hp'], 42, 7, 3))):
            unspent = kills - len(spent)
            with self.subTest(unspent=unspent):
                me = self.pointer(f'Bulk{unspent}', kills, spent)
                body = self.get(me, self.PAGE, 'Dragon Points')
                self.assertIn(f'You have {unspent} dragon points to spend.', shown(body))
                self.assertEqual([('number', t, '0') for t in ('hp', 'ff', 'at', 'de')], [c for _, _, c in self.points(body)])
                self.assertIn(f'data-rz-points-left="{unspent}"', body)
                self.assertIn(f'data-rz-points-done="All {unspent} placed. They are spent together."', body)
                self.assertIn(f'>Spend {unspent} Points</button><span class="rz-hint" id="amtLeft" aria-live="polite">They are spent together.</span>', body)
                self.assertNotIn('type="reset"', body)
                request = self.bulk(body, **{'hp': 0, 'ff': 0, 'at': 0, 'de': 0, **counts})
                page = self.spend(me, request)
                self.assertEqual(sorted(expected[0]), sorted(self.stored(me)[0]))
                self.assertEqual(expected[1:], self.stored(me)[1:])
                self.assertIn('rz-donenote', page)
                self.assertEqual(303, me.request(*request)[0])
                self.assertEqual(expected[1:], self.stored(me)[1:])

    def test_a_total_that_is_wrong_brings_the_form_back_as_sent(self):
        me = self.pointer('Totals', 4)
        for counts, placed in (({'hp': 2, 'ff': 0, 'at': 0, 'de': 0}, 2), ({'hp': 2, 'ff': 2, 'at': 1, 'de': 0}, 5),
                               ({'hp': 0, 'ff': 0, 'at': 0, 'de': 0}, 0)):
            with self.subTest(placed=placed):
                body = self.get(me, self.PAGE, 'Dragon Points')
                before = self.stored(me)
                status, _, again = me.request(*self.bulk(body, **counts))
                again = self.page((status, None, again), 400, 'Dragon Points')
                self.assertEqual(f'You placed {placed} of your 4 points. Nothing was changed.',
                                 words(re.search(r'<div class="rz-refused" role="alert">(.*?)</div>', again, re.S)[1]))
                self.assertLess(again.index('rz-refused'), again.index('You have'))
                self.assertEqual([str(counts[k]) for k in ('hp', 'ff', 'at', 'de')], [c[2] for _, _, c in self.points(again)])
                self.assertEqual(before, self.stored(me))
        # The form that came back works.
        page = self.spend(me, self.bulk(again, hp=4, ff=0, at=0, de=0))
        self.assertEqual(52, self.stored(me)[1])

    def test_any_other_bad_form_is_refused_as_before(self):
        me = self.pointer('BadForm', 4)
        for change in ({'hp': '-1'}, {'hp': '1.5'}, {'hp': ''}, {'extra': '1'}, {'allocation': 'single'}):
            with self.subTest(change=change):
                body = self.get(me, self.PAGE, 'Dragon Points')
                action, fields = self.bulk(body, hp=4, ff=0, at=0, de=0)
                status, _, refused = me.request(action, {**fields, **change})
                self.assertEqual(400, status)
                self.assertIn('Invalid Dragon Point allocation. Nothing was changed.', shown(self.page((status, None, refused), 400, 'Not Now')))
                self.assertRegex(refused, r'href="newday\.php[?"]')
                self.assertEqual(([], 32, 5, 1), self.stored(me))

    def test_a_modules_kinds_and_labels(self):
        self.does('extra', 'rename')
        self.setting('fixture_dragon_label', '`@Stouter <b>"%s" 100%`0')
        me = self.pointer('Kinds', 3, ['extra', 'ghost'])
        body = self.get(me, self.PAGE, 'Dragon Points')
        rows = self.points(body)
        self.assertEqual(['Stouter <b>"%s" 100%', '+1 Forest Fight', '+1 Attack', '+1 Defense', 'Stouter <b>"%s" 100%',
                          'Unknown Spends (contact an admin to investigate!)'], [name for name, _, _ in rows])
        self.assertNotIn('<b>"%s"', body)
        self.assertEqual(['32 becomes 37', 'Not chosen yet'], rows[0][1])
        self.assertEqual(['Chosen once before'], rows[4][1])
        self.assertEqual(['Chosen once before'], rows[5][1])
        self.assertEqual(('none', '', ''), rows[5][2])
        self.assertEqual(('choose', 'extra', 'Choose Stouter <b>"%s" 100%, 1 dragon point'), rows[4][2])
        page = self.spend(me, self.form(body, self.SPEND, allocation='single', type='extra'))
        self.assertEqual(['extra', 'ghost', 'extra'], self.stored(me)[0])

    def test_the_recalculation_hook_and_more_spent_than_kills(self):
        self.does('recalc')
        me = self.pointer('Recalc', 3)
        self.clear_hooks()
        body = self.get(me, self.PAGE, 'Dragon Points')
        self.spend(me, self.bulk(body, hp=3, ff=0, at=0, de=0))
        self.assertEqual((['ff', 'ff', 'ff'], 32, 5, 1), self.stored(me))
        self.assertEqual(1, self.ran()['pdkpointrecalc'])
        more = self.pointer('MoreSpent', 1, ['ff', 'ff'])
        page = self.get(more, self.PAGE)
        self.assertNotIn('Dragon Points</h1>', page)
        self.assertIn('Choose Your Race', page)

    def test_each_page_the_way_on_leads_to(self):
        cases = [('WayRace', {}, 'Choose Your Race'), ('WaySpecialty', {'race': 'Human'}, 'Choose Your Specialty'),
                 ('WayDay', {'race': 'Human', 'specialty': 'MP', 'lastnewday': '', 'lasthit': '2000-01-01 00:00:00'}, 'A New Day'),
                 ('WayBegun', {'race': 'Human', 'specialty': 'MP'}, 'A New Day')]
        for login, fields, title in cases:
            with self.subTest(login=login):
                me = self.pointer(login, 1, **fields)
                body = self.get(me, self.PAGE, 'Dragon Points')
                age = int(self.row(me)['age'])
                page = self.spend(me, self.form(body, self.SPEND, allocation='single', type='ff'))
                self.assertIn(f'<h1 class="rz-title">{title}</h1>', page)
                self.assertIn('Your Dragon Points have been allocated permanently.', page)
                self.assertEqual(age + (login == 'WayDay'), int(self.row(me)['age']))
                if login == 'WayDay':
                    self.assertIn('from dragon points', shown(page))
                reloaded = self.page(me.request(self.PAGE))
                self.assertNotIn('rz-donenote', reloaded)

    def test_a_dead_player_goes_on_to_the_ritual(self):
        me = self.pointer('DeadPoints', 1, race='Human', specialty='MP', alive=0, hitpoints=0, deathpower=200)
        body = self.get(me, 'newday.php?resurrection=true', 'Dragon Points')
        action, fields = self.form(body, self.SPEND + '&resurrection=true', allocation='single', type='ff')
        status, headers, _ = me.request(action, fields)
        self.assertEqual((303, 'newday.php?resurrection=true'), (status, headers['Location']))
        page = self.page(me.request(headers['Location']), 200, 'The Mausoleum')
        self.assertIn('Your Dragon Points have been allocated permanently.', page)
        self.assertRegex(page, r'<a class="rz-wayout" href="graveyard\.php')
        self.assertIn('newday.php?resurrection=true', self.actions(page))
        self.assertEqual(('0', '0'), (self.row(me)['alive'], self.row(me)['hitpoints']))


    # A module that changes the player as the page ends ----------------------------------------------------------------

    def test_the_abilities_first_press_in_each_fight_that_has_them(self):
        """A module that changes the player in footer-forest, footer-dragon or the road's footer: until this task the first
        press on an ability was refused."""
        for where, address, title in (('forest', 'forest.php?op=fight', 'The Forest'), ('road', fights.ROAD + 'fight', "You've been waylaid!"),
                                      ('dragon', FIGHT, 'The Green Dragon!')):
            for key in ('maxhitpoints', 'attack'):
                with self.subTest(where=where, key=key):
                    me = self.hero(f'Late{where}{key}', specialty='TS', level=8 if where != 'dragon' else 15,
                                   location='Romar' if where != 'road' else 'Degolburg')
                    if where == 'dragon':
                        self.fighting(me, health=100000)
                    else:
                        self.stored_fight(me, where, self.foe(fights.ETTIN, 80, 84))
                    self.setting('fixture_dragon_late', key)
                    self.does('late')
                    body = self.get(me, address, title)
                    before = int(self.query("SELECT value FROM module_userprefs WHERE modulename='specialtythiefskills' AND setting='uses' AND userid=?", [me.acctid])[0]['value'])
                    specialty = address.replace('op=fight', 'op=specialty') if 'op=fight' in address else FIGHT + '?op=specialty'
                    self.press(me, body, specialty, level='1')
                    after = int(self.query("SELECT value FROM module_userprefs WHERE modulename='specialtythiefskills' AND setting='uses' AND userid=?", [me.acctid])[0]['value'])
                    self.assertEqual(before - 1, after)
                    self.does()

    def test_the_dragons_forms_the_cave_and_the_points_work_the_first_time(self):
        for key in ('gold', 'charm', 'experience'):
            with self.subTest(key=key):
                me = self.hero('LateCave' + key)
                self.setting('fixture_dragon_late', key)
                self.does('late')
                cave = self.cave(me)
                self.press(me, cave, 'dragon.php?op=begin', title='The Green Dragon!')
                self.does()
                body = self.fighting(me, health=100000)
                self.does('late')
                body = self.get(me, FIGHT, 'The Green Dragon!')
                self.press(me, body, FIGHT + '?op=fight')
                body = self.fallen(me)
                self.press(me, body, FALL, title='Victory!')
                self.does()
        for key in ('gold', 'charm'):
            with self.subTest(flee=key):
                me = self.hero('LateFlee' + key)
                self.setting('fixture_dragon_late', key)
                self.does('late')
                cave = self.cave(me)
                _, inn = self.press(me, cave, 'inn.php?op=fleedragon')
                self.assertIn('You pelt into the inn', shown(inn))
                self.does()
        for key in ('attack', 'maxhitpoints'):
            with self.subTest(points=key):
                me = self.pointer('LatePoints' + key, 1)
                self.setting('fixture_dragon_late', key)
                self.does('late')
                body = self.get(me, self.PAGE, 'Dragon Points')
                self.spend(me, self.form(body, self.SPEND, allocation='single', type='ff'))
                self.assertEqual(['ff'], self.stored(me)[0])
                self.does()

    # The dead, in the text color (change 6) --------------------------------------------------------------------------

    def dead_hero(self, login, **fields):
        values = dict(alive=0, hitpoints=0, level=4, soulpoints=50, deathpower=140, gravefights=6, name=login)
        return self.player(login, **{**values, **fields})

    def test_a_haunting_a_restoration_and_a_flight_stand_in_the_text_color(self):
        self.setting('deathoverlord', '`$Ramius')
        me = self.dead_hero('GrayHaunt')
        self.account('HauntedOne')
        self.query("UPDATE accounts SET level=1,name='HauntedOne' WHERE login='HauntedOne'")
        outcomes = set()
        for number in range(1, 30):
            self.seed(number)
            self.put(me.acctid, deathpower=140)
            self.query("UPDATE accounts SET hauntedby='' WHERE login='HauntedOne'")
            self.allow(me.acctid, 'graveyard.php?op=haunt2')
            found = self.page(me.request('graveyard.php?op=haunt2', {'name': 'HauntedOne'}))
            _, done = self.press(me, found, 'graveyard.php?op=haunt3&name=HauntedOne')
            box = answer(done) or answer(done, lost=True)
            outcomes.add(heading(box).split()[0])
            self.assertNotIn('colLtBlack', box)
            self.assertNotIn('colDkWhite', box)
            if len(outcomes) == 2:
                break
        self.assertEqual({'You', 'The'}, outcomes)
        self.put(me.acctid, soulpoints=20, deathpower=140)
        mausoleum = self.get(me, 'graveyard.php?op=enter', 'The Mausoleum')
        _, restored = self.press(me, mausoleum, 'graveyard.php?op=restore')
        box = answer(restored)
        self.assertNotIn('colLtBlack', box)
        self.assertIn('calls you weak', words(box))
        self.assertIn('<span class=\'colLtRed\'>Ramius</span>', box)
        me = self.dead_hero('GrayFlee', deathpower=40, soulpoints=500)
        body = self.get(me, 'graveyard.php', 'The Graveyard')
        self.press(me, body, 'graveyard.php?op=search')
        for number in range(1, 40):
            self.seed(number)
            page = self.get(me, 'graveyard.php?op=fight')
            _, fled = self.press(me, page, 'graveyard.php?op=run')
            if self.row(me)['badguy'] == '':
                break
        told = content(fled)
        self.assertNotIn('colLtBlack', told)
        self.assertNotIn('colDkWhite', told)
        self.assertIn('You have LOST', words(told))
        start, end = told.index('curses you'), told.index('<ul class="rz-gains">')
        self.assertEqual(told[:end].count('<span'), told[:end].count('</span>'))

    def test_the_ritual_has_a_way_back_and_a_long_word_fits_its_tile(self):
        me = self.dead_hero('WayBack')
        page = self.get(me, 'newday.php?resurrection=true', 'The Mausoleum')
        way = re.search(r'<a class="rz-wayout" href="(graveyard\.php[^"]*)"[^>]*>(.*?)</a>', page, re.S)
        self.assertIn('The Graveyard', words(way[2]))
        self.page(me.request(html.unescape(way[1])), 200, 'The Graveyard')
        risen = self.hero('Risen', spirits=-6, gold=12345678)
        page = self.get(risen, 'news.php')
        self.assertIn('<span class="rz-tileword rz-tileword-11">Resurrected', page)
        self.assertIn('<span class="rz-tileword rz-tileword-10">12,345,678', page)
        self.assertNotIn('rz-tileword', self.get(self.hero('Plain', spirits=1), 'news.php'))

    # 1.1.2 ----------------------------------------------------------------------------------------------------------

    def historical(self, name):
        return subprocess.run(['git', 'show', f'{HISTORICAL}:{name}'], cwd=ROOT, check=True, capture_output=True, text=True).stdout

    def test_every_line_of_1_1_2s_cave_dragon_and_points_is_read_somewhere(self):
        forest = self.historical('forest.php')
        sources = {'dragon.php': self.historical('dragon.php'), 'forest.php (the cave)': forest[forest.index('if ($op=="dragon")'):forest.index('if ($op=="search")')],
                   'lib/newday/dragonpointspend.php': self.historical('lib/newday/dragonpointspend.php')}
        plainly = lambda text_: text_.replace('\\$', '$').replace('\\"', '"')  # noqa: E731
        now = plainly(''.join((ROOT / path).read_text() for path in ('lib/dragon_view.php', 'lib/dragon_combat.php', 'lib/dragon_outcomes.php', 'lib/dragon_points.php',
                                                                       'lib/newday/dragonpointspend.php', 'lib/forest_combat.php')))
        replaced = {
            # "Victory!" is the speech page's title.
            '`@Victory!`n`n',
            # The answer's headline says it: "You Are Now Known as %s!".
            '`n`n`^You are now known as `&%s`^!!',
            # The points page says these in its lead, in its counter and over its rows.
            '`@You earn one dragon point each time you slay the dragon.', 'Advancements made by spending dragon points are permanent!`n`n', 'Advancements made by spending dragon points are permanent!',
            '`n`nYou have `^%s`@ unspent dragon points.', 'How do you wish to spend them?`n`n', 'Be sure that your allocations add up to your total unspent dragon points.',
            '`@You have `&1`@ unspent dragon point.', 'How do you wish to spend it?`n`n', 'You earn one dragon point each time you slay the dragon.',
            '`n`nCurrently, the dragon points you have already spent are distributed in the following manner.', 'Spend', ':',
        }
        missing = []
        for where, source in sources.items():
            for string in re.findall(r'(?<![\w>])(?:output|output_notl|translate_inline)\(\s*"((?:[^"\\]|\\.)*)"', source):
                string = plainly(string)
                if string in replaced or not re.search(r'[A-Za-z]{3}', string):
                    continue
                if string not in now:
                    missing.append((where, string))
        self.assertEqual([], missing)

    # Older frames ---------------------------------------------------------------------------------------------------

    def every_page(self, login):
        me = self.hero(login, specialty='TS')
        cave = self.cave(me)
        _, fought = self.press(me, cave, 'dragon.php?op=begin', title='The Green Dragon!')
        self.assertIn('rz-lair-exit', fought)
        fall = self.fallen(me)
        self.assertEqual([(FALL, 'Go Closer', True, 'C')], ways(fall))
        _, spoken = self.press(me, fall, FALL, title='Victory!')
        self.assertIn('rz-answer', spoken)
        self.assertEqual([('news.php', 'It Is a New Day', True, 'I')], ways(spoken))
        lost = self.hero(login + 'Lost')
        self.lose(lost, 5)
        pointer = self.pointer(login + 'Points', 2)
        page = self.get(pointer, self.PAGE, 'Dragon Points')
        self.spend(pointer, self.bulk(page, hp=1, ff=1, at=0, de=0))

    def test_an_older_template_and_the_safe_frame_give_whole_pages(self):
        with self.older_template('fight(?!erportrait)|day|choice|next|place|master|challenge|newmaster', 44):
            self.every_page('OldFrame')
        with self.safe_frame():
            self.every_page('SafeFrame')

    @contextmanager
    def safe_frame(self):
        """The game whose template is refused (it lacks the credits), on a server of its own: every page is the safe frame's."""
        with tempfile.TemporaryDirectory(prefix='resurrection-safe-frame-') as work:
            tree = Path(work) / 'tree'
            tree.mkdir()
            for entry in self.tree.iterdir():
                if entry.name != 'templates':
                    (tree / entry.name).symlink_to(entry.readlink())
            (tree / 'templates').mkdir()
            template = (ROOT / 'templates/resurrection.htm').read_text().replace('{copyright}', '')
            (tree / 'templates' / 'resurrection.htm').write_text(template)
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
                # The refusal of the template is logged once or more, as it is made.
                self.error_log.write_text(''.join(line for line in self.error_log.read_text().splitlines(True) if 'template' not in line.lower()))


if __name__ == '__main__':
    unittest.main()
