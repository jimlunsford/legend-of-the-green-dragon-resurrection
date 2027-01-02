"""What points buy at the Hunter's Lodge (maintenance task 87, The Lodge's Book; docs/UI-DESIGN-SPEC.md, "The lodge inside",
"A name to write" and "A room for the night"), played over HTTP as a player plays them.

- The lodge inside: the points, the shelf, what pays points, the talk, the story; the door and the Points page; a host's module.
- A name to write, wrong and right; each purchase, every try to pay twice, pay less or buy unseen; ten nights.
- Where a name shows: the panel, the shops, a trade, a fight, the new day, a player's fight and its mail, the barman, the bio page,
  the stables, the goldmine, the road, the dead's pages, a dragon kill, a staff edit.
- The inn's room with nights paid for ahead. The staff's Lodge Names. With the module off. An older template and the safe frame.

The fixtures are test_travel_lodge_pages_http.py's: its players, its pinned clock, its tree and its host's module.
"""
import html
import json
import re
import unittest

import test_fight_page_http as fights
import test_travel_lodge_pages_http as travel

said, plain = fights.said, fights.plain
answer, lead, heads, menu, wayout, ways = travel.answer, travel.lead, travel.heads, travel.menu, travel.wayout, travel.ways
LODGE = "JCP's Hunter Lodge"
BOOK = 'runmodule.php?module=lodgebook&op='
NIGHTS = BOOK + 'nights'
ROOM = 'inn.php?op=room'
NAMES = BOOK + 'names'
SU_EDIT_COMMENTS, SU_EDIT_USERS = 16, 64
TITLES = {'weapon': 'Name Your Weapon', 'armor': 'Name Your Armor', 'mount': 'Name Your Mount'}
KINDS = "A name has only letters, numbers, spaces and ' - . , ! ? & in it."
# A name with every mark that could trip a page: an entity's beginning, an ampersand, an apostrophe, and marks that end a sentence.
HARD = "Tom &copy D'Arc-7, Jr.!?"
STORY = ["You follow a narrow path away from the stables and come across a rustic Hunter's Lodge.", 'A guard stops you at the door and asks to see your membership card.',
         'Upon showing it to him, he says, "Very good sir, welcome to the J. C. Petersen Hunting Lodge.', 'You enter a room dominated by a large fireplace at the far end.',
         'The wood-panelled walls are covered with weapons, shields, and mounted hunting trophies, including the heads of several dragons that seem to move in the flickering light.',
         'Many high-backed leather chairs fill the room.', 'In the chair closest to the fire sits J. C. Petersen, reading a heavy tome entitled "Alchemy Today."',
         'As you approach, a large hunting dog at his feet raises her head and looks at you.', 'Sensing that you belong, she lays down and goes back to sleep.']


def shelf(body):
    """The lodge's rows: (title, line, what stands at the end, its address or None)."""
    found = re.search(r'<ul class="rz-wares rz-lodge-wares">(.*?)</ul>', body, re.S)
    rows = []
    for classes, title, line, side in re.findall(r'<li class="(rz-ware[^"]*)"><div class="rz-ware-text"><b>(.*?)</b><p>(.*?)</p></div>(.*?)</li>', '' if found is None else found[1], re.S):
        link = re.search(r'<(?:a class="button" href|form method="POST" action)="([^"]+)"', side)
        rows.append((plain(title), plain(line), plain(re.sub(r'</(?:span|b)>', ' ', side)), None if link is None else html.unescape(link[1])))
        assert ('rz-ware-far' in classes) == (link is None) == ('rz-short' in side), side
    return rows


def labels(body):
    """What a row's buttons say to a screen reader."""
    return [html.unescape(found) for found in re.findall(r'aria-label="([^"]*)"', re.search(r'<ul class="rz-wares rz-lodge-wares">(.*?)</ul>', body, re.S)[1])]


def pays(body):
    found = re.search(r'<p class="rz-banknote rz-lodge-pays">(.*?)</p>', body, re.S)[1]
    line = re.search(r'<span>(.*?)</span>', found)
    return None if line is None else plain(line[1]), [(html.unescape(href), plain(label)) for href, label in re.findall(r'<a href="([^"]+)">(.*?)</a>', found)]


def writing(body):
    """The page to write a name on: what is in the box, what is wrong, how it looks, its buttons."""
    box = re.search(r'<input id="rz-name" name="name" type="text" autocomplete="off" maxlength="60" value="([^"]*)"( aria-invalid="true")? aria-describedby="([^"]*)">', body)
    if box is None:
        return None
    why = re.search(r'<p class="rz-bet-why" id="rz-name-why">(.*?)</p>', body, re.S)
    assert (why is None) == (box[2] is None) and ('rz-name-why' in box[3]) == (why is not None), box[0]
    looks = re.search(r'<section class="rz-looks" role="status">(.*?)</section>', body, re.S)
    gold = re.search(r'<button type="submit" class="button rz-button-primary rz-button-big"[^>]* aria-label="([^"]*)">(.*?)</button>', body, re.S)
    show = re.search(r'<button type="submit" form="rz-nameform" class="([^"]*)">(.*?)</button>', body)
    return {'value': html.unescape(box[1]), 'why': None if why is None else plain(why[1]),
            'looks': None if looks is None else [(plain(where), plain(how)) for where, how in re.findall(r'<dt>(.*?)</dt><dd>(.*?)</dd>', looks[1], re.S)],
            'gold': None if gold is None else (plain(gold[2]), html.unescape(gold[1])), 'show': (plain(show[2]), 'rz-button-primary' in show[1]),
            'promise': plain(re.search(r'<p class="rz-hint">(.*?)</p>', body, re.S)[1])}


def panel(body):
    """The panel's weapon, armor and mount."""
    side = body[body.index('</main>'):]
    found = {}
    for label in ('Weapon', 'Armor', 'Mount'):
        row = re.search(r'>\s*' + label + r'</(?:span|dt|div)>\s*<(?:span|dd|div|b)[^>]*>(.*?)</(?:span|dd|div|b)>', side, re.S)
        found[label] = None if row is None else plain(row[1])
    return found


class LodgeShopHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'show', 'form', 'actions', 'everything',
                  'older_template', 'foe', 'stored_fight', 'change_foe', 'begin', 'press', 'until', 'seed', 'journey', 'foes'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    for _name in ('template', 'does', 'cities', 'pref', 'logs', 'get', 'allowed', 'together', 'send', 'setUpClass', 'tearDownClass'):
        locals()[_name] = travel.TravelLodgePagesHttpTests.__dict__[_name]
    del _name

    def setUp(self):
        travel.TravelLodgePagesHttpTests.__dict__['setUp'](self)
        self.query("UPDATE modules SET active=1 WHERE modulename='lodgebook'")
        self.query("DELETE FROM module_userprefs WHERE modulename='lodgebook'")

    def tearDown(self):
        travel.TravelLodgePagesHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def member(self, login, points=75, **fields):
        """The drawings' player: level 8, a Broadsword, Chain Mail, a Pony and points to spend."""
        values = dict(level=8, hitpoints=73, maxhitpoints=96, gold=1457, goldinbank=3000, gems=6, turns=60, name=login, title='', sex=0, weapon='Broadsword', weapondmg=8, weaponvalue=2400, armor='Chain Mail',
                      armordef=8, armorvalue=2400, hashorse=1, donation=points, donationspent=0, dragonkills=0)
        return self.player(login, **{**values, **fields})

    def book(self, **settings):
        for name, value in settings.items():
            self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('lodgebook',?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)", [name, str(value)])

    def kept(self, client):
        """The module's preferences, but for when a name last changed."""
        return {row['setting']: row['value'] for row in self.query("SELECT setting,value FROM module_userprefs WHERE modulename='lodgebook' AND userid=?", [client.acctid]) if row['setting'] != 'namedat'}

    def named(self, client, name, *things):
        """The player's things as the lodge would have named them."""
        for thing in things or ('weapon', 'armor', 'mount'):
            self.pref(client, 'lodgebook', thing + 'name', name)
            if thing != 'mount':
                self.pref(client, 'lodgebook', thing + 'shop', self.row(client)[thing])
                self.put(client.acctid, **{thing: name})
        self.pref(client, 'lodgebook', 'namedat', '2026-12-26 12:00:00')

    def state(self, client):
        row = self.row(client)
        # The name and its titles too (maintenance task 67): a refused press for colors must leave the name alone.
        return {key: row[key] for key in ('donation', 'donationspent', 'gold', 'weapon', 'weapondmg', 'weaponvalue', 'armor', 'armordef', 'armorvalue', 'attack', 'defense', 'hashorse', 'turns', 'name', 'title', 'ctitle')}, self.kept(client), self.logs(client)

    def lodge(self, client):
        return self.get(client, 'lodge.php', LODGE)

    def write(self, client, thing, name, status=200):
        """The page to write a name on, opened and shown this name."""
        body = self.get(client, BOOK + 'name&thing=' + thing, TITLES[thing])
        token = re.search(r'<form id="rz-nameform" method="POST" action="([^"]+)">.*?name="csrf_token" value="([^"]+)"', body, re.S)
        return self.page(client.request(html.unescape(token[1]), {'csrf_token': token[2], 'name': name}), status, TITLES[thing])

    def button(self, client, thing, name):
        """The gold button that buys this name: (address, fields)."""
        return self.form(self.write(client, thing, name), BOOK + 'buy&thing=' + thing, name=name)

    def refuses(self, client, request, status, *lines):
        """This request changes nothing of the player, and says so."""
        before = self.state(client)
        self.allow(client.acctid, request[0])
        body = self.page(client.request(*request), status)
        self.assertEqual(before, self.state(client))
        for line in lines:
            self.assertIn(line, said(body))
        return body

    # The lodge inside -------------------------------------------------------------------------------------------------

    def test_the_lodge_inside(self):
        me = self.member('Inside')
        body = self.lodge(me)
        self.assertEqual('You have 75 points to spend.', lead(body))
        self.assertIn('You have <b>75 points</b> to spend.', body)
        self.assertEqual(['What Points Buy'], heads(body))
        # Colors in the name are first (maintenance task 87b), and 75 points are too few for them.
        self.assertEqual([('Colors in Your Name', 'Everyone sees them, in the talk, the lists and the news.', '100 points 25 short', None),
                          ('A Name for Your Weapon', 'Your Broadsword gets a name of its own. So does every weapon after it.', 'Name It 50 points', BOOK + 'name&thing=weapon'),
                          ('A Name for Your Armor', 'The same for your Chain Mail, and all your armor after it.', 'Name It 50 points', BOOK + 'name&thing=armor'),
                          ('A Name for Your Mount', 'Your Pony answers to it, and so does any mount after it.', 'Name It 50 points', BOOK + 'name&thing=mount'),
                          ('Ten Nights at the Inn', 'Paid for ahead. You have none left.', 'Buy 25 points', NIGHTS)], shelf(body))
        self.assertEqual(['Name It: A Name for Your Weapon, 50 points', 'Name It: A Name for Your Armor, 50 points', 'Name It: A Name for Your Mount, 50 points', 'Buy: Ten Nights at the Inn, 25 points'], labels(body))
        self.assertEqual(('You get 25 points for each dragon you slay, and for each friend you invite who reaches level 4.', [('referral.php', 'Invite Friends'), ('lodge.php?op=points', 'Points')]), pays(body))
        self.assertEqual([], menu(body))
        self.assertNotIn('<nav class="rz-nav"', body)
        self.assertEqual('Degolburg', wayout(body))
        words = said(body)
        for line in STORY:
            self.assertIn(line, words)
        self.assertIn('You have earned 75 points and have 75 points available to spend," and admits you in.', words)
        # The heading that said the title again is gone; the talk's own is there, then its line, then the story.
        self.assertNotIn("The Hunter's Lodge You follow", words)
        order = ['You have 75 points to spend.', 'What Points Buy', 'Colors in Your Name', 'A Name for Your Weapon', 'Ten Nights at the Inn', 'You get 25 points', 'Rugged Hunters', 'Talk quietly', 'Nearby some other rugged hunters talk.', STORY[0], STORY[-1]]
        self.assertEqual(sorted(words.index(part) for part in order), [words.index(part) for part in order])
        self.assertIn("<input type='hidden' name='section' value='hunterlodge'>", body)
        self.assertIn("<input type='hidden' name='schema' value='lodge'>", body)
        # The player's own page, by their portrait and name, is a paper since maintenance task 98: nothing allows it.
        self.assertEqual(sorted([BOOK + 'name&thing=weapon', BOOK + 'name&thing=armor', BOOK + 'name&thing=mount', NIGHTS, 'referral.php', 'lodge.php?op=points', 'village.php', 'lodge.php?comment=1', 'lodge.php?refresh=1']),
                         [address for address in self.allowed(me) if '#' not in address])
        # The Points page keeps its menu and its lists.
        points = self.get(me, 'lodge.php?op=points', LODGE)
        self.assertEqual(['Invite Friends', 'Points', 'Back to the Lodge', 'Return to Degolburg'], menu(points))

    def test_what_each_kind_of_member_reads(self):
        for login, points, spent, line, told in (('One', 1, 0, 'You have 1 point to spend.', 'You have earned 1 point and have 1 point available to spend'), ('Exact', 50, 0, 'You have 50 points to spend.', None),
                                                 ('Short', 100, 90, 'You have 10 points to spend.', 'You have earned 100 points and have 10 points available to spend'),
                                                 ('Left', 100, 99, 'You have 1 point to spend.', 'You have earned 100 points and have 1 point available to spend'),
                                                 ('Spent', 1250, 1250, 'You have no points to spend.', 'You have earned 1,250 points and have 0 points available to spend')):
            with self.subTest(login):
                me = self.member('Reads' + login, points, donationspent=spent)
                body = self.lodge(me)
                self.assertEqual(line, lead(body))
                if told:
                    self.assertIn(told, said(body))
                have = points - spent
                self.assertEqual([f'100 points {100 - have} short' if have < 100 else 'Pick Them 100 points'] + [f'50 points {50 - have} short' if have < 50 else 'Name It 50 points'] * 3
                                 + [f'25 points {25 - have} short' if have < 25 else 'Buy 25 points'], [row[2] for row in shelf(body)])
        moderator = self.member('ReadsMod', 0, superuser=SU_EDIT_COMMENTS)
        body = self.lodge(moderator)
        self.assertEqual('You have no points to spend.', lead(body))
        self.assertIn('You have earned 0 points and have 0 points available to spend', said(body))
        # A woman is greeted as one.
        self.assertIn('"Very good ma\'am, welcome', said(self.lodge(self.member('ReadsShe', sex=1))))

    def test_the_rows_with_nothing_to_name_and_with_names(self):
        me = self.member('Rows', 500, weapon='Fists', weapondmg=0, weaponvalue=0, armor='T-Shirt', armordef=0, armorvalue=0, hashorse=0)
        self.assertEqual(['The next weapon you buy gets it. So does every one after it.', 'The next armor you buy gets it. So does every one after it.', 'The next mount you buy answers to it.'],
                         [row[1] for row in shelf(self.lodge(me))][1:4])
        self.named(me, 'Biscuit', 'mount')
        for thing in ('weapon', 'armor'):
            self.pref(me, 'lodgebook', thing + 'name', 'Biscuit')
        self.pref(me, 'lodgebook', 'nights', 7)
        body = self.lodge(me)
        self.assertEqual([('Colors in Your Name', 'Everyone sees them, in the talk, the lists and the news.', 'Pick Them 100 points'),
                          ('Biscuit', 'It waits for your next weapon.', 'Rename It 25 points'), ('Biscuit', 'It waits for your next armor.', 'Rename It 25 points'), ('Biscuit', 'It waits for your next mount.', 'Rename It 25 points'),
                          ('Ten Nights at the Inn', 'Paid for ahead. You have 7 left.', 'Buy 25 points')], [row[:3] for row in shelf(body)])
        self.assertEqual(['Pick Them: Colors in Your Name, 100 points', 'Rename It: Biscuit, 25 points'], labels(body)[:2])
        other = self.member('RowsNamed', 500)
        self.named(other, HARD)
        self.pref(other, 'lodgebook', 'nights', 1)
        self.assertEqual([(HARD, "Your weapon. In the shop it's called Broadsword."), (HARD, "Your armor. In the shop it's called Chain Mail."), (HARD, "Your mount. In the stables it's called Pony."),
                          ('Ten Nights at the Inn', 'Paid for ahead. You have 1 left.')], [row[:2] for row in shelf(self.lodge(other))][1:])
        # With the weapon named already, the armor's row says it whole.
        half = self.member('RowsHalf', 500)
        self.named(half, 'Widowmaker', 'weapon')
        self.assertEqual('Your Chain Mail gets a name of its own. So does all your armor after it.', shelf(self.lodge(half))[2][1])

    def test_prices_of_nothing_and_what_pays_points(self):
        me = self.member('Prices', 500)
        self.named(me, 'Widowmaker', 'weapon')
        self.book(weaponprice=0, changeprice=0, nightsprice=0)
        # A change that costs nothing is a change of colors too, once they are paid for; unpaid, colors keep their price.
        self.assertEqual(['Colors in Your Name', 'A Name for Your Armor', 'A Name for Your Mount'], [row[0] for row in shelf(self.lodge(me))])
        self.book(colorprice=0)
        self.assertEqual(['A Name for Your Armor', 'A Name for Your Mount'], [row[0] for row in shelf(self.lodge(me))])
        self.refuses(me, (BOOK + 'colors', None), 409, "That isn't for sale any more. Nothing was changed.")
        self.refuses(me, (BOOK + 'name&thing=weapon', None), 409, "That isn't for sale any more. Nothing was changed.")
        self.book(weaponprice=60)
        self.assertEqual(('Widowmaker', 'Rename It free'), shelf(self.lodge(me))[0][0::2])
        self.assertEqual("It's free. You have 500.", lead(self.get(me, BOOK + 'name&thing=weapon', 'Name Your Weapon')))
        self.assertTrue(writing(self.get(me, BOOK + 'name&thing=armor'))['promise'].endswith('A new name later is free.'))
        self.book(weaponprice=0, armorprice=0, mountprice=0)
        body = self.lodge(me)
        self.assertEqual([], shelf(body))
        self.assertIn("There's nothing to buy with points here yet.", said(body))
        # Each line that says only what is paid.
        links = [('referral.php', 'Invite Friends'), ('lodge.php?op=points', 'Points')]
        for kill, friend, line in ((25, 40, 'You get 25 points for each dragon you slay, and 40 points for each friend you invite who reaches level 4.'), (1, 1, 'You get 1 point for each dragon you slay, and for each friend you invite who reaches level 4.'),
                                   (30, 0, 'You get 30 points for each dragon you slay.'), (0, 25, 'You get 25 points for each friend you invite who reaches level 4.'), (0, 0, None)):
            with self.subTest(kill=kill, friend=friend):
                self.book(killpoints=kill)
                self.setting('refereraward', str(friend))
                body = self.lodge(me)
                self.assertEqual((line, links), pays(body))
                self.assertEqual([], menu(body))

    def test_a_setting_that_cannot_be_read_closes_the_shelf(self):
        me = self.member('Closed')
        request = self.button(me, 'weapon', 'Widowmaker')
        self.book(armorprice='x')
        body = self.lodge(me)
        self.assertEqual([], shelf(body))
        self.assertIn(STORY[0], said(body))
        self.refuses(me, request, 409, 'The lodge sells nothing now. Nothing was changed.')
        self.refuses(me, (BOOK + 'name&thing=weapon', None), 409)
        self.get(me, 'lodge.php?op=points', LODGE)
        self.assertIn('DomainException at modules/lodgebook.php', self.error_log.read_text())
        self.error_log.write_text('')

    def test_the_door_and_the_points_page_name_the_dragon_and_the_shelf(self):
        for login, points in (('DoorBook', 0), ('PointsBook', 75)):
            with self.subTest(login):
                me = self.member(login, points)
                body = self.get(me, 'lodge.php?op=points', LODGE)
                self.assertEqual([('Slay the Green Dragon', '25 points for each one.', None), ('Invite a Friend', '25 points when someone you invited reaches level 4.', ('referral.php', 'Invite a Friend', 'Invite')),
                                  ('From the Staff', 'They give points when they see fit.', None)], ways(body))
                words = said(body)
                lines = ['Colors in your name, 100.', 'A name for your weapon, 50.', 'A name for your armor, 50.', 'A name for your mount, 50.', 'Ten nights at the inn, 25.']
                self.assertEqual(sorted(words.index(line) for line in lines), [words.index(line) for line in lines])
                self.assertGreater(words.index(lines[0]), words.index('What Points Buy'))
                self.assertNotIn("There's nothing to buy with points here yet.", words)
        self.book(killpoints=1, colorprice=0, weaponprice=0, nightsprice=1250)
        body = self.get(me, 'lodge.php?op=points', LODGE)
        self.assertEqual('1 point for each one.', ways(body)[0][1])
        self.assertNotIn('A name for your weapon', said(body))
        self.assertNotIn('Colors in your name', said(body))
        self.assertIn('Ten nights at the inn, 1,250.', said(body))
        self.book(killpoints=0)
        self.assertEqual('Invite a Friend', ways(self.get(me, 'lodge.php?op=points', LODGE))[0][0])

    def test_a_hosts_module_stands_under_the_shelf_and_in_the_menu(self):
        self.does('lodge', 'sells')
        me = self.member('Host')
        body = self.lodge(me)
        words = said(body)
        self.assertLess(words.index('Ten Nights at the Inn'), words.index("The fixture's shelf in the lodge."))
        self.assertLess(words.index("The fixture's shelf in the lodge."), words.index('Rugged Hunters'))
        self.assertEqual(['Fixture Shelf', 'Return to Degolburg'], menu(body))
        # And on the page a purchase gives.
        page = self.page(me.request(*self.form(body, NIGHTS)), 200, LODGE)
        self.assertIn("The fixture's shelf in the lodge.", said(page))
        self.assertIn('Fixture Shelf', menu(page))
        points = said(self.get(me, 'lodge.php?op=points', LODGE))
        self.assertIn('A lantern, 25 points.', points)
        self.assertIn('A name for your weapon, 50.', points)

    def test_with_the_module_off_everything_is_as_it_was(self):
        me = self.member('Off', 100)
        self.named(me, 'Widowmaker')
        self.pref(me, 'lodgebook', 'nights', 3)
        self.query("UPDATE modules SET active=0 WHERE modulename='lodgebook'")
        body = self.lodge(me)
        self.assertEqual(['Invite Friends', 'Points', 'Return to Degolburg'], menu(body))
        self.assertIn("The Hunter's Lodge", said(body))
        self.assertIn('Nearby some other rugged hunters talk:', said(body))
        self.assertEqual([], shelf(body))
        self.assertEqual({'Weapon': 'Widowmaker', 'Armor': 'Widowmaker', 'Mount': 'Pony'}, panel(body))
        self.assertEqual('Invite a Friend', ways(self.get(me, 'lodge.php?op=points', LODGE))[0][0])
        room = self.get(me, ROOM, 'A Room for the Night')
        self.assertNotIn('Use a Paid Night', said(room))
        self.get(me, ROOM + '&pay=3', status=400)
        self.assertIn('Your Pony', said(self.get(me, 'stables.php')))
        self.assertIn('no longer active', said(self.get(me, BOOK + 'name&thing=weapon')))
        # A name on a weapon stays until the next one is bought.
        self.put(me.acctid, gold=99999)
        shop = self.get(me, 'weapons.php')
        page = self.page(me.request(*self.form(shop, 'weapons.php?op=buy')))
        self.assertNotIn("It's Widowmaker now.", said(page))
        self.assertNotEqual('Widowmaker', self.row(me)['weapon'])

    # A name to write --------------------------------------------------------------------------------------------------

    def test_the_page_to_write_a_name_on(self):
        me = self.member('Writes')
        promise = {'weapon': 'The name is yours for good. It goes on every weapon you own after this one, and through a dragon kill. Its strength stays the same. A new name later costs 25 points.',
                   'armor': 'The name is yours for good. It goes on all the armor you own after this one, and through a dragon kill. Its strength stays the same. A new name later costs 25 points.',
                   'mount': 'The name is yours for good. Every mount you own after this one answers to it, and through a dragon kill. Its strength stays the same. A new name later costs 25 points.'}
        looks = {'weapon': [('In a fight', 'Level 8 \u00b7 Widowmaker'), ('Beside your numbers', 'Weapon: Widowmaker')], 'armor': [('Beside your numbers', 'Armor: Widowmaker')],
                 'mount': [('Beside your numbers', 'Mount: Widowmaker the Pony')]}
        before = self.state(me)
        for thing, title in TITLES.items():
            with self.subTest(thing):
                body = self.get(me, BOOK + 'name&thing=' + thing, title)
                self.assertEqual('It costs 50 points. You have 75.', lead(body))
                self.assertEqual('The Lodge', wayout(body))
                self.assertIn('assets/scenes/lodge.svg', body)
                self.assertEqual({'value': '', 'why': None, 'looks': None, 'gold': None, 'show': ('Show Me', True), 'promise': promise[thing]}, writing(body))
                self.assertIn('Up to 30 letters. No colors.', said(body))
                self.assertIn('<label for="rz-name">Its name</label>', body)
                shown = self.write(me, thing, '  Widowmaker ')
                self.assertEqual({'value': 'Widowmaker', 'why': None, 'looks': looks[thing], 'gold': ('Name It Widowmaker 50 points', 'Name It Widowmaker, 50 points'), 'show': ('Show Me Again', False), 'promise': promise[thing]}, writing(shown))
                self.assertIn('<h2>How It Looks</h2>', shown)
        self.assertEqual(before, self.state(me))
        # With nothing to name, the promise and the looks say so.
        bare = self.member('WritesBare', weapon='Fists', weapondmg=0, weaponvalue=0, armor='T-Shirt', armordef=0, armorvalue=0, hashorse=0)
        for thing in TITLES:
            self.assertNotIn('Its strength', writing(self.get(bare, BOOK + 'name&thing=' + thing))['promise'])
        self.assertEqual([('Beside your numbers', 'Mount: Biscuit')], writing(self.write(bare, 'mount', 'Biscuit'))['looks'])

    def test_a_name_it_cannot_take_comes_back_in_the_box(self):
        me = self.member('Wrong')
        self.named(me, 'Widowmaker', 'armor')
        before = self.state(me)
        for typed, why, back in (('', 'Write a name first.', ''), ('Widow*maker', KINDS, 'Widow*maker'), ('`4Red', KINDS, '`4Red'), ('<b>"x"', KINDS, '<b>"x"'), ('a' * 31, 'That has 31 letters. A name has 30 at most.', 'a' * 31),
                                 ("'-'", 'A name needs a letter or a number in it.', "'-'"), ('q\u0301\u0323\u0300', 'A letter can have two marks at most.', 'q\u0301\u0323\u0300'), ('Broadsword', "That's its name already.", 'Broadsword'),
                                 ('100%', KINDS, '100%'), ('x' * 200, 'That has 200 letters. A name has 30 at most.', 'x' * 60)):
            with self.subTest(typed[:12]):
                found = writing(self.write(me, 'weapon', typed, 400))
                self.assertEqual((back, why, None, None, ('Show Me', True)), (found['value'], found['why'], found['looks'], found['gold'], found['show']))
        self.assertEqual("That's its name already.", writing(self.write(me, 'armor', 'Widowmaker', 400))['why'])
        self.assertEqual(before, self.state(me))
        # The kind of animal is no name, and another thing's name is free.
        for thing, name in (('mount', 'Pony'), ('weapon', 'Widowmaker')):
            self.assertIsNotNone(writing(self.write(me, thing, name))['gold'])
        # Every alphabet, in the box and on the button.
        for name in ('\u05e9\u05de\u05e9\u05d5\u05df', '\u8349\u8599\u306e\u5263', '\u00c9clair', 'W' * 30, HARD):
            self.assertEqual(('Name It ' + name + ' 50 points', name), (writing(self.write(me, 'weapon', name))['gold'][0], writing(self.write(me, 'weapon', name))['value']))

    def test_with_too_few_points_nothing_links_there_and_the_address_says_so(self):
        me = self.member('Poor', 49)
        self.assertNotIn(BOOK + 'name&thing=weapon', self.allowed(me) if self.lodge(me) else [])
        body = self.get(me, BOOK + 'name&thing=weapon', 'Name Your Weapon')
        self.assertIsNone(writing(body))
        self.assertEqual('It costs 50 points. You have 49.', lead(body))
        self.assertIn('You are 1 point short.', said(body))
        self.assertEqual([], self.actions(body))
        for thing in ('', '&thing=sword', '&thing[]=weapon'):
            self.get(me, BOOK + 'name' + thing, status=400)
        self.get(me, BOOK + 'else', status=400)
        self.get(self.member('PoorNone', 0), BOOK + 'name&thing=weapon', status=400)

    # A purchase -------------------------------------------------------------------------------------------------------

    def test_each_name_bought_first_and_changed(self):
        tale = {'weapon': 'See that you live up to it."', 'armor': 'May it always be between you and the teeth."', 'mount': 'The hunting dog at his feet lifts an ear.'}
        for thing in TITLES:
            with self.subTest(thing):
                me = self.member('Buys' + thing)
                before = self.state(me)[0]
                body = self.page(me.request(*self.button(me, thing, 'Biscuit')), 200, LODGE)
                heading, words, _ = answer(body)
                self.assertEqual(f'Your {thing.title()} Is Now Biscuit', heading)
                self.assertTrue(words.startswith('J. C. Petersen looks up from his tome. "Biscuit," he says, and writes it in the lodge\'s book. '), words)
                self.assertTrue(words.endswith(tale[thing]), words)
                self.assertRegex(body, '<b class="rz-gain-number">\u221250</b> <span class="rz-gain-words">points</span>')
                # The lodge's page under it, as it is now.
                self.assertEqual('You have 25 points to spend.', lead(body))
                self.assertLess(body.index('rz-answer'), body.index('rz-lead'))
                row = shelf(body)[1 + list(TITLES).index(thing)]
                self.assertEqual(('Biscuit', 'Rename It 25 points'), row[0::2])
                self.assertEqual({'Weapon': 'Biscuit' if thing == 'weapon' else 'Broadsword', 'Armor': 'Biscuit' if thing == 'armor' else 'Chain Mail', 'Mount': 'Biscuit the Pony' if thing == 'mount' else 'Pony'}, panel(body))
                self.assertIn('assets/scenes/lodge.svg', body)
                self.assertEqual('Degolburg', wayout(body))
                self.assertIn(STORY[0], said(body))
                after = {**before, 'donationspent': '50', **({} if thing == 'mount' else {thing: 'Biscuit'})}
                shop = {} if thing == 'mount' else {thing + 'shop': before[thing]}
                self.assertEqual((after, {thing + 'name': 'Biscuit', **shop}, [f'spent 50 lodge points on a name for their {thing}, Biscuit']), self.state(me))
                # Changed, for the last of the points.
                body = self.page(me.request(*self.button(me, thing, 'Crumb')), 200, LODGE)
                self.assertEqual('You have no points to spend.', lead(body))
                self.assertEqual(({**after, 'donationspent': '75', **({} if thing == 'mount' else {thing: 'Crumb'})}, {thing + 'name': 'Crumb', **shop}), self.state(me)[:2])
                self.assertEqual('25 points 25 short', shelf(body)[1 + list(TITLES).index(thing)][2])

    def test_exactly_enough_one_short_and_none(self):
        for points in (50, 49, 1):
            with self.subTest(points=points):
                me = self.member(f'Has{points}', 50)
                request = self.button(me, 'weapon', 'Widowmaker')
                self.put(me.acctid, donation=points)
                if points == 50:
                    self.assertEqual('You have no points to spend.', lead(self.page(me.request(*request), 200, LODGE)))
                    self.assertEqual(('50', '50'), tuple(self.row(me)[k] for k in ('donation', 'donationspent')))
                else:
                    self.refuses(me, request, 409, 'You are 1 point short.' if points == 49 else 'You are 49 points short.')
        nights = self.member('Has25', 25)
        request = self.form(self.lodge(nights), NIGHTS)
        self.put(nights.acctid, donationspent=1)
        self.refuses(nights, request, 409, 'You are 1 point short. Nothing was changed.')

    def test_twice_at_once_again_and_by_get(self):
        for thing in ('weapon', ''):
            with self.subTest(thing or 'nights'):
                me = self.member('Twice' + (thing or 'nights'), 200)
                request = self.button(me, 'weapon', 'Widowmaker') if thing else self.form(self.lodge(me), NIGHTS)
                first, late = self.together(me, request, request)
                self.assertEqual([200, 409], [first[0], late[0]])
                self.assertEqual(answer(first[2]), answer(late[2]))
                self.assertIsNotNone(answer(first[2]))
                spent = '50' if thing else '25'
                self.assertEqual((spent, 1), (self.row(me)['donationspent'], len(self.logs(me))))
                # Again, from the page it gave.
                again = self.page(me.request(*request), 409, LODGE)
                self.assertEqual(answer(first[2]), answer(again))
                self.assertEqual((spent, 1), (self.row(me)['donationspent'], len(self.logs(me))))
                # And after another page, as any old form; its address opened shows the lodge.
                self.get(me, 'village.php')
                self.refuses(me, request, 409)
                before = self.state(me)
                body = self.get(me, request[0], LODGE)
                self.assertIsNone(answer(body))
                self.assertEqual(before, self.state(me))

    def test_two_signed_in_places_pay_once(self):
        me = self.member('Places', 200)
        request = self.button(me, 'weapon', 'Widowmaker')
        # The account changed under the form: paid from another place meanwhile.
        self.pref(me, 'lodgebook', 'weaponname', 'Widowmaker')
        self.put(me.acctid, donationspent=50)
        self.refuses(me, request, 409)
        self.query("DELETE FROM module_userprefs WHERE modulename='lodgebook' AND userid=?", [me.acctid])
        nights = self.form(self.lodge(me), NIGHTS)
        self.pref(me, 'lodgebook', 'nights', 10)
        self.refuses(me, nights, 409)

    def test_a_form_that_is_not_the_buttons_buys_nothing(self):
        me = self.member('Tampers', 500)
        address, fields = self.button(me, 'weapon', 'Widowmaker')
        # Another name than the button says, a name no page showed, a field more, none.
        self.refuses(me, (address, {**fields, 'name': 'Unseen'}), 409)
        address, fields = self.button(me, 'weapon', 'Widowmaker')
        self.refuses(me, (address, {**fields, 'price': '0'}), 400)
        self.refuses(me, (address, {k: v for k, v in fields.items() if k != 'name'}), 400)
        # Another thing's address, another player's form, no form token.
        self.refuses(me, (address.replace('weapon', 'mount'), fields), 409)
        other = self.member('TampersOther', 500)
        self.refuses(me, self.button(other, 'weapon', 'Widowmaker'), 403)
        address, fields = self.button(me, 'weapon', 'Widowmaker')
        self.refuses(me, (address, {**fields, 'csrf_token': 'x'}), 403)
        self.refuses(me, (address, {k: v for k, v in fields.items() if k != 'action_token'}), 409)
        # An older form, after a newer one was made.
        old = self.button(me, 'weapon', 'Widowmaker')
        self.button(me, 'weapon', 'Kindness')
        self.refuses(me, old, 409)

    def test_a_price_changed_or_the_module_off_meanwhile(self):
        me = self.member('Meanwhile', 500)
        for setting, value, line in (('weaponprice', 51, 'The price is 51 points now. Nothing was changed.'), ('weaponprice', 1, 'The price is 1 point now. Nothing was changed.'), ('weaponprice', 0, "That isn't for sale any more. Nothing was changed.")):
            with self.subTest(value=value):
                self.book(weaponprice=50)
                request = self.button(me, 'weapon', 'Widowmaker')
                self.book(**{setting: value})
                self.refuses(me, request, 409, line)
        self.book(weaponprice=50, nightsprice=25)
        nights = self.form(self.lodge(me), NIGHTS)
        self.book(nightsprice=30)
        self.refuses(me, nights, 409, 'The price is 30 points now.')
        self.book(nightsprice=25)
        request = self.button(me, 'weapon', 'Widowmaker')
        self.query("UPDATE modules SET active=0 WHERE modulename='lodgebook'")
        self.refuses(me, request, 200, 'no longer active')

    def test_a_word_the_filter_learned_meanwhile(self):
        # A word from the installed list, never written here.
        words = self.query("SELECT words FROM nastywords WHERE type='nasty'")[0]['words']
        self.query("UPDATE nastywords SET words='zyqqx' WHERE type='nasty'")
        try:
            me = self.member('Filter', 500)
            self.assertEqual("That name isn't allowed.", writing(self.write(me, 'weapon', 'The Zyqqx', 400))['why'])
            self.query("UPDATE nastywords SET words='zzyqx' WHERE type='nasty'")
            request = self.button(me, 'weapon', 'The Zyqqx')
            self.query("UPDATE nastywords SET words='zyqqx' WHERE type='nasty'")
            self.refuses(me, request, 400, "That name isn't allowed.")
            # A moderator's name is asked the same question.
            moderator = self.member('FilterMod', 500, superuser=SU_EDIT_COMMENTS)
            self.write(moderator, 'weapon', 'The Zyqqx', 400)
        finally:
            self.query("UPDATE nastywords SET words=? WHERE type='nasty'", [words])

    def test_a_write_that_fails_halfway(self):
        me = self.member('Halfway', 500)
        for request in (self.button(me, 'weapon', 'Widowmaker'), self.form(self.lodge(me), NIGHTS)):
            self.query("ALTER TABLE accounts ADD CONSTRAINT fixture_lodge_shop CHECK (login <> 'Halfway' OR donationspent = 0)")
            try:
                self.refuses(me, request, 500, 'Nothing was bought. Return to the lodge and try again.')
            finally:
                self.query('ALTER TABLE accounts DROP CONSTRAINT fixture_lodge_shop')
                self.error_log.write_text('')
            self.refuses(me, request, 409)

    def test_ten_nights(self):
        me = self.member('Nights', 60)
        body = self.page(me.request(*self.form(self.lodge(me), NIGHTS)), 200, LODGE)
        heading, words, _ = answer(body)
        self.assertEqual('Ten Nights, Paid', heading)
        self.assertEqual('J. C. Petersen counts out ten wooden tokens, each burned with the sign of The Boar\'s Head Inn. "Show Cedrik one of these," he says. "He owes me."', words)
        self.assertEqual(('Ten Nights at the Inn', 'Paid for ahead. You have 10 left.'), shelf(body)[4][:2])
        self.assertEqual('You have 35 points to spend.', lead(body))
        # The next from the page it gave; the inn's and the barkeep's names are the settings'.
        self.setting('innname', '`@The Salty "Dog"')
        self.setting('barkeep', '`5Old Meg')
        body = self.page(me.request(*self.form(body, NIGHTS)), 200, LODGE)
        self.assertIn('the sign of The Salty "Dog". "Show Old Meg one of these,"', answer(body)[1])
        self.assertEqual(({'nights': '20'}, '50'), (self.kept(me), self.row(me)['donationspent']))
        self.assertEqual(['spent 25 lodge points on 10 nights at the inn, 10 left', 'spent 25 lodge points on 10 nights at the inn, 20 left'], self.logs(me))

    def test_the_talk_under_an_answer_is_the_lodges(self):
        me = self.member('Talks')
        body = self.page(me.request(*self.form(self.lodge(me), NIGHTS)), 200, LODGE)
        talk = re.search(r'<form action="([^"]+)" method=\'POST\' autocomplete=\'false\' class=\'rz-talkform\'>(.*?)</form>', body, re.S)
        self.assertEqual('lodge.php?comment=1', talk[1])
        fields = dict(re.findall(r"<input type='hidden' name='([^']+)' value='([^']*)'>", talk[2]))
        fields['csrf_token'] = re.search(r'name="csrf_token" value="([^"]+)"', talk[2])[1]
        page = self.page(me.request(talk[1], {**fields, 'insertcommentary': 'Ten nights paid.'}), 200, LODGE)
        self.assertIsNone(answer(page))
        self.assertIn('Ten nights paid.', said(page))
        self.assertEqual([{'section': 'hunterlodge', 'comment': 'Ten nights paid.'}], self.query('SELECT section,comment FROM commentary WHERE author=?', [me.acctid]))
        self.addCleanup(self.query, 'DELETE FROM commentary WHERE author=?', [me.acctid])
        # Its feed answers for this page, and its pager and a moderator's button lead to the lodge.
        self.assertRegex(page, r"data-rz-feed='chatfeed\.php\?section=hunterlodge'")
        moderator = self.member('TalksMod', superuser=SU_EDIT_COMMENTS)
        body = self.page(moderator.request(*self.form(self.lodge(moderator), NIGHTS)), 200, LODGE)
        self.assertRegex(body, r"data-rz-feed='chatfeed\.php\?section=hunterlodge'")
        self.assertIn('lodge.php?refresh=1', self.allowed(moderator))
        # A moderator's press is a button of the talk's one form since maintenance task 96 ("Delete" until task 99), and that form leads to the lodge.
        self.assertEqual(['lodge.php?comment=1'], [html.unescape(action) for action in re.findall(r"<form id='rz-press-hunterlodge' class='rz-press' method='POST' action='([^']+)' hidden>", body)])
        self.assertEqual(1, len(re.findall(r"<button type='submit' form='rz-press-hunterlodge' name='removecomment' value='\d+'>Take It Down</button>", body)))
        self.assertNotIn(NIGHTS + '&', body)

    # Where a name shows -----------------------------------------------------------------------------------------------

    def test_the_shops_a_trade_and_a_staff_edit(self):
        me = self.member('Shops', 100, gold=99999)
        self.named(me, HARD)
        for kind, page, thing in (('weapon', 'weapons.php', 'Weapon'), ('armor', 'armor.php', 'Armor')):
            with self.subTest(kind):
                body = self.get(me, page)
                self.assertIn(f'Your {HARD} ', said(body))
                self.assertIn(f'trade-in value for your {HARD}.' if kind == 'weapon' else f'browsing her wares, she glances at your {HARD} and says', said(body))
                value = self.row(me)[kind + 'value']
                bought = self.page(me.request(*self.form(body, page + '?op=buy')))
                heading, words, gains = answer(bought)
                row = self.row(me)
                shop = self.kept(me)[kind + 'shop']
                self.assertEqual('Your New ' + shop, heading)
                self.assertIn(f'your {HARD}' if kind == 'weapon' else HARD, words)
                self.assertIn(shop, words)
                self.assertTrue(words.endswith(f"It's {HARD} now."), words)
                self.assertEqual((HARD, True), (row[kind], row[kind + 'value'] != value))
                self.assertNotIn(shop, ('Broadsword', 'Chain Mail'))
                self.assertEqual(HARD, panel(bought)[thing])
        # The staff give another weapon: it keeps the name they typed, and the name waits.
        self.put(me.acctid, weapon='Frostbrand')
        body = self.lodge(me)
        self.assertEqual('Frostbrand', panel(body)['Weapon'])
        self.assertEqual((HARD, 'It waits for your next weapon.'), shelf(body)[1][:2])
        # A new name goes on it, and its shop's name is the one they typed.
        self.page(me.request(*self.button(me, 'weapon', 'Kindness')), 200, LODGE)
        self.assertEqual(('Kindness', 'Frostbrand'), (self.row(me)['weapon'], self.kept(me)['weaponshop']))

    def test_the_stables(self):
        me = self.member('Stables', gems=99, gold=99999)
        self.named(me, 'Biscuit', 'mount')
        body = self.get(me, 'stables.php', "Merick's Stables")
        card = plain(re.search(r'<div class="rz-yours-text"><b>(.*?)</b>', body, re.S)[1])
        self.assertEqual('Biscuit the Pony', card)
        self.assertRegex(said(body), r'Merick offers you 0 gold and 4 gems for Biscuit\.')
        self.assertIn("Prices have Biscuit's 4 gems taken off.", said(body))
        self.assertIn('aria-label="Sell Biscuit, 4 gems"', body)
        self.assertEqual('Biscuit the Pony', panel(body)['Mount'])
        ask = self.get(me, 'stables.php?op=buymount&id=2')
        self.assertIn('Trade Biscuit for the Gelding?', said(ask))
        self.assertIn('Keep Biscuit', said(ask))
        bought = self.page(me.request(*self.form(ask, 'stables.php?op=confirmbuy')))
        self.assertIn('You hand over the reins to Biscuit and the purchase price of your new critter, and Merick leads out a fine new Gelding for you!', said(bought))
        self.assertEqual(('Your New Gelding', 'Biscuit the Gelding'), (answer(bought)[0], panel(bought)['Mount']))
        self.assertIn('Biscuit the Gelding', said(bought))
        # Fed.
        self.setting('allowfeed', '1')
        self.put(me.acctid, bufflist='a:0:{}', fedmount=0)
        body = self.get(me, 'stables.php')
        fed = self.page(me.request(*self.form(body, 'stables.php?op=feed')))
        self.assertEqual('Biscuit Is Fed', answer(fed)[0])
        self.assertIn('Biscuit eats all the food greedily.', said(fed))
        self.assertIn('yer Biscuit be full', said(fed))
        # Sold, and the next one bought.
        ask = self.get(me, 'stables.php?op=sellmount')
        self.assertIn('Sell Biscuit?', said(ask))
        sold = self.page(me.request(*self.form(ask, 'stables.php?op=confirmsell')))
        self.assertEqual('You Sold Biscuit', answer(sold)[0])
        self.assertIn('you give up your precious Biscuit, and', said(sold))
        self.assertIsNone(panel(sold)['Mount'])
        bought = self.page(me.request(*self.form(sold, 'stables.php?op=confirmbuy&id=1')))
        self.assertEqual('Biscuit the Pony', panel(bought)['Mount'])
        self.assertEqual({'mountname': 'Biscuit'}, self.kept(me))

    def test_a_fight_and_the_dead(self):
        me, _, body = self.begin('forest', 'Fights', donation=75, hashorse=1)
        self.named(me, HARD)
        body = self.show(me, 'forest.php?op=fight')
        self.assertEqual('Level 8 \u00b7 ' + HARD, [card['sub'] for card in fights.cards(body) if card['kind'] == 'player'][0])
        self.assertEqual({'Weapon': HARD, 'Armor': HARD, 'Mount': HARD + ' the Pony'}, panel(body))
        # A master too good for you says what you carry.
        yard = self.member('Yard', experience=0, hashorse=0)
        self.named(yard, HARD)
        page = self.show(yard, 'train.php')
        self.allow(yard.acctid, 'train.php?op=challenge')
        page = self.page(yard.request(*self.form(page, 'train.php?op=challenge')) if 'train.php?op=challenge' in self.actions(page) else yard.request('train.php?op=challenge'))
        self.assertIn(f'You ready your {HARD} and {HARD} and approach', said(page))
        self.assertIn(f'Meekly you retrieve your {HARD}, and slink out', said(page))
        dead = self.member('Dead', alive=0, hitpoints=0)
        self.named(dead, HARD)
        page = self.show(dead, 'graveyard.php')
        self.assertEqual({'Weapon': HARD, 'Armor': HARD, 'Mount': HARD + ' the Pony'}, panel(page))
        shades = self.show(dead, 'shades.php')
        self.assertEqual(HARD, panel(shades)['Weapon'])

    def test_a_players_fight_won_and_lost_and_its_mail(self):
        # The other player's name for their weapon on their card, and yours in the letter they get.
        for login, won in (('WonFight', True), ('LostFight', False)):
            with self.subTest(login):
                victim = self.account(login + 'Foe')
                self.put(victim, race='Elf', level=8, hitpoints=400, maxhitpoints=400, attack=16, defense=16, weapon=HARD, age=20, experience=9000, gold=70, alive=1, location='Degolburg', loggedin=0,
                         pvpflag='2000-01-01 00:00:00', lastnewday=self.today)
                self.addCleanup(self.query, 'DELETE FROM mail WHERE msgto=?', [victim])
                me = self.member(login, hitpoints=500, maxhitpoints=500)
                self.named(me, HARD)
                address = f'pvp.php?act=attack&name={victim}'
                _, body = self.press(me, self.show(me, address), address)
                self.assertEqual(['Level 8 \u00b7 ' + HARD] * 2, [card['sub'] for card in fights.cards(body)])
                for number in range(1, 80):
                    self.seed(number)
                    if won:
                        self.change_foe(me, creaturehealth=1)
                    self.put(me.acctid, hitpoints=500 if won else 1)
                    _, page = self.press(me, self.show(me, 'pvp.php?op=fight'), 'pvp.php?op=fight')
                    if self.row(me)['badguy'] == '':
                        break
                self.assertEqual(('', '1' if won else '0'), tuple(self.row(me)[k] for k in ('badguy', 'alive')))
                letters = self.query('SELECT messageid FROM mail WHERE msgto=?', [victim])
                self.assertEqual(1, len(letters))
                if won:
                    reader, status, _ = self.sign_in(login + 'Foe', fights.PASSWORD)
                    self.assertEqual(303, status)
                    status, _, letter = reader.request(f"mail.php?op=read&id={letters[0]['messageid']}")
                    self.assertEqual(200, status)
                    self.assertIn(f'with his {HARD}, and defeated you!', said(letter))
                # Won or lost, the weapon and its name are as they were.
                self.assertEqual((HARD, 'Broadsword'), (self.row(me)['weapon'], self.kept(me)['weaponshop']))

    def test_the_bio_page_shows_its_own_players_mount(self):
        me, other, bare = self.member('BioMine'), self.member('BioOther'), self.member('BioBare', hashorse=0)
        self.named(me, 'Biscuit', 'mount')
        self.named(bare, 'Waits', 'mount')
        mounted = lambda body: plain(re.search(r'<dt>Mount</dt><dd>(.*?)</dd>', body)[1])
        for who, shows in ((me, 'Biscuit the Pony'), (other, 'Pony'), (bare, 'None')):
            body = self.get(other, f'bio.php?char={who.acctid}&tab=honors')
            self.assertEqual(shows, mounted(body))
            self.assertEqual('Pony', panel(body)['Mount'])

    def test_the_new_day(self):
        for login, horse, line in (('DayMount', 1, 'Because of Biscuit, you gain 1 forest fight for today!'), ('DayNone', 0, 'You strap your Biscuit to your back and head out for some adventure.')):
            with self.subTest(login):
                me = self.member(login, hashorse=horse, specialty='MP', dragonpoints='a:0:{}')
                self.named(me, 'Biscuit')
                self.put(me.acctid, lastnewday='2020-01-01')
                waits = self.get(me, 'newday.php', 'A New Day Awaits')
                self.assertEqual({'Weapon': 'Biscuit', 'Armor': 'Biscuit', 'Mount': 'Biscuit the Pony' if horse else None}, panel(waits))
                address, fields = self.form(waits, 'newday.php', newday='normal')
                self.assertEqual(303, me.request(address, fields)[0])
                day = self.page(me.request('newday.php'), 200, 'A New Day')
                self.assertIn(line, said(day))
                self.assertNotIn('your Pony', said(day))
                self.assertEqual(self.today, self.row(me)['lastnewday'])
                self.assertEqual({'Weapon': 'Biscuit', 'Armor': 'Biscuit', 'Mount': 'Biscuit the Pony' if horse else None}, panel(day))
        # A mount the staff changed since the form was made refuses the day, named or not.
        me = self.member('DayStale', dragonpoints='a:0:{}')
        self.named(me, 'Biscuit', 'mount')
        self.put(me.acctid, lastnewday='2020-01-01')
        request = self.form(self.get(me, 'newday.php', 'A New Day Awaits'), 'newday.php', newday='normal')
        was = self.query('SELECT mountfeedcost FROM mounts WHERE mountid=1')[0]['mountfeedcost']
        self.query('UPDATE mounts SET mountfeedcost=mountfeedcost+1 WHERE mountid=1')
        try:
            self.assertEqual(409, me.request(*request)[0])
        finally:
            self.query('UPDATE mounts SET mountfeedcost=? WHERE mountid=1', [was])

    def test_the_mine_the_ride_and_the_barman(self):
        self.query("UPDATE modules SET active=1 WHERE modulename IN ('goldmine','darkhorse')")
        kept = self.query("SELECT modulename,objtype,setting,objid,value FROM module_objprefs WHERE modulename IN ('goldmine','darkhorse')")
        try:
            self.query("DELETE FROM module_objprefs WHERE modulename IN ('goldmine','darkhorse')")
            self.query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('darkhorse','mounts','findtavern',1,'1')")
            me = self.member('Mines')
            self.named(me, 'Biscuit')
            forest = self.get(me, 'forest.php', 'The Forest')
            self.assertIn('Take Biscuit to Dark Horse Tavern', said(forest))
            self.put(me.acctid, specialinc='module:goldmine')
            mine = self.get(me, 'forest.php')
            page = self.page(me.request(*self.form(mine, 'forest.php?op=mine')))
            self.assertIn('Seeing that the mine entrance is too small for Biscuit, you tether it off to the side of the entrance.', said(page))
            # The barman tells of a player's things, 100 gold.
            foe = self.member('Barman')
            self.named(foe, HARD)
            self.put(me.acctid, specialinc='module:darkhorse', gold=500)
            asked = self.get(me, 'forest.php?op=bartender&what=enemies&who=Barman', 'Ask About an Enemy')
            told = self.page(me.request(*self.form(asked, 'forest.php?op=bartender&what=enemies&who=Barman')))
            for thing in ('Weapon', 'Armor'):
                self.assertIn(HARD, plain(re.search(r'<dt>' + thing + r'</dt><dd>(.*?)</dd>', told)[1]))
        finally:
            self.query("DELETE FROM module_objprefs WHERE modulename IN ('goldmine','darkhorse')")
            for row in kept:
                self.query('INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES (?,?,?,?,?)', list(row.values()))

    def test_a_dragon_kill_pays_and_the_name_waits_for_the_next(self):
        me = self.member('Slayer', 60, level=15, hitpoints=5000, maxhitpoints=5000, attack=40, defense=40, donationspent=50)
        self.named(me, 'Widowmaker')
        for number in range(1, 80):
            self.seed(number)
            self.put(me.acctid, badguy='', hitpoints=5000, alive=1)
            body = self.show(me, 'dragon.php')
            _, body = self.press(me, body, 'dragon.php?op=begin')
            self.change_foe(me, creaturehealth=1, diddamage=1)
            body = self.show(me, 'dragon.php')
            _, page = self.press(me, body, 'dragon.php?op=fight')
            if 'dragonVictory' in (self.row(me)['badguy'] or ''):
                break
        self.assertEqual({'Weapon': 'Widowmaker', 'Armor': 'Widowmaker', 'Mount': 'Widowmaker the Pony'}, panel(page))
        closer = next(action for action in self.actions(page) if action.startswith('dragon.php') and 'op=fight' not in action)
        request, spoken = self.press(me, page, closer)
        self.assertIn("You get 25 points to spend at the Hunter's Lodge.", said(spoken))
        row = self.row(me)
        self.assertEqual(('1', '85', '50', 'Fists', 'T-Shirt'), tuple(row[k] for k in ('dragonkills', 'donation', 'donationspent', 'weapon', 'armor')))
        # The same form again pays nothing more.
        self.page(me.request(*request), 409)
        self.assertEqual('85', self.row(me)['donation'])
        self.assertEqual(1, len([line for line in self.logs(me) if line == 'got 25 lodge points for slaying the dragon']))
        self.assertEqual({'weaponname': 'Widowmaker', 'armorname': 'Widowmaker', 'mountname': 'Widowmaker'}, self.kept(me))
        # Fists are fists until the next purchase.
        self.put(me.acctid, dragonpoints=self.serialized(['ff']), race='Human', specialty='MP', lastnewday=self.today, slaydragon=0, gold=99999, laston='2099-01-01 00:00:00')
        body = self.lodge(me)
        self.assertEqual({'Weapon': 'Fists', 'Armor': 'T-Shirt', 'Mount': 'Widowmaker the Pony'}, panel(body))
        self.assertEqual(['It waits for your next weapon.', 'It waits for your next armor.', "Your mount. In the stables it's called Pony."], [row[1] for row in shelf(body)][1:4])
        bought = self.page(me.request(*self.form(self.get(me, 'weapons.php'), 'weapons.php?op=buy')))
        self.assertIn("It's Widowmaker now.", said(bought))
        self.assertEqual({'Weapon': 'Widowmaker', 'Armor': 'T-Shirt', 'Mount': 'Widowmaker the Pony'}, panel(bought))

    # The room ---------------------------------------------------------------------------------------------------------

    def ways_to_pay(self, body):
        found = []
        for action, inner in re.findall(r'<form method="POST" action="(inn\.php\?op=room[^"]+)"[^>]*>(.*?)</form>', body, re.S):
            button = re.search(r'<button([^>]*)>(.*?)</button>', inner, re.S)
            found.append((html.unescape(action), plain(re.sub(r'<span class="rz-key"[^>]*>[^<]*</span>', '', button[2])), 'rz-button-primary' in button[1]))
        return found

    def test_the_room_with_paid_nights(self):
        me = self.member('Sleeps')
        self.pref(me, 'lodgebook', 'nights', 10)
        body = self.get(me, ROOM, 'A Room for the Night')
        self.assertEqual([(ROOM + '&pay=3', 'Use a Paid Night 10 left from the lodge', True), (ROOM + '&pay=1', 'Take the Room 97 gold', False), (ROOM + '&pay=2', 'Pay from the Bank 102 gold', False)], self.ways_to_pay(body))
        for line in ('Sleep here and it\'s far harder for anyone to attack you than in the fields. Taking the room logs you out.', 'You stroll over to the bartender and request a room.', 'That includes a 5% transaction fee.', 'Also, those bodyguards sound pretty safe to you.'):
            self.assertIn(line, said(body))
        request = self.form(body, ROOM + '&pay=3')
        status, headers, _ = me.request(*request)
        self.assertEqual((303, 'index.php'), (status, headers.get('Location')))
        row = self.row(me)
        self.assertEqual(('1457', '3000', '1', '0', "The Boar's Head Inn", 'inn.php?op=strolldown'), tuple(row[k] for k in ('gold', 'goldinbank', 'boughtroomtoday', 'loggedin', 'location', 'restorepage')))
        self.assertEqual({'nights': '9'}, self.kept(me))
        self.assertEqual(['used a night paid for at the lodge on an inn room, 9 left'], self.logs(me))
        # Signed out: the form does nothing more.
        self.assertNotEqual(200, me.request(*request)[0])
        self.assertEqual({'nights': '9'}, self.kept(me))

    def test_who_can_pay_for_the_room_and_how(self):
        for login, gold, banked, nights, wanted in (('PayAll', 97, 102, 1, ['Use a Paid Night 1 left from the lodge', 'Take the Room 97 gold', 'Pay from the Bank 102 gold']), ('PayPurse', 97, 0, 3, ['Use a Paid Night 3 left from the lodge', 'Take the Room 97 gold']),
                                                    ('PayBank', 96, 102, 3, ['Use a Paid Night 3 left from the lodge', 'Pay from the Bank 102 gold']), ('PayNight', 0, 0, 3, ['Use a Paid Night 3 left from the lodge']),
                                                    ('PayNone', 97, 102, 0, ['Take the Room 97 gold', 'Pay from the Bank, 102 Gold'])):
            with self.subTest(login):
                me = self.member(login, gold=gold, goldinbank=banked)
                if nights:
                    self.pref(me, 'lodgebook', 'nights', nights)
                body = self.get(me, ROOM, 'A Room for the Night')
                self.assertEqual(wanted, [label for _, label, _ in self.ways_to_pay(body)])
                self.assertEqual(1, body.count('rz-button-primary'))
                self.assertNotIn('rz-inn-short', body)
        # Each quiet way pays as before, and leaves the nights.
        for login, pay, purse in (('QuietPurse', '1', ('0', '102')), ('QuietBank', '2', ('97', '0'))):
            me = self.member(login, gold=97, goldinbank=102)
            self.pref(me, 'lodgebook', 'nights', 2)
            self.assertEqual(303, me.request(*self.form(self.get(me, ROOM), ROOM + '&pay=' + pay))[0])
            row = self.row(me)
            self.assertEqual((*purse, '1', {'nights': '2'}), (row['gold'], row['goldinbank'], row['boughtroomtoday'], self.kept(me)))

    def test_a_night_is_used_once_and_only_where_there_is_one(self):
        me = self.member('NightOnce')
        self.pref(me, 'lodgebook', 'nights', 1)
        request = self.form(self.get(me, ROOM), ROOM + '&pay=3')
        answers = self.together(me, request, request)
        self.assertEqual(1, len([1 for status, headers, _ in answers if (status, headers.get('Location')) == (303, 'index.php') and self.kept(me) == {}]) and 1)
        self.assertEqual(({}, '1', 1), (self.kept(me), self.row(me)['boughtroomtoday'], len(self.logs(me))))
        # The last one used elsewhere meanwhile; one more or fewer than the button said; paid already today.
        for login, change in (('NightGone', lambda c: self.query("DELETE FROM module_userprefs WHERE modulename='lodgebook' AND userid=?", [c.acctid])), ('NightFewer', lambda c: self.pref(c, 'lodgebook', 'nights', 4)),
                              ('NightPaid', lambda c: self.put(c.acctid, boughtroomtoday=1))):
            with self.subTest(login):
                me = self.member(login)
                self.pref(me, 'lodgebook', 'nights', 5)
                request = self.form(self.get(me, ROOM), ROOM + '&pay=3')
                change(me)
                self.refuses(me, request, 409, 'Your situation changed. Return to the inn and ask again.')
                self.assertEqual('1', self.row(me)['loggedin'])
        # Paid already today: the way in costs no night, and there is no other.
        body = self.get(me, ROOM, 'A Room for the Night')
        self.assertEqual([(ROOM + '&pay=1', 'Go to Your Room', True)], self.ways_to_pay(body))
        self.assertEqual(303, me.request(*self.form(body, ROOM + '&pay=1'))[0])
        self.assertEqual({'nights': '5'}, self.kept(me))
        # Opened as a link it shows the room; a write that fails takes no night.
        me = self.member('NightFails')
        self.pref(me, 'lodgebook', 'nights', 5)
        body = self.get(me, ROOM + '&pay=3', 'A Room for the Night')
        self.assertIsNone(answer(body))
        self.query("ALTER TABLE accounts ADD CONSTRAINT fixture_lodge_shop CHECK (login <> 'NightFails' OR boughtroomtoday = 0)")
        try:
            self.refuses(me, self.form(body, ROOM + '&pay=3'), 500)
        finally:
            self.query('ALTER TABLE accounts DROP CONSTRAINT fixture_lodge_shop')
            self.error_log.write_text('')

    # The staff --------------------------------------------------------------------------------------------------------

    def staff_names(self, body):
        """(player, thing, name) for each Clear button."""
        found = []
        for player, inner in re.findall(r"<li>\s*(<span class='colLtWhite'>.*?</span>)\s*<ul class='rz-lodge-names'>(.*?)</ul></li>", body, re.S):
            for item in re.findall(r'<li>(.*?)</li>', inner, re.S):
                thing, name = plain(re.sub(r'<form.*?</form>', '', item, flags=re.S)).split(': ', 1)
                found.append((plain(player), thing, name))
        return found

    def clear(self, staff, who, thing):
        """The Clear button's press: the page that asks, and its answer."""
        address = f'{BOOK}clear&thing={thing}&userid={who.acctid}'
        body = self.page(staff.request(*self.clears(self.get(staff, NAMES), address)), 200, 'Lodge Names')
        found = re.search(r'<form action="([^"]+)" method=\'POST\' class=\'rz-askbar\'>(.*?)</form>', body, re.S)
        self.assertEqual(address, html.unescape(found[1]))
        return body, (address, {**dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', found[2])), 'confirmed': '1'})

    def clears(self, body, address):
        """A Clear button of the list: (address, fields)."""
        found = re.search(r"<form method='POST' action='" + re.escape(html.escape(address)) + r"' class='rz-inline'>(.*?)</form>", body, re.S)
        self.assertIsNotNone(found, said(body))
        return address, dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', found[1]))

    def test_the_staffs_list_and_clear(self):
        staff = self.member('NamesStaff', superuser=SU_EDIT_COMMENTS, name='Keeper')
        self.assertIn('No player has named a weapon, an armor or a mount.', said(self.get(staff, NAMES)))
        me, late = self.member('NamesMe', donationspent=50), self.member('NamesLate')
        self.named(me, HARD)
        self.named(late, 'Biscuit', 'mount')
        self.pref(late, 'lodgebook', 'namedat', '2026-12-26 13:00:00')
        self.pref(self.member('NamesNights'), 'lodgebook', 'nights', 3)
        page = self.get(staff, NAMES)
        self.assertEqual([('NamesLate', 'Mount', 'Biscuit'), ('NamesMe', 'Weapon', HARD), ('NamesMe', 'Armor', HARD), ('NamesMe', 'Mount', HARD)], self.staff_names(page))
        before = self.state(me)
        for thing, shop in (('weapon', 'Broadsword'), ('armor', 'Chain Mail'), ('mount', None)):
            with self.subTest(thing):
                asked, request = self.clear(staff, me, thing)
                self.assertIn(f"Clear This {thing.capitalize()}'s Name?", said(asked))
                self.assertIn(f'The name "{HARD}" is taken away and is not kept.', said(asked))
                self.assertIn('The points paid for it do not come back, and the next name costs the first price.', said(asked))
                self.assertIn(thing + 'name', self.kept(me))
                listed = self.page(staff.request(*request), 200)
                self.assertNotIn(('NamesMe', thing.title(), HARD), self.staff_names(listed))
                self.assertNotIn(thing + 'name', self.kept(me))
                self.assertNotIn(thing + 'shop', self.kept(me))
                if shop:
                    self.assertEqual(shop, self.row(me)[thing])
                # Twice: refused, and one letter.
                self.allow(staff.acctid, request[0])
                self.assertEqual(409, staff.request(*request)[0])
        # The player, online all the while, sees it on the next page; the points stay spent and the next name costs the first price.
        body = self.lodge(me)
        self.assertEqual({'Weapon': 'Broadsword', 'Armor': 'Chain Mail', 'Mount': 'Pony'}, panel(body))
        self.assertEqual({**before[0], 'weapon': 'Broadsword', 'armor': 'Chain Mail'}, self.state(me)[0])
        self.assertEqual(('A Name for Your Weapon', '50 points 25 short'), shelf(body)[1][0::2])
        letters = [json.loads(self.php_eval('echo json_encode(array_map(static fn ($s) => (string)$s, [' + ','.join(json.dumps(row[k]).replace('$', '\\$') for k in ('subject', 'body')) + ']));')) for row in
                   self.query('SELECT subject,body FROM mail WHERE msgto=? ORDER BY messageid', [me.acctid])]
        self.assertEqual(3, len(letters))
        for thing, (subject, letter) in zip(('weapon', 'armor', 'mount'), letters):
            self.assertIn(f'The name of your {thing} has been cleared', subject)
            self.assertIn("The points you paid don't come back, and another name costs the first price.", letter)
        self.assertEqual([f'Keeper`0 cleared the lodge name of the {thing}, {HARD}' for thing in ('weapon', 'armor', 'mount')],
                         [row['message'] for row in self.query('SELECT message FROM debuglog WHERE target=? ORDER BY id', [me.acctid])])
        self.assertEqual([('NamesLate', 'Mount', 'Biscuit')], self.staff_names(self.get(staff, NAMES)))

    def test_clear_on_a_weapon_that_does_not_carry_the_name_and_on_ones_own(self):
        staff = self.member('OwnStaff', superuser=SU_EDIT_COMMENTS)
        self.named(staff, 'Widowmaker', 'weapon')
        self.page(staff.request(*self.clear(staff, staff, 'weapon')[1]), 200)
        self.assertEqual('Broadsword', self.row(staff)['weapon'])
        self.assertEqual('Broadsword', panel(self.lodge(staff))['Weapon'])
        me = self.member('OwnOther')
        self.named(me, 'Widowmaker', 'weapon')
        self.put(me.acctid, weapon='Frostbrand')
        self.page(staff.request(*self.clear(staff, me, 'weapon')[1]), 200)
        self.assertEqual(('Frostbrand', {}), (self.row(me)['weapon'], self.kept(me)))

    def test_who_may_open_the_staffs_page_and_what_is_refused(self):
        staff = self.member('MayStaff', superuser=SU_EDIT_COMMENTS)
        me = self.member('MayMe')
        self.named(me, 'Widowmaker')
        address = f'{BOOK}clear&thing=weapon&userid={me.acctid}'
        for login, flag in (('MayPlayer', 0), ('MayUsers', SU_EDIT_USERS)):
            other = self.member(login, superuser=flag)
            for asked in (NAMES, address):
                self.allow(other.acctid, asked)
                status, _, body = other.request(asked)
                self.assertNotIn('Names players have given', body)
                self.assertNotEqual('Lodge Names', next(iter(re.findall(r'<h1[^>]*>([^<]*)</h1>', body)), ''))
        self.get(staff, address, status=405)
        for bad in (address.replace('weapon', 'nights'), address.replace(f'userid={me.acctid}', 'userid=0'), address.replace(f'userid={me.acctid}', 'userid=x')):
            self.get(staff, bad, status=400)
        # A name changed since the list was made: refused, and nothing cleared.
        request = self.clears(self.get(staff, NAMES), address)
        self.pref(me, 'lodgebook', 'weaponname', 'Kindness')
        self.assertEqual(409, staff.request(*request)[0])
        self.assertEqual('Kindness', self.kept(me)['weaponname'])
        # With the module off there is no page of its, the staff's among them, as with the gallery's Profiles; and nothing is cleared.
        request = self.clears(self.get(staff, NAMES), address)
        self.assertIn(html.escape(NAMES), self.get(staff, 'moderate.php?op=pages'))
        self.query("UPDATE modules SET active=0 WHERE modulename='lodgebook'")
        self.allow(staff.acctid, address)
        self.assertIn('no longer active', said(self.page(staff.request(*request))))
        self.assertIn('no longer active', said(self.get(staff, NAMES)))
        self.assertNotIn(html.escape(NAMES), self.get(staff, 'moderate.php?op=pages'))
        self.assertEqual('Kindness', self.kept(me)['weaponname'])

    # A host's own template --------------------------------------------------------------------------------------------

    def whole(self, login):
        me = self.member(login, 500)
        self.assertEqual(5, len(shelf(self.lodge(me))))
        self.assertIsNotNone(writing(self.write(me, 'weapon', 'Widowmaker'))['gold'])
        body = self.page(me.request(*self.button(me, 'weapon', 'Widowmaker')))
        self.assertEqual('Your Weapon Is Now Widowmaker', answer(body)[0])
        self.page(me.request(*self.form(body, NIGHTS)))
        self.assertEqual(3, len(self.ways_to_pay(self.get(me, ROOM))))

    def test_a_template_from_before_the_parts_these_pages_use(self):
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            self.whole('OlderLodge')

    def test_the_safe_frame(self):
        with self.template('<!--!header--><html><!--!footer--></html>'):
            self.whole('SafeLodge')
        self.assertIn('refused', self.error_log.read_text())
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
