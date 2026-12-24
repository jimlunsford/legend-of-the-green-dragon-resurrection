"""The training yard, a master beaten and a loss to one (maintenance task 54; docs/UI-DESIGN-SPEC.md, "The training yard" and "A
master beaten and a loss to one"), played over HTTP as a player plays them.

- The yard says who the master is and how far off the challenge is, in words and as a bar; its one button challenges him.
- A truant is told what 1.1.2 told him, and his one way on is the fight. A GET spends nothing, whatever its address.
- A win, a loss and a challenge too early say all the game says, once, and what the account changed by; the way on under them
  opens for that player, and its first press works, whatever the page changed.
- The experience is asked for when the challenge begins, and not again during the fight; the reminder that the master waits goes
  with the day's challenge; and a host's translation is found under the names 1.1.2 gave this page and the sign-in's
  (maintenance task 84).

The fixtures are test_fight_page_http.py's: its players, its dice and its pinned clock. A second module of this file's stands
for a host's: it counts the hooks that ran, and says and changes what a test asks in them.
"""
import html
import re
import subprocess
import unittest

import test_fight_page_http as fights
from test_account_mail_http import Client

ROOT = fights.ROOT
said, plain, cards = fights.said, fights.plain, fights.cards
FIXTURE = 'resurrectiontrainingfixture'
HOOKS = ['battle-victory', 'battle-defeat', 'training-victory', 'training-defeat', 'master-autochallenge', 'villagenav', 'validforestloc', 'forest', 'footer-train']
YARD = "Bluspring's Warrior Training"
CHALLENGE, AUTO, FIGHT = 'train.php?op=challenge', 'train.php?op=autochallenge', 'train.php?op=fight'
# What each level needs, with no Dragon kill (lib/experience.php).
NEEDS = [0, 100, 400, 1002, 1912, 3140, 4707, 6641, 8985, 11795, 15143, 19121, 23840, 29437, 36071, 43930]
SOUND = 'The sound of conflict surrounds you. The clang of weapons in grisly battle inspires your warrior heart.'
ENOUGH = ("You think that, perhaps, you've seen enough of your master for today, the lessons you learned earlier prevent you from so willingly subjecting yourself to that sort of humiliation again.")
MEMORIES = ('You stroll into the battle grounds. Younger warriors huddle together and point as you pass by. You know this place well. Bluspring hails you, and you grasp her hand firmly. There is '
            'nothing left for you here but memories. You remain a moment longer, and look at the warriors in training before you turn to return to the village.')
HUNTED = ("{0} has heard of your prowess as a warrior, and heard of rumors that you think you are so much more powerful than he that you don't even need to fight him to prove anything. His ego is "
          'understandably bruised, and so he has come to find you. {0} demands an immediate battle from you, and your own pride prevents you from refusing the demand.')
POTION = 'Being a fair person, your master gives you a healing potion before the fight begins.'
SPARED = '{} halts just before delivering the final blow, and instead extends a hand to help you to your feet, and hands you a complementary healing potion.'
DISARMED = ['You ready your Broadsword and Chain Mail and approach {0}.', 'A small crowd of onlookers has gathered, and you briefly notice the smiles on their faces, but you feel confident. You bow '
            'before {0}, and execute a perfect spin-attack, only to realize that you are holding NOTHING! {0} stands before you holding your weapon. Meekly you retrieve your Broadsword, and slink out of '
            'the training grounds to the sound of boisterous guffaws.']
PRIDE, FREE = 'Your pride prevents you from using extra abilities during the fight!', 'You now feel free to make use of your buffs again!'
# What the game says now in another place: the headings and the numbers say it, and the new master's own line.
GONE = ('Victory', 'Defeat', 'You advance to level', 'Your maximum hitpoints', 'You gain an attack point', 'You gain a defense point', 'You have a new master', 'You have been defeated by', 'Question Master',
        'The gods have', 'You have seen enough of your master for today')
PAGE = ('laston', 'allowednavs', 'restorepage', 'gentime', 'gentimecount', 'gensize')

MODULE = """<?php
function NAME_getmoduleinfo(){return ['name'=>'Training Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_train_does', '')), true);}
function NAME_dohook($hook,$args){
	global $session;
	db_query("INSERT INTO settings (setting,value) VALUES (?,'1') ON DUPLICATE KEY UPDATE value=value+1", true, [substr('fixture:'.$hook, 0, 20)]);
	if (($hook==='battle-victory' || $hook==='battle-defeat') && NAME_does('nods')) output('`5The fixture nods.`0`n');
	if ($hook==='training-victory' && NAME_does('cheers')) output('`5The fixture cheers.`0`n');
	if ($hook==='training-defeat' && NAME_does('sighs')) output('`5The fixture sighs.`0`n');
	if ($hook==='villagenav' && NAME_does('line')) output('`3The fixture adds a line of its own.`0`n');
	if ($hook==='villagenav' && NAME_does('gold')) $session['user']['gold'] += 7;
	if ($hook==='footer-train' && NAME_does('forges')) { addnav('', 'train.php?op=autochallenge'); rawoutput('<form method="POST" action="train.php?op=autochallenge">'.resurrection_action_fields('training-autochallenge', resurrection_training_context()).'</form>'); }
	if ($hook==='footer-train' && NAME_does('late')) { $session['user']['gold'] += 0.4; $session['user']['gems'] += 1; set_module_pref('seen', (int)get_module_pref('seen')+1, 'NAME'); }
	return $args;
}
"""


class TrainingPageHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'journey', 'row', 'change_foe',
                  'foes', 'everything', 'seed', 'page', 'show', 'form', 'actions', 'press', 'until', 'keys', 'older_template', 'assertSameAnswer', 'assertSmall', 'lose_links'):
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
        cls.kept_masters = cls.query('SELECT * FROM masters ORDER BY creatureid')
        # Each as a page has him: with no slash 1.1.2 stored, and no color code.
        cls.masters = {int(row['creaturelevel']): {key: plain(re.sub(r'`.', '', value.replace('\\', ''))) if isinstance(value, str) else value for key, value in row.items()} for row in cls.kept_masters}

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
        # The cities are off but where a test has them on: with them the capital has no forest.
        self.query("UPDATE modules SET active=(modulename=?) WHERE modulename IN (?,'cities')", [FIXTURE, FIXTURE])
        for name, value in (('multimaster', 1), ('automaster', 1), ('companionslevelup', 1), ('displaymasternews', 1), ('fixture_train_does', '')):
            self.setting(name, value)

    def tearDown(self):
        self.query('DELETE FROM masters WHERE creatureid NOT IN (' + ','.join('?' * len(self.kept_masters)) + ')', [row['creatureid'] for row in self.kept_masters])
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # What a page has -------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_train_does', ' '.join(what))

    def ran(self):
        """How often each hook ran since the last time this was asked."""
        found = {row['setting'][len('fixture:'):]: int(row['value']) for row in self.query("SELECT setting,value FROM settings WHERE setting LIKE 'fixture:%'")}
        self.query("DELETE FROM settings WHERE setting LIKE 'fixture:%'")
        return {hook: found[hook[:12]] for hook in HOOKS if hook[:12] in found and hook != 'footer-train'}

    def yard(self, client, address='train.php'):
        return self.show(client, address, YARD)

    def still(self, client, address='train.php'):
        """The page at this address, which changes nothing of the player: his row is copied after a first look at it."""
        self.yard(client, address)
        before = self.row(client)
        body = self.yard(client, address)
        self.unchanged(before, self.row(client))
        return body

    def master(self, body):
        """The yard's master: (his portrait, his name, his level and weapon, how far off the challenge is, the bar's fill)."""
        found = re.findall(r'<div class="rz-master"><img class="rz-master-portrait" src="([^"?]+)[^"]*" alt="" width="200" height="240"><div class="rz-master-text"><h2>(.*?)</h2><p class="rz-master-line">(.*?)</p>'
                           r'<p class="rz-master-need">(.*?)</p><div class="rz-need" aria-hidden="true"><div class="rz-need-fill rz-fill-(\d+)"></div></div></div></div>', body, re.S)
        self.assertEqual(1, len(found), said(body)[:600])
        portrait, name, line, need, fill = found[0]
        return portrait, plain(name), plain(line), plain(need), int(fill)

    def challenge(self, body):
        """The yard's button: (whether it is gold, its words, the rule beside it), or None. It is the POST it always was, with its
        key and one-use token, sent once from the page."""
        found = re.findall(r'<div class="rz-daybar"><form method="POST" action="train\.php\?op=challenge">(.*?)<button class="button( rz-button-primary)? rz-button-big" data-rz-key="M" aria-keyshortcuts="M" data-rz-once>'
                           r'<span class="rz-key" aria-hidden="true">M</span>([^<]*)</button></form><p class="rz-hint">([^<]*)</p></div>', body, re.S)
        self.assertEqual(len(found), body.count('<form'), 'no other form')
        if not found:
            return None
        self.assertEqual({'csrf_token', 'action_token'}, set(re.findall(r'<input type="hidden" name="([^"]+)"', found[0][0])))
        self.assertIn(['M', 'press'], self.keys(body))
        return found[0][1] != '', html.unescape(found[0][2]), html.unescape(found[0][3])

    def result(self, body):
        """The answer of a fight's end or a challenge's: (its heading, its lines, [(icon, number, words)], whether it is a loss)."""
        boxes = re.findall(r'<section class="rz-answer( rz-answer-lost)?" role="status">(.*?)</section>', body, re.S)
        self.assertEqual(1, len(boxes), said(body)[:900])
        lost, box = boxes[0]
        words, _, numbers = box.partition('<ul class="rz-gains">')
        heading, lines = re.fullmatch(r'<h2>([^<]*)</h2>(.*)', words, re.S).groups()
        gains = [tuple(html.unescape(part) for part in gain) for gain in re.findall(r'src="assets/icons/([a-z]+)\.svg[^"]*" alt="" width="28" height="28"><span class="rz-gain-text"><b class="rz-gain-number">([^<]*)</b> '
                                                                                    r'<span class="rz-gain-words">([^<]*)</span>', numbers)]
        return html.unescape(heading), [plain(line) for line in re.findall(r'<p>(.*?)</p>', lines, re.S)], gains, lost != ''

    def ways(self, body):
        """What to do next: [(whether it is gold, its address, its key, its words, the line under them)], in its one block."""
        blocks = re.findall(r'<div class="rz-next rz-next-ways">(.*?)</div>', body, re.S)
        self.assertEqual(1, len(blocks), said(body)[:900])
        found = []
        for form, link, attributes, words in re.findall(r'(?:<form method="POST" action="([^"]+)" class="rz-next-form(?: rz-next-main)?">.*?<button|<a) class="(?:[^"]*)"(?: href="([^"]+)")?([^>]*)>(.*?)</(?:button|a)>', blocks[0], re.S):
            key, text, note = re.fullmatch(r'<span class="rz-key" aria-hidden="true">(.)</span><span class="rz-two"><b>([^<]*)</b>(?: <small>([^<]*)</small>)?</span>', words).groups()
            self.assertIn(f'aria-keyshortcuts="{key}"', attributes)
            self.assertEqual(form != '', 'data-rz-once' in attributes)
            found.append((form != '', re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(form or link)), key, html.unescape(text), html.unescape(note or '')))
        gold = [('rz-button-primary' in tag, 'rz-next-main' in tag) for tag in re.findall(r'(?:<form[^>]*>(?:<input[^>]*>)*<button[^>]*>|<a[^>]*>)', blocks[0])]
        self.assertEqual([(place == 0,) * 2 for place in range(len(found))], gold, 'the first is the one gold button, across the whole width')
        return found

    def order(self, body):
        """The parts of the page a fight ended on, in the page's order."""
        names = {'rz-fighters': 'cards', 'rz-answer': 'result', 'rz-next': 'next', 'rz-newmaster': 'master', 'rz-battle-log': 'lines', 'rz-battle-result': 'old', 'rz-fightbar': 'bar'}
        return [names[name] for name in re.findall(r'<(?:div|section) class="(rz-fighters|rz-answer|rz-next|rz-newmaster|rz-battle-log|rz-battle-result|rz-fightbar)[" ]', body[body.index('<h1'):body.index('</main>')])]

    def new_master(self, body):
        """The new master's line: (his portrait, the words), or None."""
        found = re.findall(r'<div class="rz-newmaster"><img class="rz-master-portrait" src="([^"?]+)[^"]*" alt="" width="200" height="240"><p>(.*?)</p></div>', body, re.S)
        self.assertEqual(len(found), body.count('rz-newmaster'))
        return (found[0][0], plain(found[0][1])) if found else None

    def unchanged(self, before, after):
        self.assertEqual({k: v for k, v in before.items() if k not in PAGE}, {k: v for k, v in after.items() if k not in PAGE})

    def village_once(self, client, body, village='Degolburg'):
        """The way to the village is on the page once, in the page or beside its title, and no menu stands for it alone."""
        main = body[body.index('<h1'):body.index('</main>')]
        self.assertEqual(1, len(re.findall(r'<a [^>]*href="village\.php\?c=[0-9-]+"', main)), said(body)[:500])
        self.assertNotIn('id="rz-nav"', body)
        self.assertNotIn('train.php', ' '.join(re.findall(r'<a [^>]*href="([^"]+)"', main)))
        links = [re.sub(r'[?&]c=[0-9-]+\Z', '', link) for link in self.read(self.row(client)['allowednavs'])]
        self.assertEqual(len(links), len(set(links)))
        self.assertIn(village, main)

    def opens(self, client, body, address, status=200, title=None):
        """The page's own link to this address, followed as the page allows it."""
        link = html.unescape(re.search(r'<a [^>]*href="(' + re.escape(address) + r'(?:\?c=[^"]*)?)"', body[body.index('<h1'):body.index('</main>')]).group(1))
        return self.page(client.request(link), status, title)

    def ends(self, client, wins, does=(), **fields):
        """A master's fight of the player's level, pressed to an end of this kind: (the account before the last press, its request,
        its page). `does` is what the fixture does in that last press."""
        if self.row(client)['badguy'] == '':
            self.put(client.acctid, seenmaster=0)
            _, _ = self.press(client, self.yard(client), CHALLENGE)
        if wins:
            self.change_foe(client, creaturehealth=1)
        kept = {name: self.row(client)[name] for name in ('badguy', 'level', 'maxhitpoints', 'attack', 'defense', 'soulpoints', 'bufflist', 'companions', 'specialty', 'seenmaster', 'turns')}
        kept.update({'hitpoints': min(73, int(kept['maxhitpoints']) - 1)} if wins else {'hitpoints': 1, 'defense': 0, 'attack': 1})
        prefs = self.query('SELECT modulename,setting,value FROM module_userprefs WHERE userid=?', [client.acctid])
        def prepare():
            self.put(client.acctid, **{**kept, **fields})
            for row in prefs:
                self.query('UPDATE module_userprefs SET value=? WHERE userid=? AND modulename=? AND setting=?', [row['value'], client.acctid, row['modulename'], row['setting']])
            if does:
                self.does()
            return self.yard(client, FIGHT)
        def press(page):
            before = self.row(client)
            if does:
                self.does(*does)
            self.ran()
            return before, *self.press(client, page, FIGHT)
        return self.until(prepare, press, lambda body: ('You Are Level' if wins else 'You Have Been Defeated by') in body)

    # The yard ----------------------------------------------------------------------------------------------------------

    def answers(self, name, need):
        """The yard's story: 1.1.2's lines, with the master's answer among them."""
        what = 'says, "Gee, your muscles are getting bigger than mine..."' if need <= 0 else f'states that you will need {need} more experience before you are ready to challenge him in battle.'
        return f'{SOUND} {name} stands ready to evaluate you. You approach {name} timidly and inquire as to your standing in the class. {name} {what}'

    def test_the_yard_says_how_far_off_the_challenge_is(self):
        client = self.player('SeesYard')
        for level, experience, need, fill in ((8, 4875, 4110, 54), (8, 0, 8985, 0), (8, 8984, 1, 99), (8, 8985, 0, 100), (8, 99999, 0, 100), (1, 1, 99, 1), (14, 36070, 1, 99)):
            with self.subTest(level=level, experience=experience):
                master = self.masters[level]
                name = master['creaturename']
                self.put(client.acctid, level=level, experience=experience)
                body = self.still(client)
                says = f"{need:,} more experience before you're ready to challenge {name}." if need else f"You're ready to challenge {name}."
                self.assertEqual((f'assets/portraits/master/{level}.svg', f'{name}, Your Master', f"Level {level}, {master['creatureweapon']}", says, fill), self.master(body))
                self.assertEqual((need == 0, 'Challenge Now Anyway' if need else 'Challenge Master', 'One challenge a day, unless you win.'), self.challenge(body))
                self.assertIn('unless you win. ' + self.answers(name, need), said(body))
                self.village_once(client, body)
                self.assertNotIn('Question Master', body)
                # The story is in the page's text color: only the master's name and the number have their own.
                story = body[body.index('The sound of conflict'):body.index('</main>')]
                self.assertEqual({name} | ({str(need)} if need else set()), {plain(words) for words in re.findall(r"<span class='col\w+'>(.*?)</span>", story, re.S)})

    def test_a_dragon_kill_raises_what_is_needed(self):
        client = self.player('KilledOnce', dragonkills=2, dragonpoints=self.serialized(['at', 'at']), experience=8985)
        self.assertEqual("400 more experience before you're ready to challenge Ceiloth.", self.master(self.yard(client))[3])

    def test_challenged_today_and_one_challenge_a_day(self):
        client = self.player('SeenHim', seenmaster=1)
        body = self.yard(client)
        self.assertIsNone(self.challenge(body))
        self.assertIn('challenge Ceiloth. ' + ENOUGH + ' ' + SOUND, said(body))
        self.assertNotIn('One challenge a day', said(body))
        self.setting('multimaster', 0)
        self.put(client.acctid, seenmaster=0, experience=8985)
        self.assertEqual((True, 'Challenge Master', 'One challenge a day.'), self.challenge(self.yard(client)))

    def test_a_hosts_own_masters(self):
        """One with no portrait of his own has the unknown one. Of several at a level the yard shows the first, as it did, and the
        challenge picks one."""
        for number, name in ((901, '`@Old `$Tom'), (902, 'Young Tom')):
            row = {**self.kept_masters[7], 'creatureid': number, 'creaturename': name, 'creatureweapon': '`#Oar', 'creaturelose': 'You fight well.', 'creaturewin': 'You sank.'}
            self.query('INSERT INTO masters (' + ','.join(row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))
        client = self.player('HostsOwn', experience=99999)
        met = set()
        for seed in range(1, 25):
            self.seed(seed)
            self.put(client.acctid, badguy='', seenmaster=0, hitpoints=500)
            body = self.yard(client)
            self.assertEqual('Ceiloth, Your Master', self.master(body)[1])
            self.press(client, body, CHALLENGE)
            met.add(self.foes(client)[0]['creaturename'] if self.foes(client) else None)
        self.assertLessEqual({'Ceiloth', '`@Old `$Tom', 'Young Tom'}, met)
        self.query('UPDATE masters SET creaturelevel=20 WHERE creatureid IN (8,902)')
        try:
            self.put(client.acctid, badguy='', seenmaster=0)
            body = self.yard(client)
            self.assertEqual(('assets/portraits/creature/fallback/unknown.svg', 'Old Tom, Your Master', 'Level 8, Oar', "You're ready to challenge Old Tom.", 100), self.master(body))
            self.assertIn('Old Tom stands ready to evaluate you. You approach Old Tom timidly', said(body))
            # Beaten into his level, he is the new master.
            self.put(client.acctid, level=7)
            _, _, body = self.ends(client, True)
            self.assertEqual(('assets/portraits/creature/fallback/unknown.svg', "Your new master is Old Tom. Level 8, Oar. You're ready now."), self.new_master(body))
        finally:
            self.query('UPDATE masters SET creaturelevel=8 WHERE creatureid=8')

    def test_at_level_15(self):
        client = self.player('KnowsItWell', level=15)
        for address in ('train.php', 'train.php?op=question', CHALLENGE, AUTO, FIGHT):
            body = self.still(client, address)
            self.assertIn(MEMORIES + ' V Return to Degolburg', said(body))
            self.assertEqual([(False, 'village.php', 'V', 'Return to Degolburg', '')], self.ways(body))
            self.assertEqual([], self.actions(body))
            self.village_once(client, body)
        self.opens(client, body, 'village.php')

    def test_the_old_addresses_show_the_yard(self):
        client = self.player('AsksHim', experience=99999, hitpoints=50)
        yard = said(self.yard(client))
        for address in ('train.php?op=question', CHALLENGE):
            self.yard(client, address)
            before = self.everything(client)
            body = self.yard(client, address)
            self.assertEqual(yard, said(body))
            after = self.everything(client)
            self.unchanged(before.pop('account'), after.pop('account'))
            for part in ('prefs', 'settings', 'news', 'mail', 'log'):
                self.assertEqual([row for row in before[part] if not str(row.get('setting', '')).startswith('fixture')], [row for row in after[part] if not str(row.get('setting', '')).startswith('fixture')], part)
        self.press(client, body, CHALLENGE)
        self.assertEqual('1', self.row(client)['seenmaster'])

    def test_a_new_day_that_is_due_begins_first(self):
        """Every page of the yard a GET shows, the truant's and level 15's among them."""
        for number, (address, fields) in enumerate((('train.php', {}), ('train.php?op=question', {}), (CHALLENGE, {}), (AUTO, {'experience': 99999}), ('train.php', {'level': 15}))):
            with self.subTest(address=address, **fields):
                client = self.player(f'DayAtYard{number}', **fields)
                self.put(client.acctid, lastnewday='2000-01-01')
                self.allow(client.acctid, address)
                status, headers, _ = client.request(address)
                self.assertEqual((302, 'newday.php'), (status, headers['Location'].split('?')[0]))

    # The truant --------------------------------------------------------------------------------------------------------

    def test_a_truant(self):
        client = self.player('PlaysTruant', experience=NEEDS[9] + 1)
        for hitpoints in (500, 180):
            with self.subTest(hitpoints=hitpoints):
                self.put(client.acctid, hitpoints=hitpoints, badguy='', seenmaster=0)
                # The village sends him here.
                self.allow(client.acctid, 'village.php')
                status, headers, _ = client.request('village.php')
                self.assertEqual((302, AUTO), (status, headers['Location'].split('&c=')[0]))
                body = self.page(client.request(headers['Location']), 200, YARD)
                self.assertEqual(said(body), said(self.still(client, AUTO)))
                page = said(body)
                self.assertIn(HUNTED.format('Ceiloth') + (f' {POTION}' if hitpoints < 500 else '') + ' F Fight Your Master', page)
                self.assertEqual(hitpoints < 500, POTION in page)
                self.assertEqual([(True, AUTO, 'F', 'Fight Your Master', '')], self.ways(body))
                # No other way: no village, no yard.
                self.assertNotIn('href="village.php', body[body.index('<h1'):body.index('</main>')])
                self.assertEqual({AUTO}, {re.sub(r'[?&]c=[0-9-]+\Z', '', link) for link in self.read(self.row(client)['allowednavs'])})
                self.assertEqual([['F', 'press']], self.keys(body))
                body = self.still(client, AUTO)
                news = lambda: [row['newstext'] for row in self.query('SELECT newstext FROM news WHERE accountid=?', [client.acctid])]  # noqa: E731
                self.assertEqual([], news())
                self.ran()
                request, fight = self.press(client, body, AUTO)
                self.assertIn('class="rz-fightbar"', fight)
                self.assertEqual(1, self.ran()['master-autochallenge'])
                self.assertEqual(['`3%s`3 was hunted down by their master, `^%s`3, for being truant.'], news())
                self.assertEqual(('1', 'Ceiloth', 500), (self.row(client)['seenmaster'], self.foes(client)[0]['creaturename'], int(self.foes(client)[0]['playerstarthp'])))
                self.assertSameAnswer(client, request, fight)
                self.query('DELETE FROM news WHERE accountid=?', [client.acctid])

    def test_only_a_truant_sees_the_truants_page(self):
        """Anyone the form would refuse gets the yard, and the yard's own challenge."""
        client = self.player('NoTruant')
        for fields, settings in (({'experience': NEEDS[9]}, {}), ({'experience': 0}, {}), ({'experience': 99999, 'seenmaster': 1}, {}), ({'experience': 99999}, {'automaster': 0})):
            with self.subTest(fields=fields, settings=settings):
                self.put(client.acctid, **{'seenmaster': 0, **fields})
                self.setting('automaster', settings.get('automaster', 1))
                body = self.yard(client, AUTO)
                self.assertEqual('Ceiloth, Your Master', self.master(body)[1])
                self.assertNotIn('His ego is understandably bruised', said(body))
                self.assertNotIn(AUTO, self.actions(body))
                self.village_once(client, body)
                if 'seenmaster' not in fields:
                    self.assertIsNotNone(self.challenge(body))
        # The POST asks for itself: a form of a module's with a token that fits, on the page of one who is no truant.
        self.does('forges')
        for fields, settings, status in (({'experience': NEEDS[9]}, {}, 409), ({'experience': 99999, 'seenmaster': 1}, {}, 409), ({'experience': 99999}, {'automaster': 0}, 409), ({'experience': 99999}, {}, 200)):
            with self.subTest(forged=fields, settings=settings):
                self.put(client.acctid, **{'seenmaster': 0, 'badguy': '', **fields})
                self.setting('automaster', settings.get('automaster', 1))
                body = self.yard(client)
                before = self.row(client)
                self.page(client.request(*self.form(body, AUTO)), status)
                self.assertEqual(status == 200, self.row(client)['badguy'] != '')
                if status != 200:
                    self.unchanged(before, self.row(client))
        self.does()
        self.put(client.acctid, badguy='')
        # A truant's form after he is none any more: refused, and nothing is spent.
        self.setting('automaster', 1)
        self.put(client.acctid, experience=99999, seenmaster=0, hitpoints=50)
        body = self.yard(client, AUTO)
        self.put(client.acctid, experience=NEEDS[9])
        before = self.row(client)
        self.page(client.request(*self.form(body, AUTO)), 409)
        self.unchanged(before, self.row(client))

    # A master beaten ---------------------------------------------------------------------------------------------------

    def assertWon(self, client, before, body, ways, lines=(), last=None, village='Degolburg', first=()):
        """All a master's defeat has on its page: its order, each line of the game's once, and the numbers the account has. `first`
        and `lines` are what modules said, as the fight ended and after it."""
        self.page((200, None, body), 200, YARD)
        after, level = self.row(client), int(before['level']) + 1
        master = self.masters[level - 1]
        self.assertEqual(['cards', 'result', 'next', *(['master'] if level < 15 else []), 'lines'], self.order(body))
        heading, found, gains, lost = self.result(body)
        self.assertEqual((f'You Are Level {level}!', False), (heading, lost))
        for once in (*found, heading):
            self.assertEqual(1, said(body).count(once), once)
        self.assertEqual(list(first), found[:len(first)])
        found = found[len(first):]
        skill = [f'You gain a level in Mystical Powers to {int(self.query("SELECT value FROM module_userprefs WHERE modulename=? AND setting=? AND userid=?", ["specialtymysticpower", "skill", client.acctid])[0]["value"])}!']
        self.assertEqual([last or master['creaturelose'].replace('%x', before['weapon']).replace('%w', before['name']), f"You have defeated {master['creaturename']}!", *(['None in the land are mightier than you!'] if level == 15 else []), *skill],
                         found[:3 + (level == 15)])
        self.assertRegex(found[3 + (level == 15)], r'\A(?:Only \d more skill levels? until you gain an extra use point!|You gain an extra use point!)\Z')
        self.assertEqual(list(lines), found[4 + (level == 15):])
        self.assertEqual([('hitpoints', f"{int(after['maxhitpoints']):,}", 'most hit points'), ('attack', '+1', 'attack'), ('defense', '+1', 'defense')], gains)
        self.assertEqual({'level': 1, 'maxhitpoints': 10, 'soulpoints': 5, 'attack': 1, 'defense': 1, 'experience': 0, 'gold': 0, 'turns': 0},
                         {name: int(after[name]) - int(before[name]) for name in ('level', 'maxhitpoints', 'soulpoints', 'attack', 'defense', 'experience', 'gold', 'turns')})
        self.assertEqual((after['maxhitpoints'], ''), (after['hitpoints'], after['badguy']))
        page = said(body)
        for gone in GONE:
            self.assertNotIn(gone, page)
        self.assertEqual(ways, self.ways(body))
        self.village_once(client, body, village)
        if level < 15:
            need, new = max(0, NEEDS[level] - int(after['experience'])), self.masters[level]
            says = f"{need:,} more experience and you're ready." if need else "You're ready now."
            self.assertEqual((f'assets/portraits/master/{level}.svg', f"Your new master is {new['creaturename']}. Level {level}, {new['creatureweapon']}. {says}"), self.new_master(body))
        else:
            self.assertIsNone(self.new_master(body))
        # A phone has no card of yours: you are whole again, and the header says so.
        self.assertIn('rz-fighter-player rz-fighter-whole"', body)
        self.assertIn(' rz-main-answer"', re.search(r'<main class="[^"]*"', body).group(0))

    def wood(self, turns):
        return (False, 'forest.php', 'F', 'Go to the Forest', '1 forest fight left today' if turns == 1 else f'{turns} forest fights left today')

    VILLAGE, AGAIN = (False, 'village.php', 'V', 'Return to Degolburg', ''), (True, CHALLENGE, 'M', 'Challenge Master', '')

    def test_a_master_beaten_at_every_end_of_the_yard(self):
        client = self.player('BeatsThem')
        for level, turns in ((1, 10), (9, 12), (14, 1)):
            with self.subTest(level=level):
                self.put(client.acctid, level=level, experience=NEEDS[level], turns=turns, badguy='', maxhitpoints=level * 10 + 21, attack=16, defense=16, hitpoints=level * 10 + 21)
                before, request, body = self.ends(client, True)
                self.assertWon(client, before, body, [self.wood(turns)])
                self.assertSameAnswer(client, request, body)
                self.opens(client, body, 'forest.php', title='The Forest')
                self.assertEqual('0', self.row(client)['seenmaster'])

    def test_no_forest_fights_left(self):
        client = self.player('NoneLeft', experience=NEEDS[8], turns=0)
        before, _, body = self.ends(client, True)
        self.assertWon(client, before, body, [self.VILLAGE])
        self.opens(client, body, 'village.php')

    def test_ready_for_the_next_master_at_once(self):
        client = self.player('ReadyAgain', experience=NEEDS[9])
        before, _, body = self.ends(client, True)
        self.assertWon(client, before, body, [self.AGAIN, self.wood(10)])
        self.assertEqual({'M': ['press'], 'F': ['go', 'forest.php'], 'V': ['go', self.keys(body)[0][2] if self.keys(body)[0][0] == 'V' else next(key[2] for key in self.keys(body) if key[0] == 'V')]},
                         {key[0]: key[1:] for key in self.keys(body)})
        request, fight = self.press(client, body, CHALLENGE)
        self.assertIn('class="rz-fightbar"', fight)
        self.assertEqual('Dwiredan', self.foes(client)[0]['creaturename'])
        self.assertSameAnswer(client, request, fight)
        # With no forest fight left the village stands second, and is not on the page twice.
        self.put(client.acctid, badguy='', seenmaster=0, level=8, turns=0)
        before, _, body = self.ends(client, True)
        self.assertWon(client, before, body, [self.AGAIN, self.VILLAGE])
        self.press(client, body, CHALLENGE)
        # One challenge a day: ready, but not today.
        self.setting('multimaster', 0)
        self.put(client.acctid, badguy='', seenmaster=0, level=8, turns=3)
        before, _, body = self.ends(client, True)
        self.assertWon(client, before, body, [self.wood(3)])
        self.assertIn("You're ready now.", self.new_master(body)[1])
        self.assertEqual('1', self.row(client)['seenmaster'])
        # A new day that has come since: its challenge would be refused, so the forest is the way, and the day begins there.
        self.setting('multimaster', 1)
        self.put(client.acctid, badguy='', seenmaster=0, level=8)
        self.press(client, self.yard(client), CHALLENGE)
        self.change_foe(client, creaturehealth=1)
        kept = self.row(client)['badguy']
        def prepare():
            self.put(client.acctid, badguy=kept, seenmaster=1, level=8, lastnewday=self.today)
            page = self.yard(client, FIGHT)
            self.put(client.acctid, lastnewday='2000-01-01')
            return page
        _, body = self.until(prepare, lambda page: self.press(client, page, FIGHT), lambda page: 'You Are Level' in page)
        self.assertEqual([self.wood(3)], self.ways(body))

    def test_where_there_is_a_forest(self):
        """With the cities on the capital has none: home has, and the way on opens in both."""
        self.query("UPDATE modules SET active=1 WHERE modulename='cities'")
        client = self.player('HasAHome', prefs=[('cities', 'homecity', 'Romar')], experience=NEEDS[8])
        for location, way in (('Degolburg', self.VILLAGE), ('Romar', self.wood(10))):
            with self.subTest(location=location):
                for wins in (True, False):
                    self.put(client.acctid, location=location, level=8, badguy='', seenmaster=0, attack=16, defense=16, hitpoints=500, maxhitpoints=500)
                    before, _, body = self.ends(client, wins)
                    self.assertEqual([way], self.ways(body))
                    self.village_once(client, body, location)
                    self.opens(client, body, way[1])

    # A loss, and a challenge too early -----------------------------------------------------------------------------------

    def assertLost(self, client, before, body, ways, lines=(), last=None, first=()):
        self.page((200, None, body), 200, YARD)
        master = self.masters[int(before['level'])]
        name = master['creaturename']
        self.assertEqual(['cards', 'result', 'next', 'lines'], self.order(body))
        words = last or master['creaturewin'].replace('%x', before['weapon']).replace('%w', before['name']).replace('%X', master['creatureweapon'])
        self.assertEqual((f'You Have Been Defeated by {name}!', [*first, SPARED.format(name), words, *lines], [], True), self.result(body))
        page = said(body)
        for once in (SPARED.format(name), words, *first, *lines):
            self.assertEqual(1, page.count(once), once)
        for gone in GONE:
            self.assertNotIn(gone, page.replace('You Have Been Defeated by', ''))
        after = self.row(client)
        for column in ('level', 'maxhitpoints', 'attack', 'defense', 'experience', 'gold', 'gems', 'turns', 'alive', 'soulpoints'):
            self.assertEqual(before[column], after[column], column)
        self.assertEqual((after['maxhitpoints'], '', '1'), (after['hitpoints'], after['badguy'], after['seenmaster']))
        self.assertEqual(ways, self.ways(body))
        self.assertIsNone(self.new_master(body))
        self.village_once(client, body)
        self.assertIn('rz-fighter-player rz-fighter-whole"', body)
        self.assertNotIn(' rz-main-answer', re.search(r'<main class="[^"]*"', body).group(0))

    def test_a_loss_to_a_master(self):
        client = self.player('LosesToHim', experience=NEEDS[8])
        for turns, way in ((12, self.wood(12)), (0, self.VILLAGE)):
            before, request, body = self.ends(client, False, turns=turns)
            self.assertLost(client, before, body, [way])
            self.assertSameAnswer(client, request, body)
            self.opens(client, body, way[1])
        self.assertIsNone(self.challenge(self.yard(client)))

    def test_what_each_master_says_is_whole(self):
        """Gadriel's last words are the longest, and he has others for an elf."""
        client = self.player('HearsThem', name='Yeoman Rowan', weapon='Longsword')
        for level, race, last in ((1, 'Human', None), (7, 'Human', None), (12, 'Human', None),
                                  (12, 'Elf', ('It is only fitting that another Elf should best me. You make good progress.', "You call yourself an Elf?? Maybe Half-Elf! Come back when you've been better trained."))):
            with self.subTest(level=level, race=race):
                for wins in (False, True):
                    self.put(client.acctid, level=level, race=race, experience=NEEDS[level], badguy='', seenmaster=0, maxhitpoints=level * 10 + 21, hitpoints=level * 10 + 21, attack=16, defense=16, turns=10)
                    before, _, body = self.ends(client, wins)
                    if wins:
                        self.assertWon(client, before, body, [self.wood(10)], last=last and last[0])
                    else:
                        self.assertLost(client, before, body, [self.wood(10)], last=last and last[1])

    def test_a_challenge_too_early(self):
        client = self.player('TooEarly', experience=NEEDS[8] - 1)
        for turns, way in ((12, self.wood(12)), (0, self.VILLAGE)):
            self.put(client.acctid, seenmaster=0, turns=turns)
            before = self.row(client)
            request, body = self.press(client, self.yard(client), CHALLENGE)
            self.page((200, None, body), 200, YARD)
            self.assertEqual(['result', 'next'], self.order(body))
            self.assertEqual(('You Are Disarmed', [line.format('Ceiloth') for line in DISARMED], [], True), self.result(body))
            self.assertEqual([way], self.ways(body))
            self.village_once(client, body)
            # It spends the day's challenge, and nothing else.
            self.unchanged({**before, 'seenmaster': '1'}, self.row(client))
            self.assertSameAnswer(client, request, body)
            self.opens(client, body, way[1])

    # Once the challenge has begun ------------------------------------------------------------------------------------------

    def new_day(self, client):
        """The player's next day, begun by its own button."""
        self.put(client.acctid, lastnewday='2000-01-01')
        waiting = self.show(client, 'newday.php', 'A New Day Awaits')
        status, headers, _ = client.request(*self.form(waiting, 'newday.php', newday='normal'))
        self.assertEqual((303, 'newday.php'), (status, headers['Location']))
        self.page(client.request('newday.php'), 200, 'A New Day')
        self.assertEqual(self.today, self.row(client)['lastnewday'])

    def repairs(self, staff, client):
        """What the user editor's repair page offers to repair of this player's."""
        body = html.unescape(self.show(staff, f'user.php?op=repair&userid={client.acctid}'))
        return sorted(set(re.findall(r'op=repair&userid=\d+&field=([a-z]+)', body)))

    def test_a_fight_stored_with_less_experience_than_a_challenge_needs(self):
        """Maintenance task 84: the experience is asked for once, when the challenge begins, as in 1.1.2. The fight is shown and goes
        on, over a new day too, to either end."""
        staff = self.player('RepairsFights', superuser=64)
        client = self.player('HasLessNow', experience=NEEDS[8])
        less = {'experience': NEEDS[8] - 2500}
        for wins in (True, False):
            with self.subTest(wins=wins):
                self.put(client.acctid, level=8, experience=NEEDS[8], seenmaster=0, badguy='', attack=16, defense=16, hitpoints=500, maxhitpoints=500)
                self.press(client, self.yard(client), CHALLENGE)
                self.put(client.acctid, **less)
                fighting = self.row(client)['badguy']
                for address in ('train.php', 'train.php?op=question', CHALLENGE, FIGHT):
                    body = self.still(client, address)
                    self.assertIn('class="rz-fightbar"', body)
                    self.assertEqual([FIGHT], self.actions(body))
                self.assertEqual([], self.repairs(staff, client))
                _, body = self.press(client, self.yard(client), FIGHT)
                self.assertIn('<li class="rz-battle-round">', body)
                self.assertNotEqual(fighting, self.row(client)['badguy'])
                # The page for lost links leads to it, and it is there after a new day.
                self.lose_links(client, 'the links')
                way = self.assertSmall(client.request('badnav.php'), 'Return to the fight', FIGHT, 200)
                self.assertIn('class="rz-fightbar"', self.page(client.request(way), 200, YARD))
                fighting = self.row(client)['badguy']
                self.new_day(client)
                self.assertEqual((fighting, '1', str(less['experience'])), tuple(self.row(client)[name] for name in ('badguy', 'seenmaster', 'experience')))
                self.assertIn('class="rz-fightbar"', self.yard(client))
                before, _, body = self.ends(client, wins, turns=10)
                self.assertEqual(str(less['experience']), before['experience'])
                (self.assertWon if wins else self.assertLost)(client, before, body, [self.wood(10)])
        # Everything else a stored fight is asked for is asked still: the day's challenge made, and a master of the player's level.
        self.put(client.acctid, level=8, experience=NEEDS[8], seenmaster=0, badguy='')
        self.press(client, self.yard(client), CHALLENGE)
        for fields in ({'seenmaster': 0}, {'level': 9}):
            with self.subTest(fields=fields):
                self.put(client.acctid, **{'level': 8, 'seenmaster': 1, **less, **fields})
                self.allow(client.acctid, 'train.php')
                self.page(client.request('train.php'), 409)
                self.assertEqual(['badguy'], self.repairs(staff, client))

    def reminded(self, client, address):
        """The line that the master waits, in the panel and in the phone's header: None on a page without it, else whether it links the
        yard."""
        found = re.findall(r'<p class="rz-levelready">(.*?)</p>', self.show(client, address), re.S)
        if not found:
            return None
        self.assertEqual([found[0]] * 2, found)
        self.assertEqual('You are ready to challenge your master at the Warrior Training.', plain(found[0]))
        return re.search(r'<a class="rz-levelready-link" href="train\.php\?c=[0-9]+-[0-9]{6}">the Warrior Training</a>', found[0]) is not None

    def test_the_reminder_goes_with_the_days_challenge(self):
        """Maintenance task 84: once the challenge is spent the yard says to come back another day, and no line says otherwise. The
        village links the yard, the bank does not."""
        client = self.player('Reminded', experience=NEEDS[8])
        both = lambda: (self.reminded(client, 'village.php'), self.reminded(client, 'bank.php'))  # noqa: E731
        self.assertEqual((True, False), both())
        self.ends(client, False)
        self.assertEqual('1', self.row(client)['seenmaster'])
        self.assertEqual((None, None), both())
        yard = self.yard(client)
        self.assertIn(ENOUGH, said(yard))
        self.assertNotIn('rz-levelready', yard)
        self.new_day(client)
        self.assertEqual((True, False), both())
        # Ready for the next master at once: the day's challenge is given back after a win, unless there is one a day.
        for multimaster, after in ((0, (None, None)), (1, (True, False))):
            with self.subTest(multimaster=multimaster):
                self.setting('multimaster', multimaster)
                self.put(client.acctid, level=8, experience=NEEDS[9], seenmaster=0, attack=16, defense=16, hitpoints=500, maxhitpoints=500)
                self.assertEqual((True, False), both())
                self.ends(client, True)
                self.assertEqual(('9', '0' if multimaster else '1'), (self.row(client)['level'], self.row(client)['seenmaster']))
                self.assertEqual(after, both())

    def test_a_translation_from_1_1_2_is_found_under_its_own_name(self):
        """1.1.2 kept the words of this page under "train" and the sign-in's under "login" (maintenance task 84)."""
        def old(page):
            return subprocess.run(['git', '-C', str(ROOT), 'show', 'historical-source-1.1.2:' + page], capture_output=True, text=True, check=True, encoding='latin-1').stdout
        asks, lost = 'You approach `^%s`0 timidly and inquire as to your standing in the class.', "`%%s`5 has challenged their master, %s and lost!`n%s"
        wrong = '`4Error, your login was incorrect`0'
        for page, name, line in (('train.php', 'train', asks), ('train.php', 'train', lost), ('login.php', 'login', wrong)):
            self.assertIn(f'tlschema("{name}");', old(page))
            self.assertIn('"' + line + '"', old(page))
        def translates(uri, line, own):
            self.query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES ('en',?,?,?,'Names112','1.1.2 DragonPrime Edition')", [uri, line, own])
        def refused():
            visitor = Client(self.port)
            _, _, home = visitor.request('home.php')
            status, headers, _ = visitor.request('login.php', {'csrf_token': re.search(r'name="csrf_token" value="([a-f0-9]{64})"', home).group(1), 'name': 'NobodyHere', 'password': 'wrong'})
            self.assertEqual((303, 'index.php'), (status, headers['Location']))
            return plain(re.search(r"<div class='rz-signin-error' role='alert'>(.*?)</div>", visitor.request('home.php')[2], re.S).group(1))
        client = self.player('ReadsHisOwn', experience=NEEDS[8])
        english = 'You approach Ceiloth timidly and inquire as to your standing in the class.'
        try:
            # What stands under the pages' addresses is not theirs.
            translates('train.php', asks, 'The address, not the name.')
            self.assertIn(english, said(self.yard(client)))
            self.assertEqual('Error, your login was incorrect', refused())
            translates('train', asks, 'You ask `^%s`0 how you stand, as the host has it.')
            translates('login', wrong, '`4The host does not know you.`0')
            yard = said(self.yard(client))
            self.assertIn('You ask Ceiloth how you stand, as the host has it.', yard)
            self.assertNotIn(english, yard)
            self.assertNotIn('The address, not the name.', yard)
            self.assertEqual('The host does not know you.', refused())
            # And the news a master's fight writes is read under the page's name, as 1.1.2's was. The translator keeps a text with
            # the color code `% written twice (sprintf_translate(), lib/translator.php).
            translates('train', lost.replace('`%', '`%%'), "`%%%s`5 fell to %s, as the host has it.`n%s")
            self.ends(client, False)
            self.assertEqual(['train'], [row['tlschema'] for row in self.query('SELECT tlschema FROM news WHERE accountid=?', [client.acctid])])
            self.assertIn('Farmboy ReadsHisOwn fell to Ceiloth, as the host has it.', said(self.show(client, 'news.php')))
        finally:
            self.query("DELETE FROM translations WHERE author='Names112'")

    # What the lines around a fight say ------------------------------------------------------------------------------------

    def test_the_two_lines_about_your_buffs(self):
        """1.1.2's own, where the general ones stood, and only with a buff the yard suspends."""
        client = self.player('HasBuffs', experience=NEEDS[8])
        odd = {'odd': {'name': 'Odd', 'rounds': 90, 'atkmod': 1.1, 'schema': 'battle'}}
        for buffs, suspended in ((odd, True), ({'kept': {**odd['odd'], 'allowintrain': 1}}, False), ({}, False)):
            for wins in (True, False):
                with self.subTest(buffs=list(buffs), wins=wins):
                    self.put(client.acctid, level=8, badguy='', seenmaster=0, bufflist=self.serialized(buffs) if buffs else 'a:0:{}', hitpoints=500, maxhitpoints=500, attack=16, defense=16)
                    _, fight = self.press(client, self.yard(client), CHALLENGE)
                    self.assertEqual(suspended, PRIDE in said(fight))
                    if suspended:
                        self.assertEqual(PRIDE, plain(fights.lines(fight)[0]))
                    _, fight = self.press(client, fight, FIGHT)
                    self.assertNotIn(PRIDE, said(fight))
                    self.assertNotIn(FREE, said(fight))
                    _, _, body = self.ends(client, wins)
                    self.assertEqual([FREE] if suspended else [], [line for line in self.result(body)[1] if line == FREE])
                    self.assertEqual(suspended, self.result(body)[1][-1] == FREE)
                    self.assertEqual(1 if suspended else 0, said(body).count(FREE))
                    self.assertNotIn('The gods have', body)

    def test_a_buff_that_lends_hit_points_is_not_in_the_numbers(self):
        client = self.player('LentSome', experience=NEEDS[8], maxhitpoints=101, bufflist=self.serialized({'most': {'name': 'Most', 'rounds': 90, 'allowintrain': 1, 'tempstat-maxhitpoints': 50, 'schema': 'battle'}}))
        _, _, body = self.ends(client, True)
        self.assertEqual(('111', '111'), (self.result(body)[2][0][1], self.row(client)['maxhitpoints']))

    def test_what_a_module_says_stands_in_the_result(self):
        self.does('nods', 'cheers', 'sighs', 'line')
        client = self.player('ModuleSays', experience=NEEDS[8])
        before, _, body = self.ends(client, True)
        self.assertWon(client, before, body, [self.wood(10)], first=['The fixture nods.'], lines=['The fixture cheers.'])
        # What a hook after the fight prints comes last.
        page = said(body)
        self.assertEqual(1, page.count('The fixture adds a line of its own.'))
        self.assertGreater(page.index('The fixture adds a line of its own.'), page.index('Your new master is'))
        self.put(client.acctid, level=8, seenmaster=0, defense=16, attack=16)
        before, _, body = self.ends(client, False)
        self.assertLost(client, before, body, [self.wood(10)], first=['The fixture nods.'], lines=['The fixture sighs.'])

    def test_when_the_hooks_run(self):
        """Once each after a fight, where the way to the village ran twice, and the forest's place is asked for the way on; none for
        a page shown again."""
        client = self.player('HooksRun', experience=NEEDS[8])
        self.ran()
        self.yard(client)
        self.assertEqual({'villagenav': 1}, self.ran())
        for wins, end in ((True, 'victory'), (False, 'defeat')):
            self.put(client.acctid, level=8, badguy='', seenmaster=0, attack=16, defense=16, hitpoints=500, maxhitpoints=500)
            _, request, body = self.ends(client, wins)
            self.assertEqual({f'battle-{end}': 1, f'training-{end}': 1, 'villagenav': 1, 'validforestloc': 1}, self.ran())
            self.assertSameAnswer(client, request, body)
            self.assertEqual({}, self.ran())
        self.put(client.acctid, level=8, badguy='', seenmaster=0, experience=0)
        page = self.yard(client)
        self.ran()
        self.press(client, page, CHALLENGE)
        self.assertEqual({'villagenav': 1, 'validforestloc': 1}, self.ran())

    def test_a_page_whose_hooks_change_the_player_still_has_buttons_that_work(self):
        client = self.player('ChangesMe')
        for what in ('gold', 'late'):
            with self.subTest(what=what):
                self.does(what)
                self.put(client.acctid, level=8, experience=NEEDS[9], badguy='', seenmaster=0, attack=16, defense=16, hitpoints=500, maxhitpoints=500, gold=100, gems=0)
                self.press(client, self.yard(client), CHALLENGE)
                self.assertNotEqual('', self.row(client)['badguy'])
                # The page the last round gives: its hooks change the player after the fight is saved.
                before, _, body = self.ends(client, True, does=[what])
                after = self.row(client)
                self.assertEqual((7, 0) if what == 'gold' else (0, 1), (int(after['gold']) - int(before['gold']), int(after['gems']) - int(before['gems'])))
                self.press(client, body, CHALLENGE)
                self.assertEqual('Dwiredan', self.foes(client)[0]['creaturename'])
                self.put(client.acctid, badguy='', seenmaster=0, experience=99999, hitpoints=40)
                self.press(client, self.yard(client, AUTO), AUTO)
                self.assertNotEqual('', self.row(client)['badguy'])

    # Everyone who shares it ------------------------------------------------------------------------------------------

    def test_the_pages_shown_again_after_signing_in(self):
        client = self.player('ComesBack', experience=NEEDS[9])
        _, _, left = self.ends(client, True)
        other, status, _ = self.sign_in('ComesBack', fights.PASSWORD)
        self.assertEqual(303, status)
        other.acctid = client.acctid
        body = self.page(other.request('badnav.php'), 200, YARD)
        self.assertEqual(self.ways(left), self.ways(body))
        self.press(other, body, CHALLENGE)
        self.assertEqual('Dwiredan', self.foes(client)[0]['creaturename'])

    def test_an_older_template_still_gives_whole_pages(self):
        """A host's own copy of the template from before these pages: each part it lacks is the safe frame's."""
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            client = self.player('OldFramed', experience=NEEDS[9])
            self.assertEqual('Ceiloth, Your Master', self.master(self.yard(client))[1])
            before, _, body = self.ends(client, True)
            self.assertWon(client, before, body, [self.AGAIN, self.wood(10)])
            self.put(client.acctid, level=15)
            self.assertEqual([self.VILLAGE], self.ways(self.yard(client)))
            self.put(client.acctid, level=8, experience=99999)
            self.assertEqual([(True, AUTO, 'F', 'Fight Your Master', '')], self.ways(self.yard(client, AUTO)))


if __name__ == '__main__':
    unittest.main()
