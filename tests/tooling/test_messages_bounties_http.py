"""Writing a message and a poll of the Message of the Day, and Bounties, over HTTP, as a staff member uses them (maintenance task 82b; docs/UI-DESIGN-SPEC.md,
"A message", "A poll" and "Bounties").

- A message: written, looked at first, changed, deleted; every refusal, one and several at once, with everything typed kept; backslashes, quotes, markup and
  color codes there and back; changed and deleted meanwhile.
- A poll: every refusal with its answers kept, "More Answers", what is stored, the votes that go with it and those that stay, and one of before this task.
- Both are papers: opened from a fight, whatever is done there, the way out leads back to the fight, and the stored links are what they were.
- Bounties: the three lists, the one find, the total on a player, setting one on one, several, nobody and too many, the most there can be, a fight won with a
  bounty at that limit, closing one twice and at once, and the clearing with none, one and many.
- Who may open and press what.

The fixtures are test_modules_and_mail_http.py's, with its pinned clock, and what reads a form is test_world_editors_http.py's. The tables are put back when a
test ends.
"""
import html
import json
import re
import threading
import time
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
KEEPER, HERO, READER = 'NoticeKeeper', 'NoticeHero', 'NoticeReader'
BRAN, ROWAN, TAM, LOCKED = 'NoticeBran', 'NoticeRowan', 'NoticeTam', 'NoticeLocked'
TABLES = {'motd': 'motditem', 'pollresults': 'resultid', 'bounty': 'bountyid'}
LOOK, NOTHING, MEANWHILE, SAME = world.LOOK, world.NOTHING, world.MEANWHILE, world.SAME
EXPIRED, TAKEN, BUTTONS, GONE, ADDRESS, WRONG = world.EXPIRED, world.TAKEN, world.BUTTONS, world.GONE, world.ADDRESS, world.WRONG
OLD = 'That form is too old to use. Nothing was sent.'
WORDLESS = 'Give it words. Spaces and color codes alone are none.'
ANSWERS = 'Give it two answers with words. Spaces and color codes alone are none.'
UNREAD = "That couldn't be read. Type it again."
UP = "A poll can't be changed once it's up"
MARK = 'Message of the Day carries a mark for every player until they read it.'
AGAIN, TOP = 'Every player gets the mark again.', 'It goes to the top of the list. Nobody gets the mark again.'
MARKUP = '<b onclick="x">`$R`0 & "b"</b> \'q\' \\ \\\\ `% 100% %s'
LONG = 'W' * 200
NEW, POLL = 'motd.php?op=add', 'motd.php?op=addpoll'
HOME = 'runmodule.php?module=dag&manage=true&admin=true'
FIND = 'runmodule.php?module=dag&manage=true&op=viewbounties&type=search&admin=true'
SET = 'runmodule.php?module=dag&manage=true&op=addbounty&admin=true'
CLEAR = 'runmodule.php?module=dag&manage=true&op=cleanup&admin=true'
MOST = 1000000000
AMOUNT = 'Use a whole number from 1 to 1000000000, with no commas.'
MESSAGES, BOUNTIES, RETURN = ('Back to the Message of the Day', 'motd.php'), ('Back to Bounties', HOME), ('Return to the game', 'badnav.php')
ANSWER = re.compile(r"<label for='motd-poll-opt-(\d+)'>(\d+)</label><input type='text' name='opt\[\]' id='motd-poll-opt-(\d+)' value=\"([^\"]*)\"( aria-invalid='true')?>")
GROUP = re.compile(r"<div class='rz-sanswers( rz-badfield)?'><fieldset class='rz-links' aria-describedby='([^']*)'><legend>The answers</legend><p class='rz-help' id='motd-poll-opt-help'>([^<]*)</p>(.*?)</fieldset>"
                   r"(?:<p class='rz-set-refused' id='motd-poll-opt-wrong'>([^<]*)</p>)?(?:<button type='submit' class='button' name='more' value='1' formaction='motd\.php\?op=addpoll#motd-poll-opt-(\d+)'>More Answers</button>)?</div>", re.S)
TICK = re.compile(r"<div class='rz-sticks rz-stick'><label><input type='checkbox' name='(\w+)' id='motd-\w+' value='1'( checked)?><span>([^<]*)(?: <small>([^<]*)</small>)?</span></label></div>")
PICKS = re.compile(r'<ul class="rz-pickrow" aria-label="[^"]*">(.*?)</ul>', re.S)
SEEN = re.compile(r"<div class='rz-motd-seen' role='status'>\s*<article class='rz-motd' id='motd\d{14}'>(.*?)</article>\s*</div>", re.S)
ITEM = re.compile(r"<article class='rz-motd( rz-motd-poll)?'(?: id='motd\d{14}')?>(.*?)</article>", re.S)
BOUNTY = re.compile(r"<li class='rz-srow'>(.*?)</li>(?=<li class='rz-srow|</ul>)", re.S)

u, main, title, way, done, boxes, refusal = world.u, world.main, world.title, world.way, world.done, world.boxes, world.refusal


def flat(value):
    return ' '.join(text(value).split())


def answers(body):
    """The poll's group: its boxes' values, what is wrong with it, and how many boxes "More Answers" would give; each box numbered, labelled and tied."""
    bad, told, help_, inner, wrong, more = GROUP.search(main(body)).groups()
    found = ANSWER.findall(inner)
    assert [str(n) for n in range(1, len(found) + 1)] == [n for n, *_ in found] == [n for _, n, *_ in found] == [n for _, _, n, *_ in found]
    assert (bool(bad), told) == (bool(wrong), 'motd-poll-opt-help' + (' motd-poll-opt-wrong' if wrong else '')) and all(bool(mark) == bool(wrong) for *_, mark in found)
    assert help_ == "Two or more. Empty ones don&#039;t show."
    return [u(value) for *_, value, _ in found], u(wrong) if wrong else '', int(more) + 4 if more else None


def ticks(body):
    """The two ticks of a message that is changed: {name: (ticked, words, line)}."""
    return {name: (bool(ticked), u(words), u(line)) for name, ticked, words, line in TICK.findall(main(body))}


def picks(body):
    found = PICKS.search(main(body))
    return found and [(u(href), words, bool(on)) for href, on, words in re.findall(r'<li><a href="([^"]*)"( aria-current="page")?>([^<]*)</a></li>', found[1])]


def items(body):
    """The list's items: (title, who and when, words, whether it is a poll)."""
    found = []
    for poll, inner in ITEM.findall(re.sub(r"<div class='rz-motd-seen'.*?</article>\s*</div>", '', main(body), flags=re.S)):
        found.append((u(re.search(r"<h2 class='rz-motd-title'>(.*?)</h2>", inner, re.S)[1]), flat(re.search(r"<p class='rz-motd-meta'>(.*?)</p>", inner, re.S)[1]).replace(' ,', ','), bool(poll)))
    return found


def rows(body):
    """The bounties' rows: whose, the lines, and the address of "Close", None without one; each with a picture or the empty frame."""
    part = main(body).split("<h2>Set One Yourself</h2>")[0]
    found = []
    for inner in BOUNTY.findall(part):
        picture, name, lines, acts = re.fullmatch(r"(<img src=\"assets/portraits/[^>]*>|<span class=\"rz-who-none\" aria-hidden=\"true\"></span>)<div class='rz-srow-text'><b>([^<]*)</b>((?:<small>[^<]*</small>)+)</div>(.*)", inner, re.S).groups()
        close = re.fullmatch(r"<div class='rz-srow-acts'><form method=\"POST\" action=\"([^\"]*)\">.*?<button type=\"submit\" class=\"button\" aria-label=\"Close: ([^\"]*)\">Close</button></form></div>", acts, re.S)
        assert acts == '' or close[2] == name, inner
        found.append((u(name), [u(line) for line in re.findall(r'<small>([^<]*)</small>', lines)], u(close[1]) if close else None, picture.startswith('<img')))
    assert len(found) == part.count("<li class='rz-srow'")
    return found


def notes(body):
    return [u(line) for line in re.findall(r"<p class='rz-snote'>([^<]*)</p>", main(body))]


def tidy(body):
    """The line under "Clear the closed ones", and whether it has its button."""
    line, acts = re.search(r"<h2>Tidy Up</h2></div><ul class='rz-srows'><li class='rz-srow'><div class='rz-srow-text'><b>Clear the closed ones</b><small>([^<]*)</small></div>(.*?)</li></ul>", main(body), re.S).groups()
    return u(line), 'Clear</button>' in acts


class MessagesBountiesHttpTests(staff.StaffPages, unittest.TestCase):
    at, whole, sent, save, sign_in_hero, search = (world.WorldEditorsHttpTests.__dict__[name] for name in ('at', 'whole', 'sent', 'save', 'hero', 'search'))

    @classmethod
    def setUpClass(cls):
        cls.was = {}
        super().setUpClass()
        try:
            for login, name, race in ((KEEPER, 'Farmboy ' + KEEPER, 'Human'), (HERO, 'Farmboy ' + HERO, 'Human'), (READER, 'Farmboy ' + READER, 'Elf'), (BRAN, 'Knight `^Brannock`0', 'Dwarf'), (ROWAN, 'Yeoman Rowan', 'Elf'),
                                      (TAM, 'Squire 100%_Tam', 'Troll'), (LOCKED, 'Farmboy Shutout', 'Human')):
                cls.accounts[login] = cls.make_account(login, 0, name=name, race=race, specialty='MP', location='Degolburg', level=5)
            cls.query('UPDATE accounts SET locked=1 WHERE acctid=?', [cls.accounts[LOCKED]])
            cls.was = {table: cls.query(f'SELECT * FROM {table}') for table in TABLES}
            cls.settings = cls.query("SELECT setting,value FROM settings WHERE setting IN ('expirecontent','motditems','pvp','pvpimmunity','forestchance')")
            cls.dag = cls.query("SELECT active FROM modules WHERE modulename='dag'")[0]['active']
            cls.query("UPDATE modules SET active=1 WHERE modulename='dag'")
            cls.lock = threading.Lock()
        except BaseException:
            cls.tearDownClass()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.db is not None and cls.db.poll() is None and hasattr(cls, 'dag'):
                cls.query("UPDATE modules SET active=? WHERE modulename='dag'", [cls.dag])
        finally:
            super().cleanup()

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.expected_errors = 0
        for table in TABLES:
            self.query(f'DELETE FROM {table}')
        self.now = int(self.php_eval('echo time();'))

    def tearDown(self):
        try:
            for table, kept in self.was.items():
                self.query(f'DELETE FROM {table}')
                for row in kept:
                    self.query(f"INSERT INTO {table} ({','.join(row)}) VALUES ({','.join('?' * len(row))})", list(row.values()))
            for name in ('expirecontent', 'motditems', 'pvp', 'pvpimmunity', 'forestchance'):
                self.setting(name, next((row['value'] for row in self.settings if row['setting'] == name), None))
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.startswith('[')]
            self.assertEqual(self.expected_errors, len(lines), lines[:5])

    # The way through ------------------------------------------------------------------------------------------------

    def ago(self, seconds):
        return time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(self.now - seconds))

    def message(self, subject='The bridge is open', words='Cross it.', ago=86400, author=STAFF, kind=0):
        self.query('INSERT INTO motd (motdtitle,motdbody,motddate,motdtype,motdauthor) VALUES (?,?,?,?,?)', [subject, words, self.ago(ago), kind, self.accounts.get(author, 0)])
        return int(self.query('SELECT LAST_INSERT_ID() AS n')[0]['n'])

    @staticmethod
    def stored_poll(body, opt):
        """A poll as 1.1.2 stored it, with the slashes of magic quotes."""
        text_ = lambda value: f's:{len(value.encode())}:"{value}";'
        return 'a:2:{s:4:"body";' + text_(body) + 's:3:"opt";a:%d:{' % len(opt) + ''.join(f'i:{n};{text_(value)}' for n, value in enumerate(opt)) + '}}'

    def poll(self, subject='Which festival?', body='Choose.', opt=('Harvest', 'Frost', ''), **more):
        return self.message(subject, self.stored_poll(body, opt), kind=1, **more)

    def table(self, table):
        return {int(row[TABLES[table]]): row for row in self.query(f'SELECT * FROM {table} ORDER BY {TABLES[table]}')}

    def last(self, table):
        rows_ = self.table(table)
        return rows_[max(rows_)]

    def fields(self, body, address):
        """What a browser sends with the form at `address`, a name that comes more than once too: [(name, value)]."""
        areas = set(re.findall(r"<textarea name='([^']*)'", body))
        return [(name, value.removeprefix('\n') if name in areas else value) for name, value in self.form(body, address)]

    def press(self, browser, page, address, button=None, /, **typed):
        """The form at `address` with these boxes changed, sent by its save or by another of its buttons: the hops. `opt` is every answer."""
        fields = [(name, typed.pop(name) if name in typed and name != 'opt' else value) for name, value in self.fields(page, address)]
        if 'opt' in typed:
            fields = [(name, value) for name, value in fields if name != 'opt[]'] + [('opt[]', value) for value in typed.pop('opt')]
        return self.follow(browser, address, [*fields, *typed.items(), *([(button, '1')] if button else [])])

    def saved(self, hops, said, lands='motd.php'):
        self.assertEqual([303, 200], [hop[1] for hop in hops], text(hops[-1][3])[:600])
        self.assertEqual((lands, said), (re.sub(r'[?&]c=[0-9-]+\Z', '', hops[-1][0]), done(hops[-1][3])))
        self.whole(hops[-1][3])
        return hops[-1][3]

    def small(self, hops, status, said, back=MESSAGES, heading='Not Now'):
        _, got, headers, body = hops[-1]
        self.assertEqual((status, 1), (got, len(hops)), text(body)[:500])
        self.assertEqual('no-store', headers['Cache-Control'])
        named, message, address, label = staff.SMALL.search(body).groups()
        self.assertEqual((heading, said, *back), (u(named), flat(message), flat(re.sub(r'<svg.*?</svg>', '', label, flags=re.S)).split('  ')[0], re.sub(r'[?&]c=[0-9-]+\Z', '', u(address))))
        self.whole(body)

    def refused(self, hops, wrong, heading, poll=False):
        """A refused save: 400, the page again, the line at the top with a link to each box, and why beside each."""
        self.assertEqual([400], [hop[1] for hop in hops], text(hops[-1][3])[:600])
        body = hops[-1][3]
        self.assertEqual('no-store', hops[-1][2]['Cache-Control'])
        there = boxes(body)
        found = {name: box['wrong'] for name, box in there.items() if box['wrong']}
        names = [(there[name]['label'], name) for name in there if name in wrong]
        if poll and answers(body)[1]:
            found['motd-poll-opt-1'] = answers(body)[1]
            names.append(('The answers', 'motd-poll-opt-1'))
        self.assertEqual(wrong, found)
        self.assertEqual((LOOK, names), refusal(body))
        self.assertEqual((None, heading), (done(body), title(body)))
        self.whole(body)
        return body

    def left(self, login):
        """What a paper may not touch: the links, the page to come back to, the kept page and the fight."""
        [row] = self.query('SELECT a.allowednavs,a.restorepage,a.badguy,a.gentimecount,o.output FROM accounts a JOIN accounts_output o ON o.acctid=a.acctid WHERE a.acctid=?', [self.accounts[login]])
        return row

    # A message ------------------------------------------------------------------------------------------------------

    def test_a_message_is_written_and_stands_in_the_list(self):
        """The page as it opens, then "Post It": a 303 to the list with its line, once, and the row as it was typed, by who wrote it, today."""
        browser = self.sign_in()
        body = self.at(browser, 'motd.php')
        self.assertEqual([('motd.php?op=add', 'Add a message'), ('motd.php?op=addpoll', 'Add a poll')], [(u(to), words) for to, words in re.findall(r"<a href='([^']*)' class='button'>([^<]*)</a>", re.search(r"<div class='rz-motd-admin rz-motd-add'>.*?</div>", body)[0])])
        body = self.at(browser, NEW)
        self.assertEqual(('Write a Message', ('motd.php', 'Messages'), [('motd.php?op=add', 'Message', True), ('motd.php?op=addpoll', 'Poll', False)]), (title(body), way(body), picks(body)))
        self.assertEqual({'motd-subject': ('Title', ''), 'motd-body': ('What it says', MARK)}, {name: (box['label'], box['help']) for name, box in boxes(body).items()})
        self.assertEqual({}, ticks(body))
        self.assertRegex(main(body), r"<div class='rz-ssave rz-ssave-two'><button type='submit' class='button rz-button-primary'>Post It</button><button type='submit' class='button' name=\"preview\" value=\"1\">See It First</button></div></form>")
        self.assertIn('staff.css', body)
        for subject, words in (('The bridge is open', 'Cross it.\nToday.'), (MARKUP, MARKUP + '\n\n' + MARKUP), (LONG, 'w' * 65535)):
            with self.subTest(subject=subject[:40]):
                body = self.saved(self.press(browser, self.at(browser, NEW), NEW, subject=subject, body=words), 'Posted: ' + re.sub('`.', '', subject))
                row = self.last('motd')
                self.assertEqual((subject, words, '0', str(self.accounts[STAFF])), (row['motdtitle'], row['motdbody'], str(row['motdtype']), str(row['motdauthor'])))
                self.assertLess(abs(time.time() - time.mktime(time.strptime(row['motddate'], '%Y-%m-%d %H:%M:%S'))), 120)
                self.assertIn((re.sub('`.', '', subject), f'Farmboy {STAFF}, today', False), items(body))
                self.assertIsNone(done(self.at(browser, 'motd.php')))
        # A line of the browser's ends in two signs, and is stored as one.
        self.press(browser, self.at(browser, NEW), NEW, subject='Lines', body='One\r\nTwo\rThree')
        self.assertEqual('One\nTwo\nThree', self.last('motd')['motdbody'])

    def test_a_messages_refusals_keep_what_was_typed(self):
        """What can't be saved, of a new one and of one that's there, one and several at once: why beside its box, everything typed kept, the form's token still good, and nothing stored."""
        browser = self.sign_in()
        ident = self.message()
        before = self.table('motd')
        tries = [({'subject': value}, {'motd-subject': WORDLESS}) for value in ('', '   ', '`4`0', '\u200b')] + [({'body': value}, {'motd-body': WORDLESS}) for value in ('', ' \r\n ', '`n', '`5 `0')]
        tries += [({'subject': 'é' * 201}, {'motd-subject': 'Too long. It holds 200 letters, and this has 201.'}), ({'body': 'w' * 65536}, {'motd-body': 'Too long. It holds 65,535 bytes, and this has 65,536.'}),
                  ({'subject': '', 'body': ''}, {'motd-subject': WORDLESS, 'motd-body': WORDLESS}), ({'subject': MARKUP * 9, 'body': '`4'}, {'motd-subject': f'Too long. It holds 200 letters, and this has {len(MARKUP * 9)}.', 'motd-body': WORDLESS})]
        for button in (None, 'preview'):
            for typed, wrong in tries:
                for address, heading, more in ((NEW, 'Write a Message', {}), (f'{NEW}&id={ident}', 'Change a Message', {'changeauthor': '1', 'changedate': '1'})):
                    with self.subTest(typed=str(typed)[:60], at=address, button=button):
                        body = self.at(browser, address)
                        fields = {'subject': 'Good', 'body': 'Better \\ best', **typed}
                        again = self.refused(self.press(browser, body, address, button, **fields, **more), wrong, heading)
                        kept = dict(self.fields(again, address))
                        self.assertEqual({name: value.replace('\r\n', '\n') for name, value in fields.items()} | more, {name: kept[name] for name in (*fields, *more)})
                        self.assertEqual(dict(self.fields(body, address))['action_token'], kept['action_token'])
                        self.assertNotIn('rz-motd-seen', again)
        self.assertEqual(before, self.table('motd'))
        for bad in (b'\xff\xfe', 'a\0b'):
            again = self.refused(self.press(browser, self.at(browser, NEW), NEW, subject='Good', body=bad), {'motd-body': UNREAD}, 'Write a Message')
        self.saved(self.press(browser, again, NEW, body='Now it can be read.'), 'Posted: Good')
        self.assertEqual(('Good', 'Now it can be read.'), tuple(self.last('motd')[name] for name in ('motdtitle', 'motdbody')))

    def test_a_backslash_stays_through_two_looks_and_an_unchanged_save(self):
        """"See It First" twice, with everything the list would make of it over the form, then "Post It": what is stored is what was typed. Opened to be changed and saved as it is:
        "Nothing was changed.", and the same row in every column. Until this task each look and each opening took a backslash."""
        browser = self.sign_in()
        self.message()
        before = self.table('motd')
        subject, words = 'A \\ B ' + MARKUP, 'C:\\new\\table `^gold`0\n' + MARKUP + '\n\\'
        body = self.at(browser, NEW)
        for _ in range(2):
            hops = self.press(browser, body, NEW, 'preview', subject=subject, body=words)
            self.assertEqual([200], [hop[1] for hop in hops])
            looked = hops[-1][3]
            self.whole(looked)
            kept = dict(self.fields(looked, NEW))
            self.assertEqual((subject, words, dict(self.fields(body, NEW))['action_token']), (kept['subject'], kept['body'], kept['action_token']))
            seen = SEEN.search(main(looked))[1]
            self.assertIn('<h2 class=\'rz-motd-title\'>' + html.escape(re.sub('`.', '', subject)).replace('&#x27;', '&#039;') + '</h2>', seen)
            self.assertEqual(f'Farmboy {STAFF}, today', flat(re.search(r"<p class='rz-motd-meta'>(.*?)</p>", seen)[1]).replace(' ,', ','))
            self.assertIn("C:\\new\\table <span class='colLtYellow'>gold</span><br>", seen)
            self.assertNotIn('rz-motd-admin', seen)
            self.assertEqual(before, self.table('motd'))
            body = looked
        shown = self.saved(self.press(browser, body, NEW), 'Posted: ' + re.sub('`.', '', subject))
        self.assertIn(seen.split("<div class='rz-motd-body'>")[1].split('</div>')[0], shown)
        row = self.last('motd')
        self.assertEqual((subject, words), (row['motdtitle'], row['motdbody']))
        address = f"{NEW}&id={row['motditem']}"
        for _ in range(2):
            body = self.at(browser, address)
            self.saved(self.press(browser, body, address), NOTHING)
            hops = self.press(browser, self.at(browser, address), address, 'preview')
            self.assertEqual((200, subject), (hops[-1][1], dict(self.fields(hops[-1][3], address))['subject']))
            self.assertEqual(row, self.last('motd'))
        # One a host's 1.1.2 stored with the browser's own line breaks is not another for them.
        old = self.message('Old', 'One\r\nTwo \\ three')
        self.saved(self.press(browser, self.at(browser, f'{NEW}&id={old}'), f'{NEW}&id={old}'), NOTHING)
        self.assertEqual('One\r\nTwo \\ three', self.table('motd')[old]['motdbody'])

    def test_changing_one_writes_what_was_changed_and_the_ticks(self):
        """"Change a Message": no tabs, who wrote it and when, and the two ticks. A box writes its own column and no other; a tick puts the name and the day of who pressed. Another
        day on the message written last gives every player its mark again, and on an older one none, which each says."""
        older, ident = self.message('Older', ago=864000, author=OTHER), self.message(author=OTHER)
        browser, reader = self.sign_in(), self.sign_in(READER)
        address = f'{NEW}&id={ident}'
        body = self.at(browser, address)
        self.assertEqual(('Change a Message', ('motd.php', 'Messages'), None), (title(body), way(body), picks(body)))
        self.assertRegex(flat(re.search(r"<p class='rz-motd-meta'>(.*?)</p>", main(body))[1]), rf'\AFarmboy {OTHER} ?, [A-Z][a-z]+ \d+(?:, \d{{4}})?\Z')
        self.assertEqual({'changeauthor': (False, 'Put my name on it', ''), 'changedate': (False, "Put today's date on it", AGAIN)}, ticks(body))
        self.assertEqual({'changeauthor': (False, 'Put my name on it', ''), 'changedate': (False, "Put today's date on it", TOP)}, ticks(self.at(browser, f'{NEW}&id={older}')))
        self.assertIn(">Save</button><button type='submit' class='button' name=\"preview\" value=\"1\">See It First</button>", body)
        unread = lambda: 'MoTD (unread)' in self.at(reader, 'village.php')
        reader.request('motd.php')
        self.assertFalse(unread())
        for at, typed, said in ((ident, {'subject': 'Changed'}, 'Changed'), (ident, {'body': 'Other words'}, 'Changed'), (ident, {'changeauthor': '1'}, 'Changed'), (older, {'subject': 'New', 'body': 'Both', 'changeauthor': '1'}, 'New'), (older, {'changedate': '1'}, 'New')):
            with self.subTest(typed=typed):
                expected = self.table('motd')
                self.saved(self.press(browser, self.at(browser, f'{NEW}&id={at}'), f'{NEW}&id={at}', **typed), 'Saved: ' + said)
                now = self.table('motd')
                if 'changedate' in typed:
                    self.assertGreater(now[at]['motddate'], expected[at]['motddate'])
                    expected[at]['motddate'] = now[at]['motddate']
                expected[at].update({'motdtitle': typed.get('subject', expected[at]['motdtitle']), 'motdbody': typed.get('body', expected[at]['motdbody'])})
                if 'changeauthor' in typed:
                    expected[at]['motdauthor'] = type(expected[at]['motdauthor'])(self.accounts[STAFF])
                self.assertEqual(expected, now)
                self.assertFalse(unread())
        self.assertEqual(['New', 'Changed'], [item[0] for item in items(self.at(browser, 'motd.php'))])
        # What "See It First" says of the ticks, and the mark.
        hops = self.press(browser, self.at(browser, address), address, 'preview', changedate='1')
        self.assertEqual((True, False), tuple(ticks(hops[-1][3])[name][0] for name in ('changedate', 'changeauthor')))
        self.assertEqual(f'Farmboy {STAFF}, today', flat(re.search(r"<p class='rz-motd-meta'>(.*?)</p>", SEEN.search(main(hops[-1][3]))[1])[1]).replace(' ,', ','))
        self.query("UPDATE accounts SET lastmotd=? WHERE acctid=?", [self.ago(3600), self.accounts[READER]])
        self.assertFalse(unread())
        self.saved(self.press(browser, hops[-1][3], address), 'Saved: Changed')
        self.assertTrue(unread())
        # One whose writer is gone is the staff's, as in the list.
        nobody = self.message('Nobody wrote this', author='x')
        self.assertIn('Green Dragon Staff', flat(re.search(r"<p class='rz-motd-meta'>(.*?)</p>", main(self.at(browser, f'{NEW}&id={nobody}')))[1]))

    def test_a_message_changed_or_deleted_meanwhile(self):
        """409 with everything typed, a fresh token, and beside each box that differs what is stored now, never beside a tick; and the small page for one that's gone."""
        browser = self.sign_in()
        ident = self.message()
        address = f'{NEW}&id={ident}'
        for change, typed, beside in (("motdtitle='Theirs'", {'body': 'Mine'}, {'motd-subject': 'Theirs', 'motd-body': 'Cross it.'}), ("motdbody='Their \\\\ words'", {'body': 'Mine', 'changedate': '1'}, {'motd-body': 'Their \\ words'}),
                                      ("motdbody='Mine'", {'body': 'Mine', 'changeauthor': '1'}, {}), ("motddate='2020-01-01 00:00:00'", {'subject': 'Mine'}, {'motd-subject': 'The bridge is open'})):
            with self.subTest(change=change):
                self.query("UPDATE motd SET motdtitle='The bridge is open',motdbody='Cross it.',motddate=? WHERE motditem=?", [self.ago(86400), ident])
                body = self.at(browser, address)
                self.query(f'UPDATE motd SET {change} WHERE motditem=?', [ident])
                there = self.table('motd')
                hops = self.press(browser, body, address, **typed)
                self.assertEqual(([409], 'no-store'), ([hop[1] for hop in hops], hops[-1][2]['Cache-Control']))
                again = hops[-1][3]
                self.whole(again)
                self.assertEqual(there, self.table('motd'))
                now = boxes(again)
                self.assertEqual({name: 'Stored now: ' + words for name, words in beside.items()}, {name: box['why'] for name, box in now.items() if box['why']})
                self.assertEqual((MEANWHILE, [(now[name]['label'], name) for name in now if name in beside]) if beside else (SAME, []), refusal(again))
                was, kept = dict(self.fields(body, address)), dict(self.fields(again, address))
                self.assertEqual({**was, **typed, 'action_token': kept['action_token']}, kept)
                self.assertNotEqual(was['action_token'], kept['action_token'])
                self.assertEqual([303, 200], [hop[1] for hop in self.press(browser, again, address)])
                self.assertEqual({'motdtitle': kept['subject'], 'motdbody': kept['body']}, {name: self.table('motd')[ident][name] for name in ('motdtitle', 'motdbody')})
        body = self.at(browser, address)
        self.query('DELETE FROM motd WHERE motditem=?', [ident])
        self.small(self.press(browser, body, address, body='Mine'), 404, GONE)
        self.small(self.follow(browser, address), 404, GONE)
        self.assertEqual({}, self.table('motd'))

    # A poll ---------------------------------------------------------------------------------------------------------

    def test_a_poll_is_written_and_voted_on(self):
        """The page as it opens, "Post It", and what is stored: as 1.1.2 stored one, its slashes and its empty answers too. "More about it" may be empty. A player votes on it."""
        browser, reader = self.sign_in(), self.sign_in(READER)
        body = self.at(browser, POLL)
        self.assertEqual(('Write a Poll', ('motd.php', 'Messages'), [('motd.php?op=add', 'Message', False), ('motd.php?op=addpoll', 'Poll', True)]), (title(body), way(body), picks(body)))
        self.assertEqual({'motd-poll-subject': ('The question', ''), 'motd-poll-body': ('More about it', 'You can leave this empty.')}, {name: (box['label'], box['help']) for name, box in boxes(body).items()})
        self.assertEqual(([''] * 5, '', 10), answers(body))
        self.assertIn(f"Post It</button><p class=\"rz-ssave-said\">{UP.replace(chr(39), '&#039;')}</p></div></form>", main(body))
        for words, opt, stored in (("It's `^yours`0 \\ to choose", ['Harvest', "Rowan's \\ <b>", '', '`4 `0', 'Frost'], ['Harvest', "Rowan\\'s \\\\ <b>", '', '', 'Frost']), ('', ['Yes', 'No', '', '', ''], ['Yes', 'No', '', '', ''])):
            with self.subTest(words=words):
                self.query('DELETE FROM motd')
                body = self.saved(self.press(browser, self.at(browser, POLL), POLL, subject="Which 'festival'?", body=words, opt=opt), "Posted: Which 'festival'?")
                row = self.last('motd')
                self.assertEqual(("Which 'festival'?", self.stored_poll(re.sub(r"(['\\])", r'\\\1', words), stored), '1', str(self.accounts[STAFF])), (row['motdtitle'], row['motdbody'], str(row['motdtype']), str(row['motdauthor'])))
                self.assertEqual([("Which 'festival'?", f'Farmboy {STAFF}, today', True)], items(body))
                read = reader.request('motd.php')[2]
                shown = [html.unescape(re.sub('<[^>]*>', '', words_)) for words_ in re.findall(r"<span class='rz-poll-text'>(.*?)</span> <span class='rz-poll-votes'>", main(read).split('</article>')[0])]
                self.assertEqual([re.sub('`.', '', answer) for answer in opt if re.sub('`.', '', answer).strip()], shown)
                # With nothing more said about it the group's name is the question itself, which stands over it already: for a screen reader alone (maintenance task 89).
                self.assertEqual([('rz-poll-question', "It's yours \\ to choose")] if words else [('rz-sr', "Which 'festival'?")],
                                 [(kind, u(re.sub('<[^>]*>', '', name))) for kind, name in re.findall(r"<fieldset class='rz-poll'><legend class='([^']*)'>(.*?)</legend>", main(read), re.S)])
                fields = next(dict(fields) for action, fields in self.forms_of(read) if action == 'motd.php?op=vote' and dict(fields)['motditem'] == str(row['motditem']))
                hops = self.follow(reader, 'motd.php?op=vote', {**fields, 'choice': '1'})
                self.assertEqual(200, hops[-1][1])
                self.assertEqual([(str(self.accounts[READER]), '1')], [(str(vote['account']), str(vote['choice'])) for vote in self.query('SELECT * FROM pollresults WHERE motditem=?', [row['motditem']])])

    @staticmethod
    def forms_of(body):
        forms = Forms()
        forms.feed(body)
        return forms.forms

    def test_a_polls_refusals_keep_every_answer(self):
        """No words in the question, none or one answer with words, everything too long, and all of it at once: why beside each, every box kept, and nothing posted. Until this task
        a refused poll lost its answers, and one without any was posted."""
        browser = self.sign_in()
        opt = ['Harvest', "Rowan's \\ `4x`0 <b>\"", '', '  ', LONG]
        tries = [({'subject': ''}, {'motd-poll-subject': WORDLESS}), ({'subject': '`4`0'}, {'motd-poll-subject': WORDLESS}), ({'subject': 'W' * 201}, {'motd-poll-subject': 'Too long. It holds 200 letters, and this has 201.'}),
                 *(({'opt': few}, {'motd-poll-opt-1': ANSWERS}) for few in ([''] * 5, ['', 'One', '', '', ''], ['One', ' ', '`4`0', '\u200b', ''], ['   '] * 5)),
                 ({'body': 'w' * 65536}, {'motd-poll-body': 'Too long. It holds 65,535 bytes, and this has 65,536.'}),
                 ({'body': "'" * 40000}, {'motd-poll-body': 'Too long. This and the answers hold 65,535 bytes in all, with a few for each answer.'}),
                 ({'opt': ['w' * 40000, 'x' * 40000, '', '', '']}, {'motd-poll-opt-1': 'Too long. This and the answers hold 65,535 bytes in all, with a few for each answer.'}),
                 ({'subject': '', 'body': 'w' * 65536, 'opt': ['One', '', '', '', '']}, {'motd-poll-subject': WORDLESS, 'motd-poll-body': 'Too long. It holds 65,535 bytes, and this has 65,536.', 'motd-poll-opt-1': ANSWERS})]
        for typed, wrong in tries:
            with self.subTest(typed=str(typed)[:80]):
                body = self.at(browser, POLL)
                sent = {'subject': 'Which?', 'body': 'Choose \\ well', 'opt': opt, **typed}
                again = self.refused(self.press(browser, body, POLL, **sent), wrong, 'Write a Poll', True)
                kept = self.fields(again, POLL)
                self.assertEqual((sent['subject'], sent['body'], sent['opt']), (dict(kept)['subject'], dict(kept)['body'], [value for name, value in kept if name == 'opt[]']))
                self.assertEqual(dict(self.fields(body, POLL))['action_token'], dict(kept)['action_token'])
        self.assertEqual({}, self.table('motd'))
        # The page that was refused can be put right, and a line break in a box of one line is a space.
        self.saved(self.press(browser, again, POLL, subject='Which?', body='', opt=['One', 'Two\nthree', '', '', '']), 'Posted: Which?')
        self.assertEqual(self.stored_poll('', ['One', 'Two three', '', '', '']), self.last('motd')['motdbody'])
        for bad in ([('opt', 'x')], [('opt[a]', 'x')], [('opt[][]', 'x')], [('opt[]', 'x')] * 101, []):
            fields = [(name, value) for name, value in self.fields(self.at(browser, POLL), POLL) if name != 'opt[]']
            self.small(self.follow(browser, POLL, [*fields, *bad]), 400, TAKEN)
        self.assertEqual(1, len(self.table('motd')))

    def test_more_answers_keeps_everything_typed(self):
        """Five more boxes each time, with no script, to a hundred and no further, whatever else is wrong; the page comes back at the first new one."""
        browser = self.sign_in()
        body = self.at(browser, POLL)
        token = dict(self.fields(body, POLL))['action_token']
        opt = ['One \\', '', "Three's", '', '`4']
        for count in range(10, 105, 5):
            hops = self.press(browser, body, POLL, 'more', subject='', body='Some \\ words', opt=opt)
            self.assertEqual([200], [hop[1] for hop in hops])
            body = hops[-1][3]
            opt = [*opt, *[''] * 5]
            self.assertEqual((opt, '', count + 5 if count < 100 else None), answers(body))
            fields = dict(self.fields(body, POLL))
            self.assertEqual(('', 'Some \\ words', token), (fields['subject'], fields['body'], fields['action_token']))
            self.assertNotIn('rz-srefused', body)
        self.whole(body)
        opt[99] = 'The hundredth'
        hops = self.press(browser, body, POLL, 'more', opt=opt)
        self.assertEqual((opt, '', None), answers(hops[-1][3]))
        again = self.refused(self.press(browser, hops[-1][3], POLL), {'motd-poll-subject': WORDLESS}, 'Write a Poll', True)
        self.assertEqual(opt, answers(again)[0])
        self.saved(self.press(browser, again, POLL, subject='A hundred'), 'Posted: A hundred')
        self.assertIn('i:99;s:13:"The hundredth";', self.last('motd')['motdbody'])
        self.assertEqual(['One \\', "Three's", 'The hundredth'], [html.unescape(words) for words in re.findall(r"<span class='rz-poll-text'>([^<]*)</span>", self.at(browser, 'motd.php'))])

    def test_a_poll_of_before_reads_and_votes_as_it_did_and_is_never_changed(self):
        """One 1.1.2 or an earlier release stored, with its votes: shown and voted on as ever; its number at a message's address is refused with why."""
        ident = self.poll("Old poll", "It\\'s \\\\ old", ['Red', '  ', "O\\'Reilly", '', 'Blue'], ago=8640000)
        self.query('INSERT INTO pollresults (choice,account,motditem) VALUES (2,424242,?)', [ident])
        before = self.table('motd')
        browser, reader = self.sign_in(), self.sign_in(READER)
        read = reader.request('motd.php')[2]
        self.assertIn("<legend class='rz-poll-question'>It's \\ old</legend>", html.unescape(read))
        self.assertEqual([('Red', '0 votes'), ("O'Reilly", '1 vote'), ('Blue', '0 votes')], [(html.unescape(name), votes) for name, votes in re.findall(r"<span class='rz-poll-text'>([^<]*)</span> <span class='rz-poll-votes'>([^<]*)</span>", read)])
        hops = self.follow(reader, 'motd.php?op=vote', {**dict(self.form(read, 'motd.php?op=vote')), 'choice': '4'})
        self.assertEqual((200, 'Your vote is in: Blue.'), (hops[-1][1], done(hops[-1][3])))
        self.assertEqual(['2', '4'], sorted(str(row['choice']) for row in self.query('SELECT choice FROM pollresults WHERE motditem=?', [ident])))
        for method in (None, {'subject': 'x', 'body': 'x'}):
            self.small(self.follow(browser, f'{NEW}&id={ident}', method), 400, "A poll can't be changed once it's up. Nothing was changed.")
        self.assertNotIn(f'op=add&amp;id={ident}', self.at(browser, 'motd.php').replace(f'op=add&id={ident}', f'op=add&amp;id={ident}'))
        self.assertEqual(before, self.table('motd'))

    # Both -----------------------------------------------------------------------------------------------------------

    def test_a_polls_votes_go_with_it_and_others_stay(self):
        """"Delete" asks on the card with the title, "Cancel" leads back; the answer deletes the one row, and a poll's votes in the same transaction: with the votes refused by the database
        the poll stays too. The votes of another poll stay, and so do those that a poll deleted before left behind."""
        message, poll, other = self.message('To go'), self.poll(MARKUP), self.poll('To stay')
        for motd, voters in ((poll, 3), (other, 2), (999999, 2), (message, 1)):
            for account in range(voters):
                self.query('INSERT INTO pollresults (choice,account,motditem) VALUES (0,?,?)', [account + 1, motd])
        votes = lambda: {motd: len(self.query('SELECT resultid FROM pollresults WHERE motditem=?', [motd])) for motd in (poll, other, 999999, message)}
        browser = self.sign_in()

        def ask(ident):
            address = f'motd.php?op=del&id={ident}'
            hops = self.press(browser, self.at(browser, 'motd.php'), address)
            self.assertEqual([200], [hop[1] for hop in hops])
            self.whole(hops[-1][3])
            self.assertEqual(('Message of the Day', ('motd.php', 'Messages')), (title(hops[-1][3]), way(hops[-1][3])))
            return address, hops[-1][3], flat(staff.QUESTION.search(hops[-1][3])[1])

        address, body, said = ask(poll)
        plain = ' '.join(re.sub('`.', '', MARKUP).split())
        self.assertEqual(f'Delete This Poll? {plain} It is deleted for good, with its answers and its votes: players no longer see it or its results in the Message of the Day. Delete the poll Cancel', said)
        self.assertIn("<a class='button' href=\"motd.php\">Cancel</a>", body)
        self.assertEqual({poll: 3, other: 2, 999999: 2, message: 1}, votes())
        self.query(f'ALTER TABLE motd ADD CONSTRAINT notices_fixture CHECK (motdtype<>9)')
        self.query('CREATE TABLE notices_fixture_votes (resultid INT UNSIGNED NOT NULL, FOREIGN KEY (resultid) REFERENCES pollresults(resultid)) ENGINE=InnoDB')
        try:
            self.query('INSERT INTO notices_fixture_votes SELECT MIN(resultid) FROM pollresults WHERE motditem=?', [poll])
            self.small(self.press(browser, body, address), 500, WRONG)
            self.expected_errors += 1
            self.assertEqual(({poll: 3, other: 2, 999999: 2, message: 1}, {message, poll, other}), (votes(), set(self.table('motd'))))
        finally:
            self.query('DROP TABLE notices_fixture_votes')
            self.query('ALTER TABLE motd DROP CONSTRAINT notices_fixture')
        address, body, _ = ask(poll)
        self.saved(self.press(browser, body, address), 'Deleted: ' + re.sub('`.', '', MARKUP))
        self.assertEqual(({poll: 0, other: 2, 999999: 2, message: 1}, {message, other}), (votes(), set(self.table('motd'))))
        address, body, said = ask(message)
        self.assertEqual('Delete This Message? To go It is deleted for good: players no longer see it in the Message of the Day. Delete the message Cancel', said)
        self.saved(self.press(browser, body, address), 'Deleted: To go')
        self.assertEqual({poll: 0, other: 2, 999999: 2, message: 1}, votes())
        # Changed or gone since the question; an answer it has not.
        address, body, _ = ask(other)
        self.small(self.press(browser, body, address, confirmed='2'), 400, 'That answer is not one the question offered. Nothing was changed.', ('Go back', 'motd.php'), 'Message of the Day')
        address, body, _ = ask(other)
        self.query("UPDATE motd SET motdtitle='Renamed' WHERE motditem=?", [other])
        self.small(self.press(browser, body, address), 409, EXPIRED)
        address, body, _ = ask(other)
        self.query('DELETE FROM motd WHERE motditem=?', [other])
        self.small(self.press(browser, body, address), 404, GONE)

    def test_a_form_twice_twice_at_once_and_after_a_sign_out(self):
        """Each form sent again, twice at once, without its token, with somebody else's and after a sign-out: one write, and the small page for the rest."""
        browser = self.sign_in()
        ident, poll = self.message(), self.poll()
        good = {NEW: {'subject': 'Twice', 'body': 'Twice'}, f'{NEW}&id={ident}': {'subject': 'Twice', 'body': 'Twice'}, POLL: {'subject': 'Twice', 'opt': ['A', 'B', '', '', '']}}
        for address, typed in good.items():
            with self.subTest(address=address):
                fields = self.fields(self.at(browser, address), address)
                fields = [(name, typed.get(name, value)) for name, value in fields if name != 'opt[]'] + [('opt[]', value) for value in typed.get('opt', [])]
                self.assertEqual(303, browser.request(address, fields)[0])
                before = self.table('motd')
                self.small(self.follow(browser, address, fields), 409, EXPIRED)
                self.assertEqual(before, self.table('motd'))
                fresh = dict(self.fields(self.at(browser, address), address))['action_token']
                fields = [(name, fresh if name == 'action_token' else 'At once' if name == 'subject' else value) for name, value in fields]
                with ThreadPoolExecutor(2) as pool:
                    codes = sorted(pool.map(lambda _: browser.request(address, fields)[0], range(2)))
                self.assertEqual([303, 409], codes)
                self.assertEqual(0 if 'id=' in address else 1, len(self.table('motd')) - len(before))
                before = self.table('motd')
                for token in ('f' * 64, '', None):
                    self.at(browser, address)
                    self.small(self.follow(browser, address, [(name, token if name == 'action_token' else value) for name, value in fields if name != 'action_token' or token is not None]), 409, EXPIRED)
                other = self.sign_in(OTHER)
                theirs = dict(self.fields(self.at(other, address), address))['action_token']
                self.at(browser, address)
                self.small(self.follow(browser, address, [(name, theirs if name == 'action_token' else value) for name, value in fields]), 409, EXPIRED)
                for csrf in ('0' * 64, ''):
                    self.small(self.follow(browser, address, [(name, csrf if name == 'csrf_token' else value) for name, value in fields]), 403, OLD, heading='Message of the Day')
                new = self.sign_in()
                self.small(self.follow(new, address, fields), 403, OLD, heading='Message of the Day')
                self.assertIn(self.follow(browser, address, fields)[-1][1], (403, 200))
                self.assertEqual(before, self.table('motd'))
                browser = new
        for at in (ident, poll):
            address = f'motd.php?op=del&id={at}'
            question = self.press(browser, self.at(browser, 'motd.php'), address)[-1][3]
            fields = self.fields(question, address)
            with ThreadPoolExecutor(2) as pool:
                self.assertEqual([303, 404], sorted(code if code != 409 else 404 for code in pool.map(lambda _: browser.request(address, fields)[0], range(2))))
            self.assertNotIn(at, self.table('motd'))

    def test_an_op_there_is_not_and_who_gets_the_staffs_pages(self):
        """An address that is none, 400 for anybody; a GET of a press 405; and what a player without the flag gets, on a GET and on a POST, which didn't change."""
        ident = self.message()
        browser = self.sign_in()
        for address in ('motd.php?op=nonsense', 'motd.php?op[]=add', 'motd.php?op=0'):
            for who in (browser, self.sign_in(READER), Browser(self.port)):
                self.small(self.follow(who, address), 400, ADDRESS, heading='Message of the Day')
                who = browser = self.sign_in() if who is browser else browser
        for bad in ('-1', '1x', '4294967296', '1%27'):
            self.small(self.follow(browser, f'{NEW}&id={bad}'), 400, ADDRESS)
        self.small(self.follow(browser, 'motd.php?op=del'), 405, BUTTONS)
        self.small(self.follow(browser, f'motd.php?op=del&id={ident}'), 405, BUTTONS)
        self.small(self.follow(browser, f'{NEW}&id=99999'), 404, GONE)
        for name, value in (('motdauthor', '1'), ('opt[]', 'x'), ('more', '1')):
            fields = self.fields(self.at(browser, NEW), NEW)
            self.small(self.follow(browser, NEW, [*fields, (name, value)]), 400, TAKEN)
        fields = [(name, value) for name, value in self.fields(self.at(browser, NEW), NEW) if name != 'body']
        self.small(self.follow(browser, NEW, fields), 400, TAKEN)
        self.small(self.follow(browser, f'{NEW}&id={ident}', [*self.fields(self.at(browser, f'{NEW}&id={ident}'), f'{NEW}&id={ident}'), ('changedate', 'yes')]), 400, TAKEN)
        before = self.table('motd')
        for flag in ('SU_POST_MOTD', 'SU_EDIT_COMMENTS', 'SU_EDIT_USERS', 'SU_EDIT_CONFIG', 'SU_IS_TRANSLATOR', 'SU_MEGAUSER', None):
            self.query('UPDATE accounts SET superuser=?,experience=1000 WHERE acctid=?', [self.flags[flag] if flag else 0, self.accounts[KEEPER]])
            keeper = self.sign_in(KEEPER)
            with self.subTest(flag=flag):
                self.assertEqual(flag == 'SU_POST_MOTD', 'rz-motd-admin' in self.at(keeper, 'motd.php'))
                for address, status in ((NEW, 200), (POLL, 200), (f'{NEW}&id={ident}', 200), (f'motd.php?op=del&id={ident}', 405)):
                    hops = self.follow(keeper, address)
                    if flag == 'SU_POST_MOTD':
                        self.assertEqual(status, hops[-1][1], address)
                    else:
                        self.small(hops, 403, "That is for the game's staff. Nothing was changed.", heading='Message of the Day')
                csrf = dict(self.form(self.at(keeper, 'petition.php'), 'petition.php?op=submit'))['csrf_token']
                hops = self.follow(keeper, NEW, {'csrf_token': csrf, 'subject': 'Forged', 'body': 'Forged'})
                self.assertEqual((409, 1000) if flag == 'SU_POST_MOTD' else (200, 900), (hops[-1][1], int(self.query('SELECT experience FROM accounts WHERE acctid=?', [self.accounts[KEEPER]])[0]['experience'])))
                self.assertEqual(flag != 'SU_POST_MOTD', 'You are struck with a wand of forgetfulness.' in text(hops[-1][3]))
        self.assertEqual(before, self.table('motd'))
        self.query('DELETE FROM news WHERE accountid=?', [self.accounts[KEEPER]])

    def test_opened_over_a_fight_the_fight_comes_back(self):
        """A staff member in a fight opens the two pages, looks, is refused, gets more boxes, posts, changes and deletes: after each the stored links, the kept page and the fight are what they
        were, the way out leads to the list, and from there "Back to the Game" to the fight, which goes on."""
        self.setting('forestchance', 0)
        for _ in range(40):
            hero = self.fighter()
            if self.search(hero, 'forest.php')[0] == 200 and self.query('SELECT badguy FROM accounts WHERE acctid=?', [self.accounts[HERO]])[0]['badguy']:
                break
        before = self.left(HERO)
        self.assertNotEqual('', before['badguy'])
        same = lambda where: self.assertEqual(before, self.left(HERO), where)
        open_ = lambda address: self.follow(hero, address)[-1][3]
        for address, typed, refused in ((NEW, {'subject': 'From the fight', 'body': 'Words'}, {'subject': ''}), (POLL, {'subject': 'From the fight', 'opt': ['A', 'B', '', '', '']}, {'subject': ''})):
            body = open_(address)
            same(address)
            self.assertEqual(('motd.php', 'Messages'), way(body))
            self.assertNotIn('rz-staffnav', body)
            self.assertNotRegex(body, r'href="village\.php')
            for button, change, status in ((None, refused, 400), ('more' if address == POLL else 'preview', typed, 200)):
                hops = self.press(hero, body, address, button, **change)
                self.assertEqual(status, hops[-1][1])
                same((address, button))
            self.small(self.follow(hero, address, [('csrf_token', dict(self.fields(body, address))['csrf_token'])]), 400, TAKEN)
            same('a small page')
            self.saved(self.press(hero, body, address, **typed), 'Posted: From the fight')
            same('posted')
            at = self.last('motd')['motditem']
            if address == NEW:
                self.saved(self.press(hero, open_(f'{NEW}&id={at}'), f'{NEW}&id={at}', body='Changed'), 'Saved: From the fight')
                same('saved')
            question = self.press(hero, open_('motd.php'), f'motd.php?op=del&id={at}')[-1][3]
            same('asked')
            body = self.saved(self.press(hero, question, f'motd.php?op=del&id={at}'), 'Deleted: From the fight')
            same('deleted')
            self.assertEqual(('badnav.php', 'Back to the Game'), (re.sub(r'\?c=.*', '', way(body)[0]), way(body)[1]))
        status, _, fight = hero.request('badnav.php')
        self.assertEqual(200, status)
        self.assertIn('rz-main-fight', fight)
        action = next(action for action, _ in self.forms_of(fight) if 'op=fight' in action)
        fields = next(fields for to, fields in self.forms_of(fight) if to == action)
        hops = self.follow(hero, action, fields)
        self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:300])

    def fighter(self):
        kept, world.HERO = world.HERO, HERO
        try:
            return self.sign_in_hero(superuser=self.flags['SU_POST_MOTD'])
        finally:
            world.HERO = kept

    # Bounties -------------------------------------------------------------------------------------------------------

    def bounty(self, target, amount=3000, setter=0, ago=60, status=0, winner=0, closed=None):
        who = lambda value: self.accounts.get(value, value)
        self.query('INSERT INTO bounty (amount,target,setter,setdate,status,winner,windate) VALUES (?,?,?,?,?,?,?)',
                   [amount, who(target), who(setter), self.ago(ago), status, who(winner), None if closed is None else self.ago(closed)])
        return int(self.query('SELECT LAST_INSERT_ID() AS n')[0]['n'])

    def asks(self, browser, address, fields=None):
        """A request that the page that is open didn't offer any more, with the nav filter open for it."""
        self.allow(address, browser.login)
        return self.follow(browser, address, fields)

    def find(self, browser, q, show='2'):
        """The find, from the page: a 303 to an address of its own, which says the same when it's opened again."""
        hops = self.press(browser, self.at(browser, HOME), FIND, q=q, show=show)
        self.assertEqual([303, 200], [hop[1] for hop in hops])
        again = self.at(browser, re.sub(r'&c=[0-9-]+\Z', '', hops[-1][0]))
        self.assertEqual((rows(hops[-1][3]), notes(hops[-1][3])), (rows(again), notes(again)))
        self.whole(hops[-1][3])
        self.assertEqual((q[:61].strip(), show), tuple(dict(self.fields(hops[-1][3], FIND))[name] for name in ('q', 'show')))
        return hops[-1][3]

    def test_the_lists_their_rows_and_the_old_addresses(self):
        """"Bounties" by its name in the menu; the rows of each list, newest first: who set it, who won it, that nobody did, a deleted player, the Green Dragon, one that doesn't count yet
        and the total of a player with more than one open. Nothing of where anybody is. The addresses of before still open their list, their orders saying nothing."""
        [today] = [time.strftime('%Y-%m-%d', time.gmtime(self.now))]
        # Whole days ago, so that each is the day it's called at any hour (maintenance task 89b: 25 hours ago wasn't yesterday in the first hour of a day).
        won = self.bounty(BRAN, 10, ago=864000, status=1, winner=HERO, closed=259200)
        nobody = self.bounty(ROWAN, 20, BRAN, ago=864000, status=1, winner=0, closed=86400)
        gone = self.bounty(4000000, 30, 4000001, ago=864000, status=1, winner=4000002, closed=30)
        undated = self.bounty(BRAN, 40, ago=864000, status=1)
        first, second = self.bounty(BRAN, 3000, ROWAN), self.bounty(BRAN, 900, ago=86400)
        later = self.bounty(TAM, 1234567, ROWAN, ago=-3600)
        browser = self.sign_in()
        body = self.at(browser, HOME)
        self.assertEqual('Bounties', title(body))
        self.assertIn('<title>Bounties</title>', body)
        self.assertRegex(body, r'<a href="runmodule\.php\?module=dag[^"]*"[^>]*aria-current="page"[^>]*>(?:<[^>]*>)*Bounties<')
        self.whole(body)
        when = self.php_eval(f"echo date('g:i a', {self.now + 3600}), ' ', date('Y-m-d', {self.now + 3600}) === '{today}' ? 'today' : 'tomorrow';")
        close = lambda at, more='': f'runmodule.php?module=dag&manage=true&op=closebounty&id={at}{more}&admin=true'
        open_ = [('Squire 100%_Tam', [f'1,234,567 gold. Set by Yeoman Rowan. It counts from {when}.'], close(later), True),
                 ('Knight Brannock', ['900 gold. Set by the Green Dragon, yesterday.', '3,900 gold on them in all'], close(second), True), ('Knight Brannock', ['3,000 gold. Set by Yeoman Rowan, today.', '3,900 gold on them in all'], close(first), True)]
        closed = [('Knight Brannock', ['40 gold. Set by the Green Dragon, 10 days ago. Nobody won it.'], None, True), ('A deleted player', ['30 gold. Set by a deleted player, 10 days ago. Won by a deleted player, today.'], None, False),
                  ('Yeoman Rowan', ['20 gold. Set by Knight Brannock, 10 days ago. Nobody won it. It was closed yesterday.'], None, True), ('Knight Brannock', [f'10 gold. Set by the Green Dragon, 10 days ago. Won by Farmboy {HERO}, 3 days ago.'], None, True)]
        self.assertEqual(open_, rows(body))
        self.assertNotRegex(main(body), r'Degolburg|Alive|Dead|Online')
        orders = ('', '&sort=1&dir=2', '&sort=8&dir=1', '&sort=99', '&dir=x')
        for kind, there in (('1', [(name, lines, close(at, '&type=1') if at else None, face) for (name, lines, _, face), at in zip(open_ + closed, (later, second, first, 0, 0, 0, 0))]), ('2', open_), ('3', closed)):
            for order in orders:
                with self.subTest(kind=kind, order=order):
                    got = self.at(browser, f'runmodule.php?module=dag&manage=true&op=viewbounties&type={kind}{order}&admin=true')
                    self.assertEqual((there, kind), (rows(got), dict(self.fields(got, FIND))['show']))
        self.assertEqual(open_, rows(self.at(browser, 'runmodule.php?module=dag&manage=true&op=bounties&admin=true')))
        for bad in ('type=4', 'type[]=1', 'page=0', 'page=x', 'q[]=x'):
            hops = self.asks(browser, f'runmodule.php?module=dag&manage=true&op=viewbounties&{bad}&admin=true')
            self.small(hops, 400, ADDRESS, BOUNTIES)
        self.query('DELETE FROM bounty')
        for kind, said in (('2', 'No bounty is open.'), ('3', 'No bounty is closed.'), ('1', 'There are no bounties.')):
            got = self.at(browser, f'runmodule.php?module=dag&manage=true&op=viewbounties&type={kind}&admin=true')
            self.assertEqual(([], [said]), (rows(got), notes(got)))
            self.whole(got)

    def test_twenty_five_a_page(self):
        ids = [self.bounty((BRAN, ROWAN, TAM)[n % 3], n + 1) for n in range(60)]
        browser = self.sign_in()
        seen = []
        for page, count in ((1, 25), (2, 25), (3, 10), (9, 10)):
            body = self.at(browser, HOME if page == 1 else f'runmodule.php?module=dag&manage=true&op=viewbounties&type=2&page={page}&admin=true')
            got = [int(re.search(r'&id=(\d+)', address)[1]) for _, _, address, _ in rows(body)]
            self.assertEqual(count, len(got))
            self.assertEqual([(HOME if n == 1 else f'runmodule.php?module=dag&manage=true&op=viewbounties&type=2&page={n}&admin=true', n == min(page, 3)) for n in (1, 2, 3)],
                             [(u(href), bool(on)) for href, on, number in re.findall(r"<a class='rz-tap button(?: rz-pager-current)?' href=\"([^\"]*)\"( aria-current='page')?>(\d+)</a>", main(body))])
            seen += got if page < 4 else []
        self.assertEqual(ids[::-1], seen)
        # Closed on the third page, the list comes back at the third page, and at the last where that is gone.
        self.query('DELETE FROM bounty WHERE bountyid<?', [ids[9]])
        third = 'runmodule.php?module=dag&manage=true&op=viewbounties&type=2&page=3&admin=true'
        body = self.at(browser, third)
        [(_, _, address, _)] = rows(body)
        question = self.press(browser, body, address)[-1][3]
        self.assertEqual(('Bounties', (third, 'Bounties')), (title(question), way(question)))
        self.assertEqual(25, len(rows(self.saved(self.press(browser, question, address), 'Closed: 10 gold on Knight Brannock.', third))))

    def test_the_find_looks_in_all_three_and_never_stops_the_page(self):
        """Each of the three by a name, a part of one, letters with others between, and one with % and _, which stand for themselves; colour codes in a name are nobody's letters to type.
        By a name nobody has, with a bounty of the Green Dragon's there: none, where until this task a find by who set it stopped the page and one by who won it showed every open one."""
        dragon_, by_rowan = self.bounty(BRAN, 1), self.bounty(TAM, 2, ROWAN)
        won = self.bounty(BRAN, 3, status=1, winner=ROWAN, closed=30)
        gone = self.bounty(4000000, 4, 4000001)
        browser = self.sign_in()
        amounts = lambda body: [int(lines[0].split(' ')[0]) for _, lines, _, _ in rows(body)]
        for q, open_, closed, note in (('Rowan', [2], [3], '1 open bounty fits "Rowan".'), ('Yeoman Rowan', [2], [3], None), ('yewan', [2], [3], None), ('Brannock', [1], [3], '1 open bounty fits "Brannock".'), ('100%_', [2], [], '1 open bounty fits "100%_".'),
                                       ('%', [2], [], None), ('_', [2], [], None), ('n', [2, 1], [3], '2 open bounties fit "n".'), ('Nobody At All', [], [], 'No open bounty fits "Nobody At All".'), ('Green Dragon', [], [], None), ("'\"\\", [], [], None), ('!', [], [], None),
                                       ('W' * 90, [], [], None), ('<b>`4%s', [], [], 'No open bounty fits "<b>`4%s".')):
            with self.subTest(q=q):
                body = self.find(browser, q)
                self.assertEqual((open_, 'Clear'), (amounts(body), re.search(r'<a [^>]*href="([^"]*)"[^>]*>(Clear)</a>', main(body))[2]))
                if note:
                    self.assertEqual([note], notes(body))
                self.assertEqual(closed, amounts(self.find(browser, q, '3')))
                self.assertEqual(open_ + closed if q not in ('Rowan', 'Yeoman Rowan', 'yewan', 'Brannock', 'n') else sorted(open_ + closed, reverse=True), amounts(self.find(browser, q, '1')))
        self.assertEqual([4, 2, 1], amounts(self.find(browser, '')))
        self.assertEqual([4, 3, 2, 1], amounts(self.find(browser, '   ', '1')))
        for fields in ({'q': 'x', 'show': '9'}, {'q': ['x'], 'show': '1'}, {'q': 'x', 'show': '1', 'setter': 'y'}, {'q': b'\xff', 'show': '1'}):
            data = [*[(name, value) for name, value in self.fields(self.at(browser, HOME), FIND) if name not in ('q', 'show')], *[(name + '[]', value[0]) if isinstance(value, list) else (name, value) for name, value in fields.items()]]
            self.small(self.asks(browser, FIND, data), 400, TAKEN, BOUNTIES)

    def test_setting_one_on_one_on_several_and_on_nobody(self):
        """"Set It": the whole name or the login in any case is that player, letters of a name are everybody's who has them, on a page with a row for each; and every refusal beside its box,
        one and both at once, everything typed kept, its form still good, on whatever list it was pressed."""
        browser = self.sign_in()
        body = self.at(browser, HOME)
        self.assertEqual({'dag-contractname': ('On whom', ''), 'dag-amount': ('How much gold', '')}, {name: (boxes(body)[name]['label'], boxes(body)[name]['help']) for name in ('dag-contractname', 'dag-amount')})
        for who, name, login in (('Yeoman Rowan', 'Yeoman Rowan', ROWAN), (' yeoman rowan ', 'Yeoman Rowan', ROWAN), (ROWAN.lower(), 'Yeoman Rowan', ROWAN), ('rannock', 'Knight Brannock', BRAN), ('knight brannock', 'Knight Brannock', BRAN), ('100%_', 'Squire 100%_Tam', TAM)):
            with self.subTest(who=who):
                body = self.saved(self.press(browser, self.at(browser, HOME), SET, contractname=who, amount='500'), f'Set: 500 gold on {name}.', HOME)
                row = self.last('bounty')
                self.assertEqual((500, self.accounts[login], 0, 0, 0, None), tuple(int(row[key]) for key in ('amount', 'target', 'setter', 'status', 'winner')) + (row['windate'],))
                self.assertEqual((name, '500 gold. Set by the Green Dragon, today.'), (rows(body)[0][0], rows(body)[0][1][0]))
        before = self.table('bounty')
        nobody, locked, first = 'Nobody has that name.', "That account is locked, so it can't have a bounty.", 'Type a name first.'
        there = 'runmodule.php?module=dag&manage=true&op=viewbounties&type=1&q=Rowan&admin=true'
        for typed, wrong in (({'contractname': ''}, {'dag-contractname': first}), ({'contractname': '  '}, {'dag-contractname': first}), ({'contractname': 'Nobody <b>`4'}, {'dag-contractname': nobody}), ({'contractname': 'W' * 101}, {'dag-contractname': nobody}),
                             ({'contractname': 'Farmboy Shutout'}, {'dag-contractname': locked}), ({'contractname': LOCKED}, {'dag-contractname': locked}), *(({'amount': value}, {'dag-amount': AMOUNT}) for value in ('', '0', '-5', '1.5', '1,000', 'ten', '1e3', '1000000001', '9' * 30)),
                             ({'contractname': '', 'amount': '0'}, {'dag-contractname': first, 'dag-amount': AMOUNT})):
            for address in (HOME, there):
                with self.subTest(typed=typed, address=address):
                    save = SET if address == HOME else there.replace('viewbounties&', 'addbounty&')
                    body = self.at(browser, address)
                    fields = {'contractname': 'Yeoman Rowan', 'amount': '500', **typed}
                    again = self.refused(self.press(browser, body, save, **fields), wrong, 'Bounties')
                    kept = dict(self.fields(again, save))
                    self.assertEqual({**fields, 'action_token': dict(self.fields(body, save))['action_token']}, {name: kept[name] for name in (*fields, 'action_token')})
                    self.assertEqual(rows(body), rows(again))
        self.assertEqual(before, self.table('bounty'))
        # Several: a page with a row for each, no locked one among them, and the one whose button is pressed.
        hops = self.press(browser, self.at(browser, HOME), SET, contractname='n', amount='700')
        self.assertEqual([200], [hop[1] for hop in hops])
        asked = hops[-1][3]
        self.whole(asked)
        self.assertEqual(('Bounties', (HOME, 'Bounties')), (title(asked), way(asked)))
        self.assertIn('<h2>Whom Do You Mean?</h2>', asked)
        found = {u(name): (u(line), u(at)) for name, line, at in re.findall(r"<li class='rz-srow'>(?:<img[^>]*>|<span class=\"rz-who-none\"[^>]*></span>)<div class='rz-srow-text'><b>([^<]*)</b><small>([^<]*)</small></div><div class='rz-srow-acts'><form method=\"POST\" action=\"([^\"]*)\">", asked)}
        expected = {re.sub('`.', '', row['name']): (f"Level {row['level']}, {row['login']}.", SET) for row in self.query("SELECT name,login,level FROM accounts WHERE locked=0 AND name LIKE '%n%'")}
        self.assertEqual(expected, found)
        self.assertIn(f'{len(expected)} players fit "n". The bounty is 700 gold.', notes(asked))
        self.assertEqual(before, self.table('bounty'))
        pressed = next(fields for action, fields in self.forms_of(asked) if action == SET and dict(fields)['target'] == str(self.accounts[ROWAN]))
        # One who was locked or deleted since, one that wasn't on the page, and none at all.
        self.query('UPDATE accounts SET locked=1 WHERE acctid=?', [self.accounts[ROWAN]])
        try:
            self.refused(self.asks(browser, SET, pressed), {'dag-contractname': nobody}, 'Bounties')
        finally:
            self.query('UPDATE accounts SET locked=0 WHERE acctid=?', [self.accounts[ROWAN]])
        self.refused(self.asks(browser, SET, [(name, str(self.accounts[TAM]) if name == 'target' else 'Yeoman' if name == 'contractname' else value) for name, value in pressed]), {'dag-contractname': nobody}, 'Bounties')
        self.small(self.asks(browser, SET, [(name, 'x' if name == 'target' else value) for name, value in pressed]), 400, TAKEN, BOUNTIES)
        self.saved(self.asks(browser, SET, pressed), 'Set: 700 gold on Yeoman Rowan.', HOME)
        self.small(self.asks(browser, SET, pressed), 409, EXPIRED, BOUNTIES)
        self.assertEqual([(700, self.accounts[ROWAN])], [(int(row['amount']), int(row['target'])) for at, row in self.table('bounty').items() if at not in before])
        # More than a hundred.
        [low] = self.query('SELECT MAX(acctid) AS n FROM accounts')
        base = int(low['n']) + 1000
        self.query('INSERT INTO accounts (acctid,login,name,password,uniqueid,emailaddress) VALUES ' + ','.join(f"({base + n},'Crowd{n}','Crowdfixture {n}','x','crowd{n}','')" for n in range(101)))
        try:
            again = self.refused(self.press(browser, self.at(browser, HOME), SET, contractname='Crowdfixture', amount='5'), {'dag-contractname': 'More than 100 players fit that. Type more of the name.'}, 'Bounties')
            self.saved(self.press(browser, again, SET, contractname='Crowdfixture 7'), 'Set: 5 gold on Crowdfixture 7.', HOME)
        finally:
            self.query('DELETE FROM accounts WHERE acctid>=?', [base])

    def test_the_most_gold_on_one_player_alone_and_with_what_is_open(self):
        """1,000,000,000 is the most open on one player, what doesn't count yet with it and what is closed without; one gold more is refused beside the box, and two of the staff at once
        don't pass it together. A fight with a player who has the most is won, and pays it: with 2,147,483,647 on them, which could be set until this task, none could be."""
        browser = self.sign_in()
        self.saved(self.press(browser, self.at(browser, HOME), SET, contractname=BRAN, amount=str(MOST)), 'Set: 1,000,000,000 gold on Knight Brannock.', HOME)
        too = lambda there: f"Too much. With the {there} gold that's open on them already it would pass 1,000,000,000, the most there can be on one player."
        again = self.refused(self.press(browser, self.at(browser, HOME), SET, contractname=BRAN, amount='1'), {'dag-amount': too('1,000,000,000')}, 'Bounties')
        self.assertEqual((BRAN, '1'), tuple(dict(self.fields(again, SET))[name] for name in ('contractname', 'amount')))
        self.query('UPDATE bounty SET status=1')
        for amount, setter, ago in ((400000000, 0, 60), (99999999, ROWAN, -7200)):
            self.bounty(BRAN, amount, setter, ago)
        self.refused(self.press(browser, self.at(browser, HOME), SET, contractname=BRAN, amount='500000002'), {'dag-amount': too('499,999,999')}, 'Bounties')
        body = self.saved(self.press(browser, self.at(browser, HOME), SET, contractname=BRAN, amount='500000001'), 'Set: 500,000,001 gold on Knight Brannock.', HOME)
        self.assertIn('1,000,000,000 gold on them in all', rows(body)[0][1])
        # Two at once.
        self.query('DELETE FROM bounty')
        other = self.sign_in(OTHER)
        tries = [(who, {**dict(self.fields(self.at(who, HOME), SET)), 'contractname': ROWAN, 'amount': '600000000'}) for who in (browser, other)]
        with ThreadPoolExecutor(2) as pool:
            codes = sorted(pool.map(lambda one: one[0].request(SET, one[1])[0], tries))
        self.assertEqual(303, codes[0])
        self.assertIn(codes[1], (400, 409))
        self.assertEqual([600000000], [int(row['amount']) for row in self.table('bounty').values()])
        # The fight.
        self.query('DELETE FROM bounty')
        self.saved(self.press(browser, self.at(browser, HOME), SET, contractname=BRAN, amount=str(MOST)), 'Set: 1,000,000,000 gold on Knight Brannock.', HOME)
        self.setting('pvp', 1)
        self.query("UPDATE accounts SET gold=0,level=5,age=50,experience=5000,dragonkills=1,attack=1,defense=1,maxhitpoints=1,hitpoints=1,alive=1,loggedin=0,laston='2000-01-01 00:00:00',pvpflag='2000-01-01 00:00:00',location='Degolburg' WHERE acctid=?", [self.accounts[BRAN]])
        hero = self.fighter()
        self.query("UPDATE accounts SET gold=1000,level=5,age=50,experience=5000,attack=10000,defense=10000,hitpoints=10000,maxhitpoints=10000,playerfights=10,badguy='',bufflist='a:0:{}',location='Degolburg' WHERE acctid=?", [self.accounts[HERO]])
        address = f'pvp.php?act=attack&name={self.accounts[BRAN]}'
        for _ in range(30):
            self.allow(address, HERO)
            hops = self.follow(hero, address)
            hops = self.follow(hero, address, dict(self.form(hops[-1][3], address)))
            self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:500])
            address = 'pvp.php?op=fight'
            if self.query('SELECT status FROM bounty')[0]['status'] == 1 or str(self.query('SELECT status FROM bounty')[0]['status']) == '1':
                break
        self.assertIn('had a bounty of 1000000000 on', text(hops[-1][3]))
        row = self.last('bounty')
        self.assertEqual((1, self.accounts[HERO]), (int(row['status']), int(row['winner'])))
        self.assertGreaterEqual(int(self.query('SELECT gold FROM accounts WHERE acctid=?', [self.accounts[HERO]])[0]['gold']), MOST + 1000)
        self.assertEqual((f'Won by Farmboy {HERO}, today.'), rows(self.find(browser, 'Brannock', '3'))[0][1][0].split('today. ')[-1])

    def test_closing_a_bounty_twice_and_at_once(self):
        """"Close" asks, its lines whole; the answer closes the one, for nobody, today, and leads back to the list it came from. Its form twice, one that was won or closed meanwhile and
        one that's gone get the small page."""
        ident, other = self.bounty(BRAN, 3000, ROWAN), self.bounty(BRAN, 5)
        browser = self.sign_in()
        listed = 'runmodule.php?module=dag&manage=true&op=viewbounties&type=1&q=Rowan&admin=true'
        for number, address in ((ident, listed), (other, HOME)):
            body = self.at(browser, address)
            close = next(at for _, _, at, _ in rows(body) if f'&id={number}&' in at)
            hops = self.press(browser, body, close)
            question, amount = hops[-1][3], '3,000' if number == ident else '5'
            self.whole(question)
            self.assertEqual((200, ('Bounties', (address, 'Bounties'))), (hops[-1][1], (title(question), way(question))))
            self.assertEqual(f'Close the Bounty on Knight Brannock? Bounty {number}: {amount} gold on Knight Brannock Nobody collects its gold, and a closed bounty cannot be opened again. Close the bounty Cancel', flat(staff.QUESTION.search(question)[1]))
            before = self.table('bounty')
            fields = dict(self.fields(question, close))
            self.small(self.asks(browser, close, {**fields, 'confirmed': '2'}), 400, 'That answer is not one the question offered. Nothing was changed.', ('Go back', address), 'Bounties')
            question = self.press(browser, self.at(browser, address), close)[-1][3]
            fields = dict(self.fields(question, close))
            self.saved(self.asks(browser, close, fields), f'Closed: {amount} gold on Knight Brannock.', address)
            now = self.table('bounty')
            self.assertEqual({**before, number: {**before[number], 'status': now[number]['status'], 'windate': now[number]['windate']}}, now)
            self.assertEqual(('1', 0), (str(now[number]['status']), int(now[number]['winner'])))
            self.assertLess(abs(time.time() - time.mktime(time.strptime(now[number]['windate'], '%Y-%m-%d %H:%M:%S'))), 120)
            self.small(self.asks(browser, close, fields), 409, EXPIRED, ('Back to Bounties', address))
        at_once = self.bounty(TAM, 7)
        close = f'runmodule.php?module=dag&manage=true&op=closebounty&id={at_once}&admin=true'
        fields = self.fields(self.press(browser, self.at(browser, HOME), close)[-1][3], close)
        with ThreadPoolExecutor(2) as pool:
            self.assertEqual([303, 409], sorted(pool.map(lambda _: browser.request(close, fields)[0], range(2))))
        body, asked = self.at(browser, HOME), self.bounty(TAM, 8)
        close = close.replace(f'id={at_once}', f'id={asked}')
        body = self.at(browser, HOME)
        question = self.press(browser, body, close)[-1][3]
        body = self.at(browser, HOME)
        self.query('UPDATE bounty SET status=1,winner=?,windate=? WHERE bountyid=?', [self.accounts[HERO], self.ago(5), asked])
        before = self.table('bounty')
        self.small(self.press(browser, question, close), 409, EXPIRED, BOUNTIES)
        self.small(self.press(browser, body, close), 409, EXPIRED, BOUNTIES)
        self.query('DELETE FROM bounty WHERE bountyid=?', [asked])
        self.small(self.press(browser, body, close), 404, GONE, BOUNTIES)
        self.small(self.asks(browser, close), 405, BUTTONS, BOUNTIES)
        self.assertEqual({at: row for at, row in before.items() if at != asked}, self.table('bounty'))

    def test_clearing_none_one_and_many(self):
        """"Tidy Up" says how many are old enough and from how many days on, a tenth of the content expiry, with a button only where there's one. The question counts them, and a line says how
        many went. A tenth that's no whole number of days, 4.5 of 45, is what it says: until this task every closed bounty went."""
        day = 86400
        browser = self.sign_in()
        self.setting('expirecontent', 180)
        body = self.at(browser, HOME)
        self.assertEqual(('None was closed more than 18 days ago. Until then each stays in the list.', False), tidy(body))
        token = dict(self.fields(body, SET))['csrf_token']
        for expire, ages, days, went in ((180, (1, 17.9, 18.1), '18 days ago', 1), (180, (1, 18.1, 400), '18 days ago', 2), (45, (1, 4.4, 4.6, 5), '4.5 days ago', 2), (45, (1, 4.4), '4.5 days ago', 0), (10, (0.5, 1.1), 'a day ago', 1), (0, (0.001, 3), '', 2)):
            with self.subTest(expire=expire, ages=ages):
                self.query('DELETE FROM bounty')
                self.setting('expirecontent', expire)
                kept = [self.bounty(BRAN, 5, ago=900 * day), self.bounty(BRAN, 6, ago=900 * day, status=1)]
                closed = [self.bounty(TAM, 7, ago=900 * day, status=1, closed=int(age * day)) for age in ages]
                line, button = tidy(self.at(browser, HOME))
                count = f'{went} {"was" if went == 1 else "were"} closed more than {days} and can go. The others stay in the list.' if days else f'{went} can go.'
                self.assertEqual((count, True) if went else (f'None was closed more than {days}. Until then each stays in the list.', False), (line, button))
                if went:
                    question = self.press(browser, self.at(browser, HOME), CLEAR)[-1][3]
                    self.whole(question)
                    named = f'{went} closed {"bounty" if went == 1 else "bounties"}'
                    self.assertEqual(f"Clear the Closed Bounties? {named}{', closed more than ' + days if days else ''} Every bounty closed more than a tenth of the content expiry ago is deleted for good, with its amount, setter, target and winner."
                                     ' Open bounties are kept. Delete the closed bounties Cancel', flat(staff.QUESTION.search(question)[1]))
                    self.assertEqual(len(kept) + len(closed), len(self.table('bounty')))
                    self.saved(self.press(browser, question, CLEAR), f'Cleared: {named}.', HOME)
                self.assertEqual({*kept, *closed[:len(closed) - went]}, set(self.table('bounty')))
        # Cleared by somebody else since the page was opened, and an address of the press.
        self.setting('expirecontent', 180)
        self.bounty(TAM, 7, ago=900 * day, status=1, closed=30 * day)
        body = self.at(browser, HOME)
        self.query('DELETE FROM bounty')
        self.saved(self.press(browser, body, CLEAR), NOTHING, HOME)
        self.small(self.asks(browser, CLEAR), 405, BUTTONS, BOUNTIES)
        self.small(self.asks(browser, CLEAR, {'csrf_token': token}), 409, EXPIRED, BOUNTIES)

    def test_a_bountys_form_twice_at_once_and_after_a_sign_out_and_who_may(self):
        """"Set It" twice, at once, without its token and after a sign-out; and each flag alone: SU_EDIT_USERS opens the page and nothing else does."""
        browser = self.sign_in()
        fields = {**dict(self.fields(self.at(browser, HOME), SET)), 'contractname': BRAN, 'amount': '5'}
        with ThreadPoolExecutor(2) as pool:
            self.assertEqual([303, 409], sorted(pool.map(lambda _: browser.request(SET, fields)[0], range(2))))
        self.small(self.asks(browser, SET, fields), 409, EXPIRED, BOUNTIES)
        fresh = {**dict(self.fields(self.at(browser, HOME), SET)), 'contractname': BRAN, 'amount': '5'}
        for token in ('0' * 64, ''):
            self.at(browser, HOME)
            self.small(self.asks(browser, SET, {**fresh, 'action_token': token}), 409, EXPIRED, BOUNTIES)
        self.at(browser, HOME)
        self.small(self.asks(browser, SET, {**fresh, 'csrf_token': '0' * 64}), 403, EXPIRED, RETURN)
        new = self.sign_in()
        self.at(new, HOME)
        self.small(self.asks(new, SET, fresh), 403, EXPIRED, RETURN)
        self.assertEqual(1, len(self.table('bounty')))
        for flag in ('SU_EDIT_USERS', 'SU_POST_MOTD', 'SU_EDIT_MOUNTS', 'SU_EDIT_CONFIG', 'SU_IS_TRANSLATOR', 'SU_MEGAUSER', 'SU_EDIT_BANS'):
            if flag not in self.flags:
                continue
            with self.subTest(flag=flag):
                self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [self.flags[flag], self.accounts[KEEPER]])
                keeper = self.sign_in(KEEPER)
                for address in (HOME, SET, CLEAR, FIND):
                    self.allow(address, KEEPER)
                    body = self.follow(keeper, address)[-1][3]
                    self.assertEqual(flag in ('SU_EDIT_USERS', 'SU_MEGAUSER'), 'Set One Yourself' in body or 'Back to Bounties' in body, address)
        self.assertEqual(1, len(self.table('bounty')))


if __name__ == '__main__':
    unittest.main()
