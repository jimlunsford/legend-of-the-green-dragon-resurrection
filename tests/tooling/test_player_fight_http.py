"""A player's fight goes on to its end (maintenance task 54b; docs/history/maintenance/MAINT54B-20261224.md), played over HTTP by
the one who attacks and by the opponent, each in a browser of their own.

- Whatever the opponent does while the fight is on, the first press works on a page drawn before it, and the fight goes on
  against the opponent as they were attacked.
- A win and a loss settle against the opponent's account as it is then: the accounts, the news, the mail and the debug log
  say one thing, to the gold piece. An account that is gone gives, gets and is told nothing, and the fight ends all the same.
- An opponent who is playing plays on.
- Every form and every stored fight that was refused is refused still.
- What a win brings and a loss takes is in the text color, and whoever falls has a fallen foe's card (maintenance task 83).
- The list of players to attack, in the fields and in the inn, shows a clan's members by the color of their rank.

The fixtures are test_fight_page_http.py's: its players, its foes, its dice and its pinned clock.
"""
import html
import math
import os
import re
import subprocess
import threading
import time
import unittest
from contextlib import contextmanager

import test_fight_page_http as fights
from php_runtime import PHP_STRICT, php_line
from test_account_mail_http import text

ROOT, PASSWORD, ETTIN = fights.ROOT, fights.PASSWORD, fights.ETTIN
said, cards, runs = fights.said, fights.cards, fights.runs
KINDS, FIGHT, FOREST = fights.KINDS, fights.FIGHT['player'], fights.FIGHT['forest']
DEPOSIT, ROOM = 'bank.php?op=depositfinish', 'inn.php?op=room&pay=1'
WON, LOST = fights.WON['player'], fights.LOST['player']
# What making a page writes in an account, whatever the page.
PAGE = ('laston', 'allowednavs', 'restorepage', 'gentime', 'gentimecount', 'gensize')
# What a round moves in the stored opponent; the rest of them is who was attacked (\Resurrection\Security\PvpState::enemyHash()).
ROUND = ('creaturehealth', 'dead', 'istarget', 'diddamage')
# What the opponent has when they are attacked. They hit hard: a player with one hit point and no defense loses the next round,
# and one who hits as hard wins it against a foe with one hit point, whatever the dice.
LEVEL, GOLD, EXPERIENCE, HARD = 8, 70, 9000, 5000


def whole(value):
    """PHP's round() of a number that is not below zero."""
    return math.floor(value + 0.5)


def words(stored):
    """A stored text's values as a reader sees them: PHP stores a rounded number as 450.0."""
    return [str(int(value)) if isinstance(value, float) and value.is_integer() else str(value) for value in stored]


def purse(level, gold):
    """What a player on `level` gets for `gold` gold taken: 1.1.2's formula."""
    return whole(10 * level * math.log(max(1, gold)))


class PlayerFightHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('setUpClass', 'tearDownClass', 'tearDown', 'php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put',
                  'player', 'foe', 'stored_fight', 'journey', 'change_foe', 'row', 'foes', 'everything', 'seed', 'page', 'show', 'form', 'press', 'until', 'assertSameAnswer', 'assertSmall'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        for name, value in (('pvpattgain', 10), ('pvpdeflose', 5), ('pvpdefgain', 10), ('pvpattlose', 15), ('allowgoldtransfer', 1), ('selfdelete', 1)):
            self.setting(name, value)

    # The two of them ----------------------------------------------------------------------------------------------------

    def victim(self, login, **fields):
        """A player who can be attacked: asleep in the fields, unless `fields` say otherwise."""
        who = self.account(login)
        self.put(who, **{**dict(race='Elf', level=LEVEL, hitpoints=400, maxhitpoints=400, attack=HARD, defense=16, weapon='Rusty Halberd', age=20, experience=EXPERIENCE, gold=GOLD, alive=1,
                                location='Degolburg', loggedin=0, pvpflag='2000-01-01 00:00:00', lastnewday=self.today, turns=10, specialty='MP'), **fields})
        for name, value in (('skill', 9), ('uses', 9)):
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('specialtymysticpower',?,?,?)", [name, who, str(value)])
        return who

    def fight(self, login, inn='', **theirs):
        """A player who has attacked another, after the first round: (their browser, the opponent's account, their page)."""
        who = self.victim(login + 'Foe', **theirs)
        client = self.player(login, hitpoints=10 ** 6, maxhitpoints=10 ** 6)
        address = f'pvp.php?act=attack&name={who}{inn}'
        _, body = self.press(client, self.show(client, address), address)
        return client, who, body

    def opponent(self, who):
        """The opponent signs in: a browser of their own."""
        client, status, _ = self.sign_in(self.query('SELECT login FROM accounts WHERE acctid=?', [who])[0]['login'], PASSWORD)
        self.assertEqual(303, status)
        client.acctid = who
        # A new account's first page fills in what its forms are bound to.
        self.village(client)
        return client

    def of(self, who):
        """The opponent's account, or None once it is gone."""
        rows = self.query('SELECT * FROM accounts WHERE acctid=?', [who])
        return rows[0] if rows else None

    def village(self, client):
        return self.show(client, 'village.php')

    def stored(self, client):
        return self.read(self.row(client)['badguy'])

    def fields(self, body, address):
        """The fields of a form of the page's that is not a fight's: its address in either kind of quotes, and its values."""
        for action, part in re.findall(r'''<form\b[^>]*?action=(?:"([^"]+)"|'[^']+')[^>]*>(.*?)</form>''', re.sub(r"action='([^']*)'", r'action="\1"', body), re.S):
            if html.unescape(action) == address:
                found = {}
                for tag in re.findall(r'<input\b[^>]*>', part):
                    name, value = (re.search(r'''\b''' + what + r'''=(?:"([^"]*)"|'([^']*)')''', tag) for what in ('name', 'value'))
                    if name is not None:
                        found[name.group(1) or name.group(2)] = '' if value is None else html.unescape(value.group(1) or value.group(2) or '')
                return found
        self.fail(f'no form for {address}: ' + said(body)[:900])

    # What an opponent can do while the fight is on --------------------------------------------------------------------------

    def signs_in(self, who):
        self.opponent(who)
        self.assertEqual('1', self.of(who)['loggedin'])

    def begins_a_new_day(self, who):
        client = self.opponent(who)
        self.put(who, lastnewday='2000-01-01', turns=0)
        self.allow(who, 'newday.php')
        waiting = self.page(client.request('newday.php'), 200, 'A New Day Awaits')
        status, headers, _ = client.request(*self.form(waiting, 'newday.php', newday='normal'))
        self.assertEqual((303, 'newday.php'), (status, headers['Location']))
        self.page(client.request('newday.php'), 200, 'A New Day')
        self.assertGreater(int(self.of(who)['turns']), 0)

    def banks_their_gold(self, who):
        client = self.opponent(who)
        self.page(client.request(DEPOSIT, {**self.fields(self.show(client, 'bank.php?op=deposit'), DEPOSIT), 'amount': ''}), 200)
        self.assertEqual(('0', str(GOLD)), (self.of(who)['gold'], self.of(who)['goldinbank']))

    def is_sent_gold(self, who):
        login = self.of(who)['login']
        friend = self.player(login + 'Friend', gold=500)
        self.allow(friend.acctid, 'bank.php?op=transfer2')
        body = self.page(friend.request('bank.php?op=transfer2', {'to': login, 'amount': '50'}), 200)
        body = self.page(friend.request('bank.php?op=transfer3', {**self.fields(body, 'bank.php?op=transfer3'), 'to': login}), 200)
        self.assertIn('The transfer has been completed!', said(body))
        self.assertEqual('50', self.of(who)['goldinbank'])

    def earns_more(self, who):
        client = self.opponent(who)
        before = self.of(who)
        self.stored_fight(client, 'forest', self.foe(ETTIN, 1, 84, creaturegold=4000))
        self.assertIn('You Have Slain', self.press(client, self.show(client, FOREST), FOREST)[1])
        for what in ('gold', 'experience'):
            self.assertGreater(int(self.of(who)[what]), int(before[what]))

    def gains_a_level(self, who):
        client = self.opponent(who)
        _, body = self.press(client, self.show(client, 'train.php'), 'train.php?op=challenge')
        while self.row(client)['badguy'] != '':
            _, body = self.press(client, body, 'train.php?op=fight')
        self.assertIn('You Are Level 9!', said(body))
        self.assertEqual('9', self.of(who)['level'])

    def kills_the_dragon(self, who):
        client = self.opponent(who)
        self.put(who, level=15, hitpoints=5000, maxhitpoints=5000)
        _, body = self.press(client, self.show(client, 'dragon.php'), 'dragon.php?op=begin')
        while 'dragonVictory' not in self.row(client)['badguy']:
            _, body = self.press(client, body, 'dragon.php?op=fight')
        self.press(client, self.show(client, 'dragon.php?op=prologue1'), 'dragon.php?op=prologue1')
        slayer = self.of(who)
        self.assertEqual(('1', '1', '0'), (slayer['dragonkills'], slayer['level'], slayer['experience']))

    def dies(self, who):
        client = self.opponent(who)
        self.stored_fight(client, 'forest', self.foe(ETTIN, 10 ** 6, 10 ** 6, creatureattack=HARD), hitpoints=1, defense=0)
        self.assertIn('You Have Been Slain', self.press(client, self.show(client, FOREST), FOREST)[1])
        self.assertEqual(('0', '0', '0'), tuple(self.of(who)[what] for what in ('alive', 'hitpoints', 'gold')))

    def is_killed_by_another(self, who):
        """Once the reservation has run out, another player may attack them, and beats them."""
        self.setting('pvptimeout', 0)
        self.put(who, pvpflag='2000-01-01 00:00:00')
        other = self.player(self.of(who)['login'] + 'Other', attack=HARD, hitpoints=10 ** 6, maxhitpoints=10 ** 6)
        address = f'pvp.php?act=attack&name={who}'
        _, body = self.press(other, self.show(other, address), address)
        while self.row(other)['badguy'] != '':
            _, body = self.press(other, body, FIGHT)
        self.assertIn(WON, body)
        self.assertEqual(('0', '0', str(EXPERIENCE - 450)), tuple(self.of(who)[what] for what in ('alive', 'gold', 'experience')))

    def is_banned(self, who):
        """Locked, as the account editor locks one: signed out, and not to be attacked any more."""
        self.put(who, locked=1, loggedin=0)

    def moves_to_the_inn(self, who):
        client = self.opponent(who)
        self.put(who, gold=500)
        status, headers, _ = client.request(ROOM, self.fields(self.show(client, ROOM), ROOM))
        self.assertEqual((303, 'index.php'), (status, headers['Location']))
        self.assertEqual(("The Boar's Head Inn", '1', '0'), tuple(self.of(who)[what] for what in ('location', 'boughtroomtoday', 'loggedin')))

    def is_deleted(self, who):
        """Their own Delete Character, asked and answered."""
        client = self.opponent(who)
        address = f'prefs.php?op=suicide&userid={who}'
        asked = self.page(client.request(address, self.fields(self.show(client, 'prefs.php'), address)), 200)
        status, headers, _ = client.request(address, self.fields(asked, address))
        self.assertEqual((303, 'index.php'), (status, headers['Location']))
        self.assertIsNone(self.of(who))

    MEANWHILE = {'signs in': signs_in, 'begins a new day': begins_a_new_day, 'banks their gold': banks_their_gold, 'is sent gold': is_sent_gold, 'earns more': earns_more,
                 'gains a level': gains_a_level, 'kills the Dragon': kills_the_dragon, 'dies': dies, 'is killed by another': is_killed_by_another, 'is banned': is_banned,
                 'moves to the inn': moves_to_the_inn, 'is deleted': is_deleted}

    # The fight, and its two ends ----------------------------------------------------------------------------------------------

    def assertAttacked(self, was, now):
        """The fight is the one it was, and so is the opponent in it: only what a round moves has moved."""
        stands = lambda state: {key: value for key, value in state['enemies'][0].items() if key not in ROUND}  # noqa: E731
        self.assertEqual(stands(was), stands(now))
        self.assertEqual(was['options'], now['options'])

    def goes_on(self, client, page):
        """The first press of Fight on a page drawn before works: a round, against the opponent who was attacked."""
        was = self.stored(client)
        _, body = self.press(client, page, FIGHT)
        self.assertIn('<li class="rz-battle-round">', body)
        self.assertEqual(['player', 'foe'], [card['kind'] for card in cards(body)])
        self.assertAttacked(was, self.stored(client))
        return body

    def written(self, client, who):
        """Everything a fight's end writes, but for what making the page does: copied after the last page anyone opened."""
        return {'one': {key: value for key, value in self.row(client).items() if key not in PAGE}, 'other': self.of(who),
                'news': self.query('SELECT newsid,newstext,arguments,accountid FROM news ORDER BY newsid'),
                'mail': self.query('SELECT messageid,msgfrom,msgto,originator,subject,body FROM mail ORDER BY messageid'),
                'log': self.query('SELECT id,actor,target,message,field,value FROM debuglog ORDER BY id')}

    def ends(self, client, who, how):
        """The next press ends the fight, won or lost, and does it once: (what was written before it, what is after, its page)."""
        page = self.last_page(client, how)
        before = self.written(client, who)
        request, body = self.press(client, page, FIGHT)
        self.assertIn(WON if how == 'won' else LOST, body)
        after = self.written(client, who)
        # The same form again, as a reload sends it: the page its first press gave, and nothing more is written.
        self.assertEqual((409, body), client.request(*request)[::2])
        self.assertEqual(after, self.written(client, who))
        return before, after, body

    def last_page(self, client, how):
        """The page of the fight's last round, which is won or lost."""
        if how == 'won':
            self.change_foe(client, creaturehealth=1)
            self.put(client.acctid, attack=HARD)
        else:
            self.put(client.acctid, attack=1, defense=0, hitpoints=1)
        return self.show(client, 'pvp.php')

    def new(self, before, after, what):
        """The rows the fight's end added to the news, the mail or the debug log; none that was there has changed."""
        self.assertEqual(before[what], after[what][:len(before[what])], what)
        return after[what][len(before[what]):]

    def assertWon(self, before, after, body, place='the fields', bounty=0):
        """A win's page, and all it wrote: the numbers in the accounts, the news, the mail and the debug log are one."""
        one, other = before['one'], before['other']
        attacked = self.read(one['badguy'])['enemies'][0]
        name, location = attacked['creaturename'], attacked['location']
        had = other or {'gold': 0, 'experience': 0}
        gold, lost = min(GOLD, int(had['gold'])), min(450, int(had['experience']))
        wongold, wonexperience = purse(LEVEL, gold), 900
        self.assertIn(f'You receive {wongold} gold!', said(body))
        self.assertIn(f'You receive {wonexperience} experience!', said(body))
        for line in (f'You receive {wongold} gold!', f'You receive {wonexperience} experience!'):
            self.assertEqual([(line, None, False)], runs(body, line))
        # The one who was attacked has fallen (maintenance task 83).
        self.assertEqual([('player', []), ('foe', ['rz-fighter-down'])], [(card['kind'], card['state']) for card in cards(body)])
        self.assertEqual({**one, 'gold': str(int(one['gold']) + wongold), 'experience': str(int(one['experience']) + wonexperience), 'badguy': ''}, after['one'])
        self.assertEqual(other and {**other, 'alive': '0', 'gold': str(int(other['gold']) - gold), 'experience': str(int(other['experience']) - lost)}, after['other'])
        news, = self.new(before, after, 'news')
        self.assertEqual(('`4%s`3 defeated `4%s`3 in fair combat in the fields of %s.', [one['name'], name, location], one['acctid']),
                         (news['newstext'], list(self.read(news['arguments'])), news['accountid']))
        log = [(line['actor'], line['message']) for line in self.new(before, after, 'log')]
        mine = f'started the fight and defeated {name} in {location} (earned {wongold} of {gold} gold and {wonexperience} of {lost} exp)'
        theirs = f"was victim and has been defeated by {one['name']} in {location} (lost {gold} gold and {lost} exp, actor tooks {wongold} gold and {wonexperience} exp)"
        self.assertEqual([(one['acctid'], mine)] + ([(other['acctid'], theirs)] if other else []), log)
        letters = self.new(before, after, 'mail')
        self.assertEqual([(other['acctid'], '0', one['acctid'])] if other else [], [(letter['msgto'], letter['msgfrom'], letter['originator']) for letter in letters])
        for letter in letters:
            self.assertEqual(['`2You were killed while in %s`2', location], words(self.read(letter['subject'])))
            told, *rest = words(self.read(letter['body']))
            self.assertIn('initiated an attack on you with his `^%s`2, and defeated you!', told)
            self.assertIn('As a result, you lost `$%s%%`2 of your experience (approximately %s points), and `^%s`2 gold.', told)
            self.assertEqual([location, one['name'], one['weapon'], str(attacked['playerstarthp']), one['hitpoints'], '5', str(lost), str(gold), '', location, location], rest[:11])

    def assertLost(self, before, after, body):
        """A loss's page, and all it wrote. An opponent on a lower level than when they were attacked gets nothing: the page and their
        letter say so, the letter with what they would have received, and both of the debug log's lines say 0 (maintenance task 84)."""
        one, other = before['one'], before['other']
        attacked = self.read(one['badguy'])['enemies'][0]
        name, location = attacked['creaturename'], attacked['location']
        self.assertIn(f'You have been slain by {name}!!!', said(body))
        for line in ('All gold on hand has been lost!', '15% of experience has been lost!', 'You may begin fighting again tomorrow.'):
            # Bold, as 1.1.2's line over them leaves them.
            self.assertEqual([(line, None, True)], runs(body, line))
        # The one who attacked has (maintenance task 83).
        yours, theirs = cards(body)
        self.assertEqual((f"0 / {one['maxhitpoints']} · DEAD", ['rz-fighter-down'], 'lost', '0'), tuple(yours[part] for part in ('hp', 'state', 'change', 'fill')))
        self.assertEqual([], theirs['state'])
        gold, experience = purse(LEVEL, int(one['gold'])), whole(int(one['experience']) * 0.1)
        down = other is not None and int(other['level']) < LEVEL
        self.assertEqual(down, 'This player has leveled down!!!' in said(body))
        self.assertEqual({**one, 'alive': '0', 'hitpoints': '0', 'gold': '0', 'experience': str(whole(int(one['experience']) * 0.85)), 'badguy': ''}, after['one'])
        paid = other and {**other, 'gold': str(int(other['gold']) + gold), 'experience': str(int(other['experience']) + experience)}
        self.assertEqual(other if down else paid, after['other'])
        news, = self.new(before, after, 'news')
        self.assertEqual(('`%%s`5 has been slain while attacking `^%s`5 in the fields of `&%s`5.`n%s`0', [one['name'], name, location], one['acctid']),
                         (news['newstext'], list(self.read(news['arguments']))[:3], news['accountid']))
        log = [(line['actor'], line['message']) for line in self.new(before, after, 'log')]
        got = (gold, experience) if other and not down else (0, 0)
        mine = f"started the fight and has been defeated by {name} in {location} (lost {one['gold']} gold and {whole(int(one['experience']) * 0.15)} exp, victim tooks {got[0]} gold and {got[1]} exp)"
        theirs = f"was the victim and won aginst {one['name']} in {location} (earned {got[0]} gold and {got[1]} exp)"
        self.assertEqual([(one['acctid'], mine)] + ([(other['acctid'], theirs)] if other else []), log)
        letters = self.new(before, after, 'mail')
        self.assertEqual([(other['acctid'], '0', one['acctid'])] if other else [], [(letter['msgto'], letter['msgfrom'], letter['originator']) for letter in letters])
        for letter in letters:
            self.assertEqual(['`2You were successful while you were in %s`2', location], words(self.read(letter['subject'])))
            told, *rest = words(self.read(letter['body']))
            self.assertIn('`^%s`2 attacked you while you were in %s`2, but you were victorious!', told)
            self.assertEqual(down, '`$however it seems you lost it all while fighting the dragon' in told)
            self.assertEqual([one['name'], location, str(experience), str(gold), ''], rest)

    def whatever_happens(self, how):
        for number, (what, happens) in enumerate(self.MEANWHILE.items()):
            with self.subTest(meanwhile=what):
                client, who, page = self.fight(f'Meets{how}{number}')
                happens(self, who)
                self.goes_on(client, page)
                before, after, body = self.ends(client, who, how)
                (self.assertWon if how == 'won' else self.assertLost)(before, after, body)
                # The fight is over: its form is an old one, and nothing more happens.
                self.unchanged(client, who, lambda: client.request(*self.form(page, FIGHT)))

    def test_a_fight_goes_on_whatever_the_opponent_does_and_is_won(self):
        self.whatever_happens('won')

    def test_a_fight_goes_on_whatever_the_opponent_does_and_is_lost(self):
        self.whatever_happens('lost')

    def test_a_new_fight_holds_the_opponent_as_attacked_and_nothing_of_their_account(self):
        client, who, _ = self.fight('MeetsNew')
        state = self.stored(client)
        self.assertEqual(['type', 'owner', 'target', 'encounter', 'reservation', 'enemyhash', 'maxattacks', 'didsurprise'], list(state['options']))
        self.assertEqual((client.acctid, who, self.of(who)['pvpflag']), tuple(state['options'][key] for key in ('owner', 'target', 'reservation')))
        self.assertEqual((GOLD, EXPERIENCE, LEVEL), tuple(int(state['enemies'][0][key]) for key in ('creaturegold', 'creatureexp', 'creaturelevel')))
        # Its page only shows it, at either of its addresses.
        before = self.written(client, who)
        for address in ('pvp.php', FIGHT):
            self.assertIn('class="rz-fightbar"', self.show(client, address, 'PvP Combat!'))
        self.assertEqual(before, self.written(client, who))

    def test_an_opponent_loses_no_more_than_they_have(self):
        """The lesser of the gold they had and the gold they have; and 5 percent of the experience they had, or all that is left."""
        for number, (gold, experience) in enumerate(((0, 0), (1, 1), (GOLD - 1, 449), (GOLD, 450), (GOLD + 1, 451), (4000, 20000))):
            with self.subTest(gold=gold, experience=experience):
                client, who, page = self.fight(f'Least{number}')
                self.put(who, gold=gold, experience=experience)
                self.goes_on(client, page)
                before, after, body = self.ends(client, who, 'won')
                self.assertWon(before, after, body)
                self.assertEqual((max(0, gold - GOLD), max(0, experience - 450)), tuple(int(after['other'][what]) for what in ('gold', 'experience')))

    def test_what_a_win_says_of_the_levels_is_in_the_text_color(self):
        """Over a stronger opponent, a weaker one, and at level 15, which has no reward (maintenance task 83)."""
        for level, foe, says in ((8, 9, ['***Because of the difficult nature of this fight, you are awarded an additional 90 experience!', 'You receive 990 experience!']),
                                 (8, 7, ['***Because of the simplistic nature of this fight, you are penalized 90 experience!', 'You receive 810 experience!']),
                                 (15, 15, ['***At your level of fighting prowess, the mere reward of beating your foe is sufficient accolade.', 'You receive 0 gold!', 'You receive 0 experience!'])):
            with self.subTest(level=level, foe=foe):
                who = self.victim(f'Leveled{foe}Foe', level=foe)
                client = self.player(f'Leveled{foe}', level=level, hitpoints=10 ** 6, maxhitpoints=10 ** 6)
                address = f'pvp.php?act=attack&name={who}'
                self.press(client, self.show(client, address), address)
                _, body = self.press(client, self.last_page(client, 'won'), FIGHT)
                self.assertIn(WON, body)
                for line in says:
                    self.assertEqual([(line, None, False)], runs(body, line))

    def test_who_was_slain_is_in_the_text_color_and_bold(self):
        """Good news, in the damage color until maintenance task 83's follow-up. A name keeps its own colors, and the last of them, left
        open, ends with it."""
        for login, name, shown in (('SlainPlain', 'Page Maren', [('You have slain Page Maren!', None)]),
                                   ('SlainOpen', '`4Page `@Ma`^ren', [('You have slain ', None), ('Page ', 'colDkRed'), ('Ma', 'colLtGreen'), ('ren', 'colLtYellow'), ('!', None)])):
            with self.subTest(name=name):
                client, _, _ = self.fight(login, name=name)
                _, body = self.press(client, self.last_page(client, 'won'), FIGHT)
                self.assertIn(WON, body)
                self.assertEqual([(*run, True) for run in shown], runs(body, 'You have slain'))

    def test_a_fight_in_the_inn_goes_on_when_the_opponent_leaves_it(self):
        """The bodyguard is the room's they were attacked in; the way back after a win is the inn's."""
        client, who, page = self.fight('InnFight', '&inn=1', location="The Boar's Head Inn", boughtroomtoday=1)
        self.begins_a_new_day(who)
        self.put(who, location='Degolburg')
        self.assertEqual('0', self.of(who)['boughtroomtoday'])
        self.assertIn('bodyguard', self.read(self.row(client)['bufflist']))
        body = self.goes_on(client, page)
        self.assertEqual(1, int(self.stored(client)['enemies'][0]['bodyguardlevel']))
        self.assertIn('bodyguard', self.read(self.row(client)['bufflist']))
        before, after, body = self.ends(client, who, 'won')
        self.assertRegex(body, r'href="inn\.php\?c=[0-9-]+"[^>]*aria-label="Return to the inn"')
        self.assertEqual('`4%s`3 defeated `4%s`3 by sneaking into their room in the inn!', self.new(before, after, 'news')[0]['newstext'])
        self.assertEqual(('', '0'), (after['one']['badguy'], after['other']['alive']))
        self.assertNotIn('bodyguard', self.read(after['one']['bufflist']))

    # An opponent who is playing ---------------------------------------------------------------------------------------------------

    def beaten(self, login):
        """A fight whose opponent has signed in and is playing: (the player's browser, the opponent's)."""
        client, who, page = self.fight(login)
        theirs = self.opponent(who)
        self.goes_on(client, page)
        return client, theirs

    def beats(self, client, theirs):
        """The player wins; what the opponent has then. Nothing of a page of theirs is in the way."""
        before, after, body = self.ends(client, theirs.acctid, 'won')
        self.assertWon(before, after, body)
        return after['other']

    def assertPlaysOn(self, theirs, had):
        """After a page of theirs: alive, with every hit point, and what the win left them; and the mail waits."""
        now = self.row(theirs)
        self.assertEqual(('1', had['hitpoints'], had['gold'], had['experience']), tuple(now[what] for what in ('alive', 'hitpoints', 'gold', 'experience')))
        self.assertEqual(1, int(self.query('SELECT COUNT(*) AS n FROM mail WHERE msgto=? AND seen=0', [theirs.acctid])[0]['n']))

    def test_an_opponent_in_the_village_plays_on(self):
        client, theirs = self.beaten('BeatsInVillage')
        village = self.village(theirs)
        had = self.beats(client, theirs)
        # The next page is one the village's own page leads to, and the ones after it work too.
        way = html.unescape(re.search(r'href="(bank\.php\?c=[0-9-]+)"', village).group(1))
        self.page(theirs.request(way), 200, 'Ye Olde Bank')
        self.assertPlaysOn(theirs, had)
        body = self.show(theirs, 'forest.php')
        self.press(theirs, body, 'forest.php?op=search', type='')
        self.assertEqual('9', self.row(theirs)['turns'])

    def test_an_opponent_at_the_bank_plays_on(self):
        client, theirs = self.beaten('BeatsAtBank')
        # They have more than when they were attacked, so the win leaves some.
        self.put(theirs.acctid, gold=GOLD + 500)
        deposit = self.fields(self.show(theirs, 'bank.php?op=deposit'), DEPOSIT)
        had = self.beats(client, theirs)
        self.assertEqual('500', had['gold'])
        # The form counted gold they no longer have: it does nothing, says so and leads back to the bank (maintenance task 59;
        # before: "That action has expired", and the village). The bank's next one takes what is left.
        refused = theirs.request(DEPOSIT, {**deposit, 'amount': ''})
        body = self.page(refused, 409, 'Ye Olde Bank')
        self.assertIn('Your account changed. Return to the bank and try again.', said(body))
        [(way, label)] = re.findall(r'<a [^>]*href="([^"]+)"[^>]*class="button rz-button-primary">([^<]*)</a>', body)
        self.assertEqual('Return to the bank', html.unescape(label))
        self.assertRegex(html.unescape(way), r'\Abank\.php\?c=[0-9-]+\Z')
        self.assertEqual(('500', '0'), tuple(self.row(theirs)[what] for what in ('gold', 'goldinbank')))
        body = self.show(theirs, 'bank.php?op=deposit')  # the deposit's address shows the bank
        self.assertPlaysOn(theirs, had)
        self.page(theirs.request(DEPOSIT, {**self.fields(body, DEPOSIT), 'amount': ''}), 200)
        self.assertEqual(('0', '500'), tuple(self.row(theirs)[what] for what in ('gold', 'goldinbank')))

    def into(self, theirs, kind):
        """The opponent begins a fight of their own, which neither side ends soon: its page after the first round."""
        slow = dict(hitpoints=10 ** 6, maxhitpoints=10 ** 6, attack=1)
        if kind in ('forest', 'road'):
            self.stored_fight(theirs, kind, self.foe(ETTIN, 10 ** 6, 10 ** 6), **slow)
            return self.show(theirs, KINDS[kind][2])
        begins = {'master': 'train.php?op=challenge', 'torment': 'graveyard.php?op=search', 'dragon': 'dragon.php?op=begin'}.get(kind)
        if kind == 'player':
            begins = f"pvp.php?act=attack&name={self.victim(self.row(theirs)['login'] + 'Third')}"
        self.put(theirs.acctid, **{'master': {**slow, 'experience': 20000, 'location': 'Glorfindal'}, 'torment': dict(alive=0, hitpoints=0, soulpoints=90, gravefights=10), 'player': {**slow, 'playerfights': 10},
                                   'dragon': {**slow, 'level': 15}}[kind])
        return self.press(theirs, self.show(theirs, begins.split('?')[0] if kind != 'player' else begins), begins)[1]

    def leads_to(self, client, body, link=None):
        """The page a link of this page's leads to, redirects followed: the one gold button's, or the menu's to `link`."""
        found = re.findall(r'<a [^>]*href="([^"]+)"[^>]*class="button rz-button-primary">', body) if link is None else re.findall(r'href="(' + re.escape(html.escape(link)) + r'(?:[?&][^"]*)?)"', body)
        self.assertGreaterEqual(len(found), 1, (link, said(body)[:900]))
        way = html.unescape(found[0])
        while True:
            status, headers, body = client.request(way)
            if status not in (302, 303):
                return self.page((status, headers, body), 200)
            way = headers['Location']

    def test_an_opponent_in_a_fight_of_their_own_fights_on(self):
        """Whichever fight it is: what the win took changes the account their page was drawn for, so its form does nothing and leads
        on, and the first press of the fight's next page is a round of the fight as they left it."""
        # The road's and the masters' pages ask for the account as it is stored, which the win left dead until the opponent's next
        # page is saved; so their one way on is the village, which leads there.
        through = {'road': fights.ROAD + 'travel', 'master': 'train.php'}
        for kind in KINDS:
            with self.subTest(kind=kind):
                client, theirs = self.beaten('BeatsIn' + kind)
                body = self.into(theirs, kind)
                fighting = self.row(theirs)['badguy']
                self.assertNotEqual('', fighting)
                had = self.beats(client, theirs)
                self.assertEqual(fighting, had['badguy'])
                # The dead fight for favor: a torment's form asks nothing of gold or experience, so it is a round at once.
                if kind != 'torment':
                    refused = self.page(theirs.request(*self.form(body, fights.FIGHT[kind])), 409)
                    self.assertIn('Nothing was changed.', said(refused))
                    self.assertEqual(kind not in through, 'Return to the fight' in said(refused))
                    body = self.leads_to(theirs, refused)
                    if kind in through:
                        body = self.leads_to(theirs, body, through[kind])
                    self.assertPlaysOn(theirs, had)
                    self.assertEqual(fighting, self.row(theirs)['badguy'])
                    self.assertEqual(1, body.count('class="rz-fightbar"'))
                _, body = self.press(theirs, body, fights.FIGHT[kind])
                self.assertIn('<li class="rz-battle-round">', body)
                self.assertEqual('0' if kind == 'torment' else '1', self.row(theirs)['alive'])

    def test_an_opponent_who_fights_back_later_is_in_two_fights_at_once(self):
        """Each has attacked the other: each fight is its own, and each ends."""
        client, theirs = self.beaten('BeatsEachOther')
        self.put(client.acctid, loggedin=0, pvpflag='2000-01-01 00:00:00')
        address = f'pvp.php?act=attack&name={client.acctid}'
        _, page = self.press(theirs, self.show(theirs, address), address)
        first, _, _ = self.sign_in(self.row(client)['login'], PASSWORD)
        first.acctid = client.acctid
        back = self.beats(first, theirs)
        self.assertEqual(client.acctid, self.read(back['badguy'])['options']['target'])
        self.press(theirs, self.show(theirs, 'pvp.php'), FIGHT)
        before, after, body = self.ends(theirs, client.acctid, 'lost')
        self.assertIn('You have been slain by', said(body))
        self.assertGreater(int(after['other']['experience']), int(before['other']['experience']))
        self.assertEqual('', after['one']['badguy'])

    # At the same moment -------------------------------------------------------------------------------------------------------------

    @contextmanager
    def held(self):
        """The debug log, held by another connection: a press that writes a line waits there, inside its transaction, with the accounts
        it changes locked. Yields what lets it go."""
        code = ("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); require 'lib/dbwrapper_pdo.php'; require getenv('CONFIG'); db_connect($DB_HOST,$DB_USER,$DB_PASS); db_select_db($DB_NAME);"
                " $dbinfo['connection']->beginTransaction(); db_query('SELECT id FROM debuglog FOR UPDATE'); echo \"held\\n\"; fgets(STDIN); $dbinfo['connection']->rollBack();")
        holder = subprocess.Popen([self.php, '-r', PHP_STRICT + code], stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True,
                                  env=dict(os.environ, ROOT=str(ROOT), CONFIG=str(self.config)))
        def go():
            if holder.poll() is None:
                holder.stdin.write('\n')
                holder.stdin.flush()
                holder.wait(timeout=10)
        try:
            self.assertEqual('held', php_line(holder, 'The debug log holder'))
            yield go
        finally:
            go()
            for stream in (holder.stdin, holder.stdout, holder.stderr):
                stream.close()

    def waits(self, thread, *queries):
        """Until a statement like one of these waits in the database for `thread`."""
        for _ in range(500):
            if self.query('SELECT INFO FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND (' + ' OR '.join(['INFO LIKE ?'] * len(queries)) + ')', queries):
                return
            if not thread.is_alive():
                break
            time.sleep(.02)
        self.fail('nothing waits at ' + ' or '.join(queries))

    def at_once(self, first, second):
        """Two presses at the same moment: `first` is inside its transaction when `second` comes, which waits for the account they
        share. Their answers."""
        answers = {}
        def press(name, client, request):
            return threading.Thread(target=lambda: answers.update({name: client.request(*request)}))
        with self.held() as go:
            one, two = press('first', *first), press('second', *second)
            one.start()
            self.waits(one, 'INSERT INTO debuglog%', 'DELETE FROM debuglog%')
            two.start()
            self.waits(two, 'SELECT acctid FROM accounts WHERE acctid=%FOR UPDATE')
            go()
            one.join(timeout=60)
            two.join(timeout=60)
        return answers['first'], answers['second']

    def moment(self, login, how, act):
        """A fight whose next press ends it, and a press of the opponent's: (the player's browser, theirs, the two requests)."""
        client, theirs = self.beaten(login)
        self.put(theirs.acctid, gold=1000)
        if act == 'deposit':
            other = DEPOSIT, {**self.fields(self.show(theirs, 'bank.php?op=deposit'), DEPOSIT), 'amount': ''}
        elif act == 'deletion':
            # A line of theirs in the debug log, which goes with them.
            self.query("INSERT INTO debuglog (date,actor,target,message,field,value) VALUES (NOW(),?,0,'A line of theirs.','',0)", [theirs.acctid])
            address = f'prefs.php?op=suicide&userid={theirs.acctid}'
            other = address, self.fields(self.page(theirs.request(address, self.fields(self.show(theirs, 'prefs.php'), address)), 200), address)
        else:
            self.stored_fight(theirs, 'forest', self.foe(ETTIN, 1, 84, creaturegold=4000, diddamage=1))
            other = self.form(self.show(theirs, FOREST), FOREST)
        return client, theirs, self.form(self.last_page(client, how), FIGHT), other

    def test_the_winning_round_and_a_press_of_the_opponents_at_the_same_moment(self):
        """Whoever comes first is settled first, and the other goes by what that left: no gold and no experience is made or lost."""
        for number, (act, first) in enumerate((act, first) for act in ('deposit', 'forest') for first in ('the win', 'the press')):
            with self.subTest(opponent=act, first=first):
                client, theirs, mine, other = self.moment(f'Moment{number}', 'won', act)
                before = self.written(client, theirs.acctid)
                if first == 'the win':
                    won, pressed = self.at_once((client, mine), (theirs, other))
                else:
                    pressed, won = self.at_once((theirs, other), (client, mine))
                self.assertIn(WON, self.page(won, 200))
                one, had = self.row(client), before['other']
                now = self.row(theirs)
                have = lambda account: int(account['gold']) + int(account['goldinbank'])  # noqa: E731
                letter = words(self.read(self.query('SELECT body FROM mail WHERE msgto=? ORDER BY messageid DESC LIMIT 1', [theirs.acctid])[0]['body']))
                lost, taken = int(letter[7]), int(letter[8])
                if first == 'the win':
                    # The press was made for an account that has changed: it does nothing, and says so.
                    self.page(pressed, 409)
                    self.assertEqual((GOLD, 450), (taken, lost))
                    earned = {'gold': 0, 'experience': 0}
                    self.assertEqual((had['badguy'], had['goldinbank']), (now['badguy'], now['goldinbank']))
                else:
                    self.page(pressed, 200)
                    if act == 'deposit':
                        self.assertEqual((0, 450, '1000'), (taken, lost, now['goldinbank']))
                        earned = {'gold': 0, 'experience': 0}
                    else:
                        self.assertEqual((GOLD, 450, ''), (taken, lost, now['badguy']))
                        earned = {what: int(number.replace(',', '')) for number, what in re.findall(r'<b class="rz-gain-number">\+([\d,]+)</b> <span class="rz-gain-words">(gold|experience)</span>', pressed[2])}
                        self.assertGreater(earned['gold'], 0)
                        self.assertGreater(earned['experience'], 0)
                self.assertEqual((have(had) + earned['gold'] - taken, int(had['experience']) + earned['experience'] - lost), (have(now), int(now['experience'])))
                self.assertEqual((int(before['one']['gold']) + purse(LEVEL, taken), int(before['one']['experience']) + 900, ''), (int(one['gold']), int(one['experience']), one['badguy']))

    def test_the_winning_round_and_the_opponents_deletion_at_the_same_moment(self):
        for number, first in enumerate(('the win', 'the deletion')):
            with self.subTest(first=first):
                client, theirs, mine, other = self.moment(f'GoneMoment{number}', 'won', 'deletion')
                before = self.written(client, theirs.acctid)
                if first == 'the win':
                    won, pressed = self.at_once((client, mine), (theirs, other))
                    # The account they answered for has changed: nothing is deleted, and the game's log says so.
                    self.assertIn('Nothing was changed.', said(self.page(pressed, 500)))
                    self.assertIn('prefs.php', self.error_log.read_text())
                    self.error_log.write_text('')
                    after = self.written(client, theirs.acctid)
                    # Their own page, the refusal, is the one thing more that was saved.
                    after['other'].update({name: before['other'][name] for name in PAGE})
                    self.assertWon(before, after, self.page(won, 200))
                else:
                    pressed, won = self.at_once((theirs, other), (client, mine))
                    self.assertEqual((303, 'index.php'), (pressed[0], pressed[1]['Location']))
                    self.assertIn(WON, self.page(won, 200))
                    self.assertIsNone(self.of(theirs.acctid))
                    one = self.row(client)
                    self.assertEqual((int(before['one']['gold']), int(before['one']['experience']) + 900, ''), (int(one['gold']), int(one['experience']), one['badguy']))
                    for table, column in (('mail', 'msgto'), ('debuglog', 'actor'), ('debuglog', 'target')):
                        self.assertEqual([], self.query(f'SELECT * FROM {table} WHERE {column}=?', [theirs.acctid]))

    def test_the_losing_round_and_a_press_of_the_opponents_at_the_same_moment(self):
        for number, first in enumerate(('the loss', 'the press')):
            with self.subTest(first=first):
                client, theirs, mine, other = self.moment(f'LostMoment{number}', 'lost', 'deposit')
                before = self.written(client, theirs.acctid)
                if first == 'the loss':
                    lost, pressed = self.at_once((client, mine), (theirs, other))
                else:
                    pressed, lost = self.at_once((theirs, other), (client, mine))
                self.assertIn(LOST, self.page(lost, 200))
                gold, experience = purse(LEVEL, int(before['one']['gold'])), whole(int(before['one']['experience']) * 0.1)
                had, now, one = before['other'], self.row(theirs), self.row(client)
                self.page(pressed, 409 if first == 'the loss' else 200)
                banked = 0 if first == 'the loss' else 1000
                self.assertEqual((1000 - banked + gold, banked, int(had['experience']) + experience), tuple(int(now[what]) for what in ('gold', 'goldinbank', 'experience')))
                self.assertEqual(('0', '0', ''), (one['gold'], one['alive'], one['badguy']))

    # A fight that was stored before this task ------------------------------------------------------------------------------------------

    def test_a_fight_stored_by_1_1_0_goes_on_and_ends(self):
        """v1.1.0 stored a hash of the opponent's account beside the hash of the opponent in the fight. The game takes such a fight
        as it is, whatever the opponent has done since."""
        old = subprocess.run(['git', '-C', str(ROOT), 'show', 'v1.1.0:pvp.php'], capture_output=True, text=True, check=True).stdout
        kept = re.findall(r"'(\w+)'=>", re.search(r"\$options = \[('type'.*?)\];", old, re.S).group(1))
        self.assertEqual(['type', 'owner', 'target', 'encounter', 'reservation', 'victimhash', 'enemyhash'], kept)
        for how in ('won', 'lost'):
            with self.subTest(ends=how):
                client, who, _ = self.fight('Stored110' + how)
                state = self.stored(client)
                options = {key: state['options'].get(key, 'b' * 64) for key in [*kept, 'maxattacks', 'didsurprise']}
                self.put(client.acctid, badguy=self.serialized({'enemies': state['enemies'], 'options': options}))
                page = self.show(client, 'pvp.php')
                self.assertEqual(options, self.stored(client)['options'])
                self.earns_more(who)
                self.goes_on(client, page)
                self.assertEqual(options, self.stored(client)['options'])
                # A refusal leads back to it, as to any fight.
                self.assertSmall(self.refused_elsewhere(client), 'Return to the fight', 'pvp.php')
                before, after, body = self.ends(client, who, how)
                (self.assertWon if how == 'won' else self.assertLost)(before, after, body)

    def refused_elsewhere(self, client):
        """A form of the forest's with a token that is none, while the player's fight is stored."""
        body = self.show(client, 'pvp.php')
        self.allow(client.acctid, 'forest.php?op=search')
        return client.request('forest.php?op=search', {'csrf_token': self.form(body, FIGHT)[1]['csrf_token'], 'action_token': 'e' * 64, 'type': ''})

    # What is refused still ---------------------------------------------------------------------------------------------------------------

    def unchanged(self, client, who, answer, status=409):
        """A press that is refused: nothing of either account, the news, the mail or the debug log is touched."""
        before = self.written(client, who)
        found = answer()
        self.page(found, status)
        self.assertEqual(before, self.written(client, who))
        return found

    def test_an_old_form_and_a_used_one_are_refused_still(self):
        client, who, first = self.fight('RefusesOld')
        self.signs_in(who)
        used, second = self.press(client, first, FIGHT)
        self.assertSameAnswer(client, used, second)
        self.press(client, second, FIGHT)
        self.unchanged(client, who, lambda: client.request(*used))
        self.assertSmall(client.request(*used), 'Return to the fight', 'pvp.php')
        body = self.show(client, 'pvp.php')
        action, fields = self.form(body, FIGHT)
        self.assertSmall(self.unchanged(client, who, lambda: client.request(action, {**fields, 'action_token': 'f' * 64})), 'Return to the fight', 'pvp.php')
        # The player's own account changed since the page was drawn: that form is an old one still.
        page = self.show(client, 'pvp.php')
        self.put(client.acctid, gold=99999)
        self.assertSmall(self.unchanged(client, who, lambda: client.request(*self.form(page, FIGHT))), 'Return to the fight', 'pvp.php')
        # And so did a setting the fight goes by.
        page = self.show(client, 'pvp.php')
        self.setting('pvpattgain', 90)
        self.assertSmall(self.unchanged(client, who, lambda: client.request(*self.form(page, FIGHT))), 'Return to the fight', 'pvp.php')

    def test_another_players_form_and_fight_are_refused_still(self):
        client, who, page = self.fight('RefusesOthers')
        self.banks_their_gold(who)
        other = self.player('RefusesOthersToo')
        mine = self.form(page, FIGHT)[1]
        self.allow(other.acctid, FIGHT)
        self.unchanged(client, who, lambda: other.request(FIGHT, mine), 403)
        # With their own session's form token, and with the fight copied into their account.
        body = self.show(other, 'forest.php')
        token = self.form(body, 'forest.php?op=search', type='')[1]['csrf_token']
        for badguy in ('', self.row(client)['badguy']):
            self.put(other.acctid, badguy=badguy)
            self.allow(other.acctid, FIGHT)
            self.unchanged(client, who, lambda: other.request(FIGHT, {**mine, 'csrf_token': token}))
            self.assertEqual(badguy, self.row(other)['badguy'])

    def test_a_forged_opponent_is_refused_still(self):
        client, who, _ = self.fight('RefusesForged')
        self.gains_a_level(who)
        good = self.row(client)['badguy']
        another = self.account('RefusesForgedToo')
        forged = [('enemies', key, value) for key, value in (('creaturegold', 99999), ('creatureexp', 99999), ('creatureattack', 0), ('creaturedefense', 0), ('creaturelevel', 1), ('acctid', another),
                                                             ('creaturename', 'Another'), ('location', 'Elsewhere'), ('pvpmaxhp', 1))]
        forged += [('options', key, value) for key, value in (('target', another), ('owner', who), ('enemyhash', 'a' * 64), ('victimhash', 'bad'), ('victimhash', None), ('reservation', '2030-01-01 00:00:00'))]
        for part, key, value in forged:
            with self.subTest(part=part, key=key, value=value):
                request = self.form(self.show(client, 'pvp.php'), FIGHT)
                state = self.read(good)
                (state['enemies'][0] if part == 'enemies' else state['options'])[key] = value
                self.put(client.acctid, badguy=self.serialized(state))
                self.unchanged(client, who, lambda: client.request(*request))
                self.put(client.acctid, badguy=good)
        self.goes_on(client, self.show(client, 'pvp.php'))

    def test_a_second_fight_while_one_is_stored_is_refused_still(self):
        client, who, _ = self.fight('RefusesSecond')
        self.dies(who)
        second = self.victim('RefusesSecondToo')
        address = f'pvp.php?act=attack&name={second}'
        fighting, left = self.row(client)['badguy'], self.of(second)
        request = self.form(self.show(client, address), address)
        answer = self.unchanged(client, who, lambda: client.request(*request))
        self.assertIn('Return to the fight', said(answer[2]))
        self.assertEqual((fighting, '9', left), (self.row(client)['badguy'], self.row(client)['playerfights'], self.of(second)))
        self.goes_on(client, self.show(client, 'pvp.php'))

    def test_the_form_that_attacks_is_for_the_opponent_as_they_stand(self):
        """Before a fight is stored nothing holds the opponent, so a form drawn for who they were is refused, and nothing begins. Where one of
        1.1.2's reasons is true of them now, the refusal says it, with the way back to the list (maintenance task 57;
        test_player_pages_http.py has each reason)."""
        def earns_and_leaves(who):
            self.earns_more(who)
            self.put(who, loggedin=0)
        online = 'That user is now online, and cannot be attacked until they log off again.'
        cases = (('earns more and signs off', earns_and_leaves, None), ('signs in', self.signs_in, online), ('moves to the inn', self.moves_to_the_inn, None), ('is deleted', self.is_deleted, 'That user was not found!'))
        for number, (what, happens, why) in enumerate(cases):
            with self.subTest(meanwhile=what):
                client = self.player(f'Attacks{number}')
                who = self.victim(f'Attacks{number}Foe')
                address = f'pvp.php?act=attack&name={who}'
                request = self.form(self.show(client, address), address)
                happens(who)
                # They may still be attacked in the first case, so there the form alone is what refuses.
                answer = self.unchanged(client, who, lambda: client.request(*request))
                if why is None:
                    self.assertSmall(answer, 'Return to Degolburg', 'village.php')
                else:
                    self.assertIn(why, said(answer[2]))
                    self.assertSmall((*answer[:2], answer[2].replace('PvP Combat!', 'Not Now')), 'Return to the fields', 'pvp.php')
                self.assertEqual(('', '10'), (self.row(client)['badguy'], self.row(client)['playerfights']))
        # A form drawn now attacks them as they stand now.
        client = self.player('AttacksNow', hitpoints=10 ** 6, maxhitpoints=10 ** 6)
        who = self.victim('AttacksNowFoe')
        earns_and_leaves(who)
        address = f'pvp.php?act=attack&name={who}'
        self.press(client, self.show(client, address), address)
        attacked, stands = self.stored(client)['enemies'][0], self.of(who)
        self.assertEqual(tuple(int(stands[name]) for name in ('gold', 'experience', 'level')), tuple(int(attacked[name]) for name in ('creaturegold', 'creatureexp', 'creaturelevel')))
        self.assertGreater(int(attacked['creaturegold']), GOLD)

    # The list of players to attack -----------------------------------------------------------------------------------------------------------

    # Each rank, and the color of the border around its clan's short name: the chat's (lib/commentary.php). A rank the list does
    # not know has none.
    RANKS = {'Applicant': (0, None), 'Member': (10, 'colLtCyan'), 'Officer': (20, 'colLtYellow'), 'Leader': (30, 'colLtWhite'), 'Founder': (31, 'colLtRed'), 'Unknown': (60, '')}

    def test_the_list_shows_every_rank_of_a_clan(self):
        self.query("INSERT INTO clans (clanname,clanshort,clanmotd,clandesc,customsay) VALUES ('The Listed','LST','','','')")
        clan = self.query("SELECT clanid FROM clans WHERE clanname='The Listed'")[0]['clanid']
        try:
            inn = "The Boar's Head Inn"
            for place, room in (('Degolburg', 0), (inn, 1)):
                for name, (rank, _) in self.RANKS.items():
                    self.victim(f'Listed{room}{name}', location=place, boughtroomtoday=room, clanid=clan, clanrank=rank)
            client = self.player('ListsThem', gems=60)
            for room, address in ((0, 'pvp.php'), (1, 'inn.php?op=bartender&act=listupstairs')):
                with self.subTest(address=address):
                    if room:
                        bribe = 'inn.php?op=bartender&act=bribe&type=gem&amt=3'
                        self.until(lambda: self.show(client, bribe), lambda page: self.press(client, page, bribe), lambda page: 'What can I do for you, kid?' in said(page))
                    body = self.show(client, address)
                    rows = {login: row for row, login in re.findall(r'<li class="rz-who">(.*?<b>Farmboy Listed' + str(room) + r'(\w+)</b>.*?)</li>', body, re.S)}
                    self.assertEqual(set(self.RANKS), set(rows), said(body)[:900])
                    for name, (rank, color) in self.RANKS.items():
                        # After the name, as in a comment (maintenance task 57; before it, between brackets, until then).
                        tag = re.search(r'</b> <span class="rz-comment-clan(?: (\w+))?"><span class="rz-comment-tag">([^<]*)</span></span>', rows[name])
                        if color is None:
                            self.assertNotIn('LST', rows[name])
                            continue
                        self.assertEqual((color or None, 'LST'), tag.groups(), name)
                    # Each can be attacked from here.
                    for name in self.RANKS:
                        who = self.query('SELECT acctid FROM accounts WHERE login=?', [f'Listed{room}{name}'])[0]['acctid']
                        self.form(body, f"pvp.php?act=attack{'&inn=1' if room else ''}&name={who}")
        finally:
            self.query('DELETE FROM clans WHERE clanid=?', [clan])


if __name__ == '__main__':
    unittest.main()
