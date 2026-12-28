"""Colors in a player's name (maintenance task 87b, The Lodge's Book; docs/UI-DESIGN-SPEC.md, "The lodge inside" and "Colors in
your name"), played over HTTP as a player plays it.

- The row on the shelf, offered and bought, colored and plain again; the door and the Points page; a name with no room.
- The page: how it looks, a button for each of the fourteen marks, the box for a color for each letter, what it does not take.
- The purchase and every try to pay twice, pay less, buy unseen or change a letter.
- What the colors stay through: the gallery's title, the staff's title and custom title, the user editor's save, the title
  editor's rebuild, a dragon kill and the module turned off. Each search finds a name with a mark on every letter.
- The staff's Clear, and the three sentences of maintenance task 87's that this task makes true each way.

The fixtures are test_lodge_shop_http.py's: its players, its pinned clock and its tree.
"""
import html
import re
import unittest

import test_account_recovery_http as recovery
import test_fight_page_http as fights
import test_lodge_shop_http as shop

said, plain = fights.said, fights.plain
answer, lead, menu, wayout = shop.answer, shop.lead, shop.menu, shop.wayout
LODGE, BOOK, NAMES = shop.LODGE, shop.BOOK, shop.NAMES
COLORS = BOOK + 'colors'
BUY = BOOK + 'buy&thing=colors'
PAGE = 'Colors in Your Name'
NO_ROOM = 'Your name has no room for a color.'
OFFER = 'Everyone sees them, in the talk, the lists and the news.'
SU_EDIT_COMMENTS, SU_EDIT_DONATIONS, SU_EDIT_USERS = 16, 32, 64
MARKS = ['1', '2', '3', '4', '5', '6', '7', '!', '@', '#', '$', '%', '^', '&']
CLASSES = dict(zip(MARKS, ['colDkBlue', 'colDkGreen', 'colDkCyan', 'colDkRed', 'colDkMagenta', 'colDkYellow', 'colDkWhite', 'colLtBlue', 'colLtGreen', 'colLtCyan', 'colLtRed', 'colLtMagenta', 'colLtYellow', 'colLtWhite']))
WORDS = dict(zip(MARKS, ['dark blue', 'dark green', 'dark cyan', 'dark red', 'dark magenta', 'dark yellow', 'gray', 'light blue', 'light green', 'light cyan', 'light red', 'light magenta', 'light yellow', 'white']))


def runs(markup):
    """The page's words and each one's color class ('' outside any), one entry a run, spaces kept."""
    found = []
    for color, inside, outside in re.findall(r"<span class='(col\w+)'>([^<]*)</span>|<[^>]+>|([^<]+)", markup):
        text = html.unescape(inside or outside)
        if text:
            found.append((color, text))
    return found


def parse(body):
    """The page to pick colors on."""
    looks = re.search(r'<p class="rz-looksname">(.*?)</p>', body, re.S)
    if looks is None:
        return None
    swatches = [(html.unescape(value), pressed == 'true', html.unescape(label) if label else None, plain(face), runs(face))
                for value, pressed, label, face in re.findall(r'<button type="submit" class="rz-swatch" name="color" value="([^"]*)" aria-pressed="(true|false)"(?: aria-label="([^"]*)")?>(.*?)</button>', body, re.S)]
    gold = re.search(r'<button type="submit" class="button rz-button-primary rz-button-big"[^>]* aria-label="([^"]*)">(.*?)</button>', body, re.S)
    box = re.search(r'<input id="rz-colorname" name="name" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="96" value="([^"]*)"( aria-invalid="true")? aria-describedby="([^"]*)">', body)
    why = re.search(r'<p class="rz-bet-why" id="rz-colorname-why">(.*?)</p>', body, re.S)
    assert (why is None) == (box[2] is None) and ('rz-colorname-why' in box[3]) == (why is not None), box[0]
    return {'looks': runs(looks[1]), 'gold': None if gold is None else (plain(gold[2]), html.unescape(gold[1])), 'swatches': swatches,
            'open': re.search(r'<details class="rz-eachletter" open>', body) is not None, 'box': html.unescape(box[1]), 'why': None if why is None else html.unescape(why[1]),
            'help': plain(re.search(r'<p class="rz-help" id="rz-colorname-help">(.*?)</p>', body, re.S)[1]), 'promise': plain(re.search(r'<p class="rz-hint">(.*?)</p>', body, re.S)[1])}


def colorrow(body):
    """The shelf's first row when it is the colors': (title, line, side, address, the title's color runs, the button's label), or None."""
    found = re.search(r'<ul class="rz-wares rz-lodge-wares"><li class="(rz-ware[^"]*)"><div class="rz-ware-text"><b>(.*?)</b><p>(.*?)</p></div>(.*?)</li>', body, re.S)
    if found is None:
        return None
    classes, title, line, side = found.groups()
    link = re.search(r'<a class="button" href="([^"]+)" aria-label="([^"]*)">', side)
    row = (plain(title), plain(line), plain(re.sub(r'</(?:span|b)>', ' ', side)), None if link is None else html.unescape(link[1]), runs(title), None if link is None else html.unescape(link[2]))
    if row[0] != PAGE and row[1] != 'Your name, in color.':
        return None
    assert ('rz-ware-far' in classes) == (link is None), classes
    return row


class LodgeColorsHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('member', 'book', 'kept', 'state', 'lodge', 'refuses', 'named', 'staff_names', 'clears'):
        locals()[_name] = shop.LodgeShopHttpTests.__dict__[_name]
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'show', 'form', 'actions', 'everything',
                  'older_template', 'foe', 'stored_fight', 'change_foe', 'begin', 'press', 'until', 'seed', 'journey', 'foes',
                  'template', 'does', 'cities', 'pref', 'logs', 'get', 'allowed', 'together', 'send', 'setUpClass', 'tearDownClass'):
        locals()[_name] = shop.LodgeShopHttpTests.__dict__[_name]
    del _name

    def setUp(self):
        shop.LodgeShopHttpTests.__dict__['setUp'](self)

    def tearDown(self):
        shop.LodgeShopHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def hero(self, login, points=150, title='Page', **fields):
        """A member with a title before their name, as accounts are made."""
        return self.member(login, points, **{'title': title, 'name': f'{title} {login}' if title else login, **fields})

    def name_of(self, client):
        return self.row(client)['name']

    def colors(self, client, status=200):
        return self.get(client, COLORS, PAGE, status)

    def swatch(self, client, color, status=200, body=None):
        """A color's button, or "No Color" ('none')."""
        body = body if body is not None else self.colors(client)
        found = re.search(r'<form class="rz-swatches" method="POST" action="([^"]+)"><input type="hidden" name="csrf_token" value="([^"]+)">', body)
        return self.page(client.request(html.unescape(found[1]), {'csrf_token': found[2], 'color': color}), status, PAGE)

    def write(self, client, typed, status=200, body=None):
        """"Show Me": the box with this in it."""
        body = body if body is not None else self.colors(client)
        found = re.search(r'<div class="rz-paperform rz-naming"><form method="POST" action="([^"]+)"><input type="hidden" name="csrf_token" value="([^"]+)">', body)
        return self.page(client.request(html.unescape(found[1]), {'csrf_token': found[2], 'name': typed}), status, PAGE)

    def gold(self, body, name):
        """The gold button that buys this name: (address, fields)."""
        return self.form(body, BUY, name=name)

    def wear(self, client, typed, status=200):
        """Shows this name in the box and buys it: the lodge's page it gives."""
        shown = parse(self.write(client, typed))
        return self.page(client.request(*self.gold(self.write(client, typed), shown['box'])), status, LODGE)

    def paint(self, client, color):
        """A color for all of it, bought."""
        body = self.swatch(client, color)
        return self.page(client.request(*self.gold(body, parse(body)['box'])), 200, LODGE)

    # The row ----------------------------------------------------------------------------------------------------------

    def test_the_row_before_and_after_and_the_door(self):
        me = self.hero('Rowan', 99)
        self.assertEqual((PAGE, OFFER, '100 points 1 short', None), colorrow(self.lodge(me))[:4])
        self.assertNotIn(COLORS, self.allowed(me))
        self.put(me.acctid, donation=100)
        body = self.lodge(me)
        self.assertEqual((PAGE, OFFER, 'Pick Them 100 points', COLORS, [('', PAGE)], 'Pick Them: Colors in Your Name, 100 points'), colorrow(body))
        self.assertIn(COLORS, self.allowed(me))
        # The first line under "What Points Buy", on Points and at the door.
        for login, points in (('PointsColor', 100), ('DoorColor', 0)):
            words = said(self.get(self.hero(login, points), 'lodge.php?op=points', LODGE))
            self.assertIn('Colors in your name, 100.', words)
            self.assertLess(words.index('What Points Buy'), words.index('Colors in your name, 100.'))
            self.assertLess(words.index('Colors in your name, 100.'), words.index('A name for your weapon, 50.'))
        # Bought: the name without the title, in its colors.
        self.put(me.acctid, donation=200)
        body = self.paint(me, '^')
        row = colorrow(body)
        self.assertEqual(('Rowan', 'Your name, in color.', 'Change Them 25 points', COLORS, [('colLtYellow', 'Rowan')], 'Change Them: Rowan, 25 points'), row)
        self.book(changeprice=0)
        self.assertEqual(('Change Them free', 'Change Them: Rowan, free'), (colorrow(self.lodge(me))[2], colorrow(self.lodge(me))[5]))
        self.book(changeprice=25)
        # Plain again: paid for, so the next colors are a change.
        self.page(me.request(*self.gold(self.swatch(me, 'none'), 'Rowan')), 200, LODGE)
        self.assertEqual((PAGE, 'Your name is plain now.', 'Change Them 25 points', COLORS, [('', PAGE)], 'Change Them: Colors in Your Name, 25 points'), colorrow(self.lodge(me)))
        # Off the shelf at 0, paid for or not, and the page sells nothing.
        self.book(colorprice=0)
        self.assertIsNone(colorrow(self.lodge(me)))
        self.refuses(me, (COLORS, None), 409, "That isn't for sale any more. Nothing was changed.")
        self.assertNotIn('Colors in your name', said(self.get(me, 'lodge.php?op=points', LODGE)))
        self.book(colorprice=100)
        # Colors the staff gave are not the lodge's: the offer, at the first price.
        other = self.hero('Staffed', 100)
        self.put(other.acctid, name='Page `$Staffed`0')
        self.assertEqual((PAGE, OFFER, 'Pick Them 100 points'), colorrow(self.lodge(other))[:3])

    def test_a_name_with_no_room_has_no_button_and_the_page_sells_nothing(self):
        cases = {'ThirtyOne': ('Page ' + 'a' * 31, 'Page'), 'Doubled': ('Page Dou``bled', 'Page'), 'Accented': ('Page Acc`é', 'Page'), 'AtItsEnd': ('Page AtItsEnd`', 'Page'),
                 'Lined': ('Page Li`nned', 'Page'), 'Weapon': ('Page We`wpon', 'Page'), 'Untitled': ('Untitled', 'Page')}
        for login, (name, title) in cases.items():
            with self.subTest(login):
                me = self.hero(login, 500)
                self.put(me.acctid, name=name, title=title)
                body = self.lodge(me)
                self.assertEqual((PAGE, NO_ROOM, '', None), colorrow(body)[:4])
                self.assertNotIn(COLORS, self.allowed(me))
                page = self.colors(me)
                self.assertIsNone(parse(page))
                self.assertIn(NO_ROOM, said(page))
                self.assertNotIn('<form', page[page.index('<h1'):page.index('</main>')])
                self.assertEqual([], self.actions(page))
                self.assertEqual(name, self.name_of(me))
        # Thirty letters have room for one mark.
        me = self.hero('Thirty' + 'a' * 0, 500)
        self.put(me.acctid, name='Page ' + 'a' * 30)
        self.assertEqual(('Pick Them 100 points', 'There\'s room for 1 mark.'), (colorrow(self.lodge(me))[2], parse(self.colors(me))['help'].split('color. ')[1]))

    # The page -----------------------------------------------------------------------------------------------------------

    def test_the_page_as_it_opens(self):
        me = self.hero('Rowan')
        body = self.colors(me)
        self.assertEqual('It costs 100 points. You have 150.', lead(body))
        self.assertIn('It costs <b>100 points</b>.', body)
        self.assertEqual('The Lodge', wayout(body))
        self.assertIn('assets/scenes/lodge.svg', body)
        found = parse(body)
        self.assertEqual(([('', 'Page Rowan')], None, False, 'Rowan', None), (found['looks'], found['gold'], found['open'], found['box'], found['why']))
        self.assertEqual([(mark, False, f'Rowan in {WORDS[mark]}', 'Rowan', [(CLASSES[mark], 'Rowan')]) for mark in MARKS], found['swatches'])
        self.assertEqual("Put a mark before a letter, and the letters after it take its color. There's room for one on every letter of your name.", found['help'])
        self.assertEqual('Only the colors change, never the letters. Your title keeps its own. Changing the colors later costs 25 points.', found['promise'])
        for text in ('<h2>How It Looks</h2>', '<legend>One color for all of it</legend>', '<summary>Or a color for each letter</summary>', '<label for="rz-colorname">Your name</label>', 'Show Me</button>'):
            self.assertIn(text, body)
        # The marks beside the name, as the inn's box teaches them, each in its color.
        tiles = re.search(r'<ul class="rz-colors">(.*?)</ul>', body, re.S)[1]
        self.assertEqual([('`' + mark, [(CLASSES[mark], 'Rowan')]) for mark in MARKS], [(plain(code), runs(rest.strip())) for code, rest in re.findall(r'<li><code>(.*?)</code>(.*?)</li>', tiles, re.S)])
        self.assertEqual(self.name_of(me), 'Page Rowan')
        self.book(changeprice=0)
        self.assertTrue(parse(self.colors(me))['promise'].endswith('Changing the colors later is free.'))
        self.book(changeprice=25)
        # A name with color in it has "No Color" as one more, and one color for all of it has its button chosen.
        self.put(me.acctid, name='Page `^Rowan`0')
        found = parse(self.colors(me))
        self.assertEqual(([('', 'Page '), ('colLtYellow', 'Rowan')], None, '`^Rowan'), (found['looks'], found['gold'], found['box']))
        self.assertEqual([('^', f'Rowan in light yellow')], [(value, label) for value, pressed, label, *_ in found['swatches'] if pressed])
        self.assertEqual(('none', False, None, 'No Color', [('', 'No Color')]), found['swatches'][-1])
        self.assertEqual(15, len(found['swatches']))
        found = parse(self.swatch(me, 'none'))
        self.assertEqual(([('', 'Page Rowan')], ('Make My Name Plain 100 points', 'Make My Name Plain, 100 points'), ['none']), (found['looks'], found['gold'], [value for value, pressed, *_ in found['swatches'] if pressed]))
        # A code a staff member gave that the box would refuse: the box begins without it, and the name shows as it is.
        self.put(me.acctid, name='Page `b`^Ro`qwan`0')
        found = parse(self.colors(me))
        self.assertEqual(('`^Rowan', [], 'none'), (found['box'], [value for value, pressed, *_ in found['swatches'] if pressed], found['swatches'][-1][0]))
        self.assertIsNotNone(parse(self.write(me, found['box']))['gold'])

    def test_each_mark_for_all_of_it(self):
        me = self.hero('Rowan')
        self.colors(me)
        before = self.state(me)
        for mark in MARKS:
            with self.subTest(mark):
                body = self.swatch(me, mark)
                found = parse(body)
                self.assertEqual([('', 'Page '), (CLASSES[mark], 'Rowan')], found['looks'])
                self.assertEqual(('Color My Name 100 points', 'Color My Name, 100 points'), found['gold'])
                self.assertEqual([mark], [value for value, pressed, *_ in found['swatches'] if pressed])
                self.assertEqual(('`' + mark + 'Rowan', False), (found['box'], found['open']))
                # The gold button stands right under how it looks, over the colors.
                order = [body.index('rz-looksname'), body.index('rz-lodgebar'), body.index('rz-swatches')]
                self.assertEqual(sorted(order), order)
        self.assertEqual(before, self.state(me))

    def test_a_color_for_each_letter_in_its_shortest_form(self):
        me = self.hero('Rowan')
        self.colors(me)
        before = self.state(me)
        for typed, stored in (('`^Ro`@wan', '`^Ro`@wan'), ('`^R`^o`^w`^a`^n', '`^Rowan'), ('`^Rowan`@`$', '`^Rowan'), ('`1`2`^Ro`@`@wan', '`^Ro`@wan'), ('  `^Rowan  ', '`^Rowan'), ('R`&owan', 'R`&owan'),
                              ('`1R`2o`3w`4a`5n', '`1R`2o`3w`4a`5n')):
            with self.subTest(typed):
                body = self.write(me, typed)
                found = parse(body)
                self.assertEqual((True, stored, None), (found['open'], found['box'], found['why']))
                self.assertIsNotNone(found['gold'])
                self.assertEqual(('csrf_token', 'action_token', 'name'), tuple(self.gold(body, stored)[1]))
        # A mark before a space only is none.
        self.put(me.acctid, name='Page Rowan Ash')
        for typed, stored in (('`^Rowan`@ Ash', '`^Rowan `@Ash'), ('`^Rowan`@ `^Ash', '`^Rowan Ash'), ('`^Rowan `^Ash', '`^Rowan Ash'), ('`^Ro`$wan`^ Ash', '`^Ro`$wan `^Ash')):
            with self.subTest(typed):
                self.assertEqual(stored, parse(self.write(me, typed))['box'])
        self.put(me.acctid, name='Page Rowan')
        self.assertEqual(before, self.state(me))

    def test_thirty_two_characters_and_thirty_three(self):
        for login, letters, room in (('Tenletters', 'Tenletters', "There's room for one on every letter of your name."), ('Elevenlette', 'Elevenlette', "There's room for 10 marks."),
                                     ('Twelveletter', 'Twelveletter', "There's room for 10 marks."), ('TwentyFiveLettersInTheNam', 'TwentyFiveLettersInTheNam', "There's room for 3 marks."),
                                     ('Spaced', 'Ro Wan Ash', "There's room for one on every letter of your name."), ('SpacedMore', 'Ro Wan Ash Li', "There's room for 9 marks."), ('Accented', 'Éowyn', "There's room for one on every letter of your name.")):
            with self.subTest(letters):
                me = self.hero(login)
                self.put(me.acctid, name='Page ' + letters)
                self.assertEqual(room, parse(self.colors(me))['help'].split('color. ')[1])
        twelve = self.hero('Longtwelveaa')
        marked = lambda letters, count: ''.join(('`' + MARKS[n % 14] if n < count else '') + letter for n, letter in enumerate(letters))
        typed = marked('Longtwelveaa', 10)
        self.assertEqual(32, len(typed))
        self.assertEqual(typed, parse(self.write(twelve, typed))['box'])
        self.wear(twelve, typed)
        self.assertEqual('Page ' + typed + '`0', self.name_of(twelve))
        eleven = self.hero('Elevenlette2')
        self.put(eleven.acctid, name='Page Elevenlette')
        typed = marked('Elevenlette', 11)
        self.assertEqual(33, len(typed))
        found = parse(self.write(eleven, typed, 400))
        self.assertEqual(('That takes 33 characters with its marks, and 32 fit. Use fewer marks.', typed, True, None), (found['why'], found['box'], found['open'], found['gold']))
        self.assertEqual('Page Elevenlette', self.name_of(eleven))
        # Marks that change nothing are not counted: the shortest form is what has to fit.
        self.assertIsNotNone(parse(self.write(eleven, '`^E`^l`^e`^v`^e`^n`^l`^e`^t`^t`^e'))['gold'])

    def test_what_the_box_does_not_take(self):
        me = self.hero('Rowan')
        letters = "Only the colors can change. Your name's letters are Rowan."
        # The box's form ends its address in the reason's id (maintenance task 67), which only a refused page has, so that a
        # phone opens a refused page at it and a name shown at the top.
        address = re.search(r'<div class="rz-paperform rz-naming"><form method="POST" action="([^"]+)">', self.colors(me))[1]
        self.assertTrue(address.endswith('#rz-colorname-why'), address)
        self.assertNotIn('id="rz-colorname-why"', self.write(me, '`^Rowan'))
        before = self.state(me)
        for typed, why in (('Rowen', letters), ('Rowa', letters), ('Rowans', letters), ('rowan', letters), ('`^Ro`@wen', letters), ('Page Rowan', letters), ('', letters),
                           ('`bRowan', "`b isn't one of the fourteen marks."), ('`0Rowan', "`0 isn't one of the fourteen marks."), ('``Rowan', "`` isn't one of the fourteen marks."),
                           ('Rowan`', "` isn't one of the fourteen marks."), ('`qRowan', "`q isn't one of the fourteen marks."), ('`éRowan', "`é isn't one of the fourteen marks."),
                           ('`)Rowan', "`) isn't one of the fourteen marks."), ('Rowan', "That's how it looks already."), (b'Row\xc3an', "That can't be read as text.")):
            with self.subTest(typed=typed):
                found = parse(self.write(me, typed, 400))
                self.assertEqual((why, True, None), (found['why'], found['open'], found['gold']))
                self.assertEqual([('', 'Page Rowan')], found['looks'])
                if isinstance(typed, str):
                    self.assertEqual(typed, found['box'])
        self.assertEqual(before, self.state(me))
        # What they have already, in color: also in another writing of the same.
        self.put(me.acctid, name='Page `^Ro`@wan`0')
        for typed in ('`^Ro`@wan', '`^R`^o`@wa`@n'):
            self.assertEqual("That's how it looks already.", parse(self.write(me, typed, 400))['why'])
        # A request the page did not make.
        body = self.colors(me)
        address, token = re.search(r'<form class="rz-swatches" method="POST" action="([^"]+)"><input type="hidden" name="csrf_token" value="([^"]+)">', body).groups()
        for fields in ({'color': 'x'}, {'color': '0'}, {'color': '^', 'name': 'Rowan'}, {'color': '^', 'price': '0'}, {}):
            with self.subTest(fields=fields):
                self.refuses(me, (html.unescape(address), {'csrf_token': token, **fields}), 400, "The lodge can't read that request. Nothing was changed.")
                self.colors(me)
                body = self.colors(me)
                address, token = re.search(r'<form class="rz-swatches" method="POST" action="([^"]+)"><input type="hidden" name="csrf_token" value="([^"]+)">', body).groups()
        self.refuses(me, (html.unescape(address), {'csrf_token': 'x', 'color': '^'}), 403)

    def test_with_too_few_points_nothing_links_there(self):
        me = self.hero('Poor', 99)
        body = self.colors(me)
        self.assertIsNone(parse(body))
        self.assertEqual('It costs 100 points. You have 99.', lead(body))
        self.assertIn('You are 1 point short.', said(body))
        self.assertEqual([], self.actions(body))
        self.get(self.hero('PoorNone', 0), COLORS, status=400)
        self.get(me, BOOK + 'colors&thing=weapon', status=400)
        self.get(me, BOOK + 'name&thing=colors', status=400)

    # The purchase -----------------------------------------------------------------------------------------------------

    def test_first_a_change_plain_and_colored_again(self):
        me = self.hero('Rowan', 175)
        row = lambda: (self.name_of(me), self.row(me)['donationspent'])
        body = self.paint(me, '^')
        heading, words, gains = answer(body)
        self.assertEqual('Your Name Is in Color Now', heading)
        self.assertEqual('J. C. Petersen uncorks his inks and writes "Rowan" in the lodge\'s book. "There," he says. "Now they\'ll see you coming."', words)
        self.assertIn("<span class='colLtYellow'>Rowan</span>", body[body.index('rz-answer'):body.index('rz-lead')])
        self.assertRegex(body, '<b class="rz-gain-number">\u2212100</b> <span class="rz-gain-words">points</span>')
        self.assertEqual(('Page `^Rowan`0', '100'), row())
        self.assertEqual({'colorpaid': '1', 'colorname': '`^Rowan'}, self.kept(me))
        # A change, a color for each letter.
        self.wear(me, '`1R`2owan')
        self.assertEqual(('Page `1R`2owan`0', '125'), row())
        # Back to plain.
        body = self.page(me.request(*self.gold(self.swatch(me, 'none'), 'Rowan')), 200, LODGE)
        heading, words, _ = answer(body)
        self.assertEqual(('Your Name Is Plain Again', 'J. C. Petersen turns a page and writes "Rowan" in black. "Suits you," he says.'), (heading, words))
        self.assertEqual(('Page Rowan`0', '150'), row())
        self.assertEqual({'colorpaid': '1'}, self.kept(me))
        # Colored again: a change, not the first price.
        self.paint(me, '@')
        self.assertEqual(('Page `@Rowan`0', '175'), row())
        self.assertEqual(['spent 100 lodge points on colors in their name, `^Rowan', 'spent 25 lodge points on colors in their name, `1R`2owan',
                          'spent 25 lodge points on a plain name, Rowan', 'spent 25 lodge points on colors in their name, `@Rowan'], self.logs(me))

    def test_exactly_enough_one_short_and_none(self):
        for points, left in ((100, None), (99, 'You are 1 point short. Nothing was changed.'), (1, 'You are 99 points short. Nothing was changed.')):
            with self.subTest(points=points):
                me = self.hero(f'Has{points}', 100)
                request = self.gold(self.swatch(me, '^'), '`^Has' + str(points))
                self.put(me.acctid, donation=points)
                if left is None:
                    self.assertEqual('You have no points to spend.', lead(self.page(me.request(*request), 200, LODGE)))
                    self.assertEqual(('100', '100'), tuple(self.row(me)[k] for k in ('donation', 'donationspent')))
                else:
                    self.refuses(me, request, 409, left)

    def test_twice_at_once_again_and_by_get(self):
        me = self.hero('Twice', 300)
        request = self.gold(self.swatch(me, '^'), '`^Twice')
        first, late = self.together(me, request, request)
        self.assertEqual([200, 409], [first[0], late[0]])
        self.assertEqual(answer(first[2]), answer(late[2]))
        self.assertIsNotNone(answer(first[2]))
        self.assertEqual(('100', 1), (self.row(me)['donationspent'], len(self.logs(me))))
        self.assertEqual(answer(first[2]), answer(self.page(me.request(*request), 409, LODGE)))
        self.assertEqual(('100', 1), (self.row(me)['donationspent'], len(self.logs(me))))
        self.get(me, 'village.php')
        self.refuses(me, request, 409)
        before = self.state(me)
        body = self.get(me, BUY, LODGE)
        self.assertIsNone(answer(body))
        self.assertEqual(before, self.state(me))

    def test_a_form_that_is_not_the_buttons_buys_nothing(self):
        me = self.hero('Tampers', 500)
        address, fields = self.gold(self.swatch(me, '^'), '`^Tampers')
        # Another name than the button says, a letter changed, a mark the box refuses, a field more, one missing.
        for other in ('`@Tampers', '`^Tamper', '`^Tempers', '`bTampers', 'Tampers'):
            with self.subTest(other):
                address, fields = self.gold(self.swatch(me, '^'), '`^Tampers')
                self.refuses(me, (address, {**fields, 'name': other}), 409)
        address, fields = self.gold(self.swatch(me, '^'), '`^Tampers')
        self.refuses(me, (address, {**fields, 'price': '0'}), 400)
        self.refuses(me, (address, {k: v for k, v in fields.items() if k != 'name'}), 400)
        # A name's address, another player's form, no form token, no one-use token.
        self.refuses(me, (BOOK + 'buy&thing=weapon', fields), 409)
        other = self.hero('TampersOther', 500)
        self.refuses(me, self.gold(self.swatch(other, '^'), '`^TampersOther'), 403)
        address, fields = self.gold(self.swatch(me, '^'), '`^Tampers')
        self.refuses(me, (address, {**fields, 'csrf_token': 'x'}), 403)
        self.refuses(me, (address, {k: v for k, v in fields.items() if k != 'action_token'}), 409)
        # An older button, after a newer one was made.
        old = self.gold(self.swatch(me, '^'), '`^Tampers')
        self.swatch(me, '@')
        self.refuses(me, old, 409)
        # What is in the box after "Show Me" is not what the button buys: the button carries what was shown.
        body = self.write(me, '`!Tampers')
        self.page(me.request(*self.gold(body, '`!Tampers')), 200, LODGE)
        self.assertEqual('Page `!Tampers`0', self.name_of(me))

    def test_something_changed_meanwhile(self):
        me = self.hero('Meanwhile', 500)
        ask = lambda: self.gold(self.swatch(me, '^'), '`^Meanwhile')
        # The name, the title, another of the player's colors.
        for change in ({'name': 'Page `$Meanwhile`0'}, {'name': 'Squire Meanwhile', 'title': 'Squire'}, {'ctitle': 'Sir', 'name': 'Sir Meanwhile`0'}):
            with self.subTest(change=change):
                self.put(me.acctid, name='Page Meanwhile', title='Page', ctitle='')
                request = ask()
                self.put(me.acctid, **change)
                self.refuses(me, request, 409)
        self.put(me.acctid, name='Page Meanwhile', title='Page', ctitle='')
        # The price, up or gone.
        for value, line in ((101, 'The price is 101 points now. Nothing was changed.'), (0, "That isn't for sale any more. Nothing was changed.")):
            with self.subTest(price=value):
                self.book(colorprice=100)
                request = ask()
                self.book(colorprice=value)
                self.refuses(me, request, 409, line)
        self.book(colorprice=100)
        request = ask()
        self.query("UPDATE modules SET active=0 WHERE modulename='lodgebook'")
        self.refuses(me, request, 200, 'no longer active')

    def test_a_write_that_fails_halfway(self):
        me = self.hero('Halfway', 500)
        request = self.gold(self.swatch(me, '^'), '`^Halfway')
        self.query("ALTER TABLE module_userprefs ADD CONSTRAINT fixture_lodge_colors CHECK (setting <> 'colorname')")
        try:
            self.refuses(me, request, 500, 'Nothing was bought. Return to the lodge and try again.')
        finally:
            self.query('ALTER TABLE module_userprefs DROP CONSTRAINT fixture_lodge_colors')
            self.error_log.write_text('')
        self.assertEqual(('Page Halfway', '0', {}), (self.name_of(me), self.row(me)['donationspent'], self.kept(me)))
        self.refuses(me, request, 409)

    # What the colors stay through --------------------------------------------------------------------------------------

    def staffed(self, login, flags):
        return self.hero(login, 0, superuser=flags)

    def edit(self, staff, target, **changes):
        """The user editor's page of `target`, saved with these changes."""
        # Not page(): the editor's own "Warning: This user is probably logged in" reads as a PHP warning to it.
        self.allow(staff.acctid, f'user.php?op=edit&userid={target.acctid}')
        status, _, body = staff.request(f'user.php?op=edit&userid={target.acctid}')
        self.assertEqual(200, status, said(body)[:900])
        forms = recovery.Forms()
        forms.feed(body)
        address, fields = next((action, fields) for action, fields in forms.forms if action.startswith(f'user.php?op=save&userid={target.acctid}'))
        self.assertEqual(sorted(changes), sorted(key for key, _ in fields if key in changes))
        status, _, saved = staff.request(address, [(key, changes.get(key, value)) for key, value in fields])
        self.assertEqual(200, status, said(saved)[:900])
        self.assertNotRegex(saved, r'(?i)fatal error|deprecated:|notice:|<b>warning</b>')

    def test_the_colors_stay_through_titles_edits_and_the_module_off(self):
        me = self.hero('Stays', 500, dragonkills=3, gold=99999, dragonpoints=self.serialized(['ff'] * 3))
        self.wear(me, '`^St`@ays')
        colored = '`^St`@ays'
        staff = self.staffed('StaysStaff', SU_EDIT_USERS)
        seen = [('bought', self.name_of(me))]
        # A title from Thornquill's rolls.
        self.query("UPDATE modules SET active=1 WHERE modulename='gallery'")
        self.addCleanup(self.query, "UPDATE modules SET active=0 WHERE modulename='gallery'")
        page = self.get(me, 'runmodule.php?module=gallery&op=rolls')
        forms = recovery.Forms()
        forms.feed(page)
        address, fields = next((action, fields) for action, fields in forms.forms if action.startswith('runmodule.php?module=gallery&op=proclaim'))
        self.page(me.request(address, fields), 200)
        title = self.row(me)['title']
        self.assertNotEqual('Page', title)
        self.assertEqual(f'{title} {colored}`0', self.name_of(me))
        seen.append(('gallery title', self.name_of(me)))
        # The staff's title, custom title, and a save that does not touch the name.
        self.edit(staff, me, title='Squire')
        self.assertEqual(f'Squire {colored}`0', self.name_of(me))
        seen.append(('staff title', self.name_of(me)))
        self.edit(staff, me, ctitle='`$Lord`0 High')
        self.assertEqual(f'`$Lord`0 High {colored}`0', self.name_of(me))
        seen.append(('custom title', self.name_of(me)))
        self.edit(staff, me, gems='7')
        self.assertEqual(('7', f'`$Lord`0 High {colored}`0'), (self.row(me)['gems'], self.name_of(me)))
        seen.append(('editor save', self.name_of(me)))
        self.edit(staff, me, ctitle='')
        self.assertEqual(f'Squire {colored}`0', self.name_of(me))
        # The title editor's rebuild, with every other account put back after it.
        others = self.query('SELECT acctid,name,title FROM accounts WHERE acctid<>?', [me.acctid])
        self.addCleanup(lambda: [self.put(row['acctid'], name=row['name'], title=row['title']) for row in others if self.query('SELECT 1 FROM accounts WHERE acctid=?', [row['acctid']])])
        self.put(me.acctid, title='Nobody', name=f'Nobody {colored}`0', dragonkills=0)
        page = self.get(staff, 'titleedit.php?op=reset')
        forms = recovery.Forms()
        forms.feed(page)
        address, fields = next((action, fields) for action, fields in forms.forms if action.startswith('titleedit.php?op=reset'))
        self.page(staff.request(address, fields), 200)
        title = self.row(me)['title']
        self.assertNotEqual('Nobody', title)
        self.assertEqual(f'{title} {colored}`0', self.name_of(me))
        seen.append(('title rebuild', self.name_of(me)))
        # The module turned off: the name stays, and the list shows it in its colors.
        self.query("UPDATE modules SET active=0 WHERE modulename='lodgebook'")
        self.assertEqual(f'{title} {colored}`0', self.name_of(me))
        self.put(me.acctid, loggedin=1, laston='2099-01-01 00:00:00')
        listed = self.show(me, 'list.php?page=1')
        self.assertIn("<span class='colLtYellow'>St</span><span class='colLtGreen'>ays</span>", listed)
        self.assertEqual(f'{title} {colored}`0', self.name_of(me))

    def test_the_colors_stay_through_a_dragon_kill(self):
        me = self.hero('Slays', 500, title='Farmboy', level=15, hitpoints=5000, maxhitpoints=5000, attack=40, defense=40)
        self.paint(me, '#')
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
        closer = next(action for action in self.actions(page) if action.startswith('dragon.php') and 'op=fight' not in action)
        self.press(me, page, closer)
        row = self.row(me)
        self.assertEqual('1', row['dragonkills'])
        self.assertEqual(f"{row['title']} `#Slays`0", row['name'])
        self.assertNotEqual('Farmboy', row['title'])

    def test_a_title_of_twenty_five_with_a_name_of_thirty_two(self):
        title = 'T' * 25
        me = self.hero('Sixteenletterzzz', 500, title=title)
        typed = ''.join(('`' + MARKS[n % 14] if n < 8 else '') + letter for n, letter in enumerate('Sixteenletterzzz'))
        self.assertEqual(32, len(typed))
        self.wear(me, typed)
        self.assertEqual((f'{title} {typed}`0', 60), (self.name_of(me), len(self.name_of(me))))
        staff = self.staffed('LongStaff', SU_EDIT_USERS)
        self.edit(staff, me, title='Squire')
        self.assertEqual(f'Squire {typed}`0', self.name_of(me))
        self.edit(staff, me, title=title)
        self.assertEqual(f'{title} {typed}`0', self.name_of(me))

    def test_a_title_the_names_letters_begin_with_stays_in_them(self):
        for login, letters in (('Pageant', 'Pageant'), ('PagePage', 'Page Pageant')):
            with self.subTest(letters):
                me = self.hero(login, 500)
                self.put(me.acctid, name='Page ' + letters)
                found = parse(self.colors(me))
                self.assertEqual(letters, found['box'])
                self.paint(me, '^')
                self.assertEqual(f'Page `^{letters}`0', self.name_of(me))
                self.assertEqual(letters, re.sub(r'`.', '', parse(self.colors(me))['box']))
        bare = self.hero('Bare', 500, title='')
        self.paint(bare, '^')
        self.assertEqual('`^Bare`0', self.name_of(bare))

    # Each search -------------------------------------------------------------------------------------------------------

    def test_each_search_finds_a_name_with_a_mark_on_every_letter(self):
        victim = self.hero('Quillon', 500, title='Page', level=8, experience=9000, age=20)
        typed = ''.join('`' + MARKS[n] + letter for n, letter in enumerate('Quillon'))
        seeker = self.hero('Seeker', 500, gold=99999, goldinbank=99999, level=8, superuser=SU_EDIT_USERS | SU_EDIT_DONATIONS)
        dead = self.hero('SeekerDead', 0, alive=0, hitpoints=0, deathpower=50)
        # Away, and not attacked today: what the player fight lists.
        away = dict(pvpflag='2000-01-01 00:00:00', loggedin=0, location='Degolburg', laston='2000-01-01 00:00:00')
        self.query("UPDATE modules SET active=1 WHERE modulename='dag'")
        self.addCleanup(self.setting, 'allowgoldtransfer', str(self.query("SELECT value FROM settings WHERE setting='allowgoldtransfer'")[0]['value']))
        self.setting('allowgoldtransfer', '1')

        def searches():
            found = {}
            reader, status, _ = self.sign_in('Quillon', fights.PASSWORD)
            found['sign in'] = status == 303
            # Signed in just now, they are online; away again for the player fight's list.
            self.put(victim.acctid, **away)
            forms = recovery.Forms()
            forms.feed(self.get(seeker, 'mail.php?op=address'))
            address, fields = next((action, fields) for action, fields in forms.forms if action.startswith('mail.php?op=write'))
            body = self.page(seeker.request(address, [(key, 'Quillon' if key == 'to' else value) for key, value in fields]))
            # One player found: the letter's page, to them (maintenance task 70).
            found['mail'] = '<input type="hidden" name="to" value="Quillon">' in body
            self.allow(seeker.acctid, 'bank.php?op=transfer2')
            # plain(): a colored name's letters stand in spans, with no space between them.
            # At least the sender's level in gold, or the bank refuses before it looks.
            body = self.page(seeker.request('bank.php?op=transfer2', {'to': 'Quillon', 'amount': '8'}), 200, 'Send Gold')
            found['bank'] = 'Gold Not Sent' not in said(body) and 'Quillon' in plain(body[body.index('<h1'):body.index('</main>')])
            self.allow(dead.acctid, 'graveyard.php?op=haunt2')
            found['haunting'] = 'aria-label="Haunt Page Quillon, 25 favor"' in self.page(dead.request('graveyard.php?op=haunt2', {'name': 'Quillon'}))
            self.query('DELETE FROM bounty WHERE target=?', [victim.acctid])
            body = self.get(seeker, 'runmodule.php?module=dag')
            address, fields = re.search(r'<form method="POST" action="(runmodule\.php\?module=dag&amp;op=finalize[^"]*)"[^>]*>(.*?)</form>', body, re.S).groups()
            fields = dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', fields))
            self.page(seeker.request(html.unescape(address), {**fields, 'contractname': 'Quillon', 'amount': '400'}))
            found["Dag's bounty"] = len(self.query('SELECT 1 FROM bounty WHERE target=? AND setter=?', [victim.acctid, seeker.acctid])) == 1
            self.query('DELETE FROM bounty WHERE target=?', [victim.acctid])
            self.get(seeker, 'list.php')
            found["warriors' list"] = 'Quillon' in plain(self.page(seeker.request('list.php?op=search', {'name': 'Quillon'}), 200, 'List Warriors'))
            body = self.get(seeker, 'pvp.php')
            found['player fight'] = 'aria-label="Attack Page Quillon"' in body
            body = self.get(seeker, 'user.php')
            forms = recovery.Forms()
            forms.feed(body)
            address, fields = next((action, fields) for action, fields in forms.forms if action.startswith('user.php?op=search'))
            status, _, body = seeker.request(address, [(key, 'Quillon' if key == 'q' else value) for key, value in fields])
            found["the staff's search"] = status == 200 and 'Quillon' in plain(body[body.index('<h1'):body.index('</main>')])
            body = self.get(seeker, 'donators.php')
            forms = recovery.Forms()
            forms.feed(body)
            address, fields = next((action, fields) for action, fields in forms.forms if any(key == 'name' for key, _ in fields))
            self.allow(seeker.acctid, address)
            body = self.page(seeker.request(address, [(key, {'name': 'Quillon', 'amt': '1'}.get(key, value)) for key, value in fields]))
            found['the donation search'] = 'Quillon' in plain(body[body.index('<h1'):body.index('</main>')])
            return found

        before = searches()
        # Signing in above ended the first sign-in: this one buys.
        reader, status, _ = self.sign_in('Quillon', fights.PASSWORD)
        self.assertEqual(303, status)
        reader.acctid = victim.acctid
        victim = reader
        self.wear(victim, typed)
        self.assertEqual('Page ' + typed + '`0', self.name_of(victim))
        after = searches()
        self.assertEqual({name: True for name in before}, before)
        self.assertEqual(before, after)
        self.query('DELETE FROM bounty WHERE target=?', [victim.acctid])

    # Lodge Names -------------------------------------------------------------------------------------------------------

    def clear_colors(self, staff, who):
        """The Clear button's press: the page that asks, and its answer."""
        address = f'{BOOK}clear&thing=colors&userid={who.acctid}&admin=true'
        body = self.page(staff.request(*self.clears(self.get(staff, NAMES), address)), 200, 'Lodge Names')
        found = re.search(r'<form action="([^"]+)" method=\'POST\' class=\'rz-askbar\'>(.*?)</form>', body, re.S)
        self.assertEqual(address, html.unescape(found[1]))
        return body, (address, {**dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', found[2])), 'confirmed': '1'})

    def letters(self, acctid):
        """The mail's bodies as stored, which hold their words."""
        return [row['body'].replace("\\'", "'") for row in self.query('SELECT body FROM mail WHERE msgto=? ORDER BY messageid', [acctid])]

    def test_the_staff_see_colors_and_clear_them(self):
        staff = self.hero('ColorStaff', 0, superuser=SU_EDIT_COMMENTS)
        titled, custom, bare = self.hero('Titled', 500), self.hero('Custom', 500), self.hero('Plainest', 500, title='')
        self.paint(titled, '^')
        self.wear(custom, '`1Cus`2tom')
        self.put(custom.acctid, ctitle='Sir', name='Sir `1Cus`2tom`0')
        self.paint(bare, '$')
        page = self.get(staff, NAMES)
        listed = {(player, thing): name for player, thing, name in self.staff_names(page)}
        self.assertEqual({('Page Titled', 'Name colors'): 'Titled', ('Sir Custom', 'Name colors'): 'Custom', ('Plainest', 'Name colors'): 'Plainest'}, listed)
        self.assertIn("aria-label='Clear the name&#039;s colors'", page)
        self.assertIn("<span class='colDkBlue'>Cus</span><span class='colDkGreen'>tom</span>", page)
        for who, name, shown in ((titled, 'Page Titled`0', 'Titled'), (custom, 'Sir Custom`0', 'Custom'), (bare, 'Plainest`0', 'Plainest')):
            with self.subTest(shown):
                asked, request = self.clear_colors(staff, who)
                self.assertIn("Clear this name's colors?", said(asked))
                self.assertIn(f'The colors of "{shown}" are taken away. The letters and the title stay.', said(asked))
                self.assertIn('The points paid for them do not come back, and the next colors cost the first price.', said(asked))
                self.assertIn('The player is sent a mail saying so.', said(asked))
                self.page(staff.request(*request), 200)
                self.assertEqual((name, '100', {}), (self.name_of(who), self.row(who)['donationspent'], self.kept(who)))
                self.allow(staff.acctid, request[0])
                self.assertEqual(409, staff.request(*request)[0])
                self.assertEqual(1, len(self.query('SELECT 1 FROM mail WHERE msgto=?', [who.acctid])))
                self.assertIn('so they have been taken away, and your name is plain again. The points you paid don\'t come back, and other colors cost the first price.', self.letters(who.acctid)[0])
                self.assertEqual(['Page ColorStaff`0 cleared the lodge colors of the name, ' + {'Titled': '`^Titled', 'Custom': '`1Cus`2tom', 'Plainest': '`$Plainest'}[shown]],
                                 [row['message'] for row in self.query('SELECT message FROM debuglog WHERE target=? ORDER BY id', [who.acctid])])
                self.assertEqual((PAGE, OFFER, 'Pick Them 100 points'), colorrow(self.lodge(who))[:3])
        self.assertEqual([], self.staff_names(self.get(staff, NAMES)))

    def test_clear_where_the_staff_changed_the_name_since(self):
        staff = self.hero('SinceStaff', 0, superuser=SU_EDIT_COMMENTS)
        me = self.hero('Since', 500)
        self.paint(me, '^')
        self.put(me.acctid, name='Page `$Renamed`0')
        self.assertEqual([('Page Renamed', 'Name colors', 'Since')], self.staff_names(self.get(staff, NAMES)))
        asked, request = self.clear_colors(staff, me)
        self.assertIn('The name has been changed since the lodge colored it "Since", and it stays as it is. Only the lodge\'s record of the colors goes.', said(asked))
        self.page(staff.request(*request), 200)
        self.assertEqual(('Page `$Renamed`0', {}), (self.name_of(me), self.kept(me)))
        self.assertIn('Your name has been changed since, so it stays as it is.', self.letters(me.acctid)[0])
        # The same letters in other colors are another name too.
        other = self.hero('Recolored', 500)
        self.paint(other, '^')
        self.put(other.acctid, name='Page `$Recolored`0')
        self.page(staff.request(*self.clear_colors(staff, other)[1]), 200)
        self.assertEqual('Page `$Recolored`0', self.name_of(other))
        # A title alone changed: the colors are still the lodge's, and go.
        third = self.hero('Retitled', 500)
        self.paint(third, '^')
        self.put(third.acctid, title='Squire', name='Squire `^Retitled`0')
        self.page(staff.request(*self.clear_colors(staff, third)[1]), 200)
        self.assertEqual('Squire Retitled`0', self.name_of(third))
        # A moderator clearing their own: the page they see has it at once.
        mine = self.hero('OwnColor', 500, superuser=SU_EDIT_COMMENTS)
        self.paint(mine, '^')
        self.page(mine.request(*self.clear_colors(mine, mine)[1]), 200)
        self.assertEqual('Page OwnColor`0', self.name_of(mine))
        self.assertEqual((PAGE, OFFER), colorrow(self.lodge(mine))[:2])

    def test_a_colored_name_and_the_other_names_in_one_list(self):
        staff = self.hero('BothStaff', 0, superuser=SU_EDIT_COMMENTS)
        me = self.hero('Both', 500)
        self.named(me, 'Widowmaker', 'weapon')
        self.paint(me, '^')
        self.assertEqual([('Page Both', 'Name colors', 'Both'), ('Page Both', 'Weapon', 'Widowmaker')], self.staff_names(self.get(staff, NAMES)))
        self.page(staff.request(*self.clear_colors(staff, me)[1]), 200)
        self.assertEqual([('Page Both', 'Weapon', 'Widowmaker')], self.staff_names(self.get(staff, NAMES)))
        self.assertIsNotNone(self.query("SELECT value FROM module_userprefs WHERE modulename='lodgebook' AND setting='namedat' AND userid=?", [me.acctid]) or None)

    # The three sentences ----------------------------------------------------------------------------------------------

    def test_a_name_bought_for_a_thing_not_had_says_next(self):
        for thing, title in (('weapon', 'Weapon'), ('armor', 'Armor'), ('mount', 'Mount')):
            with self.subTest(thing):
                bare = self.member('Next' + thing, weapon='Fists', weapondmg=0, weaponvalue=0, armor='T-Shirt', armordef=0, armorvalue=0, hashorse=0)
                page = self.get(bare, BOOK + 'name&thing=' + thing, shop.TITLES[thing])
                address, token = re.search(r'<form id="rz-nameform" method="POST" action="([^"]+)">.*?name="csrf_token" value="([^"]+)"', page, re.S).groups()
                shown = self.page(bare.request(html.unescape(address), {'csrf_token': token, 'name': 'Biscuit'}), 200)
                body = self.page(bare.request(*self.form(shown, BOOK + 'buy&thing=' + thing, name='Biscuit')), 200, LODGE)
                self.assertEqual(f'Your Next {title} Will Be Biscuit', answer(body)[0])

    def test_the_mail_about_a_cleared_name_says_the_shops_name_is_back_only_where_something_carried_it(self):
        staff = self.hero('CarryStaff', 0, superuser=SU_EDIT_COMMENTS)
        for login, thing, carried in (('Carried', 'weapon', True), ('Waiting', 'weapon', False), ('CarriedArmor', 'armor', True), ('WaitingArmor', 'armor', False)):
            with self.subTest(login):
                me = self.member(login)
                self.named(me, 'Widowmaker', thing)
                if not carried:
                    self.put(me.acctid, **{thing: 'Frostbrand'})
                address = f'{BOOK}clear&thing={thing}&userid={me.acctid}&admin=true'
                body = self.page(staff.request(*self.clears(self.get(staff, NAMES), address)), 200, 'Lodge Names')
                found = re.search(r'<form action="([^"]+)" method=\'POST\' class=\'rz-askbar\'>(.*?)</form>', body, re.S)
                self.page(staff.request(address, {**dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', found[2])), 'confirmed': '1'}), 200)
                letter = self.letters(me.acctid)[0]
                self.assertEqual(carried, f"and your {thing} has the shop's name again" in letter, letter)
                self.assertIn("The points you paid don't come back, and another name costs the first price.", letter)
                self.assertEqual(carried, self.row(me)[thing] != 'Frostbrand' and self.row(me)[thing] != 'Widowmaker')


if __name__ == '__main__':
    unittest.main()
