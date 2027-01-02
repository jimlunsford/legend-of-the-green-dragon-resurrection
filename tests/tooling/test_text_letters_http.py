"""Color codes read letters (maintenance task 85), over HTTP as a player reads and writes: a mark in front of a letter that is no
code shows both, whole, and a mark at the end of a text shows as a mark.

- A clan's texts, typed into its own form: on the form's page, in the clan hall and on the clan's page.
- A player's page; a mail written, listed, read and answered; the box Cedrik's colors are tried in.
- The village opens after each of them.
- The copy the game keeps of a page is always valid text: with a session's own copy that is not, the next page shows and so does
  the one after it, and a fight's form pressed twice gets the page its first press gave.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A module of this file's prints a byte that
is no letter into a fight's page, as a host's could.
"""
import html
import json
import re
import subprocess
import unittest

import test_fight_page_http as fights
from php_runtime import PHP_STRICT, php_output

ROOT = fights.ROOT
said = fights.said
FIXTURE = 'resurrectionlettersfixture'
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Letters Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){
	if (getsetting('fixture_letters_byte',0)) rawoutput("<p>The fixture's half a letter: \xC3</p>");
	return $args;
}
"""
CLAN = 'Order of the Ember'
# Letters of two and of four bytes after a mark, HTML after them, a color, and a mark at the end.
MOTTO = 'Caf`é <b>first</b>, `4red `é and `0plain `😀`😀 & the last word`'
SHOWN = 'Caf`é <b>first</b>, red `é and plain `😀`😀 & the last word`'


class TextLettersHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'foe', 'stored_fight', 'row', 'foes', 'seed',
                  'page', 'show', 'form', 'press', 'begin', 'everything', 'assertSameAnswer'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.second = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.second.open('x') as file:
            file.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,'battle',?,100,'')", [FIXTURE, FIXTURE + '_dohook'])

    @classmethod
    def tearDownClass(cls):
        try:
            cls.second.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [FIXTURE])
        for name, value in dict(fixture_letters_byte=0, villagechance=0, innchance=0, allowclans=1, mailsizelimit=1024, inboxlimit=50).items():
            self.setting(name, value)
        self.clans = [row['clanid'] for row in self.query('SELECT clanid FROM clans')]

    def tearDown(self):
        self.query('DELETE FROM clans WHERE clanid NOT IN (' + (','.join(str(clan) for clan in self.clans) or '0') + ')')
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def fields(self, body, address):
        """The hidden fields of the page's form that posts to `address`."""
        for action, part in re.findall(r'''<form action=['"]([^'"]+)['"] method=['"](?:POST|post)['"][^>]*>(.*?)</form>''', body, re.S):
            if html.unescape(action) == address:
                return dict(re.findall(r'<input type="hidden" name="([^"]+)" (?:id="[^"]*" )?value="([^"]*)"', part))
        self.fail(f'no form for {address}: ' + said(body)[:900])

    def village(self, *clients):
        for client in clients:
            self.assertIn('Degolburg', said(self.show(client, 'village.php')))

    def kept(self, client):
        return self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid])[0]['output']

    def popup(self, client, address, data=None):
        """A page of the mail."""
        status, _, body = client.request(address, data)
        self.assertEqual(200, status, body[:1500])
        self.assertIn('</html>', body)
        return html.unescape(body)

    # A clan ---------------------------------------------------------------------------------------------------------

    def test_a_clans_texts(self):
        self.query("INSERT INTO clans (clanname,clanshort,clanmotd,clandesc,customsay) VALUES (?,'EMBER','','','')", [CLAN])
        clan = int(self.query('SELECT clanid FROM clans WHERE clanname=?', [CLAN])[0]['clanid'])
        officer = self.player('LetterOfficer', clanid=clan, clanrank=30)
        member = self.player('LetterMember', clanid=clan, clanrank=10)
        visitor = self.player('LetterVisitor')
        edit = 'clan.php?op=motd'
        body = self.show(officer, edit)
        typed = {'clanmotd': 'MoTD: ' + MOTTO, 'clandesc': 'Description: ' + MOTTO, 'customsay': 'whispers'}
        # Maintenance task 68: the form's address ends in the reason's id, and the page's two texts stand in the boxes only.
        form = re.search(r'<form method="POST" class="rz-paperform rz-clanwords" action="clan\.php\?op=motd#rz-clan-why">(.*?)</form>', body, re.S)[1]
        answer = self.page(officer.request(edit, {**dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', form)), **typed}), 200)
        self.assertIn("The clan's words are saved.", said(answer))
        self.assertEqual([typed], self.query('SELECT clanmotd,clandesc,customsay FROM clans WHERE clanid=?', [clan]))
        self.village(officer)
        for client, address, lines in ((officer, edit, ()), (officer, 'clan.php', ('MoTD: ', 'Description: ')),
                                       (member, 'clan.php', ('MoTD: ', 'Description: ')), (member, f'clan.php?detail={clan}', ('Description: ',)),
                                       (visitor, f'clan.php?detail={clan}', ('Description: ',))):
            with self.subTest(address, who=client.acctid):
                body = self.show(client, address)
                for line in lines:
                    self.assertIn(line + SHOWN, said(body))
                self.assertNotIn('<b>first', body)
                self.assertIn('&amp; the last word`', self.kept(client))
                self.village(client)
        # The form holds what was typed, so it can be sent again as it is.
        boxes = [html.unescape(box) for box in re.findall(r'<textarea[^>]*>(.*?)</textarea>', self.show(officer, edit), re.S)]
        self.assertEqual([typed['clanmotd'], typed['clandesc']], boxes)

    # A player's page, the mail and the colors -----------------------------------------------------------------------

    def test_a_players_page(self):
        reader = self.player('LetterReader')
        for name, bio, shown in (('LetterWriter', MOTTO, SHOWN), ('LetterShort', '`é', '`é'), ('LetterMark', 'I hunt at dusk`', 'I hunt at dusk`')):
            who = self.player(name, bio=bio)
            for client in (reader, who):
                body = self.show(client, f'bio.php?char={who.acctid}')
                quote = re.search(r"<div class='rz-profile-words'>(.*?)</div>", body, re.S)[1]
                self.assertEqual(shown, html.unescape(re.sub(r'<[^>]+>', '', quote)))
                self.village(client)

    def test_a_mail(self):
        writer, reader = self.player('LetterSender'), self.player('LetterReceiver')
        write = 'mail.php?op=write&to=LetterReceiver'
        self.village(writer, reader)
        body = self.popup(writer, write)
        sent = {'subject': 'Caf`é one `😀two`', 'body': 'A first line `é.\n' + MOTTO}
        status, headers, _ = writer.request('mail.php?op=send', {**self.fields(body, 'mail.php?op=send'), 'to': 'LetterReceiver', **sent})
        self.assertEqual(303, status)
        stored = self.query('SELECT messageid,subject,body FROM mail WHERE msgto=?', [reader.acctid])
        self.assertEqual([sent], [{key: row[key] for key in sent} for row in stored])
        ident = stored[0]['messageid']
        # A subject shows the letters the letter's words show: a mark before a letter that is no code, both whole (maintenance task 89; until then both
        # were gone).
        self.assertIn(sent['subject'], self.popup(reader, 'mail.php'))
        self.village(reader)
        letter = self.popup(reader, f'mail.php?op=read&id={ident}')
        self.assertIn(f'<h1 class="rz-title">{sent["subject"]}</h1>', letter)
        inside = re.search(r"<div class='rz-mail-body'>(.*?)</div>", letter, re.S)[1]
        self.assertEqual('A first line `é.\n' + SHOWN, re.sub(r"<br>|</?span[^>]*>", '', inside).strip())
        self.village(reader)
        reply = f'mail.php?op=write&replyto={ident}'
        body = self.popup(reader, reply)
        self.assertIn('RE: ' + sent['subject'], body)
        # The letter answered is folded under the form (maintenance task 70), its words as a letter shows them.
        inside = re.search(r"<details class=\"rz-answering\">.*?<div class=\"rz-mail-body\">(.*?)</div>", body, re.S)[1]
        self.assertEqual('A first line `é.\n' + SHOWN, re.sub(r"<br>|</?span[^>]*>", '', inside).strip())
        self.village(reader)
        answer = {'subject': 'RE: ' + sent['subject'], 'body': '`😀'}
        status, _, _ = reader.request('mail.php?op=send', {**self.fields(self.popup(reader, reply), 'mail.php?op=send'), 'to': 'LetterSender', **answer})
        self.assertEqual(303, status)
        stored = self.query('SELECT messageid,subject,body FROM mail WHERE msgto=?', [writer.acctid])
        # What it answers goes under it when it is sent, as the box held it until maintenance task 70.
        self.assertEqual([answer['subject']], [row['subject'] for row in stored])
        self.assertRegex(stored[0]['body'], r'\A`😀\n\n---Original Message from [^\n]*---\n' + re.escape(sent['body']) + r'\n\Z')
        self.assertIn('`😀', re.search(r"<div class='rz-mail-body'>(.*?)</div>", self.popup(writer, f"mail.php?op=read&id={stored[0]['messageid']}"), re.S)[1])
        self.village(writer, reader)

    def test_the_colors_box(self):
        self.setting('allowspecialswitch', 1)
        client = self.player('LetterPainter')
        address = 'inn.php?op=bartender&act=colors'
        for typed, looks in ((MOTTO, SHOWN), ('`é', '`é'), ('`😀', '`😀'), ('Painted`', 'Painted`'), ('`4`é`', '`é`')):
            body = self.show(client, address, 'Colors')
            action = html.unescape(re.search(r'<form class="rz-inn-try" action="([^"]+)" method="POST">', body)[1])
            body = self.page(client.request(action, {'testtext': typed}), 200, 'Colors')
            tried = re.search(r'<div class="rz-tried"><p>(.*?)</p><p>(.*?)</p></div>', body, re.S)
            self.assertEqual(['You entered ' + typed, 'It looks like ' + looks], [html.unescape(re.sub(r'<[^>]+>', '', line)).strip() for line in tried.groups()])
            self.assertEqual(typed, html.unescape(re.search(r'<input name="testtext"[^>]* value="([^"]*)">', body)[1]))
            self.village(client)

    # The kept copy --------------------------------------------------------------------------------------------------

    def hold(self, client, copy):
        """This browser's session, holding `copy` as a page's copy."""
        ident = next(cookie.value for cookie in client.jar if (self.sessions / ('sess_' + cookie.value)).exists())
        code = ("[$folder, $ident, $copy] = json_decode(getenv('GIVEN'), true, 512, JSON_THROW_ON_ERROR); ini_set('session.save_path', $folder); ini_set('session.use_cookies', '0');"
                " session_cache_limiter(''); session_id($ident); session_start(); if (empty($_SESSION['session']['loggedin'])) throw new Exception('Not signed in.');"
                " $_SESSION['session']['output'] = hex2bin($copy); session_write_close();")
        owner = (self.sessions / ('sess_' + ident)).stat()
        php_output(subprocess.run([self.php, '-r', PHP_STRICT + code], capture_output=True, text=True, timeout=60,
                                  env={'GIVEN': json.dumps([str(self.sessions), ident, copy.hex()]), **({'PHP_INI_SCAN_DIR': ''})}), 'session')
        self.assertEqual(owner.st_uid, (self.sessions / ('sess_' + ident)).stat().st_uid)

    def test_the_pages_after_a_copy_that_is_not_valid_text(self):
        client = self.player('LetterHolder')
        self.village(client)
        # A page the player may open.
        self.hold(client, b'<p>caf\xc3</p>')
        self.village(client)
        self.assertNotIn('caf', self.kept(client))
        body = self.show(client, 'news.php')
        self.assertEqual(html.unescape(body)[-200:], html.unescape(self.page(client.request('badnav.php')))[-200:])
        # One they may not open leads to the page kept last, which is the copy, as valid text.
        self.hold(client, b'<p>caf\xc3</p>')
        status, headers, _ = client.request('hof.php')
        self.assertEqual((302, 'badnav.php'), (status, headers['Location']))
        status, _, body = client.request('badnav.php')
        self.assertEqual((200, '<p>caf?</p>'), (status, body.strip()))
        self.village(client)
        self.show(client, 'news.php')

    def test_a_fights_form_pressed_twice(self):
        self.setting('fixture_letters_byte', 1)
        client, _, body = self.begin('forest', 'LetterFighter', attack=1)
        request, first = self.press(client, body, 'forest.php?op=fight')
        # What the player is sent is the page as it was made; its copy is valid text.
        self.assertIn("The fixture's half a letter: \ufffd</p>", first)
        self.assertIn("The fixture's half a letter: ?</p>", self.kept(client))
        status, _, again = client.request(*request)
        self.assertEqual(409, status, said(again)[:800])
        self.assertIn("The fixture's half a letter: ?</p>", again)
        self.assertEqual(said(first.replace('\ufffd', '?')), said(again))


if __name__ == '__main__':
    unittest.main()
