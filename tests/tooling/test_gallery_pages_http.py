"""Thornquill's Gallery's pages (maintenance task 67; docs/UI-DESIGN-SPEC.md, "The gallery", "The wall" and "The rolls"),
played over HTTP as a player plays them.

- The front page: the face the player shows, how many portraits are theirs, the two ways in and the story whole.
- The wall: the list of walls, the frames and the empty outlines, which say nothing of what is not beaten; each price
  against the purse.
- A portrait and a title bought: every try to pay twice, pay less or buy what the page did not offer.
- Motto and links, a page of its own here until maintenance task 98 and a part of Edit Your Page since (bio.php?op=edit,
  docs/UI-DESIGN-SPEC.md): each check that refuses, under its own box with what was typed still in it; where the old page's
  addresses lead.
- Leaving: Odile's line over the village's map, once; the button on the player's own page; the staff's link, with the gallery on and off.
- A host's own older template and the safe frame.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. A module of this file's stands for a
host's event in the village.
"""
import html
import json
import re
import threading
import unittest
import urllib.parse

import test_fight_page_http as fights
import test_travel_lodge_pages_http as travel
import test_village_page_http as village

ROOT = fights.ROOT
said, plain = fights.said, fights.plain
answer, lead, menu, wayout = travel.answer, travel.lead, travel.menu, travel.wayout
FIXTURE = 'resurrectiongalleryfixture'
GALLERY = 'runmodule.php?module=gallery'
WALL, ROLLS = GALLERY + '&op=wall', GALLERY + '&op=rolls'
PAINT, PROCLAIM = GALLERY + '&op=paint', GALLERY + '&op=proclaim'
PROFILE, SAVE = GALLERY + '&op=profile', GALLERY + '&op=saveprofile'
EDIT = 'bio.php?op=edit'
LEAVE = GALLERY + '&op=leave'
TITLE = "Thornquill's Gallery"
SU_EDIT_COMMENTS, SU_MANAGE_MODULES = 16, 65536
# What the game's small page says of an old or used form.
EXPIRED = 'That action has expired. Nothing was changed.'
MINUS = '\u2212'
KIT = json.loads((ROOT / 'assets/portraits/creature/kit.json').read_text())
LEVEL8 = sorted((key for key, entry in KIT['creature'].items() if entry['level'] == 8), key=int)
MASTERS = sorted(KIT['master'], key=lambda key: (KIT['master'][key]['level'], int(key)))
ALL_PORTRAITS = len(KIT['creature']) + len(KIT['master']) + 5
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'Gallery Fixture','version'=>'1','author'=>'Tests','category'=>'Tests'];}
function NAME_dohook($hook,$args){return $args;}
function NAME_runevent($type,$link){
	global $session;
	if (getsetting('fx_gallery_event', '') === 'stays' && httpget('op') !== 'on') {
		$session['user']['specialinc'] = 'module:NAME';
		output("`2A goat will not move.`0`n");
		addnav('Go on', $link . 'op=on');
		return;
	}
	output("`2A goat eats your map and leaves.`0`n");
}
function NAME_run(){}
"""
# 1.1.2 has no gallery: these are the module's own lines, which every page of it still says.
STORY = ["A small bell above the door gives a polite cough as you step into Thornquill's Gallery.",
         'Portraits crowd every wall: a Small Purple Mouse in a gilt frame far too grand for it, Four and Twenty Blackbirds who clearly refused to sit still, and Mireraband, looking faintly embarrassed to be hung at all.',
         'In the place of honor, a velvet curtain hangs over something very large, and very green.',
         'Odile Thornquill looks up from her easel.',
         "Her smock wears every color the forest has, her spectacles are pushed up into hair that's mostly silver and partly blue, and a herald's tabard shows under the paint, as if she'd dressed for two jobs and kept both.",
         '"Sit, sit," she says, already squinting at your jaw.', '"A likeness for the wall, or a name for the rolls?"']
WALLS = "Odile waves a brush at the walls. \"Everything you've beaten, I can paint. Everything you haven't, I won't. I don't paint from rumor.\""
PURSE = "Odile looks at your purse, then at you, then back at the purse. \"Paint costs, friend. Come back when that's heavier.\""
UNBEATEN = "\"Haven't seen you best one of those,\" Odile says, tapping an empty frame. \"Bring me the deed, and I'll bring the paint.\""
CURTAIN = "Odile's hand settles on the curtain and stays there. \"Not that one. Not yet.\""
DRAWN = ("Odile draws back the velvet curtain. The Green Dragon glares out of the largest frame in town, every scale picked out in green and gold. "
         "\"Only for those who've seen it close,\" she says. \"%s gold. I had to imagine the breath.\"")
ROLLSTORY = ("Odile unrolls a long scroll across the counter. Every title you've ever earned is written there in a careful hand. \"The rolls remember what you've done,\" she says. "
             "\"The town forgets. For %s gold I'll read one out at the gate, and it's yours again until the dragon next sees you.\"")
NOROLLS = "\"Nothing on the rolls yet but what you're already called,\" Odile says, not unkindly. \"Go and see the dragon. Come back with a story.\""
STAFFNAME = "\"The staff have written your name in their own hand,\" Odile says. \"I won't write over it.\""
FAREWELL = 'As you leave, Odile is already sketching your jaw from memory, and getting it slightly wrong.'


def words(markup):
    """A piece of the page as a reader has it: its tags out, one space between words."""
    return plain(re.sub(r'<br\s*/?>', ' ', markup))


def stories(body):
    return [words(found) for found in re.findall(r'<div class="rz-shop-story">(.*?)</div>', body, re.S)]


def choices(body):
    """The wall's list: (value, words) and the value chosen."""
    listed = re.search(r'<select id="rz-wall" name="group">(.*?)</select>', body, re.S)[1]
    found = [(value, plain(text), bool(chosen)) for value, chosen, text in re.findall(r'<option value="([^"]*)"( selected)?>(.*?)</option>', listed, re.S)]
    return [(value, text) for value, text, _ in found], [value for value, _, chosen in found if chosen]


def frames(part):
    """Each frame: (name, what stands at its end, the picture's file, whether it is the one shown)."""
    found = []
    for on, picture, name, end in re.findall(r'<li class="rz-frame-card( rz-frame-on)?">(<img[^>]*>|<span class="rz-frame-blank"></span>)<b>(.*?)</b>(.*?)</li>', part, re.S):
        src = re.search(r' src="([^"?]+)', picture)
        if src:
            assert ' alt="" width="200" height="240" loading="lazy">' in picture, picture
        label = re.search(r'aria-label="([^"]*)"', end)
        found.append((plain(name), plain(re.sub(r'</(?:span|b)>', ' ', re.sub(r'<input[^>]*>', '', end))), src[1] if src else None, bool(on), html.unescape(label[1]) if label else None))
    return found


def walls(body):
    """The wall's groups: (heading, its frames, how many outlines follow it)."""
    main = body[body.index('<h1'):body.index('</main>')]
    found = []
    parts = re.split(r'<h2 class="rz-wares-head">(.*?)</h2>', main, flags=re.S)
    for heading, part in zip(parts[1::2], parts[2::2]):
        heading = plain(heading)
        outlines = re.search(r'<ul class="rz-outlines" aria-hidden="true">((?:<li></li>)*)</ul>', part)
        if heading.endswith('More to Beat'):
            count = 0 if outlines is None else outlines[1].count('<li></li>')
            assert heading == f'{count} More to Beat', (heading, count)
            found[-1] = (*found[-1][:2], count)
        else:
            found.append((heading, frames(part), 0))
    return found


def face(body):
    """The front page's face: (what is said of it, the count's line, the picture's file)."""
    block = re.search(r'<div class="rz-master rz-face">(.*?)</div></div>', body, re.S)[1]
    assert '<h2>The Face You Show</h2>' in block, block
    return (plain(re.search(r'<p class="rz-master-need">(.*?)</p>', block, re.S)[1]), plain(re.search(r'<p class="rz-hint">(.*?)</p>', block, re.S)[1]),
            re.search(r'<img class="rz-master-portrait" src="([^"?]+)', block)[1])


def doors(body):
    """The front page's two ways: (words, address, key, gold)."""
    block = re.search(r'<div class="rz-face-ways">(.*?)</div></div>', body, re.S)[1]
    found = []
    for classes, address, rest, inner in re.findall(r'<a class="([^"]*)" href="([^"]+)"([^>]*)>(.*?)</a>', block, re.S):
        key = re.search(r'accesskey="(.)"', rest)
        label = plain(re.sub(r'</b>', ' ', re.sub(r'<span class="rz-key"[^>]*>[^<]*</span>', '', inner)))
        found.append((label, html.unescape(address), key[1] if key else '', 'rz-button-primary' in classes))
    return found


def rolls(body):
    """The rolls' rows: (title, line, what stands at the end, its titleid or None)."""
    found = []
    for classes, title, line, side in re.findall(r'<li class="(rz-ware[^"]*)"><div class="rz-ware-text"><b>(.*?)</b><p>(.*?)</p></div>(.*?)</li>', body, re.S):
        value = re.search(r'name="titleid" value="(\d+)"', side)
        found.append((plain(title), plain(line), plain(re.sub(r'</(?:span|b)>', ' ', re.sub(r'<input[^>]*>', '', side))), None if value is None else value[1]))
        assert ('rz-ware-far' in classes) == (value is None), side
    return found


def motto(body):
    """Edit Your Page, as far as it was the gallery's: each box's (value, invalid, described), each reason by its id, the form's address."""
    form = re.search(r"(?s)<form class='rz-editpage' method='POST' action='([^']+)'>(.*?)</form>", body)
    boxes = {}
    for attributes in re.findall(r"<input class='input' type='text'([^>]*)>", '' if form is None else form[2]):
        name = re.search(r" name='([^']+)'", attributes)[1]
        described = re.search(r"aria-describedby='([^']*)'", attributes)
        boxes[name] = (html.unescape(re.search(r" value='([^']*)'", attributes)[1]), "aria-invalid='true'" in attributes, described[1].split() if described else [])
    reasons = [(found, plain(text)) for found, text in re.findall(r"(?s)<p class='rz-bet-why' id='([^']+)'>(.*?)</p>", body)]
    return {'action': None if form is None else html.unescape(form[1]), 'boxes': boxes, 'reasons': reasons,
            'help': {name: plain(found) for name, found in re.findall(r"(?s)<p class='rz-help' id='([^']*)'>(.*?)</p>", body)},
            'blocked': [plain(found) for found in re.findall(r"(?s)<p class='rz-blocked'>(.*?)</p>", body)],
            'note': [plain(found) for found in re.findall(r"(?s)<div class='rz-boardline' role='status'><span>(.*?)</span>", body)]}


class GalleryPagesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'page', 'show', 'form', 'actions',
                  'everything', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    template = village.VillagePageHttpTests.__dict__['template']
    for _name in ('get', 'allowed', 'together', 'send', 'pref', 'logs'):
        locals()[_name] = travel.TravelLodgePagesHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.host = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.host.open('x') as out:
            out.write(MODULE.replace('NAME', FIXTURE))
        cls.query('INSERT INTO modules (modulename,active,version) VALUES (?,1,?)', [FIXTURE, '1'])
        cls.clockrows = cls.query("SELECT setting,value FROM settings WHERE setting IN ('game_epoch','gameoffsetseconds')")

    @classmethod
    def tearDownClass(cls):
        try:
            cls.host.unlink()
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('UPDATE modules SET active=1 WHERE modulename IN (?,?)', ['gallery', FIXTURE])
        self.setting('villagename', 'Degolburg')
        self.setting('villagechance', 0)
        self.setting('fx_gallery_event', '')
        self.prices()

    def tearDown(self):
        for row in self.clockrows:
            self.setting(row['setting'], row['value'])
        self.query("DELETE FROM settings WHERE setting='fx_gallery_event'")
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def prices(self, **settings):
        for name, value in {'titleprice': 5000, 'levelprice': 100, 'raceprice': 1000, 'dragonprice': 50000, **settings}.items():
            self.query("INSERT INTO module_settings (modulename,setting,value) VALUES ('gallery',?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)", [name, str(value)])

    def hero(self, login, **fields):
        """The drawings' player: a level 8 Human with 1,457 gold, no title before their name unless one is given."""
        values = dict(level=8, hitpoints=73, maxhitpoints=96, gold=1457, gems=6, turns=60, name=login, title='', ctitle='', sex=0, dragonkills=0, race='Human')
        values.update(fields)
        # A dragon kill's points are spent, or every page would lead to the new day first.
        values['dragonpoints'] = self.serialized(['ff'] * values['dragonkills'])
        return self.player(login, **values)

    def beaten(self, client, *creatures, masters=()):
        for number in creatures:
            self.pref(client, 'gallery', f'u:c:{number}', 1)
        for number in masters:
            self.pref(client, 'gallery', f'u:m:{number}', 1)

    def owns(self, client, *keys, shown=None):
        for key in keys:
            self.pref(client, 'gallery', 'o:' + key, 1)
        if shown is not None:
            self.pref(client, 'gallery', 'shown', shown)

    def kept(self, client):
        return {row['setting']: row['value'] for row in self.query("SELECT setting,value FROM module_userprefs WHERE modulename='gallery' AND userid=?", [client.acctid])}

    def state(self, client):
        row = self.row(client)
        return {key: row[key] for key in ('gold', 'gems', 'title', 'ctitle', 'name')}, self.kept(client), self.logs(client)

    def front(self, client):
        return self.get(client, GALLERY, TITLE)

    def wall(self, client, group=None, status=200):
        return self.get(client, WALL if group is None else WALL + '&group=' + group, 'The Wall' if status == 200 else None, status)

    def choose(self, client, value, body=None):
        """The list's button: the form that changes nothing."""
        body = body if body is not None else self.wall(client)
        action = re.search(r'<form method="POST" action="([^"]+)" class="rz-find rz-wallpick">', body)[1]
        return self.page(client.request(html.unescape(action), {'group': value}), 200, 'The Wall')

    def buy(self, client, body, key, status=200):
        """A frame's button: (the request, the page it gives)."""
        request = self.form(body, PAINT, portrait=key)
        return request, self.page(client.request(*request), status, 'The Wall' if status == 200 else None)

    def read_out(self, client, body, titleid, status=200):
        request = self.form(body, PROCLAIM, titleid=str(titleid))
        return request, self.page(client.request(*request), status, 'The Rolls' if status == 200 else None)

    def refuses(self, client, request, status, *lines):
        """This request changes nothing of the player's, and says so. The state is read after the last page opened."""
        before = self.state(client)
        self.allow(client.acctid, request[0])
        body = self.page(client.request(*request), status)
        self.assertEqual(before, self.state(client))
        for line in lines:
            self.assertIn(line, said(body))
        return body

    def frameless(self, body):
        """No menu and no nav of the gallery's: the way out beside the title is the page's only one."""
        self.assertEqual([], menu(body))
        self.assertNotIn('<nav class="rz-nav"', body)

    def titles(self, sex=0):
        column = 'female' if sex else 'male'
        rows = self.query(f'SELECT titleid,dk,{column} AS title FROM titles ORDER BY dk,titleid')
        return {int(row['dk']): (row['titleid'], row['title']) for row in reversed(rows)}

    # The gallery ----------------------------------------------------------------------------------------------------

    def test_the_front_page(self):
        me = self.hero('Front')
        body = self.front(me)
        self.assertEqual(('Your own. It stands beside your name wherever you talk, fight or make a list.', f'You own 1 of {ALL_PORTRAITS} portraits.', 'assets/portraits/race/human.svg'), face(body))
        self.assertEqual(307, ALL_PORTRAITS)
        self.assertEqual([('Choose a Portrait Anyone you have beaten', WALL, 'W', True), ('Choose a Title None to take back yet', ROLLS, 'R', False)], doors(body))
        story = stories(body)
        self.assertEqual(1, len(story))
        for line in STORY:
            self.assertIn(line, story[0])
        # Odile's name keeps its color; the gallery's name stands in the text color, and the title is not said twice.
        self.assertIn("<span class='colLtYellow'>Odile Thornquill</span>", body)
        self.assertNotIn(">Thornquill's Gallery</span>", body)
        self.assertEqual(2, said(body).count("Thornquill's Gallery"), 'the title, and the story')
        self.assertEqual('Degolburg', wayout(body))
        self.assertRegex(body, r'<a class="rz-wayout" href="runmodule\.php\?module=gallery&amp;op=leave[^"]*" accesskey="V"')
        self.frameless(body)
        self.assertIn('assets/scenes/gallery.svg', body)

    def test_each_kind_of_face_and_how_many_are_theirs(self):
        creature, name = LEVEL8[-2], KIT['creature'][LEVEL8[-2]]['name']
        cases = [('r:elf', 'Elf', 'assets/portraits/race/elf.svg', {}),
                 ('c:' + creature, name, f'assets/portraits/creature/{creature}.svg', {}),
                 ('m:3', KIT['master']['3']['name'], 'assets/portraits/master/3.svg', {}),
                 ('d', 'The Green Dragon', 'assets/portraits/creature/green-dragon.svg', {'dragonkills': 2})]
        for number, (key, name, picture, fields) in enumerate(cases):
            with self.subTest(key):
                me = self.hero(f'Face{number}', **fields)
                self.owns(me, key, shown=key)
                said_of, count, src = face(self.front(me))
                self.assertEqual(f'{name}. It stands beside your name wherever you talk, fight or make a list.', said_of)
                self.assertEqual(f'You own 2 of {ALL_PORTRAITS} portraits.', count)
                self.assertEqual(picture, src)
        # Several, and their own race recorded once is counted once.
        me = self.hero('FaceMany')
        self.owns(me, 'r:elf', 'r:human', 'c:' + LEVEL8[0], shown='r:human')
        self.assertEqual(('Your own. It stands beside your name wherever you talk, fight or make a list.', f'You own 3 of {ALL_PORTRAITS} portraits.', 'assets/portraits/race/human.svg'), face(self.front(me)))
        # Shown but not owned (a staff edit): their own.
        self.pref(me, 'gallery', 'shown', 'r:dwarf')
        self.assertTrue(face(self.front(me))[0].startswith('Your own. '))
        # A race without a portrait, and none yet: the unknown face, and none of their own to count.
        for number, race in enumerate(('Orc', 'Horrible Gelatinous Blob', '')):
            with self.subTest(race):
                # Signed in with a race and then without: a player with none is sent to choose one by every other page.
                other = self.hero(f'FaceNone{number}')
                self.put(other.acctid, race=race)
                said_of, count, src = face(self.front(other))
                self.assertEqual(('Your own. It stands beside your name wherever you talk, fight or make a list.', f'You own 0 of {ALL_PORTRAITS} portraits.', 'assets/portraits/race/unknown.svg'), (said_of, count, src))
                body = self.wall(other)
                self.assertEqual(['Buy 1,000 gold'] * 4, [frame[1] for frame in walls(body)[0][1]])

    def test_the_title_button_says_what_the_rolls_have(self):
        self.prices(titleprice=12345)
        me = self.hero('Doors', dragonkills=2, title='Squire', name='Squire Rowan')
        self.assertEqual(('Choose a Title 12,345 gold', ROLLS, 'R', False), doors(self.front(me))[1])
        for login, fields in (('DoorsNew', {}), ('DoorsStaff', {'dragonkills': 3, 'ctitle': 'Keeper', 'name': 'Keeper Rowan'})):
            with self.subTest(login):
                self.assertEqual('Choose a Title None to take back yet', doors(self.front(self.hero(login, **fields)))[1][0])

    def test_a_dead_player_has_the_shades_for_a_way_out(self):
        me = self.hero('Ghost', alive=0, hitpoints=0, lastnewday=self.today)
        self.assertEqual('The Shades', wayout(self.front(me)))
        self.allow(me.acctid, LEAVE)
        status, headers, _ = me.request(LEAVE)
        self.assertEqual((302, 'shades.php'), (status, headers['Location']))

    # The wall ---------------------------------------------------------------------------------------------------------

    def test_the_walls_first_page(self):
        me = self.hero('WallOne')
        self.beaten(me, '304', '62')
        body = self.wall(me)
        listed, chosen = choices(body)
        self.assertEqual([('', 'Races and Level 8'), ('masters', 'Masters, 7 of 14')] + [(f'level{n}', f'Level {n} Creatures, {2 if n == 8 else 0} of {sum(1 for e in KIT["creature"].values() if e["level"] == n)}') for n in range(1, 19)]
                         + [('dragon', 'The Green Dragon')], listed)
        self.assertEqual([''], chosen)
        races, creatures = walls(body)
        self.assertEqual(('Races', 0), (races[0], races[2]))
        self.assertEqual([('Human', 'On your wall', 'assets/portraits/race/human.svg', True, None),
                          ('Elf', 'Buy 1,000 gold', 'assets/portraits/race/elf.svg', False, 'Buy Elf, 1,000 gold'),
                          ('Dwarf', 'Buy 1,000 gold', 'assets/portraits/race/dwarf.svg', False, 'Buy Dwarf, 1,000 gold'),
                          ('Troll', 'Buy 1,000 gold', 'assets/portraits/race/troll.svg', False, 'Buy Troll, 1,000 gold')], races[1])
        self.assertEqual(('Level 8 Creatures', 22), (creatures[0], creatures[2]))
        self.assertEqual([('Steam Elemental', '6,400 gold 4,943 short', 'assets/portraits/creature/62.svg', False, None),
                          ('Ettin Warrior', '6,400 gold 4,943 short', 'assets/portraits/creature/304.svg', False, None)], creatures[1])
        self.assertEqual([UNBEATEN, ' '.join([WALLS, PURSE])], stories(body))
        self.assertLess(body.index('rz-outlines'), body.index('seen you best one of those'))
        self.assertNotIn('Ask about it', body)
        self.assertEqual('Gallery', wayout(body))
        self.frameless(body)
        self.assertEqual(1, len(set(re.findall(r'name="action_token" value="([^"]+)"', body))), 'one token for the page')

    def test_nothing_on_the_page_says_what_is_not_beaten(self):
        me = self.hero('WallHidden', gold=100000)
        self.beaten(me, LEVEL8[0], masters=['2'])
        for group in ('', 'level8', 'level1', 'masters'):
            with self.subTest(group=group):
                body = self.choose(me, group)
                if group in ('', 'level8'):
                    hidden = [('c', number, KIT['creature'][number]['name']) for number in LEVEL8[1:]]
                elif group == 'level1':
                    hidden = [('c', number, entry['name']) for number, entry in KIT['creature'].items() if entry['level'] == 1]
                else:
                    hidden = [('m', number, KIT['master'][number]['name']) for number in MASTERS if int(number) > 2 and KIT['master'][number]['level'] >= 8]
                self.assertGreater(len(hidden), 5)
                for kind, number, name in hidden:
                    folder = 'creature' if kind == 'c' else 'master'
                    self.assertNotIn(name, html.unescape(body), name)
                    self.assertNotIn(f'value="{kind}:{number}"', body)
                    self.assertNotIn(f'portraits/{folder}/{number}.svg', body)

    def test_the_bat_god_is_named_as_the_graveyard_names_him(self):
        """With the space after his comma (maintenance task 89 in the game, 89b on the wall)."""
        me = self.hero('WallBat')
        self.beaten(me, '221')
        named = self.query('SELECT creaturename FROM creatures WHERE creatureid=221')[0]['creaturename']
        self.assertEqual(('Vampirus, the Bat God', [('Vampirus, the Bat God', 'assets/portraits/creature/221.svg')]),
                         (named, [(frame[0], frame[2]) for frame in walls(self.choose(me, 'level16'))[0][1]]))

    def test_none_some_and_all_beaten(self):
        level1 = [number for number, entry in KIT['creature'].items() if entry['level'] == 1]
        me = self.hero('WallNone', level=1)
        heading, shown, more = walls(self.choose(me, 'level1'))[0]
        self.assertEqual(('Level 1 Creatures', [], len(level1)), (heading, shown, more))
        self.beaten(me, *level1[:-1])
        body = self.choose(me, 'level1')
        self.assertEqual((len(level1) - 1, 1), (len(walls(body)[0][1]), walls(body)[0][2]))
        self.assertIn('1 More to Beat', said(body))
        self.beaten(me, level1[-1])
        body = self.choose(me, 'level1')
        self.assertEqual((len(level1), 0), (len(walls(body)[0][1]), walls(body)[0][2]))
        self.assertNotIn('More to Beat', body)
        self.assertNotIn(UNBEATEN, said(body))
        self.assertIn(('level1', f'Level 1 Creatures, {len(level1)} of {len(level1)}'), choices(body)[0])
        # Masters: below a master's level with no kill, locked; at level 1 all fourteen; after a dragon kill every one.
        heading, shown, more = walls(self.choose(me, 'masters'))[0]
        self.assertEqual(('Masters', [], 14), (heading, shown, more))
        self.put(me.acctid, dragonkills=1, dragonpoints=self.serialized(['ff']))
        body = self.choose(me, 'masters')
        self.assertEqual([KIT['master'][number]['name'] for number in MASTERS], [frame[0] for frame in walls(body)[0][1]])
        self.assertIn(('masters', 'Masters, 14 of 14'), choices(body)[0])

    def test_yours_once_a_second_portrait_is_theirs(self):
        me = self.hero('WallYours')
        self.assertNotIn('yours', [value for value, _ in choices(self.wall(me))[0]])
        body = self.choose(me, 'yours')
        self.assertEqual([('Yours', [('Human', 'On your wall', 'assets/portraits/race/human.svg', True, None)], 0)], walls(body))
        self.beaten(me, '304')
        self.owns(me, 'c:304', shown='c:304')
        body = self.choose(me, 'yours')
        listed, chosen = choices(body)
        self.assertEqual(('yours', 'Yours'), listed[1])
        self.assertEqual(['yours'], chosen)
        self.assertEqual([('Human', 'Show This', 'assets/portraits/race/human.svg', False, 'Show This: Human'), ('Ettin Warrior', 'On your wall', 'assets/portraits/creature/304.svg', True, None)],
                         walls(body)[0][1])
        # Several: the races, then masters, creatures and the Green Dragon; one bought but no longer unlocked is not there.
        self.put(me.acctid, dragonkills=1, dragonpoints=self.serialized(['ff']))
        self.owns(me, 'r:troll', 'm:1', 'd', 'c:62')
        body = self.choose(me, 'yours')
        self.assertEqual(['Human', 'Troll', 'Mireraband', 'Ettin Warrior', 'The Green Dragon'], [frame[0] for frame in walls(body)[0][1]])

    def test_each_price_against_the_purse(self):
        for number, (group, key, price) in enumerate((('', 'r:elf', 1000), ('level8', 'c:304', 6400), ('masters', 'm:8', 6400), ('dragon', 'd', 50000))):
            with self.subTest(key):
                me = self.hero(f'Purse{number}', level=9, dragonkills=1 if key == 'd' else 0, gold=price)
                self.beaten(me, '304', masters=['8'])
                body = self.choose(me, group)
                frame = self.frame(body, key)
                self.assertTrue(frame[1].startswith(f'Buy {price:,} gold'), frame)
                self.form(body, PAINT, portrait=key)
                for gold, short in ((price - 1, 1), (0, price)):
                    self.put(me.acctid, gold=gold)
                    body = self.choose(me, group)
                    self.assertEqual(f'{price:,} gold {short:,} short', self.frame(body, key)[1])
                    self.assertFalse([found for found in re.findall(r'name="portrait" value="([^"]+)"', body) if found == key])
                    self.assertIn(PURSE, stories(body)[-1])

    def frame(self, body, key):
        """The frame of this key on the page, by its picture."""
        kind, number = key.split(':') if ':' in key else (key, '')
        file = {'r': f'race/{number}.svg', 'c': f'creature/{number}.svg', 'm': f'master/{number}.svg', 'd': 'creature/green-dragon.svg'}[kind]
        found = [frame for _, group, _ in walls(body) for frame in group if frame[2] == 'assets/portraits/' + file]
        self.assertEqual(1, len(found), (key, found))
        return found[0]

    def test_the_green_dragons_wall(self):
        me = self.hero('WallDragon', gold=60000)
        spent = self.serialized(['ff'])
        body = self.choose(me, 'dragon')
        self.assertEqual([('The Green Dragon', [], 0)], walls(body))
        self.assertEqual([CURTAIN, WALLS], stories(body))
        self.assertNotIn('name="portrait"', body)
        self.put(me.acctid, dragonkills=1, dragonpoints=spent)
        body = self.choose(me, 'dragon')
        self.assertEqual([('The Green Dragon', [('The Green Dragon', 'Buy 50,000 gold', 'assets/portraits/creature/green-dragon.svg', False, 'Buy The Green Dragon, 50,000 gold')], 0)], walls(body))
        self.assertEqual([DRAWN % '50,000', WALLS], stories(body))
        self.assertIn('<ul class="rz-frames rz-frames-one">', body)
        self.owns(me, 'd', shown='d')
        body = self.choose(me, 'dragon')
        self.assertEqual('On your wall', walls(body)[0][1][0][1])
        self.assertEqual([WALLS], stories(body))

    def test_the_address_of_a_group(self):
        me = self.hero('WallAddress')
        body = self.wall(me, 'masters')
        self.assertEqual(['masters'], choices(body)[1])
        self.assertEqual('Masters', walls(body)[0][0])
        body = self.wall(me, 'level3')
        self.assertEqual(['level3'], choices(body)[1])
        # 1.1.2 had no gallery; the races alone were the wall's own address until this task, and still are.
        body = self.wall(me, 'races')
        listed, chosen = choices(body)
        self.assertEqual((('races', 'Races'), ['races']), (listed[0], chosen))
        self.assertEqual(['Races'], [group[0] for group in walls(body)])
        for bad in ('goblins', 'level19', 'level0', '../x'):
            with self.subTest(bad):
                body = self.wall(me, bad, 400)
                self.assertIn("There is no such wall in Thornquill's Gallery. Nothing was changed.", said(body))
        self.allow(me.acctid, WALL)
        body = self.page(me.request(WALL, {'group': 'goblins'}), 400)
        self.assertIn("There is no such wall", said(body))
        # A level past the kit's, or below it, is the nearest wall.
        for level, shown in ((0, 1), (20, 18)):
            self.put(me.acctid, level=level)
            self.assertIn((f'', f'Races and Level {shown}'), choices(self.wall(me))[0])

    # A purchase -------------------------------------------------------------------------------------------------------

    def test_a_portrait_bought_shown_again_and_their_own(self):
        me = self.hero('Buyer')
        body = self.wall(me)
        _, body = self.buy(me, body, 'r:elf')
        self.assertEqual(({'gold': '457', 'gems': '6', 'title': '', 'ctitle': '', 'name': 'Buyer'}, {'o:r:elf': '1', 'shown': 'r:elf'},
                          ["spent 1000 gold on a portrait (r:elf) at Thornquill's Gallery."]), self.state(me))
        headline, lines, gains = answer(body)
        self.assertEqual(('Elf, Yours for Good', [('gold', MINUS + '1,000', 'gold')]), (headline, gains))
        self.assertEqual("Odile works fast, tongue between her teeth, and turns the canvas around. It's Elf, unmistakably, and somehow it looks a little like you too. \"Yours,\" she says. \"For good. Paint doesn't care about dragons.\"", lines)
        # The wall under it is as things are now: the new one shown, the old one to show.
        self.assertEqual(('Elf', 'On your wall', True), (self.frame(body, 'r:elf')[0], self.frame(body, 'r:elf')[1], self.frame(body, 'r:elf')[3]))
        self.assertEqual('Show This', self.frame(body, 'r:human')[1])
        self.assertIn('src="assets/portraits/race/elf.svg', body[body.index('</main>'):], 'the panel shows it')
        self.frameless(body)
        # Their own race again, free.
        _, body = self.buy(me, body, 'r:human')
        self.assertEqual(('Your Own Face Again', "\"Your own face is free,\" Odile says. \"I'd be a poor painter if I charged you for that.\"", []), answer(body))
        self.assertEqual({'o:r:elf': '1'}, {k: v for k, v in self.kept(me).items() if k != 'shown' or v})
        # An owned one, shown again.
        _, body = self.buy(me, body, 'r:elf')
        self.assertEqual(('Now Showing: Elf', "\"You've got that one already,\" Odile says. \"Hang it, wear it, show it off. I won't paint it twice.\"", []), answer(body))
        self.assertEqual(('457', 1), (self.row(me)['gold'], len(self.logs(me))))
        # Each group's purchase keeps the group.
        self.put(me.acctid, gold=7000)
        self.beaten(me, '304')
        body = self.choose(me, 'level8')
        request, body = self.buy(me, body, 'c:304')
        self.assertIn('&group=level8', request[0])
        self.assertEqual(['level8'], choices(body)[1])
        self.assertEqual('Ettin Warrior, Yours for Good', answer(body)[0])

    def test_the_green_dragon_is_named_mid_sentence(self):
        me = self.hero('BuyDragon', dragonkills=1, gold=50000)
        _, body = self.buy(me, self.choose(me, 'dragon'), 'd')
        headline, lines, gains = answer(body)
        self.assertEqual(('The Green Dragon, Yours for Good', [('gold', MINUS + '50,000', 'gold')]), (headline, gains))
        self.assertIn("It's the Green Dragon, unmistakably", lines)
        self.assertEqual('0', self.row(me)['gold'])

    def test_twice_at_once_and_sent_again_pay_once(self):
        me = self.hero('Twice', gold=5000)
        request = self.form(self.wall(me), PAINT, portrait='r:elf')
        first, late = self.together(me, request, request)
        self.assertEqual((200, 409), (first[0], late[0]))
        self.assertEqual(answer(first[2]), answer(late[2]))
        self.assertEqual(('4000', 1), (self.row(me)['gold'], len(self.logs(me))))
        self.refuses(me, request, 409, 'Elf, Yours for Good')
        # The same token with another frame's button: the page the first press gave, and nothing more.
        address, fields = request
        self.refuses(me, (address, {**fields, 'portrait': 'r:dwarf'}), 409, 'Elf, Yours for Good')
        # After another page, the old form is refused outright.
        self.get(me, 'news.php')
        self.refuses(me, request, 409, EXPIRED)

    def test_a_get_an_old_form_and_another_players(self):
        me = self.hero('Old', gold=5000)
        other = self.hero('Other', gold=5000)
        request = self.form(self.wall(me), PAINT, portrait='r:elf')
        # A GET of the press's address changes nothing.
        before = self.state(me)
        self.allow(me.acctid, request[0])
        self.assertEqual(403, me.request(request[0])[0])
        self.assertEqual(before, self.state(me))
        # Another player's form.
        self.wall(other)
        self.refuses(other, request, 403)
        self.assertEqual(({}, '5000'), (self.kept(other), self.row(other)['gold']))
        # A form older than the last drawn with other prices on it.
        self.choose(me, 'masters')
        self.refuses(me, request, 409, EXPIRED)

    def test_a_changed_price(self):
        me = self.hero('Priced', gold=5000)
        request = self.form(self.wall(me), PAINT, portrait='r:elf')
        self.prices(raceprice=1100)
        body = self.refuses(me, request, 409, 'The price is 1,100 gold now. Nothing was changed.')
        self.assertEqual('Return to the gallery', plain(re.search(r'<div class="rz-next"><a [^>]*>(.*?)</a>', body, re.S)[1]))
        request = self.form(self.wall(me), PAINT, portrait='r:elf')
        self.prices(raceprice=900)
        self.refuses(me, request, 409, 'The price is 900 gold now. Nothing was changed.')
        # A price that rose past the purse: the price first.
        request = self.form(self.wall(me), PAINT, portrait='r:elf')
        self.prices(raceprice=9000)
        self.refuses(me, request, 409, 'The price is 9,000 gold now. Nothing was changed.')

    def test_a_short_purse_and_a_portrait_not_unlocked_get_the_wall_and_her_line(self):
        me = self.hero('Short', gold=1000)
        request = self.form(self.wall(me), PAINT, portrait='r:elf')
        self.put(me.acctid, gold=999)
        before = self.state(me)
        body = self.page(me.request(*request), 200, 'The Wall')
        self.assertEqual(before, self.state(me))
        self.assertIn('rz-answer-lost', body)
        self.assertEqual(('Not Enough Gold', PURSE, []), answer(body))
        self.assertNotIn(PURSE, ' '.join(stories(body)))
        self.assertEqual('1,000 gold 1 short', self.frame(body, 'r:elf')[1])
        for key, group, line in (('m:8', '', UNBEATEN), ('c:' + LEVEL8[3], 'level8', UNBEATEN), ('d', 'dragon', CURTAIN)):
            with self.subTest(key):
                address, fields = self.any_form(me, group)
                before = self.state(me)
                body = self.page(me.request(address, {**fields, 'portrait': key}), 200, 'The Wall')
                self.assertEqual(before, self.state(me))
                self.assertIn('rz-answer-lost', body)
                self.assertEqual(line, answer(body)[1])
                self.assertNotIn(line, ' '.join(stories(body)))

    def any_form(self, client, group):
        """A form of the page of `group` (its token and fields), whatever button it came from: a portrait is put in by the test."""
        if group == 'dragon':
            self.put(client.acctid, dragonkills=1, gold=50000, dragonpoints=self.serialized(['ff']))
            body = self.choose(client, group)
            address, fields = self.form(body, PAINT, portrait='d')
            self.put(client.acctid, dragonkills=0, gold=999)
        else:
            self.put(client.acctid, gold=1000)
            body = self.choose(client, group) if group else self.wall(client)
            if group == 'level8':
                self.beaten(client, LEVEL8[0])
                self.put(client.acctid, gold=6400)
                body = self.choose(client, group)
                address, fields = self.form(body, PAINT, portrait='c:' + LEVEL8[0])
            else:
                address, fields = self.form(body, PAINT, portrait='r:elf')
        return address, fields

    def test_a_portrait_the_page_did_not_offer(self):
        me = self.hero('Unlisted', gold=100000)
        self.beaten(me, '1', '2')
        address, fields = self.form(self.wall(me), PAINT, portrait='r:elf')
        # Unlocked, but not on the page that gave the token; not on the wall at all.
        self.refuses(me, (address, {**fields, 'portrait': 'c:1'}), 409, EXPIRED)
        for bad in ('c:999', 'm:15', 'r:goblin', 'x', '', 'o:d', 'c:07'):
            with self.subTest(bad=bad):
                address, fields = self.form(self.wall(me), PAINT, portrait='r:elf')
                self.refuses(me, (address, {**fields, 'portrait': bad}), 409, 'There is no such portrait on the wall. Nothing was changed.')
        # A portrait the page offered only to show cannot be bought with that form.
        self.owns(me, 'r:dwarf')
        address, fields = self.form(self.wall(me), PAINT, portrait='r:dwarf')
        self.query("DELETE FROM module_userprefs WHERE modulename='gallery' AND userid=? AND setting='o:r:dwarf'", [me.acctid])
        self.refuses(me, (address, fields), 409, EXPIRED)

    def test_the_module_off_and_a_write_that_fails(self):
        me = self.hero('Broken', gold=429242)
        request = self.form(self.wall(me), PAINT, portrait='r:elf')
        self.query("UPDATE modules SET active=0 WHERE modulename='gallery'")
        body = self.refuses(me, request, 200, 'You are attempting to use a module which is no longer active')
        self.assertNotIn('rz-answer', body)
        self.query("UPDATE modules SET active=1 WHERE modulename='gallery'")
        request = self.form(self.wall(me), PAINT, portrait='r:elf')
        self.query('ALTER TABLE accounts ADD CONSTRAINT rz_mt67_gold CHECK (gold <> 428242)')
        try:
            self.refuses(me, request, 500, 'You did not buy a portrait. Nothing was changed.')
        finally:
            self.query('ALTER TABLE accounts DROP CONSTRAINT rz_mt67_gold')
        self.error_log.write_text('')
        # The same form again gets that answer again, as any form sent twice.
        self.refuses(me, request, 409, 'You did not buy a portrait. Nothing was changed.')
        _, body = self.buy(me, self.wall(me), 'r:elf')
        self.assertEqual('428242', self.row(me)['gold'])

    # The rolls --------------------------------------------------------------------------------------------------------

    def test_the_rolls(self):
        titles = self.titles()
        me = self.hero('Rolls', dragonkills=3, gold=6457, title=titles[3][1], name=titles[3][1] + ' Rolls')
        body = self.get(me, ROLLS, 'The Rolls')
        self.assertEqual('Take back a title you\'ve earned. It\'s yours until your next dragon kill.', lead(body))
        rows = rolls(body)
        self.assertEqual([(titles[n][1], line) for n, line in ((0, 'What you were called at the start'), (1, 'After 1 dragon kill'), (2, 'After 2 dragon kills'))], [row[:2] for row in rows])
        self.assertEqual(['Read It Out 5,000 gold'] * 3, [row[2] for row in rows])
        self.assertEqual([f"Read It Out {titles[0][1]}, 5,000 gold"], [html.unescape(found) for found in re.findall(r'aria-label="(Read It Out[^"]*)"', body)][:1])
        self.assertEqual([ROLLSTORY % '5,000'], stories(body))
        self.assertLess(body.index('rz-wares'), body.index('rz-shop-story'))
        self.assertEqual('Gallery', wayout(body))
        self.frameless(body)
        self.assertEqual(1, len(set(re.findall(r'name="action_token" value="([^"]+)"', body))))
        for gold, short in ((5000, None), (4999, '1 short'), (0, '5,000 short')):
            with self.subTest(gold=gold):
                self.put(me.acctid, gold=gold)
                rows = rolls(self.get(me, ROLLS))
                self.assertEqual(['Read It Out 5,000 gold' if short is None else f'5,000 gold {short}'] * 3, [row[2] for row in rows])

    def test_no_rolls_and_a_title_the_staff_wrote(self):
        for login, fields, line in (('NoRolls', {}, NOROLLS), ('StaffRolls', {'dragonkills': 3, 'ctitle': 'Keeper', 'name': 'Keeper Rowan'}, STAFFNAME)):
            with self.subTest(login):
                me = self.hero(login, **fields)
                body = self.get(me, ROLLS, 'The Rolls')
                self.assertEqual([line], stories(body))
                self.assertEqual(([], None), (rolls(body), lead(body)))
                self.assertNotIn('<form', body[body.index('<h1'):body.index('</main>')])

    def test_a_title_read_out_and_every_try_to_pay_twice(self):
        titles = self.titles()
        me = self.hero('Reader', dragonkills=3, gold=20000, title=titles[3][1], name=titles[3][1] + ' Reader')
        body = self.get(me, ROLLS)
        request = self.form(body, PROCLAIM, titleid=str(titles[1][0]))
        first, late = self.together(me, request, request)
        self.assertEqual((200, 409), (first[0], late[0]))
        self.assertEqual(answer(first[2]), answer(late[2]))
        row = self.row(me)
        self.assertEqual(('15000', titles[1][1], titles[1][1] + ' Reader`0'), (row['gold'], row['title'], row['name']))
        self.assertEqual(["spent 5000 gold on a title from the rolls at Thornquill's Gallery."], self.logs(me))
        headline, lines, gains = answer(first[2])
        self.assertEqual((f'You Are {titles[1][1]} Reader', [('gold', MINUS + '5,000', 'gold')]), (headline, gains))
        self.assertIn(f'"Hear ye," she announces to no one in particular. "{titles[1][1]} Reader."', lines)
        # Under it, the rolls as they are now: the one shown is gone and the one given up is back.
        self.assertEqual([titles[0][1], titles[2][1]], [row[0] for row in rolls(first[2])])
        self.assertIn('rz-shop-story', first[2])
        self.refuses(me, request, 409)
        self.get(me, 'news.php')
        self.refuses(me, request, 409, EXPIRED)

    def test_a_title_refused(self):
        titles = self.titles()
        me = self.hero('Refused', dragonkills=2, gold=20000, title=titles[1][1], name=titles[1][1] + ' Refused')
        body = self.get(me, ROLLS)
        address, fields = self.form(body, PROCLAIM, titleid=str(titles[0][0]))
        # A title not on the rolls, not a number, and one the page did not show.
        self.refuses(me, (address, {**fields, 'titleid': '999999'}), 409, 'You did not buy a title: that title is not on your rolls. Nothing was changed.')
        address, fields = self.form(self.get(me, ROLLS), PROCLAIM, titleid=str(titles[0][0]))
        self.refuses(me, (address, {**fields, 'titleid': 'x'}), 400, 'You did not buy a title: no such title. Nothing was changed.')
        address, fields = self.form(self.get(me, ROLLS), PROCLAIM, titleid=str(titles[0][0]))
        self.put(me.acctid, dragonkills=3, dragonpoints=self.serialized(['ff'] * 3))
        self.refuses(me, (address, {**fields, 'titleid': str(titles[2][0])}), 409, EXPIRED)
        self.put(me.acctid, dragonkills=2, dragonpoints=self.serialized(['ff'] * 2))
        # A changed price, a GET, another player's form, an old form.
        request = self.form(self.get(me, ROLLS), PROCLAIM, titleid=str(titles[0][0]))
        self.prices(titleprice=5100)
        self.refuses(me, request, 409, 'The price is 5,100 gold now. Nothing was changed.')
        request = self.form(self.get(me, ROLLS), PROCLAIM, titleid=str(titles[0][0]))
        before = self.state(me)
        self.allow(me.acctid, request[0])
        self.assertEqual(403, me.request(request[0])[0])
        self.assertEqual(before, self.state(me))
        other = self.hero('RefusedOther', dragonkills=2, gold=20000)
        self.get(other, ROLLS)
        self.refuses(other, request, 403)
        self.prices(titleprice=5000)
        self.get(me, ROLLS)
        self.refuses(me, request, 409, EXPIRED)
        # A staff title meanwhile: nothing sold, and the page says why.
        request = self.form(self.get(me, ROLLS), PROCLAIM, titleid=str(titles[0][0]))
        self.put(me.acctid, ctitle='Keeper')
        before = self.state(me)
        body = self.page(me.request(*request), 200, 'The Rolls')
        self.assertEqual(before, self.state(me))
        self.assertEqual([STAFFNAME], stories(body))
        self.assertIsNone(answer(body))
        # A short purse meanwhile.
        self.put(me.acctid, ctitle='', gold=5000)
        request = self.form(self.get(me, ROLLS), PROCLAIM, titleid=str(titles[0][0]))
        self.put(me.acctid, gold=4999)
        before = self.state(me)
        body = self.page(me.request(*request), 200, 'The Rolls')
        self.assertEqual(before, self.state(me))
        self.assertIn('rz-answer-lost', body)
        self.assertEqual(('Not Enough Gold', PURSE), answer(body)[:2])

    def test_a_title_write_that_fails_and_the_module_off(self):
        titles = self.titles()
        me = self.hero('Failed', dragonkills=2, gold=429242, title=titles[2][1], name=titles[2][1] + ' Failed')
        request = self.form(self.get(me, ROLLS), PROCLAIM, titleid=str(titles[0][0]))
        self.query("UPDATE modules SET active=0 WHERE modulename='gallery'")
        self.refuses(me, request, 200, 'no longer active')
        self.query("UPDATE modules SET active=1 WHERE modulename='gallery'")
        request = self.form(self.get(me, ROLLS), PROCLAIM, titleid=str(titles[0][0]))
        self.query('ALTER TABLE accounts ADD CONSTRAINT rz_mt67_gold CHECK (gold <> 424242)')
        try:
            self.refuses(me, request, 500, 'You did not buy a title. Nothing was changed.')
        finally:
            self.query('ALTER TABLE accounts DROP CONSTRAINT rz_mt67_gold')
        self.error_log.write_text('')

    def test_a_name_in_colors_keeps_its_letters_and_colors(self):
        titles = self.titles()
        colored = '`^Ro`@wan'
        me = self.hero('Colored', dragonkills=2, gold=10000, title=titles[2][1], name=f'{titles[2][1]} {colored}`0')
        _, body = self.read_out(me, self.get(me, ROLLS), titles[0][0])
        self.assertEqual(f'{titles[0][1]} {colored}`0', self.row(me)['name'])
        found = re.search(r'<section class="rz-answer" role="status"><h2>(.*?)</h2>(.*?)</section>', body, re.S)
        self.assertEqual(f'You Are {titles[0][1]} Rowan', found[1])
        self.assertIn("<span class='colLtYellow'>Ro</span><span class='colLtGreen'>wan</span>", found[2])

    # Motto and links, in Edit Your Page -----------------------------------------------------------------------------------

    def open_motto(self, client):
        return self.page(client.request(EDIT), 200, 'Edit Your Page')

    def tokens(self, body):
        """What the form sends by itself: its tokens, and what is picked."""
        form = re.search(r"(?s)<form class='rz-editpage'.*?</form>", body)[0]
        return {**dict(re.findall(r'<input type="hidden" name="(csrf_token|action_token)" value="([^"]*)"', form)), **dict(re.findall(r"<input type='radio' name='(\w+)' value='([^']*)' checked>", form))}

    def save(self, client, fields, status=200, body=None):
        """The form's own press, and the page it gives: the player's page once it is saved, else the form; a refused one is never kept by the browser."""
        body = body if body is not None else self.open_motto(client)
        answered = client.request(motto(body)['action'].split('#')[0], {**self.tokens(body), **fields})
        self.assertEqual('no-store', answered[1]['Cache-Control'])
        if status != 200:
            return self.page(answered, status, 'Edit Your Page')
        self.assertEqual((303, f'bio.php?char={client.acctid}#rz-feed-at'), (answered[0], answered[1]['Location']))
        return self.page(client.request(f'bio.php?char={client.acctid}'), 200)

    def profile(self, client):
        """What is stored of the player's page, without what is empty."""
        found = self.query('SELECT motto,mottoblocked,link1,link2,link3,link4,link5 FROM account_pages WHERE acctid=?', [client.acctid])
        return {name: value for name, value in found[0].items() if value not in ('', '0')} if found else {}

    def changed(self, client):
        return self.query('SELECT changed FROM account_pages WHERE acctid=?', [client.acctid])[0]['changed']

    def whole_state(self, client):
        return self.state(client), self.query('SELECT * FROM account_pages WHERE acctid=?', [client.acctid]), self.row(client)['bio']

    def put_page(self, client, **fields):
        self.query('INSERT INTO account_pages (acctid,' + ','.join(fields) + ') VALUES (?' + ',?' * len(fields) + ')', [client.acctid, *fields.values()])

    def test_the_motto_page(self):
        me = self.hero('Motto')
        body = self.open_motto(me)
        page = motto(body)
        self.assertEqual(EDIT + '#rz-page-why', page['action'])
        self.assertEqual(['motto', 'link1', 'link2', 'link3', 'link4', 'link5'], list(page['boxes']))
        self.assertEqual({'rz-page-motto-help': 'One line under your portrait. 60 letters at most.', 'rz-page-words-help': '255 letters at most.', 'rz-page-links-help': 'Up to five, each starting with https. They open at level 5.'}, page['help'])
        self.assertEqual(([], [], []), (page['reasons'], page['note'], page['blocked']))
        self.assertIn("<label for='rz-page-link3'><span class='rz-sr'>Link </span>3</label>", body)
        self.assertEqual('Your Page', wayout(body))
        self.assertRegex(body, r'<a class="rz-wayout" href="bio\.php\?char=%d"' % me.acctid)
        self.frameless(body)
        self.assertNotIn("class=\"rz-scene\"", body)
        self.assertIn("<button type='submit' class='button rz-button-primary rz-button-big' data-rz-once>Save</button>", body)
        fields = {'motto': '  Hunt at dusk. ', 'link1': 'https://example.com/?a=1&b=2', 'link2': '', 'link3': '', 'link4': '', 'link5': 'https://example.org'}
        body = self.save(me, fields, body=body)
        self.assertEqual(['Your page is saved.'], motto(body)['note'])
        page = motto(self.open_motto(me))
        self.assertEqual(('Hunt at dusk.', 'https://example.com/?a=1&b=2', 'https://example.org'), (page['boxes']['motto'][0], page['boxes']['link1'][0], page['boxes']['link5'][0]))
        self.assertEqual({'motto': 'Hunt at dusk.', 'link1': 'https://example.com/?a=1&b=2', 'link5': 'https://example.org'}, self.profile(me))
        # Saved again with nothing changed: the same, its time too.
        self.query("UPDATE account_pages SET changed='2020-01-02 03:04:05' WHERE acctid=?", [me.acctid])
        self.assertEqual(['Your page is saved.'], motto(self.save(me, fields))['note'])
        self.assertEqual('2020-01-02 03:04:05', self.changed(me))
        # The same form again, and one without the form token.
        token = self.tokens(self.open_motto(me))
        before = self.whole_state(me)
        self.assertEqual(303, me.request(EDIT, {**token, 'motto': 'Once'})[0])
        saved = self.whole_state(me)
        self.assertNotEqual(before, saved)
        self.assertEqual(409, me.request(EDIT, {**token, 'motto': 'Twice'})[0])
        self.assertEqual(403, me.request(EDIT, {'motto': 'No token', 'action_token': token['action_token']})[0])
        self.assertEqual(saved, self.whole_state(me))

    def test_the_old_pages_addresses_lead_to_edit_your_page(self):
        """Kept by a browser, or a form of the old page that was open: nothing is saved of it, and the page that was left is as it was."""
        me = self.hero('OldAddress')
        self.get(me, 'village.php')
        before = self.whole_state(me)
        for address, fields in ((PROFILE, None), (SAVE, None), (SAVE, {'motto': 'By the old form.', 'link1': 'https://example.com'})):
            self.allow(me.acctid, address)
            left = (self.row(me)['allowednavs'], self.row(me)['restorepage'])
            status, headers, _ = me.request(address, fields) if fields else me.request(address)
            self.assertEqual((303, EDIT), (status, headers['Location']))
            self.assertEqual((before, left), (self.whole_state(me), (self.row(me)['allowednavs'], self.row(me)['restorepage'])))

    def test_each_check_says_it_under_its_own_box(self):
        me = self.hero('Checks', level=8)
        kept = self.query("SELECT words FROM nastywords WHERE type='nasty'")[0]['words']
        self.query("UPDATE nastywords SET words='zyqqx' WHERE type='nasty'")
        self.addCleanup(self.query, "UPDATE nastywords SET words=? WHERE type='nasty'", [kept])
        self.put_page(me, motto='Kept', link1='https://example.com')
        long = 'https://example.com/' + 'a' * 200
        for field, typed, why in (('motto', 'a' * 61, 'Your motto is too long: 60 characters at most. Nothing was changed.'),
                                  ('motto', 'one\ttwo', 'Your motto cannot hold line breaks or control characters. Nothing was changed.'),
                                  ('motto', b'\xff', 'Your motto is not valid text. Nothing was changed.'),
                                  ('link1', 'http://example.com', 'Link 1 must start with https://. Nothing was changed.'),
                                  ('link2', 'https://exa mple.com', 'Link 2 cannot hold spaces or control characters. Nothing was changed.'),
                                  ('link3', 'https://user:pw@example.com', 'Link 3 cannot hold a user name or password. Nothing was changed.'),
                                  ('link4', 'https://localhost', 'Link 4 must have a host name with a dot in it. Nothing was changed.'),
                                  ('link5', long, 'Link 5 is longer than 200 characters. Nothing was changed.'),
                                  ('link1', 'nonsense', 'Link 1 is not a valid address. Nothing was changed.')):
            with self.subTest(field=field, typed=str(typed)[:30]):
                fields = {'motto': 'Typed `^still', 'link1': 'https://example.net', 'link2': '', 'link3': '', 'link4': '', 'link5': '', field: typed}
                before = self.whole_state(me)
                body = self.save(me, fields, 400)
                self.assertEqual(before, self.whole_state(me))
                page = motto(body)
                self.assertEqual([('rz-page-why', why)], page['reasons'])
                self.assertEqual((True, ['rz-page-why']), (page['boxes'][field][1], page['boxes'][field][2][:1]))
                self.assertEqual([False] * 5, [page['boxes'][name][1] for name in page['boxes'] if name != field])
                if isinstance(typed, str):
                    self.assertEqual(typed, page['boxes'][field][0])
                self.assertEqual('https://example.net' if field != 'link1' else typed, page['boxes']['link1'][0])
                self.assertEqual('Kept', self.profile(me)['motto'])
                self.assertEqual(EDIT + '#rz-page-why', page['action'])
                self.assertEqual([], page['note'])
        # A filtered address, and several wrong at once: each under its own box, the first with the address's id.
        body = self.save(me, {'motto': 'b' * 61, 'link1': 'https://zyqqx.example.com', 'link2': 'http://example.com', 'link3': '', 'link4': '', 'link5': ''}, 400)
        page = motto(body)
        self.assertEqual([('rz-page-why', 'Your motto is too long: 60 characters at most. Nothing was changed.'), ('rz-page-why-link1', 'Link 1 is not allowed. Nothing was changed.'),
                          ('rz-page-why-link2', 'Link 2 must start with https://. Nothing was changed.')], page['reasons'])
        self.assertEqual(['rz-page-why-link1', 'rz-page-links-help'], page['boxes']['link1'][2])
        # The refused page saves when put right, and a sign-in later leads to the page of the game that was left, not to the save.
        self.assertNotIn('bio.php', self.row(me)['restorepage'])
        body = self.save(me, {'motto': 'Right', 'link1': '', 'link2': '', 'link3': '', 'link4': '', 'link5': ''}, body=body)
        self.assertEqual(['Your page is saved.'], motto(body)['note'])
        self.assertEqual({'motto': 'Right'}, self.profile(me))

    def test_a_request_the_page_cannot_have_made(self):
        me = self.hero('Unread')
        token = self.tokens(self.open_motto(me))
        before = self.whole_state(me)
        page = self.page(me.request(EDIT, {**token, 'bio': 'x'}), 400)
        self.assertIn('That form holds something this page does not take. Nothing was changed.', said(page))
        self.assertEqual(before, self.whole_state(me))

    def test_a_blocked_motto_and_links_not_open_yet(self):
        me = self.hero('Blocked', level=8)
        self.put_page(me, motto='`iBlocked for inappropriate usage`i', mottoblocked=1)
        body = self.open_motto(me)
        page = motto(body)
        self.assertEqual(['Your motto has been blocked by the administrators, so you cannot change it.'], page['blocked'])
        self.assertNotIn('motto', page['boxes'])
        before = self.whole_state(me)
        body = self.save(me, {'motto': 'Again', 'link1': 'https://example.com'}, 409, body)
        self.assertEqual(before, self.whole_state(me))
        page = motto(body)
        self.assertEqual([('rz-page-why', 'You cannot modify your motto. It has been blocked by the administrators! Nothing was changed.')], page['reasons'])
        self.assertEqual('https://example.com', page['boxes']['link1'][0])
        # Below the level for links: the line in their place, and a link posted is refused with the motto kept.
        low = self.hero('Low', level=4)
        body = self.open_motto(low)
        page = motto(body)
        self.assertEqual(['Links open at level 5.'], page['blocked'])
        self.assertEqual(['motto'], list(page['boxes']))
        before = self.whole_state(low)
        body = self.save(low, {'motto': 'Soon', 'link1': 'https://example.com'}, 409, body)
        self.assertEqual(before, self.whole_state(low))
        page = motto(body)
        self.assertEqual(([('rz-page-why', 'Links open at level 5. Nothing was changed.')], 'Soon'), (page['reasons'], page['boxes']['motto'][0]))
        # A link that is wrong, below the level: the level is what stands in the way, whatever it holds.
        body = self.save(low, {'motto': 'Soon', 'link1': 'http://example.com'}, 409)
        self.assertEqual([('rz-page-why', 'Links open at level 5. Nothing was changed.')], motto(body)['reasons'])
        # Blocked and below the level: the rest of the page is there to be saved.
        self.put(me.acctid, level=4)
        body = self.open_motto(me)
        page = motto(body)
        self.assertEqual((2, {}), (len(page['blocked']), page['boxes']))
        self.save(me, {'banner': 'inn'}, body=body)
        self.assertEqual('inn', self.query('SELECT banner FROM account_pages WHERE acctid=?', [me.acctid])[0]['banner'])

    # Leaving ------------------------------------------------------------------------------------------------------------

    def leave(self, client):
        """The way out beside the title: a redirect to the village."""
        body = self.front(client)
        address = html.unescape(re.search(r'<a class="rz-wayout" href="([^"]+)"', body)[1])
        status, headers, _ = client.request(address)
        self.assertEqual((302, 'village.php'), (status, headers['Location']))

    def village_page(self, client, fresh=True):
        if fresh:
            self.allow(client.acctid, 'village.php')
        return self.page(client.request('village.php'), 200)

    def test_leaving_says_it_once_over_the_map(self):
        me = self.hero('Leaver')
        self.leave(me)
        body = self.page(me.request('village.php'), 200)
        self.assertEqual(1, body.count('rz-parting'))
        self.assertEqual(FAREWELL, words(re.search(r'<p class="rz-parting">(.*?)</p>', body, re.S)[1]))
        self.assertLess(body.index('rz-parting'), body.index('<nav class="rz-map"'))
        self.assertNotIn(FAREWELL, said(self.village_page(me)))
        self.assertNotIn(FAREWELL, said(self.village_page(me)))

    def test_something_else_first_drops_the_line(self):
        me = self.hero('Dropper')
        # Another page on the way.
        self.leave(me)
        self.get(me, 'news.php')
        self.assertNotIn(FAREWELL, said(self.village_page(me)))
        # An event that ends on the village's page, and one that waits.
        for stays in ('', 'stays'):
            with self.subTest(stays=stays):
                self.setting('fx_gallery_event', stays)
                self.leave(me)
                self.put(me.acctid, specialinc='module:' + FIXTURE)
                self.allow(me.acctid, 'village.php')
                body = self.page(me.request('village.php'), 200)
                self.assertIn('goat', body)
                self.assertNotIn(FAREWELL, said(body))
                self.put(me.acctid, specialinc='', specialmisc='')
                self.assertNotIn(FAREWELL, said(self.village_page(me)))
        # A new day.
        self.leave(me)
        self.put(me.acctid, lastnewday='2000-01-01')
        status, headers, _ = me.request('village.php')
        self.assertEqual((302, 'newday.php'), (status, headers['Location']))
        self.put(me.acctid, lastnewday=self.today)
        self.assertNotIn(FAREWELL, said(self.village_page(me)))
        # Death.
        self.leave(me)
        self.put(me.acctid, alive=0, hitpoints=0)
        status, headers, _ = me.request('village.php')
        self.assertEqual((302, 'shades.php'), (status, headers['Location']))
        self.put(me.acctid, alive=1, hitpoints=73)
        self.assertNotIn(FAREWELL, said(self.village_page(me)))

    # The player's page and the staff's link ----------------------------------------------------------------------------

    def bio(self, client, who):
        return self.page(client.request(f'bio.php?char={who}'), 200)

    def test_the_button_on_ones_own_page(self):
        """One button for all of the page, the game's own, whether the gallery is on or off; until maintenance task 98 it was the gallery's "Edit Your Motto and Links"."""
        me = self.hero('OwnPage')
        other = self.hero('OtherPage')
        for active in (1, 0):
            self.query("UPDATE modules SET active=? WHERE modulename='gallery'", [active])
            body = self.bio(me, me.acctid)
            found = re.search(r"<div class='rz-profile-acts'>(.*?)</div>", body, re.S)[1]
            self.assertEqual([('Edit Your Page', EDIT)], [(plain(text), html.unescape(address)) for address, text in re.findall(r"<a [^>]*href='([^']+)'[^>]*>(.*?)</a>", found, re.S)])
            self.assertNotIn('Profile', menu(body))
            self.assertNotIn('motto and links', said(body).lower())
            self.assertNotIn('op=profile', body)
            self.page(me.request(EDIT), 200, 'Edit Your Page')
            for page in (self.bio(me, other.acctid), self.bio(other, me.acctid)):
                self.assertNotIn('op=profile', page)
                self.assertNotIn(EDIT, page)

    def test_the_staffs_link_whether_the_gallery_is_on_or_off(self):
        """What players put on their page is the game's own to moderate since maintenance task 98, for the same staff, and there with the gallery off; the gallery's own link is gone. It is a tab of Moderation since task 99 (Mottos and
        Links, a page beside Bios, until then)."""
        staff = self.hero('Warden', superuser=SU_EDIT_COMMENTS | SU_MANAGE_MODULES)
        others = self.hero('NoWarden', superuser=SU_MANAGE_MODULES)
        for active in (1, 0):
            self.query("UPDATE modules SET active=? WHERE modulename='gallery'", [active])
            page = self.get(staff, 'superuser.php')
            self.assertRegex(page, r'<a [^>]*href="moderate\.php(?:\?c=[0-9-]+)?"[^>]*>(?:(?!</a>).)*Moderation, [0-9]+ reported')
            self.assertNotIn('op=profiles', page)
            self.assertNotIn('Mottos and Links', page)
            self.assertRegex(self.get(staff, 'moderate.php'), r'<a class="button" href="moderate\.php\?op=pages(?:&amp;c=[0-9-]+)?"><span>Players&#039; Pages</span></a>')
            self.assertIn('What players put on their own page, newest first.', self.get(staff, 'moderate.php?op=pages'))
            self.assertNotIn('moderate.php', self.get(others, 'superuser.php'))

    # A host's own template, and the safe frame ------------------------------------------------------------------------

    def whole(self, login):
        """The gallery's pages, a purchase and a refused save, whole on whatever template is there."""
        titles = self.titles()
        me = self.hero(login, dragonkills=2, gold=10000, title=titles[2][1], name=titles[2][1] + ' ' + login)
        body = self.front(me)
        self.assertIn('rz-face-ways', body)
        _, body = self.buy(me, self.wall(me), 'r:elf')
        self.assertIn('rz-frames', body)
        self.read_out(me, self.get(me, ROLLS), titles[0][0])
        self.save(me, {'motto': 'a' * 61}, 400)
        self.leave(me)
        self.assertIn('rz-parting', self.page(me.request('village.php'), 200))
        return body

    def test_an_older_template(self):
        with self.older_template('next|place|fight(?!erportrait)|day|choice|master|challenge|newmaster', 44):
            self.whole('OlderGallery')

    def test_the_safe_frame(self):
        with self.template('<!--!header--><html><!--!footer--></html>'):
            self.assertIn('rz-safe-frame', self.whole('SafeGallery'))
        self.assertIn('refused', self.error_log.read_text())
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
