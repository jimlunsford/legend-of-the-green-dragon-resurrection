"""The first day and every new day (maintenance task 51): newday.php's five pages and the small page after them.

- A good choice and a begun day answer with a 303 to newday.php; the page after shows what the press brought, and a reload
  shows it again. Nothing more to choose and a day due: the same press begins the day.
- No day begins twice, whatever is pressed, and a day that cannot begin leaves the choice as it is.
- Every line the day and its modules print is on the page, whole. The lines come from the code itself.

As test_account_pages_http.py: the fixtures of test_account_recovery_http.py, on a symlinked copy of the tree, with the
game's clock pinned to a day that has just begun, and put back.
"""
import html
import json
import re
import threading
import unittest

import test_account_pages_http as pages
import test_account_recovery_http as recovery
import test_fight_page_http as fights
from test_account_mail_http import text

ROOT, PASSWORD = recovery.ROOT, recovery.PASSWORD
YESTERDAY = '2000-01-01'
RACES = {'Dwarf': 'racedwarf', 'Elf': 'raceelf', 'Human': 'racehuman', 'Troll': 'racetroll'}
SPECIALTIES = {'DA': 'specialtydarkarts', 'MP': 'specialtymysticpower', 'TS': 'specialtythiefskills'}
NAMES = {'DA': 'Dark Arts', 'MP': 'Mystical Powers', 'TS': 'Thieving Skills'}
MODULES = [*RACES.values(), *SPECIALTIES.values(), 'lovers', 'drinks']
SETTINGS = {'turns': 10, 'mininterest': 3, 'maxinterest': 3, 'fightsforinterest': 4, 'maxgoldforinterest': 100000, 'specialtybonus': 1,
            'pvpday': 3, 'gravefightsperday': 10,
            'fixture_rng_seed': 1, 'fixture_day_part': '', 'fixture_day_turns': 0}
SEEDER = 'resurrectionnewdayseed'
MARRIED = 4294967295
GOLD = 'button rz-button-primary'
CREDITS = ('Eric Stevens', 'creativecommons.org', 'https://jimlunsford.com', 'https://phoenix233.com')


def said(body):
    """A page's main part as a reader sees it, without the space text() leaves before a mark after a tag."""
    return re.sub(r'\s+([.,;:?!)])', r'\1', text(body[body.index('<h1'):body.index('</main>')])).strip()


def printed(path, after=None):
    """Every text a file (or its `after` hook) prints through output(), as a pattern of the page's text: color codes gone,
    each %s anything. They are read from the code, so a line added there must be on a page here."""
    source = (ROOT / path).read_text()
    if after is not None:
        source = source[source.index('case "' + after + '":'):]
        source = source[:source.index('\n\tcase ', 10) if '\n\tcase ' in source[10:] else len(source)]
    lines = []
    for line in re.findall(r'\boutput\("((?:[^"\\]|\\.)*)"', source):
        line = re.sub(r'`(?:n)', ' ', line.replace('\\"', '"').replace('\\$', '$'))
        line = re.sub(r'\s+', ' ', re.sub(r'`.', '', line)).strip()
        parts = [re.escape(part.replace('%%', '%')) for part in line.split('%s')]
        lines.append(re.sub(r'(?:\\ )+', r'\\s*', '.*?'.join(parts)))
    return lines


DAY = printed('lib/newday_daily_outcomes.php')
MODULE_DAYS = {name: printed('modules/' + path, 'newday') for name, path in
               [('lovers', 'lovers.php'), ('drinks', 'drinks/dohook.php'), ('racehuman', 'racehuman.php'), ('specialtymysticpower', 'specialtymysticpower.php')]}


class NewDayHttpTests(unittest.TestCase):
    for _name in ('php_eval', 'query', 'account', 'allow', 'sign_in', 'setting'):
        locals()[_name] = recovery.AccountRecoveryHttpTests.__dict__[_name]
    del _name
    put_clock = pages.AccountPagesHttpTests.__dict__['put_clock']
    older_template = fights.FightPageHttpTests.__dict__['older_template']

    @classmethod
    def setUpClass(cls):
        pages.AccountPagesHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.kept_settings = cls.query('SELECT setting,value FROM settings')
        cls.kept_module_settings = cls.query('SELECT modulename,setting,value FROM module_settings')
        cls.kept_modules = cls.query('SELECT modulename,active FROM modules')
        # The day's dice are fixed: a module, before the day's own first draw, seeds them from a setting.
        cls.seeder = ROOT / 'modules' / (SEEDER + '.php')
        with cls.seeder.open('x') as file:
            file.write("<?php\nfunction " + SEEDER + "_getmoduleinfo(){return ['name'=>'Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}\n"
                       "function " + SEEDER + "_dohook($hook,$args){\n if ($hook==='pre-newday') { mt_srand((int)getsetting('fixture_rng_seed',1)); return $args; }\n"
                       " $args['turnstoday'].=getsetting('fixture_day_part',''); $GLOBALS['session']['user']['turns']+=(int)getsetting('fixture_day_turns',0);\n return $args;\n}\n")
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [SEEDER, '1'])
        for hook in ('pre-newday', 'newday'):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,0,'')", [SEEDER, hook, SEEDER + '_dohook'])

    @classmethod
    def tearDownClass(cls):
        try:
            cls.seeder.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [SEEDER])
            cls.query('DELETE FROM modules WHERE modulename=?', [SEEDER])
        finally:
            pages.AccountPagesHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        self.mail.clear()
        self.day = self.php_day()
        self.query('UPDATE modules SET active=(modulename IN (' + ','.join('?' * (len(MODULES) + 1)) + '))', [*MODULES, SEEDER])
        for name, value in SETTINGS.items():
            self.setting(name, value)

    def tearDown(self):
        ids = ','.join(str(i) for i in self.made) or '0'
        for table, column in [('module_userprefs', 'userid'), ('news', 'accountid'), ('debuglog', 'actor'), ('mail', 'msgto'), ('accounts_output', 'acctid'), ('accounts', 'acctid')]:
            self.query(f'DELETE FROM {table} WHERE {column} IN ({ids})')
        self.made.clear()
        now = {row['setting']: row['value'] for row in self.query('SELECT setting,value FROM settings')}
        was = {row['setting']: row['value'] for row in self.kept_settings}
        for name in now.keys() - was.keys():
            self.query('DELETE FROM settings WHERE setting=?', [name])
        for name in [name for name, value in was.items() if now.get(name) != value]:
            self.setting(name, was[name])
        self.query('DELETE FROM module_settings')
        for row in self.kept_module_settings:
            self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', list(row.values()))
        active = [row['modulename'] for row in self.kept_modules if int(row['active'])]
        self.query('UPDATE modules SET active=(modulename IN (' + ','.join('?' * (len(active) + 1)) + '))', [*active, SEEDER])
        # Nothing went wrong unseen: a failure the game recorded shows here, unless its test took it.
        log = self.error_log.read_text()
        self.error_log.write_text('')
        self.assertEqual('', log)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def php_day(self):
        return json.loads(self.php_eval("define('RESURRECTION_ENTRY',true);chdir(" + json.dumps(str(self.tree)) + ");require 'dbconnect.php';require 'lib/dbwrapper_pdo.php';"
                                        "require 'lib/datacache.php';require 'lib/settings.php';require 'lib/datetime.php';db_connect($DB_HOST,$DB_USER,$DB_PASS);"
                                        "db_select_db($DB_NAME);echo json_encode(gmdate('Y-m-d',gametime()));"))

    def player(self, login, prefs=(), **fields):
        """A signed-in player at newday.php: a new character unless `fields` say more."""
        acctid = self.account(login, age=0, level=1, hitpoints=10, maxhitpoints=10, gold=50, turns=10, location='Degolburg', lastnewday='')
        if fields:
            self.put(acctid, **fields)
        for module, name, value in prefs:
            self.query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', [module, name, acctid, str(value)])
        client, status, _ = self.sign_in(login, PASSWORD)
        self.assertEqual(303, status)
        client.acctid = acctid
        self.allow(acctid, 'newday.php')
        return client

    def later(self, login, prefs=(), **fields):
        """A character of some days, whose next one is due."""
        values = dict(race='Human', specialty='MP', age=11, level=8, hitpoints=73, maxhitpoints=96, turns=0, goldinbank=3700, weapon='Broadsword', armor='Chain Mail',
                      lastnewday=YESTERDAY)
        return self.player(login, [('specialtymysticpower', 'skill', 6), *prefs], **{**values, **fields})

    def put(self, acctid, **fields):
        self.query('UPDATE accounts SET ' + ','.join(f'`{k}`=?' for k in fields) + ' WHERE acctid=?', [*fields.values(), acctid])

    def stored(self, acctid, but=()):
        """The account, its module preferences and every setting, less what a page writes by being made: its time, where the
        player may go, and their own preferences, which its first line of output fills in."""
        row = self.query('SELECT * FROM accounts WHERE acctid=?', [acctid])[0]
        for name in ('laston', 'lasthit', 'recentcomments', 'gentime', 'gentimecount', 'gensize', 'allowednavs', 'restorepage', 'lastip', 'uniqueid', 'prefs', *but):
            row.pop(name)
        return {'account': row, 'prefs': self.query('SELECT modulename,setting,value FROM module_userprefs WHERE userid=? ORDER BY modulename,setting', [acctid]),
                'settings': self.query("SELECT setting,value FROM settings WHERE setting NOT LIKE '%online%' ORDER BY setting"),
                'modules': self.query('SELECT modulename,setting,value FROM module_settings ORDER BY modulename,setting')}

    def get(self, client, title, address='newday.php'):
        status, _, body = client.request(address)
        self.assertEqual(200, status, text(body)[:800])
        return self.titled(body, title)

    def titled(self, body, title):
        """The page has its title once, the credits and no menu."""
        self.assertEqual([title], [html.unescape(found) for found in re.findall(r'<h1[^>]*>([^<]*)</h1>', body)], said(body)[:600])
        self.assertEqual(title, html.unescape(re.search(r'<title>([^<]*)</title>', body).group(1)))
        for credit in CREDITS:
            self.assertIn(credit, body)
        if getattr(self, 'older', False):
            self.assertIn(fights.OLDER, body, 'not of the older template')
        self.assertNotIn('id="rz-nav"', body)
        self.assertNotIn('href="#rz-nav"', body)
        self.assertNotRegex(body, r'(?i)fatal error|warning:|deprecated:|notice:|template part was not found')
        return body

    def form(self, body, field, value):
        """The fields of the page's form that sends `field`=`value`."""
        for action, part in re.findall(r'<form method="POST" action="([^"]+)">(.*?)</form>', body, re.S):
            fields = {name: html.unescape(found) for name, found in re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', part)}
            if fields.get(field) == value:
                return html.unescape(action), fields
        self.fail(f'no form for {field}={value}: ' + said(body)[:600])

    def press(self, client, body, field, value, to='newday.php'):
        """A good press: a 303 to newday.php with no page."""
        status, headers, answer = client.request(*self.form(body, field, value))
        self.assertEqual((303, to, ''), (status, headers['Location'], answer), text(answer)[:800])

    def begin(self, client, title='A New Day'):
        self.press(client, self.get(client, 'A New Day Awaits'), 'newday', 'normal')
        return self.get(client, title)

    def way(self, body, label, address):
        """The page's one gold button, a link, and where it goes."""
        found = re.findall(r'<a href="([^"]+)"[^>]*class="' + GOLD + r'[^"]*">([^<]*)</a>', body)
        self.assertEqual([label], [html.unescape(name) for _, name in found], said(body)[:800])
        self.assertRegex(html.unescape(found[0][0]), r'\A' + re.escape(address) + r'[?&]c=[0-9-]+\Z')
        self.assertNotIn('<button', body[body.index('<h1'):body.index('</main>')])
        return html.unescape(found[0][0])

    def rows(self, body):
        """The day's list: {what: (number, why)}."""
        found = re.findall(r'<li><img src="assets/icons/[^"]+" alt="" width="28" height="28"><div><b>([^<]*)</b> <span>([^<]*)</span></div><p>([^<]*)</p></li>', body)
        self.assertEqual(body.count('width="28"'), len(found))
        return {what: (number, html.unescape(why)) for number, what, why in found}

    def assertLines(self, lines, body):
        """Each line whole on the page, in this order."""
        page, at = said(body), 0
        for line in lines:
            found = re.compile(line).search(page, at)
            self.assertIsNotNone(found, line + '\n is not in, or not in its place in\n' + page)
            at = found.end()

    def day_lines(self, *starts):
        """The lines of the day's code that begin so, whole."""
        found = []
        for start in starts:
            pattern = r'\s*'.join(re.escape(word).replace('%s', '.*?') for word in start.split())
            matching = [line for line in DAY if line.startswith(pattern)]
            self.assertEqual(1, len(matching), (start, DAY))
            found += matching
        self.used.update(found)
        return found

    # The questions ----------------------------------------------------------------------------------------------------

    def test_a_new_player_from_the_first_question_to_the_village(self):
        client = self.player('NewdayFirst')
        before = self.stored(client.acctid)
        body = self.get(client, 'Choose Your Race')
        self.assertIn('Where do you recall growing up?', said(body))
        cards = re.findall(r'<li class="rz-choice">(.*?)</form></li>', body, re.S)
        gives = {'Dwarf': ('gold', 'More gold from forest fights'), 'Elf': ('defense', 'Extra defense'), 'Human': ('turns', '2 more forest fights a day'), 'Troll': ('attack', 'Extra attack')}
        self.assertEqual(list(gives), [re.search(r'<h2>([^<]*)', card).group(1) for card in cards])
        for (race, (icon, words)), card in zip(gives.items(), cards):
            self.assertIn(f'src="assets/portraits/race/{race.lower()}.svg', card)
            self.assertRegex(card, r'<p class="rz-gives"><img src="assets/icons/' + icon + r'\.svg[^>]*>' + re.escape(words) + '</p>')
            self.assertIn(f'<button class="button">Choose {race}</button>', card)
            story, = printed('modules/' + RACES[race] + '.php', 'chooserace')
            self.assertRegex(re.sub(r'\s+([.,;:?!)])', r'\1', text(card)), story)
        self.assertEqual(before, self.stored(client.acctid))
        self.press(client, body, 'setrace', 'Elf')
        # Its words, whole, the last sentence in bold, beside its portrait; and again on a reload.
        for _ in range(2):
            body = self.get(client, 'Choose Your Specialty')
            box = re.search(r'<div class="rz-gained"><img [^>]*src="assets/portraits/race/elf\.svg[^>]*><div>(.*?)</div></div>', body, re.S).group(1)
            self.assertIn('<b>You gain extra defense!</b>', box)
            self.assertLines(printed('modules/raceelf.php', 'setrace'), body)
            self.assertIn('What do you recall doing as a child?', said(body))
        self.assertEqual(0, int(self.stored(client.acctid)['account']['age']))
        cards = re.findall(r'<li class="rz-choice">(.*?)</form></li>', body, re.S)
        self.assertEqual(list(NAMES.values()), [re.search(r'<h2>([^<]*)', card).group(1) for card in cards])
        for (specialty, icon), card in zip({'DA': 'torments', 'MP': 'buffs', 'TS': 'gems'}.items(), cards):
            self.assertRegex(card, r'<img src="assets/icons/' + icon + r'\.svg[^>]*width="44"')
            self.assertEqual(4, card.count('<li><b>'))
            self.assertIn(f'<button class="button">Choose {NAMES[specialty]}</button>', card)
            story, = printed('modules/' + SPECIALTIES[specialty] + '.php', 'choose-specialty')
            self.assertRegex(text(card), story)
        # The last choice begins the day: one press, one page.
        self.press(client, body, 'setspecialty', 'MP')
        settled = self.stored(client.acctid)
        self.assertEqual(('Elf', 'MP', '1', self.day), tuple(str(settled['account'][k]) for k in ('race', 'specialty', 'age', 'lastnewday')))
        for _ in range(2):
            body = self.get(client, 'Your First Day')
            self.assertRegex(body, r'<img class="rz-scene-img" src="assets/scenes/village\.svg[^>]* alt="Degolburg"')
            turns = int(settled['account']['turns'])
            self.assertIn(f'You have your fists, a T-shirt, 50 gold and {turns} forest fights today.', said(body))
            self.assertIn('<h2>Do These First</h2><ol', body)
            self.assertIn("Buy a weapon. MightyE's sells one for 48 gold. Go into the forest. Winning pays gold and experience. Get healed. The healer's in the forest, "
                          'free at level 1. Bank your gold. Die and you lose what you carry.', said(body))
            self.assertIn('<a class="rz-quietlink" href="petition.php?op=primer">Read the New Player Primer</a>', body)
            self.used = set()
            self.assertLines(printed('modules/specialtymysticpower.php', 'set-specialty') + self.day_lines('You open your eyes', 'You feel refreshed', 'Turns for today', "Today's interest rate: 0% (Bankers",
                             'Hitpoints have been restored', 'You are in', 'You strap your'), body)
            way = self.way(body, 'Enter Degolburg', 'village.php')
        self.assertEqual(settled, self.stored(client.acctid))
        status, _, village = client.request(way)
        self.assertEqual(200, status)
        self.assertIn('Degolburg Square', village)
        # What the day left is what a village page after it leaves.
        self.assertEqual(settled['account'], self.stored(client.acctid)['account'])

    def test_the_abilities_are_the_ones_the_fight_offers(self):
        source = (ROOT / 'lib/newday_page.php').read_text()
        for specialty, module in SPECIALTIES.items():
            table = source[source.index(f"'{specialty}' => ["):]
            table = table[:table.index(']]')]
            named = re.findall(r"^        '([^']+)' => ", table, re.M)
            buttons = re.findall(r'&#149; ([A-Za-z ]+)`7', (ROOT / 'modules' / (module + '.php')).read_text())
            self.assertEqual((4, buttons), (len(named), named), module)

    def test_the_numbers_of_the_first_day_are_the_players(self):
        self.query('DELETE FROM module_settings WHERE modulename=? AND setting=?', ['racehuman', 'bonus'])
        self.query('INSERT INTO module_settings (modulename,setting,value) VALUES (?,?,?)', ['racehuman', 'bonus', '1'])
        client = self.player('NewdayNumbers')
        body = self.get(client, 'Choose Your Race')
        self.assertIn('1 more forest fight a day', said(body))
        self.put(client.acctid, race='Dwarf', gold=1234, weapon='<b>Spoon</b>', armor='`^Apron', level=2)
        self.setting('turns', 1)
        self.setting('fixture_rng_seed', 5)
        body = self.get(client, 'Choose Your Specialty')
        self.press(client, body, 'setspecialty', 'TS')
        self.put(client.acctid, turns=1)
        body = self.get(client, 'Your First Day')
        self.assertIn('You have your <b>Spoon</b>, your Apron, 1,234 gold and 1 forest fight today.', said(body))
        self.assertIn("Get healed. The healer's in the forest. Bank your gold.", said(body))
        self.query('UPDATE weapons SET value=value+1000 WHERE level=0')
        try:
            self.assertIn("MightyE's sells one for 1,048 gold.", said(self.get(client, 'Your First Day')))
        finally:
            self.query('UPDATE weapons SET value=value-1000 WHERE level=0')
        # A death in the forest takes the gold a player carries, always: what the page says of the bank.
        defeat = (ROOT / 'lib/forestoutcomes.php').read_text()
        self.assertRegex(defeat[defeat.index('function forestdefeat('):], r"(?m)^\t\$session\['user'\]\['gold'\]=0;$")

    def test_with_no_module_to_choose_from(self):
        self.query('UPDATE modules SET active=(modulename=?)', [SEEDER])
        client = self.player('NewdayNoneOf')
        body = self.get(client, 'Choose Your Race')
        self.assertIn("No races were installed in this game. So we'll call you a 'human' and get on with it.", said(body))
        self.assertIn(f'<button class="{GOLD}">Continue</button>', body)
        self.press(client, body, 'setrace', 'Human')
        body = self.get(client, 'Choose Your Specialty')
        self.assertIn("Since there are no suitable specialties available, we'll make you a student of the mystical powers and get on with it.", said(body))
        self.assertIn(f'<button class="{GOLD}">Continue</button>', body)
        self.press(client, body, 'setspecialty', 'MP')
        self.assertIn('Do These First', said(self.get(client, 'Your First Day')))
        self.assertEqual(1, int(self.stored(client.acctid)['account']['age']))

    def test_the_race_as_the_last_choice_begins_the_day(self):
        client = self.player('NewdayRaceLast', specialty='DA')
        self.press(client, self.get(client, 'Choose Your Race'), 'setrace', 'Troll')
        body = self.get(client, 'Your First Day')
        self.assertLines(printed('modules/racetroll.php', 'setrace'), body)

    def test_the_cities_name_the_players_own_village(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='cities'")
        for race, city in {'Dwarf': 'Qexelcrag', 'Elf': 'Glorfindal', 'Human': 'Romar', 'Troll': 'Glukmoore'}.items():
            with self.subTest(race=race):
                client = self.player('NewdayCity' + race)
                self.press(client, self.get(client, 'Choose Your Race'), 'setrace', race)
                self.press(client, self.get(client, 'Choose Your Specialty'), 'setspecialty', 'DA')
                body = self.get(client, 'Your First Day')
                self.assertIn(f' alt="{city}"', body)
                self.assertIn('The weapon shop sells one for 48 gold.', said(body))
                status, _, village = client.request(self.way(body, 'Enter ' + city, 'village.php'))
                self.assertEqual(200, status)
                self.assertIn(city, re.search(r'<title>([^<]*)', village).group(1))

    # One press, and no second day --------------------------------------------------------------------------------------

    def test_one_press_leaves_what_the_two_presses_leave(self):
        for number, fields in enumerate([dict(age=0), dict(age=4, alive=0, hitpoints=0, goldinbank=900, dragonkills=1, dragonpoints='a:1:{i:0;s:2:"ff";}', hauntedby='A ghost'),
                                         dict(age=4, bufflist='a:1:{s:5:"carry";a:4:{s:4:"name";s:5:"carry";s:6:"rounds";i:3;s:13:"survivenewday";i:1;s:6:"schema";s:4:"test";}}')]):
            with self.subTest(fields=fields):
                prefs = [('specialtymysticpower', 'skill', 7), ('drinks', 'drunkeness', 80)]
                states = []
                for way in ('Two', 'One'):
                    client = self.player(f'NewdayPress{way}{number}', prefs, **{'race': 'Human', **fields})
                    if way == 'Two':
                        # The day is not due when the choice is made, and is after it: the choice, then Begin Your Day.
                        self.put(client.acctid, lastnewday=self.day)
                    self.press(client, self.get(client, 'Choose Your Specialty'), 'setspecialty', 'MP')
                    if way == 'Two':
                        self.assertEqual(str(fields['age']), str(self.stored(client.acctid)['account']['age']))
                        self.put(client.acctid, lastnewday='', lasthit='2000-01-01 00:00:00')
                        self.press(client, self.get(client, 'A New Day Awaits'), 'newday', 'normal')
                    state = self.stored(client.acctid, but=('acctid', 'login', 'name', 'password', 'emailaddress', 'emailverified'))
                    states.append(state)
                self.assertEqual(fields['age'] + 1, int(states[1]['account']['age']))
                self.assertEqual(states[0], states[1])

    def test_a_day_that_cannot_begin_leaves_the_choice(self):
        client = self.player('NewdayRefused', race='Human')
        body = self.get(client, 'Choose Your Specialty')
        before = self.stored(client.acctid)
        self.query("ALTER TABLE accounts ADD CONSTRAINT fixture_new_day CHECK (login <> 'NewdayRefused' OR age=0)")
        try:
            self.press(client, body, 'setspecialty', 'DA')
        finally:
            self.query('ALTER TABLE accounts DROP CONSTRAINT fixture_new_day')
        # The game recorded why, without the query.
        self.assertRegex(self.error_log.read_text(), r'newday\.php failed: [A-Za-z]+ at lib/dbwrapper_pdo\.php')
        self.error_log.write_text('')
        after = self.stored(client.acctid)
        self.assertEqual(before['account'] | {'specialty': 'DA'}, after['account'])
        self.assertEqual([{'modulename': 'specialtydarkarts', 'setting': 'skill', 'value': '0'}, {'modulename': 'specialtydarkarts', 'setting': 'uses', 'value': '0'}], after['prefs'])
        self.assertEqual([], self.query('SELECT * FROM debuglog WHERE actor=?', [client.acctid]))
        body = self.get(client, 'A New Day Awaits')
        self.assertRegex(body, r'<div class="rz-gained"><img src="assets/icons/torments\.svg')
        words = printed('modules/specialtydarkarts.php', 'set-specialty')
        self.assertLines(words, body)
        self.press(client, body, 'newday', 'normal')
        self.assertLines(words, self.get(client, 'Your First Day'))

    def test_no_second_day(self):
        client = self.player('NewdayTwice')
        race = self.get(client, 'Choose Your Race')
        self.press(client, race, 'setrace', 'Human')
        specialty = self.get(client, 'Choose Your Specialty')
        self.press(client, specialty, 'setspecialty', 'DA')
        settled = self.stored(client.acctid)
        # The same press twice, before the page after it is opened: refused, with the way back to that page.
        def refused(form, message):
            status, _, body = client.request(*form)
            self.assertEqual(409, status, text(body)[:600])
            self.titled(body, 'Not Now')
            self.assertIn(message, said(body))
            self.assertEqual(settled, self.stored(client.acctid))
            return self.way(body, 'Return to the new day', 'newday.php')
        way = refused(self.form(specialty, 'setspecialty', 'DA'), 'Specialty selection is unavailable.')
        self.get(client, 'Your First Day', way)
        # Back, and another choice; the first question again; a reload of the day.
        way = refused(self.form(specialty, 'setspecialty', 'TS'), 'Specialty selection is unavailable.')
        self.get(client, 'Your First Day', way)
        way = refused(self.form(race, 'setrace', 'Troll'), 'Race selection is unavailable.')
        self.get(client, 'Your First Day', way)
        for address in ('newday.php', 'newday.php?continue=1', 'newday.php'):
            self.get(client, 'Your First Day', address)
        self.assertEqual(settled, self.stored(client.acctid))

    def test_begin_your_day_only_once(self):
        client = self.later('NewdayOnce')
        first, second = (self.get(client, 'A New Day Awaits') for _ in range(2))
        before = self.stored(client.acctid)
        self.assertEqual(before, self.stored(client.acctid))
        answers = []
        threads = [threading.Thread(target=lambda body=body: answers.append(client.request(*self.form(body, 'newday', 'normal')))) for body in (first, second)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(60)
        self.assertEqual([303, 409], sorted(status for status, _, _ in answers))
        refusal = next(body for status, _, body in answers if status == 409)
        self.assertIn('That action has expired. Nothing was changed.', said(self.titled(refusal, 'Not Now')))
        settled = self.stored(client.acctid)
        self.assertEqual(12, int(settled['account']['age']))
        self.get(client, 'A New Day', self.way(refusal, 'Return to the new day', 'newday.php'))
        self.assertEqual(409, client.request(*self.form(first, 'newday', 'normal'))[0])
        self.assertEqual(settled, self.stored(client.acctid))

    def test_a_choice_and_begin_your_day_at_once(self):
        """Another browser of the same player holds Begin Your Day while this one chooses: one day begins."""
        client = self.later('NewdayRival')
        waiting = self.get(client, 'A New Day Awaits')
        self.put(client.acctid, specialty='')
        self.allow(client.acctid, 'newday.php')
        body = self.get(client, 'Choose Your Specialty')
        self.press(client, body, 'setspecialty', 'MP')
        settled = self.stored(client.acctid)
        self.assertEqual((12, self.day), (int(settled['account']['age']), settled['account']['lastnewday']))
        self.assertEqual(409, client.request(*self.form(waiting, 'newday', 'normal'))[0])
        self.assertEqual(settled, self.stored(client.acctid))

    def test_after_the_dragon_on_a_day_already_begun(self):
        client = self.later('NewdayDragon')
        self.begin(client)
        self.put(client.acctid, specialty='', dragonkills=1, dragonpoints='a:1:{i:0;s:2:"at";}', age=0, turns=3, gold=5, hitpoints=7)
        self.allow(client.acctid, 'newday.php')
        before = self.stored(client.acctid)
        body = self.get(client, 'Choose Your Specialty')
        # This morning's words belong to this morning.
        self.assertNotIn('rz-gained', body)
        self.press(client, body, 'setspecialty', 'TS')
        after = self.stored(client.acctid)
        self.assertEqual(before['account'] | {'specialty': 'TS'}, after['account'])
        self.assertEqual(before['settings'], after['settings'])
        for _ in range(2):
            body = self.get(client, 'Thieving Skills')
            self.assertLines(printed('modules/specialtythiefskills.php', 'set-specialty'), body)
            self.way(body, 'Go On to Degolburg', 'village.php')
        self.assertEqual(after, self.stored(client.acctid))

    def test_a_later_day_begun_by_a_choice(self):
        """After the Green Dragon, with the next day due: the day's first lines, its list, then the choice's words and the rest."""
        client = self.later('NewdayNextLife', specialty='', dragonkills=1, dragonpoints='a:1:{i:0;s:2:"at";}', age=0)
        self.press(client, self.get(client, 'Choose Your Specialty'), 'setspecialty', 'MP')
        body = self.get(client, 'A New Day')
        self.assertNotIn('rz-gained', body)
        self.used = set()
        self.assertLines(self.day_lines('You open your eyes', 'You feel refreshed') + ['forest fights'] + printed('modules/specialtymysticpower.php', 'set-specialty')
                         + self.day_lines('Turns for today'), body)

    def test_ramius_goes_on_to_his_own_form(self):
        ramius = 'newday.php?resurrection=true'
        client = self.later('NewdayRamius', race='', specialty='', alive=0, hitpoints=0, deathpower=150, soulpoints=90, lastnewday=self.day)
        self.allow(client.acctid, ramius)
        before = self.stored(client.acctid)
        body = self.get(client, 'Choose Your Race', ramius)
        self.press(client, body, 'setrace', 'Human', ramius)
        body = self.get(client, 'Choose Your Specialty', ramius)
        self.press(client, body, 'setspecialty', 'MP', ramius)
        after = self.stored(client.acctid)
        self.assertEqual(before['account'] | {'race': 'Human', 'specialty': 'MP'}, after['account'] | {'location': before['account']['location']})
        status, _, body = client.request(ramius)
        self.assertEqual((200, True), (status, 'name="resurrection" value="ramius"' in body), text(body)[:600])
        self.assertLines(printed('modules/specialtymysticpower.php', 'set-specialty'), body)
        # A due day, chosen on the way to Ramius, is not begun by the choice.
        client = self.later('NewdayRamiusDue', specialty='', alive=0, hitpoints=0, deathpower=150)
        self.allow(client.acctid, ramius)
        self.press(client, self.get(client, 'Choose Your Specialty', ramius), 'setspecialty', 'MP', ramius)
        self.assertEqual((11, YESTERDAY), tuple(f(self.stored(client.acctid)['account'][k]) for f, k in ((int, 'age'), (str, 'lastnewday'))))

    # Dragon Points, and fewer kills than points --------------------------------------------------------------------------

    def test_more_dragon_points_spent_than_dragons_killed(self):
        """Staff can set a player's Dragon kills under the points the player has spent. Nothing is left to spend then, so nothing is asked:
        the day begins, from the village and by Ramius, and the points stay, as in 1.1.2 (maintenance task 84)."""
        ramius, points = 'newday.php?resurrection=true', 'a:3:{i:0;s:2:"at";i:1;s:2:"hp";i:2;s:2:"ff";}'
        kept = lambda client: tuple(str(self.stored(client.acctid)['account'][name]) for name in ('dragonkills', 'dragonpoints', 'attack', 'maxhitpoints', 'age', 'alive'))  # noqa: E731
        for kills in (0, 2, 3):
            with self.subTest(kills=kills):
                client = self.later(f'NewdayFewer{kills}', dragonkills=kills, dragonpoints=points, attack=16)
                self.allow(client.acctid, 'village.php')
                status, headers, _ = client.request('village.php')
                self.assertEqual((302, 'newday.php'), (status, headers['Location'].split('?')[0]))
                body = self.begin(client)
                self.assertEqual((str(kills), points, '16', '96', '12', '1'), kept(client))
                # What a point gives every day it gives still.
                self.assertIn('1 from dragon points', self.rows(body)['forest fights'][1])
                self.assertEqual(200, client.request(self.way(body, 'Go On to Degolburg', 'village.php'))[0])
                client = self.later(f'NewdayFewerDead{kills}', dragonkills=kills, dragonpoints=points, attack=16, alive=0, hitpoints=0, deathpower=150, soulpoints=90, lastnewday=self.day)
                self.allow(client.acctid, ramius)
                status, _, body = client.request(ramius)
                self.assertEqual(200, status, text(body)[:600])
                self.assertNotIn('dragon points', said(body).lower())
                self.allow(client.acctid, ramius)
                status, _, body = client.request(*self.form(body, 'resurrection', 'ramius'))
                self.assertEqual(200, status, text(body)[:600])
                self.assertIn('Resurrected!', said(body))
                self.assertEqual((str(kills), points, '16', '96', '12', '1'), kept(client))
        # One kill more than there are points: the question is back, for one, and the day waits for its answer.
        client = self.later('NewdayFewerNoMore', dragonkills=4, dragonpoints=points, attack=16)
        body = self.get(client, 'Dragon Points')
        self.assertIn('You have 1 dragon point to spend.', said(body))
        self.assertEqual(4, body.count('name="allocation" value="single"'))
        # The press spends it and, the day being due, begins it, as a race's or a specialty's does (maintenance task 63).
        status, headers, answer = client.request(*self.form(body, 'type', 'de'))
        self.assertEqual((303, 'newday.php', ''), (status, headers['Location'], answer))
        spent = 'a:4:{i:0;s:2:"at";i:1;s:2:"hp";i:2;s:2:"ff";i:3;s:2:"de";}'
        self.assertEqual(('4', spent, '16', '96', '12', '1'), kept(client))
        status, _, body = client.request(headers['Location'])
        self.assertEqual(200, status, text(body)[:600])
        self.assertIn('Your Dragon Points have been allocated permanently.', said(body))
        self.assertIn('1 from dragon points', self.rows(body)['forest fights'][1])
        # A character with no race yet is asked for one, not for points.
        client = self.player('NewdayFewerNoRace', dragonkills=1, dragonpoints='a:2:{i:0;s:2:"hp";i:1;s:2:"at";}')
        self.get(client, 'Choose Your Race')

    # Every new day ------------------------------------------------------------------------------------------------------

    def test_a_day_waiting_and_its_letters(self):
        client = self.later('NewdayWaits')
        body = self.get(client, 'A New Day Awaits')
        button = f'<button class="{GOLD}"><span class="rz-two"><b>Begin Your Day</b> <small>%s</small></span></button>'
        self.assertIn(button % 'Your fights and hit points come back', body)
        self.assertNotIn('While You Slept', body)
        self.assertNotIn('rz-key', body[body.index('<h1'):body.index('</main>')])
        def letter(number, subject, sender=0, seen=0):
            self.query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen) VALUES (?,?,?,?,?,?)',
                       [sender, client.acctid, subject, 'Text', f'2026-12-20 10:{number:02d}:00', seen])
        letter(1, '`^You have received a money transfer!')
        letter(2, '<img src=x onerror=1>', client.acctid)
        letter(3, 'An old one', client.acctid, 1)
        letter(4, '', client.acctid)
        body = self.get(client, 'A New Day Awaits')
        self.assertIn('While You Slept (No Subject) <img src=x onerror=1> You have received a money transfer! The letters are in your mail.', said(body))
        self.assertNotIn('<img src=x', body)
        self.assertNotIn('more', said(body))
        # A backtick before a letter that is no color code is a letter, as in the inbox (maintenance task 89).
        self.query('UPDATE mail SET subject=? WHERE msgto=? AND subject=?', ['It`s the `4red`0 one', client.acctid, ''])
        self.assertIn('While You Slept It`s the red one <img src=x', said(self.get(client, 'A New Day Awaits')))
        self.query('UPDATE mail SET subject=? WHERE msgto=? AND subject LIKE ?', ['', client.acctid, 'It%'])
        for number in range(5, 11):
            letter(number, f'Letter {number}', client.acctid)
        body = self.get(client, 'A New Day Awaits')
        self.assertIn('While You Slept Letter 10 Letter 9 Letter 8 Letter 7 Letter 6 and 4 more The letters are in your mail.', said(body))
        self.assertEqual([{'n': '9'}], [{'n': str(row['n'])} for row in self.query('SELECT COUNT(*) AS n FROM mail WHERE msgto=? AND seen=0', [client.acctid])])
        self.put(client.acctid, alive=0, hitpoints=0)
        self.assertIn(button % 'You come back to life, with all your fights', self.get(client, 'A New Day Awaits'))

    def test_every_line_of_every_day_is_on_its_page(self):
        """Every text lib/newday_daily_outcomes.php prints, and the four modules' that say something on a new day, each in a
        day that prints it. A text no day here prints fails the test."""
        self.used, seen = set(), {name: set() for name in MODULE_DAYS}
        pony = self.query("SELECT mountid,newday FROM mounts WHERE mountname='Pony'")[0]
        human, mystic = MODULE_DAYS['racehuman'], MODULE_DAYS['specialtymysticpower']
        opening = ('You open your eyes', 'You feel refreshed')
        first = (*opening, 'Turns for today')
        paid = ("Today's interest rate: %s", 'Gold earned')
        close = ('Hitpoints have been restored', 'You are in')
        strap = ('You strap your',)
        days = {
            'Plain': ({}, [], (*first, *paid, *close, *strap), [], {}, {}),
            'Spirits': ({}, [], (*first, *paid, *close, 'As a result', *strap), [], {}, {'fixture_rng_seed': None}),
            'Married': (dict(marriedto=MARRIED, charm=30), [], (*first, *paid, *close, *strap), [('lovers', slice(0, 1))], {}, {}),
            'Left': (dict(marriedto=MARRIED, charm=1), [], (*first, *paid, *close, *strap), [('lovers', slice(0, None))], {}, {}),
            'Drunk': ({}, [('drinks', 'drunkeness', 90)], (*first, *paid, *close, *strap), [('drinks', slice(0, None))], {'why': "1 lost to last night's drinks"}, {}),
            'Haunted': (dict(hauntedby='<i>Gus</i>'), [], (*first, *paid, *close, *strap, 'You have been haunted'), [], {'why': '1 lost to a haunting'}, {}),
            'Mount': (dict(hashorse=pony['mountid']), [], (*first, *paid, *close, 'Because of'), [], {'why': '1 for your Pony'}, {}),
            'Points': (dict(dragonkills=3, dragonpoints='a:3:{i:0;s:2:"ff";i:1;s:2:"hp";i:2;s:2:"ff";}'), [], (*first, *paid, 'Hitpoints have been restored', 'You gain', 'You are in', *strap),
                       [], {'why': '2 from dragon points'}, {}),
            'Debt': (dict(goldinbank=-400), [], (*first, "Today's interest rate: %s", 'Interest Accrued on Debt', *close, *strap), [], {'bank': ('gold owed to the bank', '+12', '3% interest')}, {}),
            'Rich': (dict(goldinbank=100000), [], (*first, "Today's interest rate: 0% (The bank", *close, *strap), [],
                     {'bank': ('gold in the bank', '+0', 'No interest today. The bank pays none on 100,000 gold or more.')}, {}),
            'Idle': (dict(turns=5), [], (*first, "Today's interest rate: 0% (Bankers", *close, *strap), [],
                     {'bank': ('gold in the bank', '+0', 'No interest today. The bankers only pay those who work for it.')}, {}),
            'Dead': (dict(alive=0, hitpoints=0, resurrections=4), [], ('You are resurrected!', *first, *paid, *close, *strap), [], {}, {}),
            'Empty': (dict(goldinbank=0), [], (*first, *paid, *close, *strap), [], {'bank': None}, {}),
        }
        calm, high = self.seeds()
        for name, (fields, prefs, lines, modules, wanted, settings) in days.items():
            with self.subTest(day=name):
                self.setting('fixture_rng_seed', high if 'fixture_rng_seed' in settings else calm)
                client = self.later('NewdayIs' + name, prefs, **fields)
                body = self.begin(client)
                expected = self.day_lines(*lines)
                self.assertLines(expected, body)
                self.assertLines(expected[:-1], said_only(body))
                if name == 'Mount':
                    self.assertIn("You strap your Broadsword to your pony's saddle bags, and head out for some adventure!", said(body))
                for module, which in modules:
                    self.assertLines(MODULE_DAYS[module][which], body)
                    seen[module].update(MODULE_DAYS[module][which])
                for module, texts in (('racehuman', human), ('specialtymysticpower', mystic[:1])):
                    self.assertLines(texts, body)
                    seen[module].update(texts)
                # The list, and the numbers the day left.
                account = self.stored(client.acctid)['account']
                rows = self.rows(body)
                fights, why = rows['forest fights']
                self.assertEqual(str(account['turns']), fights)
                self.assertTrue(why.startswith('10 for the day, 2 for being human'), why)
                self.assertEqual(int(account['turns']), sum(-int(part.split()[0]) if ' lost to ' in part else int(part.split()[0]) for part in why.split(', ')))
                if 'why' in wanted:
                    self.assertIn(wanted['why'], why)
                self.assertEqual(('96', 'Fully healed'), rows['hit points'])
                self.assertEqual(('3', 'Mystical Powers'), rows['special ability uses'])
                bank = wanted.get('bank', ('gold in the bank', '+111', '3% interest'))
                found = [(what, *row) for what, row in rows.items() if 'bank' in what]
                self.assertEqual([] if bank is None else [bank], found)
                self.assertEqual(int(fields.get('goldinbank', 3700)) + (0 if bank is None else int(bank[1]) * (-1 if name == 'Debt' else 1)), int(account['goldinbank']))
                self.assertIn('village.svg', body)
                self.way(body, 'Go On to Degolburg', 'village.php')
                self.assertIn('<a class="rz-quietlink" href="news.php">Read the Daily News</a>', body)
                self.assertNotIn('<i>Gus', body)
        self.setting('specialtybonus', 2)
        self.assertLines(mystic[1:], self.begin(self.later('NewdayIsBonus')))
        seen['specialtymysticpower'].update(mystic[1:])
        self.assertEqual([], [line for line in DAY if line not in self.used])
        self.assertEqual({name: set(lines) for name, lines in MODULE_DAYS.items()}, seen)
        # The other specialties say theirs in the same words.
        for module in ('specialtydarkarts', 'specialtythiefskills'):
            self.assertEqual(mystic, printed('modules/' + module + '.php', 'newday'))

    def seeds(self):
        """A seed for normal spirits and one for high ones, from the game's own two rolls."""
        found = json.loads(self.php_eval("$s=[];for($i=1;count($s)<2;$i++){mt_srand($i);$v=mt_rand(-1,1)+mt_rand(-1,1);if($v===0||$v===1)$s[$v]??=$i;}echo json_encode([$s[0],$s[1]]);"))
        return found

    def test_the_way_on_is_the_page_the_day_interrupted(self):
        client = self.later('NewdayOnward', restorepage='forest.php?op=search&c=5-101010')
        self.allow(client.acctid, 'newday.php')
        body = self.begin(client)
        self.way(body, 'Go On', 'forest.php?op=search')
        self.assertNotIn('news.php', body)
        self.assertNotIn('news.php', self.query('SELECT allowednavs FROM accounts WHERE acctid=?', [client.acctid])[0]['allowednavs'])

    def test_a_haunters_name_stored_with_half_a_color_mark_reads_right(self):
        """Maintenance task 89: one cut at 50 letters before it. The color ends with the name, and nothing of the mark shows."""
        for number, stored in enumerate(('`4' + 'Abcdefgh' * 5 + 'Abcdefg`', '`4Gus``')):
            with self.subTest(stored=stored):
                client = self.later(f'NewdayHalf{number}', hauntedby=stored)
                body = self.begin(client)
                self.assertIn("You have been haunted by <span class='colDkRed'>" + (('Abcdefgh' * 5 + 'Abcdefg') if number == 0 else 'Gus`') + '</span>; as a result, you lose a forest fight!', body)
                self.assertEqual('', self.query('SELECT hauntedby FROM accounts WHERE acctid=?', [client.acctid])[0]['hauntedby'])

    def test_a_modules_own_part_and_a_sum_that_does_not_add_up(self):
        self.setting('fixture_rng_seed', self.seeds()[0])
        for number, (part, why) in enumerate(((', <b>Luck</b>: 0', '10 for the day, 2 for being human'), (', <b>Luck</b>: 3', ''), (', nonsense', ''))):
            self.setting('fixture_day_part', part)
            client = self.later(f'NewdayPart{number}')
            self.assertEqual(('12', why), self.rows(self.begin(client))['forest fights'])
        # A module that gives or takes fights says so in its own name, as text.
        for number, (fights, words) in enumerate(((3, '3 from <b>Luck</b>'), (-2, '2 lost to <b>Luck</b>'))):
            self.setting('fixture_day_part', f', <b>Luck</b>: {fights}')
            self.setting('fixture_day_turns', fights)
            body = self.begin(self.later(f'NewdayLuck{number}'))
            self.assertEqual((str(12 + fights), '10 for the day, 2 for being human, ' + words), self.rows(body)['forest fights'])
            self.assertNotIn('<b>Luck', body)

    def test_markup_in_a_name_is_text(self):
        village = '<b>Dell</b> & Co'
        self.setting('villagename', village)
        self.query('INSERT INTO mounts (mountname,mountdesc,mountcategory,mountbuff,mountcostgems,mountcostgold,mountactive,mountforestfights,newday) '
                   "SELECT ?,mountdesc,mountcategory,mountbuff,0,0,0,2,? FROM mounts WHERE mountname='Pony'", ['<i>Mare</i>', 'Your <i>mare</i> snorts.'])
        try:
            mount = self.query("SELECT mountid FROM mounts WHERE mountname='<i>Mare</i>'")[0]['mountid']
            client = self.later('NewdayMarkup', location=village, hashorse=mount, hauntedby='<script>x</script>')
            body = self.begin(client)
            main = body[body.index('<h1'):body.index('</main>')]
            for markup in ('<b>Dell', '<i>', '<script>'):
                self.assertNotIn(markup, main)
            self.way(body, 'Go On to ' + village, 'village.php')
            self.assertIn('2 for your <i>Mare</i>, 1 lost to a haunting', self.rows(body)['forest fights'][1])
            self.assertIn('You have been haunted by <script>x</script>;', said(body))
            self.assertIn('Your <i>mare</i> snorts.', said(body))
            client = self.player('NewdayMarkupToo', location=village, race='Elf')
            self.press(client, self.get(client, 'Choose Your Specialty'), 'setspecialty', 'DA')
            self.way(self.get(client, 'Your First Day'), 'Enter ' + village, 'village.php')
        finally:
            self.query("DELETE FROM mounts WHERE mountname='<i>Mare</i>'")

    def test_a_day_already_begun_with_nothing_kept(self):
        client = self.later('NewdayBegun', lastnewday=self.day)
        for _ in range(2):
            body = self.get(client, 'A New Day')
            self.assertIn('<div class="rz-small">', body)
            self.assertNotIn('rz-scene', body)
            self.assertIn('Your day has already begun.', said(body))
            self.way(body, 'Go On to Degolburg', 'village.php')

    def test_what_is_kept_is_for_one_account_and_one_day(self):
        client = self.later('NewdayMine')
        self.begin(client)
        for change, back in ((dict(age=13), dict(age=12)), (dict(dragonkills=1, dragonpoints='a:1:{i:0;s:2:"at";}'), dict(dragonkills=0, dragonpoints='a:0:{}'))):
            self.put(client.acctid, **change)
            self.assertIn('Your day has already begun.', said(self.get(client, 'A New Day')))
            self.put(client.acctid, **back)
        client = self.later('NewdayMineToo')
        self.assertIn('It is day number 12.', said(self.begin(client)))
        # The next game day: a day waits, and nothing of the last one is on the page.
        clock = self.query("SELECT value FROM settings WHERE setting='gameoffsetseconds'")[0]['value']
        self.setting('gameoffsetseconds', int(clock) - 6 * 3600)
        try:
            self.assertNotIn('day number', said(self.get(client, 'A New Day Awaits')))
        finally:
            self.setting('gameoffsetseconds', clock)
        # Another player in the same browser: nothing of the first one's.
        client = self.later('NewdayMineLast')
        self.begin(client)
        other = self.later('NewdayOther', lastnewday=self.day)
        mine = self.session(client)
        self.assertIn('newday_page|', mine)
        self.put_session(other, self.session(other) + mine[mine.index('newday_page|'):])
        self.assertIn('Your day has already begun.', said(self.get(other, 'A New Day')))
        self.assertNotIn('newday_page|', self.session(other))

    def session_file(self, client):
        cookie = next(cookie.value for cookie in client.jar if (self.sessions / ('sess_' + cookie.value)).exists())
        return self.sessions / ('sess_' + cookie)

    def session(self, client):
        return self.session_file(client).read_text()

    def put_session(self, client, data):
        self.session_file(client).write_text(data)

    def test_refusals_are_the_small_page(self):
        client = self.later('NewdaySaysNo')
        for address, status, message in (('newday.php?setrace=Elf', 403, 'Race selection requires a form.'), ('newday.php?setspecialty=DA', 403, 'Specialty selection requires a form.')):
            self.allow(client.acctid, address)
            code, _, body = client.request(address)
            self.assertEqual(status, code)
            self.assertIn(message, said(self.titled(body, 'Not Now')))
            self.assertIn('<div class="rz-small">', body)
            way = self.way(body, 'Return to the new day', 'newday.php')
        body = self.get(client, 'A New Day Awaits', way)
        action, fields = self.form(body, 'newday', 'normal')
        code, _, body = client.request(action, fields | {'newday': 'early'})
        self.assertEqual(400, code)
        self.assertIn('Invalid New Day form. Nothing was changed.', said(self.titled(body, 'Not Now')))

    def test_an_older_template_still_gives_whole_pages(self):
        """A host's own copy of the template from before these pages: each part it lacks is the safe frame's. The game reads it on a
        server of its own, and every page shows that it did (maintenance task 54b)."""
        with self.older_template('choice|day', 19):
            client = self.player('NewdayOldFrame')
            self.press(client, self.get(client, 'Choose Your Race'), 'setrace', 'Elf')
            self.press(client, self.get(client, 'Choose Your Specialty'), 'setspecialty', 'MP')
            body = self.get(client, 'Your First Day')
            self.assertIn('Do These First', said(body))
            self.way(body, 'Enter Degolburg', 'village.php')


def said_only(body):
    """The page's story and first lines, without the list and the button between them: the story says all of it itself."""
    return re.sub(r'(?s)<ul class="rz-today">.*?</ul>|<div class="rz-daybar">.*?</div>', '', body)


if __name__ == '__main__':
    unittest.main()
