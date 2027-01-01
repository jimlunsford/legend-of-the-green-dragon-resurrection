"""Accounts, one account, its record and its repair over HTTP (maintenance task 75; docs/history/maintenance/MAINT75-20261228.md).

- The list: its find is a POST with the order in it, each order sorts as the address with it does, a row is a link with "Edit" and
  "More", the portraits cost one query, and a deletion says who was deleted or why nothing was.
- One account: the form posts every field under the name and with the value it had at abe2ff4 (tests/fixtures/account-form-abe2ff4.json),
  in ten lines; a save says what it saved; a value that is refused comes back with everything that was typed, but never a password, and
  the snapshot the form was made from; a field that changed underneath is named.
- A module's preferences, the record, with the names the right way round, and the repair.
- Who is refused, and the pages in an older template and in the safe frame.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A module of this file's adds a title and two
fields to an account's page, keeps an account from being deleted and refuses a preference, when a setting says so.
"""
import html
import json
import re
import unittest
from pathlib import Path

import test_dragon_pages_http as dragon
import test_fight_page_http as fights
from test_account_mail_http import text
from test_account_recovery_http import PASSWORD
from test_anonymous_sessions_http import Browser, Forms

ROOT = Path(__file__).resolve().parents[2]
RECORD = ROOT / 'tests' / 'fixtures' / 'account-form-abe2ff4.json'
MODULE = 'resurrectionaccountsfixture'
CODE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'`@Fixture Notes','version'=>'1','author'=>'Tests','category'=>'Tests','prefs'=>['Notes,title','note'=>'A note|none yet','marks'=>'Marks,int|0']];}
function NAME_dohook($hook,$args){
	$does = explode(' ', (string)getsetting('fixture_account_does', ''));
	if ($hook==='modifyuserview' && in_array('adds', $does, true)) {
		file_put_contents((string)getsetting('fixture_account_file', ''), json_encode([array_keys($args), $args['userinfo'], $args['user']['name'], $args['user']['clanjoindate'], $args['user']['bufflist']]));
		$args['userinfo']['fixture_clan'] = 'Under the last title,viewonly';
		array_push($args['userinfo'], 'Fixture `@Papers,title');
		$args['userinfo']['fixture_seen'] = 'The truth,viewonly';
		$args['user']['fixture_clan'] = 'A line there';
		$args['user']['fixture_seen'] = 'Is out there';
	}
	if ($hook==='delete_character' && in_array('keeps', $does, true)) $args['dodel'] = false;
	if ($hook==='validateprefs' && in_array('refuses', $does, true)) $args['validation_error'] = 'The fixture says no.';
	return $args;
}
"""
ACCOUNTS, DONATIONS, MEGA, PETITIONS, COMMENTS = 64, 32, 1, 8, 16
LINES = ['Account', 'Character', 'Numbers', 'Gold and Gear', 'Today', 'While Dead', 'Clan', 'Staff Powers', 'Modules', 'Stored Records']
ORDERS = [('', 'Last On'), ('acctid', 'Number'), ('login', 'Login'), ('name', 'Name'), ('level', 'Level'), ('laston', 'Longest Away'), ('gentimecount', 'Pages Seen'),
          ('lastip', 'Network Address'), ('uniqueid', 'Browser'), ('emailaddress', 'Email')]
FIELDS = {'Account': 'acctid login newpassword emailaddress emailconfirmed locked banoverride referer refererawarded',
          'Character': 'name title ctitle sex race specialty age dragonkills dragonage bestdragonage pk bio',
          'Numbers': 'level experience hitpoints maxhitpoints attack defense spirits resurrections location',
          'Gold and Gear': 'gems gold goldinbank transferredtoday amountouttoday weapon weapondmg weaponvalue armor armordef armorvalue',
          'Today': 'turns playerfights charm seendragon seenmaster hashorse fedmount boughtroomtoday marriedto', 'While Dead': 'deathpower gravefights soulpoints',
          'Clan': 'clanid clanrank clanjoindate', 'Staff Powers': 'superuser', 'Modules': '',
          'Stored Records': 'regdate laston lasthit lastmotd lastip uniqueid gentime gentimecount allowednavs dragonpoints bufflist prefs donationconfig companions badguy'}
WHOLE = {'login': 'AcctWhole', 'name': '`2Yeoman `&Rowan`0', 'title': '`2Yeoman', 'ctitle': '', 'race': 'Human', 'specialty': 'MP', 'sex': 1, 'age': 7, 'dragonkills': 2, 'dragonage': 11, 'bestdragonage': 9,
         'pk': 1, 'bio': 'A <b>quiet</b> "one" & more', 'level': 8, 'experience': 1234, 'hitpoints': 55, 'maxhitpoints': 80, 'turns': 60, 'playerfights': 3, 'attack': 12, 'defense': 11, 'spirits': -6,
         'resurrections': 1, 'location': 'Degolburg', 'deathpower': 25, 'gravefights': 10, 'soulpoints': 90, 'gems': 6, 'gold': 1457, 'goldinbank': -40, 'transferredtoday': 1, 'amountouttoday': 5,
         'weapon': 'Broadsword', 'weapondmg': 6, 'weaponvalue': 5000, 'armor': 'Chain Mail', 'armordef': 5, 'armorvalue': 3000, 'charm': 4, 'seendragon': 1, 'seenmaster': 0, 'hashorse': 0, 'fedmount': 1,
         'boughtroomtoday': 0, 'marriedto': 4294967295, 'clanid': 0, 'clanrank': 10, 'clanjoindate': None, 'superuser': 8 | 1024, 'locked': 0, 'banoverride': 1, 'referer': 3, 'refererawarded': 1}
CURRENT = r'<a href="user\.php[^"]*"[^>]*aria-current="page"[^>]*>(?:<span[^>]*>[^<]*</span>)?<span class="rz-navlabel">Accounts</span>'
REPAIRS = {'prefs': ('What They Prefer', 'The fix sets it back to what a new account has.', 'Reset the preferences to the defaults, as a new account has them.'),
           'bufflist': ('What Helps Them in Fights', 'The fix empties it. They lose the help they had today.', 'Empty the buff list.'),
           'companions': ('Their Companions', 'The fix empties it. They lose the companions they had.', 'Empty the companion list.'),
           'restorepage': ('The Page They Come Back To', 'The fix makes it the village.', 'Set the return page to the village.'),
           'badguy': ('The Fight They Were In', 'The fix clears it.', 'Clear the stored fight.'),
           'dragonpoints': ('Their Dragon Points', 'The fix keeps every point spent. What can still be read stays, and the rest counts as hit points, which gives them nothing new.',
                            'Rebuild the history so that every point already spent stays spent: each entry that can still be read is kept, and every other spend is recorded as hit points, which grant nothing the '
                            'account does not already hold.')}


def words(markup):
    return re.sub(r'\s+', ' ', text(markup)).strip()


def bare(address):
    """An address without the menu's counter."""
    return re.sub(r'(?<=[?&])c=[0-9-]+&?|[?&]c=[0-9-]+\Z', '', html.unescape(address))


def content(body):
    start = body.index('<div class="rz-card rz-content">')
    return body[start:body.index('</main>', start)]


def rows(body):
    """The list's rows: {name, line, more, href, id, state, edit, acts}."""
    found = []
    for part in re.findall(r"<li class='rz-srow rz-srow-in'>(.*?)</li>", content(body), re.S):
        smalls = [words(small) for small in re.findall(r'<small>(.*?)</small>', part, re.S)]
        href = bare(re.search(r"<a class='rz-srow-text' href=\"([^\"]*)\"", part)[1])
        found.append({'name': words(re.search(r'<b>(.*?)</b>', part, re.S)[1]), 'lines': smalls, 'href': href, 'id': int((re.search(r'userid=(\d+)', href) or [0, 0])[1]),
                      'state': words((re.search(r"<span class='rz-state'>(.*?)</span>", part) or ['', ''])[1]), 'picture': '<img ' in part or 'rz-who-none' in part, 'part': part})
    return found


def notes(body):
    return [words(note) for note in re.findall(r"<p class='rz-snote'>(.*?)</p>", content(body), re.S)]


def done(body):
    return [words(note) for note in re.findall(r'<p class="rz-donenote" role="status">(.*?)</p>', content(body), re.S)]


def wayout(body):
    found = re.search(r'<a class="rz-wayout" href="([^"]+)"[^>]*>.*?<span class="rz-wayout-label">(.*?)</span>', body, re.S)
    return (words(found[2]), bare(found[1])) if found else None


def folds(body):
    """The form's lines: [(name, what is in it, open, its markup)]."""
    form = re.search(r"<div class='rz-folds rz-sfolds'>(.*?)<div class='rz-ssave'>", body, re.S)[1]
    parts = re.split(r"(?=<details class='rz-fold'(?: open)?><summary>)", form)[1:]
    return [(words(re.search(r'<b>(.*?)</b>', part, re.S)[1]), words((re.search(r'</b><span>(.*?)</span></summary>', part, re.S) or ['', ''])[1]), part.startswith("<details class='rz-fold' open>"), part) for part in parts]


def entries(body):
    """The record's lines: [(the words, what stands under them)]."""
    return [(words(said), words(under)) for said, under in re.findall(r'<li><time[^>]*>[^<]*</time><div><p>(.*?)</p><small>(.*?)</small></div></li>', content(body), re.S)]


class AccountsPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'page', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    safe_frame = dragon.DragonPagesHttpTests.__dict__['safe_frame']
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.file = ROOT / 'modules' / (MODULE + '.php')
        with cls.file.open('x') as out:
            out.write(CODE.replace('NAME', MODULE))
        cls.query("INSERT INTO modules (modulename,formalname,category,active,version,infokeys) VALUES (?,'`@Fixture Notes','Tests',1,'1','|name|prefs|')", [MODULE])
        for hook in ('modifyuserview', 'delete_character', 'validateprefs'):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,50,'')", [MODULE, hook, MODULE + '_dohook'])

    @classmethod
    def tearDownClass(cls):
        try:
            cls.file.unlink()
            for table in ('module_hooks', 'module_userprefs', 'modules'):
                cls.query(f'DELETE FROM {table} WHERE modulename=?', [MODULE])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', [MODULE, 'gallery'])
        self.does('')

    def tearDown(self):
        ids = ','.join(str(i) for i in self.made) or '0'
        self.query(f'DELETE FROM debuglog WHERE target IN ({ids})')
        self.query("DELETE FROM clans WHERE clanname LIKE 'Order of the Acct%'")
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures and paths ---------------------------------------------------------------------------------------------

    def does(self, what):
        self.setting('fixture_account_does', what)

    def staff(self, login='AcctKeeper', flags=ACCOUNTS | DONATIONS | MEGA, **fields):
        return self.player(login, superuser=flags, name='Knight ' + login, title='Knight', laston='2030-01-01 00:00:00', **fields)

    def someone(self, login, **fields):
        """A player who is not signed in here."""
        acctid = self.account(login)
        if fields:
            self.put(acctid, **fields)
        return acctid

    def whole(self, **fields):
        """An account with a value of its own in every field of the form."""
        fields = {**WHOLE, **fields}
        return self.someone(fields.pop('login'), **fields)

    def show(self, client, address, title=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, title)

    def send(self, client, address, fields, status=200, title=None):
        """A form's press, from the page that shows it: the address must be one that page allowed."""
        return self.page(client.request(address, fields), status, title)

    def link(self, client, body, label, status=200, title=None):
        """The page's own link with these words, followed without anything allowed for it."""
        found = [href for href, said in re.findall(r'<a [^>]*?href="([^"]+)"[^>]*>(.*?)</a>', content(body), re.S) if words(said) == label]
        self.assertEqual(1, len(found), label)
        return self.page(client.request(html.unescape(found[0])), status, title)

    def form(self, body, address):
        forms = Forms()
        forms.feed(body)
        found = [fields for action, fields in forms.forms if bare(action) == address]
        self.assertTrue(found, f'no form for {address}: ' + ', '.join(action for action, _ in forms.forms))
        return dict(found[0])

    def edit(self, client, acctid, **changes):
        """The account's page, and the save its form would send with these changes: (page, address, fields)."""
        body = self.show(client, f'user.php?op=edit&userid={acctid}')
        address = f'user.php?op=save&userid={acctid}'
        return body, address, {**self.form(body, address), **changes}

    def whole_row(self, acctid):
        return self.query('SELECT * FROM accounts WHERE acctid=?', [acctid])[0]

    def log(self, acctid):
        return [row['message'] for row in self.query('SELECT message FROM debuglog WHERE target=? ORDER BY id', [acctid])]

    def assertOnly(self, acctid, before, **changed):
        after = self.whole_row(acctid)
        self.assertEqual({k: str(v) for k, v in changed.items()}, {k: str(v) for k, v in after.items() if v != before[k]})

    def assertSmall(self, answer, status, label, address):
        body = self.page(answer, status)
        self.assertIn('<div class="rz-small">', body)
        way = re.search(r'<div class="rz-next"><a href="([^"]+)"[^>]*>(.*?)</a></div>', body, re.S)
        self.assertEqual((label, address), (words(way[2]), bare(way[1])))
        return words(content(body))

    # The list -------------------------------------------------------------------------------------------------------

    def test_each_order_of_the_list(self):
        keeper = self.staff()
        made = [self.someone(f'AcctOrder{n}', name=f'`2Page `&{name}`0', level=level, laston=laston, gentimecount=hits, lastip=ip, uniqueid=browser, emailaddress=email)
                for n, (name, level, laston, hits, ip, browser, email) in enumerate([
                    ('Wren', 3, '2026-11-01 10:00:00', 1, '198.51.100.9', 'cc', 'b@example.org'), ('Aldo', 9, '2026-11-03 10:00:00', 12345, '198.51.100.10', 'aa', ''),
                    ('Moss', 5, None, 0, '', '', 'a@example.org'), ('Birk', 9, '2026-11-02 10:00:00', 7, '203.0.113.4', 'bb', 'c@example.org')])]
        for order, name in ORDERS:
            with self.subTest(order=name):
                sql = f'SELECT acctid FROM accounts WHERE login LIKE ? ORDER BY ' + (f'`{order}` ASC' if order else 'laston DESC') + ('' if order == 'acctid' else ', acctid ' + ('ASC' if order else 'DESC'))
                wanted = [int(row['acctid']) for row in self.query(sql, ['AcctOrder%'])]
                address = 'user.php?' + (f'sort={order}&' if order else '') + 'q=AcctOrder'
                body = self.show(keeper, address, 'Accounts')
                self.assertEqual(wanted, [row['id'] for row in rows(body)])
                # The find carries the order, and answers the same.
                find = re.search(r'<form class="rz-sfind" action="user\.php\?op=search" method="POST" role="search">(.*?)</form>', body, re.S)[1]
                self.assertEqual([(value, said, value == order) for value, said in ORDERS],
                                 [(value, said, bool(chosen)) for value, chosen, said in re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', find)])
                self.assertEqual({'q': 'AcctOrder', 'sort': order}, self.form(body, 'user.php?op=search'))
                self.assertEqual(('Find', 'Clear'), (words(re.search(r'<button.*?</button>', find)[0]), words(re.search(r'<a class="button" href="user\.php">.*?</a>', find)[0])))
                again = self.send(keeper, 'user.php?op=search', {'q': 'AcctOrder', 'sort': order}, title='Accounts')
                self.assertEqual(wanted, [row['id'] for row in rows(again)])
                ends = {'gentimecount': ['1 page seen', '12,345 pages seen', '0 pages seen', '7 pages seen'], 'lastip': ['198.51.100.9', '198.51.100.10', 'No network address', '203.0.113.4'],
                        'uniqueid': ['cc', 'aa', 'No browser', 'bb'], 'emailaddress': ['b@example.org', 'No email', 'a@example.org', 'c@example.org']}.get(order)
                for row in rows(body):
                    place = made.index(row['id'])
                    self.assertEqual([['Level 3, AcctOrder0', 'Level 9, AcctOrder1', 'Level 5, AcctOrder2, never on', 'Level 9, AcctOrder3'][place]] + ([ends[place]] if ends else []),
                                     [re.sub(r', [0-9,]+ days ago\Z', '', row['lines'][0]), *row['lines'][1:]])
                for hidden in () if ends else ('198.51.100', 'example.org', 'pages seen'):
                    self.assertNotIn(hidden, words(content(body)))
        # An order the choice has not, and the first one said in full.
        body = self.show(keeper, 'user.php?sort=level%20DESC&q=AcctOrder')
        self.assertIn('<option value="level DESC" selected>Another Order</option>', body)
        self.assertEqual([made[3], made[1], made[2], made[0]], [row['id'] for row in rows(body)])
        self.assertIn('<option value="" selected>Last On</option>', self.show(keeper, 'user.php?sort=laston+DESC'))
        # A name's own letters, and what each row can do.
        row = rows(body)[0]
        self.assertEqual(('Page Birk', f'user.php?op=edit&userid={made[3]}', True), (row['name'], row['href'], row['picture']))
        self.assertEqual([('Edit', f'user.php?op=edit&userid={made[3]}', 'Edit: Page Birk'), ('Ban', f'user.php?op=setupban&userid={made[3]}', 'Ban: Page Birk'), ('Debug Log', f'user.php?op=debuglog&userid={made[3]}', 'Debug Log: Page Birk')],
                         [(words(said), bare(href), html.unescape(label)) for href, label, said in re.findall(r'<a class="button" href="([^"]+)" aria-label="([^"]+)">(.*?)</a>', row['part'])])
        self.assertRegex(row['part'], rf'<details class=\'rz-smore\'>.*<form method="POST" action="user\.php\?op=del&amp;userid={made[3]}">.*<button type="submit" class="button rz-button-danger" aria-label="Delete: Page Birk">Delete</button>')
        self.assertNotIn('Total hits', body)
        self.assertNotIn('rz-pagenav', body)

    def test_how_many_accounts_the_list_says_it_has(self):
        keeper = self.staff()
        cells = ",'x',0,'',0,'','2026-12-01 00:00:00','village.php','','a:0:{}','a:0:{}','','a:0:{}','a:0:{}','a:0:{}','','2026-12-01 00:00:00'"
        def fill(upto):
            have = len(self.query("SELECT acctid FROM accounts WHERE login LIKE 'AcctMany%'"))
            self.query('INSERT INTO accounts (login,name,password,superuser,emailaddress,locked,emailvalidation,regdate,restorepage,badguy,companions,allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig,laston) VALUES '
                       + ','.join('(?,?' + cells + ')' for _ in range(have, upto)), [value for n in range(have, upto) for value in (f'AcctMany{n:03d}', f'Page Many{n:03d}')])
            self.made.extend(int(row['acctid']) for row in self.query("SELECT acctid FROM accounts WHERE login LIKE 'AcctMany%'") if int(row['acctid']) not in self.made)
        for many, said, pages in ((1, ['1 account matches "AcctMany".'], 1), (50, ['50 accounts match "AcctMany", all shown here.'], 1),
                                  (51, ['51 accounts match "AcctMany". These are 1 to 50.', '51 accounts match "AcctMany". This is number 51.'], 2),
                                  (101, ['101 accounts match "AcctMany". These are 1 to 50.', '101 accounts match "AcctMany". These are 51 to 100.', '101 accounts match "AcctMany". This is number 101.'], 3)):
            with self.subTest(accounts=many):
                fill(many)
                seen, found = [], []
                body = self.show(keeper, 'user.php?sort=login&q=AcctMany')
                for page in range(1, pages + 1):
                    found.append(notes(body)[0])
                    seen += [row['id'] for row in rows(body)]
                    if page < pages:
                        self.assertIn(f'href="user.php?sort=login&amp;q=AcctMany&amp;page={page + 1}"', re.sub(r'&amp;c=[0-9-]+', '', body))
                        body = self.link(keeper, body, 'Next')
                    elif pages == 1:
                        self.assertNotIn('rz-pager', body)
                self.assertEqual(said, found)
                self.assertEqual((many, many), (len(seen), len(set(seen))))
        total = int(self.query('SELECT COUNT(*) AS n FROM accounts')[0]['n'])
        body = self.show(keeper, 'user.php')
        self.assertEqual(f'{total} accounts. These are 1 to 50.', notes(body)[0])
        self.assertNotIn('Clear', words(re.search(r'<form class="rz-sfind".*?</form>', body, re.S)[0]))
        body = self.show(keeper, 'user.php?q=AcctNobody')
        self.assertEqual((['No account matches "AcctNobody".'], []), (notes(body), rows(body)))

    def test_what_the_find_finds(self):
        keeper = self.staff()
        eowyn = self.someone('AcctFindOne', name='`2Page `&Éowyn`0', emailaddress='shield.maiden@example.org', lastip='198.51.100.77', uniqueid='feedbeef' * 4)
        rowan = self.someone('AcctFindTwo', name='`2Page `&Rowan`0')
        for sought, wanted in (('Éowyn', eowyn), ('Éwn', eowyn), ('éwyn', eowyn), ('rwn', rowan), ('AcctFindTwo', rowan), ('cctfindon', eowyn), (str(rowan), rowan), ('shield.maiden@example.org', eowyn), ('maiden@', eowyn),
                               ('198.51.100.77', eowyn), ('100.77', eowyn), ('feedbeef' * 4, eowyn), ('feedbeeffeed', eowyn)):
            with self.subTest(sought=sought):
                self.allow(keeper.acctid, 'user.php?op=search')
                body = self.send(keeper, 'user.php?op=search', {'q': sought, 'sort': ''})
                self.assertIn(wanted, [row['id'] for row in rows(body)])
                self.assertEqual(sought, self.form(body, 'user.php?op=search')['q'])
        # Refused in the frame, with the way back.
        for address in ('user.php?q=' + 'w' * 256, 'user.php?q=%E9owyn', 'user.php?q[]=x', 'user.php?sort=password', 'user.php?sort[]=x', 'user.php?userid=x', 'user.php?op=edit&userid=1&module=%3Cb%3E'):
            with self.subTest(refused=address):
                self.allow(keeper.acctid, address)
                self.assertSmall(keeper.request(address), 400, 'Back to Accounts', 'user.php')

    def test_who_is_playing(self):
        keeper = self.staff()
        now = self.game('echo json_encode([date("Y-m-d H:i:s"), date("Y-m-d H:i:s", time()-1800), date("Y-m-d 00:00:01", strtotime("-1 day")), date("Y-m-d 23:59:59", strtotime("-1 day")), date("Y-m-d H:i:s", strtotime("-3 days"))]);')
        on, idle, early, late, days = json.loads(now)
        cases = [({'loggedin': 1, 'laston': on}, 'Level 1, AcctOn0. Playing now', 'Playing now', 'last on now'), ({'loggedin': 0, 'laston': on}, 'Level 1, AcctOn1, today', '', 'last on today'),
                 ({'loggedin': 1, 'laston': early}, 'Level 1, AcctOn2, yesterday', '', 'last on yesterday'), ({'loggedin': 0, 'laston': late}, 'Level 1, AcctOn3, yesterday', '', 'last on yesterday'),
                 ({'loggedin': 0, 'laston': days}, 'Level 1, AcctOn4, 3 days ago', '', 'last on 3 days ago'), ({'loggedin': 0, 'laston': None}, 'Level 1, AcctOn5, never on', '', 'never on')]
        ids = [self.someone(f'AcctOn{n}', name=f'Farmboy Onn{n}', title='Farmboy', race='Troll', level=1, **fields) for n, (fields, *_) in enumerate(cases)]
        listed = {row['id']: row for row in rows(self.show(keeper, 'user.php?q=AcctOn'))}
        for n, (acctid, (_, line, state, last)) in enumerate(zip(ids, cases)):
            with self.subTest(case=line):
                self.assertEqual(([line], state), (listed[acctid]['lines'], listed[acctid]['state']))
                body = self.show(keeper, f'user.php?op=edit&userid={acctid}', f'Farmboy Onn{n}')
                self.assertRegex(body, r"<div class='rz-from rz-swho'><img [^>]*troll[^>]*><p><b>Level 1 Troll</b><span>Number " + f'{acctid}, {last}</span></p></div>')
                warned = re.findall(r"<p class='rz-warnline'>(.*?)</p>", body, re.S)
                self.assertEqual([f'<b>Onn{n} is playing right now.</b> If something you change here has changed for them since you opened this page, nothing is saved, and the page says so.'] if state else [], warned)

    def test_the_portraits_cost_one_query(self):
        """The page says how many queries it made: as many for 40 accounts as for 2, with the gallery on and portraits chosen in it."""
        keeper = self.staff()
        ids = [self.someone(f'AcctFace{n:02d}', race=['Human', 'Elf', 'Dwarf', 'Troll', ''][n % 5]) for n in range(40)]
        for acctid, key in ((ids[0], 'd'), (ids[1], 'r:troll'), (ids[2], 'd')):
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery','shown',?,?)", [acctid, key])
        for acctid, key in ((ids[0], 'd'), (ids[1], 'r:troll')):
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery',?,?,'1')", ['o:' + key, acctid])
        def asked(address):
            body = self.show(keeper, address)
            return int(re.search(r'Page gen: [0-9.]+s / ([0-9]+) queries', body)[1]), rows(body)
        two, found = asked('user.php?sort=login&q=AcctFace0')
        self.assertEqual(13, len(found))
        few, one = asked('user.php?q=AcctFace39')
        many, all_ = asked('user.php?sort=login&q=AcctFace')
        self.assertEqual((1, 40), (len(one), len(all_)))
        self.assertEqual(two, many)
        # As mail shows them: the one chosen in the gallery while it is owned, else the race's, else the empty frame.
        shown = [(re.search(r'<img src="([^"?]+)', row['part']) or ['', ''])[1] for row in all_]
        mail = json.loads(self.php_eval('define("RESURRECTION_ENTRY",true);chdir(' + json.dumps(str(self.tree)) + ');echo json_encode(array_map(static fn($n)=>is_file("assets/portraits/race/$n.svg"),["human","elf","dwarf","troll"]));'))
        self.assertEqual([True] * 4, mail)
        self.assertRegex(shown[0], r'dragon')
        self.assertEqual(['troll', 'dwarf', 'troll', '', 'human', 'elf'], [Path(src).stem for src in shown[1:7]])

    def test_a_deletion_says_who_or_why_not(self):
        keeper = self.staff()
        doomed = self.someone('AcctDoomed', name='`2Page `&Doomed`0', title='`2Page')
        address = f'user.php?op=del&userid={doomed}'
        def ask():
            body = self.show(keeper, 'user.php?q=AcctDoomed')
            body = self.send(keeper, address, self.form(body, address), title='Accounts')
            self.assertIn('Delete This Account?', words(content(body)))
            return self.form(body, address)
        self.does('keeps')
        body = self.send(keeper, address, ask(), title='Accounts')
        self.assertEqual(['Nothing was deleted: a module here keeps Page Doomed.'], done(body))
        self.assertEqual(1, len(self.query('SELECT acctid FROM accounts WHERE acctid=?', [doomed])))
        self.does('')
        answer = ask()
        body = self.send(keeper, address, answer, title='Accounts')
        self.assertEqual((['Page Doomed is deleted.'], []), (done(body), self.query('SELECT acctid FROM accounts WHERE acctid=?', [doomed])))
        self.assertGreater(len(rows(body)), 0)
        self.assertEqual('', self.form(body, 'user.php?op=search')['q'])
        # The same press again.
        self.allow(keeper.acctid, address)
        body = self.send(keeper, address, answer, title='Accounts')
        self.assertEqual(['Nothing was deleted: that account is gone already.'], done(body))
        other = self.someone('AcctOther')
        self.allow(keeper.acctid, f'user.php?op=del&userid={other}')
        said = self.assertSmall(keeper.request(f'user.php?op=del&userid={other}', {**answer, 'action_token': '0' * 64}), 409, 'Back to Accounts', 'user.php')
        self.assertIn('Nothing was changed.', said)
        self.assertEqual(1, len(self.query('SELECT acctid FROM accounts WHERE acctid=?', [other])))

    # One account ----------------------------------------------------------------------------------------------------

    def posted(self, login, flags):
        """What the save form posts for an account with a value of its own in every field: [[name, value]], its tokens left out."""
        client = self.staff(login, flags)
        acctid = self.whole(login='AcctW' + login[4:])
        body = self.show(client, f'user.php?op=edit&userid={acctid}')
        forms = Forms()
        forms.feed(body)
        fields = next(fields for action, fields in forms.forms if action == f'user.php?op=save&userid={acctid}')
        return sorted([name, value.replace('AcctW' + login[4:], 'AcctWhole').replace(('AcctW' + login[4:]).lower(), 'acctwhole')] for name, value in fields if name not in ('csrf_token', 'action_token'))

    def test_every_field_posts_as_it_did(self):
        record = json.loads(RECORD.read_text())
        for role, login, flags in (('accounts', 'AcctStaffA', ACCOUNTS), ('contributor points', 'AcctStaffB', ACCOUNTS | DONATIONS), ('megauser', 'AcctStaffC', MEGA)):
            with self.subTest(role=role):
                self.assertEqual(record[role], self.posted(login, flags))

    def test_the_ten_lines(self):
        keeper = self.staff()
        self.query("INSERT INTO clans (clanname,clanshort) VALUES ('Order of the Acct','ACC')")
        clan = int(self.query("SELECT clanid FROM clans WHERE clanname='Order of the Acct'")[0]['clanid'])
        acctid = self.whole(clanid=clan, clanrank=30, clanjoindate='2026-12-01 10:00:00')
        self.query("UPDATE modules SET active=0 WHERE modulename='game_fivesix'")
        body = self.show(keeper, f'user.php?op=edit&userid={acctid}', 'Yeoman Rowan')
        self.assertEqual(('Accounts', 'user.php'), wayout(body))
        self.assertRegex(body, CURRENT)
        self.assertNotIn('rz-pagenav', body)
        found = folds(body)
        self.assertEqual(LINES, [name for name, *_ in found])
        self.assertEqual([True] + [False] * 9, [is_open for _, _, is_open, _ in found])
        modules = self.query("SELECT modulename,formalname,active FROM modules WHERE infokeys LIKE '%|prefs|%' ORDER BY formalname,modulename")
        self.assertEqual(['Login, password, email, locked', 'Name, title, race, specialty', 'Level, hit points, attack, defense', '1,457 gold, 6 gems, Broadsword', '60 forest fights, 3 player fights',
                          'Soul points, favor, torments', 'Order of the Acct, leader', '1 power', f'{len(modules)} with something to set', 'For repairs only'], [said for _, said, _, _ in found])
        for name, _, _, part in found:
            with self.subTest(line=name):
                self.assertEqual(FIELDS[name].split(), re.findall(r"(?:<label for='|<div class='rz-sfield[^']*' id=')showformaccount-([a-z]+)'", part))
        # Each module by name, a link to its page; one that is off says so.
        listed = [(words(name), bare(href), words(line)) for href, name, line in re.findall(r"<a class='rz-srow-text' href=\"([^\"]+)\"><b>(.*?)</b>(?:<small>(.*?)</small>)?</a>", found[8][3], re.S)]
        self.assertEqual([(re.sub('`.', '', row['formalname']), f"user.php?op=edit&subop=module&userid={acctid}&module={row['modulename']}", '' if int(row['active']) else 'Turned off') for row in modules], listed)
        self.assertIn(('Fixture Notes', f'user.php?op=edit&subop=module&userid={acctid}&module={MODULE}', ''), listed)
        # Nothing in a line that is closed may stop the save, which is the form's last part.
        self.assertRegex(body, rf'<form action="user\.php\?op=save&amp;userid={acctid}" method=\'POST\' class=\'rz-sform\' novalidate>')
        self.assertRegex(body, r"<div class='rz-ssave'><button type='submit' class='button rz-button-primary'>Save the Account</button></div></form>")
        self.assertNotRegex(content(body), r'<(?:input|select|textarea)[^>]* (?:required|pattern|min|max)[ =>]')
        # Numbers read right for none and one.
        self.put(acctid, gold=1, gems=1, turns=1, playerfights=1, weapon='', clanid=0, superuser=0)
        self.assertEqual(['1 gold, 1 gem', '1 forest fight, 1 player fight', 'In no clan', 'None'], [said for name, said, _, _ in folds(self.show(keeper, f'user.php?op=edit&userid={acctid}')) if name in ('Gold and Gear', 'Today', 'Clan', 'Staff Powers')])
        self.put(acctid, gold=0, gems=0, turns=0, playerfights=0, clanid=clan + 99, superuser=8 | 16)
        self.assertEqual(['0 gold, 0 gems', '0 forest fights, 0 player fights', 'A clan that is gone, leader', '2 powers'], [said for name, said, _, _ in folds(self.show(keeper, f'user.php?op=edit&userid={acctid}')) if name in ('Gold and Gear', 'Today', 'Clan', 'Staff Powers')])

    def test_what_each_flag_sees(self):
        """Staff with the Accounts flag alone cannot change who referred the player, whom they married or most powers, whatever a form
        sends; a megauser can. "Contributor Points" needs its own flag."""
        acctid = self.whole()
        for login, flags, referer, married, donors in (('AcctSeesA', ACCOUNTS, False, False, False), ('AcctSeesB', ACCOUNTS | DONATIONS, True, False, True), ('AcctSeesC', MEGA, False, True, False)):
            with self.subTest(flags=flags):
                client = self.staff(login, flags)
                body, address, fields = self.edit(client, acctid)
                self.assertEqual((referer, married), ('referer' in fields, 'marriedto' in fields))
                boxes = {int(bit): ' disabled' not in rest for bit, rest in re.findall(r"<input type='checkbox' name='superuser\[(\d+)\]'([^>]*)>", body)}
                self.assertEqual((flags == MEGA, True, flags == MEGA), (boxes[PETITIONS], boxes[256], boxes[MEGA]))
                self.assertEqual(donors, '>Contributor Points</a>' in body)
                before, log = self.whole_row(acctid), self.log(acctid)
                if flags != MEGA:
                    said = self.assertSmall(client.request(address, {**fields, 'marriedto': '1'}), 400, 'Back to the Account', f'user.php?op=edit&userid={acctid}')
                    self.assertIn('Nothing was changed.', said)
                    body, address, fields = self.edit(client, acctid, **{f'superuser[{COMMENTS}]': '1', 'superuser[1]': '1'})
                    fields.pop(f'superuser[{PETITIONS}]', None)
                    self.assertEqual(['Nothing had changed, so nothing was saved.'], done(self.send(client, address, fields)))
                    self.assertOnly(acctid, before)
                    self.assertEqual(log, self.log(acctid))

    def test_a_save_with_nothing_changed(self):
        acctid = self.whole()
        for login, flags in (('AcctSameA', ACCOUNTS), ('AcctSameB', ACCOUNTS | DONATIONS), ('AcctSameC', MEGA)):
            client = self.staff(login, flags)
            _, address, fields = self.edit(client, acctid)
            before, log = self.whole_row(acctid), self.query('SELECT * FROM debuglog ORDER BY id')
            body = self.send(client, address, fields, title='Yeoman Rowan')
            self.assertEqual(['Nothing had changed, so nothing was saved.'], done(body))
            self.assertOnly(acctid, before)
            self.assertEqual(log, self.query('SELECT * FROM debuglog ORDER BY id'))

    def test_one_field_of_each_line(self):
        keeper = self.staff()
        acctid = self.whole()
        me = 'Knight AcctKeeper`0 changed '
        for name, field, value, said, logged in (('Account', 'locked', '1', 'Saved. Locked: Yes.', me + 'locked to 1'), ('Character', 'race', 'Elf', 'Saved. Race: Elf.', me + 'race to Elf'),
                                                 ('Numbers', 'spirits', '2', 'Saved. Spirits: Very High.', me + 'spirits to 2'), ('Gold and Gear', 'weapon', 'A <b>blade</b>', 'Saved. Weapon: A <b>blade</b>.', me + 'weapon to A <b>blade</b>'),
                                                 ('Today', 'turns', '1200', 'Saved. Turns left today: 1,200.', me + 'turns to 1200'), ('While Dead', 'deathpower', '30', 'Saved. Favor with Ramius: 30.', me + 'deathpower to 30'),
                                                 ('Clan', 'clanjoindate', '2026-12-24 18:00:00', 'Saved. Joined on: 2026-12-24 18:00:00.', me + 'clanjoindate to 2026-12-24 18:00:00')):
            with self.subTest(line=name):
                self.assertIn(field, FIELDS[name].split())
                _, address, fields = self.edit(keeper, acctid, **{field: value})
                before, log = self.whole_row(acctid), self.log(acctid)
                body = self.send(keeper, address, fields, title='Yeoman Rowan')
                self.assertEqual([said], done(body))
                self.assertOnly(acctid, before, **{field: value})
                self.assertEqual([logged], self.log(acctid)[len(log):])
        # A power, and what was stored beside it that the page does not offer.
        _, address, fields = self.edit(keeper, acctid, **{f'superuser[{COMMENTS}]': '1'})
        before, log = self.whole_row(acctid), self.log(acctid)
        self.assertEqual(['Saved. Their staff powers are changed.'], done(self.send(keeper, address, fields)))
        self.assertOnly(acctid, before, superuser=8 | 16 | 1024)
        self.assertEqual([me + 'superuser to 00011000001' + '0' * 21], self.log(acctid)[len(log):])
        # An empty value has a word.
        _, address, fields = self.edit(keeper, acctid, clanjoindate='')
        self.assertEqual(['Saved. Joined on: empty.'], done(self.send(keeper, address, fields)))

    def test_what_a_save_says(self):
        keeper = self.staff()
        acctid = self.whole()
        def save(**changes):
            _, address, fields = self.edit(keeper, acctid, **changes)
            before = self.whole_row(acctid)
            body = self.send(keeper, address, fields)
            return done(body), before, body
        said, before, body = save(newpassword='A new synthetic password')
        self.assertEqual(['Saved. The password is new. They are signed out everywhere.'], said)
        self.assertNotIn('A new synthetic password', body)
        self.assertOnly(acctid, before, password=self.whole_row(acctid)['password'], authversion=int(before['authversion']) + 1)
        said, before, body = save(name='`&Rowan9 the Bold')
        self.assertEqual(["Saved. Letters a name can't have were taken out of the name. The name is now Yeoman RowantheBold."], said)
        self.assertIn('<h1 class="rz-title">Yeoman RowantheBold</h1>', body)
        self.assertOnly(acctid, before, name='`2Yeoman `&RowantheBold`0')
        said, before, body = save(name='`&Rowan', title='`2Knight')
        self.assertEqual(['Saved. The name is now Yeoman Rowan. The dragon kill title was Yeoman and is now Knight. With it the name is now Knight Rowan.'], said)
        self.assertOnly(acctid, before, name='`2Knight `&Rowan`0', title='`2Knight')
        said, before, body = save(ctitle='Captain')
        self.assertEqual(['Saved. The custom title was none and is now Captain. With it the name is now Captain Rowan.'], said)
        said, before, body = save(name='shit')
        self.assertEqual(["Saved. The new name doesn't pass the word filter. The name is now Captain shit."], said)

    def test_a_title_is_stored_as_it_is_used(self):
        """Maintenance task 89: until then the title was stored as it was typed, and the name had it without what was taken out."""
        keeper = self.staff()
        for number, (field, typed, stored, word) in enumerate([('title', '`2Kni`cght`H', '`2Knight', 'dragon kill title'), ('ctitle', '`^Cap<9>tain`w', '`^Captain', 'custom title'), ('ctitle', '`^Captain', '`^Captain', None)]):
            with self.subTest(field=field, typed=typed):
                acctid = self.whole(login=f'AcctTitle{number}')
                _, address, fields = self.edit(keeper, acctid, **{field: typed})
                before = self.whole_row(acctid)
                body = self.send(keeper, address, fields)
                self.assertOnly(acctid, before, **{field: stored, 'name': f'{stored} `&Rowan`0'})
                self.assertEqual(word is not None, f"Letters a title can't have were taken out of the {word}." in done(body)[0])
                # Saved again as the page shows it: nothing to save.
                self.assertEqual(stored, self.form(body, address)[field])
                self.assertEqual(['Nothing had changed, so nothing was saved.'], done(self.send(keeper, address, self.form(body, address))))

    def test_gold_and_gems_stop_where_a_player_can_still_use_them(self):
        """1,000,000,000 of each at most, since with more than 2,147,483,647 every action of the player's is refused (maintenance task 91; until then the columns' 4,294,967,295).
        A player who has more keeps it while staff save something else, and can be given less."""
        keeper = self.staff()
        for field in ('gold', 'gems'):
            with self.subTest(field=field):
                acctid = self.whole(login='AcctMost' + field)
                before = self.whole_row(acctid)
                for typed, why in (('1000000001', 'Use a whole number from 0 to 1000000000, with no commas.'), ('4294967295', 'Use a whole number from 0 to 1000000000, with no commas.'),
                                   ('-5', 'Use a whole number, 0 or more, with no commas.'), ('1,000', 'Use a whole number, 0 or more, with no commas.')):
                    _, address, fields = self.edit(keeper, acctid, **{field: typed})
                    body = self.send(keeper, address, fields, 400)
                    self.assertEqual([why], [html.unescape(said) for said in re.findall(rf"<p class='rz-set-refused' id='showformaccount-{field}-wrong'>(.*?)</p>", body)])
                    self.assertOnly(acctid, before)
                _, address, fields = self.edit(keeper, acctid, **{field: '1000000000'})
                self.send(keeper, address, fields)
                self.assertOnly(acctid, before, **{field: 1000000000})
                self.put(acctid, **{field: 3000000000})
                before = self.whole_row(acctid)
                _, address, fields = self.edit(keeper, acctid, bio='Richer than most')
                self.assertEqual('3000000000', fields[field])
                self.send(keeper, address, fields)
                self.assertOnly(acctid, before, bio='Richer than most')
                # Another number past the top is one that was typed.
                _, address, fields = self.edit(keeper, acctid, **{field: '2999999999'})
                self.send(keeper, address, fields, 400)
                _, address, fields = self.edit(keeper, acctid, **{field: '12'})
                self.send(keeper, address, fields)
                self.assertOnly(acctid, before, bio='Richer than most', **{field: 12})

    def test_a_refused_value_comes_back_with_what_was_typed(self):
        """Each kind of field, in a line that is closed: 400, nothing written, everything typed still there but the password, the line open,
        what is wrong beside the field and a link to it at the top. Put right it saves, and a field nobody touched keeps what
        it got in between. A field changed underneath that was changed here too refuses the whole save."""
        keeper = self.staff()
        cases = [('Gold and Gear', 'gems', '<i>many</i>', 'Use a whole number, 0 or more, with no commas.', '9'), ('Numbers', 'level', '-1', 'Use a whole number, 0 or more, with no commas.', '9'),
                 # The ends of a column are named to a number past them alone (maintenance task 91).
                 ('Numbers', 'experience', '4294967296', 'Use a whole number from 0 to 4294967295, with no commas.', '4294967295'),
                 ('Clan', 'clanjoindate', 'tomorrow & <b>', 'Write it as 2026-12-31 18:00:00.', '2026-12-24 18:00:00'), ('Today', 'seendragon', '2', 'Choose from what stands here.', '0'),
                 ('Character', 'sex', '7', 'Choose from what stands here.', '0'), ('Gold and Gear', 'weapon', 'W' * 200 + '"<', None, 'A stick'), ('Staff Powers', 'superuser[3]', '1', 'Choose from what stands here.', None),
                 ('Account', 'newpassword', 'short', 'Too short. Use at least 12 characters. A short sentence works.', '')]
        for n, (name, field, typed, why, right) in enumerate(cases):
            with self.subTest(field=field):
                acctid = self.whole(login=f'AcctBad{n}')
                key = field.split('[')[0]
                other = 'charm' if key != 'charm' else 'gold'
                _, address, fields = self.edit(keeper, acctid, **{field: typed, 'bio': 'Typed "too" <u>here</u>', 'newpassword': typed if field == 'newpassword' else 'A password that is typed'})
                before, log = self.whole_row(acctid), self.log(acctid)
                body = self.send(keeper, address, fields, 400, 'Yeoman Rowan')
                self.assertOnly(acctid, before)
                self.assertEqual(log, self.log(acctid))
                self.assertNotIn('A password that is typed', body)
                again = self.form(body, address)
                kept = {k: v for k, v in fields.items() if k not in ('newpassword', 'csrf_token', 'superuser[3]') and not (k in ('sex', 'seendragon') and k == field)}
                self.assertEqual({**kept}, {k: again.get(k) for k in kept})
                self.assertEqual('', again['newpassword'])
                self.assertNotIn(typed if '<' in typed else '<u>here</u>', body)
                line = {found[0]: found for found in folds(body)}
                self.assertTrue(line[name][2], 'the line stands open')
                self.assertEqual(name == 'Account' or field != 'newpassword', line['Account'][2] or field == 'newpassword')
                beside = re.search(rf"<p class='rz-set-refused' id='showformaccount-{key}-wrong'>(.*?)</p>", line[name][3])
                self.assertIsNotNone(beside)
                self.assertEqual(why, html.unescape(beside[1])) if why else self.assertRegex(beside[1], r'\AToo long\. It holds \d+ letters\.\Z')
                top = re.search(r"<p class='rz-form-refused rz-srefused' role='alert'>(.*?)</p>", body, re.S)[1]
                self.assertTrue(words(top).startswith('Nothing was saved. Look at:'))
                self.assertIn(f'<a href="#showformaccount-{key}">', top)
                self.assertRegex(line[name][3], rf"id='showformaccount-{key}'")
                if key not in ('superuser', 'seendragon'):
                    self.assertRegex(line[name][3], rf"id='showformaccount-{key}' aria-invalid='true' aria-describedby='showformaccount-{key}-wrong'")
                # The same form again: the same answer, not an old form.
                self.send(keeper, address, fields, 400)
                # Something nobody touched here changes meanwhile. Then the form is put right.
                self.put(acctid, **{other: 77})
                good = {**again, 'newpassword': ''}
                good.pop('superuser[3]', None)
                if right is not None:
                    good[field] = right
                before = self.whole_row(acctid)
                body = self.send(keeper, address, good)
                self.assertOnly(acctid, before, bio='Typed "too" <u>here</u>', **({key: right} if right not in (None, '') else {}))
                self.assertEqual('77', str(self.whole_row(acctid)[other]))
        # Changed here and underneath: refused, and named.
        acctid = self.whole(login='AcctBoth')
        _, address, fields = self.edit(keeper, acctid, gems='x', gold='5')
        again = self.form(self.send(keeper, address, fields, 400), address)
        self.put(acctid, gold=99)
        before = self.whole_row(acctid)
        said = self.assertSmall(keeper.request(address, {**again, 'gems': '8'}), 409, 'Back to the Account', f'user.php?op=edit&userid={acctid}')
        self.assertIn('Gold in hand changed since you opened the page, and you changed it too. Nothing was saved.', said)
        self.assertOnly(acctid, before)
        # Too long together, which only the row itself can tell.
        _, address, fields = self.edit(keeper, acctid, name='W' * 58, bio='Kept')
        body = self.send(keeper, address, fields, 400)
        self.assertRegex(body, r"id='showformaccount-name-wrong'>Too long\. The title and the name hold \d+ letters together\.<")
        self.assertOnly(acctid, before)
        self.assertEqual(('W' * 58, 'Kept'), tuple(self.form(body, address)[k] for k in ('name', 'bio')))
        self.assertEqual(['Saved. Bio: Kept.'], done(self.send(keeper, address, {**self.form(body, address), 'name': '`&Rowan'})))

    def test_the_forms_that_are_refused_whole(self):
        keeper = self.staff()
        acctid = self.whole()
        account = ('Back to the Account', f'user.php?op=edit&userid={acctid}')
        _, address, fields = self.edit(keeper, acctid, bio='Typed words', gems='x')
        before = self.whole_row(acctid)
        # No token: nothing typed is shown.
        status, _, body = keeper.request(address, {k: v for k, v in fields.items() if k != 'csrf_token'})
        self.assertEqual(403, status)
        self.assertNotIn('Typed words', body)
        self.allow(keeper.acctid, address)
        self.assertIn('Nothing was changed.', self.assertSmall(keeper.request(address, {**fields, 'beta': '1'}), 400, *account))
        # An old form, with a good value and with a bad one.
        for gems in ('x', '7'):
            self.allow(keeper.acctid, address)
            said = self.assertSmall(keeper.request(address, {**fields, 'gems': gems, 'action_token': '0' * 64}), 409, *account)
            self.assertNotIn('Typed words', said)
        self.assertOnly(acctid, before)
        _, address, fields = self.edit(keeper, acctid, gems='7')
        self.send(keeper, address, fields)
        self.assertSmall(keeper.request(address, fields), 409, *account)
        # An account that is not there, at each of its pages.
        gone = max(self.made) + 5000
        for page in ('edit', 'debuglog', 'repair', f'edit&subop=module&module={MODULE}'):
            self.allow(keeper.acctid, f'user.php?op={page}&userid={gone}')
            self.assertSmall(keeper.request(f'user.php?op={page}&userid={gone}'), 404, 'Back to Accounts', 'user.php')
        for page, data in (('save', fields), ('special', {'newday': '1'}), ('savemodule&module=' + MODULE, {'note': 'x'}), ('repair&field=prefs', {})):
            self.allow(keeper.acctid, f'user.php?op={page}&userid={gone}')
            self.assertSmall(keeper.request(f'user.php?op={page}&userid={gone}', {**data, 'csrf_token': fields['csrf_token'], **({'action_token': fields['action_token']} if page != 'savemodule&module=' + MODULE else {})}), 404, 'Back to Accounts', 'user.php')

    def test_what_a_module_adds(self):
        """The modifyuserview hook is given the layout and the row it was given; a title it adds is a line of its own, after the others, and
        a field it puts under one of the page's titles stands in that title's line."""
        keeper = self.staff()
        acctid = self.whole(bufflist='a:0:{}')
        self.does('adds')
        given = Path(self.sessions) / 'given.json'
        self.setting('fixture_account_file', given)
        body = self.show(keeper, f'user.php?op=edit&userid={acctid}')
        given, userinfo, name, joined, buffs = json.loads(given.read_text())
        self.assertEqual((['userinfo', 'user'], '`&Rowan', '', 'a:0:{}'), (given, name, joined, buffs))
        titles = [value.split(',')[0] for key, value in userinfo.items() if value.endswith(',title')]
        self.assertEqual(['Account', 'Character', 'Stats', 'While dead', 'Gold and gear', 'Daily and personal', 'Clan', 'Staff flags', 'Records and stored values', 'Companions and fight'], titles)
        self.assertEqual(['newpassword', 'emailaddress'], [k for k in userinfo if k in ('newpassword', 'emailaddress')])
        self.assertEqual(set(' '.join(FIELDS.values()).split()), {k for k in userinfo if not k.isdigit()})
        found = folds(body)
        self.assertEqual([*LINES, 'Fixture Papers'], [line[0] for line in found])
        self.assertIn('Under the last title', words(found[9][3]))
        self.assertIn('A line there', words(found[9][3]))
        self.assertEqual('Fixture Papers The truth Is out there', words(found[10][3]).split(' Save')[0])
        _, address, fields = self.edit(keeper, acctid)
        self.assertFalse([k for k in fields if k.startswith('fixture')])
        self.assertEqual(['Nothing had changed, so nothing was saved.'], done(self.send(keeper, address, fields)))

    def test_the_three_presses(self):
        keeper = self.staff()
        petition = '&returnpetition=12'
        for field, name, line, label, question, button, said, wrote in (
                ('newday', 'Give a new day', 'Their turns and daily events start over on their next page.', 'Give', 'Grant This Account a New Day?', 'Grant New Day', 'Done. A new day starts on their next page.', {'lasthit': None}),
                ('fixnavs', 'Get them unstuck', 'For a player on a page with no way out.', 'Unstick', "Fix This Account's Navigation?", 'Fix Broken Navs', 'Done. What held them where they were is cleared.', {'allowednavs': '', 'restorepage': '', 'specialinc': ''}),
                ('clearvalidation', 'Let them in without confirming', 'Their email stays unconfirmed.', 'Allow', 'Let This Account Sign In Without Confirming Its Email Address?', 'Allow sign-in without confirmation',
                 'Done. They can sign in without confirming their email.', {'emailvalidation': ''})):
            with self.subTest(press=name):
                acctid = self.whole(login='AcctPress' + field, lasthit='2026-12-01 01:02:03', allowednavs='a:1:{s:10:"forest.php";b:1;}', restorepage='forest.php', specialinc='module:x', emailvalidation='abc')
                address = f'user.php?op=special&userid={acctid}{petition}'
                body = self.show(keeper, f'user.php?op=edit&userid={acctid}{petition}')
                self.assertRegex(body, rf"<b>{name}</b><small>{re.escape(line)}</small>")
                self.assertRegex(body, rf'<button type="submit" class="button" name="{field}" value="1" aria-label="{label}: {name}">{label}</button>')
                before = self.whole_row(acctid)
                body = self.send(keeper, address, {**self.form(body, address), field: '1'}, title='Yeoman Rowan')
                self.assertOnly(acctid, before)
                self.assertEqual(('Rowan', f'user.php?op=edit&userid={acctid}{petition}'), wayout(body))
                self.assertIn(question, words(content(body)))
                self.assertIn(f">{button}</button>", body)
                answer = self.form(body, address)
                self.assertEqual({'confirmed': '1', field: '1'}, {k: v for k, v in answer.items() if not k.endswith('token')})
                body = self.send(keeper, address, answer, title='Yeoman Rowan')
                self.assertEqual(([said], ('Petition 12', 'viewpetition.php?op=view&id=12')), (done(body), wayout(body)))
                self.assertOnly(acctid, before, **wrote)
                self.assertSmall(keeper.request(address, answer), 409, 'Back to the Account', f'user.php?op=edit&userid={acctid}{petition}')

    def test_the_way_out_and_the_pages_under_an_account(self):
        keeper = self.staff()
        acctid = self.whole()
        self.query('UPDATE accounts_output SET output=? WHERE acctid=?', ['<html><head><title>The Square &amp; Co</title></head><body>kept</body></html>', acctid])
        for extra, out in (('', ('Accounts', 'user.php')), ('&returnpetition=44', ('Petition 44', 'viewpetition.php?op=view&id=44'))):
            with self.subTest(petition=extra):
                edit = f'user.php?op=edit&userid={acctid}{extra}'
                body = self.show(keeper, edit, 'Yeoman Rowan')
                self.assertEqual(out, wayout(body))
                acts = re.search(r"</ul>\s*<div class='rz-letteracts rz-sacts'>(.*?)</div>", body, re.S)[1]
                back = '%2Fuser.php%3Fop%3Dedit%26userid%3D' + str(acctid) + extra.replace('&', '%26').replace('=', '%3D')
                self.assertEqual([('Their Page', f'bio.php?char={acctid}&ret={back}', False), ('Debug Log', f'user.php?op=debuglog&userid={acctid}{extra}', False), ('Last Page They Saw', f'user.php?op=lasthit&userid={acctid}', True),
                                  ('Contributor Points', f'donators.php?op=add1&name=AcctWhole&ret={back}', False), ('Ban', f'user.php?op=setupban&userid={acctid}', False)],
                                 [(words(said), bare(href), 'target="_blank" rel="noopener noreferrer"' in rest) for href, rest, said in re.findall(r'<a class="button" href="([^"]+)"([^>]*)>(.*?)</a>', acts)])
                self.assertNotIn('<iframe', body)
                for address in re.findall(r'(?:href|action)="(user\.php\?op=(?:edit|save|special|repair|debuglog)[^"]*)"', content(body)):
                    self.assertEqual(extra != '', 'returnpetition=44' in address, address)
                for label, title in (('Debug Log', "Rowan's Record"), ('Repair', "Repair Rowan's Record"), ('Fixture Notes', 'Fixture Notes')):
                    under = self.link(keeper, self.show(keeper, edit), label, title=title)
                    self.assertEqual(('Rowan', edit), wayout(under))
                    self.assertRegex(under, CURRENT)
                    self.assertNotIn('rz-pagenav', under)
        status, headers, kept = keeper.request(f'user.php?op=lasthit&userid={acctid}') if self.show(keeper, f'user.php?op=edit&userid={acctid}') else None
        self.assertEqual((200, '<html><head><title>The Square &amp; Co</title></head><body>kept</body></html>'), (status, kept))
        self.assertIn('sandbox', headers['Content-Security-Policy'])
        self.query("UPDATE accounts_output SET output='' WHERE acctid=?", [acctid])
        self.assertNotIn('Last Page They Saw', self.show(keeper, f'user.php?op=edit&userid={acctid}'))

    # A module's preferences -----------------------------------------------------------------------------------------

    def test_a_modules_preferences(self):
        keeper = self.staff()
        acctid = self.whole()
        page = f'user.php?op=edit&subop=module&userid={acctid}&module={MODULE}'
        save = f'user.php?op=savemodule&module={MODULE}&userid={acctid}'
        body = self.show(keeper, page, 'Fixture Notes')
        self.assertEqual((("Rowan", f'user.php?op=edit&userid={acctid}'), ["What is set here is Rowan's alone."]), (wayout(body), notes(body)))
        fields = self.form(body, save)
        self.assertEqual({'note': 'none yet', 'marks': '0'}, {k: v for k, v in fields.items() if not k.endswith('token')})
        prefs = lambda: {row['setting']: row['value'] for row in self.query('SELECT setting,value FROM module_userprefs WHERE modulename=? AND userid=?', [MODULE, acctid])}
        self.does('refuses')
        # What the module's hook refuses keeps what was typed too (maintenance task 94; until then 200 with the stored values).
        body = self.send(keeper, save, {**fields, 'note': 'Seen <b>'}, status=400, title='Fixture Notes')
        self.assertIn('Nothing was saved. The fixture says no.', words(re.search(r"<p class='rz-form-refused rz-srefused' role='alert'>.*?</p>", body, re.S)[0]))
        self.assertEqual({}, prefs())
        self.assertEqual(('Seen <b>', '0'), tuple(self.form(body, save)[k] for k in ('note', 'marks')))
        self.does('')
        body = self.send(keeper, save, {**self.form(body, save), 'note': 'Seen <b>', 'marks': '3'}, title='Fixture Notes')
        self.assertEqual((['Saved: note Seen <b>, marks 3.'], {'note': 'Seen <b>', 'marks': '3'}), (done(body), prefs()))
        self.assertEqual(('Seen <b>', '3'), tuple(self.form(body, save)[k] for k in ('note', 'marks')))
        # A value the page refuses (maintenance task 94; until then the small page, and what was typed was gone): 400, the same page with
        # everything typed, a link to each refused box at the top and why beside it. Nothing is saved, and the form stays good.
        typed = {**self.form(body, save), 'note': 'Typed "<i>" & ' + 'W' * 250, 'marks': '1,000'}
        answered = keeper.request(save, typed)
        self.assertEqual('no-store', answered[1]['Cache-Control'])
        refused = self.page(answered, 400, 'Fixture Notes')
        self.assertEqual((('Rowan', f'user.php?op=edit&userid={acctid}'), {'note': 'Seen <b>', 'marks': '3'}), (wayout(refused), prefs()))
        top = re.search(r"<p class='rz-form-refused rz-srefused' role='alert'>(.*?)</p>", refused, re.S)[1]
        self.assertEqual(('Nothing was saved. Look at:', ['A note', 'Marks']), (words(top.split('<a ')[0]), [words(name) for name in re.findall(r'<span>([^<]*)</span>', top)]))
        self.assertEqual(['showformmodule-note', 'showformmodule-marks'], re.findall(r'<a href="#([^"]*)">', top))
        self.assertEqual({'showformmodule-note': 'Too long. It holds 255 characters, and this has 264.', 'showformmodule-marks': 'Use a whole number, with no commas.'},
                         {ident: words(why) for ident, why in re.findall(r"<p class='rz-set-refused' id='([^']*)-wrong'>([^<]*)</p>", refused)})
        for ident in ('showformmodule-note', 'showformmodule-marks'):
            self.assertRegex(refused, rf"<input[^>]* id='{ident}' aria-invalid='true' aria-describedby='{ident}-wrong'")
        self.assertEqual((typed['note'], '1,000'), tuple(self.form(refused, save)[k] for k in ('note', 'marks')))
        # One box refused and one not: both keep what was typed, and the same page saves once it is put right.
        refused = self.send(keeper, save, {**self.form(refused, save), 'note': 'New', 'marks': 'x'}, status=400, title='Fixture Notes')
        self.assertEqual(('New', 'x'), tuple(self.form(refused, save)[k] for k in ('note', 'marks')))
        self.assertNotIn("id='showformmodule-note-wrong'", refused)
        body = self.send(keeper, save, {**self.form(refused, save), 'marks': '4'}, title='Fixture Notes')
        self.assertEqual({'note': 'New', 'marks': '4'}, prefs())
        # A form that is too old is refused as before, a refused value in it or not.
        old_form = self.form(body, save)
        self.query("UPDATE module_userprefs SET value='9' WHERE modulename=? AND userid=? AND setting='marks'", [MODULE, acctid])
        self.assertSmall(keeper.request(save, {**old_form, 'marks': 'x'}), 409, 'Back to the Module', page)
        for module in ('nothere', 'findgem'):
            self.query('UPDATE modules SET active=1 WHERE modulename=?', [module])
            body = self.show(keeper, f'user.php?op=edit&subop=module&userid={acctid}&module={module}')
            self.assertEqual((['This module has nothing to set for Rowan.'], ('Rowan', f'user.php?op=edit&userid={acctid}')), (notes(body), wayout(body)))
            self.assertNotIn('<form', content(body))

    def test_a_hat_is_measured_again_only_when_its_size_or_its_worth_was_changed(self):
        """Maintenance task 89: the editor sends both whatever was touched, and until then every save measured the hat again."""
        keeper = self.staff()
        self.query("UPDATE modules SET active=1 WHERE modulename='haberdasher'")
        kept = self.query("SELECT setting,value FROM module_settings WHERE modulename='haberdasher'")
        self.query("DELETE FROM module_settings WHERE modulename='haberdasher'")
        for name, value in (('lowesthat', '500'), ('sizebase', '2')):
            self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('haberdasher',?,?)", [name, value])
        try:
            for number, (stored, sent, wanted) in enumerate([
                    # Nothing changed: a hat worth less than the starting price, one of another size than today's rule gives, none.
                    (('300', '2'), {}, ('300', '2')), (('2000', '9'), {}, ('2000', '9')), (None, {}, ('0', '0')), (('0', '0'), {}, ('0', '0')),
                    # Either one changed: the size its worth has, and none below the starting price, as before.
                    (('2000', '9'), {'hatsize': '4'}, ('2000', '3')), (('300', '2'), {'hatsize': '5'}, ('0', '0')), (('300', '2'), {'hatgold': '1000'}, ('1000', '2')),
                    (('2000', '3'), {'hatgold': '499'}, ('0', '0')), (None, {'hatgold': '500'}, ('500', '1'))]):
                with self.subTest(stored=stored, sent=sent):
                    acctid = self.whole(login=f'AcctHat{number}')
                    for name, value in zip(('hatgold', 'hatsize'), stored or ()):
                        self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('haberdasher',?,?,?)", [name, acctid, value])
                    save = f'user.php?op=savemodule&module=haberdasher&userid={acctid}'
                    fields = self.form(self.show(keeper, f'user.php?op=edit&subop=module&userid={acctid}&module=haberdasher'), save)
                    self.assertEqual(dict(zip(('hatgold', 'hatsize'), stored or ('0', '0'))), {name: fields[name] for name in ('hatgold', 'hatsize')})
                    self.send(keeper, save, {**fields, **sent})
                    self.assertEqual(dict(zip(('hatgold', 'hatsize'), wanted)),
                                     {row['setting']: row['value'] for row in self.query("SELECT setting,value FROM module_userprefs WHERE modulename='haberdasher' AND userid=?", [acctid])})
        finally:
            self.query("DELETE FROM module_settings WHERE modulename='haberdasher'")
            for row in kept:
                self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('haberdasher',?,?)", [row['setting'], row['value']])

    # The record -----------------------------------------------------------------------------------------------------

    def write(self, actor, target, message, field='', value=0, date='2026-12-01 10:00:00'):
        self.query('INSERT INTO debuglog (date,actor,target,message,field,value) VALUES (?,?,?,?,?,?)', [date, actor, target, message, field, value])

    def test_the_record_has_the_names_the_right_way_round(self):
        keeper = self.staff()
        rowan, maren = self.whole(), self.someone('AcctMaren', name='`3Page `&Maren`0', title='`3Page')
        gone = max(self.made) + 5000
        self.write(rowan, 0, '`^found a gem `bin`b the dirt', 'gems', 1, '2026-12-01 10:00:09')
        self.write(rowan, maren, 'gave 50 gold <b>', 'gold', 50.5, '2026-12-01 10:00:08')
        self.write(keeper.acctid, rowan, 'Administrator changed account password', date='2026-12-01 10:00:07')
        self.write(rowan, rowan, 'changed their own mind', date='2026-12-01 10:00:06')
        self.write(gone, rowan, 'was here', date='2026-12-01 10:00:05')
        self.write(0, rowan, 'did it', date='2026-12-01 10:00:04')
        self.write(None, rowan, 'nobody did', date='2026-12-01 10:00:03')
        self.write(rowan, gone, 'gave more', 'gold', -2, '2026-12-01 10:00:02')
        self.write(maren, 0, 'not theirs', date='2026-12-01 10:00:01')
        body = self.show(keeper, f'user.php?op=debuglog&userid={rowan}', "Rowan's Record")
        self.assertEqual([('found a gem in the dirt', 'gems, 1'), ('gave 50 gold <b>', 'gold, 50.5 · to Page Maren'), ('Administrator changed account password', 'by Knight AcctKeeper · to Yeoman Rowan'),
                          ('changed their own mind', 'to Yeoman Rowan'), ('was here', f'by Account {gone} (deleted) · to Yeoman Rowan'), ('did it', 'by The game · to Yeoman Rowan'), ('nobody did', 'by The game · to Yeoman Rowan'),
                          ('gave more', f'gold, -2 · to Account {gone} (deleted)')], entries(body))
        self.assertNotIn('rz-pager', body)
        # The other side of the gift.
        body = self.show(keeper, f'user.php?op=debuglog&userid={maren}', "Maren's Record")
        self.assertEqual([('gave 50 gold <b>', 'gold, 50.5 · by Yeoman Rowan · to Page Maren'), ('not theirs', '')], entries(body))
        self.query('DELETE FROM debuglog WHERE target=? OR actor=?', [gone, gone])

    def test_the_records_pages_and_the_last_page_they_saw(self):
        keeper = self.staff()
        acctid = self.whole(laston='2025-03-04 18:51:00')
        page = f'user.php?op=debuglog&userid={acctid}'
        body = self.show(keeper, page)
        self.assertEqual((['Nothing is in their record yet.', 'No page is kept for them.'], []), (notes(body), entries(body)))
        self.assertNotIn('See It', body)
        # 100, some about itself, all in one second: the entry's number breaks the tie.
        for n in range(100):
            self.write(acctid, acctid if n % 3 == 0 else 0, f'entry {n:03d}')
        body = self.show(keeper, page)
        self.assertEqual(([f'entry {n:03d}' for n in range(99, -1, -1)], ['No page is kept for them.']), ([said for said, _ in entries(body)], notes(body)))
        self.assertNotIn('rz-pager', body)
        self.write(keeper.acctid, acctid, 'entry 100')
        self.query('UPDATE accounts_output SET output=? WHERE acctid=?', ['<html><head><title>Degolburg Square</title></head></html>', acctid])
        body = self.show(keeper, page)
        self.assertEqual(['101 entries. These are 1 to 100.', 'Degolburg Square, March 4, 2025, 6:51 pm. For when someone is stuck.'], notes(body))
        self.assertIn(f'<a href="user.php?op=lasthit&amp;userid={acctid}" target="_blank" rel="noopener noreferrer">See It</a>', body)
        first = [said for said, _ in entries(body)]
        body = self.link(keeper, body, 'Older')
        self.assertEqual('101 entries. This is number 101.', notes(body)[0])
        self.assertEqual([f'entry {n:03d}' for n in range(100, -1, -1)], first + [said for said, _ in entries(body)])
        self.link(keeper, body, 'Newer')
        self.assertEqual('Their record has 101 entries; this page is past the last of them.', notes(self.show(keeper, page + '&start=500'))[0])
        self.assertEqual(51, len(entries(self.show(keeper, page + '&start=50'))))
        for start in ('-1', 'abc', '1.5'):
            self.allow(keeper.acctid, f'{page}&start={start}')
            self.assertSmall(keeper.request(f'{page}&start={start}'), 400, 'Back to the Account', f'user.php?op=edit&userid={acctid}')

    # The repair -----------------------------------------------------------------------------------------------------

    def test_the_repair_of_each_value(self):
        keeper = self.staff()
        broken = {'prefs': 'broken <b>', 'bufflist': 'broken', 'companions': 'x', 'restorepage': 'https://example.org/', 'badguy': 'not a fight', 'dragonpoints': 'a:2:{i:0;s:2:"at";i:1;i:7;}'}
        fixed = {'prefs': 'a:0:{}', 'bufflist': 'a:0:{}', 'companions': 'a:0:{}', 'restorepage': 'village.php', 'badguy': '', 'dragonpoints': 'a:2:{i:0;s:2:"at";i:1;s:2:"hp";}'}
        cards = lambda body: re.findall(r"<section class='rz-ask rz-srepair' id='repair-([a-z]+)'[^>]*>(.*?)</section>", content(body), re.S)
        for field, (name, fix, logged) in REPAIRS.items():
            with self.subTest(field=field):
                acctid = self.whole(login='AcctFix' + field, **{field: broken[field]})
                page = f'user.php?op=repair&userid={acctid}'
                line = folds(self.show(keeper, f'user.php?op=edit&userid={acctid}'))[9]
                self.assertEqual(("1 can't be read", True), line[1:3])
                body = self.show(keeper, page, "Repair Rowan's Record")
                self.assertEqual((('Rowan', f'user.php?op=edit&userid={acctid}'), ["For an account that can't load. Each broken part has one fix, and it changes nothing else.", 'Everything else in the record is sound.']), (wayout(body), notes(body)))
                (found, card), = cards(body)
                self.assertEqual((field, name), (found, words(re.search(r'<h2[^>]*>(.*?)</h2>', card)[1])))
                self.assertIn("It can't be read. This is what is stored:", card.replace('&#039;', "'"))
                self.assertIn("<pre class='rz-sstored'>" + html.escape(broken[field], quote=True) + '</pre>', card)
                self.assertRegex(card, r"<p class='rz-hint'>[^<]+</p>")
                self.assertIn(f'<p>{fix}</p>', card)
                self.assertRegex(card, rf'<button type="submit" class="button rz-button-primary" aria-label="Fix It: {name}">Fix It</button>')
                before = self.whole_row(acctid)
                request = (f'{page}&field={field}', self.form(body, f'{page}&field={field}'))
                body = self.send(keeper, *request, title="Repair Rowan's Record")
                self.assertEqual(([f'"{name}" is fixed.'], ['Nothing in this record is broken, so there is nothing to fix.'], []), (done(body), notes(body), cards(body)))
                self.assertOnly(acctid, before, **{field: fixed[field]})
                self.assertEqual([f'Administrator AcctKeeper repaired the stored {field}: {logged}'], self.log(acctid))
                self.allow(keeper.acctid, request[0])
                self.assertSmall(keeper.request(*request), 409, 'Back to the Repair', page)
                self.assertEqual('For repairs only', folds(self.show(keeper, f'user.php?op=edit&userid={acctid}'))[9][1])
        acctid = self.whole(login='AcctFixAll', **broken)
        body = self.show(keeper, f'user.php?op=repair&userid={acctid}')
        self.assertEqual([(field, name) for field, (name, *_) in REPAIRS.items()], [(field, words(re.search(r'<h2[^>]*>(.*?)</h2>', card)[1])) for field, card in cards(body)])
        self.assertEqual("6 can't be read", folds(self.show(keeper, f'user.php?op=edit&userid={acctid}'))[9][1])
        # The one whose mended value would not fit has no button, and says why.
        self.put(acctid, dragonpoints='broken', dragonkills=9000)
        card = dict(cards(self.show(keeper, f'user.php?op=repair&userid={acctid}')))['dragonpoints']
        self.assertIn("There is no fix for this one here: what it would be mended to doesn't fit where it is stored.", words(card))
        self.assertNotIn('<form', card)

    # Who, and in what frame -----------------------------------------------------------------------------------------

    def test_who_is_refused(self):
        acctid = self.whole()
        addresses = ['user.php', f'user.php?op=edit&userid={acctid}', f'user.php?op=debuglog&userid={acctid}', f'user.php?op=repair&userid={acctid}', f'user.php?op=lasthit&userid={acctid}']
        before = self.whole_row(acctid)
        staff, player = self.staff('AcctNoFlag', PETITIONS | COMMENTS | DONATIONS), self.player('AcctPlayer')
        for client in (staff, player):
            for address in addresses:
                self.allow(client.acctid, address)
                status, _, body = client.request(address)
                self.assertNotEqual(200, status, address)
                self.assertNotIn('Rowan', body)
                self.put(client.acctid, alive=1, hitpoints=100, loggedin=1)
        for address in addresses:
            status, headers, body = Browser(self.port).request(address)
            self.assertNotIn('Rowan', body)
            self.assertNotIn('rz-staffnav', body)
        self.assertOnly(acctid, before)

    def test_markup_and_letters_that_are_not_ones(self):
        keeper = self.staff()
        nasty = '<i>{nav}</i> %s'
        acctid = self.whole(login='AcctNasty', name=f'`2{nasty} `&{nasty}`0', title=f'`2{nasty}', weapon=nasty, emailaddress='w' * 100 + '@example.org', prefs='<script>x' + 'W' * 4087, race='')
        whole = html.escape(f'{nasty} {nasty}').replace('{', '&#123;').replace('}', '&#125;')
        for address, title in ((f'user.php?op=edit&userid={acctid}', whole), (f'user.php?op=debuglog&userid={acctid}', html.escape(nasty).replace('{', '&#123;').replace('}', '&#125;') + '&#039;s Record'),
                               (f'user.php?op=repair&userid={acctid}', None), ('user.php?q=AcctNasty', 'Accounts')):
            with self.subTest(address=address):
                body = self.show(keeper, address)
                if title:
                    self.assertIn(f'<h1 class="rz-title">{title}</h1>', body)
                self.assertNotIn('<i>', content(body))
                self.assertNotIn('<script>x', body)
        self.assertIn('Level 8 ', words(content(self.show(keeper, f'user.php?op=edit&userid={acctid}'))))

    def test_an_older_template_and_the_safe_frame_give_whole_pages(self):
        acctid = self.whole(prefs='broken')
        def read(client):
            for address in ('user.php', f'user.php?op=edit&userid={acctid}', f'user.php?op=edit&subop=module&userid={acctid}&module={MODULE}', f'user.php?op=debuglog&userid={acctid}', f'user.php?op=repair&userid={acctid}'):
                body = self.show(client, address)
                self.assertRegex(body, r'<link rel="stylesheet" href="assets/ui/staff\.css\?v=')
                self.assertIn('Rowan', body)
                yield address, body
            _, address, fields = self.edit(client, acctid, gems='x')
            self.assertIn('Nothing was saved.', self.send(client, address, fields, 400))
        with self.older_template('way|staff|pagenav', 8):
            client = self.staff('AcctOlder')
            for address, body in read(client):
                self.assertTrue(address == 'user.php' or wayout(body) or '>Accounts<' in body or 'Rowan</span></a>' in body, address)
        with self.safe_frame():
            client = self.staff('AcctSafe')
            for address, body in read(client):
                self.assertTrue(address == 'user.php' or wayout(body), address)


if __name__ == '__main__':
    unittest.main()
