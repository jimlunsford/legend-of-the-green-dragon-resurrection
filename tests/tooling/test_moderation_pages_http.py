"""Moderation, its record, the bios, the mottos and links, and the Crier's Board's two pages for staff over HTTP (maintenance task 76;
docs/history/maintenance/MAINT76-20261228.md).

- The places: what each flag is offered under "Where", and that a place it is not offered is refused, whether the choice asks for it or an
  address does.
- What a press does and says: deleting, with a ban and without, putting back, blocking and unblocking, taking down and keeping, each back
  on the page it was made on by a 303, whatever is gone, changed or refused meanwhile.
- The ways back from a player's page, a paper since maintenance task 98: to the place and the page of it that was left, or to the account with its petition.
- The hooks of the list; the lists of Moderation and of The Crier's Board byte for byte as they were at 1eab5f5 (tests/fixtures/rows-1eab5f5.json), and the talk
  of every other page as maintenance task 96 drew it (tests/fixtures/talk-maintenance-96.json).
- The pages in an older template and in the safe frame.
- Deleting a line asks for the place it was said in, from Moderation and by a post's "Delete" on any page; the record opens for its own flag alone; and a
  ban by a staff member with a long name (maintenance task 89).

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A module of this file's adds a place, writes down the
hooks of a list, closes a talk or adds to a line, when a setting says so.
"""
import hashlib
import html
import json
import re
import time
import unittest
import urllib.parse
from pathlib import Path

import test_dragon_pages_http as dragon
import test_fight_page_http as fights
from test_account_mail_http import text
from test_account_recovery_http import PASSWORD
from test_anonymous_sessions_http import Browser, Forms

ROOT = Path(__file__).resolve().parents[2]
RECORD = ROOT / 'tests' / 'fixtures' / 'talk-maintenance-96.json'
ROWS = ROOT / 'tests' / 'fixtures' / 'rows-1eab5f5.json'
MODULE = 'resurrectionmoderationfixture'
HOOKS = ('moderate', 'blockcommentarea', 'collapse{', 'viewcommentary', '}collapse', 'insertcomment')
CODE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Moderation Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	$does = explode(' ', (string)getsetting('fixture_mode_does', ''));
	if ($hook==='moderate' && in_array('places', $does, true)) { $args['rzfixture'] = '`4The <b>Fixture</b>`0 & Co'; $args['no place!'] = 'Cannot be one'; }
	if (in_array('writes', $does, true)) file_put_contents((string)getsetting('fixture_mode_file', ''), json_encode([$hook, $hook==='moderate' ? array_keys($args) : $args], JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND);
	if ($hook==='blockcommentarea' && in_array('closes', $does, true) && $args['section'] === (string)getsetting('fixture_mode_closed', '')) $args['block'] = 'yes';
	if ($hook==='viewcommentary' && in_array('adds', $does, true)) $args['commentline'] .= '<em class="fixture">and the fixture</em>';
	if (in_array('adds', $does, true) && $hook==='collapse{') rawoutput('<div class="fixture-' . $args['name'] . '">');
	if (in_array('adds', $does, true) && $hook==='}collapse') rawoutput('</div><!--fixture-->');
	if ($hook==='insertcomment' && in_array('adds', $does, true)) output("`4The fixture on %s.`n", $args['section']);
	return $args;
}
"""
MEGA, PETITIONS, COMMENTS, ACCOUNTS, CONFIG, CLANS, AUDIT, GAMEMASTER = 1, 8, 16, 64, 128, 16384, 131072, 67108864
SIZE = 25
REASON = "Banned for 3 days for comments that broke the game's rules."
BLOCKED = '`iBlocked for inappropriate usage`i'
FAR = '9999-12-31 23:59:59'
GAME = [('village', 'Degolburg Square'), ('superuser', 'Staff Chat'), ('shade', 'Land of the Shades'), ('grassyfield', 'Grassy Field'), ('inn', "The Boar's Head Inn"), ('motd', 'MotD'),
        ('veterans', 'Veterans Club'), ('hunterlodge', "Hunter's Lodge"), ('gardens', 'Gardens'), ('waiting', 'Clan Hall Waiting Area'),
        # The eight without a talk of their own, where a post from the feed stands (maintenance task 97).
        ('at-forest', 'The Forest'), ('at-healer', "Healer's Hut"), ('at-bank', 'Ye Olde Bank'), ('at-weapons', "MightyE's Weaponry"), ('at-armor', 'Pegasus Armor'), ('at-stables', "Merick's Stables"), ('at-training', "Bluspring's Warrior Training"),
        ('at-mercenaries', 'Mercenary Camp')]
BOARD = 'runmodule.php?module=criersboard&op=staff'
BOARD_RECORD = BOARD + 'audit'
MOTTOS = 'bios.php?op=mottos'
LINE = 'New since you were here'
NOT_YOURS = "That isn't one of the places you moderate. Nothing was changed."
EXPIRED = 'That action has expired. Nothing was changed.'


def words(markup):
    return re.sub(r'\s+', ' ', text(markup)).strip()


def bare(address):
    """An address without the menu's counter."""
    return re.sub(r'(?<=[?&])c=[0-9-]+&?|[?&]c=[0-9-]+\Z', '', html.unescape(address))


def content(body):
    start = body.index('<div class="rz-card rz-content"')
    return body[start:body.index('</main>', start)]


def done(body):
    return [words(note) for note in re.findall(r'<p class="rz-donenote" role="status">(.*?)</p>', content(body), re.S)]


def notes(body):
    return [words(note) for note in re.findall(r"<p class='rz-snote'>(.*?)</p>", content(body), re.S)]


def wayout(body):
    found = re.search(r'<a class="rz-wayout" href="([^"]+)"[^>]*>.*?<span class="rz-wayout-label">(.*?)</span>', body, re.S)
    return (words(found[2]), bare(found[1])) if found else None


def one(pattern, markup, default=None):
    found = re.search(pattern, markup, re.S)
    return words(found[1]) if found else default


def marked(body):
    """The moderator's rows, in the page's order: a dict for each line, and LINE where the new ones begin. A line that cannot be read has no box."""
    found = []
    for kind, part in re.findall(r"<li class='(rz-comment[^']*)'>(.*?)</li>", content(body), re.S):
        if kind == 'rz-comment-since':
            found.append(LINE)
            continue
        box = re.search(r"<input type='checkbox' name='(comment|mod)\[(\d+)\]' id='([^']+)' value='1' aria-label='([^']*)'( checked)?>", part)
        link = re.search(r"<a href='([^']*)' class='rz-plain-link rz-comment-name'>", part)
        ban = re.search(r"<a class='rz-comment-ban' href='([^']*)'", part)
        found.append({'id': int(box[2]) if box else None, 'label': html.unescape(box[4]) if box else None, 'ticked': bool(box and box[5]), 'for': box is not None and part.strip().startswith(f"<label for='{box[3]}'>"),
                      'name': one(r"<a [^>]*rz-comment-name'>(.*?)</a>", part) or one(r"<span class='rz-comment-name'>(.*?)</span>(?: |</div>)", part, ''), 'words': one(r"<div class='rz-comment-text[^']*'>(.*?)</div>", part), 'place': one(r"<span class='rz-comment-section'>(.*?)</span>", part),
                      'time': one(r"<time class='rz-comment-time'[^>]*>(.*?)</time>", part), 'bio': html.unescape(link[1]) if link else None, 'ban': html.unescape(ban[1]) if ban else None, 'kind': kind, 'part': part})
    return found


def lines(body):
    return [line for line in marked(body) if line != LINE]


def said(body):
    return [line['words'] for line in lines(body)]


def rows(body):
    """The staff's rows: {name, lines, acts}: every button and link of a row by its words, with its address."""
    found = []
    for part in re.findall(r"<li class='rz-srow'>(.*?)</li>", content(body), re.S):
        found.append({'name': one(r"<div class='rz-srow-text'><b>(.*?)</b>", part), 'lines': [words(line) for line in re.findall(r'<small>(.*?)</small>', part, re.S)], 'state': one(r"<span class='rz-state[^']*'>(.*?)</span>", part),
                      'number': one(r"<b class='rz-count[^']*'[^>]*>(.*?)</b>", part), 'picture': '<img ' in part or 'rz-who-none' in part, 'part': part,
                      'acts': [words(label) for label in re.findall(r'<(?:button|summary|a class="button")[^>]*>(.*?)</(?:button|summary|a)>', part, re.S)]})
    return found


def choice(body, name):
    """A find's choice: ([(group, value, words)], what is chosen)."""
    inside = re.search(rf'<select name="{name}" id="rz-find-{name}">(.*?)</select>', body, re.S)[1]
    group, found, chosen = None, [], []
    for opens, value, picked, label in re.findall(r'<optgroup label="([^"]*)">|<option value="([^"]*)"( selected)?>([^<]*)</option>', inside):
        if opens:
            group = html.unescape(opens)
            continue
        found.append((group, html.unescape(value), html.unescape(label)))
        chosen += [html.unescape(value)] if picked else []
    return found, chosen


def pages(body):
    """The list's Older and Newer, by their addresses."""
    nav = re.search(r"<nav class='rz-pager' aria-label=\"Comment pages\">(.*?)</nav>", body, re.S)
    return {} if nav is None else {label: html.unescape(href) for href, label in re.findall(r"<a class='button' href=\"([^\"]+)\">([^<]+)</a>", nav[1])}


class ModerationPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'page', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    safe_frame = dragon.DragonPagesHttpTests.__dict__['safe_frame']
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.kept_rows = {table: cls.query(f'SELECT * FROM {table}') for table in ('commentary', 'moderatedcomments', 'bans', 'clans', 'petitions')}
        cls.kept_bios = cls.query("SELECT acctid,bio,biotime FROM accounts WHERE bio>''")
        cls.offset = int(cls.php_eval("echo date('Z');"))
        cls.file = ROOT / 'modules' / (MODULE + '.php')
        with cls.file.open('x') as out:
            out.write(CODE.replace('NAME', MODULE))
        cls.query("INSERT INTO modules (modulename,formalname,category,active,version) VALUES (?,'Moderation Fixture','Tests',1,'1')", [MODULE])
        for hook in HOOKS:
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
            for row in cls.kept_bios:
                cls.query('UPDATE accounts SET bio=?,biotime=? WHERE acctid=?', [row['bio'], row['biotime'], row['acctid']])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', [MODULE, 'gallery'])
        self.query('UPDATE modules SET active=0 WHERE modulename IN (?,?,?)', ['criersboard', 'darkhorse', 'cities'])
        self.hooks = Path(self.config).parent / 'hooks.txt'
        for name, value in (('fixture_mode_does', ''), ('fixture_mode_file', str(self.hooks)), ('fixture_mode_closed', ''), ('officermoderate', 0), ('comment_post_limit', 100), ('postinglimit', 1),
                            ('villagename', 'Degolburg'), ('innname', "The Boar's Head Inn")):
            self.setting(name, value)
        self.clear()

    def tearDown(self):
        self.clear()
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    def clear(self):
        for table in ('commentary', 'moderatedcomments', 'bans', 'clans', 'petitions', 'criersboard', 'criersboard_audit', 'criersboard_blocks', 'criersboard_follows', 'criersboard_pins', 'criersboard_reports', 'account_pages'):
            self.query(f'DELETE FROM {table}')
        self.query("UPDATE accounts SET bio='',biotime=NULL WHERE bio>''")

    # Fixtures and paths ---------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_mode_does', ' '.join(what))

    def at(self, minutes):
        """The server's own time so many minutes ago, as the game stores it."""
        return time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time() + self.offset - 60 * minutes))

    def staff(self, login='ModeKeeper', flags=COMMENTS | ACCOUNTS, **fields):
        client = self.player(login, superuser=flags, name='Knight ' + login, title='Knight', uniqueid='modebrowser' + login, **fields)
        client.login = login
        return client

    def someone(self, login, **fields):
        """A player who is not signed in here."""
        acctid = self.account(login)
        self.put(acctid, **{'name': 'Page ' + login, 'race': 'Elf', 'uniqueid': 'modebrowser' + login, 'loggedin': 1, **fields})
        return acctid

    def says(self, section, author, comment, minutes=5):
        """One more line of a place's talk, and its number."""
        self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)', [section, author, comment, self.at(minutes)])
        return int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])

    def clan(self, name='Order of the Mode', short='MODE'):
        self.query("INSERT INTO clans (clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (?,?,'','We keep the fire.',0,0,'')", [name, short])
        return int(self.query('SELECT MAX(clanid) AS n FROM clans')[0]['n'])

    def show(self, client, address, title=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, title)

    def form(self, body, address):
        forms = Forms()
        forms.feed(body)
        found = [fields for action, fields in forms.forms if bare(action) == address]
        self.assertTrue(found, f'no form for {address}: ' + ', '.join(action for action, _ in forms.forms))
        return dict(found[0])

    def go(self, client, address, fields, to, title=None):
        """A press whose answer is a 303 to `to`, followed: the page there."""
        status, headers, body = client.request(address, fields)
        self.assertEqual((303, to), (status, headers.get('Location')), words(body)[:900])
        return self.page(client.request(to), 200, title)

    def choose(self, client, area, to=None):
        """The place chosen under "Where" on a page that has just been shown."""
        return self.go(client, 'moderate.php', {'area': area}, to or ('moderate.php' if area == '' else 'moderate.php?area=' + area), 'Moderation')

    def assertSmall(self, answer, status, label, address):
        """The small page, in the staff's frame, with its way on: its words."""
        body = self.page(answer, status, 'Not Now')
        self.assertIn('<div class="rz-small">', body)
        way = re.search(r'<div class="rz-next"><a href="([^"]+)"[^>]*>(.*?)</a></div>', body, re.S)
        self.assertEqual((label, address), (words(way[2]), bare(way[1])))
        return words(re.search(r'<div class="rz-small">(.*?)</div>', body, re.S)[1])

    def stored(self, *tables):
        """Every row of these tables: what a press could write."""
        return {table: self.query(f'SELECT * FROM {table}' + (f' WHERE acctid IN ({",".join(map(str, self.made))})' if table == 'accounts' else '') + ' ORDER BY 1,2') for table in tables}

    def world(self, *without):
        """All a moderator's press could write, but for the time an account was last seen and what a page keeps of its own."""
        found = self.stored('commentary', 'moderatedcomments', 'bans', 'debuglog', 'mail', 'accounts', 'module_userprefs', 'criersboard', 'criersboard_audit', 'criersboard_reports', 'clans')
        for row in found['accounts']:
            for column in ('laston', 'lasthit', 'gentime', 'gentimecount', 'gensize', 'allowednavs', 'restorepage', *without):
                row.pop(column, None)
        return found

    def deleted(self):
        """The record's lines: [(who deleted it, what the row reads)]."""
        return [(int(row['moderator']), self.read(row['comment'])) for row in self.query('SELECT moderator,comment FROM moderatedcomments ORDER BY modid')]

    def ticks(self, body, address, *ids, **more):
        return {**self.form(body, address), **{f'comment[{n}]': '1' for n in ids}, **more}

    def delete(self, client, area, page, *ids, to=None, **more):
        """Lines deleted from a page of a place, from the page that shows it, back on it: the page after."""
        shown = 'moderate.php' + (f'?area={area}&comscroll={page}' if page else f'?area={area}' if area else '')
        address = f'moderate.php?op=commentdelete&area={area}&comscroll={page}'
        return self.go(client, address, self.ticks(self.show(client, shown, 'Moderation'), address, *ids, **more), to or shown, 'Moderation')

    # The places -----------------------------------------------------------------------------------------------------

    def test_the_places_each_flag_is_offered(self):
        """The game's places, the modules' and the clan halls, each group under its name, as the links offered them: the halls to who holds
        their flag, or to an officer of the hall while the setting is on; a module's while it is on."""
        one, two = self.clan(), self.clan("`4<b>W</b>'s & Co", 'WCO')
        halls = [('Clan Halls', f'clan-{one}', '<MODE> Order of the Mode'), ('Clan Halls', f'clan-{two}', "<WCO> <b>W</b>'s & Co")]
        game = [(None, '', 'Every Place'), *(('The Game', area, name) for area, name in GAME)]
        cases = [('comments', COMMENTS, {}, 0, []), ('accounts too', COMMENTS | ACCOUNTS, {}, 1, []), ('the halls', COMMENTS | CLANS, {}, 0, halls), ('every other flag', COMMENTS | (0xffffff & ~CLANS), {}, 0, []),
                 ('an officer', COMMENTS, {'clanid': one, 'clanrank': 20}, 1, halls[:1]), ('a founder', COMMENTS, {'clanid': two, 'clanrank': 31}, 1, halls[1:]), ('an officer, the setting off', COMMENTS, {'clanid': one, 'clanrank': 20}, 0, []),
                 ('a member', COMMENTS, {'clanid': one, 'clanrank': 10}, 1, []), ('an applicant', COMMENTS, {'clanid': one, 'clanrank': 0}, 1, []), ('an officer of a hall that is gone', COMMENTS, {'clanid': two + 5, 'clanrank': 20}, 1, []),
                 ('an officer with the flag', COMMENTS | CLANS, {'clanid': one, 'clanrank': 20}, 1, halls)]
        for n, (case, flags, fields, officers, wanted) in enumerate(cases):
            with self.subTest(case=case):
                keeper = self.staff(f'ModePlaces{n}', flags, **fields)
                self.setting('officermoderate', officers)
                body = self.show(keeper, 'moderate.php', 'Moderation')
                self.assertEqual((game + wanted, ['']), choice(body, 'area'))
                # Each of them opens, chosen, and stays chosen.
                for _, area, _ in game + wanted:
                    body = self.choose(keeper, area)
                    self.assertEqual([area], choice(body, 'area')[1])
                    self.show(keeper, 'moderate.php')
        # A module's place, while it is on; a name with markup is text, and one that could be no place is not offered.
        keeper = self.staff('ModePlacesModule', COMMENTS)
        self.does('places')
        self.query("UPDATE modules SET active=1 WHERE modulename='darkhorse'")
        offered = choice(self.show(keeper, 'moderate.php'), 'area')[0]
        self.assertEqual([('Modules', 'darkhorse', 'Dark Horse Tavern'), ('Modules', 'rzfixture', 'The <b>Fixture</b> & Co')], sorted(place for place in offered if place[0] == 'Modules'))
        self.says('darkhorse', self.someone('ModeRider'), 'A horse neighs.')
        self.assertEqual(['A horse neighs.'], said(self.choose(keeper, 'darkhorse')))
        self.query("UPDATE modules SET active=0 WHERE modulename='darkhorse'")
        body = self.show(keeper, 'moderate.php')
        self.assertNotIn('darkhorse', [area for _, area, _ in choice(body, 'area')[0]])
        self.assertEqual(['darkhorse'], [line['place'] for line in lines(body)], 'its talk still stands among every place, by its key')
        self.allow(keeper.acctid, 'moderate.php?area=darkhorse')
        self.assertEqual(NOT_YOURS, self.assertSmall(keeper.request('moderate.php?area=darkhorse'), 403, 'Back to Moderation', 'moderate.php'))

    def test_a_place_that_is_not_offered_is_refused(self):
        """By the form and by the address, with every flag that lacks it: the small page, 403, and nothing of the place on it."""
        hall, author = self.clan(), self.someone('ModeHallmate')
        self.says(f'clan-{hall}', author, 'Only for the hall.')
        self.says('pet-7', author, 'A note on a petition.')
        for n, (flags, officers, fields) in enumerate([(COMMENTS, 0, {}), (COMMENTS | (0xffffff & ~CLANS), 0, {}), (COMMENTS, 1, {'clanid': hall, 'clanrank': 10}), (COMMENTS, 0, {'clanid': hall, 'clanrank': 31})]):
            keeper = self.staff(f'ModeOutside{n}', flags, **fields)
            self.setting('officermoderate', officers)
            for area in (f'clan-{hall}', f'clan-{hall + 5}', 'pet-7', 'darkhorse', 'village-Elf', 'nowhere', '__all__', '0'):
                with self.subTest(flags=flags, officers=officers, area=area):
                    for address, fields in ((f'moderate.php?area={area}', None), (f'moderate.php?area={area}&comscroll=1', None), ('moderate.php', {'area': area}), (f'moderate.php?op=commentdelete&area={area}&comscroll=0', {'comment[1]': '1'})):
                        self.allow(keeper.acctid, address)
                        answer = keeper.request(address, fields)
                        self.assertEqual(NOT_YOURS, self.assertSmall(answer, 403, 'Back to Moderation', 'moderate.php'))
                        self.assertNotIn('Only for the hall.', answer[2])
                        self.assertNotIn('A note on a petition.', answer[2])
        # The way on works, and what could be no place at all is refused as that.
        self.page(keeper.request(html.unescape(re.search(r'<div class="rz-next"><a href="([^"]+)"', answer[2])[1])), 200, 'Moderation')
        for address in ('moderate.php?area=in%27n', 'moderate.php?area=' + 'a' * 21, 'moderate.php?area[]=inn', 'moderate.php?area=inn&comscroll=-1', 'moderate.php?area=inn&comscroll=x', 'moderate.php?area=inn%0A'):
            with self.subTest(address=address):
                self.allow(keeper.acctid, address)
                self.assertEqual("That isn't a place this page can show. Nothing was changed.", self.assertSmall(keeper.request(address), 400, 'Back to Moderation', 'moderate.php'))
        # With the flag it opens, by either way; so does an officer's own, while the setting is on.
        warden = self.staff('ModeWarden', COMMENTS | CLANS)
        self.show(warden, 'moderate.php')
        self.assertEqual(['Only for the hall.'], said(self.choose(warden, f'clan-{hall}')))
        self.assertEqual(['Only for the hall.'], said(self.show(warden, f'moderate.php?area=clan-{hall}&comscroll=0')))

    def test_who_is_refused(self):
        """A player and a visitor as before: 403 in plain words from each page, and nobody without the record's flag reads it. Whoever has that
        flag alone reads it since maintenance task 89 (until then the moderation flag was asked for first), and no other page here."""
        player, keeper, reader = self.player('ModePlayer'), self.staff(flags=COMMENTS), self.staff('ModeReader', AUDIT)
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        for client, addresses in ((player, ('moderate.php', 'moderate.php?op=audit', 'bios.php', MOTTOS, BOARD, BOARD_RECORD)), (keeper, ('moderate.php?op=audit', BOARD_RECORD)),
                                  (reader, ('moderate.php', 'moderate.php?area=inn', 'moderate.php?op=commentdelete&area=&comscroll=0', 'moderate.php?op=Audit', 'bios.php', MOTTOS, BOARD))):
            for address in addresses:
                for fields in (None, {'area': 'inn'}):
                    with self.subTest(login=client.acctid, address=address, posted=fields is not None):
                        self.allow(client.acctid, address)
                        status, _, body = client.request(address, fields)
                        self.assertEqual((403, 'This action is not authorized.'), (status, body))
        self.show(reader, BOARD_RECORD, "Crier's Board Record")
        self.show(reader, 'moderate.php?op=audit', 'Moderation Record')
        visitor = Browser(self.port)
        for address in ('moderate.php', 'moderate.php?op=audit', 'bios.php'):
            status, headers, body = visitor.request(address)
            self.assertIn(status, (302, 303))
            self.assertNotIn('rz-mrow', body)

    def test_the_choice_answers_with_the_places_address_and_a_reload_shows_it_again(self):
        keeper, author = self.staff(), self.someone('ModeSpeaker')
        self.says('inn', author, 'At the bar.')
        self.says('gardens', author, 'By the hedge.')
        self.show(keeper, 'moderate.php')
        body = self.choose(keeper, 'inn')
        self.assertEqual((['At the bar.'], [None]), (said(body), [line['place'] for line in lines(body)]), 'on its own page a place is not said again')
        self.assertEqual({'area': 'inn'}, {name: value for name, value in self.form(body, 'moderate.php').items() if name != 'csrf_token'} or {'area': choice(body, 'area')[1][0]})
        # The reload is the browser's: the same GET, which the page allows.
        self.allow(keeper.acctid, 'moderate.php?area=inn')
        self.assertEqual(['At the bar.'], said(self.page(keeper.request('moderate.php?area=inn'), 200, 'Moderation')))
        body = self.choose(self_shown(self, keeper, 'moderate.php'), '')
        self.assertEqual([('At the bar.', "The Boar's Head Inn"), ('By the hedge.', 'Gardens')], [(line['words'], line['place']) for line in lines(body)])

    def test_the_modules_own_pages_stand_under_the_choice(self):
        """A row for each page a module offers moderators: its name, how many wait, "Open"; right for none, one and many."""
        keeper, author = self.staff(flags=COMMENTS), self.someone('ModePinner')
        self.assertEqual([], rows(self.show(keeper, 'moderate.php')))
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        for count, line in ((0, 'Nothing reported.'), (1, 'Reported by players.'), (3, 'Reported by players.')):
            with self.subTest(waiting=count):
                self.query('DELETE FROM criersboard')
                self.query('DELETE FROM criersboard_reports')
                for n in range(count):
                    self.query("INSERT INTO criersboard (author,parent,notice,postdate) VALUES (?,0,?,NOW())", [author, f'Pinned {n}'])
                    self.query("INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) SELECT MAX(noticeid),?,'',NOW(),0 FROM criersboard", [keeper.acctid])
                for address in ('moderate.php', 'moderate.php?area=inn'):
                    body = self.show(keeper, address)
                    [row] = rows(body)
                    self.assertEqual(("The Crier's Board", [line], str(count), ['Open']), (row['name'], row['lines'], row['number'], row['acts']))
                    self.assertIn(f"<span class='rz-sr'>{count} waiting</span>", row['part'])
        self.page(keeper.request(html.unescape(re.search(r'<a class="button" href="([^"]+)"', row['part'])[1])), 200, "Crier's Board Reports")

    # The list -------------------------------------------------------------------------------------------------------

    def test_the_list_is_the_talk_in_the_order_it_was_said(self):
        """Every place in one list, the newest last, but the clan halls and the petitions; each row its box, whose it is, when, where and the words, and
        "Ban" for who holds the Accounts flag, but beside the game's own, which is nobody's; the line where the new ones begin; what nobody has said; no link under This page."""
        author, quiet = self.someone('ModeCorwin', name='`2Page `&Corwin`0'), self.someone('ModeQuiet', name='<i>Quiet</i> `4Q`0', race='')
        hall = self.clan()
        locked = self.someone('ModeLocked', locked=1)
        made = [self.says('gardens', author, ':sits by the hedge.', 300), self.says('inn', quiet, '`4<b>Bold</b> & "loud"', 200), self.says('village', 0, '/game`^A bell rings.', 100), self.says('hunterlodge', author, ':`3growls, "`#Mine.`3"', 90)]
        self.says('inn', locked, 'Never shown.', 80)
        self.says(f'clan-{hall}', author, 'In the hall.', 70)
        self.says('pet-3', author, 'On a petition.', 60)
        keeper = self.staff(laston=self.at(150))
        body = self.show(keeper, 'moderate.php', 'Moderation')
        self.assertEqual([made[0], made[1], LINE, made[2], made[3]], [line if line == LINE else line['id'] for line in marked(body)])
        found = lines(body)
        self.assertEqual([('Page Corwin', 'sits by the hedge.', '5h', 'Gardens', 'Page Corwin: sits by the hedge.'), ('<i>Quiet</i> Q', '<b>Bold</b> & "loud"', '3h', "The Boar's Head Inn", '<i>Quiet</i> Q: <b>Bold</b> & "loud"'),
                          ('', 'A bell rings.', '1h', 'Degolburg Square', 'The game: A bell rings.'), ('Page Corwin', 'Mine.', '1h', "Hunter's Lodge", 'Page Corwin: growls, "Mine."')],
                         [(line['name'], line['words'], line['time'], line['place'], line['label']) for line in found])
        self.assertTrue(all(line['for'] for line in found), 'the whole row is its box\'s label')
        self.assertEqual([f'bio.php?char={author}', f'bio.php?char={quiet}', None, f'bio.php?char={author}'], [line['bio'] for line in found])
        self.assertEqual([f'user.php?op=setupban&userid={author}&reason=' + urllib.parse.quote('Page Corwin sits by the hedge.', safe=''), f'user.php?op=setupban&userid={quiet}&reason=' + urllib.parse.quote('<i>Quiet</i> Q says, "<b>Bold</b> & "loud""', safe=''),
                          None, f'user.php?op=setupban&userid={author}&reason=' + urllib.parse.quote('Page Corwin growls, "Mine."', safe='')], [line['ban'] for line in found])
        self.assertEqual([1, 0, 0, 1], [line['part'].count("<img class='rz-comment-portrait' src=\"assets/portraits/race/elf.svg") for line in found])
        self.assertNotIn('<b>Bold', body)
        self.assertNotIn('Never shown.', body)
        self.assertNotIn('In the hall.', body)
        self.assertNotIn('On a petition.', body)
        self.assertNotIn('rz-pagenav', body)
        self.assertEqual(["The clan halls' talk isn't in this list: each hall is under Where, for the staff who moderate it. A petition's talk is on the petition."], notes(body))
        self.assertEqual({}, pages(body))
        # The form to speak, with its own choice of place; what is said stands in the list.
        body = self.page(keeper.request('moderate.php?comment=1', {**self.form(body, 'moderate.php?comment=1'), 'insertcommentary': 'The staff are here.', 'section': 'gardens'}), 200, 'Moderation')
        self.assertEqual(('The staff are here.', 'Gardens'), tuple(lines(body)[-1][key] for key in ('words', 'place')))
        self.assertIn('rz-comment-own', lines(body)[-1]['kind'])
        # Without the Accounts flag: no Ban, no reason and one button.
        plain = self.staff('ModePlain', COMMENTS)
        body = self.show(plain, 'moderate.php')
        self.assertEqual([None] * 5, [line['ban'] for line in lines(body)])
        self.assertNotIn("name='reason'", body)
        self.assertEqual([('', 'Delete')], re.findall(r"<button type='submit' class='button[^']*'(?: name=\"([a-z]+)\" value=\"1\")?[^>]*>(Delete[^<]*)</button>", body))
        # A place where nobody has said anything: that, no form for it, and the form to speak.
        body = self.choose(self_shown(self, plain, 'moderate.php'), 'veterans')
        self.assertEqual(['Nobody has said anything here.'], notes(body))
        self.assertNotIn('op=commentdelete', body)
        self.assertIn("class='rz-talkform'", body)

    def test_the_pages_of_the_list(self):
        """25 a page, "Older" and "Newer" only where they lead, every line once; a page past the last is the last."""
        keeper, author = self.staff(), self.someone('ModeLong')
        for place in ('', 'inn'):
            for count, wanted in ((25, [25]), (26, [25, 1]), (51, [25, 25, 1])):
                with self.subTest(place=place, lines=count):
                    self.query('DELETE FROM commentary')
                    made = [self.says('inn' if place else ('inn', 'gardens')[n % 2], author, f'Line {n}.', 500 - n) for n in range(count)]
                    seen = []
                    body = self.show(keeper, 'moderate.php' + (f'?area={place}' if place else ''))
                    for n, many in enumerate(wanted):
                        ids = [line['id'] for line in lines(body)]
                        self.assertEqual(many, len(ids))
                        seen = ids + seen
                        links = {**({'Older': f'moderate.php?area={place}&comscroll={n + 1}'} if n + 1 < len(wanted) else {}),
                                 **({'Newer': f'moderate.php?area={place}&comscroll={n - 1}' if n > 1 else 'moderate.php' + (f'?area={place}' if place else '')} if n else {})}
                        self.assertEqual(links, pages(body))
                        if 'Older' in links:
                            body = self.page(keeper.request(links['Older']), 200, 'Moderation')
                    self.assertEqual(made, seen)
                    if 'Newer' in links:
                        self.assertEqual(25, len(lines(self.page(keeper.request(links['Newer']), 200))))
                    last = [line['id'] for line in lines(self.show(keeper, f'moderate.php?area={place}&comscroll=999999999'))]
                    self.assertEqual(made[:wanted[-1]], last)

    def test_the_hooks_of_the_list_get_what_they_got(self):
        """Each as often as before this task and with the same arguments: twice whether the talk is closed; collapse{ for each place on the page, by its
        name, and }collapse for each; a line once, its box and "Ban" at its end; insertcomment once. What one returns or prints is on the page, and a closed
        talk is not."""
        keeper, author = self.staff(), self.someone('ModeHooked')
        made = [self.says(place, author, f'In the {place}.') for place in ('inn', 'gardens', 'inn')]
        self.does('writes')
        for address, section, places, count in (('moderate.php', '__all__', ['gardens', 'inn'], 3), ('moderate.php?area=inn', 'inn', ['inn'], 2), ('moderate.php?area=veterans', 'veterans', [], 0)):
            with self.subTest(address=address):
                self.show(keeper, 'moderate.php')
                self.hooks.write_text('')
                self.show(keeper, address)
                ran = [json.loads(line) for line in self.hooks.read_text().splitlines()]
                self.assertEqual([{'section': section}] * 2, [args for hook, args in ran if hook == 'blockcommentarea'])
                self.assertEqual([{'section': section}], [args for hook, args in ran if hook == 'insertcomment'])
                opened = [args for hook, args in ran if hook == 'collapse{' and str(args.get('name', '')).startswith('com-')]
                self.assertEqual([{'name': 'com-' + place} for place in places], opened)
                self.assertGreaterEqual(sum(hook == '}collapse' for hook, _ in ran), len(places))
                shown = [args for hook, args in ran if hook == 'viewcommentary']
                self.assertEqual([['commentline']] * count, [list(args) for args in shown])
                for args in shown:
                    self.assertRegex(args['commentline'], r"(?s)\A<img class='rz-comment-portrait' .*?><div class='rz-comment-body'><div class='rz-comment-head'>.*</div><div class='rz-comment-text'>.*</div></div>"
                                                          r"<span class='rz-comment-mod'><input type='checkbox' name='comment\[\d+\]'.*<a class='rz-comment-ban'.*</a></span>\Z")
        self.does('adds')
        body = self.show(keeper, 'moderate.php')
        self.assertEqual(3, body.count('<em class="fixture">and the fixture</em>'))
        self.assertEqual((1, 1), (body.count('<div class="fixture-com-gardens">'), body.count('<div class="fixture-com-inn">')))
        self.assertIn('The fixture on __all__.', words(content(body)))
        self.assertEqual(made, [line['id'] for line in lines(body)])
        self.setting('fixture_mode_closed', 'inn')
        self.does('closes')
        body = self.show(keeper, 'moderate.php?area=inn')
        self.assertEqual([], lines(body))
        self.assertNotIn('op=commentdelete', body)

    # Deleting -------------------------------------------------------------------------------------------------------

    def test_a_deletion_comes_back_to_the_same_page_of_the_same_place(self):
        keeper, author = self.staff(flags=COMMENTS), self.someone('ModeDeleted')
        made = [self.says('inn', author, f'Line {n}.', 500 - n) for n in range(60)]
        other = self.says('gardens', author, 'Elsewhere.', 1)
        # Every place's second page holds lines 11 to 35, one place's 10 to 34, each counted from the newest.
        for area, page, ids, line in (('', 1, made[12:13], '1 line is deleted.'), ('', 1, made[13:16], '3 lines are deleted.'), ('inn', 1, made[16:17], '1 line is deleted.'), ('inn', 1, made[17:19], '2 lines are deleted.'),
                                      ('', 0, [other], '1 line is deleted.'), ('inn', 0, made[59:], '1 line is deleted.')):
            with self.subTest(area=area, page=page, lines=len(ids)):
                before = self.query('SELECT * FROM commentary ORDER BY commentid')
                kept = self.deleted()
                body = self.delete(keeper, area, page, *ids)
                self.assertEqual([line], done(body))
                self.assertEqual([row for row in before if int(row['commentid']) not in ids], self.query('SELECT * FROM commentary ORDER BY commentid'))
                written = self.deleted()[len(kept):]
                self.assertEqual([(keeper.acctid, n, str(author), 'Page ModeDeleted') for n in ids], [(who, int(row['commentid']), str(row['author']), row['name']) for who, row in written])
                self.assertFalse(set(ids) & {entry['id'] for entry in lines(body)})
                self.assertEqual({'Older', 'Newer'} if page else {'Older'}, set(pages(body)))
                # The page again, by a reload: the same, and nothing said twice.
                again = self.show(keeper, 'moderate.php' + (f'?area={area}&comscroll={page}' if page else f'?area={area}' if area else ''))
                self.assertEqual((said(body), []), (said(again), done(again)))
        self.assertEqual([], self.query('SELECT * FROM bans'))
        # A page that has gone with its lines: the last there is.
        self.query('DELETE FROM commentary')
        made = [self.says('inn', author, f'Few {n}.', 100 - n) for n in range(27)]
        body = self.delete(keeper, 'inn', 1, *made[:2])
        self.assertEqual((['2 lines are deleted.'], made[2:], {}), (done(body), [entry['id'] for entry in lines(body)], pages(body)))

    def test_deleting_what_is_gone_nothing_and_too_much(self):
        keeper, author = self.staff(), self.someone('ModeMany')
        made = [self.says('inn', author, f'Line {n}.') for n in range(130)]
        gone = made[-1] + 50
        for ids, line, left in (([made[0], gone], '1 line is deleted. 1 line was gone already.', 129), ([made[1], made[2], gone, gone + 1], '2 lines are deleted. 2 lines were gone already.', 127),
                                ([gone], 'Nothing was deleted: that line was gone already.', 127), ([gone, gone + 1], 'Nothing was deleted: those 2 lines were gone already.', 127), ([], 'Nothing was ticked, so nothing was deleted.', 127)):
            with self.subTest(ticked=ids):
                self.assertEqual([line], done(self.delete(keeper, 'inn', 0, *ids)))
                self.assertEqual(left, len(self.query('SELECT commentid FROM commentary')))
        self.assertEqual(['Nothing was ticked, so nothing was deleted.'], done(self.delete(keeper, 'inn', 0, delnban='1')), 'nor is anybody banned')
        self.assertEqual(['Nothing was deleted: that line was gone already. Nobody was banned.'], done(self.delete(keeper, 'inn', 0, gone, delnban='1')))
        # A hundred at once and no more.
        self.assertEqual(['100 lines are deleted.'], done(self.delete(keeper, 'inn', 0, *made[3:103])))
        address = 'moderate.php?op=commentdelete&area=inn&comscroll=0'
        fields = self.ticks(self.show(keeper, 'moderate.php?area=inn'), address)
        for more, status, line in (({f'comment[{n}]': '1' for n in range(1, 102)}, 400, 'That is more than 100 lines at once. Nothing was deleted.'), ({'comment[x]': '1'}, 400, 'That form holds something this page does not take. Nothing was deleted.'),
                                   ({'comment[0]': '1'}, 400, 'That form holds something this page does not take. Nothing was deleted.'), ({'comment': str(made[-1])}, 400, 'That form holds something this page does not take. Nothing was deleted.'),
                                   ({f'comment[{made[-1]}]': '1', 'from': 'x'}, 400, 'That form holds something this page does not take. Nothing was deleted.'),
                                   ({f'comment[{made[-1]}]': '1', 'delnban': '1', 'reason[]': 'x', 'reason': None}, 400, 'That form holds something this page does not take. Nothing was deleted.')):
            with self.subTest(refused=line, sent=sorted(more)[:2]):
                self.allow(keeper.acctid, address)
                sent = {name: value for name, value in {**fields, **more}.items() if value is not None}
                before = self.world()
                self.assertEqual(line, self.assertSmall(keeper.request(address, sent), status, 'Back to Moderation', 'moderate.php?area=inn'))
                self.assertEqual(before, self.world())
        # With no token, or by a link: refused, and nothing happens.
        for sent, status in (({f'comment[{made[-1]}]': '1'}, 403), ({f'comment[{made[-1]}]': '1', 'csrf_token': '0' * 64}, 403), (None, 403)):
            self.allow(keeper.acctid, address)
            before = self.world()
            body = self.page(keeper.request(address, sent), status, 'Not Now')
            self.assertIn(EXPIRED, words(content(body)))
            self.assertEqual(before, self.world())
        self.assertEqual(27, len(self.query('SELECT commentid FROM commentary')))

    def test_deleting_with_a_ban_says_who_is_banned_and_who_is_not(self):
        """Each author once, whatever their lines: banned for 3 days, not banned again where a ban as long or longer stands, not banned with no browser on
        record; the game's own line is nobody's; and a line's words, the reason and the names are as they were written."""
        two, longer, forever, less, nobody = (self.someone(login) for login in ('ModeTwice', 'ModeLonger', 'ModeForever', 'ModeLess', 'ModeNobody'))
        self.put(nobody, uniqueid='')
        for login, until in (('ModeLonger', self.at(-60 * 24 * 9)), ('ModeForever', None), ('ModeLess', self.at(-60 * 24))):
            self.query("INSERT INTO bans (uniqueid,banexpire,banreason,banner) VALUES (?,?,'Before','Someone')", ['modebrowser' + login, until])
        ids = {n: self.says('inn', author, f'Rude {n}.') for n, author in enumerate((two, two, longer, forever, less, nobody, 0, 0))}
        keeper = self.staff(flags=COMMENTS | ACCOUNTS)
        body = self.show(keeper, 'moderate.php')
        self.assertEqual(REASON, self.form(body, 'moderate.php?op=commentdelete&area=&comscroll=0')['reason'])
        self.assertIn("<label for='reason'>A ban lasts 3 days. The player reads this reason:</label>", body)
        # One author with two lines, and one whose ban ends sooner.
        body = self.delete(keeper, '', 0, ids[0], ids[1], ids[4], delnban='1', reason='Rude "words" & <b>more</b>')
        self.assertEqual(['3 lines are deleted. Page ModeTwice and Page ModeLess are banned for 3 days.'], done(body))
        bans = self.query("SELECT uniqueid,banexpire,banreason,banner FROM bans WHERE banreason<>'Before' ORDER BY uniqueid")
        self.assertEqual([('modebrowserModeLess', 'Rude "words" & <b>more</b>', 'Knight ModeKeeper'), ('modebrowserModeTwice', 'Rude "words" & <b>more</b>', 'Knight ModeKeeper')], [(row['uniqueid'], row['banreason'], row['banner']) for row in bans])
        for row in bans:
            self.assertTrue(self.at(-60 * 24 * 3 + 10) < row['banexpire'] <= self.at(-60 * 24 * 3 - 10), row)
        out = lambda *accounts: [int(self.query('SELECT loggedin FROM accounts WHERE acctid=?', [account])[0]['loggedin']) for account in accounts]
        self.assertEqual([0, 0, 1, 1, 1], out(two, less, longer, forever, nobody), 'who is banned is signed out')
        # Banned already for as long or longer, no browser on record, and the game's own.
        kept = self.query('SELECT * FROM bans ORDER BY uniqueid,banexpire')
        body = self.delete(keeper, '', 0, ids[2], ids[3], ids[5], ids[6], delnban='1')
        self.assertEqual(["4 lines are deleted. Page ModeLonger and Page ModeForever aren't banned again: a ban as long or longer is there already. Page ModeNobody isn't banned: there is no browser on record for them. "
                          "1 line was nobody's, so it bans nobody."], done(body))
        self.assertEqual(kept, self.query('SELECT * FROM bans ORDER BY uniqueid,banexpire'))
        self.assertEqual([1, 1, 1], out(longer, forever, nobody))
        # The first one's ban by the press above, set a day further on: which second the next press falls in says nothing.
        self.query("UPDATE bans SET banexpire=? WHERE uniqueid='modebrowserModeTwice'", [self.at(-60 * 24 * 4)])
        for author, name, line in ((two, 'Page ModeTwice', "isn't banned again: a ban as long or longer is there already."), (nobody, 'Page ModeNobody', "isn't banned: there is no browser on record for them.")):
            self.assertEqual([f'1 line is deleted. {name} {line}'], done(self.delete(keeper, '', 0, self.says('inn', author, 'Again.'), delnban='1')))
        more = [self.says('inn', 0, '/gameOnce.'), self.says('inn', 0, '/gameTwice.')]
        self.assertEqual(["2 lines are deleted. 2 lines were nobody's, so they ban nobody."], done(self.delete(keeper, '', 0, *more, delnban='1')))
        # Three names in a sentence, a name with markup among them, and the reason nobody sent.
        crowd = [self.someone(f'ModeCrowd{n}', name=name) for n, name in enumerate(('`4<b>A</b>`0', 'B {title}', 'C 100%s'))]
        self.assertEqual(['3 lines are deleted. <b>A</b>, B {title} and C 100%s are banned for 3 days.'], done(self.delete(keeper, '', 0, *[self.says('inn', author, 'Hm.') for author in crowd], delnban='1')))
        self.assertEqual([REASON] * 3, [row['banreason'] for row in self.query("SELECT banreason FROM bans WHERE uniqueid LIKE 'modebrowserModeCrowd%'")])
        self.assertEqual([], self.query('SELECT * FROM mail WHERE msgto IN (?,?)', [two, less]), 'nobody gets a letter, as before')

    def test_a_staff_members_own_line_bans_them_too(self):
        """As before: the ban and the sign-out are theirs as anybody's."""
        keeper = self.staff('ModeSelf')
        line = self.says('inn', keeper.acctid, 'My own.')
        browser = self.query('SELECT uniqueid FROM accounts WHERE acctid=?', [keeper.acctid])[0]['uniqueid']
        self.assertRegex(browser, r'\A[0-9a-f]{32}\Z')
        address = 'moderate.php?op=commentdelete&area=&comscroll=0'
        status, headers, _ = keeper.request(address, self.ticks(self.show(keeper, 'moderate.php'), address, line, delnban='1'))
        self.assertEqual((303, 'moderate.php'), (status, headers.get('Location')))
        self.assertEqual(('0', [(browser, REASON)]), (str(self.query('SELECT loggedin FROM accounts WHERE acctid=?', [keeper.acctid])[0]['loggedin']),
                                                                     [(row['uniqueid'], row['banreason']) for row in self.query('SELECT uniqueid,banreason FROM bans')]))
        self.assertIn(keeper.request('moderate.php')[0], (302, 303), 'signed out')

    def test_a_ban_without_a_reason_deletes_nothing_and_keeps_the_ticks(self):
        """400: the page again, the same lines ticked whatever was said since, and why beside the box; put right, it goes."""
        keeper, author = self.staff(), self.someone('ModeReasoned')
        made = [self.says('inn', author, f'Line {n}.', 200 - n) for n in range(40)]
        ticked = [made[0], made[14]]
        address = 'moderate.php?op=commentdelete&area=inn&comscroll=1'
        for typed, why in ((' ', 'Write a reason. A ban needs one.'), ('', 'Write a reason. A ban needs one.'), ('é' * 128, 'Too long. Use fewer letters.')):
            with self.subTest(typed=typed[:3]):
                body = self.show(keeper, 'moderate.php?area=inn&comscroll=1')
                shown = [line['id'] for line in lines(body)]
                self.assertLessEqual(set(ticked), set(shown))
                fields = self.ticks(body, address, *ticked, delnban='1', reason=typed)
                self.says('inn', author, 'Said since.')
                before = self.world()
                body = self.page(keeper.request(address, fields), 400, 'Moderation')
                self.assertEqual(before, self.world())
                self.assertEqual([(n, n in ticked) for n in shown], [(line['id'], line['ticked']) for line in lines(body)], 'the lines the form was made of')
                self.assertRegex(content(body), r"<p class='rz-form-refused rz-srefused' role='alert'>Nothing was deleted and nobody was banned\. Look at: <a href=\"#reason\"><span>Reason</span>\.</a></p>")
                box = re.search(r"<div class='rz-field rz-mreason rz-badfield'>.*?</div>", body, re.S)[0]
                self.assertIn("aria-invalid='true' aria-describedby='rz-reason-wrong'", box)
                self.assertIn(f"<p id='rz-reason-wrong' class='rz-set-refused'>{why}</p>", box)
                self.assertEqual(typed, self.form(body, address)['reason'])
                self.assertEqual([], done(body))
                self.assertEqual('moderate.php?area=inn&comscroll=1', self.query('SELECT restorepage FROM accounts WHERE acctid=?', [keeper.acctid])[0]['restorepage'])
                # The form to speak posts to the list's own address.
                self.assertIn('moderate.php?area=inn&comment=1', [bare(action) for action in re.findall(r'<form action="([^"]+)"', body)])
        body = self.go(keeper, address, self.ticks(body, address, *ticked, delnban='1', reason='Rude.'), 'moderate.php?area=inn&comscroll=1', 'Moderation')
        self.assertEqual(['2 lines are deleted. Page ModeReasoned is banned for 3 days.'], done(body))
        # A reason with nothing in it is no matter where nobody is banned.
        self.assertEqual(['1 line is deleted.'], done(self.delete(keeper, 'inn', 0, made[30], reason='')))

    def test_deleting_a_line_asks_for_the_place_it_was_said_in(self):
        """Whose a clan hall's line and a petition's are, for "Delete" and "Delete and Ban" on Moderation, which keeps to the places it offers, and for
        the "Delete" in a post's dots on any page ("Del" until maintenance task 96). A press with one line that isn't theirs changes nothing and bans nobody."""
        author, rude = self.someone('ModeHallSays'), self.someone('ModeRude')
        one, two = self.clan(), self.clan('The Other Order', 'OTHR')
        halls, petitions = COMMENTS | ACCOUNTS | CLANS, COMMENTS | ACCOUNTS | PETITIONS
        # Who, the setting for officers, then: Moderation deletes a line of the hall, "Del" one of the hall, and "Del" one of a petition.
        cases = [('no flag', COMMENTS | ACCOUNTS, {}, 1, False, False, False), ('the halls', halls, {}, 0, True, True, False), ('a member', COMMENTS | ACCOUNTS, {'clanid': one, 'clanrank': 10}, 1, False, True, False),
                 ('an officer', COMMENTS | ACCOUNTS, {'clanid': one, 'clanrank': 20}, 1, True, True, False), ('an officer, the setting off', COMMENTS | ACCOUNTS, {'clanid': one, 'clanrank': 20}, 0, False, True, False),
                 ('a founder of the other', COMMENTS | ACCOUNTS, {'clanid': two, 'clanrank': 31}, 1, False, False, False), ('an applicant', COMMENTS | ACCOUNTS, {'clanid': one, 'clanrank': 0}, 1, False, False, False),
                 ('the petitions', petitions, {}, 1, False, False, True), ('every other flag', 0xffffff & ~(CLANS | PETITIONS | MEGA), {}, 1, False, False, False), ('every flag', 0xffffff, {}, 0, True, True, True)]
        address = 'moderate.php?op=commentdelete&area=&comscroll=0'
        for n, (case, flags, fields, officers, batch, hall, petition) in enumerate(cases):
            keeper = self.staff(f'ModeWhose{n}', flags, **fields)
            self.setting('officermoderate', officers)
            for place, moderated, may in ((f'clan-{one}', batch, hall), (f'CLAN-{one}', False, hall), ('pet-7', False, petition), ('inn', True, True), ('waiting', True, True)):
                for press in ('Delete', 'Delete and Ban', 'Del'):
                    with self.subTest(case=case, place=place, press=press):
                        self.query('DELETE FROM commentary')
                        self.query('DELETE FROM bans')
                        shown, line = self.says('gardens', author, 'By the hedge.'), self.says(place, rude, 'Said there.')
                        if press == 'Del':
                            # The same press for each of them.
                            body = self.show(keeper, 'gardens.php', 'The Gardens')
                            action, sent = self.dots(body, shown)
                            sent['removecomment'] = str(line)
                            wanted, ids = may, {line}
                        else:
                            action = address
                            sent = self.ticks(self.show(keeper, 'moderate.php'), address, shown, line, **({'delnban': '1', 'reason': 'Rude.'} if press == 'Delete and Ban' else {}))
                            wanted, ids = moderated, {shown, line}
                        before = self.world()
                        status, headers, body = keeper.request(html.unescape(action), sent)
                        left = {int(row['commentid']) for row in self.query('SELECT commentid FROM commentary')}
                        if wanted:
                            self.assertEqual(303, status, words(body)[:900])
                            self.assertEqual({shown, line} - ids, left)
                            self.assertEqual(2 if press == 'Delete and Ban' else 0, len(self.query('SELECT uniqueid FROM bans')))
                        else:
                            self.assertEqual(NOT_YOURS, self.assertSmall((status, headers, body), 403, *(('Return to the page', 'gardens.php') if press == 'Del' else ('Back to Moderation', 'moderate.php'))))
                            self.assertEqual(before, self.world())
                            self.assertNotIn('Said there.', body)

    def dots(self, body, line):
        """The "Delete" in a post's dots: where the page's one form of a talk's buttons goes, and what it sends with that one pressed."""
        button = re.search(rf"<button type='submit' form='(rz-press-[A-Za-z0-9_-]+)' name='removecomment' value='{line}'>Delete</button>", body)
        self.assertIsNotNone(button, 'the line has no Delete')
        action, inside = re.search(rf"(?s)<form id='{button[1]}' class='rz-press' method='POST' action='([^']*)' hidden>(.*?)</form>", body).groups()
        return action, {**dict(re.findall(r"""<input type=['"]hidden['"] name=['"]([^'"]+)['"] value=['"]([^'"]*)['"]""", inside)), 'removecomment': str(line)}

    def test_a_line_is_deleted_where_it_stands(self):
        """From the hall by one of its own and from a petition by who handles them, each on the page that shows the line."""
        hall, author = self.clan(), self.someone('ModeAtHome')
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,?,0,'[description] = Help.','','192.0.2.9','')", [author, self.at(9)])
        petition = int(self.query('SELECT MAX(petitionid) AS n FROM petitions')[0]['n'])
        member = self.staff('ModeOfTheHall', COMMENTS, clanid=hall, clanrank=10)
        helper = self.staff('ModeOfPetitions', COMMENTS | PETITIONS)
        for keeper, place, address in ((member, f'clan-{hall}', 'clan.php'), (helper, f'pet-{petition}', f'viewpetition.php?op=view&id={petition}')):
            with self.subTest(place=place):
                line, other = self.says(place, author, 'Not here.'), self.says(place, author, 'This stays.')
                body = self.show(keeper, address)
                action, fields = self.dots(body, line)
                status, headers, _ = keeper.request(html.unescape(action), fields)
                self.assertEqual(303, status)
                self.assertNotIn('Not here.', self.page(keeper.request(headers['Location'].split('#')[0])))
                self.assertEqual([other], [int(row['commentid']) for row in self.query('SELECT commentid FROM commentary WHERE section=?', [place])])
                self.assertEqual([(keeper.acctid, line, place)], [(who, int(row['commentid']), row['section']) for who, row in self.deleted() if int(row['commentid']) == line])

    def test_a_ban_by_a_staff_member_with_a_long_name(self):
        """Maintenance task 89: a name over the 50 letters a ban holds is signed as the ban form signs it (until then nothing was deleted and the page
        failed)."""
        author = self.someone('ModeLongBan')
        for n, (name, signed) in enumerate((('`4Sir `2Étienne' + 'é' * 43, ('Sir Étienne' + 'é' * 43)[:50]), ('K' * 50, 'K' * 50), ('`$' + 'Ö' * 58, 'Ö' * 50))):
            with self.subTest(letters=len(name)):
                self.query('DELETE FROM bans')
                self.assertLessEqual(len(name), 60)
                keeper = self.staff(f'ModeLongName{n}')
                self.put(keeper.acctid, name=name, title='', ctitle='')
                self.assertEqual(['1 line is deleted. Page ModeLongBan is banned for 3 days.'], done(self.delete(keeper, 'inn', 0, self.says('inn', author, 'Rude.'), delnban='1')))
                self.assertEqual([('modebrowserModeLongBan', signed)], [(row['uniqueid'], row['banner']) for row in self.query('SELECT uniqueid,banner FROM bans')])

    def test_a_ban_needs_the_accounts_flag(self):
        keeper, author = self.staff(flags=COMMENTS | CLANS | AUDIT), self.someone('ModeSpared')
        line = self.says('inn', author, 'Rude.')
        address = 'moderate.php?op=commentdelete&area=&comscroll=0'
        fields = self.ticks(self.show(keeper, 'moderate.php'), address, line, delnban='1', reason='Rude.')
        before = self.world()
        status, _, body = keeper.request(address, fields)
        self.assertEqual((403, 'This action is not authorized.'), (status, body))
        self.assertEqual(before, self.world())

    # The record -----------------------------------------------------------------------------------------------------

    def record(self, moderator, author, comment, section='inn', minutes=60, number=None, **more):
        """A line in the record, as a deletion keeps it: its number there."""
        self.kept = getattr(self, 'kept', 900000) + 1
        row = {'commentid': number or self.kept, 'section': section, 'author': str(author), 'comment': comment, 'postdate': '2026-12-01 10:00:00', 'name': 'System' if author == 0 else 'Page Recorded', 'login': 'Recorded', 'clanrank': '0', 'clanshort': None, **more}
        self.query('INSERT INTO moderatedcomments (moderator,moddate,comment) VALUES (?,?,?)', [moderator, self.at(minutes), self.serialized(row)])
        return int(self.query('SELECT MAX(modid) AS n FROM moderatedcomments')[0]['n'])

    def back(self, client, *ids, moderator=0):
        """Lines put back from the record, from the page that shows them, back on it."""
        shown = 'moderate.php?op=audit' + (f'&moderator={moderator}' if moderator else '')
        address = 'moderate.php?op=audit&subop=undelete' + (f'&moderator={moderator}' if moderator else '')
        return self.go(client, address, {**self.form(self.show(client, shown, 'Moderation Record'), address), **{f'mod[{n}]': '1' for n in ids}}, shown, 'Moderation Record')

    def test_the_record_shows_who_deleted_what_and_when(self):
        keeper, author = self.staff(flags=COMMENTS | AUDIT), self.someone('ModeRecorded', race='Troll')
        hall = self.clan()
        self.assertEqual((['No deleted talk is kept.'], []), (notes(self.show(keeper, 'moderate.php?op=audit', 'Moderation Record')), lines(self.show(keeper, 'moderate.php?op=audit'))))
        other = self.someone('ModeOther')
        made = [self.record(keeper.acctid, author, ':waves a <b>purse</b>', f'clan-{hall}', 60 * 24 * 3), self.record(other, author, 'Gold!', 'inn', 130), self.record(99999999, 0, '/gameA bell.', 'nowhere', 61), self.record(keeper.acctid, 99999998, 'Gone.', 'gardens', 2)]
        self.query("INSERT INTO moderatedcomments (moderator,moddate,comment) VALUES (?,?,'broken')", [other, self.at(65)])
        body = self.show(keeper, 'moderate.php?op=audit', 'Moderation Record')
        found = lines(body)
        self.assertEqual([('Page Recorded', 'Gone.', 'Gardens. Deleted by Knight ModeKeeper, 2m', 'Page Recorded: Gone.', made[3]), ('', 'A bell.', 'nowhere. Deleted by a deleted character, 1h', 'The game: A bell.', made[2]),
                          ('', "This line can't be read, so it can't be put back.", None, None, None), ('Page Recorded', 'Gold!', "The Boar's Head Inn. Deleted by Page ModeOther, 2h", 'Page Recorded: Gold!', made[1]),
                          ('Page Recorded', 'waves a <b>purse</b>', 'Clan hall: Order of the Mode. Deleted by Knight ModeKeeper, 3d', 'Page Recorded: waves a <b>purse</b>', made[0])],
                         [(line['name'], line['words'], line['place'], line['label'], line['id']) for line in found])
        self.assertIn('Deleted by Page ModeOther, 1h', words(found[2]['part']))
        self.assertEqual([0, 0, 0, 1, 1], [line['part'].count('assets/portraits/race/troll.svg') for line in found])
        self.assertEqual([None] * 5, [line['bio'] for line in found])
        self.assertNotIn('<b>purse', body)
        self.assertNotIn('rz-pagenav', body)
        # "Show": the last 75, each moderator with something there, and each module's own record, which leads to its page.
        options, chosen = choice(body, 'show')
        self.assertEqual([(None, 'moderate.php?op=audit', 'Deleted Talk, Last 75'), ('By Moderator', f'moderate.php?op=audit&moderator={keeper.acctid}', 'Knight ModeKeeper'), ('By Moderator', f'moderate.php?op=audit&moderator={other}', 'Page ModeOther')], options)
        self.assertEqual(['moderate.php?op=audit'], chosen)
        body = self.go(keeper, 'moderate.php?op=audit', {'show': f'moderate.php?op=audit&moderator={other}'}, f'moderate.php?op=audit&moderator={other}', 'Moderation Record')
        self.assertEqual((["This line can't be read, so it can't be put back.", 'Gold!'], [f'moderate.php?op=audit&moderator={other}']), (said(body), choice(body, 'show')[1]))
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        self.assertIn(('Modules', BOARD_RECORD, "The Crier's Board"), choice(self.show(keeper, 'moderate.php?op=audit'), 'show')[0])
        self.go(keeper, 'moderate.php?op=audit', {'show': BOARD_RECORD}, BOARD_RECORD, "Crier's Board Record")
        for sent in ('village.php', 'moderate.php?op=audit&moderator=7777777', 'https://example.org/', ''):
            self.allow(keeper.acctid, 'moderate.php?op=audit')
            self.assertEqual("That isn't a record this page has. Nothing was changed.", self.assertSmall(keeper.request('moderate.php?op=audit', {'show': sent}), 400, 'Back to the Record', 'moderate.php?op=audit'))
        for address in ('moderate.php?op=audit&moderator=x', 'moderate.php?op=audit&moderator=-1', 'moderate.php?op=audit&moderator[]=1'):
            self.allow(keeper.acctid, address)
            self.assertSmall(keeper.request(address), 400, 'Back to the Record', 'moderate.php?op=audit')
        # No more than the last 75.
        for n in range(80):
            self.record(keeper.acctid, author, f'Many {n}.', minutes=1)
        body = self.show(keeper, 'moderate.php?op=audit')
        self.assertEqual((75, 'Many 79.', 'Many 5.'), (len(lines(body)), said(body)[0], said(body)[-1]))

    def test_the_record_for_its_own_flag_alone(self):
        """Maintenance task 89: read, chosen and put back as with the moderation flag beside it, and every link on the page opens."""
        reader, author = self.staff('ModeRecordOnly', AUDIT), self.someone('ModeKeptLine')
        other = self.someone('ModeWhoDeleted')
        made = [self.record(other, author, f'Line {n}.', number=710000 + n) for n in range(3)]
        body = self.show(reader, 'moderate.php?op=audit', 'Moderation Record')
        self.assertEqual({f'Line {n}.' for n in range(3)}, set(said(body)))
        links = lambda shown: {bare(link): html.unescape(link) for link in re.findall(r'href=["\']((?:moderate|superuser|bios|runmodule|viewpetition|user)\.php[^"\']*)["\']', shown)}
        self.assertIn('superuser.php', links(body))
        for address in links(body):
            self.page(reader.request(links(self.show(reader, 'moderate.php?op=audit'))[address]), 200)
        self.go(reader, 'moderate.php?op=audit', {'show': f'moderate.php?op=audit&moderator={other}'}, f'moderate.php?op=audit&moderator={other}', 'Moderation Record')
        self.assertEqual(['2 lines are back in their places.'], done(self.back(reader, *made[:2])))
        self.assertEqual({710000, 710001}, {int(row['commentid']) for row in self.query('SELECT commentid FROM commentary')})
        # It is on the staff's menu for that flag, as it was; Moderation is not.
        home = self.show(reader, 'superuser.php')
        self.assertIn('moderate.php?op=audit', html.unescape(home))
        self.assertNotRegex(html.unescape(home), r'href=["\']moderate\.php(?!\?op=audit)')

    def test_putting_back_one_and_many_and_what_cannot_be(self):
        """Each on its own: one that cannot be read, one already back and one whose place is taken stop nothing."""
        keeper, author = self.staff(flags=COMMENTS | AUDIT), self.someone('ModeReturned')
        made = [self.record(keeper.acctid, author, f'Line {n}.', number=700000 + n) for n in range(8)]
        self.query("INSERT INTO moderatedcomments (moderator,moddate,comment) VALUES (?,?,'broken')", [keeper.acctid, self.at(5)])
        broken = int(self.query('SELECT MAX(modid) AS n FROM moderatedcomments')[0]['n'])
        there = lambda: [int(row['commentid']) for row in self.query('SELECT commentid FROM commentary ORDER BY commentid')]
        self.assertEqual(['1 line is back in its place.'], done(self.back(keeper, made[0])))
        self.assertEqual([('700000', 'inn', str(author), 'Line 0.', '2026-12-01 10:00:00')], [tuple(str(row[column]) for column in ('commentid', 'section', 'author', 'comment', 'postdate')) for row in self.query('SELECT * FROM commentary')])
        self.assertEqual(['2 lines are back in their places.'], done(self.back(keeper, made[1], made[2], moderator=keeper.acctid)))
        self.assertEqual(["1 line is back in its place. 1 isn't in the record any more. 1 can't be read, so it can't be put back."], done(self.back(keeper, broken, made[0], made[3])))
        self.query("INSERT INTO commentary (commentid,section,author,comment,postdate) VALUES (700004,'inn',?,'Mine now.',NOW())", [author])
        self.assertEqual(["1 line is back in its place. 1 can't be put back: another line has its number now."], done(self.back(keeper, made[4], made[5])))
        self.assertEqual("Mine now.", self.query('SELECT comment FROM commentary WHERE commentid=700004')[0]['comment'])
        self.assertEqual([700000 + n for n in range(6)], there())
        for ids, line in (([broken], "Nothing was put back. 1 can't be read, so it can't be put back."), ([made[0], made[1]], "Nothing was put back. 2 aren't in the record any more."), ([], 'Nothing was ticked, so nothing was put back.')):
            before = self.world()
            self.assertEqual([line], done(self.back(keeper, *ids)))
            self.assertEqual(before, self.world())
        self.assertEqual({made[4], made[6], made[7], broken}, {int(row['modid']) for row in self.query('SELECT modid FROM moderatedcomments')})
        # No token, a form that holds something else, and no flag: nothing happens.
        address = 'moderate.php?op=audit&subop=undelete'
        fields = {**self.form(self.show(keeper, 'moderate.php?op=audit'), address), f'mod[{made[6]}]': '1'}
        for sent, status, small in (({**fields, 'csrf_token': 'x'}, 403, None), (None, 403, None), ({**fields, 'mod[x]': '1'}, 400, 'That form holds something this page does not take. Nothing was put back.')):
            self.allow(keeper.acctid, address)
            before = self.world()
            answer = keeper.request(address, sent)
            if small:
                self.assertEqual(small, self.assertSmall(answer, status, 'Back to the Record', 'moderate.php?op=audit'))
            else:
                self.assertIn(EXPIRED, words(content(self.page(answer, status, 'Not Now'))))
            self.assertEqual(before, self.world())
        self.put(keeper.acctid, superuser=COMMENTS)
        self.allow(keeper.acctid, address)
        before = self.world()
        self.assertEqual((403, 'This action is not authorized.'), keeper.request(address, fields)[::2])
        self.assertEqual(before, self.world())
        # Only one that cannot be read: said, with no box and no button.
        self.query('DELETE FROM moderatedcomments WHERE modid<>?', [broken])
        self.put(keeper.acctid, superuser=COMMENTS | AUDIT)
        self.assertNotIn('rz-ssave', self.show(keeper, 'moderate.php?op=audit'))

    # The bios and the mottos ----------------------------------------------------------------------------------------

    def bio(self, acctid):
        return tuple(self.query('SELECT bio,biotime FROM accounts WHERE acctid=?', [acctid])[0].values())

    def letters(self, *accounts):
        return [int(self.query('SELECT COUNT(*) AS n FROM mail WHERE msgto=?', [account])[0]['n']) for account in accounts]

    def sent(self, client, address, body, **more):
        self.allow(client.acctid, address)
        return client.request(address, {**self.form(body, address), **more})

    def test_blocking_a_bio_and_unblocking_it(self):
        keeper = self.staff(flags=COMMENTS, laston=self.at(100))
        body = self.show(keeper, 'bios.php', 'Bios')
        self.assertEqual((['What players write about themselves, newest first. Block takes it off their page and stops a new one.', 'Nobody has written one.', 'Nobody.'], []), (notes(body), rows(body)))
        rowan, maren = self.someone('ModeRowan', race='Human'), self.someone('ModeMaren', name='`4<i>Maren</i>`0')
        long = 'w' * 200 + ' <b>bold</b> `2green`0 & more'
        self.put(rowan, bio=long, biotime=self.at(50))
        self.put(maren, bio='I hunt at dusk.', biotime=self.at(150))
        body = self.show(keeper, 'bios.php')
        # The words whole; "New" on what was written since this staff member's last page before this sign-in.
        self.assertEqual([('Page ModeRowan', ['w' * 200 + ' <b>bold</b> green & more'], 'New', True, ['Block']), ('<i>Maren</i>', ['I hunt at dusk.'], None, True, ['Block'])],
                         [tuple(row[key] for key in ('name', 'lines', 'state', 'picture', 'acts')) for row in rows(body)])
        self.assertNotIn('<b>bold', body)
        self.assertIn("<div class='rz-shead'><h2>Blocked</h2></div>", body)
        self.assertNotIn('rz-pagenav', body)
        # Not by recentcomments, the start of an earlier game day, as it was.
        self.put(keeper.acctid, recentcomments=self.at(1))
        self.assertEqual(['New', None], [row['state'] for row in rows(self.show(keeper, 'bios.php'))])
        # Block asks first and changes nothing; its answer does it, once.
        block, unblock = f'bios.php?op=block&userid={rowan}', f'bios.php?op=unblock&userid={rowan}'
        before = self.world()
        question = self.page(self.sent(keeper, block, body), 200, 'Bios')
        self.assertIn('Block This Bio?', words(content(question)))
        self.assertIn('rz-staffnav', question, 'in the staff\'s frame')
        self.assertEqual(before, self.world())
        answer = self.form(question, block)
        body = self.go(keeper, block, answer, 'bios.php', 'Bios')
        self.assertEqual(["Page ModeRowan's bio is blocked. A letter tells them so."], done(body))
        self.assertEqual(((BLOCKED, FAR), [1]), (self.bio(rowan), self.letters(rowan)))
        self.assertEqual([('<i>Maren</i>', ['Block']), ('Page ModeRowan', ['Unblock'])], [(row['name'], row['acts']) for row in rows(body)])
        for sent in (answer, {name: value for name, value in answer.items() if name != 'confirmed'}):
            self.allow(keeper.acctid, block)
            before = self.world()
            self.assertEqual(EXPIRED, self.assertSmall(keeper.request(block, sent), 409, 'Back to Bios', 'bios.php'))
            self.assertEqual(before, self.world())
        # Unblock asks nothing.
        fields = self.form(self.show(keeper, 'bios.php'), unblock)
        body = self.go(keeper, unblock, fields, 'bios.php', 'Bios')
        self.assertEqual(['Page ModeRowan can write a bio again. A letter tells them so.'], done(body))
        self.assertEqual((('', None), [2]), (self.bio(rowan), self.letters(rowan)))
        self.allow(keeper.acctid, unblock)
        self.assertEqual(EXPIRED, self.assertSmall(keeper.request(unblock, fields), 409, 'Back to Bios', 'bios.php'))
        # One that changed meanwhile, after the page and after the question; an account that is gone; another form; a link.
        block = f'bios.php?op=block&userid={maren}'
        body = self.show(keeper, 'bios.php')
        self.put(maren, bio='I hunt at dawn.')
        self.assertEqual(EXPIRED, self.assertSmall(self.sent(keeper, block, body), 409, 'Back to Bios', 'bios.php'))
        question = self.page(self.sent(keeper, block, self.show(keeper, 'bios.php')), 200)
        self.put(maren, bio='I hunt at noon.')
        self.assertEqual(EXPIRED, self.assertSmall(self.sent(keeper, block, question), 409, 'Back to Bios', 'bios.php'))
        self.assertEqual(('I hunt at noon.', [0]), (self.bio(maren)[0], self.letters(maren)))
        fields = self.form(self.show(keeper, 'bios.php'), block)
        for address, sent, status, line in ((block, {**fields, 'extra': '1'}, 400, 'That form holds something this page does not take. Nothing was changed.'), (block, {**fields, 'confirmed': '2'}, 400, 'That answer is not one the question offered. Nothing was changed.'),
                                            ('bios.php?op=block&userid=99999999', fields, 404, "That account isn't here any more. Nothing was changed."), (block, None, 405, 'Use the buttons on the page. Nothing was changed.'),
                                            ('bios.php?op=block', None, 400, "That isn't a bio this page can change. Nothing was changed."), ('bios.php?op=burn&userid=1', None, 400, "That isn't a bio this page can change. Nothing was changed.")):
            with self.subTest(address=address, status=status):
                self.allow(keeper.acctid, address)
                body = self.page(keeper.request(address, sent), status)
                self.assertIn(line, words(content(body)))
                self.assertRegex(content(body), r'<div class="rz-next"><a href="bios\.php')
        self.assertEqual(('I hunt at noon.', [0]), (self.bio(maren)[0], self.letters(maren)))

    def test_what_the_word_filter_says_of_a_bio_stands_in_its_row(self):
        """The filter leaves a moderator the words whole and says what a player reads: under the bio it is about, where it stood before this task."""
        keeper, rowan = self.staff(flags=COMMENTS), self.someone('ModeCoarse')
        self.put(rowan, bio='What a bastard of a <b>day</b>.', biotime=self.at(1))
        self.setting('soap', 1)
        [row] = rows(self.show(keeper, 'bios.php'))
        self.assertEqual('What a bastard of a <b>day</b>.', row['lines'][0])
        self.assertEqual(2, len(row['lines']))
        self.assertRegex(row['lines'][1], r'\AThe filter would have tripped on "What a bastard of a <b>day</b>\."')

    def test_blocking_a_motto_clearing_links_and_unblocking(self):
        keeper = self.staff(flags=COMMENTS)
        body = self.show(keeper, MOTTOS, 'Mottos and Links')
        self.assertEqual((('Bios', 'bios.php'), ['Nobody has written one.', 'Nobody.'], []), (wayout(body), notes(body)[1:], rows(body)))
        self.assertRegex(body, r'aria-current="page"[^>]*>(?:<span[^>]*>[^<]*</span>)?<span class="rz-navlabel">Mottos and Links</span>')
        self.assertNotIn('rz-pagenav', body)
        hespera, corwin = self.someone('ModeHespera'), self.someone('ModeCorwin')
        # The rows are the game's own since maintenance task 98 (account_pages; the gallery's preferences until then).
        def prefs(acctid, **values):
            self.query('INSERT INTO account_pages (acctid,' + ','.join(values) + ') VALUES (?' + ',?' * len(values) + ') ON DUPLICATE KEY UPDATE ' + ','.join(f'{name}=VALUES({name})' for name in values), [acctid, *values.values()])
        held = lambda acctid: {name: value for name, value in self.query('SELECT motto,mottoblocked,link1,link2,link3,link4,link5 FROM account_pages WHERE acctid=?', [acctid])[0].items() if value not in ('', '0')}
        prefs(hespera, motto='Slow to anger & <b>quick</b>', link1='https://example.com/a?b=1&c=2', link3='https://example.org/', changed=self.at(5))
        prefs(corwin, link2='https://example.net/', changed=self.at(9))
        body = self.show(keeper, MOTTOS)
        self.assertEqual([('Page ModeHespera', ['Slow to anger & <b>quick</b>', 'https://example.com/a?b=1&c=2', 'https://example.org/'], ['Block Motto', 'Clear Links']), ('Page ModeCorwin', ['https://example.net/'], ['Clear Links'])],
                         [(row['name'], row['lines'], row['acts']) for row in rows(body)])
        address = lambda op, acctid: f'bios.php?op={op}&userid={acctid}'
        for op, acctid, question, line, left in (('blockmotto', hespera, 'Block This Motto?', "Page ModeHespera's motto is blocked. A letter tells them so.", {'motto': BLOCKED, 'mottoblocked': '1', 'link1': 'https://example.com/a?b=1&c=2', 'link3': 'https://example.org/'}),
                                                 ('clearlinks', hespera, 'Clear These Links?', "Page ModeHespera's links are cleared. A letter tells them so.", {'motto': BLOCKED, 'mottoblocked': '1'}),
                                                 ('unblockmotto', hespera, None, 'Page ModeHespera can set a motto again. A letter tells them so.', {})):
            with self.subTest(op=op):
                url = address(op, acctid)
                page = self.show(keeper, MOTTOS)
                sent = self.letters(acctid)[0]
                if question:
                    before = self.world()
                    asked = self.page(self.sent(keeper, url, page), 200, 'Mottos and Links')
                    self.assertIn(question, words(content(asked)))
                    self.assertEqual((('Bios', 'bios.php'), before), (wayout(asked), self.world()))
                    page = asked
                fields = self.form(page, url)
                body = self.go(keeper, url, fields, MOTTOS, 'Mottos and Links')
                self.assertEqual(([line], left, sent + 1), (done(body), held(acctid), self.letters(acctid)[0]))
                self.allow(keeper.acctid, url)
                before = self.world()
                self.assertEqual(EXPIRED, self.assertSmall(keeper.request(url, fields), 409, 'Back to Mottos and Links', MOTTOS))
                self.assertEqual(before, self.world())
        # Changed meanwhile, an account that is gone, a form that holds something else, and a link.
        url = address('clearlinks', corwin)
        page = self.show(keeper, MOTTOS)
        prefs(corwin, link2='https://example.net/other')
        self.assertEqual(EXPIRED, self.assertSmall(self.sent(keeper, url, page), 409, 'Back to Mottos and Links', MOTTOS))
        fields = self.form(self.show(keeper, MOTTOS), url)
        for where, sent, status, line in ((url, {**fields, 'x': '1'}, 400, 'That form holds something this page does not take. Nothing was changed.'), (address('clearlinks', 99999999), fields, 404, "That account isn't here any more. Nothing was changed."),
                                          (url, None, 405, 'Use the buttons on the page. Nothing was changed.'), (address('blockmotto', 0), fields, 400, "That isn't a profile this page can change. Nothing was changed.")):
            with self.subTest(refused=where, status=status):
                self.allow(keeper.acctid, where)
                self.assertEqual(line, self.assertSmall(keeper.request(where, sent), status, 'Back to Mottos and Links', MOTTOS))
        self.assertEqual({'link2': 'https://example.net/other'}, held(corwin))

    # The board ------------------------------------------------------------------------------------------------------

    def pin(self, author, notice, parent=0, minutes=20):
        self.query('INSERT INTO criersboard (author,parent,notice,postdate) VALUES (?,?,?,?)', [author, parent, notice, self.at(minutes)])
        return int(self.query('SELECT MAX(noticeid) AS n FROM criersboard')[0]['n'])

    def reports(self, item, *who):
        for n, (reporter, reason) in enumerate(who):
            self.query('INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (?,?,?,?,0)', [item, reporter, reason, self.at(10 - n)])

    def press(self, client, act, item, page=BOARD, status=303, **more):
        """A press of the board's staff, from the page that shows it: the page after, or the refusal."""
        body = self.show(client, page)
        forms = Forms()
        forms.feed(body)
        fields = next(dict(fields) for action, fields in forms.forms if bare(action) == page and dict(fields).get('act') == act)
        answer = client.request(page, {**fields, 'id': str(item), **more})
        if status != 303:
            return self.page(answer, status)
        self.assertEqual((303, page), (answer[0], answer[1].get('Location')), words(answer[2])[:900])
        return self.page(client.request(page), 200)

    def test_the_boards_reports(self):
        """What is reported, the most reports first, each with who reported it and why; then the newest; and what "Take It Down" and "Keep It" do."""
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        keeper = self.staff(flags=COMMENTS | ACCOUNTS | AUDIT)
        body = self.show(keeper, BOARD, "Crier's Board Reports")
        self.assertEqual((('Moderation', 'moderate.php'), ['Nothing on the board is reported.', 'Nothing is pinned on the board.', 'What you take down goes in the moderation record, and you can put it back.'], []), (wayout(body), notes(body), rows(body)))
        self.assertNotIn('waiting', content(body))
        self.assertNotIn('rz-pagenav', body)
        grub, maren, one, two = (self.someone(login) for login in ('ModeGrub', 'ModeMaren', 'ModeOne', 'ModeTwo'))
        gold = self.pin(grub, 'Buy <b>gold</b> `4here`0.', minutes=61)
        hunts = self.pin(maren, 'Looking for a clan.', minutes=60 * 25)
        reply = self.pin(grub, 'Mine is good.', hunts, minutes=5)
        self.reports(reply, (one, ''))
        self.reports(gold, (one, 'Selling "gold" & <i>more</i>'), (two, ''), (99999999, 'Me too.'))
        body = self.show(keeper, BOARD)
        reported, newest = rows(body)[:2], rows(body)[2:]
        self.assertIn("<div class='rz-shead'><h2>Reported</h2><span>2 waiting</span></div>", body)
        self.assertEqual([('Page ModeGrub', ['"Buy <b>gold</b> here."', 'A notice, pinned 1 hour ago.', '3 reports:', 'Page ModeOne: "Selling "gold" & <i>more</i>"', 'Page ModeTwo: no reason given', 'a deleted character: "Me too."']),
                          ('Page ModeGrub', ['"Mine is good."', 'A reply, pinned 5 minutes ago.', '1 report:', 'Page ModeOne: no reason given'])], [(row['name'], row['lines']) for row in reported])
        self.assertEqual([['Take It Down', 'Take It Down', 'More', 'Keep It', 'Their Account']] * 2, [row['acts'] for row in reported])
        self.assertEqual([('Page ModeGrub', 'A reply, pinned 5 minutes ago.', ['Take It Down'] * 2), ('Page ModeGrub', 'A notice, pinned 1 hour ago.', ['Take It Down'] * 2), ('Page ModeMaren', 'A notice, pinned 1 day ago.', ['Take It Down'] * 2)],
                         [(row['name'], row['lines'][1], row['acts']) for row in newest])
        self.assertTrue(all(row['picture'] for row in rows(body)))
        self.assertNotIn('<b>gold', body)
        boxes = re.findall(r"<label for='([^']+)'>Reason</label><input type='text' id='([^']+)' name='reason' maxlength='255' required", body)
        self.assertEqual((5, 5), (len(boxes), len({box for box, field in boxes if box == field})), 'each box has its label and a name of its own')
        # Without the Accounts flag there is no way to an account.
        plain = self.show(self.staff('ModePlain', COMMENTS), BOARD)
        self.assertEqual(['Take It Down', 'Take It Down', 'More', 'Keep It'], rows(plain)[0]['acts'])
        self.assertNotIn('user.php', content(plain))
        # Keep It closes the reports and leaves it up; a second time there is none.
        body = self.press(keeper, 'keep', reply)
        self.assertEqual((['Kept. Its reports are closed.'], 1), (done(body), body.count('<span>1 waiting</span>')))
        self.assertEqual([str(keeper.acctid)], [str(row['closed']) for row in self.query('SELECT closed FROM criersboard_reports WHERE item=?', [reply])])
        before = self.world()
        self.assertIn('That has no open report. Nothing was changed.', words(self.press(keeper, 'keep', reply, status=409)))
        # A reason is needed, of 255 letters at the most, and is kept to copy.
        for reason, why in (('', 'write the reason first'), ('  `4 ', 'write the reason first'), ('é' * 256, 'the reason is longer than 255 characters')):
            body = self.press(keeper, 'remove', gold, status=400, reason=reason)
            self.assertIn(f'That was not removed: {why}. Nothing was changed.', words(body))
            self.assertRegex(body, r'<div class="rz-next"><a href="runmodule\.php\?module=criersboard&amp;op=staff')
        self.assertEqual(before, self.world())
        body = self.press(keeper, 'remove', gold, reason='é' * 255)
        self.assertEqual(['Taken down. Its author reads that staff removed it, and nobody else sees it.'], done(body))
        self.assertEqual([(str(gold), str(keeper.acctid), 'é' * 255, '3')], [tuple(str(row[column]) for column in ('item', 'moderator', 'reason', 'reports')) for row in self.query('SELECT item,moderator,reason,reports FROM criersboard_audit')])
        self.assertIn('Nothing on the board is reported.', notes(body))
        self.assertIn('That was not removed: it is no longer on the board. Nothing was changed.', words(self.press(keeper, 'remove', gold, status=409, reason='Again.')))
        self.assertEqual([f"Knight ModeKeeper`0 {what} on the Crier's Board" for what in ('kept a reported reply', 'removed a notice')], [row['message'] for row in self.query('SELECT message FROM debuglog WHERE target=? ORDER BY id', [grub])])

    def test_the_board_says_what_can_be_put_back_to_who_can(self):
        """Maintenance task 89: only the record's flag puts a notice back, and only who has it reads that they can (until then everybody did)."""
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        line = 'What you take down goes in the moderation record, and you can put it back.'
        for n, (flags, told) in enumerate(((COMMENTS, False), (COMMENTS | ACCOUNTS | CLANS, False), (COMMENTS | AUDIT, True), (0xffffff, True))):
            with self.subTest(flags=flags):
                self.assertEqual(told, line in notes(self.show(self.staff(f'ModeTold{n}', flags), BOARD)))

    def test_the_boards_record(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        keeper, grub, maren = self.staff(flags=AUDIT | COMMENTS), self.someone('ModeGrub'), self.someone('ModeMaren')
        body = self.show(keeper, BOARD_RECORD, "Crier's Board Record")
        self.assertEqual((('Moderation Record', 'moderate.php?op=audit'), ['Nothing was taken down from the board.'], []), (wayout(body), notes(body), rows(body)))
        gold, reply, quick = self.pin(grub, 'Gold!'), self.pin(maren, 'A reply.', 1), self.pin(maren, 'Never mind.')
        self.reports(gold, (maren, 'Selling.'))
        self.press(keeper, 'remove', gold, reason='Selling, `4again`0.')
        self.press(keeper, 'remove', quick, reason='Rude.')
        # Its author deletes a line staff took down, and another that was reported.
        self.query('DELETE FROM criersboard WHERE noticeid=?', [quick])
        self.query("INSERT INTO criersboard_audit (item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby) VALUES (?,?,1,'Taken back.',NOW(),2,0,'',?,0)", [quick + 9, maren, self.at(61)])
        self.query("INSERT INTO criersboard_audit (item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby,restoredate) VALUES (?,99999999,0,'Long ago.',NOW(),0,99999998,'Old.',?,?,?)", [quick + 10, self.at(60 * 24 * 3), keeper.acctid, self.at(60 * 24 * 2)])
        body = self.show(keeper, BOARD_RECORD)
        gone = 'It is gone: its author deleted it, or the character was deleted.'
        self.assertEqual([('a deleted character', ['"Long ago."', 'A notice. Taken down by a deleted character, 3 days ago. No reports.', 'Reason: Old.', 'Put back by Knight ModeKeeper, 2 days ago.'], []),
                          ('Page ModeMaren', ['"Taken back."', 'A reply. Its author deleted it while it was reported, 1 hour ago. 2 reports.'], []),
                          ('Page ModeMaren', ['"Never mind."', 'A notice. Taken down by Knight ModeKeeper, just now. No reports.', 'Reason: Rude.', gone], []),
                          ('Page ModeGrub', ['"Gold!"', 'A notice. Taken down by Knight ModeKeeper, just now. 1 report.', 'Reason: Selling, `4again`0.'], ['Put It Back'])], [(row['name'], row['lines'], row['acts']) for row in rows(body)])
        numbers = [int(row['auditid']) for row in self.query('SELECT auditid FROM criersboard_audit ORDER BY auditid')]
        page = self.press(keeper, 'restore', numbers[0], BOARD_RECORD)
        self.assertEqual((['Put back. It is in its place on the board again.'], 'Put back by Knight ModeKeeper, just now.'), (done(page), rows(page)[3]['lines'][-1]))
        self.assertEqual('0', str(self.query('SELECT removed FROM criersboard WHERE noticeid=?', [gold])[0]['removed']))
        # What cannot be put back says why: back already, gone, its author's own, and none at all.
        self.press(keeper, 'remove', gold, reason='Once more.')
        for number, why in ((numbers[0], 'That was already restored.'), (numbers[1], 'That was not restored: it is gone, because its author deleted it or the character was deleted.'), (numbers[2], 'That was not restored: staff did not remove it.'), (numbers[-1] + 50, 'That was not restored: staff did not remove it.')):
            before = self.world()
            body = self.press(keeper, 'restore', number, BOARD_RECORD, 409)
            self.assertIn(why + ' Nothing was changed.', words(body))
            self.assertIn('Return to the record', words(body))
            self.assertEqual(before, self.world())

    def test_the_pages_of_the_boards_lists(self):
        """25 a page each; a press comes back to the pages it was made on; and the portraits of a page cost one query."""
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        keeper, author = self.staff(flags=AUDIT | COMMENTS), self.someone('ModePinned')
        for count, wanted in ((25, [25]), (26, [25, 1]), (51, [25, 25, 1])):
            with self.subTest(lines=count):
                for table in ('criersboard', 'criersboard_reports', 'criersboard_audit'):
                    self.query(f'DELETE FROM {table}')
                made = [self.pin(author, f'Pinned {n}.', minutes=1000 - n) for n in range(count)]
                for item in made:
                    self.reports(item, (keeper.acctid, 'Why.'))
                    self.query("INSERT INTO criersboard_audit (item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby) VALUES (?,?,0,?,NOW(),0,?,'Why.',NOW(),0)", [item + 100000, author, f'Recorded {item}.', keeper.acctid])
                for page, many in enumerate(wanted, 1):
                    address = BOARD + (f'&reported={page}&page={page}' if page > 1 else '')
                    body = self.show(keeper, address)
                    head, tail = body.split("<div class='rz-shead'><h2>Newest on the Board</h2></div>")
                    self.assertEqual((f'<span>{count} waiting</span>' in head, many, many), (True, head.count("<li class='rz-srow'>"), tail.count("<li class='rz-srow'>")))
                    self.assertEqual(2 if len(wanted) > 1 else 0, body.count("<nav class='rz-pager rz-admin-pager'"))
                    record = self.show(keeper, BOARD_RECORD + (f'&page={page}' if page > 1 else ''))
                    self.assertEqual((many, 1 if len(wanted) > 1 else 0), (len(rows(record)), record.count("<nav class='rz-pager rz-admin-pager'")))
        page = BOARD + '&reported=2&page=3'
        body = self.press(keeper, 'keep', made[0], page)
        self.assertEqual((['Kept. Its reports are closed.'], True), (done(body), '<span>50 waiting</span>' in body))
        for address in (BOARD + '&reported=0', BOARD + '&page=x', BOARD_RECORD + '&page=-1'):
            self.allow(keeper.acctid, address)
            self.assertIn('That request cannot be read. Nothing was changed.', words(self.page(keeper.request(address), 400)))

    # The ways back --------------------------------------------------------------------------------------------------

    def test_a_bio_comes_back_to_its_place_and_its_page_of_it(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='darkhorse'")
        hall, author = self.clan(), self.someone('ModeTalker')
        keeper = self.staff(flags=COMMENTS | CLANS)
        for place, sections in (('', ('inn', 'gardens')), ('inn', ('inn',)), ('superuser', ('superuser',)), (f'clan-{hall}', (f'clan-{hall}',)), ('darkhorse', ('darkhorse',))):
            self.query('DELETE FROM commentary')
            for n in range(30):
                self.says(sections[n % len(sections)], author, f'Line {n}.', 100 - n)
            for page in (0, 1):
                with self.subTest(place=place, page=page):
                    shown = 'moderate.php' + (f'?area={place}&comscroll={page}' if page else f'?area={place}' if place else '')
                    body = self.show(keeper, shown)
                    wanted = said(body)
                    # The page is a paper: it changes nothing of the one that was left, which its way back opens as it was.
                    left = self.query('SELECT allowednavs,restorepage FROM accounts WHERE acctid=?', [keeper.acctid])
                    self.assertEqual(f'bio.php?char={author}', lines(body)[0]['bio'])
                    bio = self.page(keeper.request(lines(body)[0]['bio']), 200, 'Page ModeTalker')
                    self.assertEqual('badnav.php', wayout(bio)[1])
                    self.assertEqual(left, self.query('SELECT allowednavs,restorepage FROM accounts WHERE acctid=?', [keeper.acctid]))
                    href = html.unescape(re.search(r'<a class="rz-wayout" href="([^"]+)"', bio)[1])
                    again = self.page(keeper.request(href), 200, 'Moderation')
                    self.assertEqual((wanted, [place]), (said(again), choice(again, 'area')[1]))
        # What an old address asked for with ret leads nowhere, whatever it is, and allows nothing: the way back is the page that was left.
        plain = self.staff('ModePlain', COMMENTS)
        self.show(plain, 'moderate.php')
        left = self.query('SELECT allowednavs,restorepage FROM accounts WHERE acctid=?', [plain.acctid])
        for ret in (f'moderate.php?area=clan-{hall}&comscroll=0', 'moderate.php?area=inn&comscroll=0&op=audit', 'moderate.php?op=audit', 'configuration.php?area=inn&comscroll=0', 'javascript:alert(1)//moderate.php?area=inn&comscroll=0',
                    'https://example.org/moderate.php?area=inn&comscroll=0'):
            with self.subTest(ret=ret):
                body = self.page(plain.request(f'bio.php?char={author}&ret=' + urllib.parse.quote(ret, safe='')), 200, 'Page ModeTalker')
                self.assertEqual('badnav.php', wayout(body)[1])
                self.assertNotIn('area=', body)
                self.assertNotIn('example.org', body)
                self.assertEqual(left, self.query('SELECT allowednavs,restorepage FROM accounts WHERE acctid=?', [plain.acctid]))
        # The hall itself is refused by the page for a staff member it is not offered to.
        self.allow(plain.acctid, f'moderate.php?area=clan-{hall}&comscroll=0')
        self.assertEqual(NOT_YOURS, self.assertSmall(plain.request(f'moderate.php?area=clan-{hall}&comscroll=0'), 403, 'Back to Moderation', 'moderate.php'))

    def test_a_players_page_comes_back_to_the_account_with_its_petition(self):
        keeper, author = self.staff(flags=COMMENTS | ACCOUNTS | PETITIONS), self.someone('ModeAsking')
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,NOW(),0,'[charname] x','','127.0.0.1','mode')", [author])
        petition = int(self.query('SELECT MAX(petitionid) AS n FROM petitions')[0]['n'])
        for number, way in ((f'&returnpetition={petition}', (f'Petition {petition}', f'viewpetition.php?op=view&id={petition}')), ('', ('Accounts', 'user.php'))):
            with self.subTest(petition=number):
                account = f'user.php?op=edit&userid={author}{number}'
                body = self.show(keeper, account, 'Page ModeAsking')
                href = html.unescape(re.search(r'<a class="button" href="(bio\.php[^"]+)">Their Page</a>', body)[1])
                self.assertEqual(f'bio.php?char={author}', href)
                bio = self.page(keeper.request(href), 200, 'Page ModeAsking')
                # Back in the game: the account, as it was left.
                self.assertEqual('badnav.php', wayout(bio)[1])
                body = self.page(keeper.request(html.unescape(re.search(r'<a class="rz-wayout" href="([^"]+)"', bio)[1])), 200, 'Page ModeAsking')
                self.assertEqual(way, wayout(body))

    # What stays -----------------------------------------------------------------------------------------------------

    def talks(self, make=False):
        """The talk of each page that has one, with this file's module in every hook, for a player and for a moderator: its markup, less tokens,
        counters and the numbers the database gave."""
        author = self.someone('ModeTalker', name='`2Page `&Talker`0', clanid=self.clan(), clanrank=20)
        for section in ('village', 'gardens', 'veterans', 'inn', 'motd', 'superuser', 'pet-4'):
            for n in range(12):
                self.says(section, 0 if n == 5 else author, (':waves.', '/gameA bell.', 'Plain `4red`0 & <b>.', '::nods', ':`3shouts, "`#Oi`3"')[n % 5] if n != 5 else '/gameA bell.', 60 * 24 * 3 + 100 - n)
        self.query("INSERT INTO petitions (petitionid,author,date,status,body,pageinfo,ip,id) VALUES (4,?,NOW(),0,'[charname] x','','127.0.0.1','mode')", [author])
        self.does('adds')
        found = {}
        for who, flags in (('player', 0), ('moderator', COMMENTS | PETITIONS)):
            client = self.player('ModeSeen' + who, superuser=flags, name='Knight Seen', dragonkills=1, dragonpoints='a:1:{i:0;s:2:"ff";}', laston=self.at(1))
            for address in ('village.php', 'gardens.php', 'gardens.php?comscroll=1', 'rock.php', 'inn.php?op=converse', 'motd.php', *(('superuser.php?op=chat', 'viewpetition.php?op=view&id=4') if flags else ())):
                body = self.show(client, address)
                start = body.index("<a name='")
                talk = body[start:body.index('</p></div>', body.index("<div class='rz-talkfoot'>", start))]
                for pattern, name in ((r'name="(?:csrf|action)_token" value="[^"]*"', 'TOKEN'), (r"value='([a-z]+):\d+'", r"value='\1:N'"), (r'(?<=rz-line-)\d+|(?<=rz-reply-)\d+', 'N'), (r'(?<=[?&;])c=[0-9-]+', 'c=N'), (r"(?<=name='counter' value=')\d+", 'N'), (r'char=\d+', 'char=N'), (r'(?<=name="removecomment" value=")\d+', 'N'),
                                      (r"(?<=data-rz-feed-after=')\d+", 'N'), (r"datetime='[^']*'", 'WHEN'), (r'\?v=[0-9a-f]{12}', ''), (r'(?<=value="|value=\')\d+(?=["\'])', 'N'),
                                      # What the list tells its script since maintenance task 97: what to say when it stops, and what each post is like.
                                      (r" data-rz-feed-stopped='New messages have stopped coming in\.' data-rz-feed-told='(?:\d+:[0-9a-f]{12},?)*'", '')):
                    talk = re.sub(pattern, name, talk)
                found[f'{who} {address}'] = self.before98(talk, '/' + address)
        return found

    def before98(self, markup, back, name='rz-plain-link rz-comment-name', amp='&'):
        """The markup with what maintenance task 98 changed read back as it was, and nothing else: a portrait was no link, a name's link had the page it came back to (none at the
        Message of the Day, where a name was no link), and the address of a player's page is now whose it is, with where it was opened from the Message of the Day."""
        end = f'{amp}from=motd' if back == '/motd.php' else ''
        markup, faces = re.subn(rf"<a class='rz-post-face' href='bio\.php\?char=N{end}' tabindex='-1' aria-hidden='true'>((?:(?!</a>).)*)</a>", r'\1', markup)
        link = f"<a href='bio.php?char=N{end}' class='{name}'>"
        if '<li ' in markup:
            self.assertGreater(markup.count(link), 0, back)
        self.assertEqual(markup.count(link), markup.count('bio.php'), back)
        if "rz-posts'" in markup:
            self.assertEqual(faces, markup.count(link), 'a portrait for each name')
        if end:
            return re.sub(re.escape(link) + r'((?:(?!</a>).)*)</a>', r"<span class='rz-comment-name'>\1</span>", markup)
        return markup.replace(link, f"<a href='bio.php?char=N{amp}ret={urllib.parse.quote(back, safe='')}' class='{name}'>")

    def test_the_talk_of_every_other_page_is_byte_for_byte_as_it_was(self):
        """tests/fixtures/talk-maintenance-96.json has a hash of each, made by this test on the code of maintenance task 96, which drew the talk anew. Until
        then it was talk-662c94e.json, from the code before task 76, which changed Moderation alone. Maintenance task 97 added two things to the list's own tag, and nothing else."""
        found = {page: {'length': len(talk), 'sha256': hashlib.sha256(talk.encode()).hexdigest()} for page, talk in self.talks().items()}
        self.assertEqual(json.loads(RECORD.read_text())['pages'], found)
        self.assertEqual(14, len(found))

    def rows(self):
        """Each list of Moderation's and of The Crier's Board's with a line of every kind in it, as its markup, less tokens and the numbers the database gave."""
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        author = self.someone('ModeTalker', name='`2Page `&Talker`0', clanid=self.clan(), clanrank=20)
        long = 60 * 24 * 3
        keeper = self.staff('ModeRows', COMMENTS | ACCOUNTS | AUDIT, laston=self.at(long + 95))
        for section in ('village', 'gardens', 'inn', 'motd'):
            for n, words_ in enumerate((':waves.', '/gameA bell.', 'Plain `4red`0 & <b>.', '::nods', ':`3shouts, "`#Oi`3"', 'Mine.', 'After.')):
                line = self.says(section, 0 if n == 1 else keeper.acctid if n == 5 else author, words_, long + 100 - n)
            self.query('INSERT INTO commentary (section,author,comment,postdate,parent) VALUES (?,?,?,?,?)', [section, author, 'An answer.', self.at(long + 90), line])
        for who, words_ in ((author, 'Out of `4one`0.'), (0, '/gameHush.'), (author, ':bows.')):
            self.record(keeper.acctid, who, words_, minutes=long)
        for n in range(3):
            notice = self.pin((author, keeper.acctid, author)[n], f'Notice {n}, `%pink`0 & <i>.', minutes=long + 10 - n)
            for reply in range(n + 1):
                self.pin((keeper.acctid, author)[reply % 2], f'Reply {reply}.', notice, long + 5 - reply)
        self.does('adds')
        found = {}
        for address in ('moderate.php', 'moderate.php?area=gardens&comscroll=0', 'moderate.php?op=audit', BOARD.split('&')[0], BOARD.split('&')[0] + '&op=yours', f'{BOARD.split("&")[0]}&op=notices&id={author}'):
            # The board's tabs are a page of the game's, and the record's lines are its own rows; each list ends where the page prints on.
            lists = re.findall(r"(?s)<ul class='rz-comments rz-mrows'>.*?</ul>|<ul class='rz-comments rz-notices'>.*?</ul>\n", self.show(keeper, address))
            self.assertEqual(1, len(lists), address)
            markup = lists[0]
            for pattern, name in ((r"""name=(['"])(?:csrf|action)_token\1 value=(['"])[^'"]*\2""", 'TOKEN'), (r'(?<=[?&;])c=[0-9-]+', 'c=N'), (r'(char|userid|id)=\d+', r'\1=N'), (r'comment([-\[])\d+', r'comment\1N'),
                                  (r'mod([-\[])\d+', r'mod\1N'), (r"(?:datetime|title)='[0-9][^']*'", 'WHEN'), (r'\?v=[0-9a-f]{12}', ''), (r'(?<=value="|value=\')\d+(?=["\'])', 'N'), (r'(criersboard-reply-[a-z]+-)\d+', r'\1N')):
                markup = re.sub(pattern, name, markup)
            if 'op=audit' not in address:
                board = address.startswith('runmodule.php')
                markup = self.before98(markup, BOARD.split('&')[0] if board else address, amp='&amp;' if board else '&')
            self.assertEqual('op=audit' in address, 'bio.php' not in markup)
            found[re.sub(r'id=\d+', 'id=N', address)] = markup
        return found

    def test_the_moderators_lists_and_the_boards_are_byte_for_byte_as_they_were(self):
        """A post is drawn by lib/post_view.php since maintenance task 96; these lists keep the chat's old row. tests/fixtures/rows-1eab5f5.json has a hash of each, made by this test on
        the code before that task."""
        found = {page: {'length': len(rows), 'sha256': hashlib.sha256(rows.encode()).hexdigest()} for page, rows in self.rows().items()}
        self.assertEqual(json.loads(ROWS.read_text())['pages'], found)
        self.assertEqual(6, len(found))

    # The frames -----------------------------------------------------------------------------------------------------

    def look(self):
        """Each of the six pages with something on it, whole, with its credits."""
        author, keeper = self.someone('ModeFramed'), self.staff('ModeFrames', COMMENTS | ACCOUNTS | AUDIT | CLANS)
        self.says('inn', author, 'In a frame.')
        self.record(keeper.acctid, author, 'Out of one.')
        self.put(author, bio='A bio.', biotime=self.at(1))
        self.query("INSERT INTO account_pages (acctid,motto,changed) VALUES (?,'A motto.',NOW())", [author])
        self.reports(self.pin(author, 'A notice.'), (keeper.acctid, 'Why.'))
        self.query("INSERT INTO criersboard_audit (item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby) VALUES (9,?,0,'A record.',NOW(),0,?,'Why.',NOW(),0)", [author, keeper.acctid])
        for address, title, there in (('moderate.php', 'Moderation', 'In a frame.'), ('moderate.php?op=audit', 'Moderation Record', 'Out of one.'), ('bios.php', 'Bios', 'A bio.'), (MOTTOS, 'Mottos and Links', 'A motto.'),
                                      (BOARD, "Crier's Board Reports", 'A notice.'), (BOARD_RECORD, "Crier's Board Record", 'A record.')):
            with self.subTest(address=address):
                body = self.show(keeper, address, title)
                self.assertIn(there, words(body))
                self.assertEqual(1, len(re.findall(r'<link rel="stylesheet" href="assets/ui/staff\.css\?v=[0-9a-f]{12}">', body)))
                yield address, body

    def test_in_an_older_template(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        with self.older_template('(?:wayout|staff|pagenav)', 1):
            ways = {'bios.php': None, MOTTOS: 'bios.php', BOARD: 'moderate.php', BOARD_RECORD: 'moderate.php?op=audit'}
            for address, body in self.look():
                if ways.get(address):
                    self.assertIn(f'href="{html.escape(ways[address])}"', re.sub(r'[?&](?:amp;)?c=[0-9-]+', '', body))

    def test_in_the_safe_frame(self):
        self.query("UPDATE modules SET active=1 WHERE modulename='criersboard'")
        with self.safe_frame():
            self.assertEqual(6, len(list(self.look())))


def self_shown(test, client, address):
    """The client, on this page: what it presses next is allowed there."""
    test.show(client, address)
    return client


if __name__ == '__main__':
    unittest.main()
