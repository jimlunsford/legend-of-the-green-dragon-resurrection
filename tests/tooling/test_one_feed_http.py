"""The ground of the one feed (maintenance task 95; lib/posts.php), over HTTP as a player and a moderator play it.

- A line goes only where its page still stands: from a clan's hall and the village, and under the Message of the Day, a page that is out of date
  is answered with 409, the words kept and nothing stored, and the same words go through from the page as it is now.
- Staff delete a post that has a reply, likes and a report, and put it back, and all of it is there again; what can't be put back says why.
- A deleted character takes their posts with every reply, their likes, reports, follows and blocks.
- Daily maintenance takes what hangs on nothing, whether or not the game lets old talk go.

These tests put replies, likes and follows in the tables; the pages that make them are test_same_post_http.py's (maintenance task 96). The functions are tests/unit/PostsTest.php's. The fixtures are
test_fight_page_http.py's, and how a talk and the staff's rows are read is test_talk_http.py's and test_moderation_pages_http.py's. The commentary
and the record are this file's own while it runs, and are put back.
"""
import html
import json
import os
import re
import subprocess
import time
import unittest

import test_fight_page_http as fights
import test_moderation_pages_http as moderation
import test_talk_http as talk
from php_runtime import php_json
from test_account_mail_http import text

ROOT = fights.ROOT
plain = fights.plain
MESSAGE = 'Your comment was not posted: the page you wrote it on is out of date. Go back to it and send it again. Nothing was changed.'
NEW = ('commentary_likes', 'commentary_reports', 'commentary_taken', 'account_follows', 'account_blocks')
EDIT_COMMENTS, AUDIT = moderation.COMMENTS, moderation.AUDIT


class OneFeedHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'page', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    for _name in ('at', 'says', 'clan', 'show', 'form', 'go', 'ticks', 'delete', 'back'):
        locals()[_name] = moderation.ModerationPagesHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.kept_rows = {table: cls.query(f'SELECT * FROM {table}') for table in ('commentary', 'moderatedcomments', 'clans', 'gamelog')}
        cls.offset = int(cls.php_eval("echo date('Z');"))

    @classmethod
    def tearDownClass(cls):
        try:
            for table, kept in cls.kept_rows.items():
                cls.query(f'DELETE FROM {table}')
                for row in kept:
                    cls.query(f'INSERT INTO {table} (' + ','.join(f'`{column}`' for column in row) + ') VALUES (' + ','.join('?' * len(row)) + ')', list(row.values()))
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        for name, value in (('villagechance', 0), ('comment_post_limit', 100), ('selfdelete', 1)):
            self.setting(name, value)
        self.clear()

    def tearDown(self):
        self.clear()
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    def clear(self):
        for table in ('commentary', 'moderatedcomments', 'moderatedpages', 'clans', *NEW):
            self.query(f'DELETE FROM {table}')

    # Fixtures -------------------------------------------------------------------------------------------------------

    def reply(self, post, author, words, minutes=4):
        section = self.query('SELECT section FROM commentary WHERE commentid=?', [post])[0]['section'] if self.query('SELECT commentid FROM commentary WHERE commentid=?', [post]) else 'village'
        self.query('INSERT INTO commentary (section,author,comment,postdate,parent) VALUES (?,?,?,?,?)', [section, author, words, self.at(minutes), post])
        return int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])

    def like(self, line, *who):
        for acctid in who:
            self.query('INSERT INTO commentary_likes (commentid,acctid,likedate) VALUES (?,?,NOW())', [line, acctid])

    def report(self, line, *who):
        for acctid in who:
            self.query("INSERT INTO commentary_reports (commentid,reporter,reason,reportdate,closed) VALUES (?,?,'',NOW(),0)", [line, acctid])

    def pairs(self, table, one, other):
        return [(int(row[one]), int(row[other])) for row in self.query(f'SELECT {one},{other} FROM {table} ORDER BY {one},{other}')]

    def talked(self):
        """All that was said, as it is stored but for its time."""
        return [(int(row['commentid']), row['section'], int(row['author']), row['comment'], int(row['parent'])) for row in self.query('SELECT * FROM commentary ORDER BY commentid')]

    def shown(self, body):
        """What the page's talk says, without the line over the new ones."""
        return [[words for words in items if words != talk.LINE] for items in talk.lists(body)]

    def box(self, body):
        """The talk's form on a page: its address and its fields."""
        form = re.search(r"<form action=\"([^\"]*)\" method='POST' autocomplete='false' class='rz-talkform'>(.*?)</form>", body, re.S)
        self.assertIsNotNone(form, text(body)[:600])
        fields = {html.unescape(name): html.unescape(value) for name, value in re.findall(r"<input type=['\"]hidden['\"] name=['\"]([^'\"]*)['\"] value=['\"]([^'\"]*)['\"]", form[2])}
        return html.unescape(form[1]).split('#')[0], fields

    def post(self, client, body, words):
        """The words sent from a page's box: the answer."""
        address, fields = self.box(body)
        return client.request(address, {**fields, 'insertcommentary': words})

    def assertOutOfDate(self, answer, words, way):
        """409, in the game's frame: what it says, the words as they were typed, and the one way back. Where the way leads."""
        status, headers, body = answer
        self.assertEqual((409, 'no-store'), (status, headers['Cache-Control']), text(body)[:600])
        self.assertIn(MESSAGE, plain(body))
        self.assertEqual([words], [html.unescape(kept) for kept in re.findall(r'<textarea id="rz-kept-0" readonly[^>]*>\n(.*?)</textarea>', body, re.S)])
        self.assertIn('Your comment, not posted:', plain(body))
        self.assertNotIn('rz-talkform', body)
        link = re.search(r'<a [^>]*href="([^"]*)"[^>]*>(?:(?!</a>).)*Return to the page', body, re.S)
        self.assertIsNotNone(link, body[body.index('<h1'):][:1500])
        where = html.unescape(link[1])
        self.assertEqual(way, re.sub(r'[?&]c=[0-9-]+\Z', '', where))
        return where

    # A line goes only where its page still stands -------------------------------------------------------------------

    def test_a_line_from_a_hall(self):
        """The member is made an officer, and leaves, while the page of the hall is open."""
        clan = self.clan()
        me = self.player('FeedMember', clanid=clan, clanrank=10)
        page = self.show(me, 'clan.php')
        self.assertEqual(200, self.post(me, page, 'Good evening.')[0])
        said = [(f'clan-{clan}', me.acctid, 'Good evening.')]
        stored = lambda: [(section, author, words) for _, section, author, words, _ in self.talked()]
        self.assertEqual(said, stored())
        page = self.show(me, 'clan.php')
        self.put(me.acctid, clanrank=20)
        words = 'What I had to "say" & <more>: `4red`0.'
        way = self.assertOutOfDate(self.post(me, page, words), words, 'clan.php')
        self.assertEqual(said, stored())
        # Back on the page as it is now, the same words go through.
        page = self.page(me.request(way))
        self.assertEqual(200, self.post(me, page, words)[0])
        said.append((f'clan-{clan}', me.acctid, words))
        self.assertEqual(said, stored())
        # And out of the clan: the way back leads to the clans, where there is no talk of the hall's.
        page = self.show(me, 'clan.php')
        self.put(me.acctid, clanid=0, clanrank=0)
        way = self.assertOutOfDate(self.post(me, page, 'Farewell.'), 'Farewell.', 'clan.php')
        self.assertNotIn(f'clan-{clan}', self.page(me.request(way)))
        self.assertEqual(said, stored())

    def test_a_line_from_the_village_of_a_player_slain_since(self):
        me = self.player('FeedSlain')
        page = self.show(me, 'village.php')
        self.put(me.acctid, hitpoints=0, alive=0)
        way = self.assertOutOfDate(self.post(me, page, 'I was just saying...'), 'I was just saying...', 'village.php')
        self.assertEqual([], self.talked())
        # The way back leads the dead to the Shades, where they speak, as they do under the Message of the Day.
        status, headers, _ = me.request(way)
        self.assertEqual((302, 'shades.php'), (status, re.sub(r'\?c=[0-9-]+\Z', '', headers['Location'])))
        page = self.show(me, 'shades.php')
        self.assertEqual(200, self.post(me, page, 'Woe.')[0])
        page = self.page(me.request('motd.php'))
        self.assertEqual(200, self.post(me, page, 'Boo.')[0])
        self.assertEqual([('shade', ':`3despairs, "`#Woe.`3"'), ('motd', 'Boo.')], [(section, words) for _, section, _, words, _ in self.talked()])
        # Alive again: the page of the Shades is out of date, and the village takes the line.
        page = self.show(me, 'shades.php')
        self.put(me.acctid, hitpoints=500, alive=1)
        self.assertOutOfDate(self.post(me, page, 'Woe again.'), 'Woe again.', 'shades.php')
        page = self.show(me, 'village.php')
        self.assertEqual(200, self.post(me, page, 'I was just saying...')[0])
        self.assertEqual(('village', 'I was just saying...'), self.talked()[-1][1:4:2])
        self.assertEqual(3, len(self.talked()))

    def test_under_the_message_of_the_day_and_where_nothing_was_shown(self):
        """The living may speak there whatever changed since; the dead from a page they had while alive get the paper's own answer."""
        me = self.player('FeedReader')
        page = self.page(me.request('motd.php'))
        self.put(me.acctid, clanid=7, clanrank=10)
        self.assertEqual(200, self.post(me, page, 'Well met.')[0])
        page = self.page(me.request('motd.php'))
        self.put(me.acctid, hitpoints=0, alive=0)
        self.assertOutOfDate(self.post(me, page, 'Ahem.'), 'Ahem.', 'motd.php')
        page = self.page(me.request('motd.php'))
        self.assertEqual(200, self.post(me, page, 'Ahem.')[0])
        self.assertEqual(['Well met.', 'Ahem.'], [words for _, _, _, words, _ in self.talked()])
        # A place whose page this session never had is refused as it was, and so is one that is none.
        address, fields = self.box(self.page(me.request('motd.php')))
        for section in ('veterans', 'gardens', 'clan-1', 'nowhere'):
            status, _, body = me.request(address, {**fields, 'section': section, 'insertcommentary': 'Hello?'})
            self.assertEqual((400, True), (status, 'Invalid comment.' in plain(body)), section)
        self.assertEqual(2, len(self.talked()))

    # Deleting and putting back --------------------------------------------------------------------------------------

    def test_staff_take_down_a_post_with_a_reply_and_likes_and_put_it_back(self):
        keeper, reader = self.player('FeedKeeper', superuser=EDIT_COMMENTS | AUDIT), self.player('FeedGuest')
        you = self.account('FeedTalker')
        post = self.says('village', you, 'The post.')
        reply = self.reply(post, reader.acctid, 'The answer.')
        beside = self.says('village', you, 'Beside it.', 3)
        for line in (post, reply):
            self.like(line, you, reader.acctid)
        self.report(post, reader.acctid)
        before = self.talked()
        hangs = lambda: (self.pairs('commentary_likes', 'commentid', 'acctid'), self.pairs('commentary_reports', 'commentid', 'reporter'))
        hanging = hangs()
        self.assertEqual((4, 1), tuple(map(len, hanging)))
        # A player's page shows the posts, the newest first, and the reply under its own; the staff's list shows every line, as it was said.
        body = self.show(reader, 'village.php')
        self.assertEqual([['Beside it.', 'The post.']], self.shown(body))
        self.assertEqual({post: ['The answer.'], beside: []}, talk.replies(body))
        self.assertEqual(['The post.', 'The answer.', 'Beside it.'], moderation.said(self.show(keeper, moderation.SAID, 'Moderation')))
        body = self.delete(keeper, '', 0, post)
        self.assertEqual(['The answer.', 'Beside it.'], moderation.said(body))
        self.assertEqual([line for line in before if line[0] != post], self.talked())
        self.assertEqual(hanging, hangs(), 'its likes, its report and its reply stay where they are')
        self.assertEqual([keeper.acctid], [int(row['closed']) for row in self.query('SELECT closed FROM commentary_reports')], 'and the report is closed, by who took it down (maintenance task 99)')
        self.assertEqual([['Beside it.']], self.shown(self.show(reader, 'village.php')))
        kept = self.query('SELECT modid,commentid,author,byauthor,comment FROM moderatedcomments')
        self.assertEqual([(post, you, 0)], [(int(row['commentid']), int(row['author']), int(row['byauthor'])) for row in kept])
        self.assertEqual('0', str(self.read(kept[0]['comment'])['parent']))
        self.assertEqual(['Back in its place. A letter tells Farmboy FeedTalker.'], moderation.done(self.back(keeper, int(kept[0]['modid']))))
        self.assertEqual((before, hanging, []), (self.talked(), hangs(), self.query('SELECT modid FROM moderatedcomments')))
        self.assertEqual([['Beside it.', 'The post.']], self.shown(self.show(reader, 'village.php')))
        # A reply that was taken down comes back to its post, and not without one; what its author took down doesn't come back either, and has no button.
        self.delete(keeper, '', 0, reply, beside)
        ids = {int(row['commentid']): int(row['modid']) for row in self.query('SELECT modid,commentid FROM moderatedcomments')}
        self.query('DELETE FROM commentary WHERE commentid=?', [post])
        self.query('UPDATE moderatedcomments SET byauthor=1 WHERE commentid=?', [beside])
        for line, why in ((reply, "It is a reply to a post that's gone, so it can't be put back."), (beside, "It was taken down by its author, so it can't be put back.")):
            body = self.back(keeper, ids[line])
            self.assertEqual(['Nothing was put back. ' + why], moderation.done(body))
        self.assertEqual([], self.talked())
        self.assertEqual({'The answer.': ['Put It Back'], 'Beside it.': []}, {row['words']: row['acts'] for row in moderation.items(body)})

    # A deleted character, and daily maintenance ---------------------------------------------------------------------

    def test_a_deleted_character_takes_all_of_it(self):
        me, you, third = self.player('FeedLeaver'), self.account('FeedStays'), self.account('FeedThird')
        post = self.says('village', me.acctid, 'Mine.')
        on_mine = self.reply(post, you, 'On yours.')
        theirs = self.says('inn', you, 'Theirs.')
        mine = self.reply(theirs, me.acctid, 'On theirs.')
        for line in (post, on_mine, theirs, mine):
            self.like(line, me.acctid, third)
            self.report(line, me.acctid, third)
        for whose in (me.acctid, you):
            # And what staff took off a page (maintenance task 99).
            self.query("INSERT INTO moderatedpages (acctid,moderator,moddate,reason,parts) VALUES (?,1,NOW(),'Why.',?)", [whose, '{"motto":"Words."}'])
        for table, one, other, date in (('account_follows', 'follower', 'followed', 'followdate'), ('account_blocks', 'blocker', 'blocked', 'blockdate')):
            for pair in ((me.acctid, you), (you, me.acctid), (you, third)):
                self.query(f'INSERT INTO {table} ({one},{other},{date}) VALUES (?,?,NOW())', list(pair))
        for who in (me.acctid, you):
            self.query('INSERT INTO commentary_taken (author,postdate) VALUES (?,NOW())', [who])
        address = f'prefs.php?op=suicide&userid={me.acctid}'
        asked = self.page(me.request(address, self.form(self.show(me, 'prefs.php'), address)), 200, None)
        status, _, body = me.request(address, self.form(asked, address))
        self.assertIn(status, (200, 303), text(body)[:600])
        self.assertEqual([], self.query('SELECT acctid FROM accounts WHERE acctid=?', [me.acctid]), text(body)[:600])
        self.assertEqual([theirs], [line[0] for line in self.talked()])
        self.assertEqual([(theirs, third)], self.pairs('commentary_likes', 'commentid', 'acctid'))
        self.assertEqual([(theirs, third)], self.pairs('commentary_reports', 'commentid', 'reporter'))
        self.assertEqual([(you, third)], self.pairs('account_follows', 'follower', 'followed'))
        self.assertEqual([(you, third)], self.pairs('account_blocks', 'blocker', 'blocked'))
        self.assertEqual([you], [int(row['author']) for row in self.query('SELECT author FROM commentary_taken')])
        self.assertEqual([you], [int(row['acctid']) for row in self.query('SELECT acctid FROM moderatedpages')])

    def maintain(self):
        """Daily maintenance, as the host's schedule runs it, on a day it has not run yet: the game log's new lines."""
        self.query("DELETE FROM settings WHERE setting='maintenance_day' OR setting LIKE 'mh:%'")
        last = int(self.query('SELECT COALESCE(MAX(logid),0) AS n FROM gamelog')[0]['n'])
        done = subprocess.run([self.php, 'cron.php'], cwd=ROOT, env=dict(os.environ, LOGD_DBCONNECT=str(self.config)), capture_output=True, text=True, timeout=60)
        self.assertEqual('complete', php_json(done, 'cron.php', stderr=False)['maintenance'])
        return [row['message'] for row in self.query('SELECT message FROM gamelog WHERE logid>? ORDER BY logid', [last])]

    def test_daily_maintenance_takes_what_hangs_on_nothing(self):
        me, you = self.account('FeedOne'), self.account('FeedTwo')
        for who in (me, you):
            self.put(who, laston=self.at(0), regdate=self.at(5), level=5)
        for days in (180, 0):
            with self.subTest(expirecontent=days):
                self.setting('expirecontent', days)
                self.clear()
                # At a closed place: what is said at a public one stays (maintenance task 96).
                old = self.says('shade', me, 'Long ago.', 181 * 1440)
                answer = self.reply(old, you, 'Not so long ago.')
                post = self.says('village', me, 'Today.')
                fresh = self.reply(post, you, 'Today too.')
                gone = post + 1000
                lost = self.reply(gone, you, 'To nothing.')
                # What staff deleted can come back, and its reply waits for it.
                copy = {'commentid': gone + 1, 'section': 'village', 'author': me, 'comment': 'Deleted.', 'postdate': self.at(9), 'parent': 0}
                self.query('INSERT INTO moderatedcomments (moderator,moddate,comment,commentid,author) VALUES (1,?,?,?,?)', [self.at(2), self.serialized(copy), gone + 1, me])
                waits = self.reply(gone + 1, you, 'To one that may come back.')
                nobody = 4294967000
                for line in (old, answer, post, fresh, lost, waits, gone, gone + 1):
                    self.like(line, me)
                    self.report(line, you)
                self.like(post, nobody)
                self.report(post, nobody)
                for table, one, other, date in (('account_follows', 'follower', 'followed', 'followdate'), ('account_blocks', 'blocker', 'blocked', 'blockdate')):
                    for pair in ((me, you), (me, nobody), (nobody, me)):
                        self.query(f'INSERT INTO {table} ({one},{other},{date}) VALUES (?,?,NOW())', list(pair))
                # The record of what staff took off players' pages goes as the record of lines does, and with its player (maintenance task 99).
                for whose, days_ago in ((me, 181), (me, 179), (nobody, 1)):
                    self.query("INSERT INTO moderatedpages (acctid,moderator,moddate,reason,parts) VALUES (?,1,?,'Why.',?)", [whose, self.at(days_ago * 1440), '{"motto":"Words."}'])
                for minutes in (1, 61):
                    self.query('INSERT INTO commentary_taken (author,postdate) VALUES (?,?)', [me, self.at(minutes)])
                log = self.maintain()
                stay = sorted(([] if days else [old, answer]) + [post, fresh, waits])
                self.assertEqual(stay, [line[0] for line in self.talked()])
                hang = sorted([*stay, gone + 1])
                self.assertEqual([(line, me) for line in hang], self.pairs('commentary_likes', 'commentid', 'acctid'))
                self.assertEqual([(line, you) for line in hang], self.pairs('commentary_reports', 'commentid', 'reporter'))
                self.assertEqual([(me, you)], self.pairs('account_follows', 'follower', 'followed'))
                self.assertEqual([(me, you)], self.pairs('account_blocks', 'blocker', 'blocked'))
                self.assertEqual(1, len(self.query('SELECT takenid FROM commentary_taken')))
                self.assertEqual(1, len(self.query('SELECT modid FROM moderatedcomments')))
                self.assertEqual([me] * (1 if days else 2), [int(row['acctid']) for row in self.query('SELECT acctid FROM moderatedpages')])
                # The game log says what it said: the one old line, and nothing of what hung on it; and since maintenance task 99 the one old record of a page.
                self.assertEqual(['Deleted 1 old comments.', 'Deleted 0 old moderated comments.', "Deleted 1 old records of players' pages."] if days else [], [line for line in log if line.startswith('Deleted ')])
                self.assertEqual([], [line for line in log if re.search(r'repl|like|report|follow|block|hang', line, re.I)])


if __name__ == '__main__':
    unittest.main()
