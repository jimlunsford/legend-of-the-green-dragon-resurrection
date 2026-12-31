"""The clans' pages (maintenance task 68; docs/UI-DESIGN-SPEC.md, "The clan halls" and the pages after it), played over HTTP
as players play them.

- The lobby of a player in no clan and of one who asked; asking to join, and taking it back.
- Starting a clan: the cost beside what the player has, every refusal with what was typed still there, the fees, a write
  that fails halfway, and the new clan's hall under the answer.
- The hall, the members, the clan's words, the clans and one clan.
- Who may do what to whom, read from pressing each; the letters; leaving, for each kind of member.
- A module's hooks and a host's own ranks, names in colors, a host's older template and the safe frame.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A module of this file's stands for a
host's: it speaks and links in the lobby and the hall, hides a clan from the applications, names the ranks, refuses a name
and records every hook of these pages with what it got.
"""
import html
import json
import re
import threading
import time
import unittest
from html.parser import HTMLParser

import test_fight_page_http as fights
import test_village_page_http as village

ROOT = fights.ROOT
said, plain = fights.said, fights.plain
FIXTURE = 'resurrectionclanfixture'
NOBODY = 4294961  # nobody's account
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Clan Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_does($what){return in_array($what, explode(' ', (string)getsetting('fixture_clan_does', '')), true);}
function NAME_dohook($hook,$args){
	if (NAME_does('record')) debuglog('fxc:'.$hook.' '.json_encode($args, JSON_INVALID_UTF8_SUBSTITUTE));
	if ($hook==='clan-enter' && NAME_does('enter')) { output('`2The fixture speaks in the lobby.`0`n'); addnav('Fixture Desk','runmodule.php?module=NAME'); }
	if ($hook==='clanhall' && NAME_does('hall')) { output('`2The fixture speaks in the hall.`0`n'); addnav('Fixture Trophies','runmodule.php?module=NAME'); }
	if ($hook==='clanranks' && NAME_does('ranks')) { $args['ranks'][CLAN_MEMBER]='`%Sworn`0'; $args['ranks'][CLAN_OFFICER]='`$Warden`0'; $args['ranks'][CLAN_LEADER]='`@Ealdor'; }
	if ($hook==='clanranks' && NAME_does('ownrank') && (int)$args['clanid']===(int)getsetting('fixture_clan_own', '0')) $args['ranks'][25]='`&Steward`0';
	if ($hook==='clan-applymember' && NAME_does('hides') && $args['clanname']===getsetting('fixture_clan_hidden','')) { output('`2%s wants no one new.`0`n', $args['clanname']); $args['handled']=true; }
	if ($hook==='process-createclan' && NAME_does('blocks')) { $args['blocked']=true; $args['blockmsg']='`4The fixture refuses that name.`0'; }
	if ($hook==='clan-setrank' && NAME_does('takes')) $args['handled']=true;
	// What is written of a player goes with their character, this doesn't.
	if ($hook==='clan-delete' && NAME_does('ends')) savesetting('fixture_clan_ended', getsetting('fixture_clan_ended','').$args['clanid'].' ');
	return $args;
}
function NAME_run(){ page_header('Fixture'); output('Fixture page.'); addnav('Return to the village','village.php'); page_footer(); }
"""
HOOKS = ['clan-enter', 'clanhall', 'clanranks', 'clan-applymember', 'clan-setrank', 'clan-withdraw', 'clan-delete', 'process-createclan', 'collapse{', '}collapse', 'villagenav']
APPLICANT, MEMBER, OFFICER, LEADER, FOUNDER = 0, 10, 20, 30, 31
EXPIRED = 'That action has expired. Nothing was changed.'
CHANGED = 'Your clan situation changed. Return to the clan halls and try again.'
MINUS = '\u2212'
BLOCKED = 4294967295
LEVERS = "Having pressed the secret levers and turned the secret knobs on the lock of the door to your clan's hall, you gain entrance and chat with your clan mates."
LOBBY = ['You stand in the center of a great marble lobby filled with pillars.',
         'All around the walls of the lobby are various doors which lead to various clan halls.',
         'The doors each possess a variety of intricate mechanisms which are obviously elaborate locks designed to be opened only by those who have been educated on how to operate them.',
         'Nearby, you watch another warrior glance about nervously to make sure no one is watching before touching various levers and knobs on the door.',
         'With a large metallic "Chunk" the lock on the door disengages, and the door swings silently open, admitting the warrior before slamming shut.',
         'In the center of the lobby sits a highly polished desk, behind which sits Karissa, the clan registrar.',
         'She can take your filing for a new clan, or accept your application to an existing clan.']
NOCLAN = 'You are not a member of any clan.'
LEAD = "You're not in a clan. Ask to join one, or start your own."
GUMPTION = ['You ask Karissa for a clan membership application form.',
            'She stares at you blankly for a few moments, then says, "Sorry pal, no one has had enough gumption to start up a clan yet. Maybe that should be you, eh?"']
ACCEPTS = ['Karissa accepts your application, files it in her out box, and folds her hands on the desk, staring at you.',
           "You stand there staring blankly back at her for a few minutes before she suggests that perhaps you'd like to take a seat in the waiting area."]
PENDING = ["You approach Karissa who smiles at you, but lets you know that your application to %s hasn't yet been accepted.", "Perhaps you'd like to take a seat in the waiting area, she suggests."]
TOOK = ["You tell Karissa that you're no longer interested in joining %s.",
        'She reaches into her desk, withdraws your application, and tears it up. "You wouldn\'t have been happy there anyhow, I don\'t think," as she tosses the shreds in her trash can.']
APPLY_SUBJECT = '`@Clan App: `&%s`0'
WITHDRAW_SUBJECT = '`$Clan Withdraw: `&%s`0'
GONE_LETTER = ['The Clan Is Gone', 'The last member of %s has left, and the clan is gone. You can ask another clan, or start your own.']
EMPTY_LETTER = ['The Clan Is Gone', '%s has no members any more, and the clan is gone. You can ask another clan, or start your own.']
ACCEPTED_LETTER = ["You're In", "%s has let you into %s. Your clan's hall is open to you."]
TURNED_LETTER = ['Not This Time', '%s looked at your application to %s and said no. You can ask another clan, or start your own.']
OUT_LETTER = ['Out of the Clan', '%s has taken you out of %s. To come back you have to ask again.']


# The page as a tree ---------------------------------------------------------------------------------------------------

class Node:
    def __init__(self, tag, attrs, parent=None):
        self.tag, self.attrs, self.parent, self.children = tag, attrs, parent, []

    @property
    def classes(self):
        return (self.attrs.get('class') or '').split()

    def raw(self):
        # A gap before a block of its own; a colored part of a word stays part of it.
        return ''.join(child if isinstance(child, str) else (' ' if child.tag in ('br', 'small', 'p', 'li') or child.tag == 'span' and not any(c.startswith('col') for c in child.classes) else '') + child.raw()
                       for child in self.children)

    def text(self):
        return re.sub(r'\s+', ' ', self.raw()).strip()

    def find(self, tag=None, cls=None, **attrs):
        found = []
        for child in self.children:
            if isinstance(child, str):
                continue
            if (tag is None or child.tag == tag) and (cls is None or cls in child.classes) and all(child.attrs.get(k.rstrip('_')) == v for k, v in attrs.items()):
                found.append(child)
            found += child.find(tag, cls, **attrs)
        return found

    def one(self, tag=None, cls=None, **attrs):
        found = self.find(tag, cls, **attrs)
        return found[0] if found else None


class Tree(HTMLParser):
    VOID = {'br', 'img', 'input', 'meta', 'link', 'hr', 'source'}

    def __init__(self, markup):
        super().__init__()
        self.root = self.at = Node('root', {})
        self.feed(markup)

    def handle_starttag(self, tag, attrs):
        node = Node(tag, {k: (v if v is not None else '') for k, v in attrs}, self.at)
        self.at.children.append(node)
        if tag not in self.VOID:
            self.at = node

    def handle_endtag(self, tag):
        node = self.at
        while node is not None and node.tag != tag:
            node = node.parent
        if node is not None and node.parent is not None:
            self.at = node.parent

    def handle_data(self, data):
        self.at.children.append(data)


def main_of(body):
    return Tree(body[body.index('<main'):body.index('</main>') + 7]).root


def content(body):
    """The page's story card, as a tree."""
    return main_of(body).one('div', 'rz-content')


def lead(body):
    found = main_of(body).one('p', 'rz-lead')
    return None if found is None else found.text()


def blocks(body, cls):
    return [node.text() for node in main_of(body).find(None, cls)]


def rows(body):
    """Each row: its banner (a clan's), its name, the chip, the line, "You", the buttons' (words, label)."""
    found = []
    for li in main_of(body).find('li', 'rz-who'):
        name = li.one('span', 'rz-who-name')
        link = li.one('a', 'rz-who-text')
        chip = name.one('span', 'rz-chip')
        banner = li.one('span', 'rz-banner')
        small = li.one('small')
        you = li.one('span', 'rz-you')
        found.append({'banner': None if banner is None else banner.text(), 'name': name.one('b').text(), 'chip': None if chip is None else chip.text(),
                      'line': None if small is None else small.text(), 'link': None if link is None else link.attrs.get('href'),
                      'you': None if you is None else you.text(), 'buttons': [(button.text(), button.attrs.get('aria-label')) for button in li.find('button')],
                      'manage': None if li.one('details') is None else li.one('summary').attrs.get('aria-label'), 'node': li})
    return found


def links(body):
    """The page's quiet links: (words, address)."""
    found = []
    for ul in main_of(body).find('ul', 'rz-clanlinks'):
        for li in ul.find('li'):
            a = li.one('a')
            found.append((a.text(), a.attrs.get('href')) if a is not None else (li.one('button').text(), None))
    return found


def answer(body):
    found = main_of(body).one('section', 'rz-answer')
    if found is None:
        return None
    gains = [(li.one('img').attrs['src'].split('/')[-1].split('.')[0], li.one('b', 'rz-gain-number').text(), li.one('span', 'rz-gain-words').text()) for li in found.find('li')]
    return (found.one('h2').text(), [node.text() for node in found.children if not isinstance(node, str) and node.tag in ('p', 'div')], gains)


def menu(body):
    found = re.search(r'<nav class="rz-nav"[^>]*>(.*?)</nav>', body, re.S)
    if found is None:
        return []
    return [plain(re.sub(r'<span class="rz-key"[^>]*>[^<]*</span>', '', item)) for item in re.findall(r'<(?:a|button)\b[^>]*>(.*?)</(?:a|button)>', found[1], re.S)]


def wayout(body):
    found = re.search(r'<(?:a|form)[^>]*class="(?:rz-wayout|rz-navpress rz-wayout-press)"[^>]*>.*?<span class="rz-wayout-label">(.*?)</span>', body, re.S)
    href = re.search(r'<a class="rz-wayout" href="([^"]+)"', body)
    return (None if found is None else plain(found[1]), None if href is None else re.sub(r'[?&]c=[0-9-]+\Z', '', html.unescape(href[1])))


def done(body):
    return [plain(found) for found in re.findall(r'<p class="rz-donenote" role="status">(.*?)</p>', body, re.S)]


def forms(body):
    """Each form that posts: (address, hidden fields, buttons' (name, value))."""
    found = []
    for form in Tree(body).root.find('form'):
        if form.attrs.get('method', '').upper() != 'POST':
            continue
        hidden = {i.attrs['name']: i.attrs.get('value', '') for i in form.find('input', type='hidden')}
        buttons = [(b.attrs.get('name'), b.attrs.get('value')) for b in form.find('button')]
        found.append((form.attrs.get('action', ''), hidden, buttons))
    return found


class ClanPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page',
                  'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    template = village.VillagePageHttpTests.__dict__['template']
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.host = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.host.open('x') as out:
            out.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in HOOKS:
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,50,'')", [FIXTURE, hook, FIXTURE + '_dohook'])

    @classmethod
    def tearDownClass(cls):
        try:
            cls.host.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [FIXTURE])
        self.kept_clans = [int(row['clanid']) for row in self.query('SELECT clanid FROM clans')]
        # The fixtures' clans and nobody else's: a clan left by another file would change every list.
        self.kept_members = self.query('SELECT acctid,clanid,clanrank,clanjoindate FROM accounts WHERE clanid>0')
        self.query('UPDATE accounts SET clanid=0,clanrank=0,clanjoindate=NULL WHERE clanid>0')
        self.kept_rows = self.query('SELECT * FROM clans')
        self.query('DELETE FROM clans')
        for name, value in (('allowclans', 1), ('goldtostartclan', 10000), ('gemstostartclan', 15), ('villagename', 'Degolburg'), ('villagechance', 0),
                            ('LOGINTIMEOUT', 900), ('clanregistrar', '`%Karissa'), ('fixture_clan_does', ''), ('fixture_clan_hidden', ''), ('fixture_clan_own', '0'), ('fixture_clan_ended', '')):
            self.setting(name, value)
        # A letter the staff sent under a name stands in the mail through every test here, to nobody's account (maintenance task
        # 88's follow-up): MySQL refuses an UPDATE or a DELETE that compares its sender with a number, and MariaDB does not.
        self.query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen) VALUES (?,?,?,?,NOW(),0)', ['`^Ramius', NOBODY, 'Under a name', 'Some words.'])

    def tearDown(self):
        under = self.query('SELECT msgfrom FROM mail WHERE msgto=?', [NOBODY])
        self.query('DELETE FROM mail WHERE msgto=?', [NOBODY])
        with self.subTest('the letter under a name still stands in the mail'):
            self.assertEqual([{'msgfrom': '`^Ramius'}], under)
        ids = ','.join(str(i) for i in self.made) or '0'
        self.query(f'DELETE FROM commentary WHERE author IN ({ids})')
        self.query('DELETE FROM clans')
        for row in self.kept_rows:
            self.query('INSERT INTO clans (' + ','.join('`' + k + '`' for k in row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))
        for row in self.kept_members:
            self.query('UPDATE accounts SET clanid=?,clanrank=?,clanjoindate=? WHERE acctid=?', [row['clanid'], row['clanrank'], row['clanjoindate'], row['acctid']])
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def clan(self, name='Order of the Ember', short='EMBER', motd='', desc='', motdauthor=0, descauthor=0, say=''):
        self.query('INSERT INTO clans (clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (?,?,?,?,?,?,?)', [name, short, motd, desc, motdauthor, descauthor, say])
        return int(self.query('SELECT clanid FROM clans WHERE clanshort=?', [short])[0]['clanid'])

    def mate(self, login, clan, rank, joined=5, name=None, kills=0, level=8, **fields):
        """A clan's player who does not sign in, last on three days ago."""
        acctid = self.account(login)
        self.put(acctid, name=name or 'Farmboy ' + login, clanid=clan, clanrank=rank, dragonkills=kills, level=level, race='Human',
                 clanjoindate=None if joined is None else time.strftime('%Y-%m-%d 12:00:00', time.gmtime(time.time() - joined * 86400)),
                 laston=time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(time.time() - 3 * 86400)), loggedin=0, **fields)
        return acctid

    def joined(self, days):
        return time.strftime('%Y-%m-%d', time.gmtime(time.time() - days * 86400))

    def hero(self, login, clan=0, rank=APPLICANT, joined=1, **fields):
        """A signed-in player, level 8, with the clan and rank given."""
        values = dict(level=8, gold=100, gems=0, hitpoints=73, maxhitpoints=96, turns=60, title='', ctitle='', sex=0, dragonkills=0, superuser=0)
        values.update(fields)
        values.setdefault('name', 'Yeoman ' + login)
        # Dragon kills after the sign-in, whose first page would ask for their points.
        kills = values.pop('dragonkills')
        client = self.player(login, **values)
        self.put(client.acctid, dragonkills=kills)
        self.put(client.acctid, clanid=clan, clanrank=rank,
                 clanjoindate=None if clan == 0 else time.strftime('%Y-%m-%d 12:00:00', time.gmtime(time.time() - joined * 86400)))
        return client

    def get(self, client, address, title=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, title)

    def post(self, client, request, status=200, title=None, **more):
        address, fields = request
        return self.page(client.request(address, {**fields, **more}), status, title)

    def form(self, body, address, name=None, value=None):
        """The request of the page's one form that posts to `address` (with its button `name`=`value` if given)."""
        found = [(action, dict(hidden), buttons) for action, hidden, buttons in forms(body)
                 if action.split('#')[0] == address and (name is None or (name, value) in buttons)]
        self.assertEqual(1, len(found), f'{address} {name} {value}: {said(body)[:900]}')
        action, hidden, _ = found[0]
        if name is not None:
            hidden[name] = value
        return action.split('#')[0], hidden

    def question(self, body):
        """The server's question: (heading, the thing, its lines, the button's words, the request its answer makes, Cancel)."""
        section = Tree(body).root.one('section', 'rz-staff-question')
        self.assertIsNotNone(section, said(body)[:900])
        form = section.one('form')
        hidden = {i.attrs['name']: i.attrs.get('value', '') for i in form.find('input', type='hidden')}
        lines = [p.text() for p in section.find('p') if 'rz-ask-name' not in p.classes]
        return (section.one('h2').text(), section.one('p', 'rz-ask-name').text(), lines, form.one('button').text(), (form.attrs['action'], hidden),
                form.one('a', 'button').attrs['href'])

    def account_row(self, acctid):
        return self.query('SELECT clanid,clanrank,clanjoindate,gold,gems FROM accounts WHERE acctid=?', [acctid])[0]

    def clanstate(self, acctid):
        row = self.account_row(acctid)
        return int(row['clanid']), int(row['clanrank'])

    def clans(self):
        return self.query('SELECT clanid,clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay FROM clans ORDER BY clanid')

    def letters(self, acctid):
        """The letters a player got: (subject, body) as their arrays, oldest first."""
        return [(self.read(row['subject']), self.read(row['body'])) for row in self.query('SELECT subject,body FROM mail WHERE msgto=? AND msgfrom=0 ORDER BY messageid', [acctid])]

    def debug(self, client):
        return [row['message'] for row in self.query("SELECT message FROM debuglog WHERE actor=? AND message NOT LIKE 'fxc:%' ORDER BY id", [client.acctid])]

    def hooks(self, client):
        found = []
        for row in self.query("SELECT message FROM debuglog WHERE actor=? AND message LIKE 'fxc:%' ORDER BY id", [client.acctid]):
            name, args = row['message'][4:].split(' ', 1)
            found.append((name, json.loads(args)))
        self.query("DELETE FROM debuglog WHERE actor=? AND message LIKE 'fxc:%'", [client.acctid])
        return found

    def state(self):
        """What a refused or repeated press must leave: the clans, every clan column of every player, the letters and the log."""
        return (self.clans(), self.query('SELECT acctid,clanid,clanrank,clanjoindate,gold,gems FROM accounts ORDER BY acctid'),
                self.query('SELECT msgto,msgfrom,subject,body FROM mail ORDER BY messageid'),
                self.query("SELECT actor,target,message FROM debuglog WHERE message NOT LIKE 'fxc:%' ORDER BY id"))

    def together(self, client, request):
        found = []
        threads = [threading.Thread(target=lambda: found.append(client.request(*request))) for _ in range(2)]
        for thread in threads:
            thread.start()
        for thread in threads:
            thread.join(timeout=60)
        return sorted(found, key=lambda answer: answer[0])

    def refusals(self, client, request, other, address):
        """The press as a GET, without its token, with a bad token and by another player: nothing changes."""
        before = self.state()
        self.get(client, address)
        self.assertEqual(before, self.state(), 'a GET')
        self.allow(client.acctid, request[0])
        self.assertEqual(403, client.request(request[0], {k: v for k, v in request[1].items() if k != 'csrf_token'})[0])
        self.allow(client.acctid, request[0])
        self.assertEqual(403, client.request(request[0], {**request[1], 'csrf_token': '0' * 64})[0])
        self.allow(other.acctid, request[0])
        self.assertIn(other.request(*request)[0], (403, 409))
        self.assertEqual(before, self.state(), 'a press that was not theirs')

    # The lobby ------------------------------------------------------------------------------------------------------

    def test_the_lobby_for_a_player_in_no_clan(self):
        ember = self.clan()
        watch = self.clan('The Long Watch', 'WATCH')
        self.mate('LobbyOne', ember, LEADER, kills=4)
        self.mate('LobbyTwo', ember, MEMBER, kills=2)
        self.mate('LobbyThree', ember, MEMBER, kills=1)
        self.mate('LobbyFour', ember, OFFICER)
        self.mate('LobbyAsker', ember, APPLICANT, kills=40)
        self.mate('LobbyWatch', watch, LEADER, kills=1)
        empty = self.clan('Nobody Here', 'NONE')
        self.mate('LobbyOnly', empty, APPLICANT)
        me = self.hero('LobbyMe')
        body = self.get(me, 'clan.php', 'Clan Halls')
        self.assertEqual(('Degolburg', 'village.php'), wayout(body))
        self.assertEqual([], menu(body))
        self.assertEqual(LEAD, lead(body))
        self.assertEqual([('EMBER', 'Order of the Ember', '4 members, 7 dragon kills', f'clan.php?detail={ember}', [('Ask to Join', 'Ask to Join, Order of the Ember')]),
                          ('WATCH', 'The Long Watch', '1 member, 1 dragon kill', f'clan.php?detail={watch}', [('Ask to Join', 'Ask to Join, The Long Watch')])],
                         [(r['banner'], r['name'], r['line'], r['link'], r['buttons']) for r in rows(body)])
        # One token for the page.
        asks = [(action, hidden['action_token']) for action, hidden, _ in forms(body) if 'op=apply' in action]
        self.assertEqual([f'clan.php?op=apply&to={ember}', f'clan.php?op=apply&to={watch}'], [a for a, _ in asks])
        self.assertEqual(1, len({token for _, token in asks}))
        self.assertEqual([('Start a Clan', 'clan.php?op=new'), ('The Waiting Area', 'clan.php?op=waiting')], links(body))
        self.assertEqual([' '.join(LOBBY), NOCLAN], blocks(body, 'rz-shop-story'))
        self.assertLess(body.index('rz-clanlinks'), body.index('great marble lobby'))
        # No dragon kills at all is said in words.
        self.put_kills = self.query('UPDATE accounts SET dragonkills=0 WHERE clanid=?', [watch])
        self.assertEqual('1 member, no dragon kills', rows(self.get(me, 'clan.php'))[1]['line'])
        # op=apply opened by its address shows this page, and so does a clan's offered address; a refused one is refused.
        for address in ('clan.php?op=apply', f'clan.php?op=apply&to={ember}', 'clan.php?op=withdraw'):
            body = self.get(me, address, 'Clan Halls')
            self.assertEqual(LEAD, lead(body), address)
        for target in (empty, 999999):
            self.get(me, f'clan.php?op=apply&to={target}', status=409)
        self.get(me, 'clan.php?op=apply&to=x', status=400)
        self.assertEqual((0, APPLICANT), self.clanstate(me.acctid))

    def test_with_no_clan_at_all_the_registrar_says_so_and_start_is_gold(self):
        me = self.hero('NoneMe')
        body = self.get(me, 'clan.php', 'Clan Halls')
        self.assertEqual([], rows(body))
        self.assertEqual([' '.join(GUMPTION)], blocks(body, 'rz-clansaid'))
        start = main_of(body).one('p', 'rz-clanstart').one('a')
        self.assertEqual(('Start a Clan', 'clan.php?op=new', True), (start.text(), start.attrs['href'], 'rz-button-primary' in start.classes))
        self.assertEqual([('The Waiting Area', 'clan.php?op=waiting')], links(body))
        self.assertEqual([], [a for a, _, _ in forms(body)])
        body = self.get(me, 'clan.php?op=list', 'The Clans')
        self.assertEqual([('Clan Halls', 'clan.php')], [wayout(body)])
        self.assertEqual(['You ask Karissa for the clan listings. She stares at you blankly for a few moments, then says, "Sorry pal, no one has had enough gumption to start up a clan yet. Maybe that should be you, eh?"'],
                         blocks(body, 'rz-clansaid'))
        self.assertIn('rz-button-primary', main_of(body).one('p', 'rz-clanstart').one('a').classes)

    def test_a_module_hides_a_clan_and_its_row_stays_without_the_button(self):
        ember = self.clan()
        watch = self.clan('The Long Watch', 'WATCH')
        self.mate('HideOne', ember, LEADER)
        self.mate('HideTwo', watch, LEADER)
        me = self.hero('HideMe')
        self.setting('fixture_clan_does', 'hides record enter')
        self.setting('fixture_clan_hidden', 'The Long Watch')
        for address, title in (('clan.php', 'Clan Halls'), ('clan.php?op=list', 'The Clans')):
            with self.subTest(address):
                body = self.get(me, address, title)
                found = {r['name']: r['buttons'] for r in rows(body)}
                self.assertEqual({'Order of the Ember': [('Ask to Join', 'Ask to Join, Order of the Ember')], 'The Long Watch': []}, found)
                self.assertIn('The Long Watch wants no one new.', said(body))
                asked = [args for name, args in self.hooks(me) if name == 'clan-applymember']
                self.assertEqual({(str(ember), 'Order of the Ember', '1'), (str(watch), 'The Long Watch', '1')}, {(str(a['clanid']), a['clanname'], str(a['c'])) for a in asked})
                self.assertEqual(['clanid', 'clanname', 'c'], list(asked[0]))
        self.assertIn('Fixture Desk', menu(self.get(me, 'clan.php')))
        self.assertIn('The fixture speaks in the lobby.', said(self.get(me, 'clan.php')))
        body = self.get(me, f'clan.php?detail={watch}', 'The Long Watch')
        self.assertEqual([], [a for a, _, _ in forms(body)])
        self.get(me, f'clan.php?op=apply&to={watch}', status=409)

    # Asking and taking it back --------------------------------------------------------------------------------------

    def test_ask_to_join_is_one_press_and_taking_it_back_is_one_press(self):
        desc = 'We keep the fires lit.'
        ember = self.clan(desc=desc)
        watch = self.clan('The Long Watch', 'WATCH')
        founder = self.mate('AskFounder', ember, FOUNDER)
        officer = self.mate('AskOfficer', ember, OFFICER)
        member = self.mate('AskMember', ember, MEMBER)
        self.mate('AskWatch', watch, LEADER)
        me = self.hero('AskMe', weapon='Broadsword')
        other = self.hero('AskOther')
        body = self.get(me, 'clan.php')
        request = self.form(body, f'clan.php?op=apply&to={ember}')
        self.refusals(me, request, other, f'clan.php?op=apply&to={ember}')
        body = self.get(me, 'clan.php')
        request = self.form(body, f'clan.php?op=apply&to={ember}')
        self.setting('fixture_clan_does', 'record')
        answers = self.together(me, request)
        self.assertEqual([200, 409], [status for status, _, _ in answers])
        body = answers[0][2]
        self.assertEqual((ember, APPLICANT), self.clanstate(me.acctid))
        self.assertIsNotNone(self.account_row(me.acctid)['clanjoindate'])
        self.assertEqual([1, 1, 0, 1], [len(self.letters(a)) for a in (founder, officer, member, me.acctid)])
        self.assertEqual([([APPLY_SUBJECT, 'Yeoman AskMe'], ['`^You have a new clan applicant!  `&%s`^ has completed a membership application for your clan!', 'Yeoman AskMe'])],
                         self.letters(officer))
        self.assertEqual(['Clan Application Reminder'], self.letters(me.acctid)[0][0])
        self.assertIn(desc, self.letters(me.acctid)[0][1])
        self.assertEqual([], self.debug(me))
        self.assertEqual([], [n for n, _ in self.hooks(me) if n == 'clan-enter'])
        self.assertEqual(('Clan Halls', None), (self.title(body), None))
        self.assertEqual('Degolburg', wayout(body)[0])
        self.assertEqual(('You Asked to Join', ACCEPTS, []), answer(body))
        self.assertEqual([('The Waiting Area', 'clan.php?op=waiting'), ('The Clans', 'clan.php?op=list'), ('Take It Back', None)], links(body))
        self.assertEqual(['An officer of Order of the Ember says yes or no. You get a letter.'], blocks(body, 'rz-clanwait'))
        story = blocks(body, 'rz-shop-story')[0]
        self.assertTrue(story.startswith('You ask Karissa for a clan membership application form. She opens a drawer in her desk and pulls out a form. It contains only two lines: Name and Clan Name.'), story)
        self.assertIn('Noticing your attempt to write on the form with your Broadsword, Karissa claims the form back from you, writes Yeoman AskMe on the first line', story)
        self.assertTrue(story.endswith('You ask Karissa for a membership application to Order of the Ember.'), story)
        # The same form again: the page it gave, with 409, and nothing more.
        before = self.state()
        self.allow(me.acctid, request[0])
        again = me.request(*request)
        self.assertEqual(409, again[0])
        self.assertEqual(('You Asked to Join', ACCEPTS, []), answer(again[2]))
        self.assertEqual(before, self.state())
        # Until they answer, the lobby says so first, with Take It Back, and no clan has a button.
        body = self.get(me, 'clan.php', 'Clan Halls')
        self.assertEqual([' '.join(PENDING) % 'Order of the Ember'], blocks(body, 'rz-clansaid'))
        self.assertLess(body.index("hasn't yet been accepted"), body.index('"rz-people rz-clans"'))
        self.assertEqual([('The Waiting Area', 'clan.php?op=waiting'), ('Take It Back', None)], links(body))
        self.assertEqual([[], []], [r['buttons'] for r in rows(body)])
        self.assertIsNone(lead(body))
        self.assertEqual([' '.join(LOBBY)], blocks(body, 'rz-shop-story'))
        self.get(me, f'clan.php?op=apply&to={watch}', status=409)
        # A GET of the withdraw address shows the lobby; the press takes it back.
        before = self.state()
        self.assertEqual([' '.join(PENDING) % 'Order of the Ember'], blocks(self.get(me, 'clan.php?op=withdraw'), 'rz-clansaid'))
        self.assertEqual(before, self.state())
        take = self.form(self.get(me, 'clan.php'), 'clan.php?op=withdraw')
        answers = self.together(me, take)
        self.assertEqual([200, 409], [status for status, _, _ in answers])
        body = answers[0][2]
        self.assertEqual(('You Took It Back', [TOOK[0] % 'Order of the Ember', TOOK[1]], []), answer(body))
        self.assertEqual(LEAD, lead(body))
        self.assertEqual(2, sum(bool(r['buttons']) for r in rows(body)))
        self.assertEqual((0, APPLICANT), self.clanstate(me.acctid))
        self.assertIsNone(self.account_row(me.acctid)['clanjoindate'])
        self.assertEqual([0, 0], [len(self.letters(a)) for a in (founder, officer)])
        self.assertEqual([], self.debug(me))

    def title(self, body):
        return html.unescape(re.findall(r'<h1[^>]*>([^<]*)</h1>', body)[0])

    def test_an_old_form_changes_nothing(self):
        ember = self.clan()
        watch = self.clan('The Long Watch', 'WATCH')
        self.mate('OldOne', ember, LEADER)
        self.mate('OldTwo', watch, LEADER)
        me = self.hero('OldMe')
        request = self.form(self.get(me, 'clan.php'), f'clan.php?op=apply&to={ember}')
        # A clan offered since is not on the page's token.
        third = self.clan('Third Hall', 'THIRD')
        self.mate('OldThree', third, LEADER)
        before = self.state()
        self.post(me, (f'clan.php?op=apply&to={third}', request[1]), 409) if self.allow(me.acctid, f'clan.php?op=apply&to={third}') is None else None
        self.assertEqual(before, self.state())
        # The player's clan changed since the page: the form is refused.
        self.put(me.acctid, clanid=watch, clanrank=APPLICANT)
        self.allow(me.acctid, request[0])
        self.assertEqual(409, me.request(*request)[0])
        self.assertEqual((watch, APPLICANT), self.clanstate(me.acctid))
        # A form from a page drawn with other clans.
        self.put(me.acctid, clanid=0)
        request = self.form(self.get(me, 'clan.php'), f'clan.php?op=apply&to={ember}')
        self.query('DELETE FROM accounts WHERE acctid=?', [self.made[-1]])
        self.get(me, 'clan.php')
        before = self.state()
        self.allow(me.acctid, request[0])
        self.assertEqual(409, me.request(*request)[0])
        self.assertEqual(before, self.state())

    def test_a_clans_own_rank_number_refuses_nobody_who_asks_or_takes_it_back(self):
        """Maintenance task 69: a host's module gives one clan a rank of its own (clanranks gets the clan's id), so each
        press below is drawn with one clan's rank numbers and checked with another's."""
        ember = self.clan()
        watch = self.clan('The Long Watch', 'WATCH')
        self.mate('OwnOne', ember, LEADER)
        self.mate('OwnTwo', watch, LEADER)
        me = self.hero('OwnMe')
        self.setting('fixture_clan_does', 'ownrank')
        self.setting('fixture_clan_own', ember)

        def asks(body, clan):
            request = self.form(body, f'clan.php?op=apply&to={clan}')
            body = self.post(me, request, title='Clan Halls')
            self.assertEqual((clan, APPLICANT), self.clanstate(me.acctid))
            self.assertEqual('You Asked to Join', answer(body)[0])
            return body

        def takes_back(body):
            request = self.form(body, 'clan.php?op=withdraw')
            body = self.post(me, request, title='Clan Halls')
            self.assertEqual((0, APPLICANT), self.clanstate(me.acctid))
            self.assertEqual('You Took It Back', answer(body)[0])
            return body

        # Ask to Join on that clan's page: drawn with its numbers, checked with those of no clan.
        body = asks(self.get(me, f'clan.php?detail={ember}', 'Order of the Ember'), ember)
        # Take It Back on "You Asked to Join": drawn with no clan's numbers, checked with that clan's.
        body = takes_back(body)
        # Ask to Join on "You Took It Back": drawn with that clan's numbers, checked with those of no clan.
        body = asks(body, ember)
        # Ask to Join on "You Left": the lobby is drawn with the left clan's numbers.
        self.put(me.acctid, clanrank=MEMBER)
        lines, answered = self.ask_to_leave(me)
        body = self.left(me, answered, ['You have withdrawn from your clan.'])
        asks(body, watch)
        # A form the player's clan has changed under is still refused, and so is one used.
        take = self.form(self.get(me, 'clan.php', 'Clan Halls'), 'clan.php?op=withdraw')
        self.put(me.acctid, clanid=ember)
        before = self.state()
        self.allow(me.acctid, take[0])
        self.assertEqual(409, me.request(*take)[0])
        self.assertEqual(before, self.state())
        self.put(me.acctid, clanid=watch)
        take = self.form(self.get(me, 'clan.php', 'Clan Halls'), 'clan.php?op=withdraw')
        self.post(me, take)
        before = self.state()
        self.allow(me.acctid, take[0])
        self.assertEqual(409, me.request(*take)[0])
        self.assertEqual(before, self.state())

    # Starting a clan ------------------------------------------------------------------------------------------------

    def needs(self, body):
        return [('rz-has' in li.classes, li.text()) for li in (main_of(body).one('ul', 'rz-needs') or Node('', {})).find('li')]

    def test_what_a_clan_costs_and_with_too_little_there_is_no_form(self):
        me = self.hero('CostMe', gold=10000, gems=15)
        cases = [((10000, 15), (10000, 15), [(True, '10,000 gold You have 10,000'), (True, '15 gems You have 15')], True, []),
                 ((9999, 15), (10000, 15), [(False, '10,000 gold You have 9,999 1 short'), (True, '15 gems You have 15')], False,
                  ['"Since you do not have enough gold with you, I cannot allow you to apply for a clan," she says.']),
                 ((10000, 14), (10000, 15), [(True, '10,000 gold You have 10,000'), (False, '15 gems You have 14 1 short')], False,
                  ['"Since you do not have enough gems with you, I cannot allow you to apply for a clan," she says.']),
                 ((0, 0), (10000, 15), [(False, '10,000 gold You have 0 10,000 short'), (False, '15 gems You have 0 15 short')], False,
                  ['"Since you do not have enough gold with you, I cannot allow you to apply for a clan," she says.',
                   '"Since you do not have enough gems with you, I cannot allow you to apply for a clan," she says.']),
                 ((5, 0), (0, 1), [(False, '1 gem You have 0 1 short')], False, ['"Since you do not have enough gems with you, I cannot allow you to apply for a clan," she says.']),
                 ((0, 0), (0, 0), [], True, [])]
        for (gold, gems), (fee, gemfee), needs, form, lines in cases:
            with self.subTest(have=(gold, gems), fee=(fee, gemfee)):
                self.setting('goldtostartclan', fee)
                self.setting('gemstostartclan', gemfee)
                self.put(me.acctid, gold=gold, gems=gems)
                body = self.get(me, 'clan.php?op=new', 'Start a Clan')
                self.assertEqual(('Clan Halls', 'clan.php'), wayout(body))
                self.assertEqual([], menu(body))
                self.assertEqual(needs, self.needs(body))
                self.assertEqual(lines, blocks(body, 'rz-clansaid'))
                self.assertEqual(form, bool(forms(body)), said(body))
                story = blocks(body, 'rz-shop-story')[0]
                self.assertTrue(story.startswith('You approach Karissa and inquire about starting a new clan.'), story)
                self.assertIn(f'The fees are as follows: Gold: {fee:,} Gems: {gemfee:,}', story)
                self.assertEqual(form, story.endswith('"If you\'re ok with these three requirements, please fill out the following form," she says, handing you a sheet of paper.'))
        self.setting('goldtostartclan', 10000)
        self.setting('gemstostartclan', 15)
        self.put(me.acctid, gold=10000, gems=15)
        body = self.get(me, 'clan.php?op=new')
        card = content(body)
        self.assertEqual(["The clan's name", 'Its short name'], [label.text() for label in card.find('label')])
        self.assertEqual(['5 to 50 letters, spaces, apostrophes or dashes. It\'s in the list of clans and on every member\'s page.',
                          "2 to 5 letters. It stands beside every member's name in the talk.", 'No colors in either.'], [p.text() for p in card.find('p', 'rz-help')])
        self.assertEqual([('clanname', '50'), ('clanshort', '5')], [(i.attrs['name'], i.attrs['maxlength']) for i in card.find('input', type='text')])
        button = card.one('button')
        self.assertEqual(('Start the Clan', True), (button.text(), 'rz-button-primary' in button.classes))
        self.assertEqual(['clan.php?op=new&apply=1#rz-clan-why'], [a for a, _, _ in forms(body)])
        self.assertNotIn('id="rz-clan-why"', body)

    def test_a_refused_name_comes_back_as_typed_under_its_box(self):
        self.clan('Alpha Hall', 'ALPHA')
        me = self.hero('NameMe', gold=20000, gems=20)
        other = self.hero('NameOther', gold=20000, gems=20)
        address = 'clan.php?op=new&apply=1'
        cases = [('Bad Hall 9', 'BAD', 'clanname', 'consist only of letters'), ('Fine Hall', 'B9', 'clanshort', 'consist only of letters'),
                 ('`^Gold Hall', 'GOLD', 'clanname', 'consist only of letters'), ('Ab', 'AB', 'clanname', 'at least 5 and no more than 50'),
                 ('A' * 51, 'AB', 'clanname', 'at least 5 and no more than 50'), ('Fine Hall', 'A', 'clanshort', 'at least 2 and no more than 5'),
                 ('Fine Hall', 'ABCDEF', 'clanshort', 'at least 2 and no more than 5'), ('Alpha Hall', 'ALPHB', 'clanname', 'the clan name Alpha Hall is already taken'),
                 ('Other Hall', 'ALPHA', 'clanshort', 'the short name ALPHA is already taken')]
        for name, short, under, words in cases:
            with self.subTest(name=name, short=short):
                request = self.form(self.get(me, 'clan.php?op=new'), address)
                before = self.state()
                body = self.post(me, request, 400, 'Start a Clan', clanname=name, clanshort=short)
                self.assertEqual(before, self.state())
                card = content(body)
                self.assertEqual({'clanname': name, 'clanshort': short}, {i.attrs['name']: i.attrs['value'] for i in card.find('input', type='text')})
                why = card.one(None, 'rz-why', id='rz-clan-why')
                self.assertIn(words, why.text())
                self.assertTrue(why.text().startswith('Karissa looks over your form'), why.text())
                field = card.one('input', name=under)
                self.assertEqual(('true', ['rz-clan-why', f'rz-{under}-help']), (field.attrs.get('aria-invalid'), field.attrs['aria-describedby'].split()))
                self.assertEqual(1, len(card.find(None, 'rz-why')))
        # A module's refusal of the names: its words over the form, which is empty, and nothing made.
        self.setting('fixture_clan_does', 'blocks')
        request = self.form(self.get(me, 'clan.php?op=new'), address)
        before = self.state()
        body = self.post(me, request, 200, 'Start a Clan', clanname='Fine Hall', clanshort='FINE')
        self.assertEqual(before, self.state())
        self.assertEqual('The fixture refuses that name.', content(body).one('p', 'rz-clanchanged', id='rz-clan-why').text())
        self.assertEqual(['Fine Hall', 'FINE'], [i.attrs['value'] for i in content(body).find('input', type='text')])
        self.setting('fixture_clan_does', '')
        # A GET, no token, another's form: nothing.
        request = self.form(self.get(me, 'clan.php?op=new'), address)
        self.refusals(me, (request[0], {**request[1], 'clanname': 'Fine Hall', 'clanshort': 'FINE'}), other, address)
        self.get(me, 'clan.php?op=new')
        self.allow(me.acctid, address)
        self.assertEqual(400, me.request(address, {**request[1], 'clanname[]': 'x', 'clanshort': 'FINE'})[0])
        # The purse changed since the page: the form is old.
        request = self.form(self.get(me, 'clan.php?op=new'), address)
        self.put(me.acctid, gold=19999)
        before = self.state()
        self.post(me, request, 409, clanname='Fine Hall', clanshort='FINE')
        self.assertEqual(before, self.state())

    def test_starting_a_clan_pays_once_and_opens_its_hall(self):
        me = self.hero('FoundMe', gold=10007, gems=18)
        address = 'clan.php?op=new&apply=1'
        request = self.form(self.get(me, 'clan.php?op=new'), address)
        request = (request[0], {**request[1], 'clanname': "O'Brien-Hall", 'clanshort': 'OBH'})
        # A write that fails halfway changes nothing; the same form again gets that answer.
        self.query("ALTER TABLE accounts ADD CONSTRAINT fixture_clan_found CHECK (login <> 'FoundMe' OR clanrank <> 31)")
        try:
            before = self.state()
            self.allow(me.acctid, address)
            self.assertEqual(500, me.request(*request)[0])
            self.assertEqual(before, self.state())
            # The failure is logged; the log is read at the end of every test.
            self.assertIn('Resurrection', self.error_log.read_text())
            self.error_log.write_text('')
            self.allow(me.acctid, address)
            self.assertEqual(409, me.request(*request)[0])
            self.assertEqual(before, self.state())
        finally:
            self.query('ALTER TABLE accounts DROP CONSTRAINT fixture_clan_found')
        self.setting('fixture_clan_does', 'record')
        request = self.form(self.get(me, 'clan.php?op=new'), address)
        request = (request[0], {**request[1], 'clanname': "O'Brien-Hall", 'clanshort': 'OBH'})
        self.hooks(me)
        answers = self.together(me, request)
        self.assertEqual([200, 409], [status for status, _, _ in answers])
        body = self.page(answers[0], 200, "O'Brien-Hall")
        clan = int(self.clans()[0]['clanid'])
        self.assertEqual([("O'Brien-Hall", 'OBH')], [(c['clanname'], c['clanshort']) for c in self.clans()])
        row = self.account_row(me.acctid)
        self.assertEqual((clan, FOUNDER, '7', '3'), (int(row['clanid']), int(row['clanrank']), str(row['gold']), str(row['gems'])))
        self.assertEqual([f'has started a new clan (<OBH> O\'Brien-Hall) for 10000 gold and 15 gems.'], self.debug(me))
        created = [args for name, args in self.hooks(me) if name == 'process-createclan']
        self.assertEqual([{'ocn': "O'Brien-Hall", 'ocs': 'OBH', 'clanname': "O'Brien-Hall", 'clanshort': 'OBH'}], created)
        head, lines, gains = answer(body)
        self.assertEqual("O'Brien-Hall Is Yours", head)
        self.assertEqual(['Karissa looks over your form, and finding that everything seems to be in order, she takes your fees, stamps the form "APPROVED" and files it in a drawer.',
                          "Congratulations, you've created a new clan named O'Brien-Hall!"], lines)
        self.assertEqual([('gold', MINUS + '10,000', 'gold'), ('gems', MINUS + '15', 'gems')], gains)
        self.assertEqual('Degolburg', wayout(body)[0])
        self.assertIn(('Members, 1', 'clan.php?op=membership'), links(body))
        self.assertIn(LEVERS, blocks(body, 'rz-shop-story'))
        # The talk under it posts to the form's address; the page it gives is the hall.
        talk = [f for f in Tree(body).root.find('form') if 'rz-talkform' in f.classes]
        self.assertEqual(1, len(talk))
        fields = {i.attrs['name']: i.attrs.get('value', '') for i in talk[0].find('input') if 'name' in i.attrs}
        self.allow(me.acctid, html.unescape(talk[0].attrs['action']))
        after = self.page(me.request(html.unescape(talk[0].attrs['action']), {**fields, 'insertcommentary': 'We begin.'}), 200, "O'Brien-Hall")
        self.assertIn('We begin.', said(after))
        # Sent again after that, nothing more is made or paid.
        self.allow(me.acctid, address)
        self.assertIn(me.request(*request)[0], (200, 409))
        self.assertEqual(1, len(self.clans()))
        self.assertEqual(('7', '3'), (str(self.account_row(me.acctid)['gold']), str(self.account_row(me.acctid)['gems'])))

    # The hall -------------------------------------------------------------------------------------------------------

    def test_the_hall(self):
        motd = '`^Dues `bare`n`iin `c`$the bank.'
        clan = self.clan(motd=motd, desc='`b`cFires `@lit.', say='growls')
        me = self.hero('HallMe', clan, LEADER)
        mate = self.mate('HallMate', clan, MEMBER)
        self.query('UPDATE clans SET motdauthor=?,descauthor=? WHERE clanid=?', [me.acctid, mate, clan])
        self.mate('HallAsker', clan, APPLICANT)
        self.put(mate, loggedin=1, laston=time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime()))
        self.mate('HallAway', clan, OFFICER)
        self.query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,NOW())', [f'clan-{clan}', mate, 'Hunt at dusk.'])
        self.setting('fixture_clan_does', 'record hall')
        body = self.get(me, 'clan.php', 'Order of the Ember')
        self.assertEqual('Degolburg', wayout(body)[0])
        self.assertIn('Fixture Trophies', menu(body))
        word = main_of(body).one('section', 'rz-clanword')
        self.assertEqual(("Today's Word", 'Dues are in the bank.', 'Yeoman HallMe'),
                         (word.one('h2').text(), word.one('div', 'rz-clanword-text').text(), word.one('p', 'rz-clanword-by').text()))
        about = main_of(body).one('section', 'rz-clanabout')
        self.assertEqual(('About the Clan', 'Fires lit.', 'Farmboy HallMate'), (about.one('h2').text(), about.one('div', 'rz-clanword-text').text(), about.one('p', 'rz-clanword-by').text()))
        # Every code what an officer wrote opens is closed inside it: what follows stands as it does without them.
        for section in ('rz-clanword', 'rz-clanabout'):
            markup = re.search(r'<section class="' + section + r'">(.*?)</section>', body, re.S)[1]
            open_ = []
            for closing, tag in re.findall(r'<(/?)(span|div|b|i|em|p|h2)\b', markup):
                if closing:
                    self.assertEqual(tag, open_.pop() if open_ else None, (section, markup))
                else:
                    open_.append(tag)
            self.assertEqual([], open_, (section, markup))
        talk = main_of(body).one('section', 'rz-talkplace')
        self.assertEqual('Clan Mates', talk.one('h2').text())
        self.assertEqual([('Members, 3', 'clan.php?op=membership'), ('Online Now, 2', 'list.php?op=clan'), ('Waiting to Join, 1', 'clan.php?op=membership#rz-waiting'),
                          ('The Waiting Area', 'clan.php?op=waiting'), ("Change the Clan's Words", 'clan.php?op=motd'), ('Other Clans', 'clan.php?op=list'),
                          ('Leave the Clan', 'clan.php?op=withdrawconfirm')], links(body))
        self.assertIn(LEVERS, blocks(body, 'rz-shop-story'))
        # The order: today's word, the talk, the clanhall hook, the links, about, the story.
        places = [body.index(text) for text in ('rz-clanword"', 'rz-talkplace', 'The fixture speaks in the hall.', 'rz-clanlinks', 'rz-clanabout', 'secret levers')]
        self.assertEqual(sorted(places), places)
        self.assertNotIn('Membership Details', body)
        # The hall's own hooks, in order: the clanhall hook, then the collapse hooks round the description and the story.
        found = self.hooks(me)
        self.assertEqual(['clanhall', 'collapsedesc', 'clanentry'],
                         [n if n == 'clanhall' else a['name'] for n, a in found if n == 'clanhall' or n == 'collapse{' and a.get('name') in ('collapsedesc', 'clanentry', 'clanmemberdet')])
        # list.php's own count of the clan's players online.
        self.assertIn('My Clan (2)', said(self.get(me, 'list.php?op=clan')))
        # A member sees no button they may not use; with nothing written and nobody waiting, those parts are gone.
        self.put(me.acctid, clanrank=MEMBER)
        self.query("UPDATE clans SET clanmotd='',clandesc='' WHERE clanid=?", [clan])
        self.query('UPDATE accounts SET clanid=0,clanrank=0 WHERE clanid=? AND clanrank=0', [clan])
        self.query('DELETE FROM settings WHERE setting LIKE ?', ['clandata%'])
        self.get(me, 'clan.php')
        self.cachedrop()
        body = self.get(me, 'clan.php')
        self.assertIsNone(main_of(body).one('section', 'rz-clanword'))
        self.assertIsNone(main_of(body).one('section', 'rz-clanabout'))
        self.assertEqual(['Members, 3', 'Online Now, 2', 'The Waiting Area', 'Other Clans', 'Leave the Clan'], [words for words, _ in links(body)])

    def cachedrop(self):
        """The game keeps a clan's row for an hour unless it writes it itself; a test that writes it drops the copy."""
        self.game('massinvalidate("clandata-");')

    def test_a_hall_with_no_leader_gets_one_and_says_so_over_the_page(self):
        clan = self.clan()
        officer = self.mate('NoneOfficer', clan, OFFICER, joined=9, name='`^Sir `&Gold`0')
        self.mate('NoneLater', clan, OFFICER, joined=1)
        me = self.hero('NoneLeaderMe', clan, MEMBER)
        body = self.get(me, 'clan.php', 'Order of the Ember')
        news = main_of(body).one('p', 'rz-clannews')
        self.assertEqual('There is currently no leader! Promoting Sir Gold to leader as they are the highest ranking member (or oldest member in the event of a tie).', news.text())
        self.assertIn("<span class='colLtYellow'>Sir </span>", body)
        self.assertLess(body.index('rz-clannews'), body.index('rz-talkplace'))
        self.assertEqual((clan, LEADER), self.clanstate(officer))
        self.assertIsNone(main_of(self.get(me, 'clan.php')).one('p', 'rz-clannews'))

    # The members ----------------------------------------------------------------------------------------------------

    def buttons_offered(self, body, target):
        """The actions of the page's form for one player: the buttons it has."""
        address = f'clan.php?op=membership&member={target}'
        return sorted({value for action, _, buttons in forms(body) if action == address for name, value in buttons if name == 'clanaction'})

    def press_member(self, client, body, target, action):
        """Press one of a player's buttons, and answer its question if it asks one."""
        request = self.form(body, f'clan.php?op=membership&member={target}', 'clanaction', action)
        page = self.post(client, request)
        if 'rz-staff-question' in page:
            page = self.post(client, self.question(page)[4])
        return page

    # Who may do what to whom, as 1.1.2's page offered it and as this one does: the actor's rank, then each of the others'
    # (Applicant, Member, Officer, Leader, Founder) and their own, each action with the rank it gives.
    MATRIX = {
        MEMBER: {},
        OFFICER: {APPLICANT: {'promote': 10, 'remove': 0}, MEMBER: {'promote': 20, 'remove': 0}, OFFICER: {'demote': 10, 'remove': 0}, LEADER: {}, FOUNDER: {}, 'self': {}},
        LEADER: {APPLICANT: {'promote': 10, 'remove': 0}, MEMBER: {'promote': 20, 'remove': 0}, OFFICER: {'promote': 30, 'demote': 10, 'remove': 0},
                 LEADER: {'demote': 20, 'remove': 0}, FOUNDER: {}, 'self': {}},
        # A founder's Promote on a leader writes Leader again: clan_nextrank() never gives Founder, as before.
        FOUNDER: {APPLICANT: {'promote': 10, 'remove': 0}, MEMBER: {'promote': 20, 'remove': 0}, OFFICER: {'promote': 30, 'demote': 10, 'remove': 0},
                  LEADER: {'promote': 30, 'demote': 20, 'remove': 0}, FOUNDER: {'demote': 30, 'remove': 0}, 'self': {'stepdown': 30}},
    }

    def test_who_may_do_what_to_whom(self):
        clan = self.clan()
        me = self.hero('MatrixMe', clan, MEMBER)
        targets = {rank: self.mate(f'Matrix{rank}', clan, rank) for rank in (APPLICANT, MEMBER, OFFICER, LEADER, FOUNDER)}
        for mine, wanted in self.MATRIX.items():
            self.put(me.acctid, clanrank=mine, clanid=clan)
            for rank, target in targets.items():
                self.put(target, clanid=clan, clanrank=rank)
            body = self.get(me, 'clan.php?op=membership', 'Order of the Ember')
            offered = {rank: self.buttons_offered(body, target) for rank, target in targets.items()}
            offered['self'] = self.buttons_offered(body, me.acctid)
            self.assertEqual({rank: sorted(wanted.get(rank, {})) for rank in [*targets, 'self']}, offered, mine)
            for rank, actions in wanted.items():
                target = me.acctid if rank == 'self' else targets[rank]
                for action, gives in actions.items():
                    with self.subTest(mine=mine, rank=rank, action=action):
                        self.put(target, clanid=clan, clanrank=mine if rank == 'self' else rank)
                        self.press_member(me, self.get(me, 'clan.php?op=membership'), target, action)
                        self.assertEqual((0, 0) if action == 'remove' else (clan, gives), self.clanstate(target))
                        self.put(target, clanid=clan, clanrank=mine if rank == 'self' else rank)
            # A press the row does not offer is refused, with the row's own token.
            body = self.get(me, 'clan.php?op=membership')
            for rank, target in [*targets.items(), ('self', me.acctid)]:
                action = next((a for a in ('promote', 'demote', 'remove', 'stepdown') if a not in wanted.get(rank, {})), None)
                allowed = self.buttons_offered(body, target)
                if not allowed or action is None:
                    continue
                request = self.form(body, f'clan.php?op=membership&member={target}', 'clanaction', allowed[0])
                before = self.clanstate(target)
                self.allow(me.acctid, request[0])
                self.assertEqual(409, me.request(request[0], {**request[1], 'clanaction': action})[0], (mine, rank, action))
                self.assertEqual(before, self.clanstate(target))

    def test_the_members_page(self):
        clan = self.clan()
        me = self.hero('ListMe', clan, LEADER, joined=20, dragonkills=1, name='Yeoman Rowan')
        maren = self.mate('ListMaren', clan, OFFICER, joined=10, kills=2, level=12, name='Page Maren')
        brannock = self.mate('ListBran', clan, MEMBER, joined=8, kills=4, level=15, name='Knight Brannock')
        oswin = self.mate('ListOswin', clan, APPLICANT, joined=1, name='Farmboy Oswin')
        tamsin = self.mate('ListTamsin', clan, APPLICANT, joined=2, name='Farmgirl Tamsin')
        body = self.get(me, 'clan.php?op=membership', 'Order of the Ember')
        self.assertEqual(('Clan Hall', 'clan.php'), wayout(body))
        self.assertEqual([], menu(body))
        self.assertEqual('3 members, 7 dragon kills between them.', lead(body))
        found = rows(body)
        self.assertEqual(['Farmgirl Tamsin', 'Farmboy Oswin', 'Yeoman Rowan', 'Page Maren', 'Knight Brannock'], [r['name'] for r in found])
        self.assertEqual(['Applicant', 'Applicant', 'Leader', 'Officer', 'Member'], [r['chip'] for r in found])
        self.assertEqual(f'Level 8 · no dragon kills · last on: 3 days · asked {self.joined(2)}', found[0]['line'])
        self.assertEqual(f'Level 8 · 1 dragon kill · online now · joined {self.joined(20)}', found[2]['line'])
        self.assertEqual(f'Level 12 · 2 dragon kills · last on: 3 days · joined {self.joined(10)}', found[3]['line'])
        self.assertEqual([('Accept', 'Accept, Farmgirl Tamsin'), ('Turn Down', 'Turn Down, Farmgirl Tamsin')], found[0]['buttons'])
        self.assertEqual('You', found[2]['you'])
        self.assertEqual([], found[2]['buttons'])
        self.assertEqual('Manage, Page Maren', found[3]['manage'])
        self.assertEqual([('Demote to Member', 'Demote to Member, Page Maren'), ('Remove from Clan', 'Remove from Clan, Page Maren')], found[3]['buttons'][1:])
        self.assertEqual(('Promote to Leader', 'Promote to Leader, Page Maren'), found[3]['buttons'][0])
        self.assertTrue(found[3]['link'].startswith(f'bio.php?char={maren}&ret='))
        heads = [h.text() for h in main_of(body).find('h2', 'rz-wares-head')]
        self.assertEqual(['Waiting to Join', 'Members'], heads)
        self.assertIsNotNone(main_of(body).one('h2', id='rz-waiting'))
        # An officer accepts and turns down; a member sees no button at all.
        self.put(me.acctid, clanrank=MEMBER)
        body = self.get(me, 'clan.php?op=membership')
        self.assertEqual([], [a for a, _, _ in forms(body)])
        self.assertEqual([], [r['buttons'] for r in rows(body) if r['buttons']])
        self.assertIsNone(main_of(body).one('details'))
        self.assertEqual(2, len([h for h in main_of(body).find('h2', 'rz-wares-head')]))
        # Nobody waiting: no headings. A founder's own step down stands under the list.
        self.put(me.acctid, clanrank=FOUNDER)
        self.query('UPDATE accounts SET clanid=0 WHERE acctid IN (?,?)', [oswin, tamsin])
        body = self.get(me, 'clan.php?op=membership')
        self.assertEqual([], [h.text() for h in main_of(body).find('h2', 'rz-wares-head')])
        stepdown = main_of(body).one('form', 'rz-stepdown')
        self.assertEqual('Step Down as Founder', stepdown.one('button').text())
        self.assertLess(body.index('Knight Brannock'), body.index('Step Down as Founder'))
        self.assertIn(str(brannock), ' '.join(a for a, _, _ in forms(body)))

    def test_accept_turn_down_and_remove_say_it_and_write_their_letters(self):
        clan = self.clan()
        me = self.hero('PressMe', clan, LEADER, name='`^Yeoman `&Rowan`0')
        other = self.hero('PressOther', clan, LEADER)
        maren = self.mate('PressMaren', clan, MEMBER, name='`@Page Maren`0')
        brannock = self.mate('PressBran', clan, MEMBER, name='Knight Brannock')
        oswin = self.mate('PressOswin', clan, APPLICANT, name='Farmboy Oswin')
        yolanda = self.mate('PressYola', clan, APPLICANT, name='Farmgirl Yolanda')
        officer = self.mate('PressOfficer', clan, OFFICER)
        # An officer's notice about an applicant, which turning them down or removing takes away.
        self.query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen) VALUES (0,?,?,?,NOW(),0)', [officer, self.serialized([APPLY_SUBJECT, 'Farmgirl Yolanda']), self.serialized(['x'])])
        # Accept.
        body = self.get(me, 'clan.php?op=membership')
        request = self.form(body, f'clan.php?op=membership&member={oswin}', 'clanaction', 'promote')
        self.refusals(me, request, other, f'clan.php?op=membership&member={oswin}')
        request = self.form(self.get(me, 'clan.php?op=membership'), f'clan.php?op=membership&member={oswin}', 'clanaction', 'promote')
        answers = self.together(me, request)
        self.assertEqual([200, 409], [status for status, _, _ in answers])
        body = answers[0][2]
        self.assertEqual(['Farmboy Oswin is in the clan.'], done(body))
        self.assertEqual((clan, MEMBER), self.clanstate(oswin))
        self.assertEqual([(ACCEPTED_LETTER[:1], [ACCEPTED_LETTER[1], '`^Yeoman `&Rowan`0', 'Order of the Ember'])], self.letters(oswin))
        self.assertEqual(['Player `^Yeoman `&Rowan`0 changed rank of Farmboy Oswin to 10.'], self.debug(me))
        # A change of rank has no letter, and says the new rank.
        body = self.press_member(me, self.get(me, 'clan.php?op=membership'), maren, 'promote')
        self.assertEqual(['Page Maren is an Officer now.'], done(body))
        self.assertEqual((clan, OFFICER), self.clanstate(maren))
        body = self.press_member(me, self.get(me, 'clan.php?op=membership'), maren, 'demote')
        self.assertEqual(['Page Maren is a Member now.'], done(body))
        self.assertEqual([], self.letters(maren))
        # Turn down asks its own question; Cancel changes nothing.
        body = self.get(me, 'clan.php?op=membership')
        request = self.form(body, f'clan.php?op=membership&member={yolanda}', 'clanaction', 'remove')
        before = self.state()
        head, thing, lines, button, answered, cancel = self.question(self.post(me, request))
        self.assertEqual(('Turn Down This Application?', 'Farmgirl Yolanda',
                          ['They stay out of your clan. They can ask again.', 'Their unread application notices to the officers are deleted.'], 'Turn Down'),
                         (head, thing, lines, button))
        self.assertEqual(before, self.state())
        self.assertEqual('clan.php?op=membership', cancel)
        body = self.post(me, answered)
        self.assertEqual(['Farmgirl Yolanda was turned down.'], done(body))
        self.assertEqual((0, APPLICANT), self.clanstate(yolanda))
        self.assertIsNone(self.account_row(yolanda)['clanjoindate'])
        self.assertEqual([(TURNED_LETTER[:1], [TURNED_LETTER[1], '`^Yeoman `&Rowan`0', 'Order of the Ember'])], self.letters(yolanda))
        self.assertEqual(0, len(self.query('SELECT messageid FROM mail WHERE msgto=?', [officer])))
        # Remove asks as before, and its letter says so.
        body = self.get(me, 'clan.php?op=membership')
        request = self.form(body, f'clan.php?op=membership&member={brannock}', 'clanaction', 'remove')
        head, thing, lines, button, answered, _ = self.question(self.post(me, request))
        self.assertEqual(('Remove This Member From Your Clan?', 'Knight Brannock', 'Remove From Clan'), (head, thing, button))
        self.assertEqual('This cannot be undone: to come back they must apply again, and an officer must accept them.', lines[1])
        answers = self.together(me, answered)
        self.assertEqual([200, 409], [status for status, _, _ in answers])
        self.assertEqual(['Knight Brannock is out of the clan.'], done(answers[0][2]))
        self.assertEqual([(OUT_LETTER[:1], [OUT_LETTER[1], '`^Yeoman `&Rowan`0', 'Order of the Ember'])], self.letters(brannock))
        self.assertEqual('Player `^Yeoman `&Rowan`0 removed player PressBran from Order of the Ember.', self.debug(me)[-1])
        # A form from before the rank changed: nothing.
        body = self.get(me, 'clan.php?op=membership')
        request = self.form(body, f'clan.php?op=membership&member={maren}', 'clanaction', 'promote')
        self.put(maren, clanrank=OFFICER)
        before = self.state()
        self.post(me, request, 409)
        self.assertEqual(before, self.state())
        # A module's clan-setrank takes a change over: nothing written, no note, no letter.
        self.setting('fixture_clan_does', 'takes record')
        self.put(maren, clanrank=APPLICANT)
        body = self.press_member(me, self.get(me, 'clan.php?op=membership'), maren, 'promote')
        self.assertEqual(([], (clan, APPLICANT), []), (done(body), self.clanstate(maren), self.letters(maren)))
        hook = [args for name, args in self.hooks(me) if name == 'clan-setrank']
        self.assertEqual([{'setrank': 10, 'login': 'PressMaren', 'name': '`@Page Maren`0', 'acctid': maren, 'clanid': clan, 'oldrank': 0}], hook)

    # The clan's words -----------------------------------------------------------------------------------------------

    def words(self, body):
        card = content(body)
        boxes = {t.attrs['name']: t.text() for t in card.find('textarea')}
        boxes.update({i.attrs['name']: i.attrs.get('value', '') for i in card.find('input', type='text')})
        return boxes, [(p.attrs.get('id'), p.text()) for p in card.find('p', 'rz-why')]

    def texts(self, clan):
        row = self.query('SELECT clanmotd,clandesc,motdauthor,descauthor,customsay FROM clans WHERE clanid=?', [clan])[0]
        return tuple(str(v) for v in row.values())

    def test_the_clans_words(self):
        clan = self.clan(motd='Old word', desc='Old about')
        me = self.hero('WordMe', clan, LEADER)
        officer = self.hero('WordOfficer', clan, OFFICER)
        self.query('UPDATE clans SET motdauthor=?,descauthor=? WHERE clanid=?', [me.acctid, officer.acctid, clan])
        self.cachedrop()
        address = 'clan.php?op=motd'
        body = self.get(me, address, "The Clan's Words")
        self.assertEqual(('Clan Hall', 'clan.php'), wayout(body))
        self.assertEqual([], menu(body))
        self.assertNotIn('rz-scene-img', body)
        card = content(body)
        self.assertEqual(["Today's Word", 'About the Clan', 'How Members Speak'], [label.text() for label in card.find('label')])
        self.assertEqual(['Members see it first in the hall.', 'Last written by Yeoman WordMe.', 'Anyone who looks at the clan sees it.', 'Last written by Yeoman WordOfficer.',
                          'The word after a name in the hall, such as growls. Empty means says. 15 letters at most.'], [p.text() for p in card.find('p', 'rz-help')])
        self.assertEqual(['Save'], [b.text() for b in card.find('button')])
        self.assertNotIn('Old word', said(body).split("Today's Word")[0])
        self.assertEqual({'clanmotd': 'Old word', 'clandesc': 'Old about', 'customsay': ''}, self.words(body)[0])
        self.assertEqual([f'{address}#rz-clan-why'], [a for a, _, _ in forms(body)])
        self.assertNotIn('id="rz-clan-why"', body)
        # An officer has no talk word.
        self.assertEqual(["Today's Word", 'About the Clan'], [l.text() for l in content(self.get(officer, address)).find('label')])
        request = self.form(self.get(me, address), address)
        self.refusals(me, (request[0], {**request[1], 'clanmotd': 'Theirs'}), officer, address)
        # Saved, and saved with nothing changed.
        body = self.post(me, self.form(self.get(me, address), address), clanmotd='New word', clandesc='New about', customsay='growls')
        self.assertEqual(["The clan's words are saved."], done(body))
        self.assertEqual(('New word', 'New about', str(me.acctid), str(me.acctid), 'growls'), self.texts(clan))
        self.assertEqual(["The clan's words are saved."], done(self.post(me, self.form(body, address), clanmotd='New word', clandesc='New about', customsay='growls')))
        # Exactly the limit fits; one more is refused whole, everything typed still there, and the page opens at it.
        self.post(me, self.form(self.get(me, address), address), clanmotd='é' * 4096, clandesc='雪' * 4096, customsay='growls')
        self.assertEqual(('é' * 4096, '雪' * 4096), self.texts(clan)[:2])
        before = self.state()
        request = self.form(self.get(me, address), address)
        body = self.post(me, request, 400, "The Clan's Words", clanmotd='a' * 4210, clandesc='b' * 4097, customsay='purrs')
        self.assertEqual(before, self.state())
        boxes, why = self.words(body)
        self.assertEqual({'clanmotd': 'a' * 4210, 'clandesc': 'b' * 4097, 'customsay': 'purrs'}, boxes)
        self.assertEqual([('rz-clan-why', "That's 4,210 letters, and 4,096 fit."), ('rz-clan-why-clandesc', "That's 4,097 letters, and 4,096 fit.")], why)
        self.assertEqual('true', content(body).one('textarea', name='clanmotd').attrs['aria-invalid'])
        # The same form again: that page with 409; the new page's form saves.
        self.allow(me.acctid, address)
        again = me.request(request[0], {**request[1], 'clanmotd': 'a' * 4210})
        self.assertEqual(409, again[0])
        self.assertEqual(before, self.state())
        body = self.post(me, self.form(body, address), clanmotd='Short', clandesc='New about', customsay='growls')
        self.assertEqual('Short', self.texts(clan)[0])

    def test_words_saved_over_while_writing(self):
        clan = self.clan(motd='Old word', desc='Old about')
        me = self.hero('OverMe', clan, LEADER)
        officer = self.hero('OverOfficer', clan, OFFICER)
        address = 'clan.php?op=motd'
        mine = self.form(self.get(me, address), address)
        theirs = self.form(self.get(officer, address), address)
        self.post(officer, theirs, clanmotd='Theirs', clandesc='Old about')
        before = self.state()
        self.allow(me.acctid, address)
        answer_ = me.request(mine[0], {**mine[1], 'clanmotd': 'Mine', 'clandesc': 'My about', 'customsay': 'purrs'})
        body = self.page(answer_, 409, "The Clan's Words")
        self.assertEqual(before, self.state())
        self.assertEqual({'clanmotd': 'Mine', 'clandesc': 'My about', 'customsay': 'purrs'}, self.words(body)[0])
        self.assertEqual("Somebody changed the clan's words while you wrote. Theirs are in the hall now. Save puts yours in their place.",
                         main_of(body).one('p', 'rz-clanchanged').text())
        # The page's form does what it says.
        body = self.post(me, self.form(body, address), clanmotd='Mine', clandesc='My about', customsay='purrs')
        self.assertEqual(["The clan's words are saved."], done(body))
        self.assertEqual(('Mine', 'My about', str(me.acctid), str(me.acctid), 'purrs'), self.texts(clan))
        # A spent form, and one from before a rank changed, say the old refusal.
        self.allow(me.acctid, address)
        self.assertEqual(409, me.request(mine[0], {**mine[1], 'clanmotd': 'Again'})[0])
        request = self.form(self.get(me, address), address)
        self.put(me.acctid, clanrank=OFFICER)
        before = self.state()
        body = self.post(me, request, 409, clanmotd='Lower')
        self.assertIn(EXPIRED, said(body))
        self.assertEqual(before, self.state())

    def test_words_blocked_and_not_allowed(self):
        clan = self.clan(motd='Word', desc='Description blocked for inappropriate usage.', descauthor=BLOCKED)
        me = self.hero('BlockMe', clan, OFFICER)
        member = self.hero('BlockMember', clan, MEMBER)
        address = 'clan.php?op=motd'
        body = self.get(me, address, "The Clan's Words")
        self.assertEqual(['clanmotd'], [t.attrs['name'] for t in content(body).find('textarea')])
        self.assertEqual(['Your clan has been blocked from posting a description.'], [p.text() for p in content(body).find('p', 'rz-blocked')])
        request = self.form(body, address)
        before = self.state()
        self.post(me, (request[0], {**request[1], 'clandesc': 'Sneaky'}), 400, clanmotd='News')
        self.assertEqual(before, self.state())
        self.post(me, self.form(self.get(me, address), address), clanmotd='News')
        self.assertEqual(('News', 'Description blocked for inappropriate usage.'), self.texts(clan)[:2])
        body = self.get(member, address, "The Clan's Words")
        self.assertIn("You do not have authority to change your clan's motd or description.", said(body))
        self.assertEqual([], [a for a, _, _ in forms(body)])
        self.assertEqual(('Clan Hall', 'clan.php'), wayout(body))
        self.allow(member.acctid, address)
        self.assertEqual(403, member.request(address, {**request[1], 'clanmotd': 'x'})[0])
        self.assertEqual('News', self.texts(clan)[0])

    # The clans and one of them --------------------------------------------------------------------------------------

    def test_the_clans_and_one_clan(self):
        ember = self.clan()
        watch = self.clan('The Long Watch', 'WATCH')
        garrick = self.mate('ListGarrick', watch, LEADER, joined=30, kills=12, name='Duke Garrick')
        self.mate('ListAsks', watch, APPLICANT, joined=2, kills=9, name='Farmboy Asks')
        member = self.hero('ListMember', ember, MEMBER)
        outsider = self.hero('ListOutsider')
        body = self.get(member, 'clan.php?op=list', 'The Clans')
        self.assertEqual(('Clan Hall', 'clan.php'), wayout(body))
        self.assertEqual([('EMBER', 'Order of the Ember', '1 member, no dragon kills. Your clan.', []), ('WATCH', 'The Long Watch', '1 member, 12 dragon kills', [])],
                         sorted((r['banner'], r['name'], r['line'], r['buttons']) for r in rows(body)))
        self.assertEqual(['You ask Karissa for the clan listings. She points you toward a marquee board near the entrance of the lobby that lists the clans.'], blocks(body, 'rz-shop-story'))
        body = self.get(outsider, 'clan.php?op=list', 'The Clans')
        self.assertEqual(('Clan Halls', 'clan.php'), wayout(body))
        self.assertEqual([1, 1], [len(r['buttons']) for r in rows(body)])
        # One clan: its members without those who asked, then those who did, as applicants.
        body = self.get(outsider, f'clan.php?detail={watch}', 'The Long Watch')
        self.assertEqual(('The Clans', 'clan.php?op=list'), wayout(body))
        self.assertEqual([], menu(body))
        self.assertEqual('WATCH. 1 member, 12 dragon kills in all.', lead(body))
        self.assertEqual(['They have written nothing about themselves yet.'], blocks(body, 'rz-clanown'))
        self.assertEqual([('Duke Garrick', 'Leader', f'12 dragon kills · joined {self.joined(30)}'), ('Farmboy Asks', 'Applicant', f'9 dragon kills · asked {self.joined(2)}')],
                         [(r['name'], r['chip'], r['line']) for r in rows(body)])
        self.assertLess(body.index('rz-clanown'), body.index('rz-clanask'))
        self.assertLess(body.index('rz-clanask'), body.index('Duke Garrick'))
        self.assertNotIn('rz-clanedit', body)
        self.assertNotIn('Edit Clan Info', body)
        # Ask to Join from there is the same press.
        request = self.form(body, f'clan.php?op=apply&to={watch}')
        body = self.post(outsider, request)
        self.assertEqual('You Asked to Join', answer(body)[0])
        self.assertEqual((watch, APPLICANT), self.clanstate(outsider.acctid))
        body = self.get(outsider, f'clan.php?detail={watch}', 'The Long Watch')
        self.assertEqual([], [a for a, _, _ in forms(body)])
        # The moderator's form stays, under the page: a line that opens with no script since maintenance task 76 (until then a link a
        # script made show it), closed until it is opened.
        self.put(member.acctid, superuser=16)
        body = self.get(member, f'clan.php?detail={watch}', 'The Long Watch')
        self.assertLess(body.index('Duke Garrick'), body.index('<div class="rz-folds rz-clanedit"><details class="rz-fold"><summary><b>Edit Clan Info</b></summary>'))
        self.assertNotIn('data-rz-reveal', body)
        self.assertNotIn('hidearea', body)
        edit = body[body.index('rz-clanedit'):body.index('</details>', body.index('rz-clanedit'))]
        self.assertEqual([('clan-rename-clanname', 'Clan Name'), ('clan-rename-clanshort', 'Short Name')], re.findall(r'<label for="([^"]*)">([^<]*)</label>', edit))
        self.assertEqual([('clanname', 'clan-rename-clanname', 'The Long Watch', '50'), ('clanshort', 'clan-rename-clanshort', 'WATCH', '5')],
                         re.findall(r'<input type="text" name="([^"]*)" id="([^"]*)" value="([^"]*)" maxlength="(\d+)">', edit))
        self.assertEqual(['Save', 'Block the Description'], re.findall(r'<button[^>]*>([^<]*)</button>', edit))
        self.assertIn(str(garrick), body)

    # Leaving --------------------------------------------------------------------------------------------------------

    def ask_to_leave(self, client):
        body = self.get(client, 'clan.php?op=withdrawconfirm', 'Order of the Ember')
        head, thing, lines, button, answered, cancel = self.question(body)
        self.assertEqual(('Are You Sure You Want to Withdraw From Your Clan?', 'Order of the Ember', 'Leave the Clan', 'clan.php'), (head, thing, button, cancel))
        self.assertEqual(('Clan Hall', 'clan.php'), wayout(body))
        return lines, answered

    def left(self, client, answered, lines):
        answers = self.together(client, answered)
        self.assertEqual([200, 409], [status for status, _, _ in answers])
        body = self.page(answers[0], 200, 'Clan Halls')
        self.assertEqual(('You Left Order of the Ember', lines, []), answer(body))
        self.assertEqual('Degolburg', wayout(body)[0])
        self.assertEqual(LEAD, lead(body))
        self.assertEqual((0, APPLICANT), self.clanstate(client.acctid))
        self.assertIsNone(self.account_row(client.acctid)['clanjoindate'])
        return body

    def test_leaving_as_a_member_and_as_an_officer(self):
        for rank, name in ((MEMBER, 'Member'), (OFFICER, 'Officer')):
            with self.subTest(name):
                self.query('DELETE FROM clans')
                clan = self.clan()
                leader = self.mate(f'LeaveLead{name}', clan, LEADER)
                officer = self.mate(f'LeaveOff{name}', clan, OFFICER)
                me = self.hero(f'Leave{name}', clan, rank)
                lines, answered = self.ask_to_leave(me)
                self.assertEqual([f'You lose your rank of {name}.'], lines)
                self.query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen) VALUES (0,?,?,?,NOW(),0)', [leader, self.serialized([WITHDRAW_SUBJECT, f'Yeoman Leave{name}']), self.serialized(['old'])])
                before = self.state()
                self.get(me, 'clan.php?op=withdraw')
                self.assertEqual(before, self.state(), 'a GET only asks')
                self.setting('fixture_clan_does', 'record')
                self.left(me, answered, ['You have withdrawn from your clan.'])
                self.assertIn(('clan-withdraw', {'clanid': clan, 'clanrank': rank, 'acctid': me.acctid}), [(n, {k: int(v) for k, v in a.items()}) for n, a in self.hooks(me) if n == 'clan-withdraw'])
                self.setting('fixture_clan_does', '')
                subject = [WITHDRAW_SUBJECT, f'Yeoman Leave{name}']
                body = ['`^One of your clan members has resigned their membership.  `&%s`^ has surrendered their position within your clan!', f'Yeoman Leave{name}']
                self.assertEqual([(subject, body)], self.letters(leader))
                self.assertEqual([(subject, body)], self.letters(officer))
                self.assertEqual([], self.debug(me))
                self.assertEqual(1, len(self.clans()))

    def test_leaving_as_a_leader_among_leaders_and_as_the_only_one(self):
        clan = self.clan()
        other = self.mate('OnlyOther', clan, LEADER, name='`@Second Leader`0')
        me = self.hero('OnlyMe', clan, LEADER)
        lines, _ = self.ask_to_leave(me)
        self.assertEqual(['You lose your rank of Leader.'], lines)
        # The only leader: the highest ranking, oldest member leads, and the question and the answer say who.
        self.put(other, clanrank=OFFICER)
        later = self.mate('OnlyLater', clan, OFFICER, joined=1, name='Page Later')
        lines, answered = self.ask_to_leave(me)
        self.assertEqual(['You lose your rank of Leader.', 'Second Leader becomes leader.'], lines)
        body = self.left(me, answered, ['Promoting Second Leader to leader as they are the highest ranking member (or oldest member in the event of a tie).', 'You have withdrawn from your clan.'])
        self.assertIn("<span class='colLtGreen'>Second Leader</span>", body)
        self.assertEqual((clan, LEADER), self.clanstate(other))
        self.assertEqual((clan, OFFICER), self.clanstate(later))

    def test_who_leads_may_change_after_the_question_and_the_page_says_who(self):
        clan = self.clan()
        first = self.mate('SwapFirst', clan, OFFICER, joined=9, name='Page First')
        second = self.mate('SwapSecond', clan, OFFICER, joined=1, name='Page Second')
        me = self.hero('SwapMe', clan, FOUNDER)
        lines, answered = self.ask_to_leave(me)
        self.assertEqual(['You lose your rank of Founder.', 'Page First becomes leader.'], lines)
        self.put(first, clanid=0, clanrank=APPLICANT)
        body = self.left(me, answered, ['Promoting Page Second to leader as they are the highest ranking member (or oldest member in the event of a tie).', 'You have withdrawn from your clan.'])
        self.assertEqual((clan, LEADER), self.clanstate(second))

    def test_leaving_as_the_last_member_deletes_the_clan(self):
        clan = self.clan()
        asker = self.mate('LastAsker', clan, APPLICANT, name='Farmboy Asker')
        me = self.hero('LastMe', clan, FOUNDER)
        lines, answered = self.ask_to_leave(me)
        self.assertEqual(['You lose your rank of Founder.', 'You are its last member, so Order of the Ember is deleted for good.', 'Starting another clan costs 10,000 gold, 15 gems.'], lines)
        self.setting('fixture_clan_does', 'record')
        self.left(me, answered, ['As you were the last member of this clan, it has been deleted.', 'You have withdrawn from your clan.'])
        self.assertEqual([('clan-withdraw', {'clanid': str(clan), 'clanrank': str(FOUNDER), 'acctid': str(me.acctid)}), ('clan-delete', {'clanid': clan})],
                         [(n, a) for n, a in self.hooks(me) if n in ('clan-withdraw', 'clan-delete')])
        self.assertEqual([], self.clans())
        self.assertEqual((0, APPLICANT), self.clanstate(asker))
        self.assertEqual([], self.debug(me))
        # The fees free: the question says so.
        self.setting('goldtostartclan', 0)
        self.setting('gemstostartclan', 0)
        clan = self.clan()
        self.put(me.acctid, clanid=clan, clanrank=FOUNDER)
        self.assertEqual('Starting another clan costs nothing.', self.ask_to_leave(me)[0][2])

    def test_the_last_member_leaving_writes_to_each_who_had_asked(self):
        """Maintenance task 69: with the clan gone, each who had asked to join it hears of it, once, in the same transaction."""
        clan = self.clan()
        watch = self.clan('The Long Watch', 'WATCH')
        asked = [self.mate('GoneOne', clan, APPLICANT), self.mate('GoneTwo', clan, APPLICANT)]
        others = [self.mate('GoneElse', watch, APPLICANT), self.mate('GoneLead', watch, LEADER), self.mate('GoneNone', 0, APPLICANT)]
        me = self.hero('GoneMe', clan, FOUNDER)
        lines, answered = self.ask_to_leave(me)
        # A letter that cannot be written undoes the leaving.
        before = self.state()
        self.query('ALTER TABLE mail ADD fixture_gone INT NOT NULL')
        try:
            self.allow(me.acctid, answered[0])
            self.assertEqual(500, me.request(*answered)[0])
        finally:
            self.query('ALTER TABLE mail DROP fixture_gone')
        self.assertEqual(before, self.state())
        self.assertRegex(self.error_log.read_text(), r'\A\[[^\]]+\] Resurrection: clan\.php failed: RuntimeException at lib/dbwrapper_pdo\.php:\d+\n\Z')
        self.error_log.write_text('')
        self.query('UPDATE accounts SET restorepage=? WHERE acctid=?', ['clan.php', me.acctid])
        lines, answered = self.ask_to_leave(me)
        self.left(me, answered, ['As you were the last member of this clan, it has been deleted.', 'You have withdrawn from your clan.'])
        letter = ([GONE_LETTER[0]], [GONE_LETTER[1], 'Order of the Ember'])
        for who in asked:
            self.assertEqual([letter], self.letters(who))
            self.assertEqual((0, APPLICANT), self.clanstate(who))
        for who in (*others, me.acctid):
            self.assertEqual([], self.letters(who))
        # The answer sent again: refused, and no second letter.
        self.allow(me.acctid, answered[0])
        self.assertEqual(409, me.request(*answered)[0])
        self.assertEqual([letter], self.letters(asked[0]))

    # A clan ends in one way, wherever it does (maintenance task 89) --------------------------------------------------

    def ending(self, prefix, name='Order of the `4Ember'):
        """A clan with two who had asked to join it, and another with one: (the clan, the two, the other clan, its one)."""
        self.query('DELETE FROM clans')
        clan, watch = self.clan(name), self.clan('The Long Watch', 'WATCH')
        asked = [self.mate(prefix + 'One', clan, APPLICANT), self.mate(prefix + 'Two', clan, APPLICANT)]
        self.mate(prefix + 'Lead', watch, LEADER)
        return clan, asked, watch, self.mate(prefix + 'Else', watch, APPLICANT)

    def assertEnded(self, clan, asked, watch, other, letter, name='Order of the `4Ember'):
        """The clan is gone, each of the two is in none and has the one letter, and the other clan and who asked it are as they were."""
        self.assertEqual([watch], [int(row['clanid']) for row in self.clans()])
        for who in asked:
            self.assertEqual((0, APPLICANT, None), (*self.clanstate(who), self.account_row(who)['clanjoindate']))
            self.assertEqual([([letter[0]], [letter[1], name])], self.letters(who))
        self.assertEqual((watch, APPLICANT), self.clanstate(other))
        self.assertIsNotNone(self.account_row(other)['clanjoindate'])
        self.assertEqual([], self.letters(other))

    def test_a_last_member_below_leader_ends_the_clan_by_leaving(self):
        """As the question says; until then the clan stayed with nobody in it, until somebody looked at the list."""
        for rank, name in ((MEMBER, 'Member'), (OFFICER, 'Officer'), (FOUNDER, 'Founder')):
            with self.subTest(name):
                clan, asked, watch, other = self.ending('Ends' + name, 'Order of the Ember')
                me = self.hero('Ends' + name, clan, rank)
                lines, answered = self.ask_to_leave(me)
                self.assertEqual([f'You lose your rank of {name}.', 'You are its last member, so Order of the Ember is deleted for good.'], lines[:2])
                self.setting('fixture_clan_does', 'record')
                self.left(me, answered, ['As you were the last member of this clan, it has been deleted.', 'You have withdrawn from your clan.'])
                self.assertEqual([('clan-delete', {'clanid': clan})], [hook for hook in self.hooks(me) if hook[0] == 'clan-delete'])
                self.setting('fixture_clan_does', '')
                self.assertEnded(clan, asked, watch, other, GONE_LETTER, 'Order of the Ember')
                self.assertEqual([], self.letters(me.acctid))

    def test_a_clan_with_no_member_ends_when_the_list_is_looked_at(self):
        """By somebody in no clan, by a member of another, and by one of the two who had asked, whose own page is right at once."""
        for who in ('nobody', 'another', 'asked'):
            with self.subTest(who):
                clan, asked, watch, other = self.ending('Empty' + who)
                me = self.hero('Looks' + who, {'nobody': 0, 'another': watch, 'asked': clan}[who], {'another': MEMBER}.get(who, APPLICANT))
                self.setting('fixture_clan_does', 'record')
                body = self.get(me, 'clan.php?op=list')
                self.assertNotIn('Order of the Ember', said(body))
                self.assertEqual([('clan-delete', {'clanid': clan})], [hook for hook in self.hooks(me) if hook[0] == 'clan-delete'])
                self.assertEnded(clan, asked + ([me.acctid] if who == 'asked' else []), watch, other, EMPTY_LETTER)
                if who == 'another':
                    self.assertEqual((watch, MEMBER), self.clanstate(me.acctid))
                # Looked at again: nothing more happens.
                before = self.state()
                self.get(me, 'clan.php?op=list')
                self.assertEqual([], [hook for hook in self.hooks(me) if hook[0] == 'clan-delete'])
                self.assertEqual(before, self.state())
                self.setting('fixture_clan_does', '')

    def test_a_clan_that_cannot_end_now_leaves_the_list_standing(self):
        clan, asked, watch, other = self.ending('Later')
        me = self.hero('LooksLater')
        before = self.state()
        self.query('ALTER TABLE mail ADD fixture_gone INT NOT NULL')
        try:
            self.assertIn('The Long Watch', said(self.get(me, 'clan.php?op=list')))
        finally:
            self.query('ALTER TABLE mail DROP fixture_gone')
        self.assertEqual(before, self.state())
        self.assertRegex(self.error_log.read_text(), r'\A\[[^\]]+\] Resurrection: clan\.php failed: RuntimeException at lib/dbwrapper_pdo\.php:\d+\n\Z')
        self.error_log.write_text('')
        self.get(me, 'clan.php?op=list')
        self.assertEnded(clan, asked, watch, other, EMPTY_LETTER)

    def test_a_clan_ends_with_its_last_leaders_character(self):
        """Deleted by the player, by the staff and by daily maintenance: the hook, and the letters, which say that nobody is left."""
        self.setting('selfdelete', 1)
        for how in ('the player', 'the staff', 'maintenance'):
            with self.subTest(how):
                clan, asked, watch, other = self.ending('Dies' + how[-6:].strip())
                me = self.hero('Dies' + how[-6:].strip(), clan, LEADER)
                staff = me if how == 'the player' else self.hero('Unmakes' + how[-6:].strip(), superuser=0xffffff)
                self.setting('fixture_clan_does', 'ends')
                self.setting('fixture_clan_ended', '')
                if how == 'maintenance':
                    # An hour of its own, as cron.php runs it, for this one account.
                    self.query("UPDATE accounts SET level=1,dragonkills=0,laston='2000-01-01 00:00:00',regdate='2000-01-01 00:00:00',loggedin=0 WHERE acctid=?", [me.acctid])
                    out = self.php_eval("chdir(" + json.dumps(str(self.tree)) + ");define('ALLOW_ANONYMOUS',true);define('OVERRIDE_FORCED_NAV',true);define('RESURRECTION_ENTRY',true);$_SERVER['REQUEST_URI']='cron.php';ob_start();require 'common.php';"
                                        "require_once 'lib/char_expiration.php';$done=resurrection_expire_account(" + str(me.acctid) + ",'level=1',[]);ob_end_clean();echo $done[0];")
                    self.assertEqual('deleted', out)
                else:
                    address = f'prefs.php?op=suicide&userid={me.acctid}' if staff is me else f'user.php?op=del&userid={me.acctid}'
                    body = self.get(staff, 'prefs.php' if staff is me else 'user.php?op=search&q=Dies')
                    body = self.post(staff, self.form(body, address))
                    asked_form = Tree(body).root.one('section', 'rz-staff-question').one('form')
                    status, _, body = staff.request(asked_form.attrs['action'], {i.attrs['name']: i.attrs.get('value', '') for i in asked_form.find('input', type='hidden')})
                    self.assertEqual(303 if staff is me else 200, status, body[:600])
                self.assertEqual(f'{clan} ', self.query("SELECT value FROM settings WHERE setting='fixture_clan_ended'")[0]['value'], 'the hook is called once')
                self.assertEqual([], self.query('SELECT acctid FROM accounts WHERE acctid=?', [me.acctid]))
                self.assertEnded(clan, asked, watch, other, EMPTY_LETTER)
                self.setting('fixture_clan_does', '')

    def unmade(self, staff, who, login):
        """A character deleted by the staff, by way of the question."""
        body = self.post(staff, self.form(self.get(staff, f'user.php?op=search&q={login}'), f'user.php?op=del&userid={who}'))
        form = Tree(body).root.one('section', 'rz-staff-question').one('form')
        status, _, body = staff.request(form.attrs['action'], {i.attrs['name']: i.attrs.get('value', '') for i in form.find('input', type='hidden')})
        self.assertEqual(200, status, body[:600])
        self.assertEqual([], self.query('SELECT acctid FROM accounts WHERE acctid=?', [who]))

    def test_a_clan_ends_with_its_last_members_character_whatever_the_rank(self):
        """At once, as when they leave; before maintenance task 89b only with a leader's."""
        staff = self.hero('UnmakesLast', superuser=0xffffff)
        for rank, name in ((MEMBER, 'Member'), (OFFICER, 'Officer'), (LEADER, 'Leader'), (FOUNDER, 'Founder')):
            with self.subTest(name):
                clan, asked, watch, other = self.ending('Last' + name)
                last = self.mate(f'Last{name}Me', clan, rank)
                self.setting('fixture_clan_does', 'ends')
                self.setting('fixture_clan_ended', '')
                self.unmade(staff, last, f'Last{name}Me')
                self.assertEqual(f'{clan} ', self.query("SELECT value FROM settings WHERE setting='fixture_clan_ended'")[0]['value'], 'the hook is called once')
                self.assertEnded(clan, asked, watch, other, EMPTY_LETTER)
                self.setting('fixture_clan_does', '')

    def test_who_leads_when_a_members_character_is_deleted_and_others_stay(self):
        """The highest of them after a leader and after a founder, where no leader or founder stays (maintenance tasks 89b and 91),
        among equals who was there first. After anybody else nobody's rank changes. The clan stands, with whoever had asked to join it."""
        staff = self.hero('UnmakesOne', superuser=0xffffff)
        cases = (
            ('Founder', FOUNDER, ((MEMBER, 9), (OFFICER, 3)), (MEMBER, LEADER)),
            ('Founder', FOUNDER, ((OFFICER, 3), (OFFICER, 9)), (OFFICER, LEADER)),
            ('Founder', FOUNDER, ((MEMBER, 9), (MEMBER, 3)), (LEADER, MEMBER)),
            ('Founder', FOUNDER, ((LEADER, 3), (OFFICER, 9)), (LEADER, OFFICER)),
            ('Founder', FOUNDER, ((FOUNDER, 3), (OFFICER, 9)), (FOUNDER, OFFICER)),
            ('Leader', LEADER, ((MEMBER, 9), (OFFICER, 3)), (MEMBER, LEADER)),
            ('Leader', LEADER, ((LEADER, 3), (OFFICER, 9)), (LEADER, OFFICER)),
            # 1.1.2 made this founder a leader, and nothing in the game makes a founder.
            ('Leader', LEADER, ((OFFICER, 9), (FOUNDER, 3)), (OFFICER, FOUNDER)),
            ('Leader', LEADER, ((LEADER, 9), (FOUNDER, 3)), (LEADER, FOUNDER)),
            ('Officer', OFFICER, ((MEMBER, 9), (OFFICER, 3)), (MEMBER, OFFICER)),
            ('Officer', OFFICER, ((LEADER, 3), (MEMBER, 9)), (LEADER, MEMBER)),
            ('Member', MEMBER, ((MEMBER, 9), (MEMBER, 3)), (MEMBER, MEMBER)),
            ('Member', MEMBER, ((FOUNDER, 3), (OFFICER, 9)), (FOUNDER, OFFICER)),
        )
        self.setting('fixture_clan_does', 'ends')
        self.setting('fixture_clan_ended', '')
        for number, (name, rank, others, after) in enumerate(cases):
            with self.subTest(gone=name, others=others):
                clan, asked, watch, other = self.ending(f'Stay{number}')
                gone = self.mate(f'Stay{number}Gone', clan, rank)
                staying = [self.mate(f'Stay{number}N{i}', clan, held, joined=days) for i, (held, days) in enumerate(others)]
                self.unmade(staff, gone, f'Stay{number}Gone')
                self.assertEqual(list(after), [self.clanstate(who)[1] for who in staying])
                self.assertEqual([(clan, APPLICANT)] * 2, [self.clanstate(who) for who in asked])
                self.assertEqual(sorted([clan, watch]), sorted(int(row['clanid']) for row in self.clans()))
                self.assertEqual([[]] * 5, [self.letters(who) for who in (*staying, *asked, other)])
        self.assertEqual('', self.query("SELECT value FROM settings WHERE setting='fixture_clan_ended'")[0]['value'], 'no clan ended')
        self.setting('fixture_clan_does', '')

    def test_leaving_when_the_clan_changed_since_the_question(self):
        clan = self.clan()
        other = self.mate('ChangeOther', clan, MEMBER, name='Page Other')
        me = self.hero('ChangeMe', clan, LEADER)
        refused = self.hero('ChangeRefused', clan, MEMBER)
        lines, answered = self.ask_to_leave(me)
        self.refusals(me, answered, refused, 'clan.php?op=withdraw')
        lines, answered = self.ask_to_leave(me)
        # The others leave: the clan would now be deleted, which the question did not say.
        self.put(other, clanid=0)
        self.put(refused.acctid, clanid=0)
        before = self.state()
        self.allow(me.acctid, answered[0])
        self.assertEqual(409, me.request(*answered)[0])
        self.assertEqual(before, self.state())
        # A rank change since the question: refused.
        self.put(other, clanid=clan, clanrank=MEMBER)
        lines, answered = self.ask_to_leave(me)
        self.put(me.acctid, clanrank=OFFICER)
        before = self.state()
        self.allow(me.acctid, answered[0])
        self.assertEqual(409, me.request(*answered)[0])
        self.assertEqual(before, self.state())
        # Another answer than 1 is refused.
        lines, answered = self.ask_to_leave(me)
        self.post(me, (answered[0], {**answered[1], 'confirmed': '2'}), 400)
        self.assertEqual((clan, OFFICER), self.clanstate(me.acctid))

    # A host's own ranks, names in colors, the frame ------------------------------------------------------------------

    def test_a_hosts_own_ranks_with_their_colors(self):
        clan = self.clan()
        me = self.hero('RankMe', clan, FOUNDER, name='Rowan')
        officer = self.mate('RankMaren', clan, OFFICER, name='Maren')
        self.mate('RankBran', clan, MEMBER, name='Brannock')
        self.setting('fixture_clan_does', 'ranks record')
        body = self.get(me, 'clan.php?op=membership')
        found = {r['name']: r for r in rows(body)}
        self.assertEqual(('Warden', ['Promote to Ealdor', 'Demote to Sworn', 'Remove from Clan']), (found['Maren']['chip'], [w for w, _ in found['Maren']['buttons']]))
        self.assertEqual('Promote to Warden, Brannock', found['Brannock']['buttons'][0][1])
        self.assertIn("<span>Promote to <span class='colLtGreen'>Ealdor</span></span></button>", body)
        self.assertIn('<span class="rz-chip"><span class=\'colLtRed\'>Warden</span></span>', body)
        hook = [args for name, args in self.hooks(me) if name == 'clanranks']
        self.assertEqual([clan], [int(args['clanid']) for args in hook])
        body = self.press_member(me, self.get(me, 'clan.php?op=membership'), officer, 'demote')
        self.assertEqual(['Maren is a Sworn now.'], done(body))
        body = self.get(me, f'clan.php?detail={clan}')
        self.assertIn('<span class="rz-chip"><span class=\'colLtMagenta\'>Sworn</span></span>', body)
        self.assertEqual(['You lose your rank of Founder.'], self.ask_to_leave(me)[0][:1])

    def test_names_in_colors_in_each_list_letter_and_button(self):
        name, shown = '`^Sir `@Gale`0 of `&Ash', 'Sir Gale of Ash'
        clan = self.clan(motd='x')
        me = self.hero('ColorMe', clan, LEADER)
        member = self.mate('ColorMate', clan, MEMBER, name=name)
        asker = self.mate('ColorAsker', clan, APPLICANT, name=name)
        outsider = self.hero('ColorOutsider')
        markup = "<span class='colLtYellow'>Sir </span><span class='colLtGreen'>Gale</span> of <span class='colLtWhite'>Ash</span>"
        for client, address in ((me, 'clan.php?op=membership'), (outsider, f'clan.php?detail={clan}')):
            with self.subTest(address):
                body = self.get(client, address)
                self.assertEqual(2, body.count(markup), said(body))
                self.assertNotIn('`^', said(body))
        body = self.get(me, 'clan.php?op=membership')
        found = rows(body)
        self.assertEqual(f'Accept, {shown}', found[0]['buttons'][0][1])
        self.assertEqual(f'Manage, {shown}', found[-1]['manage'])
        body = self.press_member(me, body, asker, 'promote')
        self.assertEqual([f'{shown} is in the clan.'], done(body))
        self.put(me.acctid, name=name)
        self.put(member, name=name)
        body = self.press_member(me, self.get(me, 'clan.php?op=membership'), member, 'remove')
        self.assertEqual([(OUT_LETTER[:1], [OUT_LETTER[1], name, 'Order of the Ember'])], self.letters(member))

    def test_the_dead_keep_their_links_and_a_far_village_keeps_its_way(self):
        clan = self.clan()
        self.mate('FarOne', clan, LEADER)
        me = self.hero('FarMe', alive=0, hitpoints=0)
        body = self.get(me, f'clan.php?detail={clan}', 'Order of the Ember')
        self.assertEqual(('The Shades', 'shades.php'), wayout(body))
        self.assertEqual(['List Clans', 'Return to the Shades'], menu(body))
        # A dead member keeps the way back to the hall and the list, as before.
        self.put(me.acctid, clanid=clan, clanrank=MEMBER)
        body = self.get(me, 'clan.php?op=membership', 'Order of the Ember')
        self.assertEqual(['List Clans', 'Clan Hall', 'Return to the Shades'], menu(body))
        # With Multiple Cities on, a village that is neither home nor the capital has no halls: its way out, as before.
        self.put(me.acctid, alive=1, hitpoints=50, location='Glorfindal')
        body = self.get(me, 'clan.php?op=membership', 'Order of the Ember')
        self.assertEqual(('Glorfindal', 'village.php'), wayout(body))
        self.assertNotIn('clan.php', [a.split('?')[0] for a in self.read(self.row(me)['allowednavs']) if a == 'clan.php'])

    def test_a_hosts_older_template_and_the_safe_frame_have_every_page(self):
        clan = self.clan(motd='Word', desc='About')
        self.mate('FrameAsker', clan, APPLICANT)
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster|strip|wayout', 48):
            me = self.hero('FrameOld', clan, LEADER)
            for address in ('clan.php', 'clan.php?op=membership', 'clan.php?op=motd', 'clan.php?op=list', f'clan.php?detail={clan}', 'clan.php?op=waiting', 'clan.php?op=withdrawconfirm'):
                with self.subTest(address):
                    body = self.get(me, address)
                    self.assertIn('</main>', body)
            self.assertEqual(1, len(rows(self.get(me, 'clan.php?op=list'))))
            me2 = self.hero('FrameNew', gold=20000, gems=20)
            self.assertEqual(LEAD, lead(self.get(me2, 'clan.php')))
            self.assertEqual(1, len(forms(self.get(me2, 'clan.php?op=new'))))
        template = ROOT / 'templates/resurrection.htm'
        kept = template.read_text()
        try:
            template.write_text('<!--!header-->not a template')
            me3 = self.hero('FrameSafe', clan, LEADER)
            for address in ('clan.php', 'clan.php?op=membership', 'clan.php?op=motd'):
                with self.subTest('safe ' + address):
                    body = self.get(me3, address)
                    self.assertIn('Order of the Ember' if address != 'clan.php?op=motd' else "The Clan&#039;s Words", body)
        finally:
            template.write_text(kept)
        # The refused template is logged, and nothing else is.
        log = self.error_log.read_text().splitlines()
        self.assertEqual([], [line for line in log if 'the safe frame is used' not in line])
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
