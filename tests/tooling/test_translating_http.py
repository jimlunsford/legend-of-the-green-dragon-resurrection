"""Translating over HTTP, as a translator does it (maintenance task 82b; docs/UI-DESIGN-SPEC.md, "Texts to Translate" and "One text").

- Texts to Translate: what waits, "Start", the T's switch, the parts of the game and a part's texts, for a game in English, one in another language, and a
  translator whose language isn't the game's.
- One text, from the list and from the T beside it: what a save stores, where, and that the game then shows it on the page the text came from; "Save and Do the
  Next" and "Skip This One" through two parts to the end; "Delete", and the English text again.
- What is refused, beside its box and with everything typed kept: nothing typed, too much, and a translation that asks for more marks than its text.
- A text that was changed, translated or deleted meanwhile, two at once, a form twice and after a sign-out, and who may.
- The T's page is a paper: opened over the village and over a fight, whatever is done there, the page under it comes back with its links as they were.

The fixtures are test_modules_and_mail_http.py's, with its pinned clock, and what reads a form is test_world_editors_http.py's. A module of the test's own prints
texts under a part with a question mark, as a page without a schema has them. The tables are put back when a test ends.
"""
import hashlib
import html
import json
import re
import threading
import unittest
import urllib.parse
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import test_messages_bounties_http as notices
import test_modules_and_mail_http as staff
import test_world_editors_http as world
from test_account_mail_http import text
from test_anonymous_sessions_http import Browser, Forms

ROOT = staff.ROOT
FAY, DEE, ANN, HERO, PLAYER = 'TextsFrench', 'TextsGerman', 'TextsEnglish', 'TextsHero', 'TextsReader'
FIXTURE = 'textsfixture'
CODE = """<?php
function NAME_getmoduleinfo() { return ['name' => 'Texts Fixture', 'version' => '1', 'author' => 'Tests', 'category' => 'Tests', 'download' => '']; }
function NAME_install() { return true; }
function NAME_uninstall() { return true; }
function NAME_run() {
    page_header('Texts Fixture');
    if (httpget('part') === 'letters') {
        // The page has used the mail's texts before it writes, and uses them after.
        output_notl('Before: %s.`n', translate_inline('New LoGD Mail (%s)', 'mail'));
        require_once 'lib/systemmail.php';
        foreach (explode(',', (string)httpget('to')) as $to) systemmail((int)$to, ['A letter for %s', 'you'], ['It says %s.', 'little']);
        output_notl('After: %s.`n', translate_inline('New LoGD Mail (%s)', 'mail'));
        page_footer();
    }
    tlschema('texts.php?op=' . (httpget('part') === 'two' ? 'two' : 'one'));
    output('A torch burns.`n');
    output('`5You %s the %s for `^%s`5 gold.`n', 'sell', 'orc', 12);
    output("`%`bA `bpink`0 line with 100%% of %s.`n", 'it');
    output(TEXTS_LONG);
    rawoutput('<p>' . sprintf_translate('`%Pink`0 and %s of a sort.', 'some') . '</p>');
    tlschema();
    page_footer();
}
const TEXTS_LONG = "It says \\"yes\\" \\\\ <b>no</b> & 'maybe'.\\nOn two lines.`n";
"""
# A module with a limit of its own, in the game's words for a time: one note in ten minutes, counted from the player's last line in the talk.
LIMITED = 'limitedfixture'
LIMITED_CODE = """<?php
function NAME_getmoduleinfo() { return ['name' => 'The Notes', 'version' => '1', 'author' => 'Tests', 'category' => 'Tests', 'download' => '']; }
function NAME_run() {
    global $session;
    require_once 'lib/abuse_limits.php';
    $why = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        \\Resurrection\\Security\\Csrf::requirePost($_SESSION, 'POST', $_POST['csrf_token'] ?? null);
        $last = (int)strtotime((string)db_query('SELECT MAX(postdate) AS n FROM ' . db_prefix('commentary') . ' WHERE author=?', true, [(int)$session['user']['acctid']])[0]['n']);
        $why = (string)sprintf_translate(true, 'module-NAME', 'Your note was not kept: you can keep %s note or answer in %s. Try again in %s. Nothing was changed.', 1, resurrection_limit_duration(600), resurrection_limit_duration(600 - (time() - $last)));
        http_response_code(429);
    }
    page_header('The Notes');
    addnav('', 'runmodule.php?module=NAME');
    rawoutput('<form action="runmodule.php?module=NAME" method="POST">' . resurrection_csrf_field() . '<input name="text" aria-label="A note"><button type="submit" class="button">Keep</button></form><p>' . htmlspecialchars($why, ENT_QUOTES) . '</p>');
    page_footer();
}
"""
LONG = 'It says "yes" \\ <b>no</b> & \'maybe\'.\nOn two lines.`n'
TORCH, SALE, PINK = 'A torch burns.`n', '`5You %s the %s for `^%s`5 gold.`n', '`%`bA `bpink`0 line with 100%% of %s.`n'
ONE, TWO = 'texts.php?op=one', 'texts.php?op=two'
PAGE = f'runmodule.php?module={FIXTURE}&part='
HOME, SWITCH, COLLECT = 'untranslated.php', 'untranslated.php?op=tlinks', 'untranslated.php?op=collect'
LINE = "Texts in This Page's Buttons and Labels"
SAVE, DELETE = 'translatortool.php?op=save', 'translatortool.php?op=del'
LOOK, NOTHING, MEANWHILE, SAME = world.LOOK, world.NOTHING, world.MEANWHILE, world.SAME
EXPIRED, TAKEN, BUTTONS, GONE, ADDRESS, WRONG = world.EXPIRED, world.TAKEN, world.BUTTONS, world.GONE, world.ADDRESS, world.WRONG
FIRST, AWAY = 'Write a translation first.', 'Write a translation. "Delete" takes the one there is away.'
HINT = 'Keep marks such as `@ and %s where they belong.'
ENGLISH = "Nothing waits. The game runs in English, the language it's written in."
VERSION = '1.1.2 Dragonprime Edition'
LIST, GAME, RETURN = ('Back to the List', HOME), ('Back to the Game', 'badnav.php'), ('Return to the game', 'badnav.php')
u, main, title, way, done, refusal, flat, notes = world.u, world.main, world.title, world.way, world.done, world.refusal, notices.flat, notices.notes


def quote(value):
    return urllib.parse.quote(value, safe='~')


def key(value):
    return hashlib.sha256(value.encode()).hexdigest()[:32]


def at_list(part, page=1):
    return f'untranslated.php?op=list&ns={quote(part)}' + (f'&page={page}' if page > 1 else '')


def at_text(part, words, op='text', page=1):
    return f'untranslated.php?op={op}&ns={quote(part)}&text={key(words)}' + (f'&page={page}' if page > 1 else '')


def at_t(part, words):
    return f'translatortool.php?u={quote(part)}&t={quote(words)}'


def loose(body):
    """The line at the end of a page's content with the T's that stand beside no text (maintenance task 91): [(part, text, words, untranslated)], or None. The number
    beside its name is how many there are."""
    found = re.findall(r"<div class='rz-folds rz-loose'><details class='rz-fold'><summary><b>([^<]*)</b> <span>([0-9,]+)</span></summary><ul>(.*?)</ul></details></div>\n(.*)", body, re.S)
    assert len(found) == body.count('rz-loose') and len(found) < 2
    if not found:
        return None
    [(name, count, rows, after)] = found
    items = re.findall(r"<li><a href='translatortool\.php\?u=([^&']*)&t=([^']*)' class='t(hot)?'>T</a><span>([^<]*)</span></li>", rows)
    assert (u(name), count, len(items)) == (LINE, f'{len(items):,}', rows.count('<li>'))
    # Nothing of the content comes after it.
    assert re.match(r'\s*</div>', after), after[:80]
    return [(urllib.parse.unquote(part), urllib.parse.unquote(words), u(shown), bool(hot)) for part, words, hot, shown in items]


def read_only(body):
    """What One Text shows and no box holds: {its label: its words}."""
    return {u(label): u(words) for label, words in re.findall(r"<div class='rz-sfield-name'><b>([^<]*)</b></div><div class='rz-sfield-set'><p class='rz-stored-value[^']*'[^>]*>([^<]*)</p>", main(body))}


def boxes(body):
    """The form's one box, as test_world_editors_http.py reads it: the two lines over the form hold none."""
    shown, form = main(body).split('</p></div></div></div><form ', 1)
    assert shown.count("<p class='rz-stored-value") == 2 and "<textarea" not in shown
    return world.boxes(body.replace(main(body), '<form ' + form, 1))


def texts(body):
    """The rows of a part's list, those that wait and those that are translated: (name, lines, address)."""
    halves = main(body).split('<h2>Translated Already</h2>') if '<h2>Translated Already</h2>' in main(body) else [main(body), '']
    found = []
    for half in halves:
        half = half.split('<h2>Translate a List</h2>')[-1]
        found.append([(u(name), [u(line) for line in re.findall(r'<small>([^<]*)</small>', lines)], u(at)) for at, name, lines in re.findall(r"<li class='rz-srow[^']*'><a class='rz-srow-text' href=\"([^\"]*)\"><b>([^<]*)</b>((?:<small>[^<]*</small>)*)", half)])
    assert sum(map(len, found)) == sum(half.split('<h2>Translate a List</h2>')[-1].count("<li class='rz-srow") for half in halves)
    return found


def parts(body):
    """The choice of the parts: [(part, words, chosen)], or None where there is none."""
    found = re.search(r'<select name="ns"[^>]*>(.*?)</select>', main(body), re.S)
    return found and [(u(value), u(words), bool(on)) for value, on, words in re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', found[1])]


class TranslatingHttpTests(staff.StaffPages, unittest.TestCase):
    at, whole = (world.WorldEditorsHttpTests.__dict__[name] for name in ('at', 'whole'))
    fields, press, small, forms_of, left, asks = (notices.MessagesBountiesHttpTests.__dict__[name] for name in ('fields', 'press', 'small', 'forms_of', 'left', 'asks'))

    @classmethod
    def setUpClass(cls):
        cls.extra, cls.was = None, {}
        super().setUpClass()
        try:
            flag = cls.flags['SU_IS_TRANSLATOR']
            for login, held, language in ((FAY, flag, 'fr'), (DEE, flag, 'de'), (ANN, flag, None), (HERO, flag, 'fr'), (PLAYER, 0, 'fr')):
                cls.accounts[login] = cls.make_account(login, held, race='Human', specialty='MP', location='Degolburg', level=5, prefs='a:0:{}' if language is None else 'a:1:{s:8:"language";s:2:"%s";}' % language)
            extra = ROOT / 'modules' / (FIXTURE + '.php')
            with extra.open('x') as out:
                out.write(CODE.replace('NAME', FIXTURE))
            cls.extra = extra
            cls.query("INSERT INTO modules (modulename,formalname,moduleauthor,category,description,filename,installdate,installedby,filemoddate,infokeys,active,version)"
                      " VALUES (?,'Texts Fixture','Tests','Tests','',?,NOW(),'Tests',NOW(),'|name|',1,'1')", [FIXTURE, FIXTURE + '.php'])
            cls.was = {table: cls.query(f'SELECT * FROM {table}') for table in ('untranslated', 'translations')}
            cls.kept = cls.query("SELECT setting,value FROM settings WHERE setting IN ('collecttexts','cachetranslations','serverlanguages','defaultlanguage','enabletranslation','forestchance')")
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
                cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            super().cleanup()

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.expected_errors = 0
        for table in ('untranslated', 'translations'):
            self.query(f'DELETE FROM {table}')
        for name, value in {'serverlanguages': 'en,English,fr,Français,de,Deutsch', 'defaultlanguage': 'en', 'collecttexts': 0, 'cachetranslations': 0, 'enabletranslation': 1}.items():
            self.setting(name, value)

    def tearDown(self):
        try:
            for table, kept in self.was.items():
                self.query(f'DELETE FROM {table}')
                for row in kept:
                    self.query(f"INSERT INTO {table} ({','.join(row)}) VALUES ({','.join('?' * len(row))})", list(row.values()))
            for name in ('collecttexts', 'cachetranslations', 'serverlanguages', 'defaultlanguage', 'enabletranslation', 'forestchance'):
                self.setting(name, next((row['value'] for row in self.kept if row['setting'] == name), None))
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.startswith('[')]
            self.assertEqual(self.expected_errors, len(lines), lines[:5])

    # The way through ------------------------------------------------------------------------------------------------

    def waits(self, part, *words, language='fr'):
        for one in words:
            self.query('INSERT INTO untranslated (intext,language,namespace) VALUES (?,?,?)', [one, language, part])

    def translated(self, part, words, says, language='fr', author='Somebody'):
        self.query('INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)', [language, part, words, says, author, 'v'])
        return int(self.query('SELECT LAST_INSERT_ID() AS n')[0]['n'])

    def table(self):
        """Every translation by its number, every column."""
        return {int(row['tid']): row for row in self.query('SELECT * FROM translations ORDER BY tid')}

    def stored(self):
        return sorted((row['language'], row['uri'], row['intext'], row['outtext'], row['author'], row['version']) for row in self.table().values())

    def waiting(self):
        return sorted((row['language'], row['namespace'], row['intext']) for row in self.query('SELECT * FROM untranslated'))

    def collect(self, *addresses):
        """The game's own collecting, on while the French player reads these pages."""
        self.setting('collecttexts', 1)
        reader = self.sign_in(PLAYER)
        for address in addresses:
            self.at(reader, address)
        self.setting('collecttexts', 0)
        return reader

    def saved(self, hops, said, lands):
        self.assertEqual([303, 200], [hop[1] for hop in hops], text(hops[-1][3])[:600])
        self.assertEqual((lands, said), (re.sub(r'[?&]c=[0-9-]+\Z', '', hops[-1][0]), done(hops[-1][3])))
        self.whole(hops[-1][3])
        return hops[-1][3]

    def refused(self, hops, why):
        """A refused save: 400, the page again, and why beside the one box, everything typed kept."""
        self.assertEqual([400], [hop[1] for hop in hops], text(hops[-1][3])[:600])
        body = hops[-1][3]
        self.assertEqual('no-store', hops[-1][2]['Cache-Control'])
        self.assertEqual({'text-trans': why}, {name: box['wrong'] for name, box in boxes(body).items()})
        self.assertEqual((LOOK, [('Your translation', 'text-trans')]), refusal(body))
        self.assertEqual((None, 'One Text'), (done(body), title(body)))
        self.whole(body)
        return body

    # Texts to Translate ---------------------------------------------------------------------------------------------

    def test_the_page_in_english_in_another_language_and_with_nothing(self):
        """The line on top for each case, the switch's row, and the parts, each with how many wait; none at all says so and has no box."""
        ann, fay, dee = self.sign_in(ANN), self.sign_in(FAY), self.sign_in(DEE)
        for browser, line in ((ann, ENGLISH), (fay, 'Nothing waits in Français.'), (dee, 'Nothing waits in Deutsch.')):
            body = self.at(browser, HOME)
            self.assertEqual(('Texts to Translate', [line, 'No part of the game has a text waiting or a translation in your language.'], None), (title(body), notes(body), parts(body)))
            self.assertIn('<title>Texts to Translate</title>', body)
            self.assertEqual(['Translate Where You See It', 'Collect What Has No Translation', 'Translate a List'], [u(words) for words in re.findall(r'<h2>([^<]*)</h2>', main(body))])
            self.assertIn("<b>Put a T beside every text</b><small>It opens that text here. It stays until you turn it off or log out.</small>", main(body))
            self.assertNotIn('>Start<', body)
        self.waits('village', 'One')
        self.assertEqual(f'{ENGLISH} 1 text waits in another language. To translate it, choose that language in Preferences.', notes(self.at(ann, HOME))[0])
        self.waits('inn', *(f'Text {n}' for n in range(1200)))
        self.waits('inn', 'Ein', language='de')
        self.translated('about', 'Old', 'Vieux')
        self.translated('VILLAGE', 'Older', 'Plus vieux')
        self.assertEqual(f'{ENGLISH} 1,202 texts wait in other languages. To translate them, choose that language in Preferences.', notes(self.at(ann, HOME))[0])
        body = self.at(fay, HOME)
        self.assertIn('<b>1,201 texts wait in Français.</b>', main(body))
        self.assertRegex(main(body), r'<a class="button[^"]*" href="' + re.escape(html.escape(at_text('inn', 'Text 0'))) + r'"[^>]*>Start</a>')
        self.assertEqual([('about', 'about', True), ('inn', 'inn, 1,200 wait', False), ('village', 'village, 1 waits', False)], parts(body))
        self.assertEqual([], texts(body)[1])
        body = self.at(dee, HOME)
        self.assertIn('<b>1 text waits in Deutsch.</b>', main(body))
        self.assertEqual([('inn', 'inn, 1 waits', True)], parts(body))
        self.query("DELETE FROM untranslated WHERE language='de'")
        self.assertEqual(('Nothing waits in Deutsch. 1,201 texts wait in other languages. To translate them, choose that language in Preferences.', None), (notes(self.at(dee, HOME))[0], parts(self.at(dee, HOME))))
        # A game that isn't in English: what waits in its language is the translator's without one of their own, by the name Preferences gives it.
        self.setting('defaultlanguage', 'fr')
        body = self.at(ann, HOME)
        self.assertIn("<b>1,201 texts wait in Français (the game&#039;s default).</b>", main(body))
        self.query('DELETE FROM untranslated')
        self.assertEqual("Nothing waits in Français (the game's default).", notes(self.at(ann, HOME))[0])

    def test_a_parts_list_and_its_pages(self):
        """Its line, the texts that wait first and those translated after, by their first words with their colors gone, 25 a page; one that is both waits; and "Show" leads to it."""
        self.waits('village', *(f'Text {n:02}' for n in range(30)), '`4`bRed`b `n words`0', '`5`0', '<b>"&\' \\', '`%%Pink %s', '   ')
        for n in range(20):
            self.translated('village', f'Done {n:02}', f'Fait `4{n:02}`0')
        self.translated('village', 'Text 05', 'Texte')
        self.translated('village', 'Mine', 'W' * 300, author='')
        self.translated('village.php', 'Of another', 'Autre')
        fay = self.sign_in(FAY)
        body = self.at(fay, HOME)
        action, sent = next((action, dict(fields)) for action, fields in self.forms_of(body) if 'ns' in dict(fields))
        self.assertEqual(('untranslated.php', 'list'), (action, sent['op']))
        self.assertIn('<form class="rz-sfind" action="untranslated.php" method="GET">', body)
        first = at_list('village')
        pages = [texts(self.at(fay, at_list('village', n))) for n in (1, 2, 3)]
        self.assertEqual([(25, 0), (10, 15), (0, 6)], [tuple(map(len, page)) for page in pages])
        self.assertEqual(pages[2], texts(self.at(fay, at_list('village', 9))))
        names = {name: (lines, address) for page in pages for half in page for name, lines, address in half}
        waiting = [name for page in pages for name, *_ in page[0]]
        self.assertEqual({*(f'Text {n:02}' for n in range(30)), 'Red words', '`5`0', '<b>"&\' \\', 'Pink %s', 'A text of spaces alone'}, set(waiting))
        self.assertEqual(35, len(waiting))
        self.assertEqual([*(f'Done {n:02}' for n in range(20)), 'Mine'], [name for page in pages for name, *_ in page[1]])
        self.assertEqual((['Fait 03', 'By Somebody'], at_text('village', 'Done 03', page=2)), names['Done 03'])
        self.assertEqual(['W' * 120 + '...'], names['Mine'][0])
        self.assertEqual(at_text('village', '<b>"&\' \\', page=2 if '<b>"&\' \\' in [name for name, *_ in pages[1][0]] else 1), names['<b>"&\' \\'][1])
        body = self.at(fay, first)
        self.assertEqual((['35 texts wait in village.'], ('village', 'village, 35 wait', True)), (notes(body), next(part for part in parts(body) if part[0] == 'village')))
        self.assertEqual('35 texts wait in Français.', u(re.search(r"<b>([^<]*)</b>", main(body))[1]))
        self.assertEqual([(first, True), (at_list('village', 2), False), (at_list('village', 3), False)], [(u(href), bool(on)) for href, on, _ in re.findall(r"<a class='rz-tap button(?: rz-pager-current)?' href=\"([^\"]*)\"( aria-current='page')?>(\d+)</a>", main(body))])
        self.assertIn('Nothing waits in village.php.', notes(self.at(fay, at_list('village.php'))))
        self.assertIn('Nothing waits in nowhere, and nothing there is translated.', notes(self.at(fay, at_list('nowhere'))))
        for bad in ('op=nonsense', 'op=list&ns=' + 'n' * 256, 'op=list&ns=%FF', 'op=list&ns[]=x', 'op=list&ns=x&page=0', 'op=text&ns=village&text=x', 'op=text&ns=village'):
            self.small(self.follow(fay, 'untranslated.php?' + bad), 400, ADDRESS, (LIST[0], at_list('village') if bad.startswith('op=text') else at_list('x') if 'ns=x' in bad else HOME))
        self.small(self.follow(fay, at_text('village', 'Never there')), 404, GONE, (LIST[0], first))

    def test_the_switch_turns_the_ts_on_and_off(self):
        """The one row, with "On" beside it while they are, "Turn On" and "Turn Off", on this page and on Staff Home; its form twice; and with a sign-in they are off again."""
        fay = self.sign_in(FAY)
        for address, action in ((HOME, SWITCH), ('superuser.php', 'superuser.php?op=tlinks')):
            for button, on in (('Turn On', False), ('Turn Off', True)):
                body = self.at(fay, address)
                self.assertRegex(main(body), r'<button type="submit" class="button" aria-label="' + button + r': Put a T beside every text">' + button + '</button>')
                self.assertEqual(on, ">On</" in main(body))
                self.assertEqual(on, "class='t" in self.at(fay, 'village.php'))
                body = self.at(fay, address)
                fields = self.fields(body, action)
                hops = self.asks(fay, action, fields)
                self.assertEqual((200, address), (hops[-1][1], re.sub(r'[?&]c=[0-9-]+\Z', '', hops[-1][0])))
                hops = self.asks(fay, action, fields)
                self.assertEqual(409, hops[-1][1])
        self.press(fay, self.at(fay, HOME), SWITCH)
        self.assertIn("class='t", self.at(fay, 'village.php'))
        self.assertNotIn("class='t", self.at(self.sign_in(FAY), 'village.php'))
        self.assertRegex(self.at(self.sign_in(FAY), 'superuser.php'), r'<a [^>]*href="untranslated\.php[^"]*"[^>]*>(?:<[^>]*>|U)*Texts to Translate</span>')

    # One text -------------------------------------------------------------------------------------------------------

    def test_the_ts_that_stand_beside_no_text_are_one_line_at_the_end(self):
        """Of a player's page, a paper, the staff's frame, a refusal in each frame and a module's page: one line, closed, with every T of a button or a label and its words,
        each text once, in the page's own words where it is translated. None of them is loose above it, a T beside its text stays there, and with the T's off a page has nothing of it."""
        fay = self.sign_in(HERO)
        self.query("UPDATE accounts SET badguy='',specialinc='',alive=1 WHERE acctid=?", [self.accounts[HERO]])
        self.translated('prefs', 'Password', 'Mot `4de`0 passe <&>')
        pages = {'prefs.php': ['About You', 'Save', 'New password'], 'village.php': ['More'], 'mail.php': ['More'], 'petition.php': ['More'], HOME: ['Translate a List', 'Turn On'], 'superuser.php': ['Turn On'],
                 PAGE + 'one': ['More']}
        for address in pages:
            body = self.at(fay, address)
            self.assertIsNone(loose(body), address)
            self.assertNotIn(LINE, u(body), address)
            self.assertNotIn('translatortool.php', body, address)
        self.press(fay, self.at(fay, HOME), SWITCH)
        for address, words in pages.items():
            with self.subTest(address):
                body = self.at(fay, address)
                rows = loose(body)
                self.assertTrue(set(words) - {'More', 'Turn On'} <= {row[2] for row in rows}, rows)
                self.assertEqual(len(rows), len({row[:2] for row in rows}), 'each text once')
                self.assertEqual(('common', LINE, LINE, True), rows[-1])
                every = re.findall(r"<a href='(translatortool\.php[^']*)' class='t(?:hot)?'>T</a>", body)
                self.assertEqual(len(every), len(set(every)), 'and not beside its words as well')
                # Before the content's first words stands at most the title's own T.
                inside = main(body).split('rz-loose')[0]
                self.assertNotRegex(inside, r"T</a>\s*<a href='translatortool[^>]*>T</a>\s*<a href='translatortool")
        self.assertIn(('prefs', 'Password', 'Mot de passe <&>', False), loose(self.at(fay, 'prefs.php')))
        body = self.at(fay, PAGE + 'one')
        self.assertRegex(body, r"class='thot'>T</a>A torch burns\.")
        self.assertNotIn(TORCH, [row[1] for row in loose(body)])
        # A refusal's page has its own and none of the page it stands in for: a staff page's, and a paper's.
        for address in ('untranslated.php?op=nonsense', 'translatortool.php'):
            [*_, (_, status, _, body)] = self.follow(fay, address)
            self.assertEqual(400, status)
            self.assertNotIn('Translate a List', [row[2] for row in loose(body)])
            self.assertEqual(1, body.count('rz-loose'))

    def test_collecting_is_turned_on_and_off(self):
        """Off as the game ships. The row says so, with its button for a translator who may change Settings and without it for any other; the press is for the whole game and has a line
        in the game log; while it is on a page's texts wait in a language that isn't English, and none in English."""
        may, only = self.flags['SU_IS_TRANSLATOR'] | self.flags['SU_EDIT_CONFIG'], self.flags['SU_IS_TRANSLATOR']
        said, more = 'A text that has no translation waits here once a page has shown it. Pages are slower while this is on.', ' Somebody who can change Settings turns it on.'
        log = lambda: [(row['message'], row['category'], int(row['who'])) for row in self.query("SELECT message,category,who FROM gamelog WHERE message LIKE '%collecting texts' ORDER BY logid")]  # noqa: E731
        is_on = lambda: self.query("SELECT value FROM settings WHERE setting='collecttexts'")[0]['value'] == '1'  # noqa: E731
        self.query("DELETE FROM gamelog WHERE message LIKE '%collecting texts'")
        self.addCleanup(self.query, "DELETE FROM gamelog WHERE message LIKE '%collecting texts'")
        self.addCleanup(self.query, 'UPDATE accounts SET superuser=? WHERE acctid=?', [only, self.accounts[DEE]])
        self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [may, self.accounts[DEE]])
        fay, dee, ann, reader = (self.sign_in(login) for login in (FAY, DEE, ANN, PLAYER))

        def row(browser):
            body = main(self.at(browser, HOME))
            part = body.split('<h2>Collect What Has No Translation</h2>')[1].split('<h2>Translate a List</h2>')[0]
            [(name, line, on)] = re.findall(r"<b>([^<]*)</b><small>([^<]*?)(?: <span class='rz-state'>([^<]*)</span>)?</small>", part)
            self.assertEqual('Collect the texts players meet', name)
            return u(line), on, re.findall(r'<button type="submit" class="button" aria-label="([^"]*)">([^<]*)</button>', part), COLLECT in u(part)

        def meets(*browsers):
            for browser in browsers:
                self.at(browser, PAGE + 'one')
        self.query("UPDATE settings SET value='' WHERE setting='collecttexts'")
        for on, button, now in ((False, 'Turn On', 'Turned on collecting texts'), (True, 'Turn Off', 'Turned off collecting texts')):
            self.assertEqual((said, 'On' if on else '', [(button + ': Collect the texts players meet', button)], True), row(dee))
            self.assertEqual((said + more, 'On' if on else '', [], False), row(fay))
            self.query('DELETE FROM untranslated')
            meets(reader, ann)
            self.assertEqual(on, ('fr', ONE, TORCH) in self.waiting())
            self.assertEqual({'fr'} if on else set(), {language for language, *_ in self.waiting()}, 'nothing waits in English')
            before = log()
            # Without the token, by the translator who may not, and by an address alone: nothing changes.
            token = dict(self.fields(self.at(dee, HOME), COLLECT))
            for browser, sent, status in ((dee, None, 405), (dee, {'collect': 'on'}, 403), (fay, token, 403)):
                self.assertEqual(status, self.follow(browser, COLLECT, sent)[-1][1])
            for wrong in ({'collect': 'maybe'}, {'collect': ''}, {'more': '1'}):
                self.assertEqual(400, self.follow(dee, COLLECT, {**token, **wrong})[-1][1])
            self.assertEqual((on, before), (is_on(), log()))
            hops = self.follow(dee, COLLECT, token)
            self.assertEqual([(COLLECT, 302), (HOME, 200)], [(re.sub(r'[?&]c=[0-9-]+\Z', '', hop[0]), hop[1]) for hop in hops])
            self.assertEqual((not on, [*before, (now, 'settings', self.accounts[DEE])]), (is_on(), log()))
            # The same form again, and one from before the change: nothing more.
            self.assertEqual(409, self.follow(dee, COLLECT, token)[-1][1])
            self.assertEqual((not on, len(before) + 1), (is_on(), len(log())))

    def test_a_refusal_that_is_translated_already_waits_once_with_its_places(self):
        """The chat's limit and a module's own (LIMITED), each met twice while the game collects: the sentence with its %s waits, once, and no finished one, and with the T's on none opens a finished
        one while the sentence's own T is in the page's line. One whose words are a plain text waits where it is shown, as ever (maintenance task 91)."""
        chat, own = 'Your comment was not posted: you can post %s comment in %s. Try again in %s. Nothing was changed.', 'Your note was not kept: you can keep %s note or answer in %s. Try again in %s. Nothing was changed.'
        kept = {name: self.query('SELECT value FROM settings WHERE setting=?', [name]) for name in ('comment_post_limit', 'comment_post_window')}
        module = ROOT / 'modules' / (LIMITED + '.php')
        fay = self.sign_in(FAY)
        me = self.accounts[FAY]
        try:
            with module.open('x') as out:
                out.write(LIMITED_CODE.replace('NAME', LIMITED))
            self.query("INSERT INTO modules (modulename,formalname,category,active,version) VALUES (?,'The Notes','Tests',1,'1')", [LIMITED])
            self.setting('comment_post_limit', 1)
            self.setting('comment_post_window', 600)
            self.setting('collecttexts', 1)
            self.query('INSERT INTO commentary (postdate,section,author,comment) VALUES (NOW(),?,?,?)', ['village', me, 'Said already.'])
            self.press(fay, self.at(fay, HOME), SWITCH)
            for address, name, english, part, title_ in (('village.php', 'insertcommentary', chat, 'commentary', 'Commentary'), (f'runmodule.php?module={LIMITED}', 'text', own, 'module-' + LIMITED, 'The Notes')):
                with self.subTest(title_):
                    self.query('DELETE FROM untranslated')
                    begins = english.split(' %s')[0]
                    for seconds in (0, 90):
                        self.query('UPDATE commentary SET postdate=DATE_SUB(NOW(),INTERVAL ? SECOND) WHERE author=?', [seconds, me])
                        action, fields = next((action, dict(fields)) for action, fields in self.forms_of(self.at(fay, address)) if name in dict(fields) and 'reply' not in action)
                        [(_, status, _, body)] = self.follow(fay, action, {**fields, name: 'More.'})
                        self.assertEqual((429, title_), (status, title(body)))
                        self.assertRegex(text(main(body)), begins + r' 1 [a-z ]+ in 10 minutes\. Try again in \d+ (?:minutes|seconds)\. Nothing was changed\.')
                        opens = [(row[0], row[1]) for row in loose(body) if row[1].startswith(begins)]
                        self.assertEqual([(part, english)], opens)
                        self.assertEqual([], [t for t in re.findall(r"translatortool\.php\?u=[^&']*&t=([^']*)'", body) if urllib.parse.unquote(t).startswith(begins) and urllib.parse.unquote(t) != english])
                    self.assertEqual([('fr', part, english)], [row for row in self.waiting() if row[2].startswith(begins)])
            # A plain one, in its place.
            self.query('DELETE FROM untranslated')
            self.assertEqual(400, self.follow(fay, 'untranslated.php?op=nonsense')[-1][1])
            self.assertEqual([('fr', ADDRESS)], [(row[0], row[2]) for row in self.waiting() if row[2] == ADDRESS])
        finally:
            for name, rows in kept.items():
                self.setting(name, rows[0]['value'] if rows else None)
            module.unlink(missing_ok=True)
            self.query('DELETE FROM modules WHERE modulename=?', [LIMITED])
            self.query('DELETE FROM commentary WHERE author=?', [me])

    def test_each_readers_letter_is_in_their_own_language(self):
        """Three letters by email in one request, from a French page that has used the mail's texts already: each is in its reader's language, and the page's texts after them are French
        (maintenance task 91; until then all three were French). What a reader's language lacks waits in it, never in English, and the letters have no T on the page."""
        subject = 'New LoGD Mail (%s)'
        for language, says in (('fr', 'Courrier (%s)'), ('de', 'Neue Post (%s)')):
            self.translated('mail', subject, says, language=language)
        self.translated('mail', 'A letter for %s', 'Une lettre pour %s')
        was = {login: self.query('SELECT prefs FROM accounts WHERE acctid=?', [self.accounts[login]])[0]['prefs'] for login in (DEE, ANN, PLAYER)}
        fay = self.sign_in(FAY)
        self.press(fay, self.at(fay, HOME), SWITCH)
        try:
            for login, language in ((PLAYER, 'fr'), (DEE, 'de'), (ANN, 'en')):
                self.query('UPDATE accounts SET prefs=? WHERE acctid=?', ['a:3:{s:8:"language";s:2:"%s";s:11:"emailonmail";s:1:"1";s:10:"systemmail";s:1:"1";}' % language, self.accounts[login]])
            for order in ((PLAYER, DEE, ANN), (ANN, DEE, PLAYER)):
                with self.subTest(order=order):
                    self.query('DELETE FROM untranslated')
                    self.setting('collecttexts', 1)
                    self.mail.clear()
                    body = self.at(fay, PAGE + 'letters&to=' + ','.join(str(self.accounts[login]) for login in order))
                    self.setting('collecttexts', 0)
                    self.assertEqual(['Before: Courrier (%s).', 'After: Courrier (%s).'], re.findall(r'(?:Before|After): [^<]*?\.(?=\s|<)', text(main(body))))
                    expected = {PLAYER: 'Courrier (Une lettre pour you)', DEE: 'Neue Post (A letter for you)', ANN: 'New LoGD Mail (A letter for you)'}
                    self.assertEqual([(f'{login.lower()}@example.org', expected[login]) for login in order], [(str(sent['To']), str(sent['Subject'])) for sent in self.mail.messages()])
                    lacks = {language: {words for tongue, part, words in self.waiting() if (tongue, part) == (language, 'mail')} for language in ('fr', 'de', 'en')}
                    self.assertEqual((True, True, False, set()), ('A letter for %s' in lacks['de'], 'It says %s.' in lacks['fr'] & lacks['de'], subject in lacks['fr'] | lacks['de'], lacks['en']))
                    self.assertNotIn('It says', urllib.parse.unquote(body))
        finally:
            for login, prefs in was.items():
                self.query('UPDATE accounts SET prefs=? WHERE acctid=?', [prefs, self.accounts[login]])
                self.query('DELETE FROM mail WHERE msgto=?', [self.accounts[login]])

    def test_the_menus_and_the_staffs_ts_are_in_the_line(self):
        """The staff's menu begins with "Staff Home"'s own T, alone; those of its button on a phone and of its name are a button's and a label's (maintenance task 91)."""
        fay = self.sign_in(FAY)
        self.press(fay, self.at(fay, HOME), SWITCH)
        body = self.at(fay, HOME)
        menu = re.search(r'<nav class="[^"]*rz-staffnav[^"]*"[^>]*>(.*?)</nav>', body, re.S)[1]
        first = menu[:menu.index('Staff Home</')]
        self.assertEqual(['Staff Home'], [re.sub(r'^.\?', '', urllib.parse.unquote(t)) for t in re.findall(r"translatortool\.php\?u=[^&']*&t=([^']*)'", first)])
        self.assertEqual({('nav', 'Menu'), ('nav', 'Staff')}, {row[:2] for row in loose(body) if row[1] in ('Menu', 'Staff')})

    def test_a_translation_is_saved_by_one_code_from_either_page(self):
        """A text the game collected, saved from the list and from the T beside it: the same row, off the ones that wait, and seen on the page it came from by a player who reads French.
        A line break, quotes, markup and marks there and back; opened again and saved as it is, "Nothing was changed.", not a column moved."""
        reader = self.collect(PAGE + 'one', 'village.php')
        self.assertIn(('fr', ONE, LONG), self.waiting())
        self.assertIn(('fr', ONE, '`%%Pink`0 and %s of a sort.'), self.waiting())
        fay = self.sign_in(FAY)
        clock = 'The clock on the inn reads `^%s`@.`n'
        cases = ((ONE, TORCH, 'Une torche brûle.`n', PAGE + 'one', 'Une torche brûle.'), (ONE, SALE, '`5Pour `^%3$s`5 pièces, %1$s : %2$s.`n', PAGE + 'one', 'Pour 12 pièces, sell : orc.'),
                 (ONE, PINK, '`%`bUne`b ligne`0 à 100%% de %s.`n', PAGE + 'one', None), (ONE, LONG, 'Il dit "oui" \\ <i>non</i> & \'peut-être\'.\nSur deux lignes.`n', PAGE + 'one', 'Il dit "oui" \\ <i>non</i> & \'peut-être\'. Sur deux lignes.'),
                 (ONE, '`%%Pink`0 and %s of a sort.', '`%%Rose`0 et %s.', PAGE + 'one', 'et some.'), ('village', clock, "L'horloge dit `^%s`@.`n", 'village.php', "L'horloge dit"))
        for part, words, says, page, seen in cases:
            for listed in (True, False):
                with self.subTest(text=words[:30], listed=listed):
                    self.query('DELETE FROM translations')
                    if not listed:
                        self.waits(part, words)
                    self.waits('elsewhere', words)
                    self.assertIn(('fr', part, words), self.waiting())
                    address, save = (at_text(part, words), at_text(part, words, 'save')) if listed else (at_t(part, words), SAVE)
                    body = self.at(fay, address)
                    self.assertEqual(('One Text', (at_list(part), 'The List') if listed else ('badnav.php', 'Back to the Game')), (title(body), (re.sub(r'\?c=.*', '', way(body)[0]), way(body)[1])))
                    self.assertEqual({'Part of the game': part, 'In English': words}, read_only(body))
                    self.assertEqual({'text-trans': ('Your translation', HINT, '')}, {name: (box['label'], box['help'], box['wrong']) for name, box in boxes(body).items()})
                    self.assertEqual(listed, 'Save and Do the Next' in body)
                    self.assertEqual(listed, 'Skip This One' in body)
                    self.assertNotIn('>Delete<', body)
                    name = notices.re.sub(r'\s+', ' ', re.sub('`.', '', words.replace('`%%', '`%').replace('`n', ' '))).strip()
                    lands = at_list(part) if listed else address
                    said = done(self.saved(self.press(fay, body, save, trans=says.replace('\n', '\r\n')), f"Saved: {name if len(name) <= 40 else name[:40].rstrip() + '...'}", lands))
                    self.assertEqual([('fr', part, words, says, FAY, VERSION + ' ')], self.stored(), said)
                    self.assertEqual([('fr', 'elsewhere')], [row[:2] for row in self.waiting() if row[2] == words])
                    shown = flat(self.at(reader, page))
                    if seen:
                        self.assertIn(seen, shown)
                    if words == PINK:
                        self.assertIn("<span class='colLtMagenta'><b>Une</b> ligne</span> à 100% de it.<br>", html.unescape(self.at(reader, page)))
                    before = self.table()
                    body = self.at(fay, address)
                    self.assertEqual(says, dict(self.fields(body, save))['trans'])
                    self.assertIn('>Delete<', body)
                    self.saved(self.press(fay, body, save), NOTHING, lands)
                    self.assertEqual(before, self.table())
                    self.query('DELETE FROM untranslated WHERE namespace=?', ['elsewhere'])

    def test_the_same_text_of_the_page_and_in_other_letters(self):
        """1.1.2's own rows: a translation under the page without its question mark is found by each of its parts, and written over under the part that was saved; of several each is, under the
        page; the same words in other letters are another text's. And the text leaves the ones that wait in every part that finds it."""
        fay = self.sign_in(FAY)
        for listed in (True, False):
            with self.subTest(listed=listed):
                at, save = (lambda part: at_text(part, TORCH), lambda part: at_text(part, TORCH, 'save')) if listed else (lambda part: at_t(part, TORCH), lambda part: SAVE)
                self.query('DELETE FROM translations')
                self.query('DELETE FROM untranslated')
                self.translated('texts.php', TORCH, 'De la page')
                self.waits(ONE, TORCH)
                self.waits(TWO, TORCH)
                self.waits('village', TORCH)
                body = self.at(fay, at(ONE))
                self.assertEqual('De la page', dict(self.fields(body, save(ONE)))['trans'])
                self.press(fay, body, save(ONE), trans='Un')
                self.assertEqual([('fr', ONE, TORCH, 'Un', FAY, VERSION)], self.stored())
                self.assertEqual([('fr', TWO, TORCH), ('fr', 'village', TORCH)], self.waiting())
                self.translated('texts.php', TORCH, 'De la page')
                self.press(fay, self.at(fay, at(ONE)), save(ONE), trans='Deux')
                self.assertEqual([('fr', 'texts.php', TORCH, 'Deux', FAY, VERSION)] * 2, self.stored())
                self.assertEqual([('fr', 'village', TORCH)], self.waiting())
                self.assertIn('Deux', flat(self.at(self.sign_in(PLAYER), PAGE + 'two')))
                # Other letters.
                self.query('DELETE FROM translations')
                other = self.translated(ONE, TORCH.upper(), 'AUTRE')
                self.waits(ONE, TORCH)
                body = self.at(fay, at(ONE))
                self.assertEqual('', dict(self.fields(body, save(ONE)))['trans'])
                self.press(fay, body, save(ONE), trans='Trois')
                self.assertEqual('AUTRE', self.table()[other]['outtext'])
                self.assertEqual(['AUTRE', 'Trois'], sorted(row[3] for row in self.stored()))

    def test_a_text_that_a_page_shows_before_it_has_named_its_part(self):
        """The title over a fight is one: the game looks it up under no name, and its T says "unknown". Saved from either page it stands under no name, and the fight has it; until this task
        what the T's page saved stood under "unknown", where the game never looks."""
        self.setting('forestchance', 0)
        self.query("UPDATE accounts SET badguy='',specialinc='' WHERE acctid=?", [self.accounts[HERO]])
        hero = self.sign_in(HERO)
        self.press(hero, self.at(hero, HOME), SWITCH)
        self.in_a_fight(hero)
        fight = self.query('SELECT badguy FROM accounts WHERE acctid=?', [self.accounts[HERO]])[0]['badguy']
        # Texts to Translate waits for a fight (maintenance task 89): its pages are read with the fight put aside.
        fights = lambda on: self.query('UPDATE accounts SET badguy=? WHERE acctid=?', [fight if on else '', self.accounts[HERO]])  # noqa: E731
        body = self.at(hero, 'forest.php?op=fight')
        self.assertIn('translatortool.php?u=unknown&t=The%20Forest', body)
        for listed in (True, False):
            with self.subTest(listed=listed):
                self.query('DELETE FROM translations')
                self.waits('', 'The Forest')
                fights(False)
                body = self.at(hero, HOME)
                self.assertIn(('', 'unknown, 1 waits', True), parts(body))
                body = self.at(hero, at_list(''))
                self.assertEqual((['1 text waits in unknown.'], [('The Forest', [], at_text('', 'The Forest'))]), (notes(body), texts(body)[0]))
                address, save = (at_text('', 'The Forest'), at_text('', 'The Forest', 'save')) if listed else (at_t('unknown', 'The Forest'), SAVE)
                fights(not listed)
                body = self.at(hero, address)
                self.assertEqual({'Part of the game': 'unknown', 'In English': 'The Forest'}, read_only(body))
                self.saved(self.press(hero, body, save, trans='La forêt'), 'Saved: The Forest', at_list('') if listed else address)
                self.assertEqual(([('fr', '', 'The Forest', 'La forêt', HERO, VERSION + ' ')], []), (self.stored(), self.waiting()))
                fights(True)
                self.assertEqual('La forêt', title(self.at(hero, 'forest.php?op=fight')))
                fights(not listed)
                self.assertEqual('La forêt', dict(self.fields(self.at(hero, address), save))['trans'])
        fights(False)
        self.assertEqual(at_list(''), self.follow(hero, 'translatortool.php?op=list&u=unknown')[-1][0])

    def in_a_fight(self, hero=None):
        """The hero, a translator, in a fight of the forest's: their browser."""
        hero = hero or self.sign_in(HERO)
        self.query("UPDATE accounts SET level=5,hitpoints=5000,maxhitpoints=5000,attack=5,defense=5,turns=50,alive=1,badguy='',specialinc='' WHERE acctid=?", [self.accounts[HERO]])
        for _ in range(40):
            action, fields = next((action, fields) for action, fields in self.forms_of(self.at(hero, 'forest.php')) if 'op=search' in action and dict(fields).get('type', '') == '')
            self.follow(hero, action, fields)
            if self.query('SELECT badguy FROM accounts WHERE acctid=?', [self.accounts[HERO]])[0]['badguy']:
                return hero
        self.fail('The forest had nobody in 40 searches.')

    def test_what_is_refused_and_each_kind_of_mark(self):
        """Nothing typed, too much, what can't be read, and a translation that asks for more marks than its text, from both pages: beside the box, everything kept, nothing stored. Fewer
        marks, another order and a doubled % are fine, and a text with no mark of its own is never checked."""
        fay = self.sign_in(FAY)
        more = lambda has, asks: f'The text has {has} mark{"" if has == 1 else "s"} such as %s, and this asks for {asks}. Write %% for a % of its own.'
        tries = (('You %s.', 'Du %s %s.', more(1, 2)), ('You %s.', '%2$s', more(1, 2)), ('You %s.', 'Du %s 100% sicher', more(1, 2)), ('You %s and %s.', 'Du %s, %s, %d.', more(2, 3)), ('You %s and %s.', '%7$s', more(2, 7)),
                 ('You %s.', '`%Du %s %s', more(1, 2)), ('`%%You %s.', '`%Du %s', None), ('You %s.', '', FIRST), ('You %s.', ' \r\n ', FIRST), ('You %s.', 'w' * 65536, 'Too long. It holds 65,535 bytes, and this has 65,536.'),
                 ('You %s.', b'\xff', "That couldn't be read. Type it again."), ('You %s.', 'Du', ''), ('You %s.', '`%Du`0 %s 100%%', ''), ('You %s and %s.', '%2$s und %1$s', ''), ('100% of it `%all`0.', 'Zu 100% %s und %d', ''), ('`%Pink', '`%Rosa %s', ''),
                 ('`%%Pink %s', '`%%Rosa %s', ''), ('A 50%% share of %s', 'Die 50%% von %s', ''), ('`5`0', '`5`4', ''))
        for listed in (True, False):
            for words, typed, why in tries:
                if why is None:
                    # Doubled in the text, so `% is a mark in its translation: the reader says what it makes of it.
                    why = json.loads(self.php_eval("echo json_encode(\\Resurrection\\Compatibility\\LegacySprintf::rewrite('`%Du %s', 1) === null);".join(["require getenv('ROOT') . '/src/autoload.php'; ", ''])))
                    why = more(1, 2) if why else ''
                with self.subTest(words=words, typed=str(typed)[:40], listed=listed):
                    self.query('DELETE FROM untranslated')
                    self.query('DELETE FROM translations')
                    self.waits('inn', words)
                    address, save = (at_text('inn', words), at_text('inn', words, 'save')) if listed else (at_t('inn', words), SAVE)
                    body = self.at(fay, address)
                    for button in ((None, 'next') if listed else (None,)) if why else (None,):
                        hops = self.press(fay, body, save, button, trans=typed)
                        if not why:
                            self.assertEqual([303, 200], [hop[1] for hop in hops], flat(hops[-1][3])[:300])
                            self.assertEqual([('fr', 'inn', words, typed, FAY, VERSION + ' ')], self.stored())
                            continue
                        again = self.refused(hops, why)
                        self.assertEqual({'Part of the game': 'inn', 'In English': words}, read_only(again))
                        if isinstance(typed, str):
                            self.assertEqual({**dict(self.fields(body, save)), 'trans': typed.replace('\r\n', '\n')}, dict(self.fields(again, save)))
                        self.assertEqual(([], [('fr', 'inn', words)]), (self.stored(), self.waiting()))
                    if why:
                        # The page that was refused can be put right.
                        self.assertEqual(303, self.press(fay, again, save, trans='Gut')[0][1])
                        self.assertEqual(('Gut', []), (self.stored()[0][3], self.waiting()))
                        # Emptied, it isn't taken away any more.
                        self.refused(self.press(fay, self.at(fay, address), save, trans=''), AWAY)
                        self.assertEqual('Gut', self.stored()[0][3])

    def test_a_text_of_sixty_thousand_bytes_there_and_back(self):
        words, says = ('A word. ' * 7500)[:59998] + '`n', ('Ein Wort. ' * 6000)[:59998] + '`n'
        fay = self.sign_in(FAY)
        self.waits('inn', words)
        body = self.at(fay, at_text('inn', words))
        self.assertEqual(words, read_only(body)['In English'])
        self.assertRegex(main(body), r"lang='en' tabindex='0' role='region' aria-label='In English'>")
        self.press(fay, body, at_text('inn', words, 'save'), trans=says)
        self.assertEqual([('fr', 'inn', words, says, FAY, VERSION + ' ')], self.stored())
        self.saved(self.press(fay, self.at(fay, at_text('inn', words)), at_text('inn', words, 'save')), NOTHING, at_list('inn'))

    def test_the_next_one_through_two_parts_to_the_end(self):
        """"Start" opens the first that waits; "Save and Do the Next" and "Skip This One" the next in its part, then the next part's first, and after the last one the list. What was skipped
        still waits. A skip is a link, and stores nothing."""
        for part, words in (('inn', ('A', 'B', 'C')), ('village', ('A', 'D')), ('zoo', ('Z',))):
            self.waits(part, *words)
        self.waits('zoo', 'German', language='de')
        fay = self.sign_in(FAY)
        start = u(re.search(r'<a class="button[^"]*" href="([^"]*)"[^>]*>Start</a>', main(self.at(fay, HOME)))[1])
        order = [('inn', 'A'), ('inn', 'B'), ('inn', 'C'), ('village', 'A'), ('village', 'D'), ('zoo', 'Z')]
        self.assertEqual(at_text(*order[0]), start)
        body, saved = self.at(fay, start), []
        for number, (part, words) in enumerate(order):
            after = at_text(*order[number + 1]) if number + 1 < len(order) else at_list('zoo')
            self.assertEqual({'Part of the game': part, 'In English': words}, read_only(body))
            if number % 2:
                skip = u(re.search(r'<a class="button[^"]*" href="([^"]*)"[^>]*>Skip This One</a>', main(body))[1])
                self.assertEqual(at_text(part, words, 'skip'), skip)
                hops = self.follow(fay, skip)
                self.assertEqual([303, 200], [hop[1] for hop in hops])
                self.assertEqual((after, None), (re.sub(r'&c=[0-9-]+\Z', '', hops[-1][0]), done(hops[-1][3])))
                body = hops[-1][3]
            else:
                body = self.saved(self.press(fay, body, at_text(part, words, 'save'), 'next', trans=words * 2), f'Saved: {words}', after)
                saved.append((part, words))
            self.assertEqual(sorted(('fr', part, words, words * 2) for part, words in saved), sorted(row[:4] for row in self.stored()))
        self.assertEqual([('de', 'zoo', 'German'), ('fr', 'inn', 'B'), ('fr', 'village', 'A'), ('fr', 'zoo', 'Z')], self.waiting())
        self.saved(self.press(fay, self.at(fay, at_text('zoo', 'Z')), at_text('zoo', 'Z', 'save'), 'next', trans='ZZ'), 'Saved: Z', at_list('zoo'))
        # From one that was translated already, and one that somebody deleted meanwhile, it goes on the same.
        self.assertEqual(at_text('inn', 'B'), re.sub(r'&c=[0-9-]+\Z', '', self.follow(fay, at_text('inn', 'A', 'skip'))[-1][0]))
        self.assertEqual(303, self.follow(fay, at_text('inn', 'Nobody has it', 'skip'))[0][1])

    def test_a_delete_asks_and_the_game_shows_english_again(self):
        """"Delete", only on a text that has a translation, asks on the card; the answer takes the text's translations of this language away, no other's, and the page it came from is English
        again. From both pages, and "Cancel" back to the text."""
        fay, reader = self.sign_in(FAY), self.sign_in(PLAYER)
        german = self.translated(ONE, TORCH, 'Eine Fackel', 'de')
        for listed in (True, False):
            with self.subTest(listed=listed):
                other = self.translated(ONE, 'Another', 'Autre')
                self.translated(ONE, TORCH, 'Une torche brûle.')
                self.assertIn('Une torche brûle.', flat(self.at(reader, PAGE + 'one')))
                address, gone = (at_text(ONE, TORCH), at_text(ONE, TORCH, 'del')) if listed else (at_t(ONE, TORCH), DELETE)
                hops = self.press(fay, self.at(fay, address), gone)
                self.assertEqual([200], [hop[1] for hop in hops])
                question = hops[-1][3]
                self.whole(question)
                self.assertEqual(('One Text', (address, 'The Text')), (title(question), (re.sub(r'&c=[0-9-]+\Z', '', way(question)[0]), way(question)[1])))
                self.assertEqual('Delete This Translation? A torch burns. It is deleted for good: the game shows the English text again. Delete the translation Cancel', flat(staff.QUESTION.search(question)[1]))
                self.assertIn("<a class='button' href=\"" + html.escape(address) + '">Cancel</a>', question)
                self.assertEqual(3, len(self.table()))
                self.saved(self.press(fay, question, gone), 'Deleted: A torch burns.', at_list(ONE) if listed else address)
                self.assertEqual({german, other}, set(self.table()))
                shown = flat(self.at(reader, PAGE + 'one'))
                self.assertIn('A torch burns.', shown)
                self.assertNotIn('Une torche', shown)
                self.query('DELETE FROM translations WHERE tid=?', [other])
                # One that changed since the question, and one that's gone.
                self.translated(ONE, TORCH, 'Une torche brûle.')
                question = self.press(fay, self.at(fay, address), gone)[-1][3]
                self.query("UPDATE translations SET outtext='Autrement' WHERE language='fr'")
                back = (LIST[0], at_list(ONE)) if listed else ('Back to the Text', address)
                self.small(self.press(fay, question, gone), 409, EXPIRED, back)
                question = self.press(fay, self.at(fay, address), gone)[-1][3]
                self.query("DELETE FROM translations WHERE language='fr'")
                self.small(self.press(fay, question, gone), 404, GONE, back)
                self.assertEqual({german}, set(self.table()))

    def test_a_text_changed_translated_and_gone_meanwhile(self):
        """What the editors give: 409 with everything typed, a fresh form, and what is stored now beside the box; a small page for one that's gone from the list."""
        fay = self.sign_in(FAY)
        for listed in (True, False):
            with self.subTest(listed=listed):
                self.query('DELETE FROM translations')
                self.query('DELETE FROM untranslated')
                self.waits('inn', TORCH)
                address, save = (at_text('inn', TORCH), at_text('inn', TORCH, 'save')) if listed else (at_t('inn', TORCH), SAVE)
                body = self.at(fay, address)
                ident = self.translated('inn', TORCH, 'Leurs mots')
                for theirs in ('Leurs mots', 'Encore'):
                    self.query('UPDATE translations SET outtext=? WHERE tid=?', [theirs, ident])
                    before = self.table()
                    hops = self.press(fay, body, save, trans='Les miens')
                    self.assertEqual(([409], 'no-store'), ([hop[1] for hop in hops], hops[-1][2]['Cache-Control']))
                    again = hops[-1][3]
                    self.assertEqual({'text-trans': 'Stored now: ' + theirs}, {name: box['why'] for name, box in boxes(again).items()})
                    self.assertEqual((MEANWHILE, [('Your translation', 'text-trans')]), refusal(again))
                    self.assertEqual(('Les miens', before), (dict(self.fields(again, save))['trans'], self.table()))
                    body = again
                self.press(fay, body, save)
                self.assertEqual('Les miens', self.table()[ident]['outtext'])
                # The same words by somebody else, meanwhile.
                body = self.at(fay, address)
                self.query("UPDATE translations SET outtext='Pareil' WHERE tid=?", [ident])
                again = self.press(fay, body, save, trans='Pareil')[-1]
                self.assertEqual((409, (SAME, [])), (again[1], refusal(again[3])))
                body = self.at(fay, address)
                self.query('DELETE FROM translations')
                self.query('DELETE FROM untranslated')
                hops = self.press(fay, body, save, trans='Trop tard')
                if listed:
                    self.small(hops, 404, GONE, (LIST[0], at_list('inn')))
                    self.assertEqual({}, self.table())
                else:
                    # The T names its text itself, which may be stored nowhere: what was typed is there with a fresh form.
                    self.assertEqual((409, 'Trop tard'), (hops[-1][1], dict(self.fields(hops[-1][3], save))['trans']))

    # The T ----------------------------------------------------------------------------------------------------------

    def test_the_t_over_the_village_and_over_a_fight_gives_the_page_back(self):
        """The T's link has no window any more. Its page and all it does, a refusal, a save, the question, a delete and a small page, leave the links, the kept page and the fight as they were;
        "Back to the Game" leads to that very page, and a link of it goes on."""
        self.setting('forestchance', 0)
        self.query("UPDATE accounts SET badguy='' WHERE acctid=?", [self.accounts[HERO]])
        for fight in (False, True):
            with self.subTest(fight=fight):
                # The switch before the fight: with one open the page of it answers with the fight (maintenance task 89).
                self.query("UPDATE accounts SET badguy='',specialinc='' WHERE acctid=?", [self.accounts[HERO]])
                fay = self.sign_in(HERO)
                self.press(fay, self.at(fay, HOME), SWITCH)
                if fight:
                    self.in_a_fight(fay)
                body = self.at(fay, 'forest.php?op=fight' if fight else 'village.php')
                before = self.left(HERO)
                self.assertEqual(fight, before['badguy'] != '')
                links = [u(link) for link in re.findall(r"<a href='(translatortool\.php\?u=[^']*)' class='t(?:hot)?'>T</a>", body)]
                self.assertGreater(len(links), 5)
                self.assertNotRegex(body, r"<a href='translatortool\.php[^>]*(?:target|onclick|data-rz-popup)")
                same = lambda where: self.assertEqual(before, self.left(HERO), where)
                address = next(link for link in links if '%25' not in link)
                hops = self.follow(fay, address)
                self.assertEqual([200], [hop[1] for hop in hops])
                page = hops[-1][3]
                same('opened')
                self.whole(page)
                self.assertEqual('One Text', title(page))
                self.assertEqual(('badnav.php', 'Back to the Game'), (re.sub(r'\?c=.*', '', way(page)[0]), way(page)[1]))
                self.assertNotIn('rz-staffnav', page)
                self.assertNotRegex(page, r'href="(?:village|forest)\.php')
                self.refused(self.press(fay, page, SAVE, trans=''), FIRST)
                same('refused')
                self.saved(self.press(fay, page, SAVE, trans='Voilà'), 'Saved: ' + self.named(page), address)
                same('saved')
                [(where, status, headers, small)] = self.press(fay, page, SAVE, trans='Encore')
                self.small([(where, status, headers, re.sub(r"<a href='translatortool[^>]*>T</a>", '', small))], 409, EXPIRED, ('Back to the Text', address))
                same('a small page')
                question = self.press(fay, self.follow(fay, address)[-1][3], DELETE)[-1][3]
                same('asked')
                self.saved(self.press(fay, question, DELETE), 'Deleted: ' + self.named(page), address)
                same('deleted')
                self.assertEqual((400, 1), (self.follow(fay, 'translatortool.php')[-1][1], 1))
                same('an address that is none')
                status, _, again = fay.request('badnav.php')
                self.assertEqual(200, status)
                self.assertEqual('rz-main-fight' in body, 'rz-main-fight' in again)
                self.assertEqual(fight, 'rz-main-fight' in again)
                if fight:
                    action, fields = next((action, fields) for action, fields in self.forms_of(again) if 'op=fight' in action)
                    self.assertEqual(200, self.follow(fay, action, fields)[-1][1])
                else:
                    self.assertEqual(200, self.follow(fay, u(re.search(r'href="(bank\.php[^"]*)"', again)[1]))[-1][1])

    @staticmethod
    def named(page):
        words = ' '.join(re.sub('`.', '', read_only(page)['In English'].replace('`n', ' ')).split())
        return words if len(words) <= 40 else words[:40].rstrip() + '...'

    def test_the_old_addresses_lead_to_what_does_their_work(self):
        """translatortool.php's list is the part's; a text with itself in the address is its page; the forms of before are told that they are too old; and every link the pages of task 82 had."""
        self.waits('village', TORCH)
        self.translated('village', 'Old', 'Vieux')
        fay = self.sign_in(FAY)
        for address, lands in (('translatortool.php?op=list', HOME), ('translatortool.php?op=list&u=village', at_list('village'))):
            hops = self.follow(fay, address)
            self.assertEqual(([303, 200], lands), ([hop[1] for hop in hops], hops[-1][0]))
        self.assertEqual('Texts to Translate', title(self.at(fay, 'untranslated.php?op=list')))
        self.assertEqual((1, 1), tuple(map(len, texts(self.at(fay, 'untranslated.php?op=list&ns=village')))))
        for words in (TORCH, 'Old'):
            body = self.at(fay, 'untranslated.php?op=list&mode=edit&ns=village&intext=' + quote(words))
            self.assertEqual({'Part of the game': 'village', 'In English': words}, read_only(body))
        csrf = dict(self.fields(self.at(fay, HOME), SWITCH))['csrf_token']
        for address in ('untranslated.php?op=step2', 'untranslated.php?op=list&mode=save&ns=village'):
            self.small(self.asks(fay, address, {'csrf_token': csrf, 'intext': TORCH, 'outtext': 'x'}), 409, EXPIRED, (LIST[0], at_list('village') if 'ns=' in address else HOME))
            self.small(self.asks(fay, address), 405, BUTTONS, (LIST[0], at_list('village') if 'ns=' in address else HOME))
        self.assertEqual(1, len(self.table()))

    def test_a_form_twice_twice_at_once_and_after_a_sign_out(self):
        """From both pages: one write, and the small page for the rest; two translators at once write one row."""
        fay = self.sign_in(FAY)
        for listed in (True, False):
            with self.subTest(listed=listed):
                self.query('DELETE FROM translations')
                self.query('DELETE FROM untranslated')
                self.waits('inn', TORCH)
                address, save = (at_text('inn', TORCH), at_text('inn', TORCH, 'save')) if listed else (at_t('inn', TORCH), SAVE)
                back = (LIST[0], at_list('inn')) if listed else ('Back to the Text', address)
                fields = {**dict(self.fields(self.at(fay, address), save)), 'trans': 'Un'}
                with ThreadPoolExecutor(2) as pool:
                    self.assertEqual([303, 409], sorted(pool.map(lambda _: fay.request(save, fields)[0], range(2))))
                self.assertEqual(['Un'], [row[3] for row in self.stored()])
                self.small(self.asks(fay, save, fields), 409, EXPIRED, back)
                fields = {**dict(self.fields(self.at(fay, address), save)), 'trans': 'Deux'}
                for token in ('0' * 64, ''):
                    self.small(self.asks(fay, save, {**fields, 'action_token': token}), 409, EXPIRED, back)
                self.assertEqual(403, self.asks(fay, save, {**fields, 'csrf_token': '0' * 64})[-1][1])
                self.small(self.asks(fay, save, [*fields.items(), ('extra', '1')]), 400, TAKEN, back)
                self.assertEqual(['Un'], [row[3] for row in self.stored()])
                # Two translators at once, of a text with no row yet.
                self.query('DELETE FROM translations')
                self.waits('inn', TORCH)
                self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [self.flags['SU_IS_TRANSLATOR'], self.accounts[PLAYER]])
                try:
                    other = self.sign_in(PLAYER)
                    tries = [(who, {**dict(self.fields(self.at(who, address), save)), 'trans': who.login}) for who in (fay, other)]
                    with ThreadPoolExecutor(2) as pool:
                        self.assertEqual([303, 409], sorted(pool.map(lambda one: one[0].request(save, one[1])[0], tries)))
                    self.assertEqual(1, len(self.table()))
                finally:
                    self.query('UPDATE accounts SET superuser=0 WHERE acctid=?', [self.accounts[PLAYER]])
                fields = dict(self.fields(self.at(fay, address), save))
                new = self.sign_in(FAY)
                self.at(new, HOME)
                self.assertEqual(403, self.asks(new, save, {**fields, 'trans': 'Signed out'})[-1][1])
                self.assertNotIn('Signed out', [row[3] for row in self.stored()])
                fay = new

    def test_the_cached_translations_go_with_each_change(self):
        """With the cache of translations on, as a host's configuration file sets it, a player reads each save, change and delete at once, on the text's own part and on another of its page."""
        cache, tree, config = (Path(self.work.name) / name for name in ('cache', 'tree-cached', 'dbconnect-cached.php'))
        cache.mkdir()
        cache.chmod(0o777)
        config.write_text(self.config.read_text().replace('$DB_USEDATACACHE = 0;', '$DB_USEDATACACHE = 1;').replace("$DB_DATACACHEPATH = '';", f"$DB_DATACACHEPATH = '{cache}';"))
        tree.mkdir()
        for entry in self.tree.iterdir():
            (tree / entry.name).symlink_to(config if entry.name == 'dbconnect.php' else entry.resolve())
        self.setting('cachetranslations', 1)
        server, port = type('Cached', (type(self),), {'tree': tree}).start_server(Path(self.work.name) / 'cached.out')
        self.port = port
        try:
            fay, reader = self.sign_in(FAY), self.sign_in(PLAYER)
            read = lambda part: next(line for line in ('Une', 'Deux', 'Trois', 'A torch burns.') if line in flat(self.at(reader, PAGE + part)))
            self.assertEqual('A torch burns.', read('one'))
            self.assertTrue([file.name for file in cache.iterdir() if 'translations-texts.phpopone' in file.name], sorted(file.name for file in cache.iterdir()))
            self.press(fay, self.at(fay, at_t(ONE, TORCH)), SAVE, trans='Une')
            self.assertEqual(('Une', 'A torch burns.'), (read('one'), read('two')))
            self.press(fay, self.at(fay, at_text(ONE, TORCH)), at_text(ONE, TORCH, 'save'), trans='Deux')
            self.assertEqual(('Deux', 'A torch burns.'), (read('one'), read('two')))
            self.press(fay, self.at(fay, at_t('texts.php', TORCH)), SAVE, trans='Trois')
            self.assertEqual('Trois', read('two'))
            question = self.press(fay, self.at(fay, at_t(TWO, TORCH)), DELETE)[-1][3]
            self.press(fay, question, DELETE)
            self.assertEqual('A torch burns.', read('two'))
        finally:
            del self.port
            server.terminate()
            server.wait(timeout=10)

    def test_a_write_that_fails_writes_nothing_and_who_may(self):
        """A save the database refuses halfway leaves the text waiting. And each flag alone: SU_IS_TRANSLATOR opens both pages and each press, nothing else does; nobody signed in gets neither."""
        fay = self.sign_in(FAY)
        self.waits('inn', TORCH)
        body = self.at(fay, at_text('inn', TORCH))
        self.query("ALTER TABLE translations ADD CONSTRAINT texts_fixture CHECK (outtext<>'Refused')")
        try:
            self.small(self.press(fay, body, at_text('inn', TORCH, 'save'), trans='Refused'), 500, WRONG, (LIST[0], at_list('inn')))
            self.expected_errors += 1
        finally:
            self.query('ALTER TABLE translations DROP CONSTRAINT texts_fixture')
        self.assertEqual(([], [('fr', 'inn', TORCH)]), (self.stored(), self.waiting()))
        self.translated('inn', 'Old', 'Vieux')
        before = (self.table(), self.waiting())
        addresses = (HOME, at_list('inn'), at_text('inn', TORCH), at_text('inn', 'Old', 'skip'), at_t('inn', TORCH), at_text('inn', TORCH, 'save'), at_text('inn', 'Old', 'del'), SAVE, DELETE, SWITCH, COLLECT)
        for flag in ('SU_IS_TRANSLATOR', 'SU_EDIT_CONFIG', 'SU_EDIT_USERS', 'SU_POST_MOTD', None):
            self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [self.flags[flag] if flag else 0, self.accounts[PLAYER]])
            browser = self.sign_in(PLAYER)
            for number, address in enumerate(addresses):
                with self.subTest(flag=flag, address=address):
                    self.allow(address, PLAYER)
                    status = browser.request(address)[0]
                    self.assertEqual((200, 200, 200, 303, 200, 405, 405, 405, 405, 405, 403)[number] if flag == 'SU_IS_TRANSLATOR' else 403, status)
                    if number > 4 and flag != 'SU_IS_TRANSLATOR':
                        self.allow(address, PLAYER)
                        self.assertEqual(403, browser.request(address, {'trans': 'x'})[0])
        self.query('UPDATE accounts SET superuser=0 WHERE acctid=?', [self.accounts[PLAYER]])
        for address in addresses:
            self.assertIn(Browser(self.port).request(address)[0], (302, 303, 403), address)
        self.assertEqual(before, (self.table(), self.waiting()))


if __name__ == '__main__':
    unittest.main()
