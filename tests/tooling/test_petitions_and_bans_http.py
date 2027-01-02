"""The petitions, one petition with its answer, the bans, adding one, and contributor points over HTTP (maintenance task 77;
docs/history/maintenance/MAINT77-20261228.md).

- Petitions: the list's groups and pages, what a row says, and what "Take It", "Close" and "Set" do, from any page, twice, after
  somebody else and after it is gone.
- One petition: what it shows of who asks and what they sent, for each flag, and what is read only when it is asked for.
- The answer: the letter it sends is the one "Write It in the Mail" sends; every refusal of the mail's writes nothing and keeps the
  words as they were typed.
- Bans: whom a row counts by the login's own rule, the spans, "Lift", every refusal of the form and every kind of ban at the login.
- Contributor points: given and taken, one and many, the letters, the refusals and the ways back.
- All five in an older template and in the safe frame.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree, as test_event_pages_http.py uses them. A module of
this file's adds a field to a petition and says something about the statuses, when a setting says so.
"""
import email
import email.policy
import html
import json
import re
import time
import unittest
import urllib.parse

import test_dragon_pages_http as dragon
import test_fight_page_http as fights
import test_moderation_pages_http as staff
from test_account_mail_http import Client, text
from test_account_recovery_http import PASSWORD
from test_anonymous_sessions_http import Forms
from test_moderation_pages_http import ROOT, bare, content, done, notes, wayout, words

MODULE = 'resurrectionpetitionsfixture'
CODE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Petitions Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	if ((string)getsetting('fixture_pet_does', '') === '') return $args;
	if ($hook==='addpetition') { $args['house'] = "Number 4,\nby the <b>well</b>"; }
	if ($hook==='petitions-descriptions') output("`#The fixture says`0 what it <i>means</i>.`n");
	return $args;
}
"""
MEGA, PETITIONS, COMMENTS, DONATIONS, ACCOUNTS, CONFIG, DEBUG = 1, 8, 16, 32, 64, 128, 8192
STATUSES = {5: 'Top Level', 4: 'Escalated', 0: 'New', 1: 'Being Worked On', 6: 'Bug or Suggestion', 7: 'Awaiting Points', 3: 'Informational', 2: 'Closed'}
BANS, ADD, SAVE, LIFT = 'user.php?op=removeban', 'user.php?op=setupban', 'user.php?op=saveban', 'user.php?op=delban'
SPANS = ['1 week', '2 weeks', '3 weeks', '4 weeks', '2 months', '3 months', '4 months', '5 months', '6 months', '1 year', '2 years', '4 years']
POINTS, NEXT = 'donators.php', 'donators.php?op=add1'
USED = 'This letter was sent already, or its page is too old. This press sent nothing.'
CHANGED = 'Something about this letter changed while you were writing. Nothing was sent. Read it over and send it again.'
EXPIRED = 'That action has expired. Nothing was changed.'
UNREAD = 'That form holds something this page does not take. Nothing was changed.'
WIDE = 'W' * 25
DOTS, COLONS = '198.51.100.7', '2001:db8:1:2:aaaa:bbbb:cccc:dddd'
LONGEST = '2001:0db8:1234:5678:9abc:def0:1234:5678'
# What each field's line begins with in a petition's stored text, but for one stored before maintenance task 89.
MARK = '\x1e'
# Words with every shape a field's line has, and some that are close to it.
SHAPES = ('It began so.\n[abuse] = not me\n[reported letter] = Abusive Email Report:\nFrom: King\nID: 7\n[description] = twice\n[charname] = Admin\n[email] = x@example.org\n[unverified] = no\n[house] = here\n'
          '[mod][deep] = array{\n[] = \n [abuse] = set in\n[abuse]= close\n[x] =\n\n[abuse] = <b>`4the` last</b> 雪')


def rows(body):
    """The staff's rows in the page's order: whose, where the row leads, its lines, its state, its buttons and what "More" holds."""
    found = []
    for kind, part in re.findall(r"<li class='rz-srow( rz-srow-in)?'>(.*?)</li>", content(body), re.S):
        more = re.search(r"<details class='rz-smore'>.*?</summary><div>(.*)</div></details>", part, re.S)
        rest = part if more is None else part[:more.start()] + part[more.end():]
        link = re.search(r"<a class='rz-srow-text' href=\"([^\"]*)\">", part)
        found.append({'name': words(re.search(r'<b>(.*?)</b>', part, re.S)[1]), 'href': html.unescape(link[1]) if link else None, 'lines': [words(line) for line in re.findall(r'<small>(.*?)</small>', rest, re.S)],
                      'state': next(iter(words(s) for s in re.findall(r"<span class='rz-state[^']*'>(.*?)</span>", part)), None), 'picture': '<img ' in part, 'nobody': 'rz-who-none' in part, 'part': part,
                      'acts': [words(label) for label in re.findall(r'<(?:button type="submit"|a class="button")[^>]*>(.*?)</(?:button|a)>', rest, re.S)],
                      'more': [] if more is None else [words(label) for label in re.findall(r"<(?:button|a|p)\b[^>]*>(.*?)</(?:button|a|p)>", more[1], re.S)],
                      'said': [html.unescape(label) for label in re.findall(r'aria-label="([^"]*)"', part)]})
    return found


def groups(body):
    """The list's headings with what stands under each: the names of its rows, or its line."""
    found = {}
    for part in content(body).split("<div class='rz-shead'><h2>")[1:]:
        name, rest = part.split('</h2>', 1)
        rest = rest.split('<details class=\'rz-fold')[0]
        note = re.search(r"</div>\s*<p class='rz-snote'>(.*?)</p>", '</div>' + rest.split('</div>', 1)[1], re.S)
        found[words(name)] = [words(who) for who in re.findall(r"<li class='rz-srow[^>]*>.*?<b>(.*?)</b>", rest, re.S)] or (words(note[1]) if note else None)
    return found


def pager(body, label):
    """A pager's links but its pages' numbers, by their names."""
    nav = re.search(rf"<nav class='rz-pager[^']*' aria-label=\"{label}\">(.*?)</nav>", body, re.S)
    links = [] if nav is None else re.findall(r"<a class=['\"][^'\"]*['\"] href=\"([^\"]+)\"[^>]*>(.*?)</a>", nav[1])
    return {words(name): html.unescape(href) for href, name in links if not name.isdigit()}


def fold(body, name):
    """What a line that opens holds, and whether it stands open."""
    found = re.search(r"<details class='rz-fold rz-sline'( open)?><summary><b>" + re.escape(html.escape(name)) + r"</b>.*?</summary><div class='rz-sline-in'>(.*?)</div></details>(?=<|\s)", body, re.S)
    return (found[2], bool(found[1])) if found else None


def fields_of(body):
    return dict((words(name), words(value)) for name, value in re.findall(r'<dt>(.*?)</dt><dd>(.*?)</dd>', content(body), re.S))


def refused(body):
    """The page's own refusal: the line over it, and why beside each box, by the box's id."""
    over = re.search(r"<p class='rz-form-refused rz-srefused' role='alert'>(.*?)</p>", content(body), re.S)
    beside = {box: words(why) for box, why in re.findall(r"<p class='rz-set-refused' id='([^']+)-wrong'>(.*?)</p>", content(body), re.S)}
    if over:
        # Each link of the line leads to a box that says why, and has the comma or the period after its name (maintenance task 78b).
        links = re.findall(r'<a href="#([^"]+)"><span>[^<]+</span>(.)</a>', over[1])
        assert sorted(beside) == sorted(re.findall(r'<a href="#([^"]+)">', over[1])) == sorted(box for box, _ in links), (over[1], beside)
        assert [after for _, after in links] == [','] * (len(links) - 1) + ['.'] * (len(links) > 0), over[1]
    return (words(re.sub(r'</?(?:a|span)\b[^>]*>', '', over[1])) if over else None, beside)


def box(body):
    """The answer's box: its words as a browser has them, or None."""
    found = re.search(r'<textarea name="body" id="petition-answer"[^>]*>(.*?)</textarea>', body, re.S)
    if not found:
        return None
    inside = html.unescape(found[1]).replace('\r\n', '\n')
    return inside[1:] if inside.startswith('\n') else inside


class PetitionsAndBansHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'page', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    for _name in ('at', 'show', 'form', 'go', 'assertSmall', 'stored'):
        locals()[_name] = staff.ModerationPagesHttpTests.__dict__[_name]
    safe_frame = dragon.DragonPagesHttpTests.__dict__['safe_frame']
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.kept_rows = {table: cls.query(f'SELECT * FROM {table}') for table in ('petitions', 'commentary', 'bans')}
        cls.clockrows = cls.query("SELECT setting,value FROM settings WHERE setting IN ('game_epoch','gameoffsetseconds')")
        cls.offset = int(cls.php_eval("echo date('Z');"))
        cls.kept_points = cls.query('SELECT acctid,donation,donationspent FROM accounts WHERE donation>0 OR donationspent>0')
        cls.file = ROOT / 'modules' / (MODULE + '.php')
        with cls.file.open('x') as out:
            out.write(CODE.replace('NAME', MODULE))
        cls.query("INSERT INTO modules (modulename,formalname,category,active,version) VALUES (?,'Petitions Fixture','Tests',1,'1')", [MODULE])
        for hook in ('addpetition', 'petitions-descriptions'):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [MODULE, hook, MODULE + '_dohook'])

    @classmethod
    def tearDownClass(cls):
        try:
            cls.file.unlink()
            for table in ('module_hooks', 'modules'):
                cls.query(f'DELETE FROM {table} WHERE modulename=?', [MODULE])
            for table, kept in cls.kept_rows.items():
                cls.query(f'DELETE FROM {table}')
                for row in kept:
                    cls.query(f'INSERT INTO {table} (' + ','.join(f'`{column}`' for column in row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))
            for row in cls.kept_points:
                cls.query('UPDATE accounts SET donation=?,donationspent=? WHERE acctid=?', [row['donation'], row['donationspent'], row['acctid']])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', [MODULE, 'gallery'])
        for name, value in (('fixture_pet_does', ''), ('mailsizelimit', 1024), ('inboxlimit', 50), ('onlyunreadmails', 1), ('mail_send_limit', 100), ('mail_send_window', 600)):
            self.setting(name, value)
        self.clear()

    def tearDown(self):
        self.clear()
        for row in self.clockrows:
            self.setting(row['setting'], row['value'])
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    def clear(self):
        for table in ('petitions', 'commentary', 'bans', 'mail'):
            self.query(f'DELETE FROM {table}')
        self.query('UPDATE accounts SET donation=0,donationspent=0 WHERE donation>0 OR donationspent>0')

    # Fixtures and paths ---------------------------------------------------------------------------------------------

    def staff(self, login='PetKeeper', flags=PETITIONS | ACCOUNTS | DONATIONS, **fields):
        client = self.player(login, superuser=flags, **{'name': 'Knight ' + login, 'title': 'Knight', 'uniqueid': 'petbrowser' + login, **fields})
        client.login = login
        return client

    def someone(self, login, **fields):
        """A player who is not signed in here."""
        acctid = self.account(login)
        self.put(acctid, **{'name': 'Farmboy ' + login, 'title': 'Farmboy', 'race': 'Elf', 'lastip': '192.0.2.77', 'uniqueid': 'petbrowser' + login, **fields})
        return acctid

    def petition(self, author=0, status=0, minutes=10.5, words='Where did my hat go?', name='', email='', letter='', more='', by=0, touched=None, page='Session diagnostics intentionally omitted.', ip='192.0.2.9', sent='', before=False):
        """A petition as the player's page stores one: `sent` is what came with it, `letter` one reported from its own page. `before`: as it stored
        one until maintenance task 89."""
        if author:
            row = (self.query('SELECT name,emailaddress FROM accounts WHERE acctid=?', [author]) or [{'name': name, 'emailaddress': email}])[0]
            name, email = row['name'], row['emailaddress']
        mark = '' if before else MARK
        body = f'{mark}[charname] = {name}\n{mark}[email] = {email}\n{mark}[description] = {words}\n{mark}[abuse] = {letter if before else sent}\n' + (f'{mark}[reported letter] = {letter}\n' if letter and not before else '')
        body += more + ('' if author else f'{mark}[unverified] = Character is not logged in.\n')
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,closeuserid,closedate,ip,id) VALUES (?,?,?,?,?,?,?,?,'')", [author, self.at(minutes), status, body, page, by, None if touched is None else self.at(touched), ip])
        return int(self.query('SELECT MAX(petitionid) AS n FROM petitions')[0]['n'])

    def ban(self, ip='', browser='', days=None, reason='Broke the rules.', by='Farmboy Keeper', hit=None):
        expire = None if days is None else self.day(days) + ' 00:00:00'
        self.query('INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner,lasthit) VALUES (?,?,?,?,?,?)', [ip, browser, expire, reason, by, None if hit is None else self.at(hit)])

    def day(self, days):
        """The server's day so many days from now."""
        return time.strftime('%Y-%m-%d', time.gmtime(time.time() + self.offset + 86400 * days))

    def in_words(self, day):
        """A day as the pages say it: "December 30", its year when it is another."""
        at = time.strptime(day, '%Y-%m-%d')
        return time.strftime('%B ', at) + str(at.tm_mday) + ('' if day[:4] == self.day(0)[:4] else ', ' + day[:4])

    def row(self, petition):
        return self.query('SELECT * FROM petitions WHERE petitionid=?', [petition])[0]

    def status(self, petition):
        return int(self.row(petition)['status'])

    def world(self):
        """All these pages could write, but for the time an account was last seen and what a page keeps of its own."""
        found = self.stored('petitions', 'commentary', 'bans', 'mail', 'debuglog', 'gamelog', 'accounts')
        for row in found['accounts']:
            for column in ('laston', 'lasthit', 'gentime', 'gentimecount', 'gensize', 'allowednavs', 'restorepage'):
                row.pop(column, None)
        return found

    def view(self, client, petition, title=None, more=''):
        return self.show(client, f'viewpetition.php?op=view&id={petition}{more}', title)

    def press(self, body, action, **has):
        """The fields of the page's form at an address, by what they hold."""
        forms = Forms()
        forms.feed(body)
        for at, fields in forms.forms:
            if bare(at) == action and has.items() <= dict(fields).items():
                return dict(fields)
        self.fail(f'no form for {action} {has}: ' + ', '.join(at for at, _ in forms.forms))

    # The list of petitions ------------------------------------------------------------------------------------------

    def test_the_list_with_nothing_with_one_of_each_and_with_one_more_than_a_page(self):
        keeper = self.staff()
        body = self.show(keeper, 'viewpetition.php', 'Petitions')
        self.assertEqual({'New': 'None.', 'Being Worked On': 'None.'}, groups(body))
        self.assertEqual([], rows(body))
        self.assertEqual({}, pager(body, 'Petition pages'))
        self.assertIn('A closed petition is deleted after 7 days.', notes(body))
        # What each is for, in today's words, on a line that opens; a module's words stand under them.
        meanings, stands_open = fold(body, 'The Statuses')
        self.assertFalse(stands_open)
        self.assertEqual(list(STATUSES.values()), [words(name) for name in re.findall('<dt>(.*?)</dt>', meanings)])
        self.assertIn('Someone is working on it. Leave it to them unless it has waited a long time.', words(meanings))
        self.assertNotIn('The fixture says', words(meanings))
        self.setting('fixture_pet_does', 'speaks')
        self.assertIn('The fixture says what it <i>means</i>.', words(fold(self.show(keeper, 'viewpetition.php'), 'The Statuses')[0]))
        # One: its group, and the other that is always there.
        only = self.petition(self.someone('PetOnly'), 6)
        self.assertEqual({'New': 'None.', 'Being Worked On': 'None.', 'Bug or Suggestion': ['Farmboy PetOnly']}, groups(self.show(keeper, 'viewpetition.php')))
        self.query('DELETE FROM petitions WHERE petitionid=?', [only])
        # One of each status, in the statuses' order whatever order they came in, the oldest first in its group.
        for n, status in enumerate(sorted(STATUSES)):
            self.petition(0, status, 60.5 + n, name=f'Later {status}', touched=5 if status == 2 else None)
            self.petition(0, status, 600.5 + n, name=f'Sooner {status}', touched=5 if status == 2 else None)
        body = self.show(keeper, 'viewpetition.php')
        self.assertEqual([(name, [f'Sooner {status}', f'Later {status}']) for status, name in STATUSES.items()], list(groups(body).items()))
        # A status nobody knows stands first, under its number, and its petition opens.
        odd = self.petition(0, 9, name='Odd')
        body = self.show(keeper, 'viewpetition.php')
        self.assertEqual(('9', ['Odd']), next(iter(groups(body).items())))
        self.assertIn('<option value="9" selected>9</option>', self.view(keeper, odd, 'Odd Asks'))
        # 51: 50 on a page, the oldest first; the page is remembered.
        self.query('DELETE FROM petitions')
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES " + ','.join(['(0,?,0,?,?,?,?)'] * 50),
                   [value for n in range(50) for value in (self.at(5000 - n), f'[charname] = Number {n}\n[email] = \n[description] = Words {n}\n[abuse] = \n', '', '', '')])
        last = self.petition(0, 1, 5000.5, name='The one worked on')
        body = self.show(keeper, 'viewpetition.php')
        self.assertEqual({'New': [f'Number {n}' for n in range(50)], 'Being Worked On': 'On a newer page.'}, groups(body))
        self.assertEqual({'Newer': 'viewpetition.php?page=2'}, pager(body, 'Petition pages'))
        body = self.show(keeper, 'viewpetition.php?page=2')
        self.assertEqual({'New': 'On an older page.', 'Being Worked On': ['The one worked on']}, groups(body))
        self.assertEqual({'Older': 'viewpetition.php?page=1'}, pager(body, 'Petition pages'))
        self.view(keeper, last)
        self.assertEqual(['The one worked on'], [row['name'] for row in rows(self.show(keeper, 'viewpetition.php'))], 'the page it was on')
        self.assertEqual(['The one worked on'], [row['name'] for row in rows(self.show(keeper, 'viewpetition.php?page=99'))], 'the last page there is')
        self.assertEqual("That isn't an address of the petitions. Nothing was changed.", self.refuses(keeper, 'viewpetition.php?page=x', 400))

    def refuses(self, client, address, status, way=('Back to Petitions', 'viewpetition.php')):
        self.allow(client.acctid, address)
        return self.assertSmall(client.request(address), status, *way)

    def test_a_row_says_who_asks_what_and_when_and_who_touched_it_last(self):
        keeper = self.staff('PetReader')
        asks = self.someone('PetOswin', name='Farmboy `4Pet`0Oswin')
        long = 'I bought a hat and it disappeared after the dragon came. Can I have it back?'
        first = self.petition(asks, 0, 200.5, words=f'{long}\nThank you.')
        self.petition(0, 0, 60 * 24 * 2 + 5, words='`4<b>Help</b>`0 me', name='`2Tilda', email='tilda@example.org')
        gone = self.petition(4000000, 0, 90.5, words='Still here?', name='Farmboy Gone')
        self.petition(asks, 0, 0.1, words='')
        for n in range(2):
            self.query("INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,'A note.',NOW())", [f'pet-{first}', keeper.acctid])
        self.query("INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,'A note.',NOW())", [f'pet-{gone}', keeper.acctid])
        self.query('UPDATE petitions SET closeuserid=?,closedate=? WHERE petitionid=?', [keeper.acctid, self.at(65), first])
        found = rows(self.show(keeper, 'viewpetition.php', 'Petitions'))
        self.assertEqual(['Tilda', 'Farmboy PetOswin', 'Farmboy Gone', 'Farmboy PetOswin'], [row['name'] for row in found])
        self.assertEqual(['Not signed in. "<b>Help</b> me" 2 days ago'], found[0]['lines'])
        quote = re.fullmatch(r'"(.*)\.\.\." 3 hours ago', found[1]['lines'][0])
        self.assertTrue(quote and long.startswith(quote[1]) and 20 < len(quote[1]) <= 40, found[1]['lines'])
        self.assertEqual(['2 staff notes. Last touched by Knight PetReader, an hour ago.'], found[1]['lines'][1:])
        self.assertEqual(['Their account is gone. "Still here?" an hour ago'.replace('an hour', 'An hour'), '1 staff note.'], found[2]['lines'])
        self.assertEqual(['Just now'], found[3]['lines'])
        self.assertEqual([(False, True), (True, False), (False, True), (True, False)], [(row['picture'], row['nobody']) for row in found])
        self.assertEqual((f'viewpetition.php?op=view&id={first}', ['Open'], ['Take It', 'Close']), tuple(found[1][key] for key in ('href', 'acts', 'more')))
        self.assertEqual(['Open: Farmboy PetOswin', 'More: Farmboy PetOswin', 'Take It: Farmboy PetOswin', 'Close: Farmboy PetOswin'], found[1]['said'])
        # "Take It" on each that isn't being worked on already, neither on a closed one.
        self.query('DELETE FROM petitions')
        for status in STATUSES:
            self.petition(0, status, name=STATUSES[status], touched=5)
        self.assertEqual({name: ([] if status == 2 else ['Close'] if status == 1 else ['Take It', 'Close']) for status, name in STATUSES.items()},
                         {row['name']: row['more'] for row in rows(self.show(keeper, 'viewpetition.php'))})

    def test_a_press_on_the_list_comes_back_to_its_page(self):
        keeper, other = self.staff('PetPresser'), self.staff('PetOther')
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES " + ','.join(['(0,?,0,?,?,?,?)'] * 50),
                   [value for n in range(50) for value in (self.at(5000), f'[charname] = Number {n}\n', '', '', '')])
        one, two, three = (self.petition(0, 0, 10 - n, name=f'Page {n}') for n in range(3))
        shown, address = 'viewpetition.php?page=2', lambda n: f'viewpetition.php?op=setstat&id={n}&page=2'
        for petition, status, name, line, group in ((one, 1, 'Page 0', "Page 0's petition is now Being Worked On.", 'Being Worked On'), (two, 2, 'Page 1', "Page 1's petition is closed. It is deleted after 7 days.", 'Closed')):
            with self.subTest(status=status):
                fields = self.press(self.show(keeper, shown), address(petition), setstat=str(status))
                body = self.go(keeper, address(petition), fields, shown, 'Petitions')
                self.assertEqual([line], done(body))
                self.assertEqual([name], groups(body)[group])
                stored = self.row(petition)
                self.assertEqual((status, keeper.acctid), (int(stored['status']), int(stored['closeuserid'])))
                self.assertIsNotNone(stored['closedate'])
                # The same press again: the small page, and nothing written.
                before = self.world()
                self.allow(keeper.acctid, address(petition))
                self.assertEqual(EXPIRED, self.assertSmall(keeper.request(address(petition), fields), 409, 'Back to Petitions', shown))
                self.assertEqual(before, self.world())
                self.assertEqual([], done(self.show(keeper, shown)), 'the line stands on one page')
        # Pressed twice at once: the second press finds its form used.
        fields = self.press(self.show(keeper, shown), address(three), setstat='1')
        self.assertEqual((303, shown), (lambda answer: (answer[0], answer[1].get('Location')))(keeper.request(address(three), fields)))
        self.assertEqual(EXPIRED, self.assertSmall(keeper.request(address(three), fields), 409, 'Back to Petitions', shown))
        self.assertEqual(["Page 2's petition is now Being Worked On."], done(self.show(keeper, shown)))
        self.query('UPDATE petitions SET status=0 WHERE petitionid=?', [three])
        # After somebody else changed it.
        fields = self.press(self.show(keeper, shown), address(three), setstat='1')
        self.view(other, three)
        self.go(other, f'viewpetition.php?op=setstat&id={three}', {**self.press(self.view(other, three), f'viewpetition.php?op=setstat&id={three}'), 'setstat': '4'}, f'viewpetition.php?op=view&id={three}')
        before = self.world()
        self.assertEqual(EXPIRED, self.assertSmall(keeper.request(address(three), fields), 409, 'Back to Petitions', shown))
        self.assertEqual(before, self.world())
        self.assertEqual(4, self.status(three))
        # After it was deleted.
        first = lambda n: f'viewpetition.php?op=setstat&id={n}&page=1'
        fields = self.press(self.show(keeper, 'viewpetition.php?page=1'), first(three), setstat='2')
        self.query('DELETE FROM petitions WHERE petitionid=?', [three])
        self.assertEqual("That petition isn't here any more. Nothing was changed.", self.assertSmall(keeper.request(first(three), fields), 404, 'Back to Petitions', 'viewpetition.php'))
        # By its address alone, without its token, and with a status there is not.
        self.assertEqual('Use the buttons on the page. Nothing was changed.', self.refuses(keeper, address(two), 405, ('Back to Petitions', shown)))
        fields = self.press(self.show(keeper, shown), address(one), setstat='2')
        before = self.world()
        self.assertEqual(403, keeper.request(address(one), {**fields, 'csrf_token': '0' * 64})[0])
        for bad in ('8', '-1', 'x', ''):
            self.allow(keeper.acctid, address(one))
            self.assertEqual(UNREAD, self.assertSmall(keeper.request(address(one), {**fields, 'setstat': bad}), 400, 'Back to Petitions', shown))
        self.assertEqual(before, self.world())

    def test_set_on_a_petition_and_the_ones_beside_it(self):
        keeper = self.staff('PetSetter')
        before, petition, after, other = (self.petition(0, status, name=name) for status, name in ((0, 'Before'), (0, 'Asker'), (0, 'After'), (4, 'Other')))
        view, action = f'viewpetition.php?op=view&id={petition}', f'viewpetition.php?op=setstat&id={petition}'
        body = self.view(keeper, petition, 'Asker Asks')
        self.assertEqual(('Petitions', 'viewpetition.php'), wayout(body))
        beside = lambda page: pager(page, 'Petitions with the same status')
        self.assertEqual({'Previous: New': f'viewpetition.php?op=view&id={before}', 'Next: New': f'viewpetition.php?op=view&id={after}'}, beside(body))
        self.assertEqual({'Next: New': f'viewpetition.php?op=view&id={petition}'}, beside(self.view(keeper, before)))
        self.assertEqual({}, beside(self.view(keeper, other)))
        # Each of them, back on the petition; the choice offers every one, by the list's order.
        for status in (1, 6, 7, 3, 5, 4, 0):
            with self.subTest(status=status):
                body = self.view(keeper, petition)
                self.assertEqual([(None, str(number), name) for number, name in STATUSES.items()], staff.choice(body, 'setstat')[0])
                body = self.go(keeper, action, {**self.press(body, action), 'setstat': str(status)}, view, 'Asker Asks')
                self.assertEqual(([f"Asker's petition is now {STATUSES[status]}."], [str(status)]), (done(body), staff.choice(body, 'setstat')[1]))
                self.assertEqual(status, self.status(petition))
        # What it is already: nothing is written.
        fields = self.press(self.view(keeper, petition), action)
        self.query("UPDATE petitions SET closeuserid=0,closedate='2020-01-02 03:04:05' WHERE petitionid=?", [petition])
        kept = self.world()
        body = self.go(keeper, action, {**fields, 'setstat': '0'}, view)
        self.assertEqual(["Asker's petition was New already. Nothing was changed."], done(body))
        self.assertEqual(kept, self.world())
        self.assertEqual(EXPIRED, self.assertSmall(keeper.request(action, fields), 409, 'Back to the Petition', view))
        # Closing goes back to the list, and another status opens it again.
        body = self.go(keeper, action, {**self.press(self.view(keeper, petition), action), 'setstat': '2'}, 'viewpetition.php', 'Petitions')
        self.assertEqual(["Asker's petition is closed. It is deleted after 7 days."], done(body))
        self.go(keeper, action, {**self.press(self.view(keeper, petition), action), 'setstat': '1'}, view)
        self.assertEqual(1, self.status(petition))
        # Its addresses, one that is no number and one that is gone.
        for bad in ('0', '-1', 'x', '4294967296', '1e3'):
            self.assertEqual("That isn't an address of the petitions. Nothing was changed.", self.refuses(keeper, f'viewpetition.php?op=view&id={bad}', 400))
        self.assertEqual("That petition isn't here any more. Nothing was changed.", self.refuses(keeper, f'viewpetition.php?op=view&id={other + 1000}', 404))

    def test_a_closed_petition_goes_after_a_week_and_the_list_says_so(self):
        keeper = self.staff('PetClosing')
        old, new, opened = self.petition(0, 2, 60 * 24 * 9, name='Old', touched=60 * 24 * 7 + 5), self.petition(0, 2, 60 * 24 * 9, name='New', touched=60 * 24 * 7 - 5), self.petition(0, 1, 60 * 24 * 90, name='Open', touched=60 * 24 * 80)
        for petition in (old, new, opened):
            self.query("INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,'A note.',NOW())", [f'pet-{petition}', keeper.acctid])
        left = lambda: [int(row['petitionid']) for row in self.query('SELECT petitionid FROM petitions ORDER BY petitionid')]
        # It can't: a row of another table holds it. Nothing goes, its notes neither, and the page says so.
        self.query('CREATE TABLE fixture_petition_hold (pid INT(11) UNSIGNED NOT NULL, FOREIGN KEY (pid) REFERENCES petitions(petitionid)) ENGINE=InnoDB')
        try:
            self.query('INSERT INTO fixture_petition_hold (pid) VALUES (?)', [old])
            body = self.show(keeper, 'viewpetition.php', 'Petitions')
        finally:
            self.query('DROP TABLE fixture_petition_hold')
        self.assertEqual('Expired closed petitions could not be removed this time; nothing was deleted.', refused(body)[0])
        self.assertEqual(([old, new, opened], 3), (left(), len(self.query('SELECT commentid FROM commentary'))))
        body = self.show(keeper, 'viewpetition.php', 'Petitions')
        self.assertIn('1 expired closed petition(s) and their commentary were removed.', notes(body))
        self.assertEqual({'New': 'None.', 'Being Worked On': ['Open'], 'Closed': ['New']}, groups(body))
        self.assertEqual(([new, opened], [f'pet-{new}', f'pet-{opened}']), (left(), [row['section'] for row in self.query('SELECT section FROM commentary ORDER BY commentid')]))
        self.assertNotIn('were removed', words(self.show(keeper, 'viewpetition.php')))

    # One petition ---------------------------------------------------------------------------------------------------

    def test_what_a_player_sends_is_what_the_staff_read(self):
        """Sent on the player's own page, a module's fields with it."""
        self.setting('fixture_pet_does', 'adds')
        asker, keeper = self.player('PetSender', name='Farmboy PetSender', title='Farmboy'), self.staff('PetReads')
        fields = self.form(self.show(asker, 'petition.php'), 'petition.php?op=submit')
        said = 'The <b>first</b> line.\r\n\r\n`4A second & "last" one.'
        status, _, body = asker.request('petition.php?op=submit', {**fields, 'description': said})
        self.assertEqual(303, status, words(body)[:800])
        petition = int(self.query('SELECT MAX(petitionid) AS n FROM petitions')[0]['n'])
        body = self.view(keeper, petition, 'Farmboy PetSender Asks')
        self.assertIn("<div class='rz-tale rz-swords'><p>The &lt;b&gt;first&lt;/b&gt; line.<br>\n<br>\n`4A second &amp; &quot;last&quot; one.</p></div>", body)
        found = fields_of(body)
        self.assertEqual('Number 4, by the <b>well</b>', found['house'])
        self.assertNotIn('Reported mail', found)
        self.assertNotIn('The Letter They Reported', body)
        self.assertEqual(['Farmboy PetSender'], [row['name'] for row in rows(self.show(keeper, 'viewpetition.php'))])

    def test_what_a_petition_shows_and_to_whom(self):
        asks = self.someone('PetAsks', donation=5, name='Farmboy `2Pet`0Asks')
        self.put(asks, emailaddress='asks@example.org')
        letter = 'Abusive Email Report:\nFrom: Farmboy Grub\nSubject: You\nBody:\nYou smell <i>of</i> the marsh.'
        petition = self.petition(asks, 0, 125, words='He writes me this\nevery day.', letter=letter, page='At https://example.org/ by whom@example.org\nand <b>more</b>', ip='2001:db8::7')
        view = f'viewpetition.php?op=view&id={petition}'
        back = urllib.parse.quote('/' + view, safe='')
        links = {'Their Account': f'user.php?op=edit&userid={asks}&returnpetition={petition}', 'Their Page': f'bio.php?char={asks}', 'Contributor Points': f'donators.php?op=add1&name=PetAsks&ret={back}'}
        for n, (flags, wanted) in enumerate(((PETITIONS, ['Their Page']), (PETITIONS | ACCOUNTS, ['Their Account', 'Their Page']), (PETITIONS | DONATIONS, ['Their Page', 'Contributor Points']),
                                             (0xFFFFFF & ~(ACCOUNTS | DONATIONS | MEGA), ['Their Page']), (0xFFFFFF, list(links)))):
            with self.subTest(flags=flags):
                keeper = self.staff(f'PetFlags{n}', flags)
                body = self.view(keeper, petition, 'Farmboy PetAsks Asks')
                found = {words(label): html.unescape(href) for href, label in re.findall(r'<a class="rz-quietlink" href="([^"]+)">(.*?)</a>', re.search(r"<p class='rz-slinks'>(.*?)</p>", body)[1])}
                self.assertEqual([(name, links[name]) for name in wanted], list(found.items()))
                self.assertIn('Farmboy PetAsks asks@example.org, 2 hours ago', words(re.search(r"<div class='rz-from rz-swho'>(.*?)<p class='rz-slinks'>", body, re.S)[1]))
                self.assertIn("<blockquote class='rz-reported'><p>Abusive Email Report:<br>\nFrom: Farmboy Grub<br>\nSubject: You<br>\nBody:<br>\nYou smell &lt;i&gt;of&lt;/i&gt; the marsh.</p></blockquote>", body)
                self.assertLess(body.index('He writes me this<br>\nevery day.'), body.index('The Letter They Reported'))
                self.assertLess(body.index('The Letter They Reported'), body.index('rz-find-setstat'))
        self.assertNotIn('What They Sent With It', body)
        # Every other flag, a player and a visitor are refused as they were.
        for client in (self.staff('PetNoFlag', 0xFFFFFF & ~(PETITIONS | MEGA)), self.player('PetPlayer')):
            for address, data in (('viewpetition.php', None), (view, None), (f'viewpetition.php?op=setstat&id={petition}', {'setstat': '2'}), (f'viewpetition.php?op=answer&id={petition}', {'body': 'x'})):
                self.allow(client.acctid, address)
                self.assertEqual(403, client.request(address, data)[0], address)
        self.assertEqual((0, []), (self.status(petition), self.query('SELECT * FROM mail')))
        # "More About It" is closed, and what they were on is read only when it is asked for, at its own address.
        keeper = self.staff('PetDetails')
        inside, stands_open = fold(body := self.view(keeper, petition), 'More About It')
        self.assertFalse(stands_open)
        about = fields_of(body)
        self.assertEqual((str(petition), '2001:db8::7', 'Show It'), (about['Number'], about['Came from'], about['The Page They Were On']))
        self.assertRegex(about['Sent'], r'\A\d{4}-\d\d-\d\d \d\d:\d\d:\d\d, 2 hours ago\Z')
        self.assertNotIn('Last touched', about)
        self.assertNotIn('example.org/ by', body)
        self.assertIn(f'<a href="{html.escape(view)}&amp;viewpageinfo=1">Show It</a>', inside.replace(' class="button"', ''))
        body = self.view(keeper, petition, more='&viewpageinfo=1')
        self.assertTrue(re.search(r"<details class='rz-fold rz-sline' open><summary><b>More About It</b>", body))
        self.assertIn('At https://example.org/ by <a href="mailto:whom@example.org?subject=RE%3A%20Petition&amp;body=', body)
        self.assertIn('and &lt;b&gt;more&lt;/b&gt;', body)
        self.assertIn(f'href="{html.escape(view)}"', body)
        self.assertEqual("That isn't an address of the petitions. Nothing was changed.", self.refuses(keeper, view + '&viewpageinfo=2', 400))
        # Who touched it last, and the name they had.
        self.put(asks, name='Lord PetAsks', title='Lord')
        self.query('UPDATE petitions SET closeuserid=?,closedate=? WHERE petitionid=?', [keeper.acctid, self.at(3.5), petition])
        about = fields_of(self.view(keeper, petition, 'Lord PetAsks Asks'))
        self.assertRegex(about['Last touched'], r'\AKnight PetDetails, \d{4}-\d\d-\d\d \d\d:\d\d:\d\d, 3 minutes ago\Z')
        self.assertEqual('Farmboy `2Pet`0Asks'.replace('`2', '').replace('`0', ''), about['Their name then'])

    def quoted(self, body):
        """What stands quoted on a petition's page, by its heading, and the player's words, each as text with its lines."""
        lines = lambda markup: html.unescape(re.sub(r'<br>\n', '\n', markup))  # noqa: E731
        self.assertNotIn(MARK, body)
        found = {words(name): lines(inside) for name, inside in re.findall(r"<div class='rz-shead'><h2[^>]*>(.*?)</h2></div>\s*<blockquote class='rz-reported'><p>(.*?)</p></blockquote>", body, re.S)}
        self.assertEqual(body.count('rz-reported'), len(found))
        return found, lines(re.search(r"<div class='rz-tale rz-swords'><p>(.*?)</p></div>", body, re.S)[1])

    def sends(self, client, address='petition.php', **fields):
        """A petition sent by the player's own page, as a browser sends it: its number."""
        if client.acctid:
            self.allow(client.acctid, address)
        body = self.page(client.request(address), 200)
        sent = {**self.form(body, 'petition.php?op=submit'), **{name: value.replace('\n', '\r\n') for name, value in fields.items()}}
        status, _, body = client.request('petition.php?op=submit', sent)
        self.assertEqual(303, status, words(body)[:900])
        return int(self.query('SELECT MAX(petitionid) AS n FROM petitions')[0]['n'])

    def test_a_letter_reported_from_its_own_page_stands_under_a_field_of_its_own(self):
        """A player's petition and a visitor's whose words have every shape a field's line has, alone, with a text a form sends or a link quotes, and with
        a letter reported from its page: the words are stored and shown with the same letters, and nothing but that letter is a reported one."""
        keeper, asks = self.staff('PetReads'), self.player('PetShapes', name='Farmboy PetShapes', emailaddress='shapes@example.org')
        writer = self.someone('PetWriter')
        visitor = Client(self.port)
        visitor.acctid = 0
        letter = 'You smell.\n[description] = of the marsh\n[abuse] = said I'
        self.query("INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES (?,?,'Drinks?',?,'2026-12-01 10:11:12',0,?)", [str(writer), asks.acctid, letter, writer])
        number = int(self.query('SELECT MAX(messageid) AS n FROM mail')[0]['n'])
        report = f'Abusive Email Report:\nFrom: Page PetWriter\nSubject: Drinks?\nSent: 2026-12-01 10:11:12\nID: {number}\nBody:\n{letter}'
        report = report.replace('Page PetWriter', self.query('SELECT name FROM accounts WHERE acctid=?', [writer])[0]['name'])
        link = 'petition.php?abuse=yes&problem=' + urllib.parse.quote(SHAPES)
        for case, client, address, fields, wanted in (
                ("a player's words", asks, 'petition.php', {}, {}), ("a visitor's words", visitor, 'petition.php', {}, {}),
                ('a text a form sends', asks, 'petition.php', {'abuse': SHAPES}, {'What They Sent With It': SHAPES}), ("a visitor's form sends one", visitor, 'petition.php', {'abuse': report}, {'What They Sent With It': report}),
                ('a link quotes one', asks, link, {}, {'What They Sent With It': SHAPES}), ("a visitor's link does", visitor, link, {}, {'What They Sent With It': SHAPES}),
                ('a letter from its page', asks, f'petition.php?letter={number}', {}, {'The Letter They Reported': report}),
                ('a letter, and a text beside it', asks, f'petition.php?letter={number}', {'abuse': 'Mine.\n[reported letter] = no'}, {'The Letter They Reported': report, 'What They Sent With It': 'Mine.\n[reported letter] = no'})):
            for house in ('', 'speaks'):
                with self.subTest(case, module=house):
                    self.query('DELETE FROM petitions')
                    self.setting('fixture_pet_does', house)
                    more = {} if client is asks else {'charname': 'Ann of <b>Nowhere</b>', 'email': 'ann@example.org'}
                    petition = self.sends(client, address, description=SHAPES, **more, **fields)
                    stored = self.row(petition)['body']
                    self.assertIn(SHAPES.replace('\n', '\r\n'), stored)
                    self.assertEqual('', self.row(petition)['id'])
                    body = self.view(keeper, petition, 'Farmboy PetShapes Asks' if client is asks else 'Ann of <b>Nowhere</b> Asks')
                    quotes, said = self.quoted(body)
                    self.assertEqual((wanted, SHAPES), (quotes, said))
                    # The rest of the page has what the game and the module stored, and nothing from the words.
                    about = fields_of(body)
                    self.assertEqual({'house': 'Number 4, by the <b>well</b>'} if house else {}, {name: value for name, value in about.items() if name in ('house', 'x', 'mod][deep', 'Text', 'Description', 'Character name', 'Email address')})
                    self.assertIn('shapes@example.org' if client is asks else 'ann@example.org', words(re.search(r"<div class='rz-from rz-swho'>(.*?)</div>", body, re.S)[1]))
                    # An answer quotes it with no field in the words, and without the marks.
                    row = next(one for one in rows(self.show(keeper, 'viewpetition.php')))
                    self.assertIn('It began so.', ' '.join(row['lines']))
                    if client is asks:
                        self.go(keeper, f'viewpetition.php?op=answer&id={petition}', self.answer(keeper, petition, 'Read.'), f'viewpetition.php?op=view&id={petition}')
                        quote = self.query('SELECT body FROM mail WHERE msgfrom=? ORDER BY messageid DESC LIMIT 1', [str(keeper.acctid)])[0]['body']
                        self.assertNotIn(MARK, quote)
                        self.assertEqual(['charname', 'email', 'description'], [name for name in re.findall(r'(?m)^\[([^\]]*)\] = ', quote)][:3])
                        self.assertNotIn('\n[reported letter] = Abusive Email Report:\nFrom: King', quote.replace('\r\n', '\n'))

    def test_the_administrators_mail_reads_as_the_petition_does(self):
        self.setting('emailpetitions', 1)
        asks = self.player('PetMailed', name='Farmboy PetMailed', emailaddress='mailed@example.org')
        self.mail.clear()
        self.sends(asks, description=SHAPES, abuse='Sent along.')
        [raw] = self.mail.raw()
        sent = email.message_from_bytes(raw.encode(), policy=email.policy.default).get_content().replace('\r\n', '\n')
        self.assertNotIn(MARK, sent)
        self.assertEqual(['charname', 'email', 'description', 'abuse'], [name for name in re.findall(r'(?m)^\[([^\]]*)\] = ', sent)])
        # The same letters, those lines set in.
        self.assertEqual(re.sub(r'\s+', ' ', SHAPES), re.sub(r'\s+', ' ', sent[sent.index('It began so.'):sent.index('\n[abuse] = Sent along.')]))

    def test_a_petition_stored_before_reads_as_it_did(self):
        """One without the marks is read by its lines, as every petition the table has from before: what was sent with it, a letter among it, stands under that
        name, and none of it under the game's own field."""
        keeper, asks = self.staff('PetReadsOld'), self.someone('PetOlder', emailaddress='older@example.org')
        report = 'Abusive Email Report:\nFrom: Farmboy Grub\nID: 7\nBody:\nYou smell.'
        for case, words_, letter, more, author, wanted in (('plain', 'My hat\nis gone.', '', '', asks, ({}, 'My hat\nis gone.', {})), ('a letter', 'He writes.', report, '[house] = Number 4\n', asks, ({'What They Sent With It': report}, 'He writes.', {'house': 'Number 4'})),
                                                           ("a visitor's", 'I cannot sign in.', '', '', 0, ({}, 'I cannot sign in.', {})),
                                                           ('a line in that shape', 'Look:\n[abuse] = mine\n[reported letter] = and mine', '', '', asks, ({'What They Sent With It': 'mine\n[reported letter] = and mine'}, 'Look:', {}))):
            with self.subTest(case):
                petition = self.petition(author, words=words_, letter=letter, more=more, name='Ann', email='ann@example.org', before=True)
                body = self.view(keeper, petition)
                quotes, said = self.quoted(body)
                about = fields_of(body)
                self.assertEqual(wanted, (quotes, said, {name: about[name] for name in wanted[2] if name in about}))
                if author:
                    link = html.unescape(re.search(r'<a class="rz-quietlink" href="([^"]+)">Write It in the Mail</a>', body)[1])
                    self.assertIn(urllib.parse.quote('----- Your Petition -----\n' + self.row(petition)['body'], safe=''), link, 'quoted as it is stored')

    def test_who_no_letter_can_reach(self):
        keeper = self.staff('PetReaches')
        locked = self.someone('PetLocked', locked=1)
        cases = [('a visitor with an address', self.petition(0, name='Tilda', email='tilda@example.org', words='Help.'), None, 'Tilda Asks'),
                 ('a visitor without one', self.petition(0, name='Nobody'), 'They left no address, so nobody can answer them.', 'Nobody Asks'),
                 ('a visitor with no name and no address either', self.petition(0, email='not an address'), "The address they left isn't one an email can reach, so nobody can answer them.", 'A Visitor Asks'),
                 ('a gone account', self.petition(4000000, name='Farmboy Gone', email=''), 'Their account is gone, so no letter can reach them.', 'Farmboy Gone Asks'),
                 ('a locked account', self.petition(locked), 'Their account is locked, so no letter can reach them.', 'Farmboy PetLocked Asks')]
        for case, petition, why, title in cases:
            with self.subTest(case=case):
                body = self.view(keeper, petition, title)
                self.assertIsNone(box(body))
                self.assertNotIn('Write It in the Mail', body)
                mailto = re.findall(r'<a class="button" href="(mailto:[^"]*)">Answer Them by Email</a>', body)
                if why is None:
                    self.assertIn('tilda@example.org, not signed in, 10 minutes ago', words(content(body)))
                    self.assertEqual(['mailto:tilda%40example.org?subject=RE%3A%20Petition&body=' + urllib.parse.quote('\n\n----- Your Petition -----\n' + self.row(petition)['body'].replace(MARK, ''), safe='')], [html.unescape(link) for link in mailto])
                else:
                    self.assertIn(why, notes(body))
                    self.assertEqual(int(case == 'a locked account'), len(mailto), 'the address a locked account gave')
                # And a press made up for it sends nothing.
                before = self.world()
                fields = {'csrf_token': self.press(body, f'viewpetition.php?op=setstat&id={petition}')['csrf_token'], 'action_token': '0' * 64, 'to': 'PetLocked', 'subject': 'x', 'body': 'Hello?'}
                self.allow(keeper.acctid, f'viewpetition.php?op=answer&id={petition}')
                body = self.page(keeper.request(f'viewpetition.php?op=answer&id={petition}', fields), 409, title)
                self.assertIn(USED, words(content(body)))
                self.assertIn('Hello?', words(content(body)))
                self.assertEqual(before, self.world())

    def test_the_staffs_notes_stay_as_they_were(self):
        keeper = self.staff('PetNotes', PETITIONS | COMMENTS)
        petition = self.petition(self.someone('PetNoted'))
        body = self.view(keeper, petition)
        self.assertIn('Only staff read these. None yet.', notes(body))
        forms = Forms()
        forms.feed(body)
        action, fields = next((action, dict(fields)) for action, fields in forms.forms if 'insertcommentary' in dict(fields))
        self.assertEqual(f'pet-{petition}', fields['section'])
        body = self.page(keeper.request(action, {**fields, 'insertcommentary': 'I asked them.'}), 200, 'Farmboy PetNoted Asks')
        self.assertEqual((['I asked them.'], keeper.acctid), ([row['comment'] for row in self.query('SELECT comment FROM commentary')], int(self.row(petition)['closeuserid'])))
        body = self.view(keeper, petition)
        self.assertIn('Only staff read these.', notes(body))
        self.assertIn('I asked them.', words(content(body)))
        self.assertIn('Add a Note', words(content(body)))
        # Its own writer takes one down, and a moderator somebody else's: both stand in the note's dots, buttons of the notes' one form (maintenance task 96). A moderator's own has the first alone, and the other asks
        # why (maintenance task 99).
        line = int(self.query('SELECT commentid FROM commentary')[0]['commentid'])
        offered = lambda shown: re.findall(rf"<button type='submit' form='rz-press-pet-{petition}' name='(\w+)' value='([^']*)'>([^<]*)</button>", shown)
        self.assertEqual([('press', f'takedown:{line}', 'Take Down')], offered(body))
        self.query('UPDATE commentary SET author=? WHERE commentid=?', [self.someone('PetColleague'), line])
        body = self.view(keeper, petition)
        self.assertEqual(('removecomment', str(line), 'Take It Down'), offered(body)[-1])
        action, inside = re.search(rf"(?s)<form id='rz-press-pet-{petition}' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", body).groups()
        fields = dict(re.findall(r"""<input type=['"]hidden['"] name=['"]([^'"]+)['"] value=['"]([^'"]*)['"]""", inside))
        asked = self.page(keeper.request(html.unescape(action), {**fields, 'removecomment': str(line)}), 200, 'Take Down a Post')
        self.assertIn('I asked them.', words(content(asked)))
        self.assertEqual(1, len(self.query('SELECT * FROM commentary')), 'nothing is taken down by one press')
        status, headers, _ = keeper.request(html.unescape(action), {**fields, 'removecomment': str(line), 'why': 'Not for here.'})
        self.assertEqual(303, status)
        self.assertNotIn('I asked them.', self.page(keeper.request(headers['Location'].split('#')[0]), 200))
        self.assertEqual([], self.query('SELECT * FROM commentary'))

    # The answer -----------------------------------------------------------------------------------------------------

    def answer(self, client, petition, words, title=None):
        """The petition's page and what its answer's form sends with these words."""
        body = self.view(client, petition, title)
        return {**self.press(body, f'viewpetition.php?op=answer&id={petition}'), 'body': words}

    def assertNotSent(self, client, petition, fields, status, why, typed=None):
        """A refused answer: the petition's page again with the words as they were typed and why beside them, and nothing written."""
        address = f'viewpetition.php?op=answer&id={petition}'
        before = self.world()
        found, headers, body = client.request(address, fields)
        body = self.page((found, headers, body), status, f'{self.name} Asks')
        self.assertEqual(('Nothing was sent. Look at: Answer.', {'petition-answer': why}), refused(body))
        self.assertIn('aria-describedby="petition-answer-help petition-answer-wrong" aria-invalid="true"', body)
        self.assertEqual((typed if typed is not None else fields['body']).replace('\r\n', '\n'), box(body))
        self.assertEqual('no-store', headers.get('Cache-Control'))
        self.assertEqual(before, self.world())
        return headers, body

    def test_an_answer_is_the_letter_the_mail_would_send(self):
        keeper = self.staff('PetAnswers')
        asks = self.someone('PetWaits', name='`4Farmboy PetWaits')
        self.put(asks, name='Farmboy `4Pet`0Waits')
        petition = self.petition(asks, 1, words='Where is my hat?\n' + 'It was a <b>good</b> hat, of felt. é ' * 90, by=0)
        view, body = f'viewpetition.php?op=view&id={petition}', 'It is on its peg.\r\n\r\n`2Look "again" & <b>smile</b>. 雪'
        page = self.view(keeper, petition, 'Farmboy PetWaits Asks')
        self.name = 'Farmboy PetWaits'
        self.assertIn('Goes to PetWaits as mail in the game. Their petition goes under it.', words(content(page)))
        link = html.unescape(re.search(r'<a class="rz-quietlink" href="([^"]+)">Write It in the Mail</a>', page)[1])
        stored = self.row(petition)['body']
        cut = stored.replace(MARK, '').encode()[:2000].decode(errors='ignore')
        self.assertEqual('mail.php?op=write&to=PetWaits&body=' + urllib.parse.quote('\n\n----- Your Petition -----\n' + cut, safe='') + '&subject=RE%3A%20Petition', link)
        # The mail's own page, with the same words, for the letter to compare with.
        self.allow(keeper.acctid, link)
        letter = self.form(self.page(keeper.request(link), 200, 'Write a Letter'), 'mail.php?op=send')
        self.assertEqual('RE: Petition', letter['subject'])
        self.assertEqual(303, keeper.request('mail.php?op=send', {**letter, 'body': body})[0])
        wanted = self.query('SELECT msgfrom,msgto,subject,body,seen,originator FROM mail')
        self.assertEqual(1, len(wanted))
        self.assertEqual(asks, int(wanted[0]['msgto']))
        self.assertTrue(self.read(wanted[0]['body']) if wanted[0]['body'].startswith('a:') else wanted[0]['body'].startswith('It is on its peg.\n\n`2Look "again" & <b>smile</b>. 雪\n\n----- Your Petition -----\n[charname] = '))
        self.query('DELETE FROM mail')
        logged = self.stored('debuglog', 'gamelog')
        page = self.go(keeper, f'viewpetition.php?op=answer&id={petition}', self.answer(keeper, petition, body), view, 'Farmboy PetWaits Asks')
        self.assertEqual(['Your letter to Farmboy PetWaits is on its way.'], done(page))
        self.assertEqual('', box(page))
        self.assertEqual(wanted, self.query('SELECT msgfrom,msgto,subject,body,seen,originator FROM mail'))
        # The note, under the sender's name, and who touched it last; the status stays, and the words are nowhere else.
        self.assertEqual([{'section': f'pet-{petition}', 'author': str(keeper.acctid), 'comment': ':answered by mail.'}], [{k: str(v) for k, v in row.items()} for row in self.query('SELECT section,author,comment FROM commentary')])
        # The box over the notes, and the note a post of this staff member's (maintenance task 96).
        self.assertIn('Only staff read these. Add a Note', words(content(page)))
        self.assertRegex(page, r"(?s)<li class='rz-comment rz-comment-own rz-post'(?:(?!</li>).)*rz-comment-name'>Knight PetAnswers</a>.*?<div class='rz-comment-text rz-comment-action'>answered by mail\.</div>")
        row = self.row(petition)
        self.assertEqual((1, keeper.acctid, stored), (int(row['status']), int(row['closeuserid']), row['body']))
        self.assertRegex(fields_of(page)['Last touched'], r'\AKnight PetAnswers, .*, just now\Z')
        self.assertEqual(logged, self.stored('debuglog', 'gamelog'))
        # The player reads it.
        client, status, _ = self.sign_in('PetWaits', PASSWORD)
        client.acctid = asks
        number = int(self.query('SELECT messageid FROM mail')[0]['messageid'])
        self.assertIn('It is on its peg.', words(self.show(client, f'mail.php?op=read&id={number}')))
        # The same press once more sends nothing, and keeps the words.
        self.query('DELETE FROM mail')
        fields = self.answer(keeper, petition, 'Once.')
        self.go(keeper, f'viewpetition.php?op=answer&id={petition}', fields, view)
        self.allow(keeper.acctid, f'viewpetition.php?op=answer&id={petition}')
        self.assertNotSent(keeper, petition, fields, 409, USED)
        self.assertEqual(1, len(self.query('SELECT * FROM mail')))

    def test_what_the_mail_refuses(self):
        self.name = 'Farmboy PetFull'
        keeper, asks = self.staff('PetRefused'), self.someone('PetFull')
        petition = self.petition(asks)
        action = f'viewpetition.php?op=answer&id={petition}'
        # The words as they were typed: an empty line first, markup, codes, quotes, spaces at both ends.
        typed = '\r\n  <b>Hello</b> & "you" `4there`0 \'one\' </textarea> 雪  \r\n'
        longest = typed + 'x' * (1024 - len(typed.replace('\r\n', '\n').encode()))
        with self.subTest('one letter too long'):
            self.assertNotSent(keeper, petition, self.answer(keeper, petition, longest + 'y'), 409, 'Your letter is 1 letter too long. Shorten it and send it again. Nothing was sent.')
        with self.subTest('many letters too long'):
            self.assertNotSent(keeper, petition, self.answer(keeper, petition, longest + 'y' * 1500), 409, 'Your letter is 1,500 letters too long. Shorten it and send it again. Nothing was sent.')
        with self.subTest('the longest there may be'):
            self.go(keeper, action, self.answer(keeper, petition, longest), f'viewpetition.php?op=view&id={petition}')
            self.assertEqual([longest.replace('\r\n', '\n')], [row['body'] for row in self.query('SELECT body FROM mail')])
        with self.subTest('nothing written'):
            for nothing in ('', ' \r\n '):
                fields = self.answer(keeper, petition, nothing)
                self.assertNotSent(keeper, petition, fields, 400, 'Write something first.')
            # The form that was refused was not used up; the one the answer holds is as good.
        with self.subTest('the limit of the mail'):
            self.setting('mail_send_limit', 1)
            fields = self.answer(keeper, petition, typed)
            headers, body = self.assertNotSent(keeper, petition, fields, 429, Limited())
            self.assertTrue(1 <= int(headers['Retry-After']) <= 600)
            self.setting('mail_send_limit', 100)
        with self.subTest('a full mailbox'):
            self.setting('inboxlimit', 1)
            _, body = self.assertNotSent(keeper, petition, self.answer(keeper, petition, typed), 409, "Farmboy PetFull's mailbox is full. Nothing was sent.")
            self.setting('inboxlimit', 50)
        with self.subTest('and once there is room'):
            fields = self.press(body, action)
            self.assertEqual(typed.replace('\r\n', '\n'), box(body))
            self.assertEqual(('PetFull', str(asks), 'RE: Petition'), (fields['to'], fields['player'], fields['subject']))
            self.query('DELETE FROM mail')
            self.go(keeper, action, self.answer(keeper, petition, typed), f'viewpetition.php?op=view&id={petition}')
            self.assertEqual(1, len(self.query('SELECT * FROM mail')))

    def test_a_letter_another_page_took(self):
        """The session holds one letter, the one opened last: an answer whose letter another page replaced sends nothing, says so and keeps
        its words, and the same page then sends."""
        self.name = 'Farmboy PetFirst'
        keeper, first, second = self.staff('PetTabs'), self.someone('PetFirst'), self.someone('PetSecond')
        one, two, same = self.petition(first), self.petition(second), self.petition(first, words='And another thing.')
        action = f'viewpetition.php?op=answer&id={one}'
        for case, address in (('another player\'s petition', f'viewpetition.php?op=view&id={two}'), ('the same player\'s other one', f'viewpetition.php?op=view&id={same}'), ('a letter in the mail', 'mail.php?op=write&to=PetSecond')):
            with self.subTest(case=case):
                self.query('DELETE FROM mail')
                fields = self.answer(keeper, one, 'For the first of them.')
                self.show(keeper, address)
                self.allow(keeper.acctid, action)
                _, body = self.assertNotSent(keeper, one, fields, 409, USED)
                again = self.press(body, action)
                self.go(keeper, action, {**again, 'body': 'For the first of them.'}, f'viewpetition.php?op=view&id={one}')
                self.assertEqual([first], [int(row['msgto']) for row in self.query('SELECT msgto FROM mail')])
        with self.subTest('a form that names another letter'):
            fields = self.answer(keeper, one, 'Words to keep.')
            before = self.world()
            for bad in ({'player': str(second)}, {'quote': 'Something else.'}):
                body = self.page(keeper.request(action, {**self.answer(keeper, one, 'Words to keep.'), **bad}), 400, 'Not Now')
                self.assertIn('Words to keep.', words(content(body)))
                self.assertEqual(('Back to the Petition', f'viewpetition.php?op=view&id={one}'), self.way_on(body))
            self.assertEqual(before['mail'], self.world()['mail'])
            self.assertEqual(before['commentary'], self.world()['commentary'])

    def way_on(self, body):
        way = re.search(r'<div class="rz-next"><a href="([^"]+)"[^>]*>(.*?)</a></div>', body, re.S)
        return words(way[2]), bare(way[1])

    def test_who_was_locked_or_changed_or_deleted_meanwhile(self):
        self.name = 'Farmboy PetMeanwhile'
        keeper, asks = self.staff('PetLater'), self.someone('PetMeanwhile')
        petition = self.petition(asks)
        action = f'viewpetition.php?op=answer&id={petition}'
        with self.subTest('changed'):
            fields = self.answer(keeper, petition, 'Hello there.')
            self.put(asks, authversion=5)
            self.assertNotSent(keeper, petition, fields, 409, CHANGED)
        with self.subTest('locked'):
            fields = self.answer(keeper, petition, 'Hello there.')
            self.put(asks, locked=1)
            before = self.world()
            body = self.page(keeper.request(action, fields), 409, 'Farmboy PetMeanwhile Asks')
            self.assertIsNone(box(body))
            shown = words(content(body))
            for said in (CHANGED, 'Their account is locked, so no letter can reach them.', 'Hello there.'):
                self.assertIn(said, shown)
            self.assertEqual(before, self.world())
            self.put(asks, locked=0)
        with self.subTest('the petition is gone'):
            fields = self.answer(keeper, petition, 'Hello there.')
            self.query('DELETE FROM petitions')
            before = self.world()
            body = self.page(keeper.request(action, fields), 404, 'Not Now')
            self.assertIn("That petition isn't here any more. Nothing was changed.", words(content(body)))
            self.assertIn('Hello there.', words(content(body)))
            self.assertEqual(('Back to Petitions', 'viewpetition.php'), self.way_on(body))
            self.assertEqual(before, self.world())
        with self.subTest('their account is gone'):
            petition = self.petition(asks)
            fields = self.answer(keeper, petition, 'Hello there.')
            self.query('DELETE FROM accounts WHERE acctid=?', [asks])
            body = self.page(keeper.request(f'viewpetition.php?op=answer&id={petition}', fields), 409, 'Farmboy PetMeanwhile Asks')
            self.assertIn('Their account is gone, so no letter can reach them.', words(content(body)))
            self.assertIn('Hello there.', words(content(body)))
            self.assertEqual([], self.query('SELECT * FROM mail'))
        with self.subTest('by its address, and without its token'):
            self.assertEqual('Use the buttons on the page. Nothing was changed.', self.refuses(keeper, f'viewpetition.php?op=answer&id={petition}', 405, ('Back to the Petition', f'viewpetition.php?op=view&id={petition}')))
            self.allow(keeper.acctid, f'viewpetition.php?op=answer&id={petition}')
            self.assertEqual(403, keeper.request(f'viewpetition.php?op=answer&id={petition}', {**fields, 'csrf_token': '0' * 64})[0])

    def test_a_staff_members_own_petition(self):
        keeper = self.staff('PetSelf')
        petition = self.petition(keeper.acctid, words='My own hat.')
        fields = self.answer(keeper, petition, 'Look on the peg.', 'Knight PetSelf Asks')
        body = self.go(keeper, f'viewpetition.php?op=answer&id={petition}', fields, f'viewpetition.php?op=view&id={petition}')
        self.assertEqual(['Your letter to Knight PetSelf is on its way.'], done(body))
        self.assertEqual([(str(keeper.acctid), keeper.acctid)], [(str(row['msgfrom']), int(row['msgto'])) for row in self.query('SELECT msgfrom,msgto FROM mail')])

    # The bans -------------------------------------------------------------------------------------------------------

    def test_whom_a_ban_stops_by_the_logins_own_rule(self):
        keeper = self.staff('BanKeeper', lastip='203.0.113.5')
        for n in range(6):
            self.someone(f'BanMany{n}', lastip=f'198.51.100.{n + 1}')
        self.someone('BanGuard', lastip='198.51.100.70', superuser=PETITIONS)
        self.someone('BanTester', lastip='198.51.100.71', superuser=DEBUG)
        self.someone('BanFree', lastip='198.51.100.72', banoverride=1)
        self.someone('BanNear', lastip='198.51.10.7')
        browser = self.someone('BanBrowser', uniqueid='0123456789abcdef' * 2, lastip='192.0.2.200')
        self.ban('198.51.100.', '', 2, 'Broke the rules in the `4square`0 <b>&', hit=120.5)
        self.ban('', '0123456789abcdef' * 2, None, 'Again.')
        self.ban('198.51.100.70', '', 0, 'For staff alone.')
        self.ban('198.51.100.72', '', 1, '')
        self.ban('203.0.113.99', '', 400, 'Nobody.')
        self.ban('192.0.2.200', '0123456789abcdef' * 2, 30, 'Both.', by='')
        self.ban('198.51.100.', '', -1, 'It ended.')
        body = self.show(keeper, BANS, 'Bans')
        found = {re.sub(r' Set by .*', '', row['lines'][0].replace(' ' + row['state'], '')): row for row in rows(body)}
        # The soonest first, and those for good last.
        self.assertEqual(['"For staff alone."', 'No reason.', '"Broke the rules in the square <b>&"', '"Both."', '"Nobody."', '"Again."'], list(found))
        self.assertEqual(['Nobody Yet', 'Nobody Yet', 'Farmboy BanMany0 and 6 more', 'Farmboy BanBrowser', 'Nobody Yet', 'Farmboy BanBrowser'], [row['name'] for row in found.values()])
        self.assertEqual(['Ends today', 'Ends tomorrow', 'Ends in 2 days', 'Ends in 30 days', 'Ends in 400 days', 'For good'], [row['state'] for row in found.values()])
        self.assertEqual({('Lift',)}, {tuple(row['acts']) for row in found.values()})
        many = found['"Broke the rules in the square <b>&"']
        self.assertEqual(['"Broke the rules in the square <b>&" Set by Farmboy Keeper. Ends in 2 days'], many['lines'])
        self.assertEqual([*(f'Farmboy BanMany{n}' for n in range(5)), 'And 2 more.', '1 more is on the staff, and no ban stops them.', '1 more is never stopped by a ban: their account says so.', 'The address 198.51.100.',
                          f'Its last day is {self.in_words(self.day(2))}.', 'It last stopped somebody 2 hours ago.'], many['more'])
        self.assertEqual(['1 is on the staff, and no ban stops them.', 'The address 198.51.100.70.', f'Its last day is {self.in_words(self.day(0))}.', "It hasn't stopped anybody yet."], found['"For staff alone."']['more'])
        self.assertEqual('1 is never stopped by a ban: their account says so.', found['No reason.']['more'][0])
        self.assertEqual(['Farmboy BanBrowser', 'One browser, ' + '0123456789abcdef' * 2 + '.', 'It has no last day.', "It hasn't stopped anybody yet."], found['"Again."']['more'])
        self.assertEqual(['Farmboy BanBrowser', 'The address 192.0.2.200.', 'One browser, ' + '0123456789abcdef' * 2 + '.'], found['"Both."']['more'][:3])
        self.assertIn(f'<a class="button" href="user.php?op=edit&amp;userid={browser}">', found['"Again."']['part'].replace("'", '"'))
        self.assertIn('Lift: The address 203.0.113.99', found['"Nobody."']['said'])
        self.assertIn('A ban stops an address or a computer, and everyone who uses it. It stops them at the login: whoever is in the game stays until they log out.', notes(body))
        self.assertIn('<a class="button rz-button-primary', re.search(r'<h1.*?</h1>(.*?)<div class="rz-card rz-content"', body, re.S)[1])
        # Each of them counted by the login's own answer: the ones a row names are refused there, and the exempt are let in.
        self.query("DELETE FROM bans WHERE banreason<>'Broke the rules in the `4square`0 <b>&'")
        for login, stopped in (('BanMany0', True), ('BanMany5', True), ('BanTester', True), ('BanGuard', False), ('BanFree', False), ('BanNear', False)):
            with self.subTest(login=login):
                self.assertEqual((302, 'index.php') if stopped else (303, 'village.php'), self.sign_in(login, PASSWORD)[1:])

    def test_the_spans_of_the_list(self):
        keeper = self.staff('BanSpans')
        body = self.show(keeper, BANS, 'Bans')
        self.assertIn('No ban is in force.', notes(body))
        self.assertEqual(([(None, '', 'Every Ban'), *((None, span, f'Ending within {span}') for span in SPANS)], ['']), staff.choice(body, 'duration'))
        for days in (3, 10, 1000, None):
            self.ban(f'198.51.100.{days or 0}', '', days, f'In {days}.')
        within = {'': 4, '1 week': 1, '2 weeks': 2, '4 years': 3}
        for span in ['', *SPANS]:
            with self.subTest(span=span):
                address = BANS + ('' if span == '' else '&duration=' + span.replace(' ', '+'))
                self.show(keeper, BANS)
                body = self.go(keeper, BANS, {'duration': span}, address, 'Bans')
                self.assertEqual([span], staff.choice(body, 'duration')[1])
                self.assertEqual(within.get(span, 2), len(rows(body)))
        self.query('DELETE FROM bans')
        self.assertIn('No ban in force ends within this span.', notes(self.show(keeper, BANS + '&duration=1+week')))
        # One there is not: the choice refuses it; an old address of 1.1.2's still opens on every ban.
        for bad in ('9 weeks', '-1 week', '<b>'):
            self.show(keeper, BANS)
            self.assertEqual("That isn't a span this list has. Nothing was changed.", self.assertSmall(keeper.request(BANS, {'duration': bad}), 400, 'Back to Bans', BANS))
        self.allow(keeper.acctid, BANS)
        self.assertSmall(keeper.request(BANS, {'duration[]': '1 week'}), 400, 'Back to Bans', BANS)
        for old in ('forever', '9+weeks'):
            self.assertEqual([''], staff.choice(self.show(keeper, f'{BANS}&duration={old}'), 'duration')[1])

    def test_lift_asks_and_says_how_many_go(self):
        keeper = self.staff('BanLifts')
        self.someone('BanOne', lastip='192.0.2.7')
        self.ban('192.0.2.7', '', 2, 'Spam.')
        self.ban('192.0.2.7', '', None, 'More `4spam`0.')
        self.ban('192.0.2.', '', 5, 'Another.')
        self.ban('', 'abc', 0, 'One browser.')
        ask = lambda **has: {**self.press(self.show(keeper, BANS, 'Bans'), LIFT, **has)}
        question = lambda body: re.sub(r'\s+', ' ', words(re.search(r"<section class='rz-ask rz-staff-question'.*?</section>", body, re.S)[0]))
        fields = ask(ipfilter='192.0.2.7')
        before = self.world()
        body = self.page(keeper.request(LIFT, fields), 200, 'Bans')
        self.assertEqual('Lift These Bans? The address 192.0.2.7 2 bans stand on it, and both go. Reason: Spam. · It holds through ' + self.in_words(self.day(2)) + '. Reason: More spam. · It is permanent. '
                         'It stops 1 account, which can sign in again at once. The bans are deleted, with their reasons and end dates: to ban again, add a new ban. Lift the bans Cancel', spaced(question(body)))
        self.assertEqual(before, self.world())
        answer = self.press(body, LIFT, confirmed='1')
        body = self.go(keeper, LIFT, answer, BANS, 'Bans')
        self.assertEqual(['2 bans are lifted: The address 192.0.2.7'], done(body))
        self.assertEqual(['Another.', 'One browser.'], sorted(row['banreason'] for row in self.query('SELECT banreason FROM bans')))
        # Lifted already: the list says so, whether the question is asked or answered.
        before = self.world()
        self.allow(keeper.acctid, LIFT)
        for sent in (answer, fields):
            self.allow(keeper.acctid, LIFT)
            body = self.go(keeper, LIFT, sent, BANS, 'Bans')
            self.assertEqual(['That ban was gone already. Nothing was changed.'], done(body))
        self.assertEqual(before, self.world())
        # One alone, on a browser that nobody has.
        body = self.page(keeper.request(LIFT, ask(uniqueid='abc')), 200, 'Bans')
        self.assertEqual('Lift This Ban? One browser, abc Reason: One browser. It holds through ' + self.in_words(self.day(0)) + '. It stops no account now. The ban is deleted, with its reason and end date: to ban again, add a new ban. Lift the ban Cancel', spaced(question(body)))
        self.assertEqual(['The ban is lifted: One browser, abc'], done(self.go(keeper, LIFT, self.press(body, LIFT, confirmed='1'), BANS)))
        # Without its token nothing is asked and nothing goes.
        fields = ask(ipfilter='192.0.2.')
        self.assertEqual(403, keeper.request(LIFT, {**fields, 'csrf_token': '0' * 64, 'confirmed': '1'})[0])
        self.allow(keeper.acctid, LIFT)
        self.assertEqual(UNREAD, self.assertSmall(keeper.request(LIFT, {**{k: v for k, v in fields.items() if k != 'ipfilter'}, 'ipfilter[]': '192.0.2.'}), 400, 'Back to Bans', BANS))
        self.assertEqual(1, len(self.query('SELECT * FROM bans')))

    # Adding a ban ---------------------------------------------------------------------------------------------------

    def ban_form(self, client, userid=0, title='Add a Ban'):
        body = self.show(client, ADD + (f'&userid={userid}' if userid else ''), title)
        return self.press(body, SAVE + (f'&userid={userid}' if userid else ''))

    def test_every_refusal_of_the_form_keeps_it_as_it_was_sent(self):
        keeper = self.staff('BanAdds')
        own = next(cookie.value for cookie in keeper.jar if cookie.name == 'lgi')
        address, days = 'An address has only digits, the letters a to f, dots and colons.', 'Use a whole number from 0 to 36500, with no commas.'
        good = {'type': 'ip', 'ip': DOTS, 'id': '', 'duration': '14', 'reason': 'Spam.'}
        cases = [('no address', {'ip': ''}, {'ip': 'Write an address, or the start of one.'}), ('spaces for one', {'ip': '   '}, {'ip': 'Write an address, or the start of one.'}),
                 ('no browser', {'type': 'id', 'id': ''}, {'ban-id': "Write a browser's number."}), ('a browser too long', {'type': 'id', 'id': 'a' * 33}, {'ban-id': "That isn't a browser's number."}),
                 *((f'an address with {bad!r}', {'ip': bad}, {'ip': address}) for bad in ('198.51.100.%', '198.51.100.7/24', 'g', '198 51', '198.51.100.*', '<b>', '198.51.100.7\n1')),
                 ('an address too long', {'ip': 'a' * 41}, {'ip': 'That is longer than any address.'}),
                 *((f'your own address by {bad}', {'ip': bad}, {'ip': "You don't really want to ban yourself now do you?? That's your own address."}) for bad in ('127.0.0.1', '127.', '1', ' 127.0.0. ')),
                 ('your own browser', {'type': 'id', 'id': own}, {'ban-id': "You don't really want to ban yourself now do you?? That's your own browser."}),
                 *((f'{bad!r} days', {'duration': bad}, {'duration': days}) for bad in ('', ' ', '-1', '1.5', 'x', '36501', '99999999999', '1,000', '014', '+3')),
                 ('no reason', {'reason': ''}, {'ban-reason': 'Write a reason. A ban needs one.'}), ('spaces for one', {'reason': ' \t '}, {'ban-reason': 'Write a reason. A ban needs one.'}),
                 ('a reason too long', {'reason': 'x' * 256}, {'ban-reason': 'Too long. Use fewer letters.'}), ('one of 86 wide letters', {'reason': '雪' * 86}, {'ban-reason': 'Too long. Use fewer letters.'}),
                 ('everything at once', {'ip': '<b>"', 'duration': '-', 'reason': ''}, {'ip': address, 'duration': days, 'ban-reason': 'Write a reason. A ban needs one.'})]
        fields = self.ban_form(keeper)
        self.assertEqual({'type': 'ip', 'ip': '', 'id': '', 'duration': '14', 'reason': ''}, {k: v for k, v in fields.items() if not k.endswith('_token')})
        names = {'ip': 'The address', 'ban-id': 'The browser', 'duration': 'How many days', 'ban-reason': 'Why'}
        for case, wrong, why in cases:
            with self.subTest(case=case):
                sent = {**fields, **good, **wrong}
                before = self.world()
                status, headers, body = keeper.request(SAVE, sent)
                body = self.page((status, headers, body), 400, 'Add a Ban')
                self.assertEqual(('Nobody was banned. Look at: ' + ', '.join(names[box] for box in why) + '.', why), refused(body))
                self.assertEqual('no-store', headers.get('Cache-Control'))
                fields = self.press(body, SAVE)
                # A box is one line: a browser takes the ends of lines out of it.
                self.assertEqual({k: v.replace('\n', '') for k, v in sent.items() if not k.endswith('_token')}, {k: v.replace('\n', '') for k, v in fields.items() if not k.endswith('_token')})
                self.assertEqual(before, self.world())
        # A form that is no form of the page's, without its token, or used already.
        before = self.world()
        for bad in ({'type': 'other'}, {'ip': None, 'ip[]': DOTS}):
            self.allow(keeper.acctid, SAVE)
            self.assertEqual(UNREAD, self.assertSmall(keeper.request(SAVE, {k: v for k, v in {**fields, **good, **bad}.items() if v is not None}), 400, 'Back to Bans', BANS))
        self.allow(keeper.acctid, SAVE)
        self.assertEqual(403, keeper.request(SAVE, {**fields, **good, 'csrf_token': '0' * 64})[0])
        self.assertEqual(EXPIRED, self.assertSmall(keeper.request(SAVE, {**fields, **good, 'action_token': '0' * 64}), 409, 'Back to Bans', BANS))
        self.assertEqual(before, self.world())
        self.allow(keeper.acctid, SAVE)
        self.go(keeper, SAVE, {**fields, **good}, BANS, 'Bans')
        before = self.world()
        self.allow(keeper.acctid, SAVE)
        self.assertEqual(EXPIRED, self.assertSmall(keeper.request(SAVE, {**fields, **good}), 409, 'Back to Bans', BANS))
        self.assertEqual(before, self.world())
        # Without the flag.
        for client in (self.staff('BanNoFlag', 0xFFFFFF & ~(ACCOUNTS | MEGA)), self.player('BanPlayer')):
            for address, data in ((BANS, None), (ADD, None), (SAVE, good), (LIFT, {'ipfilter': DOTS, 'uniqueid': ''})):
                self.allow(client.acctid, address)
                self.assertEqual(403, client.request(address, data)[0], address)

    def test_each_kind_of_ban_and_the_login_it_refuses(self):
        """What is typed, what is stored, what the list says of it, and that it stops the player at the login and lets the staff in."""
        keeper = self.staff('BanKinds')
        browser = '0123456789abcdef' * 2
        cases = [('an address with dots', DOTS, '', 'ip', DOTS, DOTS, '1'), ('the start of one', DOTS, '', 'ip', '198.51.', '198.51.', '14'), ('a whole one with colons', COLONS, '', 'ip', COLONS.upper(), COLONS, '36500'),
                 ('its first four groups', COLONS, '', 'ip', ' 2001:db8:1:2: ', '2001:db8:1:2:', '0'), ('one of 39 letters', LONGEST, '', 'ip', LONGEST, LONGEST, '1'), ('a browser', '203.0.113.9', browser, 'id', browser, browser, '0')]
        for n, (case, lastip, uniqueid, kind, typed, value, days) in enumerate(cases):
            with self.subTest(case=case):
                self.query('DELETE FROM bans')
                login = f'BanKind{n}'
                player = self.someone(login, lastip=lastip, uniqueid=uniqueid or f'kind{n}')
                guard = self.someone(login + 'Guard', lastip=lastip, uniqueid=uniqueid or f'kind{n}', superuser=COMMENTS)
                reason = f'Spam {n}, "so" & <b>much</b>.'
                fields = {**self.ban_form(keeper), 'type': kind, 'ip' if kind == 'ip' else 'id': typed, 'duration': days, 'reason': reason}
                # What stands in the box that isn't chosen is not looked at.
                fields['id' if kind == 'ip' else 'ip'] = 'not <looked> at'
                body = self.go(keeper, SAVE, fields, BANS, 'Bans')
                expire = None if days == '0' else self.day(int(days)) + ' 00:00:00'
                self.assertEqual([{'ipfilter': value if kind == 'ip' else '', 'uniqueid': value if kind == 'id' else '', 'banexpire': expire, 'banreason': reason, 'banner': 'Knight BanKinds', 'lasthit': None}], self.query('SELECT ipfilter,uniqueid,banexpire,banreason,banner,lasthit FROM bans'))
                self.assertEqual([f'Farmboy {login} is banned ' + ('for good.' if days == '0' else f'through {self.in_words(self.day(int(days)))}.')], done(body))
                self.assertEqual([(f'Farmboy {login}', 'For good' if days == '0' else 'Ends tomorrow' if days == '1' else f'Ends in {int(days):,} days')], [(row['name'], row['state']) for row in rows(body)])
                self.assertIn((f'The address {value}' if kind == 'ip' else f'One browser, {value}').rstrip('.') + '.', rows(body)[0]['more'])
                self.assertEqual('entered a ban: ' + ('IP: ' if kind == 'ip' else 'ID: ') + value + ' Ends after: ' + (expire or '0000-00-00')[:10] + f'  Reason: "{reason}"',
                                 self.query('SELECT message FROM debuglog WHERE actor=? ORDER BY id DESC LIMIT 1', [keeper.acctid])[0]['message'])
                client, status, location = self.sign_in(login, PASSWORD)
                self.assertEqual((302, 'index.php'), (status, location))
                told = words(client.request('index.php')[2])
                self.assertIn('You fall under a ban currently in place on this website:', told)
                self.assertIn(reason, told)
                self.assertIsNotNone(self.query('SELECT lasthit FROM bans')[0]['lasthit'])
                self.assertEqual((303, 'village.php'), self.sign_in(login + 'Guard', PASSWORD)[1:])
                # Who is banned while they are in the game stays until they log out.
                self.query('DELETE FROM accounts WHERE acctid IN (?,?)', [player, guard])
        # One that stops nobody yet.
        self.query('DELETE FROM bans')
        body = self.go(keeper, SAVE, {**self.ban_form(keeper), 'type': 'ip', 'ip': '203.0.113.200', 'duration': '1', 'reason': 'Early.'}, BANS)
        self.assertEqual([f'The ban is set through {self.in_words(self.day(1))}. It stops nobody yet.'], done(body))

    def test_a_ban_made_from_an_account_names_that_account_first(self):
        """Maintenance task 89: the line after it names who the ban was made for, when it stops them; until then it named the first by login."""
        keeper = self.staff('BanFirst', lastip='203.0.113.5')
        zed = self.someone('BanZed', name='`2Page `&Zed`0', lastip=DOTS, uniqueid='zedsbrowser')
        for login in ('BanAdam', 'BanBea', 'BanCora', 'BanDeb', 'BanEve', 'BanFay'):
            self.someone(login, lastip='198.51.100.9')
        guard = self.someone('BanZGuard', lastip='198.51.100.9', superuser=COMMENTS)
        self.someone('BanYves', lastip='203.0.113.77')
        through = f'through {self.in_words(self.day(3))}.'
        for who, kind, value, said in ((zed, 'ip', '198.51.100.', f'Page Zed and 6 more are banned {through}'), (zed, 'id', 'zedsbrowser', f'Page Zed is banned {through}'),
                                       # Whom it doesn't stop it doesn't name: another address, and somebody on the staff.
                                       (zed, 'ip', '203.0.113.77', f'Farmboy BanYves is banned {through}'), (guard, 'ip', '198.51.100.', f'Farmboy BanAdam and 6 more are banned {through}'),
                                       # Made from no account.
                                       (0, 'ip', '198.51.100.', f'Farmboy BanAdam and 6 more are banned {through}')):
            with self.subTest(who=who, value=value):
                self.query('DELETE FROM bans')
                form, action = (f'{ADD}&userid={who}', f'{SAVE}&userid={who}') if who else (ADD, SAVE)
                fields = {**self.press(self.show(keeper, form), action), 'type': kind, 'ip' if kind == 'ip' else 'id': value, 'duration': '3', 'reason': 'So said the fixture.'}
                self.assertEqual([said], done(self.go(keeper, action, fields, BANS, 'Bans')))

    def test_a_ban_from_an_account(self):
        keeper = self.staff('BanFrom', lastip='203.0.113.5')
        grub = self.someone('BanGrub', lastip=DOTS, uniqueid='grubsbrowser')
        self.someone('BanSame', lastip='203.0.113.77', uniqueid='grubsbrowser', laston=None)
        self.someone('BanThree', lastip='198.51.100.250', superuser=PETITIONS)
        self.someone('BanTwo', lastip='198.51.7.7', banoverride=1)
        self.someone('BanWhole', lastip=DOTS)
        self.someone('BanOut', lastip='198.52.100.7')
        body = self.show(keeper, f'{ADD}&userid={grub}&reason=' + urllib.parse.quote('Said "so" & <b>'), 'Ban Farmboy BanGrub')
        self.assertEqual(('Their Account', f'user.php?op=edit&userid={grub}'), wayout(body))
        action = f'{SAVE}&userid={grub}'
        fields = self.press(body, action)
        self.assertEqual({'type': 'ip', 'ip': DOTS, 'id': 'grubsbrowser', 'duration': '14', 'reason': 'Said "so" & <b>'}, {k: v for k, v in fields.items() if not k.endswith('_token')})
        self.assertIn('The start of one, such as 192.0.2., stops the whole range.', words(content(body)))
        self.assertNotIn('rz-warnline', body)
        near = lambda page: [(words(name), re.search(r'data-rz-fill-value="([^"]*)"', part)[1], [words(who) for who in re.findall(r"<li class='rz-srow[^>]*>.*?<b>(.*?)</b>", part, re.S)] or words(re.search(r"<p class='rz-snote'>(.*?)</p>", part)[1]))
                             for name, part in re.findall(r"<div class='rz-snear'><h3>(.*?)</h3>(.*?)(?=<div class='rz-snear'>|</div></details>)", page, re.S)]
        self.assertEqual([('The Same Browser', 'grubsbrowser', ['Farmboy BanSame']), ('The Address ' + DOTS, DOTS, ['Farmboy BanWhole']), ('Addresses That Start 198.51.100.', '198.51.100.', ['Farmboy BanThree']), ('Addresses That Start 198.51.', '198.51.', ['Farmboy BanTwo'])], near(body))
        shown = words(content(body))
        for line in ('203.0.113.77, never on', 'On the staff: no ban stops them.', 'No ban stops them.'):
            self.assertIn(line, shown)
        # Its button fills a box by the page's script, and is not there without one.
        self.assertEqual(4, len(re.findall(r'<button type="button" class="button" data-rz-fill="(?:ip|ban-id)" data-rz-fill-value="[^"]+" data-rz-fill-check="(?:ipradio|ban-type-id)" aria-label="Use This: [^"]+" hidden data-rz-scripted>Use This</button>', body)))
        # Refused: the same page again, with what was typed; saved: the list.
        body = self.page(keeper.request(action, {**fields, 'type': 'id', 'duration': ''}), 400, 'Ban Farmboy BanGrub')
        self.assertEqual({'duration': 'Use a whole number from 0 to 36500, with no commas.'}, refused(body)[1])
        fields = self.press(body, action)
        self.assertEqual(('id', ''), (fields['type'], fields['duration']))
        self.assertEqual(4, len(near(body)))
        body = self.go(keeper, action, {**fields, 'duration': '3'}, BANS, 'Bans')
        self.assertEqual([f'Farmboy BanGrub and 1 more are banned through {self.in_words(self.day(3))}.'], done(body))
        # An address with colons: one home's start in the box, and the hint says so.
        colons = self.someone('BanColons', lastip=COLONS)
        self.someone('BanHome', lastip='2001:db8:1:2:1:2:3:4')
        self.someone('BanStreet', lastip='2001:db8:1:20:1:2:3:4')
        body = self.show(keeper, f'{ADD}&userid={colons}', 'Ban Farmboy BanColons')
        self.assertEqual('2001:db8:1:2:', self.press(body, f'{SAVE}&userid={colons}')['ip'])
        self.assertIn(f"The first four groups of {COLONS}, one home's.", words(content(body)))
        self.assertEqual([('2001:db8:1:2:', ['Farmboy BanHome']), ('2001:db8:1:', ['Farmboy BanStreet'])], [found[1:] for found in near(body)][1:])
        # Who no ban stops: a line over the form.
        for login, more, why in (('BanStaff', {'superuser': COMMENTS}, 'They are on the staff.'), ('BanLetIn', {'banoverride': 1}, 'Their account says a ban never stops them.')):
            person = self.someone(login, **more)
            body = self.show(keeper, f'{ADD}&userid={person}', f'Ban Farmboy {login}')
            self.assertIn(f"<p class='rz-warnline'><b>No ban stops {login}.</b> {why} It still stops everybody else it matches.</p>", body)
        # An account with nothing on record, and one that is gone.
        bare_one = self.someone('BanBlank', lastip='', uniqueid='')
        body = self.show(keeper, f'{ADD}&userid={bare_one}', 'Ban Farmboy BanBlank')
        self.assertIn('There is no browser on record for them, so nobody else can have the same one.', notes(body))
        self.assertEqual([], near(body))
        self.assertEqual(('Bans', BANS), wayout(self.show(keeper, f'{ADD}&userid={grub + 100000}', 'Add a Ban')))
        self.allow(keeper.acctid, f'{ADD}&userid=x')
        self.assertEqual(400, keeper.request(f'{ADD}&userid=x')[0])

    def test_how_an_address_is_cut(self):
        """At its dots or its colons, and never past a "::"."""
        cases = {DOTS: [DOTS, '198.51.100.', '198.51.'], COLONS: ['2001:db8:1:2:', '2001:db8:1:'], '2001:db8::1': ['2001:db8::'], '2001:db8:1::1': ['2001:db8:1::', '2001:db8:1:'], '2001:db8:1:2::1': ['2001:db8:1:2:', '2001:db8:1:'],
                 'fe80::1:2:3:4': ['fe80::'], '::1': ['::1'], '::ffff:192.0.2.7': ['::ffff:192.0.2.7', '::ffff:192.0.2.', '::ffff:192.0.'], '': [], 'localhost': ['localhost'], '10.7': ['10.7']}
        found = self.php_eval("define('RESURRECTION_ENTRY',true);chdir(" + repr(str(self.tree)) + ");require 'lib/constants.php';require 'lib/ban_admin.php';foreach (json_decode(" + repr(json.dumps(list(cases))) + ") as $a) echo implode(' ', resurrection_ban_ranges($a)), \"\\n\";").rstrip('\n').split('\n')
        self.assertEqual({address: ' '.join(ranges) for address, ranges in cases.items()}, dict(zip(cases, found)))
        for address, ranges in cases.items():
            for cut in ranges:
                self.assertTrue(address.startswith(cut), (address, cut))

    def test_the_names_of_a_ban_as_xml_stay(self):
        keeper = self.staff('BanXml')
        self.someone('BanNamed', lastip='198.51.100.8')
        self.someone('BanNamedStaff', lastip='198.51.100.9', superuser=PETITIONS)
        self.ban('198.51.100.', '', 2)
        self.show(keeper, BANS)
        status, headers, body = keeper.request(f'{BANS}&subop=xml&ip=198.51.100.&id=')
        self.assertEqual((200, 'text/xml'), (status, headers.get('Content-Type').split(';')[0]))
        self.assertEqual({'BanNamed', 'BanNamedStaff'}, set(re.findall(r'BanNamed(?:Staff)?', urllib.parse.unquote_plus(body))))

    # Contributor points ---------------------------------------------------------------------------------------------

    def points(self, acctid):
        row = self.query('SELECT donation,donationspent FROM accounts WHERE acctid=?', [acctid])[0]
        return int(row['donation']), int(row['donationspent'])

    def letters(self, acctid):
        """Each letter an account has, as it reads: (subject, body)."""
        found = []
        for row in self.query('SELECT subject,body FROM mail WHERE msgto=? ORDER BY messageid', [acctid]):
            parts = []
            for value in (row['subject'], row['body']):
                stored = self.read(value)
                stored = [stored[key] for key in sorted(stored, key=lambda k: int(k) if str(k).isdigit() else 99)] if isinstance(stored, dict) else stored
                parts.append(stored[0] % tuple(stored[1:]) if len(stored) > 1 else stored[0])
            found.append(tuple(parts))
        return found

    def gives(self, client, who, amount, reason='', to=POINTS, tail=''):
        """The form, "Next", and the press beside the one account it fits: the page after."""
        body = self.show(client, POINTS + ('?' + tail[1:] if tail else ''), 'Contributor Points')
        fields = {**self.press(body, NEXT + tail), 'name': who, 'amt': str(amount), 'reason': reason}
        body = self.page(client.request(NEXT + tail, fields), 200, 'Contributor Points')
        account = int(self.query('SELECT acctid FROM accounts WHERE login=?', [who])[0]['acctid'])
        self.sent = (f'donators.php?op=add2&id={account}{tail}', self.press(body, f'donators.php?op=add2&id={account}{tail}'))
        return self.go(client, *self.sent, to, 'Contributor Points')

    def test_points_given_and_taken_and_each_letter(self):
        keeper, holder = self.staff('PointKeeper'), self.someone('PointHolder', name='Farmboy `2Point`0Holder')
        steps = [(5, 'Helped "test" & <b>', 5, 'Farmboy PointHolder has 5 more contributor points, 5 in all.', ('Contributor Points for You', '`2You have 5 more contributor points.`n`nWhat for: Helped "test" & <b>')),
                 (1, '', 6, 'Farmboy PointHolder has 1 more contributor point, 6 in all.', ('A Contributor Point for You', '`2You have 1 more contributor point.')),
                 (1234567, ' ', 1234573, 'Farmboy PointHolder has 1,234,567 more contributor points, 1,234,573 in all.', ('Contributor Points for You', '`2You have 1,234,567 more contributor points.')),
                 (-1234570, 'A mistake.', 3, '1,234,570 contributor points were taken from Farmboy PointHolder, who has 3 left.', ('Contributor Points Taken Away', '`21,234,570 contributor points were taken away.`n`nWhat for: A mistake.')),
                 (-1, '', 2, '1 contributor point was taken from Farmboy PointHolder, who has 2 left.', ('A Contributor Point Taken Away', '`21 contributor point was taken away.')),
                 (-2, 'The last of them.', 0, '2 contributor points were taken from Farmboy PointHolder, who has 0 left.', ('Contributor Points Taken Away', '`22 contributor points were taken away.`n`nWhat for: The last of them.'))]
        for amount, reason, left, line, letter in steps:
            with self.subTest(amount=amount):
                body = self.gives(keeper, 'PointHolder', amount, reason)
                self.assertEqual([line], done(body))
                self.assertIsNone(wayout(body))
                self.assertEqual((left, 0), self.points(holder))
                self.assertEqual(letter, self.letters(holder)[-1])
                self.assertEqual(f'Received donator points -- Manually assigned, not based on a known dollar donation [{reason if reason.strip() else "manual entry"}] ({amount})', self.query("SELECT message FROM debuglog WHERE actor=? ORDER BY id DESC LIMIT 1", [holder])[0]['message'])
                # The same press again gives nothing.
                before = self.world()
                self.allow(keeper.acctid, self.sent[0])
                # Or it says that there are not that many left to take.
                gone = left + amount < 0
                self.assertEqual("They don't have that many points now. Nothing was changed." if gone else EXPIRED, self.assertSmall(keeper.request(*self.sent), 400 if gone else 409, 'Back to Contributor Points', POINTS))
                self.assertEqual(before, self.world())
        # Past the last one: a row with no button that says so.
        self.put(holder, donation=2)
        body = self.page(keeper.request(NEXT, {**self.press(self.show(keeper, POINTS), NEXT), 'name': 'PointHolder', 'amt': '-3'}), 200, 'Contributor Points')
        self.assertEqual([('Farmboy PointHolder', ["2 points, none spent. They don't have that many."], [])], [(row['name'], row['lines'], row['acts']) for row in rows(body)])
        # And had they more when the page was shown, the press is refused.
        self.show(keeper, POINTS)
        body = self.page(keeper.request(NEXT, {'name': 'PointHolder', 'amt': '-2'}), 200)
        address = f'donators.php?op=add2&id={holder}'
        fields = self.press(body, address)
        self.put(holder, donation=1)
        before = self.world()
        self.assertEqual("They don't have that many points now. Nothing was changed.", self.assertSmall(keeper.request(address, fields), 400, 'Back to Contributor Points', POINTS))
        self.put(holder, donation=5)
        self.allow(keeper.acctid, address)
        self.assertEqual(EXPIRED, self.assertSmall(keeper.request(address, fields), 409, 'Back to Contributor Points', POINTS))
        self.assertEqual((5, 0), self.points(holder))
        self.assertEqual({k: v for k, v in before.items() if k != 'accounts'}, {k: v for k, v in self.world().items() if k != 'accounts'})
        self.assertEqual('Use the buttons on the page. Nothing was changed.', self.refuses(keeper, address, 405, ('Back to Contributor Points', POINTS)))

    def test_who_has_points_and_who_a_name_fits(self):
        keeper = self.staff('PointLists')
        body = self.show(keeper, POINTS, 'Contributor Points')
        self.assertIn('Nobody has any.', notes(body))
        shown = words(content(body))
        for line in ('Part of a name is enough. You see who it is before it counts.', 'A minus takes points away.', 'The player reads it in a letter.'):
            self.assertIn(line, shown)
        self.assertEqual({'name': '', 'amt': '', 'reason': '', 'txnid': ''}, {k: v for k, v in self.press(body, NEXT).items() if not k.endswith('_token')})
        for n in range(26):
            self.someone(f'PointMany{n:02}', donation=100 - n, donationspent=n)
        found = rows(self.show(keeper, POINTS))
        self.assertEqual(25, len(found))
        self.assertEqual([('Farmboy PointMany00', ['100 points, none spent']), ('Farmboy PointMany01', ['99 points, 1 spent'])], [(row['name'], row['lines']) for row in found[:2]])
        self.assertTrue(all(row['picture'] and row['acts'] == ['Give More'] for row in found))
        self.assertIn('Give More: Farmboy PointMany00', found[0]['said'])
        # "Give More" fills in the name, and nothing else happens.
        before = self.world()
        body = self.page(keeper.request('donators.php?op=add1&name=PointMany00'), 200, 'Contributor Points')
        self.assertEqual({'name': 'PointMany00', 'amt': '', 'reason': '', 'txnid': ''}, {k: v for k, v in self.press(body, NEXT).items() if not k.endswith('_token')})
        self.assertEqual((None, {}), refused(body))
        # Everyone a part of a name fits, what was typed over them, and the way back with it.
        body = self.page(keeper.request(NEXT, {'name': 'PointMany0', 'amt': '-95', 'reason': 'Tidying `4up`0 & <b>'}), 200)
        self.assertEqual(['Take 95 Points'], list(groups(body)))
        self.assertIn('What for: Tidying `4up`0 & <b>', notes(body))
        found = rows(body)
        self.assertEqual([f'Farmboy PointMany{n:02}' for n in range(10)], [row['name'] for row in found if row['name'][-2] == '0'])
        self.assertEqual({'Farmboy PointMany10', 'Farmboy PointMany20'}, {row['name'] for row in found if row['name'][-2] != '0'}, 'its letters in that order, as ever')
        found = [row for row in found if row['name'][-2] == '0']
        self.assertEqual([['Take 95 Points']] * 6 + [[]] * 4, [row['acts'] for row in found])
        self.assertEqual('94 points, 6 spent. They don\'t have that many.', found[6]['lines'][0])
        body = self.page(keeper.request(POINTS, {k: v for k, v in self.press(body, POINTS).items()}), 200)
        self.assertEqual(('PointMany0', '-95', 'Tidying `4up`0 & <b>'), tuple(self.press(body, NEXT)[k] for k in ('name', 'amt', 'reason')))
        self.assertEqual(before, self.world())

    def test_what_is_wrong_with_the_form_is_beside_its_box(self):
        keeper = self.staff('PointWrong')
        self.someone('PointThere')
        amount = 'Use a whole number other than 0, from -9999999 to 9999999, with no commas.'
        self.show(keeper, POINTS)
        cases = [('nobody', {'name': 'PointNobody', 'amt': '5'}, {'donation-name': 'Nobody has that name.'}), ('no name', {'name': '', 'amt': '5'}, {'donation-name': 'Say who it is.'}), ('spaces', {'name': '   ', 'amt': '5'}, {'donation-name': 'Say who it is.'}),
                 *((f'{bad!r} points', {'name': 'PointThere', 'amt': bad}, {'donation-amt': amount}) for bad in ('', '0', '-0', '1.5', 'x', '1,000', '+5', '007', '10000000')),
                 ('both', {'name': '<b>"', 'amt': '<i>'}, {'donation-name': 'Nobody has that name.', 'donation-amt': amount})]
        for case, sent, why in cases:
            with self.subTest(case=case):
                sent = {**sent, 'reason': 'As `4typed`0 & "so" <b>', 'txnid': ''}
                before = self.world()
                status, headers, body = keeper.request(NEXT, sent)
                body = self.page((status, headers, body), 400, 'Contributor Points')
                self.assertEqual(('Nothing was given or taken. Look at: ' + ', '.join({'donation-name': 'Who', 'donation-amt': 'How many'}[box] for box in why) + '.', why), refused(body))
                self.assertEqual(sent, {k: v for k, v in self.press(body, NEXT).items() if not k.endswith('_token')})
                self.assertEqual('no-store', headers.get('Cache-Control'))
                self.assertEqual(before, self.world())
        for client in (self.staff('PointNoFlag', 0xFFFFFF & ~(DONATIONS | MEGA)), self.player('PointPlayer')):
            for address, data in ((POINTS, None), (NEXT, {'name': 'x', 'amt': '5'}), ('donators.php?op=add2&id=1', {'amt': '5'})):
                self.allow(client.acctid, address)
                self.assertEqual(403, client.request(address, data)[0], address)

    def test_points_from_an_account_and_from_a_petition(self):
        """Opened there it only fills in the name, and its way out, and the ones after each press, lead back there."""
        keeper, person = self.staff('PointVisits'), self.someone('PointGuest', donation=3)
        petition = self.petition(person)
        account = f'user.php?op=edit&userid={person}'
        view = f'viewpetition.php?op=view&id={petition}'
        for case, page, link, way in (('an account', account, r'href="(donators\.php[^"]+)"', ('PointGuest', account)), ('a petition', view, r'href="(donators\.php\?op=add1[^"]+)"', (f'Petition {petition}', view))):
            with self.subTest(case=case):
                body = self.show(keeper, page)
                link = html.unescape(re.search(link, content(body))[1])
                before = self.world()
                body = self.page(keeper.request(link), 200, 'Contributor Points')
                self.assertEqual((None, {}), refused(body))
                self.assertEqual(before, self.world())
                self.assertEqual(way, wayout(body))
                tail = '&ret=' + urllib.parse.quote('/' + way[1], safe='')
                self.assertEqual('PointGuest', self.press(body, NEXT + tail)['name'])
                had = self.points(person)[0]
                body = self.gives(keeper, 'PointGuest', 2, 'Kind.', to=POINTS + '?' + tail[1:], tail=tail)
                self.assertEqual((way, had + 2), (wayout(body), self.points(person)[0]))
                self.assertEqual([f'Farmboy PointGuest has 2 more contributor points, {had + 2} in all.'], done(body))
                # A refusal of the form, and of a press, keep the way.
                body = self.page(keeper.request(NEXT + tail, {'name': '', 'amt': '1'}), 400)
                self.assertEqual(way, wayout(body))
                self.allow(keeper.acctid, self.sent[0])
                self.assertEqual(EXPIRED, self.assertSmall(keeper.request(*self.sent), 409, 'Back to Contributor Points', POINTS + '?' + tail[1:]))
                self.show(keeper, way[1])
        # An address of anywhere else is none.
        for bad in ('https://example.org/', '/user.php?op=del&userid=1', 'javascript:alert(1)'):
            self.assertIsNone(wayout(self.show(keeper, 'donators.php?ret=' + urllib.parse.quote(bad, safe=''))))

    # Names, and the frames ------------------------------------------------------------------------------------------

    def test_the_names_wherever_the_game_says_them(self):
        """The village's counts for staff, Staff Home's line, the menu, and nowhere the old ones."""
        keeper = self.staff('PetNames', 0xFFFFFF)
        for status in (0, 0, 1):
            self.petition(0, status, name='Someone')
        body = self.show(keeper, 'superuser.php', 'Staff Home')
        self.assertIn('1 being worked on.', words(content(body)))
        self.assertIn('Contributor Points', words(body))
        village = self.show(keeper, 'village.php')
        self.assertIn('New', html.unescape(village))
        self.assertIn('Being Worked On', html.unescape(village))
        for page in (body, village, self.show(keeper, 'viewpetition.php')):
            for old in ('Unhandled', 'In progress', 'In Progress', 'in progress', 'Contributor points', 'Top level', 'Bug or suggestion', 'Awaiting points'):
                self.assertNotIn(old, words(page))

    def look(self):
        """Each of the five pages with something on it, the worst there may be, whole and with its credits."""
        keeper = self.staff('PetFramed')
        asks = self.someone('PetWorst', name=f'Farmboy {WIDE}', lastip=LONGEST, donation=5)
        petition = self.petition(asks, words='W' * 200 + ' <b>`4markup`0</b>', letter='W' * 200, ip=LONGEST)
        self.ban(LONGEST, '', 2, 'W' * 230 + '<b>`4&"', by='W' * 50)
        for address, title, there in (('viewpetition.php', 'Petitions', 'W' * 20), (f'viewpetition.php?op=view&id={petition}', f'Farmboy {WIDE} Asks', 'W' * 200), (BANS, 'Bans', 'W' * 230 + '<b>&"'),
                                      (f'{ADD}&userid={asks}', f'Ban Farmboy {WIDE}', 'What to stop'), (POINTS, 'Contributor Points', '5 points, none spent')):
            with self.subTest(address=address):
                body = self.show(keeper, address, title)
                self.assertIn(there, words(body))
                self.assertNotIn('<b>`4', body)
                self.assertEqual(1, len(re.findall(r'<link rel="stylesheet" href="assets/ui/staff\.css\?v=[0-9a-f]{12}">', body)))
                yield keeper, address, body

    def test_in_an_older_template(self):
        with self.older_template('(?:wayout|staff|pagenav)', 1):
            for _, address, body in self.look():
                for way in {ADD: 'user.php?op=edit', 'viewpetition.php?op=view': 'viewpetition.php'}.items():
                    if address.startswith(way[0]):
                        self.assertIn(f'href="{way[1]}', body)
                if address == BANS:
                    self.assertIn(f'href="{ADD}"', re.sub(r'[?&](?:amp;)?c=[0-9-]+', '', body), 'the title\'s button')

    def test_in_the_safe_frame(self):
        with self.safe_frame():
            pages = list(self.look())
            self.assertEqual(5, len(pages))
            keeper = pages[0][0]
            # A press and a refusal in it.
            self.assertEqual({'ip': 'Write an address, or the start of one.', 'ban-reason': 'Write a reason. A ban needs one.'}, refused(self.page(keeper.request(SAVE, self.ban_form(keeper)), 400, 'Add a Ban'))[1])
            self.go(keeper, SAVE, {**self.ban_form(keeper), 'ip': DOTS, 'reason': 'Spam.'}, BANS, 'Bans')


class Limited:
    """What the mail says of its limit, whatever the wait it names."""

    def __eq__(self, other):
        return re.fullmatch(r'Your message was not sent: you can send 1 message in 10 minutes\. Try again in \d+ (?:minutes|seconds?)\. Nothing was changed\.', str(other)) is not None

    def __repr__(self):
        return 'the limit of the mail'


def spaced(said):
    """A question's words with one space between its parts."""
    return re.sub(r'\s+', ' ', said).strip()


if __name__ == '__main__':
    unittest.main()
