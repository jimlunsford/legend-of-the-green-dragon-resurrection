"""Staff Home and the records as staff meet them (maintenance task 74; docs/UI-DESIGN-SPEC.md, "Staff screens: the parts"): Staff
Home, the Game Log, Numbers, Referring Sites, the staff chat and the question before a line of news is deleted.

- Staff Home with each flag alone and with all of them, with nothing waiting and with something in every row; each need of the
  checklist, wrong and right, on Staff Home and in Settings at once; maintenance on both sides of its limit.
- The log: each filter alone and together, its first page, its last and one past it, one entry and none; an entry's words.
- Numbers of a game with no page shown, of one player and of many; a week with a day nobody came; who brings players.
- The sites: each order; none, one and more than the page holds; one site's own page; the question before they are sorted again.
- Who is refused, and a host's older template and the safe frame.

The fixtures are test_fight_page_http.py's: its accounts, its pinned clock and its tree. The rows of the tables these pages show are
set aside for each test and put back. A module of this file's stands for a host's.
"""
import html
import json
import os
import re
import tempfile
import time
import unittest
import urllib.parse
from contextlib import contextmanager, nullcontext
from pathlib import Path
from urllib.parse import quote

import test_event_pages_http as events
import test_fight_page_http as fights
import test_staff_home_http as home
import test_staff_shell_http as shell
from loopback_server import start_php_server
from test_account_mail_http import text

ROOT = fights.ROOT
HOST = 'resurrectionstaffhost'
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Staff Host','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	if ($hook==='superuser') { output("The host's own line on Staff Home."); addnav('Module Configurations'); addnav('The Host Desk','runmodule.php?module=NAME&op=desk'); }
	if ($hook==='footer-stats' || $hook==='footer-superuser') { addnav('The Host'); addnav('A Page of the Host','runmodule.php?module=NAME&op=own'); }
	if ($hook==='blockcommentarea' && getsetting('fixture_host_closed',0)) $args['block'] = 'yes';
	if ($hook==='moderatepages') $args['NAME'] = ['name'=>'The Host <Wall>','link'=>'runmodule.php?module=NAME&op=wall','open'=>(int)getsetting('fixture_host_open',0)];
	return $args;
}
function NAME_run(){ page_header('The Host'); output('The wall.'); require_once('lib/superusernav.php'); superusernav();
	if (httpget('op')==='act') { output_notl('Asked: %s.', (string)httpget('q')); resurrection_staff_title_act('runmodule.php?module=NAME&op=act&q='.rawurlencode('50% off, "%s" & É'), 'Add One'); }
	page_footer(); }
"""
# The tables set aside for a test, and the columns of the accounts these pages count.
ASIDE = ('gamelog', 'referers', 'commentary', 'petitions', 'bans')
COUNTED = ('laston', 'gentime', 'gentimecount', 'gensize', 'referer', 'refererawarded')
PAGES = {'superuser.php': 'Staff Home', 'superuser.php?op=chat': 'Staff Chat', 'gamelog.php': 'Game Log', 'stats.php': 'Numbers', 'stats.php?op=graph': 'Numbers',
         'referers.php': 'Referring Sites', 'referers.php?site=one.example': 'Referring Sites', 'referers.php?op=rebuild': 'Referring Sites'}
# A setting's own place.
SETTING = 'configuration.php?group={0}&set={1}#rz-row-{1}'
WHERE = {'petitions': 'viewpetition.php', 'bans': 'user.php?op=removeban&duration=1+week', 'said': 'moderate.php?op=said', 'reported': 'moderate.php', 'wall': f'runmodule.php?module={HOST}&op=wall'}


class StaffRecordsHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name
    get = events.EventPagesHttpTests.__dict__['get']

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.host = ROOT / 'modules' / (HOST + '.php')
        with cls.host.open('x') as out:
            out.write(MODULE.replace('NAME', HOST))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,0,?)', [HOST, '1'])
        for hook in ('superuser', 'footer-stats', 'footer-superuser', 'moderatepages', 'blockcommentarea'):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [HOST, hook, HOST + '_dohook'])
        cls.kept_modules = cls.query('SELECT modulename,active FROM modules')
        cls.flags = json.loads(cls.php_eval("define('RESURRECTION_ENTRY', true); require " + json.dumps(str(ROOT)) + " . '/lib/constants.php'; echo json_encode(array_filter(get_defined_constants(true)['user'], fn($n) => str_starts_with($n, 'SU_'), ARRAY_FILTER_USE_KEY));"))

    @classmethod
    def tearDownClass(cls):
        try:
            cls.host.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [HOST])
            cls.query('DELETE FROM modules WHERE modulename=?', [HOST])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.kept = {table: self.query(f'SELECT * FROM {table}') for table in ASIDE}
        for table in ASIDE:
            self.query(f'DELETE FROM {table}')
        self.query("DELETE FROM settings WHERE setting IN ('maintenance_last_run','update_check_last')")

    def tearDown(self):
        for table in ASIDE:
            self.query(f'DELETE FROM {table}')
            for row in self.kept[table]:
                self.query(f'INSERT INTO {table} (' + ','.join(f'`{c}`' for c in row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))
        self.host_is(False)
        # A row a test took away is no row the shared tearDown sees.
        here = {row['setting'] for row in self.query('SELECT setting FROM settings')}
        for row in self.kept_settings:
            if row['setting'] not in here:
                self.setting(row['setting'], row['value'])
        fights.FightPageHttpTests.__dict__['tearDown'](self)
        self.assertEqual(self.kept_settings, self.query('SELECT setting,value FROM settings'))

    # Fixtures -------------------------------------------------------------------------------------------------------

    def host_is(self, on):
        self.query('UPDATE modules SET active=? WHERE modulename=?', [int(on), HOST])

    def staff(self, login, *flags):
        """A staff account with these flags, signed in; with none given, every staff flag but the translator's."""
        if not flags:
            flags = [name for name, value in self.flags.items() if value & (value - 1) == 0 and name not in ('SU_DOESNT_GIVE_GROTTO', 'SU_IS_TRANSLATOR', 'SU_DEBUG_OUTPUT', 'SU_SHOW_PHPNOTICE')]
        bits = 0
        for flag in flags:
            bits |= self.flags[flag]
        client = self.player(login, superuser=bits)
        return client

    def when(self, ago=0, to='Y-m-d H:i:s'):
        """The server's time so many seconds ago, in PHP's format."""
        return time.strftime({'Y-m-d H:i:s': '%Y-%m-%d %H:%M:%S', 'Y-m-d': '%Y-%m-%d'}[to], time.gmtime(time.time() - ago))

    def log(self, message, category='tests', date=None, who=0):
        self.query('INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,?)', [message, category, date or self.when(), who])

    def site(self, uri, count=1, ago=60, site=None, dest='home.php', ip='192.0.2.74'):
        self.query('INSERT INTO referers (uri,count,last,site,dest,ip) VALUES (?,?,?,?,?,?)', [uri, count, self.when(ago), uri.split('/')[2] if site is None else site, dest, ip])

    def alone(self, *clients):
        """Only these accounts count on Numbers, the others last here on self.long_ago: 400 days back, whatever the year, so inside the three
        years that every day is listed for. What the others' rows hold of it is put back at the end."""
        ids = ','.join(str(client.acctid) for client in clients)
        rows = self.query('SELECT acctid,' + ','.join(COUNTED) + f' FROM accounts WHERE acctid NOT IN ({ids})')
        self.long_ago = self.when(400 * 86400, 'Y-m-d')
        self.query(f"UPDATE accounts SET laston=?,gentime=0,gentimecount=0,gensize=0,referer=0 WHERE acctid NOT IN ({ids})", [self.long_ago + ' 00:00:00'])

        def back():
            for row in rows:
                self.query('UPDATE accounts SET ' + ','.join(f'{c}=?' for c in COUNTED) + ' WHERE acctid=?', [*(row[c] for c in COUNTED), row['acctid']])
        self.addCleanup(back)

    def parts(self, client, address, title=None):
        return home.parts(self.get(client, address, title))

    def names(self, markup):
        return [row['name'] for row in home.rows(markup)]

    def small_page(self, client, address, status, title, words, way, posted=None):
        """The small page: its status, its words, and its one wide way out."""
        self.allow(client.acctid, address)
        body = self.page(client.request(address, posted) if posted else client.request(address), status, title)
        self.assertIn('<div class="rz-small">', body)
        self.assertIn(words, text(body))
        button = re.search(r'<div class="rz-next"><a href="([^"]*)"[^>]*>([^<]*)</a></div>', body)
        self.assertEqual(way, (shell.normal(button[1]), html.unescape(button[2])))
        return body

    # Staff Home -----------------------------------------------------------------------------------------------------

    def test_staff_home_with_each_flag_alone_and_with_all(self):
        """Each part only for the flag that opens its page; the staff chat for everyone here; the line for staff with nothing here."""
        self.host_is(True)
        self.setting('update_check', '0')
        self.log('An entry')
        # A megauser edits accounts too, as common.php has it.
        sees = {'SU_MEGAUSER': ['Bans Ending This Week'], 'SU_EDIT_PETITIONS': ['Petitions'], 'SU_EDIT_USERS': ['Bans Ending This Week'], 'SU_EDIT_COMMENTS': ['Reported by Players', 'The Host <Wall>', 'Said Today']}
        client = self.player('RecordsFlags')
        flags = [name for name, value in self.flags.items() if value & (value - 1) == 0 and value & ~self.flags['SU_DOESNT_GIVE_GROTTO']]
        self.assertGreater(len(flags), 15)
        for flag in [*flags, None]:
            with self.subTest(flag or 'all'):
                bits = self.flags[flag] if flag else sum(self.flags[name] for name in flags if name != 'SU_IS_TRANSLATOR')
                self.put(client.acctid, superuser=bits)
                body = self.get(client, 'superuser.php', 'Staff Home')
                found = home.parts(body)
                config = flag in (None, 'SU_EDIT_CONFIG')
                every = ['Petitions', 'Reported by Players', 'The Host <Wall>', 'Bans Ending This Week', 'Said Today']
                rows = every if flag is None else sees.get(flag, [])
                self.assertEqual(rows + ['Staff Chat'], self.names(found['Waiting for You'][1]))
                self.assertEqual(['', 'Waiting for You'] + (['The Server Needs These', 'Changed Lately'] if config else []) + (['Translation'] if flag == 'SU_IS_TRANSLATOR' else []), list(found))
                self.assertEqual(not rows and not config and flag != 'SU_IS_TRANSLATOR', 'Nothing here for your staff flags' in body)
                self.assertEqual(config or flag == 'SU_MEGAUSER', 'class="rz-update-notice"' in found[''][1])
                self.assertEqual(flag is None, 'href="user.php">' in home.content(body))
                # What a module's superuser hook prints stays.
                self.assertIn("The host's own line on Staff Home.", text(home.content(body)))

    def test_nothing_waiting_and_something_in_every_row(self):
        """A number that is 0 is quiet and has no button, but for what players reported (maintenance task 99) and a page a module offers; every count reads right for none, one and many."""
        self.host_is(True)
        client = self.staff('RecordsWaiting')
        rows = lambda: {row['name']: (row['number'], row['quiet'], row['lines'][0], row['act'] and row['act'][1]) for row in home.rows(self.parts(client, 'superuser.php')['Waiting for You'][1])}
        chat = 'superuser.php?op=chat'
        self.assertEqual({'Petitions': (0, True, 'None waiting.', None), 'Reported by Players': (0, True, 'Nothing reported.', WHERE['reported']), 'The Host <Wall>': (0, True, 'Nothing reported.', WHERE['wall']), 'Bans Ending This Week': (0, True, 'None.', None),
                          'Said Today': (0, True, 'Nothing yet.', None), 'Staff Chat': (None, False, 'Nobody has said anything yet.', chat)}, rows())
        petition = lambda status, ago: self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (0,?,?,'x','','192.0.2.74','r74')", [self.when(ago), status])
        # In progress alone: nothing waits, and the line says what is on its way.
        petition(1, 100)
        self.assertEqual((0, True, 'None waiting. 1 being worked on.', None), rows()['Petitions'])
        petition(0, 3 * 3600 + 90)
        self.setting('fixture_host_open', 1)
        self.query("INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner,lasthit) VALUES ('192.0.2.74','',?,'x','x',NOW())", [self.when(-2 * 86400 - 1800)])
        self.query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('village',?,'One',?)", [client.acctid, self.when()])
        self.query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('superuser',?,'Before',?)", [client.acctid, self.when(26 * 3600 + 90)])
        found = rows()
        self.assertEqual((1, False, 'The oldest came 3 hours 1 minute ago. 1 being worked on.', WHERE['petitions']), found['Petitions'])
        self.assertEqual((1, False, 'Reported by players.', WHERE['wall']), found['The Host <Wall>'])
        self.assertEqual((1, False, WHERE['bans']), found['Bans Ending This Week'][:2] + found['Bans Ending This Week'][3:])
        self.assertRegex(found['Bans Ending This Week'][2], r'\AThe first ends in [23] days(?: [0-9]+ hours?)?\.\Z')
        self.assertEqual((1, False, 'In 1 place.', WHERE['said']), found['Said Today'])
        self.assertEqual((None, False, 'The last line was said 1 day 2 hours ago.', chat), found['Staff Chat'])
        # A locked account's line is not on the chat's page, so it is not its last one.
        locked = self.account('RecordsLocked')
        self.put(locked, locked=1)
        self.query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('superuser',?,'Unseen',?)", [locked, self.when()])
        self.assertEqual('The last line was said 1 day 2 hours ago.', rows()['Staff Chat'][2])
        for _ in range(3):
            petition(0, 60)
        self.query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('inn',?,'Two',?),('inn',?,'Three',?)", [client.acctid, self.when(), client.acctid, self.when()])
        found = rows()
        self.assertEqual((4, 4, 'In 3 places.'), (found['Petitions'][0], found['Said Today'][0], found['Said Today'][2]))

    def checklist(self, body):
        """Settings' checklist: [(passing, its link)] in order."""
        inside = body[body.index('<summary><b>Setup Checklist</b>'):body.index('id="rz-update-title"')]
        return [(word == 'Passing', html.unescape(href)) for word, href in re.findall(r'''<span class='rz-state[^']*'>([^<]*)</span>.*?<a class="button" href="([^"]*)"''', inside, re.S)]

    def test_each_need_wrong_and_right_on_both_pages_at_once(self):
        """What the checklist in Settings finds wrong is what Staff Home lists, in its order, each Fix where its link leads; the rest works."""
        client = self.staff('RecordsNeeds')
        stamp = json.dumps({'time': self.when(1800), 'path': 'cli', 'result': 'complete'})
        checked = lambda latest, result='ok', reason=None: json.dumps({'time': '2026-12-03 06:00:00', 'result': result, 'stage': None if result == 'ok' else 'connect', 'reason': reason, 'latest': latest,
                                                                         'url': 'https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/releases/tag/v' + (latest or '')})
        right = {'serverurl': 'https://game.example.org/', 'gameadminemail': 'game@example.org', 'maintenance_last_run': stamp, 'csp_mode': 'enforce', 'sourceurl': 'https://example.org/source',
                 'account_mail': '0', 'update_check': '1', 'update_check_last': checked('1.0.0'), 'allowcreation': '1'}
        version = self.php_eval("define('RESURRECTION_ENTRY', true); require " + json.dumps(str(ROOT)) + " . '/src/Version.php'; echo \\Resurrection\\Version::CURRENT;")
        needs = [
            ({'serverurl': ''}, "The game address isn't set", 'Links in mail are built from it.', SETTING.format('server', 'serverurl')),
            ({'serverurl': 'nowhere'}, "The game address isn't valid", 'Links in mail are built from it.', SETTING.format('server', 'serverurl')),
            ({'serverurl': 'http://game.example.org/'}, "The game address isn't https", 'Links in mail are built from it.', SETTING.format('server', 'serverurl')),
            ({'gameadminemail': ''}, "The sender address isn't set", 'Mail from the game comes from nowhere.', SETTING.format('server', 'gameadminemail')),
            ({'gameadminemail': 'postmaster@localhost.com'}, "The sender address isn't yours", 'Mail from the default one is refused or lost.', SETTING.format('server', 'gameadminemail')),
            ({'gameadminemail': 'nobody'}, "The sender address isn't valid", 'Mail from it is refused or lost.', SETTING.format('server', 'gameadminemail')),
            ({'maintenance_last_run': None}, 'Daily maintenance has never run', 'Run cron.php on a schedule, or turn on web maintenance.', 'configuration.php?op=webcron'),
            ({'maintenance_last_run': json.dumps({'time': self.when(1890), 'path': 'web', 'result': 'failed'})}, 'Daily maintenance failed', 'The last run was 31 minutes ago. The PHP error log says why.',
             'configuration.php?op=webcron'),
            ({'csp_mode': 'report-only'}, 'The Content Security Policy only reports', "Browsers run files that aren't the game's, and only say so.", SETTING.format('security', 'csp_mode')),
            ({'csp_mode': 'off'}, 'The Content Security Policy is off', "Browsers run files that aren't the game's.", SETTING.format('security', 'csp_mode')),
            ({'sourceurl': 'ftp://example.org/'}, "The source code address isn't set", "View PHP Source opens the project's own source.", SETTING.format('server', 'sourceurl')),
            ({'account_mail': '1'}, 'Account mail is on, but sends nothing', 'What stops it: no test mail has been confirmed.', 'configuration.php?op=accountmail'),
            ({'update_check': '0'}, 'The update check is off', 'A fix can go unnoticed.', SETTING.format('server', 'update_check')),
            ({'update_check_last': checked('1.0.0', 'failed', 'The release server could not be reached')}, 'The last update check failed', 'It said: The release server could not be reached.', SETTING.format('server', 'update_check')),
            ({'update_check_last': checked('9.9.9')}, 'A newer release is out', f'Resurrection 9.9.9. This server runs {version}.', '#rz-update-title'),
        ]
        for wrong, name, why, href in [({}, None, None, None), *needs]:
            with self.subTest(name or 'nothing wrong'):
                for key, value in {**right, **wrong}.items():
                    self.setting(key, value)
                checks = self.checklist(self.get(client, 'configuration.php', 'Settings'))
                self.assertEqual(7, len(checks))
                board = self.parts(client, 'superuser.php')['The Server Needs These'][1]
                rows = home.rows(board)
                whole = lambda link: 'configuration.php' + link if link.startswith('#') else link
                self.assertEqual([whole(link) for passing, link in checks if not passing], [row['act'][1] for row in rows])
                self.assertEqual([(name, [why], ('Fix', whole(href), 'Fix: ' + name))] if name else [], [(row['name'], row['lines'], row['act']) for row in rows])
                lines = home.notes(board)
                self.assertEqual(name is None, lines[0] == 'Nothing right now.', lines)
                if name is None:
                    self.assertEqual('Working: sign-ups are open, the game address is https, mail comes from your own address, daily maintenance ran 30 minutes ago, '
                                     "browsers run only the game's own files, the source code address is set, the update check is on.", lines[1])
                    self.assertRegex(lines[2], r'\AOff by choice: Account Mail, Web Maintenance\. [0-9,]+ accounts?\.\Z')
        # What is off by choice is no need: sign-ups; and what is on is said to work.
        for key, value in {**right, 'allowcreation': '0', 'webcron_enabled': '1', 'webcron_secret_hash': 'a' * 64}.items():
            self.setting(key, value)
        lines = home.notes(self.parts(client, 'superuser.php')['The Server Needs These'][1])
        self.assertEqual('Nothing right now.', lines[0])
        self.assertIn('web maintenance is on', lines[1])
        self.assertNotIn('sign-ups', lines[1])
        self.assertTrue(lines[2].startswith('Off by choice: Account Mail, sign-ups. '), lines)

    def test_maintenance_is_late_a_game_day_and_an_hour_after_the_last_attempt(self):
        """On both pages at once, with one, four and six game days a day, two minutes on either side (the second itself is
        StaffHomeNeedsTest's)."""
        client = self.staff('RecordsLate', 'SU_EDIT_CONFIG')
        for days, day in ((1, '1 day'), (4, '6 hours'), (6, '4 hours')):
            for late in (False, True):
                with self.subTest(days=days, late=late):
                    self.setting('daysperday', days)
                    ran = self.when(86400 // days + 3600 + (120 if late else -120))
                    self.setting('maintenance_last_run', json.dumps({'time': ran, 'path': 'cli', 'result': 'complete'}))
                    settings = self.get(client, 'configuration.php', 'Settings')
                    self.assertIn(f'The last run was at {ran} UTC, more than a game day ({day}) and an hour ago: check its schedule.' if late else f'The last run, at {ran} UTC, was complete.', html.unescape(settings))
                    board = self.parts(client, 'superuser.php')['The Server Needs These'][1]
                    row = [row for row in home.rows(board) if row['name'] == 'Daily maintenance is late']
                    self.assertEqual(int(late), len(row))
                    if late:
                        self.assertRegex(row[0]['lines'][0], r'\AThe last run was [0-9a-z ]+ ago, and a game day is ' + day + r'\. Check its schedule\.\Z')
                    else:
                        self.assertRegex(' '.join(home.notes(board)), 'daily maintenance ran [0-9a-z ]+ ago')

    def test_staff_home_with_no_log_and_the_links_a_module_adds(self):
        """No entry: one line. This page's panel is gone where a page has no link left in it, and stands where a module adds one."""
        client = self.staff('RecordsModule')
        body = self.get(client, 'superuser.php')
        self.assertEqual(['The game log is empty.'], home.notes(home.parts(body)['Changed Lately'][1]))
        self.site('https://one.example/')
        for address, title in PAGES.items():
            with self.subTest(address):
                body = self.get(client, address, title)
                self.assertNotIn('rz-pagenav', body)
                self.assertEqual(1, body.count('<link rel="stylesheet" href="assets/ui/staff.css?v='))
        self.host_is(True)
        for address in ('superuser.php', 'stats.php'):
            links = shell.page_links(self.get(client, address))
            self.assertEqual([('A Page of the Host', f'runmodule.php?module={HOST}&op=own')], [(link['label'], link['address']) for link in links])
        self.assertIn(('World', 'Module editors', 'The Host Desk'), [entry[:3] for entry in shell.staff_nav(body)] + [entry[:3] for entry in shell.staff_nav(self.get(client, 'superuser.php'))])

    def test_opening_the_pages_writes_nothing(self):
        """Settings, the log, the talk, the petitions, the bans and the addresses are as they were."""
        self.host_is(True)
        client = self.staff('RecordsReads')
        self.log('An entry')
        self.site('https://one.example/')
        self.query("DELETE FROM settings WHERE setting IN ('webcron_enabled','update_check','csp_mode','sourceurl')")
        for address, title in PAGES.items():
            self.get(client, address, title)
        look = lambda: {table: self.query(f'SELECT * FROM {table}') for table in (*ASIDE, 'settings', 'module_settings', 'mail', 'news')}
        before = look()
        for address, title in PAGES.items():
            self.get(client, address, title)
        self.assertEqual(before, look())

    # The game log ---------------------------------------------------------------------------------------------------

    def listed(self, body):
        return [line['words'] for line in home.log_lines(home.content(body))]

    def test_the_logs_filters_alone_and_together(self):
        client = self.staff('RecordsLog', 'SU_EDIT_CONFIG')
        rows = [('apple', 'fruit', '2026-03-01 10:00:00'), ('apple pie', 'baking', '2026-03-02 10:00:00'), ('100%_sure', 'fruit', '2026-03-03 23:59:59'), ("it's", 'a "q" & <b>', '2026-03-04 00:00:00')]
        for row in rows:
            self.log(*row)
        for query, expected in [('', [3, 2, 1, 0]), ('?cat=fruit', [2, 0]), ('?q=apple', [1, 0]), ('?q=%25_', [2]), ('?from=2026-03-02', [3, 2, 1]), ('?to=2026-03-02', [1, 0]),
                                ('?from=2026-03-03&to=2026-03-03', [2]), ('?from=2026-03-03&to=2026-03-01', [2, 1, 0]), ('?cat=fruit&q=apple', [0]), ('?cat=fruit&q=apple&from=2026-03-02', []),
                                ('?cat=' + quote('a "q" & <b>'), [3]), ('?q=&cat=&from=&to=', [3, 2, 1, 0]), ('?cat=none', [])]:
            with self.subTest(query):
                body = self.page(client.request('gamelog.php' + query), 200, 'Game Log')
                self.assertEqual([rows[n][0] for n in expected], self.listed(body))
                n = len(expected)
                self.assertEqual(['No entry matches.' if n == 0 else f'{n} entr{"y matches" if n == 1 else "ies match"}; showing 1 to {n} (page 1 of 1).'], home.notes(home.content(body)))
                given = dict(urllib.parse.parse_qsl(query[1:]))
                # The box, the choice and the dates hold what was asked; the dates' line stands open while one is set.
                self.assertEqual([given.get('cat', '')], [value for value, _, chosen in home.options(body, 'cat') if chosen])
                self.assertEqual(html.escape(given.get('q', '')), re.search(r'<input type="search" name="q" id="rz-find-q" maxlength="100" value="([^"]*)">', body)[1])
                self.assertEqual(bool(given.get('from') or given.get('to')), '<details class="rz-fold rz-sfind-more" open>' in body)
                self.assertEqual(bool(given), '<a class="button" href="gamelog.php">Clear</a>' in body)
        self.assertEqual([('', 'Everything (4)', True), ('a "q" & <b>', 'a "q" & <b> (1)', False), ('baking', 'baking (1)', False), ('fruit', 'fruit (2)', False)],
                         home.options(client.request('gamelog.php')[2], 'cat'))
        self.assertEqual(('fruit', 'fruit (0)', True), home.options(client.request('gamelog.php?cat=fruit&q=pie')[2], 'cat')[-1])
        for bad in ('?cat[]=x', '?cat=%FF', '?q=' + 'x' * 101, '?from=2026-02-30', '?to=today', '?start=-1', '?start=x', '?start=1234567890'):
            status, _, body = client.request('gamelog.php' + bad)
            self.assertEqual((400, 'Invalid request.'), (status, body), bad)

    def test_the_logs_pages(self):
        client = self.staff('RecordsLogPages', 'SU_EDIT_CONFIG')
        self.query('INSERT INTO gamelog (message,category,filed,date,who) VALUES ' + ','.join(['(?,?,0,?,0)'] * 120), [value for n in range(120) for value in (f'Entry {n}', 'pages', self.when(86400 * 2 - n))])
        pager = lambda body: [(html.unescape(words), shell.normal(href) if href else None) for href, words in
                              re.findall(r"<(?:a class='rz-tap button(?: rz-pager-current)?' href=\"([^\"]*)\"|span class='button rz-pager-off')[^>]*>([^<]*)<", body)]
        address = 'gamelog.php?cat=pages'
        for start, first, count, line, ends in [(0, 119, 50, 'showing 1 to 50 (page 1 of 3).', (None, address + '&start=50')), (100, 19, 20, 'showing 101 to 120 (page 3 of 3).', (address + '&start=50', None)),
                                                (150, None, 0, 'this page is past the last of them.', (address + '&start=100', None)), (999999999, None, 0, 'this page is past the last of them.', (address + '&start=100', None))]:
            with self.subTest(start=start):
                body = self.page(client.request(f'{address}&start={start}'), 200, 'Game Log')
                self.assertEqual([f'Entry {n}' for n in range(first, first - count, -1)] if count else [], self.listed(body))
                self.assertEqual(['120 entries match; ' + line], home.notes(home.content(body)))
                links = pager(body)
                self.assertEqual([('Newer', ends[0]), ('Older', ends[1])], [links[0], links[-1]])
                self.assertEqual([('1', address), ('2', address + '&start=50'), ('3', address + '&start=100')], [link for link in links[1:-1]])

    def test_an_entrys_words_who_made_it_and_when(self):
        client = self.staff('RecordsWords', 'SU_EDIT_CONFIG')
        self.put(client.acctid, name='`4Farmboy`0 <i>Keeper</i>')
        long = 'x' * 400
        now = time.time()
        # Two entries of a day apart fall on Today and Yesterday by the server's day; the rest on days of their own.
        self.log('<b>Bold</b> &amp; "quoted" `4red`0 `bstrong`b 100%', who=client.acctid)
        self.log("One line\r\nand `4another`n and a third\n", category='', date=self.when(86400))
        self.log(long, who=2147480000, date='2025-12-24 21:40:05')
        lines = home.log_lines(home.content(self.page(client.request('gamelog.php'), 200)))
        self.assertEqual([('Today', '<b>Bold</b> &amp; "quoted" red strong 100%', 'Farmboy <i>Keeper</i> · tests'), ('Yesterday', 'One line\nand another\n and a third', 'The game'),
                          ('Wednesday, December 24, 2025', long, 'Account 2147480000 (deleted) · tests')], [(line['day'], line['words'], line['who']) for line in lines])
        self.assertEqual(('9:40 pm', '2025-12-24T21:40:05'), (lines[2]['time'], lines[2]['exact']))
        self.assertRegex(lines[2]['ago'], r'\A2025-12-24 21:40:05, [0-9,]+ days?(?: [0-9]+ hours?)? ago\Z')
        body = client.request('gamelog.php')[2]
        for raw in ('<b>Bold', '<i>Keeper', 'colDkRed'):
            self.assertNotIn(raw, home.content(body))
        # A day of this year has no year: one that is neither today nor a day beside it, whatever today is, since those are "Today"
        # and "Yesterday".
        near = {time.strftime('%m-%d', time.gmtime(now + 86400 * days)) for days in (-1, 0, 1)}
        month_day = next(day for day in ('03-15', '09-15') if day not in near)
        day = time.strftime('%Y', time.gmtime(now)) + '-' + month_day
        self.log('Then', date=day + ' 00:00:00')
        self.assertIn(time.strftime('%A, %B 15', time.strptime(day, '%Y-%m-%d')), [line['day'] for line in home.log_lines(home.content(client.request('gamelog.php')[2]))])

    # Numbers --------------------------------------------------------------------------------------------------------

    def bars(self, markup):
        """[(name, number, percent, what a screen reader hears, the last number or None)]"""
        return [(name, int(number.replace(',', '')), int(percent), said, last or None) for name, percent, number, said, last in
                re.findall(r'<li><span>([^<]*)</span><div class="rz-need" aria-hidden="true"><div class="rz-need-fill rz-fill-([0-9]+)"></div></div><b aria-hidden="true">([0-9,]+)</b>'
                           r'<span class="rz-sr">([^<]*)</span>(?:<small>([^<]*)</small>)?</li>', markup)]

    def test_numbers_of_a_new_game_and_after(self):
        client = self.staff('RecordsNumbers', 'SU_EDIT_CONFIG')
        self.alone(client)
        accounts = int(self.query('SELECT COUNT(*) AS n FROM accounts')[0]['n'])
        self.put(client.acctid, gentime=0, gentimecount=0, gensize=0)
        tiles = lambda body: re.findall(r'<div><dt>([^<]*)</dt><dd>([^<]*)</dd></div>', body)
        body = self.get(client, 'stats.php', 'Numbers')
        self.assertEqual([('Accounts', f'{accounts:,}'), ('Pages shown', '0'), ('To make a page', 'None yet'), ('Size of a page', 'None yet')], tiles(body))
        self.assertEqual('No page has been shown yet.', home.notes(home.content(body))[0])
        self.assertEqual(['Nobody has brought anyone yet.'], home.notes(home.parts(body)['Who Brings Players'][1]))
        self.put(client.acctid, gentime=30, gentimecount=1200, gensize=1200 * 2048)
        body = self.get(client, 'stats.php', 'Numbers')
        self.assertEqual([('Pages shown', '1,200'), ('To make a page', '25 ms'), ('Size of a page', '2.00 KB')], tiles(body)[1:])
        self.assertEqual('In all, 30 seconds to make them, and 2.34 MB.', home.notes(home.content(body))[0])
        for address in ('stats.php?op=stats', 'stats.php?op=referers', 'stats.php?op=x', 'stats.php?op[]=x'):
            self.assertEqual(list(home.parts(body)), list(self.parts(client, address, 'Numbers')), address)

    def test_the_last_week_by_day_and_every_day(self):
        """One account and many, a day nobody came, each account once; every day is the whole list with the running total."""
        client = self.staff('RecordsDays', 'SU_EDIT_CONFIG')
        others = [self.account(f'RecordsDay{n}') for n in range(7)]
        self.alone(client)
        for acctid, days in zip(others, (1, 1, 1, 3, 6, 7, 30)):
            self.put(acctid, laston=self.when(86400 * days))
        body = self.get(client, 'stats.php', 'Numbers')
        part = home.parts(body)['Last Here, by Day']
        self.assertEqual(('Every Day', 'stats.php?op=graph'), part[0])
        days = ['Today'] + [time.strftime('%A', time.gmtime(time.time() - 86400 * n)) for n in range(1, 7)]
        said = lambda n: '1 account' if n == 1 else f'{n} accounts'
        self.assertEqual([(day, n, percent, said(n), None) for day, n, percent in zip(days, (1, 3, 0, 1, 0, 0, 1), (33, 100, 0, 33, 0, 0, 33))], self.bars(part[1]))
        self.assertEqual(['Each account counts once, on the day it was last here.'], home.notes(part[1]))
        body = self.get(client, 'stats.php?op=graph', 'Numbers')
        self.assertEqual([('stats.php', 'Numbers')], shell.WAYOUT.findall(body))
        bars = self.bars(home.content(body))
        dates = [time.strftime('%Y-%m-%d', time.gmtime(time.time() - 86400 * n)) for n in range(31)]
        self.assertEqual(dates, [bar[0] for bar in bars[:31]])
        here = {0: 1, 1: 3, 3: 1, 6: 1, 7: 1, 30: 1}
        total = 0
        for n, bar in enumerate(bars[:31]):
            total += here.get(n, 0)
            self.assertEqual((here.get(n, 0), said(here.get(n, 0)), str(total)), (bar[1], bar[3], bar[4]), bar)
        # The last day is the others', all put on one, and the running total ends at every account.
        accounts = int(self.query('SELECT COUNT(*) AS n FROM accounts')[0]['n'])
        self.assertEqual((self.long_ago, accounts - total, f'{accounts:,}'), (bars[-1][0], bars[-1][1], bars[-1][4]))

    def test_every_day_of_three_years_and_what_is_older_in_one_line(self):
        """Maintenance task 89: until then every day from the oldest date on was a line, 20,000 and more of them for one wrong one, and an account without a date had a line without a name."""
        client = self.staff('RecordsYears', 'SU_EDIT_CONFIG')
        self.alone(client)
        others = [int(row['acctid']) for row in self.query('SELECT acctid FROM accounts WHERE acctid<>?', [client.acctid])]
        made = [self.account(f'RecordsYear{n}') for n in range(5)]
        ids = ','.join(str(acctid) for acctid in [*others, *made])
        at = lambda date: date + ' 12:00:00'
        today = time.gmtime()
        # PHP's "-3 years", the first day that has a line.
        oldest = self.php_eval('echo date("Y-m-d", strtotime("-3 years"));')
        before = self.php_eval('echo date("Y-m-d", strtotime("' + oldest + ' -1 day"));')
        whole = (time.mktime(today[:3] + (12, 0, 0, 0, 0, -1)) - time.mktime(time.strptime(oldest + ' 12', '%Y-%m-%d %H'))) / 86400
        number = lambda n: f'{n:,} account' + ('' if n == 1 else 's')
        def seen(everybody, *dates):
            self.query(f'UPDATE accounts SET laston=? WHERE acctid IN ({ids})', [everybody])
            for acctid, date in zip(made, dates):
                self.put(acctid, laston=date)
            body = home.content(self.get(client, 'stats.php?op=graph', 'Numbers'))
            bars, notes = self.bars(body), home.notes(body)
            self.assertEqual(time.strftime('%Y-%m-%d', today), next(bar[0] for bar in bars if bar[0] <= time.strftime('%Y-%m-%d', today)))
            return bars, notes[1:], body
        # Nobody without a date and nothing older: the days end with the first one somebody was last here on, as they did.
        bars, notes, _ = seen(at(oldest))
        self.assertEqual((round(whole) + 1, [], (oldest, len(others) + 5, f'{len(others) + 6:,}')), (len(bars), notes, (bars[-1][0], bars[-1][1], bars[-1][4])))
        self.assertEqual(len(bars), len({bar[0] for bar in bars}))
        # The day before that, and one of 1970: one line for both, under every day of the three years, and the running total goes on.
        bars, notes, body = seen(at(time.strftime('%Y-%m-%d', today)), at(before), '1970-01-01 00:00:01')
        self.assertEqual((round(whole) + 2, []), (len(bars), notes))
        self.assertEqual([(oldest, 0, '0 accounts', f'{len(others) + 4:,}'), ('Before that', 2, '2 accounts', f'{len(others) + 6:,}')], [(bar[0], bar[1], bar[3], bar[4]) for bar in bars[-2:]])
        self.assertLess(len(body), 400000)
        # Accounts without a date are on no day, and are counted.
        for missing, said in ((1, "1 account has no last-here date, so it isn't on any day."), (3, "3 accounts have no last-here date, so they aren't on any day.")):
            bars, notes, _ = seen(at(time.strftime('%Y-%m-%d', today)), *[None] * missing)
            self.assertEqual(([(time.strftime('%Y-%m-%d', today), len(others) + 6 - missing, f'{len(others) + 6 - missing:,}')], [said]), ([(bar[0], bar[1], bar[4]) for bar in bars], notes))
        # A date still to come is one line too, over today's.
        bars, notes, _ = seen(at(time.strftime('%Y-%m-%d', today)), '2999-01-01 00:00:00')
        self.assertEqual(([('2999-01-01', 1), (time.strftime('%Y-%m-%d', today), len(others) + 5)], []), ([(bar[0], bar[1]) for bar in bars], notes))

    def test_who_brings_players(self):
        client = self.staff('RecordsBrings', 'SU_EDIT_CONFIG')
        one, three, *brought = [self.account(login) for login in ('RecordsOne', 'RecordsThree', 'RecordsA', 'RecordsB', 'RecordsC', 'RecordsD')]
        self.alone(client)
        self.put(one, name='`4One`0 <i>x</i>')
        self.put(three, name='Three')
        for acctid, name, referer, earned in zip(brought, ('A', '`2B`0', '<b>C</b>', 'D'), (one, three, three, three), (0, 1, 0, 1)):
            self.put(acctid, name=name, referer=referer, refererawarded=earned)
        rows = home.rows(self.parts(client, 'stats.php')['Who Brings Players'][1])
        self.assertEqual([('Three', 3, '3 players', ['Earned the reward: B, D', 'Not yet: <b>C</b>']), ('One <i>x</i>', 1, '1 player', ['Not yet: A'])],
                         [(row['name'], row['number'], row['said'], row['lines']) for row in rows])

    # Referring Sites ------------------------------------------------------------------------------------------------

    def test_the_sites_in_each_order_none_one_and_more_than_the_page_holds(self):
        client = self.staff('RecordsSites', 'SU_EDIT_CONFIG')
        body = self.get(client, 'referers.php', 'Referring Sites')
        self.assertEqual(['No site has sent a player here yet.'], home.notes(home.content(body)))
        self.assertEqual(['Sort the Addresses Again'], self.names(home.content(body)))
        self.site('https://b.example/1', 5, 3 * 3600)
        one = home.rows(home.content(self.get(client, 'referers.php')))
        self.assertEqual(('b.example', ['1 address. The last visit was 3 hours ago.'], 5, '5 visits'), (one[0]['name'], one[0]['lines'], one[0]['number'], one[0]['said']))
        self.site('https://b.example/2', 1, 5 * 3600)
        self.site('https://a.example/', 20, 2 * 86400)
        self.site('https://c.example/', 1, 600)
        for sort, expected in [(None, 'abc'), ('count DESC', 'abc'), ('count', 'cba'), ('last DESC', 'cba'), ('last', 'abc'), ('uri', 'abc'), ('uri DESC', 'cba')]:
            with self.subTest(sort=sort):
                address = 'referers.php' + ('?' + urllib.parse.urlencode({'sort': sort}) if sort else '')
                body = self.get(client, address, 'Referring Sites')
                rows = home.rows(home.parts(body)[''][1])
                self.assertEqual([name + '.example' for name in expected], [row['name'] for row in rows])
                self.assertEqual([sort or 'count DESC'], [value for value, _, chosen in home.options(body, 'sort') if chosen])
                # See keeps the order, on the site's page and on the way back.
                more = '' if sort in (None, 'count DESC') else '&' + urllib.parse.urlencode({'sort': sort})
                self.assertEqual({f'referers.php?site={row["name"]}{more}' for row in rows}, {row['act'][1] for row in rows})
                site = self.get(client, 'referers.php?site=b.example' + more, 'Referring Sites')
                self.assertEqual([('referers.php' + more.replace('&', '?'), 'Referring Sites')], [(shell.normal(href), label) for href, label in shell.WAYOUT.findall(site)])
                first = {'count': '2', 'last': '2', 'uri DESC': '2'}.get(sort, '1')
                self.assertEqual([f'https://b.example/{n}' for n in (first, '1' if first == '2' else '2')], self.names(home.content(site)))
        self.assertEqual(('b.example', ['2 addresses. The last visit was 3 hours ago.'], 6), [(row['name'], row['lines'], row['number']) for row in rows][1])
        self.query('INSERT INTO referers (uri,count,last,site,dest,ip) VALUES ' + ','.join(['(?,1,?,?,?,?)'] * 98), [value for n in range(98) for value in (f'https://s{n}.example/', self.when(60), f's{n}.example', 'x', 'x')])
        body = self.get(client, 'referers.php')
        self.assertEqual(100, len(home.rows(home.parts(body)[''][1])))
        self.assertEqual(['The first 100 sites in this order. An address nobody has come from in a week is counted, not listed.'], home.notes(home.parts(body)[''][1]))

    def test_one_sites_addresses(self):
        """Up to 25 in the order, those not seen for a week counted and not listed, only http and https ones links, everything text."""
        client = self.staff('RecordsSite', 'SU_EDIT_CONFIG')
        for n in range(26):
            self.site(f'https://many.example/{n:02d}', 26 - n, 60 if n != 3 else 8 * 86400)
        body = self.get(client, 'referers.php?site=many.example', 'Referring Sites')
        self.assertEqual([f'https://many.example/{n:02d}' for n in range(25) if n != 3], self.names(home.content(body)))
        self.assertEqual(['The first 25 of its 26 addresses. Most visits first.', '1 address not seen for a week, with 23 visits, is not listed.'], home.notes(home.content(body)))
        self.query('UPDATE referers SET last=? WHERE uri=?', [self.when(9 * 86400), 'https://many.example/24'])
        self.assertEqual('2 addresses not seen for a week, with 25 visits, are not listed.', home.notes(home.content(self.get(client, 'referers.php?site=many.example')))[1])
        # An address that is no web address is no link; a long one is cut on the page and whole in its link; no address, page or network.
        long = 'https://odd.example/' + 'w' * 2000
        self.site('javascript:alert(1)//x', 3, site='odd.example')
        self.site(long, 2, site='odd.example', dest="<b>'q'</b>")
        self.site('', 1, site='odd.example', dest='', ip='')
        body = self.get(client, 'referers.php?site=odd.example')
        rows = home.rows(home.content(body))
        self.assertEqual([('javascript:alert(1)//x', None), (long[:100] + '...', long), ('No address', None)], [(row['name'], row['href']) for row in rows])
        self.assertEqual(["Led to <b>'q'</b>", 'Led to no page that is known'], [row['lines'][0] for row in rows[1:]])
        self.assertRegex(rows[0]['lines'][1], r'\AThe last visit was 1 minute(?: [0-9]+ seconds?)? ago, from 192\.0\.2\.74\.\Z')
        self.assertRegex(rows[2]['lines'][1], r'\AThe last visit was 1 minute(?: [0-9]+ seconds?)? ago\.\Z')
        self.assertIn('" target="_blank" rel="noopener noreferrer">https://odd.example/', body)
        self.assertNotIn("<b>'q'", body)
        # A site's name with quotes and markup, and a site with none.
        name = """'"><script>alert(1)</script>&amp;"""
        self.site('https://x.example/', site=name)
        self.site('about:blank', site='')
        rows = {row['name']: row['act'][1] for row in home.rows(home.parts(self.get(client, 'referers.php'))[''][1])}
        self.assertEqual('referers.php?site=' + quote(name, safe=''), rows[name])
        body = self.get(client, rows[name], 'Referring Sites')
        self.assertEqual([name], list(home.parts(body))[1:])
        self.assertNotIn('<script>alert', body)
        self.assertEqual('referers.php?site=', rows['No site'])
        self.assertEqual(['about:blank'], self.names(home.content(self.get(client, 'referers.php?site='))))
        # The stored site is what the page names, however the address wrote it; one not stored, or no text, gets the small page.
        for bad in ('site=nowhere.example', 'site=' + 'x' * 200, "site=" + quote("many.example' OR '1'='1"), 'site=many%25', 'site[]=many.example', 'site=%FF'):
            with self.subTest(bad):
                self.small_page(client, 'referers.php?' + bad, 404, 'Referring Sites', 'No address of that site is stored. It may have been removed since.', ('referers.php', 'Referring Sites'))
        self.small_page(client, 'referers.php?site=nowhere.example&sort=last', 404, 'Referring Sites', 'No address of that site', ('referers.php?sort=last', 'Referring Sites'))
        self.allow(client.acctid, 'referers.php?site=many.example&sort=site')
        self.assertEqual((400, 'Invalid sort.'), client.request('referers.php?site=many.example&sort=site')[::2])

    def test_sorting_the_addresses_again_asks_first_and_goes_once(self):
        client = self.staff('RecordsSort', 'SU_EDIT_CONFIG')
        address = 'referers.php?op=rebuild'
        self.site('https://one.example/a', 7, site='stale')
        stored = lambda: self.query('SELECT * FROM referers ORDER BY refererid')
        question = self.get(client, address, 'Referring Sites')
        self.assertIn("<h2 id='rz-staff-question-title'>Sort the Address Again?</h2><p class='rz-ask-name'><strong>1 stored address</strong></p>", question)
        self.site('http://two.example/b', site='stale', ago=8 * 86400)
        question = self.get(client, address, 'Referring Sites')
        self.assertIn("<h2 id='rz-staff-question-title'>Sort the Addresses Again?</h2><p class='rz-ask-name'><strong>2 stored addresses</strong></p>", question)
        self.assertEqual([('referers.php', 'Referring Sites')], shell.WAYOUT.findall(question))
        self.assertIn('<a class=\'button\' href="referers.php">Cancel</a>', question)
        before = stored()
        form = re.search(r'<form action="referers\.php\?op=rebuild" method=\'POST\'[^>]*>(.*?)</form>', question, re.S)[1]
        fields = dict(re.findall(r"<input type=['\"]hidden['\"] name=['\"]([^'\"]+)['\"] value=['\"]([^'\"]*)['\"]", form))
        self.assertEqual({'csrf_token', 'action_token', 'confirmed'}, set(fields))
        # Another answer than the question's, a field it has not, and no token: nothing changes, and the form is still good.
        self.small_page(client, address, 400, 'Referring Sites', 'That answer is not one the question offered. Nothing was changed.', ('referers.php', 'Referring Sites'), {**fields, 'confirmed': 'yes'})
        for given, status in (({**fields, 'x': '1'}, 400), ({'action_token': fields['action_token'], 'confirmed': '1'}, 403)):
            self.allow(client.acctid, address)
            self.assertEqual(status, client.request(address, given)[0])
        self.assertEqual(before, stored())
        self.allow(client.acctid, address)
        done = self.page(client.request(address, fields), 200, 'Referring Sites')
        self.assertIn("role='status'>The 2 stored addresses were sorted again.</p>", done)
        after = stored()
        self.assertEqual(['one.example', 'two.example'], [row['site'] for row in after])
        self.assertEqual([{**row, 'site': None} for row in before], [{**row, 'site': None} for row in after])
        # The same form again: a used one, and nothing is written.
        self.query("UPDATE referers SET site='stale'")
        self.allow(client.acctid, address)
        self.page(client.request(address, fields), 409, 'Not Now')
        self.assertEqual(before, stored())

    # Who gets in, and the frames ------------------------------------------------------------------------------------

    # What both of these have in common with the game (maintenance task 89) --------------------------------------------

    def test_the_two_pages_that_open_from_anywhere_wait_for_a_fight_and_an_event(self):
        """The Game Log and Texts to Translate have links that lead out: with a fight or an event open they answer with the page that was left, and nothing is changed."""
        flags = ('SU_EDIT_CONFIG', 'SU_IS_TRANSLATOR')
        client, player = self.staff('RecordsFights', *flags), self.player('RecordsFightsPlayer')
        self.log('An entry')
        fight = self.serialized({'enemies': [{'creaturename': 'Fixture Boar', 'creaturelevel': 1, 'creaturehealth': 10, 'creatureattack': 1, 'creaturedefense': 1, 'creatureweapon': 'Tusks'}], 'options': {'type': 'forest'}})
        addresses = ('gamelog.php', 'gamelog.php?cat=tests&q=entry', 'untranslated.php', 'untranslated.php?op=list&u=badnav')
        for open_ in ({'badguy': fight}, {'specialinc': 'module:findgem'}):
            self.put(client.acctid, badguy='', specialinc='')
            token = re.search(r'name="csrf_token" value="([^"]*)"', self.page(client.request('untranslated.php'), 200))[1]
            for who in (client, player):
                self.put(who.acctid, **{'badguy': '', 'specialinc': '', **open_})
            for address, posted in [*((address, None) for address in addresses), ('untranslated.php?op=tlinks', {'csrf_token': token})]:
                with self.subTest(open=list(open_), address=address):
                    before = {k: v for k, v in self.query('SELECT * FROM accounts WHERE acctid=?', [client.acctid])[0].items() if k not in ('gentime', 'gentimecount', 'gensize', 'laston')}
                    kept = self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid])
                    status, headers, body = client.request(address, posted)
                    self.assertEqual((303, 'badnav.php', ''), (status, headers['Location'], body))
                    self.assertEqual(before, {k: v for k, v in self.query('SELECT * FROM accounts WHERE acctid=?', [client.acctid])[0].items() if k in before})
                    self.assertEqual(kept, self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid]))
                    self.assertEqual(403, player.request(address, posted)[0], 'its flag is asked first')
        # Without one they open from anywhere, as they did.
        self.put(client.acctid, badguy='', specialinc='')
        for address in addresses[:3]:
            self.page(client.request(address), 200)

    def test_a_percent_sign_in_the_address_of_the_button_beside_a_title(self):
        self.host_is(True)
        address = f'runmodule.php?module={HOST}&op=act'
        given = address + '&q=' + quote('50% off, "%s" & É', safe='')
        for old in (False, True):
            with self.subTest(old=old), (self.changed_template(lambda s: s.replace('{wayout}', '').replace('{mainclass}', '')) if old else nullcontext()):
                client = self.staff('RecordsPercent' + str(int(old)))
                body = self.get(client, address, 'The Host')
                [(classes, href)] = re.findall(r'<a class="(button rz-button-primary[^"]*)" href="([^"]*)">Add One</a>', body)
                self.assertEqual(('button rz-button-primary' + ('' if old else ' rz-titleact'), given), (classes, shell.normal(href)))
                self.assertIn('Asked: 50% off, "%s" & É.', text(self.page(client.request(html.unescape(href)), 200, 'The Host')))

    def test_who_is_refused(self):
        """Staff without the flag, a player and a visitor, at every address, the new one too."""
        self.site('https://one.example/')
        others = self.staff('RecordsOther', 'SU_EDIT_COMMENTS', 'SU_EDIT_USERS', 'SU_EDIT_PETITIONS')
        player = self.player('RecordsPlayer')
        visitor = type(player)(self.port)
        for address in [*PAGES, 'stats.php?op=referers', 'referers.php?sort=last', 'gamelog.php?cat=x']:
            with self.subTest(address):
                for client in (others, player):
                    self.allow(client.acctid, address)
                    status, _, body = client.request(address)
                    if client is others and address.startswith('superuser.php'):
                        self.assertEqual(200, status)
                    else:
                        self.assertEqual((403, 'This action is not authorized.'), (status, body))
                status, headers, _ = visitor.request(address)
                self.assertEqual((302, 'index.php?op=timeout'), (status, headers['Location']))

    def test_an_older_template_and_the_safe_frame(self):
        """A host's own copy of an older template gives whole pages: with no place for the way out it stands under This page; the
        stylesheet is there; and so is all of it in the safe frame."""
        self.site('https://one.example/')
        self.log('An entry')
        ways = {'superuser.php?op=chat': ('superuser.php', 'Staff Home'), 'stats.php?op=graph': ('stats.php', 'Numbers'), 'referers.php?site=one.example': ('referers.php', 'Referring Sites'),
                'referers.php?op=rebuild': ('referers.php', 'Referring Sites')}
        sheet = '<link rel="stylesheet" href="assets/ui/staff.css?v='
        with self.older_template('next|place|fight(?!erportrait)|day|choice|staff|pagenav|wayout|strip', 20):
            client = self.staff('RecordsOlder')
            for address, title in PAGES.items():
                with self.subTest(address):
                    body = self.get(client, address, title)
                    self.assertEqual(1, body.count(sheet))
                    self.assertEqual([ways[address]] if address in ways else [], [(shell.normal(href), label) for href, label in shell.WAYOUT.findall(body)])
        # Older still: a header without the place itself.
        template = (ROOT / 'templates/resurrection.htm').read_text()
        self.assertIn('{wayout}', template)
        for label, change in (('no place for it', lambda s: s.replace('{wayout}', '').replace('{mainclass}', '')), ('the safe frame', lambda s: s.replace('{copyright}', ''))):
            with self.subTest(label), self.changed_template(change):
                client = self.staff('RecordsOld' + ('Place' if label.startswith('no') else 'Safe'))
                for address, title in PAGES.items():
                    body = self.get(client, address, title)
                    self.assertEqual(1, body.count(sheet), address)
                    self.assertIn('id="rz-staffnav"', body)
                    self.assertEqual(label == 'the safe frame', 'rz-safe-frame' in body)
                    if address in ways and label == 'no place for it':
                        self.assertEqual([ways[address]], [(link['address'], link['label']) for link in shell.page_links(body)])
                    elif address in ways:
                        self.assertEqual([ways[address]], [(shell.normal(href), words) for href, words in shell.WAYOUT.findall(body)])
        log = self.error_log.read_text().splitlines()
        self.assertEqual([], [line for line in log if 'the safe frame is used' not in line])
        self.error_log.write_text('')

    @contextmanager
    def changed_template(self, change):
        """The game with its template changed, on a server and a tree of its own (older_template()'s way)."""
        with tempfile.TemporaryDirectory(prefix='resurrection-changed-template-') as work:
            tree = Path(work) / 'tree'
            tree.mkdir()
            for entry in self.tree.iterdir():
                if entry.name != 'templates':
                    (tree / entry.name).symlink_to(entry.readlink())
            (tree / 'templates').mkdir()
            (tree / 'templates' / 'resurrection.htm').write_text(change((ROOT / 'templates/resurrection.htm').read_text()))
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

    # The staff chat and a line of news ------------------------------------------------------------------------------

    def test_the_staff_chat_reads_in_its_order(self):
        """The talk, the cave's story whole for either sex, who reads it; with the talk closed by a module, the story alone."""
        client = self.staff('RecordsChat', 'SU_EDIT_MOUNTS')
        for sex, sight in ((0, 'scantily clad buxom women'), (1, 'muscular bare-chested men')):
            self.put(client.acctid, sex=sex)
            body = self.get(client, 'superuser.php?op=chat', 'Staff Chat')
            words = ' '.join(text(home.content(body)).split())
            story = (f'You duck into a secret cave that few know about. Inside you are greeted by the sight of numerous {sight} who wave palm fronds at you and offer to feed you grapes '
                     'as you lounge on Greco-Roman couches draped with silk.')
            self.assertEqual(sorted(words.index(part) for part in ('Engage in idle conversation with other gods:', story, 'Only staff read this.')),
                             [words.index(part) for part in ('Engage in idle conversation with other gods:', story, 'Only staff read this.')])
            self.assertNotIn('<span class=\'col', body[body.index("class='rz-scave'"):])
        self.host_is(True)
        self.setting('fixture_host_closed', 1)
        words = ' '.join(text(home.content(self.get(client, 'superuser.php?op=chat', 'Staff Chat'))).split())
        self.assertIn(story, words)
        self.assertNotIn('Engage in idle', words)
        self.assertNotIn('Only staff read this.', words)

    def test_the_question_before_a_line_of_news_goes_and_its_refusals(self):
        """The way out is the Daily News and the day it came from, on the question and on each refusal, at the status it had."""
        client = self.staff('RecordsNews', 'SU_EDIT_COMMENTS')
        self.query("INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES ('A line of the records',?,?,'','news')", [self.when(86400, 'Y-m-d'), client.acctid])
        day = self.get(client, 'news.php?offset=1', 'Daily News')
        action, part = re.search(r"<form method='POST' action='(superuser\.php\?op=newsdelete[^']*)'[^>]*>(.*?)</form>", day, re.S).groups()
        action = html.unescape(action)
        fields = dict(re.findall(r"<input type=['\"]hidden['\"] name=['\"]([^'\"]+)['\"] value=['\"]([^'\"]*)['\"]", part))
        way = ('news.php?offset=1', 'Daily News')
        self.small_page(client, re.sub(r'newsid=\d+', 'newsid=x', action), 400, 'Daily News', 'That is no line of news. Nothing was changed.', way, fields)
        self.small_page(client, re.sub(r'newsid=\d+', 'newsid=4294967295', action), 404, 'Daily News', 'This news line no longer exists.', way, fields)
        self.allow(client.acctid, action)
        question = self.page(client.request(action, fields), 200, 'Daily News')
        self.assertIn('Delete This News Line?', question)
        self.assertIn('A line of the records', text(question))
        self.assertEqual([way], [(shell.normal(href), label) for href, label in shell.WAYOUT.findall(question)])
        self.assertEqual(1, len(self.query("SELECT newsid FROM news WHERE newstext='A line of the records'")))


if __name__ == '__main__':
    unittest.main()
