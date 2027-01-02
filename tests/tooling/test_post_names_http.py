""""@Rowan" (maintenance task 100; lib/post_names.php), over HTTP as a player plays it, without scripts but for the questions a script asks.

- A post and a reply at each public place, from its own box and from the feed's: who is told, the link, and that a closed place leaves nothing behind.
- Replies: an answer and a name, "Named you", every reply in sight, what an open page's script is told, and what is read.
- A block either way and taken back, the line taken down and put back by staff, and a place whose module is turned off.
- The list of players: what a question gets, its limit, and who gets none; no address, log, kept page or staff list names whom a line calls.

Which names call whom is tests/unit/PostNamesTest.php's; how it looks and what the script does with a key is tests/browser/names.py's. The fixtures are test_feed_http.py's.
"""
import html
import json
import re
import unittest

import test_feed_http as feeds
import test_same_post_http as same
from test_account_mail_http import Client

plain, line, row = same.plain, same.line, same.row
EDIT_COMMENTS, AUDIT, GROTTO = 16, feeds.GROTTO, feeds.GROTTO
REPLIES = 'feed.php?op=replies'
# Each place of a talk as test_same_post_http.py enters it; these are the closed ones.
CLOSED = ('hall', 'rock', 'lodge', 'shades', 'tent', 'staff chat', 'petition')


def words(body, number):
    """A line's words as markup."""
    return re.search(r"(?s)<div class='rz-comment-text[^']*'>(.*?)</div>", line(body, number))[1]


def link(player, name, end=''):
    quiet = " rel='noreferrer'" if end == '&from=feed' else ''
    return f"<a class='rz-at' href='bio.php?char={player}{html.escape(end)}'{quiet}>@{name}</a>"


def when(body, number):
    """Whether "Named you" follows the time of a line, a post's or a reply's, and how often it stands there."""
    top = re.search(r"(?s)<div class='rz-post-who'>(.*?)<details class='rz-post-more'>", line(body, number))[1]
    return bool(re.search(r"</time> &middot; <span class='rz-named'>Named you</span>(?:</p>|</span></div>)</div>\Z", top)), top.count('Named you')


class PostNamesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name, _held in feeds.FeedHttpTests.__dict__.items():
        if not _name.startswith(('test_', '__')) and _name not in ('setUp', 'tearDown', 'maxDiff'):
            locals()[_name] = _held
    for _name in ('enter', 'PLACES', 'OPEN'):
        locals()[_name] = same.SamePostHttpTests.__dict__[_name]
    del _name, _held

    def setUp(self):
        feeds.FeedHttpTests.__dict__['setUp'](self)
        self.query('DELETE FROM commentary_names')

    def tearDown(self):
        self.query('DELETE FROM commentary_names')
        feeds.FeedHttpTests.__dict__['tearDown'](self)

    def calls(self, number):
        """Whom a line calls: [(the player, the name as it was typed)]."""
        return [(int(found['acctid']), found['name']) for found in self.query('SELECT acctid,name FROM commentary_names WHERE commentid=? ORDER BY acctid', [number])]

    def newest(self):
        return int(self.query('SELECT MAX(commentid) AS n FROM commentary')[0]['n'])

    def said_at(self, client, body, typed):
        """A line sent from a place's own box: its number."""
        action, inside = re.search(r"(?s)<form action=\"([^\"]*)\" method='POST' autocomplete='false' class='rz-talkform'>(.*?)</form>", body).groups()
        self.page(client.request(html.unescape(action), {**dict(same.HIDDEN.findall(inside)), 'insertcommentary': typed}), 200, None)
        return self.newest()

    def number(self, client):
        return feeds.button(self.show(client, 'list.php'))[0]

    # Where a name calls ---------------------------------------------------------------------------------------------

    def test_each_public_place_tells_and_a_closed_one_leaves_nothing_behind(self):
        for n, place in enumerate(self.PLACES):
            with self.subTest(place=place):
                for table in ('commentary', 'commentary_names', 'account_feed'):
                    self.query(f'DELETE FROM {table}')
                called = self.reader(f'Calledone{chr(97 + n)}')
                name = self.row(called)['name'].split(' ')[1].replace('`0', '')
                me, section, address = self.enter(f'PlaceCaller{n}', place)
                post = self.said_at(me, self.show(me, address), f'Well met, @{name}.')
                self.assertEqual([(section, True)], [(found['section'], f'@{name}' in found['comment']) for found in self.query('SELECT section,comment FROM commentary')])
                body, _, _ = self.after_place(me, self.reply(me, self.show(me, address), post, f'And again, @{name.upper()}.')[0])
                answer = self.newest()
                public = place in self.OPEN
                self.assertEqual(not public, place in CLOSED)
                end = '&from=motd' if place == 'motd' else ''
                if public:
                    self.assertEqual([[(called.acctid, name)], [(called.acctid, name.upper())]], [self.calls(post), self.calls(answer)])
                    self.assertEqual([f'Well met, {link(called.acctid, name, end)}.', f'And again, {link(called.acctid, name.upper(), end)}.'], [words(body, post), words(body, answer)])
                    self.assertEqual(2, self.number(called))
                    replies = self.open(called, REPLIES)
                    self.assertEqual(([post], (True, 1), (True, 1)), (feeds.numbers(replies), when(replies, post), when(replies, answer)))
                else:
                    self.assertEqual([], self.query('SELECT * FROM commentary_names'))
                    self.assertEqual([f'Well met, @{name}.', f'And again, @{name.upper()}.'], [words(body, post), words(body, answer)])
                    self.assertNotIn('data-rz-names', body)
                    self.assertNotIn("class='rz-at'", body)
                    self.assertEqual(0, self.number(called))
                    self.assertIn('Nobody has replied to you or named you yet.', plain(self.open(called, REPLIES)))

    def after_place(self, client, answer):
        return same.SamePostHttpTests.__dict__['after'](self, client, answer)

    def test_from_the_feed_and_from_a_players_page(self):
        me, rowan, maren = self.reader('Askerone'), self.reader('Feedrowan'), self.someone('Feedmaren')
        me_name = 'Askerone'
        self.show(me, 'forest.php')
        body, _ = self.after(me, self.post(me, '@Feedrowan, two for the hunt? @feedmaren has the lantern. I am @Askerone, and @Nobodyatall knows.')[0])
        post = self.newest()
        self.assertEqual(([('at-forest', '@Feedrowan, two for the hunt? @feedmaren has the lantern. I am @Askerone, and @Nobodyatall knows.')], sorted([(rowan.acctid, 'Feedrowan'), (maren, 'feedmaren'), (me.acctid, me_name)])), (self.places(post), self.calls(post)))
        at = f"{link(rowan.acctid, 'Feedrowan', '&from=feed')}, two for the hunt? {link(maren, 'feedmaren', '&from=feed')} has the lantern. I am {link(me.acctid, me_name, '&from=feed')}, and @Nobodyatall knows."
        self.assertEqual((at, (False, 0)), (words(body, post), when(body, post)), '"Named you" is in Replies alone')
        self.after(me, self.reply(me, body, post, '/me waves at @Feedrowan.')[0])
        answer = self.newest()
        # On the author's page, from the feed and from the game, and every tab.
        for client, address, title, end in ((rowan, f'bio.php?char={me.acctid}&from=feed', 'Page Askerone', '&from=feed'), (rowan, f'bio.php?char={me.acctid}', 'Page Askerone', ''), (me, 'feed.php?op=yours', feeds.TITLE, '&from=feed'), (rowan, REPLIES, feeds.TITLE, '&from=feed')):
            shown = self.open(client, address, title)
            self.assertEqual([at.replace('&amp;from=feed', html.escape(end)).replace('' if end else " rel='noreferrer'", ''), f" waves at {link(rowan.acctid, 'Feedrowan', end)}."], [words(shown, post), words(shown, answer)], address)
            self.assertEqual(address == REPLIES, 'Named you' in shown, address)
        # The link opens his page, which leads back to the tab it was opened from.
        shown = self.open(rowan, f'bio.php?char={maren}&from=feed', 'Page Feedmaren')
        self.assertIn('href="feed.php?op=replies"', shown)
        # The author is told nothing of their own name.
        self.assertEqual((0, 2), (self.number(me), len(self.query('SELECT commentid FROM commentary'))))
        self.assertIn('Nobody has replied to you or named you yet.', plain(self.open(me, REPLIES)))
        # A line refused calls nobody: too many letters are cut, nothing typed is nothing, and the dead can't post.
        self.put(me.acctid, hitpoints=0, alive=0)
        before = self.query('SELECT * FROM commentary_names')
        self.assertEqual(409, me.request('feed.php', {**self.box(self.open(rowan))[1], 'csrf_token': re.search(r'name="csrf_token" value="([0-9a-f]{64})"', self.open(me))[1], 'insertcommentary': '@Feedrowan?'})[0])
        self.assertEqual(before, self.query('SELECT * FROM commentary_names'))

    # Replies --------------------------------------------------------------------------------------------------------

    def test_replies_holds_answers_and_names(self):
        rowan, maren, brannock = self.reader('Tabrowan'), self.reader('Tabmaren'), self.reader('Tabbrannock')
        speaks = lambda client, typed: (self.after(client, self.post(client, typed)[0]), self.newest())[1]  # noqa: E731
        answers = lambda client, post, typed, address='feed.php': (self.after(client, self.reply(client, self.open(client, address), post, typed)[0]), self.newest())[1]  # noqa: E731
        mine, theirs, quiet = speaks(rowan, 'Looking for two.'), speaks(maren, 'Who took my chair?'), speaks(maren, 'Nothing of his.')
        named = speaks(maren, 'Where is @Tabrowan?')
        for n in range(3):
            answers(brannock, theirs, f'Not me {n}.')
        under = answers(brannock, theirs, 'Ask @Tabrowan.')
        last = answers(brannock, theirs, 'Or ask nobody.')
        both = answers(maren, mine, '@Tabrowan, I am in.')
        self.assertEqual(3, self.number(rowan))
        body = self.open(rowan)
        self.assertEqual((feeds.both(3, True), 3), ((feeds.button(body), feeds.tab(body)), int(re.search(r"Replies</span><span class='rz-badge' aria-hidden='true'>(\d+)</span><span class='rz-sr'>, 3 new</span>", body)[1])))
        body = self.open(rowan, REPLIES)
        self.assertEqual(([mine, theirs, named], feeds.both(0, True)), (feeds.numbers(body), (feeds.button(body), feeds.tab(body))))
        # A reply that names him is in sight among all of them, and the line says so after its time; one that only answers doesn't.
        self.assertEqual(5, len(re.findall("<li class='rz-comment", line(body, theirs))) - 1)
        self.assertEqual([(True, 1), (True, 1), (True, 1), (False, 0)], [when(body, number) for number in (both, under, named, last)])
        self.assertIsNone(line(body, quiet))
        self.assertEqual(0, self.number(rowan))
        # Read, it shows all of them still, where an answer's post folds; and a press comes back to it.
        for n in range(3):
            answers(brannock, mine, f'Me too {n}.')
        self.query('DELETE FROM commentary_names WHERE commentid=?', [both])
        self.open(rowan, REPLIES)
        body = self.open(rowan, REPLIES)
        self.assertEqual((['See All 4 Replies'], 5), ([plain(found) for found in re.findall(r"(?s)<button [^>]*class='rz-post-all'[^>]*>(.*?)</button>", body)], len(re.findall("<li class='rz-comment", line(body, theirs))) - 1))
        body, to = self.after(rowan, self.press(rowan, body, f'like:{under}')[0])
        self.assertEqual((REPLIES, (True, '1')), (to, same.heart(body, under)))
        # What its script is told: nothing while nothing changed; and a reply that comes in has "Named you" as the page would.
        told = self.told(body)
        self.assertEqual([], self.feed(rowan, 'replies', 0, feeds.numbers(body), [theirs], told)['posts'])
        fresh = answers(maren, named, 'I mean @Tabrowan.')
        answer = self.feed(rowan, 'replies', 0, feeds.numbers(body), [theirs], told)
        self.assertEqual(([named], [], []), ([post['id'] for post in answer['posts']], answer['gone'], answer['rows']))
        page = self.open(rowan, REPLIES)
        strip = lambda found: re.sub(r'<time[^>]*>[^<]*', 'T', found)  # noqa: E731
        self.assertEqual(strip(line(page, fresh)), strip(line(answer['posts'][0]['html'], fresh)))
        self.assertEqual((True, 1), when(answer['posts'][0]['html'], fresh))
        self.assertIn(link(rowan.acctid, 'Tabrowan', '&from=feed'), answer['posts'][0]['html'])
        # On Everyone the same answer has the link and doesn't say so.
        answer = self.feed(rowan, 'everyone', self.newest(), [named], told={})
        self.assertEqual((True, False), (link(rowan.acctid, 'Tabrowan', '&from=feed') in answer['posts'][0]['html'], 'Named you' in answer['posts'][0]['html']))
        # A post that stands there no more, since the line that named him is gone, is gone from the open page too.
        self.query('DELETE FROM commentary WHERE commentid=?', [under])
        self.assertEqual([theirs], self.feed(rowan, 'replies', 0, feeds.numbers(page), told=self.told(page))['gone'])
        self.assertNotIn(theirs, feeds.numbers(self.open(rowan, REPLIES)))

    def test_a_new_post_comes_in_with_its_links(self):
        me, rowan = self.reader('Comesmaren'), self.reader('Comesrowan')
        for address, section in (('feed.php', None), ('village.php', 'village')):
            shown = self.show(rowan, 'village.php') if section else self.open(rowan)
            after = self.newest() if self.query('SELECT commentid FROM commentary') else 0
            self.show(me, 'village.php')
            self.after(me, self.post(me, f'Here, @Comesrowan, from {address[:4]}.')[0])
            if section:
                self.wait_over(rowan)
                status, _, body = rowan.request(f'chatfeed.php?section=village&after={after}')
                self.assertEqual(200, status, body)
                [new] = json.loads(body)['rows']
            else:
                [new] = self.feed(rowan, 'everyone', after)['rows']
            self.assertIn(f"Here, {link(rowan.acctid, 'Comesrowan', '' if section else '&from=feed')}, from", new['html'])
            self.assertIn("name='reply' maxlength='280' data-rz-names='chatfeed.php'>", new['html'])
            self.assertIn('data-rz-names', shown)

    def wait_over(self, client):
        file = self.sessions / ('sess_' + next(cookie.value for cookie in client.jar if cookie.name.lower().endswith('sessid')))
        file.write_bytes(re.sub(rb'commentary_feed_answered\|a:\d+:\{[^}]*\}', b'', file.read_bytes()))

    # Who doesn't see it ---------------------------------------------------------------------------------------------

    def test_a_block_is_silent_either_way_and_the_staff_take_down_and_put_back(self):
        rowan, maren, keeper = self.reader('Hushrowan'), self.reader('Hushmaren'), self.player('Hushkeeper', superuser=GROTTO)
        self.after(maren, self.post(maren, 'A word, @Hushrowan.')[0])
        post = self.newest()
        seen = lambda: (self.number(rowan), feeds.numbers(self.open(rowan, REPLIES)))  # noqa: E731
        self.assertEqual(1, self.number(rowan))
        for pair in ((rowan.acctid, maren.acctid), (maren.acctid, rowan.acctid)):
            self.relate('account_blocks', pair)
            self.assertEqual((0, []), seen())
            # The author's pages are what they were: the link, and the list with him in it.
            self.assertIn(link(rowan.acctid, 'Hushrowan', '&from=feed'), words(self.open(maren), post))
            self.assertEqual(['Hushrowan'], self.listed(maren, 'hushr'))
            self.assertEqual(['Hushmaren'], self.listed(rowan, 'hushm'))
            # A line written with the block there is kept as any other, and nothing in the answer tells.
            body, _ = self.after(maren, self.post(maren, f'Once more, @Hushrowan, {pair[0]}.')[0])
            self.assertIn(link(rowan.acctid, 'Hushrowan', '&from=feed'), words(body, self.newest()))
            self.assertEqual([(rowan.acctid, 'Hushrowan')], self.calls(self.newest()))
            self.assertEqual((0, []), seen())
            self.query('DELETE FROM commentary WHERE commentid=?', [self.newest()])
            self.query('DELETE FROM account_blocks')
        self.assertEqual((1, [post]), seen())
        # Staff take it down: gone for him, kept in the table; and Put It Back brings it back whole, unseen or not.
        self.query('DELETE FROM account_feed')
        answer = self.press(keeper, self.open(keeper), str(post), 'removecomment')[0]
        self.after(keeper, self.why(keeper, answer, why='It is rude.')[0])
        self.assertEqual(((0, []), [(rowan.acctid, 'Hushrowan')]), (seen(), self.calls(post)))
        record = self.show(keeper, 'moderate.php?op=audit')
        self.assertIn('A word, @Hushrowan.', plain(record))
        self.assertNotIn("class='rz-at'", record)
        back = re.search(r"(?s)<form[^>]*action=['\"]([^'\"]*)['\"][^>]*>((?:(?!</form>).)*Put It Back(?:(?!</form>).)*)</form>", record)
        pressed = re.search(r"<button[^>]*\bname=(['\"])(.*?)\1[^>]*\bvalue=(['\"])(.*?)\3[^>]*>\s*Put It Back", back[2])
        keeper.request(html.unescape(back[1]), {**dict(same.HIDDEN.findall(back[2])), **({pressed[2]: pressed[4]} if pressed else {})})
        self.assertEqual((1, [post]), seen())
        self.assertIn(link(rowan.acctid, 'Hushrowan', '&from=feed'), words(self.open(rowan, REPLIES), post))
        # Locked, he is called by nobody: plain words, no row of the list.
        self.put(rowan.acctid, locked=1)
        self.assertEqual(('A word, @Hushrowan.', []), (words(self.open(maren), post), self.listed(maren, 'hushr')))

    def test_a_place_whose_module_is_turned_off(self):
        rowan, maren = self.reader('Tavernrowan'), self.reader('Tavernmaren')
        self.query("UPDATE modules SET active=1 WHERE modulename='darkhorse'")
        self.put(maren.acctid, restorepage='forest.php?op=tables', specialinc='module:darkhorse')
        self.after(maren, self.post(maren, 'At this table, @Tavernrowan.')[0])
        post = self.newest()
        self.assertEqual([('darkhorse', 'At this table, @Tavernrowan.')], self.places(post))
        self.assertEqual(1, self.number(rowan))
        self.query("UPDATE modules SET active=0 WHERE modulename='darkhorse'")
        self.assertEqual([], feeds.numbers(self.open(rowan, REPLIES)))
        self.query('DELETE FROM account_feed')
        file = self.sessions / ('sess_' + next(cookie.value for cookie in rowan.jar if cookie.name.lower().endswith('sessid')))
        file.write_bytes(re.sub(rb'replies_new\|a:3:\{s:7:"version";a:\d+:\{[^}]*\}[^}]*\}', b'', file.read_bytes()))
        self.assertEqual(0, self.number(rowan))
        self.query("UPDATE modules SET active=1 WHERE modulename='darkhorse'")
        self.assertEqual([post], feeds.numbers(self.open(rowan, REPLIES)))

    # The list of players --------------------------------------------------------------------------------------------

    def asks_names(self, client, typed, **more):
        """A question of the script's while a name is written."""
        token = re.search(r'name="csrf_token" value="([0-9a-f]{64})"', self.open(client))[1]
        return client.request('chatfeed.php', {'csrf_token': token, 'names': typed, **more})

    def listed(self, client, typed):
        status, headers, body = self.asks_names(client, typed)
        self.assertEqual((200, 'no-store', 'application/json; charset=UTF-8'), (status, headers['Cache-Control'], headers['Content-Type']), body)
        return [found['name'] for found in json.loads(body)['names']]

    def test_the_list_while_a_name_is_written(self):
        me = self.slayer('ListAsker', name='Page Zabasker', title='Page')
        self.someone('signinzabone', name='Knight Zabrannock', title='Knight', laston=self.at(60), race='Dwarf')
        self.someone('signinzabtwo', name='Farmgirl Zabrienne', title='Farmgirl', laston=self.at(5), race='Human')
        self.someone('signinzabthree', name='Page Zabshut', title='Page', locked=1)
        self.show(me, 'village.php')
        before = self.left(me)
        status, _, body = self.asks_names(me, 'zab')
        found = json.loads(body)
        self.assertEqual((200, {'list': 'Players', 'count': '2 players'}, ['Zabrienne', 'Zabrannock']), (status, found['words'], [one['name'] for one in found['names']]))
        self.assertEqual(['Farmgirl Zabrienne', 'Knight Zabrannock'], [plain(one['html']) for one in found['names']])
        for one, race in zip(found['names'], ('human', 'dwarf')):
            self.assertRegex(one['html'], rf"\A<img src='assets/portraits/race/{race}\.svg\?v=[0-9a-f]{{12}}' alt='' width='200' height='240'><span>[^<]*</span>\Z")
        # The sign-in name finds nobody, and no answer has it; nor does a line it stands in call anybody.
        for typed in ('signin', 'signinzabone', 'SIGNINZABTWO'):
            self.assertEqual([], self.listed(me, typed))
        self.assertNotIn('signin', body)
        self.after(me, self.post(me, 'Ho, @signinzabone!')[0])
        self.assertEqual([], self.calls(self.newest()))
        # It is no hit and changes nothing of the page the player left.
        self.assertEqual(before, self.left(me))
        # What it can't read, without the token, signed out, and a question too many.
        for typed in ('', 'a b', '%', '_', '<b>'):
            self.assertEqual(400, self.asks_names(me, typed)[0], typed)
        self.assertEqual(403, me.request('chatfeed.php', {'names': 'zab'})[0])
        self.assertEqual(403, me.request('chatfeed.php', {'names': 'zab', 'csrf_token': '0' * 64})[0])
        visitor = Client(self.port)
        self.assertIn(visitor.request('chatfeed.php', {'names': 'zab', 'csrf_token': '0' * 64})[0], (302, 303, 403))
        other = self.reader('Zabsecond')
        token = re.search(r'name="csrf_token" value="([0-9a-f]{64})"', self.open(other))[1]
        statuses = [other.request('chatfeed.php', {'csrf_token': token, 'names': 'zabr'}) for _ in range(31)]
        self.assertEqual([200] * 30 + [429], [status for status, _, _ in statuses])
        self.assertIn(int(statuses[-1][1]['Retry-After']), range(1, 11))
        # The feed's own questions go on meanwhile.
        self.assertEqual(200, self.asks(other, feed='everyone', after=0)[0])

    # Whom a line calls is nobody's to read but by its words ----------------------------------------------------------

    def test_it_stands_in_no_address_no_log_and_nothing_of_staffs(self):
        # Numbers that nothing else on a page, in an address or in a log has (test_following_tells_nobody says why).
        for table, column, high in (('commentary', 'commentid', 800001), ('accounts', 'acctid', 700001)):
            first = int(self.query(f'SELECT MAX({column}) AS n FROM {table}')[0]['n'] or 0) + 1
            self.addCleanup(self.query, f'ALTER TABLE {table} AUTO_INCREMENT={first}')
            self.query(f'ALTER TABLE {table} AUTO_INCREMENT={high}')
        rowan = self.reader('Quietrowan')
        self.assertGreater(rowan.acctid, 700000)
        maren, keeper = self.reader('Quietmaren'), self.player('Quietkeeper', superuser=GROTTO)
        number = re.compile(rf'(?<!\d){rowan.acctid}(?!\d)')
        self.show(maren, 'village.php')
        log = self.server_log()
        start, errors = log.stat().st_size, self.error_log.read_text()
        post = self.said_at(maren, self.show(maren, 'village.php'), 'A word, @Quietrowan.')
        body = self.open(maren)
        self.listed(maren, 'quietr')
        self.after(maren, self.reply(maren, body, post, 'I said @Quietrowan.')[0])
        answer = self.newest()
        self.open(maren, REPLIES)
        self.feed(maren, 'everyone', answer, [post], told={})
        self.assertEqual([[(rowan.acctid, 'Quietrowan')]] * 2, [self.calls(post), self.calls(answer)])
        asked = re.findall(r'(?:GET|POST) (\S+)', log.read_text()[start:])
        self.assertGreater(len(asked), 6)
        self.assertEqual(([], errors), ([address for address in asked if number.search(address) or 'uietrowan' in address], self.error_log.read_text()))
        # What staff see: the lists, what was reported, the record and the last page of hers; the words and nothing more.
        self.query("INSERT INTO commentary_reports (commentid,reporter,reason,reportdate,closed) VALUES (?,?,'Rude.',NOW(),0)", [post, keeper.acctid])
        pages = [self.show(keeper, address) for address in ('moderate.php', 'moderate.php?op=said', 'superuser.php')]
        self.after(keeper, self.why(keeper, self.press(keeper, self.open(keeper), str(post), 'removecomment')[0], why='It is rude.')[0])
        pages.append(self.show(keeper, 'moderate.php?op=audit'))
        for shown in pages:
            self.assertIsNone(number.search(shown))
            self.assertNotIn("class='rz-at'", shown)
        self.assertEqual([True, True, False, True], ['@Quietrowan' in plain(shown) for shown in pages])
        for table, column in (('moderatedcomments', 'comment'), ('debuglog', 'message'), ('gamelog', 'message'), ('mail', 'body')):
            self.assertEqual([], [found for found in self.query(f'SELECT {column} AS held FROM {table}') if number.search(str(found['held']))], table)
        # Of the number on his button the kept page has nothing.
        self.query('DELETE FROM account_feed')
        self.assertEqual(0, self.number(rowan), 'the post is down, and its reply with it')
        self.said_at(maren, self.show(maren, 'village.php'), 'Again, @Quietrowan.')
        shown = self.show(rowan, 'village.php')
        self.assertEqual(feeds.both(1), (feeds.button(shown), feeds.tab(shown)))
        self.assertNotRegex(self.left(rowan)['kept'], r'Feed: \d|Named you|rz-tabmark')

    def test_markup_in_a_line_and_a_name_is_text_everywhere(self):
        evil = self.reader('Evilone', )
        self.put(evil.acctid, name='<i>Page</i> Evilone`0', title='<i>Page</i>')
        maren = self.reader('Evilmaren')
        self.show(maren, 'village.php')
        typed = '<b>@Evilone</b> "x\' <script>alert(1)</script>'
        body, _ = self.after(maren, self.post(maren, typed)[0])
        post = self.newest()
        wanted = f"&lt;b&gt;{link(evil.acctid, 'Evilone', '&from=feed')}&lt;/b&gt; &quot;x' &lt;script&gt;alert(1)&lt;/script&gt;"
        self.assertEqual(wanted, words(body, post))
        for client, address in ((evil, REPLIES), (maren, 'feed.php?op=yours')):
            self.assertEqual(wanted, words(self.open(client, address), post))
        self.assertEqual(wanted.replace('&amp;from=feed', '').replace(" rel='noreferrer'", ''), words(self.show(maren, 'village.php'), post))
        found = json.loads(self.asks_names(maren, 'evilo')[2])['names']
        self.assertEqual([True], ['<span>&lt;i&gt;Page&lt;/i&gt; Evilone</span>' in one['html'] for one in found])


if __name__ == '__main__':
    unittest.main()
