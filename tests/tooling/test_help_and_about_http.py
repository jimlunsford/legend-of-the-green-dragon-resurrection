"""The help and About (maintenance task 72; docs/UI-DESIGN-SPEC.md, "The help" and "About"), read over HTTP as a player, a
visitor and the dead read them.

- Every string of the six help pages at c500288, task 71's commit, stands on the new ones, in order and without its colors, but
  for those CHANGED names with what became of each; and a host's translation of one is found by the old string.
- The help: its topics, Multiple Cities' among them, a host's module on each of its three hooks, the way to the staff, the
  story; the primer's links; the questions, folded with no script.
- About: its choices, its ways, the server's own words, a module's link; its modules, of each kind; its settings, each at a
  value, at its default with no row, at 0 and at 1, and what the modules add.
- Reading them stores nothing, changes nothing of the page the player left, and begins a due day on About alone.

The authors' text and Jim's words are test_about_pages_http.py's. The fixtures are test_fight_page_http.py's: its players, its
pinned clock and its tree. Two modules of this file's stand for a host's: one speaks in the hooks, one is the island Multiple
Cities' last question asks about.
"""
import html
import json
import re
import subprocess
import unittest

import doc_urls
import test_fight_page_http as fights
from test_account_mail_http import Client
from test_dead_pages_http import words
from test_papers_http import attribute, main, said, wayout

ROOT = fights.ROOT
BEFORE = 'c500288e54c1bb147db80ac5b99bb80bdb5e9416'
FIXTURE, ISLAND = 'resurrectionhelpfixture', 'newbieisland'
HELP, CITIES = 'petition.php?op=faq', 'runmodule.php?module=cities&op=faq'
TITLES = {HELP: 'New Player Help', 'petition.php?op=primer': 'New Player Primer', 'petition.php?op=faq1': 'How the Game Works', 'petition.php?op=faq2': 'How the Game Works, with Spoilers',
          'petition.php?op=faq3': 'Technical Questions', CITIES: 'Travel and the Other Villages'}
ABOUT = {'about.php': 'About Resurrection', 'about.php?op=setup': 'Its Settings', 'about.php?op=listmodules': 'Its Modules', 'about.php?op=license': 'License'}
FILES = {HELP: 'lib/petition/petition_faq.php', 'petition.php?op=primer': 'lib/petition/petition_primer.php', 'petition.php?op=faq1': 'lib/petition/petition_faq1.php',
         'petition.php?op=faq2': 'lib/petition/petition_faq2.php', 'petition.php?op=faq3': 'lib/petition/petition_faq3.php', CITIES: 'modules/cities.php'}
TOPICS = [('petition.php?op=primer', 'New Player Primer', 'Your first day, fighting, dying and coming back.'), ('petition.php?op=faq1', 'How the Game Works', 'Questions and answers about playing.'),
          ('petition.php?op=faq2', 'How the Game Works, with Spoilers', 'The answers you may want to find yourself.'),
          ('petition.php?op=faq3', 'Technical Questions', 'Cookies, errors, and being attacked while you were away.')]
TRAVEL = (CITIES, 'Travel and the Other Villages', 'How to get about, and what it costs.')
STUCK = 'Still stuck? Ask the staff.'
LODGE = "JCP's Hunter Lodge sells them too, for points."
# The strings that changed, each with what stands in its place, or None where it went: a page's old title said again, the
# contents' headings, and what the game does no longer (Jim's decision of 2026-12-22).
POPUPS = ("`@It doesn't any more. The petition, Ye Olde Mail and the Message of the Day (MoTD) are pages of the game now, with the way back beside the title. A new Message of the "
          'Day puts a mark on MoTD.`n')
CHANGED = {
    HELP: {'`^`bContents:`b`0`n': None, '`^`bNew Player & FAQ`b`0`n': None},
    'petition.php?op=primer': {
        r'One thing you should probably keep an eye on though, are your hit points.  This is found under \"Vital Info.\"':
            "One thing you should probably keep an eye on though, are your hit points.  They're the green bar by your name.",
        # The headings are in title case.
        '`^`bThe village square`b`n': 'The Village Square', '`^`bYour first day`b`n': 'Your First Day', '`^`bPvP (Player versus Player)`b`n': 'PvP (Player Versus Player)',
        '`^`bReady to take on the world!`b`n': 'Ready to Take On the World!',
        # What the winner of a player's fight gets (maintenance task 89b, Jim's words).
        "If you attack someone else in PvP, you'll get %s%% of the experience they had, and any gold they had on hand.":
            "If you attack someone else in PvP, you'll get %s%% of the experience they had, and gold by their level and what they had on hand.",
        "If someone else attacks you and they lose, you'll gain the gold they had on hand, and %s%% of their experience.":
            "If someone else attacks you and they lose, you'll gain gold by their level and what they had on hand, and %s%% of their experience."},
    'petition.php?op=faq1': {
        '`n`n`c`bGeneral questions`b`c`n': None,
        "Also, the thing to understand is that not all the comments are posted immediately, and that sometimes a person won't press the refresh or add button for several minutes, during "
        'which time more comments could have been said that the person missed while they were typing their own.':
            'Answers stand right under the post they answer, so you can follow one conversation at a time.'},
    'petition.php?op=faq2': {},
    'petition.php?op=faq3': {
        # Nothing watches the server (maintenance task 89b, Jim's words).
        "Any server problems are caught less then 5 minutes after occurring, so if there is a problem, it's known - and we are working on it.":
            "If it's down for everybody, we probably know - and we are working on it.",
        '`n`n`c`bSpecific and technical questions`b`c`n': None, '`^5. Why is the site giving me so many popups?`n': '`^5. Why did the site give me so many popups?`n',
        "`@Please turn off your popup blocker. These aren't ads.`n": POPUPS, 'We use popup windows in the game for the following purposes:`n': None, 'a) To file a petition.`n': None,
        'b) To write and receive Ye Olde Mail.`n': None, 'c) To make sure you see our newest Message of the Day (MoTD).`n': None,
        "That last one is very important, since until you've viewed it the window will continue to try to open on every page load. These messages are for server announcements such as "
        "outages, current known bugs (which you really don't have to petition about, since we already know of them), and other things that the staff think you need to know about right "
        'away.`n`n': "These messages are for server announcements such as outages, current known bugs (which you really don't have to petition about, since we already know of them), and "
                     'other things that the staff think you need to know about right away.`n`n'},
    CITIES: {'`n`n`c`bQuestions about the multiple village system`b`c`n': None,
             'Or press the Travel link (in the City Gates or Village Gates category) in the navigation bar.`n`n': "Or press Travel on the village's map.`n`n"},
}
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Help Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	if (!getsetting('fixture_help',0)) return $args;
	if ($hook==='faq-pretoc') output("`^The host's `\$first`^ line.`0`n");
	if ($hook==='faq-toc') { output("&#149;<a href='petition.php?op=primer'>`@The Host's Own Questions`0</a><br/>", true); if (getsetting('fixture_help',0)==2) $args = ['topics'=>'none']; }
	if ($hook==='faq-posttoc') output("`2The host's last line.");
	if ($hook==='about') { addnav('The Host'); addnav('W?The Host\'s Page','list.php'); output("`3The host's word on About.`0"); }
	if ($hook==='showsettings') {
		$args['settings'] = array_merge($args['settings'], ["`^The Host's`0 Settings,title", 'hosta'=>'A `$plain`0 value,viewonly', 'hostb'=>'A value with HTML,viewonly', 'hostc'=>'One that is not there,viewonly',
			'hostd'=>['Counted %s times,viewonly', 3], 'hoste'=>'A yes,bool', 'hostf'=>'A list,viewonly', 'Read this: it matters.,note', 'maxlistsize'=>'A setting of the game,viewonly', 'hostg'=>'A secret,password',
			'An empty title,title', 'Its Second,title', 'hosth'=>'None,viewonly', 'hosti'=>'One,viewonly']);
		$args['values'] = array_merge($args['values'], ['hosta'=>'12', 'hostb'=>'<b onclick="x">so</b> `^yellow & more', 'hoste'=>1, 'hostf'=>['a'=>1,'b'=>'<i>'], 'hostg'=>'the secret', 'hosth'=>0, 'hosti'=>1]);
	}
	return $args;
}
"""
ISLE = r"""<?php
function newbieisland_getmoduleinfo(){return ['name'=>'Island','version'=>'1','author'=>'Tests','category'=>'Tests','settings'=>['villagename'=>'Name|Isle of Wen']];}
"""
# Each core setting: its name on the page, and what a stored value shows as; the first of the pairs is its default, with no row.
SETTINGS = {
    'pvp': ('Players can attack each other', [('1', 'Yes'), ('0', 'No')]), 'pvpday': ('Attacks a day', [('3', '3'), ('0', '0'), ('1', '1'), ('1200', '1,200')]),
    'pvpimmunity': ('Days a new player is safe', [('5', '5'), ('0', '0'), ('1', '1'), ('12', '12')]), 'pvpminexp': ('Experience that ends the safety', [('1500', '1,500'), ('0', '0'), ('1', '1')]),
    'newplayerstartgold': ('Gold to start with', [('50', '50'), ('0', '0'), ('1', '1'), ('12500', '12,500')]), 'turns': ('Forest fights a day', [('10', '10'), ('0', '0'), ('1', '1'), ('1000', '1,000')]),
    'soap': ('Rude words in talk', [('1', 'Filtered'), ('0', 'Not Filtered')]), 'daysperday': ('Game days in a real day', [('4', '4'), ('1', '1'), ('6', '6')]),
    'specialtybonus': ('Extra uses of your specialty a day', [('1', '1'), ('0', '0'), ('4', '4')]), 'dropmingold': ('Creatures always drop at least a quarter of their gold', [('0', 'No'), ('1', 'Yes')]),
    'fightsforinterest': ('Most forest fights left that still earn interest', [('4', '4'), ('0', '0'), ('1', '1')]), 'mininterest': ('Lowest interest', [('1', '1%'), ('0', '0%'), ('2.5', '2.5%')]),
    'maxinterest': ('Highest interest', [('10', '10%'), ('0', '0%'), ('1', '1%')]), 'borrowperlevel': ('Gold you can borrow, for each level', [('20', '20'), ('0', '0'), ('1', '1'), ('2000', '2,000')]),
    'allowgoldtransfer': ('Players can send gold', [('1', 'Yes'), ('0', 'No')]), 'mintransferlev': ('Level to send gold from', [('3', '3'), ('0', '0'), ('1', '1')]),
    'transferperlevel': ('Most in one gift, for each level of who gets it', [('25', '25'), ('0', '0'), ('1', '1')]), 'transferreceive': ('Gifts a player can get a day', [('3', '3'), ('0', '0'), ('1', '1')]),
    'maxtransferout': ('Most you can send a day, for each of your levels', [('25', '25'), ('0', '0'), ('1', '1')]),
    'mailsizelimit': ('Longest letter', [('1024', 'about 1,000 letters'), ('0', 'about 1 letter'), ('1', 'about 1 letter'), ('99', 'about 99 letters'), ('65535', 'about 65,000 letters')]),
    'inboxlimit': ('Letters that fill a mailbox', [('50', '50 unread'), ('0', '1 unread'), ('1', '1 unread'), ('2000', '2,000 unread')]), 'oldmail': ('Days a letter is kept', [('14', '14'), ('0', '1'), ('1', '1')]),
    'expirecontent': ('Talk in closed rooms, and news', [('180', '180 days'), ('0', 'For good'), ('1', '1 day'), ('3650', '3,650 days')]), 'expiretrashacct': ('A character nobody ever played', [('1', '1 day'), ('0', 'For good'), ('2', '2 days')]),
    'expirenewacct': ('A character at level 1 with no dragon kills', [('10', '10 days'), ('0', 'For good'), ('1', '1 day')]), 'expireoldacct': ('Any other character nobody plays', [('45', '45 days'), ('0', 'For good'), ('1', '1 day')]),
    # Held between five minutes and a day whatever is stored.
    'LOGINTIMEOUT': ("Time until you're logged out", [('900', '15 minutes'), ('0', '5 minutes'), ('1', '5 minutes'), ('450', '7.5 minutes'), ('86400', '1,440 minutes')]),
}
GROUPS = {'Fighting Other Players': ['pvp', 'pvpday', 'pvpimmunity', 'pvpminexp'], 'Starting Out': ['newplayerstartgold', 'turns', 'soap'], 'New Days': ['daysperday', 'specialtybonus', 'dropmingold'],
          'The Bank': ['fightsforinterest', 'mininterest', 'maxinterest', 'borrowperlevel', 'allowgoldtransfer', 'mintransferlev', 'transferperlevel', 'transferreceive', 'maxtransferout'],
          'Mail': ['mailsizelimit', 'inboxlimit', 'oldmail'], 'How Long Things Are Kept': ['expirecontent', 'expiretrashacct', 'expirenewacct', 'expireoldacct', 'LOGINTIMEOUT']}
CLOCK = ['How long a game day lasts', 'The time in the game', "The server's time", 'The last new day', 'The next new day']
DAG = ('Dag Durnick Bounty Settings', [('Minimum amount per level of target for bounty', '50'), ('Maximum amount per level of target for bounty', '200'), ('Minimum player level for being a bounty target', '3'),
                                       ('Percentage of bounty kept by Dag Durnick', '10'), ('How many bounties can a person set per day', '5')])


def old_strings(address):
    """The text of each output() of a help page at BEFORE, in order, as the file writes it."""
    code = subprocess.run(['git', 'show', f'{BEFORE}:{FILES[address]}'], cwd=ROOT, capture_output=True, text=True, check=True).stdout
    if address == CITIES:
        code = code[code.index('function cities_faq() {'):]
        code = code[:code.index('\n}\n')]
    return re.findall(r'(?<![_a-z])output\("((?:[^"\\]|\\.)*)"', code)


def squeezed(text):
    return re.sub(r'\s+', '', text)


def pieces(literal):
    """What a page shows of a string, without its spaces, codes, tags and number, in the pieces its values leave."""
    value = re.sub(r'\\(.)', r'\1', literal)
    value = re.sub(r'<[a-z/][^>]*>', '', re.sub(r'`.', '', value.replace('%%', '\0')))
    value = re.sub(r'\A[0-9]+\.(?:[a-z]\.)?\s+', '', html.unescape(value).strip())
    return [squeezed(part.replace('\0', '%')) for part in value.split('%s') if part.strip()]


def folds(body):
    """Each question: (its line, its answer as paragraphs, whether it stands open)."""
    return [(words(line), [words(p) for p in re.findall(r'(?s)<p>(.*?)</p>', answer)], bool(opened))
            for opened, line, answer in re.findall(r'(?s)<details class="rz-fold"( open)?><summary><b>(.*?)</b></summary>\s*<div class="rz-tale">(.*?)</div></details>', body)]


def topics(body):
    return [(html.unescape(link), words(title), words(about)) for link, title, about in
            re.findall(r'<li><a href="([^"]*)"><b>(.*?)</b><small>(.*?)</small></a></li>', re.search(r'(?s)<ul class="rz-topics">(.*?)</ul>', body)[1])]


def groups(body):
    """Its Settings: each heading with its rows, (name, value), and a note as (its words, None)."""
    found = []
    for title, rows in re.findall(r"(?s)<h2 class='rz-wares-head'>(.*?)</h2>(.*?)(?=<h2|\Z)", main(body)):
        found.append((words(title), [(words(name or note), None if note else html.unescape(value)) for name, value, note in
                                     re.findall(r"(?s)<div><dt>(.*?)</dt><dd>(.*?)</dd></div>|<p class='rz-hint'>(.*?)</p>", rows)]))
    return found


def modules(body):
    """Its Modules: each category with its rows, (name, version, what stands at the end, the credit's markup)."""
    found = []
    for title, rows in re.findall(r"(?s)<h2 class='rz-wares-head'>(.*?)</h2><ul class='rz-mods'>(.*?)</ul>", body):
        found.append((words(title), [(html.unescape(name), html.unescape(version), side.strip(), credit) for name, version, side, credit in
                                     re.findall(r"(?s)<li><b>(.*?)</b> <span class='rz-mod-version'>(.*?)</span>(.*?)(?:<small>(.*?)</small>)?</li>", rows)]))
    return found


class HelpAndAboutHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.files = [ROOT / 'modules' / (name + '.php') for name in (FIXTURE, ISLAND)]
        for file, code in zip(cls.files, (MODULE.replace('NAME', FIXTURE), ISLE)):
            with file.open('x') as out:
                out.write(code)
        for name in (FIXTURE, ISLAND):
            cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,0,?)', [name, '1'])
        for hook in ('faq-pretoc', 'faq-toc', 'faq-posttoc', 'about', 'showsettings'):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])

    @classmethod
    def tearDownClass(cls):
        try:
            for file in cls.files:
                file.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename IN (?,?)', [FIXTURE, ISLAND])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.whole = {row['setting']: row['value'] for row in self.query('SELECT setting,value FROM settings')}
        self.active(1, FIXTURE, 'cities', 'dag', 'lodgebook')
        for name, value in (('fixture_help', 0), ('villagename', 'Degolburg'), ('impressum', ''), ('pvp', 1), ('multimaster', 0)):
            self.setting(name, value)
        self.visitor = Client(self.port)

    def tearDown(self):
        # A test may have taken a row away, which the fixture's own does not bring back.
        there = {row['setting'] for row in self.query('SELECT setting FROM settings')}
        for name in self.whole.keys() - there:
            self.setting(name, self.whole[name])
        self.query("DELETE FROM modules WHERE modulename LIKE 'helprow%'")
        self.query("DELETE FROM translations WHERE author='HelpTest'")
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def active(self, on, *names):
        self.query('UPDATE modules SET active=? WHERE modulename IN (' + ','.join('?' * len(names)) + ')', [on, *names])

    def hero(self, login, **fields):
        return self.player(login, **{**dict(name=login, title=''), **fields})

    def show(self, client, address, title=None):
        """A page as a link leads there; the technical questions quote PHP's own warnings."""
        if hasattr(client, 'acctid') and address.startswith('about'):
            self.allow(client.acctid, address)
        status, headers, body = client.request(address)
        if address == 'petition.php?op=faq3':
            self.assertEqual(2, body.count('Warning: mysql_'))
            body = body.replace('Warning: mysql_', 'mysql_')
        return self.page((status, headers, body), 200, title or {**TITLES, **ABOUT}[address])

    def values(self, body):
        return {name: value for _, rows in groups(body) for name, value in rows}

    def translate(self, before, after, uri='faq'):
        self.query('INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (?,?,?,?,?,?)', ['en', uri, before, after, 'HelpTest', '1'])

    # The help's words -------------------------------------------------------------------------------------------------

    def test_every_string_of_the_old_help_is_there_in_order(self):
        self.active(1, ISLAND)
        client = self.hero('HelpWords', location='Isle of Wen')
        counts = {}
        for address in TITLES:
            with self.subTest(address):
                body = self.show(client, address)
                page = squeezed(html.unescape(re.sub(r'<[^>]*>', '', re.sub(r'(?s)<!--.*?-->|<svg.*?</svg>', '', main(body)))).replace('mysql_', 'Warning:mysql_'))
                old, changed = old_strings(address), CHANGED[address]
                self.assertEqual([], [text for text in changed if text not in old], 'named here and not in the old page')
                at, gone = 0, 0
                for literal in old:
                    now = changed.get(literal, literal)
                    if now is None:
                        # Its words are nowhere on the page, but for the primer's name in its own topic.
                        gone += 1
                        for piece in pieces(literal):
                            self.assertNotIn(piece, page)
                        continue
                    if now.lower() not in literal.lower():
                        self.assertNotIn(max(pieces(literal), key=len)[-40:], page)
                    for piece in pieces(now):
                        found = page.find(piece, at)
                        self.assertGreaterEqual(found, 0, f'not after the one before it: {now[:120]}')
                        at = found + len(piece)
                counts[address] = len(old) - gone
                # No code, no number and no color is left of them.
                self.assertNotIn('`', page)
                self.assertNotRegex(main(body), r"class=[\"']col")
                self.assertNotIn('Return to Contents', body)
                self.assertNotIn('<hr>', body)
        self.assertEqual({HELP: 13, 'petition.php?op=primer': 65, 'petition.php?op=faq1': 79, 'petition.php?op=faq2': 48, 'petition.php?op=faq3': 28, CITIES: 33}, counts)

    def test_five_sentences_say_what_is_so(self):
        """Maintenance task 89b, in Jim's words: nothing watches the server, the winner of a player's fight gets gold worked out from the loser's level and gold, the
        post office is Mail, and the Hall of Fame ranks charm."""
        for name, value in (('pvpattgain', 12), ('pvpdefgain', 7), ('pvpdeflose', 5), ('pvpattlose', 15)):
            self.setting(name, value)
        answers = {}
        for address in ('petition.php?op=faq1', 'petition.php?op=faq2', 'petition.php?op=faq3'):
            answers.update({question: lines for question, lines, _ in folds(self.show(self.visitor, address))})
        # The feed, in one question (maintenance task 97).
        self.assertEqual(["It's The Crier's Board: everything players say in the open, all in one place, the newest first.",
                          "Once you're signed in it's at the top of every page, or at the bottom on a phone. You can post there, like and answer what others say, and follow the players you want to "
                          "hear from. To call somebody in the open, write @ and their name without the title, like @Rowan. It lands in their Replies. "
                          "A number on it says how many new posts and replies answer you or name you."], answers["What's the Feed?"])
        self.assertEqual("But if you do want to converse with someone, send them an email through Ye Olde Post Office. It's Mail, at the top of every page.", answers["What if all I have to say is 'yo - sup?'?"][-1])
        self.assertEqual("We jest - there's no mirror. You'll have to ask a friend how you look today - the responses may be vague, but they'll give you a clue how you're doing. "
                         'Or look in the Hall of Fame, which ranks everybody by it.', answers['How do I check my charm?'][-1])
        self.assertEqual(["Go outside play a bit in Real Life (tm). When you get back it will work again - if not it's a serious problem. If it's down for everybody, we probably know - and we are "
                          'working on it. Every mail and ye olde mail reporting the same problem is just making it harder for us to work.'], answers['Nothing is responding for hours now - what should I do?'])
        primer = said(self.show(self.visitor, 'petition.php?op=primer'))
        self.assertIn("If you attack someone else in PvP, you'll get 12% of the experience they had, and gold by their level and what they had on hand. If you attack someone else and lose, however, "
                      "you'll lose 15% of your experience, and you'll lose any gold that you had on hand. If someone else attacks you and they lose, you'll gain gold by their level and what they had "
                      'on hand, and 7% of their experience.', primer)

    def test_a_hosts_translation_finds_the_old_strings(self):
        for before, after in (('`^1. What is the purpose of this game?`n', '`^1. Wozu das Spiel?`n'), ('`@To get chicks.`n', '`@Um `$Kueken`@ zu holen.`n'), ('`^`bThe village square`b`n', '`^`bDer Dorfplatz`b`n'),
                              ('There are %s game days each real day.', 'Es gibt %s Tage.'), ('`@New Player Primer`0', '`@Erste Schritte`0'), ('`nThank you,`nthe Management.`n', '`nDanke,`ndie Leitung.`n'), ('Help', 'Hilfe')):
            self.translate(before, after)
        body = self.show(self.visitor, 'petition.php?op=faq1')
        self.assertEqual(('Wozu das Spiel?', ['Um Kueken zu holen.', 'Seriously, though. The purpose is to slay the green dragon.'], True), folds(body)[0])
        self.assertEqual(('Hilfe', HELP), wayout(body))
        body = self.show(self.visitor, 'petition.php?op=primer')
        self.assertIn('<h2 id="rz-primer-village">Der Dorfplatz</h2>', body)
        self.assertIn('<li><a href="#rz-primer-village">Der Dorfplatz</a></li>', body)
        self.assertIn('Es gibt 4 Tage.', said(body))
        body = self.show(self.visitor, HELP)
        self.assertEqual('Erste Schritte', topics(body)[0][1])
        self.assertRegex(body, r'<p>Danke,<br ?/?>\s*die Leitung\.</p>')

    # The help ---------------------------------------------------------------------------------------------------------

    def test_the_helps_topics_and_the_way_to_the_staff(self):
        client, dead = self.hero('HelpTopics'), self.hero('HelpTopicsDead', alive=0, hitpoints=0)
        for who, way in ((client, ('Back to the Game', 'badnav.php')), (dead, ('Back to the Game', 'badnav.php')), (self.visitor, ('Home', 'home.php'))):
            self.active(1, 'cities')
            body = self.show(who, HELP)
            self.assertEqual([*TOPICS, TRAVEL], topics(body))
            self.assertEqual(way, wayout(body))
            self.assertIn("<p class='rz-askstaff'>Still stuck? <a href='petition.php'>Ask the staff.</a></p>", body)
            # The topics, the staff, then the pamphlets, to their end.
            order = [said(body).index(text) for text in (TOPICS[3][1], TRAVEL[1], STUCK, 'Welcome to Legend of the Green Dragon.', 'You wake up one day', '"So, you\'re a Newbie.', 'Thank you, the Management.')]
            self.assertEqual(sorted(order), order)
            self.assertTrue(said(body).strip().endswith('Thank you, the Management.'), said(body)[-200:])
            self.active(0, 'cities')
            self.assertEqual(TOPICS, topics(self.show(who, HELP)))
        # Asking the staff leads back here by the same name.
        self.assertIn('<a href="petition.php?op=faq">New Player Help</a>', self.page(client.request('petition.php'), 200, 'Ask for Help'))

    def test_what_a_hosts_module_prints_stands_under_the_topics_as_it_printed_it(self):
        self.setting('fixture_help', 1)
        for topic, given in ((1, [*TOPICS, TRAVEL]), (2, [*TOPICS])):
            self.setting('fixture_help', topic)
            body = self.show(self.visitor, HELP)
            # A module that gives back something that is no list of topics takes nothing of the help's own.
            self.assertEqual(given, topics(body))
            block = re.search(r"(?s)<div class='rz-help-module'>(.*?)</div>", body)[1]
            self.assertIn("<span class='colLtYellow'>The host's </span><span class='colLtRed'>first</span><span class='colLtYellow'> line.</span><br>", re.sub(r'<br ?/>', '<br>', block))
            self.assertIn("&#149;<a href='petition.php?op=primer'><span class='colLtGreen'>The Host's Own Questions</span></a>", block)
            self.assertIn("<span class='colDkGreen'>The host's last line.", block)
            self.assertLess(body.index('<ul class="rz-topics">'), body.index("<div class='rz-help-module'>"))
            self.assertLess(body.index("<div class='rz-help-module'>"), body.index("<p class='rz-askstaff'>"))
        self.setting('fixture_help', 0)
        self.assertNotIn('rz-help-module', self.show(self.visitor, HELP))

    def test_the_primers_parts_and_its_foot(self):
        client = self.hero('HelpPrimer')
        parts = [('village', 'The Village Square'), ('day', 'Your First Day'), ('death', 'Death'), ('newdays', 'New Days'), ('pvp', 'PvP (Player Versus Player)'), ('ready', 'Ready to Take On the World!')]
        for pvp, shown in ((1, parts), (0, [part for part in parts if part[0] != 'pvp'])):
            self.setting('pvp', pvp)
            body = self.show(client, 'petition.php?op=primer')
            self.assertEqual([(f'#rz-primer-{key}', title) for key, title in shown], re.findall(r'<li><a href="(#[^"]+)">([^<]*)</a></li>', body))
            self.assertEqual([(f'rz-primer-{key}', title) for key, title in shown], re.findall(r'<h2 id="([^"]+)">([^<]*)</h2>', body))
            self.assertEqual(('Help', HELP), wayout(body))
            foot = re.search(r'(?s)<div class="rz-foot">(.*?)</div>', body)[1]
            self.assertEqual([(HELP, 'Help'), ('badnav.php', 'Back to the Game')], re.findall(r'<a href="([^"]+)">([^<]*)</a>', foot))
        self.assertIn("are your hit points. They're the green bar by your name.", said(body))
        self.assertIn('You can only challenge your master once a day.', said(body))
        self.setting('multimaster', 1)
        body = self.show(self.visitor, 'petition.php?op=primer')
        self.assertNotIn('once a day', said(body))
        self.assertEqual([(HELP, 'Help'), ('home.php', 'Home')], re.findall(r'<a href="([^"]+)">([^<]*)</a>', re.search(r'(?s)<div class="rz-foot">(.*?)</div>', body)[1]))

    def test_the_counts_of_the_help_read_right(self):
        """One game day in a real day, a new player safe for one, and the numbers with no row, which reading does not store."""
        for days, lines in ((1, ('There is 1 game day each real day. It begins when the clock in the village square reaches midnight.', 'As stated just above, there is 1 game day each real day. It begins when the clock')),
                            (2, ('There are 2 game days each real day. These occur when the clock in the village square reaches midnight.', 'As stated just above, there are 2 game days each real day. These occur when the clock'))):
            self.setting('daysperday', days)
            body = said(self.show(self.visitor, 'petition.php?op=primer'))
            for line in lines:
                self.assertIn(line, body)
            self.assertIn('This server has 1 day per calendar day.' if days == 1 else 'This server has 2 days per calendar day.', said(self.show(self.visitor, 'petition.php?op=faq1')))
        for safe, line in ((1, 'for your first game day or until you accumulate 1500 experience'), (3, 'for your first 3 game days or until you accumulate 1500 experience')):
            self.setting('pvpimmunity', safe)
            self.assertIn(line, said(self.show(self.visitor, 'petition.php?op=primer')))
        # With no row the help says what the game does (4 days; until this task 2, which it stored).
        names = ('daysperday', 'pvpimmunity', 'pvpminexp', 'pvpdeflose', 'pvpattgain', 'pvpattlose', 'pvpdefgain', 'multimaster', 'deathoverlord', 'pvp')
        for name in names:
            self.setting(name, None)
        self.assertIn('This server has 4 days per calendar day.', said(self.show(self.visitor, 'petition.php?op=faq1')))
        body = said(self.show(self.visitor, 'petition.php?op=primer'))
        for line in ("you'll find Ramius the Overlord of Death.", 'for your first 5 game days or until you accumulate 1500 experience', 'There are 4 game days each real day.', 'and 5% of your experience.',
                     "you'll get 10% of the experience they had", "you'll lose 15% of your experience", 'and 10% of their experience.'):
            self.assertIn(line, body)
        stored = {row['setting'] for row in self.query('SELECT setting FROM settings')}
        self.assertEqual(set(), stored & set(names) - {'daysperday'})
        # The clock in the footer reads daysperday as the game does, and never as 2.
        self.assertNotIn('2', [row['value'] for row in self.query("SELECT value FROM settings WHERE setting='daysperday'")])

    def test_the_questions_open_on_the_page_with_no_script(self):
        client = self.hero('HelpFolds')
        for address, count in (('petition.php?op=faq1', 19), ('petition.php?op=faq2', 11), ('petition.php?op=faq3', 6), (CITIES, 5)):
            for who in (client, self.visitor):
                body = self.show(who, address)
                asked = folds(body)
                self.assertEqual([index == 0 and address.endswith('faq1') for index in range(count)], [opened for _, _, opened in asked])
                for line, answer, _ in asked:
                    self.assertNotRegex(line, r'\A[0-9]')
                    self.assertTrue(answer and all(answer), line)
                self.assertEqual(('Help', HELP), wayout(body))
        first = folds(self.show(self.visitor, 'petition.php?op=faq1'))
        self.assertEqual(('What is the purpose of this game?', ['To get chicks.', 'Seriously, though. The purpose is to slay the green dragon.'], True), first[0])
        self.assertEqual("What's with the <CLAN> thingies before peoples' names?", first[16][0])
        body = self.show(self.visitor, 'petition.php?op=faq2')
        warning = "(Warning, the FAQs below might contain some spoilers, so if you really want to discover things on your own, you'd be better off not reading too far. This is not a manual. It's a self-help pamphlet.)"
        self.assertEqual([warning], [words(p) for p in re.findall(r'(?s)<p>(.*?)</p>', body[body.index("<div class='rz-tale'>"):body.index('<div class="rz-folds">')])])
        self.assertIn('You look like a piñata!', [line for _, answer, _ in folds(body) for line in answer])
        technical = folds(self.show(self.visitor, 'petition.php?op=faq3'))
        self.assertRegex(technical[3][0], r'\AWhat do mysql_pconnect\(\): .* mean\?\Z')
        self.assertEqual(('Why did the site give me so many popups?', 2), (technical[5][0], len(technical[5][1])))
        # The island's question, its two strings one line, for a player who stands there.
        self.active(1, ISLAND)
        self.assertEqual(5, len(folds(self.show(self.visitor, CITIES))))
        self.put(client.acctid, location='Isle of Wen')
        self.assertEqual("I'm on Isle of Wen. Why can't I see the Travel link or any of the other stuff this section talks about?", folds(self.show(client, CITIES))[5][0])

    def test_colors_in_a_name_and_the_lodge(self):
        def answer():
            return next(answer for line, answer, _ in folds(self.show(self.visitor, 'petition.php?op=faq1')) if line == 'How do you get colors in your name?')
        price = lambda value: self.query("REPLACE INTO module_settings (modulename,setting,value) VALUES ('lodgebook','colorprice',?)", [value])
        price('100')
        whole = answer()
        self.assertEqual((3, 'Eat funny mushrooms.', LODGE), (len(whole), whole[0], whole[2]))
        self.assertTrue(whole[1].startswith("No, put that mushroom away, colors are given out by a site's admin") and whole[1].endswith('Check with your admins to find out how they grant colors.'))
        price('0')
        self.assertEqual(whole[:2], answer())
        price('100')
        self.active(0, 'lodgebook')
        self.assertEqual(whole[:2], answer())

    def test_reading_changes_nothing_and_a_due_day_begins_on_about_alone(self):
        client = self.hero('HelpLeaves')
        def left():
            row = self.row(client)
            return self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid]), {name: row[name] for name in ('allowednavs', 'restorepage', 'gentime', 'gentimecount', 'gensize', 'lastnewday', 'turns')}
        self.allow(client.acctid, 'village.php')
        self.page(client.request('village.php'))
        before = left()
        for address in TITLES:
            self.show(client, address)
            self.assertEqual(before, left(), address)
        self.assertIn('rz-map', self.page(client.request('badnav.php')))
        self.put(client.acctid, lastnewday='2026-01-01')
        for address in TITLES:
            self.show(client, address)
            self.assertEqual('2026-01-01', self.row(client)['lastnewday'])
        for address in ABOUT:
            self.allow(client.acctid, address)
            status, headers, _ = client.request(address)
            self.assertEqual((302, 'newday.php'), (status, headers['Location']), address)
            self.assertEqual(address, self.row(client)['restorepage'])

    # About --------------------------------------------------------------------------------------------------------------

    def test_abouts_choices_and_ways(self):
        choices = [('about.php', 'The Game'), ('about.php?op=setup', 'Its Settings'), ('about.php?op=listmodules', 'Its Modules'), ('about.php?op=license', 'License')]
        for who, way in ((self.hero('AboutAlive'), ('Daily News', 'news.php')), (self.hero('AboutDead', alive=0, hitpoints=0), ('Daily News', 'news.php')), (self.visitor, ('Home', 'home.php'))):
            body = self.show(who, 'about.php')
            row = re.search(r'(?s)<nav class="rz-boardtabs rz-aboutnav" aria-label="About">(.*?)</nav>', body)[1]
            self.assertEqual(choices, [(attribute(tag, 'href'), name) for tag, name in re.findall(r'(<a [^>]*>)<span>([^<]*)</span></a>', row)])
            self.assertEqual(['about.php'], re.findall(r'href="([^"]*)" aria-current="page"', row))
            self.assertEqual(way, wayout(body))
            for link, _ in choices[1:]:
                # Pressed as the page offers them, and back.
                page = self.page(who.request(link), 200, ABOUT[link])
                self.assertEqual(('About', 'about.php'), wayout(page))
                self.assertNotIn('rz-boardtabs', page)
                self.assertNotIn('rz-nav-panel', page)
                back = attribute(re.search(r'<a class="rz-wayout"[^>]*>', page)[0], 'href')
                body = self.page(who.request(back), 200, ABOUT['about.php'])
            for part in ('rz-nav-panel', 'class="rz-scene"', '<table'):
                self.assertNotIn(part, body)
            out = attribute(re.search(r'<a class="rz-wayout"[^>]*>', body)[0], 'href')
            self.page(who.request(out), 200)
        # Whatever else is asked for is About.
        for address in ('about.php?op=x', 'about.php?op=', 'about.php?op[]=setup'):
            self.assertIn('rz-aboutnav', self.page(self.visitor.request(address), 200, ABOUT['about.php']))

    def test_the_servers_own_words_keep_their_colors_and_the_authors_do_not(self):
        body = self.show(self.visitor, 'about.php')
        authors = body[body.index("<div class='rz-about-authors'>"):body.index("<div class='rz-about-host'")]
        # The colors are in the markup, as the code of the text has them, and the style takes them out.
        self.assertIn("<span class='colDkGreen'>", authors)
        self.assertEqual(authors.count('<span'), authors.count('</span>'))
        css = (ROOT / 'assets/ui/resurrection.css').read_text()
        self.assertIn('.rz-about-authors [class^="col"] { color: inherit; }', css)
        # With none, the part and its line are hidden by the page itself, with no stylesheet too; and reading stores no row.
        self.assertIn("<div class='rz-about-host' hidden>", body)
        self.setting('impressum', None)
        self.assertIn("<div class='rz-about-host' hidden>", self.show(self.visitor, 'about.php'))
        self.assertEqual([], self.query("SELECT value FROM settings WHERE setting='impressum'"))
        self.setting('impressum', "Run by `^the host`0.\nWrite <them>.")
        body = self.show(self.visitor, 'about.php')
        host = re.search(r"(?s)<div class='rz-about-host'>(.*?)</div>", body)[1]
        self.assertRegex(re.sub(r'<br ?/?>', '<br>', host).strip(), r"\A<hr>\s*Run by <span class='colLtYellow'>the host</span>\.<br>\s*Write &lt;them&gt;\.\Z")
        license = self.show(self.visitor, 'about.php?op=license')
        inside = license[license.index("<div class='rz-about-authors'>"):license.index('</main>')]
        self.assertEqual((inside.count('<span'), inside.count('<div') + 1), (inside.count('</span>'), inside.count('</div>')))

    def test_a_link_a_module_adds_keeps_its_menu(self):
        self.setting('fixture_help', 1)
        for who, way in ((self.hero('AboutMenu'), 'news.php'), (self.visitor, 'home.php')):
            body = self.show(who, 'about.php')
            menu = body[body.index('rz-nav-panel'):]
            self.assertIn("The Host's Page", html.unescape(words(menu)))
            self.assertRegex(body, r'href="list\.php(?:\?c=[0-9-]+)?"')
            self.assertRegex(body, r'href="' + re.escape(way) + r'(?:\?c=[0-9-]+)?"')
            self.assertIn("<span class='colDkCyan'>The host's word on About.</span>", body)
            self.assertEqual(4, len(re.findall(r'<a class="button" href="about\.php', body)))

    # Its Modules --------------------------------------------------------------------------------------------------------

    def module(self, name, title, author, download, category='Zz Kinds', version='1.1', on=1):
        self.query('INSERT INTO modules (modulename,active,version,formalname,moduleauthor,category,download) VALUES (?,?,?,?,?,?,?)', ['helprow' + name, on, version, title, author, category, download])

    def test_each_kind_of_module(self):
        client = self.hero('AboutModules')
        long = 'W' * 80
        credit = "Ann<br>Changed by <a href='https://example.invalid/bob'>Bob</a>"
        self.module('a', 'An `^Address`0 & <b>', credit, 'https://example.invalid/a.zip?x=1&y="2"')
        self.module('b', 'By FTP', 'Ann', 'FTP://example.invalid/b.zip', version='2.0 `$beta')
        self.module('c', 'Core', '`$Red Yates', 'core_module')
        self.module('d', 'Declined', 'Ann', 'Not publicly released')
        self.module('e', 'Empty', '', '')
        self.module('f', 'False Friend', 'Ann', 'javascript:alert(1)')
        self.module('g', 'https', 'Ann', 'https')
        self.module('h', long, long, '')
        self.module('i', 'Idle', 'Ann', '', on=0)
        for who in (client, self.visitor):
            body = self.show(who, 'about.php?op=listmodules')
            shown = modules(body)
            link = lambda href, name: f"<a class='rz-tap' href='{href}' target='_blank' rel='noopener noreferrer' aria-label='Download: {name}'>Download</a>"
            ask = "<span class='rz-mod-ask'>Contact Admin for Release</span>"
            self.assertEqual(('Zz Kinds', [
                ('An Address & <b>', '1.1', link('https://example.invalid/a.zip?x=1&amp;y=&quot;2&quot;', 'An Address &amp; &lt;b&gt;'), credit), ('By FTP', '2.0 beta', link('FTP://example.invalid/b.zip', 'By FTP'), 'Ann'),
                ('Core', '1.1', '', 'Red Yates'), ('Declined', '1.1', ask, 'Ann'), ('Empty', '1.1', '', ''), ('False Friend', '1.1', ask, 'Ann'), ('https', '1.1', ask, 'Ann'), (long, '1.1', '', long)]), shown[-1])
            # Every active module once, under its category as stored, in order.
            stored = self.query('SELECT formalname,category,version FROM modules WHERE active=1 ORDER BY category,formalname')
            names = [row['formalname'] for row in stored if row['formalname'] and not row['formalname'].startswith('An ')]
            self.assertEqual(names, [name for _, rows in shown for name, *_ in rows if name and not name.startswith('An ')])
            self.assertEqual(sorted({row['category'] or '' for row in stored}, key=str.lower), sorted((title for title, _ in shown), key=str.lower))
            self.assertEqual("Darrel Morrone<br>Updates by Andrew Senger, JT Traub, and Eric Stevens", next(row[3] for _, rows in shown for row in rows if row[0] == 'Dag Durnick Bounties'))
            self.assertEqual([(f'{doc_urls.REPOSITORY}/tree/{doc_urls.doc_ref()}/modules', 'See Their Source')], re.findall(r"<p class='rz-modsource'><a class='rz-tap' href='([^']*)'[^>]*>([^<]*)</a></p>", body))
            for gone in ('Core Distribution', 'Not publically released', '<table', 'Download Location'):
                self.assertNotIn(gone, body)

    def test_no_module(self):
        self.query('UPDATE modules SET active=0')
        body = self.show(self.visitor, 'about.php?op=listmodules')
        self.assertIn('<p>No modules installed</p>', body)
        self.assertEqual([], modules(body))
        self.assertIn('See Their Source', body)

    # Its Settings -------------------------------------------------------------------------------------------------------

    def test_every_setting_at_its_default_with_nothing_stored(self):
        """The value the game uses, in its group and its order; and no row is written by the page."""
        self.active(0, 'dag')
        names = [*SETTINGS, 'onlyunreadmails']
        def forget():
            for name in names:
                self.setting(name, None)
        def stored():
            return {row['setting'] for row in self.query('SELECT setting FROM settings')} & set(names)
        # What the game's frame stores of its own accord on any page.
        forget()
        self.show(self.visitor, 'about.php?op=license')
        frame = stored()
        self.assertLessEqual(frame, {'daysperday', 'LOGINTIMEOUT'})
        for who in (self.visitor, self.hero('AboutDefaults')):
            forget()
            shown = groups(self.show(who, 'about.php?op=setup'))
            # What is said in the open is kept for good, and no setting says otherwise (maintenance task 96).
            self.assertEqual([(title, [*([('Talk in the open', 'For good')] if 'expirecontent' in rows else []), *((SETTINGS[name][0], SETTINGS[name][1][0][1]) for name in rows)]) for title, rows in GROUPS.items()], shown[:-1])
            self.assertEqual(('The Clock', CLOCK), (shown[-1][0], [name for name, _ in shown[-1][1]]))
            self.assertEqual(frame, stored())

    def test_every_setting_at_each_value(self):
        for name, (words_, values) in SETTINGS.items():
            for value, shown in values:
                with self.subTest(name, value=value):
                    self.setting(name, value)
                    self.assertEqual(shown, self.values(self.show(self.visitor, 'about.php?op=setup'))[words_])
            self.setting(name, values[0][0])
        self.setting('onlyunreadmails', 0)
        for value, shown in (('50', '50'), ('1', '1')):
            self.setting('inboxlimit', value)
            self.assertEqual(shown, self.values(self.show(self.visitor, 'about.php?op=setup'))['Letters that fill a mailbox'])

    def test_what_player_fights_and_sending_gold_off_leave(self):
        self.setting('pvp', 0)
        self.setting('allowgoldtransfer', 0)
        shown = dict(groups(self.show(self.visitor, 'about.php?op=setup')))
        self.assertEqual([('Players can attack each other', 'No')], shown['Fighting Other Players'])
        self.assertEqual([SETTINGS[name][0] for name in GROUPS['The Bank'][:5]], [name for name, _ in shown['The Bank']])
        self.assertEqual('No', dict(shown['The Bank'])['Players can send gold'])

    def test_what_the_modules_add_and_the_clock(self):
        self.setting('maxlistsize', '1000')
        body = self.show(self.visitor, 'about.php?op=setup')
        shown = groups(body)
        self.assertEqual([*GROUPS, DAG[0], 'The Clock'], [title for title, _ in shown])
        self.assertEqual(DAG[1], shown[-2][1])
        self.query("REPLACE INTO module_settings (modulename,setting,value) VALUES ('dag','bountymax','1500')")
        self.setting('fixture_help', 1)
        body = self.show(self.visitor, 'about.php?op=setup')
        shown = groups(body)
        self.assertEqual([*GROUPS, DAG[0], "The Host's Settings", 'Its Second', 'The Clock'], [title for title, _ in shown])
        self.assertEqual('1500', shown[-4][1][1][1])
        self.assertEqual([('A plain value', '12'), ('A value with HTML', '<b onclick="x">so</b> yellow & more'), ('One that is not there', ''), ('Counted 3 times', ''), ('A yes', 'Yes')], shown[-3][1][:5])
        self.assertEqual('A list', shown[-3][1][5][0])
        self.assertIn("'b' = '<i>'", shown[-3][1][5][1])
        self.assertEqual([('Read this: it matters.', None), ('A setting of the game', '1000')], shown[-3][1][6:])
        self.assertEqual([('None', '0'), ('One', '1')], shown[-2][1])
        for gone in ('the secret', 'A secret', 'An empty title', '<b onclick', '<table', 'rz-tab-button', 'showform.js'):
            self.assertNotIn(gone, main(body))
        # A day of six hours, of 4.8 and of a whole day; the next one begins a day after the last.
        for days, lasts in ((4, '6 hours'), (5, '4 hours, 48 minutes'), (1, '24 hours')):
            self.setting('daysperday', days)
            clock = dict(groups(self.show(self.visitor, 'about.php?op=setup'))[-1][1])
            self.assertEqual(lasts, clock['How long a game day lasts'])
            self.assertRegex(clock['The time in the game'], r'\A[0-9]{1,2}:[0-9]{2} [ap]m\Z')
            self.assertRegex(clock["The server's time"], r'\A[A-Z][a-z]+ [0-9]{1,2}, [0-9]{1,2}:[0-9]{2} [ap]m\Z')
            self.assertRegex(clock['The last new day'], r'\A[0-9]{1,2}:[0-9]{2} [ap]m\Z')
            when, left = re.fullmatch(r'([0-9]{1,2}:[0-9]{2} [ap]m), in (.*)', clock['The next new day']).groups()
            self.assertRegex(left, r'\A(?:less than a minute|(?:1 hour|[0-9]+ hours)(?:, (?:1 minute|[0-9]+ minutes))?|1 minute|[0-9]+ minutes)\Z')
            minutes = lambda clock_: (int(clock_.split(':')[0]) % 12 + 12 * clock_.endswith('pm')) * 60 + int(clock_.split(':')[1][:2])
            apart = (minutes(when) - minutes(clock['The last new day'])) % 1440
            self.assertIn(apart, {(1440 // days + shift) % 1440 for shift in (-1, 0, 1)})

    # Older copies ---------------------------------------------------------------------------------------------------------

    def test_an_older_template_and_the_safe_frame_have_whole_pages(self):
        self.setting('impressum', "Run by the host.")
        needs = {HELP: ('rz-topics', 'Ask the staff.', 'the Management.'), 'petition.php?op=primer': ('rz-primer-ready', 'Back to the Game'), 'petition.php?op=faq1': ('To get chicks.', LODGE.split()[-1]),
                 'petition.php?op=faq2': ('self-help pamphlet', 'Facial Masque'), 'petition.php?op=faq3': ('puts a mark on MoTD',), CITIES: ("on the village's map",), 'about.php': ('Its Settings', 'We hope you enjoy the game!', 'Run by the host.'),
                 'about.php?op=setup': ('Attacks a day', 'The next new day'), 'about.php?op=listmodules': ('See Their Source', 'Darrel Morrone'), 'about.php?op=license': ('The Licenses Today', '0.9.8-prerelease code.]')}

        def look(client, marks):
            for address, texts in needs.items():
                body = self.show(client, address)
                for need in (*texts, *marks):
                    self.assertIn(need, body, address)
                # Its way out, beside the title or in its menu.
                way = 'about.php' if address in list(ABOUT)[1:] else 'news.php' if address == 'about.php' else 'badnav.php' if address == HELP else HELP
                self.assertRegex(body, r'href="' + re.escape(way) + r'(?:[?&](?:amp;)?c=[0-9-]+)?"', address)
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster|strip|wayout|form', 48):
            look(self.hero('HelpOlder'), ())
        template = ROOT / 'templates/resurrection.htm'
        kept = template.read_text()
        try:
            template.write_text('<!--!header-->not a template')
            look(self.hero('HelpSafe'), ('rz-safe-frame', 'Game Design and Code: Copyright &copy; 2002-2005'))
        finally:
            template.write_text(kept)
        self.assertEqual([], [line for line in self.error_log.read_text().splitlines() if 'the safe frame is used' not in line])
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
