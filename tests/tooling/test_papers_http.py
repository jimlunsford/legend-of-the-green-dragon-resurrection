"""Mail, and the papers as pages of the game (maintenance task 70; docs/UI-DESIGN-SPEC.md, "Papers" and "Your mail"), played
over HTTP as a player plays them.

- A paper (the mail, the Message of the day, the petition, the help) changes nothing of the page the player left, and "Back
  to the Game" shows that page again, with links and forms that work once.
- Mail's count and the MoTD's dot on a page shown again are the ones of that moment.
- A page with a part that is the player's alone is opened again by its own address, once, and tells nobody why.
- Your letters, one of them, deleting them, writing one; each refusal keeps the words; what the game stores for an answer.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A module of this file's stands for a
host's: it speaks in the papers' hooks and adds links, and its pages have a part that is the player's alone, whom they follow and block
(The Crier's Board's had, until its module went in maintenance task 101).
"""
import base64
import html
import json
import re
import threading
import time
import unittest
import urllib.parse

import test_event_pages_http as events
import test_fight_page_http as fights
from page_record import VILLAGE_NAV, put_back
from test_account_mail_http import Client
from test_account_recovery_http import CSRF
from test_dead_pages_http import words

ROOT = fights.ROOT
FIXTURE = 'resurrectionpapersfixture'
OWN = f'runmodule.php?module={FIXTURE}&op='
HELP = 'runmodule.php?module=cities&op=faq'
PAPERS = {'mail.php': 'Your Mail', 'mail.php?op=address': 'Write a Letter', 'mail.php?op=pick': 'Pick Letters to Delete', 'motd.php': 'Message of the Day', 'petition.php': 'Ask for Help',
          'petition.php?op=faq': 'New Player Help', 'petition.php?op=faq1': 'How the Game Works', 'petition.php?op=faq2': 'How the Game Works, with Spoilers',
          'petition.php?op=faq3': 'Technical Questions', 'petition.php?op=primer': 'New Player Primer', HELP: 'Travel and the Other Villages'}
BACK = ('Back to the Game', 'badnav.php')
# A part of the help leads back to the help since maintenance task 72.
PARTS = [address for address in PAPERS if address == HELP or address.startswith('petition.php?op=') and address != 'petition.php?op=faq']
TO_HELP = ('Help', 'petition.php?op=faq')
YOURS = ('Your Mail', 'mail.php')
NOTE = 'A secret was shown here once. It is not kept, so it cannot be shown again.'
MARK = re.compile(r'<!--rz-kept-mark:([a-z]+):([A-Za-z0-9+/=]*)-->')
EXPIRED = 'This letter was sent already, or its page is too old. This press sent nothing.'
CHANGED = 'Something about this letter changed while you were writing. Nothing was sent. Copy your words and write it again.'
CHANGED_AGAIN = 'Something about this letter changed while you were writing. Nothing was sent. Read it over and send it again.'
OLD_FORM = 'That form is too old to use. Nothing was sent.'
GAMEMASTER = 67108864  # SU_IS_GAMEMASTER (lib/constants.php)
STAFF = 0x1fffff  # every flag of a page of the staff's
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Papers Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	global $session;
	if ($hook==='header-popup' && getsetting('fixture_papers',0)) output("`2The papers' header line.`0`n");
	if ($hook==='footer-popup' && getsetting('fixture_papers',0)) $args['bodyad'][] = '<p>The papers\' footer line.</p>';
	if ($hook==='everyfooter' && getsetting('fixture_papers',0)) { addnav('Fixture Place','stables.php'); $args['bodyad'][] = '<p>Every page\'s line.</p>'; }
	if ($hook==='mailfunctions') { savesetting('fixture_papers_args', json_encode($args)); if (getsetting('fixture_papers',0)) $args[] = ['runmodule.php?module=NAME&amp;a=1', 'Carrier `^Pigeons`0']; }
	if ($hook==='village' && getsetting('fixture_papers',0)) { addnav('Letters'); addnav('8?The Post','mail.php?op=address',false,true); addnav('9?Elsewhere','runmodule.php?module=NAME',false,true,'300x200'); }
	return $args;
}
// Its pages by op: 'own' with a form that follows, 'following', 'blocked' and 'player', each with a part that is the player's alone (resurrection_private_output()), and the press 'follow'.
function NAME_run(){
	global $session;
	$op = (string)httpget('op');
	if ($op === '') { popup_header('A Window'); output('Its own.'); popup_footer(); return; }
	require_once 'lib/posts.php';
	$uid = (int)$session['user']['acctid'];
	$text = static fn ($words) => htmlspecialchars((string)full_sanitize((string)$words), ENT_QUOTES);
	$names = static fn ($table, $mine, $theirs) => implode(', ', array_column(db_query('SELECT a.name FROM '.db_prefix($table).' AS f JOIN '.db_prefix('accounts')." AS a ON a.acctid=f.$theirs WHERE f.$mine=? ORDER BY a.acctid", true, [$uid]), 'name'));
	$button = static function ($id, $words) { addnav('', 'runmodule.php?module=NAME&op=follow'); return "<form action='runmodule.php?module=NAME&amp;op=follow' method='POST'>".resurrection_csrf_field()."<input type='hidden' name='id' value='".(int)$id."'><button type='submit' class='button'>$words</button></form>"; };
	$done = '';
	if ($op === 'follow') {
		\Resurrection\Security\Csrf::requirePost($_SESSION, $_SERVER['REQUEST_METHOD'], $_POST['csrf_token'] ?? null);
		$done = 'You now follow '.$text(resurrection_follow((int)httppost('id'), true)['name'] ?? '').'.';
	}
	$id = (int)httpget('id');
	$other = $op === 'player' ? (db_query('SELECT acctid,name FROM '.db_prefix('accounts').' WHERE acctid=? AND locked=0', true, [$id])[0] ?? null) : null;
	if ($op === 'player' && $other === null) resurrection_refuse_page(404, 'There is no such player here.', 'Their Own', 'There is no such player here.', ['To the Village', 'village.php']);
	page_header('Their Own');
	rawoutput('<p>A page with a part of its own.</p>');
	if ($op === 'own' || $op === 'follow') { $one = (int)(db_query('SELECT MIN(acctid) AS n FROM '.db_prefix('accounts').' WHERE acctid<>? AND login LIKE ?', true, [$uid, 'Papers%Other'])[0]['n'] ?? 0); rawoutput($button($one, 'Follow')); resurrection_private_output("<p>$done You follow: ".$text($names('account_follows', 'follower', 'followed')).'</p>'); }
	if ($op === 'following') resurrection_private_output('<h2>Players You Follow</h2><p>'.$text($names('account_follows', 'follower', 'followed')).'</p>');
	if ($op === 'blocked') { $blocked = $names('account_blocks', 'blocker', 'blocked'); resurrection_private_output('<p>'.($blocked === '' ? 'You have not blocked anyone.' : $text($blocked)).'</p>'); }
	if ($op === 'player') { addnav('', 'runmodule.php?module=NAME&op=follow'); rawoutput('<p>'.$text($other['name']).'</p>'); resurrection_private_output($button($id, resurrection_follows($id) ? 'Unfollow' : 'Follow')); }
	addnav('V?Return to the Village', 'village.php');
	page_footer();
}
"""


def attribute(tag, name):
    found = re.search(r'(?<![\w-])' + name + r'''=(?:"([^"]*)"|'([^']*)')''', tag)
    return html.unescape(found[1] if found[1] is not None else found[2]) if found else None


def forms(body):
    """Each form of the page: (its address, its fields as a browser would send them, its markup)."""
    found = []
    for tag, inner in re.findall(r'(?s)(<form\b[^>]*>)(.*?)</form>', body):
        fields = {}
        for box in re.findall(r'<input\b[^>]*>', inner):
            name = attribute(box, 'name')
            if name and attribute(box, 'type') not in ('checkbox', 'radio', 'submit'):
                fields[name] = attribute(box, 'value') or ''
        for area, typed in re.findall(r'(?s)(<textarea\b[^>]*>)\n?(.*?)</textarea>', inner):
            if attribute(area, 'name'):
                fields[attribute(area, 'name')] = html.unescape(typed)
        found.append((attribute(tag, 'action'), fields, tag + inner))
    return found


def main(body):
    return body[body.index('<h1'):body.index('</main>')]


def said(body):
    """The page's main part as a reader sees it, its title and its way out included."""
    return re.sub(r'\s+([.,;:?!)])', r'\1', words(re.sub(r'(?s)<!--.*?-->|<svg.*?</svg>', '', main(body))))


def wayout(body):
    return events.wayout(body)


def why(body):
    found = re.search(r'(?s)<div class="rz-refused" role="alert">(.*?)</div>', body)
    return words(found[1]) if found else None


def done(body):
    found = re.findall(r'<p class="rz-donenote" role="status">([^<]*)</p>', body)
    return html.unescape(found[0]) if found else None


def letters(body):
    """Each row: (subject, who and when, whether it is new, its picture, where it leads or the number it picks)."""
    found = []
    for row in re.findall(r'(?s)<li>(<(?:a|label) class="rz-letter.*?</(?:a|label)>)</li>', body):
        picture = re.search(r'<img src="([^"?]+)', row)
        found.append((words(re.search(r'(?s)<b>(.*?)</b>', row)[1]), words(re.search(r'(?s)<small>(.*?)</small>', row)[1]), 'rz-letter-mark' in row,
                      picture[1] if picture else None, attribute(re.search(r'<a [^>]*>', row)[0], 'href') if row.startswith('<a') else attribute(re.search(r'<input[^>]*>', row)[0], 'value')))
        assert ('rz-letter-new' in row) == ('rz-letter-mark' in row), row
    return found


def bare(page):
    """A page without what is another each time: its tokens, its counters, its times and its two marks."""
    page = MARK.sub('[mark]', page)
    page = re.sub(r"(?s)<a href='(?:mail|motd|feed)\.php' class='rz-control .*?</a>|<a class=\"rz-tab\" href=\"feed\.php\">.*?</a>", '[mark]', page)
    page = re.sub(r'rz-kept-csrf|rz-kept-action-[a-f0-9]+|\b[a-f0-9]{64}\b', '[token]', page)
    page = re.sub(r'<p class="rz-donenote"[^>]*>[^<]*</p>\n?', '', page)
    page = re.sub(r'([?&]|&amp;|\\u0026)c=[0-9]+-[0-9]{6}', '', page)
    page = re.sub(r'Next new day in \w+ \w+|Page gen: [^<]*', '', page)
    return re.sub(r'<time[^>]*>[^<]*</time>', '', page)


class PapersHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'older_template',
                  'foe', 'stored_fight', 'journey'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.file = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.file.open('x') as out:
            out.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        for hook in ('header-popup', 'footer-popup', 'everyfooter', 'mailfunctions', 'village'):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        cls.kept_motd = cls.query('SELECT * FROM motd')

    @classmethod
    def tearDownClass(cls):
        try:
            cls.file.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query("UPDATE modules SET active=1 WHERE modulename IN (?,'fairy')", [FIXTURE])
        for name, value in (('fixture_papers', 0), ('villagename', 'Degolburg'), ('innname', "The Boar's Head Inn"), ('mailsizelimit', 1024), ('inboxlimit', 50), ('onlyunreadmails', 1), ('oldmail', 14),
                            ('mail_send_limit', 100), ('mail_send_window', 600), ('allowclans', 1), ('villagechance', 0), ('innchance', 0)):
            self.setting(name, value)

    def tearDown(self):
        ids = ','.join(str(i) for i in self.made) or '0'
        # A letter's sender can be a name, which MySQL refuses to compare with a number here (maintenance task 88's follow-up).
        senders = ','.join(f"'{i}'" for i in self.made) or "'0'"
        self.query(f'DELETE FROM mail WHERE msgfrom IN ({senders}) OR originator IN ({ids})')
        self.query(f'DELETE FROM petitions WHERE author IN ({ids})')
        self.query(f'DELETE FROM commentary WHERE author IN ({ids})')
        for table in ('account_follows', 'account_blocks'):
            self.query('DELETE FROM ' + table)
        self.query('DELETE FROM motd WHERE motdauthor=?', [4294967])
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def hero(self, login, **fields):
        return self.player(login, **{**dict(level=8, hitpoints=73, maxhitpoints=96, gold=20000, gems=5, turns=60, name=login, title=''), **fields})

    def show(self, client, address, title=None, status=200):
        self.allow(client.acctid, address)
        return self.page(client.request(address), status, title)

    def open(self, client, address, title=None, status=200, data=None):
        """An address outside forced navigation, as a link of any page leads there."""
        answer = client.request(address, data)
        # Two answers of the technical help quote PHP's own warnings.
        if address == 'petition.php?op=faq3':
            answer = (answer[0], answer[1], answer[2].replace('Warning: mysql_', 'mysql_'))
        return self.page(answer, status, title)

    def back(self, client):
        return self.page(client.request('badnav.php'))

    def left(self, client):
        """What a paper leaves alone: the kept page, the links it allows, where the player goes back to, and the statistics."""
        row = self.row(client)
        return {'kept': self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid])[0]['output'],
                **{name: row[name] for name in ('allowednavs', 'restorepage', 'gentime', 'gentimecount', 'gensize', 'lastnewday', 'gold', 'gems', 'turns', 'hitpoints', 'badguy', 'specialinc')}}

    def letter(self, to, sender, subject='A subject', body='Some words.', ago=0, seen=0, now=None):
        """A letter in the mail table, `ago` seconds old, by the clock or as of `now`: its number."""
        sent = time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime((time.time() if now is None else now) - ago))
        self.query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen,originator) VALUES (?,?,?,?,?,?,0)', [str(sender), to, subject, body, sent, seen])
        return int(self.query('SELECT MAX(messageid) AS n FROM mail')[0]['n'])

    def mails(self, to):
        return self.query('SELECT messageid,msgfrom,subject,body FROM mail WHERE msgto=? ORDER BY messageid', [to])

    def form(self, body, address):
        for action, fields, _ in forms(body):
            if action.split('#')[0] == address:
                return fields
        self.fail(f'no form for {address}: ' + said(body)[:800])

    def write(self, client, address='', **fields):
        """The letter's page and what its form sends with these words."""
        body = self.open(client, address, 'Write a Letter')
        return {**self.form(body, 'mail.php?op=send'), **fields}

    def send(self, client, fields):
        return client.request('mail.php?op=send', fields)

    def sent(self, client, fields, location='mail.php'):
        status, headers, body = self.send(client, fields)
        self.assertEqual((303, location), (status, headers['Location']), words(body)[:800])

    # Back to the Game ---------------------------------------------------------------------------------------------------

    def visits(self, client, papers=('mail.php', 'motd.php', 'petition.php', 'petition.php?op=primer', HELP)):
        """Each paper opened from the page the player stands on, which changes nothing of it."""
        before = self.left(client)
        self.assertNotEqual('', before['kept'])
        for paper in papers:
            body = self.open(client, paper, PAPERS.get(paper))
            self.assertEqual(before, self.left(client), paper)
        return before, body

    def comes_back(self, name, client, body, press, once=True):
        """From the page `body`, to the papers and back: the same page, and its next press works, a form's once."""
        with self.subTest(name):
            before, _ = self.visits(client)
            again = self.back(client)
            self.assertEqual(bare(body), bare(again))
            after = self.left(client)
            for thing in ('kept', 'allowednavs', 'restorepage'):
                self.assertEqual(before[thing], after[thing], thing)
            if press.startswith('POST '):
                fields = self.form(again, press[5:])
                status, headers, answer = client.request(press[5:], fields)
                self.assertIn(status, (200, 302, 303), words(answer)[:600])
                if once:
                    self.assertEqual(409, client.request(press[5:], fields)[0])
                return answer
            link = next((found for found in (attribute(tag, 'href') for tag in re.findall(r'<a\b[^>]*>', again)) if found and re.sub(r'[?&]c=[0-9-]+\Z', '', found) == press), None)
            self.assertIsNotNone(link, said(again)[:600])
            status, headers, answer = client.request(link)
            self.assertFalse(status == 302 and headers['Location'] == 'badnav.php', link)
            self.assertIn(status, (200, 302), words(answer)[:600])

    def test_back_to_the_game_shows_the_page_the_player_left(self):
        client = self.hero('PapersRowan')
        self.comes_back('the village', client, self.show(client, 'village.php'), 'bank.php')
        self.comes_back('the forest', client, self.show(client, 'forest.php'), 'POST forest.php?op=search')
        self.put(client.acctid, badguy='', turns=60)
        self.stored_fight(client, 'forest', self.foe(fights.ETTIN, 900, 900), hitpoints=5000, maxhitpoints=5000)
        fight = self.show(client, 'forest.php?op=fight')
        self.comes_back('a fight', client, fight, 'POST forest.php?op=fight', once=False)
        self.put(client.acctid, badguy='', turns=60, hitpoints=96, maxhitpoints=96)
        forest = self.show(client, 'forest.php')
        search = self.page(client.request('forest.php?op=search', self.form(forest, 'forest.php?op=search')))
        self.assertIn('rz-battle', search)
        self.comes_back('a fight after a search', client, search, 'POST forest.php?op=fight', once=False)
        self.put(client.acctid, badguy='', turns=60, hitpoints=96, maxhitpoints=96, alive=1)
        bank = self.show(client, 'bank.php')
        self.comes_back('the bank', client, bank, 'POST ' + next(action for action, _, _ in forms(bank) if 'deposit' in action))
        self.comes_back('the inn', client, self.show(client, 'inn.php'), 'village.php')
        self.comes_back('the clan halls', client, self.show(client, 'clan.php'), 'village.php')

    def test_back_to_the_game_in_a_shop_and_after_a_round(self):
        client = self.hero('PapersBuyer', weapon='Fists', weapondmg=0, attack=8)
        shop = self.show(client, 'weapons.php')
        buy = next(action for action, _, _ in forms(shop) if 'op=buy' in action)
        self.comes_back('the weapon shop', client, shop, 'POST ' + buy)
        shop = self.show(client, 'weapons.php')
        bought = self.page(client.request(buy, next(fields for action, fields, _ in forms(shop) if action == buy)))
        self.comes_back('the weapon shop after buying', client, bought, 'village.php')
        self.stored_fight(client, 'forest', self.foe(fights.ETTIN, 900, 900), hitpoints=5000, maxhitpoints=5000)
        fight = self.show(client, 'forest.php?op=fight')
        after = self.page(client.request('forest.php?op=fight', self.form(fight, 'forest.php?op=fight')))
        self.assertIn('rz-battle-round', after)
        self.comes_back('a fight after a round', client, after, 'POST forest.php?op=fight', once=False)

    def test_back_to_the_game_for_the_dead_a_new_day_and_a_new_player(self):
        dead = self.hero('PapersDead', alive=0, hitpoints=0)
        self.comes_back('the Shades', dead, self.show(dead, 'shades.php'), 'graveyard.php')
        # A new day that waits: a paper does not begin it, and the way back does, as it did.
        early = self.hero('PapersEarly')
        village = self.show(early, 'village.php')
        self.put(early.acctid, lastnewday='1999-01-01')
        self.visits(early)
        status, headers, _ = early.request('badnav.php')
        self.assertEqual((302, 'newday.php'), (status, headers['Location']))
        day = self.page(early.request('newday.php'))
        self.assertNotEqual(bare(village), bare(day))
        way = [re.sub(r'[?&]c=[0-9-]+\Z', '', attribute(tag, 'href')) for tag in re.findall(r'<a\b[^>]*>', main(day)) if 'rz-button-primary' in tag] or ['POST ' + action for action, _, _ in forms(day)]
        way = way[0]
        self.comes_back('a new day', early, day, way)
        # A new player's race, then their specialty.
        new = self.hero('PapersNew')
        self.put(new.acctid, race='', specialty='', age=0, lastnewday='1999-01-01')
        self.allow(new.acctid, 'newday.php')
        race = self.page(new.request('newday.php'))
        choice = next(action for action, fields, _ in forms(race) if 'setrace' in fields)
        answer = self.comes_back("a new player's race", new, race, 'POST ' + choice, once=False)
        answer = answer or self.page(new.request('newday.php'))
        choice = next(action for action, fields, _ in forms(answer) if 'setspecialty' in fields)
        self.comes_back("a new player's specialty", new, answer, 'POST ' + choice, once=False)

    def test_back_to_the_game_for_staff_and_in_an_event(self):
        staff = self.hero('PapersStaff', superuser=STAFF)
        home = self.show(staff, 'superuser.php')
        self.assertIn('rz-staff', home)
        # The staff's Message of the day opens in the same tab too, and its way back is Staff home.
        motd = [tag for tag in re.findall(r'<a\b[^>]*>', home) if attribute(tag, 'href') == 'motd.php']
        self.assertEqual(1, len(motd))
        self.assertNotIn('_blank', motd[0])
        self.comes_back('Staff home', staff, home, 'stats.php')
        client = self.hero('PapersFairy')
        self.put(client.acctid, specialinc='module:fairy')
        event = self.show(client, 'forest.php', 'A Fairy')
        self.comes_back('an event', client, event, 'POST forest.php?op=give')

    def test_what_is_done_on_a_paper_leaves_the_page_alone(self):
        client, other = self.hero('PapersActs'), self.account('PapersActsOther')
        self.query('INSERT INTO motd (motdtitle,motdbody,motddate,motdauthor) VALUES (?,?,?,?)', ['Fixture', 'Words', '2026-01-01 00:00:00', 4294967])
        numbers = [self.letter(client.acctid, other) for _ in range(4)]
        village = self.show(client, 'village.php')
        before = self.left(client)
        def same(name, answer, status):
            self.assertEqual(status, answer[0], (name, words(answer[2])[:500]))
            self.assertEqual(before, self.left(client), name)
        same('read', client.request(f'mail.php?op=read&id={numbers[0]}'), 200)
        same('sent', self.send(client, self.write(client, 'mail.php?op=write&to=PapersActsOther', subject='Hi', body='There.')), 303)
        same('refused', self.send(client, self.write(client, 'mail.php?op=write&to=PapersActsOther', subject='Hi', body='x' * 2000)), 409)
        same('no such player', client.request('mail.php?op=write', {'to': 'nobody of that name'}), 200)
        same('no such letter', client.request('mail.php?op=read&id=4000000000'), 404)
        letter = self.open(client, f'mail.php?op=read&id={numbers[0]}')
        same('asked', client.request('mail.php?op=del', self.form(letter, 'mail.php?op=del')), 200)
        same('deleted', client.request('mail.php?op=del', {**self.form(letter, 'mail.php?op=del'), 'confirmed': '1'}), 303)
        pick = self.form(self.open(client, 'mail.php?op=pick'), 'mail.php?op=process')
        same('none picked', client.request('mail.php?op=process', pick), 400)
        same('picked', client.request('mail.php?op=process', {**pick, 'msg[]': str(numbers[1])}), 303)
        same('unread', client.request('mail.php?op=unread', {'csrf_token': pick['csrf_token'], 'id': str(numbers[2])}), 303)
        same('a form too old', client.request('mail.php?op=del', {'csrf_token': '0' * 64, 'id': str(numbers[2])}), 403)
        motd = self.open(client, 'motd.php')
        talk = next((action, fields) for action, fields, inner in forms(motd) if 'insertcommentary' in fields or 'name="insertcommentary"' in inner or "name='insertcommentary'" in inner)
        same('a comment', client.request(talk[0], {**talk[1], 'insertcommentary': 'Hello, papers.'}), 200)
        self.assertEqual(1, len(self.query("SELECT commentid FROM commentary WHERE author=? AND section='motd'", [client.acctid])))
        same('no such month', client.request('motd.php?month=x'), 400)
        petition = self.form(self.open(client, 'petition.php'), 'petition.php?op=submit')
        same('an empty petition', client.request('petition.php?op=submit', {**petition, 'description': ''}), 400)
        # The refused form was used once; the page has another, and what it sent is a page of its own (maintenance task 71).
        petition = self.form(self.open(client, 'petition.php'), 'petition.php?op=submit')
        same('a petition', client.request('petition.php?op=submit', {**petition, 'description': 'Help.'}), 303)
        same('a petition that is sent', client.request('petition.php?op=sent'), 200)
        same("a form's address with no form", client.request('petition.php?op=submit'), 403)
        self.assertEqual(bare(village), bare(self.back(client)))

    # The marks ----------------------------------------------------------------------------------------------------------

    def marks(self, body):
        """What Mail and the MoTD say in the header: (Mail's words, its badge), (the MoTD's words, whether it has the dot)."""
        controls = {found[0]: found[1] for found in re.findall(r"(?s)<a href='(mail|motd)\.php' class='rz-control (.*?)</a>", body)}
        badge = re.search(r"<span class='rz-badge' aria-hidden='true'>(\d+)</span>", controls['mail'])
        return (attribute('<a ' + controls['mail'], 'aria-label'), badge[1] if badge else None), (attribute('<a ' + controls['motd'], 'aria-label'), 'rz-badge-dot' in controls['motd'])

    def test_the_marks_are_the_moments(self):
        client, other = self.hero('PapersMarks', lastmotd='2020-01-01 00:00:00'), self.account('PapersMarksOther')
        self.setting('fixture_papers', 0)
        self.query('INSERT INTO motd (motdtitle,motdbody,motddate,motdauthor) VALUES (?,?,?,?)', ['Fixture', 'Words', '2090-01-01 00:00:00', 4294967])
        number = self.letter(client.acctid, other)
        village = self.show(client, 'village.php')
        unread = (('Ye Olde Mail: 1 new, 0 old', '1'), ('MoTD (unread)', True))
        self.assertEqual(unread, self.marks(village))
        kept = self.left(client)['kept']
        # The copy says neither, but in its markers, for the staff's view of the page as it was; the feed's two have their words without the number (maintenance task 97).
        self.assertNotIn('Ye Olde Mail', kept)
        self.assertNotIn('MoTD (unread)', kept)
        marks = MARK.findall(kept)
        self.assertEqual({'feed', 'feedtab', 'mail', 'motd'}, {name for name, _ in marks})
        self.assertTrue(all(('rz-tab' if name == 'feedtab' else 'rz-control') in base64.b64decode(held).decode() for name, held in marks))
        self.assertEqual(unread, self.marks(self.back(client)))
        self.open(client, f'mail.php?op=read&id={number}')
        again = self.back(client)
        self.assertEqual((('Ye Olde Mail: 0 new, 1 old', None), ('MoTD (unread)', True)), self.marks(again))
        self.assertNotRegex(again, r"class='rz-control[^']*hotmotd[^']*' aria-label='Ye Olde Mail")
        self.open(client, 'motd.php')
        self.assertEqual((('Ye Olde Mail: 0 new, 1 old', None), ('MoTD', False)), self.marks(self.back(client)))
        self.letter(client.acctid, other)
        self.letter(client.acctid, other)
        again = self.back(client)
        self.assertEqual((('Ye Olde Mail: 2 new, 1 old', '2'), ('MoTD', False)), self.marks(again))
        self.assertNotIn('rz-kept-mark', again)
        # A copy kept before the markers shows as it is.
        older = village.replace(CSRF.search(village)[1], 'rz-kept-csrf') if CSRF.search(village) else village
        self.query('UPDATE accounts_output SET output=? WHERE acctid=?', [older, client.acctid])
        shown = self.back(client)
        self.assertEqual(unread, self.marks(shown))
        self.assertEqual(bare(village), bare(shown))

    def test_what_staff_see_of_a_players_last_page(self):
        client, staff = self.hero('PapersSeen'), self.hero('PapersSeer', superuser=64)
        self.letter(client.acctid, 0)
        village = self.show(client, 'village.php')
        address = f'user.php?op=lasthit&userid={client.acctid}'
        self.allow(staff.acctid, address)
        status, _, seen = staff.request(address)
        self.assertEqual(200, status)
        self.assertEqual(self.marks(village), self.marks(seen))
        self.assertNotIn('rz-kept', seen)
        self.assertEqual(bare(village), re.sub(r'(name="csrf_token" value|name="action_token" value|csrf_token\' value)="', r'\1="[token]', bare(seen)) if '[token]' in bare(village) else bare(seen))

    # The parts that are the player's alone ------------------------------------------------------------------------------

    def both(self, login='PapersOwn'):
        client = self.hero(login)
        other = self.account(login + 'Other')
        self.put(other, race='Elf', level=4, alive=1, name=login + ' Other')
        return client, other

    def reopened(self, client):
        """badnav.php sends the player to the page's own address: the page there."""
        before = self.left(client)
        navs = self.read(before['allowednavs'])
        status, headers, _ = client.request('badnav.php')
        self.assertEqual(303, status)
        address = headers['Location']
        after = self.left(client)
        self.assertEqual({**navs, address: True}, self.read(after['allowednavs']))
        self.assertEqual({**before, 'allowednavs': ''}, {**after, 'allowednavs': ''})
        return address, self.page(client.request(address))

    def test_a_page_with_a_part_of_the_players_own_is_opened_again(self):
        client, other = self.both()
        self.query('INSERT INTO account_follows (follower,followed,followdate) VALUES (?,?,NOW())', [client.acctid, other])
        # A player's page is a paper since maintenance task 98, which is never kept: the page left is behind it, as behind the letters.
        pages = {OWN + 'own': 'You follow: PapersOwn Other', OWN + 'following': 'Players You Follow PapersOwn Other', OWN + 'blocked': 'You have not blocked anyone.', OWN + f'player&id={other}': 'Unfollow'}
        for address, part in pages.items():
            with self.subTest(address):
                body = self.show(client, address)
                self.assertIn(part, said(body))
                self.assertNotIn(NOTE, body)
                self.visits(client, ('mail.php', f'bio.php?char={other}'))
                where, again = self.reopened(client)
                self.assertEqual(address, where)
                self.assertEqual(bare(body), bare(again))
                # Its own footer keeps it anew: the way back works as often as it is taken.
                self.visits(client, ('petition.php',))
                self.assertEqual(address, self.reopened(client)[0])

    def test_the_answer_to_a_post_and_a_refused_address_show_the_copy(self):
        client, other = self.both('PapersPost')
        body = self.show(client, OWN + 'own')
        follow = next(fields for action, fields, _ in forms(body) if action.endswith('&op=follow'))
        self.allow(client.acctid, OWN + 'follow')
        answer = self.page(client.request(OWN + 'follow', follow))
        self.assertIn('You now follow', said(answer))
        before, _ = self.visits(client, ('mail.php',))
        shown = self.back(client)
        self.assertIn(NOTE, shown)
        self.assertNotIn('You now follow', shown)
        self.assertEqual(before['kept'], self.left(client)['kept'])
        # Its own address refused: the copy, with the links it had and no other, and no circle.
        address = OWN + f'player&id={other}'
        self.show(client, address)
        before = self.left(client)
        self.assertEqual((303, address), (lambda a: (a[0], a[1]['Location']))(client.request('badnav.php')))
        navs = self.read(before['allowednavs'])
        self.query('UPDATE accounts SET allowednavs=? WHERE acctid=?', [self.serialized(navs), client.acctid])
        status, headers, _ = client.request(address)
        self.assertEqual((302, 'badnav.php'), (status, headers['Location']))
        for _ in range(3):
            self.assertIn(NOTE, self.back(client))
        self.assertEqual(before['allowednavs'], self.left(client)['allowednavs'])
        # The address was allowed for that one opening: once it is not followed, the next way back takes it out again.
        self.show(client, address)
        before = self.left(client)
        self.assertEqual(303, client.request('badnav.php')[0])
        self.assertIn(NOTE, self.back(client))
        self.assertEqual(self.read(before['allowednavs']), self.read(self.left(client)['allowednavs']))

    def test_a_module_that_was_turned_off_and_a_player_who_is_gone(self):
        client, other = self.both('PapersGone')
        self.show(client, OWN + 'following')
        self.query('UPDATE modules SET active=0 WHERE modulename=?', [FIXTURE])
        _, body = self.reopened(client)
        self.assertIn('no longer active', said(body))
        self.assertEqual(bare(body), bare(self.back(client)))
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [FIXTURE])
        # The module's page of a player, opened while they were there: once they are locked, or gone, the way back says that there is no such player.
        for change in ('UPDATE accounts SET locked=1 WHERE acctid=?', 'DELETE FROM accounts WHERE acctid=?'):
            self.query('UPDATE accounts SET locked=0 WHERE acctid=?', [other])
            address = OWN + f'player&id={other}'
            self.show(client, address)
            self.query(change, [other])
            status, headers, _ = client.request('badnav.php')
            self.assertEqual((303, address), (status, headers['Location']))
            self.assertIn('There is no such player here.', said(self.page(client.request(address), 404)))
            self.assertIn(client.request('badnav.php')[0], (200, 303))
            # Their own page, a paper, says it or shows them, and changes nothing of the page that was left.
            left = self.left(client)
            body = self.page(client.request(f'bio.php?char={other}'))
            self.assertIn('This character is already deleted.' if 'DELETE' in change else 'PapersGone Other', words(body))
            self.assertEqual(left, self.left(client))

    def test_nothing_tells_staff_whom_a_player_follows_or_blocks(self):
        client, other = self.both('PapersQuiet')
        found = {}
        silent = self.account('PapersQuietOne')
        # The village gives a new player their town, so it is opened before the first look too.
        self.show(client, 'village.php')
        for state, table, columns, whom in (('neither', None, '', 0), ('follows', 'follows', 'follower,followed,followdate', other), ('follows the silent', 'follows', 'follower,followed,followdate', silent),
                                            ('blocks the silent', 'blocks', 'blocker,blocked,blockdate', silent)):
            self.query('DELETE FROM account_follows')
            self.query('DELETE FROM account_blocks')
            if table:
                self.query(f'INSERT INTO account_{table} ({columns}) VALUES (?,?,NOW())', [client.acctid, whom])
            found[state] = {}
            for address in (OWN + 'own', OWN + 'following', OWN + 'blocked', OWN + f'player&id={other}', OWN + f'player&id={silent}'):
                self.show(client, address)
                opened = [self.quiet(client)]
                status, headers, _ = client.request('badnav.php')
                self.assertEqual(303, status)
                opened += [headers['Location'], self.quiet(client)]
                self.page(client.request(headers['Location']))
                found[state][address] = [*opened, self.quiet(client)]
            # A player's page is a paper: nothing of it is kept, whoever's it is, and the page that was left is as it was.
            self.show(client, 'village.php')
            for whose in (other, silent):
                before = self.left(client)
                for address in (f'bio.php?char={whose}', f'bio.php?char={whose}&tab=honors'):
                    self.page(client.request(address))
                    self.assertEqual(before, self.left(client), (state, address))
        for state, pages in found.items():
            for address, told in pages.items():
                self.assertEqual(found['neither'][address], told, (state, address))

    def quiet(self, client):
        """What staff could read of where the player is: the copy, the links and the return page."""
        now = self.left(client)
        return bare(now['kept']), sorted(re.sub(r'[?&]c=[0-9-]+\Z', '', link) for link in self.read(now['allowednavs'])), now['restorepage']

    def test_a_real_secret_is_never_shown_again(self):
        staff = self.hero('PapersSecret', superuser=STAFF)
        asked = self.show(staff, 'configuration.php?op=webcron')
        self.assertIn('webcron_on', str(forms(asked)), said(asked)[:900])
        made = next((action, fields) for action, fields, _ in forms(asked) if 'webcron_on' in action)
        self.allow(staff.acctid, made[0])
        status, headers, body = staff.request(made[0], made[1])
        if 'confirmed' in body and 'rz-ask' in body:
            made = next((action, fields) for action, fields, _ in forms(body) if 'confirmed' in fields)
            self.allow(staff.acctid, made[0])
            status, headers, body = staff.request(made[0], made[1])
        self.assertEqual(200, status, words(body)[:600])
        self.assertIn('webcron.php', body)
        self.assertEqual(200, staff.request('mail.php')[0])
        shown = self.back(staff)
        self.assertIn(NOTE, shown)
        self.assertNotRegex(shown, r'webcron\.php\?[^"\']*=[A-Za-z0-9_-]{20}')
        self.query("DELETE FROM settings WHERE setting LIKE 'webcron%'")

    # The links and the frame --------------------------------------------------------------------------------------------

    def test_every_paper_is_in_the_games_frame(self):
        client = self.hero('PapersFrame')
        self.setting('fixture_papers', 1)
        self.letter(client.acctid, 0)
        for address, title in PAPERS.items():
            with self.subTest(address):
                body = self.open(client, address, title)
                self.assertEqual(YOURS if 'op=' in address and address.startswith('mail') else TO_HELP if address in PARTS else BACK, wayout(body))
                self.assertIn('class="rz-character"', body)
                self.assertIn('PapersFrame', body[body.index('class="rz-character"'):])
                # No menu, whatever a hook adds; no picture; no statistics' line; and the hooks of both frames ran.
                self.assertNotIn('rz-nav-panel', body)
                self.assertNotIn('Fixture Place', body)
                self.assertNotIn('href="#rz-nav"', body)
                self.assertNotIn('class="rz-scene"', body)
                self.assertNotIn('Page gen:', body)
                self.assertNotIn('rz-popup', body)
                for line in ("The papers' header line.", "The papers' footer line.", "Every page's line."):
                    self.assertIn(line, said(body))
        # A visitor's papers: Home, and no session kept.
        visitor = Client(self.port)
        for address, title in PAPERS.items():
            if not address.startswith('mail'):
                self.assertEqual(TO_HELP if address in PARTS else ('Home', 'home.php'), wayout(self.open(visitor, address, title)), address)
        body = self.page(visitor.request('mail.php'), 403, 'Ye Olde Poste Office')
        self.assertIn("You're signed out. Log in to read your mail.", said(body))
        self.assertEqual([], [cookie.name for cookie in visitor.jar if cookie.name == 'PHPSESSID'])

    def test_every_link_to_a_paper_is_an_ordinary_one(self):
        client = self.hero('PapersLinks')
        other = self.account('PapersLinksOther')
        self.setting('fixture_papers', 1)
        def tags(body, start):
            return [tag for tag in re.findall(r'<a\b[^>]*>', body) if (attribute(tag, 'href') or '').startswith(start)]
        village = self.show(client, 'village.php')
        found = [tag for start in ('mail.php', 'motd.php', 'petition.php') for tag in tags(village, start)]
        # The header's and the phone's Mail; the MoTD and the petition in the header and under More; the help; a module's window.
        self.assertEqual(8, len(found), found)
        for tag in found:
            self.assertNotRegex(tag, r'target=|data-rz-popup|\bc=', tag)
        self.assertEqual(['mail.php?op=address'], [attribute(tag, 'href') for tag in tags(village, 'mail.php?')])
        keys = {entry[0]: entry[1:] for entry in self.keys(village)}
        self.assertEqual(['go', 'petition.php?op=faq'], keys['?'])
        self.assertEqual(['go', 'mail.php?op=address'], keys['8'])
        # A window of the host's own stays one, in the windows' frame.
        self.assertEqual('popup', keys['9'][0])
        self.assertIn('data-rz-popup="300x200"', tags(village, 'runmodule.php?module=' + FIXTURE)[0])
        shades = self.hero('PapersLinksDead', alive=0, hitpoints=0)
        body = self.show(shades, 'shades.php')
        self.assertEqual(['go', 'petition.php?op=faq'], {entry[0]: entry[1:] for entry in self.keys(body)}['?'])
        pages = {f'bio.php?char={other}': 'mail.php?op=write&to=PapersLinksOther', 'list.php': 'mail.php?op=write&to='}
        for address, start in pages.items():
            self.put(other, loggedin=1, laston=time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime()))
            for tag in tags(self.show(client, address), start) or [self.fail(address)]:
                self.assertNotRegex(tag, r'target=|data-rz-popup', tag)
        for address in ('village.php', 'account.php?op=forgot', 'home.php'):
            for tag in tags(Client(self.port).request(address)[2], 'petition.php'):
                self.assertNotRegex(tag, r'target=|data-rz-popup', tag)

    @staticmethod
    def keys(body):
        return json.loads(html.unescape(re.search(r"data-rz-keys='([^']*)'", body)[1]))

    def test_an_older_template_and_the_safe_frame_have_whole_papers(self):
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster|strip|wayout|form', 48):
            client = self.hero('PapersOlder')
            number = self.letter(client.acctid, client.acctid, 'A subject of one\'s own')
            for address, title in {**PAPERS, f'mail.php?op=read&id={number}': "A subject of one's own", 'mail.php?op=write&to=PapersOlder': 'Write a Letter'}.items():
                body = self.open(client, address, title)
                # Its menu has the way out, where it has no place for one beside the title.
                self.assertIn('href="petition.php?op=faq"' if address in PARTS else 'Back to the Game' if not (address.startswith('mail') and 'op=' in address) else 'Your Mail', body + said(body) + words(body), address)
            fields = self.write(client, 'mail.php?op=write&to=PapersOlder', subject='Hi', body='x' * 1025)
            self.assertIn('1 letter too long', why(self.page(self.send(client, fields), 409, 'Write a Letter')))
        # A template the game refuses: the safe frame, whole, with the credits; the refusal is logged, and nothing else is.
        template = ROOT / 'templates/resurrection.htm'
        kept = template.read_text()
        try:
            template.write_text('<!--!header-->not a template')
            client = self.hero('PapersSafe')
            village = self.show(client, 'village.php')
            for address, title in {**PAPERS, 'mail.php?op=write&to=PapersSafe': 'Write a Letter'}.items():
                body = self.open(client, address, title)
                self.assertIn('rz-safe-frame', body)
                self.assertIn('Game Design and Code: Copyright &copy; 2002-2005', body)
                self.assertIn('Jim Lunsford</a>', body)
                self.assertIn('</footer>', body)
                self.assertIn('href="petition.php?op=faq"' if address in PARTS else 'Back to the Game' if not (address.startswith('mail') and 'op=' in address) else 'Your Mail', body + words(body), address)
            self.assertEqual(bare(village), bare(self.back(client)))
            fields = self.write(client, 'mail.php?op=write&to=PapersSafe', subject='Hi', body='There.')
            self.sent(client, fields)
        finally:
            template.write_text(kept)
        self.assertEqual([], [line for line in self.error_log.read_text().splitlines() if 'the safe frame is used' not in line])
        self.error_log.write_text('')

    # Your mail ----------------------------------------------------------------------------------------------------------

    def test_your_mail(self):
        client = self.hero('PapersInbox')
        elf = self.account('PapersInboxElf')
        self.put(elf, race='Elf', name='`@Page `^Maren')
        body = self.open(client, 'mail.php', 'Your Mail')
        self.assertIn('Aww, you have no mail, how sad.', said(body))
        self.assertIn('<title>Ye Olde Poste Office</title>', body)
        self.assertNotIn('op=pick', body)
        now = time.time() % 86400
        self.letter(client.acctid, elf, '`!Blue`0 words', ago=0)
        self.letter(client.acctid, 0, 'a:2:{i:0;s:9:"Hello %s!";i:1;s:5:"Rowan";}', ago=1)
        self.letter(client.acctid, "`^Ramius O'Reilly", 'From below', ago=now + 3600, seen=1)
        self.letter(client.acctid, 4294960, '', ago=now + 86400 * 2, seen=1)
        self.letter(client.acctid, elf, 'Long ago', ago=now + 86400 * 800, seen=1)
        body = self.open(client, 'mail.php', 'Your Mail')
        rows = letters(body)
        self.assertEqual([('Blue words', True, 'assets/portraits/race/elf.svg'), ('Hello Rowan!', True, 'assets/icons/experience.svg'), ('From below', False, 'assets/icons/experience.svg'),
                          ('(No Subject)', False, None), ('Long ago', False, 'assets/portraits/race/elf.svg')], [(row[0], row[2], row[3]) for row in rows])
        self.assertRegex(rows[0][1], r'\APage Maren · \d{1,2}:\d\d [ap]m\Z')
        self.assertRegex(rows[1][1], r'\AThe game · \d{1,2}:\d\d [ap]m\Z')
        self.assertEqual("Ramius O'Reilly · Yesterday", rows[2][1])
        self.assertRegex(rows[3][1], r'\AA player who is gone · [A-Z][a-z]{2} \d{1,2}(?:, \d{4})?\Z')
        self.assertRegex(rows[4][1], r'\APage Maren · [A-Z][a-z]{2} \d{1,2}, \d{4}\Z')
        self.assertEqual(5, len(re.findall(r'<time datetime="\d{4}-\d\d-\d\dT[\d:]+\+00:00">', body)))
        self.assertEqual([('mail.php?op=address', 'Write a Letter')], [(attribute(tag, 'href'), 'Write a Letter') for tag in re.findall(r'<a\b[^>]*>', main(body)) if 'rz-button-primary' in tag])
        self.assertIn('Pick Letters to Delete', said(body))
        # By the player's own hours, as the chat's Real Time: fourteen on, the letter of an hour ago may be tomorrow's or today's.
        self.put(client.acctid, prefs=self.serialized({'timeoffset': 14}))
        shifted = letters(self.open(client, 'mail.php'))
        self.assertNotEqual([row[1] for row in rows], [row[1] for row in shifted])
        # The settings' line.
        for settings, line in ((dict(oldmail=14, inboxlimit=50, onlyunreadmails=1), "Letters are deleted after 14 days. With 50 unread, players can't send you more."),
                               (dict(oldmail=1, inboxlimit=1, onlyunreadmails=0), "Letters are deleted after 1 day. With 1 letter, players can't send you more."),
                               (dict(oldmail=30, inboxlimit=1000, onlyunreadmails=0), "Letters are deleted after 30 days. With 1,000 letters, players can't send you more.")):
            for name, value in settings.items():
                self.setting(name, value)
            self.assertIn(line, said(self.open(client, 'mail.php')))
        # The hook gets what it got, and what a module adds is a quiet link at the foot.
        self.setting('fixture_papers', 1)
        body = self.open(client, 'mail.php')
        self.assertEqual([['mail.php', 'Inbox'], ['mail.php?op=address', 'Write']], json.loads(self.query("SELECT value FROM settings WHERE setting='fixture_papers_args'")[0]['value']))
        self.assertRegex(body, r'<ul class="rz-also rz-mail-more"><li><a href="runmodule\.php\?module=' + FIXTURE + r'&amp;a=1">Carrier Pigeons</a></li></ul>')

    def test_a_letter(self):
        client = self.hero('PapersReader')
        elf = self.account('PapersReaderElf')
        self.put(elf, race='Elf', name='Page Maren')
        self.setting('fixture_papers', 0)
        old = self.letter(client.acctid, elf, 'Older', ago=9000, seen=1)
        number = self.letter(client.acctid, elf, "Tonight's hunt", '`#Meet `ius`i\nat <b>dusk</b>.', ago=time.time() % 86400 + 3600)
        game = self.letter(client.acctid, 0, 'a:1:{i:0;s:6:"Notice";}')
        body = self.open(client, f'mail.php?op=read&id={number}', "Tonight's hunt")
        self.assertEqual(YOURS, wayout(body))
        self.assertRegex(said(body), r'Page Maren Yesterday, \d{1,2}:\d\d [ap]m')
        self.assertIn('assets/portraits/race/elf.svg', main(body))
        self.assertRegex(body, r"<div class='rz-mail-body'><span class='colLtCyan'>Meet <i>us</i><br>\nat &lt;b&gt;dusk&lt;/b&gt;\.</span></div>")
        self.assertEqual('1', str(self.query('SELECT seen FROM mail WHERE messageid=?', [number])[0]['seen']))
        ways = {words(inner): (attribute(tag, 'href'), attribute(tag, 'aria-label')) for tag, inner in re.findall(r'(?s)(<(?:a|button)\b[^>]*>)(.*?)</(?:a|button)>', main(body))}
        self.assertEqual((f'mail.php?op=write&replyto={number}', 'Reply to Page Maren'), ways['Reply'])
        self.assertEqual([(None, "Delete: Tonight's hunt"), (None, "Mark Unread: Tonight's hunt")], [ways['Delete'], ways['Mark Unread']])
        # Its number alone since maintenance task 71: until then the address held the whole letter.
        self.assertEqual((f'petition.php?letter={number}', "Report: Tonight's hunt"), ways['Report'])
        self.assertEqual([(f'mail.php?op=read&id={game}', None), (f'mail.php?op=read&id={old}', None)], [ways['Newer Letter'], ways['Older Letter']])
        # The game's own: no Reply, no Report; the newest has no Newer.
        body = self.open(client, f'mail.php?op=read&id={game}', 'Notice')
        for gone in ('Reply', 'Report', 'Newer Letter'):
            self.assertNotIn(gone, said(body))
        # From a player who is gone, a letter that could be answered no more has no Reply; Report stays.
        gone = self.letter(client.acctid, 4294960, 'Farewell')
        body = self.open(client, f'mail.php?op=read&id={gone}', 'Farewell')
        self.assertIn('A player who is gone', said(body))
        self.assertNotIn('Reply', said(body))
        self.assertIn('Report', said(body))
        # Mark Unread leads to Your Mail. Another player's letter is answered as none.
        fields = self.form(body, 'mail.php?op=unread')
        status, headers, _ = client.request('mail.php?op=unread', fields)
        self.assertEqual((303, 'mail.php'), (status, headers['Location']))
        self.assertEqual('0', str(self.query('SELECT seen FROM mail WHERE messageid=?', [gone])[0]['seen']))
        theirs = self.letter(elf, client.acctid, 'Not yours', 'SECRET')
        none = self.open(client, 'mail.php?op=read&id=4000000000', status=404)
        self.assertIn('Eek, no such message was found!', said(none))
        self.assertEqual(YOURS, wayout(none))
        self.assertEqual(bare(none), bare(self.open(client, f'mail.php?op=read&id={theirs}', status=404)))

    def test_a_subject_shows_the_letters_it_has(self):
        """Maintenance task 89: a backtick before a letter that is no color code is a letter, as in the letter's words, wherever its subject stands;
        until then it and the letter after it were left out."""
        client = self.hero('PapersSubject')
        elf = self.account('PapersSubjectElf')
        self.put(elf, name='Page Maren')
        for stored, shown in (('It`s the `4red`0 one', 'It`s the red one'), ('Jo`s & <b>"Al"</b> 100%s', 'Jo`s & <b>"Al"</b> 100%s'), ('`^Plain`0', 'Plain'), ('{wayout} {title}', '{wayout} {title}'), ('`4`0', '(No Subject)')):
            with self.subTest(stored=stored):
                self.query('DELETE FROM mail WHERE msgto=?', [client.acctid])
                number = self.letter(client.acctid, elf, stored, 'It`s `4red`0.')
                self.assertEqual([shown], [row[0] for row in letters(self.open(client, 'mail.php', 'Your Mail'))])
                body = self.open(client, f'mail.php?op=read&id={number}', shown)
                self.assertIn(f'aria-label="Report: {html.escape(shown).replace("&#x27;", "&#039;")}"', body)
                self.assertEqual(YOURS, wayout(body))
                asked = self.page(client.request('mail.php?op=del', self.form(body, 'mail.php?op=del')), 200, 'Ye Olde Poste Office')
                self.assertIn(f'Delete This Letter? {shown} It was written by Page Maren.', said(asked))
                report = self.open(client, f'petition.php?letter={number}')
                self.assertEqual(shown, html.unescape(re.search(r'<blockquote class="rz-reported"><p class="rz-reported-name">(.*?)</p>', report)[1]))

    def test_deleting_asks(self):
        client = self.hero('PapersDelete')
        elf = self.account('PapersDeleteElf')
        self.put(elf, name='Page Maren')
        number, other = self.letter(client.acctid, elf, "Tonight's hunt"), self.letter(elf, 0, 'Theirs')
        letter = self.open(client, f'mail.php?op=read&id={number}')
        fields = self.form(letter, 'mail.php?op=del')
        # By GET, and with another session's token, nothing.
        self.assertEqual(403, client.request('mail.php?op=del')[0])
        self.assertEqual(403, client.request('mail.php?op=process')[0])
        self.assertEqual(403, client.request('mail.php?op=del', {**fields, 'csrf_token': '0' * 64, 'confirmed': '1'})[0])
        asked = self.page(client.request('mail.php?op=del', fields), 200, 'Ye Olde Poste Office')
        self.assertEqual(YOURS, wayout(asked))
        for line in ('Delete This Letter?', "Tonight's hunt", 'It was written by Page Maren.', "It can't be brought back.", 'Delete It', 'Cancel'):
            self.assertIn(line, said(asked))
        self.assertIn(f'<a class=\'button\' href="mail.php?op=read&amp;id={number}">Cancel</a>', asked)
        self.assertEqual(1, len(self.mails(client.acctid)))
        answer = self.form(asked, 'mail.php?op=del')
        self.assertEqual({'csrf_token', 'id', 'confirmed'}, set(answer))
        self.assertEqual(400, client.request('mail.php?op=del', {**answer, 'confirmed': 'yes'})[0])
        self.assertEqual(1, len(self.mails(client.acctid)))
        # Two presses at once: one letter, one line.
        answers = events.EventPagesHttpTests.__dict__['together'](self, client, ('mail.php?op=del', answer), ('mail.php?op=del', answer))
        self.assertEqual([303, 303], [found[0] for found in answers])
        self.assertEqual([], self.mails(client.acctid))
        self.assertEqual('The letter is deleted.', done(self.open(client, 'mail.php')))
        self.assertIsNone(done(self.open(client, 'mail.php')))
        # Again, later: gone already, and it is said. Another player's: never.
        client.request('mail.php?op=del', answer)
        self.assertEqual('Nothing was deleted: the letters were gone already.', done(self.open(client, 'mail.php')))
        self.assertEqual(404, client.request('mail.php?op=del', {**fields, 'id': str(other)})[0])
        client.request('mail.php?op=del', {**answer, 'id': str(other)})
        self.assertEqual(1, len(self.mails(elf)))

    def test_picking_letters_to_delete(self):
        client = self.hero('PapersPick')
        elf = self.account('PapersPickElf')
        theirs = self.letter(elf, 0, 'Theirs')
        self.assertIn('Aww, you have no mail', said(self.open(client, 'mail.php?op=pick', 'Pick Letters to Delete')))
        # The clock is read once: a second that ends while they are made would give two of them the same time.
        now = time.time()
        numbers = [self.letter(client.acctid, elf, f'Letter {n}', ago=n, now=now) for n in range(101)]
        body = self.open(client, 'mail.php?op=pick', 'Pick Letters to Delete')
        rows = letters(body)
        self.assertEqual(numbers[:100], [int(row[4]) for row in rows])
        self.assertEqual(letters(self.open(client, 'mail.php'))[0][:4], rows[0][:4])
        self.assertIn("They can't be brought back.", said(body))
        self.assertNotIn('rz-button-primary', main(body))
        # Check All is shown by the script that does it.
        self.assertRegex(body, r'<div class="rz-mailbar" hidden data-rz-scripted><button type="button" class="button" data-rz-checkall="msg\[\]">Check All</button></div>')
        self.assertIn('href="mail.php?op=pick&amp;page=2"', body)
        second = self.open(client, 'mail.php?op=pick&page=2')
        self.assertEqual([numbers[100]], [int(row[4]) for row in letters(second)])
        self.assertIn('<a href="mail.php?op=pick">Newer</a>', second)
        # None picked: the same page again, with why.
        fields = self.form(second, 'mail.php?op=process')
        none = self.page(client.request('mail.php?op=process', fields), 400, 'Pick Letters to Delete')
        self.assertEqual('Pick a letter first. Nothing was deleted.', why(none))
        self.assertEqual([numbers[100]], [int(row[4]) for row in letters(none)])
        press = lambda *picked: client.request('mail.php?op=process', [*fields.items(), *(('msg[]', str(number)) for number in picked)])  # noqa: E731
        self.assertEqual(400, press(*numbers)[0])
        self.assertEqual(101, len(self.mails(client.acctid)))
        for picked, line in ((numbers[:1], 'The letter is deleted.'), ([*numbers[:4], theirs], '3 letters are deleted.'), (numbers[4:100], '96 letters are deleted.'), ([theirs], 'Nothing was deleted: the letters were gone already.')):
            self.assertEqual(303, press(*picked)[0])
            self.assertEqual(line, done(self.open(client, 'mail.php')))
        self.assertEqual(1, len(self.mails(client.acctid)))
        self.assertEqual(1, len(self.mails(elf)))

    # Writing ------------------------------------------------------------------------------------------------------------

    def test_who_a_letter_is_for(self):
        client = self.hero('PapersWriter')
        one, two = self.account('PapersZedOne'), self.account('PapersZedTwo')
        for number, name, race in ((one, 'Zedward `@Green', 'Elf'), (two, 'Zedwina', 'Human')):
            self.put(number, name=name, race=race, level=4)
        body = self.open(client, 'mail.php?op=address', 'Write a Letter')
        for line in ('Who is it for?', 'A name, or part of one.', 'Search'):
            self.assertIn(line, said(body))
        self.assertNotIn('Game Master', body)
        self.assertEqual({'to': 'Zed'}, self.form(self.open(client, 'mail.php?op=address&prepop=Zed'), 'mail.php?op=write'))
        # None: today's sentence, and what was typed.
        body = self.page(client.request('mail.php?op=write', {'to': 'Zedwyx "nobody"'}), 200, 'Write a Letter')
        self.assertEqual('No one was found who matches your search. Please try again.', why(body))
        self.assertEqual({'to': 'Zedwyx "nobody"'}, self.form(body, 'mail.php?op=write'))
        # Several: a row each, with the box still full.
        body = self.page(client.request('mail.php?op=write', {'to': 'Zedw'}), 200, 'Write a Letter')
        self.assertEqual({'to': 'Zedw'}, self.form(body, 'mail.php?op=write'))
        rows = re.findall(r'(?s)<li class="rz-who">.*?<a class="rz-who-text" href="([^"]*)">(.*?)</a>', body)
        self.assertEqual([('mail.php?op=write&to=PapersZedOne', 'Zedward Green Level 4 Elf'), ('mail.php?op=write&to=PapersZedTwo', 'Zedwina Level 4 Human')],
                         [(html.unescape(link), words(inner)) for link, inner in rows])
        # One: the letter's page, with their portrait and the way back to the search.
        body = self.page(client.request('mail.php?op=write', {'to': 'Zedwina'}), 200, 'Write a Letter')
        self.assertRegex(said(body), r'To Zedwina Change')
        self.assertIn('assets/portraits/race/human.svg', main(body))
        self.assertIn('<a class="rz-quietlink" href="mail.php?op=address" aria-label="Change who it is for">Change</a>', body)
        fields = self.form(body, 'mail.php?op=send')
        self.assertEqual({'to': 'PapersZedTwo', 'player': str(two), 'subject': '', 'body': ''}, {k: v for k, v in fields.items() if 'token' not in k})
        self.assertRegex(body, r'<label for="subject">Subject</label><input name="subject" id="subject"')
        self.assertIn('<label for="inputbody">Letter</label>', body)
        # What cannot be looked up: the search again, with why.
        for typed, line in (('', 'Say who the letter is for.'), ('z' * 256, 'That name is too long to look up. Nothing was sent.')):
            again = self.page(client.request('mail.php?op=write', {'to': typed}), 409, 'Write a Letter')
            self.assertEqual((line, {'to': typed}), (why(again), self.form(again, 'mail.php?op=write')))
        for limit, line in ((1024, '1,000'), (99, '99'), (12345, '12,000'), (65535, '65,000'), (7, '7')):
            self.setting('mailsizelimit', limit)
            self.assertIn(f'Up to about {line} letters.', said(self.open(client, 'mail.php?op=write&to=PapersZedTwo')))
        self.setting('mailsizelimit', 1)
        self.assertIn('Up to about 1 letter.', said(self.open(client, 'mail.php?op=write&to=PapersZedTwo')))

    def test_a_game_masters_other_name_goes_along_and_never_becomes_their_own(self):
        master = self.hero('PapersMaster', superuser=GAMEMASTER)
        one, two = self.account('PapersYanOne'), self.account('PapersYanTwo')
        self.put(one, name='Yanward')
        self.put(two, name='Yanwina')
        body = self.open(master, 'mail.php?op=address')
        self.assertIn('From display identity (Game Master):', said(body))
        self.assertIn('Leave empty to send from your account. Display identities cannot receive replies.', said(body))
        body = self.page(master.request('mail.php?op=write', {'to': 'Yanw', 'from': '`^Ramius'}))
        self.assertEqual({'to': 'Yanw', 'from': '`^Ramius'}, self.form(body, 'mail.php?op=write'))
        link = next(html.unescape(found) for found in re.findall(r'class="rz-who-text" href="([^"]*)"', body) if 'YanTwo' in found)
        body = self.open(master, link, 'Write a Letter')
        self.assertIn('From: Ramius', said(body))
        fields = {**self.form(body, 'mail.php?op=send'), 'subject': 'Hear', 'body': 'x' * 1025}
        again = self.page(self.send(master, fields), 409, 'Write a Letter')
        self.assertIn('From: Ramius', said(again))
        fields = self.form(again, 'mail.php?op=send')
        # The flag is taken away meanwhile, which renews the session's token: none can be written, and nothing goes out under
        # their own name.
        self.put(master.acctid, superuser=0)
        small = self.page(self.send(master, {**fields, 'body': 'x'}), 403, 'Ye Olde Poste Office')
        self.assertIn('Hear', small)
        token = CSRF.search(self.open(master, 'mail.php?op=write&to=PapersYanTwo'))[1]
        small = self.page(self.send(master, {**fields, 'body': 'x', 'csrf_token': token}), 409, 'Ye Olde Poste Office')
        self.assertIn('Hear', small)
        self.put(master.acctid, superuser=GAMEMASTER)
        # A form that does not say which name it had makes no page to send again from.
        fields = self.form(self.open(master, link), 'mail.php?op=send')
        nameless = {k: v for k, v in fields.items() if k != 'from'}
        self.assertNotIn('mail.php?op=send', self.page(self.send(master, {**nameless, 'action_token': '0' * 64, 'body': 'words'}), 409, 'Ye Olde Poste Office'))
        self.assertEqual([], self.mails(two))
        fields = self.form(self.page(self.send(master, {**fields, 'action_token': '0' * 64, 'body': 'words'}), 409, 'Write a Letter'), 'mail.php?op=send')
        self.sent(master, fields)
        self.assertEqual([('`^Ramius', 'words')], [(row['msgfrom'], row['body']) for row in self.mails(two)])
        # A name they may not use: the search again, with both boxes.
        again = self.page(master.request('mail.php?op=write', {'to': 'Yanw', 'from': 'System'}), 409, 'Write a Letter')
        self.assertEqual(("You can't send a letter under that name. Nothing was sent.", {'to': 'Yanw', 'from': 'System'}), (why(again), self.form(again, 'mail.php?op=write')))

    def test_each_refusal_keeps_the_words_and_sends_them_once(self):
        client = self.hero('PapersRefused')
        other = self.account('PapersRefusedOther')
        self.put(other, name='Page Maren')
        address = 'mail.php?op=write&to=PapersRefusedOther'
        typed = {'subject': 'A "quoted" subject', 'body': '\nLine one\nline <two> & `^three`0'}
        def full(on):
            self.setting('inboxlimit', 1 if on else 50)
            if on:
                self.letter(other, 0, 'In the way')
            else:
                self.query("DELETE FROM mail WHERE msgto=? AND msgfrom='0'", [other])
        def limited(on):
            self.setting('mail_send_limit', 1 if on else 100)
            if on:
                self.sent(client, self.write(client, address, subject='First', body='First'))
        def changed(on):
            if on:
                self.query('UPDATE accounts SET authversion=authversion+1 WHERE acctid=?', [other])
        nothing = lambda on: None  # noqa: E731
        cases = {'sent already': (nothing, {'action_token': '0' * 64}, 409, EXPIRED), 'a full mailbox': (full, {}, 409, "Page Maren's mailbox is full. Nothing was sent."),
                 'changed': (changed, {}, 409, CHANGED_AGAIN), 'a long subject': (nothing, {'subject': 's' * 256}, 409, 'That subject is too long. Shorten it. Nothing was sent.'),
                 'not text': (nothing, {'body': 'a\x01b'}, 409, "Something in this letter can't be sent as text. Nothing was sent."),
                 'too long': (nothing, {'body': 'x' * 1500}, 409, 'Your letter is 476 letters too long. Shorten it and send it again. Nothing was sent.'),
                 'the limit': (limited, {}, 429, None)}
        for name, (arrange, fields, status, line) in cases.items():
            with self.subTest(name):
                self.query('DELETE FROM mail WHERE msgto=? OR originator=?', [other, client.acctid])
                form = self.write(client, address, **{**typed, **fields})
                arrange(True)
                if name in ('a full mailbox', 'the limit'):
                    form = self.write(client, address, **{**typed, **fields})
                before = self.mails(other)
                answer = self.send(client, form)
                again = self.page(answer, status, 'Write a Letter')
                if name == 'the limit':
                    self.assertGreater(int(answer[1]['Retry-After']), 0)
                    self.assertIn('Your message was not sent: you can send 1 message in 10 minutes.', why(again))
                else:
                    self.assertIsNone(answer[1]['Retry-After'])
                    self.assertEqual(line, why(again))
                self.assertEqual(before, self.mails(other))
                kept = self.form(again, 'mail.php?op=send')
                self.assertEqual({'subject': fields.get('subject', typed['subject']), 'body': 'ab' if name == 'not text' else fields.get('body', typed['body'])}, {k: kept[k] for k in ('subject', 'body')})
                self.assertNotEqual(form['action_token'], kept['action_token'])
                arrange(False)
                if name == 'a full mailbox':
                    # What was changed to make room is a setting the form is bound to: once more, with the words still there.
                    kept = self.form(self.page(self.send(client, kept), 409, 'Write a Letter'), 'mail.php?op=send')
                    self.assertEqual(typed, {k: kept[k] for k in typed})
                before = len(self.mails(other))
                kept.update({k: v[:100] for k, v in kept.items() if k in ('subject', 'body')})
                self.sent(client, kept)
                self.assertEqual(before + 1, len(self.mails(other)))
                self.assertEqual((kept['subject'], kept['body']), (self.mails(other)[-1]['subject'], self.mails(other)[-1]['body']))
                self.assertEqual(EXPIRED, why(self.page(self.send(client, kept), 409, 'Write a Letter')))
                self.assertEqual(before + 1, len(self.mails(other)))

    def test_the_limits_line_in_a_hosts_own_words(self):
        """With the numbers where they put them (maintenance task 89b), and the letter kept as in every refusal."""
        client = self.hero('PapersLimited')
        self.account('PapersLimitedOther')
        self.setting('mail_send_limit', 1)
        address, typed = 'mail.php?op=write&to=PapersLimitedOther', {'subject': 'Again', 'body': 'And more.'}
        self.sent(client, self.write(client, address, subject='First', body='First'))
        self.query("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES ('en','mail',?,'Wait %3$s: %1$s in %2$s is 100%% enough.','tests','1')",
                   ['Your message was not sent: you can send %s message in %s. Try again in %s. Nothing was changed.'])
        try:
            again = self.page(self.send(client, self.write(client, address, **typed)), 429, 'Write a Letter')
            self.assertRegex(why(again), r'\AWait \d+ minutes: 1 in 10 minutes is 100% enough\.\Z')
            kept = self.form(again, 'mail.php?op=send')
            self.assertEqual(typed, {k: kept[k] for k in typed})
        finally:
            self.query("DELETE FROM translations WHERE author='tests'")

    def test_where_no_letter_can_be_written_the_words_are_there_to_copy(self):
        client = self.hero('PapersCopies')
        other = self.account('PapersCopiesOther')
        address = 'mail.php?op=write&to=PapersCopiesOther'
        def small(answer, status, line):
            body = self.page(answer, status, 'Ye Olde Poste Office')
            self.assertIn(line, said(body))
            self.assertEqual(['Kept subject', 'Kept words'], [html.unescape(found) for found in re.findall(r'(?s)<textarea id="rz-kept-\d" readonly[^>]*>\n?(.*?)</textarea>', body)])
            self.assertEqual(BACK, wayout(body))
            self.assertRegex(body, r'<div class="rz-next"><a href="mail\.php" class="button rz-button-primary">Your Mail</a></div>')
            self.assertNotIn('op=send', body)
        typed = {'subject': 'Kept subject', 'body': 'Kept words'}
        form = self.write(client, address, **typed)
        self.put(other, locked=1)
        small(self.send(client, form), 409, CHANGED)
        self.put(other, locked=0)
        number = self.letter(client.acctid, other, 'Asked')
        form = self.write(client, f'mail.php?op=write&replyto={number}', **typed)
        self.query('DELETE FROM mail WHERE messageid=?', [number])
        small(self.send(client, form), 409, CHANGED)
        small(self.send(client, {**self.write(client, address, **typed), 'csrf_token': '0' * 64}), 403, OLD_FORM)
        small(self.send(client, {**self.write(client, address, **typed), 'more': '1'}), 400, "That request couldn't be read. Nothing was sent.")
        small(self.send(client, {**self.write(client, address, **typed), 'to': 'PapersCopies'}), 409, "That player isn't on this letter's list. Nothing was sent.")
        form = self.write(client, address, **typed)
        self.query('DELETE FROM accounts WHERE acctid=?', [other])
        small(self.send(client, form), 409, CHANGED)
        # Nor to somebody else who has that name by then.
        self.account('PapersCopiesOther')
        small(self.send(client, form), 409, EXPIRED)
        self.assertEqual([], self.query('SELECT messageid FROM mail WHERE originator=?', [client.acctid]))

    def test_a_session_that_ran_out_while_writing_keeps_the_words(self):
        client = self.hero('PapersLate')
        self.account('PapersLateOther')
        form = self.write(client, 'mail.php?op=write&to=PapersLateOther', subject='Late', body='Many words.')
        self.put(client.acctid, laston='2020-01-01 00:00:00')
        body = self.page(self.send(client, form), 403, 'Ye Olde Poste Office')
        self.assertIn("You're signed out. Log in to read your mail.", said(body))
        self.assertIn('Many words.', body)
        self.assertEqual(('Home', 'home.php'), wayout(body))
        self.assertNotIn('PapersLate', body)
        # Any other request of the mail goes where every page's does.
        client = self.hero('PapersLater')
        self.put(client.acctid, laston='2020-01-01 00:00:00')
        status, headers, _ = client.request('mail.php')
        self.assertEqual((303, 'index.php?op=timeout'), (status, headers['Location']))

    # What the game stores -----------------------------------------------------------------------------------------------

    def test_a_letter_a_letter_over_the_limit(self):
        client = self.hero('PapersLong')
        other = self.account('PapersLongOther')
        address = 'mail.php?op=write&to=PapersLongOther'
        cases = [('x' * 1024, 0), ('x' * 1025, 1), ('é' * 512, 0), ('é' * 513, 1), ('x' * 1020 + '😀', 0), ('x' * 1021 + '😀', 1), ('😀' * 300, 44), ('a\r\n' * 512, 0), ('a\r\n' * 512 + 'b', 1),
                 ('x' * 1023 + 'e\u0301', 1), ('x' * 1000 + '👩‍👩‍👧', 0), ('x' * 1010 + '👩‍👩‍👧', 1)]
        for words_, over in cases:
            with self.subTest(over=over, size=len(words_.encode()), start=words_[:3]):
                self.query('DELETE FROM mail WHERE msgto=?', [other])
                answer = self.send(client, self.write(client, address, subject='Long', body=words_))
                if over == 0:
                    self.assertEqual(303, answer[0])
                    self.assertEqual([words_.replace('\r\n', '\n')], [row['body'] for row in self.mails(other)])
                    continue
                again = self.page(answer, 409, 'Write a Letter')
                self.assertEqual(f'Your letter is {over} letter{"" if over == 1 else "s"} too long. Shorten it and send it again. Nothing was sent.', why(again))
                self.assertEqual(words_.replace('\r\n', '\n'), self.form(again, 'mail.php?op=send')['body'].replace('\r\n', '\n'))
                self.assertEqual([], self.mails(other))

    def test_an_answer_stores_what_it_stored_with_the_letter_in_the_box(self):
        client = self.hero('PapersAnswer')
        other = self.account('PapersAnswerOther')
        self.put(other, name='`@Page Maren')
        long = 'Ä long letter.\n' * 60
        number = self.letter(client.acctid, other, 'The hunt', long)
        sent = self.query('SELECT sent FROM mail WHERE messageid=?', [number])[0]['sent']
        body = self.open(client, f'mail.php?op=write&replyto={number}', 'Write a Letter')
        fields = self.form(body, 'mail.php?op=send')
        self.assertEqual({'to': 'PapersAnswerOther', 'player': str(other), 'replyto': str(number), 'subject': 'RE: The hunt', 'body': ''}, {k: v for k, v in fields.items() if 'token' not in k})
        self.assertNotIn('Change', said(body))
        # Folded with no script, under the form: the letter's own words.
        answered = re.search(r'(?s)</form>\s*<details class="rz-answering"><summary>The letter you&#039;re answering</summary><div class="rz-mail-body">(.*?)</div></details>', body)
        self.assertEqual(60, html.unescape(answered[1]).count('Ä long letter.'))
        self.assertNotIn('Original Message', body)
        # What 1.1.2's box, and the game's until this task, held under the player's words, and what was stored of the two.
        box = f'\n\n---Original Message from Page Maren ({sent})---\n{long}\n'
        typed = 'My own\r\nwords.'
        for words_, status in ((typed, 303), ('é' * 512, 303), ('é' * 511 + 'x', 303), ('é' * 513, 409)):
            self.query('DELETE FROM mail WHERE msgto=?', [other])
            fields = self.write(client, f'mail.php?op=write&replyto={number}', body=words_)
            self.assertEqual(status, self.send(client, fields)[0])
            expected = (words_.replace('\r\n', '\n') + box).encode()[:1024].decode(errors='ignore')
            self.assertEqual([expected] if status == 303 else [], [row['body'] for row in self.mails(other)])
        self.assertEqual('RE: The hunt', fields['subject'])
        # Refused, it is still an answer, and is stored as one.
        self.query('DELETE FROM mail WHERE msgto=?', [other])
        again = self.page(self.send(client, {**self.write(client, f'mail.php?op=write&replyto={number}'), 'body': typed, 'action_token': '0' * 64}), 409, 'Write a Letter')
        self.sent(client, self.form(again, 'mail.php?op=send'), f'mail.php?op=read&id={number}')
        self.assertEqual([(typed.replace('\r\n', '\n') + box).encode()[:1024].decode(errors='ignore')], [row['body'] for row in self.mails(other)])
        self.assertEqual('Your letter to Page Maren is on its way.', done(self.open(client, f'mail.php?op=read&id={number}', 'The hunt')))
        # A text a link brings along fills the box unless it begins with an empty line.
        self.assertEqual('Dear you,\n\nHello.\n', self.form(self.open(client, 'mail.php?op=write&to=PapersAnswerOther&body=' + urllib.parse.quote('Dear you,\n\nHello.')), 'mail.php?op=send')['body'])

    def test_a_petition_is_answered_whole_or_cut_between_two_letters(self):
        staff = self.hero('PapersPetition', superuser=8 | 64)
        player = self.account('PapersPetitioner')
        self.setting('mailsizelimit', 4096)
        # The 2,000th byte falls inside a letter.
        said_ = '[description] x' + 'é' * 1500
        self.assertEqual(b'\xc3', said_.encode()[1999:2000])
        self.query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,?,0,?,'','127.0.0.1','')", [player, '2026-01-01 00:00:00', said_])
        number = self.query('SELECT MAX(petitionid) AS n FROM petitions')[0]['n']
        body = self.show(staff, f'viewpetition.php?op=view&id={number}')
        tag = next(tag for tag in re.findall(r'<a\b[^>]*>', body) if (attribute(tag, 'href') or '').startswith('mail.php?'))
        self.assertNotRegex(tag, r'target=|data-rz-popup')
        kept = said_.encode()[:1999].decode()
        fields = self.write(staff, attribute(tag, 'href'), body='We looked.')
        self.assertEqual(('RE: Petition', f'\n\n----- Your Petition -----\n{kept}'), (fields['subject'], fields['quote']))
        self.assertIn('The letter you\'re answering----- Your Petition ----- [description]', said(self.open(staff, attribute(tag, 'href'))))
        fields = self.write(staff, attribute(tag, 'href'), body='We looked.')
        self.assertEqual(409, (answer := self.send(staff, {**fields, 'action_token': '0' * 64}))[0])
        self.sent(staff, self.form(answer[2], 'mail.php?op=send'))
        self.assertEqual([f'We looked.\n\n----- Your Petition -----\n{kept}\n'], [row['body'] for row in self.mails(player)])
        self.assertIn(f'id={number}', self.left(staff)['restorepage'])

    def test_the_staffs_words_stand_over_a_letter_to_them(self):
        client = self.hero('PapersAsks')
        flags = self.game("require 'lib/constants.php';echo json_encode([SU_GIVES_YOM_WARNING,SU_OVERRIDE_YOM_WARNING]);")
        gives, over = json.loads(flags)
        staff = self.account('PapersAsked', superuser=gives)
        self.setting('superuseryommessage', 'Ask for `^nothing`0 here & <now>.')
        body = self.open(client, 'mail.php?op=write&to=PapersAsked')
        self.assertIn('Before sending: Ask for nothing here & <now>.', said(body))
        self.assertLess(body.index('Before sending:'), body.index('id="subject"'))
        self.assertNotIn('data-rz-mail', body)
        self.put(staff, superuser=gives | over)
        self.assertNotIn('Before sending:', self.open(client, 'mail.php?op=write&to=PapersAsked'))


if __name__ == '__main__':
    unittest.main()
