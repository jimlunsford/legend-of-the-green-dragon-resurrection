"""The staff's side of what players say, over HTTP as staff and players without scripts use it (maintenance task 99; moderate.php, lib/moderation_acts.php,
lib/moderation_list.php; docs/history/maintenance/MAINT99-20270101.md).

- Who has which of Moderation's four tabs, the one entry in the staff's menu and the row on Staff Home; and every press sent by hand by each of them.
- Reported: what waits, in its order, with who reported it and why, and only what a staff member may moderate, in the lists and in every number.
- Take It Down: the box that asks why, each refusal with what was typed and ticked kept, the ban beside it, and the letter, one to a player however many lines went.
- Keep It; a page that changed after its report; the same thing seen to by two; reported again.
- A post's dots: a page that asks why, at a place, on the feed and on a player's page, and for a form from before this task.
- Put It Back: lines, replies and the parts of a page, each with something new written since, and pressed twice.
- Who reported something is in nothing a player gets, and whom a player follows or blocks is in nothing staff see. A block leaves the other's follow where it is.

What a press writes, two staff members at once and a press that fails are tests/unit/StaffsSideTest.php's; what the other tests of these pages held is in
test_moderation_pages_http.py, whose fixtures these are; how the pages look is tests/browser/moderation.py's.
"""
import html
import json
import re
import unittest

import test_moderation_pages_http as moderation
import test_players_page_http as pages
import test_staff_shell_http as shell
from test_anonymous_sessions_http import Forms

AUDIT, ACCOUNTS, CLANS, COMMENTS, PETITIONS = moderation.AUDIT, moderation.ACCOUNTS, moderation.CLANS, moderation.COMMENTS, moderation.PETITIONS
SAID, PAGES, THE_RECORD, REASON, BLOCKED, FAR = moderation.SAID, moderation.PAGES, moderation.THE_RECORD, moderation.REASON, moderation.BLOCKED, moderation.FAR
NOT_YOURS, EXPIRED = moderation.NOT_YOURS, moderation.EXPIRED
words, bare, content, done, notes, items, rows, listed = moderation.words, moderation.bare, moderation.content, moderation.done, moderation.notes, moderation.items, moderation.rows, moderation.listed
TAKES, KEEPS = 'moderate.php?op=takedown', 'moderate.php?op=keep'
WRONG = "If you think that's wrong, say so with Petition for Help."
HIDDEN = re.compile(r"""<input type=['"]hidden['"] name=['"]([^'"]+)['"] value=['"]([^'"]*)['"]""")


def tabs(body):
    """Moderation's tabs: [(its words, its number, whether it is the open one)], and where each leads."""
    nav = re.search(r'<nav class="rz-boardtabs rz-modtabs" aria-label="This page">(.*?)</nav>', body, re.S)
    found = re.findall(r'<a class="button" href="([^"]*)"( aria-current="page")?><span>([^<]*)</span>(?: <span class="rz-badge">([0-9,]+)</span>)?</a>', nav[1]) if nav else []
    return [(html.unescape(name), int(number or 0), bool(here)) for _, here, name, number in found], [bare(href) for href, _, _, _ in found]


def entries(body):
    """The staff's menu: {words: address}."""
    return {label: bare(address) for _, _, label, address, _, _ in shell.staff_nav(body)}


def boxes(ask):
    """What stands in the box "Take It Down" opens: the parts to tick with whether each is, why, whether there is a ban and it is ticked, and what is wrong."""
    return {'parts': {name: bool(ticked) for name, ticked in re.findall(r"name='part\[(\w+)\]' value='1'( checked)?>", ask)}, 'why': html.unescape(re.search(r"name='why'[^>]* value=\"([^\"]*)\"", ask)[1]),
            'ban': None if "name='ban'" not in ask else bool(re.search(r"name='ban' value='1' checked", ask)), 'wrong': [words(line) for line in re.findall(r"<p id='[^']*-wrong' class='rz-modwrong'>(.*?)</p>", ask)]}


class StaffsSideHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'page', 'setUpClass', 'tearDownClass', 'setUp', 'tearDown', 'does', 'at', 'staff', 'someone',
                  'says', 'clan', 'show', 'form', 'go', 'assertSmall', 'stored', 'deleted', 'ticks', 'delete', 'letters', 'letter', 'bio', 'dots', 'taking', 'letting', 'take', 'followed', 'back', 'record', 'choose'):
        locals()[_name] = moderation.ModerationPagesHttpTests.__dict__[_name]
    del _name

    def world(self):
        """All a press could write; a first page stores an account's preferences as the game fills them in."""
        return moderation.ModerationPagesHttpTests.__dict__['world'](self, 'prefs')

    def clear(self):
        moderation.ModerationPagesHttpTests.__dict__['clear'](self)
        for table in ('account_follows', 'account_blocks', 'commentary_likes'):
            self.query(f'DELETE FROM {table}')

    # Fixtures -------------------------------------------------------------------------------------------------------

    def answers(self, post, author, comment, minutes=4):
        """A reply to a post, and its number."""
        line = self.says(self.query('SELECT section FROM commentary WHERE commentid=?', [post])[0]['section'], author, comment, minutes)
        self.query('UPDATE commentary SET parent=? WHERE commentid=?', [post, line])
        return line

    def reports(self, line, *why, minutes=10):
        """A line reported: (by whom, why), the first the oldest."""
        for n, (reporter, reason) in enumerate(why):
            self.query('INSERT INTO commentary_reports (commentid,reporter,reason,reportdate,closed) VALUES (?,?,?,?,0)', [line, reporter, reason, self.at(minutes - n)])

    def profile(self, acctid, motto=None, says=None, links=None, minutes=30):
        """What a player put on their page, each part that is given."""
        if motto is not None or links is not None:
            row = {**({} if motto is None else {'motto': motto}), **({} if links is None else {f'link{n + 1}': (links + [''] * 5)[n] for n in range(5)}), 'changed': self.at(minutes)}
            self.query('INSERT INTO account_pages (acctid,' + ','.join(row) + ') VALUES (?' + ',?' * len(row) + ') ON DUPLICATE KEY UPDATE ' + ','.join(f'{name}=VALUES({name})' for name in row), [acctid, *row.values()])
        if says is not None:
            self.put(acctid, bio=says, biotime=self.at(minutes))

    def stands(self, acctid):
        """What is on a player's page now: the motto, whether it is stopped, the words with their time, the links."""
        page = (self.query('SELECT * FROM account_pages WHERE acctid=?', [acctid]) or [{'motto': '', 'mottoblocked': 0, **{f'link{n}': '' for n in range(1, 6)}}])[0]
        return page['motto'], int(page['mottoblocked']), self.bio(acctid)[0], [page[f'link{n}'] for n in range(1, 6) if page[f'link{n}']]

    def reports_page(self, client, acctid, reason):
        """A player's page reported from it, as a player does: a page that asks, and its answer."""
        body = self.page(client.request(f'bio.php?char={acctid}'), 200)
        action, inside = re.search(r"(?s)<form id='rz-press-__page__' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", body).groups()
        asks = self.page(client.request(html.unescape(action), {**dict(HIDDEN.findall(inside)), 'press': f'reportpage:{acctid}'}), 200, 'Report a Page')
        action, inside = re.search(r"(?s)<form action='([^']*)' method='POST' class='rz-paperform rz-report'>(.*?)</form>", asks).groups()
        answer = client.request(html.unescape(action), {**dict(HIDDEN.findall(inside)), 'reason': reason})
        self.assertEqual(303, answer[0], words(answer[2])[:900])

    def sends(self, body, address, what):
        """What the form of a row sends: "Keep It"'s, "Put It Back"'s or the box's under "Take It Down"."""
        forms = Forms()
        forms.feed(body)
        found = [dict(fields) for action, fields in forms.forms if bare(action) == address and dict(fields).get('what') == what]
        self.assertEqual(1, len(found), (address, what))
        return found[0]

    def press(self, client, address, fields):
        self.allow(client.acctid, address)
        return client.request(address, fields)

    def after(self, client, answer, to='moderate.php'):
        """The 303 a press leads back by, followed: the page there."""
        self.assertEqual((303, to), (answer[0], answer[1].get('Location')), words(answer[2])[:900])
        return self.page(client.request(to), 200, 'Moderation')

    def takes_down(self, client, what, to='moderate.php', shown=None, **more):
        """A line or a page taken down from where it is listed: the page after."""
        body = self.show(client, shown or to)
        fields = {name: value for name, value in self.sends(body, TAKES, what).items() if not name.startswith('part[') and name != 'ban'}
        return self.after(client, self.press(client, TAKES, {**fields, **more}), to)

    def token(self, client):
        """A form's token that is this session's own, whoever it is."""
        return re.search(r'name="csrf_token" value="([0-9a-f]{64})"', self.show(client, 'gardens.php'))[1]

    # Who may open what, and press what ------------------------------------------------------------------------------

    def test_the_tabs_the_menu_and_staff_home_by_the_flags(self):
        """One entry, Moderation: for the moderation flag with how many wait, for the record's alone leading there; each tab only for who may open it, on every tab; and the row on Staff Home."""
        author = self.someone('SideAuthor')
        for n in range(3):
            self.reports(self.says('inn', author, f'Line {n}.'), (author + 1, ''), (author + 2, ''), minutes=121)
        every = [('Reported', 3), ('Everything Said', 0), ("Players' Pages", 0), ('Record', 0)]
        addresses = ['moderate.php', SAID, PAGES, THE_RECORD]
        cases = [('comments alone', COMMENTS, every[:3], 'moderate.php'), ('the record alone', AUDIT, every[3:], THE_RECORD), ('both', COMMENTS | AUDIT, every, 'moderate.php'), ('with the accounts', COMMENTS | ACCOUNTS, every[:3], 'moderate.php'),
                 ('petitions too', COMMENTS | PETITIONS, every[:3], 'moderate.php'), ('petitions alone', PETITIONS, [], None), ('every other flag', 0xffffff & ~(COMMENTS | AUDIT | 1), [], None), ('every flag', 0xffffff, every, 'moderate.php')]
        for n, (case, flags, wanted, entry) in enumerate(cases):
            with self.subTest(case=case):
                keeper = self.staff(f'SideTabs{n}', flags)
                home = self.show(keeper, 'superuser.php', 'Staff Home')
                found = {name: address for name, address in entries(home).items() if address.split('?')[0] in ('moderate.php', 'bios.php')}
                self.assertEqual({} if entry is None else {'Moderation' if entry == THE_RECORD else 'Moderation, 3 reported': entry}, found)
                queue = {row['name']: (row['number'], row['lines'], [bare(href) for href in re.findall(r'<a class="button" href="([^"]*)"', row['part'])]) for row in rows(home)}
                self.assertEqual(('3', ['The oldest came 2 hours 1 minute ago.'], ['moderate.php']) if flags & COMMENTS else None, queue.get('Reported by Players'))
                self.assertEqual([SAID] if flags & COMMENTS else None, queue['Said Today'][2] if 'Said Today' in queue else None)
                may = addresses if len(wanted) == 4 else addresses[:3] if len(wanted) == 3 else addresses[3:] if wanted else []
                for address in addresses:
                    self.allow(keeper.acctid, address)
                    answer = keeper.request(address)
                    if address not in may:
                        self.assertEqual((403, 'This action is not authorized.'), (answer[0], answer[2]))
                        continue
                    shown, lead = tabs(self.page(answer, 200, 'Moderation'))
                    self.assertEqual(([(name, number, to == address) for (name, number), to in zip(wanted, may)], may), (shown, lead))

    def test_every_press_sent_by_hand_by_each_kind_of_staff_and_by_a_player(self):
        """Each asks for its own flag on every request, a ban for the accounts' too; whoever lacks one gets 403 and changes nothing."""
        author, rude = self.someone('SideWritten'), self.someone('SideTold')
        hall = self.clan()
        kinds = [('comments alone', COMMENTS, {}), ('the record alone', AUDIT, {}), ('both', COMMENTS | AUDIT, {}), ('with the accounts', COMMENTS | ACCOUNTS, {}), ('an officer of a clan', COMMENTS, {'clanid': hall, 'clanrank': 20}),
                 ('petition staff', PETITIONS, {}), ('petition staff who moderate', COMMENTS | PETITIONS, {}), ('accounts alone', ACCOUNTS, {}), ('a player', 0, {})]
        self.setting('officermoderate', 1)
        forged = set()
        for n, (kind, flags, fields) in enumerate(kinds):
            client = self.staff(f'SideHand{n}', flags, **fields)
            token = {'csrf_token': self.token(client)}
            comments, bans, audits = bool(flags & COMMENTS), bool(flags & COMMENTS and flags & ACCOUNTS), bool(flags & AUDIT)

            def make():
                """Something for each press, anew: a reported line, a reported page, a kept line, a kept motto, somebody who is stopped."""
                for table in ('commentary', 'commentary_reports', 'account_pages', 'account_page_reports', 'moderatedcomments', 'moderatedpages', 'bans', 'mail'):
                    self.query(f'DELETE FROM {table}' + (' WHERE msgto IN (?,?)' if table == 'mail' else ''), [author, rude] if table == 'mail' else [])
                line = self.says('inn', rude, 'Rude.')
                self.reports(line, (author, 'Why.'))
                self.profile(author, motto='A motto.', says='Some words.', links=['https://one.example'])
                self.query("INSERT INTO account_page_reports (acctid,reporter,reason,reportdate,closed) VALUES (?,?,'',NOW(),0)", [author, rude])
                self.query("INSERT INTO account_pages (acctid,motto,mottoblocked,changed) VALUES (?,?,1,NOW())", [rude, BLOCKED])
                self.query('INSERT INTO moderatedpages (acctid,moderator,moddate,reason,parts) VALUES (?,1,NOW(),\'Why.\',?)', [rude, json.dumps({'motto': 'Old.'})])
                kept = int(self.query('SELECT MAX(modid) AS n FROM moderatedpages')[0]['n'])
                return line, kept, self.record(1, rude, 'Kept.', number=line + 1000)
            seen = lambda: re.search(r"name='seen' value='([0-9a-f]{16})'", self.show(self.keeper, PAGES))[1]
            self.keeper = self.staff('SideSees', COMMENTS) if n == 0 else self.keeper
            for press, may in (('keep a line', comments), ('keep a page', comments), ('take a line down', comments), ('take a line down with a ban', bans), ('take a page down', comments), ('let them write', comments), ('take ticked lines down', comments),
                               ('take ticked lines down with a ban', bans), ('put a line back', audits), ('put a page back', audits), ('the dots', comments), ('the dots with a ban', bans), ('the dots, before this task', comments)):
                with self.subTest(who=kind, press=press):
                    line, kept, old = make()
                    address, sent = {
                        'keep a line': (KEEPS, {'what': f'line:{line}'}), 'keep a page': (KEEPS, {'what': f'page:{author}'}), 'take a line down': (TAKES, {'what': f'line:{line}', 'why': 'Rude.'}),
                        'take a line down with a ban': (TAKES, {'what': f'line:{line}', 'why': 'Rude.', 'ban': '1'}), 'take a page down': (TAKES, {'what': f'page:{author}', 'why': 'Rude.', 'part[motto]': '1', 'seen': seen() if press == 'take a page down' else ''}),
                        'let them write': ('moderate.php?op=write', {'what': f'motto:{rude}'}), 'take ticked lines down': ('moderate.php?op=commentdelete&area=&comscroll=0', {f'comment[{line}]': '1', 'why': 'Rude.'}),
                        'take ticked lines down with a ban': ('moderate.php?op=commentdelete&area=&comscroll=0', {f'comment[{line}]': '1', 'why': 'Rude.', 'delnban': '1'}), 'put a line back': (THE_RECORD + '&subop=undelete', {'what': f'line:{old}'}),
                        'put a page back': (THE_RECORD + '&subop=undelete', {'what': f'page:{kept}'}), 'the dots': ('gardens.php?comment=1', {'removecomment': str(line), 'section': 'gardens', 'why': 'Rude.'}),
                        'the dots with a ban': ('gardens.php?comment=1', {'removecomment': str(line), 'section': 'gardens', 'why': 'Rude.', 'ban': '1'}), 'the dots, before this task': ('gardens.php?comment=1', {'removecomment': str(line)}),
                    }[press]
                    before = self.world()
                    status, headers, body = self.press(client, address, {**token, **sent})
                    if may:
                        self.assertEqual(200 if press.endswith('this task') else 303, status, words(body)[:900])
                        self.assertEqual(press.endswith('this task'), before == self.world(), 'the form from before gets the page that asks, and changes nothing')
                        self.assertEqual(1 if 'ban' in press else 0, len(self.query('SELECT uniqueid FROM bans')))
                    else:
                        self.assertEqual((403, before), (status, self.world()), words(body)[:900])
                        self.assertNotIn('Rude.', words(body))
                    # Without this session's token, or by a link, it does nothing for the first who may either.
                    if not may or press in forged:
                        continue
                    forged.add(press)
                    line, kept, old = make()
                    before = self.world()
                    for without in ({**sent, 'csrf_token': '0' * 64}, sent):
                        self.assertIn(self.press(client, address, without)[0], (403, 405))
                    if not address.startswith('gardens') and 'subop' not in address:
                        self.assertIn(self.press(client, address, None)[0], (403, 405))
                    self.assertEqual(before, self.world())
        self.assertEqual(13, len(forged))

    # Reported -------------------------------------------------------------------------------------------------------

    def test_what_waits_and_in_which_order(self):
        """Lines and pages in one list, the most open reports first, then the oldest report; what each row says; and nothing of a closed report, of a locked author or of a reply whose post is down."""
        keeper = self.staff('SideKeeper', COMMENTS | ACCOUNTS)
        self.assertEqual((['Nothing reported.'], []), (notes(self.show(keeper, 'moderate.php')), items(self.show(keeper, 'moderate.php'))))
        hall = self.clan()
        wystan, oswin = self.someone('SideWystan', race='Troll', clanid=hall, clanrank=20), self.someone('SideOswin', name='`2Farmboy `&Oswin`0')
        linnet, tamsin = self.someone('SideLinnet'), self.someone('SideTamsin', name='<b>Tamsin</b>')
        shut = self.someone('SideShut', locked=1)
        post = self.says('inn', oswin, 'How do I get past <i>Mireraband</i>?', 70)
        reply = self.answers(post, wystan, 'Then `4learn`0 to fight.', 60)
        swords = self.says('village', wystan, ':sells swords.', 125)
        bell = self.says('gardens', 0, '/gameA bell.', 50)
        self.reports(reply, (oswin, 'Mean for "no" reason.'), minutes=40)
        self.reports(swords, (linnet, 'He says it <b>everywhere</b>.'), (tamsin, ''), minutes=30)
        self.reports(bell, (99999999, 'So loud.'), minutes=20)
        self.reports(self.says('inn', shut, 'Of a locked one.'), (oswin, ''))
        gone = self.says('inn', oswin, 'To go.')
        self.reports(self.answers(gone, linnet, 'To what is gone.'), (oswin, ''))
        self.query('DELETE FROM commentary WHERE commentid=?', [gone])
        quiet = self.says('inn', oswin, 'Seen to.')
        self.reports(quiet, (linnet, ''))
        self.query('UPDATE commentary_reports SET closed=1 WHERE commentid=?', [quiet])
        self.profile(linnet, motto='Ember are `4cowards`0', links=['https://linnet.example/list', 'https://linnet.example/b'])
        for reporter, minutes in ((wystan, 35), (oswin, 34)):
            self.query('INSERT INTO account_page_reports (acctid,reporter,reason,reportdate,closed) VALUES (?,?,?,?,0)', [linnet, reporter, 'The link is a list.', self.at(minutes)])
        body = self.show(keeper, 'moderate.php', 'Moderation')
        found = items(body)
        self.assertEqual([('Page SideLinnet', None), ('Page SideWystan', 'sells swords.'), ('Page SideWystan', 'Then learn to fight.'), ('The game', 'A bell.')], [(row['name'], row['words']) for row in found])
        self.assertEqual({'Motto': 'Ember are cowards', 'Links': 'linnet.example/list, linnet.example/b'}, found[0]['parts'], 'a part with nothing in it is left out')
        self.assertEqual(['Page SideLinnet their page', 'Page SideWystan MODE 2h, Degolburg Square', "Page SideWystan MODE 1h, The Boar's Head Inn", 'The game 50m, Gardens'], [row['head'] for row in found])
        self.assertEqual([[], [], ['A reply to Farmboy Oswin: "How do I get past <i>Mireraband</i>?"'], []], [row['under'] for row in found])
        self.assertEqual([['Page SideWystan "The link is a list."', 'Farmboy Oswin "The link is a list."'], ['Page SideLinnet "He says it <b>everywhere</b>."', '<b>Tamsin</b> gave no reason.'], ['Farmboy Oswin "Mean for "no" reason."'], ['Somebody "So loud."']], [row['why'] for row in found])
        self.assertEqual([['Take It Down', 'Keep It']] * 4, [row['acts'] for row in found])
        self.assertTrue(all(row['picture'] for row in found))
        self.assertNotIn('<b>Tamsin', body)
        self.assertNotIn('<i>Mireraband', body)
        account = lambda who: ('Their Account', f'user.php?op=edit&userid={who}')
        self.assertEqual([('Their Page', f'bio.php?char={linnet}'), account(linnet)], found[0]['dots'][:2])
        self.assertEqual([('Their Page', f'bio.php?char={wystan}'), account(wystan)], found[1]['dots'][:2])
        self.assertIsNone(found[3]['dots'], "the game's own line is nobody's")
        # "Ban" opens Add a Ban with its reason filled in, as today.
        for row, reason in ((found[1], 'Page SideWystan sells swords.'), (found[0], 'On Page SideLinnet\'s page: "Ember are cowards", "linnet.example/list, linnet.example/b"')):
            name, address = row['dots'][2]
            self.assertEqual('Ban', name)
            form = self.page(keeper.request(re.search(re.escape(html.escape(address).replace('&#x27;', '&#039;')) + r'[^"]*', self.show(keeper, 'moderate.php'))[0].replace('&amp;', '&')), 200)
            # A line's begins with its author's clan, as everywhere.
            self.assertEqual(reason, next(dict(fields)['reason'] for _, fields in self.forms(form) if 'reason' in dict(fields))[-len(reason):])
        # Without the accounts' flag the dots lead to the page alone, and no box has a ban.
        plain = self.show(self.staff('SidePlain', COMMENTS), 'moderate.php')
        self.assertEqual([1, 1, 1, None], [row['dots'] and len(row['dots']) for row in items(plain)])
        self.assertEqual([None] * 4, [boxes(row['ask'])['ban'] for row in items(plain)])
        self.assertEqual([None, False, False, None], [boxes(row['ask'])['ban'] for row in found], 'a page is banned for with Ban, and nobody for the game')

    def forms(self, body):
        found = Forms()
        found.feed(body)
        return found.forms

    def test_cancel_without_a_script_goes_back_to_its_row(self):
        """From both pages of Reported and from Players' Pages: its address answers at once with that page, the row there and every box closed, although the clock went on by a second between the rows and
        the menu; and the page allows that address with the counter and no other. Until maintenance task 99's third follow-up only a menu's entry made in the same second allowed it."""
        keeper, author = self.staff('SideCancels', COMMENTS | ACCOUNTS), self.someone('SideCancelled')
        self.profile(author, motto='A motto.')
        for n in range(26):
            self.reports(self.says('inn', author, f'Line {n}.', 100 - n), (keeper.acctid, 'Why.'))
        for address, count in (('moderate.php', 25), ('moderate.php?page=2', 1), (PAGES, 1)):
            with self.subTest(address=address):
                self.does('ticks')
                body = self.show(keeper, address)
                self.does()
                made = [html.unescape(link) for link in re.findall(r'<a class="button" href="([^"]*)" data-rz-shut>Cancel</a>', body)]
                self.assertEqual(count, len(made))
                self.assertEqual({address}, {bare(link.split('#')[0]) for link in made})
                links = {link.split('#')[0] for link in made}
                counters = {re.search(r'c=[0-9-]+', link)[0] for link in links}
                allowed = self.read(self.query('SELECT allowednavs FROM accounts WHERE acctid=?', [keeper.acctid])[0]['allowednavs'])
                to, row = made[-1].split('#')
                status, headers, back = keeper.request(to)
                self.assertEqual((200, None), (status, headers.get('Location')))
                self.assertEqual(links, {link for link in allowed if re.search(r'c=[0-9-]+|\Z', link)[0] in counters})
                self.assertEqual('Moderation', words(re.search(r'<h1[^>]*>(.*?)</h1>', back, re.S)[1]))
                self.assertEqual([False] * count, [shown['open'] for shown in items(back)])
                self.assertRegex(back, rf'<li[^>]* id=["\']{row}["\']|<li id=["\']{row}["\']')

    def test_twenty_five_to_a_page(self):
        """25, 26 and 51 things: every one once, and a page past the last is the last."""
        keeper, author = self.staff('SidePager', COMMENTS), self.someone('SideOften')
        for count, wanted in ((25, [25]), (26, [25, 1]), (51, [25, 25, 1])):
            with self.subTest(reported=count):
                for table in ('commentary', 'commentary_reports'):
                    self.query(f'DELETE FROM {table}')
                made = [self.says('inn', author, f'Line {n}.') for n in range(count)]
                for n, line in enumerate(made):
                    self.reports(line, (author + 1, ''), minutes=500 - n)
                seen = []
                for page, many in enumerate(wanted, 1):
                    address = 'moderate.php' + (f'?page={page}' if page > 1 else '')
                    body = self.show(keeper, address)
                    self.assertEqual((many, ('Reported', count, True)), (len(items(body)), tabs(body)[0][0]))
                    seen += [int(n) for n in re.findall(r"<li id='rz-line-(\d+)'>", body)]
                    self.assertEqual(1 if len(wanted) > 1 else 0, body.count("<nav class='rz-pager rz-admin-pager'"))
                self.assertEqual(made, seen)
                self.assertEqual([row['words'] for row in items(body)], [row['words'] for row in items(self.show(keeper, 'moderate.php?page=999'))])
        # A press comes back to the page it was made on.
        fields = self.sends(self.show(keeper, 'moderate.php?page=2'), KEEPS, f'line:{made[30]}')
        body = self.after(keeper, self.press(keeper, KEEPS, fields), 'moderate.php?page=2')
        self.assertEqual((['Kept. Its reports are closed.'], 50, 25), (done(body), tabs(body)[0][0][1], len(items(body))))
        for address in ('moderate.php?page=0', 'moderate.php?page=x', 'moderate.php?page=-1', 'moderate.php?page[]=1'):
            self.allow(keeper.acctid, address)
            self.assertEqual("That isn't a page there is here. Nothing was changed.", self.assertSmall(keeper.request(address), 400, 'Back to Moderation', 'moderate.php'))

    def test_only_what_a_staff_member_may_moderate_waits_for_them(self):
        """resurrection_comment_theirs() for a line's place: the same number in the tab, in the menu and on Staff Home, and of another place nothing anywhere, by hand neither."""
        one, two = self.clan(), self.clan('The Other Order', 'OTHR')
        author, teller = self.someone('SideCloseted'), self.someone('SideTeller')
        places = {place: self.says(place, author, f'Said at {place}.') for place in ('inn', 'veterans', 'superuser', f'clan-{one}', f'clan-{two}', f'CLAN-{one}', 'pet-7')}
        for place, line in places.items():
            self.reports(line, (teller, f'Reported at {place}.'))
        open_, hall, mine = ['inn', 'veterans', 'superuser'], [f'clan-{one}', f'CLAN-{one}'], [f'clan-{one}', f'clan-{two}', f'CLAN-{one}']
        cases = [('comments alone', COMMENTS, {}, 1, open_), ('an officer', COMMENTS, {'clanid': one, 'clanrank': 20}, 1, open_ + hall), ('an officer, the setting off', COMMENTS, {'clanid': one, 'clanrank': 20}, 0, open_ + hall),
                 ('a member', COMMENTS, {'clanid': one, 'clanrank': 10}, 1, open_ + hall), ('an applicant', COMMENTS, {'clanid': one, 'clanrank': 0}, 1, open_), ('the halls', COMMENTS | CLANS, {}, 0, open_ + mine), ('petition staff', COMMENTS | PETITIONS, {}, 0, open_ + ['pet-7']),
                 ('every other flag', 0xffffff & ~(CLANS | PETITIONS | 1), {}, 0, open_), ('every flag', 0xffffff, {}, 0, list(places))]
        for n, (case, flags, fields, officers, theirs) in enumerate(cases):
            with self.subTest(case=case):
                self.setting('officermoderate', officers)
                keeper = self.staff(f'SideOnly{n}', flags, **fields)
                # The record lists every place's lines to whoever has its flag, as it did; it has none here.
                pages_ = {address: self.show(keeper, address) for address in ('superuser.php', 'moderate.php', SAID, PAGES)}
                self.assertEqual({f'Said at {place}.' for place in theirs}, {row['words'] for row in items(pages_['moderate.php'])})
                for address, body in pages_.items():
                    self.assertEqual('moderate.php', entries(body)[f'Moderation, {len(theirs)} reported'], address)
                    if address != 'superuser.php':
                        self.assertEqual(('Reported', len(theirs), address == 'moderate.php'), tabs(body)[0][0])
                    for place in set(places) - set(theirs):
                        self.assertNotIn(f'Reported at {place}.', words(body), address)
                        if place not in open_ and address != 'superuser.php':
                            self.assertNotIn(f'Said at {place}.', words(body), address)
                [row] = [row for row in rows(pages_['superuser.php']) if row['name'] == 'Reported by Players']
                self.assertEqual(str(len(theirs)), row['number'])
                token = self.token(keeper)
                for place in set(places) - set(theirs):
                    before = self.world()
                    for address, more in ((KEEPS, {}), (TAKES, {'why': 'Rude.'}), (TAKES, {}), (TAKES, {'why': ' '})):
                        body = self.press(keeper, address, {'csrf_token': token, 'what': f'line:{places[place]}', **more})
                        self.assertEqual(NOT_YOURS, self.assertSmall(body, 403, 'Back to Moderation', 'moderate.php'))
                        self.assertNotIn(f'Said at {place}.', body[2])
                        self.assertNotIn('SideCloseted', body[2])
                    self.assertEqual(before, self.world())

    def test_what_is_reported_of_ones_own_says_why_and_not_by_whom(self):
        """A moderator whose own line or page is reported sees it there as the others do, with the reasons, and with nobody's name."""
        me, teller = self.staff('SideOwn', COMMENTS | ACCOUNTS), self.someone('SideTellsOfIt')
        self.reports(self.says('inn', me.acctid, 'My own.'), (teller, 'I know who you are.'))
        self.profile(me.acctid, motto='Mine.')
        self.query("INSERT INTO account_page_reports (acctid,reporter,reason,reportdate,closed) VALUES (?,?,'',NOW(),0)", [me.acctid, teller])
        body = self.show(me, 'moderate.php')
        self.assertEqual([['A player "I know who you are."'], ['A player gave no reason.']], [row['why'] for row in items(body)])
        self.assertNotIn('SideTellsOfIt', body)
        self.assertEqual([None, None], [boxes(row['ask'])['ban'] for row in items(body)], 'nor are they asked whether to ban themselves')
        self.assertEqual(['Taken down.'], done(self.takes_down(me, f'line:{self.query("SELECT commentid FROM commentary")[0]["commentid"]}', why='Mine.')))
        self.assertEqual([0], self.letters(me.acctid), 'no letter goes to the one who pressed')

    # Take It Down, and the letter -----------------------------------------------------------------------------------

    def test_take_it_down_asks_why_and_a_letter_says_it(self):
        """The box under the row, closed until it is pressed, with no script; each refusal with what is wrong under its box and everything kept; then what the page and the letter say, and the ban."""
        keeper, wystan, teller = self.staff('SideTakes', COMMENTS | ACCOUNTS), self.someone('SideRude', name='`2Knight `&Wystan`0'), self.someone('SideTold')
        line = self.says('inn', wystan, 'Buy my `4swords`0, <b>you</b> fools.')
        self.reports(line, (teller, 'Selling.'))
        # The clock goes on by a second between the rows and the menu, which Cancel's address has nothing to do with.
        self.does('ticks')
        [row] = items(self.show(keeper, 'moderate.php'))
        self.does()
        self.assertEqual((False, {'parts': {}, 'why': REASON, 'ban': False, 'wrong': []}), (row['open'], boxes(row['ask'])))
        self.assertRegex(row['ask'], rf"<label for='rz-line-{line}-why'>Why\? The player reads this\.</label><input class='input' type='text' id='rz-line-{line}-why' name='why' maxlength='255'")
        self.assertIn('Ban them for 3 days too', words(row['ask']))
        # An address that is the page's own but for a # would load nothing, and leave the box open: it has the counter that the menu's links have.
        cancel = html.unescape(re.search(r'<a class="button" href="([^"]*)" data-rz-shut>Cancel</a>', row['ask'])[1])
        self.assertRegex(cancel, rf'\Amoderate\.php\?c=[0-9-]+#rz-line-{line}\Z')
        self.assertEqual([False], [shown['open'] for shown in items(self.page(keeper.request(cancel.split('#')[0]), 200, 'Moderation'))])
        fields = self.sends(self.show(keeper, 'moderate.php'), TAKES, f'line:{line}')
        before = self.world()
        for typed, why in (('', 'Say why. The player reads this.'), (' \t', "That can't be read. Write it again, on one line."), ('`4 `0', 'Say why. The player reads this.'), ('é' * 256, 'Too long. Use 255 letters at most.'), ('One\nTwo', "That can't be read. Write it again, on one line.")):
            for ban in ({}, {'ban': '1'}):
                with self.subTest(typed=typed[:4], ban=ban):
                    body = self.page(self.press(keeper, TAKES, {**{name: value for name, value in fields.items() if name != 'ban'}, 'why': typed, **ban}), 400, 'Moderation')
                    [row] = items(body)
                    self.assertTrue(row['open'])
                    self.assertEqual((bool(ban), [why]), (boxes(row['ask'])['ban'], boxes(row['ask'])['wrong']))
                    if '\n' not in typed and '\t' not in typed:
                        self.assertEqual(typed, boxes(row['ask'])['why'])
                    self.assertRegex(row['ask'], rf"id='rz-line-{line}-why'[^>]* aria-invalid='true' aria-describedby='rz-line-{line}-why-wrong'")
                    self.assertRegex(content(body), rf"<p class='rz-form-refused rz-srefused' role='alert'>Nothing was taken down\. Look at: <a href=\"#rz-line-{line}-why\"><span>Why</span>\.</a></p>")
                    self.assertEqual((before, 'moderate.php', []), (self.world(), self.query('SELECT restorepage FROM accounts WHERE acctid=?', [keeper.acctid])[0]['restorepage'], done(body)))
        body = self.takes_down(keeper, f'line:{line}', why=' It is `4rude`0 & "loud". ', ban='1')
        self.assertEqual((['Taken down. A letter tells Knight Wystan why. Knight Wystan is banned for 3 days.'], ['Nothing reported.']), (done(body), notes(body)))
        self.assertEqual([('It is `4rude`0 & "loud".', '1', str(keeper.acctid))], [(row['reason'], str(row['banned']), str(row['moderator'])) for row in self.query('SELECT reason,banned,moderator FROM moderatedcomments')])
        self.assertEqual(['It is `4rude`0 & "loud".'], [row['banreason'] for row in self.query('SELECT banreason FROM bans')])
        self.assertEqual([keeper.acctid], [int(row['closed']) for row in self.query('SELECT closed FROM commentary_reports')])
        # The letter as its player reads it: plain text, the reason, how to say that it was wrong, and nobody of the staff.
        self.query('DELETE FROM bans')
        reader, status, _ = self.sign_in('SideRude', moderation.PASSWORD)
        self.assertEqual(303, status)
        reader.acctid = wystan
        letter = int(self.query('SELECT messageid FROM mail WHERE msgto=?', [wystan])[0]['messageid'])
        body = self.page(reader.request(f'mail.php?op=read&id={letter}'), 200)
        self.assertIn('Staff took down something you said', words(body))
        self.assertIn(f'Staff took this down: The Boar\'s Head Inn: "Buy my swords, <b>you</b> fools." Why: It is `4rude`0 & "loud". {WRONG}', re.sub(r' (?=[.,])', '', words(body)))
        self.assertNotIn('<b>you', body)
        self.assertNotIn('<span class=\'colLtRed\'>rude', body)
        for hidden in ('SideTakes', 'SideTold', 'Selling.'):
            self.assertNotIn(hidden, body)

    def test_one_letter_to_a_player_however_many_lines(self):
        """Twelve lines of one player at three places are one letter, with ten of them and how many more; three players get one each; and nobody for the game's own line, one's own or a deleted character's."""
        keeper, often = self.staff('SideLetters', COMMENTS), self.someone('SideOften')
        made = [self.says(('inn', 'gardens', 'waiting')[n % 3], often, f'Often {n}.') for n in range(12)]
        body = self.delete(keeper, '', 0, *made, why='Too often.')
        self.assertEqual((['12 lines are taken down. A letter tells Page SideOften why.'], [1]), (done(body), self.letters(often)))
        subject, said = self.letter(often)
        names = {'inn': "The Boar's Head Inn", 'gardens': 'Gardens', 'waiting': 'Clan Hall Waiting Area'}
        self.assertEqual(('Staff took down something you said', 10), (subject, said.count(': "Often ')))
        self.assertIn(f'{names["inn"]}: "Often 0." {names["gardens"]}: "Often 1." {names["waiting"]}: "Often 2."', words(said.replace('`n', ' ')))
        self.assertIn('And 2 more.', said)
        others = [self.someone(f'SideEach{n}') for n in range(3)]
        lines_ = [*(self.says('inn', who, 'Rude.') for who in others), self.says('inn', 0, '/gameHush.'), self.says('inn', keeper.acctid, 'My own.'), self.says('inn', 99999999, 'Of one who is gone.')]
        body = self.delete(keeper, '', 0, *lines_)
        self.assertEqual(['6 lines are taken down. Letters tell Page SideEach0, Page SideEach1 and Page SideEach2 why.'], done(body))
        self.assertEqual(([1, 1, 1, 0], 0), (self.letters(*others, keeper.acctid), int(self.query('SELECT COUNT(*) AS n FROM mail WHERE msgto IN (0,99999999)')[0]['n'])))
        # A press that is refused for one line sends nothing for the others.
        hall = self.clan()
        token = self.token(keeper)
        open_, closed = self.says('inn', often, 'Here.'), self.says(f'clan-{hall}', often, 'In the hall.')
        before = self.world()
        answer = self.press(keeper, 'moderate.php?op=commentdelete&area=&comscroll=0', {'csrf_token': token, f'comment[{open_}]': '1', f'comment[{closed}]': '1', 'why': 'Rude.'})
        self.assertEqual(NOT_YOURS, self.assertSmall(answer, 403, 'Back to Moderation', SAID))
        self.assertEqual(before, self.world())

    def test_parts_of_a_page_taken_down(self):
        """A box for each part that is there, at least one ticked; what is ticked goes and the rest stays; the letter has their text and what can be written again; and what is stopped shows to nobody."""
        keeper, rowan, reader = self.staff('SidePages', COMMENTS | ACCOUNTS), self.someone('SideRowan'), self.player('SideReads')
        self.put(rowan, dragonkills=1, level=10)
        self.query("UPDATE modules SET active=1 WHERE modulename='gallery'")
        for parts, then in ((('motto',), "You can't write a new motto until staff let you."), (('words',), "You can't write new words until staff let you."), (('links',), 'You can add new links.'),
                            (('motto', 'words', 'links'), "You can't write a new motto or new words until staff let you. You can add new links.")):
            with self.subTest(parts=parts):
                for table in ('account_pages', 'account_page_reports', 'moderatedpages', 'mail'):
                    self.query(f'DELETE FROM {table}' + (' WHERE msgto=?' if table == 'mail' else ''), [rowan] if table == 'mail' else [])
                self.profile(rowan, motto='Ember are `4liars`0', says='I <b>hunt</b>.', links=['https://rowan.example/a'])
                self.reports_page(reader, rowan, 'Look at it.')
                [row] = items(self.show(keeper, 'moderate.php'))
                self.assertEqual({'parts': {'motto': False, 'words': False, 'links': False}, 'why': REASON, 'ban': None, 'wrong': []}, boxes(row['ask']))
                fields = self.sends(self.show(keeper, 'moderate.php'), TAKES, f'page:{rowan}')
                fields = {name: value for name, value in fields.items() if not name.startswith('part[')}
                before = self.world()
                body = self.page(self.press(keeper, TAKES, {**fields, 'why': 'Kept as typed.'}), 400, 'Moderation')
                self.assertEqual(({'parts': {'motto': False, 'words': False, 'links': False}, 'why': 'Kept as typed.', 'ban': None, 'wrong': ['Tick what to take down.']}, before), (boxes(items(body)[0]['ask']), self.world()))
                ticked = {f'part[{part}]': '1' for part in parts}
                body = self.page(self.press(keeper, TAKES, {**fields, **ticked, 'why': ''}), 400, 'Moderation')
                self.assertEqual(({part: part in parts for part in ('motto', 'words', 'links')}, ['Say why. The player reads this.'], before), (boxes(items(body)[0]['ask'])['parts'], boxes(items(body)[0]['ask'])['wrong'], self.world()))
                body = self.after(keeper, self.press(keeper, TAKES, {**fields, **ticked, 'why': 'Not in here.'}))
                self.assertEqual((['Taken down. A letter tells Page SideRowan why.'], ['Nothing reported.']), (done(body), notes(body)))
                self.assertEqual((BLOCKED if 'motto' in parts else 'Ember are `4liars`0', int('motto' in parts), BLOCKED if 'words' in parts else 'I <b>hunt</b>.', [] if 'links' in parts else ['https://rowan.example/a']), self.stands(rowan))
                self.assertEqual([(keeper.acctid, None)], [(int(row['closed']), row['was']) for row in self.query('SELECT closed,was FROM account_page_reports')], 'its reports are closed, and the copy is gone')
                subject, said = self.letter(rowan)
                self.assertEqual('Staff took down part of your page', subject)
                texts = {'motto': 'Your motto: "Ember are liars"', 'words': 'Your words: "I <b>hunt</b>."', 'links': 'Your links: "rowan.example/a"'}
                for part, text_ in texts.items():
                    self.assertEqual(part in parts, text_ in said, text_)
                self.assertIn(f'Why: Not in here.`n`n{then}`n`n{WRONG}', said)
                self.assertNotIn('SidePages', said)
                shown = self.page(reader.request(f'bio.php?char={rowan}'), 200)
                self.assertNotIn('Blocked for inappropriate usage', shown)
                self.assertEqual(('motto' not in parts, 'words' not in parts, 'links' not in parts), ('liars' in shown, 'I &lt;b&gt;hunt&lt;/b&gt;.' in shown, 'rowan.example/a' in shown))

    def test_what_was_stopped_before_this_task_shows_to_nobody_and_can_be_let_go(self):
        """account_pages.mottoblocked and a biotime past 9000-01-01, as Bios and the gallery left them: no player's page shows either, Players' Pages lists both with no name and no time, and each can be let go."""
        keeper, old, reader = self.staff('SideBefore', COMMENTS), self.someone('SideOld'), self.player('SideLooks')
        self.query("INSERT INTO account_pages (acctid,motto,mottoblocked,link1,changed) VALUES (?,?,1,'',NOW())", [old, BLOCKED])
        self.put(old, bio=BLOCKED, biotime=FAR, level=10)
        for client in (reader, keeper):
            self.assertNotIn('Blocked for inappropriate usage', self.page(client.request(f'bio.php?char={old}'), 200))
        body = self.show(keeper, PAGES)
        self.assertEqual([("Page SideOld can't write a motto", []), ("Page SideOld can't write words on their page", [])], [(row['head'], row['under']) for row in items(body, 'Stopped by Staff')])
        for part, said in (('motto', 'a motto'), ('words', 'words on their page')):
            body = self.after(keeper, self.press(keeper, 'moderate.php?op=write', self.letting(self.show(keeper, PAGES), f'{part}:{old}')), PAGES)
            self.assertEqual([f'Page SideOld can write {said} again. A letter tells them so.'], done(body))
        self.assertEqual((('', 0, '', []), [2], []), (self.stands(old), self.letters(old), items(body)))

    # Keep It, and things that change meanwhile ----------------------------------------------------------------------

    def test_keep_it_closes_the_reports_and_it_can_be_reported_again(self):
        keeper, author = self.staff('SideKeeps', COMMENTS), self.someone('SideKept')
        one, two = self.player('SideFirst'), self.player('SideSecond')
        self.put(author, level=10)
        line = self.says('inn', author, 'Is it rude?')
        self.reports(line, (one.acctid, 'Yes.'), (two.acctid, ''))
        self.profile(author, motto='Is this?')
        self.reports_page(one, author, 'Yes.')
        for what, name in ((f'line:{line}', 'line'), (f'page:{author}', 'page')):
            fields = self.sends(self.show(keeper, 'moderate.php'), KEEPS, what)
            body = self.after(keeper, self.press(keeper, KEEPS, fields))
            self.assertEqual(['Kept. Its reports are closed.'], done(body))
            self.assertEqual(0 if name == 'page' else 1, len(items(body)))
            before = self.world()
            self.assertEqual(["It isn't reported any more. Nothing was changed."], done(self.after(keeper, self.press(keeper, KEEPS, fields))))
            self.assertEqual(before, self.world())
        self.assertEqual([keeper.acctid] * 2, [int(row['closed']) for row in self.query('SELECT closed FROM commentary_reports')])
        self.assertEqual([(keeper.acctid, None)], [(int(row['closed']), row['was']) for row in self.query('SELECT closed,was FROM account_page_reports')], 'the copy goes when the report is closed')
        self.assertEqual(('Is it rude?', ('Is this?', 0, '', []), [0]), (self.query('SELECT comment FROM commentary')[0]['comment'], self.stands(author), self.letters(author)), 'it stays as it is, and nobody is told')
        # Another player reports the page again, and it waits again with its copy.
        self.reports_page(two, author, 'I think so.')
        [row] = items(self.show(keeper, 'moderate.php'))
        self.assertEqual(['Page SideSecond'.replace('Page ', '') in row['why'][0], 1], [True, len(row['why'])])
        self.assertEqual([{'motto': 'Is this?', 'words': '', 'links': []}], [json.loads(row['was']) for row in self.query('SELECT was FROM account_page_reports WHERE closed=0')])

    def test_a_page_that_changed_after_its_report(self):
        """Each part that isn't what it was at a report says what it was; a page with nothing on it any more still waits; a press made on the page as it was is refused, and everything is kept."""
        keeper, rowan, reader = self.staff('SideChanges', COMMENTS), self.someone('SideChanged'), self.player('SideWatches')
        self.put(rowan, level=10)
        self.profile(rowan, motto='Ember are `4thieves`0', says='Words.', links=['https://changed.example/a'])
        self.reports_page(reader, rowan, 'Look.')
        [row] = items(self.show(keeper, 'moderate.php'))
        self.assertEqual([], row['under'], 'it is what it was')
        fields = self.sends(self.show(keeper, 'moderate.php'), TAKES, f'page:{rowan}')
        # By its player.
        self.profile(rowan, motto='Ember are fine', links=[])
        [row] = items(self.show(keeper, 'moderate.php'))
        self.assertEqual(({'Motto': 'Ember are fine', 'Words': 'Words.'}, ['When it was reported the motto said: "Ember are thieves"', 'When it was reported the links were: "changed.example/a"']), (row['parts'], row['under']))
        before = self.world()
        body = self.page(self.press(keeper, TAKES, {**fields, 'part[motto]': '1', 'why': 'Kept.'}), 400, 'Moderation')
        asked = boxes(items(body)[0]['ask'])
        self.assertEqual(({'motto': True, 'words': False}, 'Kept.', ['Their page changed since you opened this. Look at it again.'], before), (asked['parts'], asked['why'], asked['wrong'], self.world()))
        # By another of the staff, from Players' Pages: the reports are closed with it, and the first one's press says so and sends nothing.
        other = self.staff('SideQuicker', COMMENTS)
        self.assertEqual(['Taken down. A letter tells Page SideChanged why.'], done(self.followed(other, self.take(other, self.taking(self.show(other, PAGES), rowan), 'motto'))))
        before = self.world()
        body = self.after(keeper, self.press(keeper, TAKES, {**fields, 'part[motto]': '1'}))
        self.assertEqual((["Nothing was taken down: their page isn't reported any more."], before, [1]), (done(body), self.world(), self.letters(rowan)))
        # Emptied by its player after another report: it waits, with what it was, and there is nothing to take down.
        self.reports_page(reader, rowan, 'Again.')
        self.put(rowan, bio='', biotime=None)
        [row] = items(self.show(keeper, 'moderate.php'))
        self.assertEqual((['There is nothing on it now.', 'When it was reported the words said: "Words."'], ['Keep It'], None), (row['under'], row['acts'], row['ask']))
        # A report from before this task has no copy, and says nothing of what it was.
        self.query('UPDATE account_page_reports SET was=NULL')
        self.assertEqual(['There is nothing on it now.'], items(self.show(keeper, 'moderate.php'))[0]['under'])

    def test_the_same_line_seen_to_by_two(self):
        """One keeps it and the other takes it down, in either order, and both take it down: one record, one letter, and the second is told."""
        one, two, author, teller = self.staff('SideOne', COMMENTS), self.staff('SideTwo', COMMENTS), self.someone('SideBetween'), self.someone('SideAgain')
        gone = ['Nothing was taken down: that line was gone already.']
        for first, second, says, letters in (('down', 'down', gone, 1), ('down', 'keep', ["It isn't reported any more. Nothing was changed."], 1), ('keep', 'down', ['Taken down. A letter tells Page SideBetween why.'], 1), ('keep', 'keep', ["It isn't reported any more. Nothing was changed."], 0)):
            with self.subTest(first=first, second=second):
                for table in ('commentary', 'commentary_reports', 'moderatedcomments'):
                    self.query(f'DELETE FROM {table}')
                self.query('DELETE FROM mail WHERE msgto=?', [author])
                line = self.says('inn', author, 'Between the two.')
                self.reports(line, (teller, ''))
                sent = {client: {press: self.sends(self.show(client, 'moderate.php'), TAKES if press == 'down' else KEEPS, f'line:{line}') for press in ('down', 'keep')} for client in (one, two)}
                self.after(one, self.press(one, TAKES if first == 'down' else KEEPS, sent[one][first]))
                self.assertEqual(says, done(self.after(two, self.press(two, TAKES if second == 'down' else KEEPS, sent[two][second]))))
                self.assertEqual((letters, letters), (self.letters(author)[0], len(self.query('SELECT modid FROM moderatedcomments'))))
        # A refused press on a line that is gone has nothing to ask about.
        self.assertEqual(gone, done(self.after(one, self.press(one, TAKES, {**sent[one]['down'], 'what': 'line:4294967000', 'why': ''}))))

    def test_forms_the_page_has_not_made(self):
        keeper, author = self.staff('SideForged', COMMENTS | AUDIT), self.someone('SideSafe')
        line = self.says('inn', author, 'Safe.')
        token = self.token(keeper)
        small = 'That form holds something this page does not take. Nothing was '
        for address, sent, says in ((TAKES, {'what': 'line:0'}, 'changed.'), (TAKES, {'what': f'words:{author}'}, 'changed.'), (TAKES, {'what': f'line:{line} '}, 'changed.'), (TAKES, {'what[]': f'line:{line}'}, 'changed.'), (TAKES, {}, 'changed.'),
                                    (TAKES, {'what': f'line:{line}', 'why[]': 'x'}, 'taken down.'), (TAKES, {'what': f'line:{line}', 'why': 'x', 'part[motto]': '1', 'part[nose]': '1'}, 'taken down.'), (KEEPS, {'what': 'line:99999999999'}, 'changed.'), (KEEPS, {'what': 'motto:1'}, 'changed.')):
            with self.subTest(address=address, sent=sent):
                before = self.world()
                self.assertEqual(small + says, self.assertSmall(self.press(keeper, address, {'csrf_token': token, **sent}), 400, 'Back to Moderation', 'moderate.php'))
                self.assertEqual(before, self.world())
        # One from before, without a reason, is asked for one.
        body = self.page(self.press(keeper, TAKES, {'csrf_token': token, 'what': f'line:{line}'}), 400, 'Moderation')
        [row] = items(body)
        self.assertEqual(('Safe.', True, ['Say why. The player reads this.']), (row['words'], row['open'], boxes(row['ask'])['wrong']))
        self.assertEqual(before, self.world())

    # A post's dots --------------------------------------------------------------------------------------------------

    def test_the_dots_open_a_page_that_asks_why(self):
        """At a place, on the feed and on a player's page: the line, who reported it, the box and the way back to where it was pressed; the answer leads back there with what it did; and who reported it is in no kept
        page. Not on a post of one's own."""
        keeper, maren, teller = self.staff('SideDots', COMMENTS | ACCOUNTS), self.someone('SideMaren'), self.someone('SideTells')
        for where, address, back, to in (('a place', 'gardens.php', 'gardens.php?refresh=1', 'gardens.php?comment=1'), ('the feed', 'feed.php', 'feed.php', 'feed.php'), ('their page', f'bio.php?char={maren}', f'bio.php?char={maren}', 'bio.php')):
            for reply in (False, True):
                with self.subTest(where=where, reply=reply):
                    for table in ('commentary', 'commentary_reports', 'moderatedcomments', 'bans'):
                        self.query(f'DELETE FROM {table}')
                    self.query('DELETE FROM mail WHERE msgto=?', [maren])
                    post = self.says('gardens', maren, 'The `4post`0.', 20)
                    line = self.answers(post, maren, 'The answer.') if reply else post
                    mine = self.says('gardens', keeper.acctid, 'My own.')
                    self.reports(line, (teller, 'It is rude.'))
                    body = self.show(keeper, address) if address == 'gardens.php' else self.page(keeper.request(address), 200)
                    self.assertIn('>Take It Down</button>', body)
                    self.assertNotIn(f"name='removecomment' value='{mine}'", body)
                    self.assertNotIn('>Delete</button>', body)
                    action, fields = self.dots(body, line)
                    self.assertEqual(to, bare(action))
                    before = self.world()
                    status, headers, asked = keeper.request(html.unescape(action), fields)
                    asked = self.page((status, headers, asked), 200, 'Take Down a Reply' if reply else 'Take Down a Post')
                    shown = re.sub(r' (?=[.,])', '', words(asked))
                    self.assertIn('Page SideMaren', shown)
                    self.assertIn('The answer.' if reply else 'The post.', shown)
                    self.assertEqual(reply, 'A reply to Page SideMaren: "The post."' in shown)
                    self.assertIn('Page SideTells "It is rude."', shown)
                    [ask] = re.findall(r"(?s)(<form class='rz-modask rz-modask-page'.*?</form>)", asked)
                    self.assertEqual({'parts': {}, 'why': REASON, 'ban': False, 'wrong': []}, boxes(ask))
                    self.assertEqual(back, bare(re.search(r'<a class="button" href="([^"]*)" data-rz-shut>Cancel</a>', ask)[1]).split('#')[0])
                    self.assertEqual(before, self.world(), 'nothing is taken down by one press')
                    kept = self.query('SELECT output FROM accounts_output WHERE acctid=?', [keeper.acctid])
                    self.assertFalse(any('SideTells' in str(row['output']) or 'It is rude.' in str(row['output']) for row in kept), 'who reported it is in no kept page')
                    forms = Forms()
                    forms.feed(asked)
                    action, sent = next((action, dict(found)) for action, found in forms.forms if 'removecomment' in dict(found))
                    sent.pop('ban', None)
                    body = self.page(keeper.request(action, {**sent, 'why': ' ', 'ban': '1'}), 400, 'Take Down a Reply' if reply else 'Take Down a Post')
                    [ask] = re.findall(r"(?s)(<form class='rz-modask rz-modask-page'.*?</form>)", body)
                    self.assertEqual(({'parts': {}, 'why': ' ', 'ban': True, 'wrong': ['Say why. The player reads this.']}, before), (boxes(ask), self.world()))
                    status, headers, _ = keeper.request(action, {**sent, 'why': 'Not here.', **({'ban': '1'} if reply else {})})
                    self.assertEqual((303, back), (status, bare(headers['Location'].split('#')[0])))
                    body = self.page(keeper.request(headers['Location'].split('#')[0]), 200)
                    told = 'Taken down. A letter tells Page SideMaren why.' + (' Page SideMaren is banned for 3 days.' if reply else '')
                    self.assertIn(told, words(re.search(r"(?s)<div class='rz-boardline' role='status'>(.*?)</div>", body)[1]))
                    self.assertEqual(([1], [str(line)], ['Not here.']), (self.letters(maren), [str(row['commentid']) for row in self.query('SELECT commentid FROM moderatedcomments')], [row['reason'] for row in self.query('SELECT reason FROM moderatedcomments')]))
                    status, _, body = keeper.request(action, {**sent, 'why': 'Again.'})
                    self.assertEqual((404, True, [1]), (status, "That isn't here any more. Nothing was changed." in words(body), self.letters(maren)))

    def test_a_form_from_before_gets_the_page_that_asks(self):
        """removecomment and the token alone, as a page from before this task sends it: nothing is taken down; an address with it is refused; and a player's own press is no moderator's."""
        keeper, maren = self.staff('SideOldForm', COMMENTS), self.someone('SideOldPost')
        line = self.says('gardens', maren, 'Still here.')
        token = self.token(keeper)
        before = self.world()
        asked = self.page(self.press(keeper, 'gardens.php?comment=1', {'csrf_token': token, 'removecomment': str(line)}), 200, 'Take Down a Post')
        self.assertIn('Still here.', words(asked))
        self.assertEqual(before, self.world())
        self.assertEqual(405, self.press(keeper, f'gardens.php?removecomment={line}', None)[0])
        for sent, status in (({'removecomment': 'x'}, 403), ({'removecomment': '0'}, 403), ({'removecomment': '4294967000'}, 404), ({'removecomment': str(line), 'why[]': 'x'}, 403)):
            self.assertEqual(status, self.press(keeper, 'gardens.php?comment=1', {'csrf_token': token, **sent})[0], sent)
        self.assertEqual(before, self.world())

    # Put It Back ----------------------------------------------------------------------------------------------------

    def test_a_line_and_a_reply_put_back(self):
        """A line, a reply, a reply whose post is down, one whose post is gone for good, one whose author is gone, one its author took down; each says what came of it, a letter goes where it is somebody's, and a second press finds nothing."""
        keeper, oswin = self.staff('SideBack', COMMENTS | AUDIT), self.someone('SideBacked')
        gone = self.someone('SideGone')
        post = self.says('inn', oswin, 'The post.', 50)
        reply = self.answers(post, oswin, 'The reply.')
        alone = self.says('gardens', oswin, ':waves.', 30)
        lost = self.says('gardens', gone, 'Of one who went.')
        self.delete(keeper, '', 0, post, reply, alone, lost, why='Too `4loud`0.')
        self.query('DELETE FROM mail WHERE msgto=?', [oswin])
        entry = lambda line: int(self.query('SELECT modid FROM moderatedcomments WHERE commentid=?', [line])[0]['modid'])  # noqa: E731
        entries_ = {line: entry(line) for line in (post, reply, alone, lost)}
        found = {row['words']: row for row in items(self.show(keeper, THE_RECORD))}
        self.assertEqual({'The post.', 'The reply.', 'waves.', 'Of one who went.'}, set(found))
        self.assertEqual(['Taken down by Knight SideBack just now. "Too `4loud`0."'], found['waves.']['under'])
        self.query('DELETE FROM accounts WHERE acctid=?', [gone])
        tells = ' A letter tells Page SideBacked.'
        for line, says, letter in ((reply, 'Back in its place. It answers a post that is down, so it shows once that is back.' + tells, 'Staff put this back:`n`nThe Boar\'s Head Inn: "The reply."`n`nIt answers a post that isn\'t there, so it shows once that is back.'),
                                   (post, 'Back in its place.' + tells, 'Staff put this back:`n`nThe Boar\'s Head Inn: "The post."'), (alone, 'Back in its place.' + tells, 'Staff put this back:`n`nGardens: "waves."'), (lost, 'Back in its place.', None)):
            with self.subTest(line=line):
                sent = len(self.query('SELECT messageid FROM mail'))
                self.assertEqual([says], done(self.back(keeper, entries_[line])))
                self.assertEqual(sent + (letter is not None), len(self.query('SELECT messageid FROM mail')))
                if letter is not None:
                    self.assertEqual(('Staff put back something you said', letter), self.letter(oswin))
                before = self.world()
                address = THE_RECORD + '&subop=undelete'
                answer = self.press(keeper, address, {'csrf_token': self.token(keeper), 'what': f'line:{entries_[line]}'})
                self.assertEqual((["Nothing was put back. It isn't in the record any more."], before), (done(self.after(keeper, answer, THE_RECORD)), self.world()))
        self.assertEqual([post, reply, alone, lost], [int(row['commentid']) for row in self.query('SELECT commentid FROM commentary ORDER BY commentid')])
        # Its post gone for good: it can't come back. Taken down by its author while it was reported: it has no button, and its author is no moderator of "Show".
        self.delete(keeper, '', 0, reply)
        self.query('DELETE FROM commentary WHERE commentid=?', [post])
        self.assertEqual(["Nothing was put back. It is a reply to a post that's gone, so it can't be put back."], done(self.back(keeper, entry(reply))))
        own = self.record(oswin, oswin, 'My own, reported.', minutes=130)
        self.query('UPDATE moderatedcomments SET byauthor=1 WHERE modid=?', [own])
        body = self.show(keeper, THE_RECORD)
        [row] = [row for row in items(body) if row['words'] == 'My own, reported.']
        self.assertEqual((["Its author took it down 2h ago, while it was reported. It can't be put back."], []), (row['under'], row['acts']))
        self.assertEqual(['Knight SideBack'], [name for group, _, name in moderation.choice(body, 'show')[0] if group == 'By Moderator'])
        self.assertEqual(["Nothing was put back. It was taken down by its author, so it can't be put back."], done(self.after(keeper, self.press(keeper, THE_RECORD + '&subop=undelete', {'csrf_token': self.token(keeper), 'what': f'line:{own}'}), THE_RECORD)))

    def test_what_a_row_of_the_record_says(self):
        """Lines and parts of pages in one list, the newest first: whose, where, what, by whom, when and why, and the ban; one from before this task has no reason and says none."""
        keeper, rowan = self.staff('SideRecord', COMMENTS | AUDIT | ACCOUNTS), self.someone('SideSaid')
        self.record(keeper.acctid, rowan, 'From before.', minutes=60 * 24 * 2)
        banned = self.record(99999999, rowan, 'Banned for it.', minutes=180)
        self.query("UPDATE moderatedcomments SET reason='It is <b>rude</b>.',banned=1 WHERE modid=?", [banned])
        for parts, minutes in (({'motto': 'Dwarves `4only`0.'}, 240), ({'words': 'Some <i>words</i>.', 'links': ['https://said.example/x']}, 65)):
            self.query("INSERT INTO moderatedpages (acctid,moderator,moddate,reason,parts) VALUES (?,?,?,'Not here.',?)", [rowan, keeper.acctid, self.at(minutes), json.dumps(parts)])
        self.query("INSERT INTO moderatedpages (acctid,moderator,moddate,reason,parts) VALUES (?,?,?,'','broken')", [rowan, keeper.acctid, self.at(600)])
        body = self.show(keeper, THE_RECORD)
        self.assertEqual([('Page SideSaid the words and the links on their page', None, {'Words': 'Some <i>words</i>.', 'Links': 'said.example/x'}, ['Taken down by Knight SideRecord, 1h ago. "Not here."'], ['Put It Back']),
                          ("Page Recorded The Boar's Head Inn", 'Banned for it.', {}, ['Taken down by a deleted character, 3h ago, and banned for 3 days. "It is <b>rude</b>."'], ['Put It Back']),
                          ('Page SideSaid the motto on their page', None, {'Motto': 'Dwarves only.'}, ['Taken down by Knight SideRecord, 4h ago. "Not here."'], ['Put It Back']),
                          ('Something', "This can't be read, so it can't be put back.", {}, ['Taken down by Knight SideRecord, 10h ago.'], []),
                          ("Page Recorded The Boar's Head Inn", 'From before.', {}, ['Taken down by Knight SideRecord, 2d ago.'], ['Put It Back'])], [(row['head'], row['words'], row['parts'], row['under'], row['acts']) for row in items(body)])
        self.assertNotIn('<b>rude', body)
        self.assertNotIn('<i>words', body)

    def test_the_record_lists_every_place_to_its_flag(self):
        """As it did before this task: a clan hall's lines, a petition's notes and Staff Chat's among them, and each can be put back there, by who has the record's flag and no other."""
        reader, author = self.staff('SideReadsAll', AUDIT), self.someone('SideEverywhere')
        hall = self.clan()
        places = {'inn': "The Boar's Head Inn", 'superuser': 'Staff Chat', f'clan-{hall}': 'Clan hall: Order of the Mode', 'pet-7': 'The notes on petition 7'}
        made = {place: self.record(author, author, f'Said at {place}.', section=place, number=800000 + n) for n, place in enumerate(places)}
        found = items(self.show(reader, THE_RECORD))
        self.assertEqual({f'Said at {place}.': f'Page Recorded {name}' for place, name in places.items()}, {row['words']: row['head'] for row in found})
        for place, entry in made.items():
            self.assertEqual(['Back in its place. A letter tells Page SideEverywhere.'], done(self.back(reader, entry)), place)
        self.assertEqual(sorted(places), sorted(row['section'] for row in self.query('SELECT section FROM commentary')))

    def test_parts_of_a_page_put_back(self):
        """Each comes back with its text and can be written again; one they wrote anew since stays, and the answer says so; and a letter tells them what is back."""
        keeper, rowan = self.staff('SidePuts', COMMENTS | AUDIT), self.someone('SideAnew')
        whole = {'motto': 'Old `4motto`0.', 'words': 'Old words.', 'links': ['https://old.example/a', 'https://old.example/b']}
        address = THE_RECORD + '&subop=undelete'
        for parts, anew, says, then, letter in (
                (('motto',), {}, 'Back on their page. A letter tells Page SideAnew.', ('Old `4motto`0.', 0, '', []), 'Your motto: "Old motto."`n`nYou can write a new motto again.'),
                (('words',), {}, 'Back on their page. A letter tells Page SideAnew.', ('', 0, 'Old words.', []), 'Your words: "Old words."`n`nYou can write new words again.'),
                (('links',), {}, 'Back on their page. A letter tells Page SideAnew.', ('', 0, '', whole['links']), 'Your links: "old.example/a, old.example/b"'),
                (('motto', 'words', 'links'), {}, 'Back on their page. A letter tells Page SideAnew.', ('Old `4motto`0.', 0, 'Old words.', whole['links']), 'You can write a new motto and new words again.'),
                (('motto',), {'motto': 'New.'}, 'Nothing was put back. They have a new motto since, which stays.', ('New.', 0, '', []), None),
                (('words',), {'says': 'New.'}, 'Nothing was put back. They have new words since, which stay.', ('', 0, 'New.', []), None),
                (('links',), {'links': ['https://new.example']}, 'Nothing was put back. They have new links since, which stay.', ('', 0, '', ['https://new.example']), None),
                (('motto', 'links'), {'links': ['https://new.example']}, 'Back on their page. A letter tells Page SideAnew. They have new links since, which stay.', ('Old `4motto`0.', 0, '', ['https://new.example']), 'Your motto: "Old motto."`n`nYou can write a new motto again.')):
            with self.subTest(parts=parts, anew=anew):
                for table in ('account_pages', 'moderatedpages'):
                    self.query(f'DELETE FROM {table}')
                self.put(rowan, bio='', biotime=None)
                self.profile(rowan, **{'says' if part == 'words' else part: whole[part] for part in parts})
                self.followed(keeper, self.take(keeper, self.taking(self.show(keeper, PAGES), rowan), *parts))
                if anew:
                    # Written since: staff let them first, for a motto and words.
                    if 'links' not in anew:
                        self.after(keeper, self.press(keeper, 'moderate.php?op=write', self.letting(self.show(keeper, PAGES), f'{parts[0]}:{rowan}')), PAGES)
                    self.profile(rowan, **anew)
                self.query('DELETE FROM mail WHERE msgto=?', [rowan])
                entry = int(self.query('SELECT MAX(modid) AS n FROM moderatedpages')[0]['n'])
                self.assertEqual([says], done(self.back(keeper, entry, kind='page')))
                self.assertEqual((then, [int(letter is not None)]), (self.stands(rowan), self.letters(rowan)))
                if letter:
                    subject, said = self.letter(rowan)
                    self.assertEqual('Staff put back part of your page', subject)
                    self.assertTrue(said.startswith('Staff put this back on your page:`n`n'), said)
                    self.assertTrue(said.endswith(letter), said)
                left = self.query('SELECT parts FROM moderatedpages')
                self.assertEqual([sorted(anew and [{'says': 'words'}.get(name, name) for name in anew])] if anew else [], [sorted(json.loads(row['parts'])) for row in left], 'what stays is still in the record')
                before = self.world()
                again = done(self.after(keeper, self.press(keeper, address, {'csrf_token': self.token(keeper), 'what': f'page:{entry}'}), THE_RECORD))
                self.assertTrue(again[0].startswith('Nothing was put back.'), again)
                self.assertEqual(before, self.world(), 'a second press does nothing')

    # What nobody may learn ------------------------------------------------------------------------------------------

    def test_nobody_learns_who_reported_and_staff_not_whom_a_player_follows(self):
        """In no letter, no kept page and no answer a player gets; and whom a player follows or blocks is on none of the staff's pages, in no copy and in no record."""
        author, teller, staff = self.player('SideLearns', level=10), self.player('SideWhoTold'), self.staff('SideKnows', COMMENTS | ACCOUNTS | AUDIT)
        # A number that nothing else in a copy has: a copy holds the line's own number and its author's, and on a new database the line had the secret player's too (338, in CI). The cleanup runs
        # once this test's accounts are gone, and the next test's numbers go on from the staff member's.
        self.addCleanup(self.query, f'ALTER TABLE accounts AUTO_INCREMENT={staff.acctid + 1}')
        self.query('ALTER TABLE accounts AUTO_INCREMENT=700001')
        secret = self.someone('SideSecret')
        self.assertGreater(secret, 700000)
        for table, one, other, date in (('account_follows', 'follower', 'followed', 'followdate'), ('account_blocks', 'blocker', 'blocked', 'blockdate')):
            self.query(f'INSERT INTO {table} ({one},{other},{date}) VALUES (?,?,NOW())', [author.acctid, secret])
        line = self.says('gardens', author.acctid, 'Reported.')
        self.reports(line, (teller.acctid, 'TheReasonGiven'))
        self.profile(author.acctid, motto='A motto.', says='Words.')
        self.reports_page(teller, author.acctid, 'TheReasonGiven')
        for address in ('moderate.php', SAID, PAGES, THE_RECORD, 'superuser.php'):
            self.assertNotIn('SideSecret', self.show(staff, address), address)
        self.assertNotIn(str(secret), ' '.join(str(row['was']) for row in self.query('SELECT was FROM account_page_reports')))
        self.takes_down(staff, f'line:{line}', why='Rude.')
        self.takes_down(staff, f'page:{author.acctid}', **{'part[motto]': '1', 'part[words]': '1'}, why='Rude.')
        self.assertNotIn(str(secret), ' '.join(str(row) for table in ('moderatedcomments', 'moderatedpages') for row in self.query(f'SELECT comment AS held FROM {table}' if table == 'moderatedcomments' else f'SELECT parts AS held FROM {table}')))
        seen = [self.page(author.request(f'bio.php?char={author.acctid}'), 200), self.page(author.request('feed.php'), 200), self.page(author.request('mail.php'), 200), self.show(author, 'gardens.php'), self.show(author, 'village.php')]
        for row in self.query('SELECT messageid FROM mail WHERE msgto=?', [author.acctid]):
            seen.append(self.page(author.request(f"mail.php?op=read&id={row['messageid']}"), 200))
        seen += [str(row['output']) for row in self.query('SELECT output FROM accounts_output WHERE acctid=?', [author.acctid])]
        self.assertGreaterEqual(len(seen), 8)
        for body in seen:
            for hidden in ('SideWhoTold', 'TheReasonGiven', 'SideKnows'):
                self.assertNotIn(hidden, body)

    def test_a_block_leaves_the_others_follow_where_it_is(self):
        """The blocker's own follow goes. The other's stands, and on no page of theirs is anything changed by it: the button, their list of whom they follow, and what it says; only what the blocker said is gone."""
        me, you = self.player('SideBlocks', level=10), self.player('SideBlocked', level=10)
        for one, other in ((me, you), (you, me)):
            self.query('INSERT INTO account_follows (follower,followed,followdate) VALUES (?,?,NOW())', [one.acctid, other.acctid])
        self.says('gardens', me.acctid, 'Said by the blocker.')

        def theirs():
            """The blocked one's page of the blocker and their list of whom they follow, less tokens and times."""
            pages_ = [self.page(you.request(address), 200) for address in (f'bio.php?char={me.acctid}', 'feed.php?op=following')]
            return [pages.acts(pages_[0]), re.findall(r'(?s)<span class="rz-who-name"><b>(.*?)</b>', pages_[1])], pages_
        before, _ = theirs()
        self.assertEqual([(f'unfollow:{me.acctid}', 'Unfollow')], before[0][0])
        self.assertEqual(1, len(before[1]))
        body = self.page(me.request(f'bio.php?char={you.acctid}'), 200)
        action, inside = re.search(r"(?s)<form id='rz-press-__page__' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", body).groups()
        status, headers, _ = me.request(html.unescape(action), {**dict(HIDDEN.findall(inside)), 'press': f'block:{you.acctid}'})
        self.assertEqual(303, status)
        pairs = lambda table, one, other: [(int(row[one]), int(row[other])) for row in self.query(f'SELECT {one},{other} FROM {table}')]  # noqa: E731
        self.assertEqual(([(me.acctid, you.acctid)], [(you.acctid, me.acctid)]), (pairs('account_blocks', 'blocker', 'blocked'), pairs('account_follows', 'follower', 'followed')))
        now, pages_ = theirs()
        self.assertEqual(before, now, 'nothing tells them')
        for body in pages_:
            self.assertNotIn('Said by the blocker.', body)
            self.assertNotRegex(words(body), r'(?i)blocked you|block by')
        self.assertEqual([0], self.letters(you.acctid))
        # Unblocked, what they say is there again for who followed all along.
        body = self.page(me.request(f'bio.php?char={you.acctid}'), 200)
        action, inside = re.search(r"(?s)<form id='rz-press-__page__' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", body).groups()
        self.assertEqual(303, me.request(html.unescape(action), {**dict(HIDDEN.findall(inside)), 'press': f'unblock:{you.acctid}'})[0])
        self.assertIn('Said by the blocker.', self.page(you.request('feed.php?op=following'), 200))


if __name__ == '__main__':
    unittest.main()
