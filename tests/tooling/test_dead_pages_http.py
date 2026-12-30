"""The pages of the dead (maintenance task 62; docs/UI-DESIGN-SPEC.md, "The pages of the dead"), played over HTTP as a dead
player plays them.

- The Shades and the graveyard with 0, 1 and 6 torments and 0, 24, 25, 99, 100 and 1,240 favor; the time under an hour; a
  talk a module closes; a muted player's way to the help; a staff member.
- A torment won, lost and fled, the last torment of the day, two foes in a row from the win's own button, automatic fighting.
- The mausoleum at each step of favor; a soul whole, free, affordable, too dear and at 0; resurrectionturns in words.
- A haunting won and each of its six failures with the dice held, to the number; who is found; the refusals.
- A resurrection, to the number, its refusals, its second press.
- Every press works on the first try when a module changes the player as the page ends; what a player may open; a host's own
  name for the lord of the dead; 1.1.2's lines; an older template; the bank's line against what is paid.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A module of this file's stands for
a host's: it seeds the dice, counts and speaks in the hooks, closes the talk and changes the player as a page ends.
"""
import html
import json
import re
import subprocess
import threading
import time
import unittest

import test_fight_page_http as fights
from php_runtime import PHP_STRICT, php_output

ROOT = fights.ROOT
said, plain = fights.said, fights.plain
FIXTURE = 'resurrectiondeadfixture'
HISTORICAL = 'historical-source-1.1.2'
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Dead Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_dead_does', '')), true);}
function NAME_count($hook){
	// A setting's name holds 20 characters.
	$short = ['shades'=>'shades','graveyard-desc'=>'gdesc','graveyard'=>'yard','mausoleum'=>'maus','header-graveyard'=>'head','ramiusfavors'=>'favors'][$hook];
	db_query('INSERT INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,1) ON DUPLICATE KEY UPDATE value=value+1', true, ['fixture_ran_' . $short]);
}
function NAME_dohook($hook,$args){
	global $session;
	if ($hook==='everyhit') mt_srand((int)getsetting('fixture_dead_seed', 1));
	if (in_array($hook, ['shades','graveyard-desc','graveyard','mausoleum','header-graveyard','ramiusfavors'], true)) NAME_count($hook);
	if (in_array($hook, ['shades','graveyard-desc','graveyard','mausoleum'], true) && NAME_does('speaks')) output("`2The fixture's %s line.`0`n", $hook);
	if ($hook==='mausoleum' && NAME_does('leads')) { addnav('Places'); addnav('Z?The Fixture Crypt', 'runmodule.php?module=NAME'); }
	if ($hook==='blockcommentarea' && NAME_does('closed') && ($args['section'] ?? '') === 'shade') $args['block'] = 'yes';
	if (($hook==='footer-graveyard' || $hook==='footer-shades') && NAME_does('footer') && !$session['user']['alive']) $session['user']['deathpower'] += 1;
	return $args;
}
function NAME_run(){ page_header('The Fixture Crypt'); output('The crypt.'); addnav('Return to the Shades','shades.php'); page_footer(); }
"""
HOOKS = ['everyhit', 'shades', 'graveyard-desc', 'graveyard', 'mausoleum', 'header-graveyard', 'ramiusfavors', 'blockcommentarea', 'footer-graveyard', 'footer-shades']
SETTINGS = {'gravechance': 0, 'autofight': 0, 'autofightfull': 0, 'resurrectionturns': -6, 'turns': 10, 'deathoverlord': '`$Ramius', 'mininterest': 3,
            'maxinterest': 3, 'fightsforinterest': 4, 'maxgoldforinterest': 100000, 'gravefightsperday': 10, 'innname': "The Boar's Head Inn"}


def words(markup):
    """Markup as a reader sees it: its blocks and its lines apart, its spaces one."""
    return re.sub(r'\s+([.,;:?!)])', r'\1', plain(re.sub(r'<br ?/?>|</(?:p|div|li|h2|label)>', ' ', markup)))


def content(body):
    """The page's card."""
    found = body[body.index('id="rz-content"'):body.index('</main>')]
    return found[found.index('>') + 1:]


def keyless(markup):
    """Markup without its keys' badges, which say nothing to a screen reader."""
    return re.sub(r'<span class="rz-key" aria-hidden="true">.</span>', '', markup)


def shown(body):
    return words(keyless(content(body)))


def rows(body):
    """The mausoleum's rows: name, line, and what stands at its end."""
    found = []
    for classes, inner in re.findall(r'<li class="(rz-ware[^"]*)">(.*?)</li>', body, re.S):
        name, rest = re.fullmatch(r'<div class="rz-ware-text"><b>(.*?)</b>(.*?)</div>(.*)', inner.strip(), re.S).group(1, 2), None
        name, texts = name
        side = inner.strip().split('</div>', 1)[1]
        form = re.search(r'<form method="POST" action="([^"]+)"[^>]*>.*?<button[^>]* aria-label="([^"]*)"[^>]*>(.*?)</button></form>', side, re.S)
        link = re.search(r'<a class="([^"]*)" href="([^"]+)"[^>]* aria-label="([^"]*)">(.*?)</a>', side, re.S)
        if form:
            end = {'kind': 'form', 'address': html.unescape(form[1]), 'label': html.unescape(form[2]), 'face': words(form[3])}
        elif link:
            end = {'kind': 'quiet' if 'rz-short' in link[1] else 'link', 'address': html.unescape(link[2]), 'label': html.unescape(link[3]), 'face': words(link[4])}
        else:
            end = {'kind': 'none' if not side.strip() else 'short', 'face': words(side)}
        found.append({'far': 'rz-ware-far' in classes, 'name': plain(name), 'line': words(texts), **end})
    return found


def searchform(body):
    return '<form method="POST" action="graveyard.php?op=search"' in body


HOOKNAMES = {'shades': 'shades', 'gdesc': 'graveyard-desc', 'yard': 'graveyard', 'maus': 'mausoleum', 'head': 'header-graveyard', 'favors': 'ramiusfavors'}


def hooks_ran(test):
    found = test.query("SELECT setting,value FROM settings WHERE setting LIKE 'fixture_ran_%'")
    return {HOOKNAMES[row['setting'][len('fixture_ran_'):]]: int(row['value']) for row in found}


class DeadPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page',
                  'form', 'actions', 'everything', 'older_template'):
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
        self.setting('fixture_dead_does', '')
        self.setting('fixture_dead_seed', 1)
        self.clear_hooks()

    def tearDown(self):
        for row in self.clockrows:
            self.setting(row['setting'], row['value'])
        self.query("DELETE FROM settings WHERE setting LIKE 'fixture_ran_%' OR setting LIKE 'fixture_dead%'")
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_dead_does', ' '.join(what))

    def seed(self, number):
        self.setting('fixture_dead_seed', number)

    def clear_hooks(self):
        self.query("DELETE FROM settings WHERE setting LIKE 'fixture_ran_%'")

    def dead(self, login, **fields):
        values = dict(alive=0, hitpoints=0, level=4, soulpoints=50, deathpower=40, gravefights=6, name=login)
        return self.player(login, **{**values, **fields})

    def get(self, client, address, title=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, title)

    def press(self, client, body, address, status=200, **values):
        request = self.form(body, address, **values)
        return request, self.page(client.request(*request), status)

    def find(self, client, name):
        self.allow(client.acctid, 'graveyard.php?op=haunt2')
        return self.page(client.request('graveyard.php?op=haunt2', {'name': name}))

    def allowed(self, client):
        stored = self.row(client)['allowednavs']
        return {re.sub(r'[?&]c=[0-9-]+\Z', '', address) for address in self.read(stored)}

    def favor_bar(self, body):
        found = re.search(r'<div class="rz-favor">.*?<p>(.*?)</p><div class="rz-need" aria-hidden="true"><div class="rz-need-fill rz-fill-(\d+)">', body, re.S)
        return words(found[1]), int(found[2])

    def lord(self, body):
        return plain(re.search(r'<h2 class="rz-wares-head">(.*?)</h2>', body, re.S)[1])

    # The Shades and the graveyard -----------------------------------------------------------------------------------

    def favor_words(self, favor):
        number = format(favor, ',')
        if favor >= 100:
            return f'{number} favor with Ramius. He can bring you back to life now.'
        return f"{number} favor with Ramius. {100 - favor} more and he'll bring you back to life."

    def test_the_shades_with_each_count_of_torments_and_each_favor(self):
        me = self.dead('ShadesMany')
        for torments, note in ((0, 'No torments left today'), (1, '1 torment left. Each one you win earns favor'), (6, '6 torments left. Each one you win earns favor')):
            for favor in (0, 24, 25, 99, 100, 1240):
                with self.subTest(torments=torments, favor=favor):
                    self.put(me.acctid, gravefights=torments, deathpower=favor)
                    body = self.get(me, 'shades.php', 'Land of the Shades')
                    self.assertRegex(shown(body), r"^You're dead\. Your next day begins in (\d+h )?\d+m, and you wake up alive\. " + re.escape(self.favor_words(favor)))
                    self.assertEqual((self.favor_words(favor), min(100, favor)), self.favor_bar(body))
                    ways = re.search(r'<div class="rz-next rz-next-ways">(.*?)</div>', body, re.S)[1]
                    self.assertEqual(['graveyard.php', 'news.php', 'list.php'], re.findall(r'href="([^"]+)"', ways))
                    self.assertEqual(['G', 'N', 'L'], re.findall(r'accesskey="(.)"', ways))
                    self.assertEqual(['Go to the Graveyard ' + note, 'Daily News', 'List Warriors'], [words(link) for link in re.findall(r'<a [^>]*>(?:<span class="rz-key"[^>]*>.</span>)?(.*?)</a>', ways, re.S)])
                    self.assertEqual(1, ways.count('rz-button-primary'))
                    self.assertIn('rz-button-primary rz-next-main', ways)
                    self.assertNotIn('rz-wayout', body)
                    self.assertNotIn('class="rz-nav"', body)
        order = ["You're dead.", 'favor with Ramius', 'Go to the Graveyard', 'You walk among the dead now, you are a shade.', 'A sepulchral voice intones, "It is now ',
                 'Nearby, some lost souls lament.', 'Lost Souls Lamenting Nearby', 'Despair', 'New Player Help', 'Log Out']
        text_ = shown(body)
        places = [text_.index(part) for part in order]
        self.assertEqual(sorted(places), places, text_)
        self.assertEqual(['petition.php?op=faq', 'login.php?op=logout'], re.findall(r'href="([^"]+)"', re.search(r'<ul class="rz-also rz-also-two rz-shades-quiet">(.*?)</ul>', body, re.S)[1]))
        # The help opens in the same tab, by its key too (maintenance task 70; a window until then).
        self.assertIn('<a href="petition.php?op=faq" accesskey="?" aria-keyshortcuts="?">New Player Help</a>', body)
        self.assertNotIn('data-rz-popup', body)
        self.assertEqual({'graveyard.php', 'news.php', 'list.php', 'petition.php?op=faq', 'login.php?op=logout', 'shades.php'} - self.allowed(me), {'shades.php'})

    def test_the_time_under_an_hour_and_the_talk_a_module_closes(self):
        me = self.dead('ShadesLate')
        epoch = time.strftime('%Y-%m-%d %H:%M:%S +0000', time.gmtime(time.time() - 30 * 86400 - 5 * 3600 - 30 * 60))
        self.put_clock({'game_epoch': epoch, 'gameoffsetseconds': '0'})
        self.put(me.acctid, lastnewday=self.game('echo gmdate("Y-m-d",gametime());'))
        body = self.get(me, 'shades.php', 'Land of the Shades')
        self.assertRegex(shown(body), r"^You're dead\. Your next day begins in [23]?\d+m, and you wake up alive\.")
        self.does('closed')
        body = self.get(me, 'shades.php', 'Land of the Shades')
        self.assertNotIn('Lamenting', body)
        self.assertNotIn('lost souls lament', body)
        self.assertIn('New Player Help', body)

    def test_a_staff_member_has_a_menu_and_a_module_speaks(self):
        me = self.dead('ShadesStaff', superuser=1 | 2 | 16 | 32768)
        self.does('speaks')
        self.clear_hooks()
        body = self.get(me, 'shades.php', 'Land of the Shades')
        self.assertIn('class="rz-nav"', body)
        menu = re.search(r'<nav class="rz-nav".*?</nav>', body, re.S)[0]
        self.assertIn('Superuser', menu)
        self.assertIn('moderate.php', menu)
        self.assertNotIn('petition.php', menu)
        self.assertIn("The fixture's shades line.", shown(body))
        self.assertEqual(1, hooks_ran(self)['shades'])

    def test_the_graveyard_with_each_count_of_torments_and_each_favor(self):
        me = self.dead('YardMany')
        story = ('Your spirit wanders into a lonely graveyard', 'The plaque above the door reads Ramius, Overlord of Death.')
        for torments in (0, 1, 6):
            for favor in (0, 24, 25, 99, 100, 1240):
                with self.subTest(torments=torments, favor=favor):
                    self.put(me.acctid, gravefights=torments, deathpower=favor)
                    self.clear_hooks()
                    body = self.get(me, 'graveyard.php', 'The Graveyard')
                    text_ = shown(body)
                    self.assertEqual(torments > 0, searchform(body))
                    if torments:
                        label = '1 torment left' if torments == 1 else f'{torments} torments left'
                        self.assertTrue(text_.startswith('Look for Something to Torment ' + label), text_)
                        self.assertNotIn('Your soul can bear no more torment', text_)
                    else:
                        self.assertRegex(text_, r'^Your soul can bear no more torment in this afterlife\. Your next day begins in (\d+h )?\d+m\.')
                    self.assertEqual((self.favor_words(favor), min(100, favor)), self.favor_bar(body))
                    tomb = re.search(r'<div class="rz-daybar rz-tomb"><a class="([^"]*)" href="graveyard\.php\?op=enter" accesskey="M"[^>]*>(.*?)</a><span class="rz-hint">(.*?)</span></div>', body, re.S)
                    self.assertEqual(('Enter the Mausoleum', 'Spend your favor.'), (words(keyless(tomb[2])), tomb[3]))
                    self.assertEqual(torments == 0, 'rz-button-primary' in tomb[1])
                    self.assertRegex(body, r'<a class="rz-wayout" href="shades\.php')
                    self.assertNotIn('class="rz-nav"', body)
                    for line in story:
                        self.assertIn(line, text_)
                    self.assertLess(text_.index('favor with Ramius'), text_.index('Enter the Mausoleum'))
                    self.assertLess(text_.index('Enter the Mausoleum'), text_.index(story[0]))
                    self.assertEqual({'graveyard-desc': 1, 'graveyard': 1}, {key: value for key, value in hooks_ran(self).items() if key.startswith('graveyard')})
                    self.assertNotIn('list.php', self.allowed(me))
                    self.assertEqual({'graveyard.php?op=enter', 'shades.php'} - self.allowed(me), set())
        self.assertNotIn('<span class="colLtRed">', content(body).split('Your spirit wanders')[1].split('Ramius')[0])

    # Torments -------------------------------------------------------------------------------------------------------

    def torment(self, client, health=1, favor=None, body=None, **fields):
        """A torment begun by the search, its foe left with `health` hit points: (the search's page)."""
        if favor is not None:
            self.put(client.acctid, deathpower=favor, **fields)
        if body is None:
            body = self.get(client, 'graveyard.php', 'The Graveyard')
        _, fought = self.press(client, body, 'graveyard.php?op=search')
        state = self.read(self.row(client)['badguy'])
        state['enemies'][0]['creaturehealth'] = health
        self.put(client.acctid, badguy=self.serialized(state))
        return self.get(client, 'graveyard.php?op=fight', 'The Graveyard'), state['enemies'][0]

    def test_a_torment_won_shows_the_answer_the_favor_and_the_next_search(self):
        me = self.dead('TormentWin', soulpoints=500, attack=99)
        for favor in (0, 3, 99):
            with self.subTest(favor=favor):
                self.put(me.acctid, gravefights=6, soulpoints=70)
                page, foe = self.torment(me, favor=favor)
                self.assertEqual(['Torment', 'Flee'], [words(face) for face in re.findall(r'<button class="button[^"]*"[^>]*>(.*?)</button>', keyless(re.search(r'<div class="rz-fightbar">(.*?)</div>', page, re.S)[1]), re.S)])
                self.assertIn('data-rz-key="F"', page)
                self.assertIn('data-rz-key="R"', page)
                self.clear_hooks()
                _, won = self.press(me, page, 'graveyard.php?op=fight')
                gained, row = foe['creatureexp'], self.row(me)
                self.assertEqual(('', str(favor + gained)), (row['badguy'], row['deathpower']))
                answer = re.search(r'<section class="rz-answer" role="status">(.*?)</section>', won, re.S)[1]
                self.assertEqual('You Have Tormented ' + foe['creaturename'] + '!', plain(re.search(r'<h2>(.*?)</h2>', answer)[1]))
                told = words(answer)
                self.assertIn(plain(foe['creaturelose'].replace('`', '')) [:8] if False else 'You receive ' + str(gained) + ' favor with Ramius!', told)
                self.assertIn('+' + str(gained) + ' favor', told)
                # In the text color, his name in its own (maintenance task 83), and the player's card no fallen one.
                self.assertEqual([(f'You receive {gained} favor with ', None, False), ('Ramius', 'colLtRed', False), ('!', None, False)], fights.runs(won, f'You receive {gained} favor with'))
                self.assertEqual([[], ['rz-fighter-down']], [card['state'] for card in fights.cards(won)])
                self.assertEqual((self.favor_words(favor + gained), min(100, favor + gained)), self.favor_bar(won))
                self.assertNotIn('Your spirit wanders', won)
                ways = re.search(r'<div class="rz-next rz-next-ways">(.*?)</div>\s*(?:<div class="rz-fightbar rz-placebar">)', won, re.S)
                ways = ways[1] if ways else re.search(r'<div class="rz-next rz-next-ways">(.*)', won, re.S)[1]
                search, tomb = ways.index('graveyard.php?op=search'), ways.index('graveyard.php?op=enter')
                if favor + gained >= 100:
                    self.assertLess(tomb, search)
                else:
                    self.assertLess(search, tomb)
                gold = re.findall(r'class="(button[^"]*)"[^>]*(?:href="graveyard\.php\?op=enter"|data-rz-key="L")', ways) + re.findall(r'href="graveyard\.php\?op=enter"[^>]*', ways)
                self.assertEqual(1, ways.count('rz-button-primary'), ways)
                self.assertEqual(['graveyard.php?op=enter', 'shades.php'], re.findall(r'<a class="button" href="([^"]+)">', re.search(r'<div class="rz-fightbar rz-placebar">(.*?)</div>', won, re.S)[1]))
                self.assertRegex(won, r'<a class="rz-wayout" href="shades\.php')
                self.assertEqual({'graveyard-desc': 1, 'graveyard': 1}, {key: value for key, value in hooks_ran(self).items() if key.startswith('graveyard')})
                self.assertIn('rz-battle-result' if False else 'rz-answer', won)

    def test_two_torments_in_a_row_and_the_last_of_the_day(self):
        me = self.dead('TormentTwice', soulpoints=500, attack=99)
        self.put(me.acctid, gravefights=2)
        page, _ = self.torment(me, favor=0)
        _, won = self.press(me, page, 'graveyard.php?op=fight')
        self.assertEqual('1', self.row(me)['gravefights'])
        self.assertTrue(searchform(won))
        page, _ = self.torment(me, body=won)
        self.assertEqual('0', self.row(me)['gravefights'])
        _, last = self.press(me, page, 'graveyard.php?op=fight')
        self.assertFalse(searchform(last))
        self.assertIn('Your soul can bear no more torment in this afterlife.', shown(last))
        tomb = re.search(r'<a class="([^"]*)" href="graveyard\.php\?op=enter"', last)[1]
        self.assertIn('rz-button-primary', tomb)

    def test_a_torment_lost_takes_the_torments_and_tells_the_next_day(self):
        me = self.dead('TormentLost', soulpoints=1, gravefights=6, deathpower=40)
        page, foe = self.torment(me, health=70)
        self.put(me.acctid, soulpoints=1)
        news = len(self.query('SELECT newsid FROM news'))
        page = self.get(me, 'graveyard.php?op=fight')
        self.clear_hooks()
        for number in range(1, 30):
            self.seed(number)
            page = self.get(me, 'graveyard.php?op=fight')
            _, lost = self.press(me, page, 'graveyard.php?op=fight')
            if self.row(me)['badguy'] == '':
                break
        self.assertEqual(('0', '0', '40'), (self.row(me)['gravefights'], self.row(me)['soulpoints'], self.row(me)['deathpower']))
        answer = re.search(r'<section class="rz-answer rz-answer-lost" role="status">(.*?)</section>', lost, re.S)[1]
        self.assertEqual('You Have Been Defeated by ' + foe['creaturename'], plain(re.search(r'<h2>(.*?)</h2>', answer)[1]))
        told = words(answer)
        self.assertIn('You have been defeated by ' + foe['creaturename'] + '!!!', told)
        self.assertIn('You may not torment any more souls today.', told)
        # The soul's card is a fallen foe's, in the graveyard's word (maintenance task 83).
        yours, theirs = fights.cards(lost)
        self.assertEqual(('Soul', '0 / 70 · DEFEATED', ['rz-fighter-down'], 'lost', '0', '1'), tuple(yours[part] for part in ('label', 'hp', 'state', 'change', 'fill', 'was')))
        self.assertEqual([], theirs['state'])
        self.assertRegex(told, r'Your next day begins in (\d+h )?\d+m\.')
        links = re.findall(r'<a class="([^"]*)" href="([^"]+)"[^>]*>', re.search(r'<div class="rz-next rz-next-ways">(.*?)</div>', lost, re.S)[1])
        self.assertEqual(['graveyard.php?op=enter', 'shades.php'], [href for _, href in links])
        self.assertIn('rz-button-primary', links[0][0])
        self.assertNotIn('rz-wayout', lost)
        self.assertNotIn('Your spirit wanders', lost)
        self.assertEqual(news + 1, len(self.query('SELECT newsid FROM news')))
        self.assertEqual({'graveyard-desc': 1, 'graveyard': 1}, {key: value for key, value in hooks_ran(self).items() if key.startswith('graveyard')})

    def test_a_flight_costs_the_favor_it_says(self):
        me = self.dead('TormentFled', soulpoints=500)
        for favor in (0, 3, 99):
            with self.subTest(favor=favor):
                self.put(me.acctid, deathpower=favor, gravefights=6, badguy='')
                body = self.get(me, 'graveyard.php', 'The Graveyard')
                _, fight = self.press(me, body, 'graveyard.php?op=search')
                for number in range(1, 40):
                    self.seed(number)
                    page = self.get(me, 'graveyard.php?op=fight')
                    _, fled = self.press(me, page, 'graveyard.php?op=run')
                    if self.row(me)['badguy'] == '':
                        break
                    self.assertIn('summoned back', shown(fled))
                    self.put(me.acctid, deathpower=favor)
                paid = favor - int(self.row(me)['deathpower'])
                told = shown(fled)
                self.assertIn('Ramius curses you for your cowardice.', told)
                if favor:
                    self.assertGreater(paid, 0)
                    self.assertIn(f'You have LOST {paid} favor with Ramius.', told)
                    self.assertIn('\u2212' + str(paid) + ' favor', told)
                else:
                    self.assertNotIn('LOST', told)
                    self.assertNotIn('rz-gains', fled)
                self.assertTrue(searchform(fled))
                self.assertIn('Your spirit wanders', told)
                self.assertLess(told.index('cowardice'), told.index('Your spirit wanders'))
                self.assertIn('rz-fightbar rz-placebar', fled)

    def test_automatic_fighting_stays_in_the_torment(self):
        self.setting('autofight', 1)
        me = self.dead('TormentAuto', soulpoints=500, attack=99)
        page, foe = self.torment(me, health=3, favor=10)
        labels = [words(face) for face in re.findall(r'<button class="button[^"]*"[^>]*>(.*?)</button>', keyless(page), re.S)]
        self.assertEqual(['Torment', 'Flee', 'For 5 Rounds', 'For 10 Rounds'], labels)
        _, done = self.press(me, page, 'graveyard.php?op=fight', rounds='ten')
        self.assertEqual('', self.row(me)['badguy'])
        self.assertIn('You Have Tormented', done)

    # The mausoleum --------------------------------------------------------------------------------------------------

    WORTH = ('Ramius speaks, "I am not yet impressed with your efforts. Continue my work, and we may speak further."',
             'Ramius speaks, "I am moderately impressed with your efforts. A minor favor I now grant to you, but continue my work, and I may yet have more power to bestow."',
             'Ramius speaks, "You have impressed me indeed. I shall grant you the ability to visit your foes in the mortal world."')

    def test_the_mausoleum_at_each_step_of_favor(self):
        me = self.dead('TombSteps', level=4, soulpoints=50)
        cost = 3  # round(10 * (70 - 50) / 70)
        for favor in (0, 2, 3, 24, 25, 99, 100, 140):
            with self.subTest(favor=favor):
                self.put(me.acctid, deathpower=favor, soulpoints=50, gravefights=6)
                self.clear_hooks()
                body = self.get(me, 'graveyard.php?op=enter', 'The Mausoleum')
                text_ = shown(body)
                self.assertTrue(text_.startswith(self.WORTH[0 if favor < 25 else 1 if favor < 100 else 2]), text_[:200])
                self.assertEqual(f'You Have {favor:,} Favor With Ramius', self.lord(body))
                soul, haunt, back = rows(body)
                self.assertEqual(('Restore Your Soul', 'Haunt a Foe', 'Resurrection'), (soul['name'], haunt['name'], back['name']))
                self.assertEqual('Back to 70 soul points, your health down here.', soul['line'])
                self.assertEqual('Try to haunt another player. If it works, they lose a forest fight.', haunt['line'])
                self.assertEqual('Back to life now, with 6 fewer forest fights today.', back['line'])
                if favor >= cost:
                    self.assertEqual(('form', 'graveyard.php?op=restore', f'Restore 3 favor'), (soul['kind'], soul['address'], soul['face']))
                    self.assertEqual('Restore Your Soul, 3 favor', soul['label'])
                else:
                    self.assertEqual(('quiet', 'graveyard.php?op=restore', f'3 favor {3 - favor} short'), (soul['kind'], soul['address'], soul['face']))
                if favor >= 25:
                    self.assertEqual(('link', 'graveyard.php?op=haunt', 'Haunt 25 favor', 'Haunt a Foe, 25 favor'), (haunt['kind'], haunt['address'], haunt['face'], haunt['label']))
                else:
                    self.assertEqual(('short', f'25 favor {25 - favor} short', True), (haunt['kind'], haunt['face'], haunt['far']))
                if favor >= 100:
                    self.assertEqual(('form', 'newday.php?resurrection=true', 'Resurrection 100 favor', 'Resurrection, 100 favor'), (back['kind'], back['address'], back['face'], back['label']))
                else:
                    self.assertEqual(('short', f'100 favor {100 - favor} short', True), (back['kind'], back['face'], back['far']))
                self.assertIn('You enter the mausoleum and find yourself in a cold, stark marble chamber.', text_)
                self.assertIn('"Your mortal coil has forsaken you.', text_)
                self.assertLess(text_.index('Resurrection'), text_.index('You enter the mausoleum'))
                self.assertRegex(body, r'<a class="rz-wayout" href="graveyard\.php')
                self.assertEqual({'mausoleum': 1, 'header-graveyard': 1}, {key: value for key, value in hooks_ran(self).items() if key in ('mausoleum', 'header-graveyard', 'ramiusfavors')})
                self.assertIn('shades.php', self.allowed(me))
        for address in ('graveyard.php?op=question', 'graveyard.php?op=resurrection', 'graveyard.php?op=restore'):
            self.put(me.acctid, deathpower=140, soulpoints=50)
            before = self.row(me)
            page = self.get(me, address, 'The Mausoleum')
            self.assertEqual(('140', '50'), (self.row(me)['deathpower'], self.row(me)['soulpoints']))
            self.assertEqual(['Restore Your Soul', 'Haunt a Foe', 'Resurrection'], [row['name'] for row in rows(page)])
        self.assertNotIn('ramiusfavors', hooks_ran(self))

    def test_a_module_keeps_a_place_and_speaks_on_the_mausoleum(self):
        me = self.dead('TombLeads', deathpower=5)
        self.does('leads', 'speaks')
        body = self.get(me, 'graveyard.php?op=enter', 'The Mausoleum')
        self.assertIn('class="rz-nav"', body)
        self.assertIn('The Fixture Crypt', body)
        self.assertIn("The fixture's mausoleum line.", shown(body))

    def test_the_soul_whole_free_affordable_too_dear_and_at_zero(self):
        me = self.dead('TombSoul', level=1, soulpoints=55, deathpower=10)  # level 1: at most 55
        with self.subTest('whole'):
            body = self.get(me, 'graveyard.php?op=enter')
            soul = rows(body)[0]
            self.assertEqual(('quiet', 'graveyard.php?op=restore', 'Whole'), (soul['kind'], soul['address'], soul['face']))
            body = self.get(me, 'graveyard.php?op=restore', 'The Mausoleum')
            self.assertIn('Ramius sighs and mumbles something about, "just \'cause they\'re dead, does that mean they don\'t have to think?"', shown(body))
            self.assertIn("Perhaps you'd like to actually need restoration before you ask for it.", shown(body))
            self.assertNotIn('action="graveyard.php?op=restore"', body)
        with self.subTest('free'):
            self.put(me.acctid, soulpoints=53, deathpower=0)
            body = self.get(me, 'graveyard.php?op=enter')
            soul = rows(body)[0]
            self.assertEqual(('form', 'Restore Free', 'Restore Your Soul, Free'), (soul['kind'], soul['face'], soul['label']))
            _, restored = self.press(me, body, 'graveyard.php?op=restore')
            self.assertEqual(('55', '0'), (self.row(me)['soulpoints'], self.row(me)['deathpower']))
            answer = re.search(r'<section class="rz-answer" role="status">(.*?)</section>', restored, re.S)[1]
            self.assertIn('+2 soul points', words(answer))
            self.assertNotIn('\u2212', words(answer))
            self.assertIn('at the cost of 0 favor', words(answer))
        with self.subTest('at zero, affordable'):
            self.put(me.acctid, soulpoints=0, deathpower=12)
            body = self.get(me, 'graveyard.php?op=enter')
            self.assertEqual('Restore 10 favor', rows(body)[0]['face'])
            _, restored = self.press(me, body, 'graveyard.php?op=restore')
            self.assertEqual(('55', '2'), (self.row(me)['soulpoints'], self.row(me)['deathpower']))
            answer = words(re.search(r'<section class="rz-answer" role="status">(.*?)</section>', restored, re.S)[1])
            self.assertIn('Your Soul Is Restored', answer)
            self.assertIn('Ramius calls you weak for needing restoration', answer)
            self.assertIn('+55 soul points', answer)
            self.assertIn('\u221210 favor', answer)
            self.assertEqual('You Have 2 Favor With Ramius', self.lord(restored))
            self.assertEqual('Whole', rows(restored)[0]['face'])
            # The same form again is the same page, and nothing is paid.
            before = self.everything(me)
            status, _, again = me.request(*self.form(body, 'graveyard.php?op=restore'))
            self.assertEqual(409, status)
            self.assertIn('calls you weak', again)
            self.assertEqual((before['account']['deathpower'], before['account']['soulpoints']), (self.row(me)['deathpower'], self.row(me)['soulpoints']))
        with self.subTest('too dear'):
            self.put(me.acctid, soulpoints=0, deathpower=3)
            body = self.get(me, 'graveyard.php?op=enter')
            soul = rows(body)[0]
            self.assertEqual(('quiet', '10 favor 7 short'), (soul['kind'], soul['face']))
            body = self.get(me, 'graveyard.php?op=restore', 'The Mausoleum')
            self.assertIn('Ramius curses you and throws you from the Mausoleum', shown(body))
            self.assertEqual(('0', '3'), (self.row(me)['soulpoints'], self.row(me)['deathpower']))
        with self.subTest('no torments left'):
            self.put(me.acctid, soulpoints=20, deathpower=30, gravefights=0)
            body = self.get(me, 'graveyard.php?op=enter')
            self.assertIn("You have no torments left today, so it won't help until your next day, which fills it for nothing.", rows(body)[0]['line'])
            self.put(me.acctid, gravefights=1)
            self.assertNotIn('no torments left', rows(self.get(me, 'graveyard.php?op=enter'))[0]['line'])

    def test_a_refused_restore_says_why_and_leads_back_to_the_mausoleum(self):
        me = self.dead('TombWhy', level=4, soulpoints=10, deathpower=30)
        body = self.get(me, 'graveyard.php?op=enter')
        request = self.form(body, 'graveyard.php?op=restore')
        self.put(me.acctid, deathpower=1)
        status, _, answer = me.request(*request)
        self.assertEqual(409, status)
        self.assertIn('curses you and throws you from the Mausoleum', words(answer))
        self.assertIn('href="graveyard.php?op=enter', answer)
        self.assertEqual(('10', '1'), (self.row(me)['soulpoints'], self.row(me)['deathpower']))

    def test_the_forest_fights_a_resurrection_takes_or_gives(self):
        me = self.dead('TombTurns', deathpower=10, dragonpoints=self.serialized(['ff', 'ff']), dragonkills=2)
        for setting, line in (('-6', 'with 6 fewer forest fights today.'), ('0', 'with all your forest fights.'), ('3', 'with 3 more forest fights today.'),
                              ('-50%', 'with 6 fewer forest fights today.'), ('20%', 'with 2 more forest fights today.'), ('-1', 'with 1 fewer forest fight today.'),
                              ('1', 'with 1 more forest fight today.'), ('-100%', 'with 12 fewer forest fights today.'), ('nonsense', '')):
            with self.subTest(setting=setting):
                self.setting('resurrectionturns', setting)
                expected = 'Back to life now, ' + line if line else 'Back to life now.'
                self.assertEqual(expected, rows(self.get(me, 'graveyard.php?op=enter'))[2]['line'])

    # Haunting -------------------------------------------------------------------------------------------------------

    def test_the_haunting_page_and_who_is_found(self):
        me = self.dead('HauntSeeker', deathpower=25)
        victim = self.account('HauntFound')
        self.put(victim, name='Yeoman Corwin', level=9, race='Elf', hauntedby='', locked=0)
        body = self.get(me, 'graveyard.php?op=haunt', 'Haunt a Foe')
        self.assertTrue(shown(body).startswith('Ramius is impressed with your actions, and grants you the power to haunt a foe. Who would you like to haunt?'), shown(body))
        self.assertIn('<form action="graveyard.php?op=haunt2" method="POST" class="rz-find">', body)
        self.assertRegex(body, r'<a class="rz-wayout" href="graveyard\.php\?op=enter')
        found = self.find(me, 'Corwin')
        self.assertIn('value="Corwin"', found)
        self.assertIn('Ramius will allow you to try to haunt these people:', shown(found))
        self.assertIn('Level 9 Elf', shown(found))
        self.assertIn('aria-label="Haunt Yeoman Corwin, 25 favor"', found)
        self.assertIn("If it works they lose a forest fight on their next day. If it fails, the favor's gone. Either way, it's in the news.", shown(found))
        self.assertEqual('25', self.row(me)['deathpower'])
        self.assertIn('could find no one who matched the name you gave him.', shown(self.find(me, 'Nobody Has This')))
        self.put(victim, hauntedby='Another Ghost')
        found = self.find(me, 'Corwin')
        self.assertIn('That person has already been haunted, please select another target', shown(found))
        self.assertNotIn('aria-label="Haunt Yeoman Corwin', found)
        page = self.get(me, 'graveyard.php?op=haunt3&name=HauntFound', 'Haunt a Foe')
        self.assertIn('That person has already been haunted', shown(page))
        self.assertNotIn('action="graveyard.php?op=haunt3', page)
        self.put(me.acctid, deathpower=24)
        for address in ('graveyard.php?op=haunt', 'graveyard.php?op=haunt3&name=HauntFound'):
            page = self.get(me, address, 'The Mausoleum')
            self.assertEqual('You Have 24 Favor With Ramius', self.lord(page))
        self.assertEqual('The Mausoleum', re.search(r'<h1[^>]*>([^<]*)', self.find(me, 'Corwin'))[1])

    def test_a_hundred_found_are_listed_and_a_hundred_and_one_are_too_many(self):
        me = self.dead('HauntCrowd', deathpower=25)
        columns = [key for key in self.row(me) if key != 'acctid']
        template = self.row(me)
        made = []
        for number in range(101):
            values = {**{key: template[key] for key in columns}, 'login': f'crowd{number}', 'name': f'Crowd Member {number:03}', 'locked': 0, 'superuser': 0, 'loggedin': 0}
            self.query('INSERT INTO accounts (' + ','.join(f'`{key}`' for key in columns) + ') VALUES (' + ','.join('?' * len(columns)) + ')', [values[key] for key in columns])
            made.append(int(self.query('SELECT acctid FROM accounts WHERE login=?', [f'crowd{number}'])[0]['acctid']))
        self.made.extend(made)
        found = self.find(me, 'Crowd Member')
        self.assertIn('Ramius thinks you should narrow down the number of people you wish to haunt.', shown(found))
        self.assertNotIn('<li class="rz-who', found)
        self.query('DELETE FROM accounts WHERE acctid=?', [made[-1]])
        found = self.find(me, 'Crowd Member')
        self.assertEqual(100, found.count('<li class="rz-who'))

    def test_a_name_with_markup_a_quote_and_wildcards_is_text(self):
        me = self.dead('HauntOdd', deathpower=25)
        odd = "`2O'Reilly <img src=x> 50% _a_ \"q\""
        victim = self.account('HauntNames')
        self.put(victim, name=odd, level=1, race='Human', locked=0, hauntedby='')
        found = self.find(me, "O'Reilly")
        self.assertNotIn('<img src=x>', found)
        self.assertIn("O'Reilly <img src=x> 50% _a_ \"q\"", html.unescape(found))
        for typed in ('50%', '_a_', '"q"', '<img'):
            with self.subTest(typed=typed):
                page = self.find(me, typed)
                self.assertEqual(1, page.count('<li class="rz-who'))
                self.assertIn(f'value="{html.escape(typed)}"', page)
        self.assertEqual(0, self.find(me, '%%%').count('<li class="rz-who'))

    def test_a_haunting_won_and_each_of_its_failures_with_the_dice_held(self):
        me = self.dead('Haunter', level=0, deathpower=200, name='Haunting Ghost')
        victim = self.account('HauntFailed')
        self.put(victim, name='Sleeper', level=0, race='Human', locked=0, hauntedby='')
        failures = ['they sneezed, and missed it completely', "they're sleeping and are completely unaware of your presence", 'trip over your ghostly tail',
                    'something about eating sausage', 'declaring, "Neat!" and trying to catch you', 'panic at the sight of a ghost']
        seen = {}
        for number in range(1, 200):
            self.seed(number)
            self.put(me.acctid, deathpower=200)
            page = self.get(me, 'graveyard.php?op=haunt3&name=HauntFailed', 'Haunt a Foe')
            news = self.query('SELECT COUNT(*) AS n FROM news')[0]['n']
            _, result = self.press(me, page, 'graveyard.php?op=haunt3&name=HauntFailed')
            answer = re.search(r'<section class="rz-answer rz-answer-lost" role="status">(.*?)</section>', result, re.S)[1]
            self.assertEqual('The Haunting Failed', plain(re.search(r'<h2>(.*?)</h2>', answer)[1]))
            told = words(answer)
            found = [n for n, line in enumerate(failures) if line in told]
            self.assertEqual(1, len(found), told)
            self.assertIn('Sleeper', told)
            self.assertIn('\u221225 favor', told)
            self.assertEqual(('175', ''), (self.row(me)['deathpower'], self.query('SELECT hauntedby FROM accounts WHERE acctid=?', [victim])[0]['hauntedby']))
            self.assertEqual(int(news) + 1, int(self.query('SELECT COUNT(*) AS n FROM news')[0]['n']))
            seen[found[0]] = number
            if len(seen) == 6:
                break
        self.assertEqual(set(range(6)), set(seen), 'each of the six failures, with the dice held')
        self.assertEqual(['graveyard.php?op=haunt', 'graveyard.php?op=enter'], re.findall(r'href="([^"]+)"', re.search(r'<ul class="rz-also rz-people-links">(.*?)</ul>', result, re.S)[1]))
        self.assertRegex(result, r'<a class="rz-wayout" href="graveyard\.php')
        self.assertEqual({'graveyard.php?op=haunt', 'graveyard.php?op=enter', 'graveyard.php', 'shades.php'} - self.allowed(me), set())
        self.put(me.acctid, level=100000, deathpower=40)
        self.seed(1)
        page = self.get(me, 'graveyard.php?op=haunt3&name=HauntFailed')
        request, result = self.press(me, page, 'graveyard.php?op=haunt3&name=HauntFailed')
        answer = re.search(r'<section class="rz-answer" role="status">(.*?)</section>', result, re.S)[1]
        self.assertEqual('You Haunted Sleeper', plain(re.search(r'<h2>(.*?)</h2>', answer)[1]))
        self.assertIn('You have successfully haunted Sleeper!', words(answer))
        self.assertEqual(('15', 'Haunting Ghost'), (self.row(me)['deathpower'], self.query('SELECT hauntedby FROM accounts WHERE acctid=?', [victim])[0]['hauntedby']))
        self.assertNotIn('graveyard.php?op=haunt"', result)
        self.assertEqual(['graveyard.php?op=enter'], re.findall(r'href="([^"]+)"', re.search(r'<ul class="rz-also rz-people-links">(.*?)</ul>', result, re.S)[1]))
        # Sent again, the same page, and nothing more is done.
        status, _, again = me.request(*request)
        self.assertEqual(409, status)
        self.assertIn('You Haunted Sleeper', again)
        self.assertEqual('15', self.row(me)['deathpower'])
        self.assertEqual(1, int(self.query('SELECT COUNT(*) AS n FROM mail WHERE msgto=?', [victim])[0]['n']))

    def test_a_haunters_name_is_cut_between_a_color_and_its_letter(self):
        """Maintenance task 89: 50 letters are kept of a name, and never the half of a color mark at the end of them."""
        for number, (name, kept) in enumerate([('`4' + 'Abcdefgh' * 6 + 'x`0', None), ('`4' + 'Abcdefgh' * 5 + 'Abcdefg`0', '`4' + 'Abcdefgh' * 5 + 'Abcdefg'), ('`4' + 'Abcdefgh' * 5 + 'Abcdef``x`0', None),
                                               ('`4' + 'Äbcdefgh' * 5 + 'Äbcdefg`^x`0', '`4' + 'Äbcdefgh' * 5 + 'Äbcdefg'), ('`4Short`0', '`4Short`0')]):
            with self.subTest(name=name):
                me = self.ready(f'Cut{number}', name=name, level=100000, deathpower=40)
                victim = self.account(f'CutVictim{number}')
                self.put(victim, name='Sleeper', level=0, race='Human', locked=0, hauntedby='')
                self.seed(1)
                page = self.get(me, f'graveyard.php?op=haunt3&name=CutVictim{number}', 'Haunt a Foe')
                self.press(me, page, f'graveyard.php?op=haunt3&name=CutVictim{number}')
                self.assertEqual(name[:50] if kept is None else kept, self.query('SELECT hauntedby FROM accounts WHERE acctid=?', [victim])[0]['hauntedby'])

    def test_haunted_by_another_between_the_page_and_the_press_and_two_rows_at_once(self):
        me = self.dead('HauntRace', level=100000, deathpower=100)
        first, second = self.account('HauntOne'), self.account('HauntTwo')
        for who, name in ((first, 'Racer One'), (second, 'Racer Two')):
            self.put(who, name=name, level=0, race='Human', locked=0, hauntedby='')
        found = self.find(me, 'Racer')
        one, two = self.form(found, 'graveyard.php?op=haunt3&name=HauntOne'), self.form(found, 'graveyard.php?op=haunt3&name=HauntTwo')
        self.put(first, hauntedby='Another Ghost')
        status, _, body = me.request(*one)
        self.assertEqual(409, status)
        self.assertIn('That person has already been haunted, please select another target', words(body))
        self.assertIn('href="graveyard.php?op=enter', body)
        self.assertEqual(('100', 'Another Ghost'), (self.row(me)['deathpower'], self.query('SELECT hauntedby FROM accounts WHERE acctid=?', [first])[0]['hauntedby']))
        self.put(first, hauntedby='')
        found = self.find(me, 'Racer')
        one, two = self.form(found, 'graveyard.php?op=haunt3&name=HauntOne'), self.form(found, 'graveyard.php?op=haunt3&name=HauntTwo')
        got = self.together(me, one, two)
        # The other row is refused: its address is no longer one the player's page allows.
        statuses = sorted(status for status, _ in got)
        self.assertEqual(200, statuses[0], 'two rows at once: one haunting')
        self.assertIn(statuses[1], (302, 409))
        self.assertEqual('75', self.row(me)['deathpower'])
        haunted = [self.query('SELECT hauntedby FROM accounts WHERE acctid=?', [who])[0]['hauntedby'] for who in (first, second)]
        self.assertEqual(1, sum(1 for name in haunted if name))

    def together(self, client, first, second):
        got, barrier = [None, None], threading.Barrier(2)

        def go(at, request):
            barrier.wait()
            status, _, body = client.request(*request)
            got[at] = (status, body)
        threads = [threading.Thread(target=go, args=item) for item in enumerate((first, second))]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(60)
        return got

    # A press when the player changes as a page ends ---------------------------------------------------------------

    def test_every_first_press_works_when_a_module_changes_the_player_as_the_page_ends(self):
        self.does('footer')
        me = self.dead('Footer', level=100000 if False else 4, deathpower=150, soulpoints=20, gravefights=6)
        body = self.get(me, 'graveyard.php', 'The Graveyard')
        _, fight = self.press(me, body, 'graveyard.php?op=search')
        self.assertNotEqual('', self.row(me)['badguy'])
        _, round_ = self.press(me, fight, 'graveyard.php?op=fight')
        for number in range(1, 40):
            self.seed(number)
            page = self.get(me, 'graveyard.php?op=fight')
            _, fled = self.press(me, page, 'graveyard.php?op=run')
            if self.row(me)['badguy'] == '':
                break
        self.seed(1)
        self.put(me.acctid, soulpoints=20, deathpower=150)
        body = self.get(me, 'graveyard.php?op=enter')
        _, restored = self.press(me, body, 'graveyard.php?op=restore')
        self.assertEqual('70', self.row(me)['soulpoints'])
        victim = self.account('FooterVictim')
        self.put(victim, name='Footer Target', level=0, race='Human', locked=0, hauntedby='')
        found = self.find(me, 'Footer Target')
        before = int(self.row(me)['deathpower'])
        self.press(me, found, 'graveyard.php?op=haunt3&name=FooterVictim')
        self.assertLess(int(self.row(me)['deathpower']), before)
        self.put(me.acctid, deathpower=150)
        body = self.get(me, 'graveyard.php?op=enter')
        _, resurrected = self.press(me, body, 'newday.php?resurrection=true', resurrection='ramius')
        self.assertEqual('1', self.row(me)['alive'], shown(resurrected))

    # Resurrection ---------------------------------------------------------------------------------------------------

    def ready(self, login, **fields):
        values = dict(deathpower=150, lastnewday=self.today, resurrections=2, age=12, goldinbank=1000, turns=2, hauntedby='', weapon='Broadsword')
        return self.dead(login, **{**values, **fields})

    def resurrect(self, client, body=None):
        body = body or self.get(client, 'graveyard.php?op=enter', 'The Mausoleum')
        return self.press(client, body, 'newday.php?resurrection=true', resurrection='ramius')

    def day_rows(self, body):
        listed = re.search(r'<ul class="rz-today">(.*?)</ul>', body, re.S)[1]
        return {plain(what): (plain(number), plain(note)) for number, what, note in re.findall(r'<li>.*?<b>(.*?)</b> <span>(.*?)</span></div><p>(.*?)</p></li>', listed, re.S)}

    def test_a_resurrection_looks_like_a_new_day_with_the_ritual_under_it(self):
        me = self.ready('Returner', hauntedby='A Ghost')
        request, done = self.resurrect(me)
        row = self.row(me)
        self.assertEqual(('1', '50', '3', '13', ''), (row['alive'], row['deathpower'], row['resurrections'], row['age'], row['hauntedby']))
        self.assertEqual('Resurrected!', html.unescape(re.search(r'<h1[^>]*>([^<]*)', done)[1]))
        text_ = shown(done)
        self.assertTrue(text_.startswith('You are resurrected! This is resurrection number 3. You open your eyes to discover that a new day has been bestowed upon you. It is day number 13.'), text_)
        listed = self.day_rows(done)
        self.assertEqual(row['turns'], listed['forest fights'][0])
        self.assertIn('6 lost to coming back', listed['forest fights'][1])
        self.assertIn('1 lost to a haunting', listed['forest fights'][1])
        self.assertNotIn('low spirits', listed['forest fights'][1])
        self.assertEqual('+30', listed['gold in the bank'][0])
        self.assertRegex(done, r'<a href="village\.php\?c=1(&amp;c=[0-9-]+)?"[^>]*class="button rz-button-primary rz-button-big">Go On to Degolburg</a>')
        order = ['You are resurrected!', 'forest fights', 'Go On to Degolburg', 'Ramius waves his skeletal arms', 'Noitcerruser', 'It is a New Day!', 'Turns for today set to 10.',
                 'Gold earned from interest: 30.', 'You have been haunted by A Ghost']
        places = [text_.index(part) for part in order]
        self.assertEqual(sorted(places), places, text_)
        self.assertEqual({'village.php?c=1'}, self.allowed(me) - {'newday.php?resurrection=true'})
        # A reload of the press is the same page; nothing more is done.
        before = self.row(me)
        status, _, again = me.request(*request)
        self.assertEqual(409, status)
        self.assertIn('You are resurrected!', again)
        self.assertEqual((before['deathpower'], before['resurrections'], before['age'], before['goldinbank']),
                         (self.row(me)['deathpower'], self.row(me)['resurrections'], self.row(me)['age'], self.row(me)['goldinbank']))

    def test_a_name_stored_with_half_a_color_mark_reads_right_after_a_resurrection(self):
        me = self.ready('ReturnHalf', hauntedby='`4' + 'Abcdefgh' * 5 + 'Abcdefg`')
        _, done = self.resurrect(me)
        self.assertIn('You have been haunted by <span class=\'colDkRed\'>' + 'Abcdefgh' * 5 + 'Abcdefg</span>; as a result, you lose a forest fight!', done)
        self.assertEqual('', self.row(me)['hauntedby'])

    def test_the_bank_in_a_debt_over_the_limit_and_without_work(self):
        for login, fields, note, change in (('ReturnDebt', dict(goldinbank=-105), '3% interest', '+3'), ('ReturnRich', dict(goldinbank=100000), 'No interest today. The bank pays none on 100,000 gold or more.', '+0'),
                                            ('ReturnIdle', dict(goldinbank=1000, turns=9), 'No interest today. The bankers only pay those who work for it.', '+0')):
            with self.subTest(login):
                me = self.ready(login, **fields)
                before = int(self.row(me)['goldinbank'])
                _, done = self.resurrect(me)
                listed = self.day_rows(done)
                what = 'gold owed to the bank' if before < 0 else 'gold in the bank'
                self.assertEqual((change, note), listed[what])
                paid = int(self.row(me)['goldinbank']) - before
                if before < 0:
                    self.assertIn(f'Interest Accrued on Debt: {-paid} gold.', shown(done))
                elif paid:
                    self.assertIn(f'Gold earned from interest: {paid}.', shown(done))

    def test_the_form_holds_until_something_of_it_changes(self):
        for name, change in (('favor', lambda me: self.put(me.acctid, deathpower=149)), ('setting', lambda me: self.setting('resurrectionturns', -5)),
                             ('mount', None), ('too little', lambda me: self.put(me.acctid, deathpower=99))):
            with self.subTest(name):
                me = self.ready('Holds' + name.replace(' ', ''), **({'hashorse': self.query('SELECT mountid FROM mounts ORDER BY mountid LIMIT 1')[0]['mountid']} if name == 'mount' else {}))
                body = self.get(me, 'graveyard.php?op=enter', 'The Mausoleum')
                request = self.form(body, 'newday.php?resurrection=true', resurrection='ramius')
                if change:
                    change(me)
                else:
                    mount = self.query('SELECT mountid,mountforestfights FROM mounts ORDER BY mountid LIMIT 1')[0]
                    self.query('UPDATE mounts SET mountforestfights=mountforestfights+1 WHERE mountid=?', [mount['mountid']])
                before = self.row(me)
                status, _, answer = me.request(*request)
                self.assertEqual(409, status, said(answer)[:600])
                self.assertEqual((before['deathpower'], before['alive'], before['age'], before['goldinbank']), (self.row(me)['deathpower'], self.row(me)['alive'], self.row(me)['age'], self.row(me)['goldinbank']))
                self.assertIn('href="graveyard.php?op=enter', answer)
                if name == 'too little':
                    self.assertIn('I am moderately impressed with your efforts.', words(answer))
                if name == 'mount':
                    self.query('UPDATE mounts SET mountforestfights=? WHERE mountid=?', [mount['mountforestfights'], mount['mountid']])
                self.setting('resurrectionturns', -6)

    def test_two_presses_at_once_resurrect_once(self):
        me = self.ready('ReturnTwice')
        body = self.get(me, 'graveyard.php?op=enter')
        request = self.form(body, 'newday.php?resurrection=true', resurrection='ramius')
        got = self.together(me, request, request)
        self.assertEqual([200, 409], sorted(status for status, _ in got))
        for _, page in got:
            self.assertIn('You are resurrected!', page)
        row = self.row(me)
        self.assertEqual(('50', '3', '13'), (row['deathpower'], row['resurrections'], row['age']))

    def test_a_new_day_that_is_due_and_an_unfinished_character(self):
        me = self.ready('ReturnDue')
        self.put(me.acctid, lastnewday='2000-01-01')
        self.allow(me.acctid, 'graveyard.php?op=enter')
        status, headers, _ = me.request('graveyard.php?op=enter')
        self.assertEqual((302, 'newday.php'), (status, headers['Location'].split('?')[0]))
        me = self.ready('ReturnUnfinished')
        self.put(me.acctid, specialty='')
        self.allow(me.acctid, 'graveyard.php?op=enter')
        status, headers, _ = me.request('graveyard.php?op=enter')
        self.assertEqual((302, 'newday.php'), (status, headers['Location'].split('?')[0]))
        self.assertEqual(('0', '150'), (self.row(me)['alive'], self.row(me)['deathpower']))

    # What a host and a player meet ----------------------------------------------------------------------------------

    def test_a_hosts_own_name_holds_everywhere(self):
        self.setting('deathoverlord', "`5Mal'ak <b>%s</b> 50% \"x\"")
        name = "Mal'ak <b>%s</b> 50% \"x\""
        me = self.dead('Named', deathpower=140, soulpoints=10)
        for address, needed in (('shades.php', f'140 favor with {name}. He can bring you back to life now.'),
                                ('graveyard.php', f'The plaque above the door reads {name}, Overlord of Death.'),
                                ('graveyard.php?op=enter', f'You Have 140 Favor With {name}'),
                                ('graveyard.php?op=haunt', f'{name} is impressed with your actions')):
            with self.subTest(address):
                body = self.get(me, address)
                self.assertNotIn('<b>%s</b>', body)
                self.assertIn(needed, html.unescape(shown(body)))
        _, done = self.resurrect(me)
        self.assertIn(f'{name} waves his skeletal arms', html.unescape(shown(done)))
        self.assertNotIn('<b>%s</b>', done)

    def test_the_news_and_the_warriors_lead_the_dead_back_to_the_shades(self):
        me = self.dead('Readers')
        for address in ('news.php', 'list.php'):
            with self.subTest(address):
                body = self.get(me, address)
                self.assertRegex(body, r'<a class="rz-wayout" href="shades\.php[^"]*"[^>]*>.*?The Shades')
        self.assertNotIn('graveyard.php', self.allowed(me))

    def test_an_older_template_and_the_safe_frame_give_whole_pages(self):
        with self.older_template('next|nextform|nextlink|nextkey|nextword|placebar|placelink|daytwo|daylist|dayrow|dayicon|daybar|dayway|daystory|lead|wayout', 8):
            me = self.dead('OldFrame', deathpower=140, soulpoints=20)
            for address, title in (('shades.php', 'Land of the Shades'), ('graveyard.php', 'The Graveyard'), ('graveyard.php?op=enter', 'The Mausoleum'), ('graveyard.php?op=haunt', 'Haunt a Foe')):
                self.get(me, address, title)
            _, done = self.resurrect(me)
            self.assertIn('You are resurrected!', done)

    # 1.1.2 ----------------------------------------------------------------------------------------------------------

    def historical(self, name):
        return subprocess.run(['git', 'show', f'{HISTORICAL}:{name}'], cwd=ROOT, check=True, capture_output=True, text=True).stdout

    def test_every_line_of_1_1_2s_pages_of_the_dead_is_still_in_the_game(self):
        files = ['shades.php', 'graveyard.php', 'lib/graveyard/case_default.php', 'lib/graveyard/case_enter.php', 'lib/graveyard/case_haunt.php', 'lib/graveyard/case_haunt2.php',
                 'lib/graveyard/case_haunt3.php', 'lib/graveyard/case_question.php', 'lib/graveyard/case_restore.php', 'lib/graveyard/case_resurrection.php']
        now = ''.join((ROOT / path).read_text() for path in
                      ['shades.php', 'lib/graveyard_view.php', 'lib/graveyard_combat.php', 'lib/restore_authority.php', 'lib/ramius_resurrection.php', 'lib/ramius_outcomes.php']
                      + [f'lib/graveyard/case_{name}.php' for name in ('default', 'enter', 'haunt', 'haunt2', 'haunt3', 'question', 'restore', 'resurrection')])
        plainly = lambda text_: text_.replace('\\$', '$').replace('\\"', '"')  # noqa: E731
        now = plainly(now)
        gone = {
            # The pages' own headings, which their titles say now.
            '`)`c`bThe Graveyard`b`c', '`)`b`cThe Mausoleum`c`b', '`)`c`bThe Mausoleum`b`c',
            # What he says of your favor stands on the mausoleum with the number in its heading.
            '`n`nYou have `6%s`) favor with `$%s`).',
            # The table of who was found is a list of rows.
            'Name', 'Level', 'Search',
            # "You Have Tormented %s!" is the answer's heading.
            '`b`$You have tormented %s!`0`b`n',
            # The port's own words since before this task, without 1.1.2's codes.
            '`)As you try to flee, you are summoned back to the fight!`n`n',
        }
        missing = []
        for path in files:
            for string in re.findall(r'(?<![\w>])(?:output|output_notl|translate_inline)\(\s*"((?:[^"\\]|\\.)*)"', self.historical(path)):
                string = plainly(string)
                if string in gone or not re.search(r'[A-Za-z]{3}', string):
                    continue
                if string not in now:
                    missing.append((path, string))
        self.assertEqual([], missing)

    # The bank's line ------------------------------------------------------------------------------------------------

    def bank_lines(self, path):
        """The bank's block of a day's outcomes, run for every balance from 0 to 5,000 and for debts, at each rate: the number each line says."""
        source = (ROOT / path).read_text()
        block = source[source.index('$interestrate = e_rand'):source.index('//clear all standard buffs')]
        code = """define('RESURRECTION_ENTRY', true); require 'src/Game/NewDayState.php';
$said = null;
function e_rand($a, $b) { return $GLOBALS['rate'] * 100; }
function getsetting($name, $default) { return $default; }
function output(...$args) { if (str_starts_with($args[0], 'Gold earned') || str_starts_with($args[0], 'Interest Accrued') || str_contains($args[0], 'Gold earned') || str_contains($args[0], 'Interest Accrued')) $GLOBALS['said'] = $args[1]; }
$wrong = [];
foreach (range(101, 110) as $hundredths) {
    $rate = $hundredths / 100; $GLOBALS['rate'] = $rate;
    foreach (array_merge(range(0, 5000), range(-5000, -1)) as $balance) {
        $mininterest = $maxinterest = $rate; $session = ['user' => ['turns' => 0, 'goldinbank' => $balance]]; $said = null;
        eval($argv[1]);
        $paid = \\Resurrection\\Game\\NewDayState::interest($balance, $rate) - $balance;
        $line = $balance >= 0 ? $paid : -$paid;
        if ((int)$GLOBALS['said'] !== $line) $wrong[] = [$rate, $balance, $GLOBALS['said'], $line];
    }
}
echo json_encode(['count' => 10 * 10001, 'wrong' => array_slice($wrong, 0, 3), 'wrongcount' => count($wrong)]);"""
        result = subprocess.run([self.php, '-r', PHP_STRICT + code, block], cwd=ROOT, capture_output=True, text=True, timeout=120)
        return json.loads(php_output(result))

    def test_the_banks_line_says_what_was_paid(self):
        for path in ('lib/newday_daily_outcomes.php', 'lib/ramius_outcomes.php'):
            with self.subTest(path):
                found = self.bank_lines(path)
                self.assertEqual((100010, 0, []), (found['count'], found['wrongcount'], found['wrong']))


if __name__ == '__main__':
    unittest.main()
