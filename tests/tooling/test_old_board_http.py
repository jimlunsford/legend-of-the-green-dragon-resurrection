"""The old board's going (maintenance task 101; upgrades/0024-the-old-board-goes.php), in the eyes of who was on it: a database with The Crier's Board's six tables and its module is
upgraded by the command, and then the game's pages are opened over HTTP.

- What players pinned stands on the feed, in the village's talk and on its author's page, and what was reported and taken down in Moderation; what was hidden by a block is on none of the
  reader's pages, and the Feed button counts the replies they hadn't seen.
- The command, the logs, the kept page and the links a page allows name nobody, and staff read nothing of whom anybody followed or blocked.
- Who was on the board, or has an old address of it, alive or dead, reads that the module is no longer active, and has a way back into the game.

What the step does with every kind of row is tests/unit/UpgradeTest.php's. The fixtures are test_feed_http.py's. Every player and every line has a number of its own, 700001 or up, so that one
found in a page is theirs and nothing else's.
"""
import html
import json
import re
import subprocess
import unittest

import test_feed_http as feeds
import test_same_post_http as same
from php_runtime import supported_php
from test_account_mail_http import Client

ROOT, PASSWORD = same.ROOT, same.fights.PASSWORD
plain, line = same.plain, same.line
COMMENTS, AUDIT = 16, feeds.GROTTO
BOARD = 'runmodule.php?module=criersboard'
STEP = '0024-the-old-board-goes'
GONE = 'You are attempting to use a module which is no longer active, or has been uninstalled.'
TABLES = json.loads((ROOT / 'tests' / 'fixtures' / 'criersboard-tables.json').read_text())['tables']
# A moved line's number is its old one and this, the number of the last line said before.
ABOVE = 800000


class OldBoardHttpTests(unittest.TestCase):
    maxDiff = None
    for _name, _held in feeds.FeedHttpTests.__dict__.items():
        if not _name.startswith(('test_', '__')) and _name not in ('setUp', 'tearDown', 'maxDiff'):
            locals()[_name] = _held
    del _name, _held

    def setUp(self):
        feeds.FeedHttpTests.__dict__['setUp'](self)
        self.query('ALTER TABLE accounts AUTO_INCREMENT=700001')
        self.query(f'ALTER TABLE commentary AUTO_INCREMENT={ABOVE}')
        self.stamp = self.query('SELECT applied FROM upgrade_steps WHERE step=?', [STEP])[0]['applied']
        for table, columns in TABLES.items():
            self.query(f'CREATE TABLE {table} ({columns}) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci')
        self.query("INSERT INTO modules (modulename,formalname,description,moduleauthor,active,filename,category,infokeys,version) VALUES ('criersboard','The Crier''s Board','','Jim Lunsford',1,'criersboard.php','Village','|name|','1.0')")
        for hook in ('village', 'bioactions', 'bioend', 'delete_character', 'newday-runonce', 'scene', 'moderatepages'):
            self.query("INSERT INTO module_hooks (modulename,location,`function`,whenactive) VALUES ('criersboard',?,'criersboard_dohook','')", [hook])

    def tearDown(self):
        for table in TABLES:
            self.query(f'DROP TABLE IF EXISTS {table}')
        for table in ('modules', 'module_hooks', 'module_userprefs'):
            self.query(f"DELETE FROM {table} WHERE modulename='criersboard'")
        self.query('INSERT INTO upgrade_steps (step,applied) VALUES (?,?) ON DUPLICATE KEY UPDATE applied=VALUES(applied)', [STEP, self.stamp])
        feeds.FeedHttpTests.__dict__['tearDown'](self)
        for table in ('accounts', 'commentary'):
            self.query(f'ALTER TABLE {table} AUTO_INCREMENT=1')

    # The old board --------------------------------------------------------------------------------------------------

    def pinned(self, number, author, words, parent=0, minutes=60, removed=0):
        self.query('INSERT INTO criersboard (noticeid,author,parent,notice,postdate,removed) VALUES (?,?,?,?,?,?)', [number, author, parent, words, self.at(minutes - number), removed])
        return ABOVE + number

    def upgraded(self):
        """scripts/upgrade.php, as a host runs it: all it said."""
        self.query('DELETE FROM upgrade_steps WHERE step=?', [STEP])
        done = subprocess.run([supported_php(), 'scripts/upgrade.php', '--backup-confirmed', str(self.config)], cwd=ROOT, capture_output=True, text=True, timeout=60)
        self.assertEqual((0, ''), (done.returncode, done.stderr), done.stdout)
        self.assertRegex(done.stdout, r"(?s)\APending:\n- step 0024-the-old-board-goes: The Crier's Board's module goes: [^\n]*\nApplying:\n- applied and recorded step 0024-the-old-board-goes\nUpgrade complete: applied 1 upgrade step\(s\) and 0 module upgrade\(s\)\. The database is current\.\n\Z")
        return done.stdout

    def staff(self, login, flags):
        return self.player(login, superuser=flags)

    def press_to(self, client, body, press):
        """A press of one of Moderation's own forms, by what it says it acts on: the page after."""
        for action, inside in re.findall(r'(?s)<form method="POST" action="([^"]*)"[^>]*>(.*?)</form>', body):
            fields = dict(re.findall(r"""<input type=['"]hidden['"] name=['"]([^'"]+)['"] value=['"]([^'"]*)['"]""", inside))
            if fields.get('what') == press:
                address = html.unescape(action)
                self.allow(client.acctid, address)
                status, headers, _ = client.request(address, fields)
                self.assertIn(status, (302, 303))
                return self.page(client.request(headers['Location']))
        self.fail('no form for ' + press)

    def test_what_was_on_the_board_stands_where_what_players_say_stands(self):
        me, cora = self.slayer('BoardRowan'), self.slayer('BoardCora')
        anna, bert = self.someone('BoardAnna'), self.someone('BoardBert')
        self.assertGreater(min(me.acctid, cora.acctid, anna, bert), 700000)
        keeper = self.staff('BoardKeeper', COMMENTS | AUDIT)
        before = self.says('village', cora.acctid, 'Said at the fountain.', 1)
        hail, answer, his = self.pinned(1, anna, ':waves at `2everybody`0 & <b>all</b>.'), self.pinned(2, bert, 'Hidden from Rowan.', 1), self.pinned(3, bert, 'His own, hidden from Rowan.')
        down, waits = self.pinned(4, anna, 'Taken down.', removed=1), self.pinned(5, me.acctid, 'It waits for it.', 4)
        mine, seen, new = self.pinned(6, me.acctid, 'Who has my boots?'), self.pinned(7, anna, 'Not I.', 6), self.pinned(8, anna, 'Look in the inn.', 6)
        self.query("INSERT INTO criersboard_audit (auditid,item,author,parent,notice,postdate,reports,moderator,reason,auditdate) VALUES (1,4,?,0,'Taken down.',?,1,?,'Be kind.',?)", [anna, self.at(56), keeper.acctid, self.at(10)])
        self.query("INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (1,?,'Too loud.',?,0)", [cora.acctid, self.at(9)])
        self.query('INSERT INTO criersboard_follows (follower,followed,followdate) VALUES (?,?,?)', [me.acctid, anna, self.at(90)])
        self.query('INSERT INTO criersboard_blocks (blocker,blocked,blockdate) VALUES (?,?,?)', [me.acctid, bert, self.at(90)])
        self.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('criersboard','repliesseen',?,'7')", [me.acctid])
        log = self.server_log()
        start = log.stat().st_size
        said = self.upgraded()
        for theirs in ('Rowan', 'Anna', 'Bert', 'boots', 'kind', 'loud', str(me.acctid), str(anna), str(bert)):
            self.assertNotIn(theirs, said)
        # Above what was said before, in the order they were pinned in, and the mark at the head of the first is no emote.
        words = lambda body, number: plain(re.search(r"(?s)<div class='rz-comment-text([^']*)'>(.*?)</div>", line(body, number))[2]).strip()  # noqa: E731
        action = lambda body, number: 'rz-comment-action' in re.search(r"<div class='rz-comment-text[^']*'>", line(body, number))[0]  # noqa: E731
        body = self.open(cora)
        self.assertEqual(([mine, his, hail, before], ':waves at everybody & <b>all</b>.', False), (feeds.numbers(body), words(body, hail), action(body, hail)))
        self.assertIn("class='colDkGreen'>everybody</span>", line(body, hail))
        self.assertIn('Hidden from Rowan.', plain(line(body, hail)))
        # The reader: the one they blocked is on no page of theirs, and they count the one reply they hadn't seen.
        village = self.show(me, 'village.php')
        kept = self.left(me)
        self.assertEqual((1, [mine, hail, before]), (feeds.button(village)[0], [int(number) for number in re.findall(r"id='rz-line-(\d+)'", village) if int(number) not in (seen, new)]))
        everyone, following = self.open(me), self.open(me, 'feed.php?op=following')
        self.assertEqual(([mine, hail, before], [hail]), (feeds.numbers(everyone), feeds.numbers(following)))
        self.assertIn('Players You Follow', plain(following))
        page = self.open(me, f'bio.php?char={anna}', None)
        self.assertEqual([hail], feeds.numbers(page))
        for shown in (village, everyone, following, page, self.open(me, 'feed.php?op=yours'), self.show(me, 'news.php')):
            self.assertNotIn('idden from Rowan', shown)
            self.assertNotIn('BoardBert', shown)
            self.assertNotRegex(shown, rf'\b(?:{bert}|{answer}|{his}|{down}|{waits})\b')
        self.assertEqual(['BoardBert'], [plain(name).split()[-1] for name in re.findall(r'(?s)<span class="rz-who-name"><b>(.*?)</b>', self.open(me, 'feed.php?op=blocked', 'Players You Blocked'))])
        self.assertIn('You blocked this player.', plain(self.open(me, f'bio.php?char={bert}', None)))
        # The game keeps the village, and no number of a player in it or among its links; and no address asked for, no log of the command's and no line of the server's names one but the links on names.
        for theirs in (anna, bert, cora.acctid):
            self.assertNotIn(str(theirs), kept['allowednavs'] + kept['restorepage'] + re.sub(r'bio\.php\?char=\d+|(?:follow|block|report|like|takedown|reply|pin|all):\d+(?::\d+)?', '', kept['kept']))
        replies = self.open(me, 'feed.php?op=replies')
        self.assertEqual([mine], feeds.numbers(replies))
        self.assertIn('Look in the inn.', plain(line(replies, mine)))
        self.assertEqual(0, feeds.button(self.show(me, 'village.php'))[0])
        self.assertEqual(new, int(self.query('SELECT repliesseen FROM account_feed WHERE acctid=?', [me.acctid])[0]['repliesseen']))
        # The one who was blocked reads nothing of the one who blocked them, and is told nothing.
        he, status, _ = self.sign_in('BoardBert', PASSWORD)
        self.assertEqual(303, status)
        self.assertEqual([his, hail, before], feeds.numbers(self.open(he)))
        for n, asked in enumerate(re.findall(r'(?:GET|POST) (\S+)', log.read_text()[start:])):
            self.assertRegex(asked, r'\A/(?:(?:feed|village|news|login|index|home|chatfeed|badnav|newday)\.php(?:\?[^ ]*)?|bio\.php\?char=\d+|assets/\S*)\Z', str(n))
            self.assertNotRegex(asked, rf"\b(?:{'|'.join(map(str, (hail, answer, his, down, waits, mine, seen, new)))})\b")
        # Moderation: what was reported waits, and what staff took down is in the record, with who, when and why, and comes back with its reply.
        reported = self.show(keeper, 'moderate.php')
        self.assertIn('Too loud.', plain(reported))
        self.assertIn('waves at everybody', plain(reported))
        record = self.show(keeper, 'moderate.php?op=audit')
        self.assertIn('Taken down by', plain(record))
        self.assertIn('"Be kind."', plain(record))
        for staffs in (reported, record, self.show(keeper, 'moderate.php?op=said')):
            self.assertNotRegex(plain(staffs), r'(?i)follow|blocked|Rowan blocks')
        number = self.query('SELECT modid FROM moderatedcomments WHERE commentid=?', [down])[0]['modid']
        self.press_to(keeper, record, f'line:{number}')
        body = self.open(cora)
        self.assertEqual([mine, down, his, hail, before], feeds.numbers(body))
        self.assertIn('It waits for it.', plain(line(body, down)))

    def test_an_old_address_of_the_board_says_that_it_is_gone(self):
        """Who stood on the board when the game was upgraded has its page kept, its links allowed and its address as where they were; each of them answers alike, and leads back."""
        fields = {'op=post': {'text': 'Too late.'}, 'op=follow': {'id': '1'}}
        addresses = (BOARD, BOARD + '&op=following', BOARD + '&op=replies', BOARD + '&op=notices&id=1', BOARD + '&op=staff', BOARD + '&op=post', BOARD + '&op=follow')
        for login, state, way in (('BoardStands', {}, ('Return to ', 'village.php')), ('BoardLies', {'alive': 0, 'hitpoints': 0}, ('Return to the Shades', 'shades.php'))):
            me = self.player(login, **state)
            self.show(me, way[1])
            self.put(me.acctid, restorepage=BOARD, allowednavs=self.serialized({address: True for address in addresses}))
            self.query("UPDATE accounts_output SET output=REPLACE(output,'</main>',?) WHERE acctid=?", [f'<a href="{html.escape(BOARD)}&amp;op=following">The old Following</a></main>', me.acctid])
            if login == 'BoardStands':
                self.says('village', me.acctid, 'Before.')
                self.upgraded()
            # What they left is there to be read still, and nothing of it is an error.
            self.assertIn('The old Following', self.page(me.request('badnav.php')))
            for address in addresses:
                with self.subTest(login=login, address=address):
                    self.allow(me.acctid, address)
                    body = self.page(me.request(address, fields.get(address.rpartition('&')[2])), 200)
                    self.assertIn(GONE, plain(body))
                    onward = [html.unescape(link) for link, words in re.findall(r'(?s)<a[^>]*href="([^"]+)"[^>]*>(.*?)</a>', body) if plain(words).strip().startswith(way[0].strip()) or way[0].strip() in plain(words)]
                    self.assertTrue(onward, plain(body)[:600])
                    self.assertTrue(onward[0].startswith(way[1]), onward)
                    self.assertEqual(200, me.request(onward[0])[0])
        # An address no page allows leads back to the page that was left, as any other does; and a visitor is asked to sign in.
        self.show(me, 'shades.php')
        status, headers, _ = me.request(BOARD + '&op=yours')
        self.assertEqual((302, 'badnav.php'), (status, headers['Location']))
        status, _, body = Client(self.port).request(BOARD)
        self.assertIn(status, (200, 302, 303))
        self.assertNotIn('Something Went Wrong', body)


if __name__ == '__main__':
    unittest.main()
