"""The Daily News, the Message of the Day and asking for help (maintenance task 71; docs/UI-DESIGN-SPEC.md, "The Daily News", "The
Message of the Day" and "Asking for help"), played over HTTP as a player plays them.

- The news: its day and the days beside it, how many lines a page has, who sees what; and every line the shipped game and its
  modules store, found in the code, its words before and after, on the news and on a player's page.
- The Message of the Day: the ballot and its results, one vote each, the list of months.
- Asking for help: the form, each refusal with the words still there, one use, what is stored, a reported letter.
- An address that only takes a form, opened without one.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. The news' days are the server's, as the
lines' are. A module of this file's stands for a host's: it prints in the petition's form, refuses a petition and changes one.
"""
import datetime
import html
import json
import re
import threading
import time
import unittest
import urllib.parse

import test_fight_page_http as fights
from test_account_mail_http import Client
from test_dead_pages_http import words
from test_papers_http import attribute, done, forms, main, said, wayout, why

ROOT = fights.ROOT
FIXTURE = 'resurrectionnewsfixture'
BACK, YOURS, HOME = ('Back to the Game', 'badnav.php'), ('Your Mail', 'mail.php'), ('Home', 'home.php')
NEWS, MOTD, HELP = 'Daily News', 'Message of the Day', 'Ask for Help'
BORING = 'Nothing of note happened this day. All in all a boring day.'
OLD_FORM = 'That form is too old to use. Nothing was sent.'
USED = 'This petition was sent already, or its page is too old. This press sent nothing.'
SENT = 'Your petition has been sent to the server admin.'
PATIENT = 'Please be patient, most server admins have jobs and obligations beyond their game, so sometimes responses will take a while to be received.'
NO_LETTER = "That letter isn't in your mail any more."
PAGEINFO = 'Session diagnostics intentionally omitted.'
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'News Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	$does = (string)getsetting('fixture_news', '');
	if ($hook==='petitionform' && $does!=='') output("`2The host's own question.`0`n");
	if ($hook==='addpetition' && $does==='refuses') { $args['cancelpetition'] = true; $args['cancelreason'] = 'The `^host`0 says <no>, and why.'; }
	if ($hook==='addpetition' && $does==='adds') $args['host'] = 'A word of the host';
	if ($hook==='footer-news' && $does==='leads') { addnav('Other'); addnav('The Fixture Glade','runmodule.php?module=NAME'); }
	return $args;
}
"""
TAUNT = [True, 'taunts', '`5"`6Just wait for my revenge, `4%s`6. It will be swift!`5" %s declares.', '`^A Hell Hound`0', 'Farmboy Ann']
SAID = '<p class="rz-newssaid">&quot;Just wait for my revenge, A Hell Hound. It will be swift!&quot; Farmboy Ann declares.</p>'
ANN, BOB = 'Farmboy Ann', 'Farmgirl Bo'
SLAIN = f'<b>{ANN}</b> has been slain'
# Every line the game and its modules store, by the file and the text as the code writes it: its text, its values, and what the
# line looks like. test_every_stored_line_is_in_this_list() finds them in the code. A text the code puts together is here once
# for each of what it can be.
LINES = {
    ('modules/dag/misc_functions.php', "`4%s`3 collected `4%s`3 gold bounty by turning in `4%s`3's head!"): [((ANN, 400, BOB), f"<b>{ANN}</b> collected 400 gold bounty by turning in <b>{BOB}</b>'s head!")],
    ('modules/outhouse.php', '`2Always cool, %s`2 was seen walking around with a long string of toilet paper stuck to her foot.`n'):
        [((ANN,), f'Always cool, {ANN} was seen walking around with a long string of toilet paper stuck to her foot.')],
    ('modules/outhouse.php', '`2Always cool, %s`2 was seen walking around with a long string of toilet paper stuck to his foot.`n'):
        [((ANN,), f'Always cool, {ANN} was seen walking around with a long string of toilet paper stuck to his foot.')],
    ('modules/lovers/lovers_seth.php', '`@%s`@ and %s`@ were seen heading up the stairs in the inn together.`0'):
        [((ANN, '`^Seth'), f"{ANN} and <span class='colLtYellow'>Seth</span> were seen heading up the stairs in the inn together.")],
    ('modules/lovers/lovers_seth.php', '`&%s`& and %s`& are joined today in joyous matrimony!!!'): [((ANN, '`^Seth'), f"{ANN} and <span class='colLtYellow'>Seth</span> are joined today in joyous matrimony!!!")],
    ('modules/lovers/lovers_violet.php', '`@%s`@ and %s`@ were seen heading up the stairs in the inn together.`0'):
        [((ANN, '`5Violet'), f"{ANN} and <span class='colDkMagenta'>Violet</span> were seen heading up the stairs in the inn together.")],
    ('modules/lovers/lovers_violet.php', '`&%s`& and %s`& are joined today in joyous matrimony!!!'): [((ANN, '`5Violet'), f"{ANN} and <span class='colDkMagenta'>Violet</span> are joined today in joyous matrimony!!!")],
    ('modules/lovers.php', '`$%s`$ has left %s`$ to pursue "other interests."`0'): [(('`5Violet', ANN), f"<span class='colDkMagenta'>Violet</span> has left {ANN} to pursue &quot;other interests.&quot;")],
    ('modules/goldmine.php', '%s was completely buried after becoming greedy digging in the mines.'): [((ANN,), f'{ANN} was completely buried after becoming greedy digging in the mines.')],
    ('modules/glowingstream.php', '%s encountered strange powers in the forest, and was not seen again.'): [((ANN,), f'{ANN} encountered strange powers in the forest, and was not seen again.')],
    ('modules/game_fivesix.php', '%s won %s gold after rolling %s sixes in the %s.'): [((ANN, 300, 6, 'Dark Horse Tavern'), f'{ANN} won 300 gold after rolling 6 sixes in the Dark Horse Tavern.')],
    ('pvp.php', '`4%s`3 defeated `4%s`3 by sneaking into their room in the inn!'): [((ANN, BOB), f'<b>{ANN}</b> defeated <b>{BOB}</b> by sneaking into their room in the inn!')],
    ('pvp.php', '`4%s`3 defeated `4%s`3 in fair combat in the fields of %s.'): [((ANN, BOB, 'Degolburg'), f'<b>{ANN}</b> defeated <b>{BOB}</b> in fair combat in the fields of Degolburg.')],
    ('pvp.php', '`%%s`5 has been slain while breaking into the inn room of `^%s`5 in order to attack them.`n%s`0'):
        [((ANN, BOB, TAUNT), f'{SLAIN} while breaking into the inn room of <b>{BOB}</b> in order to attack them.{SAID}')],
    ('pvp.php', '`%%s`5 has been slain while attacking `^%s`5 in the fields of `&%s`5.`n%s`0'): [((ANN, BOB, 'Degolburg', TAUNT), f'{SLAIN} while attacking <b>{BOB}</b> in the fields of <b>Degolburg</b>.{SAID}')],
    ('prefs.php', '`#%s quietly passed from this world.'): [((ANN,), f'{ANN} quietly passed from this world.')],
    ('lib/forestoutcomes.php', '`%%s`5 has been slain %s by %s.`n%s'): [((ANN, 'in the forest', 'A Hell Hound', TAUNT), f'{SLAIN} in the forest by A Hell Hound.{SAID}'),
        ((ANN, 'in the forest', '`^A Hell Hound`0', TAUNT), f"{SLAIN} in the forest by <span class='colLtYellow'>A Hell Hound</span>.{SAID}")],
    ('lib/user/user_del.php', '`#%s was unmade by the gods.'): [((ANN,), f'{ANN} was unmade by the gods.')],
    ('lib/dragon_outcomes.php', '`#%s`# has earned the title `&%s`# for having slain the `@Green Dragon`& `^%s`# time!'):
        [((ANN, 'Page', 1), f'{ANN} has earned the title <b>Page</b> for having slain the <b>Green Dragon</b> 1 time!')],
    ('lib/dragon_outcomes.php', '`#%s`# has earned the title `&%s`# for having slain the `@Green Dragon`& `^%s`# times!'):
        [((ANN, 'Page', 12), f'{ANN} has earned the title <b>Page</b> for having slain the <b>Green Dragon</b> 12 times!')],
    ('lib/training_combat.php', '`3%s`3 was hunted down by their master, `^%s`3, for being truant.'): [((ANN, 'Dwiredan'), f'{ANN} was hunted down by their master, <b>Dwiredan</b>, for being truant.')],
    ('lib/training_outcomes.php', '`%%s`3 has defeated {her|his} master, `%%s`3 to advance to level `^%s`3 after `^1`3 day!!'):
        [((ANN, 'Dwiredan', 10), f'<b>{ANN}</b> has defeated {{her|his}} master, <b>Dwiredan</b> to advance to level 10 after 1 day!!')],
    ('lib/training_outcomes.php', '`%%s`3 has defeated {her|his} master, `%%s`3 to advance to level `^%s`3 after `^%s`3 days!!'):
        [((ANN, 'Dwiredan', 10, 12), f'<b>{ANN}</b> has defeated {{her|his}} master, <b>Dwiredan</b> to advance to level 10 after 12 days!!')],
    ('lib/training_outcomes.php', '`%%s`5 has challenged their master, %s and lost!`n%s'): [((ANN, 'Dwiredan', TAUNT), f'<b>{ANN}</b> has challenged their master, Dwiredan and lost!{SAID}')],
    ('lib/dragon_combat.php', '`&%s has slain the hideous creature known as `@The Green Dragon`&.  All across the land, people rejoice!'):
        [((ANN,), f'{ANN} has slain the hideous creature known as <b>The Green Dragon</b>. All across the land, people rejoice!')],
    ('lib/dragon_combat.php', '`%%s`5 has been slain when she encountered `@The Green Dragon`5!!!  Her bones now litter the cave entrance, just like the bones of those who came before.`n%s'):
        [((ANN, TAUNT), f'{SLAIN} when she encountered <b>The Green Dragon</b>!!! Her bones now litter the cave entrance, just like the bones of those who came before.{SAID}')],
    ('lib/dragon_combat.php', '`%%s`5 has been slain when he encountered `@The Green Dragon`5!!!  His bones now litter the cave entrance, just like the bones of those who came before.`n%s'):
        [((ANN, TAUNT), f'{SLAIN} when he encountered <b>The Green Dragon</b>!!! His bones now litter the cave entrance, just like the bones of those who came before.{SAID}')],
    ('lib/ramius_outcomes.php', '`&%s`& has been resurrected by %s`&.'): [((ANN, '`$Ramius'), f"{ANN} has been resurrected by <span class='colLtRed'>Ramius</span>.")],
    ('lib/motd.php', '%s was penalized for attempting to defile the gods.'): [((ANN,), f'{ANN} was penalized for attempting to defile the gods.')],
    ('lib/graveyard/case_haunt3.php', '`7%s`) haunted `7%s`)!'): [((ANN, BOB), f'<b>{ANN}</b> haunted <b>{BOB}</b>!')],
    ('lib/graveyard/case_haunt3.php', '`7%s`) unsuccessfully haunted `7%s`)!'): [((ANN, BOB), f'<b>{ANN}</b> unsuccessfully haunted <b>{BOB}</b>!')],
    ('lib/graveyard_combat.php', '`)%s`) has been defeated in the graveyard by %s.`n%s'): [((ANN, 'A Hell Hound', TAUNT), f'{ANN} has been defeated in the graveyard by A Hell Hound.{SAID}')],
    ('lib/installer/installer_sqlstatements.php', '`^A strange awakening takes place in the world.`0'): [((), 'A strange awakening takes place in the world.')],
}
# The first text of each call, as PHP reads it; the values of a text that is put together are joined.
FIND = r"""
$root = ROOT_FOLDER;
$found = [];
$text = static function (array $tokens): string {
    $out = '';
    foreach ($tokens as $token) if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) $out .= ($out === '' ? '' : '|') . eval('return ' . $token[1] . ';');
    return $out;
};
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = substr((string)$file, strlen($root) + 1);
    if (!str_ends_with($path, '.php') || preg_match('#^(vendor|tests|scripts|lab|\.|modules/resurrection)#', $path)) continue;
    $code = (string)file_get_contents((string)$file);
    if (!str_contains($code, 'addnews') || $path === 'lib/addnews.php') continue;
    $tokens = array_values(array_filter(token_get_all($code), static fn ($t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    foreach ($tokens as $at => $token) {
        if (!is_array($token) || !in_array($token[1], ['addnews', 'addnews_for_user'], true) || $tokens[$at + 1] !== '(') continue;
        $given = []; $deep = 0;
        for ($n = $at + 2; !($deep === 0 && in_array($tokens[$n], [',', ')'], true)); $n++) { $given[] = $tokens[$n]; $deep += $tokens[$n] === '(' ? 1 : ($tokens[$n] === ')' ? -1 : 0); }
        if (count($given) === 1 && is_array($given[0]) && $given[0][0] === T_VARIABLE) {
            foreach ($tokens as $m => $other) if (is_array($other) && $other[1] === $given[0][1] && $tokens[$m + 1] === '=') $found[] = [$path, $text([$tokens[$m + 2]])];
        } else $found[] = [$path, $text($given)];
    }
}
echo json_encode($found, JSON_THROW_ON_ERROR);
"""


def squeezed(markup):
    """Markup with every space one and none beside a block's edge."""
    markup = re.sub(r'\s+', ' ', markup).replace("'>", "'>")
    return re.sub(r'\s*(</?(?:div|p|li|ul)\b[^>]*>)\s*', r'\1', html_quotes(markup)).strip()


def html_quotes(markup):
    return re.sub(r'(?<=[>\s(])"(?=[^<>]*<)|(?<=[^=\s])"(?=[ <])', '&quot;', markup) if '&quot;' not in markup else markup


def lines(body):
    """Each line of the news as (its markup, what was said, the name of its Delete or None)."""
    found = []
    for row in re.findall(r'(?s)<li>(.*?)</li>', re.search(r"(?s)<ul class='rz-newslist'>(.*?)</ul>", body)[1]) if "<ul class='rz-newslist'>" in body else []:
        line = re.search(r'(?s)<div class=["\']rz-newsline[^>]*>(.*?)</div>', row)[1]
        spoken = re.search(r'(?s)<p class="rz-newssaid">(.*?)</p>', row)
        delete = re.search(r"<button type='submit' class='button' aria-label='([^']*)'>Delete</button>", row)
        found.append((line.strip(), spoken[1] if spoken else None, html.unescape(delete[1]) if delete else None))
    return found


def day(body):
    """The day's row: (the day before, the heading, its date, the day after)."""
    row = re.search(r"(?s)<nav class='rz-daynav'[^>]*><span>(.*?)</span><h2><time datetime='([^']*)'>(.*?)</time></h2><span>(.*?)</span></nav>", body)
    near = [(words(part), html.unescape(attribute(re.search(r'<a [^>]*>', part)[0], 'href')), attribute(re.search(r'<a [^>]*>', part)[0], 'aria-label')) if part else None for part in (row[1], row[4])]
    return near[0], words(row[3]), row[2], near[1]


def polls(body):
    """Each item: its title, who and when, its rows as (answer, votes, share, picked), and its button."""
    found = []
    for item in re.findall(r"(?s)<article class='rz-motd.*?</article>", body):
        rows = [(words(re.search(r"(?s)<span class='rz-poll-text'>(.*?)</span> <span class='rz-poll-votes'>", row)[1]), words(re.search(r"<span class='rz-poll-votes'>(.*?)</span>", row)[1]),
                 int(re.search(r'rz-fill-(\d+)', row)[1]), ' checked' in row if '<input' in row else None) for row in re.findall(r"(?s)<(?:label|li) class='rz-poll-row'>.*?</(?:label|li)>", item)]
        button = re.search(r"<button type='submit' class='([^']*)'[^>]*aria-label='([^']*)'>((?:Change Your )?Vote)</button>", item)
        meta = re.search(r"(?s)<p class='rz-motd-meta'>(.*?)</p>", item)
        found.append((words(re.search(r"(?s)<h2 class='rz-motd-title'>(.*?)</h2>", item)[1]), words(meta[1]) if meta else None, rows, (button[3], 'rz-button-primary' in button[1], html.unescape(button[2])) if button else None))
    return found


def months(body):
    """The list of months: its label, each month with whether it is picked, and its buttons."""
    form = re.search(r"(?s)<form action='motd\.php' method='GET'.*?</form>", body)
    if form is None:
        return None
    self = form[0]
    return words(re.search(r'(?s)<label[^>]*>(.*?)</label>', self)[1]), [(value, words(name), bool(picked)) for value, picked, name in re.findall(r"<option value='([^']*)'( selected)?>([^<]*)</option>", self)], \
        [words(button) for button in re.findall(r'(?s)<button[^>]*>(.*?)</button>', self)]


class NewsAndHelpHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name
    # What the tests write and read whole: put away while they run.
    TABLES = ('news', 'motd', 'pollresults', 'petitions')

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.kept_rows = {table: cls.query('SELECT * FROM ' + table) for table in cls.TABLES}
        cls.file = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.file.open('x') as out:
            out.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in ('petitionform', 'addpetition', 'footer-news'):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        cls.moderates, cls.posts = json.loads(cls.game("require 'lib/constants.php';echo json_encode([SU_EDIT_COMMENTS,SU_POST_MOTD]);"))

    @classmethod
    def tearDownClass(cls):
        try:
            cls.file.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
            for table, rows in cls.kept_rows.items():
                cls.query('DELETE FROM ' + table)
                for row in rows:
                    cls.query(f'INSERT INTO {table} (' + ','.join(f'`{name}`' for name in row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        # The news' day is the server's: no test runs over its midnight.
        left = 86400 - time.time() % 86400
        if left < 120:
            time.sleep(left + 1)
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [FIXTURE])
        for name, value in (('fixture_news', ''), ('villagename', 'Degolburg'), ('expirecontent', 0), ('motditems', 5), ('emailpetitions', 0), ('mail_send_limit', 100), ('mailsizelimit', 1024)):
            self.setting(name, value)
        for table in self.TABLES:
            self.query('DELETE FROM ' + table)

    def tearDown(self):
        ids = ','.join(str(i) for i in self.made) or '0'
        self.query(f'DELETE FROM mail WHERE msgto IN ({ids}) OR msgfrom IN ({ids})')
        self.query(f'DELETE FROM commentary WHERE author IN ({ids})')
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def hero(self, login, **fields):
        return self.player(login, **{**dict(name=login, title='', emailaddress=login.lower() + '@example.org'), **fields})

    @staticmethod
    def date(ago):
        return (datetime.datetime.now(datetime.timezone.utc) - datetime.timedelta(days=ago)).date()

    @staticmethod
    def named(date):
        return date.strftime('%A, %B ') + str(date.day) + ('' if date.year == datetime.datetime.now(datetime.timezone.utc).year else f', {date.year}')

    def line(self, ago, text, *values, who=0, schema='news'):
        self.query('INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES (?,?,?,?,?)', [text, str(self.date(ago)), who, self.serialized(list(values)) if values else '', schema])

    def message(self, title, body='Words.', when=None, poll=None, author=1):
        """A message, or a poll with these answers: its number."""
        stored = body if poll is None else self.serialized({'body': body, 'opt': poll})
        self.query('INSERT INTO motd (motdtitle,motdbody,motddate,motdtype,motdauthor) VALUES (?,?,?,?,?)', [title, stored, when or time.strftime('%Y-%m-%d 00:00:01', time.gmtime()), 0 if poll is None else 1, author])
        return int(self.query('SELECT MAX(motditem) AS n FROM motd')[0]['n'])

    def letter(self, to, sender, subject='A subject', body='Some words.', sent='2026-12-01 10:11:12'):
        self.query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES (?,?,?,?,?,0,0)', [str(sender), to, subject, body, sent])
        return int(self.query('SELECT MAX(messageid) AS n FROM mail')[0]['n'])

    def show(self, client, address, title=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, title)

    def open(self, client, address, title=None, status=200, data=None):
        return self.page(client.request(address, data), status, title)

    def form(self, body, address):
        for action, fields, _ in forms(body):
            if action == address:
                return fields
        self.fail(f'no form for {address}: ' + said(body)[:800])

    def stored(self):
        return self.query('SELECT author,status,body,pageinfo,ip,id FROM petitions ORDER BY petitionid')

    def paper(self, client):
        """What a paper leaves alone: the kept page, the links it allows, where the player goes back to."""
        row = self.row(client)
        return {'kept': self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid]), **{name: row[name] for name in ('allowednavs', 'restorepage', 'gentime', 'gentimecount', 'gensize', 'gold', 'turns')}}

    # The news ---------------------------------------------------------------------------------------------------------

    def test_the_day_and_the_days_beside_it(self):
        client = self.hero('NewsReader')
        for ago in (0, 2, 5):
            self.line(ago, f'A line of day {ago}.')
        today, oldest = self.date(0), self.date(5)

        def near(ago):
            date = self.date(ago)
            return date.strftime('%A'), f'news.php?offset={ago}', self.named(date)
        for given, ago in (('', 0), ('?offset=0', 0), ('?offset=1', 1), ('?offset=2', 2), ('?offset=4', 4), ('?offset=5', 5), ('?offset=6', 5), ('?offset=100000', 5), ('?offset=' + '9' * 40, 5),
                           ('?offset=-1', 0), ('?offset=-' + '9' * 40, 0), ('?offset=x', 0), ('?offset=', 0), ('?offset=1.5', 0), ('?offset=1e3', 0), ('?offset=0x2', 0), ('?offset=2%20', 0), ('?offset[]=2', 0),
                           ('?offset=000000000002', 2)):
            with self.subTest(given):
                body = self.show(client, 'news.php' + given, NEWS)
                date = self.date(ago)
                self.assertEqual((near(ago + 1) if ago < 5 else None, self.named(date), str(date), near(ago - 1) if ago > 0 else None), day(body))
                self.assertEqual([f'A line of day {ago}.'] if ago in (0, 2, 5) else [], [line for line, _, _ in lines(body)])
                self.assertEqual(ago not in (0, 2, 5), BORING in words(main(body)))
        # A press of each leads there, and the page after it back.
        body = self.show(client, 'news.php')
        for _ in range(5):
            body = self.page(client.request(day(body)[0][1]), 200, NEWS)
        self.assertEqual((None, str(oldest)), (day(body)[0], day(body)[2]))
        body = self.page(client.request(day(body)[3][1]), 200, NEWS)
        self.assertEqual(str(self.date(4)), day(body)[2])
        # A day of another year says which.
        self.line(400, 'Long ago.')
        date = self.date(400)
        self.assertNotEqual(today.year, date.year)
        body = self.show(client, 'news.php?offset=400')
        self.assertEqual((None, f'{date:%A, %B} {date.day}, {date.year}'), day(body)[:2])
        # Old lines go as before, and the ends with them.
        self.setting('expirecontent', 180)
        self.assertEqual(str(oldest), day(self.show(client, 'news.php?offset=400'))[2])

    def test_no_line_and_no_message(self):
        client = self.hero('NewsNone')
        body = self.show(client, 'news.php', NEWS)
        self.assertEqual((None, self.named(self.date(0)), str(self.date(0)), None), day(body))
        self.assertIn(BORING, words(main(body)))
        self.assertNotIn('From the staff', body)
        self.assertNotIn('rz-newslist', body)

    def test_the_pages_of_a_day(self):
        client = self.hero('NewsPages')
        self.line(1, 'Yesterday.')
        stored = 0
        for count, wanted in ((1, None), (50, None), (51, 2), (120, 3)):
            while stored < count:
                stored += 1
                self.line(0, f'Line {stored}.')
            for page in range(1, (wanted or 1) + 1):
                with self.subTest(count=count, page=page):
                    body = self.show(client, 'news.php' + ('' if page == 1 else f'?offset=0&page={page}'))
                    newest = count - (page - 1) * 50
                    self.assertEqual([f'Line {n}.' for n in range(newest, max(0, newest - 50), -1)], [line for line, _, _ in lines(body)])
                    found = re.search(r'(?s)<ul class="rz-also rz-people-links">((?:(?!</ul>).)*Page \d+ of.*?)</ul>', body)
                    links = [(attribute(row, 'href') if '<a' in row else None, words(row)) for row in re.findall(r'(?s)<li\b.*?</li>', found[1])] if found else None
                    if wanted is None:
                        self.assertIsNone(links)
                        continue
                    self.assertEqual(([(f'news.php?offset=0&page={page - 1}', 'Previous 50')] if page > 1 else []) + [(None, f'Page {page} of {wanted}')] + ([(f'news.php?offset=0&page={page + 1}', 'Next 50')] if page < wanted else []), links)
        # Past either end: the page at that end.
        for page, first in (('0', 120), ('-3', 120), ('x', 120), ('4', 20), ('999999999999999999999', 20)):
            self.assertEqual(f'Line {first}.', lines(self.show(client, 'news.php?page=' + page))[0][0], page)

    def test_who_reads_the_news(self):
        self.line(0, 'A good line.')
        self.query("INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES ('`%%s`5 Hidden words %s.',?,0,?,'news')", [str(self.date(0)), 'O:1:"x":0:{}'])
        self.message('`^Which night`0 for <the> hunt?', 'Pick one.', poll=['Lanterns', 'Crossbows'])
        # A visitor: Home, and no question of theirs.
        body = self.page(Client(self.port).request('news.php'), 200, NEWS)
        self.assertEqual((HOME, ['A good line.']), (wayout(body), [line for line, _, _ in lines(body)]))
        # The living: the village beside the title, no menu, the board's picture, and the message's title alone.
        client = self.hero('NewsLives')
        body = self.show(client, 'news.php', NEWS)
        self.assertEqual(('Degolburg', 'village.php'), wayout(body))
        self.assertIn('assets/scenes/board.svg', body)
        self.assertNotIn('id="rz-nav"', body)
        self.assertRegex(body, r"<p class='rz-motdline'>From the staff: <a href='motd\.php'>Which night for &lt;the&gt; hunt\?</a></p>")
        for gone in ('Hidden', 'newsdelete', 'Lanterns', 'Crossbows', 'Pick one', 'LoGD News', 'dead', 'Previous News', '-=-'):
            self.assertNotIn(gone, main(body))
        self.assertEqual(['Preferences', 'About This Game'], re.findall(r'<a [^>]*>([^<]*)</a>', re.search(r"(?s)<div class='rz-newsfoot'>(.*?)</div>", body)[1]))
        # The dead: why the Shades stand beside the title, over the news, and the graveyard and logging out in the page.
        for sex, name in ((1, 'Jane'), (0, 'Jim')):
            self.put(client.acctid, alive=0, hitpoints=0, sex=sex)
            body = self.show(client, 'news.php', NEWS)
            self.assertEqual(('The Shades', 'shades.php'), wayout(body))
            self.assertIn(f"<p class='rz-newsdead'>You&#039;re dead, {name}!</p>", body)
            self.assertLess(body.index('rz-newsdead'), body.index('rz-daynav'))
            self.assertNotIn('id="rz-nav"', body)
            foot = re.findall(r'<a href="([^"]*)">([^<]*)</a>', re.search(r"(?s)<div class='rz-newsfoot'>(.*?)</div>", body)[1])
            self.assertEqual([('graveyard.php', 'The Graveyard'), ('prefs.php', 'Preferences'), ('about.php', 'About This Game'), ('login.php?op=logout', 'Log Out')], foot)
        self.page(client.request('graveyard.php'))
        # A comment moderator: each line's Delete, named for the line, the one that cannot be read too; the staff's links keep a menu.
        staff = self.hero('NewsStaff', superuser=self.moderates)
        body = self.show(staff, 'news.php', NEWS)
        self.assertEqual([("This line can&#039;t be read. Only the staff see it.", None, 'Delete: %s Hidden words %s.'), ('A good line.', None, 'Delete: A good line.')], lines(body))
        self.assertIn('id="rz-nav"', body)
        self.assertIn('moderate.php', body)
        address, fields, _ = next(form for form in forms(body) if form[0].startswith('superuser.php?op=newsdelete'))
        asked = self.page(staff.request(address, fields), 200, NEWS)
        self.assertIn('Delete This News Line?', asked)
        self.assertEqual(2, len(self.query('SELECT newsid FROM news')))
        self.assertEqual((303, True), (lambda answer: (303 if answer[0] in (302, 303) else answer[0], answer[1]['Location'].startswith('news.php')))(staff.request(address, {**self.form(asked, address), 'confirmed': '1'})))
        self.assertEqual(['A good line.'], [row['newstext'] for row in self.query('SELECT newstext FROM news')])
        # A link a module adds keeps its menu.
        self.setting('fixture_news', 'leads')
        self.put(client.acctid, alive=1, hitpoints=100)
        body = self.show(client, 'news.php', NEWS)
        self.assertIn('id="rz-nav"', body)
        self.assertIn('The Fixture Glade', body)

    def test_a_long_line_s_delete_has_its_first_words(self):
        staff = self.hero('NewsWords', superuser=self.moderates)
        self.line(0, '`%%s`5 has been slain %s by %s.`n%s', 'W' * 25, 'in the forest', 'A Hell Hound', TAUNT)
        self.assertEqual('Delete: ' + 'W' * 25 + ' has been slain in the...', lines(self.show(staff, 'news.php'))[0][2])

    # A line of news ---------------------------------------------------------------------------------------------------

    def test_every_stored_line_is_in_this_list(self):
        found = {(path, text) for path, text in json.loads(self.php_eval(FIND.replace('ROOT_FOLDER', json.dumps(str(ROOT)))))}
        joined = {(path, text.replace('{her|his}', '|user|sex|her|his|')) for path, text in LINES}
        # The code's order of a text put together: its beginning, what is chosen, its end.
        self.assertEqual({key for key in joined if 'installer' not in key[0]}, {(path, text) for path, text in found})
        self.assertIn(next(text for path, text in LINES if 'installer' in path), (ROOT / 'lib/installer/installer_sqlstatements.php').read_text())

    def test_every_stored_line_keeps_its_words(self):
        """Its words are those sprintf_translate() gives, letter for letter, on the news and on a player's page, and it is drawn the
        same on both."""
        client = self.hero('NewsLines')
        about = self.account('NewsAbout')
        cases = []
        for (path, text), looks in LINES.items():
            for chosen in ('her', 'his') if '{her|his}' in text else ('',):
                for values, markup in looks:
                    cases.append((path, text.replace('{her|his}', chosen), values, markup.replace('{her|his}', chosen)))
        for path, text, values, _ in cases:
            self.line(0, text, *values, who=about)
        told = json.loads(self.game('chdir(' + json.dumps(str(ROOT)) + ');foreach (["constants","sanitize","output","translator","modules","tabledescriptor"] as $l) require_once "lib/$l.php"; $session=["user"=>["superuser"=>0,"prefs"=>[]],"loggedin"=>false]; define("LANGUAGE","en");'
                                    'tlschema("news"); $out=[]; foreach (json_decode(' + json.dumps(json.dumps([[text, list(values)] for _, text, values, _ in cases])).replace('$', '\\$') + ', true) as [$t,$v]) $out[]=full_sanitize($v===[] ? $t : (string)sprintf_translate($t,...$v)); echo json_encode($out);'))
        self.assertEqual(len(cases), len(told))
        # The news have the newest first; a player's page has a day's lines as they came.
        news = list(reversed(lines(self.show(client, 'news.php'))))
        self.assertEqual(len(cases), len(news))
        person = re.findall(r"(?s)<li><span class='rz-lately-day'>[^<]*</span><div class='rz-newswords'>(.*?)</div>\s*(?:<p class=\"rz-newssaid\">(.*?)</p>)?\s*</div></li>", self.show(client, f'bio.php?char={about}&tab=honors'))
        self.assertEqual(len(cases), len(person))
        tight = lambda markup: re.sub(r'\s+', '', html.unescape(re.sub(r'<[^>]*>', '', markup)))
        for (path, text, values, markup), was, (line, spoken, _), (there, there_spoken) in zip(cases, told, news, person):
            with self.subTest(path, text=text):
                self.assertEqual(re.sub(r'\s+', '', was), tight(line + (spoken or '')))
                wanted, _, wanted_said = markup.partition('<p class="rz-newssaid">')
                same = lambda one: re.sub(r'\s+', ' ', one).strip().replace('&quot;', '"').replace('&#039;', "'")
                self.assertEqual(same(wanted), same(line))
                self.assertEqual(same(wanted_said.removesuffix('</p>')), same(spoken or ''))
                self.assertEqual((line, spoken or ''), (there.split('>', 1)[1].strip(), there_spoken))

    def test_names_with_colors_of_their_own(self):
        client = self.hero('NewsNames')
        rows = [
            # Colors inside a value stay, inside the bold; one left open ends with the value, so the sentence keeps the text color.
            (('`4%s`3 defeated `4%s`3.', '`^Farmboy `$An`&n`0', '`@Bo'), "<b><span class='colLtYellow'>Farmboy </span><span class='colLtRed'>An</span><span class='colLtWhite'>n</span></b> defeated <b><span class='colLtGreen'>Bo</span></b>."),
            (('%s was completely buried after becoming greedy digging in the mines.', '`bThe `iBold'), '<b>The <i>Bold</i></b> was completely buried after becoming greedy digging in the mines.'),
            # A mark before an accented letter is no code: both show.
            (('`4%s`3 defeated `4%s`3.', 'Ann`é', 'É`ü`$lan'), "<b>Ann`&eacute;</b> defeated <b>&Eacute;`&uuml;<span class='colLtRed'>lan</span></b>."),
            (('`#Señor `é%s`# left.', 'Ñandú'), 'Se&ntilde;or `&eacute;&Ntilde;and&uacute; left.'),
            # A number is none of them, whatever colors it; a doubled mark is one that shows.
            (('`2Won `^%s`2 gold and `^1,457`2 gems, ``5.', 12), 'Won 12 gold and 1,457 gems, `5.'),
            # The line's own bold and italics, its HTML, a percent sign, and a color that is left open.
            (('`2A `bfat`b `ihog`i & <b>%s</b>, 100%% `$sure', 'x'), 'A <b>fat</b> <i>hog</i> &amp; &lt;b&gt;x&lt;/b&gt;, 100% <b>sure</b>'),
            # No arguments: the text as it is stored, its percent sign too.
            (('`^50% off at `&Pegasus`^!',), '50% off at <b>Pegasus</b>!'),
        ]
        for given, _ in rows:
            self.line(0, *given)
        accents = lambda markup: re.sub(r'&(?:eacute|Eacute|uuml|ntilde|Ntilde|uacute);', lambda found: html.unescape(found[0]), markup)
        self.assertEqual([accents(markup) for _, markup in rows], [accents(re.sub(r'\s+', ' ', line)) for line, _, _ in reversed(lines(self.show(client, 'news.php')))])
        # What was said has none of its colors, a name's neither, and stands in its own paragraph.
        self.query('DELETE FROM news')
        self.line(0, '`%%s`5 has been slain %s by %s.`n%s', '`^Ann', 'in the forest', 'Rat', [True, 'taunts', '`5"`6Ha, `4%s`6`n`bgot`b you, 100%%!`5" <%s>', '`^Ann', '`$Rat'])
        self.assertEqual([("<b><span class='colLtYellow'>Ann</span></b> has been slain in the forest by Rat.", '"Ha, Ann<br> <b>got</b> you, 100%!" &lt;Rat&gt;')],
                         [(line, re.sub(r'\s+', ' ', spoken).replace('&quot;', '"')) for line, spoken, _ in lines(self.show(client, 'news.php'))])

    # The Message of the Day -------------------------------------------------------------------------------------------

    def votes(self):
        return self.query('SELECT choice,account,motditem FROM pollresults ORDER BY resultid')

    def test_a_poll(self):
        self.query('UPDATE accounts SET name=? WHERE acctid=1', ['`^Farmboy`0 Keeper'])
        item = self.message('Which night for the hunt?', 'Pick the `$night`0.', poll=['Friday', 'Sat`^urday', '', 'Sunday'])
        client = self.hero('PollAnn')
        body = self.open(client, 'motd.php', MOTD)
        self.assertEqual(BACK, wayout(body))
        self.assertNotIn('rz-scene"', body)
        name = self.query('SELECT name FROM accounts WHERE acctid=1')[0]['name'].replace('`^', '').replace('`0', '')
        # Nobody voted: nothing is picked.
        rows = [('Friday', '0 votes', 0, False), ('Saturday', '0 votes', 0, False), ('Sunday', '0 votes', 0, False)]
        self.assertEqual([('Which night for the hunt?', f'{name}, today', rows, ('Vote', True, 'Vote: Which night for the hunt?'))], polls(body))
        for choice, account in ((0, 901), (1, 902), (1, 903), (1, 904), (3, 905)):
            self.query('INSERT INTO pollresults (choice,account,motditem) VALUES (?,?,?)', [choice, account, item])
        rows = [('Friday', '1 vote', 20, False), ('Saturday', '3 votes', 60, False), ('Sunday', '1 vote', 20, False)]
        body = self.open(client, 'motd.php', MOTD)
        self.assertEqual(rows, polls(body)[0][2])
        before, votes, paper = self.form(body, 'motd.php?op=vote'), self.votes(), self.paper(client)
        # None picked: refused, and nothing is stored.
        refused = self.open(client, 'motd.php?op=vote', MOTD, 400, before)
        self.assertIn('Pick an answer first.', said(refused))
        self.assertEqual(votes, self.votes())
        # The vote, with one press twice at once: one row, and one of them is told.
        answers = []
        threads = [threading.Thread(target=lambda: answers.append(client.request('motd.php?op=vote', {**before, 'choice': '1'}))) for _ in range(2)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join()
        self.assertEqual([302, 409], sorted(answer[0] for answer in answers))
        self.assertEqual('motd.php', next(answer[1]['Location'] for answer in answers if answer[0] == 302))
        self.assertEqual([*votes, {'choice': '1', 'account': str(client.acctid), 'motditem': str(item)}], self.votes())
        body = self.open(client, 'motd.php', MOTD)
        self.assertEqual('Your vote is in: Saturday.', done(body))
        self.assertEqual(([('Friday', '1 vote', 17, False), ('Saturday', '4 votes', 67, True), ('Sunday', '1 vote', 17, False)], ('Change Your Vote', False, 'Change Your Vote: Which night for the hunt?')), polls(body)[0][2:])
        self.assertIsNone(done(self.open(client, 'motd.php')))
        # Changed: still one.
        self.assertEqual(302, client.request('motd.php?op=vote', {**self.form(body, 'motd.php?op=vote'), 'choice': '0'})[0])
        self.assertEqual([*votes, {'choice': '0', 'account': str(client.acctid), 'motditem': str(item)}], self.votes())
        body = self.open(client, 'motd.php')
        self.assertEqual(('Your vote is in: Friday.', [True, False, False]), (done(body), [row[3] for row in polls(body)[0][2]]))
        self.assertEqual(paper, self.paper(client))
        # An old form, another player's, an answer that is none, and a GET change nothing.
        votes, form = self.votes(), self.form(body, 'motd.php?op=vote')
        other = self.hero('PollBo')
        for status, who, address, data in ((409, client, 'motd.php?op=vote', {**before, 'choice': '3'}), (403, other, 'motd.php?op=vote', {**form, 'choice': '3'}), (400, client, 'motd.php?op=vote', {**form, 'choice': '2'}),
                                           (400, client, 'motd.php?op=vote&month=x', {**form, 'choice': '3'}), (403, client, 'motd.php?op=vote', None), (403, client, f'motd.php?op=vote&motditem={item}&choice=3', None)):
            self.open(who, address, MOTD, status, data)
            self.assertEqual(votes, self.votes(), address)
        # A visitor has the results, without a ballot.
        body = self.page(Client(self.port).request('motd.php'), 200, MOTD)
        self.assertEqual((HOME, [('Friday', '2 votes', 33, None), ('Saturday', '3 votes', 50, None), ('Sunday', '1 vote', 17, None)], None), (wayout(body), *polls(body)[0][2:]))
        self.assertNotIn('op=vote', body)

    def test_a_poll_that_cannot_be_read_and_the_staff_s_own(self):
        broken = self.message('A broken poll')
        self.query('UPDATE motd SET motdtype=1 WHERE motditem=?', [broken])
        words_ = self.message("The <b>gates'", 'Open `$now\nand later')
        client = self.hero('PollReader')
        body = self.open(client, 'motd.php')
        self.assertEqual([[], None], list(next(item for item in polls(body) if item[0] == 'A broken poll')[2:]))
        self.assertNotIn('op=vote', body)
        self.assertNotIn('rz-motd-admin', body)
        self.assertIn("<div class='rz-motd-body'>Open <span class='colLtRed'>now<br>\nand later</span></div>", body)
        staff = self.hero('PollStaff', superuser=self.posts)
        body = self.open(staff, 'motd.php', MOTD)
        named = {attribute(tag, 'aria-label') or words(inner): words(inner) for tag, inner in re.findall(r"(?s)(<(?:a|button)\b[^>]*class='button'[^>]*>)(.*?)</(?:a|button)>", main(body))}
        self.assertEqual({'Add a message': 'Add a message', 'Add a poll': 'Add a poll', "Edit: The <b>gates'": 'Edit', "Del: The <b>gates'": 'Del', 'Del: A broken poll': 'Del'},
                         {name: text for name, text in named.items() if name not in ('Refresh', 'Add', "Show that month's messages")})
        self.assertIn('Delete This Message?', self.open(staff, f'motd.php?op=del&id={words_}', MOTD, 200, self.form(body, f'motd.php?op=del&id={words_}')))
        # Whoever tries to write one without the right to: the wand, on their own press alone.
        self.open(client, 'motd.php?op=add', MOTD, 403)
        token = self.form(self.open(client, 'petition.php'), 'petition.php?op=submit')['csrf_token']
        before = int(self.row(client)['experience'])
        self.assertIn('wand of forgetfulness', said(self.open(client, 'motd.php?op=add', MOTD, 200, {'csrf_token': token})))
        self.assertEqual(round(before * 0.9), int(self.row(client)['experience']))

    def test_the_months(self):
        client = self.hero('MonthReader')
        # No message: a line, and no list.
        body = self.open(client, 'motd.php', MOTD)
        self.assertIn("The staff haven't written a message yet.", said(body))
        self.assertIsNone(months(body))
        self.assertIn("<h2 class='rz-talkplace-head'>Commentary</h2>", body)
        # One month, the newest: six messages, of which the page shows five; the list opens them all.
        for n in range(1, 7):
            self.message(f'Message {n}', when=f'2025-11-0{n} 12:00:00')
        body = self.open(client, 'motd.php', MOTD)
        self.assertEqual([f'Message {n}' for n in range(6, 1, -1)], [item[0] for item in polls(body)])
        self.assertEqual(('Older messages', [('2025-11', 'November 2025', False)], ['Show']), months(body))
        self.assertNotIn('data-rz-autosubmit', body)
        self.assertGreater(body.index('Older messages'), body.index('Message 2'))
        body = self.open(client, 'motd.php?month=2025-11', MOTD)
        self.assertEqual([f'Message {n}' for n in range(6, 0, -1)], [item[0] for item in polls(body)])
        self.assertRegex(polls(body)[0][1], r', November 6, 2025$')
        self.assertIn("<time class='rz-motd-date' datetime='2025-11-06T12:00:00+00:00'>November 6, 2025</time>", body)
        # Several: each by its name and year, the newest first, the one that is open picked, the list over its messages.
        poll = self.message('An old poll', poll=['Yes', 'No'], when='2025-08-31 23:59:59')
        self.message('A summer word', when='2024-07-01 00:00:00')
        listed = [('2025-11', 'November 2025'), ('2025-08', 'August 2025'), ('2024-07', 'July 2024')]
        self.assertEqual([(*month, False) for month in listed], months(self.open(client, 'motd.php'))[1])
        body = self.open(client, 'motd.php?month=2025-08', MOTD)
        self.assertEqual(('Messages from', [(*month, month[0] == '2025-08') for month in listed], ['Show']), months(body))
        self.assertLess(body.index('Messages from'), body.index('An old poll'))
        self.assertRegex(body, r"<li><a href='motd\.php'>The Newest Messages</a></li>")
        # A vote on an older month's page comes back to that month.
        status, headers, _ = client.request('motd.php?op=vote&month=2025-08', {**self.form(body, 'motd.php?op=vote&month=2025-08'), 'choice': '1'})
        self.assertEqual((302, 'motd.php?month=2025-08'), (status, headers['Location']))
        self.assertEqual([{'choice': '1', 'account': str(client.acctid), 'motditem': str(poll)}], self.votes())
        self.assertEqual('Your vote is in: No.', done(self.open(client, headers['Location'])))
        # A month with none, inside the list and outside every calendar the database has.
        for month, name in (('2025-10', 'October 2025'), ('0000-01', 'January 0000'), ('0999-12', 'December 0999'), ('9999-12', 'December 9999')):
            body = self.open(client, 'motd.php?month=' + month, MOTD)
            self.assertIn('No message from that month.', said(body), month)
            self.assertEqual([], polls(body))
            self.assertEqual([(month, name)], [(value, words_) for value, words_, picked in months(body)[1] if picked])
        for month in ('x', '2025-13', '2025-1', "2025-11' OR '1"):
            self.assertIn("That isn't a month of the archives.", said(self.open(client, 'motd.php?month=' + urllib.parse.quote(month), MOTD, 400)))
        self.assertEqual(3, len(months(self.page(Client(self.port).request('motd.php'), 200, MOTD))[1]))

    def test_opening_it_puts_out_the_mark(self):
        client = self.hero('MarkReader')
        self.message('New', when='2026-01-02 03:04:05')
        self.put(client.acctid, lastmotd='2026-01-01 00:00:00')
        self.assertIn('MoTD (unread)', self.show(client, 'village.php'))
        self.open(client, 'motd.php')
        self.assertEqual('2026-01-02 03:04:05', self.row(client)['lastmotd'])
        self.assertNotIn('MoTD (unread)', self.show(client, 'village.php'))

    # Asking for help ----------------------------------------------------------------------------------------------------

    def write(self, client, address='petition.php', **fields):
        return {**self.form(self.open(client, address, HELP), 'petition.php?op=submit'), **fields}

    def send(self, client, fields):
        return client.request('petition.php?op=submit', fields)

    def sent(self, client, fields):
        """A petition that goes: what its answer shows, and shows again."""
        status, headers, body = self.send(client, fields)
        self.assertEqual(303, status, words(body)[:800])
        for _ in range(2):
            body = self.open(client, headers['Location'], HELP)
            self.assertEqual((SENT, True), (done(body), PATIENT in said(body)))
            self.assertNotIn('<form action="petition.php', body)
        return headers['Location'], body

    def again(self, answer, status, sentence, typed, left='description'):
        """A refused petition: the form again, at this status, why at its top, what was typed in its box. Its fields."""
        body = self.page(answer, status, HELP)
        self.assertEqual(sentence, why(body))
        fields = self.form(body, 'petition.php?op=submit')
        self.assertEqual(typed, fields[left])
        return fields

    @staticmethod
    def body_of(**fields):
        """What the table holds of a petition: a line for each field, after the mark every field's line begins with, and its words as they are."""
        return ''.join(f'\x1e[{name}] = {value}\n' for name, value in fields.items())

    def test_the_form(self):
        client = self.hero('HelpAnn', name='`^Farmboy`0 <Ann>')
        before = self.paper(client)
        body = self.open(client, 'petition.php', HELP)
        self.assertEqual(before, self.paper(client))
        self.assertEqual(BACK, wayout(body))
        self.assertNotIn('rz-scene"', body)
        self.assertEqual({'csrf_token', 'action_token', 'description'}, set(self.form(body, 'petition.php?op=submit')))
        self.assertIn('From Farmboy <Ann> helpann@example.org', said(body))
        self.assertIn('assets/portraits/race/human.svg', main(body))
        self.assertIn('<a href="petition.php?op=faq">New Player Help</a>', body)
        self.assertIn('<a href="motd.php">Message of the Day</a>', body)
        self.assertRegex(body, r'<label for="petition-description">What&#039;s wrong\?</label>')
        self.put(client.acctid, emailaddress='')
        self.assertIn('No email address', said(self.open(client, 'petition.php')))
        # A module's own part stands in the form, before the button.
        self.setting('fixture_news', 'speaks')
        inner = next(markup for action, _, markup in forms(self.open(client, 'petition.php')) if action == 'petition.php?op=submit')
        self.assertLess(inner.index('petition-description'), inner.index("The host's own question."))
        self.assertLess(inner.index("The host's own question."), inner.index('Send to the Staff'))
        # A visitor: two boxes in place of who it is from.
        body = self.page(Client(self.port).request('petition.php'), 200, HELP)
        self.assertEqual({'csrf_token', 'charname', 'email', 'description'}, set(self.form(body, 'petition.php?op=submit')))
        for text in ("Your character's name", 'Your email address', "Without an address the staff can't answer you."):
            self.assertIn(text, said(body))
        self.assertNotIn('From', re.sub('From the', '', said(body)))
        # A link's own words stand in the box, as before.
        fields = self.form(self.open(client, 'petition.php?problem=' + urllib.parse.quote('\nMy <words>')), 'petition.php?op=submit')
        self.assertEqual('\nMy <words>', fields['description'])
        self.assertIn("That petition couldn't be read. Nothing was sent.", said(self.open(client, 'petition.php?problem[]=x', HELP, 400)))

    def test_what_is_stored(self):
        name = '`^Ann`0 ' + '𐌀' * 48
        client = self.hero('HelpStores', name=name)
        self.assertEqual(200, len(name.encode()))
        words_ = "O'Reilly \\ <b>é</b> 😀\r\n\r\n`$red"
        # Signed in: the account's name and address, whatever the form says; a name of 200 bytes too, which could send nothing.
        location, _ = self.sent(client, self.write(client, description=words_, charname='Forged', email='forged@example.org', unverified='x'))
        self.assertEqual('petition.php?op=sent', location)
        row = {'status': '0', 'pageinfo': PAGEINFO, 'ip': '127.0.0.1', 'id': ''}
        mine = {'author': str(client.acctid), **row, 'body': self.body_of(charname=name, email='helpstores@example.org', description=words_, abuse='')}
        self.assertEqual([mine], self.stored())
        # A visitor, with an address and without; the answer is theirs alone.
        for email in ('ann@example.org', ''):
            self.query('DELETE FROM petitions')
            visitor = Client(self.port)
            location, body = self.sent(visitor, self.write(visitor, charname='Ann', email=email, description=words_))
            self.assertEqual(HOME, wayout(body))
            self.assertEqual([{'author': '0', **row, 'body': self.body_of(charname='Ann', email=email, description=words_, abuse='', unverified='Character is not logged in.')}], self.stored())
            self.assertEqual([], [cookie.name for cookie in visitor.jar if cookie.name == 'PHPSESSID'])
            for stranger in (Client(self.port), self.hero('HelpStranger' + ('A' if email else 'B'))):
                body = self.open(stranger, location, HELP)
                self.assertIsNone(done(body))
                self.form(body, 'petition.php?op=submit')
        # What a module adds is stored after them, as before.
        self.query('DELETE FROM petitions')
        self.setting('fixture_news', 'adds')
        self.sent(client, self.write(client, description='Help.'))
        self.assertEqual([self.body_of(charname=name, email='helpstores@example.org', description='Help.', abuse='', host='A word of the host')], [row_['body'] for row_ in self.stored()])

    def test_the_notice_to_the_administrator(self):
        self.setting('emailpetitions', 1)
        client = self.hero('HelpMails')
        self.mail.clear()
        self.sent(client, self.write(client, description='The bank is shut.'))
        sent = self.mail.raw()
        self.assertEqual(1, len(sent))
        self.assertIn('[charname] = HelpMails', sent[0].replace('=3D', '='))
        self.assertNotRegex(sent[0], r'\x1e|=1E')
        # Refused, and reloaded: no notice.
        self.send(client, self.write(client, description=' '))
        self.open(client, 'petition.php?op=sent')
        self.assertEqual(1, len(self.mail.raw()))

    def test_each_refusal_keeps_the_words(self):
        client, visitor = self.hero('HelpRefused'), Client(self.port)
        long_ = 'Your petition is {} too long. Shorten it and send it again. Nothing was sent.'
        letters = lambda n: f'{n} letter' + ('' if n == 1 else 's')
        cases = [(' \r\n ', "Say what's wrong first. Nothing was sent.")]
        # A letter is what a reader sees as one; the number is how many have to go from the end.
        for text, over in (('x' * 4097, 1), ('x' * 4108, 12), ('é' * 2049, 1), ('x' * 4095 + 'é', 1), ('x' * 4095 + '\r\n', 1), ('x' * 4090 + '👩‍👩‍👧', 1), ('😀' * 1030, 6), ('x' * 4094 + 'e\u0301', 1), ('x' * 4096 + 'e\u0301' * 3, 3), ('x' * 6096, 2000)):
            cases.append((text, long_.format(letters(over) if over < 1000 else f'{over:,} letters')))
        for who in (client, visitor):
            fields = self.write(who)
            for text, sentence in cases:
                with self.subTest(sentence, bytes=len(text.encode()), signed=who is client):
                    account = self.row(client)
                    next_ = self.again(self.send(who, {**fields, 'description': text}), 400, sentence, text)
                    self.assertEqual(account, self.row(client))
                    if who is client:
                        self.assertNotEqual(fields['action_token'], next_['action_token'])
                    fields = next_
            self.assertEqual([], self.stored())
            # The form that came back goes, once.
            self.sent(who, {**fields, 'description': 'x' * 4096, **({} if who is client else {'charname': 'Ann'})})
            self.assertEqual(1, len(self.stored()))
            self.again(self.send(who, {**fields, 'description': 'x' * 4096, **({} if who is client else {'charname': 'Ann'})}), 409, USED, 'x' * 4096)
            self.assertEqual(1, len(self.stored()))
            self.query('DELETE FROM petitions')
        # A visitor's name and address have a limit too, and each says its own; the other boxes keep what they held.
        fields = self.write(visitor, charname='n' * 200, email='a@example.org', description='Help.')
        kept = self.again(self.send(visitor, fields), 400, 'That name is 136 letters too long. Shorten it and send it again. Nothing was sent.', 'n' * 200, 'charname')
        self.assertEqual(('a@example.org', 'Help.'), (kept['email'], kept['description']))
        self.again(self.send(visitor, {**kept, 'charname': 'n' * 64, 'email': 'e' * 255}), 400, 'That email address is 1 letter too long. Shorten it and send it again. Nothing was sent.', 'e' * 255, 'email')
        # What is no text: a list, and bytes that are none.
        for who in (client, visitor):
            fields = self.write(who)
            answer = who.request('petition.php?op=submit', {name if name != 'description' else 'description[]': value for name, value in fields.items()})
            fields = self.again(answer, 400, "That petition couldn't be read. Nothing was sent.", '')
            self.again(self.send(who, {**fields, 'description': b'Gold \xff gone'}), 400, "That petition couldn't be read. Nothing was sent.", 'Gold ? gone')
        self.assertEqual([], self.stored())
        # An old form, another player's, and a GET: the small page, with the words to copy; nothing is written.
        other = self.write(self.hero('HelpOther'))
        for status, data in ((403, {'description': 'Kept words.'}), (403, {**other, 'description': 'Kept words.'}), (403, None)):
            account = self.row(client)
            body = self.open(client, 'petition.php?op=submit', HELP, status, data)
            self.assertIn(OLD_FORM, said(body))
            self.assertEqual(data is not None, 'Kept words.' in said(body))
            self.assertEqual(account, self.row(client))
        self.assertEqual([], self.stored())

    def test_pressed_twice_at_once(self):
        for who, more in ((self.hero('HelpTwice'), {}), (Client(self.port), {'charname': 'Ann'})):
            with self.subTest(more):
                self.query('DELETE FROM petitions')
                fields = self.write(who, description='Twice.', **more)
                answers = []
                threads = [threading.Thread(target=lambda: answers.append(self.send(who, fields))) for _ in range(3)]
                for thread in threads:
                    thread.start()
                for thread in threads:
                    thread.join()
                self.assertEqual([303, 409, 409], sorted(answer[0] for answer in answers))
                self.assertEqual(1, len(self.stored()))
                self.assertEqual(SENT, done(self.open(who, next(answer[1]['Location'] for answer in answers if answer[0] == 303))))

    def test_five_a_day_and_the_staff_s_exemption(self):
        client = self.hero('HelpMany')
        now = time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time() - 60))
        for ip in ('127.0.0.9', '127.0.0.8', '10.1.1.1', '10.1.1.1'):
            self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,?,0,'x','',?,'')", [client.acctid if ip.startswith('10') else 0, now, ip])
        self.sent(client, self.write(client, description='The fifth.'))
        for who in (client, Client(self.port)):
            count = 5 if who is client else 4
            if count == 4:
                self.sent(who, self.write(who, description='Another.', charname='Ann'))
                self.query("DELETE FROM petitions WHERE body LIKE '%Another.%'")
                self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (0,?,0,'x','','127.0.0.7','')", [now])
                self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (0,?,0,'x','','127.0.0.6','')", [now])
                count = 5
            stored = self.stored()
            body = self.page(self.send(who, self.write(who, description='One <more>.')), 429, HELP)
            self.assertIn(f'Error: There have already been {count} petitions filed from your network in the last day; to prevent abuse of the petition system, you must wait until there have been 5 or fewer within the last 24 hours. '
                          'If you have multiple issues to bring up with the staff of this server, you might think about consolidating those issues to reduce the overall number of petitions you file.', said(body))
            self.assertRegex(body, r'<textarea id="rz-kept-0" readonly rows="4" cols="60">\nOne &lt;more&gt;\.</textarea>')
            self.assertEqual(stored, self.stored())
        staff = self.hero('HelpStaff', superuser=self.moderates)
        self.sent(staff, self.write(staff, description='From the staff.'))

    def test_a_module_that_refuses_one(self):
        self.setting('fixture_news', 'refuses')
        client = self.hero('HelpHost')
        body = self.page(self.send(client, self.write(client, description='Let me <in>.')), 200, HELP)
        self.assertIn('There was a problem with your petition! Please read the information below carefully; there was a problem with your petition, and it was not submitted. The host says <no>, and why.', said(body))
        self.assertRegex(body, r'<textarea id="rz-kept-0" readonly rows="4" cols="60">\nLet me &lt;in&gt;\.</textarea>')
        self.assertEqual([], self.stored())
        self.assertIsNone(done(self.open(client, 'petition.php?op=sent')))

    # Reporting a letter -------------------------------------------------------------------------------------------------

    def report(self, name, subject, sent, number, letter):
        """What the staff read of a letter, as a browser sent it from the address that held it until maintenance task 71."""
        return f'Abusive Email Report:\nFrom: {name}\nSubject: {subject}\nSent: {sent}\nID: {number}\nBody:\n{letter}'.replace('\r\n', '\n').replace('\n', '\r\n')

    def test_a_letter_is_reported(self):
        client = self.hero('ReportAnn')
        sender = self.account('ReportBo')
        self.put(sender, name='`$Farmboy`0 Bo', race='Elf')
        other = self.account('ReportOther')
        row = {'author': str(client.acctid), 'status': '0', 'pageinfo': PAGEINFO, 'ip': '127.0.0.1', 'id': ''}
        letters = [(sender, '`$Farmboy`0 Bo', 'Drinks?', 'You will `$pay`0.\n\nEvery coin.'), (sender, '`$Farmboy`0 Bo', 'É <b>ü</b>', 'Ünd <script>alert("x")</script> & \'q\' 😀\\'), ('Ramius', 'Ramius', 'From below', 'Come.'),
                   (4294960, '', '', 'I am gone.'), (sender, '`$Farmboy`0 Bo', 'W' * 255, ('é' * 40 + '\n') * 800 + 'end')]
        for who, name, subject, body in letters:
            with self.subTest(subject[:20]):
                self.query('DELETE FROM petitions')
                number = self.letter(client.acctid, who, subject, body)
                if len(body) < 9999:
                    page = self.open(client, f'mail.php?op=read&id={number}')
                    self.assertIn(f'href="petition.php?letter={number}"', page)
                page = self.open(client, f'petition.php?letter={number}', HELP)
                self.assertEqual(YOURS, wayout(page))
                fields = self.form(page, 'petition.php?op=submit')
                self.assertEqual({'csrf_token', 'action_token', 'letter', 'description'}, set(fields))
                self.assertEqual((str(number), ''), (fields['letter'], fields['description']))
                quoted = words(re.search(r'(?s)<blockquote class="rz-reported">(.*?)</blockquote>', page)[1])
                self.assertIn(re.sub(r'\s+', ' ', re.sub('`.', '', body)).strip()[-60:], re.sub(r'\s+', ' ', quoted))
                self.assertLess(page.index('rz-reported'), page.index('petition-description'))
                # Refused: the letter is still there, and the words.
                fields = self.again(self.send(client, {**fields, 'description': 'x' * 4097}), 400, 'Your petition is 1 letter too long. Shorten it and send it again. Nothing was sent.', 'x' * 4097)
                self.assertEqual(str(number), fields['letter'])
                _, page = self.sent(client, {**fields, 'description': 'This one.'})
                self.assertEqual(BACK, wayout(page))
                stored = self.stored()
                self.assertEqual([row], [{key: value for key, value in one.items() if key != 'body'} for one in stored])
                wanted = self.body_of(charname='ReportAnn', email='reportann@example.org', description='This one.', abuse='', **{'reported letter': self.report(name, subject, '2026-12-01 10:11:12', number, body)})
                if len(wanted.encode()) <= 65535:
                    self.assertEqual(wanted, stored[0]['body'])
                else:
                    # The longest letter the mail can hold does not fit the petition's column: its end is cut between two letters.
                    self.assertGreater(len(stored[0]['body'].encode()), 65532)
                    self.assertTrue(wanted.startswith(stored[0]['body'].removesuffix('\n')))
        # Another player's, one that is gone, the game's own, and what is no number: one answer for all.
        gone = self.letter(client.acctid, sender)
        fields = self.write(client, f'petition.php?letter={gone}', description='Too late.')
        self.query('DELETE FROM mail WHERE messageid=?', [gone])
        answers = set()
        for number in (self.letter(other, sender), gone, self.letter(client.acctid, 0, 'a:1:{i:0;s:6:"Notice";}'), 'x', '', '0', '-1', '9' * 30):
            page = self.open(client, f'petition.php?letter={number}', HELP, 404)
            self.assertIn(NO_LETTER, said(page))
            self.assertIn('<a href="mail.php" class="button rz-button-primary">Your Mail</a>', page)
            answers.add(re.sub(r'\?c=[0-9-]+|Next new day in [^<]*|\s+', '', main(page)))
        self.assertEqual(1, len(answers))
        before = self.stored()
        self.assertIn('Too late.', self.page(self.send(client, fields), 404, HELP))
        self.assertEqual(before, self.stored())
        self.assertIn(NO_LETTER, said(self.page(Client(self.port).request(f'petition.php?letter={gone}'), 404, HELP)))

    def test_an_address_with_what_it_reports(self):
        """As a host's module may have it: the text is quoted, and stored as it was."""
        client = self.hero('ReportHost')
        problem = 'Abuse of <b>the</b> board:\nBy: Bö\n'
        page = self.open(client, 'petition.php?abuse=yes&problem=' + urllib.parse.quote(problem), HELP)
        self.assertEqual(BACK, wayout(page))
        fields = self.form(page, 'petition.php?op=submit')
        self.assertEqual((problem, ''), (fields['abuse'], fields['description']))
        self.assertRegex(page, r'<pre>\nAbuse of &lt;b&gt;the&lt;/b&gt; board:\nBy: Bö\n</pre>')
        fields = self.again(self.send(client, {**fields, 'description': ''}), 400, "Say what's wrong first. Nothing was sent.", '')
        self.assertEqual(problem, fields['abuse'])
        self.sent(client, {**fields, 'description': 'See above.'})
        self.assertEqual([self.body_of(charname='ReportHost', email='reporthost@example.org', description='See above.', abuse=problem)], [row['body'] for row in self.stored()])
        fields = self.write(client, description='x', abuse='y' * 4097)
        self.assertIn("That's too long to send.", said(self.page(self.send(client, fields), 400, HELP)))

    # A form's address with no form ----------------------------------------------------------------------------------------

    def test_a_form_s_address_with_no_form(self):
        client, visitor = self.hero('GetsForms'), Client(self.port)
        for address, title, way in (('mail.php?op=send', 'Ye Olde Poste Office', 'mail.php'), ('petition.php?op=submit', HELP, 'petition.php'), ('motd.php?op=vote', MOTD, 'motd.php')):
            with self.subTest(address):
                before = self.row(client)
                body = self.open(client, address, title, 403)
                self.assertIn(OLD_FORM, said(body))
                self.assertIn(f'<a href="{way}" class="button rz-button-primary">', body)
                self.assertEqual(BACK, wayout(body))
                self.assertEqual(before, self.row(client))
                self.assertIn(OLD_FORM if way != 'mail.php' else "You're signed out.", said(self.open(visitor, address, title, 403)))
        # Every other page answers one as it did: a visitor's form in plain text, a player's in the game's frame.
        for address in ('create.php?op=create', 'login.php?op=logout'):
            status, _, body = visitor.request(address)
            self.assertNotIn(OLD_FORM, body, address)
        self.allow(client.acctid, 'prefs.php?op=suicide')
        status, _, body = client.request('prefs.php?op=suicide')
        self.assertEqual((403, True, False), (status, 'That action has expired. Nothing was changed.' in body, OLD_FORM in body))

    # A template that is not the game's --------------------------------------------------------------------------------------

    def test_an_older_template_and_the_safe_frame_have_whole_pages(self):
        self.line(0, '`%%s`5 has been slain %s by %s.`n%s', ANN, 'in the forest', 'A Hell Hound', TAUNT)
        self.message('A poll', poll=['Yes', 'No'])
        self.message('Long ago', when='2025-01-01 00:00:00')

        def look(client, marks):
            number = self.letter(client.acctid, client.acctid)
            for address, title, needs in (('news.php', NEWS, ('rz-daynav', 'rz-newssaid', 'From the staff')), ('motd.php', MOTD, ('rz-poll-row', '>Vote<', 'Older messages')), ('motd.php?month=2025-01', MOTD, ('Messages from', 'The Newest Messages')),
                                          ('petition.php', HELP, ('petition-description', 'Send to the Staff')), (f'petition.php?letter={number}', HELP, ('rz-reported',)), ('petition.php?letter=1', HELP, (html.escape(NO_LETTER).replace('&#x27;', "'"),))):
                body = self.show(client, address, title, 404 if address.endswith('letter=1') else 200)
                for need in (*needs, *marks):
                    self.assertIn(need, body, address)
            fields = self.write(client, description='x' * 4097)
            self.sent(client, {**self.again(self.send(client, fields), 400, 'Your petition is 1 letter too long. Shorten it and send it again. Nothing was sent.', 'x' * 4097), 'description': 'Help.'})
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster|strip|wayout|form', 48):
            look(self.hero('NewsOlder'), ())
        template = ROOT / 'templates/resurrection.htm'
        kept = template.read_text()
        try:
            template.write_text('<!--!header-->not a template')
            look(self.hero('NewsSafe'), ('rz-safe-frame', 'Game Design and Code: Copyright &copy; 2002-2005'))
        finally:
            template.write_text(kept)
        self.assertEqual([], [line for line in self.error_log.read_text().splitlines() if 'the safe frame is used' not in line])
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
