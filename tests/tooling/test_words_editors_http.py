"""Titles, Taunts and Rude Words over HTTP, as a staff member uses them (maintenance task 82; docs/UI-DESIGN-SPEC.md, "Titles" and the sections after it).

- Titles and Taunts are editors as tests/tooling/test_world_editors_http.py's are: a save writes the boxes that hold something else than what is stored,
  and nothing more; every title and taunt the game ships is opened and saved as it is, and its row is the same in every column; every refusal.
- "Give", which gives every player a title that fits their kills: with nobody, one and more players than one batch, a name too long, and stopped halfway.
- What a new player, one who kills the dragon and one who dies get while there is no title or taunt for them.
- Rude Words: "Try", "Add", "Remove" and "Find" in every case, two staff members at once, the cached list, and the words that PHP can't read as a pattern:
  refused, and, stored by hand, passed over by the talk, a letter, a bio, a sign-up name and the gallery's motto, with nothing in the error log.
- Which staff may open and press what, on the pages and past them.

The fixtures are test_modules_and_mail_http.py's, and what reads a form is test_world_editors_http.py's. The three tables are compared with what they were
when a test ends, and put back. A failure names no word the game ships. The filter itself is tests/unit/WordFilterTest.php's.
"""
import html
import re
import threading
import unittest
import urllib.parse
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import test_dragon_pages_http as dragon
import test_modules_and_mail_http as staff
import test_world_editors_http as world
from test_account_mail_http import text
from test_anonymous_sessions_http import Browser, Forms

ROOT = staff.ROOT
STAFF, OTHER = staff.STAFF, staff.OTHER
KEEPER, HERO, FRIEND, NEW = 'WordsKeeper', 'WordsHero', 'WordsFriend', 'Wordsnew'
TABLES = {'titles': 'titleid', 'taunts': 'tauntid'}
LISTS = {'titles': 'titleedit.php', 'taunts': 'taunt.php'}
WAYS = {'titles': 'Back to Titles', 'taunts': 'Back to Taunts', 'words': 'Back to Rude Words'}
LOOK, NOTHING, MEANWHILE, SAME = world.LOOK, world.NOTHING, world.MEANWHILE, world.SAME
EXPIRED, TAKEN, BUTTONS, GONE, ADDRESS, WRONG = world.EXPIRED, world.TAKEN, world.BUTTONS, world.GONE, world.ADDRESS, world.WRONG
WORDLESS = 'Give it words. Spaces and color codes alone are none.'
WHOLE = 'Use a whole number, 0 or more, with no commas.'
PERCENT = 'Write a % twice, %%, when it is no part of a code.'
UNREAD = "That couldn't be read. Type it again."
GOD = ('There is no title for no dragon kills.', 'Until there is one, a new player is called Farmboy, a woman too. "Give" calls everybody with no dragon kills God or Goddess.')
MARKUP = '<b onclick="x">`$R`0 & "b"</b>'
LONG = 'W' * 120
WEARS = "`5\"`6%s's mother wears combat boots`5\", screams %s."
FIXTURE = 'resurrectionwordsfixture'
CODE = """<?php
function NAME_getmoduleinfo(){return ['name'=>'Words Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	if ($hook==='censor') db_query('INSERT INTO ' . db_prefix('gamelog') . ' (message,category,filed,date,who) VALUES (?,?,0,NOW(),0)', true, [json_encode($args), 'fixturecensor']);
	return $args;
}
"""
# Words that find the _ which the filter puts where it masked, and would find it again and again.
MASKS = ['.', '..', '.*', '*.', '\\w', '\\S', 'a|_', 'a|__']
# Words that PHP can't read as a pattern, that stand for nothing at all, or that find the mask, each with what is said of it.
BROKEN = {'(': 'A ( needs a ) after it. Write \\( for the mark itself.', '(a': 'A ( needs a ) after it. Write \\( for the mark itself.', 'a)': 'A ) needs a ( before it. Write \\) for the mark itself.',
          'bad[': 'A [ needs a ] after it. Write \\[ for the mark itself.', '\\': 'A \\ needs a mark after it. Write \\\\ for the mark itself.', 'bad\\': 'A \\ needs a mark after it. Write \\\\ for the mark itself.',
          '+': 'A + needs a letter before it. Write \\+ for the mark itself.', '?': 'A ? needs a letter before it. Write \\? for the mark itself.', '*': 'A * stands for what comes before or after a word, so it needs letters beside it.',
          '**': 'A * stands for what comes before or after a word, so it needs letters beside it.', '(?<x': 'A ( needs a ) after it. Write \\( for the mark itself.', '(+a)': 'A + needs a letter before it. Write \\+ for the mark itself.',
          "x\\\\'y": "The filter can't read this. Write a \\ before each mark that is to stand for itself.", 'x?': 'This can stand for nothing at all. It needs a letter that has to be there.', 'x{0}': 'This can stand for nothing at all. It needs a letter that has to be there.',
          'ba\\Kd': "\\K can't be used in a word.", '\\K(': "\\K can't be used in a word.", '*im\\Kp*': "\\K can't be used in a word.",
          '|': 'This can stand for nothing at all. It needs a letter that has to be there.', 'x?*': 'This can stand for nothing at all. It needs a letter that has to be there.',
          **dict.fromkeys(MASKS, 'This finds what the filter has masked already, again and again. It needs a letter that has to be there.')}
ROW = re.compile(r"<li class='rz-srow rz-srow-in'>(.*?)</li>(?=<li class='rz-srow|</ul>)", re.S)
HEADS = re.compile(r"<div class='rz-shead'><h2>([^<]*)</h2>(?:<span>([^<]*)</span>)?</div>")
STATE = re.compile(r"<p class='rz-snote rz-snote-links'>(The filter is[^<]*)(?:<a href=\"([^\"]*)\">([^<]*)</a>)?</p>")
OFF = re.compile(r"<p class='rz-warnline'><b>(The filter is off[^<]*)</b> ([^<]*)(?: ?<a href=\"([^\"]*)\">([^<]*)</a>)?</p>")
TRIED = re.compile(r"<div class='rz-tried rz-swordtried' role='status'>(.*?)</div>", re.S)
UNUSED = re.compile(r"<div class='rz-sunread'><p class='rz-warnline'><b>([^<]*)</b> ([^<]*)</p><ul class='rz-srows'>(.*?)</ul></div>", re.S)

u, main, title, way, done, boxes, refusal = world.u, world.main, world.title, world.way, world.done, world.boxes, world.refusal


def flat(value):
    return ' '.join(text(value).split())


def listed(body):
    """A list's rows that are the way in: name, the line, the address, and "More"'s [(words, address)]."""
    found = []
    for inner in ROW.findall(main(body)):
        words = re.search(r"\A<a class='rz-srow-text' href=\"([^\"]*)\"><b>([^<]*)</b>(?:<small>([^<]*)</small>)?</a><div class='rz-srow-acts'><a class=\"button\" href=\"([^\"]*)\" aria-label=\"Edit: ([^\"]*)\">Edit</a>", inner)
        more = re.search(r"<details class='rz-smore'><summary class='button' aria-label=\"More: ([^\"]*)\">More</summary><div>(.*)</div></details></div>\Z", inner, re.S)
        assert words[1] == words[4] and words[5] == more[1], inner
        found.append({'name': u(words[2]), 'line': u(words[3]), 'at': u(words[1]), 'about': u(words[5]), 'more': [(label, u(address)) for address, label in re.findall(r'<form method="POST" action="([^"]*)">.*?<button [^>]*>([^<]*)</button></form>', more[2], re.S)]})
    assert len(found) == main(body).count("<li class='rz-srow rz-srow-in'"), 'a row the pattern does not read'
    return found


def mark(read):
    """`read` as a player reads it: each _ in it is a letter that is masked, by its place in the text."""
    return ''.join('#@%$!'[n % 5] if sign == '_' else sign for n, sign in enumerate(read))


class WordsEditorsHttpTests(staff.StaffPages, unittest.TestCase):
    at, whole, sent, save, saved, sign_in_hero, met, search = (world.WorldEditorsHttpTests.__dict__[name] for name in ('at', 'whole', 'sent', 'save', 'saved', 'hero', 'met', 'search'))

    @classmethod
    def setUpClass(cls):
        cls.extra, cls.shipped, cls.words = None, {}, []
        super().setUpClass()
        try:
            for login, held in ((KEEPER, 0), (HERO, 0), (FRIEND, 0)):
                cls.accounts[login] = cls.make_account(login, held, race='Human', specialty='MP', location='Degolburg')
            extra = ROOT / 'modules' / (FIXTURE + '.php')
            with extra.open('x') as out:
                out.write(CODE.replace('NAME', FIXTURE))
            cls.extra = extra
            cls.query("INSERT INTO modules (modulename,formalname,moduleauthor,category,description,filename,installdate,installedby,filemoddate,infokeys,active,version)"
                      " VALUES (?,'Words Fixture','Tests','Tests','',?,NOW(),'Tests',NOW(),'|name|',1,'1')", [FIXTURE, FIXTURE + '.php'])
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,'censor',?,50,'')", [FIXTURE, FIXTURE + '_dohook'])
            cls.shipped = {table: cls.table(table) for table in TABLES}
            cls.words = cls.query('SELECT words,type FROM nastywords ORDER BY type')
            cls.names = {int(row['acctid']): row for row in cls.query('SELECT acctid,name,title,ctitle,sex,dragonkills FROM accounts')}
            cls.lock = threading.Lock()
        except BaseException:
            cls.tearDownClass()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.extra is not None and cls.extra.exists():
                cls.extra.unlink()
            if cls.db is not None and cls.db.poll() is None:
                for table in ('module_hooks', 'modules'):
                    cls.query(f'DELETE FROM {table} WHERE modulename=?', [FIXTURE])
                cls.query("DELETE FROM gamelog WHERE category='fixturecensor'")
        finally:
            super().cleanup()

    @classmethod
    def table(cls, table):
        """A table's rows by their ID, every column."""
        return {int(row[TABLES[table]]): row for row in cls.query(f'SELECT * FROM {table} ORDER BY {TABLES[table]}')}

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.expected_errors = 0

    def tearDown(self):
        try:
            for table, was in self.shipped.items():
                now = self.table(table)
                for ident in [i for i, row in now.items() if was.get(i) != row]:
                    self.query(f'DELETE FROM {table} WHERE {TABLES[table]}=?', [ident])
                for ident in [i for i, row in was.items() if now.get(i) != row]:
                    self.query(f"INSERT INTO {table} ({','.join(was[ident])}) VALUES ({','.join('?' * len(was[ident]))})", list(was[ident].values()))
            if self.query('SELECT words,type FROM nastywords ORDER BY type') != self.words:
                self.query('DELETE FROM nastywords')
                for row in self.words:
                    self.query('INSERT INTO nastywords (words,type) VALUES (?,?)', [row['words'], row['type']])
            for row in self.names.values():
                self.query('UPDATE accounts SET name=?,title=?,ctitle=?,sex=?,dragonkills=? WHERE acctid=?', [row['name'], row['title'], row['ctitle'], row['sex'], row['dragonkills'], row['acctid']])
            self.setting('soap', 1)
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.startswith('[')]
            self.assertEqual(self.expected_errors, len(lines), lines[:5])

    # The way through ------------------------------------------------------------------------------------------------

    def hero(self, **fields):
        """The player's browser, with nothing begun (test_world_editors_http.py's, under this file's login)."""
        kept, world.HERO = world.HERO, HERO
        try:
            self.dying = self.sign_in_hero(**fields)
            return self.dying
        finally:
            world.HERO = kept

    def edit(self, table, ident, browser):
        return self.at(browser, f'titleedit.php?op=edit&id={ident}' if table == 'titles' else f'taunt.php?op=edit&tauntid={ident}')

    def new(self, table, browser):
        return self.at(browser, 'titleedit.php?op=add' if table == 'titles' else 'taunt.php?op=edit')

    def small(self, hops, status, said, page, at=None):
        """A refusal on the small page, with one way on: back to the list."""
        _, got, headers, body = hops[-1]
        self.assertEqual((status, 1), (got, len(hops)), text(body)[:500])
        self.assertEqual('no-store', headers['Cache-Control'])
        heading, message, address, label = staff.SMALL.search(body).groups()
        self.assertEqual(('Not Now', said, WAYS[page]), (u(heading), flat(message), flat(re.sub(r'<svg.*?</svg>', '', label, flags=re.S)).split('  ')[0]))
        self.assertEqual(at or {**LISTS, 'words': 'badword.php'}[page], re.sub(r'[?&]c=[0-9-]+\Z', '', u(address)))
        self.whole(body)

    def refused(self, hops, wrong, heading):
        """A refused save: 400, the page again, the line at the top with a link to each box, and why beside each."""
        self.assertEqual([400], [hop[1] for hop in hops], text(hops[-1][3])[:600])
        body = hops[-1][3]
        self.assertEqual('no-store', hops[-1][2]['Cache-Control'])
        there = boxes(body)
        self.assertEqual(wrong, {name: box['wrong'] for name, box in there.items() if box['wrong']})
        self.assertEqual((LOOK, [(there[name]['label'], name) for name in there if name in wrong]), refusal(body))
        self.assertEqual((None, heading), (done(body), title(body)))
        self.whole(body)
        return body

    def only(self, table, ident, **columns):
        """Of the two tables nothing is another than it was shipped but these columns of this row."""
        for name in TABLES:
            expected = dict(self.shipped[name])
            if name == table:
                expected[ident] = {**expected[ident], **{column: type(expected[ident][column])(value) for column, value in columns.items()}}
            now = self.table(name)
            self.assertEqual({i: r for i, r in expected.items() if now.get(i) != r}, {i: r for i, r in now.items() if expected.get(i) != r})

    def back(self, table, ident):
        row = self.shipped[table][ident]
        self.query(f"UPDATE {table} SET {','.join(f'{column}=?' for column in row)} WHERE {TABLES[table]}=?", [*row.values(), ident])

    def added(self, table):
        """The one row the table has gained, which it loses again."""
        now = self.table(table)
        [ident] = [i for i in now if i not in self.shipped[table]]
        self.assertEqual(self.shipped[table], {i: r for i, r in now.items() if i != ident})
        self.query(f'DELETE FROM {table} WHERE {TABLES[table]}=?', [ident])
        return now[ident]

    def press_delete(self, browser, table, ident, list_=None):
        """"Delete" under a row's "More": the question."""
        body = self.at(browser, list_ or LISTS[table])
        key = 'id' if table == 'titles' else 'tauntid'
        action, fields = self.sent(body, next(to for row in listed(body) for label, to in row['more'] if label == 'Delete' and re.search(rf'[?&]{key}={ident}(?:&|\Z)', to)))
        hops = self.follow(browser, action, fields)
        self.assertEqual([200], [hop[1] for hop in hops], text(hops[-1][3])[:500])
        self.whole(hops[-1][3])
        return hops[-1][3]

    # Titles and taunts as they are shipped --------------------------------------------------------------------------

    def test_every_shipped_title_and_taunt_opens_and_an_unchanged_save_writes_nothing(self):
        """Each one: its page, every box with what is stored, and "Save" with nothing changed, also by a staff member who didn't write it: a 303, no entry in
        a log, and afterwards the two tables the same in every row and column."""
        self.assertEqual((32, 26), tuple(len(self.shipped[table]) for table in TABLES))
        browser = self.sign_in()
        for table, rows in self.shipped.items():
            for ident, row in rows.items():
                with self.subTest(table=table, ident=ident):
                    body = self.edit(table, ident, browser)
                    _, fields = self.sent(body)
                    shows = {'dk': str(row['dk']), 'male': row['male'], 'female': row['female']} if table == 'titles' else {'taunt': row['taunt'], 'tauntid': str(ident)}
                    self.assertEqual(shows, {name: value for name, value in fields.items() if name not in ('csrf_token', 'action_token')})
                    self.assertEqual('One Taunt' if table == 'taunts' else row['male'] if row['male'] == row['female'] else f"{row['male']}, {row['female']}", title(body))
                    self.saved(self.save(browser, body), NOTHING, LISTS[table])
            self.assertEqual(rows, self.table(table))
        self.only('titles', 1)

    def test_a_box_writes_its_own_column_and_no_other(self):
        """One box changed at a time: that column, and with a taunt's words who wrote it. What a host keeps in `ref` stays."""
        browser = self.sign_in()
        for ident, box, value, said in ((1, 'dk', '40', 'Farmboy, Farmgirl'), (1, 'male', '`2Swineherd`0', 'Swineherd, Farmgirl'), (1, 'female', 'Farmboy', 'Farmboy'), (17, 'male', 'é' * 25, 'é' * 25 + ', Queen'), (32, 'dk', '0', 'God, Goddess'), (2, 'dk', '2147483647', 'Page')):
            with self.subTest(title=ident, box=box):
                self.query("UPDATE titles SET ref='a host''s' WHERE titleid=?", [ident])
                self.saved(self.save(browser, self.edit('titles', ident, browser), **{box: value}), f'Saved: {said}.', 'titleedit.php')
                self.only('titles', ident, ref="a host's", **{box: value})
                self.saved(self.save(browser, self.edit('titles', ident, browser)), NOTHING, 'titleedit.php')
                self.only('titles', ident, ref="a host's", **{box: value})
                self.back('titles', ident)
        for value, said in (('%w loses.', '%w loses.'), ('`5"`6Zoë\'s "100%%" <i>end</i>,`5" says %W.\r\nTwice.', '"Zoë\'s "100%%" <i>end</i>," says %W...'), ('`$' + 'W ' * 400 + '{badguy}', 'W W W W W W W W W W W W W W W W W W W W...')):
            self.saved(self.save(browser, self.edit('taunts', 2, browser), taunt=value), 'Saved: ' + said, 'taunt.php')
            self.only('taunts', 2, taunt=value.replace('\r\n', '\n'), editor=STAFF)
            # The same words again leave who wrote them.
            self.query("UPDATE taunts SET editor='joe' WHERE tauntid=2")
            self.saved(self.save(browser, self.edit('taunts', 2, browser)), NOTHING, 'taunt.php')
            self.only('taunts', 2, taunt=value.replace('\r\n', '\n'), editor='joe')
            self.back('taunts', 2)
        # A line break that was stored as a browser sent it is no change, and neither are words that nobody is named for.
        self.query("UPDATE taunts SET taunt='One.\r\nTwo.',editor=NULL WHERE tauntid=3")
        before = self.table('taunts')
        self.saved(self.save(browser, self.edit('taunts', 3, browser)), NOTHING, 'taunt.php')
        self.assertEqual(before, self.table('taunts'))

    def test_a_new_title_and_a_new_taunt(self):
        browser = self.sign_in()
        body = self.new('titles', browser)
        self.assertEqual(('A New Title', ('titleedit.php', 'Titles')), (title(body), way(body)))
        self.assertEqual({'dk': '0', 'male': '', 'female': ''}, {name: value for name, value in self.sent(body)[1].items() if name in ('dk', 'male', 'female')})
        there = boxes(body)
        self.assertEqual(['Dragon kills', 'For a man', 'For a woman'], [box['label'] for box in there.values()])
        self.assertTrue(all(box['help'] for box in there.values()))
        self.saved(self.save(browser, body, dk='7', male='`#Zoë <b>"x"</b>', female="O'Reilly"), 'Added: Zoë <b>"x"</b>, O\'Reilly.', 'titleedit.php')
        row = self.added('titles')
        self.assertEqual((7, '', '`#Zoë <b>"x"</b>', "O'Reilly"), (int(row['dk']), row['ref'], row['male'], row['female']))
        self.saved(self.save(browser, self.new('titles', browser), male='Same', female='Same'), 'Added: Same.', 'titleedit.php')
        self.added('titles')
        body = self.new('taunts', browser)
        self.assertEqual(('A New Taunt', ('taunt.php', 'Taunts'), '', False), (title(body), way(body), self.sent(body)[1]['taunt'], 'How It Reads' in body))
        [box] = boxes(body).values()
        self.assertEqual(('The words', True), (box['label'], bool(box['help'])))
        self.saved(self.save(browser, body, taunt='%W has "it".'), 'Added: %W has "it".', 'taunt.php')
        row = self.added('taunts')
        self.assertEqual(('%W has "it".', STAFF), (row['taunt'], row['editor']))
        # The same form twice adds one.
        address, fields = self.sent(self.new('taunts', browser))
        fields['taunt'] = 'Once.'
        self.assertEqual(303, browser.request(address, fields)[0])
        self.small(self.follow(browser, address, fields), 409, EXPIRED, 'taunts')
        self.added('taunts')

    # What is refused ------------------------------------------------------------------------------------------------

    def test_every_refusal_beside_its_box_one_and_all_at_once(self):
        """What can't be saved, on a new one and on a stored one: why beside the box, everything typed kept, the form's token still good, and nothing stored."""
        browser = self.sign_in()
        cases = {'titles': [({'dk': value}, {'title-dk': WHOLE}) for value in ('-1', '-5', '', 'two', '1.5', '1,000', ' 3', '٣')] + [({'dk': '2147483648'}, {'title-dk': 'Use a whole number from 0 to 2147483647, with no commas.'})]
                 + [({box: value}, {f'title-{box}': WORDLESS}) for box in ('male', 'female') for value in ('', '   ', '`4`0', '`4 \u00a0`0', '\u200b')]
                 + [({'male': 'W' * 26}, {'title-male': 'Too long. It holds 25 letters, and this has 26.'}), ({'female': '`4' + 'é' * 24}, {'title-female': 'Too long. It holds 25 letters, and this has 26.'}),
                    ({'dk': '-5', 'male': '', 'female': 'W' * 1200}, {'title-dk': WHOLE, 'title-male': WORDLESS, 'title-female': 'Too long. It holds 25 letters, and this has 1,200.'})],
                 'taunts': [({'taunt': value}, {'taunt-text': WORDLESS}) for value in ('', ' \r\n ', '`5`0', '`n')]
                 + [({'taunt': value}, {'taunt-text': PERCENT}) for value in ('100% sure, says %w.', '%', '%q', '5%% or 5% of %w', '`4%W, %')]
                 + [({'taunt': '%w' + 'W' * 65534}, {'taunt-text': 'Too long. It holds 65,535 bytes, and this has 65,536.'}), ({'taunt': 'é' * 32768}, {'taunt-text': 'Too long. It holds 65,535 bytes, and this has 65,536.'})]}
        for table, tries in cases.items():
            good = {'dk': '3', 'male': 'Good', 'female': 'Better'} if table == 'titles' else {'taunt': '%W is good.'}
            new, there = ('A New Title', 'Farmboy, Farmgirl') if table == 'titles' else ('A New Taunt', 'One Taunt')
            for typed, wrong in tries:
                with self.subTest(table=table, typed=str(typed)[:60]):
                    for open_it, heading in ((lambda: self.new(table, browser), new), (lambda: self.edit(table, 1, browser), there)):
                        body = open_it()
                        fields = {**good, **typed}
                        again = self.refused(self.save(browser, body, **fields), wrong, heading)
                        kept = self.sent(again)[1]
                        self.assertEqual({name: value.replace('\r\n', '\n') for name, value in fields.items()}, {name: kept[name] for name in fields})
                        self.assertEqual(self.sent(body)[1]['action_token'], kept['action_token'])
                    self.assertEqual(self.shipped[table], self.table(table))
            # Bytes that are no text: a row of question marks in their place, and the same answer. The page that was refused can be put right.
            for open_it, heading in ((lambda: self.new(table, browser), new), (lambda: self.edit(table, 1, browser), there)):
                body = open_it()
                name, ident = ('male', 'title-male') if table == 'titles' else ('taunt', 'taunt-text')
                for bad in (b'\xff\xfe', 'a\0b'):
                    again = self.refused(self.save(browser, body, **{**good, name: bad}), {ident: UNREAD}, heading)
                self.assertEqual([303, 200], [hop[1] for hop in self.save(browser, again, **good)])
            self.assertEqual({**self.shipped[table][1], **good, **({'dk': type(self.shipped['titles'][1]['dk'])(3)} if table == 'titles' else {'editor': STAFF})}, self.table(table)[1])
            self.back(table, 1)
            self.added(table)

    def test_a_row_changed_meanwhile_keeps_what_was_typed(self):
        """409, the page with everything typed and a fresh token, a line on top, and beside each box that differs what is stored now; "Save" again puts it in."""
        browser = self.sign_in()
        cases = {'titles': ({'male': 'Mine'}, [("male='Theirs'", {'title-male': 'Theirs'}, 'Theirs, Farmgirl'), ("dk=9", {'title-dk': '9', 'title-male': 'Farmboy'}, 'Farmboy, Farmgirl'), ("male='Mine'", {}, 'Mine, Farmgirl'),
                                                ("dk=9,male='`4',female='<i>x</i>'", {'title-dk': '9', 'title-male': '`4', 'title-female': '<i>x</i>'}, 'No name, <i>x</i>'), ("ref='x'", {'title-male': 'Farmboy'}, 'Farmboy, Farmgirl')]),
                 'taunts': ({'taunt': 'Mine, %w.'}, [("taunt='Theirs'", {'taunt-text': 'Theirs'}, 'One Taunt'), ("editor='Somebody'", {'taunt-text': self.shipped['taunts'][1]['taunt']}, 'One Taunt'), ("taunt='Mine, %w.',editor='x'", {}, 'One Taunt'),
                                                     ("taunt=NULL", {'taunt-text': 'nothing'}, 'One Taunt')])}
        for table, (typed, changes) in cases.items():
            for change, beside, heading in changes:
                with self.subTest(table=table, change=change):
                    body = self.edit(table, 1, browser)
                    mine = {**self.sent(body)[1], **typed}
                    self.query(f'UPDATE {table} SET {change} WHERE {TABLES[table]}=1')
                    there = self.table(table)
                    hops = self.save(browser, body, **typed)
                    self.assertEqual(([409], 'no-store'), ([hop[1] for hop in hops], hops[-1][2]['Cache-Control']))
                    again = hops[-1][3]
                    self.whole(again)
                    self.assertEqual(there, self.table(table))
                    now = boxes(again)
                    self.assertEqual(({name: 'Stored now: ' + words for name, words in beside.items()}, heading), ({name: box['why'] for name, box in now.items() if box['why']}, title(again)))
                    self.assertEqual((MEANWHILE, [(now[name]['label'], name) for name in now if name in beside]) if beside else (SAME, []), refusal(again))
                    fields = self.sent(again)[1]
                    self.assertEqual({**mine, 'action_token': fields['action_token']}, fields)
                    self.assertNotEqual(mine['action_token'], fields['action_token'])
                    self.assertEqual([303, 200], [hop[1] for hop in self.save(browser, again)])
                    stored = self.table(table)[1]
                    self.assertEqual({k: v for k, v in mine.items() if k in stored and k != 'tauntid'}, {k: str(stored[k]) for k in mine if k in stored and k != 'tauntid'})
                    if table == 'taunts':
                        self.assertEqual(STAFF if beside else 'x', stored['editor'])
                    self.back(table, 1)
        # A value that can't be saved does not hide the change: first why, then what is stored now.
        body = self.edit('titles', 1, browser)
        self.query("UPDATE titles SET female='Theirs' WHERE titleid=1")
        body = self.refused(self.save(browser, body, male=''), {'title-male': WORDLESS}, 'Farmboy, Theirs')
        hops = self.save(browser, body, male='Mine')
        self.assertEqual(409, hops[-1][1])
        self.assertEqual({'title-male': 'Stored now: Farmboy', 'title-female': 'Stored now: Theirs'}, {name: box['why'] for name, box in boxes(hops[-1][3]).items() if box['why']})

    def test_a_form_that_is_used_missing_or_somebody_elses(self):
        """Twice, twice at once, without a token, with another's, and after a sign-out: the small page with the way back to the list, and one write."""
        browser = self.sign_in()
        for table, box in (('titles', 'male'), ('taunts', 'taunt')):
            for open_it in (lambda: self.edit(table, 1, browser), lambda: self.new(table, browser)):
                with self.subTest(table=table, form=title(open_it())):
                    change = {'male': 'Twice', 'female': 'Twice'} if table == 'titles' else {'taunt': 'Twice'}
                    address, fields = self.sent(open_it())
                    fields.update(change)
                    self.assertEqual(303, browser.request(address, fields)[0])
                    before = self.table(table)
                    self.small(self.follow(browser, address, fields), 409, EXPIRED, table)
                    self.assertEqual(before, self.table(table))
                    address, fields = self.sent(open_it())
                    fields.update({name: 'At once' for name in change})
                    with ThreadPoolExecutor(2) as pool:
                        answers = sorted(pool.map(lambda _: browser.request(address, fields)[0], range(2)))
                    self.assertIn(answers, ([303, 409], [302, 303]))
                    self.assertLessEqual(len(self.table(table)) - len(before), 1)
                    before = self.table(table)
                    for token in ('f' * 64, '', None):
                        address, fields = self.sent(open_it())
                        fields.update({name: 'Forged' for name in change}, action_token=token)
                        self.small(self.follow(browser, address, {name: value for name, value in fields.items() if value is not None}), 409, EXPIRED, table)
                    self.assertEqual(before, self.table(table))
            other = self.sign_in(OTHER)
            address, theirs = self.sent(self.edit(table, 1, other))
            _, mine = self.sent(self.edit(table, 1, browser))
            self.small(self.follow(browser, address, {**theirs, 'csrf_token': mine['csrf_token'], box: 'Theirs'}), 409, EXPIRED, table)
            for change in ({'csrf_token': '0' * 64}, {'csrf_token': ''}):
                address, fields = self.sent(self.edit(table, 1, browser))
                self.assertEqual(403, self.follow(browser, address, {**fields, **change, box: 'Forged'})[-1][1])
            address, fields = self.sent(self.edit(table, 1, browser))
            new = self.sign_in()
            with self.lock:
                self.allow(address)
            self.assertEqual(403, self.follow(new, address, {**fields, box: 'After'})[-1][1])
            self.assertNotEqual(address, self.follow(browser, address, {**fields, box: 'After'})[-1][0])
            self.assertEqual([], [row for row in self.table(table).values() if row[box] in ('Forged', 'Theirs', 'After')])
            browser = new

    def test_what_is_gone_what_is_not_there_and_a_failure(self):
        """404 for a row that is gone, 400 for an address and a field there is not, 405 for a GET where a form is needed, 500 with one entry in the log: the
        small page with the way back to the list."""
        browser = self.sign_in()
        for table, key, box, delete in (('titles', 'id', 'male', 'delete'), ('taunts', 'tauntid', 'taunt', 'del')):
            script = LISTS[table]
            with self.subTest(table=table):
                self.small(self.open(browser, f'{script}?op=edit&{key}=99999'), 404, GONE, table)
                bad = [f'{script}?op=nonsense', f'{script}?op[]=edit', f'{script}?op=edit&{key}=-1', f'{script}?op=edit&{key}=1x', f'{script}?op={delete}', f'{script}?op=edit&{key}=4294967296'] + ([f'{script}?op=edit', f'{script}?op=edit&id=0'] if table == 'titles' else [f'{script}?q[]=x', f'{script}?q=%FF'])
                for address in bad:
                    self.small(self.open(browser, address), 400, ADDRESS, table)
                for address in (f'{script}?op=save&{key}=1', f'{script}?op={delete}&{key}=1'):
                    self.small(self.open(browser, address), 405, BUTTONS, table)
                for name, value in (('ref', 'x'), ('editor', 'Me'), ('titleid', '1'), ('showFormTabIndex', '1'), ('5', 'x')):
                    address, fields = self.sent(self.edit(table, 1, browser))
                    self.small(self.follow(browser, address, {**fields, name: value, box: 'Forged'}), 400, TAKEN, table)
                address, fields = self.sent(self.edit(table, 1, browser))
                self.small(self.follow(browser, address, {name: value for name, value in fields.items() if name != box}), 400, TAKEN, table)
                address, fields = self.sent(self.edit(table, 1, browser))
                fields[box + '[]'] = fields.pop(box)
                self.small(self.follow(browser, address, fields), 400, TAKEN, table)
                self.assertEqual(self.shipped[table], self.table(table))
                self.query(f"ALTER TABLE {table} ADD CONSTRAINT words_fixture CHECK ({box}<>'Refused')")
                try:
                    for body in (self.edit(table, 1, browser), self.new(table, browser)):
                        address, fields = self.sent(body)
                        with self.lock:
                            self.allow(address)
                        self.small(self.follow(browser, address, {**fields, 'female': 'Refused', box: 'Refused'} if table == 'titles' else {**fields, box: 'Refused'}), 500, WRONG, table)
                        self.expected_errors += 1
                        self.assertEqual(self.shipped[table], self.table(table))
                finally:
                    self.query(f'ALTER TABLE {table} DROP CONSTRAINT words_fixture')
                # Gone while its page, or its question, was open.
                body = self.edit(table, 1, browser)
                question = self.press_delete(browser, table, 1)
                self.query(f'DELETE FROM {table} WHERE {TABLES[table]}=1')
                for part, form in ((None, body), (f'op={delete}', question)):
                    address, fields = self.sent(form, part or 'op=save')
                    with self.lock:
                        self.allow(address)
                    self.small(self.follow(browser, address, {**fields, **({box: 'Gone'} if part is None else {})}), 404, GONE, table)

    # Deleting -------------------------------------------------------------------------------------------------------

    def test_a_delete_asks_and_ends_in_the_list(self):
        """The shared question with its lines and Cancel, then a 303 to the list with one line; what changed since, a second press and another answer are refused."""
        browser = self.sign_in()
        for table, ident, asks, thing, line, button, gone in (
                ('titles', 4, 'Delete Gladiator, Gladiatrix?', '3 dragon kills', 'It is deleted for good. Players who hold it keep it until their title next changes; from then on the game picks among the titles left.', 'Delete the title', 'Deleted: Gladiator, Gladiatrix.'),
                ('taunts', 1, 'Delete This Taunt?', '"Just wait for my revenge, %W. It will be swift!" %w declares.', 'It is deleted for good: the monsters no longer say it when they kill a player.', 'Delete the taunt', 'Deleted: "Just wait for my revenge, %W. It will...')):
            with self.subTest(table=table):
                body = self.press_delete(browser, table, ident)
                card = staff.QUESTION.search(body)[1]
                self.assertEqual((asks, thing), (u(re.search(r"<h2 id='rz-staff-question-title'>(.*?)</h2>", card)[1]), u(re.search(r"<p class='rz-ask-name'><strong>(.*?)</strong></p>", card)[1])))
                self.assertIn(line, flat(card))
                self.assertIn(f'>{button}</button>', card)
                self.assertIn(f'<a class=\'button\' href="{LISTS[table]}">Cancel</a>', card)
                self.assertEqual((LISTS[table], title(self.at(browser, LISTS[table]))), way(self.press_delete(browser, table, ident)))
                self.assertEqual(self.shipped[table], self.table(table))
                part = 'op=delete' if table == 'titles' else 'op=del'
                action, fields = self.sent(self.press_delete(browser, table, ident), part)
                self.assertEqual(400, self.follow(browser, action, {**fields, 'confirmed': '2'})[-1][1])
                action, fields = self.sent(self.press_delete(browser, table, ident), part)
                self.query(f"UPDATE {table} SET {'female' if table == 'titles' else 'editor'}='Meanwhile' WHERE {TABLES[table]}=?", [ident])
                self.small(self.follow(browser, action, fields), 409, EXPIRED, table)
                self.back(table, ident)
                action, fields = self.sent(self.press_delete(browser, table, ident), part)
                self.saved(self.follow(browser, action, fields), gone, LISTS[table])
                self.assertEqual({i: r for i, r in self.shipped[table].items() if i != ident}, self.table(table))
                with self.lock:
                    self.allow(action)
                self.small(self.follow(browser, action, fields), 404, GONE, table)

    def test_the_only_title_for_its_number_says_who_gets_what_then(self):
        browser = self.sign_in()
        self.query("INSERT INTO titles (dk,ref,male,female) VALUES (5,'','Second','Second'),(40,'','High','High')")
        ident = {row['male']: i for i, row in self.table('titles').items()}
        for name, said in (('Squire', 'It is the only title for 2 dragon kills. From then on players with that many get the nearest one below, for 1 dragon kill: Page.'), ('Page', 'It is the only title for 1 dragon kill. From then on players with that many get the nearest one below, for no dragon kills: Farmboy, Farmgirl.'),
                           ('Sir', 'It is the only title for 6 dragon kills. From then on players with that many get one of the 2 nearest below, for 5 dragon kills.'), ('High', 'It is the only title for 40 dragon kills. From then on players with that many get the nearest one below, for 31 dragon kills: God, Goddess.'),
                           ('Second', None), ('Farmboy', 'It is the only title for no dragon kills. ' + GOD[1])):
            with self.subTest(title=name):
                card = flat(staff.QUESTION.search(self.press_delete(browser, 'titles', ident[name]))[1])
                self.assertEqual(said is not None, 'It is the only title' in card)
                self.assertIn(said or 'from then on the game picks among the titles left.', card)
        action, fields = self.sent(self.press_delete(browser, 'titles', 1), 'op=delete')
        body = self.saved(self.follow(browser, action, fields), 'Deleted: Farmboy, Farmgirl.', 'titleedit.php')
        self.assertEqual([GOD], [(u(so), u(then)) for _, so, then in staff.WARNING.findall(body)])

    # The lists ------------------------------------------------------------------------------------------------------

    def test_titles_as_a_list(self):
        """A row for each by dragon kills, the help, the warning while there is none for no dragon kills, and "Put Them Right"."""
        browser = self.sign_in()
        body = self.at(browser, 'titleedit.php')
        kills = lambda n: {0: 'No dragon kills', 1: '1 dragon kill'}.get(n, f'{n:,} dragon kills')
        rows = lambda: [{'name': name, 'line': kills(int(row['dk'])), 'at': f'titleedit.php?op=edit&id={i}', 'about': name, 'more': [('Delete', f'titleedit.php?op=delete&id={i}')]}
                        for i, row in sorted(self.table('titles').items(), key=lambda pair: (int(pair[1]['dk']), pair[0])) for name in [row['male'] if row['male'] == row['female'] else f"{row['male']}, {row['female']}"]]
        self.assertEqual(rows(), listed(body))
        self.assertEqual(('Titles', [], [('Put Them Right', '')]), (title(body), staff.WARNING.findall(body), HEADS.findall(main(body))))
        self.assertIn('Where several titles are for the same number of dragon kills, a player gets one of them, picked at random. A number without a title takes the nearest one below it.', flat(main(body)))
        self.assertRegex(body, r'<a class="button rz-button-primary rz-titleact" href="titleedit\.php\?op=add">Add One</a>')
        self.assertIn('<b>Give every player their title again</b><small>Anyone whose title doesn&#039;t fit their kills gets one that does. Custom titles stay.</small>', body)
        self.assertIn('<a class="button" href="titleedit.php?op=reset" aria-label="Give: Give every player their title again">Give</a>', body)
        self.assertNotIn('This page', body)
        self.assertNotIn('<table', main(body))
        self.query("INSERT INTO titles (dk,ref,male,female) VALUES (2,'','Aaa','Aaa'),(1234,'','Later','Later'),(1,'','Later','Later')")
        self.assertEqual(rows(), listed(self.at(browser, 'titleedit.php')))
        self.query('DELETE FROM titles WHERE dk=0')
        self.assertEqual([GOD], [(u(so), u(then)) for _, so, then in staff.WARNING.findall(self.at(browser, 'titleedit.php'))])
        # One for fewer kills than none, which could be saved until this task, is no new player's, but "Give" gives it.
        self.query("INSERT INTO titles (dk,ref,male,female) VALUES (-5,'','Under','Under')")
        body = self.at(browser, 'titleedit.php')
        self.assertEqual(([(GOD[0], GOD[1].split(' "')[0])], '-5 dragon kills'), ([(u(so), u(then)) for _, so, then in staff.WARNING.findall(body)], listed(body)[0]['line']))
        self.query('DELETE FROM titles')
        body = self.at(browser, 'titleedit.php')
        self.assertEqual(([], 1), (listed(body), len(staff.WARNING.findall(body))))

    def test_taunts_as_a_list_and_the_find(self):
        """A row for each by its number, the words as they are stored without their colors; the find looks in the words alone, and % and _ stand for themselves."""
        browser = self.sign_in()
        self.query("INSERT INTO taunts (taunt,editor) VALUES ('Zoë''s 100%%_`bsure`b,`n says <b>%W</b>.',''),('Bluspring''s own \\\\ word|',NULL),(NULL,'`$Red`0 <i>'),('`5`0','')")
        plain = lambda value: ' '.join(re.sub(r'`.', '', (value or '').replace('`n', ' ')).split()) or 'No words'
        rows = {i: {'name': plain(row['taunt']), 'line': '' if not row['editor'] else 'By ' + plain(row['editor']), 'at': f'taunt.php?op=edit&tauntid={i}'} for i, row in self.table('taunts').items()}
        body = self.at(browser, 'taunt.php')
        self.assertEqual(list(rows.values()), [{key: row[key] for key in ('name', 'line', 'at')} for row in listed(body)])
        self.assertEqual([[('Delete', f'taunt.php?op=del&tauntid={i}')] for i in rows], [row['more'] for row in listed(body)])
        self.assertTrue(all(len(row['about']) <= 43 and row['name'].startswith(row['about'].removesuffix('...')) for row in listed(body)))
        self.assertIn('What a monster says over a dead player. It goes in the news.', flat(main(body)))
        self.assertRegex(body, r'<a class="button rz-button-primary rz-titleact" href="taunt\.php\?op=edit">Add One</a>')
        self.assertNotIn('This page', body)
        [fold] = staff.FOLD.findall(main(body))
        self.assertEqual(('', 'Words That Stand for Others', '%w is the player, %x their weapon'), tuple(map(u, fold[:3])))
        self.assertEqual(['%w', '%x', '%a', '%s', '%o', '%p', '%W', '%X'], [u(code) for code in re.findall(r'<dt><code>([^<]*)</code></dt>', fold[3])])
        for q in ('revenge', 'REVENGE', "that's what", '%', '_', '%W', '100%%_', '\\', '|', '"', '<b>', 'zoë', 'bluspring', 'nothing of the kind', '%w%'):
            with self.subTest(q=q):
                fits = [i for i, row in rows.items() if self.table('taunts')[i]['taunt'] and q.lower() in row['name'].lower()]
                self.at(browser, 'taunt.php')
                address = 'taunt.php?q=' + urllib.parse.quote(q, safe='~')
                hops = self.follow(browser, 'taunt.php?op=search', {'q': f' {q} '})
                self.assertEqual([('taunt.php?op=search', 303), (address, 200)], [hop[:2] for hop in hops])
                body = hops[-1][3]
                self.assertEqual([f'taunt.php?op=edit&tauntid={i}&q=' + urllib.parse.quote(q, safe='~') for i in fits], [row['at'] for row in listed(body)])
                self.assertIn({0: f'No taunt has "{q}" in it.', 1: f'1 taunt has "{q}" in it.'}.get(len(fits), f'{len(fits)} taunts have "{q}" in them.'), [u(note) for note in re.findall(r"<p class='rz-snote'>([^<]*)</p>", main(body))])
                self.assertIn(f'value="{html.escape(q).replace("&#x27;", "&#039;")}"', body)
                self.assertIn('<a class="button" href="taunt.php">Clear</a>', body)
        # The way back from one that was found, from its question and after its delete is the find as it was.
        address = 'taunt.php?q=revenge'
        found = listed(self.at(browser, address))[0]
        self.assertEqual((address, 'Taunts'), way(self.at(browser, found['at'])))
        question = self.press_delete(browser, 'taunts', 1, address)
        self.assertEqual((address, 'Taunts'), way(question))
        action, fields = self.sent(question, 'op=del')
        self.saved(self.follow(browser, action, fields), 'Deleted: "Just wait for my revenge, %W. It will...', address)
        self.saved(self.save(browser, self.at(browser, 'taunt.php?op=edit&tauntid=2&q=joe'), taunt='New.'), 'Saved: New.', 'taunt.php')
        # Nothing typed is every taunt, and so is an old address.
        self.at(browser, 'taunt.php')
        self.assertEqual([303, 200], [hop[1] for hop in self.follow(browser, 'taunt.php?op=search', {'q': '  '})])
        self.assertEqual(len(rows) - 1, len(listed(self.at(browser, 'taunt.php?c=1-123'))))
        self.assertLess(len(self.follow(browser, 'taunt.php?op=search', {'q': 'W' * 5000})[-1][0]), 200)
        self.query('DELETE FROM taunts')
        self.assertIn('There are no taunts.', flat(main(self.at(browser, 'taunt.php'))))

    def test_how_a_taunt_reads(self):
        """Against the made-up monster, with the one who reads it for the player, in its colors; one stored with a stray % says why it can't be shown."""
        browser = self.sign_in()
        read = lambda body: [' '.join(u(re.sub(r'<[^>]*>', '', part)).split()) for part in re.findall(r"<div class='rz-tried rz-sreads'><p><b>How It Reads</b></p><p>(.*?)</p></div>", main(body), re.S)]
        weapon = self.query('SELECT weapon,armor FROM accounts WHERE acctid=?', [self.accounts[STAFF]])[0]
        for taunt, reads in ((None, f'"Just wait for my revenge, Baron Munchausen. It will be swift!" Farmboy {STAFF} declares.'), ('100%% of {badguy}: {creatureweapon}, %X, %x, %a, %s, %o, %p.', f"100% of Baron Munchausen: Bad Puns, Bad Puns, {weapon['weapon']}, {weapon['armor']}, him, he, his."),
                             ('`c<b>`4Red`0</b>', '<b>Red</b>')):
            if taunt:
                self.query('UPDATE taunts SET taunt=? WHERE tauntid=1', [taunt])
            self.assertEqual([reads], read(self.edit('taunts', 1, browser)))
        self.query("UPDATE taunts SET taunt='100% sure, %w' WHERE tauntid=1")
        body = self.edit('taunts', 1, browser)
        self.assertEqual(([], [("How it reads can't be shown.", 'A % in it is no part of a code. Write it twice, %%.')]), (read(body), [(u(so), u(then)) for _, so, then in staff.WARNING.findall(body)]))
        self.assertEqual('100% sure, %w', self.sent(body)[1]['taunt'])
        body = self.refused(self.save(browser, body), {'taunt-text': PERCENT}, 'One Taunt')
        self.assertEqual([], staff.WARNING.findall(body))
        self.saved(self.save(browser, body, taunt='100%% sure, %w'), 'Saved: 100%% sure, %w', 'taunt.php')

    def test_words_with_color_codes_and_markup_are_text(self):
        browser = self.sign_in()
        plain = '<b onclick="x">R & "b"</b>'
        self.query('UPDATE titles SET male=?,female=? WHERE titleid=1', ['<b x="y">`$R`0 & "</b>', '{x}`4'])
        self.query('UPDATE taunts SET taunt=?,editor=? WHERE tauntid=1', [MARKUP + ' {x}', '<i>`4Me'])
        row = listed(self.at(browser, 'titleedit.php'))[0]
        self.assertEqual('<b x="y">R & "</b>, {x}', row['name'])
        body = self.edit('titles', 1, browser)
        self.assertEqual('<b x="y">R & "</b>, {x}', title(body))
        self.saved(self.save(browser, body), NOTHING, 'titleedit.php')
        self.assertIn('Delete <b x="y">R & "</b>, {x}?', u(re.search(r"<h2 id='rz-staff-question-title'>(.*?)</h2>", self.press_delete(browser, 'titles', 1))[1]))
        row = listed(self.at(browser, 'taunt.php'))[0]
        self.assertEqual((plain + ' {x}', 'By <i>Me'), (row['name'], row['line']))
        self.saved(self.save(browser, self.edit('taunts', 1, browser)), NOTHING, 'taunt.php')
        action, fields = self.sent(self.press_delete(browser, 'taunts', 1), 'op=del')
        self.saved(self.follow(browser, action, fields), f'Deleted: {plain} {{x}}', 'taunt.php')

    # "Give" ---------------------------------------------------------------------------------------------------------

    def give(self, browser, body=None):
        """"Give", its question, and the button: the page after it."""
        body = body or self.at(browser, 'titleedit.php?op=reset')
        action, fields = self.sent(body, 'op=reset')
        hops = self.follow(browser, action, fields)
        self.assertEqual([200], [hop[1] for hop in hops], text(hops[-1][3])[:500])
        self.whole(hops[-1][3])
        self.assertEqual(('Titles', ('titleedit.php', 'Titles')), (title(hops[-1][3]), way(hops[-1][3])))
        return hops[-1][3]

    def given(self, body):
        """What the page says: its headings, its notes, and its rows (name, line)."""
        return ([name for name, _ in HEADS.findall(main(body))], [u(note) for note in re.findall(r"<p class='rz-snote'>([^<]*)</p>", main(body))],
                [(u(name), u(line)) for name, line in re.findall(r"<li class='rz-srow'><div class='rz-srow-text'><b>([^<]*)</b>(?:<small>([^<]*)</small>)?</div></li>", main(body))])

    def fits(self):
        """Every account with a title that fits its kills, in its name."""
        self.query("UPDATE accounts SET ctitle='',dragonkills=0,title=IF(sex,'Farmgirl','Farmboy')")
        self.query("UPDATE accounts SET name=CONCAT(title,' ',login)")

    def test_give_asks_first_with_its_words_whole(self):
        browser = self.sign_in()
        self.fits()
        body = self.at(browser, 'titleedit.php?op=reset')
        card = staff.QUESTION.search(body)[1]
        self.assertEqual('Give Every Player the Title of Their Dragon Kills?', u(re.search(r"<h2 id='rz-staff-question-title'>(.*?)</h2>", card)[1]))
        self.assertIn('Every account whose title is not one of the titles for its number of dragon kills gets one of those titles, chosen at random, and its name is rebuilt around it. A custom title stays in the name. Accounts whose title already fits are not changed.', flat(card))
        self.assertIn('>Give players the titles of their dragon kills</button>', card)
        self.assertIn('<a class=\'button\' href="titleedit.php">Cancel</a>', card)
        self.query("UPDATE accounts SET title='Nobody' WHERE acctid=?", [self.accounts[HERO]])
        rows = lambda: self.query('SELECT acctid,name,title,ctitle FROM accounts ORDER BY acctid')
        before = rows()
        # A press without the answer asks again; another answer, a used form and one with another field change nothing.
        action, fields = self.sent(body, 'op=reset')
        del fields['confirmed']
        hops = self.follow(browser, action, fields)
        self.assertEqual((200, True), (hops[-1][1], 'rz-staff-question' in hops[-1][3]))
        action, fields = self.sent(hops[-1][3], 'op=reset')
        self.assertEqual(400, self.follow(browser, action, {**fields, 'confirmed': '2'})[-1][1])
        with self.lock:
            self.allow(action)
        self.small(self.follow(browser, action, fields), 409, EXPIRED, 'titles')
        action, fields = self.sent(self.at(browser, 'titleedit.php?op=reset'), 'op=reset')
        self.small(self.follow(browser, action, {**fields, 'all': '1'}), 400, TAKEN, 'titles')
        body = self.at(browser, 'titleedit.php?op=reset')
        self.query("UPDATE titles SET male='Meanwhile' WHERE titleid=9")
        self.small(self.follow(browser, *self.sent(body, 'op=reset')), 409, EXPIRED, 'titles')
        self.assertEqual(before, rows())

    def test_give_with_nobody_one_and_a_custom_title(self):
        browser = self.sign_in()
        self.fits()
        everybody = lambda: {int(row['acctid']): row for row in self.query('SELECT acctid,name,title,ctitle FROM accounts')}
        before = everybody()
        self.assertEqual((['No Title Changed'], ["Everybody's title fits their dragon kills."], []), self.given(self.give(browser)))
        self.assertEqual(before, everybody())
        hero, friend = self.accounts[HERO], self.accounts[FRIEND]
        self.query("UPDATE accounts SET dragonkills=2,title='King',name='King `4Zoë <b>',sex=0 WHERE acctid=?", [hero])
        self.assertEqual((['1 Title Changed'], [], [('Squire Zoë <b>', 'Was King Zoë <b>. Now Squire, for a man with 2 dragon kills.')]), self.given(self.give(browser)))
        self.assertEqual(('Squire `4Zoë <b>`0', 'Squire'), tuple(self.query('SELECT name,title FROM accounts WHERE acctid=?', [hero])[0].values()))
        # A custom title stays in the name; a title that is hers alone fits a woman; the staff member's own is changed as anyone's.
        self.query("UPDATE accounts SET dragonkills=1,title='King',ctitle='The Great',name='The Great Hero' WHERE acctid=?", [hero])
        self.query("UPDATE accounts SET dragonkills=0,title='Farmboy',name='Farmboy Ann',sex=1 WHERE acctid=?", [friend])
        self.query("UPDATE accounts SET dragonkills=0,title='Emperor',name=CONCAT('Emperor ',login) WHERE acctid=?", [self.accounts[STAFF]])
        browser = self.sign_in()
        heads, notes, rows = self.given(self.give(browser))
        self.assertEqual((['3 Titles Changed'], []), (heads, notes))
        self.assertEqual({('The Great Hero', 'The name is as it was. Now Page, for a man with 1 dragon kill.'), ('Farmgirl Ann', 'Was Farmboy Ann. Now Farmgirl, for a woman with no dragon kills.'),
                          (f'Farmboy {STAFF}', f'Was Emperor {STAFF}. Now Farmboy, for a man with no dragon kills.')}, set(rows))
        now = everybody()
        self.assertEqual([('The Great Hero`0', 'Page', 'The Great'), ('Farmgirl Ann`0', 'Farmgirl', ''), (f'Farmboy {STAFF}`0', 'Farmboy', '')], [(now[i]['name'], now[i]['title'], now[i]['ctitle']) for i in (hero, friend, self.accounts[STAFF])])
        self.query('UPDATE accounts SET sex=0 WHERE acctid=?', [friend])

    def test_give_to_more_than_a_batch_with_names_too_long_and_stopped_halfway(self):
        """130 players, of whom three keep theirs because the name would be too long; a run that stops in the second batch says so and how to finish; the rest are
        changed by the next, and nobody twice."""
        browser = self.sign_in()
        self.fits()
        made = [f'Wordsmany{n:03d}' for n in range(130)]
        try:
            for start in range(0, 130, 65):
                rows = made[start:start + 65]
                self.query('INSERT INTO accounts (login,name,title,password,dragonkills,allowednavs,prefs,companions,bufflist,dragonpoints,laston,lasthit,lastmotd) VALUES ' + ','.join(["(?,?,'Nobody','x',5,'','a:0:{}','a:0:{}','a:0:{}','a:0:{}',NOW(),NOW(),NOW())"] * len(rows)),
                           [value for name in rows for value in (name, f'Nobody {name}')])
            long = made[3:6]
            for name in long:
                self.query('UPDATE accounts SET name=? WHERE login=?', ['Nobody ' + name + 'W' * 41, name])
            limit = int(self.query("SELECT CHARACTER_MAXIMUM_LENGTH AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='accounts' AND COLUMN_NAME='name'")[0]['n'])
            self.assertEqual(60, limit)
            stops = made[90]
            # A constraint, for MySQL lets only an administrator make a trigger while its binary log is on.
            self.query(f"ALTER TABLE accounts ADD CONSTRAINT words_stop CHECK (login<>'{stops}' OR title='Nobody')")
            try:
                body = self.give(browser)
            finally:
                self.query('ALTER TABLE accounts DROP CONSTRAINT words_stop')
            self.expected_errors += 1
            heads, notes, rows = self.given(body)
            changed = [row['login'] for row in self.query("SELECT login FROM accounts WHERE login LIKE 'Wordsmany%' AND title<>'Nobody' ORDER BY login")]
            [(_, so, then)] = staff.WARNING.findall(body)
            total = int(self.query('SELECT COUNT(*) AS n FROM accounts')[0]['n'])
            looked = re.search(r'\A(\d+) of (\d+) players were looked at\. The rest are as they were, and the PHP error log says why\. Give the titles again to finish: whoever has theirs keeps it\.\Z', u(then))
            self.assertEqual(('It stopped before the end.', total, 0), (u(so), int(looked[2]), int(looked[1]) % 50))
            self.assertEqual(([f'{len(changed)} Titles Changed', 'Left as They Were'], ['With the new title the name would be too long.']), (heads, notes))
            self.assertTrue(0 < len(changed) < 90, len(changed))
            self.assertEqual({(f'{word} {name}', f'Was Nobody {name}. Now {word}, for a man with 5 dragon kills.') for name in changed for word in ['Centurion']} | {('Nobody ' + name + 'W' * 41, '') for name in long}, set(rows))
            # The page's own button goes on at once.
            self.assertIn('>Give Them Again</button>', body)
            heads, notes, rest = self.given(self.give(browser, body))
            self.assertEqual(([f'{127 - len(changed)} Titles Changed', 'Left as They Were'], 130 - len(changed)), (heads, len(rest)))
            self.assertEqual([], [name for name in changed if any(f' {name}' in row[0] for row in rest)])
            self.assertEqual({('Centurion', 127), ('Nobody', 3)}, {(row['title'], int(row['n'])) for row in self.query("SELECT title,COUNT(*) AS n FROM accounts WHERE login LIKE 'Wordsmany%' GROUP BY title")})
            heads, notes, rest = self.given(self.give(browser))
            self.assertEqual((['No Title Changed', 'Left as They Were'], ['Nobody has a new title.', 'With the new title the name would be too long.'], 3), (heads, notes, len(rest)))
        finally:
            self.query("DELETE FROM accounts WHERE login LIKE 'Wordsmany%'")

    # What players get -----------------------------------------------------------------------------------------------

    def signs_up(self, name, status):
        """A sign-up with `name`: what create.php answers."""
        browser = Browser(self.port)
        _, _, page = browser.request('create.php')
        forms = Forms()
        forms.feed(page)
        [(action, fields)] = [(action, fields) for action, fields in forms.forms if action.startswith('create.php')]
        hops = self.follow(browser, action, {**dict(fields), 'name': name, 'pass1': staff.PASSWORD, 'pass2': staff.PASSWORD, 'email': 'words.new@example.org', 'sex': '1'})
        self.assertEqual(status, hops[0][1], text(hops[0][3])[:400])
        return hops

    def gone(self, login):
        for row in self.query('SELECT acctid FROM accounts WHERE login=?', [login]):
            for table, column in (('accounts_output', 'acctid'), ('news', 'accountid'), ('mail', 'msgto'), ('module_userprefs', 'userid'), ('accounts', 'acctid')):
                self.query(f'DELETE FROM {table} WHERE {column}=?', [row['acctid']])
        # A sign-up is counted by its address; the count goes with the account, as after every other test's.
        self.query("DELETE FROM account_mail_log WHERE purpose='signup'")

    def test_what_a_new_player_and_one_who_kills_the_dragon_are_called(self):
        """Without a title for no dragon kills a new player is Farmboy, a woman too, and "Give" makes her Goddess, as the page's warning says; with one of a host's,
        a new player has that. A kill whose number has none gives the nearest below, and God without one below."""
        limits = {name: self.query('SELECT value FROM settings WHERE setting=?', [name]) for name in ('signup_hourly', 'allowcreation')}
        self.setting('signup_hourly', 1000)
        try:
            self.gone(NEW)
            self.query('DELETE FROM titles WHERE dk=0')
            self.signs_up(NEW, 303)
            called = lambda: tuple(self.query('SELECT title,name FROM accounts WHERE login=?', [NEW])[0].values())
            self.assertEqual(('Farmboy', f'Farmboy {NEW}'), called())
            browser = self.sign_in()
            self.assertIn((f'Goddess {NEW}', f'Was Farmboy {NEW}. Now Goddess, for a woman with no dragon kills.'), self.given(self.give(browser))[2])
            self.assertEqual(('Goddess', f'Goddess {NEW}`0'), called())
            self.gone(NEW)
            browser = self.sign_in()
            self.saved(self.save(browser, self.new('titles', browser), male='Lad', female='Lass'), 'Added: Lad, Lass.', 'titleedit.php')
            self.signs_up(NEW, 303)
            self.assertEqual(('Lass', f'Lass {NEW}'), called())
        finally:
            self.gone(NEW)
            for name, rows in limits.items():
                self.setting(name, rows[0]['value'] if rows else None)
        self.query('DELETE FROM titles WHERE dk IN (5,6)')
        for kills, called in ((4, 'Legionnaire'), (5, 'Legionnaire'), (6, 'Reeve'), (0, 'God')):
            with self.subTest(kills=kills + 1):
                if kills == 0:
                    self.query('DELETE FROM titles WHERE dk<2')
                self.query("UPDATE accounts SET name='Page Hero',title='Page',ctitle='' WHERE acctid=?", [self.accounts[HERO]])
                hero = self.hero(level=15, maxhitpoints=5000, dragonkills=kills, seendragon=1)
                badguy = self.php_eval('echo serialize(' + f"['dragonVictory'=>false,'dragonkills'=>{kills},'dragonEncounter'=>'{dragon.ENCOUNTER}']" + ');')
                self.query('UPDATE accounts SET badguy=? WHERE acctid=?', [badguy, self.accounts[HERO]])
                with self.lock:
                    self.allow(dragon.FALL, HERO)
                body = self.follow(hero, dragon.FALL)[-1][3]
                hops = self.follow(hero, *self.sent(body, dragon.FALL))
                self.assertIn(f'You Are Now Known as {called} Hero', flat(hops[-1][3]))
                self.assertEqual((called, f'{called} Hero`0', kills + 1), tuple(int(v) if str(v).isdigit() else v for v in self.query('SELECT title,name,dragonkills FROM accounts WHERE acctid=?', [self.accounts[HERO]])[0].values()))

    def dies(self):
        """The hero's death in the forest: the last news of it, its words and their arguments."""
        self.query('UPDATE creatures SET creatureattack=creatureattack+1000000,creaturehealth=creaturehealth+1000000')
        try:
            self.query('DELETE FROM news WHERE accountid=?', [self.accounts[HERO]])
            kept, world.HERO = world.HERO, HERO
            try:
                body = self.met()
            finally:
                world.HERO = kept
            for _ in range(20):
                if self.query('SELECT alive FROM accounts WHERE acctid=?', [self.accounts[HERO]])[0]['alive'] in ('0', 0):
                    break
                forms = Forms()
                forms.feed(body)
                browser = self.dying
                action, fields = next((action, fields) for action, fields in forms.forms if 'op=fight' in action)
                body = self.follow(browser, action, fields)[-1][3]
            [news] = self.query('SELECT arguments FROM news WHERE accountid=?', [self.accounts[HERO]])
            return news['arguments']
        finally:
            self.query('UPDATE creatures SET creatureattack=creatureattack-1000000,creaturehealth=creaturehealth-1000000')

    def test_a_death_says_what_was_saved_and_without_a_taunt_the_games_own(self):
        browser = self.sign_in()
        self.query('DELETE FROM taunts WHERE tauntid<>1')
        self.saved(self.save(browser, self.edit('taunts', 1, browser), taunt='"100%% mine," says %W, {x}.'), 'Saved: "100%% mine," says %W, {x}.', 'taunt.php')
        self.assertIn('"100%% mine," says %s, {x}.', self.dies())
        browser = self.sign_in()
        action, fields = self.sent(self.press_delete(browser, 'taunts', 1), 'op=del')
        body = self.saved(self.follow(browser, action, fields), 'Deleted: "100%% mine," says %W, {x}.', 'taunt.php')
        self.assertIn('There are no taunts.', flat(main(body)))
        self.assertIn(WEARS, self.dies())

    # Rude Words -----------------------------------------------------------------------------------------------------

    def lists(self, nasty, good=''):
        self.query('DELETE FROM nastywords')
        self.query("INSERT INTO nastywords (type,words) VALUES ('nasty',?),('good',?)", [nasty, good])

    def stored(self):
        """The two lists as they are stored."""
        rows = self.query('SELECT type,words FROM nastywords')
        self.assertEqual(len(rows), len({row['type'] for row in rows}))
        return {'nasty': '', 'good': '', **{row['type']: row['words'] for row in rows}}

    def press(self, browser, op, word, body=None, status=303, **more):
        """A word typed in the box of the list that `op` is for, and the button: the hops."""
        body = body or self.at(browser, 'badword.php')
        part = 'badword.php?op=' + ('addgood' if op.endswith('good') else 'add')
        _, fields = self.sent(body, part)
        self.assertIn(f'formaction="badword.php?op={op}"' if op.startswith('remove') else f'action="badword.php?op={op}"', body)
        hops = self.follow(browser, 'badword.php?op=' + op, {**fields, 'word': word, **more})
        self.assertEqual(status, hops[0][1], text(hops[0][3])[:500])
        return hops

    def told(self, hops, said):
        """A press that was done: a 303 to the page, with its one line on it, and none when it is read again; the word is in no address."""
        self.assertEqual([303, 200], [hop[1] for hop in hops])
        self.assertEqual(('badword.php', said), (hops[-1][0], done(hops[-1][3])))
        self.whole(hops[-1][3])
        return hops[-1][3]

    def cannot(self, hops, op, typed, why):
        """A press that can't be done: 400, a line on top that leads to the box, and beside the box why, with what was typed kept."""
        name, ident = ('Always Allowed', 'badword-good') if op.endswith('good') else ('Filtered', 'badword-nasty')
        self.assertEqual([400], [hop[1] for hop in hops], text(hops[-1][3])[:500])
        body = hops[-1][3]
        self.assertEqual(('no-store', ('Nothing was changed. Look at:', [(name, ident)]), None), (hops[-1][2]['Cache-Control'], refusal(body), done(body)))
        form = next(form for form in re.findall(r'<form class="rz-sfind rz-swordform.*?</form>', body, re.S) if f'id="{ident}"' in form)
        self.assertIn('rz-swordform rz-badfield"', form)
        self.assertIn(f"aria-describedby='{ident}-help {ident}-wrong' aria-invalid='true' value=\"{html.escape(typed).replace('&#x27;', '&#039;')}\">", form)
        self.assertEqual(why, u(re.search(f"<p class='rz-set-refused' id='{ident}-wrong'>([^<]*)</p>", form)[1]))
        self.assertEqual(1, body.count("class='rz-set-refused'"))
        self.whole(body)
        return body

    def test_rude_words_as_it_opens(self):
        """Its title is its entry; whether the filter is on, and for what; the counts, a word stored twice once; the two lists closed; and no word in sight."""
        browser = self.sign_in()
        shipped = [word for word in self.stored()['nasty'].split(' ') if word]
        each = sorted(set(shipped))
        body = self.at(browser, 'badword.php')
        self.assertEqual(('Rude Words', [('Filtered', f'{len(each)} words'), ('Always Allowed', 'None')]), (title(body), HEADS.findall(main(body))))
        self.assertRegex(body, r'<a [^>]*href="badword\.php" aria-current="page"[^>]*>(?:(?!</a>).)*Rude Words</a>|aria-current="page"[^>]*>(?:(?!</a>).)*Rude Words')
        self.assertEqual([('The filter is on, for talk, bios, player mail and new names. ', 'configuration.php?group=chat&set=soap#rz-row-soap', 'Settings')], [tuple(map(u, found)) for found in STATE.findall(main(body))])
        [(opened, name, said, inside)] = staff.FOLD.findall(main(body))
        self.assertEqual(('', f'See All {len(each)}', 'Hidden, so nobody reads them by accident'), (opened, u(name), u(said)))
        self.assertEqual(each, sorted(u(word) for word in re.findall(r'<span>([^<]*)</span>', inside)))
        out = main(body).replace(inside, '')
        words = set(re.findall(r'[a-z]+', flat(out).lower()))
        self.assertEqual(0, sum(word.strip('*') in words for word in each), 'a word stands on the page before the line is opened')
        for box, label in (('badword-test', 'Try some words'), ('badword-nasty', 'A word'), ('badword-good', 'A word'), ('badword-find', 'Find a word in both lists')):
            self.assertIn(f'<label for="{box}">{label}</label>', body)
        self.assertEqual(['Add: Filtered', 'Remove: Filtered', 'Add: Always Allowed', 'Remove: Always Allowed'], re.findall(r'aria-label="((?:Add|Remove): [^"]*)"', body))
        self.assertIn('A * at the start or the end stands for anything, so orc* also catches orcs.', flat(out))
        self.assertNotIn('This page', body)
        # Off: a warning, and nothing else of the page is another.
        self.setting('soap', 0)
        off = self.at(browser, 'badword.php')
        self.assertEqual([('The filter is off, and nothing is masked.', '"Filter bad words" in Settings, under "Talk and Player Mail", turns it on. ', 'configuration.php?group=chat&set=soap#rz-row-soap', 'Settings')], [tuple(map(u, found)) for found in OFF.findall(main(off))])
        self.assertEqual([], STATE.findall(main(off)))
        # Staff who can't open Settings have no way there.
        self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [self.flags['SU_EDIT_COMMENTS'], self.accounts[KEEPER]])
        keeper = self.sign_in(KEEPER)
        self.assertNotIn('configuration.php', self.at(keeper, 'badword.php'))
        self.setting('soap', 1)
        self.assertEqual([('The filter is on, for talk, bios, player mail and new names.', '', '')], [tuple(map(u, found)) for found in STATE.findall(main(self.at(keeper, 'badword.php')))])
        # One word, and a list of the allowed ones; none at all.
        self.lists('*orc*', 'torch force torch')
        body = self.at(browser, 'badword.php')
        self.assertEqual([('Filtered', '1 word'), ('Always Allowed', '2 words')], HEADS.findall(main(body)))
        self.assertEqual(['See It', 'See All 2'], [u(name) for _, name, _, _ in staff.FOLD.findall(main(body))])
        self.assertEqual(1, body.count('id="badword-find"'))
        self.query('DELETE FROM nastywords')
        body = self.at(browser, 'badword.php')
        self.assertEqual(([('Filtered', 'None'), ('Always Allowed', 'None')], []), (HEADS.findall(main(body)), staff.FOLD.findall(main(body))))

    def test_try_says_what_a_player_reads_and_writes_nothing(self):
        """Words that pass, words that are masked, by which of the list, and what an allowed word saved: to a moderator too, with the filter off too."""
        self.lists("*orc* imp gob* don\\'t", 'torch force')
        browser = self.sign_in()
        tables = lambda: (self.query('SELECT * FROM nastywords ORDER BY type'), self.log_marker(), self.query('SELECT COUNT(*) AS n FROM commentary'))
        before = tables()
        passes = 'Passes. Nothing in it is filtered.'
        for typed, first, lines in (('a fine day for ale', passes, []), ('An orc and an IMP.', 'Masked. A player reads: ' + mark('An ___ and an ___.'), ['"orc" is caught by "*orc*".', '"IMP" is caught by "imp".']),
                                    ('a torch, a force', passes, ['"torch" is always allowed. Without that, "*orc*" would catch it.', '"force" is always allowed. Without that, "*orc*" would catch it.']),
                                    ('torch orcs orcs goblin', 'Masked. A player reads: ' + mark('torch ___s ___s ___lin'), ['"torch" is always allowed. Without that, "*orc*" would catch it.', '"orcs" is caught by "*orc*".', '"goblin" is caught by "gob*".']),
                                    ("I `4don't`0 <b>", 'Masked. A player reads: ' + mark('I _____ <b>'), ['"don\'t" is caught by "don\'t".']), ('orcorc', 'Masked. A player reads: ' + mark('______'), ['"orcorc" is caught by "*orc*".'])):
            for soap in (1, 0):
                self.setting('soap', soap)
                with self.subTest(typed=typed, soap=soap):
                    address, fields = self.sent(self.at(browser, 'badword.php'), 'badword.php?op=test')
                    hops = self.follow(browser, address, {**fields, 'word': typed})
                    self.assertEqual([('badword.php?op=test', 200)], [hop[:2] for hop in hops])
                    body = hops[-1][3]
                    self.whole(body)
                    [said] = TRIED.findall(main(body))
                    self.assertEqual(([] if soap else ["The filter is off, so players read it as it is. This is what it does when it's on:"]) + [first], [flat(part) for part in re.findall(r'<p>(.*?)</p>', said, re.S)])
                    self.assertEqual(lines, [u(line) for line in re.findall(r'<li>([^<]*)</li>', said)])
                    self.assertIn(f'id="badword-test" value="{html.escape(typed).replace("&#x27;", "&#039;")}"', body)
                    self.assertNotIn('The filter would have tripped', body)
        self.setting('soap', 1)
        self.assertEqual(before[0], tables()[0])
        self.assertEqual(before[1:], tables()[1:])
        # Nothing typed says nothing; a later sign-in opens the page and not what was tried.
        address, fields = self.sent(self.at(browser, 'badword.php'), 'badword.php?op=test')
        self.assertEqual([], TRIED.findall(self.follow(browser, address, {**fields, 'word': ' '})[-1][3]))
        self.assertEqual('badword.php', self.query('SELECT restorepage FROM accounts WHERE acctid=?', [self.accounts[STAFF]])[0]['restorepage'])

    def test_add_and_remove_in_every_case(self):
        """Each says what it did in one line, or beside the box why it can't, with what was typed, and then nothing is written."""
        browser = self.sign_in()
        self.lists("*orc* imp imp gob don't", 'torch')
        for op, typed, said, nasty, good in (('add', 'Troll*', 'Added: Troll*.', "*orc* imp imp gob don't Troll*", 'torch'), ('add', '  ogre ', 'Added: ogre.', "*orc* imp imp gob don't Troll* ogre", 'torch'), ('add', "o'er", "Added: o'er.", "*orc* imp imp gob don't Troll* ogre o\\'er", 'torch'),
                                             ('add', 'bad\\(', 'Added: bad\\(.', "*orc* imp imp gob don't Troll* ogre o\\'er bad\\(", 'torch'), ('remove', "o'er", "Removed: o'er.", "*orc* imp imp gob don't Troll* ogre bad\\(", 'torch'), ('remove', "don't", "Removed: don't.", '*orc* imp imp gob Troll* ogre bad\\(', 'torch'),
                                             ('remove', 'imp', 'Removed: imp.', '*orc* gob Troll* ogre bad\\(', 'torch'), ('remove', '*orc*', 'Removed: *orc*.', 'gob Troll* ogre bad\\(', 'torch'), ('addgood', 'Force', 'Added: force.', 'gob Troll* ogre bad\\(', 'torch force'),
                                             ('addgood', '*', 'Added: *.', 'gob Troll* ogre bad\\(', 'torch force *'), ('addgood', '(', 'Added: (.', 'gob Troll* ogre bad\\(', 'torch force * ('), ('removegood', 'TORCH', 'Removed: torch.', 'gob Troll* ogre bad\\(', 'force * ('),
                                             ('add', LONG, f'Added: {LONG}.', 'gob Troll* ogre bad\\( ' + LONG, 'force * ('), ('add', '0', 'Added: 0.', 'gob Troll* ogre bad\\( ' + LONG + ' 0', 'force * ('), ('remove', '0', 'Removed: 0.', 'gob Troll* ogre bad\\( ' + LONG, 'force * (')):
            with self.subTest(op=op, typed=typed[:20]):
                self.told(self.press(browser, op, typed), said)
                self.assertEqual({'nasty': nasty, 'good': good}, self.stored())
                self.assertIsNone(done(self.at(browser, 'badword.php')))
        self.lists("*orc* imp gob don't", 'torch Classic')
        before = self.query('SELECT * FROM nastywords ORDER BY type')
        already, absent, first, spaces = "It's in the list already.", "It isn't in the list. Type it as it stands there, each * too.", 'Type a word first.', 'One word at a time: this has a space in it.'
        for op, typed, why in (('add', '', first), ('add', '   ', first), ('add', '\u00a0', first), ('add', 'two words', spaces), ('add', 'two\u00a0words', spaces), ('add', 'imp', already), ('add', '*orc*', already), ('add', "don't", already), ('add', "don\\'t", already), ('remove', '', first), ('remove', 'orc', absent), ('remove', 'im', absent),
                               ('remove', 'two words', spaces), ('remove', 'IMP', absent), ('remove', 'torch', absent), ('remove', '0', absent), ('addgood', '', first), ('addgood', 'torch', already), ('addgood', 'TORCH', already), ('addgood', 'a b', spaces), ('removegood', '', first), ('removegood', 'imp', absent), ('removegood', 'tor', absent), ('add', 'a\tb', UNREAD), ('add', 'a\x07b', UNREAD)):
            with self.subTest(op=op, typed=typed):
                body = self.cannot(self.press(browser, op, typed, status=400), op, typed, why)
                self.assertEqual(before, self.query('SELECT * FROM nastywords ORDER BY type'))
        # The form that came back is good for the word put right, by either button; bytes that are no text are none.
        self.told(self.press(browser, 'removegood', 'classic', body=self.cannot(self.press(browser, 'addgood', 'torch', status=400), 'addgood', 'torch', already)), 'Removed: classic.')
        self.cannot(self.press(browser, 'add', b'\xff', status=400), 'add', '?', UNREAD)
        self.assertEqual({'nasty': "*orc* imp gob don't", 'good': 'torch'}, self.stored())
        # A list that was never stored, and one that is emptied.
        self.query('DELETE FROM nastywords')
        self.told(self.press(browser, 'addgood', 'torch'), 'Added: torch.')
        self.told(self.press(browser, 'add', 'orc'), 'Added: orc.')
        self.told(self.press(browser, 'remove', 'orc'), 'Removed: orc.')
        self.assertEqual({'nasty': '', 'good': 'torch'}, self.stored())

    def test_a_list_that_is_full(self):
        browser = self.sign_in()
        word = 'orc ' * 16383
        self.lists(word + 'ab', word + 'ab')
        for op in ('add', 'addgood'):
            before = self.stored()
            self.cannot(self.press(browser, op, 'c', status=400), op, 'c', 'The list is full: it has no room for this. Take a word out of it first.')
            self.assertEqual(before, self.stored())
        self.lists(word + 'a', word + 'a')
        for op, name in (('add', 'nasty'), ('addgood', 'good')):
            self.assertEqual(65533, len(self.stored()[name]))
            self.told(self.press(browser, op, 'c'), 'Added: c.')
            self.assertEqual(65535, len(self.stored()[name]))
            # Every one of the same word goes with it.
            self.told(self.press(browser, op.replace('add', 'remove'), 'orc'), 'Removed: orc.')
            self.assertEqual('a c', self.stored()[name])
        self.cannot(self.press(browser, 'add', 'W' * 65536, status=400), 'add', 'W' * 65536, 'The list is full: it has no room for this. Take a word out of it first.')

    def test_a_word_that_is_no_pattern_is_refused_and_a_stored_one_is_named(self):
        """Each word PHP can't read as a pattern, that stands for nothing, or that finds the filter's own mask: "Add" says what is wrong with it; stored by hand, a warning on top names it with
        "Remove", the others are masked, and "Try" says so."""
        browser = self.sign_in()
        self.lists('imp')
        for word, why in BROKEN.items():
            with self.subTest(word=word):
                self.cannot(self.press(browser, 'add', word, status=400), 'add', word, why)
                self.assertEqual('imp', self.stored()['nasty'])
        self.assertEqual([], UNUSED.findall(main(self.at(browser, 'badword.php'))))
        # A . that stands for one letter of a word is what the help says it is.
        self.told(self.press(browser, 'add', 'f..k'), 'Added: f..k.')
        address, fields = self.sent(self.at(browser, 'badword.php'), 'badword.php?op=test')
        self.assertIn('Masked. A player reads: ' + mark('a ____, a flank'), flat(TRIED.search(self.follow(browser, address, {**fields, 'word': 'a fork, a flank'})[-1][3])[1]))
        self.lists(' '.join(['orc', *BROKEN, 'imp', '(']), '(')
        body = self.at(browser, 'badword.php')
        [(so, then, rows)] = UNUSED.findall(main(body))
        self.assertEqual((f"The filter can't use {len(BROKEN)} of its words.", 'They are passed over, and the others are masked as ever.'), (u(so), u(then)))
        self.assertEqual([*BROKEN.items()], [(u(name), u(line)) for name, line in re.findall(r"<b>([^<]*)</b><small>([^<]*)</small>", rows)])
        self.assertEqual([f'Remove: {word}' for word in BROKEN], [u(label) for label in re.findall(r'aria-label="([^"]*)"', rows)])
        address, fields = self.sent(body, 'badword.php?op=test')
        self.assertIn('Masked. A player reads: ' + mark('an ___ (or) ___ x'), flat(TRIED.search(self.follow(browser, address, {**fields, 'word': 'an orc (or) imp x'})[-1][3])[1]))
        for left, word in reversed(list(enumerate(BROKEN))):
            body = self.at(browser, 'badword.php')
            forms = Forms()
            forms.feed(UNUSED.search(main(body))[3])
            [fields] = [dict(fields) for action, fields in forms.forms if dict(fields)['word'] == word]
            body = self.told(self.follow(browser, 'badword.php?op=remove', fields), f'Removed: {word}.')
            found = UNUSED.findall(main(body))
            self.assertEqual({0: [], 1: ["The filter can't use one of its words."]}.get(left, [f"The filter can't use {left} of its words."]), [u(so) for so, _, _ in found])
        self.assertEqual({'nasty': 'orc imp', 'good': '('}, self.stored())

    def test_find_looks_in_both_lists(self):
        """On the line that opens, without a script: both lists open with the words that have it in them, by their first letter."""
        browser = self.sign_in()
        self.lists("*orc* imp impish orca don\\'t Éclair", 'torch force')
        for q, nasty, good, said in (('orc', ['*orc*', 'orca'], ['torch', 'force'], ('2 have "orc" in them', '2 have "orc" in them')), ('ORCA', ['orca'], [], ('1 has "ORCA" in it', '0 have "ORCA" in them')), ('*', ['*orc*'], [], ('1 has "*" in it', '0 have "*" in them')),
                                     ("n't", ["don't"], [], None), ('écl', ['Éclair'], [], None), ('zzz', [], [], ('0 have "zzz" in them', '0 have "zzz" in them'))):
            with self.subTest(q=q):
                address, fields = self.sent(self.at(browser, 'badword.php'), 'badword.php?op=find')
                hops = self.follow(browser, address, {**fields, 'find': q})
                self.assertEqual([('badword.php?op=find', 200)], [hop[:2] for hop in hops])
                body = hops[-1][3]
                self.whole(body)
                folds = staff.FOLD.findall(main(body))
                self.assertEqual([(' open', 'See All 6'), (' open', 'See All 2')], [(opened, name) for opened, name, _, _ in folds])
                self.assertEqual((sorted(nasty), sorted(good)), tuple(sorted(u(word) for word in re.findall(r'<span>([^<]*)</span>', inside)) for _, _, _, inside in folds))
                if said:
                    self.assertEqual(said, tuple(u(words) for _, _, words, _ in folds))
                self.assertEqual([not nasty, not good], ['No word in this list has that in it.' in inside for _, _, _, inside in folds])
                self.assertIn('<a class="button" href="badword.php">Clear</a>', body)
        body = self.follow(browser, address, {**fields, 'find': 'i'})[-1][3]
        self.assertEqual(['I', 'É'], [u(letter) for letter in re.findall(r'<dt>([^<]*)</dt>', staff.FOLD.findall(main(body))[0][3])])
        body = self.follow(browser, address, {**fields, 'find': '  '})[-1][3]
        self.assertEqual(['', ''], [opened for opened, *_ in staff.FOLD.findall(main(body))])
        self.assertEqual({'nasty': "*orc* imp impish orca don\\'t Éclair", 'good': 'torch force'}, self.stored())

    def test_two_staff_members_at_once_and_a_list_changed_meanwhile(self):
        """A word goes in or out of the list as it is by then, whatever the page that was open had; two presses at once are both in it; a form is used once."""
        self.lists('imp gob', 'torch')
        one, two = self.sign_in(), self.sign_in(OTHER)
        mine, theirs = self.at(one, 'badword.php'), self.at(two, 'badword.php')
        self.told(self.press(two, 'add', 'orc', body=theirs), 'Added: orc.')
        self.told(self.press(one, 'add', 'ogre', body=mine), 'Added: ogre.')
        self.assertEqual('imp gob orc ogre', self.stored()['nasty'])
        # What the other did already is said, by the list as it is.
        mine, theirs = self.at(one, 'badword.php'), self.at(two, 'badword.php')
        self.told(self.press(two, 'remove', 'imp', body=theirs), 'Removed: imp.')
        self.cannot(self.press(one, 'remove', 'imp', body=mine, status=400), 'remove', 'imp', "It isn't in the list. Type it as it stands there, each * too.")
        for n in range(4):
            pages = [(browser, self.at(browser, 'badword.php')) for browser in (one, two)]
            jobs = [(browser, 'badword.php?op=add', {**self.sent(body, 'badword.php?op=add')[1], 'word': f'word{n}{side}'}) for (browser, body), side in zip(pages, 'ab')]
            with ThreadPoolExecutor(2) as pool:
                self.assertEqual([303, 303], list(pool.map(lambda job: job[0].request(*job[1:])[0], jobs)))
        self.assertEqual({'gob', 'orc', 'ogre', *(f'word{n}{side}' for n in range(4) for side in 'ab')}, set(self.stored()['nasty'].split(' ')))
        # The same word at once goes in once: the other is told it is there.
        pages = [(browser, self.at(browser, 'badword.php')) for browser in (one, two)]
        with ThreadPoolExecutor(2) as pool:
            answers = sorted(pool.map(lambda page: page[0].request('badword.php?op=addgood', {**self.sent(page[1], 'badword.php?op=addgood')[1], 'word': 'same'})[0], pages))
        self.assertEqual(([303, 400], 'torch same'), (answers, self.stored()['good']))
        # One form, twice, twice at once, without a token, and another session's.
        self.lists('imp', 'torch')
        for op in ('add', 'addgood', 'remove', 'removegood'):
            with self.subTest(op=op):
                word = {'remove': 'imp', 'removegood': 'torch'}.get(op, 'new')
                body = self.at(one, 'badword.php')
                _, fields = self.sent(body, 'badword.php?op=' + op.replace('remove', 'add'))
                address = 'badword.php?op=' + op
                self.told(self.follow(one, address, {**fields, 'word': word}), ('Added' if op.startswith('add') else 'Removed') + f': {word}.')
                before = self.stored()
                with self.lock:
                    self.allow(address)
                self.small(self.follow(one, address, {**fields, 'word': 'again'}), 409, EXPIRED, 'words')
                for change in ({'action_token': 'f' * 64}, {'action_token': ''}, {'action_token': None}, {'action_token': self.sent(self.at(two, 'badword.php'), 'badword.php?op=add')[1]['action_token']}):
                    _, fields = self.sent(self.at(one, 'badword.php'), 'badword.php?op=' + op.replace('remove', 'add'))
                    self.small(self.follow(one, address, {name: value for name, value in {**fields, 'word': 'forged', **change}.items() if value is not None}), 409, EXPIRED, 'words')
                _, fields = self.sent(self.at(one, 'badword.php'), 'badword.php?op=' + op.replace('remove', 'add'))
                self.assertEqual(403, self.follow(one, address, {**fields, 'word': 'forged', 'csrf_token': '0' * 64})[-1][1])
                self.assertEqual(before, self.stored())
        _, fields = self.sent(self.at(one, 'badword.php'), 'badword.php?op=add')
        with ThreadPoolExecutor(2) as pool:
            answers = sorted(pool.map(lambda _: one.request('badword.php?op=add', {**fields, 'word': 'twice'})[0], range(2)))
        self.assertIn(answers, ([303, 409], [302, 303]))
        self.assertEqual(1, self.stored()['nasty'].split(' ').count('twice'))

    def test_an_address_there_is_not_and_a_failure_get_the_small_page(self):
        browser = self.sign_in()
        self.lists('imp', 'torch')
        before = self.query('SELECT * FROM nastywords ORDER BY type')
        for address in ('badword.php?op=nonsense', 'badword.php?op[]=add'):
            self.small(self.open(browser, address), 400, ADDRESS, 'words')
        for op in ('test', 'find', 'add', 'remove', 'addgood', 'removegood'):
            with self.subTest(op=op):
                address, box = f'badword.php?op={op}', 'find' if op == 'find' else 'word'
                self.small(self.open(browser, address), 405, BUTTONS, 'words')
                form = address.replace('remove', 'add')
                for change in ({'extra': '1'}, {box: None}, {box: None, box + '[]': 'x'}):
                    _, fields = self.sent(self.at(browser, 'badword.php'), form)
                    fields = {name: value for name, value in {**fields, box: 'x', **change}.items() if value is not None}
                    self.small(self.follow(browser, address, fields), 400, TAKEN, 'words')
                _, fields = self.sent(self.at(browser, 'badword.php'), form)
                self.assertEqual(403, self.follow(browser, address, {**fields, 'csrf_token': 'x'})[-1][1])
        self.query("ALTER TABLE nastywords ADD CONSTRAINT words_fixture CHECK (words NOT LIKE '%refused%')")
        try:
            for op in ('add', 'addgood'):
                hops = self.press(browser, op, 'refused', status=500)
                self.small(hops, 500, WRONG, 'words')
                self.expected_errors += 1
        finally:
            self.query('ALTER TABLE nastywords DROP CONSTRAINT words_fixture')
        self.assertEqual(before, self.query('SELECT * FROM nastywords ORDER BY type'))

    def test_the_cached_lists_go_with_each_change(self):
        """With the data cache on, as a host's configuration file sets it, a player's line is masked by the list as it is after each press."""
        cache, tree, config = (Path(self.work.name) / name for name in ('cache', 'tree-cached', 'dbconnect-cached.php'))
        cache.mkdir()
        cache.chmod(0o777)
        config.write_text(self.config.read_text().replace('$DB_USEDATACACHE = 0;', '$DB_USEDATACACHE = 1;').replace("$DB_DATACACHEPATH = '';", f"$DB_DATACACHEPATH = '{cache}';"))
        tree.mkdir()
        for entry in self.tree.iterdir():
            (tree / entry.name).symlink_to(config if entry.name == 'dbconnect.php' else entry.resolve())
        self.lists('imp', '')
        server, port = type('Cached', (type(self),), {'tree': tree}).start_server(Path(self.work.name) / 'cached.out')
        self.port = port
        try:
            keeper, hero = self.sign_in(), self.hero()
            read = lambda: self.speaks(hero, 'a torch, an orc, an imp')
            self.assertEqual(mark('a torch, an orc, an ___'), read())
            self.assertEqual({'datacache_nastywordlist', 'datacache_goodwordlist'}, {file.name for file in cache.iterdir()} & {'datacache_nastywordlist', 'datacache_goodwordlist'}, list(cache.iterdir()))
            for op, word, reads in (('add', '*orc*', 'a t___h, an ___, an ___'), ('addgood', 'torch', 'a torch, an ___, an ___'), ('remove', 'imp', 'a torch, an ___, an imp'), ('removegood', 'torch', 'a t___h, an ___, an imp'), ('remove', '*orc*', 'a torch, an orc, an imp')):
                with self.subTest(op=op, word=word):
                    self.assertEqual([303, 200], [hop[1] for hop in self.press(keeper, op, word)])
                    self.assertEqual(mark(reads), read())
        finally:
            del self.port
            server.terminate()
            server.wait(timeout=10)

    # What players meet ----------------------------------------------------------------------------------------------

    def speaks(self, browser, words):
        """A line of talk in the gardens: as it is stored."""
        self.query("DELETE FROM commentary WHERE section='gardens' AND author=?", [self.accounts[browser.login]])
        forms = Forms()
        forms.feed(self.at(browser, 'gardens.php'))
        action, fields = next((action, dict(fields)) for action, fields in forms.forms if 'insertcommentary' in str(fields))
        box = next(name for name in fields if name.startswith('insertcommentary'))
        hops = self.follow(browser, action, {**fields, box: words})
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:400])
        [row] = self.query("SELECT comment FROM commentary WHERE section='gardens' AND author=?", [self.accounts[browser.login]])
        self.query("DELETE FROM commentary WHERE section='gardens' AND author=?", [self.accounts[browser.login]])
        # What is said in the gardens is whispered.
        return re.fullmatch(r':`3whispers, "`#(.*)`3"', row['comment'])[1]

    def writes(self, browser, to, words):
        """A letter: its subject and body as they are stored."""
        self.query('DELETE FROM mail WHERE msgto=?', [self.accounts[to]])
        status, _, page = browser.request('mail.php?op=write&to=' + to)
        self.assertEqual(200, status, text(page)[:400])
        _, fields = self.sent(page, 'mail.php?op=send')
        self.assertIn(browser.request('mail.php?op=send', {**fields, 'subject': words, 'body': words})[0], (200, 303))
        [row] = self.query('SELECT subject,body FROM mail WHERE msgto=?', [self.accounts[to]])
        self.query('DELETE FROM mail WHERE msgto=?', [self.accounts[to]])
        return row['subject'], row['body']

    def test_words_that_are_no_pattern_stop_nobody(self):
        """The list with every such word in it, stored by hand: the talk, a letter, a bio, a name at the sign-up and the gallery's motto are masked by the
        others, and nothing is in the error log."""
        limit = self.query("SELECT value FROM settings WHERE setting='signup_hourly'")
        gallery = self.query("SELECT active FROM modules WHERE modulename='gallery'")[0]['active']
        self.lists(' '.join([*BROKEN, 'orc', *BROKEN, '*imp*', *BROKEN]), 'shrimp')
        words, reads = 'An orc (a shrimp) [b] c+ \\ imps', mark('An ___ (a shrimp) [b] c+ \\ ___s')
        try:
            self.setting('signup_hourly', 1000)
            self.query("UPDATE modules SET active=1 WHERE modulename='gallery'")
            hero = self.hero()
            self.assertEqual(reads, self.speaks(hero, words))
            self.assertEqual((reads, reads), self.writes(hero, FRIEND, words))
            self.query('UPDATE accounts SET bio=? WHERE acctid=?', [words, self.accounts[FRIEND]])
            # The motto is the game's own since maintenance task 98 (account_pages; the gallery's preference until then).
            self.addCleanup(self.query, 'DELETE FROM account_pages WHERE acctid=?', [self.accounts[FRIEND]])
            self.query("INSERT INTO account_pages (acctid,motto,changed) VALUES (?,?,'2026-12-01 00:00:00')", [self.accounts[FRIEND], words])
            page = flat(self.at(hero, f"bio.php?char={self.accounts[FRIEND]}"))
            self.assertEqual(2, page.count(reads), page)
            self.assertNotIn(words, page)
            hops = self.signs_up('Orc', 400)
            self.assertIn('name', text(hops[0][3]))
            self.assertEqual([], self.query("SELECT acctid FROM accounts WHERE login='Orc'"))
            self.gone(NEW)
            self.signs_up(NEW, 303)
            self.assertEqual(1, len(self.query('SELECT acctid FROM accounts WHERE login=?', [NEW])))
        finally:
            self.gone(NEW)
            self.query("DELETE FROM module_userprefs WHERE modulename='gallery' AND userid=?", [self.accounts[FRIEND]])
            self.query("UPDATE modules SET active=? WHERE modulename='gallery'", [gallery])
            self.query("UPDATE accounts SET bio='' WHERE acctid=?", [self.accounts[FRIEND]])
            self.setting('signup_hourly', limit[0]['value'] if limit else None)

    def test_the_censor_hook_is_called_for_what_is_masked_alone(self):
        """A module is told of a player's line that was masked, whole; of one that passes, of one that an allowed word saved and of a moderator's it is not."""
        self.lists('*orc*', 'torch')
        told = lambda marker: [row['message'] for row in self.query("SELECT message FROM gamelog WHERE category='fixturecensor' AND logid>? ORDER BY logid", [marker])]
        hero = self.hero()
        for words, reads, says in (('an ale', 'an ale', []), ('a torch', 'a torch', []), ('torch orc', mark('torch ___'), ['{"input":"torch orc"}'])):
            marker = self.log_marker()
            self.assertEqual((reads, says), (self.speaks(hero, words), told(marker)))
        marker = self.log_marker()
        self.assertEqual(('torch orc', []), (self.speaks(self.sign_in(), 'torch orc'), told(marker)))

    # The pages around them ------------------------------------------------------------------------------------------

    def test_who_may_open_and_press_what(self):
        """Each flag alone: titles with the accounts', which a megauser always has, taunts with the creatures', rude words with the comments', as before; anything else is the staff gate's."""
        pages = {'SU_EDIT_USERS': ['titleedit.php', 'titleedit.php?op=add', 'titleedit.php?op=edit&id=1', 'titleedit.php?op=reset'], 'SU_EDIT_CREATURES': ['taunt.php', 'taunt.php?op=edit', 'taunt.php?op=edit&tauntid=1', 'taunt.php?q=x'], 'SU_EDIT_COMMENTS': ['badword.php']}
        presses = {'SU_EDIT_USERS': ['titleedit.php?op=save&id=1', 'titleedit.php?op=save', 'titleedit.php?op=delete&id=1', 'titleedit.php?op=reset'], 'SU_EDIT_CREATURES': ['taunt.php?op=save', 'taunt.php?op=del&tauntid=1', 'taunt.php?op=search'],
                   'SU_EDIT_COMMENTS': ['badword.php?op=' + op for op in ('test', 'find', 'add', 'remove', 'addgood', 'removegood')]}
        before = (self.stored(), self.query('SELECT name,title FROM accounts ORDER BY acctid'))
        for flag in ('SU_EDIT_USERS', 'SU_EDIT_CREATURES', 'SU_EDIT_COMMENTS', 'SU_EDIT_EQUIPMENT', 'SU_EDIT_MOUNTS', 'SU_EDIT_CONFIG', 'SU_MEGAUSER', 'SU_RAW_SQL', 'SU_MANAGE_MODULES', 'SU_EDIT_DONATIONS', None):
            self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [self.flags[flag] if flag else 0, self.accounts[KEEPER]])
            browser = self.sign_in(KEEPER)
            with self.subTest(flag=flag):
                for mine, addresses in pages.items():
                    for address in addresses:
                        hops = self.open(browser, address)
                        self.assertEqual((200, True) if mine == flag or (mine, flag) == ('SU_EDIT_USERS', 'SU_MEGAUSER') else (403, False), (hops[-1][1], 'rz-title' in hops[-1][3]), address)
                for mine, addresses in presses.items():
                    for address in addresses:
                        with self.lock:
                            self.allow(address, KEEPER)
                        status, _, body = browser.request(address, {'word': 'forged', 'find': 'x', 'male': 'Forged', 'female': 'Forged', 'dk': '1', 'taunt': 'Forged', 'q': 'x', 'confirmed': '1'})
                        if mine == flag or (mine, flag) == ('SU_EDIT_USERS', 'SU_MEGAUSER'):
                            self.assertIn(status, (303, 400, 403, 409), address)
                            self.assertNotIn('This action is not authorized.', body)
                        else:
                            self.assertEqual((403, 'This action is not authorized.'), (status, body), address)
        self.assertEqual(before, (self.stored(), self.query('SELECT name,title FROM accounts ORDER BY acctid')))
        for table in TABLES:
            self.assertEqual(self.shipped[table], self.table(table))

    def test_an_older_template_and_the_safe_frame_have_whole_pages(self):
        """With a host's own copy of an older template, and with one that is refused: the first press, every box, a refused press and a done one."""
        self.lists('imp', 'torch')
        for frame in (lambda: self.older_template('wayout|staff|pagenav', 5), self.safe_frame):
            with frame():
                browser = self.sign_in()
                for table, box in (('titles', 'male'), ('taunts', 'taunt')):
                    body = self.at(browser, LISTS[table])
                    self.assertIn('>Add One</a>', body)
                    self.assertGreater(len(listed(body)), 5)
                    body = self.edit(table, 1, browser)
                    self.assertIn(f'href="{LISTS[table]}"', body)
                    hops = self.save(browser, body, **{box: ''})
                    self.assertEqual((400, 1), (hops[-1][1], len(refusal(hops[-1][3])[1])))
                    self.assertEqual([303, 200], [hop[1] for hop in self.save(browser, self.edit(table, 1, browser))])
                self.assertEqual(200, self.open(browser, 'titleedit.php?op=reset')[-1][1])
                self.cannot(self.press(browser, 'add', 'imp', status=400), 'add', 'imp', "It's in the list already.")
                self.told(self.press(browser, 'add', 'orc'), 'Added: orc.')
                self.told(self.press(browser, 'remove', 'orc'), 'Removed: orc.')


if __name__ == '__main__':
    unittest.main()
