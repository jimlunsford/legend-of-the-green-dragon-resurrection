"""Players and their lists (maintenance task 57; docs/UI-DESIGN-SPEC.md, "A player in a list", "The warriors", "The Hall of Fame",
"The player fight's list" and "A player's page"): bio.php, list.php, hof.php, pvp.php and the bartender's list, read as a player reads them.

- The row: the portrait each player shows, a name with colors, with HTML and as long as one gets, oneself, the dead, the unconscious.
- The warriors' views with their true counts, their pages and a search; a visitor's list; what each page allows against b1fae45's.
- The Hall of Fame's seven rankings from both ends and over two pages, and the player's place, against the list's own order.
- The attack from the list, in the fields and in the inn: once, however often and however fast it is pressed; the six reasons it
  cannot be made, true before the page was drawn or only after; the forms that are refused; the queries of a list of 1 and of 50.
- A player's page, its hooks (their order, their count and what they are given, against b1fae45's), and that the kept page and the
  allowed links, which since maintenance task 98 are those of the page that was left, tell nobody whom a player follows or blocks. What
  else that page does is test_players_page_http.py's.
- The frame: the portrait, the comma, a new character, Playing Now; a host's own older template and the safe frame.

What b1fae45 allowed and ran was read once from its own pages into tests/fixtures/player-pages-b1fae45.json, by the cases below.
The fixtures are test_fight_page_http.py's: its players, its dice and its pinned clock; and test_player_fight_http.py's opponent.
"""
import base64
import html
import json
import re
import threading
import time
import unittest
import urllib.parse

import test_fight_page_http as fights
import test_player_fight_http as duel
import test_village_page_http as village
from test_account_mail_http import Client, text

ROOT, PASSWORD, FIGHT = fights.ROOT, fights.PASSWORD, fights.FIGHT['player']
said, plain = fights.said, fights.plain


def ahead():
    """A day from now, as the game stores a time: somebody who is still here, or still engaged, whatever the year."""
    return time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time() + 86400))


BEFORE = ROOT / 'tests' / 'fixtures' / 'player-pages-b1fae45.json'
FIXTURE = 'resurrectionplayersfixture'
BOARD = 'runmodule.php?module=criersboard'
INN = "The Boar's Head Inn"
UPSTAIRS = 'inn.php?op=bartender&act=listupstairs'
BRIBE = 'inn.php?op=bartender&act=bribe&type=gem&amt=3'
# The account editor's flag (SU_EDIT_USERS), which keeps its holder off the Hall of Fame too.
STAFF = 64
RANKINGS = {'kills': 'Dragon Kills', 'money': 'Gold', 'gems': 'Gems', 'charm': 'Charm', 'tough': 'Toughness', 'resurrects': 'Resurrections', 'days': 'Dragon Kill Speed'}
FIELDS = {'kills': 'dragonkills', 'gems': 'gems', 'charm': 'charm', 'tough': 'maxhitpoints', 'resurrects': 'resurrections', 'days': 'bestdragonage'}
TITLES = {
    'kills': ('Heroes with the most dragon kills in the land', 'Heroes with the least dragon kills in the land'),
    'money': ('The richest warriors in the land', 'The poorest warriors in the land'),
    'gems': ('The warriors with the most gems in the land', 'The warriors with the least gems in the land'),
    'charm': ('The most beautiful warriors in the land.', 'The ugliest warriors in the land.'),
    'tough': ('The toughest warriors in the land', 'The wimpiest warriors in the land'),
    'resurrects': ('The most suicidal warriors in the land', 'The least suicidal warriors in the land'),
    'days': ('Heroes with the fastest dragon kills in the land', 'Heroes with the slowest dragon kills in the land')}
FIELDS_LINE = 'You head out to the fields, where you know some unwitting warriors are sleeping.'
TIRED = 'Judging by how tired you are, you think you had best not engage in battle against other players right now.'
REASONS = {'out of range': 'Error: That user is out of your level range!', 'engaged': "Oops: That user is currently engaged by someone else, you'll have to wait your turn!",
           'online': 'Error: That user is now online, and cannot be attacked until they log off again.', 'dead': 'Error: That user is not alive.',
           'gone': "Error: That user was not found! It's likely that their account expired just now.", 'tired': TIRED}
# The hooks of a player's page, in the order b1fae45 ran them.
HOOKS = ['biotop', 'clanranks', 'specialtynames', 'bio-mount', 'biostat', 'bioinfo', 'bioend']
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Players Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_players_does', '')), true);}
function NAME_dohook($hook,$args){
	if (NAME_does('trace')) $GLOBALS['NAME_ran'][] = [$hook, $args];
	if ($hook==='everyfooter') register_shutdown_function(static function () {
		echo '<!--queries '.$GLOBALS['dbinfo']['queriesthishit'].'-->';
		if (NAME_does('trace')) echo '<!--ran '.base64_encode(json_encode($GLOBALS['NAME_ran'], JSON_THROW_ON_ERROR|JSON_PARTIAL_OUTPUT_ON_ERROR)).'-->';
	});
	if (NAME_does('speaks') && in_array($hook, ['biotop','biostat','bioinfo','bioend','bioactions'], true)) output("`n`#The fixture`0 speaks at `^$hook`0.`n");
	if ($hook==='biostat' && NAME_does('counts')) { if (function_exists('resurrection_bio_number')) resurrection_bio_number('Fixtures', '3 <of> 4'); }
	if ($hook==='clanranks' && NAME_does('ranks')) $args['ranks'][CLAN_OFFICER] = '`$Warden`0';
	if ($hook==='pvpstart' && NAME_does('starts')) $args['atkmsg'] = '`2The fixture leads the way. `^%s`2 left.`n';
	if ($hook==='pvpstart') $GLOBALS['NAME_start'] = $args;
	if ($hook==='pvpmodifytargets' && NAME_does('strikes')) foreach ($args as $n=>$row) if (str_contains($row['name'], 'Struck')) $args[$n]['invalid'] = 1;
	if ($hook==='pvpmodifytargets' && NAME_does('adds')) $args[] = ['acctid'=>(int)getsetting('fixture_players_adds','0'),'name'=>'Someone Added','level'=>9,'location'=>$GLOBALS['session']['user']['location'],'pvpflag'=>'2000-01-01 00:00:00'];
	if ($hook==='pvpwarning' && NAME_does('warns')) output('`%And the fixture warns you.`0');
	if ($hook==='charstats' && NAME_does('gilds')) setcharstat('Personal Info', 'Gold', 'a purse of 12345');
	return $args;
}
"""


def rows(body):
    """The players on the page, in their order: what each row shows, and what it leads to."""
    found = []
    for classes, part in re.findall(r'<li class="(rz-who[^"]*)">(.*?)</li>', body, re.S):
        first = lambda pattern: next(iter(re.findall(pattern, part, re.S)), None)  # noqa: E731
        name = first(r'<span class="rz-who-name"><b>(.*?)</b>(?=</span>| <span class="rz-comment-clan)')
        found.append({'classes': classes.split(), 'rank': first(r'<span class="rz-rank">(\d+)</span>'), 'portrait': first(r'<img src="assets/portraits/([^"?]+)\.svg\?v=[0-9a-f]{12}" alt="" width="200" height="240" loading="lazy">'),
                      'none': 'class="rz-who-none"' in part, 'markup': name, 'name': plain(name), 'clan': first(r'<span class="(rz-comment-clan[^"]*)">'), 'tag': plain(first(r'<span class="rz-comment-tag">(.*?)</span></span>') or ''),
                      'line': plain(first(r'<small>(.*?)</small>') or ''), 'link': html.unescape(first(r'<a class="rz-who-text" href="([^"]+)">') or ''), 'mail': html.unescape(first(r'<a class="rz-who-mail" href="([^"]+)"') or ''),
                      'label': html.unescape(first(r'<a class="rz-who-mail"[^>]* aria-label="([^"]+)"') or ''), 'you': '<span class="rz-you">You</span>' in part, 'word': plain(first(r'<span class="rz-who-word">(.*?)</span>') or ''),
                      'attack': html.unescape(first(r'<form method="POST" action="([^"]+)">') or '')})
    return found


def bare(link):
    return re.sub(r'[?&]c=\d+-\d+\Z', '', link)


def views(body):
    """The warriors' views: [(address, words, whether it is the one that shows)]."""
    nav = re.search(r"<nav class='rz-views'[^>]*>(.*?)</nav>", body, re.S).group(1)
    return [(html.unescape(link), plain(words), bool(current)) for link, current, words in re.findall(r"<a href='([^']+)'( aria-current='page')?>(.*?)</a>", nav)]


def quiet(body):
    """The quiet links under a list: [(address or None, words)]."""
    group = re.search(r'<ul class="rz-also rz-people-links">(.*?)</ul>', body, re.S)
    return [] if group is None else [(html.unescape(link) or None, plain(words)) for link, words in re.findall(r'<li(?: class="rz-also-words")?>(?:<a href="([^"]+)">)?(.*?)(?:</a>)?</li>', group.group(1))]


def facts(body):
    return [(html.unescape(label), html.unescape(value)) for label, value in re.findall(r'<div><dt>([^<]*)</dt><dd>([^<]*)</dd></div>', body)]


def person(body):
    """The top of a player's page: (the portrait, its lines' texts, its status, their own words, what bioinfo printed)."""
    part = re.search(r"<div class='rz-profile'>(.*?)<ul class='rz-counts'>", body, re.S).group(1)
    status = re.search(r"<p class='rz-person-status( rz-person-online)?'>([^<]*)</p>", part)
    words, more = re.search(r"<div class='rz-profile-words'>(.*?)</div>", part, re.S), re.search(r"<div class='rz-profile-more'>(.*?)</div>", part, re.S)
    return (re.search(r"<img class='rz-profile-face' src='assets/portraits/([^'?]+)\.svg", part).group(1), [plain(line) for line in re.findall(r"<p class='rz-profile-line'>(.*?)</p>", part)],
            (status.group(2), bool(status.group(1))), words and plain(words.group(1)), more and plain(more.group(1)))


def acts(body):
    """The buttons of a player's page, in their order, and what its dots offer."""
    group = re.search(r"<div class='rz-profile-acts'>(.*?)</div></div>", body, re.S)
    shown, _, more = group.group(1).partition("<details class='rz-post-more'>")
    return [plain(words) for words in re.findall(r"<(?:a|button)\b[^>]*class='button[^>]*>(.*?)</(?:a|button)>", shown)], re.findall(r'<button [^>]*>([^<]*)</button>', more)


def ordinal(place):
    return f"{place:,}" + ('th' if place % 100 in (11, 12, 13) else {1: 'st', 2: 'nd', 3: 'rd'}.get(place % 10, 'th'))


class PlayerPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'show', 'form', 'press', 'older_template', 'seed', 'until', 'assertSmall'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    for _name in ('victim', 'of', 'stored', 'fields', 'written', 'unchanged'):
        locals()[_name] = duel.PlayerFightHttpTests.__dict__[_name]
    del _name
    template = village.VillagePageHttpTests.__dict__['template']

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.second = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.second.open('x') as file:
            file.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in [*HOOKS, 'bioactions', 'pvpstart', 'pvpmodifytargets', 'pvpcount', 'pvpwarning', 'charstats', 'playerportrait', 'everyfooter']:
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        # Whoever is in the database already is on no list of this file's.
        cls.locked = [row['acctid'] for row in cls.query('SELECT acctid FROM accounts WHERE locked=0')]
        cls.query('UPDATE accounts SET locked=1')
        cls.clans = cls.query('SELECT clanid FROM clans')

    @classmethod
    def tearDownClass(cls):
        try:
            cls.second.unlink()
            for table in ('module_hooks', 'modules'):
                cls.query(f'DELETE FROM {table} WHERE modulename=?', [FIXTURE])
            cls.query('UPDATE accounts SET locked=0 WHERE acctid IN (' + (','.join(cls.locked) or '0') + ')')
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query("UPDATE modules SET active=1 WHERE modulename IN ('criersboard',?)", [FIXTURE])
        for name, value in (('maxlistsize', 100), ('LOGINTIMEOUT', 900), ('allowclans', 1), ('villagename', 'Degolburg'), ('pvptimeout', 600), ('pvpminexp', 1500)):
            self.setting(name, value)
        self.does()

    def tearDown(self):
        ids = ','.join(str(i) for i in self.made) or '0'
        for table, columns in (('criersboard', ('author',)), ('criersboard_follows', ('follower', 'followed')), ('criersboard_blocks', ('blocker', 'blocked'))):
            for column in columns:
                self.query(f'DELETE FROM {table} WHERE {column} IN ({ids})')
        self.query('DELETE FROM clans WHERE clanid NOT IN (' + (','.join(row['clanid'] for row in self.clans) or '0') + ')')
        self.query("DELETE FROM translations WHERE author='fixture'")
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def does(self, *what):
        self.setting('fixture_players_does', ' '.join(what))

    def clan(self, name='Order of the Ember', short='EMBER'):
        self.query("INSERT INTO clans (clanname,clanshort,clanmotd,clandesc,customsay) VALUES (?,?,'','','')", [name, short])
        return int(self.query('SELECT clanid FROM clans WHERE clanname=?', [name])[0]['clanid'])

    def someone(self, login, online=False, **fields):
        """A player who is only looked at: named, and online or last on ten days ago."""
        who = self.account(login)
        self.put(who, **{**dict(race='Elf', level=5, hitpoints=50, maxhitpoints=50, alive=1, location='Degolburg', loggedin=int(online), dragonkills=0, age=20), **fields})
        self.query('UPDATE accounts SET laston=' + ('NOW()' if online else 'DATE_SUB(NOW(), INTERVAL 10 DAY)') + ' WHERE acctid=?', [who])
        return who

    def many(self, count, **fields):
        """Players made at once, without a password: `fields` are SQL for each, `n` its number."""
        values = {'login': "CONCAT('Many',n)", 'name': "CONCAT('Many ',LPAD(n,3,'0'))", 'race': "'Dwarf'", 'level': '1+n%15', 'laston': "'2026-01-01 00:00:00'", 'location': "'Degolburg'", 'alive': '1',
                  'experience': 'n', 'age': '20', 'password': "''", 'emailaddress': "''", 'allowednavs': "''", 'badguy': "''", 'companions': "''", 'specialmisc': "''", 'bufflist': "''", 'dragonpoints': "''", 'prefs': "''", 'donationconfig': "''", **fields}
        self.query('INSERT INTO accounts (' + ','.join(f'`{name}`' for name in values) + ') WITH RECURSIVE every AS (SELECT 1 AS n UNION ALL SELECT n+1 FROM every WHERE n<' + str(count) + ') SELECT ' + ','.join(values.values()) + ' FROM every')
        made = [int(row['acctid']) for row in self.query("SELECT acctid FROM accounts WHERE login LIKE 'Many%' ORDER BY acctid")]
        self.made.extend(made)
        return made

    def owns(self, who, key):
        for name, value in (('shown', key), ('o:' + key, '1')):
            self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery',?,?,?)", [name, who, value])

    def paper(self, client, address, title=None):
        """A player's page: a paper, which no page has to allow."""
        return self.page(client.request(address), 200, title)

    def allowed(self, client):
        return sorted({bare(link) for link in self.read(self.row(client)['allowednavs'])})

    def upstairs(self, client):
        """The bartender's list, after a bribe he takes."""
        self.until(lambda: self.show(client, BRIBE), lambda body: self.press(client, body, BRIBE), lambda body: 'What can I do for you, kid?' in said(body))
        return self.show(client, UPSTAIRS)

    def queries(self, body):
        return int(re.search(r'<!--queries (\d+)-->', body).group(1))

    # The row --------------------------------------------------------------------------------------------------------

    def test_a_row_shows_the_portrait_the_player_shows(self):
        client = self.player('LooksAtRows', race='Human')
        shown = {'Human': 'race/human', 'Elf': 'race/elf', 'Dwarf': 'race/dwarf', 'Troll': 'race/troll', '': None, '0': None, 'Gnome': None}
        for number, race in enumerate(shown):
            self.someone(f'RowRace{number}', race=race)
        bought = {'c:285': 'creature/285', 'm:3': 'master/3', 'r:troll': 'race/troll', 'd': 'creature/green-dragon', 'c:99999': 'race/elf'}
        for number, key in enumerate(bought):
            self.owns(self.someone(f'RowBought{number}'), key)
        found = {row['name'].split()[-1]: row for row in rows(self.show(client, 'list.php?page=1'))}
        for number, (race, portrait) in enumerate(shown.items()):
            with self.subTest(race=race):
                self.assertEqual((portrait, portrait is None), (found[f'RowRace{number}']['portrait'], found[f'RowRace{number}']['none']))
        for number, (key, portrait) in enumerate(bought.items()):
            with self.subTest(key=key):
                self.assertEqual((portrait, False), (found[f'RowBought{number}']['portrait'], found[f'RowBought{number}']['none']))
        self.assertIn('Level 5 Horrible Gelatinous Blob', found['RowRace4']['line'])
        self.assertIn('Level 5 Gnome', found['RowRace6']['line'])

    def test_a_row_shows_the_name_as_every_page_does(self):
        client = self.player('LooksAtNames')
        names = {'RowColors': ('`%Lady `#Isolde`0 of `bRomar', "<span class='colLtMagenta'>Lady </span><span class='colLtCyan'>Isolde</span> of <b>Romar</b>"),
                 'RowMarkup': ('<b>Bold</b> & "Co" <script>', '&lt;b&gt;Bold&lt;/b&gt; &amp; &quot;Co&quot; &lt;script&gt;'),
                 'RowLongest': ('Wolfeschlegelsteinhausenbergerdorffvoralternwarenn', 'Wolfeschlegelsteinhausenbergerdorffvoralternwarenn')}
        for login, (name, _) in names.items():
            self.put(self.someone(login), name=name)
        body = self.show(client, 'list.php?page=1')
        found = {row['mail'].split('=')[-1]: row for row in rows(body)}
        self.assertEqual(50, len(names['RowLongest'][0]))
        for login, (name, markup) in names.items():
            with self.subTest(name=name):
                self.assertEqual(markup, found[login]['markup'])
                self.assertEqual('Write to ' + re.sub('`.', '', name), found[login]['label'])
        # Nothing of a name runs on: every row is whole, and the markup is closed inside it.
        self.assertEqual(4, body.count('<li class="rz-who'))
        self.assertEqual(4, len(found))

    def test_a_row_of_oneself_of_the_dead_and_of_the_unconscious(self):
        client = self.player('LooksAtState')
        self.someone('RowDead', online=True, alive=0, hitpoints=0)
        self.someone('RowDown', online=True, alive=0, hitpoints=7)
        found = {row['name'].split()[-1]: row for row in rows(self.show(client, 'list.php'))}
        me = found['LooksAtState']
        self.assertEqual((True, '', '', f'bio.php?char={client.acctid}'), (me['you'], me['mail'], me['attack'], me['link']))
        self.assertEqual((['rz-who', 'rz-who-dead'], 'Level 5 Elf · in the Shades'), (found['RowDead']['classes'], found['RowDead']['line']))
        self.assertEqual((['rz-who'], 'Level 5 Elf · unconscious'), (found['RowDown']['classes'], found['RowDown']['line']))
        self.assertEqual([False, False], [found[name]['you'] for name in ('RowDead', 'RowDown')])

    # The warriors ---------------------------------------------------------------------------------------------------

    def test_the_views_and_their_counts(self):
        clan = self.clan()
        member = self.player('ViewsMember', clanid=clan, clanrank=10, level=9)
        self.someone('ViewsMate', online=True, clanid=clan, clanrank=20, level=12)
        self.someone('ViewsMateAway', clanid=clan, clanrank=20)
        self.someone('ViewsStranger', online=True, level=12, dragonkills=2)
        self.someone('ViewsLocked', online=True, locked=1)
        self.someone('ViewsSignedOff', loggedin=0)
        self.query('UPDATE accounts SET loggedin=1,laston=DATE_SUB(NOW(), INTERVAL 2 HOUR) WHERE login=?', ['ViewsSignedOff'])
        buttons = lambda *current: [(link, words, link in current) for link, words in (('list.php', 'Online Now (3)'), ('list.php?op=clan', 'My Clan (2)'), ('list.php?page=1', 'Everyone (5)'))]  # noqa: E731
        names = lambda body: [row['name'].replace('Farmboy ', '') for row in rows(body)]  # noqa: E731

        body = self.show(member, 'list.php', 'List Warriors')
        self.assertEqual(buttons('list.php'), views(body))
        self.assertEqual(['ViewsStranger', 'ViewsMate', 'ViewsMember'], names(body))
        self.assertEqual(['Level 12 Elf · Degolburg', 'Level 12 Elf · Degolburg', 'Level 9 Human · Degolburg'], [row['line'] for row in rows(body)])
        self.assertEqual('mail.php?op=write&to=ViewsMate', rows(body)[1]['mail'])
        # The envelope opens the mail in the same tab (maintenance task 70; a window until then).
        self.assertRegex(body, r'<a class="rz-who-mail" href="mail\.php\?op=write&amp;to=ViewsMate" aria-label="Write to [^"]+">')
        self.assertNotIn('Clan Hall', said(body))
        self.assertIn('assets/scenes/village.svg', body)
        self.assertNotIn('id="rz-nav"', body)
        self.assertRegex(body, r'<a class="rz-wayout" href="village\.php\?c=[0-9-]+"')

        body = self.show(member, 'list.php?op=clan', 'List Warriors')
        self.assertEqual(buttons('list.php?op=clan'), views(body))
        self.assertEqual(['ViewsMate', 'ViewsMember'], names(body))
        self.assertIn('The members of your clan who are online now.', said(body))
        self.assertEqual([('clan.php', 'Clan Hall')], quiet(body))

        body = self.show(member, 'list.php?page=1', 'List Warriors')
        self.assertEqual(buttons('list.php?page=1'), views(body))
        self.assertEqual({'ViewsStranger': 'online now', 'ViewsMate': 'online now', 'ViewsMember': 'online now', 'ViewsMateAway': 'last on: 10 days', 'ViewsSignedOff': 'last on: Today'},
                         {row['name'].split()[-1]: row['line'].split(' · ')[-1] for row in rows(body)})
        self.assertEqual([], quiet(body))

        # The dead: the Shades are their way out (maintenance task 62; until then the graveyard), and the Clan Hall is not theirs.
        self.put(member.acctid, alive=0, hitpoints=0)
        body = self.show(member, 'list.php?op=clan')
        self.assertEqual([], quiet(body))
        self.assertRegex(body, r'<a class="rz-wayout" href="shades\.php\?c=[0-9-]+"')
        self.assertNotIn('clan.php', self.allowed(member))

        # Without a clan there is no My Clan, and its address is the first view.
        self.put(member.acctid, alive=1, hitpoints=50, clanid=0, clanrank=0)
        for address in ('list.php', 'list.php?op=clan'):
            body = self.show(member, address)
            self.assertEqual([('list.php', 'Online Now (3)', True), ('list.php?page=1', 'Everyone (5)', False)], views(body))
            self.assertEqual(3, len(rows(body)))

    def test_a_visitor_s_list_has_no_links(self):
        self.someone('VisitedOne', online=True)
        self.someone('VisitedTwo')
        for address, there in (('list.php', 1), ('list.php?page=1', 2)):
            with self.subTest(address=address):
                body = self.page(Client(self.port).request(address), 200, 'List Warriors')
                self.assertEqual([('list.php', 'Online Now (1)', address == 'list.php'), ('list.php?page=1', 'Everyone (2)', address != 'list.php')], views(body))
                self.assertEqual([('', '', '', False)] * there, [(row['link'], row['mail'], row['attack'], row['you']) for row in rows(body)])
                self.assertNotIn('<form', body[body.index('<main'):body.index('</main>')])
                self.assertNotIn('bio.php', body)
                self.assertRegex(body, r'<a class="rz-wayout" href="index\.php(?:\?c=[0-9-]+)?"[^>]*aria-label="Login Screen"')
                self.assertNotIn('id="rz-nav"', body)

    def test_everyone_has_pages_that_lead_somewhere(self):
        client = self.player('PagesReader', level=20)
        for count, pages in ((49, 1), (50, 2), (100, 3)):
            with self.subTest(players=count + 1):
                self.many(count)
                seen = []
                for page in range(1, pages + 1):
                    body = self.show(client, f'list.php?page={page}')
                    wanted = ([(f'list.php?page={page - 1}', 'Previous 50')] if page > 1 else []) + ([(None, f'Page {page} of {pages}')] if pages > 1 else []) + ([(f'list.php?page={page + 1}', 'Next 50')] if page < pages else [])
                    self.assertEqual(wanted, quiet(body))
                    self.assertIn(('list.php?page=1', f'Everyone ({count + 1})', True), views(body))
                    self.assertTrue({link for link, _ in wanted if link} <= set(self.allowed(client)))
                    seen += [row['name'] for row in rows(body)]
                order = [row['name'] for row in self.query('SELECT name FROM accounts WHERE locked=0 ORDER BY level DESC, dragonkills DESC, login ASC')]
                self.assertEqual(order, seen)
                # A page after the last is the last.
                self.assertEqual(rows(body), rows(self.show(client, f'list.php?page={pages + 7}')))
                self.query("DELETE FROM accounts WHERE login LIKE 'Many%'")

    def test_a_search(self):
        client = self.player('Searcher')
        self.someone('SearchedMaren', online=True)
        self.someone('SearchedMarten')
        def search(words):
            body = self.show(client, 'list.php')
            return self.page(client.request('list.php?op=search', {'name': words}), 200, 'List Warriors')
        body = search('marten')
        self.assertEqual([('Farmboy SearchedMarten', 'Level 5 Elf · Degolburg · last on: 10 days')], [(row['name'], row['line']) for row in rows(body)])
        self.assertNotIn("aria-current='page'", body)
        self.assertEqual({'Farmboy SearchedMaren': 'online now', 'Farmboy SearchedMarten': 'last on: 10 days'}, {row['name']: row['line'].split(' · ')[-1] for row in rows(search('SearchedMar'))})
        odd = '"><b>`$none\''
        body = search(odd)
        self.assertEqual([], rows(body))
        self.assertIn('Nobody has a name like that.', said(body))
        self.assertIn("value='" + html.escape(odd).replace('&#x27;', '&#039;') + "'", body)
        self.setting('maxlistsize', 2)
        self.someone('SearchedMarvin')
        body = search('Searched')
        self.assertIn('Too many names match that search. Showing only the first 2.', said(body))
        self.assertEqual(2, len(rows(body)))

    # The Hall of Fame ----------------------------------------------------------------------------------------------

    def fame(self, body):
        """The ranking's line, and the player's place as the page says it, or None."""
        return (plain(re.search(r"<p class='rz-lead rz-fame-line'>(.*?)</p>", body).group(1)), next(iter(plain(line) for line in re.findall(r"<p class='rz-lead rz-fame-mine'>(.*?)</p>", body)), None))

    def test_the_seven_rankings_and_the_players_place_in_each(self):
        me = self.player('FamedOne', race='Elf', sex=1, level=7, experience=30, dragonkills=2, dragonpoints=self.serialized(['ff', 'ff']), bestdragonage=9, gems=3, charm=4, resurrections=2, maxhitpoints=60, hitpoints=60, dragonage=5)
        # Few values, so that most of them tie, in each of the first three of the four things a place goes by.
        self.many(58, dragonkills='n%4', bestdragonage='IF(n%4>0,5+n%6,0)', gems='n%5', charm='n%5', resurrections='n%3', maxhitpoints='50+10*(n%3)', level='5+n%4', experience='30*(n%2)', sex='n%2', dragonage='n%3', gold='100*n')
        self.someone('FamedStaff', superuser=STAFF, dragonkills=99, bestdragonage=1, gems=99, charm=99, resurrections=99, maxhitpoints=9999)
        self.someone('FamedLocked', locked=1, dragonkills=99, bestdragonage=1, gems=99)
        lines = {'kills': lambda row: f"{row['dragonkills']} dragon kill{'' if row['dragonkills'] == '1' else 's'} · Level {row['level']} · Days: {int(row['dragonage']) or 'Unknown'} · Best Days: {int(row['bestdragonage']) or 'Unknown'}",
                 'gems': lambda row: f"Level {row['level']} {row['race']}", 'tough': lambda row: f"Level {row['level']} {row['race']}", 'resurrects': lambda row: f"Level {row['level']}",
                 'charm': lambda row: f"{('Male', 'Female')[int(row['sex'])]} · {row['race']}", 'days': lambda row: f"Best Days: {row['bestdragonage']}"}
        for op, field in FIELDS.items():
            where = {'kills': ' AND dragonkills>0', 'days': ' AND dragonkills>0 AND bestdragonage>0'}.get(op, '')
            for end, subop in enumerate(('most', 'least')):
                order = 'ASC' if (op == 'days') == (end == 0) else 'DESC'
                listed = self.query(f'SELECT * FROM accounts WHERE locked=0 AND superuser=0{where} ORDER BY {field} {order}, level {order}, experience {order}, acctid {order}')
                place = [int(row['acctid']) for row in listed].index(me.acctid) + 1
                for page in range(1, (len(listed) + 49) // 50 + 1):
                    with self.subTest(op=op, subop=subop, page=page):
                        address = f'hof.php?op={op}&subop={subop}&page={page}'
                        body = self.show(me, address, 'Hall of Fame')
                        self.assertEqual((TITLES[op][end], f"You're {ordinal(place)} of {len(listed)}."), self.fame(body))
                        found, wanted = rows(body), listed[(page - 1) * 50:page * 50]
                        self.assertEqual([(str((page - 1) * 50 + n + 1), re.sub('`.', '', row['name']), lines[op](row)) for n, row in enumerate(wanted)], [(row['rank'], row['name'], row['line']) for row in found])
                        self.assertEqual([place] if (page - 1) * 50 < place <= page * 50 else [], [int(row['rank']) for row in found if 'rz-who-me' in row['classes'] and row['you']])
                        self.assertIn(f'<ol class="rz-people" start="{(page - 1) * 50 + 1}">', body)
                        self.assertEqual([f"bio.php?char={row['acctid']}" for row in wanted], [row['link'] for row in found])
                        other = ('hof.php?op=%s&subop=%s&page=%d' % (op, ('least', 'most')[end], page), ('From the Bottom', 'From the Top')[end])
                        self.assertEqual(([(f'hof.php?op={op}&subop={subop}&page=1', 'Previous 50')] if page > 1 else []) + ([(f'hof.php?op={op}&subop={subop}&page=2', 'Next 50')] if page * 50 < len(listed) else []) + [other], quiet(body))
        # One who is in no such list has no place in it, and those who are kept off it neither.
        self.put(me.acctid, dragonkills=0, dragonpoints='a:0:{}')
        for op in ('kills', 'days'):
            self.assertIsNone(self.fame(self.show(me, f'hof.php?op={op}'))[1])
        self.put(me.acctid, superuser=STAFF)
        for op in RANKINGS:
            body = self.show(me, f'hof.php?op={op}')
            self.assertIsNone(self.fame(body)[1])
            self.assertNotIn('FamedOne', said(body))
            self.assertNotIn('FamedStaff', said(body))

    def test_the_gold_is_near_and_so_is_the_place(self):
        me = self.player('FamedRich', gold=1000, goldinbank=9500)
        self.many(60, gold='1000*n', goldinbank='0')
        for subop, place in (('most', 51), ('least', 11)):
            for page in (1, 2):
                body = self.show(me, f'hof.php?op=money&subop={subop}&page={page}')
                line, mine = self.fame(body)
                self.assertEqual(TITLES['money'][subop == 'least'], line)
                near = re.fullmatch(r"You're around (\d+)(?:st|nd|rd|th) of 61\.", mine)
                self.assertLessEqual(abs(int(near.group(1)) - place), 4, mine)
                self.assertIn('(Gold Amount is accurate to +/- 5%)', said(body))
                for row in rows(body):
                    if row['you']:
                        self.assertEqual(near.group(1), row['rank'])
                        continue
                    shown = int(re.fullmatch(r'([\d,]+) gold', row['line']).group(1).replace(',', ''))
                    has = 1000 * int(row['name'].split()[-1])
                    self.assertLessEqual(abs(shown - has), has * 0.05 + 1)

    def test_a_ranking_that_hides_its_number_hides_it(self):
        me = self.player('HidesNumbers')
        self.someone('HiddenNumbers', gems=7654, charm=7655, maxhitpoints=7656, hitpoints=7656, resurrections=7657, level=6)
        for op, line in (('gems', 'Level 6 Elf'), ('charm', 'Male · Elf'), ('tough', 'Level 6 Elf'), ('resurrects', 'Level 6')):
            body = self.show(me, f'hof.php?op={op}')
            self.assertEqual(('Farmboy HiddenNumbers', line), next((row['name'], row['line']) for row in rows(body) if 'Hidden' in row['name']))
            self.assertNotRegex(body, '765[4567]')

    def test_the_ranking_is_picked_from_a_list_whose_addresses_the_page_allows(self):
        me = self.player('PicksRanking')
        for address, op, subop in (('hof.php', 'kills', 'most'), ('hof.php?op=charm&subop=least&page=1', 'charm', 'least')):
            body = self.show(me, address)
            form = re.search(r"<form action='hof.php' method='GET' class='rz-find'>(.*?)</form>", body, re.S).group(1)
            self.assertIn("<label for='rz-hof-by'>Ranked by</label><select name='op' id='rz-hof-by'>", form)
            self.assertEqual([(name, words, name == op) for name, words in RANKINGS.items()], [(name, words, bool(chosen)) for name, chosen, words in re.findall(r"<option value='(\w+)'( selected)?>([^<]*)</option>", form)])
            hidden = re.findall(r"<input type='hidden' name='(\w+)' value='(\w+)'>", form)
            self.assertLess(form.index('<select'), form.index('<input'))
            for name in RANKINGS:
                # What a browser asks for: the fields in their order.
                self.assertIn('hof.php?' + urllib.parse.urlencode([('op', name), *hidden]), self.allowed(me))
            self.assertEqual([('subop', subop), ('page', '1')], hidden)
        # A name leads to the player's page, whose way back is the game: this page of this ranking, as it was left.
        bio = rows(body)[0]['link']
        before = self.allowed(me)
        found = self.page(me.request(bio), 200)
        way = re.search(r'<a class="rz-wayout" href="(badnav\.php\?c=[0-9-]+)"', found)
        self.assertIsNotNone(way)
        self.assertEqual(before, self.allowed(me))
        self.assertEqual(rows(body), rows(self.page(me.request(way[1]), 200, 'Hall of Fame')))

    # The player fight's list ----------------------------------------------------------------------------------------

    def test_the_list_says_who_sleeps_here(self):
        clan = self.clan()
        for login, fields in (('SleepsHere', dict(level=10, race='Dwarf', clanid=clan, clanrank=20)), ('SleepsRecent', dict(level=9, pvpflag=ahead())), ('SleepsStruck', dict(level=8)), ('SleepsInn', dict(location=INN)),
                              ('SleepsInnToo', dict(location=INN)), ('SleepsRomar', dict(location='Romar')), ('SleepsFar', dict(level=14))):
            self.victim(login, **fields)
        client = self.player('FindsThem', playerfights=3)
        body = self.show(client, 'pvp.php', 'Slay Other Players')
        words = said(body)
        self.assertIn(FIELDS_LINE + ' You have 3 PvP fights left for today.', words)
        self.assertNotIn(TIRED, words)
        self.assertNotIn('Warning!', words)
        self.assertIn('As you listen to different people around you talking, you glean the following additional information:', words)
        self.assertIn(f'There are 2 people sleeping in {INN} whom you might find interesting.', words)
        self.assertIn('There is 1 person sleeping in Romar whom you might find interesting.', words)
        self.assertNotIn('no available targets', words)
        found = {row['name'].split()[-1]: row for row in rows(body)}
        self.assertEqual(['SleepsHere', 'SleepsRecent', 'SleepsStruck'], list(found))
        here = found['SleepsHere']
        who = int(self.query("SELECT acctid FROM accounts WHERE login='SleepsHere'")[0]['acctid'])
        self.assertEqual(('Level 10 Dwarf · asleep in Degolburg', 'EMBER', 'rz-comment-clan colLtYellow', f'pvp.php?act=attack&name={who}', f'bio.php?char={who}'),
                         tuple(here[key] for key in ('line', 'tag', 'clan', 'attack', 'link')))
        self.assertIn('aria-label="Attack Farmboy SleepsHere">Attack</button>', body)
        self.assertEqual(('', '(Attacked too recently)'), (found['SleepsRecent']['attack'], found['SleepsRecent']['word']))
        self.assertRegex(body, r'<a class="rz-wayout" href="village\.php')
        self.assertNotIn('id="rz-nav"', body)
        # The words are in the page's text color; a number keeps its own.
        self.assertIn("<p class=\"rz-lead\">You head out to the fields, where you know some unwitting warriors are sleeping.<br>\n<br>\nYou have <span class='colLtYellow'>3</span> PvP fights left for today.</p>", body)
        # A module strikes a row, adds one, changes the line and warns.
        self.does('strikes', 'adds', 'starts', 'warns')
        added = self.victim('SleepsAdded', location='Romar', level=14)
        self.setting('fixture_players_adds', added)
        body = self.show(client, 'pvp.php')
        self.assertEqual(['Farmboy SleepsHere', 'Farmboy SleepsRecent', 'Someone Added'], [row['name'] for row in rows(body)])
        self.assertEqual((f'pvp.php?act=attack&name={added}', 'Level 9 · asleep in Degolburg', True), (rows(body)[2]['attack'], rows(body)[2]['line'], rows(body)[2]['none']))
        self.assertIn('The fixture leads the way. 3 left.', said(body))
        self.assertIn("<span class='colLtMagenta'>And the fixture warns you.</span>", body)

    def test_the_warning_and_an_empty_list(self):
        client = self.player('NewToThis', age=1, experience=0, dragonkills=0, pk=0, level=1)
        body = self.show(client, 'pvp.php')
        self.assertIn('Warning! Players are immune from Player vs Player (PvP) combat for their first 5 days in the game or until they have earned 1500 experience, or until they attack another player. '
                      'If you choose to attack another player, you will lose this immunity!', said(body))
        warning = re.search(r'<div class="rz-people-note">(.*?)</div>', body, re.S).group(1)
        self.assertNotIn('col', re.sub(r'>[^<]*<', '><', warning))
        self.assertIn('There are no available targets.', said(body))
        self.assertLess(body.index('Players are immune'), body.index('You head out to the fields'))

    def test_the_line_goes_through_the_hook_and_the_translator(self):
        client = self.player('ReadsTheLine', playerfights=2)
        self.does('trace')
        ran = lambda body: json.loads(base64.b64decode(re.search(r'<!--ran (\S+)-->', body).group(1)))  # noqa: E731
        line = '`4You head out to the fields, where you know some unwitting warriors are sleeping.`n`nYou have `^%s`4 PvP fights left for today.`n`n'
        self.assertEqual([{'atkmsg': line, 'schemas': {'atkmsg': 'pvp'}}], [args for hook, args in ran(self.show(client, 'pvp.php')) if hook == 'pvpstart'])
        for space, before, after in (('pvp', line, '`4Zu den Feldern. Noch `^%s`4.'), ('pvp', 'Attack', 'Angriff'), ('pvp', 'asleep in %s', 'schläft in %s')):
            self.query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES ('en',?,?,?,'fixture','1')", [space, before, after])
        self.victim('ReadInGerman')
        body = self.show(client, 'pvp.php')
        self.assertIn('Zu den Feldern. Noch 2.', said(body))
        self.assertIn('aria-label="Angriff Farmboy ReadInGerman">Angriff</button>', body)
        self.assertEqual('Level 8 Elf · schläft in Degolburg', rows(body)[0]['line'])

    def attack(self, client, who, inn=False):
        """The list a player attacks from, and the form of its row."""
        body = self.upstairs(client) if inn else self.show(client, 'pvp.php')
        return body, self.form(body, f"pvp.php?act=attack{'&inn=1' if inn else ''}&name={who}")

    def test_attack_starts_the_fight_from_the_list(self):
        for inn in (False, True):
            with self.subTest(inn=inn):
                client = self.player(f'AttacksHere{int(inn)}', hitpoints=10 ** 6, maxhitpoints=10 ** 6, gems=200, playerfights=3)
                who = self.victim(f'AttackedHere{int(inn)}', **(dict(location=INN, boughtroomtoday=1) if inn else {}))
                another = self.victim(f'LeftAlone{int(inn)}', **(dict(location=INN, boughtroomtoday=1) if inn else {}))
                body, request = self.attack(client, who, inn)
                if inn:
                    self.assertIn('lays out a set of keys on the counter top', said(body))
                    self.assertRegex(body, r'href="inn\.php\?op=bartender(?:&amp;|&)act=listupstairs[^"]*"')
                left, passed = self.of(who), self.of(another)
                begun = self.page(client.request(*request), 200, 'PvP Combat!')
                self.assertIn('<li class="rz-battle-round">', begun)
                state = self.stored(client)
                self.assertEqual((who, client.acctid), (state['options']['target'], state['options']['owner']))
                self.assertEqual(('2', inn), (self.row(client)['playerfights'], 'bodyguard' in self.read(self.row(client)['bufflist'])))
                self.assertNotEqual(left['pvpflag'], self.of(who)['pvpflag'])
                self.assertEqual({**left, 'pvpflag': ''}, {**self.of(who), 'pvpflag': ''})
                self.assertEqual(passed, self.of(another))
                # The same form again: the page its first press gave, and no second fight.
                before = self.written(client, who)
                status, _, again = client.request(*request)
                self.assertEqual((409, begun[:begun.index('</html>')]), (status, again[:again.index('</html>')]))
                self.assertEqual(before, self.written(client, who))
                # The other row's form, as it stood on that list: refused, and the way out is the fight.
                other = self.form(body, f"pvp.php?act=attack{'&inn=1' if inn else ''}&name={another}")
                self.allow(client.acctid, other[0])
                answer = self.unchanged(client, another, lambda: client.request(*other))
                self.assertIn('Return to the fight', said(answer[2]))
                self.assertNotIn('Error:', said(answer[2]))

    def test_two_presses_at_once_are_one_fight(self):
        for number, two in enumerate((False, True)):
            with self.subTest(opponents=1 + two):
                client = self.player(f'PressesTwice{number}', hitpoints=10 ** 6, maxhitpoints=10 ** 6, playerfights=3)
                first = self.victim(f'PressedOne{number}')
                second = self.victim(f'PressedTwo{number}') if two else first
                body, one = self.attack(client, first)
                other = self.form(body, f'pvp.php?act=attack&name={second}')
                answers = []
                threads = [threading.Thread(target=lambda request=request: answers.append(client.request(*request))) for request in (one, other)]
                for thread in threads:
                    thread.start()
                for thread in threads:
                    thread.join(60)
                self.assertEqual(200, min(status for status, _, _ in answers))
                self.assertEqual('2', self.row(client)['playerfights'])
                self.assertIn(self.stored(client)['options']['target'], (first, second))
                flags = [self.of(who)['pvpflag'] > '2001' for who in {first, second}]
                self.assertEqual(1, sum(flags))

    def makes(self, why, client, who):
        """Make one of 1.1.2's six reasons true."""
        if why == 'online':
            self.query('UPDATE accounts SET loggedin=1,laston=NOW() WHERE acctid=?', [who])
        elif why == 'gone':
            self.query('DELETE FROM accounts WHERE acctid=?', [who])
        elif why == 'tired':
            self.put(client.acctid, playerfights=0)
        else:
            self.put(who, **{'out of range': dict(level=11), 'engaged': dict(pvpflag=ahead()), 'dead': dict(alive=0, hitpoints=0)}[why])

    def test_an_attack_that_cannot_be_made_says_why(self):
        """Each reason, true before the page with the button was drawn, or only after the list was; in the fields and in the inn."""
        for number, (why, words) in enumerate(REASONS.items()):
            for when in ('before', 'after'):
                for inn in (False, True):
                    with self.subTest(why=why, when=when, inn=inn):
                        login = f'{number}{when}{int(inn)}'
                        client = self.player('Asks' + login, gems=200, playerfights=3)
                        who = self.victim('Asked' + login, **(dict(location=INN, boughtroomtoday=1) if inn else {}))
                        address = f"pvp.php?act=attack{'&inn=1' if inn else ''}&name={who}"
                        if inn:
                            self.upstairs(client)
                        if when == 'before':
                            self.makes(why, client, who)
                            request = self.form(self.show(client, address, 'PvP Combat!'), address)
                        else:
                            _, request = self.attack(client, who, inn)
                            self.makes(why, client, who)
                        answer = self.unchanged(client, who, lambda: client.request(*request))
                        body = self.page(answer, 409, 'PvP Combat!')
                        message = re.search(r'<div class="rz-small">(.*?)</div>', body, re.S).group(1)
                        self.assertEqual((words, []), (plain(message), re.findall(r"class='col\w+'", message)))
                        way, back = (UPSTAIRS, 'Return to Listing') if inn else ('pvp.php', 'Return to the fields')
                        self.assertEqual([back], [plain(link) for link in re.findall(r'<div class="rz-next">(.*?)</div>', body, re.S)])
                        # A form whose token was good is spent: sent twice, it gets this same page, and its address stays for that.
                        # The player's own page, by their portrait and name, is a paper since maintenance task 98: nothing allows it.
                        self.assertEqual(sorted([way] + ([address] if when == 'before' else [])), self.allowed(client))
                        if when == 'before':
                            self.assertEqual(body[:body.index('</html>')], self.page(self.unchanged(client, who, lambda: client.request(*request)), 409).split('</html>')[0])
                        self.assertEqual(('', way), (self.row(client)['badguy'], self.row(client)['restorepage']))
                        # The way leads to the list, which says it too, or no longer has them.
                        self.page(client.request(html.unescape(re.search(r'<div class="rz-next"><a href="([^"]+)"', body).group(1))), 200, "Who's Upstairs" if inn else 'Slay Other Players')
                        self.query('DELETE FROM accounts WHERE acctid=?', [who])

    def test_an_attack_with_no_reason_is_refused_as_it_was(self):
        client = self.player('RefusedStill', playerfights=3)
        who = self.victim('RefusedStillFoe')
        # Their gold changed: the form is an old one.
        _, request = self.attack(client, who)
        self.put(who, gold=71)
        self.assertSmall(self.unchanged(client, who, lambda: client.request(*request)), 'Return to Degolburg', 'village.php')
        # A locked account says nothing of itself.
        _, request = self.attack(client, who)
        self.put(who, locked=1, alive=0)
        self.assertSmall(self.unchanged(client, who, lambda: client.request(*request)), 'Return to Degolburg', 'village.php')
        self.put(who, locked=0, alive=1)
        # A setting the attack goes by, and a module.
        _, request = self.attack(client, who)
        self.setting('pvpattgain', 90)
        self.assertSmall(self.unchanged(client, who, lambda: client.request(*request)), 'Return to Degolburg', 'village.php')
        _, request = self.attack(client, who)
        self.query("UPDATE modules SET active=0 WHERE modulename='gallery'")
        self.assertSmall(self.unchanged(client, who, lambda: client.request(*request)), 'Return to Degolburg', 'village.php')
        # Someone who was never to be attacked: new to the game, or in another place.
        for fields in (dict(age=1, experience=0, dragonkills=0, pk=0), dict(location='Romar', age=20, experience=9000)):
            self.put(who, **fields)
            address = f'pvp.php?act=attack&name={who}'
            request = self.form(self.show(client, address), address)
            body = self.page(self.unchanged(client, who, lambda: client.request(*request)), 409, 'PvP Combat!')
            self.assertIn('PvP action no longer available. Nothing was changed.', said(body))
        # Oneself.
        address = f'pvp.php?act=attack&name={client.acctid}'
        request = self.form(self.show(client, address), address)
        self.assertIn('PvP action no longer available.', said(self.unchanged(client, who, lambda: client.request(*request))[2]))

    def test_another_opponents_form_and_another_players_are_refused(self):
        client, other = self.player('OwnsForms', playerfights=3), self.player('OwnsNone', playerfights=3)
        one, two = self.victim('FormOne'), self.victim('FormTwo')
        body, request = self.attack(client, one)
        address = f'pvp.php?act=attack&name={two}'
        second = self.form(body, address)[1]
        self.assertNotEqual(request[1]['action_token'], second['action_token'])
        # The first one's token at the second one's address.
        self.assertSmall(self.unchanged(client, two, lambda: client.request(address, request[1])), 'Return to Degolburg', 'village.php')
        # Another player with this one's form: without their own session's token, and with it.
        mine = self.show(other, 'pvp.php')
        self.unchanged(other, one, lambda: other.request(*request), 403)
        token = self.form(mine, address)[1]['csrf_token']
        self.show(other, 'pvp.php')
        self.assertSmall(self.unchanged(other, one, lambda: other.request(request[0], {**request[1], 'csrf_token': token})), 'Return to Degolburg', 'village.php')
        # No token, and a token that is none.
        self.show(client, 'pvp.php')
        for token in ('', 'f' * 64):
            self.assertSmall(self.unchanged(client, one, lambda: client.request(request[0], {**request[1], 'action_token': token})), 'Return to Degolburg', 'village.php')
        self.unchanged(client, one, lambda: client.request(request[0], {'action_token': request[1]['action_token']}), 403)
        # A form is good for one press: after the fight it is an old one.
        body, request = self.attack(client, one)
        self.put(client.acctid, attack=duel.HARD, hitpoints=10 ** 6, maxhitpoints=10 ** 6)
        body, request = self.attack(client, one)
        page = self.page(client.request(*request))
        while self.row(client)['badguy'] != '':
            _, page = self.press(client, page, FIGHT)
        self.allow(client.acctid, request[0])
        self.unchanged(client, one, lambda: client.request(*request))

    def test_a_list_drawn_again_keeps_its_forms_and_drops_the_others(self):
        """Refreshed, the list has the same forms, so a press on the page before still works; the forms of a list that no page leads to any more are gone from the session."""
        client = self.player('DrawsAgain', playerfights=3, gems=200, hitpoints=10 ** 6, maxhitpoints=10 ** 6)
        here, there = self.victim('DrawnHere'), self.victim('DrawnThere', location=INN, boughtroomtoday=1)
        _, first = self.attack(client, here)
        _, again = self.attack(client, here)
        self.assertEqual(first, again)
        # A reload shows the kept page, whose forms are the same ones, and a press on it works (below).
        self.assertEqual(first, self.form(self.page(client.request('badnav.php'), 200, 'Slay Other Players'), first[0]))
        _, upstairs = self.attack(client, there, True)
        self.allow(client.acctid, first[0])
        self.assertSmall(self.unchanged(client, here, lambda: client.request(*first)), 'Return to Degolburg', 'village.php')
        self.show(client, UPSTAIRS)
        self.page(client.request(*upstairs), 200, 'PvP Combat!')

    def test_no_fight_left(self):
        client = self.player('TiredOfIt', playerfights=0, gems=200)
        for inn in (False, True):
            self.victim(f'TiredOf{int(inn)}', **(dict(location=INN) if inn else {}))
            body = self.upstairs(client) if inn else self.show(client, 'pvp.php')
            self.assertIn(TIRED, said(body))
            self.assertEqual(1, len(rows(body)))
            self.assertNotIn('Attack', said(body))
            self.assertNotIn('act=attack', body)
            self.assertFalse([link for link in self.allowed(client) if 'attack' in link])
            if not inn:
                self.assertIn(FIELDS_LINE + ' You have 0 PvP fights left for today. ' + TIRED, said(body))

    def test_a_stored_fight_is_the_page_and_the_way_out(self):
        client = self.player('StoresOne', hitpoints=10 ** 6, maxhitpoints=10 ** 6, playerfights=3)
        who, another = self.victim('StoredOne'), self.victim('StoredTwo')
        body, request = self.attack(client, who)
        self.page(client.request(*request), 200)
        body = self.show(client, 'pvp.php', 'PvP Combat!')
        self.assertIn('class="rz-fightbar"', body)
        self.assertEqual([], rows(body))
        address = f'pvp.php?act=attack&name={another}'
        request = self.form(self.show(client, address), address)
        self.query('UPDATE accounts SET loggedin=1,laston=NOW() WHERE acctid=?', [another])
        answer = self.unchanged(client, another, lambda: client.request(*request))
        self.assertIn('Return to the fight', said(answer[2]))
        self.assertNotIn('now online', said(answer[2]))

    def test_the_queries_do_not_grow_with_the_rows(self):
        """A row more is the portrait's two questions more, which hooks to ask and what the gallery says, as a comment's is; the forms of
        a list that attacks ask none of their own."""
        client = self.player('CountsThem', level=8, gems=200)
        for address, oneself in (('pvp.php', 0), ('list.php?page=1', 1), ('hof.php?op=tough', 1)):
            counted = {}
            fewest = 1 + oneself
            for count in (fewest, 50):
                self.many(count - oneself, level='8')
                self.show(client, address)
                body = self.show(client, address)
                self.assertEqual(count, len(rows(body)))
                counted[count] = self.queries(body)
                self.query("DELETE FROM accounts WHERE login LIKE 'Many%'")
            self.assertEqual(2 * (50 - fewest), counted[50] - counted[fewest], (address, counted))

    # A player's page -------------------------------------------------------------------------------------------------

    def news(self, who, *lines):
        for days, words, arguments in lines:
            self.query('INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES (?,DATE_SUB(CURDATE(), INTERVAL ? DAY),?,?,?)', [words, days, who, self.serialized(arguments) if arguments else '', 'news'])

    def test_a_player_s_page(self):
        clan = self.clan()
        me = self.player('ReadsMaren')
        who = self.someone('ReadMaren', online=True, level=12, specialty='DA', sex=1, title='Page', name='Page Maren', clanid=clan, clanrank=20, dragonkills=2, bestdragonage=14, resurrections=1234, bio='I `$hunt`0 at <dusk>.', hashorse=1)
        self.news(who, (0, '`4%s`3 defeated `4%s`3.', ['Page Maren', '<i>Grimbold']), (0, 'A second line.', []), (1, 'One of yesterday.', []), (9, 'An old one.', []))
        mount = self.query('SELECT mountname FROM mounts WHERE mountid=1')[0]['mountname']
        body = self.paper(me, f'bio.php?char={who}', 'Page Maren')
        self.assertIn('<title>Page Maren</title>', body)
        self.assertEqual(('race/elf', ['Level 12 Elf, Dark Arts. Officer in Order of the Ember'], ('Online now', True), 'I hunt at <dusk>.', None), person(body))
        self.assertEqual((['Follow', 'Send Mail'], ['Block Maren', 'Report This Page']), acts(body))
        self.assertRegex(body, r"<a href='mail\.php\?op=write&amp;to=ReadMaren' class='button'>Send Mail</a>")
        self.assertNotIn('<dl', body)
        self.assertNotIn('Recent Accomplishments', body)
        # What they did is on the tab beside it.
        honors = self.paper(me, f'bio.php?char={who}&tab=honors', 'Page Maren')
        self.assertEqual(person(body), person(honors))
        self.assertEqual(acts(body), acts(honors))
        self.assertEqual([('Dragon kills', '2'), ('Fastest dragon kill', '14 days'), ('Creatures beaten', '0 of 288'), ('Portraits owned', '1 of 307'), ('Titles reached', '3'), ('Resurrections', '1,234'), ('Mount', re.sub('`.', '', mount)), ('Gender', 'Female')], facts(honors))
        self.assertIn('<h2>Recent Accomplishments (and Defeats)</h2>', honors)
        lately = re.findall(r"<li><span class='rz-lately-day'>([^<]*)</span><div class='rz-newswords'>(.*?)</div></li>", honors, re.S)
        old = self.game('echo date("D, M d", strtotime("-9 days"));')
        self.assertEqual([('Today', 'Page Maren defeated <i>Grimbold.'), ('', 'A second line.'), ('Yesterday', 'One of yesterday.'), (old, 'An old one.')], [(day, plain(line)) for day, line in lately])
        # The Daily News' own line (maintenance task 71): who it names is bold, in the text color, as there.
        self.assertIn('<b>Page Maren</b> defeated <b>&lt;i&gt;Grimbold</b>.', lately[0][1])
        self.assertLess(honors.index("<ol class='rz-lately'>"), honors.index("Notices on the Crier&#039;s Board"))
        for page in (body, honors):
            self.assertIn('Following 0, Followers 0', said(page))
            self.assertNotIn('id="rz-nav"', page)
            self.assertRegex(page, r'<a class="rz-wayout" href="badnav\.php\?c=[0-9-]+"')
            self.assertNotIn('Biography', said(page))

    def test_the_parts_of_a_player_s_page_that_come_and_go(self):
        clan = self.clan('Order of `$Fire`0', 'FIRE')
        me = self.player('ReadsOthers')
        who = self.someone('ReadOther', name='Farmboy Other', title='Farmboy', race='', specialty='')
        read = lambda client=me, address=f'bio.php?char={who}': self.paper(client, address)  # noqa: E731
        body = read()
        self.assertEqual(('race/unknown', ['Level 5 Horrible Gelatinous Blob'], ('Offline', False), None, None), person(body))
        honors = lambda client=me: read(client, f'bio.php?char={who}&tab=honors')  # noqa: E731
        body = honors()
        self.assertEqual([('Dragon kills', '0'), ('Creatures beaten', '0 of 288'), ('Portraits owned', '0 of 307'), ('Titles reached', '1'), ('Resurrections', '0'), ('Mount', 'None'), ('Gender', 'Male')], facts(body))
        self.assertIn('Nothing yet.', said(body))
        self.put(who, hashorse=0, dragonkills=1, bestdragonage=1, race='Troll')
        self.owns(who, 'c:285')
        body = honors()
        self.assertEqual('creature/285', person(body)[0])
        self.assertIn(('Fastest dragon kill', '1 day'), facts(body))
        # The clan: each rank, one who has applied, a module's word for a rank, for the dead, and with clans off. Its name is a press from the village.
        self.show(me, 'village.php')
        left = self.allowed(me)
        for rank, line in ((0, 'Applicant to'), (10, 'Member in'), (20, 'Officer in'), (30, 'Leader in'), (31, 'Founder in')):
            self.put(who, clanid=clan, clanrank=rank)
            body = read()
            self.assertEqual(f'Level 5 Troll. {line} Order of Fire', person(body)[1][0])
            self.assertIn(f"name='press' value='clan:{who}' class='rz-profile-clan'>Order of <span class='colLtRed'>Fire</span></button>", body)
            self.assertEqual(left, self.allowed(me), 'the page allows nothing of its own')
        self.does('ranks')
        self.put(who, clanrank=20)
        self.assertEqual('Level 5 Troll. Warden in Order of Fire', person(read())[1][0])
        self.does()
        hidden = dict(re.findall(r"""<input type=['"]hidden['"] name=['"]([^'"]+)['"] value=['"]([^'"]*)['"]""", re.search(r"(?s)<form id='rz-press-__page__'.*?</form>", read())[0]))
        status, headers, _ = me.request('bio.php', {**hidden, 'press': f'clan:{who}'})
        self.assertEqual((303, f'clan.php?detail={clan}'), (status, headers['Location']))
        self.page(me.request(f'clan.php?detail={clan}'), 200)
        self.put(me.acctid, alive=0, hitpoints=0)
        body = read()
        self.assertEqual('Level 5 Troll. Officer in Order of Fire', person(body)[1][0])
        self.assertFalse([link for link in self.allowed(me) if link == f'clan.php?detail={clan}'])
        self.assertNotIn('clan:', body)
        self.put(me.acctid, alive=1, hitpoints=50)
        self.setting('allowclans', 0)
        body = read()
        self.assertEqual(['Level 5 Troll'], person(body)[1])
        self.assertNotIn('clan:', body)
        # A bought title is a tile; one the name only begins like is one too.
        for name, title, shown in (('`%Lady`0 Other', 'Farmboy', True), ('Farmboyish', 'Farmboy', True), ('`^Farm`0boy Other', '`#Farmboy', False), ('Farmboy', 'Farmboy', False), ('Other', '', False)):
            self.put(who, name=name, title=title)
            self.assertEqual([('Title', 'Farmboy')] if shown else [], [fact for fact in facts(honors()) if fact[0] == 'Title'], (name, title))
        # At most a hundred lines of news.
        self.query("INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) WITH RECURSIVE every AS (SELECT 1 AS n UNION ALL SELECT n+1 FROM every WHERE n<130) SELECT CONCAT('Line ',n),'2026-01-02',?,'','news' FROM every", [who])
        self.assertEqual(100, honors().count('<li><span class=\'rz-lately-day\'>'))

    def test_one_s_own_page_and_the_staff_s(self):
        me = self.player('ReadsOwn', bio='Mine.')
        body = self.paper(me, f'bio.php?char={me.acctid}', 'Farmboy ReadsOwn')
        # One button for all of it (maintenance task 98; the gallery's "Edit Your Motto and Links" since task 67, and its menu's "Profile" until then).
        self.assertEqual((['Edit Your Page'], []), acts(body))
        self.assertIn("<a class='button' href='bio.php?op=edit'>Edit Your Page</a>", body)
        self.assertNotIn('op=write', body[body.index('<main'):body.index('</main>')])
        menu = re.search(r'<nav class="rz-nav".*?</nav>', body, re.S)
        self.assertNotIn('motto', plain(menu.group(0) if menu else '').lower())
        self.assertNotIn('Profile', plain(menu.group(0) if menu else ''))
        self.assertNotIn('gallery', ' '.join(self.allowed(me)))
        staff = self.player('ReadsAsStaff', superuser=STAFF)
        self.show(staff, 'village.php')
        body = self.paper(staff, f'bio.php?char={me.acctid}')
        self.assertEqual((['Follow', 'Send Mail'], ['Block Farmboy ReadsOwn', 'Report This Page', 'Edit User']), acts(body))
        self.assertNotIn('user.php?op=edit&userid=' + str(me.acctid), self.allowed(staff))
        # Nobody there: the page of before.
        body = self.paper(me, 'bio.php?char=NobodyIsThis', 'Character has been deleted')
        self.assertIn('This character is already deleted.', said(body))

    def test_what_a_module_prints_and_the_number_it_gives(self):
        me = self.player('ReadsModules')
        who = self.someone('ReadModules', bio='Hello.')
        self.does('speaks', 'counts')
        speaks = lambda hook: f"speaks at <span class='colLtYellow'>{hook}</span>"  # noqa: E731
        posts, honors = (self.paper(me, f'bio.php?char={who}{tab}') for tab in ('', '&tab=honors'))
        for body, order in ((posts, ('biotop', 'bioactions', 'bioinfo', 'bioend')), (honors, ('biotop', 'bioactions', 'bioinfo', 'biostat', 'bioend'))):
            places = [body.index(speaks(hook)) for hook in order]
            self.assertEqual(sorted(places), places)
            self.assertEqual(1, body.count(speaks('bioend')))
            self.assertEqual('The fixture speaks at bioinfo.', person(body)[4])
            # Over the page, among the buttons, after their own words, and at the foot.
            self.assertLess(places[0], body.index("class='rz-profile'"))
            self.assertLess(body.index('Send Mail</a>'), places[1])
            self.assertLess(places[1], body.index("class='rz-profile-line'"))
            self.assertLess(body.index("class='rz-profile-words'"), places[2])
            self.assertLess(body.index("aria-label='This page'"), places[-1])
            self.assertIn("<span class='colLtCyan'>The fixture</span> speaks at", body)
        # What biostat prints is among the Honors: under the numbers and over the news.
        self.assertNotIn(speaks('biostat'), posts)
        self.assertLess(honors.index('</dl>'), honors.index(speaks('biostat')))
        self.assertLess(honors.index(speaks('biostat')), honors.index('Recent Accomplishments'))
        self.assertLess(honors.index('Recent Accomplishments'), honors.index(speaks('bioend')))
        found = facts(honors)
        self.assertEqual(('Fixtures', '3 <of> 4'), found[[label for label, _ in found].index('Resurrections') - 1])

    # The hooks and the addresses, as they were ------------------------------------------------------------------------

    def settled(self, value, names, key=''):
        """A hook's arguments, or an address, without what differs from run to run: the accounts' and the clan's numbers, a time."""
        if isinstance(value, dict):
            return {key: self.settled(part, names, key) for key, part in value.items()}
        if isinstance(value, list):
            return [self.settled(part, names) for part in value]
        if key in ('acctid', 'clanid'):
            return names.get(int(value), value)
        written = re.sub(r'\d{4}-\d\d-\d\d \d\d:\d\d:\d\d', 'TIME', str(value))
        return re.sub(r'(?<![a-z])(char|detail|id|userid|name)(=|%3D)(\d+)\b', lambda found: found.group(1) + found.group(2) + str(names.get(int(found.group(3)), found.group(3))), written)

    def cases(self):
        """What each page ran and allowed, in cases that b1fae45 had too: [(name, hooks, addresses)]."""
        clan = self.clan()
        me = self.player('CaseReader', clanid=clan, clanrank=10, gems=200)
        staff = self.player('CaseStaff', superuser=STAFF)
        maren = self.someone('CaseMaren', online=True, level=12, specialty='DA', sex=1, title='Page', clanid=clan, clanrank=20, dragonkills=2, bestdragonage=14, bio='I hunt at dusk.', hashorse=1)
        plainer = self.someone('CasePlain', level=9, specialty='', race='', age=1)
        applied = self.someone('CaseApplied', clanid=clan, clanrank=0)
        asleep, upstairs = self.victim('CaseAsleep', pvpflag='2000-01-01 00:00:00'), self.victim('CaseUpstairs', location=INN)
        self.news(maren, (0, 'A line.', []))
        self.query('INSERT INTO criersboard (parent,author,notice,postdate) VALUES (0,?,?,NOW())', [maren, 'A notice.'])
        names = {client: name for client, name in ((me.acctid, 'ME'), (staff.acctid, 'STAFF'), (maren, 'MAREN'), (plainer, 'PLAIN'), (applied, 'APPLIED'), (asleep, 'ASLEEP'), (upstairs, 'UPSTAIRS'), (clan, 'CLAN'))}
        found = {}
        def read(name, client, address):
            self.does('trace')
            # A player's page is a paper (maintenance task 98): what is allowed after it is what the page that was left allows, the village.
            if name.startswith('bio'):
                self.put(client.acctid, allowednavs=self.serialized({'village.php': True, 'news.php': True}))
            body = self.paper(client, address) if name.startswith('bio') else self.show(client, address)
            ran = json.loads(base64.b64decode(re.search(r'<!--ran (\S+)-->', body).group(1)))
            found[name] = {'hooks': [[hook, self.settled(args, names)] for hook, args in ran if hook in (*HOOKS, 'bioactions', 'pvpmodifytargets', 'pvpcount', 'pvpwarning')],
                           'allowed': sorted(self.settled(self.allowed(client), names))}
        for name, client, who in (('a member of the clan', me, maren), ('nobody\'s member', me, plainer), ('one who has applied', me, applied), ('oneself', me, me.acctid), ('staff', staff, maren)):
            read('bio, ' + name, client, f'bio.php?char={who}')
        self.setting('allowclans', 0)
        read('bio, clans off', me, f'bio.php?char={maren}')
        self.setting('allowclans', 1)
        read('bio, from the fields', me, f'bio.php?char={maren}&ret=%2Fpvp.php')
        for name, table, one, other in (('follows', 'follows', me.acctid, maren), ('blocks', 'blocks', me.acctid, maren), ('is blocked', 'blocks', maren, me.acctid)):
            columns = {'follows': 'follower,followed,followdate', 'blocks': 'blocker,blocked,blockdate'}[table]
            self.query(f'INSERT INTO criersboard_{table} ({columns}) VALUES (?,?,NOW())', [one, other])
            read('bio, one who ' + name, me, f'bio.php?char={maren}')
            self.query(f'DELETE FROM criersboard_{table}')
        for name, address in (('online', 'list.php'), ('the clan', 'list.php?op=clan'), ('everyone', 'list.php?page=1')):
            read('list, ' + name, me, address)
        read('fields', me, 'pvp.php')
        self.does()
        self.upstairs(me)
        read('inn', me, UPSTAIRS)
        self.put(me.acctid, alive=0, hitpoints=0)
        for name, address in (('bio', f'bio.php?char={maren}'), ('list', 'list.php'), ('fame', 'hof.php')):
            read(name + ', dead', me, address)
        self.put(me.acctid, alive=1, hitpoints=500)
        self.many(120, level='1', age='1', experience='0')
        for page in (1, 2, 3):
            read(f'list, page {page} of 3', me, f'list.php?page={page}')
            read(f'fame, page {page} of 3', me, f'hof.php?op=gems&subop=least&page={page}')
        for case in found.values():
            # A hundred names more are only names.
            case['allowed'] = [link for link in case['allowed'] if not re.fullmatch(r'bio\.php\?char=\d+', link)]
        return found

    def test_the_hooks_and_the_addresses_are_what_they_were(self):
        before, now = json.loads(BEFORE.read_text())['cases'], self.cases()
        self.assertEqual(list(before), list(now))
        self.assertEqual(24, len(now))
        for name, was in before.items():
            found = now[name]
            with self.subTest(case=name):
                if name.startswith('bio'):
                    # The page is a paper: it allows nothing, whoever reads it, and takes nothing away. Until then it allowed its clan, its account, the board's four
                    # presses, the player's own page and its own way out.
                    self.assertNotEqual([], was['allowed'])
                    self.assertEqual(['news.php', 'village.php'], found['allowed'])
                else:
                    # A name leads to a player's page with nothing allowed for it: one link fewer a player than b1fae45 had, one's own among them.
                    self.assertEqual([], [link for link in found['allowed'] if link.startswith('bio.php')])
                    was['allowed'] = [link for link in was['allowed'] if not link.startswith('bio.php')]
                # The one hook more stands after bioinfo; every other runs as often, in its place, with the same.
                # What they are told of the way back, which the page's hooks were given as return_link, is where it leads now: the game.
                for hook, args in was['hooks']:
                    if name.startswith('bio') and isinstance(args, dict) and 'return_link' in args:
                        args['return_link'] = 'badnav.php'
                self.assertEqual([hook for hook in was['hooks'] if hook[0] != 'pvpmodifytargets'], [hook for hook in found['hooks'] if hook[0] not in ('bioactions', 'pvpmodifytargets')])
                order = [hook for hook, _ in found['hooks']]
                if name.startswith('bio'):
                    self.assertEqual(1, order.count('bioactions'))
                    self.assertEqual(['bioinfo', 'bioactions', 'bioend'], order[order.index('bioinfo'):order.index('bioinfo') + 3])
                    self.assertEqual(dict(found['hooks'])['bioend'], dict(found['hooks'])['bioactions'])
                # The player fight's rows have the race besides.
                rowsthen, rowsnow = ([args for hook, args in case['hooks'] if hook == 'pvpmodifytargets'] for case in (was, found))
                self.assertEqual(rowsthen, [[{key: value for key, value in row.items() if key != 'race'} for row in found_rows] for found_rows in rowsnow])
                if name.startswith('bio'):
                    continue
                # What the page allows: of a list's pages the first and those a step away.
                more, less = set(found['allowed']) - set(was['allowed']), set(was['allowed']) - set(found['allowed'])
                if name == 'list, dead':
                    # The warriors lead the dead back to the Shades they came from (maintenance task 62; until then the graveyard).
                    self.assertEqual(({'shades.php'}, {'graveyard.php'}), (more, less))
                    continue
                if name == 'inn':
                    # The bartender's list leads back to him, its one way out (maintenance task 61; until then to the inn and the village).
                    self.assertEqual(({'inn.php?op=bartender'}, {'inn.php', 'village.php'}), (more, less))
                    continue
                self.assertEqual(set(), more)
                listed = re.fullmatch(r'(list|fame), page (\d) of 3', name)
                address = {'list': 'list.php?', 'fame': 'hof.php?op=gems&subop=least&'}[listed.group(1)] if listed else ''
                self.assertEqual({f'{address}page={page}' for page in (2, 3) if abs(int(listed.group(2)) - page) != 1} if listed else set(), less)

    def test_the_kept_page_and_the_allowed_links_tell_nobody_whom_a_player_follows_or_blocks(self):
        me = self.player('KeepsQuiet')
        who = self.someone('KeptQuiet')
        self.show(me, 'village.php')
        left = lambda: (self.query('SELECT output FROM accounts_output WHERE acctid=?', [me.acctid]), self.row(me)['allowednavs'], self.row(me)['restorepage'])  # noqa: E731
        before = left()
        shown, seen = {}, {}
        # The page's own follows and blocks, which are the core's since maintenance task 95, and with the board on its own besides.
        tables = {'account_follows': ('follower', 'followed', 'followdate'), 'account_blocks': ('blocker', 'blocked', 'blockdate'), 'criersboard_follows': ('follower', 'followed', 'followdate'), 'criersboard_blocks': ('blocker', 'blocked', 'blockdate')}
        for board in (0, 1):
            self.query("UPDATE modules SET active=? WHERE modulename='criersboard'", [board])
            for name, table in (('neither', None), ('follows', 'follows'), ('blocks', 'blocks'), ('is blocked', 'blocks')):
                for at in () if table is None else ('account_', 'criersboard_')[:board + 1]:
                    self.query(f'INSERT INTO {at}{table} (' + ','.join(tables[at + table]) + ') VALUES (?,?,NOW())', [who, me.acctid] if name == 'is blocked' else [me.acctid, who])
                answer = me.request(f'bio.php?char={who}')
                self.assertEqual('no-store', answer[1]['Cache-Control'])
                body = self.page(answer, 200)
                shown[name, board] = acts(body)
                seen[name, board] = re.sub(r'[0-9a-f]{32,}|c=\d+-\d+', '', body[body.index('<main'):body.index('</main>')])
                # Nothing of it is kept: the page that was left is as it was, byte for byte.
                self.assertEqual(before, left(), (name, board))
                for at in () if table is None else ('account_', 'criersboard_')[:board + 1]:
                    self.query(f'DELETE FROM {at}{table}')
        called, report = 'Farmboy KeptQuiet', 'Report This Page'
        for board in (0, 1):
            self.assertEqual({'neither': (['Follow', 'Send Mail'], [f'Block {called}', report]), 'follows': (['Unfollow', 'Send Mail'], [f'Block {called}', report]), 'blocks': (['Send Mail'], [report]), 'is blocked': (['Follow', 'Send Mail'], [f'Block {called}', report])},
                             {name: found for (name, on), found in shown.items() if on == board})
        # One who is blocked sees the page of one who is not.
        self.assertEqual(seen['neither', 0], seen['is blocked', 0])
        self.query('DELETE FROM account_follows')

    def test_follow_and_block_work_from_the_page(self):
        """The page's own, the core's; the board's, whose forms lead into the game, are pressed on the board since the page is a paper."""
        me = self.player('Follower')
        who = self.someone('Followed')
        def press(what):
            body = self.paper(me, f'bio.php?char={who}')
            hidden = dict(re.findall(r"""<input type=['"]hidden['"] name=['"]([^'"]+)['"] value=['"]([^'"]*)['"]""", re.search(r"(?s)<form id='rz-press-__page__'.*?</form>", body)[0]))
            self.assertIn(f"value='{what}:{who}'", body)
            status, headers, _ = me.request('bio.php', {**hidden, 'press': f'{what}:{who}'})
            self.assertEqual((303, f'bio.php?char={who}#rz-feed-at'), (status, headers['Location']))
            return self.paper(me, f'bio.php?char={who}')
        press('follow')
        self.assertEqual(1, len(self.query('SELECT * FROM account_follows WHERE follower=? AND followed=?', [me.acctid, who])))
        body = press('block')
        self.assertEqual((0, 1), tuple(len(self.query(f'SELECT * FROM account_{table}')) for table in ('follows', 'blocks')))
        self.assertIn('You blocked this player.', said(body))
        self.query('DELETE FROM account_blocks')

    def test_a_board_installed_before_its_hook_prints_what_any_board_does(self):
        """Such a board printed its buttons at the foot, in bioend. They lead into the game, so a paper leaves them out there as among the buttons; what it says stays."""
        me = self.player('OlderBoard')
        who = self.someone('OlderBoardToo')
        newer = self.paper(me, f'bio.php?char={who}')
        kept = self.query("SELECT * FROM module_hooks WHERE modulename='criersboard' AND location='bioactions'")
        self.query("DELETE FROM module_hooks WHERE modulename='criersboard' AND location='bioactions'")
        try:
            older = self.paper(me, f'bio.php?char={who}')
        finally:
            for row in kept:
                self.query('INSERT INTO module_hooks (' + ','.join(f'`{key}`' for key in row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))
        for body in (newer, older):
            self.assertEqual(['Follow', 'Send Mail'], acts(body)[0])
            self.assertIn('Notices on the Crier', body)
            self.assertIn('Following 0, Followers 0', said(body))
            self.assertNotIn("aria-label='Follow Farmboy OlderBoardToo'", body)
            self.assertNotIn(BOARD, body[body.index('<main'):body.index('</main>')])

    # The frame -------------------------------------------------------------------------------------------------------

    def frame(self, body):
        """The portraits of the panel, the phone's header and the strip, and the two short lines."""
        return ([re.search(r'<img class="' + part + r'" src="assets/portraits/([^"?]+)\.svg', body).group(1) for part in ('rz-statportrait', 'rz-phonehead-img', 'rz-strip-img')],
                plain(re.search(r'<[^>]*class="rz-phonehead-sub"[^>]*>(.*?)</', body, re.S).group(1)), plain(re.search(r'<[^>]*class="rz-strip-level"[^>]*>(.*?)</', body, re.S).group(1)))

    def test_the_frame_shows_the_player_s_own_portrait(self):
        me = self.player('FramesIt', gold=1234567)
        self.assertEqual((['race/human'] * 3, 'Level 8 Human · 10 turns · 1,234,567 gold', 'Level 8 Human'), self.frame(self.show(me, 'news.php')))
        self.owns(me.acctid, 'c:285')
        body = self.show(me, 'news.php')
        self.assertEqual(['creature/285'] * 3, self.frame(body)[0])
        # A figure too long for its tile is made to fit it (maintenance task 63).
        self.assertRegex(body, r'<span class="rz-stattile-value"><span class="rz-tileword rz-tileword-9">1,234,567</span></span>')
        self.does('gilds')
        self.assertRegex(self.show(me, 'news.php'), r'<span class="rz-stattile-value">a purse of 12345</span>')
        self.does()
        self.put(me.acctid, alive=0, hitpoints=0)
        self.assertEqual(['creature/285'] * 3, self.frame(self.show(me, 'shades.php'))[0])

    def test_before_a_race_is_chosen(self):
        me = self.player('NotYetBorn')
        self.put(me.acctid, race='', level=1)
        found = self.frame(self.newborn(me))
        self.assertEqual((['race/unknown'] * 3, 'Level 1 · 10 turns · 100 gold', 'Level 1'), found)

    def newborn(self, me):
        """A page such a player sees: the new day's choice of a race."""
        self.allow(me.acctid, 'newday.php')
        return self.page(me.request('newday.php'), 200)

    def test_playing_now_has_the_names_own_colors(self):
        self.put(self.someone('PlaysNow', online=True, level=9), name='`%Lady`0 <Plays>')
        self.someone('PlaysToo', online=True)
        for address in ('home.php', 'about.php', 'list.php'):
            body = self.page(Client(self.port).request(address), 200)
            self.assertIn("<ul class=\"rz-playing-names\"><li><span class='colLtMagenta'>Lady</span> &lt;Plays&gt;</li><li>Farmboy PlaysToo</li></ul>", body)

    # A host's own template, and the safe frame ------------------------------------------------------------------------

    def whole(self, login):
        """The four pages, the bartender's list and a refusal, whole on whatever template is there."""
        me = self.player(login, playerfights=3, gems=200)
        who = self.victim(login + 'Foe')
        body = self.paper(me, f'bio.php?char={who}', f'Farmboy {login}Foe')
        self.assertEqual((['Follow', 'Send Mail'], [f'Block Farmboy {login}Foe', 'Report This Page']), acts(body))
        self.assertEqual(7, len(facts(self.paper(me, f'bio.php?char={who}&tab=honors'))))
        body = self.show(me, 'list.php?page=1', 'List Warriors')
        self.assertEqual(2, len(rows(body)))
        self.assertEqual(2, len(views(body)))
        self.assertEqual(2, len(rows(self.show(me, 'hof.php?op=charm', 'Hall of Fame'))))
        body = self.show(me, 'pvp.php', 'Slay Other Players')
        self.assertIn(FIELDS_LINE, said(body))
        request = self.form(body, f'pvp.php?act=attack&name={who}')
        self.put(who, alive=0)
        self.assertIn(REASONS['dead'], said(self.page(me.request(*request), 409, 'PvP Combat!')))
        visitor = self.page(Client(self.port).request('list.php'), 200, 'List Warriors')
        self.assertIn('Login Screen', visitor)
        self.assertEqual(1, len(rows(visitor)))
        for page in (body, visitor):
            self.assertIn('</footer>', page)
        return body

    def test_a_template_from_before_the_player_s_frame(self):
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster|strip|wayout', 48):
            self.whole('OlderFrame')

    def test_the_safe_frame(self):
        with self.template('<!--!header--><html><!--!footer--></html>'):
            self.assertIn('rz-safe-frame', self.whole('SafeFrame'))
        self.assertIn('refused', self.error_log.read_text())
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
